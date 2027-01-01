<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\BuilderPageValidationException;
use App\Services\BuilderStarterPages;
use App\Services\BuilderStarterReview;
use App\Services\CustomerSupportGrants;
use App\Support\CsrfToken;
use App\Support\FlashMessages;
use DomainException;
use JsonException;
use RuntimeException;

final class BuilderStarterPagesController
{
    private const HEADERS = [
        'Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer',
        'Content-Type' => 'text/html; charset=utf-8', 'X-Content-Type-Options' => 'nosniff',
    ];

    public function __construct(private readonly Application $app) {}

    /** @psalm-api Customer Builder GET and POST routes. */
    public function choose(Request $request): Response
    {
        $user = $this->app->auth()->refreshUser();
        if ($user === null) {
            return $this->app->redirect('/login');
        }
        $planner = new BuilderStarterPages($this->app);
        $real = $this->app->auth()->refreshRealUser();
        $actor = CustomerSupportGrants::id($user['id'] ?? null);
        $customer = CustomerSupportGrants::id($user['customer_id'] ?? null);
        $service = CustomerSupportGrants::id($request->route('id'));
        $template = CustomerSupportGrants::id($request->route('templateId'));
        if ($service === null || $template === null || $actor === null || $customer === null
            || !$planner->directOwner($user) || $real === null || !$planner->directOwner($real)
            || CustomerSupportGrants::id($real['id'] ?? null) !== $actor
            || CustomerSupportGrants::id($real['customer_id'] ?? null) !== $customer) {
            return $this->unavailable(404);
        }

        $base = '/services/' . $service . '/builder';
        $path = $base . '/templates/' . $template . '/add';
        $action = $target = null;
        $fields = $changes = [];
        $update = '';
        if ($request->method() === 'POST') {
            if (!CsrfToken::verifyInput($request->bodyInput('_csrf'))) {
                return $this->unavailable(403, $base);
            }
            $action = $request->bodyInput('action');
            $fields = self::fields($request);
            if (is_string($action) && preg_match('/\A(preview|include|update):([1-9][0-9]{0,18})\z/', $action, $parts)) {
                $action = $parts[1];
                $target = CustomerSupportGrants::id($parts[2]);
                if ($target === null) return $this->unavailable(422, $base);
            } elseif (!in_array($action, ['review', 'edit', 'add', 'revise'], true)) {
                return $this->unavailable(422, $base);
            }
            $edits = self::fields($request, true);
            if ($fields === null || $edits === null) return $this->unavailable(422, $base);

            // The reviewed fields stay intact for the version check. Pending
            // edits can refresh a review, but can never ride along on Add.
            $changes = array_diff_assoc($edits, $fields);
            if ($action === 'edit') $fields = array_replace($fields, $changes);
            if ($action === 'add' && $changes) $action = 'revise';
        }

        try {
            $conflict = null;
            if ($action === 'add') {
                /** @var mixed */
                $version = $request->bodyInput('version');
                try {
                    $ids = $this->app->builder()->addStarterPages(
                        $customer, $service, $actor, $template, $fields, is_string($version) ? $version : ''
                    );
                    $count = count($ids);
                    FlashMessages::add('success', ($count === 1 ? 'One draft added.' : $count . ' drafts added.')
                        . ' Review the sample text, contact details and buttons before publishing.');
                    return $this->app->redirect($base . '/pages/' . $ids[0] . '#design')->withHeaders(self::HEADERS);
                } catch (BuilderPageValidationException $error) {
                    $conflict = $error->getMessage();
                }
            }

            $plan = $planner->plan($customer, $service, $actor, $template, $action === null ? null : $fields);
            $errors = $action === 'edit' ? [] : $plan['errors'];
            /** @var mixed */
            $stamp = $request->bodyInput('design_version');
            if ($action !== null && (!is_string($stamp) || !hash_equals($plan['designVersion'], $stamp))) {
                $conflict = 'This design changed. Check the latest sample pages and your selection before reviewing again.';
            }
            $show = null;
            if (($target !== null || $action === 'revise') && $conflict === null) {
                /** @var mixed */
                $previous = $request->bodyInput('version');
                $selected = $target !== null && !empty($plan['options'][$target]['selected']);
                if ($errors || !is_string($previous) || !hash_equals($plan['version'], $previous)) {
                    $conflict = 'Your selection or website changed. Check the current pages and review again.';
                } elseif ($action === 'preview' && !$selected) {
                    return $this->unavailable(422, $base);
                } elseif ($action === 'preview' && !$changes) {
                    $show = $target;
                } else {
                    $include = $action === 'include';
                    $selection = new BuilderStarterReview($plan);
                    $revised = $target === null ? array_replace($fields, $changes)
                        : $selection->revise($fields, $changes, $target, $include);
                    if ($revised === null) return $this->unavailable(422, $base);
                    $plan = $planner->plan($customer, $service, $actor, $template, $revised);
                    if (!is_string($stamp) || !hash_equals($stamp, $plan['designVersion'])) {
                        $conflict = 'This design changed. Review the latest pages before adding drafts.';
                    }
                    $errors = $plan['errors'];
                    $show = $target !== null && !empty($plan['options'][$target]['selected']) ? $target : null;
                    $update = match ($action) {
                        'include' => 'Page included in this review.',
                        'revise' => 'Review your changes before adding these drafts.',
                        default => 'Review updated.',
                    };
                }
                $action = 'review';
            }
            if ($conflict !== null) {
                // Preserve what the owner just typed if another tab saved a
                // change. Never transfer those edits to a different design.
                if ($changes && is_string($stamp) && hash_equals($stamp, $plan['designVersion'])) {
                    $plan = $planner->plan($customer, $service, $actor, $template, array_replace($fields, $changes));
                    $errors = $plan['errors'];
                }
                $errors['selection'] = $conflict;
            }
            $review = $action === 'review' && $errors === [];
            $status = $conflict !== null ? 409 : ($errors === [] ? 200 : 422);
            $selection = $document = null;
            if ($review) {
                $selection = new BuilderStarterReview($plan);
                $show ??= array_values($selection->pages)[0];
                $document = $selection->preview($this->app, $customer, $service, $show);
                if ($target === $show && $update === '' && $request->header('X-Requested-With') === 'StarterPreview') {
                    $data = ['page' => $show, 'version' => $plan['version'], 'html' => $document];
                    return new Response(json_encode($data, JSON_THROW_ON_ERROR), 200,
                        ['Content-Type' => 'application/json; charset=utf-8'] + self::HEADERS);
                }
            }
            $html = $this->app->view()->render('customer/builder-starter-pages',
                compact('base', 'path', 'plan', 'review', 'errors', 'selection', 'show', 'document', 'update'));
            return new Response($html, $status, self::HEADERS);
        } catch (DomainException) {
            return $this->unavailable(404);
        } catch (RuntimeException | JsonException) {
            return $this->unavailable(503, $base);
        }
    }

