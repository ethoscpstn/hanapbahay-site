<?php
/**
 * Authentication helper utilities.
 *
 * Currently provides reusable helpers for login verification codes.
 */

require_once __DIR__ . '/../PHPMailer/src/PHPMailer.php';
require_once __DIR__ . '/../PHPMailer/src/SMTP.php';
require_once __DIR__ . '/../PHPMailer/src/Exception.php';

use PHPMailer\PHPMailer\PHPMailer;

/**
 * Generate and email a 6-digit login verification code for the given user.
 *
 * @param mysqli  $conn
 * @param int     $userId
 * @param string  $email
 * @param string  $name
 * @return bool   True if the email send did not throw, false otherwise.
 */
function hb_send_login_code(mysqli $conn, int $userId, string $email, string $name = ''): bool
{
    $code   = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $expiry = date('Y-m-d H:i:s', strtotime('+10 minutes'));

    $stmt = $conn->prepare("
        UPDATE tbadmin
           SET verification_code = ?,
               code_expiry       = ?,
               login_attempts    = 0,
               lock_until        = NULL
         WHERE id = ?
        LIMIT 1
    ");
    if (!$stmt) {
        error_log('hb_send_login_code: failed to prepare update statement.');
        return false;
    }
    $stmt->bind_param('ssi', $code, $expiry, $userId);
    $stmt->execute();
    $stmt->close();

    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com';
        $mail->SMTPAuth   = true;
        $mail->Username   = 'ethos.cpstn@gmail.com';
        $mail->Password   = 'ntwhcojthfgakjxr';
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = 587;

        $mail->setFrom('ethos.cpstn@gmail.com', 'HanapBahay');
        $mail->addAddress($email, $name);
        $mail->Subject = 'Your HanapBahay Verification Code';
        $mail->Body    = "Your code is: {$code}\nThis will expire in 10 minutes.";

        $mail->send();
        return true;
    } catch (\Throwable $e) {
        error_log('hb_send_login_code mail error: ' . $e->getMessage());
        return false;
    }
}
