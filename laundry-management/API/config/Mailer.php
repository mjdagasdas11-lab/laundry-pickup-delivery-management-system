<?php
/**
 * Tiny SMTP client (no Composer needed). Sends HTML + plain-text email through Gmail.
 * Throws RuntimeException with a technical message on any failure.
 */
declare(strict_types=1);

final class Mailer
{
    /** @var resource|null */
    private $sock = null;

    public static function configured(): bool
    {
        return MAIL_USERNAME !== 'yourname@gmail.com'
            && MAIL_USERNAME !== ''
            && MAIL_APP_PASSWORD !== 'xxxx xxxx xxxx xxxx'
            && MAIL_APP_PASSWORD !== '';
    }

    public static function send(string $to, string $subject, string $html, string $text): void
    {
        (new self())->deliver($to, $subject, $html, $text);
    }

    private function deliver(string $to, string $subject, string $html, string $text): void
    {
        if (preg_match('/[\r\n]/', $to . $subject)) throw new RuntimeException('Invalid header characters.');

        $ctx = stream_context_create(['ssl' => [
            'verify_peer' => MAIL_VERIFY_SSL,
            'verify_peer_name' => MAIL_VERIFY_SSL,
            'SNI_enabled' => true,
            'peer_name' => MAIL_HOST,
        ]]);
        $scheme = MAIL_ENCRYPTION === 'ssl' ? 'ssl://' : 'tcp://';
        $this->sock = @stream_socket_client($scheme . MAIL_HOST . ':' . MAIL_PORT, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
        if (!$this->sock) throw new RuntimeException("SMTP connect failed: $errstr ($errno)");
        stream_set_timeout($this->sock, 15);

        try {
            $this->expect(220);
            $host = gethostname() ?: 'localhost';
            $this->cmd("EHLO $host", 250);

            if (MAIL_ENCRYPTION === 'tls') {
                $this->cmd('STARTTLS', 220);
                if (!@stream_socket_enable_crypto($this->sock, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                    throw new RuntimeException('STARTTLS handshake failed.');
                }
                $this->cmd("EHLO $host", 250);
            }

            if (MAIL_ENCRYPTION !== 'none') {
                $this->cmd('AUTH LOGIN', 334);
                $this->cmd(base64_encode(MAIL_USERNAME), 334);
                $this->cmd(base64_encode(preg_replace('/\s+/', '', MAIL_APP_PASSWORD)), 235);
            }

            $this->cmd('MAIL FROM:<' . MAIL_USERNAME . '>', 250);
            $this->cmd("RCPT TO:<$to>", [250, 251]);
            $this->cmd('DATA', 354);
            $this->write($this->buildMessage($to, $subject, $html, $text) . "\r\n.");
            $this->expect(250);
            $this->cmd('QUIT', 221, true);
        } finally {
            if (is_resource($this->sock)) fclose($this->sock);
            $this->sock = null;
        }
    }

    private function buildMessage(string $to, string $subject, string $html, string $text): string
    {
        $b = 'b' . bin2hex(random_bytes(12));
        $domain = substr(strrchr(MAIL_USERNAME, '@') ?: '@localhost', 1);
        $h = [
            'Date: ' . date('r'),
            'From: =?UTF-8?B?' . base64_encode(MAIL_FROM_NAME) . '?= <' . MAIL_USERNAME . '>',
            "To: <$to>",
            'Subject: =?UTF-8?B?' . base64_encode($subject) . '?=',
            'Message-ID: <' . bin2hex(random_bytes(10)) . '@' . $domain . '>',
            'MIME-Version: 1.0',
            "Content-Type: multipart/alternative; boundary=\"$b\"",
        ];
        $part = fn(string $type, string $body) =>
            "--$b\r\nContent-Type: $type; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
            . chunk_split(base64_encode($body), 76, "\r\n");

        $msg = implode("\r\n", $h) . "\r\n\r\n"
            . $part('text/plain', $text)
            . $part('text/html', $html)
            . "--$b--";
        return $msg; // base64 body has no leading dots, so no dot-stuffing is needed
    }

    private function write(string $s): void
    {
        if (@fwrite($this->sock, $s . "\r\n") === false) throw new RuntimeException('SMTP write failed.');
    }

    private function cmd(string $line, $codes, bool $lenient = false): void
    {
        $this->write($line);
        try { $this->expect($codes); } catch (RuntimeException $e) { if (!$lenient) throw $e; }
    }

    /** Reads one (possibly multi-line) reply and checks its code. */
    private function expect($codes): void
    {
        $codes = (array)$codes;
        $reply = '';
        while (($line = fgets($this->sock, 1024)) !== false) {
            $reply .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') break;
        }
        if ($reply === '') throw new RuntimeException('SMTP server closed the connection.');
        $code = (int)substr($reply, 0, 3);
        if (!in_array($code, $codes, true)) throw new RuntimeException('SMTP error: ' . trim($reply));
    }
}
