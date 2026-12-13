<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Support\CsrfToken;
use App\Support\FlashMessages;
use DomainException;
use Throwable;

final class PrivatePageController
{
    public function __construct(private readonly Application $app)
    {
    }

    public function index(Request $request): Response
    {
        return $this->workspace($request, false);
    }

    public function detail(Request $request): Response
    {
        return $this->workspace($request, true);
    }

    private function workspace(Request $request, bool $detail): Response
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

            $owner = $this->number($user['customer_id'] ?? null);
            $actor = $this->number($user['id'] ?? null);
            $service = $this->number($request->route('id'));
            $page = $detail ? $this->number($request->route('pageId')) : null;
            $pages = $this->app->paidAccessPages();
            $context = $pages->workspace($owner, $service, $page);
            $index = '/services/' . $service . '/paid-access/private-pages';
            $path = $index . ($page === null ? '' : '/' . $page);
            $notice = '';
            $status = 200;
            $title = (string) ($context['page']['title'] ?? '');
            $body = (string) ($context['page']['body'] ?? '');
            $key = $page === null ? bin2hex(random_bytes(16)) : '';
            $selectedAttachment = (string) ($context['page']['attachment_id'] ?? '');

            if ($request->method() === 'POST') {
                $save = $request->bodyInput('action') === 'save';
                if ($save) {
                    $title = $this->retain($request->bodyInput('title'), 480);
                    $body = $this->retain($request->bodyInput('body'), 32_000);
                    $key = $this->retain($request->bodyInput('create_key'), 32);
                    $proposedAttachment = $request->bodyInput('attachment_id');
                    $optionIds = array_map('strval', array_column($context['attachments'] ?? [], 'id'));
                    if ($proposedAttachment === '' || ((is_int($proposedAttachment) || is_string($proposedAttachment))
                        && in_array((string) $proposedAttachment, $optionIds, true))) {
                        $selectedAttachment = (string) $proposedAttachment;
                    }
                }
                try {
                    $token = $request->bodyInput('_csrf');
                    if (!is_string($token) || !CsrfToken::verify($token)) {
                        throw new DomainException('Open this page again before saving.', 403);
                    }
                    $updated = $this->change($request, $owner, $service, $actor, $page);
                    FlashMessages::add('success', $save ? 'Private page draft saved.' : 'Private page updated.');
                    return new Response('', 303, ['Location' => $index . '/' . $updated, 'Cache-Control' => 'private, no-store']);
                } catch (DomainException $error) {
                    $notice = $error->getMessage();
                    $status = in_array($error->getCode(), [403, 404, 409], true) ? $error->getCode() : 422;
                } catch (Throwable) {
                    $notice = 'We could not confirm the change. Check the saved page before trying again.';
                    $status = 503;
                }
            }

            $html = $this->app->view()->render('customer/private-pages', $context + [
                'service' => ['id' => $service], 'canEdit' => true, 'workspaceSection' => 'paid-access',
                'indexPath' => $index, 'pagePath' => $path, 'notice' => $notice, 'title' => $title, 'pageBody' => $body, 'createKey' => $key,
                'selectedAttachment' => $selectedAttachment,
                'reloadRequired' => in_array($status, [403, 404, 409, 503], true),
            ]);
            return new Response($html, $status, ['Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'private, no-store']);
        } catch (DomainException) {
            return $this->unavailable(404);
        } catch (Throwable) {
            return $this->unavailable(503);
        }
    }

    private function change(Request $request, int $owner, int $service, int $actor, ?int $page): int
    {
        $pages = $this->app->paidAccessPages();
        $action = $request->bodyInput('action');
        if ($action === 'save') {
            return $pages->save($owner, $service, $actor, $page, $this->number($request->bodyInput('draft'), 0),
                $request->bodyInput('create_key'), $request->bodyInput('title'), $request->bodyInput('body'), $request->bodyInput('attachment_id'));
        }
        if ($page === null) {
            throw new DomainException('Open a private page to make this change.');
        }

        $generation = $this->number($request->bodyInput('generation'), 0);
        if ($action === 'publish' || $action === 'unpublish') {
            $pages->publish($owner, $service, $actor, $page, $this->number($request->bodyInput('draft')), $generation, $action === 'publish');
            return $page;
        }

        $member = $this->number($request->bodyInput('member'));
        $version = $action === 'grant' ? null : $this->number($request->bodyInput('revision'));
        match ($action) {
            'grant', 'restore' => $pages->grant($owner, $service, $actor, $page, $generation, $member,
                $this->number($request->bodyInput('days'), 0), $version),
            'revoke' => $pages->revoke($owner, $service, $actor, $page, $generation, $member, $version ?? 0),
            default => throw new DomainException('Choose an action on this page.'),
        };

        return $page;
    }

    private function number(mixed $value, int $minimum = 1): int
    {
        $id = (is_int($value) || is_string($value)) ? filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $minimum]]) : false;
        if ($id === false) {
            throw new DomainException('Choose a valid item on this page.');
        }

        return $id;
    }

    private function retain(mixed $value, int $limit): string
    {
        return is_string($value) && strlen($value) <= $limit && mb_check_encoding($value, 'UTF-8') ? $value : '';
    }

    private function unavailable(int $status): Response
    {
        return $this->app->render('customer/paid-access-unavailable', [], $status);
    }
}
