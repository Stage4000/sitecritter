<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\CustomerSupportGrants;
use App\Services\WebmailAccess;
use App\Services\WebmailReader;
use App\Support\CsrfToken;
use Throwable;

final readonly class WebmailController
{
    private const PRIVATE_HEADERS = [
        'Cache-Control' => 'private, no-store',
        'Referrer-Policy' => 'no-referrer',
        'X-Content-Type-Options' => 'nosniff',
        'X-Robots-Tag' => 'noindex, nofollow',
        'Cross-Origin-Resource-Policy' => 'same-origin',
        'Cross-Origin-Opener-Policy' => 'same-origin',
        'Content-Security-Policy' => "default-src 'none'; script-src 'self'; style-src 'self'; connect-src 'self'; "
            . "frame-ancestors 'none'; base-uri 'none'; form-action 'none'",
    ];

    public function __construct(private Application $app, private WebmailReader $reader = new WebmailReader()) {}

    private function access(Request $request): ?WebmailAccess
    {
        $service = CustomerSupportGrants::id($request->route('id'));
        $mailbox = CustomerSupportGrants::id($request->route('mailboxId'));
        if ($service === null || $mailbox === null) return null;
        return WebmailAccess::current($this->app, $service, $mailbox);
    }

    /** @psalm-api */
    public function open(Request $request): Response
    {
        $headers = self::PRIVATE_HEADERS + ['Content-Type' => 'text/html; charset=utf-8'];
        try {
            $access = $this->access($request);
            if ($access !== null) {
                $html = $this->app->view()->renderStandalone('customer/webmail', [
                    'address' => $access->address, 'service' => $access->service, 'mailbox' => $access->mailbox,
                ]);
                return new Response($html, 200, $headers);
            }
        } catch (Throwable) {
            return new Response('Webmail is temporarily unavailable. <a href="/dashboard">Return to dashboard</a>', 503, $headers);
        }
        return new Response('Webmail is unavailable. <a href="/dashboard">Return to dashboard</a>', 404, $headers);
    }

    /** @psalm-api */
    public function read(#[\SensitiveParameter] Request $request): Response
    {
        $origin = $this->app->config('url');
        if ($request->method() !== 'POST' || !is_string($origin) || $request->header('Origin') !== rtrim($origin, '/')
            || $request->header('X-SiteCritter-Webmail') !== 'read'
            || !CsrfToken::verifyInput($request->bodyInput('_csrf'))) {
            return self::result('expired', 403);
        }
        $password = self::text($request->bodyInput('password'));
        $view = self::text($request->bodyInput('view'));
        $folder = self::text($request->bodyInput('folder') ?? '');
        $search = self::text($request->bodyInput('search') ?? '');
        $field = self::text($request->bodyInput('field') ?? 'both');
        $before = self::number($request->bodyInput('before'));
        $uid = self::number($request->bodyInput('uid'));
        $validity = self::number($request->bodyInput('validity'));
        if ($password === null || $password === '' || strlen($password) > 1024
            || preg_match('/[\x00-\x1f\x7f]/', $password) !== 0) {
            return self::result('invalid', 400);
        }
        if (!in_array($view, ['inbox', 'unread', 'starred', 'folders'], true)
            || $folder === null || ($folder !== '' && preg_match('/\A[a-f0-9]{64}\z/', $folder) !== 1)
            || ($view === 'folders' && ($folder !== '' || $uid !== 0 || $before !== 0 || $validity !== 0 || $search !== ''))
            || !in_array($field, ['both', 'sender', 'subject'], true)) {
            return self::result('invalid', 400);
        }
        if ($uid === null || $before === null || $validity === null || ($uid > 0 && $before > 0)
            || (($uid > 0 || $before > 0) && $validity === 0)) {
            return self::result('invalid', 400);
        }
        if ($search === null || ($search === '' && $field !== 'both') || strlen($search) > 400
            || mb_strlen($search, 'UTF-8') > 100 || preg_match('/[\p{Cc}\x{202a}-\x{202e}\x{2066}-\x{2069}]/u', $search) !== 0
            || ($search !== '' && ($uid !== 0 || preg_match('/\S/u', $search) !== 1))) {
            return self::result('invalid', 400);
        }

        try {
            $access = $this->access($request);
            if ($access === null || $request->bodyInput('address') !== $access->address) {
                return self::result('unavailable', 404);
            }
            $scope = 'mailbox-' . $access->mailbox;
            $limit = $this->app->rateLimiter();
            if (!$limit->admit('webmail-reads', ['actor-' . $access->actor], 60, 60, 60)
                || !$limit->admit('webmail-login', [$scope], 6, 900, 900)) {
                return self::result('limited', 429);
            }
            if (!$access->authenticates($this->app, $password)) {
                return self::result('locked', 401);
            }
            $limit->clear('webmail-login', $scope);
            $reply = $this->reader->read($access, $password, $view, $before, $uid, $validity, [
                'term' => trim($search), 'field' => $field,
            ], $folder);
            // Account removal, hold, password rotation or reassignment can race a slow read.
            if ($access != $this->access($request)) return self::result('expired', 403);
            return match ($reply['state']) {
                'ok' => self::result('ok', 200, array_intersect_key($reply, array_flip(['items', 'message', 'older', 'validity', 'folders', 'partial']))),
                'folder_changed' => self::result('folder_changed', 409),
                'search_unavailable' => self::result('search_unavailable', 422),
                'changed' => self::result('changed', 409),
                'large' => self::result('large', 413),
                default => self::result('offline', 503),
            };
        } catch (Throwable) {
            return self::result('offline', 503);
        }
    }

    private static function text(#[\SensitiveParameter] mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }

    private static function number(mixed $value): ?int
    {
        if ($value === null || $value === '0' || $value === 0) return 0;
        $number = CustomerSupportGrants::id($value);
        return $number !== null && $number <= 4294967295 ? $number : null;
    }

    /** @param array<string,mixed> $data */
    private static function result(string $state, int $status, array $data = []): Response
    {
        return new Response(json_encode(['state' => $state] + $data, JSON_THROW_ON_ERROR | JSON_HEX_TAG),
            $status, self::PRIVATE_HEADERS + ['Content-Type' => 'application/json; charset=utf-8']);
    }
}
