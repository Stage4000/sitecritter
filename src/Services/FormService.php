<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use App\Http\Request;
use PDO;
use RuntimeException;

class FormService
{
    public function __construct(private readonly Application $app)
    {
    }

    public function submit(int $websiteId, int $pageId, Request $request): string
    {
        $statement = $this->app->db()->pdo()->prepare(
            'SELECT wp.id, wp.title, w.service_id,
                    COALESCE(published_rev.content_json, current_rev.content_json) AS content_json
             FROM website_pages wp
             INNER JOIN websites w ON w.id = wp.website_id
             LEFT JOIN website_page_revisions published_rev ON published_rev.id = wp.published_revision_id
             LEFT JOIN website_page_revisions current_rev ON current_rev.id = wp.current_revision_id
             WHERE wp.id = :page_id AND wp.website_id = :website_id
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

        $name = trim((string) $request->input('name'));
        $email = strtolower(trim((string) $request->input('email')));
        $phone = trim((string) $request->input('phone'));
        $message = trim((string) $request->input('message'));

        if ($name === '' || $email === '' || $message === '') {
            throw new RuntimeException('Name, email, and message are required.');
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Enter a valid email address.');
        }

        $insert = $this->app->db()->pdo()->prepare(
            'INSERT INTO website_form_submissions
                (website_id, page_id, submitted_name, submitted_email, submitted_phone, submitted_message, ip_address, user_agent, created_at)
             VALUES
                (:website_id, :page_id, :submitted_name, :submitted_email, :submitted_phone, :submitted_message, :ip_address, :user_agent, NOW())'
        );
        $insert->execute([
            'website_id' => $websiteId,
            'page_id' => $pageId,
            'submitted_name' => $name,
            'submitted_email' => $email,
            'submitted_phone' => $phone ?: null,
            'submitted_message' => $message,
            'ip_address' => (string) $request->input('_ip_address', $_SERVER['REMOTE_ADDR'] ?? ''),
            'user_agent' => (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''),
        ]);

        $submissionId = (int) $this->app->db()->pdo()->lastInsertId();

        $event = $this->app->db()->pdo()->prepare(
            'INSERT INTO service_events (service_id, event_type, message, created_at)
             VALUES (:service_id, :event_type, :message, NOW())'
        );
        $event->execute([
            'service_id' => $page['service_id'],
            'event_type' => 'form_submission_received',
            'message' => 'New form submission received from ' . $name,
        ]);

        $this->app->audit()->log(null, 'form.submitted', 'website_form_submission', $submissionId, [
            'website_id' => $websiteId,
            'page_id' => $pageId,
            'email' => $email,
        ]);

        return $this->successMessage((string) ($page['content_json'] ?? ''));
    }

    /**
     * @return array<mixed>
     */
    public function recentForWebsite(int $websiteId, int $limit = 25): array
    {
        $statement = $this->app->db()->pdo()->prepare(
            'SELECT s.*, p.title AS page_title
             FROM website_form_submissions s
             INNER JOIN website_pages p ON p.id = s.page_id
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
