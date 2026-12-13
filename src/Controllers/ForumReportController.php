<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Support\CsrfToken;
use App\Support\FlashMessages;
use App\Services\ForumReportConflict;
use App\Services\ForumReportConflictReason;
use App\Services\ForumReportSearch;
use DomainException;
use InvalidArgumentException;
use Throwable;

final class ForumReportController
{
    public function __construct(private readonly Application $app)
    {
    }

    /** @psalm-api Private Forum report route registered in the application router. */
    public function queue(Request $request): Response
    {
        return $this->workspace($request, 'queue');
    }

    /** @psalm-api Private Forum report route registered in the application router. */
    public function create(Request $request): Response
    {
        return $this->workspace($request, 'new');
    }

    /** @psalm-api Private Forum report route registered in the application router. */
    public function report(Request $request): Response
    {
        return $this->workspace($request, 'report');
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

            $operator = $this->id($user['id'] ?? null);
            $customerId = $this->id($user['customer_id'] ?? null);
            $serviceId = $this->id($request->route('id'));
            $reports = $this->app->forumReports();
            $navigation = ['workspaceSection' => 'forum', 'workspaceForumEditor' => true];
            if ($screen === 'queue') {
                $state = $request->input('state', 'open');
                if (!in_array($state, ['open', 'resolved'], true)) {
                    return $this->unavailable(404);
                }
                $sort = $request->input('sort', 'newest');
                if (!in_array($sort, ['newest', 'oldest'], true)) {
                    return $this->unavailable(404);
                }
                $oldestFirst = $sort === 'oldest';
                $cursor = $this->reportCursor($request->input($oldestFirst ? 'after' : 'before'), true);
                $search = ForumReportSearch::fromInput($request->input('q'));
                $category = $this->optionalCategory($request->input('category'));
                return $this->app->render('customer/forum-reports',
                    $reports->queue($customerId, $serviceId, $state === 'resolved', $cursor,
                        $search, $category, $oldestFirst) + $navigation,
                    $search->error === '' ? 200 : 422)->withHeaders(['Cache-Control' => 'private, no-store']);
            }

            $before = $request->input('before') === null ? null : $this->id($request->input('before'));
            $new = $screen === 'new';
            $id = $this->id($request->route($new ? 'threadId' : 'reportId'));
            $context = $new
                ? $this->app->forumThreads()->workspace($customerId, $serviceId, null, $id)
                : $reports->report($customerId, $serviceId, $id, $before);
            $queueQuery = $new ? [] : $this->queueQuery($request);
            $queueNeighbors = $request->method() === 'GET' && $before === null && $this->matchesQueueLink($request, $queueQuery)
                ? $this->queueNeighbors($customerId, $serviceId, $id, $queueQuery) : [];
            return $this->form($request, $customerId, $serviceId, $operator, $id, $new,
                $context + $navigation + ['queueQuery' => $queueQuery, 'queueNeighbors' => $queueNeighbors]);
        } catch (DomainException) {
            return $this->unavailable(404);
        } catch (Throwable) {
            return $this->unavailable(503);
        }
    }

    /** @param array<string, mixed> $context */
    private function form(Request $request, int $customerId, int $serviceId, int $operator, int $id, bool $new, array $context): Response
    {
        $post = $request->method() === 'POST';
        $values = $post ? [
            'reason' => $this->retain($request->input('reason'), 2000),
            'revision' => $this->retain($request->input('revision'), 10),
            'threadRevision' => $this->retain($request->input('thread_revision'), 10),
            'categoryRevision' => $this->retain($request->input('category_revision'), 10),
            'key' => $this->retain($request->input('create_key'), 32),
        ] : [
            'reason' => '', 'revision' => (string) ($context['report']['revision'] ?? '0'),
            'threadRevision' => (string) ($new ? $context['thread']['revision'] : $context['report']['thread_revision']),
            'categoryRevision' => (string) ($new ? $context['category']['revision'] : $context['report']['category_revision']),
            'key' => $new ? bin2hex(random_bytes(16)) : '',
        ];

        $status = 200;
        $notice = '';
        $currentStatus = true;
        if ($post) {
            $token = $request->input('_csrf');
            if (!is_string($token) || !CsrfToken::verify($token)) {
                $status = 403;
                $notice = 'Your session could not be verified. Open a fresh copy to review your note before trying again.';
            } else {
                try {
                    $reportId = $this->change($request, $customerId, $serviceId, $operator, $id, $new, $context);
                    $queueQuery = $context['queueQuery'];
                    $suffix = $queueQuery === [] ? '' : '?' . http_build_query($queueQuery);
                    return $this->app->redirect('/services/' . $serviceId . '/forum/reports/' . $reportId . $suffix, 303);
                } catch (ForumReportConflict $error) {
                    $status = 409;
                    $notice = $error->publicNotice();
                    if (!$new) {
                        try {
                            $context = $this->app->forumReports()->report($customerId, $serviceId, $id, $context['before']) + $context;
                        } catch (DomainException) {
                            return $this->unavailable(404);
                        } catch (Throwable) {
                            $currentStatus = false;
                        }
                    }
                } catch (InvalidArgumentException $error) {
                    $status = 422;
                    $notice = $error->getMessage();
                } catch (Throwable) {
                    $status = 503;
                    $notice = 'We could not confirm the change. Check the report queue before trying again.';
                    $currentStatus = false;
                }
            }
        }

        return $this->app->render('customer/forum-report', $context + [
            'newReport' => $new, 'values' => $values, 'notice' => $notice, 'reloadRequired' => in_array($status, [403, 409, 503], true),
            'submittedAction' => $post && !$new ? $request->input('action') : null, 'currentStatus' => $currentStatus,
        ], $status);
    }

    /** @param array<string, mixed> $context */
    private function change(Request $request, int $customerId, int $serviceId, int $operator, int $id, bool $new, array $context): int
    {
        $threadRevision = $this->version($request->input('thread_revision'));
        $categoryRevision = $this->version($request->input('category_revision'));
        $currentThread = (int) ($new ? $context['thread']['revision'] : $context['report']['thread_revision']);
        $currentCategory = (int) ($new ? $context['category']['revision'] : $context['report']['category_revision']);
        if ($threadRevision !== $currentThread || $categoryRevision !== $currentCategory) {
            throw new ForumReportConflict(ForumReportConflictReason::ThreadOrCategoryChanged);
        }
        $reports = $this->app->forumReports();
        if ($new) {
            $reportId = $reports->flag($customerId, $serviceId, $operator, $id, $threadRevision, $categoryRevision,
                $request->input('reason'), $request->input('create_key'));
            FlashMessages::add('success', 'Report saved.');
            return $reportId;
        }

        $action = $request->input('action');
        if (!in_array($action, ['resolve', 'reopen'], true)) {
            throw new InvalidArgumentException('Choose a decision on this page.');
        }
        $resolved = $action === 'resolve';
        $revision = $this->version($request->input('revision'), 0);
        if ($revision !== (int) $context['report']['revision'] || $resolved === (bool) $context['report']['is_resolved']) {
            throw new ForumReportConflict(ForumReportConflictReason::ReportChanged);
        }
        $reports->decide($customerId, $serviceId, $operator, $id, $revision,
            $threadRevision, $categoryRevision, $resolved, $request->input('reason'));
        FlashMessages::add('success', $resolved ? 'Report resolved.' : 'Report reopened.');

        return $id;
    }

    /** @param array<string,int|string> $query */
    private function matchesQueueLink(Request $request, array $query): bool
    {
        if ($query === []) { return false; }
        foreach (['queue_before', 'queue_after', 'queue_q', 'queue_category', 'queue_sort'] as $field) {
            if ($request->input($field) !== null && !isset($query[$field])) {
                return false;
            }
        }
        return true;
    }

    /**
     * Find neighbors in the same visible queue page. A moved or resolved report that no longer
     * belongs to that page keeps its return link but does not suggest unrelated reports.
     * @param array<string,int|string> $query
     * @return array<string,int>
     */
    private function queueNeighbors(int $customerId, int $serviceId, int $reportId, array $query): array
    {
        $oldestFirst = ($query['queue_sort'] ?? null) === 'oldest';
        $cursor = $query[$oldestFirst ? 'queue_after' : 'queue_before'] ?? null;
        $category = $query['queue_category'] ?? null;
        try {
            $queue = $this->app->forumReports()->queue($customerId, $serviceId, $query['queue_state'] === 'resolved',
                is_int($cursor) ? $cursor : null, ForumReportSearch::fromInput($query['queue_q'] ?? null),
                is_int($category) ? $category : null, $oldestFirst);
        } catch (Throwable) {
            // Navigation is optional. A removed filter or unavailable queue must not prevent reading this report.
            return [];
        }
        $rows = $queue['reports'] ?? null;
        if (!is_array($rows) || !array_is_list($rows)) {
            return [];
        }
        $ids = [];
        foreach ($rows as $row) {
            if (!is_array($row) || !isset($row['id'])) {
                return [];
            }
            $id = $this->reportCursor($row['id']);
            if ($id === null) { return []; }
            $ids[] = $id;
        }
        $position = array_search($reportId, $ids, true);
        if ($position === false) {
            return [];
        }
        $neighbors = [];
        if ($position > 0) { $neighbors['previous'] = $ids[max(0, $position - 1)]; }
        if (isset($ids[$position + 1])) { $neighbors['next'] = $ids[$position + 1]; }
        return $neighbors;
    }

    /** @return array<string, int|string> */
    private function queueQuery(Request $request): array
    {
        $state = $request->input('queue_state');
        if (!in_array($state, ['open', 'resolved'], true)) {
            return [];
        }

        $oldestFirst = $request->input('queue_sort') === 'oldest';
        $cursorKey = $oldestFirst ? 'queue_after' : 'queue_before';
        $before = $this->reportCursor($request->input($cursorKey));

        $query = $before === null ? ['queue_state' => $state] : ['queue_state' => $state, $cursorKey => $before];
        $search = ForumReportSearch::fromInput($request->input('queue_q'));
        if ($search->error === '' && $search->term !== '') $query['queue_q'] = $search->term;
        $category = $this->optionalCategory($request->input('queue_category'), false);
        if ($category !== null) $query['queue_category'] = $category;
        if ($oldestFirst) $query['queue_sort'] = 'oldest';
        return $query;
    }

    private function optionalCategory(mixed $value, bool $rejectInvalid = true): ?int
    {
        if ($value === null) return null;
        try {
            return $this->id($value);
        } catch (DomainException $error) {
            if ($rejectInvalid) throw $error;
            return null;
        }
    }

    private function id(mixed $value, int $minimum = 1): int
    {
        $id = (is_string($value) || is_int($value)) ? filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $minimum]]) : false;
        if ($id === false) {
            throw new DomainException('Forum report unavailable.');
        }
        return $id;
    }

    private function version(mixed $value, int $minimum = 1): int
    {
        try {
            return $this->id($value, $minimum);
        } catch (DomainException) {
            throw new ForumReportConflict(ForumReportConflictReason::MissingRevision);
        }
    }

    private function retain(mixed $value, int $limit): string
    {
        return is_string($value) && strlen($value) <= $limit && mb_check_encoding($value, 'UTF-8') ? $value : '';
    }

    private function unavailable(int $status): Response
    {
        return $this->app->render('customer/forum-unavailable', ['temporary' => $status === 503], $status);
    }
    private function reportCursor(mixed $value, bool $strict = false): ?int
    {
        if ($value === null) { return null; }
        if ($strict) { return $this->id($value); }
        if (!is_string($value) && !is_int($value)) { return null; }
        $number = filter_var($value, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
        return is_int($number) ? $number : null;
    }

}
