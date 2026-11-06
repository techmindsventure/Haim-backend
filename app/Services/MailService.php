<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/**
 * Minimal SMTP mailer (Gmail / Google Workspace friendly).
 * Uses stream sockets + STARTTLS so we don't need Composer packages.
 */
final class MailService
{
    public function send(
        string $to,
        string $subject,
        string $body,
        ?string $replyTo = null,
        ?string $toName = null,
        ?string $htmlBody = null
    ): void {
        $mailer = strtolower((string) env('MAIL_MAILER', 'log'));

        $this->log($to, $subject, $body, $replyTo);

        if ($mailer === 'log') {
            return;
        }

        if ($mailer === 'smtp') {
            $this->sendSmtp($to, $subject, $body, $replyTo, $toName, $htmlBody);
            return;
        }

        // Fallback: PHP mail()
        $from = (string) env('MAIL_FROM_ADDRESS', $to);
        $fromName = (string) env('MAIL_FROM_NAME', 'Primavera Gallery');
        $headers = [
            'MIME-Version: 1.0',
            'Content-Type: ' . ($htmlBody ? 'text/html; charset=UTF-8' : 'text/plain; charset=UTF-8'),
            'From: ' . $this->formatAddress($from, $fromName),
        ];
        if ($replyTo) {
            $headers[] = 'Reply-To: ' . $this->sanitizeHeader($replyTo);
        }
        $payload = $htmlBody ?: $body;
        if (!@mail($to, $this->encodeHeader($subject), $payload, implode("\r\n", $headers))) {
            throw new RuntimeException('PHP mail() failed to send message.');
        }
    }

