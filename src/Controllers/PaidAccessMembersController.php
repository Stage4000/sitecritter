<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Support\CsrfToken;
use App\Support\FlashMessages;
use App\Services\PaidAccessMemberWorkspace;
use DomainException;
use InvalidArgumentException;
use Throwable;

/** Guided manual access; all authority and durable effects remain in the facade. */
final class PaidAccessMembersController
{
    private const HEADERS = ['Cache-Control' => 'private, no-store, max-age=0', 'Referrer-Policy' => 'no-referrer', 'X-Content-Type-Options' => 'nosniff', 'X-Robots-Tag' => 'noindex, nofollow'];

    public function __construct(private readonly Application $app) {}

    public function directory(Request $request): Response
    {
        $scope = null;
        $submitted = [];
        try {
            $scope = $this->scope($request);
            if ($request->method() === 'POST') {
                $this->csrf($request);
                if ($request->bodyInput('action') !== 'create') { throw new InvalidArgumentException(); }
                $submitted = ['action' => 'create', 'name' => $this->text($request->bodyInput('name'), 480),
                    'site_token' => $this->hex($request->bodyInput('site_token'), 64), 'operation' => $this->hex($request->bodyInput('operation'), 32)];
                $result = $this->service()->createMember(...[...$scope, $submitted['name'], $submitted['site_token'], $submitted['operation']]);
                return $this->saved($scope[1], (int) $result['receipt']['memberId'], $result['replayed']);
            }
            return $this->screen('index', $this->service()->directory(...[...$scope, ['search' => $request->input('q', ''), 'state' => $request->input('state', 'active')], $this->cursor($request->input('before'))]));
        } catch (Throwable $error) {
            $status = $this->status($error);
            if ($scope !== null && $submitted !== []) {
                try {
                    $context = $this->service()->directory(...$scope);
                    if ($status === 503) { return $this->recover($context, $submitted, $status, 'Member creation was not confirmed. Retrying this exact request checks its saved receipt and does not add another member.'); }
                    return $this->screen('index', $context, $status, ['notice' => $this->message($status), 'submitted' => $submitted]);
                } catch (Throwable) { /* Never display retained identity after a failed fresh read. */ }
            }
            return $this->unavailable($status);
        }
    }

    public function detail(Request $request): Response
    {
        try {
            $scope = $this->scope($request);
            return $this->screen('detail', $this->service()->detail(...[...$scope, $this->member($request),
                $this->stringCursor($request->input('before')), $this->text($request->input('q') ?? '', 120)]));
        } catch (Throwable $error) { return $this->unavailable($this->status($error)); }
    }

    public function access(Request $request): Response
    {
        $scope = null;
        $changes = [];
        $submitted = [];
        $search = '';
        $before = null;
        try {
            $scope = $this->scope($request);
            $member = $this->member($request);
            if ($request->method() === 'GET') {
                return $this->screen('choices', $this->service()->choices(...[...$scope, $member, [], $this->text($request->input('q', ''), 480), $this->stringCursor($request->input('before'))]));
            }
            $this->csrf($request);
            $search = $this->text($request->bodyInput('q') ?? '', 480);
            $before = $this->stringCursor($request->bodyInput('before'));
            $changes = $this->changes($request);
            $action = $request->bodyInput('action') ?? ($request->bodyInput('browse_fallback') === '1' ? 'browse' : null);
            if ($action === 'confirm') {
                $submitted = ['action' => 'confirm', 'changes' => $changes, 'q' => $search, 'before' => $before ?? '',
                    'fingerprint' => $this->hex($request->bodyInput('fingerprint'), 64), 'operation' => $this->hex($request->bodyInput('operation'), 32), 'confirmed' => $request->bodyInput('confirmed') === '1' ? '1' : '0'];
                $result = $this->service()->confirm(...[...$scope, $member, $changes, $submitted['fingerprint'], $submitted['operation'], $submitted['confirmed'] === '1']);
                return $this->saved($scope[1], $member, $result['replayed']);
            }
            if (!in_array($action, ['browse', 'review'], true)) { throw new InvalidArgumentException(); }
            if ($action === 'review' && $request->bodyInput('drop') === null) {
                return $this->screen('review', $this->service()->review(...[...$scope, $member, $changes]), extra: ['search' => $search, 'before' => $before]);
            }
            return $this->screen('choices', $this->service()->choices(...[...$scope, $member, $changes, $search, $before]));
        } catch (Throwable $error) {
            $status = $this->status($error);
            if ($scope !== null && in_array($status, [409, 422, 503], true)) {
                try {
                    if ($error instanceof InvalidArgumentException && $error->getMessage() === 'selection_limit') {
                        $previous = $request->bodyInput('changes') ?? [];
                        if (!is_array($previous) || count($previous) > 50) { throw new InvalidArgumentException(); }
                        $retained = array_map(fn (mixed $row): array => $this->change($row), array_values($previous));
                        return $this->screen('choices', $this->service()->choices(...[...$scope, $this->member($request), $retained, $search, $before]), 422, ['notice' => 'Choose up to 50 changes. Your previous choices remain; the extra selections were not added.']);
                    }
                    $context = $this->service()->detail(...[...$scope, $this->member($request)]);
                    if ($status === 503 && $submitted !== []) { return $this->recover($context, $submitted, $status); }
                    return $this->screen('recovery', $context, $status, ['notice' => $this->message($status), 'retainedChanges' => $changes, 'search' => $search, 'before' => $before]);
                } catch (Throwable) { /* No stale scope fallback. */ }
            }
            return $this->unavailable($status);
        }
    }

