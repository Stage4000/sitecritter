<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Support\CsrfToken;
use App\Support\FlashMessages;
use App\Services\ForumCategoryConflict;
use App\Services\ForumCategoryValidationNotice;
use App\Services\ForumCategoryFilters;
use App\Services\ForumWritePermissionChanged;
use DomainException;
use InvalidArgumentException;
use Throwable;

final class ForumController
{
    public function __construct(private readonly Application $app)
    {
    }

    public function index(Request $request): Response
    {
        return $this->listing($request, false);
    }

    public function appearancePreview(Request $request): Response
    {
        return $this->listing($request, true);
    }

    private function listing(Request $request, bool $preview): Response
    {
        try {
            $user = $this->app->auth()->refreshUser();
            if ($user === null) {
                return $this->app->redirect('/login');
            }
            if (in_array('admin', (array) ($user['roles'] ?? []), true)) {
                return $this->app->redirect('/admin');
            }

            $filters = $preview ? ForumCategoryFilters::fromInput() : ForumCategoryFilters::fromInput(
                $request->input('q'), $request->input('status'), $request->input('before')
            );
            $context = $this->app->forumCategories()->workspace(
                $this->customerId($user),
                $this->id($request->route('id')),
                null,
                null,
                $filters
            );
            if ($preview) {
                // No discussion, report or member data enters the sample view.
                $context = array_intersect_key($context, array_flip(['service', 'website', 'forumAccent', 'forumFontPair', 'canEdit']));
                return $this->app->render('customer/forum-appearance-preview', $context + [
                    'workspaceSection' => 'forum', 'workspaceForumEditor' => true,
                ]);
            }
            return $this->app->render('customer/forum-index', $context + ['workspaceSection' => 'forum'], $filters->errors === [] ? 200 : 422);
        } catch (DomainException) {
            return $this->unavailable(404);
        } catch (Throwable) {
            return $this->unavailable(503);
        }
    }

