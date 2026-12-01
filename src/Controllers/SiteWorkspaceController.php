<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\InvalidFormAlertRecipient;
use RuntimeException;

final class SiteWorkspaceController
{
    public function __construct(private readonly Application $app) {}

    public function messages(Request $request): Response { return $this->show($request, false); }
    public function message(Request $request): Response { return $this->show($request, true); }

    public function emailSettings(Request $request): Response { return $this->settings($request, false); }
    public function saveEmailSettings(Request $request): Response { return $this->settings($request, true); }

    private function settings(Request $request, bool $saving): Response
    {
        try {
            $user = $this->app->auth()->refreshUser();
            if (!$user) { return $this->app->redirect('/login'); }
            if (in_array('admin', (array)($user['roles'] ?? []), true)) { return $this->app->redirect('/admin'); }
            $serviceId = $this->positiveId($request->route('id'));
            $customerId = (int)($user['customer_id'] ?? 0);
            $saved = $this->app->formDelivery()->settingsForCustomer($customerId, $serviceId);
        } catch (\DomainException) { return $this->app->render('customer/messages-unavailable', [], 404); }
        catch (\Throwable) { return $this->app->render('customer/messages-unavailable', [], 503); }
        $values = ['recipient'=>(string)$saved['recipient'], 'enabled'=>(bool)$saved['enabled']];
        $revision = (int)$saved['revision']; $notice = ''; $status = 200; $unsaved = false; $savePaused = false;
        $recipientInvalid = false;
        if ($saving) {
            $raw = $request->input('recipient');
            $values = ['recipient'=>is_string($raw) ? $raw : '', 'enabled'=>$request->input('enabled') === '1'];
            $unsaved = true; $csrf = $request->input('_csrf');
            if (!is_string($csrf) || !verify_csrf($csrf)) {
                $notice = 'Your session needs refreshing. Keep this page open and compare your edits with a fresh copy.'; $status = 422; $savePaused = true;
            } else {
                try {
                    $revision = $this->revision($request->input('revision'));
                    if (!is_string($raw) || ($request->input('enabled') !== null && $request->input('enabled') !== '1')) { throw new \DomainException('Invalid form values.'); }
                    $this->app->formDelivery()->saveSettings($customerId, $serviceId, $raw, $values['enabled'], $revision, (int)$user['id']);
                    flash('success', 'Email alert settings saved.');
                    return $this->app->redirect('/services/' . $serviceId . '/forms/email-settings');
                } catch (\App\Services\FormDeliveryConflict) {
                    try { $saved = $this->app->formDelivery()->settingsForCustomer($customerId, $serviceId); $revision = (int)$saved['revision']; }
                    catch (\Throwable) { return $this->app->render('customer/messages-unavailable', [], 503); }
                    $notice = 'These settings changed in another tab. Compare the saved address below with your edits before saving again.'; $status = 409; $savePaused = true;
                } catch (InvalidFormAlertRecipient $exception) {
                    $recipientInvalid = true;
                    $notice = $exception->getMessage();
                    $status = 422;
                } catch (\DomainException) {
                    $notice = 'Check the email address and reopen these settings if the page is out of date. Your edits have not been confirmed saved.'; $status = 422;
                } catch (\Throwable) {
                    $notice = 'Saving could not be confirmed. Your edits are still below. Check the saved settings before trying again.'; $status = 503; $savePaused = true;
                }
            }
        }
        $context = array_merge($saved, ['values'=>$values, 'revision'=>$revision, 'notice'=>$notice, 'recipientInvalid'=>$recipientInvalid, 'unsaved'=>$unsaved, 'savePaused'=>$savePaused, 'workspaceSection'=>'email', 'message'=>null]);
        return $this->app->render('customer/email-alert-settings', $context, $status);
    }

    public function retryEmail(Request $request): Response
    {
        try {
            $user = $this->app->auth()->refreshUser();
            if (!$user) { return $this->app->redirect('/login'); }
            if (in_array('admin', (array)($user['roles'] ?? []), true)) { return $this->app->redirect('/admin'); }
            $serviceId = $this->positiveId($request->route('id'));
            $submissionId = $this->positiveId($request->route('submissionId'));
            $path = $this->messagePath($request, $serviceId, $submissionId);
            $customerId = (int)($user['customer_id'] ?? 0);
            $this->app->formDelivery()->settingsForCustomer($customerId, $serviceId);
        } catch (\Throwable) { return $this->app->render('customer/messages-unavailable', [], 404); }
        $csrf = $request->input('_csrf');
        if (!is_string($csrf) || !verify_csrf($csrf)) {
            flash('warning', 'Your session expired. Reopen this message before trying again.');
        } else {
            try {
                $this->app->formDelivery()->retryForCustomer($customerId, $serviceId, $submissionId, $this->revision($request->input('revision')), (int)$user['id']);
                flash('success', 'The email alert is queued. This does not confirm delivery.');
            } catch (\App\Services\FormDeliveryConflict|\DomainException) {
                flash('warning', 'This email alert cannot be retried safely with the current settings. Review its status and email settings.');
            } catch (\Throwable) {
                flash('warning', 'The retry could not be confirmed. Check the status before trying again.');
            }
        }
        return $this->app->redirect($path);
    }