    public function code(Request $request): Response { return $this->sensitive($request, false); }
    public function remove(Request $request): Response { return $this->sensitive($request, true); }

    private function sensitive(Request $request, bool $remove): Response
    {
        $scope = null;
        $submitted = [];
        try {
            $scope = $this->scope($request);
            $member = $this->member($request);
            if ($request->method() === 'POST') {
                $this->csrf($request);
                $action = $remove ? 'remove' : 'issue_code';
                if ($request->bodyInput('action') !== $action) { throw new InvalidArgumentException(); }
                $submitted = ['action' => $action, 'fingerprint' => $this->hex($request->bodyInput('fingerprint'), 64),
                    'operation' => $this->hex($request->bodyInput('operation'), 32), 'confirmed' => $request->bodyInput('confirmed') === '1' ? '1' : '0'];
                if ($remove) {
                    $result = $this->service()->revokeMember(...[...$scope, $member, $submitted['fingerprint'], $submitted['operation'], $submitted['confirmed'] === '1']);
                    return $this->saved($scope[1], $member, $result['replayed']);
                }
                $result = $this->service()->issueCode(...[...$scope, $member, $submitted['fingerprint'], $submitted['operation'], $submitted['confirmed'] === '1']);
                return $this->screen('code', $this->service()->detail(...[...$scope, $member]), extra: ['codeResult' => $result]);
            }
            $context = $remove ? $this->service()->revokeReview(...[...$scope, $member]) : $this->service()->codeReview(...[...$scope, $member]);
            return $this->screen($remove ? 'remove' : 'code', $context);
        } catch (Throwable $error) {
            $status = $this->status($error);
            if ($scope !== null && in_array($status, [409, 422, 503], true)) {
                try {
                    $context = $this->service()->detail(...[...$scope, $this->member($request)]);
                    if ($status === 503 && $submitted !== []) { return $this->recover($context, $submitted, $status); }
                    return $this->screen('recovery', $context, $status, ['notice' => $this->message($status), 'retryPath' => $remove ? 'remove' : 'code']);
                } catch (Throwable) { /* Fresh authority is required even for recovery. */ }
            }
            return $this->unavailable($status);
        }
    }

    /** @return array{int,int,int} */
    private function scope(Request $request): array
    {
        $user = $this->app->auth()->refreshUser();
        $roles = (array) ($user['roles'] ?? []);
        if ($user === null || !in_array('customer', $roles, true) || in_array('admin', $roles, true)) { throw new DomainException('', 403); }
        return [$this->number($user['customer_id'] ?? null), $this->number($request->route('id')), $this->number($user['id'] ?? null)];
    }

    private function member(Request $request): int { return $this->number($request->route('memberId')); }
    private function service(): PaidAccessMemberWorkspace { return $this->app->paidAccessMembers(); }
    private function csrf(Request $request): void
    {
        $token = $request->bodyInput('_csrf');
        if (!is_string($token) || !CsrfToken::verify($token)) { throw new DomainException('', 403); }
    }

