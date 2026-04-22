<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use RuntimeException;

class AuthController
{
    public function __construct(private readonly Application $app)
    {
    }

    public function showLogin(Request $request): Response
    {
        return $this->app->render('auth/login');
    }

    public function login(Request $request): Response
    {
        if (!verify_csrf((string) $request->input('_csrf'))) {
            flash('danger', 'Your session expired. Please try again.');

            return $this->app->redirect('/login');
        }

        remember_input($request->all());

        $success = $this->app->auth()->attempt(
            (string) $request->input('email'),
            (string) $request->input('password')
        );

        if (!$success) {
            flash('danger', 'Invalid email or password.');

            return $this->app->redirect('/login');
        }

        clear_old_input();

        return $this->app->auth()->hasRole('admin')
            ? $this->app->redirect('/admin')
            : $this->app->redirect('/dashboard');
    }

    public function showRegister(Request $request): Response
    {
        return $this->app->render('auth/register');
    }

    public function register(Request $request): Response
    {
        if (!verify_csrf((string) $request->input('_csrf'))) {
            flash('danger', 'Your session expired. Please try again.');

            return $this->app->redirect('/register');
        }

        remember_input($request->all());

        $companyName = trim((string) $request->input('company_name'));
        $fullName = trim((string) $request->input('full_name'));
        $email = trim((string) $request->input('email'));
        $password = (string) $request->input('password');

        if ($companyName === '' || $fullName === '' || $email === '' || strlen($password) < 10) {
            flash('danger', 'Provide company name, full name, email, and a password of at least 10 characters.');

            return $this->app->redirect('/register');
        }

        try {
            $this->app->auth()->registerCustomer($companyName, $fullName, $email, $password);
        } catch (RuntimeException $exception) {
            flash('danger', $exception->getMessage());

            return $this->app->redirect('/register');
        }

        clear_old_input();
        flash('success', 'Account created. You can now purchase your first website plan.');

        return $this->app->redirect('/catalog');
    }

    public function logout(Request $request): Response
    {
        if (verify_csrf((string) $request->input('_csrf'))) {
            $this->app->auth()->logout();
        }

        flash('success', 'You have been signed out.');

        return $this->app->redirect('/');
    }
}
