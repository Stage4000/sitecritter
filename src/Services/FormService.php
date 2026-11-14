<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use App\Http\Request;
use PDO;
use RuntimeException;

class FormService
{
    public const FIELD_LIMITS = ['name' => 255, 'email' => 255, 'phone' => 100, 'message' => 5000];
    public const INPUT_FORMAT_ERROR = 'Enter text in the form fields.';
    public const INPUT_LENGTH_ERROR = 'One or more fields are too long. Check the character limits in the form.';
    public const UNEXPECTED_FIELD_ERROR = 'This form could not be submitted.';

    public function __construct(private readonly Application $app)
    {
    }

    /** Standalone workspace, including sites not enrolled in the builder.
     * @return array<mixed>
     */
    public function workspace(int $customerId, int $serviceId, ?int $before = null, ?int $submissionId = null): array
    {
        if ($customerId < 1 || $serviceId < 1 || ($before !== null && $before < 1) || ($submissionId !== null && $submissionId < 1)) {
            throw new RuntimeException('Website messages are unavailable.');
        }
        $service = $this->app->services()->forCustomer($customerId, $serviceId);
        if (!$service || ($service['service_type'] ?? null) !== 'website_hosting'
            || !is_array($service['website'] ?? null)) {
            throw new RuntimeException('Website messages are unavailable.');
        }
        $websiteId = (int) $service['website']['id'];
        $sql = "SELECT m.id, m.submitted_name, m.submitted_email, m.submitted_phone,
                       m.submitted_message, m.created_at, p.title AS page_title,
                       d.id AS email_intent_id,d.state AS email_state,d.attempts AS email_attempts,d.updated_at AS email_updated_at,
                       d.config_revision,d.recipient
                FROM website_form_submissions m
                INNER JOIN website_pages p ON p.id=m.page_id AND p.website_id=m.website_id
                INNER JOIN websites w ON w.id=m.website_id
                INNER JOIN services s ON s.id=w.service_id
                LEFT JOIN form_delivery_intents d ON d.submission_id=m.id AND d.website_id=w.id AND d.service_id=s.id AND d.customer_id=s.customer_id
                WHERE s.id=:service AND s.customer_id=:customer AND w.id=:website
                  AND s.service_type='website_hosting'";
        if ($submissionId !== null) { $sql .= ' AND m.id=:submission'; }
        elseif ($before !== null) { $sql .= ' AND m.id<:before'; }
        $sql .= ' ORDER BY m.id DESC LIMIT ' . ($submissionId !== null ? '1' : '26');
        $query = $this->app->db()->pdo()->prepare($sql);
        $parameters = ['service'=>$serviceId, 'customer'=>$customerId, 'website'=>$websiteId];
        if ($submissionId !== null) { $parameters['submission']=$submissionId; }
        elseif ($before !== null) { $parameters['before']=$before; }
        foreach ($parameters as $key=>$value) { $query->bindValue($key, $value, PDO::PARAM_INT); }
        $query->execute();$messages = $query->fetchAll(PDO::FETCH_ASSOC);
        if ($submissionId !== null && $messages === []) { throw new RuntimeException('Website message is unavailable.'); }
        $deliverySettings=$this->app->formDelivery()->settingsForCustomer($customerId,$serviceId);
        foreach ($messages as &$entry) {
            $entry['email_state']=$entry['email_state']??'not_recorded';
            $entry['email_can_retry']=$this->app->formDelivery()->retryAllowed(['service_id'=>$serviceId,'customer_id'=>$customerId,'state'=>$entry['email_state'],'attempts'=>$entry['email_attempts'],'recipient'=>$entry['recipient'],'config_revision'=>$entry['config_revision']],$deliverySettings);
            unset($entry['recipient'],$entry['config_revision']);
        }
        unset($entry);
        $hasOlder = count($messages) > 25;
        if ($hasOlder) { array_pop($messages); }
        return ['service'=>['id'=>$serviceId, 'name'=>(string)$service['name']],
            'website'=>['id'=>$websiteId, 'name'=>(string)$service['website']['name']],
            'canEdit'=>BuilderEnrollmentPolicy::allows($service), 'messages'=>$messages, 'delivery_settings'=>$deliverySettings,
            'message'=>$submissionId !== null ? $messages[0] : null,
            'before'=>$before, 'nextBefore'=>$hasOlder ? (int)$messages[count($messages)-1]['id'] : null];
    }

