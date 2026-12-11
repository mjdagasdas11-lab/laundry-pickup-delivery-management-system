<?php
/**
 * One-time email codes (email verification + password reset).
 * Include with: require_once __DIR__ . '/../config/codes.php';
 */
declare(strict_types=1);

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/mail.php';
require_once __DIR__ . '/Mailer.php';

/** Stops early with a clear message if Gmail has not been configured yet. */
function require_mail_ready(): void
{
    if (!Mailer::configured()) {
        error_log('[laundry-api] Email not configured: edit API/config/mail.php');
        fail('Email sending is not set up yet. The site owner must add the Gmail address and App Password in API/config/mail.php.', 503);
    }
}

function valid_password_rules(string $pass): bool
{
    return strlen($pass) >= 8 && preg_match('/[A-Za-z]/', $pass) && preg_match('/\d/', $pass);
}

function code_email_body(string $name, string $heading, string $intro, string $code): array
{
    $n = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
    $mins = CODE_TTL_MINUTES;
    $html = '<div style="font-family:Arial,Helvetica,sans-serif;background:#f4f6f8;padding:24px">'
        . '<div style="max-width:460px;margin:auto;background:#fff;border:2px dashed #111;border-radius:8px;padding:28px">'
        . '<div style="font-weight:700;font-size:20px;color:#111">Washify</div>'
        . '<h2 style="margin:18px 0 8px;color:#111;font-size:20px">' . htmlspecialchars($heading) . '</h2>'
        . '<p style="color:#333;font-size:15px;line-height:1.5">Hi ' . $n . ',<br>' . htmlspecialchars($intro) . '</p>'
        . '<div style="font-size:34px;font-weight:700;letter-spacing:8px;text-align:center;background:#f4f6f8;border-radius:6px;padding:14px;margin:18px 0;color:#111">' . $code . '</div>'
        . '<p style="color:#555;font-size:13px;line-height:1.5">This code expires in ' . $mins . ' minutes. '
        . 'If you did not request it, you can ignore this email, and nobody can use your account without the code.</p>'
        . '<p style="color:#555;font-size:13px">Never share this code with anyone.</p>'
        . '</div></div>';
    $text = "Hi $name,\n\n$intro\n\nYour code: $code\n\nIt expires in $mins minutes. If you did not request it, ignore this email.\nNever share this code with anyone.\n\n- Washify Laundry";
    return [$html, $text];
}

/**
 * Creates a fresh 6-digit code for $email/$purpose ('verify' or 'reset') and emails it.
 * Returns ['ok' => true] or ['ok' => false, 'status' => int, 'message' => string, 'retry_after' => ?int].
 */
function issue_code(string $email, string $purpose, string $name): array
{
    $age = q('SELECT TIMESTAMPDIFF(SECOND, created_at, NOW()) FROM email_codes WHERE email = ? AND purpose = ? ORDER BY id DESC LIMIT 1', [$email, $purpose])->fetchColumn();
    if ($age !== false && (int)$age < CODE_RESEND_SECONDS) {
        $wait = CODE_RESEND_SECONDS - (int)$age;
        return ['ok' => false, 'status' => 429, 'retry_after' => $wait, 'message' => "Please wait $wait seconds before asking for another code."];
    }
    $sent = (int)q('SELECT COUNT(*) FROM email_codes WHERE email = ? AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)', [$email])->fetchColumn();
    if ($sent >= CODE_MAX_PER_HOUR) {
        return ['ok' => false, 'status' => 429, 'retry_after' => null, 'message' => 'Too many codes were requested for this email. Try again in an hour.'];
    }

    $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    q('UPDATE email_codes SET used_at = NOW() WHERE email = ? AND purpose = ? AND used_at IS NULL', [$email, $purpose]);
    q('INSERT INTO email_codes (email, purpose, code_hash, expires_at) VALUES (?,?,?, DATE_ADD(NOW(), INTERVAL ' . (int)CODE_TTL_MINUTES . ' MINUTE))',
        [$email, $purpose, password_hash($code, PASSWORD_DEFAULT)]);
    $id = (int)db()->lastInsertId();

    if ($purpose === 'reset') {
        [$html, $text] = code_email_body($name, 'Reset your password', 'Use this code to choose a new password for your Washify account.', $code);
        $subject = $code . ' is your Washify password reset code';
    } else {
        [$html, $text] = code_email_body($name, 'Confirm your email', 'Use this code to confirm your email address and finish creating your Washify account.', $code);
        $subject = $code . ' is your Washify verification code';
    }

    try {
        Mailer::send($email, $subject, $html, $text);
    } catch (Throwable $e) {
        error_log('[laundry-api] Mail send failed: ' . $e->getMessage());
        q('DELETE FROM email_codes WHERE id = ?', [$id]);
        return ['ok' => false, 'status' => 502, 'retry_after' => null,
            'message' => 'We could not send the email right now. Check the address and try again in a moment.'];
    }
    return ['ok' => true];
}

/** Checks a submitted code. Stops with an error if wrong/expired; consumes the code when right. */
function check_code(string $email, string $purpose, string $code): void
{
    $row = q('SELECT id, code_hash, attempts FROM email_codes WHERE email = ? AND purpose = ? AND used_at IS NULL AND expires_at > NOW() ORDER BY id DESC LIMIT 1',
        [$email, $purpose])->fetch();
    if (!$row) fail('That code has expired or was already used. Request a new one.', 422);
    if ((int)$row['attempts'] >= CODE_MAX_ATTEMPTS) fail('Too many wrong attempts. Request a new code.', 429);

    if (!preg_match('/^\d{6}$/', $code) || !password_verify($code, $row['code_hash'])) {
        q('UPDATE email_codes SET attempts = attempts + 1 WHERE id = ?', [$row['id']]);
        $left = max(0, CODE_MAX_ATTEMPTS - (int)$row['attempts'] - 1);
        fail($left > 0 ? "Incorrect code. $left attempt" . ($left === 1 ? '' : 's') . ' left.' : 'Incorrect code. Request a new one.', 422);
    }
    q('UPDATE email_codes SET used_at = NOW() WHERE id = ?', [$row['id']]);
}