    public function changeInboxStatus(Request $request): Response
    {
        try {
            $user = $this->app->auth()->refreshUser();
            if (!$user) { return $this->app->redirect('/login'); }
            $roles = (array) ($user['roles'] ?? []);
            if (in_array('admin', $roles, true)) { return $this->app->redirect('/admin'); }
            if (!in_array('customer', $roles, true)) { return $this->app->render('customer/messages-unavailable', [], 404); }

            $service = $this->positiveId($request->route('id'));
            $submission = $this->positiveId($request->route('submissionId'));
            $customer = $this->positiveId($user['customer_id'] ?? null);
            $actor = $this->positiveId($user['id'] ?? null);
            $path = $this->messagePath($request, $service, $submission);
        } catch (\Throwable) {
            return $this->app->render('customer/messages-unavailable', [], 404);
        }

        $csrf = $request->bodyInput('_csrf');
        if (!is_string($csrf) || !verify_csrf($csrf)) {
            flash('warning', 'Your session needs refreshing. Reopen this message and try again.');
            return $this->app->redirect($path);
        }
        try {
            $action = $request->bodyInput('action');
            if (!in_array($action, ['archive', 'restore'], true)) {
                throw new \DomainException('Invalid inbox action.');
            }
            $result = $this->app->forms()->changeInboxStatus($customer, $service, $submission, $actor,
                $this->revision($request->bodyInput('revision')), $action === 'archive');
            if ($result === 'unavailable') {
                return $this->app->render('customer/messages-unavailable', [], 404);
            }
            if ($result === 'saved') {
                flash('success', $action === 'archive' ? 'Message moved to the archive.' : 'Message restored to your inbox.');
            } else {
                flash('warning', 'This message changed in another tab. Check its current status below.');
            }
        } catch (\DomainException) {
            flash('warning', 'Open the current message before changing its inbox status.');
        } catch (\Throwable) {
            flash('warning', 'The change could not be confirmed. Check the saved message before trying again.');
        }
        return $this->app->redirect($path);
    }

    private function revision(mixed $value): int
    {
        if ((!is_string($value) && !is_int($value)) || preg_match('/\A(?:0|[1-9][0-9]*)\z/D', (string)$value) !== 1
            || filter_var($value, FILTER_VALIDATE_INT, ['options'=>['min_range'=>0]]) === false) { throw new \DomainException('Invalid settings version.'); }
        return (int)$value;
    }

    private function show(Request $request, bool $detail): Response
    {
        $user = $this->app->auth()->user();
        if (!$user) { return $this->app->redirect('/login'); }
        if ($this->app->auth()->hasRole('admin')) { return $this->app->redirect('/admin'); }
        try {
            $serviceId = $this->positiveId($request->route('id'));
            $before = $this->inboxCursor($request);
            $submission = $detail ? $this->positiveId($request->route('submissionId')) : null;
            $context = $this->app->forms()->workspace((int)($user['customer_id'] ?? 0), $serviceId, $before,
                $submission, $request->input('view') === 'archived', $request->input('alerts') === 'attention');
            $context['canChangeInbox'] = in_array('customer', (array)($user['roles'] ?? []), true);
        } catch (RuntimeException $error) {
            return $this->app->render('customer/messages-unavailable', [], 404);
        }
        return $this->app->render($detail ? 'customer/message-detail' : 'customer/messages-index', $context);
    }

    private function messagePath(Request $request, int $service, int $submission): string
    {
        $query = http_build_query(['view'=>$request->input('view') === 'archived' ? 'archived' : null,
            'before'=>$this->inboxCursor($request), 'alerts'=>$request->input('alerts') === 'attention' ? 'attention' : null]);
        return '/services/' . $service . '/forms/' . $submission . ($query !== '' ? '?' . $query : '');
    }

    private function inboxCursor(Request $request): ?int
    {
        $cursor = $request->input('before');
        return $cursor === null || $cursor === '' ? null : $this->positiveId($cursor);
    }

    private function positiveId(mixed $value): int
    {
        if ((!is_string($value) && !is_int($value)) || preg_match('/\A[1-9][0-9]*\z/D', (string)$value) !== 1
            || filter_var($value, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) === false) {
            throw new RuntimeException('Invalid message link.');
        }
        return (int)$value;
    }
}
