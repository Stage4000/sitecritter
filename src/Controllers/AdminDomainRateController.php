<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\DomainRateEditor;
use App\Services\PlatformSuperAdmin;
use App\Support\CsrfToken;
use App\Support\FlashMessages;
use DomainException;
use InvalidArgumentException;
use Throwable;

final class AdminDomainRateController
{
    private const HEADERS = ['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer'];

    public function __construct(private readonly Application $app) {}

    /** @psalm-api Annual rate editor for a single catalog plan. */
    public function handle(Request $request): Response
    {
        $access = (new PlatformSuperAdmin($this->app))->currentAccess();
        $actor = PlatformSuperAdmin::id($this->app->auth()->user()['id'] ?? null);
        if ($access === null || $actor === null || !$this->app->auth()->hasRole('admin')) {
            return new Response('Direct Super admin access required.', 403, self::HEADERS);
        }
        $id = PlatformSuperAdmin::id($request->route('id'));
        if ($id === null) {
            return new Response('Annual plan unavailable.', 404, self::HEADERS);
        }
        $submit = $request->method() === 'POST';
        if ($submit && !CsrfToken::verifyInput($request->bodyInput('_csrf'))) {
            return new Response('Reopen the plan before submitting a price.', 403, self::HEADERS);
        }

        $editor = new DomainRateEditor($this->app);
        $status = 200;
        $error = $proposal = $plan = null;
        $extension = $amount = '';
        try {
            $plan = $editor->plan($id);
            if ($plan === null) {
                $status = 404;
                $error = 'This annual plan is unavailable. Check whether it was removed from sale.';
            } elseif (!$submit) {
                $extension = $plan['suffix'] ?? '';
                $amount = $plan['renewal'] ?? '';
            } else {
                $intent = $request->bodyInput('intent');
                $version = self::field($request->bodyInput('version'), 64);
                $extension = self::field($request->bodyInput('extension'), 80);
                $amount = self::field($request->bodyInput('amount'), 24);
                if (!in_array($intent, ['review', 'edit', 'save'], true)) {
                    throw new InvalidArgumentException('Review both prices before saving.');
                }
                $candidate = DomainRateEditor::propose($plan, $version, $extension, $amount);
                if ($intent !== 'edit') {
                    $proposal = $candidate;
                }
                if ($intent === 'save') {
                    if ($request->bodyInput('confirm') !== 'yes') {
                        throw new InvalidArgumentException('Confirm the extension and both prices before saving.');
                    }
                    $editor->save($id, $actor, $version, $extension, $amount, self::field($request->bodyInput('review'), 64));
                    FlashMessages::add('success', 'Renewal price saved for new quotes. Existing registrations keep their terms.');
                    return new Response('', 303, self::HEADERS + ['Location' => '/admin/products/' . $id . '/renewal']);
                }
            }
        } catch (InvalidArgumentException $failure) {
            $error = $failure->getMessage();
            $status = 422;
        } catch (DomainException $failure) {
            $error = $failure->getMessage();
            $status = 409;
        } catch (Throwable) {
            $error = 'We couldn’t confirm the saved prices. Reopen the plan and check both amounts before trying again.';
            $status = 503;
        }
        return $this->app->render('admin/domain-rate', compact(
            'id', 'plan', 'extension', 'amount', 'proposal', 'error', 'status'
        ), $status)->withHeaders(self::HEADERS);
    }

    private static function field(mixed $value, int $limit): string
    {
        return is_string($value) && strlen($value) <= $limit ? $value : '';
    }
}
