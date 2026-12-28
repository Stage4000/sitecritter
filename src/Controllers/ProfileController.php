<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Support\CsrfToken;
use App\Support\FlashMessages;
use App\Services\CustomerProfileInput;
use App\Services\CustomerProfileService;
use App\Services\PlatformSuperAdmin;
use App\Services\ProfileAccessDenied;
use App\Services\ProfileConflict;

final class ProfileController
{
    public function __construct(private readonly Application $app) {}

    /** @psalm-api Registered GET /account route. */
    public function show(Request $request): Response { return $this->handle($request, false); }
    /** @psalm-api Registered POST /account route. */
    public function save(Request $request): Response { return $this->handle($request, true); }

    private function handle(Request $request, bool $saving): Response
    {
        $checking = !$saving && $request->header('X-SiteCritter-Profile') !== null;
        $json = $checking || ($saving && str_contains(strtolower(self::stringValue($request->header('Accept'))), 'application/json'));
        try {
            $user = $this->app->auth()->refreshUser();
            if ($user === null || $user === []) {
                if ($json) return $this->json(['ok' => false, 'message' => 'Sign in again before saving your account.'], 401);
                if ($saving) FlashMessages::add('warning', 'Your names were not saved. Sign in, then open Account settings and enter them again.');
                return $this->app->redirect('/login');
            }
            if (!isset($user['id']) || !is_array($user['roles'] ?? null)) throw new ProfileAccessDenied();
            if (in_array('admin', $user['roles'], true)) { return $json ? $this->json(['ok' => false, 'message' => 'This account form is unavailable.'], 403) : $this->app->redirect('/admin'); }
            $service = new CustomerProfileService($this->app);
            $profile = $service->read((int) $user['id'], (int) ($user['customer_id'] ?? 0));
        } catch (ProfileAccessDenied) {
            if ($json) return $this->json(['ok' => false, 'message' => 'Account access is unavailable. Reopen your account.'], 403);
            return new Response('Account access is unavailable.', 403);
        } catch (\Throwable) {
            if ($json) return $this->json(['ok' => false, 'message' => 'Account could not be loaded. Your edits remain on this page.'], 503);
            return new Response('Account could not be loaded. Please try again.', 503);
        }
        if ($checking) {
            // Only reconnect the original user's form. Never replay edits or advance its revision.
            $identity = $profile['user_id'] . ':' . $profile['customer_id'];
            if (!PlatformSuperAdmin::isDirectSession() || $request->header('Accept') !== 'application/json'
                || $request->header('X-SiteCritter-Profile') !== $identity) {
                return $this->json(['ok' => false], 403);
            }
            return $this->json(['ok' => true, 'identity' => $identity, 'csrf' => CsrfToken::issue()]);
        }

        $values = ['full_name' => $profile['full_name'], 'company_name' => $profile['company_name']];
        $form_version = $profile['version'];
        $errors = []; $message = ''; $status = 200; $unsaved = false; $discardSafe = true;
        if ($saving) {
            if (!CsrfToken::verifyInput($request->input('_csrf'))) {
                if ($json) return $this->json(['ok' => false, 'message' => 'Your session expired. Reopen your account before retrying.'], 419);
                FlashMessages::add('danger', 'Your session expired. Your names were not saved. Enter them again on this page.');
                return $this->app->redirect('/account');
            }
            if ($request->input('profile_identity') !== ($profile['user_id'] . ':' . $profile['customer_id'])) {
                if ($json) return $this->json(['ok' => false, 'message' => 'This form belongs to a different account. Reopen your account.'], 403);
                return new Response('This account form belongs to a different account. Reopen your account.', 403);
            }
            $input = CustomerProfileInput::fromArray($request->only(['full_name', 'company_name']));
            $values = $input->values; $errors = $input->errors; $unsaved = true;
            $version = self::stringValue($request->input('profile_version'));
            if (preg_match('/\A[a-f0-9]{64}\z/D', $version) !== 1) {
                $errors['form'] = 'This account form is incomplete. Review your names and save again.';
            }
            else { $form_version = $version; }
            if ($errors !== []) { $status = 422; }
            else {
                try {
                    $saved = $service->save($profile['user_id'], $profile['customer_id'], $input, $version);
                    if ($json) return $this->json(['ok' => true, 'message' => 'Account names saved.', 'profile' => $this->snapshot($saved)]);
                    FlashMessages::add('success', 'Account names saved.');
                    return $this->app->redirect('/account');
                } catch (ProfileAccessDenied) {
                    if ($json) return $this->json(['ok' => false, 'message' => 'Account access changed. Reopen your account before trying again.'], 403);
                    return new Response('Account access changed. Reopen your account before trying again.', 403);
                } catch (ProfileConflict) {
                    try { $profile = $service->read($profile['user_id'], $profile['customer_id']); }
                    catch (\Throwable) { return $json ? $this->json(['ok' => false, 'message' => 'Account access could not be confirmed. Reopen your account.'], 503) : new Response('Account access could not be confirmed. Reopen your account.', 503); }
                    $status = 409;
                    $form_version = $profile['version'];
                    $message = 'Your account changed in another tab. Compare the saved names below with your edits before saving again.';
                    if ($json) return $this->json(['ok' => false, 'message' => $message, 'current' => $this->snapshot($profile)], 409);
                } catch (\Throwable) {
                    $status = 503; $discardSafe = false;
                    $message = 'Saving could not be confirmed. Your edits remain below. Review your account before retrying.';
                }
            }
        }
        if ($json) return $this->json(['ok' => false, 'message' => $message !== '' ? $message : 'Review the highlighted fields and save again.', 'errors' => $errors], $status);
        return $this->app->render('customer/profile', compact('profile', 'values', 'errors', 'message', 'unsaved', 'form_version', 'discardSafe'), $status);
    }

    /**
     * @param array{user_id:int, customer_id:int, full_name:string, company_name:string, email:string, billing_email:string, version:string} $profile
     * @return array<string,string>
     */
    private function snapshot(array $profile): array
    {
        return ['identity' => $profile['user_id'] . ':' . $profile['customer_id'], 'version' => $profile['version'],
            'full_name' => $profile['full_name'], 'company_name' => $profile['company_name']];
    }

    private static function stringValue(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    /** @param array<mixed> $body */
    private function json(array $body, int $status = 200): Response
    {
        return new Response(json_encode($body, JSON_THROW_ON_ERROR), $status,
            ['Content-Type' => 'application/json; charset=utf-8', 'Cache-Control' => 'no-store', 'Vary' => 'Accept']);
    }
}
