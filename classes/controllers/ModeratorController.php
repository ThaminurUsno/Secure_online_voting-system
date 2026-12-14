<?php
// classes/controllers/ModeratorController.php
//
// AI output is advisory. Every ban, unban and flag decision below is made by a person
// and recorded in the audit trail together with the suggestion that was on screen.

class ModeratorController {
    private UserModel  $userModel;
    private UnbanModel $unbanModel;
    private RiskModel  $riskModel;
    private VoteModel  $voteModel;

    public function __construct() {
        $this->userModel  = new UserModel();
        $this->unbanModel = new UnbanModel();
        $this->riskModel  = new RiskModel();
        $this->voteModel  = new VoteModel();
    }

    /** A voter can be banned if they never verified, or if an open AI flag backs it up. Never after voting. */
    public function banVoter(int $userId, int $moderatorId, string $reason = ''): array {
        $user = $this->userModel->findById($userId);
        if (!$user)                       return ['success' => false, 'message' => 'Voter not found.'];
        if ($user['role'] !== 'voter')    return ['success' => false, 'message' => 'Only ordinary voter accounts can be banned.'];
        if ($user['is_banned'])           return ['success' => false, 'message' => 'That account is already banned.'];
        if ($this->voteModel->hasVoted($userId)) {
            return ['success' => false, 'message' => 'This voter has already voted. A ballot cannot be taken back, so the account is left alone.'];
        }
        $risk = $this->riskModel->get($userId);
        $flagged = $risk && in_array($risk['level'], ['medium', 'high'], true);
        if ($user['verification_status'] === 'verified' && !$flagged) {
            return ['success' => false, 'message' => 'Verified voters can only be banned when the system has flagged unusual activity on the account.'];
        }
        $reason = trim($reason) !== '' ? trim($reason) : ($user['verification_status'] === 'unverified' ? 'Email not verified' : 'Unusual activity');

        $action = new AuditDecorator(
            new ConcreteAction(fn() => $this->userModel->ban($userId, $reason)),
            'VOTER_BANNED', "Moderator banned voter: {$user['full_name']} (reason: {$reason})", 'moderator', $moderatorId
        );
        $action->execute();
        if ($risk) {
            $this->riskModel->review($userId, 'actioned', $moderatorId, 'Banned: ' . $reason);
        }
        return ['success' => true, 'message' => "{$user['full_name']} has been banned."];
    }

    public function reviewFlag(int $userId, string $decision, int $moderatorId, string $note = ''): array {
        $risk = $this->riskModel->get($userId);
        if (!$risk) return ['success' => false, 'message' => 'No risk score exists for that voter.'];
        $user = $this->userModel->findById($userId);
        $status = $decision === 'dismiss' ? 'dismissed' : 'actioned';
        $this->riskModel->review($userId, $status, $moderatorId, $note);
        AuditLogger::log(
            'RISK_FLAG_' . strtoupper($status),
            "Moderator marked the flag on {$user['full_name']} as {$status} (score {$risk['score']}, {$risk['level']}): " . ($note !== '' ? $note : 'no note'),
            'moderator', $moderatorId
        );
        return ['success' => true, 'message' => $status === 'dismissed' ? 'Flag dismissed. It will reopen only if the score rises sharply.' : 'Flag marked as handled.'];
    }

    public function decideAppeal(int $requestId, string $decision, int $moderatorId, string $finalLabel, string $note): array {
        $req = $this->unbanModel->findById($requestId);
        if (!$req || $req['status'] !== 'pending') {
            return ['success' => false, 'message' => 'That appeal has already been decided.'];
        }
        if (!array_key_exists($finalLabel, TriageService::LABELS)) {
            $finalLabel = $req['ai_label'] ?: 'unclear';
        }
        $status = $decision === 'approve' ? 'approved' : 'rejected';
        if (!$this->unbanModel->decide($requestId, $status, $moderatorId, $finalLabel, $note)) {
            return ['success' => false, 'message' => 'That appeal has already been decided.'];
        }
        if ($status === 'approved') {
            $this->userModel->unban((int)$req['user_id']);
        }
        $aiPart = $req['ai_label'] ? "AI suggested '{$req['ai_label']}', moderator recorded '{$finalLabel}'" : 'no AI suggestion available';
        AuditLogger::log('UNBAN_' . strtoupper($status), "Moderator {$status} appeal #{$requestId} ({$aiPart})", 'moderator', $moderatorId);
        return ['success' => true, 'message' => $status === 'approved' ? "{$req['full_name']} has been unbanned." : 'Appeal rejected.'];
    }
}