    /** @return array<string,string>|null */
    private static function fields(Request $request, bool $editing = false): ?array
    {
        $fields = [];
        $pattern = $editing ? '/\Arevise_((?:slug|title|link|headline|subhead|intro|button)_[1-9][0-9]{0,18})\z/'
            : '/\A(hide|(?:take|slug|title|link|headline|subhead|intro|button)_[1-9][0-9]{0,18})\z/';
        // Keep even a 100-page review below the native form variable limit.
        // Only the prior text travels together. It has the same allowlist and
        // version check as the individual fields from the chooser.
        /** @var mixed */
        $snapshot = $request->bodyInput('review_copy');
        if (!$editing && $snapshot !== null) {
            if (!is_string($snapshot) || strlen($snapshot) > 600000) return null;
            /** @var mixed */
            $opening = json_decode($snapshot, true, 2);
            if (!is_array($opening) || count($opening) > 400) return null;
            foreach ($opening as $name => $prior) {
                if (!is_string($name) || !preg_match('/\A(?:headline|subhead|intro|button)_[1-9][0-9]{0,18}\z/', $name)
                    || !is_string($prior) || strlen($prior) > 4096) {
                    return null;
                }
                $fields[$name] = str_replace(["\r\n", "\r"], "\n", $prior);
            }
        }
        foreach (array_keys($request->all()) as $key) {
            if (!is_string($key) || !preg_match($pattern, $key, $match)) {
                continue;
            }
            $value = $request->bodyInput($key);
            if (isset($fields[$match[1]])) return null;
            $copy = preg_match('/\A(?:headline|subhead|intro|button)_/', $match[1]) === 1;
            if (!is_string($value) || strlen($value) > ($copy ? 4096 : 1024) || !mb_check_encoding($value, 'UTF-8')
                || (($key === 'hide' || str_starts_with($key, 'take_')) && $value !== '1')) {
                return null;
            }
            $fields[$match[1]] = $copy ? str_replace(["\r\n", "\r"], "\n", $value) : $value;
        }
        return $fields;
    }

    private function unavailable(int $status, string $base = '/dashboard'): Response
    {
        $notice = match ($status) {
            403 => 'Your session needs refreshing. Reopen the page chooser and review your selection again.',
            422 => 'The selection could not be read. Open the design and choose the pages again.',
            503 => 'We could not confirm the result. Check your saved pages before trying again.',
            default => 'This design is unavailable here. Open an active website with saved pages from your own account.',
        };
        $html = $this->app->view()->render('customer/builder-starter-pages', compact('notice', 'base'));
        return new Response($html, $status, self::HEADERS);
    }
}
