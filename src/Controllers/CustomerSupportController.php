<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\CustomerSupportGrants;
use App\Services\CustomerSupportDrafts;
use DomainException;
use PDO;
use Throwable;

final class CustomerSupportController
{
    private const HEADERS = ['Cache-Control' => 'private, no-store, max-age=0', 'Referrer-Policy' => 'no-referrer'];

    public function __construct(private readonly Application $app)
    {
    }

    public function consent(Request $request): Response
    {
        return $this->controlled('customer', function (int $actor, ?int $customer): Response {
            return $this->render('support/consent', [
                'grants' => $this->grants()->forCustomerUser($actor, (int) $customer),
                'now' => time(),
            ]);
        });
    }

    public function grant(Request $request): Response
    {
        return $this->controlled('customer', function (int $actor, ?int $customer) use ($request): Response {
            if (!$this->tokenValid($request)) {
                return $this->denied(403);
            }
            $raw = $request->bodyInput('support_code');
            if (!is_string($raw) || strlen($raw) > 60 || !preg_match('/\A[0-9a-f]{40}\z/i', trim($raw))
                || $request->bodyInput('confirm_read_only') !== 'yes') {
                \App\Support\FlashMessages::add('danger', 'Enter your support code and confirm read-only access.');
                return $this->redirect('/account/support');
            }
            $this->grants()->grant($actor, (int) $customer, strtolower(trim($raw)));
            \App\Support\FlashMessages::add('success', 'Read-only support granted. You can revoke this access below.');
            return $this->redirect('/account/support');
        });
    }

    public function revoke(Request $request): Response
    {
        return $this->controlled('customer', function (int $actor, ?int $customer) use ($request): Response {
            if (!$this->tokenValid($request)) {
                return $this->denied(403);
            }
            $grant = CustomerSupportGrants::id($request->route('id'));
            if ($grant === null) {
                return $this->denied(404);
            }
            $this->grants()->revoke($grant, $actor, (int) $customer);
            \App\Support\FlashMessages::add('success', 'Support access revoked.');
            return $this->redirect('/account/support');
        });
    }

    public function code(Request $request): Response
    {
        return $this->controlled('admin', function (int $actor) use ($request): Response {
            if (!$this->tokenValid($request)) {
                return $this->denied(403);
            }
            $customer = CustomerSupportGrants::id($request->route('id'));
            if ($customer === null) {
                return $this->denied(404);
            }
            return $this->render('support/code', [
                'customerId' => $customer,
                'code' => $this->grants()->issueCode($actor, $customer),
            ]);
        });
    }

    public function start(Request $request): Response
    {
        return $this->controlled('admin', function (int $actor) use ($request): Response {
            if (!$this->tokenValid($request) || isset($_SESSION[CustomerSupportGrants::SESSION_KEY])) {
                return $this->denied(403);
            }
            $grant = CustomerSupportGrants::id($request->bodyInput('grant_id'));
            $customer = CustomerSupportGrants::id($request->route('id'));
            if ($grant === null || $customer === null) {
                return $this->denied(404);
            }
            $_SESSION[CustomerSupportGrants::SESSION_KEY] = $this->grants()->start($grant, $actor, $customer);
            return $this->redirect('/dashboard');
        });
    }

    public function switchAdmin(Request $request): Response
    {
        return $this->controlled('admin', function (int $actor) use ($request): Response {
            if (!$this->tokenValid($request) || isset($_SESSION[CustomerSupportGrants::SESSION_KEY])) {
                return $this->denied(403);
            }
            $rawTarget = $request->bodyInput('target_user_id');
            $workspaceOnly = $request->bodyInput('customer_workspace') === '1' && $rawTarget === null;
            $target = CustomerSupportGrants::id($rawTarget);
            $customer = CustomerSupportGrants::id($request->route('id'));
            if ($customer === null || ($target === null && !$workspaceOnly)) {
                return $this->denied(404);
            }
            $_SESSION[CustomerSupportGrants::SESSION_KEY] = $this->grants()->startAdminSwitch($actor, $customer, $target);
            unset($_SESSION['admin_customer_preview'], $_SESSION['admin_customer_create_nonce']);
            return $this->redirect('/dashboard');
        });
    }

    public function end(Request $request): Response
    {
        return $this->controlled('admin', function (int $actor) use ($request): Response {
            if (!$this->tokenValid($request)) {
                return $this->denied(403);
            }
            $session = CustomerSupportGrants::session();
            unset($_SESSION[CustomerSupportGrants::SESSION_KEY]);
            if (!$session) {
                return $this->redirect('/admin/customers');
            }
            $this->grants()->end($session, $actor);
            \App\Support\FlashMessages::add('success', 'Support session ended. You’re back in the admin panel.');
            return $this->redirect('/admin/customers/' . $session['customer_id']);
        });
    }

