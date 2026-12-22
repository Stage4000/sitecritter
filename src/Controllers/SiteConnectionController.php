<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\PlatformSuperAdmin;
use App\Services\SiteConnectionException;
use App\Services\SiteConnectionService;
use App\Services\SiteConnectionSummary;
use DomainException;
use InvalidArgumentException;
use Throwable;

final class SiteConnectionController
{
    private const HEADERS = ['Cache-Control' => 'private, no-store, max-age=0', 'Referrer-Policy' => 'no-referrer', 'X-Robots-Tag' => 'noindex, nofollow'];

    public function __construct(private readonly Application $app, private readonly ?SiteConnectionService $connection = null) {}

    /** @psalm-api HTTP GET route registered in bootstrap/app.php. */
    public function workspace(Request $request): Response
    {
        if ($request->input('phone') !== null) {
            return $this->phoneAddress($request);
        }
        try {
            $scope = $this->scope($request);
            $reviewCheck = $request->input('review_check');
            if ($reviewCheck !== null) {
                $check = $this->number($reviewCheck, 1);
                $observation = $this->service()->savedObservation(...[...$scope, $check]);
                $historyUrl = null;
                if ($request->input('history') === '1') {
                    [$historyBefore, $historyCurrent] = $this->historySelection($request);
                    $historyQuery = ($historyBefore !== null ? ['before'=>$historyBefore] : [])
                        + ['history'=>1] + ($historyCurrent ? ['history_scope'=>'current'] : []);
                    $historyUrl = '/services/' . $scope[1] . '/connection?' . http_build_query($historyQuery) . '#connection-history';
                }
                $document = $this->app->view()->render('customer/site-connection-record', [
                    'recordServiceId' => $scope[1], 'recordCheckId' => $check,
                    'recordSummary' => SiteConnectionSummary::details($observation), 'recordHistoryUrl' => $historyUrl,
                ]);
                return new Response($document, 200, self::HEADERS + ['Content-Type' => 'text/html; charset=utf-8']);
            }
            $savedCheck = $request->input('summary_check');
            if ($savedCheck !== null) {
                $observation = $this->service()->savedObservation(...[...$scope, $this->number($savedCheck, 1)]);
                return $this->summaryResponse($observation);
            }
            if ($request->input('summary') === '1') {
                $latest = $this->service()->workspace(...$scope)['latest'];
                if ($latest === null) {
                    return $this->unavailable(404);
                }
                if (!is_string($latest['completedAt'] ?? null)) { return $this->unavailable(503); }
                return $this->summaryResponse($latest);
            }
            $compareCheck = $request->input('compare_check');
            if ($compareCheck !== null) {
                $earlier = $this->number($compareCheck, 1);
                [$before, $currentHistory] = $this->historySelection($request);
                $workspace = $this->service()->workspace(...[...$scope, $before, $currentHistory]);
                $latest = $workspace['latest']['id'] ?? null;
                if (!is_int($latest)) { return $this->unavailable(404); }
                $comparison = $this->service()->selectedComparison(...[...$scope, $latest, $earlier]);
                return $this->screen(array_replace($workspace, [
                    'comparison' => $comparison, 'comparisonSelected' => true,
                ]), historyOpen: true, historyBefore: $before);
            }
            [$before, $currentHistory] = $this->historySelection($request);
            return $this->screen($this->service()->workspace(...[...$scope, $before, $currentHistory]),
                historyOpen: $before !== null || $currentHistory || $request->input('history') === '1', historyBefore: $before);
        } catch (Throwable $error) {
            return $this->unavailable($this->status($error));
        }
    }

    private function phoneAddress(Request $request): Response
    {
        $headers = self::HEADERS + ['Content-Type' => 'application/json; charset=utf-8', 'X-Content-Type-Options' => 'nosniff'];
        if ($request->method() !== 'GET' || $request->all() !== ['phone' => '1']
            || $request->header('Accept') !== 'application/json') {
            return new Response('{}', 422, $headers);
        }
        try {
            $address = $this->service()->phoneAddress(...$this->scope($request));
            return new Response(json_encode($address, JSON_THROW_ON_ERROR), 200, $headers);
        } catch (Throwable $error) {
            return new Response('{}', $this->status($error), $headers);
        }
    }

    /** @return array{?int,bool} */
    private function historySelection(Request $request): array
    {
        return [
            $this->historyCursor($request->input('before')),
            match ($request->input('history_scope')) {
                null, '' => false,
                'current' => true,
                default => throw new InvalidArgumentException(),
            },
        ];
    }

    private function historyCursor(mixed $value): ?int
    {
        return $value === null || $value === '' ? null : $this->number($value, 1);
    }

    /** @param array<string,mixed> $observation */
    private function summaryResponse(array $observation): Response
    {
        $text = SiteConnectionSummary::text($observation);
        return new Response($text, 200, self::HEADERS + [
            'Content-Type' => 'text/plain; charset=utf-8', 'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'attachment; filename="sitecritter-connection-summary.txt"',
            'Content-Length' => (string) strlen($text),
        ]);
    }

