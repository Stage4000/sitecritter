<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\FormRequestLimitReached;
use App\Services\FormService;
use RuntimeException;

class PublicFormController
{
    /** @var array<string,string> */
    private const RECEIPT_HEADERS = [
        'Content-Type' => 'text/html; charset=utf-8',
        'Cache-Control' => 'private, no-store',
        'Referrer-Policy' => 'no-referrer',
        'X-Content-Type-Options' => 'nosniff',
        'X-Robots-Tag' => 'noindex, nofollow',
    ];

    public function __construct(private readonly Application $app)
    {
    }

    public function submit(Request $request): Response
    {
        try {
            $message = $this->app->forms()->submit((int) $request->route('websiteId'), (int) $request->route('pageId'), $request);
        } catch (FormRequestLimitReached $exception) {
            return new Response(
                $this->renderMessage($exception->getMessage(), 'Wait up to a minute, then return to the form and try again.'),
                429,
                self::RECEIPT_HEADERS + ['Retry-After' => (string) $exception->retryAfterSeconds],
            );
        } catch (RuntimeException $exception) {
            if ($exception->getMessage() === FormService::ATTEMPT_COLLISION_ERROR) {
                return new Response($this->renderMessage('This attempt already has a saved message',
                    'Your changes were not saved. Reopen the website to start a separate message.'),
                    409, ['Content-Type'=>'text/html; charset=utf-8']);
            }
            if ($exception->getMessage() === FormService::TARGET_CHANGED_ERROR) {
                return new Response($this->renderMessage('This form changed',
                    'Your message was not saved. Reopen the website and send it from the current form.'), 409,
                    self::RECEIPT_HEADERS);
            }
            $validation = in_array($exception->getMessage(), [
                'Name, email, and message are required.',
                'Enter a valid email address.',
                FormService::INPUT_FORMAT_ERROR,
                FormService::INPUT_LENGTH_ERROR,
                FormService::UNEXPECTED_FIELD_ERROR,
            ], true);
            $title = $validation ? 'Please check your message' : 'We could not confirm your message';
            $text = $validation ? $exception->getMessage() . ' Return to the form to make the correction.'
                : 'Your message may have been saved. Please check with the website owner before sending it again.';
            return new Response($this->renderMessage($title, $text), $validation ? 422 : 503, self::RECEIPT_HEADERS);
        }

        return new Response($this->renderMessage('Message received', 'Your message has been saved for the website owner. This page does not confirm an email notification.', $message), 200, self::RECEIPT_HEADERS);
    }

    private function renderMessage(string $title, string $message, ?string $siteNote = null): string
    {
        $escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $title = $escape($title);
        $message = $escape($message);
        $note = $siteNote !== null && trim($siteNote) !== ''
            ? '<section aria-labelledby="site-note"><h2 id="site-note">A note from the website</h2><p class="site-note">' . $escape($siteNote) . '</p></section>' : '';

        return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{$title}</title>
    <style>
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: #f8fafc; font-family: Arial, sans-serif; color: #0f172a; font-size: 18px; line-height: 1.6; }
        main { box-sizing: border-box; width: min(100%, 44rem); padding: 2rem; background: #fff; border: 1px solid #cbd5e1; border-radius: 1rem; overflow-wrap: anywhere; }
        h1 { line-height: 1.25; } h2 { font-size: 1.15rem; }
        button { font: inherit; min-height: 44px; padding: 10px 18px; background: #124a83; color: #fff; border: 2px solid #124a83; border-radius: 6px; cursor: pointer; }
        button:focus-visible { outline: 3px solid #0f172a; outline-offset: 4px; }
        button:disabled { background: #e2e8f0; color: #334155; border-color: #94a3b8; cursor: default; }
        .site-note { white-space: pre-wrap; }
    </style>
</head>
<body>
    <main aria-labelledby="receipt-title">
        <h1 id="receipt-title">{$title}</h1>
        <p>{$message}</p>
        {$note}
        <button type="button" id="return-button" disabled>Return to the previous page</button>
        <p id="return-help">Use your browser’s Back button to return, or close this tab if there is no previous page.</p>
    </main>
    <script>
        const returnButton = document.getElementById('return-button');
        if (window.history.length > 1) {
            returnButton.disabled = false;
            returnButton.addEventListener('click', () => window.history.back());
        }
    </script>
</body>
</html>
HTML;
    }
}
