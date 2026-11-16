<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\ForumCategoryConflict;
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

            $context = $this->app->forumCategories()->workspace(
                $this->customerId($user),
                $this->id($request->route('id')),
                null,
                $preview || $request->input('before') === null ? null : $this->id($request->input('before'))
            );
            if ($preview) {
                // No discussion, report or member data enters the sample view.
                $context = array_intersect_key($context, array_flip(['service', 'website', 'forumAccent', 'canEdit']));
                return $this->app->render('customer/forum-appearance-preview', $context + [
                    'workspaceSection' => 'forum', 'workspaceForumEditor' => true,
                ]);
            }
            return $this->app->render('customer/forum-index', $context + ['workspaceSection' => 'forum']);
        } catch (DomainException) {
            return $this->unavailable(404);
        } catch (Throwable) {
            return $this->unavailable(503);
        }
    }

    public function category(Request $request): Response
    {
        try {
            $user = $this->app->auth()->refreshUser();
            if ($user === null) {
                return $this->app->redirect('/login');
            }
            if (in_array('admin', (array) ($user['roles'] ?? []), true)) {
                return $this->app->redirect('/admin');
            }

            $customerId = $this->customerId($user);
            $serviceId = $this->id($request->route('id'));
            $categoryId = $request->route('categoryId') === null ? null : $this->id($request->route('categoryId'));
            $context = $this->app->forumCategories()->workspace($customerId, $serviceId, $categoryId);
        } catch (DomainException) {
            return $this->unavailable(404);
        } catch (Throwable) {
            return $this->unavailable(503);
        }

        $values = [
            'name' => (string) ($context['category']['name'] ?? ''),
            'description' => (string) ($context['category']['description'] ?? ''),
        ];
        $revision = (string) ($context['category']['revision'] ?? '');
        $notice = '';
        $status = 200;
        if ($request->method() === 'POST') {
            $action = $request->input('action');
            if ($action === 'save') {
                $values = [
                    'name' => $this->formValue($request->input('name'), 320),
                    'description' => $this->formValue($request->input('description'), 1600),
                ];
                $revision = $this->formValue($request->input('revision'), 10);
            }

            try {
                $csrf = $request->input('_csrf');
                if (!is_string($csrf) || !verify_csrf($csrf)) {
                    return $this->app->render('customer/forum-category', $context + [
                        'workspaceSection' => 'forum', 'workspaceForumEditor' => true, 'values' => $values, 'revision' => $revision,
                        'notice' => 'Your session could not be verified. Open this page in a new tab and copy your changes there before saving.',
                        'reloadRequired' => true,
                    ], 403);
                }

                $actorId = $this->id($user['id'] ?? null);
                if ($action === 'save') {
                    $this->app->forumCategories()->save(
                        $customerId,
                        $serviceId,
                        $actorId,
                        $categoryId,
                        $categoryId === null ? null : $this->revision($request->input('revision')),
                        $request->input('name'),
                        $request->input('description', '')
                    );
                    flash('success', $categoryId === null ? 'Category added.' : 'Category saved.');
                } elseif ($categoryId !== null && in_array($action, ['archive', 'restore'], true)) {
                    $archived = $action === 'archive';
                    $this->app->forumCategories()->setArchived($customerId, $serviceId, $actorId, $categoryId,
                        $this->revision($request->input('revision')), $archived);
                    flash('success', $archived ? 'Category archived.' : 'Category restored.');
                } else {
                    throw new InvalidArgumentException('Choose an action on this page.');
                }

                return $this->app->redirect('/services/' . $serviceId . '/forum', 303);
            } catch (ForumWritePermissionChanged) {
                return $this->unavailable(403);
            } catch (DomainException) {
                return $this->unavailable(404);
            } catch (ForumCategoryConflict $error) {
                $notice = $error->getMessage();
                $status = 409;
            } catch (InvalidArgumentException $error) {
                $notice = $error->getMessage();
                $status = 422;
            } catch (Throwable) {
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
        ], $status);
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
            throw new ForumCategoryConflict('Open the category again to load the current version before saving.');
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
