<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Services\FormService;

final class ContactController extends BaseController
{
    public function contact(array $params, array $query, array $body): array
    {
        $errors = $this->validateContact($body);
        if ($errors) {
            http_response_code(422);
            return ['message' => 'Validation failed', 'errors' => $errors];
        }

        $service = new FormService($this->db());
        $service->store('contact', $body);

        return ['message' => 'Thank you for your message. We will be in touch soon.'];
    }

    public function productInquiry(array $params, array $query, array $body): array
    {
        $errors = $this->validateInquiry($body);
        if ($errors) {
            http_response_code(422);
            return ['message' => 'Validation failed', 'errors' => $errors];
        }

        $service = new FormService($this->db());
        $service->store('product_inquiry', $body, isset($body['product_id']) ? (int) $body['product_id'] : null);

        return ['message' => 'Thank you for your inquiry. We will respond shortly.'];
    }

    private function validateContact(array $body): array
    {
        $errors = $this->validateBaseFields($body);
        if (empty(trim($body['phone'] ?? ''))) {
            $errors['phone'] = ['Phone number is required'];
        }
        if (empty(trim($body['subject'] ?? ''))) {
            $errors['subject'] = ['Subject is required'];
        }
        $consent = $body['consent'] ?? false;
        if ($consent !== true && $consent !== 1 && $consent !== '1' && $consent !== 'true') {
            $errors['consent'] = ['Consent is required'];
        }
        return $errors;
    }

    private function validateInquiry(array $body): array
    {
        $errors = $this->validateBaseFields($body);
        if (empty(trim($body['product_title'] ?? '')) && empty($body['product_id'])) {
            $errors['product'] = ['Product information is required'];
        }
        if (empty(trim($body['phone'] ?? ''))) {
            $errors['phone'] = ['Phone is required'];
        }
        return $errors;
    }

    private function validateBaseFields(array $body): array
    {
        $errors = [];
        if (empty(trim($body['name'] ?? ''))) {
            $errors['name'] = ['Name is required'];
        }
        if (empty(trim($body['email'] ?? '')) || !filter_var($body['email'], FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = ['Valid email is required'];
        }
        if (empty(trim($body['message'] ?? ''))) {
            $errors['message'] = ['Message is required'];
        }
        return $errors;
    }
}
