<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use Throwable;

final class AdminCustomerPreviewController
{
    public const SESSION_KEY = 'admin_customer_preview';
    private const LIFETIME_SECONDS = 600;
    private const PATH = '/admin/customer-preview';
    private const HEADERS = [
        'Cache-Control' => 'private, no-store, max-age=0',
        'Referrer-Policy' => 'no-referrer',
        'X-Robots-Tag' => 'noindex, nofollow',
        'Content-Type' => 'text/html; charset=utf-8',
    ];

    public function __construct(private readonly Application $app)
    {
    }

    public function start(Request $request): Response
    {
        $actor = $this->adminId();
        if ($actor === null || !$this->validToken($request)) {
            return $this->denied();
        }
        $target = $this->positiveId($request->route('id'));
        if ($target === null) {
            return $this->notFound();
        }
        if ($this->currentPreview($actor) !== null) {
            return $this->redirect(self::PATH);
        }

        try {
            if (!$this->target($target)) {
                return $this->notFound();
            }
            $expires = time() + self::LIFETIME_SECONDS;
            $this->app->audit()->log($actor, 'customer.preview_started', 'customer', $target, [
                'scope' => 'read_only_dashboard',
                'expires_at' => gmdate(DATE_ATOM, $expires),
            ]);
            $_SESSION[self::SESSION_KEY] = ['actor_id' => $actor, 'customer_id' => $target, 'expires_at' => $expires];
        } catch (Throwable) {
            return $this->unavailable();
        }

        return $this->redirect(self::PATH);
    }

    public function show(Request $request): Response
    {
        $actor = $this->adminId();
        if ($actor === null) {
            return $this->denied();
        }
        $preview = $this->currentPreview($actor);
        if ($preview === null) {
            return $this->redirect('/admin/customers');
        }

        try {
            $target = $this->target($preview['customer_id']);
            if (!$target) {
                unset($_SESSION[self::SESSION_KEY]);
                return $this->notFound();
            }
            $customer = $this->app->services()->customerDetail($preview['customer_id']);
            if ($customer === null || $this->currentPreview($actor) === null) {
                unset($_SESSION[self::SESSION_KEY]);
                return $this->redirect('/admin/customers');
            }
            $services = [];
            foreach ($customer['services'] as $service) {
                $services[] = [
                    'product' => (string) $service['product_name'],
                    'plan' => (string) $service['plan_name'],
                    'status' => (string) $service['status'],
                ];
            }
            $invoices = [];
            foreach ($customer['invoices'] as $invoice) {
                $invoices[] = [
                    'status' => (string) $invoice['status'],
                    'total' => (string) $invoice['total_amount'],
                    'due' => (string) ($invoice['due_at'] ?? ''),
                ];
            }

            return new Response($this->app->view()->renderStandalone('admin/customer-preview', [
                'name' => (string) $target['name'],
                'expires' => gmdate('H:i:s', $preview['expires_at']) . ' UTC',
                'services' => $services,
                'invoices' => $invoices,
            ]), 200, self::HEADERS);
        } catch (Throwable) {
            return $this->unavailable();
        }
    }

    public function end(Request $request): Response
    {
        $actor = $this->adminId();
        if ($actor === null || !$this->validToken($request)) {
            return $this->denied();
        }
        $preview = $this->currentPreview($actor);
        unset($_SESSION[self::SESSION_KEY]);
        if ($preview === null) {
            return $this->redirect('/admin/customers');
        }

        try {
            $this->app->audit()->log($actor, 'customer.preview_ended', 'customer', $preview['customer_id'], [
                'scope' => 'read_only_dashboard',
            ]);
        } catch (Throwable) {
            return new Response('Customer preview ended, but the audit record could not be confirmed.', 503, self::HEADERS);
        }

        return $this->redirect('/admin/customers/' . $preview['customer_id']);
    }

    private function adminId(): ?int
    {
        try {
            $user = $this->app->auth()->refreshUser();
            if (in_array('admin', (array) ($user['roles'] ?? []), true)) {
                $actor = $this->positiveId($user['id'] ?? null);
                if ($actor !== null) {
                    return $actor;
                }
            }
        } catch (Throwable) {
            // Reverification failure never grants access.
        }
        unset($_SESSION[self::SESSION_KEY]);
        return null;
    }

    /** @return array{actor_id:int, customer_id:int, expires_at:int}|null */
    private function currentPreview(int $actor): ?array
    {
        $preview = $_SESSION[self::SESSION_KEY] ?? null;
        $now = time();
        if (!is_array($preview) || ($preview['actor_id'] ?? null) !== $actor
            || !is_int($target = $preview['customer_id'] ?? null) || $target < 1
            || !is_int($expires = $preview['expires_at'] ?? null)
            || $expires <= $now || $expires > $now + self::LIFETIME_SECONDS) {
            unset($_SESSION[self::SESSION_KEY]);
            return null;
        }
        return ['actor_id' => $actor, 'customer_id' => $target, 'expires_at' => $expires];
    }

    /** @return array<mixed>|null */
    private function target(int $customerId): ?array
    {
        $statement = $this->app->db()->pdo()->prepare('SELECT id, name FROM customers WHERE id = :id AND status = :status');
        $statement->execute(['id' => $customerId, 'status' => 'active']);
        $customer = $statement->fetch(\PDO::FETCH_ASSOC);
        return is_array($customer) ? $customer : null;
    }

    private function validToken(Request $request): bool
    {
        $token = $request->bodyInput('_csrf');
        return is_string($token) && verify_csrf($token);
    }

    private function positiveId(mixed $value): ?int
    {
        if ((!is_int($value) && !is_string($value)) || strlen((string) $value) > strlen((string) PHP_INT_MAX)
            || preg_match('/\A[1-9][0-9]*\z/', (string) $value) !== 1) {
            return null;
        }
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $id === false ? null : $id;
    }

    private function redirect(string $path): Response
    {
        return new Response('', 303, ['Location' => $path] + self::HEADERS);
    }

    private function denied(): Response
    {
        return new Response('Customer preview access is not available.', 403, self::HEADERS);
    }

    private function notFound(): Response
    {
        return new Response('Customer preview target was not found.', 404, self::HEADERS);
    }

    private function unavailable(): Response
    {
        return new Response('Customer preview could not be confirmed. Try again later.', 503, self::HEADERS);
    }
}
