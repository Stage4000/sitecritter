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

    /** @psalm-api Public POST route dispatched through the application router. */
    public function submit(Request $request): Response
    {
        try {
            $message = $this->app->forms()->submit((int) $request->route('websiteId'), (int) $request->route('pageId'), $request);
        } catch (FormRequestLimitReached $exception) {
            return new Response(
                $this->renderMessage($exception->getMessage(), 'Wait up to a minute, then return to the form and try again.', null, 'waiting'),
                429,
                self::RECEIPT_HEADERS + ['Retry-After' => (string) $exception->retryAfterSeconds],
            );
        } catch (RuntimeException $exception) {
            if ($exception->getMessage() === FormService::ATTEMPT_COLLISION_ERROR) {
                return new Response($this->renderMessage('This attempt already has a saved message',
                    'Your changes were not saved. Reopen the website to start a separate message.', null, 'collision'),
                    409, self::RECEIPT_HEADERS);
            }
            if ($exception->getMessage() === FormService::TARGET_CHANGED_ERROR) {
                return new Response($this->renderMessage('This form changed',
                    'Your message was not saved. Reopen the website and send it from the current form.', null, 'changed'), 409,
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
            return new Response($this->renderMessage($title, $text, null, $validation ? 'correction' : 'unconfirmed'), $validation ? 422 : 503, self::RECEIPT_HEADERS);
        }

        return new Response($this->renderMessage('Message received', 'Your message has been saved for the website owner. This page does not confirm an email notification.', $message, 'saved'), 200, self::RECEIPT_HEADERS);
    }

    private function renderMessage(string $title, string $message, ?string $siteNote, string $state): string
    {
        $escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $stateLabel = match ($state) {
            'saved' => 'Saved response',
            'waiting' => 'Please wait',
            'changed' => 'Not saved',
            'collision' => 'Changes not saved',
            'correction' => 'Needs correction',
            default => 'Unconfirmed',
        };
        $symbol = $state === 'saved' ? '&#10003;' : '!';
        $title = $escape($title);
        $message = $escape($message);
        $note = $siteNote !== null && trim($siteNote) !== ''
            ? '<section class="site-note-wrap" aria-labelledby="site-note"><h2 id="site-note">A note from the website</h2><p class="site-note">' . $escape($siteNote) . '</p></section>' : '';

        return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{$title}</title>
    <style>
        :root { color-scheme:light; --page:#f2f6f7; --paper:#fff; --ink:#172b37; --muted:#405866; --line:#bfd0d8; --action:#155a68; --action-ink:#fff; --status:#26745b; }
        * { box-sizing:border-box; }
        body { margin:0; min-height:100vh; display:grid; place-items:center; padding:clamp(1rem,4vw,3rem); background:radial-gradient(circle at 90% 0%,#dcebee 0,transparent 28rem),var(--page); font:18px/1.55 system-ui,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif; color:var(--ink); }
        main { position:relative; isolation:isolate; width:min(100%,46rem); padding:clamp(1.35rem,5vw,3.25rem); background:var(--paper); border:1px solid var(--line); border-radius:1.2rem; box-shadow:0 1.5rem 4rem rgba(20,48,59,.08); overflow:hidden; overflow-wrap: anywhere; }
        main::before { content:""; position:absolute; z-index:-1; width:12rem; height:12rem; inset:-6rem -5rem auto auto; border:1.75rem solid var(--status); border-radius:28%; opacity:.13; transform:rotate(25deg); }
        main::after { content:""; position:absolute; width:100%; height:.35rem; top:0; left:0; background:var(--status); }
        .receipt--waiting,.receipt--correction { --status:#a56324; }
        .receipt--changed,.receipt--collision,.receipt--unconfirmed { --status:#aa454b; }
        .receipt-head { display:flex; align-items:center; gap:1rem; margin:0 0 1.25rem; }
        .receipt-symbol { display:grid; place-items:center; flex:0 0 3.2rem; height:3.2rem; border:2px solid var(--status); border-radius:1rem; color:var(--status); font-size:1.6rem; font-weight:750; line-height:1; transform:rotate(-7deg); }
        .receipt-symbol span { transform:rotate(7deg); }
        .eyebrow { margin:0; color:var(--muted); font-size:.77rem; font-weight:750; letter-spacing:.11em; text-transform:uppercase; }
        h1 { margin:.1rem 0 0; font-size:clamp(1.75rem,5vw,2.7rem); line-height:1.12; letter-spacing:-.035em; }
        h2 { margin:0 0 .4rem; font-size:1.14rem; }
        .receipt-copy { max-width:58ch; margin:0 0 1.5rem; }
        .site-note-wrap { margin:1.5rem 0; padding:1.2rem 1.4rem; border:1px solid var(--line); border-inline-start:4px solid var(--status); border-radius:.7rem; background:var(--page); }
        .site-note { margin:0; white-space:pre-wrap; }
        .return-panel { display:grid; gap:.85rem; justify-items:start; padding-top:1.5rem; border-top:1px solid var(--line); }
        button { font:inherit; font-weight:700; min-height: 44px; padding:.7rem 1.15rem; background:var(--action); color:var(--action-ink); border:2px solid var(--action); border-radius:.6rem; cursor:pointer; }
        button:hover:not(:disabled) { text-decoration:underline; }
        button:focus-visible { outline:3px solid var(--ink); outline-offset:4px; }
        button:disabled { background:var(--page); color:var(--muted); border-color:var(--line); cursor:default; }
        .return-panel p { margin:0; color:var(--muted); font-size:.92rem; }
        @media (max-width:24rem) { .receipt-head { align-items:flex-start; } .receipt-symbol { flex-basis:2.6rem; height:2.6rem; font-size:1.3rem; } }
        @media (prefers-color-scheme:dark) { :root { color-scheme:dark; --page:#0e2029; --paper:#18303a; --ink:#f1f7f8; --muted:#c1d5db; --line:#55727f; --action:#a1e4dc; --action-ink:#10242d; --status:#8bd9ba; } body { background:radial-gradient(circle at 90% 0%,#203e48 0,transparent 28rem),var(--page); } .receipt--waiting,.receipt--correction { --status:#f3b36f; } .receipt--changed,.receipt--collision,.receipt--unconfirmed { --status:#ffadb1; } }
        @media (forced-colors:active) { main::before,main::after { display:none; } .receipt-symbol,.site-note-wrap { border-color:CanvasText; color:CanvasText; } }
    </style>
</head>
<body>
    <main class="receipt receipt--{$state}" aria-labelledby="receipt-title">
        <div class="receipt-head"><span class="receipt-symbol" aria-hidden="true"><span>{$symbol}</span></span><div><p class="eyebrow">{$stateLabel}</p><h1 id="receipt-title">{$title}</h1></div></div>
        <p class="receipt-copy">{$message}</p>
        {$note}
        <div class="return-panel"><button type="button" id="return-button" disabled>Return to the previous page</button>
        <p id="return-help">Use your browser’s Back button to return, or close this tab if there is no previous page.</p></div>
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
