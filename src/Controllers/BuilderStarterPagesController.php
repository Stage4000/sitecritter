<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\BuilderPageValidationException;
use App\Services\BuilderStarterPages;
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
        $action = null;
        $fields = [];
        if ($request->method() === 'POST') {
            if (!CsrfToken::verifyInput($request->bodyInput('_csrf'))) {
                return $this->unavailable(403, $base);
            }
            $action = $request->bodyInput('action');
            $fields = self::fields($request);
            if (!in_array($action, ['review', 'edit', 'add'], true) || $fields === null) {
                return $this->unavailable(422, $base);
            }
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
            if ($conflict !== null) {
                $errors['selection'] = $conflict;
            }
            $review = $action === 'review' && $errors === [];
            $status = $conflict !== null ? 409 : ($errors === [] ? 200 : 422);
            $html = $this->app->view()->render('customer/builder-starter-pages', compact('base', 'path', 'plan', 'review', 'errors'));
            return new Response($html, $status, self::HEADERS);
        } catch (DomainException) {
            return $this->unavailable(404);
        } catch (RuntimeException | JsonException) {
            return $this->unavailable(503, $base);
        }
    }

    /** @return array<string,string>|null */
    private static function fields(Request $request): ?array
    {
        $fields = [];
        foreach (array_keys($request->all()) as $key) {
            if (!is_string($key) || !preg_match('/\A(?:hide|(?:take|slug|title|link)_[1-9][0-9]{0,18})\z/', $key)) {
                continue;
            }
            $value = $request->bodyInput($key);
            if (!is_string($value) || strlen($value) > 1024 || !mb_check_encoding($value, 'UTF-8')
                || (($key === 'hide' || str_starts_with($key, 'take_')) && $value !== '1')) {
                return null;
            }
            $fields[$key] = $value;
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