    public function service(Request $request): Response
    {
        if (!$this->app->auth()->inCustomerSupport()) {
            return $this->denied(404);
        }
        $customer = CustomerSupportGrants::id($this->app->auth()->user()['customer_id'] ?? null);
        $id = CustomerSupportGrants::id($request->route('id'));
        if ($id === null || $customer === null) {
            return $this->denied(404);
        }
        $statement = $this->app->db()->prepare(
            'SELECT s.name, s.status, p.name AS product_name, pl.name AS plan_name
             FROM services s JOIN plans pl ON pl.id = s.plan_id JOIN products p ON p.id = pl.product_id
             WHERE s.id = :id AND s.customer_id = :customer'
        );
        $statement->execute(['id' => $id, 'customer' => $customer]);
        $service = $statement->fetch(PDO::FETCH_ASSOC);
        if (!is_array($service)) {
            return $this->denied(404);
        }
        $switched = $this->isSwitched();
        $pages = $switched ? (new CustomerSupportDrafts($this->app))->pages($customer, $id) : [];
        return $this->render('support/service', ['service' => $service, 'serviceId' => $id, 'pages' => $pages, 'switched' => $switched]);
    }

    public function draft(Request $request): Response
    {
        if (!$this->isSwitched()) {
            return $this->denied(404);
        }
        $customer = CustomerSupportGrants::id($this->app->auth()->user()['customer_id'] ?? null);
        $target = CustomerSupportGrants::id($this->app->auth()->user()['id'] ?? null);
        $service = CustomerSupportGrants::id($request->route('id'));
        $page = CustomerSupportGrants::id($request->route('pageId'));
        $session = CustomerSupportGrants::session();
        if ($customer === null || $service === null || $page === null || !$session || $session['customer_id'] !== $customer) {
            return $this->denied(404);
        }
        $drafts = new CustomerSupportDrafts($this->app);
        try {
            $editor = $drafts->editor($customer, $service, $page);
        } catch (DomainException) {
            return $this->denied(404);
        }
        if ($request->method() === 'POST') {
            $revision = CustomerSupportGrants::id($request->bodyInput('revision_id'));
            $input = $request->bodyInput('text');
            if (!$this->tokenValid($request) || $revision === null || !is_array($input) || $input === []
                || array_diff_key($input, $editor['fields']) !== []) {
                return $this->denied(403);
            }
            $changes = [];
            foreach ($input as $name => $value) {
                if (!is_string($name) || !is_string($value)) {
                    return $this->denied(403);
                }
                $changes[$name] = $value;
            }
            try {
                $drafts->save($session, $target, $service, $page, $revision, $changes);
                \App\Support\FlashMessages::add('success', 'Builder draft saved; nothing was published.');
            } catch (DomainException $exception) {
                \App\Support\FlashMessages::add('danger', $exception->getMessage());
            }
            return $this->redirect('/support/services/' . $service . '/pages/' . $page);
        }
        return $this->render('support/draft', ['serviceId' => $service, 'pageId' => $page, 'editor' => $editor]);
    }

    private function isSwitched(): bool
    {
        return $this->app->auth()->inCustomerSupport() && ($this->app->auth()->user()['support_mode'] ?? null) === 'admin_switch';
    }

    /** @param callable(int,?int):Response $operation */
    private function controlled(string $role, callable $operation): Response
    {
        if ($this->app->config('customer_support_enabled', false) !== true || $this->app->auth()->inCustomerSupport()) {
            return $this->denied(404);
        }
        try {
            $identity = $this->app->auth()->refreshRealUser();
            $actor = CustomerSupportGrants::id($identity['id'] ?? null);
            $customer = CustomerSupportGrants::id($identity['customer_id'] ?? null);
            $roles = $identity['roles'] ?? null;
            if ($actor === null || !is_array($roles) || !in_array($role, $roles, true)
                || ($role === 'customer' && ($customer === null || in_array('admin', $roles, true)))) {
                return $this->denied(403);
            }
            return $operation($actor, $customer);
        } catch (DomainException) {
            return $this->denied(403);
        } catch (Throwable) {
            return new Response('Support access could not be confirmed. Return to your panel and retry.', 503, self::HEADERS);
        }
    }

    private function grants(): CustomerSupportGrants
    {
        return new CustomerSupportGrants($this->app);
    }

    private function tokenValid(Request $request): bool
    {
        $csrf = $request->bodyInput('_csrf');
        return is_string($csrf) && \App\Support\CsrfToken::verify($csrf);
    }

    /** @param array<string,mixed> $data */
    private function render(string $view, array $data): Response
    {
        return $this->app->render($view, $data)->withHeaders(self::HEADERS);
    }

    private function denied(int $status): Response
    {
        return new Response('This support operation is not available.', $status, self::HEADERS);
    }

    private function redirect(string $path): Response
    {
        return $this->app->redirect($path, 303)->withHeaders(self::HEADERS);
    }
}
