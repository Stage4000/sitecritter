<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\ForumPublicationConflict;
use App\Services\ForumPublicationService;
use App\Services\ForumPublicationUrls;
use App\Services\ForumPublicRenderer;
use DomainException;
use InvalidArgumentException;
use Throwable;

final class ForumPublicationController
{
    private const HEADERS = ['Cache-Control'=>'private, no-store, max-age=0', 'Referrer-Policy'=>'no-referrer', 'X-Robots-Tag'=>'noindex, nofollow'];

    public function __construct(private readonly Application $app) {}

    public function workspace(Request $request): Response
    {
        try { $scope = $this->scope($request); }
        catch (DomainException|InvalidArgumentException) { return $this->unavailable(404); }
        catch (Throwable) { return $this->unavailable(503); }
        $service = new ForumPublicationService($this->app);
        $selected = [];
        $context = null;
        $search = '';
        $before = null;
        $expected = 0;
        $notice = '';
        try {
            $post = $request->method() === 'POST';
            $input = fn (string $name): mixed => $post ? $request->bodyInput($name) : $request->input($name);
            if ($post) {
                $token = $request->bodyInput('_csrf');
                if (!is_string($token) || !verify_csrf($token)) { return $this->unavailable(403); }
            }
            $search = $this->search($input('q'));
            $before = $this->optionalId($input('before'));
            $selected = $this->ids($input('selected'));
            $action = $post ? $request->bodyInput('action') : null;
            if ($post && !in_array($action, ['browse', 'older', 'newest', 'clear', 'review', 'publish', 'withdraw'], true)) {
                throw new InvalidArgumentException();
            }
            if ($post && $action === 'withdraw') {
                $service->withdraw(...[...$scope, $this->revision($input('expected_revision')), $input('confirm_withdraw') === '1']);
                flash('success', 'Public discussions withdrawn. The saved private Forum is unchanged.');
                return $this->redirect($scope[1]);
            }
            if ($post && in_array($action, ['browse', 'older', 'newest', 'review'], true)) {
                $visible = $this->ids($input('visible'));
                $checked = $this->ids($input('checked'));
                $remove = $this->ids($input('remove'));
                if (array_diff($checked, $visible) !== [] || array_diff($remove, $selected) !== []) { throw new InvalidArgumentException(); }
                $merged = array_values(array_diff(array_unique([...array_diff($selected, $visible), ...$checked]), $remove));
                sort($merged, SORT_NUMERIC);
                if (count($merged) > 50) {
                    $notice = 'Choose up to 50 threads. The latest page choices were not applied; your previous selection is retained.';
                    $action = 'selection_limit';
                } else { $selected = $merged; }
                if ($action === 'older') { $before = $this->optionalId($input('next_before')); }
                elseif (in_array($action, ['browse', 'newest'], true)) { $before = null; }
            }
            if ($post && $action === 'clear') { $selected = []; }
            $context = $service->workspace(...[...$scope, $search, $before, $selected === [] && !$post && $input('selected') === null ? null : $selected]);
            $selected = array_values(array_map(static fn (array $entry): int => (int) $entry['id'], $context['selection']));
            $expected = $post ? $this->revision($input('expected_revision')) : (int) ($context['publication']['revision'] ?? 0);
            if ($post && $action === 'publish') {
                $fingerprint = $this->fingerprint($input('fingerprint'));
                $service->publish(...[...$scope, $selected, $expected, $fingerprint, $input('confirm_publish') === '1']);
                flash('success', 'Public discussions published. Later private edits stay private until you publish a new copy.');
                return $this->redirect($scope[1]);
            }
            if ($post && $action === 'review') {
                $review = $service->review(...[...$scope, $selected, $expected]);
                return $this->reviewPage($review, $search, $before);
            }
            if (!$post && $input('review') === '1') {
                $expected = $this->revision($input('expected_revision'));
                $review = $service->reviewRead(...[...$scope, $selected, $expected]);
                if (!hash_equals($review['fingerprint'], $this->fingerprint($input('fingerprint')))) { throw new ForumPublicationConflict(); }
                return $this->reviewPage($review, $search, $before);
            }
            return $this->chooser($context, $selected, $expected, $search, $before, $notice, false, $notice === '' ? 200 : 422);
        } catch (DomainException) { return $this->unavailable(404); }
        catch (Throwable $error) {
            $invalid = $error instanceof InvalidArgumentException;
            $conflict = $error instanceof ForumPublicationConflict;
            $status = $invalid ? 422 : ($conflict ? 409 : 503);
            $message = $invalid ? 'Check your selection and confirm the intended action. Choose between 1 and 50 eligible threads before reviewing.'
                : ($conflict ? 'This publication or its source discussions changed. Your selection is retained. Open a fresh selection copy and review the current content before publishing.'
                    : 'The outcome could not be confirmed. Your selection is retained. Compare a fresh saved copy before trying another publication action.');
            try {
                $context = $service->workspace(...[...$scope, $search, $before, $selected]);
                return $this->chooser($context, $selected, $expected, $search, $before, $message, !$invalid, $status);
            } catch (DomainException) { return $this->unavailable(404); }
            catch (Throwable) { return $this->unavailable($status); }
        }
    }

