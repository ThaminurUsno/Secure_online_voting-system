<?php
// classes/controllers/MailController.php - builds and sends the application's emails.
// Delivery goes through NotificationFactory (Adapter pattern), so this class never touches PHPMailer.

class MailController {
    public static function sendOTP(string $toEmail, string $toName, string $otp): bool {
        return NotificationFactory::make()->send(
            $toEmail, $toName, 'Your verification code: ' . $otp, self::buildOTPEmail($toName, $otp)
        );
    }

    private static function shell(string $title, string $bodyHtml): string {
        $election = e(ELECTION_NAME);
        return <<<HTML
        <!DOCTYPE html>
        <html><body style="margin:0;padding:24px;background:#eef1ee;font-family:Segoe UI,Arial,sans-serif;color:#18241f;">
          <div style="max-width:520px;margin:0 auto;background:#ffffff;border-radius:10px;overflow:hidden;border:1px solid #dfe5e0;">
            <div style="background:#0f2a22;padding:22px 28px;">
              <div style="color:#ffffff;font-size:18px;font-weight:600;">{$title}</div>
              <div style="color:#a9c4b8;font-size:13px;margin-top:4px;">{$election}</div>
            </div>
            <div style="padding:28px;font-size:15px;line-height:1.6;">{$bodyHtml}</div>
            <div style="padding:16px 28px;background:#f6f8f6;color:#6b7a72;font-size:12px;">
              Election Commission online voting portal. This is an automated message, please do not reply.
            </div>
          </div>
        </body></html>
        HTML;
    }

    private static function buildOTPEmail(string $name, string $otp): string {
        $name = e($name);
        $minutes = OTP_VALIDITY_MINUTES;
        $body = <<<HTML
        <p>Hello {$name},</p>
        <p>Use this code to verify your email address. It works once and expires in {$minutes} minutes.</p>
        <p style="text-align:center;margin:26px 0;">
          <span style="display:inline-block;padding:14px 26px;border:2px solid #0a6b4a;border-radius:8px;font-size:32px;letter-spacing:8px;font-weight:700;color:#0a6b4a;">{$otp}</span>
        </p>
        <p style="color:#6b7a72;font-size:13px;">If you did not create an account, you can ignore this email. Nobody can vote for you without this code.</p>
        HTML;
        return self::shell('Verify your email', $body);
    }

    // The receipt confirms THAT a vote was recorded. It deliberately never says who it was for.
    public static function buildVoteReceipt(VoteCastEvent $event): string {
        $name = e($event->voterName);
        $area = e($event->areaName);
        $code = e($event->receiptCode);
        $when = date('d M Y, h:i A', $event->occurredAt);
        $body = <<<HTML
        <p>Hello {$name},</p>
        <p>Your ballot for <strong>{$area}</strong> was recorded on {$when}.</p>
        <p style="margin:22px 0;padding:16px;background:#f1f7f3;border-left:4px solid #0a6b4a;">
          Receipt code<br><span style="font-size:20px;font-weight:700;letter-spacing:2px;">{$code}</span>
        </p>
        <p>Your choice is stored without your name and is not included in this message. Keep the receipt code if you want proof that you voted.</p>
        HTML;
        return self::shell('Vote recorded', $body);
    }
}
