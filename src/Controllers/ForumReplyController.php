<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Support\CsrfToken;
use App\Support\FlashMessages;
use App\Services\ForumReplyService;
use App\Services\ForumThreadConflict;
use App\Services\ForumWritePermissionChanged;
use DomainException;
use InvalidArgumentException;
use Throwable;

final class ForumReplyController
{
    public function __construct(private readonly Application $app) {}

    public function workspace(Request $request): Response
    {
        try {
            $user = $this->app->auth()->refreshUser();
            if ($user === null) { return $this->app->redirect('/login'); }
            $roles = (array) ($user['roles'] ?? []);
            if (in_array('admin', $roles, true)) { return $this->app->redirect('/admin'); }
            if (!in_array('customer', $roles, true)) { throw new DomainException(); }
            $customer = $this->id($user['customer_id'] ?? null);
            $service = $this->id($request->route('id'));
            $thread = $this->id($request->route('threadId'));
            $context = $this->app->forumThreads()->workspace($customer, $service, threadId: $thread);
            $before = $request->input('before');
            $before = $before === null ? null : $this->id($before);
            $visibility = $request->input('visibility') ?? 'all';
            if (!is_string($visibility) || !in_array($visibility, ['all', 'visible', 'hidden'], true)) { throw new DomainException(); }
        } catch (DomainException) { return $this->app->render('customer/forum-unavailable', [], 404); }
        catch (Throwable) { return $this->app->render('customer/forum-unavailable', [], 503); }

        $posted = $request->method() === 'POST';
        $body = $posted ? $this->retained($request->bodyInput('body'), 24000) : '';
        $key = $posted ? $this->retained($request->bodyInput('create_key'), 32) : bin2hex(random_bytes(16));
        $path = '/services/' . $service . '/forum/threads/' . $thread . '/replies';
        $notice = ''; $status = 200; $paused = false; $available = true;
        $replies = new ForumReplyService($this->app);
        try { $listing = $replies->listing($customer, $service, $thread, $before, $visibility); }
        catch (Throwable) {
            $listing = ['replies' => [], 'nextBefore' => null];
            $notice = 'Private replies are unavailable right now. Your thread is safe. Return to the thread or open this page again later.';
            $status = 503; $paused = true; $available = false;
        }
        if ($posted && $available) {
            try {
                $csrf = $request->bodyInput('_csrf');
                if (!is_string($csrf) || !CsrfToken::verify($csrf)) {
                    $notice = 'Your session changed. Open a fresh copy and compare your reply before trying again.';
                    $status = 403; $paused = true;
                } else {
                    $replies->add($customer, $service, $this->id($user['id'] ?? null), $thread,
                        $this->id($request->bodyInput('thread_revision')), $this->id($request->bodyInput('category_revision')),
                        $request->bodyInput('body'), $request->bodyInput('create_key'));
                    FlashMessages::add('success', 'Private reply saved. Nothing was published.');
                    return new Response('', 303, ['Location' => $path, 'Cache-Control' => 'private, no-store']);
                }
            } catch (ForumWritePermissionChanged) {
                return $this->app->render('customer/forum-unavailable', [], 403);
            } catch (ForumThreadConflict $error) { $notice = $error->publicNotice(); $status = 409; $paused = true; }
            catch (InvalidArgumentException) { $notice = 'Enter a reply of 1 to 6,000 characters.'; $status = 422; }
            catch (DomainException) { $notice = 'Open a fresh copy and review this thread before adding a reply.'; $status = 409; $paused = true; }
            catch (Throwable) {
                $notice = 'Saving could not be confirmed. Keep your text here and open a fresh copy to check the saved replies.';
                $status = 503; $paused = true;
            }
        }
        $data = array_merge($context, $listing, ['workspaceSection' => 'forum', 'workspaceForumEditor' => true,
            'body' => $body, 'createKey' => $key, 'repliesPath' => $path, 'notice' => $notice,
            'paused' => $paused, 'available' => $available, 'posted' => $posted, 'before' => $before,
            'visibility' => $visibility]);
        return new Response($this->app->view()->render('customer/forum-replies', $data), $status,
            ['Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'private, no-store']);
    }

    private function id(mixed $value): int
    {
        if ((!is_int($value) && !is_string($value)) || !preg_match('/^[1-9][0-9]*$/D', (string) $value)
            || filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) { throw new DomainException(); }
        return (int) $value;
    }

    private function retained(mixed $value, int $limit): string
    {
        return is_string($value) ? mb_strcut($value, 0, $limit, 'UTF-8') : '';
    }
}
