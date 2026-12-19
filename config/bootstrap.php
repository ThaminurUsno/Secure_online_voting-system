<?php
// config/bootstrap.php - loads everything in the right order.

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/../classes/Security.php';

// Design patterns
require_once __DIR__ . '/../classes/patterns/Database.php';        // Singleton
require_once __DIR__ . '/../classes/patterns/AuthProxy.php';       // Proxy (also defines ActionInterface)
require_once __DIR__ . '/../classes/patterns/AuditDecorator.php';  // Decorator
require_once __DIR__ . '/../classes/patterns/UserFactory.php';     // Factory
require_once __DIR__ . '/../classes/patterns/NotificationAdapter.php'; // Adapter
require_once __DIR__ . '/../classes/patterns/VoteObserver.php';    // Observer

// Models
foreach (['User', 'Area', 'Party', 'Candidate', 'Vote', 'OTP', 'Unban', 'ElectionState', 'Risk', 'Result'] as $m) {
    require_once __DIR__ . "/../classes/models/{$m}Model.php";
}

// Services (AI)
require_once __DIR__ . '/../classes/services/AiClient.php';
require_once __DIR__ . '/../classes/services/RiskService.php';
require_once __DIR__ . '/../classes/services/TriageService.php';
require_once __DIR__ . '/../classes/services/FirebaseTokenVerifier.php'; // Google sign-in
require_once __DIR__ . '/../classes/services/GoogleOAuth.php'; // Google OAuth code flow

// Controllers
foreach (['Mail', 'Auth', 'Admin', 'Moderator', 'Voter'] as $c) {
    require_once __DIR__ . "/../classes/controllers/{$c}Controller.php";
}

Security::securityHeaders();