    private function number(mixed $value, int $minimum = 1): int
    {
        if (!is_int($value) && (!is_string($value) || !preg_match('/^(?:0|[1-9][0-9]*)$/D', $value))) { throw new InvalidArgumentException(); }
        $number = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $minimum]]);
        if ($number === false) { throw new InvalidArgumentException(); }
        return $number;
    }
    private function cursor(mixed $value): ?int { return $value === null || $value === '' ? null : $this->number($value); }
    private function stringCursor(mixed $value): ?string { return $value === null || $value === '' ? null : $this->text($value, 100); }
    private function text(mixed $value, int $max): string
    {
        if (!is_string($value) || strlen($value) > $max || !mb_check_encoding($value, 'UTF-8')) { throw new InvalidArgumentException(); }
        return $value;
    }
    private function hex(mixed $value, int $length): string
    {
        if (!is_string($value) || !preg_match('/^[a-f0-9]{' . $length . '}$/D', $value)) { throw new InvalidArgumentException(); }
        return $value;
    }

    /** @return list<array{kind:string,id:int,generation:int,action:string,days:int,revision:?int}> */
    private function changes(Request $request): array
    {
        $retained = $request->bodyInput('changes') ?? [];
        $rows = $request->bodyInput('rows') ?? [];
        $picked = $request->bodyInput('picked') ?? [];
        if (!is_array($retained) || !is_array($rows) || !is_array($picked) || count($retained) > 50 || count($rows) > 20 || count($picked) > 20) { throw new InvalidArgumentException(); }
        $visible = array_keys($rows);
        $all = [];
        foreach ($retained as $change) {
            $item = $this->change($change);
            $key = $item['kind'] . ':' . $item['id'] . ($item['kind'] === 'page' ? ':' . $item['generation'] : '');
            if (!in_array($key, $visible, true)) { $all[] = $item; }
        }
        foreach ($picked as $key) {
            if (!is_string($key) || !isset($rows[$key])) { throw new InvalidArgumentException(); }
            $all[] = $this->change($rows[$key]);
        }
        $drop = $request->bodyInput('drop');
        if ($drop !== null) {
            if (!is_string($drop)) { throw new InvalidArgumentException(); }
            $all = array_values(array_filter($all, static fn (array $c): bool => $c['kind'] . ':' . $c['id'] . ($c['kind'] === 'page' ? ':' . $c['generation'] : '') !== $drop));
        }
        if (count($all) > 50) { throw new InvalidArgumentException('selection_limit'); }
        return $all;
    }

    /** @return array{kind:string,id:int,generation:int,action:string,days:int,revision:?int} */
    private function change(mixed $row): array
    {
        if (!is_array($row) || !in_array($row['kind'] ?? null, ['page', 'pdf'], true) || !in_array($row['action'] ?? null, ['grant', 'restore', 'revoke'], true)) { throw new InvalidArgumentException(); }
        return ['kind' => $row['kind'], 'id' => $this->number($row['id'] ?? null), 'generation' => $this->number($row['generation'] ?? null, 0),
            'action' => $row['action'], 'days' => $this->number($row['days'] ?? null, 0), 'revision' => ($row['revision'] ?? '') === '' ? null : $this->number($row['revision'])];
    }

    /**
     * @param array<string,mixed> $context
     * @param array<string,mixed> $extra
     */
    private function screen(string $view, array $context, int $status = 200, array $extra = []): Response
    {
        $service = (int) $context['service']['id'];
        $base = '/services/' . $service . '/paid-access';
        $portal = $context['portalKey'] ?? null;
        $portalUrl = null;
        $configured = $this->app->config('url');
        if (is_string($configured) && is_string($portal) && preg_match('/^[a-f0-9]{32}$/D', $portal)) {
            $parts = parse_url($configured);
            if (is_array($parts) && !isset($parts['user']) && !isset($parts['pass']) && isset($parts['host']) && (!isset($parts['path']) || in_array($parts['path'], ['', '/'], true)) && !isset($parts['query']) && !isset($parts['fragment']) && (($parts['scheme'] ?? '') === 'https' || (($parts['scheme'] ?? '') === 'http' && in_array($parts['host'], ['localhost', '127.0.0.1', '[::1]'], true)))) {
                $portalUrl = rtrim($configured, '/') . '/my-access/' . $portal;
            }
        }
        $data = ['pm' => $context, 'pmBase' => $base, 'pmPath' => $base . '/members' . (isset($context['member']) ? '/' . (int) $context['member']['id'] : ''),
            'pmPortalUrl' => $portalUrl, 'pmBackToMember' => $view !== 'detail', 'pmOperation' => bin2hex(random_bytes(16)), 'workspaceSection' => 'paid-access', 'service' => $context['service'], 'website' => $context['website'], 'canEdit' => true] + $extra;
        $template = $view === 'index' ? 'paid-members-index' : 'paid-member-' . $view;
        return new Response($this->app->view()->render('customer/' . $template, $data), $status, self::HEADERS + ['Content-Type' => 'text/html; charset=utf-8']);
    }

    /**
     * @param array<string,mixed> $context
     * @param array<string,mixed> $submitted
     */
    private function recover(array $context, array $submitted, int $status, ?string $notice = null): Response
    {
        return $this->screen('recovery', $context, $status, ['submitted' => $submitted, 'notice' => $notice ?? 'The change was not confirmed. Check the current member in a new tab, then retry this exact request to inspect its saved receipt. It will not repeat a saved operation.']);
    }
    private function saved(int $service, int $member, bool $replayed): Response
    {
        FlashMessages::add('info', $replayed ? 'This request was already recorded. The current member state is shown below.' : 'Change recorded. Review the current member access below.');
        return new Response('', 303, self::HEADERS + ['Location' => '/services/' . $service . '/paid-access/members/' . $member]);
    }
    private function unavailable(int $status): Response
    {
        return new Response($this->app->view()->render('customer/paid-members-unavailable', ['notice' => $this->message($status)]), $status, self::HEADERS + ['Content-Type' => 'text/html; charset=utf-8']);
    }
    private function status(Throwable $error): int
    {
        if ($error instanceof InvalidArgumentException) { return 422; }
        if ($error instanceof DomainException) { return in_array($error->getCode(), [403, 404, 409, 422], true) ? $error->getCode() : 422; }
        return 503;
    }
    private function message(int $status): string
    {
        return match ($status) {
            403 => 'Your current sign-in could not authorize this page. Sign in again before continuing.',
            404 => 'This member workspace is unavailable for this account or website.',
            409 => 'The member, access or published content changed. Review the current state before making a new request.',
            422 => 'Choose valid items and confirm the requested action. No new change was confirmed.',
            default => 'We could not confirm the current member state. Reopen this workspace before continuing.',
        };
    }
}