    public function preview(Request $request): Response
    {
        try {
            $scope = $this->scope($request);
            $ids = $this->ids($request->input('selected'));
            $revision = $this->revision($request->input('expected_revision'));
            $fingerprint = $this->fingerprint($request->input('fingerprint'));
            $review = (new ForumPublicationService($this->app))->reviewRead(...[...$scope, $ids, $revision]);
            if (!hash_equals($review['fingerprint'], $fingerprint)) { throw new ForumPublicationConflict(); }
            $screen = $request->input('screen') ?? 'index';
            if (!is_string($screen) || !in_array($screen, ['index', 'category', 'thread'], true)) { throw new DomainException(); }
            $id = $screen === 'index' ? null : $this->id($request->input('item'));
            $base = $this->path($scope[1]);
            $query = ['selected'=>$ids, 'expected_revision'=>$revision, 'fingerprint'=>$fingerprint, 'q'=>$this->search($request->input('q'))];
            $before = $this->optionalId($request->input('before'));
            if ($before !== null) { $query['before'] = $before; }
            $link = static function (string $kind, ?int $item = null) use ($base, $query): string {
                return $base . '/preview?' . http_build_query($query + ['screen'=>$kind] + ($item === null ? [] : ['item'=>$item]), '', '&', PHP_QUERY_RFC3986);
            };
            $back = $base . '?' . http_build_query($query + ['review'=>'1'], '', '&', PHP_QUERY_RFC3986);
            $html = (new ForumPublicRenderer())->render($review['snapshot'], $link, $screen, $id, ['backUrl'=>$back]);
            return new Response($html, 200, self::HEADERS + ['Content-Type'=>'text/html; charset=utf-8']);
        } catch (DomainException|InvalidArgumentException) { return $this->unavailable(404); }
        catch (ForumPublicationConflict) { return $this->unavailable(409); }
        catch (Throwable) { return $this->unavailable(503); }
    }

    /** @return array{int,int,int} */
    private function scope(Request $request): array
    {
        $user = $this->app->auth()->refreshUser();
        $roles = (array) ($user['roles'] ?? []);
        if (!in_array('customer', $roles, true) || array_intersect(['admin', 'support'], $roles) !== []) { throw new DomainException(); }
        return [$this->id($user['customer_id'] ?? null), $this->id($request->route('id')), $this->id($user['id'] ?? null)];
    }

