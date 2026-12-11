<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use PDOException;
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
        } catch (RuntimeException $error) {
            // PDOException is a RuntimeException, including the cause wrapped
            // by Database when opening a connection fails. Stripe should retry
            // a valid delivery rather than treating a storage failure as invalid input.
            if (!$error instanceof PDOException && !$error->getPrevious() instanceof PDOException) {
                return new Response('Stripe webhook was rejected.', 400, ['Content-Type' => 'text/plain']);
            }
            return new Response('Stripe webhook could not be processed.', 503, ['Content-Type' => 'text/plain']);
        } catch (\Throwable) {
            return new Response('Stripe webhook could not be processed.', 503, ['Content-Type' => 'text/plain']);
        }

        return new Response('ok', 200, ['Content-Type' => 'text/plain']);
    }
}
