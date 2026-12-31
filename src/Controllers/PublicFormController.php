<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\FormChoiceQuestion;
use App\Services\FormReceipt;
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

    private static function missing(mixed $value): bool
    {
        return $value === null || (is_string($value) && trim($value) === '');
    }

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
                FormReceipt::render($exception->getMessage(), 'Wait up to a minute, then return to the form and try again.', null, 'waiting'),
                429,
                self::RECEIPT_HEADERS + ['Retry-After' => (string) $exception->retryAfterSeconds],
            );
        } catch (RuntimeException $exception) {
            if ($exception->getMessage() === FormService::ATTEMPT_COLLISION_ERROR) {
                return new Response(FormReceipt::render('This attempt already has a saved message',
                    'Your changes were not saved. Reopen the website to start a separate message.', null, 'collision'),
                    409, self::RECEIPT_HEADERS);
            }
            if ($exception->getMessage() === FormService::TARGET_CHANGED_ERROR) {
                return new Response(FormReceipt::render('This form changed',
                    'Your message was not saved. Reopen the website and send it from the current form.', null, 'changed'), 409,
                    self::RECEIPT_HEADERS);
            }
            $validation = in_array($exception->getMessage(), [
                FormService::REQUIRED_ERROR,
                'Enter a valid email address.',
                FormChoiceQuestion::INVALID_ANSWER,
                FormService::INPUT_FORMAT_ERROR,
                FormService::INPUT_LENGTH_ERROR,
                FormService::UNEXPECTED_FIELD_ERROR,
            ], true);
            $title = $validation ? 'Please check your message' : 'We could not confirm your message';
            $text = $validation ? $exception->getMessage() . ' Return to the form to make the correction.'
                : 'Your message may have been saved. Please check with the website owner before sending it again.';
            $missing = [];
            if ($exception->getMessage() === FormService::REQUIRED_ERROR) {
                // Only fixed field names cross the receipt boundary. Never echo
                // submitted values, or read contact details from the query.
                foreach (['name', 'email', 'message'] as $field) {
                    if (self::missing($request->bodyInput($field))) {
                        $missing[] = $field;
                    }
                }
            }
            return new Response(
                FormReceipt::render($title, $text, null, $validation ? 'correction' : 'unconfirmed', missing: $missing),
                $validation ? 422 : 503,
                self::RECEIPT_HEADERS,
            );
        }

        return new Response(FormReceipt::saved($message), 200, self::RECEIPT_HEADERS);
    }
}