    public function save(Request $request): Response
    {
        $scope = null;
        try {
            $scope = $this->scope($request);
            $csrf = $request->bodyInput('_csrf');
            if (!is_string($csrf) || !verify_csrf($csrf)) { return $this->unavailable(403); }
            $action = $request->bodyInput('action');
            if (!in_array($action, ['prepare', 'reset', 'check'], true)) { throw new InvalidArgumentException(); }
            $revision = $this->number($request->bodyInput('expected_revision'), 0);
            $binding = $this->hex($request->bodyInput('target_binding'), 64);
            $key = $this->hex($request->bodyInput('request_key'), 32);
            if ($action === 'check') {
                $receipt = $this->service()->check(...[...$scope, $revision, $binding, $this->hex($request->bodyInput('challenge_id'), 32), $key]);
                flash('info', $receipt['replayed'] ? 'This check request was already recorded. No new network check was run. Review the current state and check history.' : 'Connection check recorded. Review the separate results below.');
            } else {
                $receipt = $this->service()->prepare(...[...$scope, $revision, $binding, $key, $action === 'reset', $request->bodyInput('confirm_reset') === '1']);
                flash($receipt['replayed'] ? 'info' : 'success', $receipt['replayed'] ? 'This request was already recorded. The current verification file and connection state are shown below.' : ($action === 'reset' ? 'A new verification file is prepared. Replace the old file on your website before checking again.' : 'Verification file prepared. Download it and place it on this website before running a check.'));
            }
            return $this->app->redirect('/services/' . $scope[1] . '/connection', 303)->withHeaders(self::HEADERS);
        } catch (Throwable $error) {
            $status = $this->status($error);
            if ($scope !== null && in_array($status, [409, 422, 429, 503], true)) {
                try { return $this->screen($this->service()->workspace(...$scope), $status, $this->message($status), true); }
                catch (Throwable) { /* A failed fresh read must not expose stale identity or target data. */ }
            }
            return $this->unavailable($status);
        }
    }

    public function download(Request $request): Response
    {
        try {
            $scope = $this->scope($request);
            $file = $this->service()->download(...[...$scope, $this->hex($request->route('challengeId'), 32)]);
            if (!preg_match('/^sitecritter-connection-[a-f0-9]{32}\.txt$/D', $file['filename'])) { throw new InvalidArgumentException(); }
            return new Response($request->method() === 'HEAD' ? '' : $file['bytes'], 200, self::HEADERS + [
                'Content-Type' => 'text/plain; charset=utf-8', 'X-Content-Type-Options' => 'nosniff',
                'Content-Disposition' => 'attachment; filename="' . $file['filename'] . '"',
                'Content-Length' => (string) strlen($file['bytes']),
            ]);
        } catch (Throwable $error) {
            return $this->unavailable($this->status($error), $request->method() === 'HEAD');
        }
    }

    /** @return array{int,int,int} */
    private function scope(Request $request): array
    {
        $user = $this->app->auth()->refreshUser();
        if ($user === null || !self::canOfferWorkspace($user)) {
            throw new DomainException('', 403);
        }
        return [(int) $user['customer_id'], $this->number($request->route('id'), 1), (int) $user['id']];
    }

    /** @param array<mixed> $user */
    public static function canOfferWorkspace(array $user): bool
    {
        $roles = (array) ($user['roles'] ?? []);
        return PlatformSuperAdmin::isDirectSession() && in_array('customer', $roles, true)
            && array_intersect(['admin', 'support', 'support_agent'], $roles) === []
            && !empty($user['customer_id']) && !empty($user['id']) && (!isset($user['is_active']) || $user['is_active']);
    }

    private function number(mixed $value, int $minimum): int
    {
        if (!is_int($value) && (!is_string($value) || !preg_match('/^(?:0|[1-9][0-9]*)$/D', $value))) { throw new InvalidArgumentException(); }
        $number = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $minimum]]);
        if ($number === false) { throw new InvalidArgumentException(); }
        return $number;
    }

    private function hex(mixed $value, int $length): string
    {
        if (!is_string($value) || !preg_match('/^[a-f0-9]{' . $length . '}$/D', $value)) { throw new InvalidArgumentException(); }
        return $value;
    }

    private function service(): SiteConnectionService { return $this->connection ?? new SiteConnectionService($this->app); }

    /** @param array<array-key,mixed> $workspace */
    private function screen(array $workspace, int $status = 200, ?string $notice = null, bool $paused = false, bool $historyOpen = false, ?int $historyBefore = null): Response
    {
        return new Response($this->app->view()->render('customer/site-connection', ['connectionWorkspace' => $workspace, 'connectionNotice' => $notice, 'connectionPaused' => $paused, 'connectionHistoryOpen' => $historyOpen, 'connectionHistoryBefore' => $historyBefore]), $status, self::HEADERS + ['Content-Type' => 'text/html; charset=utf-8']);
    }

    private function unavailable(int $status, bool $head = false): Response
    {
        $body = $this->app->view()->render('customer/site-connection-unavailable', ['connectionStatus' => $status, 'connectionMessage' => $this->message($status)]);
        return new Response($head ? '' : $body, $status, self::HEADERS + ['Content-Type' => 'text/html; charset=utf-8', 'Content-Length' => (string) strlen($body), 'X-Content-Type-Options' => 'nosniff']);
    }

    private function status(Throwable $error): int
    {
        if ($error instanceof SiteConnectionException) { return in_array($error->getCode(), [403, 404, 409, 422, 429, 503], true) ? $error->getCode() : 503; }
        if ($error instanceof InvalidArgumentException) { return 422; }
        if ($error instanceof DomainException) { return $error->getCode() === 403 ? 403 : 404; }
        return 503;
    }

    private function message(int $status): string
    {
        return match ($status) {
            403 => 'Your current sign-in or session could not authorize this action. Sign in again before continuing.',
            404 => 'This website connection or verification file is unavailable for this account.',
            409 => 'The website target, verification file or check changed. Refresh the current state before continuing.',
            422 => 'This request could not be read. Refresh this page and use its current controls.',
            429 => 'Please wait before running another check. Refresh to see when checking is available.',
            default => 'The action could not be confirmed. Refresh and inspect recent checks before trying again.',
        };
    }
}
