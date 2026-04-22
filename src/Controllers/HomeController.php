<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;

class HomeController
{
    public function __construct(private readonly Application $app)
    {
    }

    public function index(Request $request): Response
    {
        $user = $this->app->auth()->user();

        if ($user) {
            return $this->app->auth()->hasRole('admin')
                ? $this->app->redirect('/admin')
                : $this->app->redirect('/dashboard');
        }

        return $this->app->render('home', [
            'plans' => $this->app->catalog()->listPlans(),
        ]);
    }
}