    private function sendSmtp(
        string $to,
        string $subject,
        string $body,
        ?string $replyTo,
        ?string $toName,
        ?string $htmlBody = null
    ): void {
        $host = (string) env('MAIL_HOST', 'smtp.gmail.com');
        $port = (int) env('MAIL_PORT', 587);
        $encryption = strtolower((string) env('MAIL_ENCRYPTION', 'tls'));
        $username = (string) env('MAIL_USERNAME', '');
        $password = (string) env('MAIL_PASSWORD', '');
        $from = (string) env('MAIL_FROM_ADDRESS', $username ?: $to);
        $fromName = (string) env('MAIL_FROM_NAME', 'Primavera Gallery');
        $timeout = (int) env('MAIL_TIMEOUT', 30);

        if ($username === '' || $password === '') {
            throw new RuntimeException('MAIL_USERNAME and MAIL_PASSWORD are required for SMTP.');
        }

        $remote = ($encryption === 'ssl' ? 'ssl://' : '') . $host . ':' . $port;
        $socket = @stream_socket_client(
            $remote,
            $errno,
            $errstr,
            $timeout,
            STREAM_CLIENT_CONNECT,
            stream_context_create([
                'ssl' => [
                    'verify_peer' => true,
                    'verify_peer_name' => true,
                    'allow_self_signed' => false,
                ],
            ])
        );

        if (!$socket) {
            throw new RuntimeException("SMTP connect failed: {$errstr} ({$errno})");
        }

        stream_set_timeout($socket, $timeout);

        try {
            $this->expect($socket, [220]);
            $this->command($socket, 'EHLO localhost', [250]);

            if ($encryption === 'tls') {
                $this->command($socket, 'STARTTLS', [220]);
                if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                    throw new RuntimeException('SMTP STARTTLS negotiation failed.');
                }
                $this->command($socket, 'EHLO localhost', [250]);
            }

            $this->command($socket, 'AUTH LOGIN', [334]);
            $this->command($socket, base64_encode($username), [334]);
            $this->command($socket, base64_encode($password), [235]);

            $this->command($socket, 'MAIL FROM:<' . $this->sanitizeEmail($from) . '>', [250]);
            $this->command($socket, 'RCPT TO:<' . $this->sanitizeEmail($to) . '>', [250, 251]);
            $this->command($socket, 'DATA', [354]);

            $message = $this->buildMessage($from, $fromName, $to, $toName, $subject, $body, $replyTo, $htmlBody);
            fwrite($socket, $message . "\r\n.\r\n");
            $this->expect($socket, [250]);
            $this->command($socket, 'QUIT', [221, 250]);
        } finally {
            fclose($socket);
        }
    }

    private function buildMessage(
        string $from,
        string $fromName,
        string $to,
        ?string $toName,
        string $subject,
        string $body,
        ?string $replyTo,
        ?string $htmlBody = null
    ): string {
        $lines = [
            'Date: ' . date('r'),
            'From: ' . $this->formatAddress($from, $fromName),
            'To: ' . $this->formatAddress($to, $toName ?? ''),
            'Subject: ' . $this->encodeHeader($subject),
            'MIME-Version: 1.0',
            'X-Mailer: Primavera Gallery API',
        ];
        if ($replyTo) {
            $lines[] = 'Reply-To: ' . $this->sanitizeHeader($replyTo);
        }

        $html = is_string($htmlBody) ? trim($htmlBody) : '';
        if ($html !== '') {
            $boundary = 'pg_' . bin2hex(random_bytes(12));
            $lines[] = 'Content-Type: multipart/alternative; boundary="' . $boundary . '"';
            $payload = implode("\r\n", [
                'This is a multi-part message in MIME format.',
                '',
                '--' . $boundary,
                'Content-Type: text/plain; charset=UTF-8',
                'Content-Transfer-Encoding: 8bit',
                '',
                $this->normalizeBody($body),
                '',
                '--' . $boundary,
                'Content-Type: text/html; charset=UTF-8',
                'Content-Transfer-Encoding: 8bit',
                '',
                $this->normalizeBody($html),
                '',
                '--' . $boundary . '--',
                '',
            ]);
            return implode("\r\n", $lines) . "\r\n\r\n" . $payload;
        }

        $lines[] = 'Content-Type: text/plain; charset=UTF-8';
        $lines[] = 'Content-Transfer-Encoding: 8bit';

        return implode("\r\n", $lines) . "\r\n\r\n" . $this->normalizeBody($body);
    }

    private function normalizeBody(string $body): string
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", $body);
        $normalized = str_replace("\n", "\r\n", $normalized);
        return preg_replace('/^\./m', '..', $normalized) ?? $normalized;
    }

    /** @param list<int> $ok */
    private function command($socket, string $command, array $ok): void
    {
        fwrite($socket, $command . "\r\n");
        $this->expect($socket, $ok);
    }

    /** @param list<int> $ok */
    private function expect($socket, array $ok): void
    {
        $response = '';
        while (($line = fgets($socket, 515)) !== false) {
            $response .= $line;
            if (isset($line[3]) && $line[3] === ' ') {
                break;
            }
        }
        $code = (int) substr($response, 0, 3);
        if (!in_array($code, $ok, true)) {
            throw new RuntimeException('SMTP unexpected response: ' . trim($response));
        }
    }

    private function log(string $to, string $subject, string $body, ?string $replyTo): void
    {
        $logPath = dirname(__DIR__, 2) . '/storage/logs/mail.log';
        $dir = dirname($logPath);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $entry = date('c')
            . " TO: {$to}"
            . ($replyTo ? " REPLY-TO: {$replyTo}" : '')
            . " SUBJECT: {$subject}\n{$body}\n---\n";
        file_put_contents($logPath, $entry, FILE_APPEND);
    }

    private function formatAddress(string $email, string $name = ''): string
    {
        $email = $this->sanitizeEmail($email);
        $name = trim($name);
        if ($name === '') {
            return $email;
        }
        return $this->encodeHeader($name) . ' <' . $email . '>';
    }

    private function sanitizeEmail(string $email): string
    {
        $email = trim($email);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Invalid email address: ' . $email);
        }
        return $email;
    }

    private function sanitizeHeader(string $value): string
    {
        return str_replace(["\r", "\n"], '', $value);
    }

    private function encodeHeader(string $value): string
    {
        $value = $this->sanitizeHeader($value);
        if (preg_match('/[^\x20-\x7E]/', $value)) {
            return '=?UTF-8?B?' . base64_encode($value) . '?=';
        }
        return $value;
    }
}
