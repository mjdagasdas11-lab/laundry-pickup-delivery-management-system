<?php
require_once __DIR__ . '/../config/codes.php';
allow(['POST']);
$in = input();
require_fields($in, ['email']);
$email = strtolower(str_in($in, 'email', 160));
require_mail_ready();

$u = q('SELECT full_name, email_verified_at FROM users WHERE email = ?', [$email])->fetch();
if ($u && $u['email_verified_at'] === null) {
    $r = issue_code($email, 'verify', $u['full_name']);
    if (!$r['ok']) fail($r['message'], $r['status'], ['retry_after' => $r['retry_after'] ?? null]);
}
ok('If that email is waiting to be confirmed, a new code is on its way.', ['cooldown' => CODE_RESEND_SECONDS]);
