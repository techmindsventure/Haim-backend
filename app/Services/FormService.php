<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;

final class FormService
{
    public function __construct(private PDO $db) {}

    public function store(string $type, array $payload, ?int $productId = null): void
    {
        $now = date('c');
        $stmt = $this->db->prepare(
            'INSERT INTO form_submissions (type, product_id, payload, created_at) VALUES (?, ?, ?, ?)'
        );
        $stmt->execute([$type, $productId, json_encode($payload), $now]);
        $submissionId = (int) $this->db->lastInsertId();

        (new NotificationService($this->db))->createFromSubmission($submissionId, $type, $payload);

        $this->sendEmail($type, $payload);
    }

    private function sendEmail(string $type, array $payload): void
    {
        $to = (string) env('CONTACT_EMAIL', 'contact@primaveragallery.com');
        $replyTo = trim((string) ($payload['email'] ?? ''));
        if ($replyTo !== '' && !filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
            $replyTo = '';
        }

        $html = null;
        if ($type === 'product_inquiry') {
            $productTitle = trim((string) ($payload['product_title'] ?? 'Unknown product'));
            // Match WordPress Gravity Forms notification subject style.
            $subject = 'New submission for ' . $productTitle;
            $body = $this->buildProductInquiryBody($payload, $productTitle);
            $html = $this->buildProductInquiryHtml($payload, $productTitle);
        } else {
            $subject = 'Contact Form Submission';
            $body = $this->buildContactBody($payload);
        }

        try {
            (new MailService())->send($to, $subject, $body, $replyTo !== '' ? $replyTo : null, null, $html);
        } catch (Throwable $e) {
            // Keep the submission even if SMTP fails; admin notifications still exist.
            $logPath = dirname(__DIR__, 2) . '/storage/logs/mail.log';
            file_put_contents(
                $logPath,
                date('c') . " ERROR sending {$type}: " . $e->getMessage() . "\n",
                FILE_APPEND
            );
        }
    }

    private function buildProductInquiryBody(array $payload, string $productTitle): string
    {
        $lines = [
            $productTitle,
            '',
            'Name: ' . trim((string) ($payload['name'] ?? '')),
            'Email: ' . trim((string) ($payload['email'] ?? '')),
            'Phone: ' . trim((string) ($payload['phone'] ?? '')),
            'Address: ' . trim((string) ($payload['address'] ?? '')),
            '',
            'Message:',
            trim((string) ($payload['message'] ?? '')),
        ];

        if (!empty($payload['product_id'])) {
            $lines[] = '';
            $lines[] = 'Product ID: ' . $payload['product_id'];
            $url = $this->productPublicUrl($payload);
            if ($url !== '') {
                $lines[] = 'View on website: ' . $url;
            }
        }

        return implode("\n", $lines) . "\n";
    }

    private function buildProductInquiryHtml(array $payload, string $productTitle): string
    {
        $esc = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $rows = [
            $esc($productTitle),
            '',
            'Name: ' . $esc(trim((string) ($payload['name'] ?? ''))),
            'Email: ' . $esc(trim((string) ($payload['email'] ?? ''))),
            'Phone: ' . $esc(trim((string) ($payload['phone'] ?? ''))),
            'Address: ' . $esc(trim((string) ($payload['address'] ?? ''))),
            '',
            'Message:',
            nl2br($esc(trim((string) ($payload['message'] ?? '')))),
        ];

        $productBlock = '';
        if (!empty($payload['product_id'])) {
            $productId = $esc((string) $payload['product_id']);
            $url = $this->productPublicUrl($payload);
            $productBlock = '<p style="margin:16px 0 8px;">Product ID: ' . $productId . '</p>';
            if ($url !== '') {
                $safeUrl = $esc($url);
                $productBlock .=
                    '<p style="margin:0 0 12px;">' .
                    '<iframe src="' . $safeUrl . '" width="600" height="520" ' .
                    'style="width:100%;max-width:600px;height:520px;border:1px solid #ccc;background:#fff;" ' .
                    'title="' . $esc($productTitle) . '"></iframe>' .
                    '</p>' .
                    '<p style="margin:16px 0 0;">' .
                    '<a href="' . $safeUrl . '" target="_blank" rel="noopener noreferrer" ' .
                    'style="display:inline-block;background:#61ce70;color:#ffffff;text-decoration:none;' .
                    'font-family:Georgia,\'Playfair Display\',serif;font-size:15px;font-weight:600;' .
                    'padding:12px 24px;border-radius:5px;">View on website</a>' .
                    '</p>';
            }
        }

        $copy = '';
        foreach ($rows as $line) {
            $copy .= $line === '' ? '<br>' : '<div>' . $line . '</div>';
        }

        return '<!DOCTYPE html><html><body style="margin:0;padding:20px;font-family:Georgia,serif;font-size:16px;line-height:1.5;color:#111;">'
            . $copy
            . $productBlock
            . '</body></html>';
    }

    private function productPublicUrl(array $payload): string
    {
        $id = (int) ($payload['product_id'] ?? 0);
        if ($id <= 0) {
            return '';
        }

        $stmt = $this->db->prepare('SELECT slug FROM products WHERE id = ?');
        $stmt->execute([$id]);
        $slug = trim((string) ($stmt->fetchColumn() ?: ''));
        if ($slug === '') {
            return '';
        }

        $frontend = (string) env('FRONTEND_URL', '');
        if ($frontend === '') {
            $frontend = (string) env('NEXT_PUBLIC_SITE_URL', 'https://primaveragallery.com');
        }

        return rtrim($frontend, '/') . '/product/' . rawurlencode($slug);
    }

    private function buildContactBody(array $payload): string
    {
        $skip = ['captcha_pass' => true];
        $lines = ["New contact submission", ''];
        foreach ($payload as $key => $value) {
            if (isset($skip[$key])) {
                continue;
            }
            if (is_array($value) || is_object($value)) {
                $value = json_encode($value);
            }
            $lines[] = ucfirst(str_replace('_', ' ', (string) $key)) . ': ' . $value;
        }
        return implode("\n", $lines) . "\n";
    }
}
