<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Support\CsrfToken;
use App\Support\FlashMessages;
use Throwable;

final class AdminCustomerController
{
    public function __construct(private readonly Application $app)
    {
    }

    public function create(Request $request): Response
    {
        $admin = $this->admin();
        if ($admin instanceof Response) {
            return $admin;
        }

        return $this->renderForm((int) $admin['id'], '', '', []);
    }

    public function store(Request $request): Response
    {
        $admin = $this->admin();
        if ($admin instanceof Response) {
            return $admin;
        }

        $token = $request->bodyInput('_csrf');
        if (!is_string($token) || !CsrfToken::verify($token)) {
            FlashMessages::add('danger', 'Your session expired. Open the form and try again.');

            return $this->app->redirect('/admin/customers/new', 303);
        }

        $nonce = $request->bodyInput('customer_form');
        if (!is_string($nonce) || !isset($_SESSION['admin_customer_create_nonce'])
            || !is_array($_SESSION['admin_customer_create_nonce'])
            || ($_SESSION['admin_customer_create_nonce']['actor_id'] ?? null) !== (int) $admin['id']
            || !is_string($_SESSION['admin_customer_create_nonce']['token'] ?? null)
            || !hash_equals($_SESSION['admin_customer_create_nonce']['token'], $nonce)) {
            FlashMessages::add('warning', 'This form has already been used or replaced. Check the customer list before trying again.');

            return $this->app->redirect('/admin/customers', 303);
        }

        $name = $request->bodyInput('name');
        $email = $request->bodyInput('billing_email');
        $name = is_string($name) ? trim($name) : '';
        $email = is_string($email) ? strtolower(trim($email)) : '';
        $errors = [];
        if ($name === '' || strlen($name) > 255 || preg_match('/[\x00-\x1F\x7F]/', $name) !== 0 || preg_match('//u', $name) !== 1) {
            $errors['name'] = 'Enter a customer name of up to 255 bytes.';
        }
        if ($email === '' || strlen($email) > 255 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors['billing_email'] = 'Enter a valid billing email address.';
        }
        if ($errors !== []) {
            return $this->renderForm((int) $admin['id'], substr($name, 0, 255), substr($email, 0, 255), $errors, 422);
        }

        $pdo = $this->app->db()->pdo();
        try {
            $pdo->beginTransaction();
            $insert = $pdo->prepare(
                'INSERT INTO customers (name, billing_email, status, created_at, updated_at)
                 VALUES (:name, :email, :status, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)'
            );
            $insert->execute(['name' => $name, 'email' => $email, 'status' => 'active']);
            $customerId = (int) $pdo->lastInsertId();
            if ($customerId < 1) {
                throw new \RuntimeException('Customer identifier unavailable.');
            }
            $this->app->audit()->log((int) $admin['id'], 'admin.customer_created', 'customer', $customerId);
            $pdo->commit();
        } catch (Throwable) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            FlashMessages::add('danger', 'The customer record could not be confirmed. Check the customer list before retrying.');

            return $this->app->redirect('/admin/customers', 303);
        }
        unset($_SESSION['admin_customer_create_nonce']);
        FlashMessages::add('success', 'Customer record added. No sign-in was created and no email was sent.');

        return $this->app->redirect('/admin/customers/' . $customerId, 303);
    }

    /** @return array<mixed>|Response */
    private function admin(): array|Response
    {
        $user = $this->app->auth()->refreshUser();
        if ($user === null) {
            return $this->app->redirect('/login');
        }
        if (!in_array('admin', $user['roles'] ?? [], true) || (int) ($user['id'] ?? 0) < 1) {
            return $this->app->redirect('/dashboard');
        }

        return $user;
    }

    /** @param array<string, string> $errors */
    private function renderForm(int $actorId, string $name, string $email, array $errors, int $status = 200): Response
    {
        $nonce = bin2hex(random_bytes(24));
        $_SESSION['admin_customer_create_nonce'] = ['actor_id' => $actorId, 'token' => $nonce];

        return $this->app->render('admin/customer-new', [
            'documentTitle' => 'Add customer',
            'name' => $name,
            'billingEmail' => $email,
            'errors' => $errors,
            'customerFormNonce' => $nonce,
        ], $status);
    }
}
