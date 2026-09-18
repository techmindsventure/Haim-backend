<?php

declare(strict_types=1);

namespace App\Services;

use PDO;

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
        $to = env('CONTACT_EMAIL', 'contact@primaveragallery.com');
        $subject = $type === 'product_inquiry'
            ? 'Product Inquiry: ' . ($payload['product_title'] ?? 'Unknown')
            : 'Contact Form Submission';

        $body = "New $type submission\n\n";
        foreach ($payload as $key => $value) {
            $body .= ucfirst(str_replace('_', ' ', $key)) . ": $value\n";
        }

        $logPath = dirname(__DIR__, 2) . '/storage/logs/mail.log';
        $dir = dirname($logPath);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        file_put_contents($logPath, date('c') . " TO: $to SUBJECT: $subject\n$body\n---\n", FILE_APPEND);

        if (env('MAIL_MAILER') !== 'log' && function_exists('mail')) {
            @mail($to, $subject, $body, 'From: ' . env('MAIL_FROM_ADDRESS', $to));
        }
    }
}