    /**
     * @param array<mixed> $context
     * @param list<int> $selected
     */
    private function chooser(array $context, array $selected, int $expected, string $search, ?int $before, string $notice, bool $paused, int $status): Response
    {
        $base = $this->path((int) $context['service']['id']);
        $publication = $context['publication'];
        return $this->app->render('customer/forum-publication', $context + [
            'workspaceSection'=>'forum', 'workspaceForumEditor'=>true, 'selectedIds'=>$selected, 'expectedRevision'=>$expected,
            'publicationPath'=>$base, 'publicUrl'=>$publication === null ? null : ForumPublicationUrls::publicUrl($this->app->config('url'), $publication['key']),
            'search'=>$search, 'before'=>$before, 'notice'=>$notice, 'publicationPaused'=>$paused,
            'freshSelectionUrl'=>$base . '?' . http_build_query(['selected'=>$selected, 'q'=>$search] + ($before === null ? [] : ['before'=>$before]), '', '&', PHP_QUERY_RFC3986),
        ], $status)->withHeaders(self::HEADERS);
    }

    /** @param array<mixed> $review */
    private function reviewPage(array $review, string $search, ?int $before): Response
    {
        $base = $this->path((int) $review['service']['id']);
        $query = ['selected'=>$review['ids'], 'expected_revision'=>$review['expectedRevision'], 'fingerprint'=>$review['fingerprint'], 'q'=>$search];
        if ($before !== null) { $query['before'] = $before; }
        return $this->app->render('customer/forum-publication-review', $review + [
            'workspaceSection'=>'forum', 'workspaceForumEditor'=>true, 'publicationPath'=>$base,
            'search'=>$search, 'before'=>$before,
            'publicUrl'=>ForumPublicationUrls::publicUrl($this->app->config('url'), $review['publication']['key']),
            'previewUrl'=>$base . '/preview?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986),
            'selectionUrl'=>$base . '?' . http_build_query(['selected'=>$review['ids'], 'q'=>$search] + ($before === null ? [] : ['before'=>$before]), '', '&', PHP_QUERY_RFC3986),
        ])->withHeaders(self::HEADERS);
    }

    /** @return list<int> */
    private function ids(mixed $input): array
    {
        if ($input === null) { return []; }
        if (!is_array($input) || !array_is_list($input) || count($input) > 50) { throw new InvalidArgumentException(); }
        $ids = [];
        foreach ($input as $value) { $ids[] = $this->id($value); }
        if (count(array_unique($ids)) !== count($ids)) { throw new InvalidArgumentException(); }
        sort($ids, SORT_NUMERIC);
        return $ids;
    }

    private function id(mixed $value): int
    {
        if ((!is_int($value) && !is_string($value)) || preg_match('/\A[1-9][0-9]*\z/D', (string) $value) !== 1
            || filter_var($value, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) === false) { throw new InvalidArgumentException(); }
        return (int) $value;
    }

    private function revision(mixed $value): int
    {
        if ($value === 0 || $value === '0') { return 0; }
        return $this->id($value);
    }

    private function optionalId(mixed $value): ?int { return $value === null || $value === '' ? null : $this->id($value); }
    private function search(mixed $value): string
    {
        if ($value === null) { return ''; }
        if (!is_string($value) || strlen($value) > 480 || !mb_check_encoding($value, 'UTF-8') || mb_strlen($value, 'UTF-8') > 120) { throw new InvalidArgumentException(); }
        return trim($value);
    }
    private function fingerprint(mixed $value): string
    {
        if (!is_string($value) || preg_match('/\A[a-f0-9]{64}\z/D', $value) !== 1) { throw new InvalidArgumentException(); }
        return $value;
    }
    private function path(int $service): string { return '/services/' . $service . '/forum/publication'; }
    private function redirect(int $service): Response { return new Response('', 303, self::HEADERS + ['Location'=>$this->path($service)]); }
    private function unavailable(int $status): Response
    {
        return $this->app->render('customer/forum-unavailable', ['responseStatus'=>$status], $status)->withHeaders(self::HEADERS);
    }
}