    public function submit(int $websiteId, int $pageId, Request $request): string
    {
        $statement = $this->app->db()->pdo()->prepare(
            'SELECT wp.id, wp.title, w.service_id,
                    published_rev.content_json AS content_json
             FROM website_pages wp
             INNER JOIN websites w ON w.id = wp.website_id
             INNER JOIN services owner_service ON owner_service.id = w.service_id
             INNER JOIN website_page_revisions published_rev ON published_rev.id = wp.published_revision_id AND published_rev.page_id = wp.id
             WHERE wp.id = :page_id AND wp.website_id = :website_id
               AND w.publish_status = \'published\' AND wp.is_published = 1
             LIMIT 1'
        );
        $statement->execute([
            'page_id' => $pageId,
            'website_id' => $websiteId,
        ]);
        $page = $statement->fetch(PDO::FETCH_ASSOC);

        if (!$page) {
            throw new RuntimeException('Form target page was not found.');
        }

        $content = json_decode((string) $page['content_json'], true);
        if (!is_array($content) || !is_array($content['sections'] ?? null) || !array_is_list($content['sections'])) {
            throw new RuntimeException('This form is not available.');
        }
        $enabledForm = false;
        foreach ($content['sections'] as $section) {
            if (!is_array($section)) { throw new RuntimeException('This form is not available.'); }
            if (($section['type'] ?? null) === 'form' && !empty($section['enabled'])) { $enabledForm = true; }
        }
        if (!$enabledForm) { throw new RuntimeException('This form is not available.'); }

        $limit = (int) $this->app->config('security.form_requests_per_site_per_minute', 0);
        if ($limit > 0) {
            FormRequestLimit::reserve($this->app->db()->pdo(), $websiteId, $limit, time());
        }

        if ($request->input('contact_extra', '') !== '') {
            throw new RuntimeException(self::UNEXPECTED_FIELD_ERROR);
        }

        $fields = [];
        foreach (self::FIELD_LIMITS as $field => $limit) {
            $value = $request->input($field, '');
            if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
                throw new RuntimeException(self::INPUT_FORMAT_ERROR);
            }
            $value = trim($value);
            if (mb_strlen($value, 'UTF-8') > $limit) {
                throw new RuntimeException(self::INPUT_LENGTH_ERROR);
            }
            $fields[$field] = $value;
        }

        $name = $fields['name'];
        $email = strtolower($fields['email']);
        $phone = $fields['phone'];
        $message = $fields['message'];

        if ($name === '' || $email === '' || $message === '') {
            throw new RuntimeException('Name, email, and message are required.');
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Enter a valid email address.');
        }

        $successMessage = $this->successMessage((string) ($page['content_json'] ?? ''));
        $pdo = $this->app->db()->pdo();
        FormSubmissionTransaction::run($pdo, function () use ($pdo, $websiteId, $pageId, $name, $email, $phone, $message, $page): void {
            $insert = $pdo->prepare(
                'INSERT INTO website_form_submissions
                    (website_id, page_id, submitted_name, submitted_email, submitted_phone, submitted_message, created_at)
                 VALUES
                    (:website_id, :page_id, :submitted_name, :submitted_email, :submitted_phone, :submitted_message, NOW())'
            );
            $insert->execute([
                'website_id' => $websiteId,
                'page_id' => $pageId,
                'submitted_name' => $name,
                'submitted_email' => $email,
                'submitted_phone' => $phone ?: null,
                'submitted_message' => $message,
            ]);

            $submissionId = (int) $pdo->lastInsertId();

            $event = $pdo->prepare(
                'INSERT INTO service_events (service_id, event_type, message, created_at)
                 VALUES (:service_id, :event_type, :message, NOW())'
            );
            $event->execute([
                'service_id' => $page['service_id'],
                'event_type' => 'form_submission_received',
                'message' => 'New form submission received from ' . $name,
            ]);

            $this->app->formDelivery()->recordIntent($submissionId, $websiteId, (int)$page['service_id']);

            $this->app->audit()->log(null, 'form.submitted', 'website_form_submission', $submissionId, [
                'website_id' => $websiteId,
                'page_id' => $pageId,
                'email' => $email,
            ]);

        });

        return $successMessage;

    }

    /**
     * @return array<mixed>
     */
    public function recentForWebsite(int $websiteId, int $limit = 25): array
    {
        $statement = $this->app->db()->pdo()->prepare(
            'SELECT s.*, p.title AS page_title
             FROM website_form_submissions s
             INNER JOIN website_pages p ON p.id = s.page_id AND p.website_id = s.website_id
             WHERE s.website_id = :website_id
             ORDER BY s.id DESC
             LIMIT :limit'
        );
        $statement->bindValue('website_id', $websiteId, PDO::PARAM_INT);
        $statement->bindValue('limit', $limit, PDO::PARAM_INT);
        $statement->execute();

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    private function successMessage(string $contentJson): string
    {
        if ($contentJson === '') {
            return 'Thanks. Your submission was received.';
        }

        $content = json_decode($contentJson, true);

        if (!is_array($content)) {
            return 'Thanks. Your submission was received.';
        }

        foreach (($content['sections'] ?? []) as $section) {
            if (($section['type'] ?? null) === 'form' && !empty($section['success_message'])) {
                return (string) $section['success_message'];
            }
        }

        return 'Thanks. Your submission was received.';
    }
}
