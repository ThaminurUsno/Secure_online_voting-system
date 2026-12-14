<?php

// DESIGN PATTERN: ADAPTER
//   NotificationInterface       the interface the application expects
//   PHPMailerAdapter            wraps the PHPMailer library to fit it
//   LogOnlyNotificationAdapter  writes mail to storage/mail.log instead (development)
// Controllers only ever call NotificationFactory::make()->send(...). Swapping in SMS
// or any other channel means writing one more adapter and one line in the factory.

interface NotificationInterface {
    public function send(string $toEmail, string $toName, string $subject, string $htmlBody, string $plainBody = ''): bool;
}

class PHPMailerAdapter implements NotificationInterface {
    public function send(string $toEmail, string $toName, string $subject, string $htmlBody, string $plainBody = ''): bool {
        // The adapter owns this dependency. Nothing else needs to know PHPMailer exists.
        require_once __DIR__ . '/../../PHPMailer/src/Exception.php';
        require_once __DIR__ . '/../../PHPMailer/src/PHPMailer.php';
        require_once __DIR__ . '/../../PHPMailer/src/SMTP.php';

        $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->Host       = MAIL_HOST;
            $mail->SMTPAuth   = true;
            $mail->Username   = MAIL_USERNAME;
            $mail->Password   = MAIL_PASSWORD;
            $mail->SMTPSecure = MAIL_PORT === 465
                ? \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS
                : \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port       = MAIL_PORT;
            $mail->CharSet    = 'UTF-8';
            $mail->Timeout    = 12;

            $mail->setFrom(MAIL_FROM, MAIL_FROM_NAME);
            $mail->addReplyTo(MAIL_FROM, MAIL_FROM_NAME);
            $mail->addAddress($toEmail, $toName);

            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body    = $htmlBody;
            $mail->AltBody = $plainBody ?: trim(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>'], "\n", $htmlBody)));

            return $mail->send();
        } catch (\PHPMailer\PHPMailer\Exception $e) {
            error_log('PHPMailerAdapter::send failed: ' . $e->getMessage());
            return false;
        }
    }
}

class LogOnlyNotificationAdapter implements NotificationInterface {
    public function send(string $toEmail, string $toName, string $subject, string $htmlBody, string $plainBody = ''): bool {
        $dir = __DIR__ . '/../../storage';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $text = trim(preg_replace('/\n{3,}/', "\n\n", strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>', '</div>'], "\n", $htmlBody))));
        $entry = '[' . date('Y-m-d H:i:s') . "] To: {$toEmail} ({$toName})\nSubject: {$subject}\n{$text}\n" . str_repeat('-', 60) . "\n";
        @file_put_contents($dir . '/mail.log', $entry, FILE_APPEND | LOCK_EX);
        return true;
    }
}

class NotificationFactory {
    public static function make(): NotificationInterface {
        return match (defined('MAIL_DRIVER') ? MAIL_DRIVER : 'log') {
            'smtp'  => new PHPMailerAdapter(),
            'log'   => new LogOnlyNotificationAdapter(),
            default => throw new InvalidArgumentException('Unknown mail driver: ' . MAIL_DRIVER),
        };
    }
}
