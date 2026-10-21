<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\CustomerProfileInput;
use App\Services\CustomerProfileService;
use App\Services\ProfileAccessDenied;
use App\Services\ProfileConflict;

final class ProfileController
{
    public function __construct(private readonly Application $app) {}

    public function show(Request $request): Response { return $this->handle($request, false); }
    public function save(Request $request): Response { return $this->handle($request, true); }

    private function handle(Request $request, bool $saving): Response
    {
        try {
            $user = $this->app->auth()->refreshUser();
            if (!$user) { return $this->app->redirect('/login'); }
            if (in_array('admin', $user['roles'], true)) { return $this->app->redirect('/admin'); }
            $service = new CustomerProfileService($this->app);
            $profile = $service->read((int) $user['id'], (int) ($user['customer_id'] ?? 0));
        } catch (ProfileAccessDenied) {
            return new Response('Account access is unavailable.', 403);
        } catch (\Throwable) {
            return new Response('Account could not be loaded. Please try again.', 503);
        }
        $values = ['full_name' => $profile['full_name'], 'company_name' => $profile['company_name']];
        $form_version = $profile['version'];
        $errors = []; $message = ''; $status = 200; $unsaved = false;
        if ($saving) {
            $csrf = $request->input('_csrf');
            if (!is_string($csrf) || !verify_csrf($csrf)) {
                flash('danger', 'Your session expired. Reopen your account and try again.');
                return $this->app->redirect('/account');
            }
            if ($request->input('profile_identity') !== ($profile['user_id'] . ':' . $profile['customer_id'])) {
                return new Response('This account form belongs to a different account. Reopen your account.', 403);
            }
            $input = CustomerProfileInput::fromArray($request->only(['full_name', 'company_name']));
            $values = $input->values; $errors = $input->errors; $unsaved = true;
            $version = $request->input('profile_version');
            $version = is_string($version) ? $version : '';
            if (preg_match('/\A[a-f0-9]{64}\z/D', $version) !== 1) {
                $errors['form'] = 'This account form is incomplete. Review your names and save again.';
            }
            else { $form_version = $version; }
            if ($errors !== []) { $status = 422; }
            else {
                try {
                    $service->save((int) $user['id'], (int) $user['customer_id'], $input, $version);
                    flash('success', 'Account names saved.');
                    return $this->app->redirect('/account');
                } catch (ProfileAccessDenied) {
                    return new Response('Account access changed. Reopen your account before trying again.', 403);
                } catch (ProfileConflict) {
                    try { $profile = $service->read((int) $user['id'], (int) $user['customer_id']); }
                    catch (\Throwable) { return new Response('Account access could not be confirmed. Reopen your account.', 503); }
                    $status = 409;
                    $form_version = $profile['version'];
                    $message = 'Your account changed in another tab. Compare the saved names below with your edits before saving again.';
                } catch (\Throwable) {
                    $status = 503;
                    $message = 'Saving could not be confirmed. Your edits remain below. Review your account before retrying.';
                }
            }
        }
        return $this->app->render('customer/profile', compact('profile', 'values', 'errors', 'message', 'unsaved', 'form_version'), $status);
    }
}
