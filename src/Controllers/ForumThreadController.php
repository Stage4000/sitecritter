<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Support\FlashMessages;
use App\Services\ForumCategoryFilters;
use App\Services\ForumThreadChangeNotice;
use App\Services\ForumThreadConflict;
use App\Services\ForumThreadConflictReason;
use App\Services\ForumWritePermissionChanged;
use DomainException;
use InvalidArgumentException;
use Throwable;

/**
 * Routed forum inbox, editor, and follow-up actions.
 * @psalm-api
 */
final class ForumThreadController
{
    public function __construct(private readonly Application $app)
    {
    }

    public function index(Request $request): Response
    {
        return $this->workspace($request, 'list');
    }

    public function create(Request $request): Response
    {
        return $this->workspace($request, 'new');
    }

    public function thread(Request $request): Response
    {
        if(($request->method()==='GET' && $request->input('view')==='versions')
            || ($request->method()==='POST' && in_array($request->bodyInput('action'),['review-version','restore-version'],true))) {
            return (new ForumThreadVersionsController($this->app))->workspace($request);
        }
        return $this->workspace($request, 'edit');
    }

    public function move(Request $request): Response
    {
        return $this->workspace($request, 'move');
    }

    private function workspace(Request $request, string $screen): Response
    {
        try {
            $user = $this->app->auth()->refreshUser();
            if ($user === null) {
                return $this->app->redirect('/login');
            }
            $roles = (array) ($user['roles'] ?? []);
            if (in_array('admin', $roles, true)) {
                return $this->app->redirect('/admin');
            }
            if (!in_array('customer', $roles, true)) {
                return $this->unavailable(404);
            }

            $customerId = $this->id($user['customer_id'] ?? null);
            $serviceId = $this->id($request->route('id'));
            $categoryId = match ($screen) {
                'new' => $this->id($request->route('categoryId')),
                'list' => $this->optionalId($request->input('category')),
                default => null,
            };
            $threadId = in_array($screen, ['edit', 'move'], true) ? $this->id($request->route('threadId')) : null;
            $returnScope = $screen === 'edit' && ($request->method() === 'GET' || in_array($request->bodyInput('action'), ['finish-followup','reopen-followup'], true))
                ? self::returnScope($request->input('from')) : null;
            $returnFromList = $returnScope !== null;
            $rawSearch = $screen === 'list' || $returnFromList ? $request->input('q') : null;
            $search = is_string($rawSearch) && strlen($rawSearch) <= 480 && mb_check_encoding($rawSearch, 'UTF-8') ? trim($rawSearch) : '';
            $searchInvalid = $rawSearch !== null && (!is_string($rawSearch) || strlen($rawSearch) > 480
                || !mb_check_encoding($rawSearch, 'UTF-8') || mb_strlen($search, 'UTF-8') > 120);
            if ($searchInvalid) { $search = ''; }
            $rawLock = $screen === 'list' || $returnFromList ? $request->input('lock') : null;
            $lockInvalid = $rawLock !== null && !in_array($rawLock, ['', 'locked', 'unlocked'], true);
            $lockFilter = !$lockInvalid && is_string($rawLock) ? $rawLock : '';
            [$followup, $followupInvalid] = self::followupFilter($screen === 'list' || $returnFromList ? $request->input('follow_up') : null);
            $filterInvalid = $searchInvalid || $lockInvalid || $followupInvalid;
            $threads = $this->app->forumThreads();
            $context = $threads->workspace($customerId, $serviceId, $categoryId, $threadId,
                $screen === 'list' && !$filterInvalid ? $this->optionalId($request->input('before')) : null,
                $screen === 'list' ? $search : '', $screen === 'list' && !$filterInvalid ? $lockFilter : '',
                $screen === 'list' && !$filterInvalid ? $followup : '');
            $context += ['workspaceSection' => 'forum', 'workspaceForumEditor' => true];

            if ($screen === 'list') {
                $directory = $this->app->forumCategories()->workspace($customerId, $serviceId);
                $context['threadCategoryLinks'] = $directory['categories'];
                $context['threadCategoryLinksMore'] = $directory['nextBefore'] !== null;
                return $this->app->render('customer/forum-threads', $context + ['threadSearch' => $search, 'threadSearchInvalid' => $searchInvalid,
                    'threadLockFilter'=>$lockFilter, 'threadLockFilterInvalid'=>$lockInvalid,
                    'threadFollowupFilter'=>$followup,'threadFollowupInvalid'=>$followupInvalid],
                    $filterInvalid ? 422 : 200);
            }
            if ($returnFromList && !$filterInvalid) {
                // Use only authorized scope, bounded search and a positive internal list cursor.
                $cursor = filter_var($request->input('before'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if ($search !== '' || $cursor !== false || $lockFilter !== '' || $followup !== '') {
                    $query = array_filter([
                        'category' => $returnScope === 'category' ? (int) $context['category']['id'] : null,
                        'q' => $search !== '' ? $search : null,
                        'lock' => $lockFilter !== '' ? $lockFilter : null,
                        'before' => $cursor !== false ? $cursor : null,
                        'follow_up' => $followup !== '' ? $followup : null,
                    ], static fn (mixed $value): bool => $value !== null);
                    $context['threadResultsPath'] = '/services/' . $serviceId . '/forum/threads?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
                    unset($query['category']);
                    $context['followupReturnQuery'] = http_build_query(['from'=>$returnScope] + $query,'','&',PHP_QUERY_RFC3986);
                }
            }
            $moveFilters = null;
            if ($screen === 'move' && $threadId !== null) {
                $moveFilters = ForumCategoryFilters::fromInput($request->input('q'), null, $request->input('before'));
                $context['destinations'] = $this->app->forumCategories()->workspace(
                    $customerId, $serviceId, null, null, $moveFilters
                );
                $context['moveFormPath'] = $moveFilters->moveUrl($serviceId, $threadId);
            }

            return $this->editor($request, $screen, $customerId, $serviceId, $this->id($user['id'] ?? null), $threadId, $context, $moveFilters);
        } catch (DomainException) {
            return $this->unavailable(404);
        } catch (Throwable) {
            return $this->unavailable(503);
        }
    }

    /** @param array<string, mixed> $context */
    private function editor(Request $request, string $screen, int $customerId, int $serviceId, int $actorId, ?int $threadId, array $context, ?ForumCategoryFilters $moveFilters): Response
    {
        $action = $request->input('action');
        $showSubmitted = $request->method() === 'POST' && $action === 'save';
        $values = $showSubmitted ? [
            'title' => $this->retained($request->input('title'), 480),
            'body' => $this->retained($request->input('body'), 24000),
            'threadRevision' => $this->retained($request->input('thread_revision'), 10),
            'categoryRevision' => $this->retained($request->input('category_revision'), 10),
            'createKey' => $this->retained($request->input('create_key'), 32),
        ] : [
            'title' => (string) ($context['thread']['title'] ?? ''),
            'body' => (string) ($context['thread']['body'] ?? ''),
            'threadRevision' => (string) ($context['thread']['revision'] ?? ''),
            'categoryRevision' => (string) $context['category']['revision'],
            'createKey' => $screen === 'new' ? bin2hex(random_bytes(16)) : '',
        ];

        $status = $moveFilters !== null && $moveFilters->errors !== [] ? 422 : 200;
        $notice = '';
        if ($request->method() === 'POST' && $status === 200) {
            $followupAction = in_array($action, ['finish-followup','reopen-followup'], true);
            $csrf = self::requestString($followupAction ? $request->bodyInput('_csrf') : $request->input('_csrf'));
            if ($followupAction && $request->bodyInput('action') !== $action) { $csrf = null; }
            if ($csrf === null || !\App\Support\CsrfToken::verify($csrf)) {
                $status = 403;
                $notice = 'Your session could not be verified. Open a fresh copy and review your changes before trying again.';
            } else {
                try {
                    $threadId = $this->change($request, $screen, $customerId, $serviceId, $actorId, $threadId, (int) $context['category']['id']);
                    $return = in_array($action, ['finish-followup','reopen-followup'], true)
                        && is_string($context['followupReturnQuery'] ?? null) ? $context['followupReturnQuery'] : '';
                    return $this->app->redirect('/services/' . $serviceId . '/forum/threads/' . $threadId . ($return !== '' ? '?' . $return : ''), 303);
                } catch (ForumWritePermissionChanged) {
                    return $this->unavailable(403);
                } catch (ForumThreadConflict $error) {
                    $status = 409;
                    $notice = $error->publicNotice();
                } catch (InvalidArgumentException $error) {
                    $status = 422;
                    $notice = ForumThreadChangeNotice::invalid($error);
                } catch (Throwable) {
                    $status = 503;
                    $notice = 'We could not confirm the change. Review the thread list before trying again.';
                }
            }
        }

        return $this->app->render($screen === 'move' ? 'customer/forum-thread-move' : 'customer/forum-thread', $context + [
            'values' => $values, 'notice' => $notice, 'reloadRequired' => in_array($status, [403, 409, 503], true),
        ], $status);
    }

    private function change(Request $request, string $screen, int $customerId, int $serviceId, int $actorId, ?int $threadId, int $categoryId): int
    {
        $action = $request->input('action');
        $categoryRevision = $this->version($request->input('category_revision'));
        $threads = $this->app->forumThreads();
        if ($screen === 'new' && $action === 'save') {
            $created = $threads->create($customerId, $serviceId, $actorId, $categoryId, $categoryRevision,
                $request->input('title'), $request->input('body'), $request->input('create_key'));
            FlashMessages::add('success', 'Thread saved.');
            return $created;
        }
        if ($threadId === null) {
            throw new InvalidArgumentException('Choose an action on this page.');
        }

        $revision = $this->version($request->input('thread_revision'));
        if ($screen === 'move' && $action === 'move') {
            $threads->move($customerId, $serviceId, $actorId, $threadId, $revision, $categoryRevision,
                $this->version($request->input('target_category')), $this->version($request->input('target_revision')));
            FlashMessages::add('success', 'Thread moved.');
        } elseif ($screen === 'edit' && $action === 'save') {
            $threads->save($customerId, $serviceId, $actorId, $threadId, $revision, $categoryRevision,
                $request->input('title'), $request->input('body'));
            FlashMessages::add('success', 'Thread saved.');
        } elseif ($screen === 'edit' && in_array($action, ['lock', 'unlock'], true)) {
            $locked = $action === 'lock';
            $threads->setLocked($customerId, $serviceId, $actorId, $threadId, $revision, $categoryRevision, $locked);
            FlashMessages::add('success', $locked ? 'Thread locked.' : 'Thread unlocked.');
        } elseif ($screen === 'edit' && in_array($action, ['finish-followup','reopen-followup'], true)) {
            $version = self::followupVersion($request->bodyInput('followup_revision'));
            if ($version === false) { throw new ForumThreadConflict(ForumThreadConflictReason::FollowupFormStale); }
            $done = $action === 'finish-followup';
            $threads->setFollowup($customerId,$serviceId,$actorId,$threadId,$revision,$categoryRevision,$version,$done);
            \App\Support\FlashMessages::add('success', $done ? 'Thread follow-up marked done.' : 'Thread returned to Needs follow-up.');
        } else {
            throw new InvalidArgumentException('Choose an action on this page.');
        }

        return $threadId;
    }

    private static function returnScope(mixed $value): ?string
    {
        return $value === 'all' || $value === 'category' ? $value : null;
    }

    /** @return array{string,bool} */
    private static function followupFilter(mixed $value): array
    {
        if ($value === null || $value === '') { return ['', false]; }
        return $value === 'needs' || $value === 'done' ? [$value, false] : ['', true];
    }

    private static function requestString(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }

    private static function followupVersion(mixed $value): int|false
    {
        return is_string($value) || is_int($value)
            ? filter_var($value, FILTER_VALIDATE_INT, ['options'=>['min_range'=>0]]) : false;
    }

    private function optionalId(mixed $value): ?int
    {
        return $value === null ? null : $this->id($value);
    }

    private function id(mixed $value): int
    {
        $id = (is_string($value) || is_int($value)) ? filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
        if ($id === false) {
            throw new DomainException('Forum thread unavailable.');
        }
        return $id;
    }

    private function version(mixed $value): int
    {
        try {
            return $this->id($value);
        } catch (DomainException) {
            throw new ForumThreadConflict(ForumThreadConflictReason::ChangeFormStale);
        }
    }

    private function retained(mixed $value, int $maxBytes): string
    {
        return is_string($value) && strlen($value) <= $maxBytes && mb_check_encoding($value, 'UTF-8') ? $value : '';
    }

    private function unavailable(int $status): Response
    {
        return $this->app->render('customer/forum-unavailable', ['temporary' => $status === 503, 'permissionChanged' => $status === 403], $status);
    }
}
