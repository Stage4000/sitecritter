<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\CustomerSupportGrants;
use App\Services\WebmailAccess;
use App\Services\WebmailReader;
use App\Services\WebsiteMedia;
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
                    'actionContext' => $access->actionContext(), 'canSaveDraft' => $access->canSaveDraft,
                    'canDownload' => $access->canDownload,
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
        return $this->mailboxRequest($request, 'read');
    }

    /** @psalm-api */
    public function organize(#[\SensitiveParameter] Request $request): Response
    {
        return $this->mailboxRequest($request, 'organize');
    }

    /** @psalm-api */
    public function saveDraft(#[\SensitiveParameter] Request $request): Response
    {
        return $this->mailboxRequest($request, 'drafts');
    }

    /** @param 'read'|'organize'|'drafts' $mode */
    private function mailboxRequest(#[\SensitiveParameter] Request $request, string $mode): Response
    {
        $origin = $this->app->config('url');
        if ($request->method() !== 'POST' || !is_string($origin) || $request->header('Origin') !== rtrim($origin, '/')
            || $request->header('X-SiteCritter-Webmail') !== $mode
            || !CsrfToken::verifyInput($request->bodyInput('_csrf'))) {
            return self::result('expired', 403);
        }
        $password = self::text($request->bodyInput('password'));
        $folder = self::text($request->bodyInput('folder') ?? ($mode === 'organize' ? null : ''));
        $uid = self::number($request->bodyInput('uid'));
        $validity = self::number($request->bodyInput('validity'));
        if ($password === null || $password === '' || strlen($password) > 1024
            || preg_match('/[\x00-\x1f\x7f]/', $password) !== 0
            || $folder === null || !self::folder($folder) || $uid === null || $validity === null) {
            return self::result('invalid', 400);
        }
        try {
            $access = $this->access($request);
            if ($access === null || $request->bodyInput('address') !== $access->address) {
                return self::result('unavailable', 404);
            }
            if ($mode === 'drafts') {
                if ($uid !== 0 || $validity !== 0 || $folder !== '') return self::result('invalid', 400);
                return $this->appendDraft($request, $access, $password);
            }
            if ($mode === 'organize') {
                return $this->changeMessage($request, $access, $password, $uid, $validity, $folder);
            }
            return $this->readMailbox($request, $access, $password, $uid, $validity, $folder);
        } catch (Throwable) {
            return self::result(match ($mode) {
                'organize' => 'unconfirmed', 'drafts' => 'draft_unconfirmed', 'read' => 'offline',
            }, 503);
        }
    }

    private function authenticate(WebmailAccess $access, #[\SensitiveParameter] string $password): ?Response
    {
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
        return null;
    }

    private function appendDraft(
        #[\SensitiveParameter] Request $request,
        WebmailAccess $access,
        #[\SensitiveParameter] string $password,
    ): Response {
        $context = self::text($request->bodyInput('context'));
        if (!$access->canSaveDraft || $context === null || !hash_equals($access->actionContext(), $context)) {
            return self::result('expired', 403);
        }
        $to = self::text($request->bodyInput('to'));
        $cc = self::text($request->bodyInput('cc'));
        $subject = self::text($request->bodyInput('subject'));
        $body = self::text($request->bodyInput('body'));
        if ($to === null || strlen($to) > 254 || $cc === null || strlen($cc) > 2048
            || $subject === null || strlen($subject) > 1280 || $body === null || strlen($body) > 240000) {
            return self::result('invalid_draft', 400);
        }
        /** @var mixed $copies */
        $copies = json_decode($cc, false, 3);
        if (!is_array($copies) || !array_is_list($copies) || count($copies) > 5) {
            return self::result('invalid_draft', 400);
        }
        $addresses = [];
        /** @var mixed $copy */
        foreach ($copies as $copy) {
            if (!is_string($copy) || strlen($copy) > 254) return self::result('invalid_draft', 400);
            $addresses[] = $copy;
        }
        $denied = $this->authenticate($access, $password);
        if ($denied !== null) return $denied;
        if ($access != $this->access($request)) return self::result('expired', 403);
        $reply = $this->reader->saveDraft($access, $password, $to, $addresses, $subject, $body);
        if ($access != $this->access($request)) return self::result('expired', 403);
        $state = $reply['state'];
        if ($state === 'no_drafts' || $state === 'quota' || $state === 'invalid_draft') {
            return self::result($state, 422);
        }
        $label = self::text($reply['label'] ?? null);
        $folder = self::text($reply['folder'] ?? null);
        $uid = self::number($reply['uid'] ?? null);
        $validity = self::number($reply['validity'] ?? null);
        if ($state !== 'ok' || $label === null || $label === '' || $folder === null || $folder === ''
            || !self::folder($folder) || $uid === null || $uid === 0 || $validity === null || $validity === 0) {
            return self::result('draft_unconfirmed', 503);
        }
        return self::result('ok', 200, ['label' => $label, 'folder' => $folder, 'uid' => $uid, 'validity' => $validity]);
    }

    private function changeMessage(
        #[\SensitiveParameter] Request $request,
        WebmailAccess $access,
        #[\SensitiveParameter] string $password,
        int $uid,
        int $validity,
        string $folder,
    ): Response {
        $context = self::text($request->bodyInput('context'));
        if (!$access->canOrganize || $context === null || !hash_equals($access->actionContext(), $context)) {
            return self::result('expired', 403);
        }
        $action = self::text($request->bodyInput('action'));
        $destination = self::text($request->bodyInput('destination'));
        if ($uid === 0 || $validity === 0 || !in_array($action, ['read', 'unread', 'star', 'unstar', 'move'], true)
            || ($action === 'move' && ($destination === null || !self::folder($destination) || $destination === $folder))
            || ($action !== 'move' && $request->bodyInput('destination') !== null)) {
            return self::result('invalid', 400);
        }
        $denied = $this->authenticate($access, $password);
        if ($denied !== null) return $denied;
        if ($access != $this->access($request)) return self::result('expired', 403);
        $reply = $this->reader->organize($access, $password, $action, $uid, $validity, $folder, $destination);
        if ($access != $this->access($request)) return self::result('expired', 403);
        if ($reply['state'] === 'ok') {
            $receipt = ['uid' => $uid, 'validity' => $validity, 'action' => $action];
            foreach ($receipt + ['folder' => $folder, 'destination' => $destination] as $field => $expected) {
                if (!array_key_exists($field, $reply) || $reply[$field] !== $expected) {
                    return self::result('unconfirmed', 503);
                }
            }
            if ($action !== 'move') {
                if (!is_bool($reply['unread'] ?? null) || !is_bool($reply['starred'] ?? null)) {
                    return self::result('unconfirmed', 503);
                }
                $receipt += ['unread' => $reply['unread'], 'starred' => $reply['starred']];
            }
            return self::result('ok', 200, $receipt);
        }
        return match ($reply['state']) {
            'folder_changed' => self::result('folder_changed', 409),
            'changed' => self::result('changed', 409),
            'refused' => self::result('refused', 422),
            default => self::result('unconfirmed', 503),
        };
    }

    private static function folder(string $value): bool
    {
        return $value === '' || preg_match('/\A[a-f0-9]{64}\z/', $value) === 1;
    }

    private function readMailbox(
        #[\SensitiveParameter] Request $request,
        WebmailAccess $access,
        #[\SensitiveParameter] string $password,
        int $uid,
        int $validity,
        string $folder,
    ): Response {
        $view = self::text($request->bodyInput('view'));
        $search = self::text($request->bodyInput('search') ?? '');
        $field = self::text($request->bodyInput('field') ?? 'both');
        $before = self::number($request->bodyInput('before'));
        $attachment = self::text($request->bodyInput('attachment') ?? '');
        if ($view === 'attachment' && !$access->canDownload) return self::result('unavailable', 404);
        if ($attachment === null) return self::result('invalid', 400);
        if (!in_array($view, ['inbox', 'unread', 'starred', 'folders', 'attachment'], true)
            || ($view === 'attachment'
                ? ($uid === 0 || preg_match('/\A[a-f0-9]{64}\z/', $attachment) !== 1)
                : $attachment !== '')
            || $request->bodyInput('action') !== null
            || ($view === 'folders' && ($folder !== '' || $uid !== 0 || $before !== 0 || $validity !== 0 || $search !== ''))
            || !in_array($field, ['both', 'sender', 'subject'], true)) {
            return self::result('invalid', 400);
        }
        if ($before === null || ($uid > 0 && $before > 0)
            || (($uid > 0 || $before > 0) && $validity === 0)) {
            return self::result('invalid', 400);
        }
        if ($search === null || ($search === '' && $field !== 'both') || strlen($search) > 400
            || mb_strlen($search, 'UTF-8') > 100 || preg_match('/[\p{Cc}\x{202a}-\x{202e}\x{2066}-\x{2069}]/u', $search) !== 0
            || ($search !== '' && ($uid !== 0 || preg_match('/\S/u', $search) !== 1))) {
            return self::result('invalid', 400);
        }

        $denied = $this->authenticate($access, $password);
        if ($denied !== null) return $denied;
        $reply = $this->reader->read($access, $password, $view, $before, $uid, $validity, [
            'term' => trim($search), 'field' => $field,
        ], $folder, $attachment);
        // Account removal, hold, password rotation or reassignment can race a slow read.
        if ($access != $this->access($request)) return self::result('expired', 403);
        if ($view === 'attachment' && $reply['state'] === 'ok') {
            return self::download($reply, $attachment, $validity);
        }
        return match ($reply['state']) {
            'file_unavailable' => self::result('file_unavailable', 422),
            'ok' => self::result('ok', 200, array_intersect_key($reply, array_flip(['items', 'message', 'older', 'validity', 'folders', 'partial']))),
            'folder_changed' => self::result('folder_changed', 409),
            'search_unavailable' => self::result('search_unavailable', 422),
            'changed' => self::result('changed', 409),
            'large' => self::result('large', 413),
            default => self::result('offline', 503),
        };
    }

    /** @param array<string,mixed> $reply */
    private static function download(#[\SensitiveParameter] array $reply, string $attachment, int $validity): Response
    {
        $blocked = self::result('file_unavailable', 422);
        $encoded = $reply['content'] ?? null;
        $type = $reply['type'] ?? null;
        if (($reply['attachment'] ?? null) !== $attachment || ($reply['validity'] ?? null) !== $validity
            || !is_string($encoded) || !in_array($type, ['txt', 'jpg', 'png'], true)) {
            return $blocked;
        }
        $bytes = base64_decode($encoded, true);
        if (!is_string($bytes) || $bytes === '' || strlen($bytes) > 262144 || base64_encode($bytes) !== $encoded) {
            return $blocked;
        }
        if ($type === 'txt') {
            if (preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f-\x9f\x{202a}-\x{202e}\x{2066}-\x{2069}]/u', $bytes) !== 0) {
                return $blocked;
            }
        } else {
            try {
                if (WebsiteMedia::imageMime($bytes) !== ($type === 'jpg' ? 'image/jpeg' : 'image/png')) return $blocked;
            } catch (\DomainException) {
                return $blocked;
            }
            $size = @getimagesizefromstring($bytes);
            if (!$size || $size[0] > 8192 || $size[1] > 8192 || $size[0] * $size[1] > 16777216) return $blocked;
        }
        return self::result('ok', 200, [
            'attachment' => $attachment, 'type' => $type, 'content' => $encoded, 'validity' => $validity,
        ]);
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
