<?php
// classes/controllers/VoterController.php

class VoterController {
    private UserModel      $userModel;
    private VoteModel      $voteModel;
    private OTPModel       $otpModel;
    private UnbanModel     $unbanModel;
    private CandidateModel $candidateModel;
    private VoteEventManager $voteEventManager;   // OBSERVER pattern: subject

    public function __construct() {
        $this->userModel      = new UserModel();
        $this->voteModel      = new VoteModel();
        $this->otpModel       = new OTPModel();
        $this->unbanModel     = new UnbanModel();
        $this->candidateModel = new CandidateModel();

        // OBSERVER: anything that should react to a vote is attached here.
        $this->voteEventManager = new VoteEventManager();
        $this->voteEventManager->attach(new EmailConfirmationObserver(NotificationFactory::make()));
        $this->voteEventManager->attach(new ActivityObserver());
    }

    public function requestOTP(int $userId): array {
        $user = $this->userModel->findById($userId);
        if (!$user) return ['success' => false, 'message' => 'Account not found.'];
        if ($user['verification_status'] === 'verified') {
            return ['success' => false, 'message' => 'Your email is already verified.'];
        }
        $wait = $this->otpModel->secondsUntilResend($userId);
        if ($wait > 0) {
            return ['success' => false, 'message' => "Please wait {$wait} seconds before asking for another code."];
        }

        $otp = $this->otpModel->generate($userId);
        ActivityLog::record($userId, 'otp_sent');
        $sent = MailController::sendOTP($user['email'], $user['full_name'], $otp);
        if (!$sent) {
            return ['success' => false, 'message' => 'The email could not be sent. Check the mail settings, then try again.'];
        }

        $result = ['success' => true, 'message' => 'We sent a 6-digit code to ' . $user['email'] . '.'];
        // Development convenience when mail is only logged, never in production.
        if (APP_ENV === 'dev' && MAIL_DRIVER === 'log') {
            $result['dev_otp'] = $otp;
        }
        return $result;
    }

    public function verifyOTP(int $userId, string $otp): array {
        if (!preg_match('/^\d{6}$/', $otp)) {
            return ['success' => false, 'message' => 'Enter all 6 digits of the code.'];
        }
        $check = $this->otpModel->validate($userId, $otp);
        if (!$check['ok']) {
            if ($check['reason'] === 'wrong' || $check['reason'] === 'locked') {
                ActivityLog::record($userId, 'otp_fail');
            }
            $message = match ($check['reason']) {
                'wrong'   => 'That code is not correct. ' . $check['remaining'] . ' attempt' . ($check['remaining'] === 1 ? '' : 's') . ' left.',
                'locked'  => 'Too many wrong attempts. Request a new code.',
                'expired' => 'That code has expired. Request a new one.',
                default   => 'There is no active code. Request one first.',
            };
            return ['success' => false, 'message' => $message];
        }

        $action = new AuditDecorator(   // DECORATOR pattern
            new ConcreteAction(fn() => $this->userModel->verifyEmail($userId)),
            'EMAIL_VERIFIED', 'Voter verified their email', 'voter', $userId
        );
        $action->execute();
        ActivityLog::record($userId, 'otp_ok');
        $this->userModel->refreshSession($userId);
        return ['success' => true, 'message' => 'Your email is verified. You can now vote.'];
    }

    public function castVote(int $userId, int $candidateId): array {
        $user = $this->userModel->findById($userId);
        if (!$user) return ['success' => false, 'message' => 'Account not found.'];
        if (!(new ElectionStateModel())->isVotingAllowed()) {
            return ['success' => false, 'message' => 'Voting is not open right now.'];
        }
        if ($user['verification_status'] !== 'verified') {
            return ['success' => false, 'message' => 'Verify your email before voting.'];
        }
        if ($user['is_banned']) {
            return ['success' => false, 'message' => 'Your account is banned, so it cannot vote.'];
        }
        if ($this->voteModel->hasVoted($userId)) {
            return ['success' => false, 'message' => 'You have already voted. Each voter gets one ballot.'];
        }
        $areaId = (int)$user['area_id'];
        // The candidate must stand in THIS voter's constituency.
        $candidate = $this->candidateModel->findInArea($candidateId, $areaId);
        if (!$candidate) {
            return ['success' => false, 'message' => 'That candidate is not standing in your constituency.'];
        }

        $receipt = null;
        $action = new AuditDecorator(   // DECORATOR: logs only if the ballot was really stored
            new ConcreteAction(function () use ($userId, $areaId, $candidateId, &$receipt) {
                $receipt = $this->voteModel->cast($userId, $areaId, $candidateId);
                return $receipt;     // null (nothing logged) if the transaction failed
            }),
            'VOTE_CAST', 'A verified voter cast a ballot in ' . $user['area_name'], 'voter', $userId
        );
        $action->execute();

        if ($receipt === null) {
            return ['success' => false, 'message' => 'The ballot could not be recorded. If you already voted, it was not counted twice.'];
        }

        // OBSERVER: receipt email and behavioural event. Neither carries the candidate.
        $this->voteEventManager->dispatch(new VoteCastEvent(
            $userId, $areaId, $user['area_name'], $receipt, $user['email'], $user['full_name'], ELECTION_NAME
        ));
        $this->userModel->refreshSession($userId);
        return ['success' => true, 'message' => 'Your vote has been recorded.', 'receipt' => $receipt];
    }

    public function submitAppeal(int $userId, string $message): array {
        $user = $this->userModel->findById($userId);
        if (!$user || !$user['is_banned']) {
            return ['success' => false, 'message' => 'There is no ban on your account.'];
        }
        $message = trim($message);
        if (mb_strlen($message) < 30) {
            return ['success' => false, 'message' => 'Tell the moderator a little more. At least a couple of sentences, please.'];
        }
        if (mb_strlen($message) > 1500) {
            return ['success' => false, 'message' => 'Please keep your appeal under 1,500 characters.'];
        }
        $requestId = $this->unbanModel->submit($userId, $message);
        if (!$requestId) {
            return ['success' => false, 'message' => 'You already have an appeal waiting for review.'];
        }
        AuditLogger::log('UNBAN_REQUESTED', 'Banned voter submitted an unban request', 'voter', $userId);
        // Analyse straight away so the moderator sees a suggestion when they open it.
        (new TriageService())->analyse($requestId);
        return ['success' => true, 'message' => 'Your appeal was sent. A moderator will review it.'];
    }
}
