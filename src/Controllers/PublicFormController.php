<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use RuntimeException;

class PublicFormController
{
    public function __construct(private readonly Application $app)
    {
    }

    public function submit(Request $request): Response
    {
        try {
            $message = $this->app->forms()->submit((int) $request->route('websiteId'), (int) $request->route('pageId'), $request);
        } catch (RuntimeException $exception) {
            return new Response($this->renderMessage('Submission failed', $exception->getMessage()), 422, [
                'Content-Type' => 'text/html; charset=utf-8',
            ]);
        }

        return new Response($this->renderMessage('Message sent', $message), 200, [
            'Content-Type' => 'text/html; charset=utf-8',
        ]);
    }

    private function renderMessage(string $title, string $message): string
    {
        $title = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
        $message = htmlspecialchars($message, ENT_QUOTES, 'UTF-8');

        return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{$title}</title>
    <style>
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: #f8fafc; font-family: Arial, sans-serif; color: #0f172a; }
        article { max-width: 40rem; padding: 2rem; background: #fff; border: 1px solid #e2e8f0; border-radius: 1rem; text-align: center; }
        a { color: #0d6efd; text-decoration: none; }
    </style>
</head>
<body>
    <article>
        <h1>{$title}</h1>
        <p>{$message}</p>
        <p><a href="javascript:history.back()">Return to the previous page</a></p>
    </article>
</body>
</html>
HTML;
    }
}
