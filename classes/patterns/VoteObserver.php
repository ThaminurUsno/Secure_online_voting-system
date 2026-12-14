<?php

// DESIGN PATTERN: OBSERVER
//   VoteCastEvent               what happened (deliberately carries NO candidate information)
//   VoteEventManager            the subject. Core voting code calls dispatch() and nothing else.
//   EmailConfirmationObserver   emails the voter a receipt
//   ActivityObserver            records a behavioural event for the anomaly model
// Adding another reaction (SMS, dashboard push, ...) is one attach() call in VoterController.

class VoteCastEvent {
    public readonly int $occurredAt;

    public function __construct(
        public readonly int $userId,
        public readonly int $areaId,
        public readonly string $areaName,
        public readonly string $receiptCode,
        public readonly string $voterEmail,
        public readonly string $voterName,
        public readonly string $electionName
    ) {
        $this->occurredAt = time();
    }
}

interface VoteObserverInterface {
    public function onVoteCast(VoteCastEvent $event): void;
}

class VoteEventManager {
    /** @var VoteObserverInterface[] */
    private array $observers = [];

    public function attach(VoteObserverInterface $observer): void {
        $this->observers[] = $observer;
    }

    public function detach(VoteObserverInterface $observer): void {
        $this->observers = array_values(array_filter($this->observers, fn($o) => $o !== $observer));
    }

    public function dispatch(VoteCastEvent $event): void {
        foreach ($this->observers as $observer) {
            try {
                $observer->onVoteCast($event);
            } catch (\Throwable $e) {
                // One failing observer must never stop the others, or undo a recorded vote.
                error_log('VoteObserver error [' . get_class($observer) . ']: ' . $e->getMessage());
            }
        }
    }
}

class EmailConfirmationObserver implements VoteObserverInterface {
    public function __construct(private NotificationInterface $mailer) {}

    public function onVoteCast(VoteCastEvent $event): void {
        $sent = $this->mailer->send(
            $event->voterEmail,
            $event->voterName,
            'Your vote has been recorded',
            MailController::buildVoteReceipt($event)
        );
        if (!$sent) {
            error_log('EmailConfirmationObserver: could not send receipt to user ' . $event->userId);
        }
    }
}

class ActivityObserver implements VoteObserverInterface {
    public function onVoteCast(VoteCastEvent $event): void {
        ActivityLog::record($event->userId, 'vote');
    }
}
