<?php

declare(strict_types=1);

namespace App\View;

use App\Http\Response;
use App\Services\FormsDeliveryService;

/** A single owner-requested receipt. Never serialize the Forms workspace or alert recipient. */
final class FormMessageReader
{
    public const TYPE = 'application/vnd.sitecritter.inbox-reader+json';

    /** @param array<string,mixed> $context */
    public static function receipt(int $serviceId, int $revision, array $context): Response
    {
        $message = $context['message'] ?? null;
        if (!is_array($message)
            || ($context['messageMatchesList'] ?? null) !== true
            || !is_int($context['messagePagePosition'] ?? null)
            || (string)($message['inbox_revision'] ?? '') !== (string)$revision) {
            return self::unavailable(409);
        }

        $email = (string)$message['submitted_email'];
        $detail = [
            'service' => (string)$serviceId,
            'id' => (string)$message['id'],
            'revision' => (string)$revision,
            'name' => (string)$message['submitted_name'],
            'page' => (string)$message['page_title'],
            'received' => (string)$message['created_at'],
            'body' => (string)$message['submitted_message'],
            'email' => $email,
            'canReply' => filter_var($email, FILTER_VALIDATE_EMAIL) !== false,
            'phone' => trim((string)$message['submitted_phone']),
            'reviewed' => $message['inbox_reviewed_at'] !== null,
            'alert' => FormsDeliveryService::statusLabel((string)$message['email_state']),
        ];
        if (isset($message['choice_question'], $message['choice_answer'])) {
            $detail['question'] = (string) $message['choice_question'];
            $detail['answer'] = (string) $message['choice_answer'];
        }
        return self::respond(200, $detail);
    }

    public static function unavailable(int $status): Response
    {
        return self::respond($status, ['unavailable' => true]);
    }

    /** @param array<string,string|bool> $payload */
    private static function respond(int $status, array $payload): Response
    {
        return new Response(json_encode($payload, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE), $status, [
            'Content-Type' => self::TYPE . '; charset=utf-8',
            'Cache-Control' => 'private, no-store, max-age=0',
            'Vary' => 'Accept, X-SiteCritter-Revision',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }
}
