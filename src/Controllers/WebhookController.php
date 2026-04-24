<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use RuntimeException;

class WebhookController
{
    public function __construct(private readonly Application $app)
    {
    }

    public function stripe(Request $request): Response
    {
        $payload = $request->rawBody();
        $signature = (string) $request->header('Stripe-Signature', '');

        if ($payload === '' || $signature === '') {
            return new Response('Missing webhook payload or signature.', 400, ['Content-Type' => 'text/plain']);
        }

        try {
            $this->app->billing()->handleStripeWebhook($payload, $signature);
        } catch (RuntimeException $exception) {
            return new Response($exception->getMessage(), 400, ['Content-Type' => 'text/plain']);
        }

        return new Response('ok', 200, ['Content-Type' => 'text/plain']);
    }
}
