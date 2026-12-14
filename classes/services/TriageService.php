<?php
// classes/services/TriageService.php - AI-assisted triage of ban appeals
//
// Suggests a likely reason, a review priority and a short summary. It never approves or
// rejects an appeal. The moderator's decision is stored next to the suggestion.

class TriageService {
    public const LABELS = [
        'mistaken_otp'       => 'Mistaken OTP failures',
        'shared_network'     => 'Shared device or network',
        'account_compromise' => 'Possible account compromise',
        'suspicious_intent'  => 'Suspicious intent',
        'unclear'            => 'Reason not clear',
    ];

    public const SUGGESTION = [
        'mistaken_otp'       => 'Likely an honest mistake. Check the failed-code count on the account and consider approving.',
        'shared_network'     => 'Check whether the accounts on the same network address belong to different people.',
        'account_compromise' => 'Treat as urgent. Confirm identity another way before restoring access.',
        'suspicious_intent'  => 'Read the appeal in full. Look at the risk reasons and consider rejecting.',
        'unclear'            => 'The appeal does not explain the cause. Read it yourself.',
    ];

    public static function labelName(?string $label): string {
        return self::LABELS[$label ?? ''] ?? 'Not analysed';
    }

    public static function labelTone(?string $label): string {
        return match ($label) {
            'mistaken_otp', 'shared_network' => 'green',
            'account_compromise'             => 'amber',
            'suspicious_intent'              => 'red',
            default                          => 'gray',
        };
    }

    public static function priorityTone(?string $p): string {
        return match ($p) { 'urgent' => 'red', 'high' => 'amber', 'normal' => 'blue', default => 'gray' };
    }

    private UnbanModel $unban;

    public function __construct() {
        $this->unban = new UnbanModel();
    }

    /** Analyse one appeal and store the suggestion. Safe to call again. */
    public function analyse(int $requestId): ?array {
        $req = $this->unban->findById($requestId);
        if (!$req) return null;

        $response = AiClient::post('/triage', [
            'text'       => $req['message'],
            'risk_level' => $req['risk_level'] ?? null,
        ]);

        if ($response && isset($response['label'])) {
            $ai = $response + ['engine' => $response['model'] ?? 'ai'];
        } else {
            $ai = KeywordTriage::classify($req['message'], $req['risk_level'] ?? null);
        }
        $this->unban->saveAi($requestId, $ai);
        return $ai;
    }

    /** Appeals that have not been analysed yet get analysed when a moderator opens the queue. */
    public function analysePending(): void {
        foreach ($this->unban->getPending() as $p) {
            if (empty($p['ai_label'])) {
                $this->analyse((int)$p['request_id']);
            }
        }
    }

    /** Feed moderator-labelled appeals back to the model. */
    public function retrain(): array {
        $samples = $this->unban->labelledSamples();
        $res = AiClient::post('/triage/retrain', ['samples' => $samples], 30);
        return $res ? ['success' => true, 'data' => $res, 'sent' => count($samples)]
                    : ['success' => false, 'message' => 'The AI service did not respond.'];
    }
}

// Used only when the AI service is down. Crude keyword rules, labelled as such in the interface.
class KeywordTriage {
    private const RULES = [
        'account_compromise' => ['hacked', 'hijack', 'stolen', 'stranger', 'phishing', 'leaked', 'did not request', 'never requested', 'someone else', 'not me', 'unknown login', 'compromised'],
        'suspicious_intent'  => ['multiple accounts', 'extra accounts', 'several accounts', 'bypass', 'on behalf', 'bulk', 'script', 'tell the newspapers', 'testing', 'someone else\'s', 'paid me', 'fake'],
        'shared_network'     => ['shared', 'same wifi', 'same network', 'hostel', 'roommate', 'family', 'same house', 'cafe', 'library', 'router', 'office network', 'same device', 'same computer'],
        'mistaken_otp'       => ['otp', 'code', 'expired', 'typed', 'mistyped', 'wrong', 'verification'],
    ];
    private const BASE = ['account_compromise' => 3, 'suspicious_intent' => 2, 'mistaken_otp' => 1, 'shared_network' => 1, 'unclear' => 0];
    private const NAMES = ['low', 'normal', 'high', 'urgent'];

    public static function classify(string $text, ?string $riskLevel = null): array {
        $lower = mb_strtolower($text);
        $best = 'unclear';
        $bestHits = 0;
        $found = [];
        foreach (self::RULES as $label => $words) {
            $hits = 0;
            foreach ($words as $w) {
                if (str_contains($lower, $w)) { $hits++; $found[$label][] = $w; }
            }
            if ($hits > $bestHits) { $best = $label; $bestHits = $hits; }
        }
        if (str_word_count($text) < 6) { $best = 'unclear'; }

        $prio = self::BASE[$best];
        if (preg_match('/\b(today|urgent|asap|last day|closing|closes|few hours)\b/i', $text)) $prio++;
        if ($riskLevel === 'high') $prio++;
        $prio = min(3, $prio);

        $sentences = preg_split('/(?<=[.!?])\s+/', trim($text)) ?: [$text];
        return [
            'label'      => $best,
            'confidence' => $best === 'unclear' ? 0.0 : min(0.7, 0.35 + 0.1 * $bestHits),
            'priority'   => self::NAMES[$prio],
            'summary'    => mb_substr(implode(' ', array_slice($sentences, 0, 2)), 0, 260),
            'keywords'   => array_slice($found[$best] ?? [], 0, 4),
            'engine'     => 'keyword-fallback',
        ];
    }
}