    public function category(Request $request): Response
    {
        $accept = $request->header('Accept');
        $json = $request->method() === 'POST' && is_string($accept) && str_contains(strtolower($accept), 'application/json');
        try {
            $user = $this->app->auth()->refreshUser();
            if ($user === null) {
                return $json ? $this->categoryJson(['ok' => false], 401) : $this->app->redirect('/login');
            }
            if (in_array('admin', (array) ($user['roles'] ?? []), true)) {
                return $json ? $this->categoryJson(['ok' => false], 403) : $this->app->redirect('/admin');
            }

            $customerId = $this->customerId($user);
            $actorId = $this->id($user['id'] ?? null);
            $serviceId = $this->id($request->route('id'));
            $categoryId = $request->route('categoryId') === null ? null : $this->id($request->route('categoryId'));
            $context = $this->app->forumCategories()->workspace($customerId, $serviceId, $categoryId);
            $returnFilters = ForumCategoryFilters::fromInput($request->input('q'), $request->input('status'), $request->input('before'));
            $context['categoryFilters'] = $returnFilters->errors === [] ? $returnFilters : ForumCategoryFilters::fromInput();
        } catch (DomainException) {
            return $json ? $this->categoryJson(['ok' => false], 404) : $this->unavailable(404);
        } catch (Throwable) {
            return $json ? $this->categoryJson(['ok' => false], 503) : $this->unavailable(503);
        }

        $identity = $actorId . ':' . $customerId . ':' . $serviceId . ':' . ($categoryId ?? 'new');
        $snapshot = $context['category'] === null ? null : $this->categorySnapshot($identity, $context['category']);
        if ($json && ($categoryId === null || $request->bodyInput('action') !== 'save')) {
            return $this->categoryJson(['ok' => false], 400);
        }
        if ($json && $request->bodyInput('category_identity') !== $identity) {
            return $this->categoryJson(['ok' => false], 403);
        }

        $values = [
            'name' => (string) ($context['category']['name'] ?? ''),
            'description' => (string) ($context['category']['description'] ?? ''),
        ];
        $revision = (string) ($context['category']['revision'] ?? '');
        $notice = '';
        $status = 200;
        if ($request->method() === 'POST') {
            $action = $request->bodyInput('action');
            if ($action === 'save') {
                $values = [
                    'name' => $this->formValue($request->bodyInput('name'), 320),
                    'description' => $this->formValue($request->bodyInput('description'), 1600),
                ];
                $revision = $this->formValue($request->bodyInput('revision'), 10);
            }

            try {
                $csrf = $request->bodyInput('_csrf');
                if (!is_string($csrf) || !CsrfToken::verify($csrf)) {
                    if ($json) { return $this->categoryJson(['ok' => false], 419); }
                    return $this->app->render('customer/forum-category', $context + [
                        'workspaceSection' => 'forum', 'workspaceForumEditor' => true, 'values' => $values, 'revision' => $revision,
                        'notice' => 'Your session could not be verified. Open this page in a new tab and copy your changes there before saving.',
                        'reloadRequired' => true, 'categorySnapshot' => $snapshot,
                    ], 403);
                }

                if ($action === 'save') {
                    if ($json && (!is_string($request->bodyInput('revision'))
                        || !preg_match('/^[1-9][0-9]{0,9}$/D', $request->bodyInput('revision'))
                        || (int) $request->bodyInput('revision') >= 4294967295)) {
                        throw ForumCategoryConflict::missingRevision();
                    }
                    $saved = $this->app->forumCategories()->save(
                        $customerId,
                        $serviceId,
                        $actorId,
                        $categoryId,
                        $categoryId === null ? null : $this->revision($request->bodyInput('revision')),
                        $request->bodyInput('name'),
                        $request->bodyInput('description') ?? ''
                    );
                    if ($json) { return $this->categoryJson(['ok' => true, 'snapshot' => $this->categorySnapshot($identity, $saved)]); }
                    FlashMessages::add('success', $categoryId === null ? 'Category added.' : 'Category saved.');
                } elseif ($categoryId !== null && in_array($action, ['archive', 'restore'], true)) {
                    $archived = $action === 'archive';
                    $this->app->forumCategories()->setArchived($customerId, $serviceId, $actorId, $categoryId,
                        $this->revision($request->bodyInput('revision')), $archived);
                    FlashMessages::add('success', $archived ? 'Category archived.' : 'Category restored.');
                } else {
                    throw new InvalidArgumentException('Choose an action on this page.');
                }

                return $this->app->redirect($context['categoryFilters']->listUrl($serviceId), 303);
            } catch (ForumWritePermissionChanged) {
                return $json ? $this->categoryJson(['ok' => false], 403) : $this->unavailable(403);
            } catch (DomainException) {
                return $json ? $this->categoryJson(['ok' => false], 404) : $this->unavailable(404);
            } catch (ForumCategoryConflict $error) {
                if ($json) { return $this->categoryJson(['ok' => false], 409); }
                $notice = $error->publicNotice();
                $status = 409;
            } catch (InvalidArgumentException $error) {
                $notice = ForumCategoryValidationNotice::forInput($error);
                if ($json) { return $this->categoryJson(['ok' => false, 'errors' => ['category' => $notice]], 422); }
                $status = 422;
            } catch (Throwable) {
                if ($json) { return $this->categoryJson(['ok' => false], 503); }
                $notice = 'We could not confirm the change. Check the category list in a new tab before trying again.';
                $status = 503;
            }
        }

        return $this->app->render('customer/forum-category', $context + [
            'workspaceSection' => 'forum',
            'workspaceForumEditor' => true,
            'values' => $values,
            'revision' => $revision,
            'notice' => $notice,
            'reloadRequired' => $status === 409 || $status === 503,
            'categorySnapshot' => $snapshot,
        ], $status);
    }

    /** @param array<mixed> $category
     * @return array{identity:string,revision:string,values:array{name:string,description:string}}
     */
    private function categorySnapshot(string $identity, array $category): array
    {
        return ['identity' => $identity, 'revision' => (string) $category['revision'],
            'values' => ['name' => (string) $category['name'], 'description' => (string) $category['description']]];
    }

    /** @param array<mixed> $body */
    private function categoryJson(array $body, int $status = 200): Response
    {
        return new Response(json_encode($body, JSON_THROW_ON_ERROR), $status,
            ['Content-Type' => 'application/json; charset=utf-8', 'Cache-Control' => 'no-store', 'Vary' => 'Accept']);
    }

    private function id(mixed $value): int
    {
        $id = (is_string($value) || is_int($value)) ? filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
        if ($id === false) {
            throw new DomainException('Forum unavailable.');
        }

        return $id;
    }

    private function revision(mixed $value): int
    {
        try {
            return $this->id($value);
        } catch (DomainException) {
            throw ForumCategoryConflict::missingRevision();
        }
    }

    /** @param array<mixed> $user */
    private function customerId(array $user): int
    {
        if (!in_array('customer', (array) ($user['roles'] ?? []), true)) {
            throw new DomainException('Forum unavailable.');
        }

        return $this->id($user['customer_id'] ?? null);
    }

    private function formValue(mixed $value, int $maxBytes): string
    {
        return is_string($value) && strlen($value) <= $maxBytes && mb_check_encoding($value, 'UTF-8') ? $value : '';
    }

    private function unavailable(int $status): Response
    {
        return $this->app->render('customer/forum-unavailable', ['temporary' => $status === 503, 'permissionChanged' => $status === 403], $status);
    }
}
