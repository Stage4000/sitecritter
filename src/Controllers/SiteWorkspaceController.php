<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\FormInboxHistory;
use App\Services\FormInboxSources;
use App\Services\FormReviewQueue;
use App\Services\InvalidFormAlertRecipient;
use App\Services\FormsSettingsAccessDenied;
use App\Services\FormsSettingsConflict;
use App\Services\FormsSettingsSnapshot;
use App\View\BuilderPageVersion;
use App\View\FormMessageReader;
use RuntimeException;

final class SiteWorkspaceController
{
    public function __construct(private readonly Application $app) {}

    /**
     * Registered inbox route.
     *
     * @psalm-api
     */
    public function messages(Request $request): Response { return $this->show($request, false); }
    /**
     * Registered message detail route.
     *
     * @psalm-api
     */
    public function message(Request $request): Response { return $this->show($request, true); }

    /**
     * Registered message review update route.
     *
     * @psalm-api
     */
    public function changeReviewStatus(Request $request): Response
    {
        try {
            $user = $this->app->auth()->refreshUser();
            if ($user === null) { return $this->app->redirect('/login'); }
            $roles = (array)($user['roles'] ?? []);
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
        if (!is_string($csrf) || !\App\Support\CsrfToken::verify($csrf)) {
            \App\Support\FlashMessages::add('warning', 'Your session needs refreshing. Reopen this message and try again.');
            return $this->app->redirect($path);
        }
        try {
            $action = $request->bodyInput('action');
            $revision = $this->revision($request->bodyInput('revision'));
            $next = null;
            if (in_array($action, ['review_next', 'review_return'], true)) {
                $queue = $this->reviewQueue($request);
                $saved = $this->app->forms()->reviewAndContinue($customer, $service, $submission, $actor, $revision, $queue);
                $result = $saved['status'];
                if ($result === 'saved') {
                    $next = $action === 'review_next' ? ($saved['next'] ?? null) : null;
                    $path = $this->messagePath($request, $service, $next) . ($next !== null ? '#website-message-heading' : '');
                }
            } else {
                if (!in_array($action, ['reviewed', 'needs'], true)) { throw new \DomainException(); }
                $result = $this->app->forms()->changeReviewStatus($customer, $service, $submission, $actor, $revision, $action === 'reviewed');
            }
            if ($result === 'unavailable') { return $this->app->render('customer/messages-unavailable', [], 404); }
            if ($result === 'saved') {
                \App\Support\FlashMessages::add('success', match (true) {
                    $action === 'needs' => 'Message marked as needing review.',
                    $next !== null => 'Previous message marked as reviewed.',
                    default => 'Message marked as reviewed.',
                });
            } elseif ($result === 'outside') {
                \App\Support\FlashMessages::add('warning', 'This message no longer matches your filters. Its review status has not changed.');
            } else {
                \App\Support\FlashMessages::add('warning', 'This message changed in another tab. Check its current review status below.');
            }
        } catch (\DomainException) { \App\Support\FlashMessages::add('warning', 'Open the current message before changing its review status.'); }
        catch (\Throwable) { \App\Support\FlashMessages::add('warning', 'The review change could not be confirmed. Check the saved message before trying again.'); }
        return $this->app->redirect($path);
    }

    private function reviewQueue(Request $request): FormReviewQueue
    {
        $search = \App\Services\FormService::messageSearch($request->input('q', ''));
        $dates = $this->messageDates($request);
        if ($this->app->auth()->inCustomerSupport() || !\App\Services\PlatformSuperAdmin::isDirectSession()
            || $request->input('review') !== 'needs' || $search === null || $dates === null
            || !in_array($request->input('view', ''), ['', 'archived'], true)
            || !in_array($request->input('alerts', ''), ['', 'attention'], true)
            || !in_array($request->input('organize', ''), ['', '1'], true)) {
            throw new \DomainException();
        }
        return new FormReviewQueue($request->input('view') === 'archived', $request->input('alerts') === 'attention',
            $this->inboxCursor($request), $this->sourcePage($request), $dates, $search);
    }

    public function downloadMessage(Request $request): Response
    {
        $private = ['Cache-Control'=>'private, no-store', 'Referrer-Policy'=>'no-referrer',
            'X-Content-Type-Options'=>'nosniff'];
        try {
            $user = $this->app->auth()->refreshUser();
            if (!$user) { return $this->app->redirect('/login')->withHeaders($private); }
            $roles = (array)($user['roles'] ?? []);
            if (in_array('admin', $roles, true)) { return $this->app->redirect('/admin')->withHeaders($private); }
            if (!in_array('customer', $roles, true)) { throw new RuntimeException('Message unavailable.'); }
            $service = $this->positiveId($request->route('id'));
            $submission = $this->positiveId($request->route('submissionId'));
            $customer = $this->positiveId($user['customer_id'] ?? null);
            $context = $this->app->forms()->workspace($customer, $service, submissionId: $submission);
            if (!is_array($context['message'])) {
                return $this->app->render('customer/messages-unavailable', [], 404)->withHeaders($private);
            }
            $message = $context['message'];
        } catch (RuntimeException) {
            return $this->app->render('customer/messages-unavailable', [], 404)->withHeaders($private);
        } catch (\Throwable) {
            return $this->app->render('customer/messages-unavailable', [], 503)->withHeaders($private);
        }

        $text = static function (mixed $value): string {
            $text = str_replace(["\r\n", "\r"], "\n", (string)$value);
            return preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $text) ?? '';
        };
        $line = static fn(mixed $value): string => str_replace(["\n", "\t"], ' ', $text($value));
        $body = "Website form message\n"
            . 'Page: ' . $line($message['page_title']) . "\n"
            . 'Received (as saved): ' . $line($message['created_at']) . "\n"
            . 'From: ' . $line($message['submitted_name']) . "\n\n"
            . (isset($message['choice_question'], $message['choice_answer'])
                ? $line($message['choice_question']) . "\n" . $line($message['choice_answer']) . "\n\n" : '')
            . $text($message['submitted_message']) . "\n";

        return new Response($body, 200, $private + ['Content-Type'=>'text/plain; charset=UTF-8',
            'Content-Disposition'=>'attachment; filename="website-message-' . $submission . '.txt"']);
    }

    /**
     * Routed by the controller dispatcher for the private Forms CSV download.
     * @psalm-api
     */
    public function exportInbox(Request $request): Response
    {
        $private = ['Cache-Control'=>'private, no-store', 'Referrer-Policy'=>'no-referrer',
            'X-Content-Type-Options'=>'nosniff'];
        $back = '/dashboard';
        $status = 503;
        $notice = 'The download is unavailable. Return to Website messages and try again.';
        try {
            $user = $this->app->auth()->refreshUser();
            if ($user === null) { return $this->app->redirect('/login')->withHeaders($private); }
            $roles = (array) ($user['roles'] ?? []);
            if (in_array('admin', $roles, true)) { return $this->app->redirect('/admin')->withHeaders($private); }
            if (!in_array('customer', $roles, true) || $this->app->auth()->inCustomerSupport()) {
                return $this->app->render('customer/messages-unavailable', [], 404)->withHeaders($private);
            }
            $customer = $this->positiveId($user['customer_id'] ?? null);
            $service = $this->positiveId($request->route('id'));
            $back = '/services/' . $service . '/forms';
            $token = $request->bodyInput('_csrf');
            if (!is_string($token) || !\App\Support\CsrfToken::verify($token)) {
                return $this->app->render('customer/messages-export-unavailable', ['back'=>$back,
                    'notice'=>'Reopen Website messages before downloading.'], 403)->withHeaders($private);
            }
            $search = \App\Services\FormService::messageSearch($request->bodyInput('q'));
            $folder = $request->bodyInput('view');
            $alerts = $request->bodyInput('alerts');
            $review = \App\Services\FormService::reviewFilter($request->bodyInput('review') ?? '');
            $from = $request->bodyInput('received_from');
            $through = $request->bodyInput('received_through');
            $source = $request->bodyInput('source_page');
            $dates = \App\Services\FormInboxDateRange::fromInput($from, $through);
            if ($search === null || $dates === null || $review === null || !is_string($from) || !is_string($through) || !is_string($source)
                || !in_array($folder, ['', 'archived'], true) || !in_array($alerts, ['', 'attention'], true)) {
                return $this->app->render('customer/messages-export-unavailable', ['back'=>$back,
                    'notice'=>'Choose valid filters before downloading. No messages were downloaded.'], 422)->withHeaders($private);
            }
            try {
                $sourcePage = $source !== '' ? $this->positiveId($source) : null;
            } catch (RuntimeException) {
                return $this->app->render('customer/messages-export-unavailable', ['back'=>$back,
                    'notice'=>'Choose a valid website page before downloading. No messages were downloaded.'], 422)->withHeaders($private);
            }
            // Return to the previous page on export failure; the CSV still spans all matching pages.
            $returnBefore = $this->optionalCursor($request->bodyInput('return_before'));
            $query = http_build_query(['view'=>$folder !== '' ? $folder : null, 'before'=>$returnBefore,
                'alerts'=>$alerts !== '' ? $alerts : null, 'q'=>$search !== '' ? $search : null, 'source_page'=>$sourcePage,
                'received_from'=>$dates->from, 'received_through'=>$dates->through, 'review'=>$review !== '' ? $review : null]);
            if ($query !== '') { $back .= '?' . $query; }
            $rows = $this->app->forms()->exportMessages($customer, $service, $folder === 'archived', $alerts === 'attention',
                $search, $sourcePage, $dates, $review);
            if ($rows === []) {
                return $this->app->render('customer/messages-export-unavailable', ['back'=>$back,
                    'notice'=>'There are no saved messages matching those filters now.'], 422)->withHeaders($private);
            }
            $csv = \App\Services\FormsInboxCsv::render($rows);
            return new Response($csv, 200, $private + ['Content-Type'=>'text/csv; charset=utf-8',
                'Content-Disposition'=>'attachment; filename="website-messages-' . $service . '.csv"']);
        } catch (\LengthException) {
            $status = 422;
            $notice = 'This selection is too large. Narrow it by date or search, then download again. No messages were downloaded.';
        } catch (\PDOException) {
            // Deliberately retain the generic temporary failure; never expose a query or record.
        } catch (RuntimeException) {
            return $this->app->render('customer/messages-unavailable', [], 404)->withHeaders($private);
        } catch (\Throwable) {
            // The download is atomic. No file is returned on rendering or storage failure.
        }
        return $this->app->render('customer/messages-export-unavailable', ['back'=>$back,'notice'=>$notice], $status)->withHeaders($private);
    }

    /** @psalm-api Registered Forms settings GET route. */
    public function emailSettings(Request $request): Response { return $this->privateEmailSettings($request, false); }
    /** @psalm-api Registered Forms settings POST route. */
    public function saveEmailSettings(Request $request): Response { return $this->privateEmailSettings($request, true); }

    private function privateEmailSettings(Request $request, bool $saving): Response
    {
        // Settings pages and recovery responses can contain a saved or unsaved
        // private recipient. Apply the policy to all status codes and formats.
        $accept = $request->header('Accept');
        $json = $saving && is_string($accept) && str_contains(strtolower($accept), 'application/json');
        return $this->settings($request, $saving, $json)->withHeaders([
            'Cache-Control' => $json ? 'no-store' : 'private, no-store, max-age=0',
            'Referrer-Policy' => 'no-referrer',
            'Vary' => 'Accept',
        ]);
    }

    private function settings(Request $request, bool $saving, bool $json): Response
    {
        try {
            $user = $this->app->auth()->refreshUser();
            if (!$user) { return $json ? $this->settingsJson(['ok'=>false,'message'=>'Sign in with this website’s customer account before saving.'],401) : $this->app->redirect('/login'); }
            $roles = (array)($user['roles'] ?? []);
            if (in_array('admin', $roles, true)) { return $json ? $this->settingsJson(['ok'=>false,'message'=>'Use this website’s customer account before saving.'],403) : $this->app->redirect('/admin'); }
            if (!in_array('customer', $roles, true)) { return $json ? $this->settingsJson(['ok'=>false,'message'=>'Email settings access is unavailable.'],403) : $this->app->render('customer/messages-unavailable', [],404); }
            $actor = $this->positiveId($user['id'] ?? null);
            $serviceId = $this->positiveId($request->route('id'));
            $customerId = $this->positiveId($user['customer_id'] ?? null);
            $saved = $this->app->formDelivery()->settingsForCustomer($customerId, $serviceId);
        } catch (\DomainException) { return $json ? $this->settingsJson(['ok'=>false,'message'=>'These email settings are unavailable. Reopen this website.'],404) : $this->app->render('customer/messages-unavailable', [], 404); }
        catch (\Throwable) { return $json ? $this->settingsJson(['ok'=>false,'message'=>'Email settings could not be opened. Keep your edits and review a fresh copy.'],503) : $this->app->render('customer/messages-unavailable', [], 503); }
        // This optional navigation hint never participates in saving settings.
        $settingsPath = '/services/' . $serviceId . '/forms/email-settings';
        $sourceMessagePath = null;
        $sourceMessage = \App\Services\CustomerSupportGrants::id($request->input('from_message'));
        if (!$json && $sourceMessage !== null) {
            try {
                if ($this->app->forms()->hasOwnedReceipt($customerId, $serviceId, (int)$saved['website_id'], $sourceMessage)) {
                    $settingsPath .= '?from_message=' . $sourceMessage;
                    $sourceMessagePath = '/services/' . $serviceId . '/forms/' . $sourceMessage;
                }
            } catch (\Throwable) {
                // Keep the same usable settings page and ordinary inbox link.
            }
        }
        $snapshot = FormsSettingsSnapshot::forSettings($saved, $actor);
        $identity = $snapshot['identity'];
        $values = ['recipient'=>(string)$saved['recipient'], 'enabled'=>(bool)$saved['enabled']];
        $revision = (int)$saved['revision']; $notice = ''; $status = 200; $unsaved = false; $savePaused = false;
        $recipientInvalid = false;
        if ($saving) {
            if ($request->bodyInput('settings_identity') !== $identity) {
                return $json ? $this->settingsJson(['ok'=>false,'message'=>'This form belongs to a different account or website. Keep your edits and reopen these settings.'],403)
                    : new Response('This form belongs to a different account or website. Reopen these settings.',403);
            }
            $raw = $request->bodyInput('recipient');
            $values = ['recipient'=>is_string($raw) ? $raw : '', 'enabled'=>$request->bodyInput('enabled') === '1'];
            $unsaved = true; $csrf = $request->bodyInput('_csrf');
            if (!is_string($csrf) || !\App\Support\CsrfToken::verify($csrf)) {
                if ($json) return $this->settingsJson(['ok'=>false,'message'=>'Your session needs refreshing. Keep your edits and review a fresh copy.'],419);
                $notice = 'Your session needs refreshing. Keep this page open and compare your edits with a fresh copy.'; $status = 422; $savePaused = true;
            } else {
                try {
                    $revision = $this->revision($request->bodyInput('revision'));
                    if (!is_string($raw) || ($request->bodyInput('enabled') !== null && $request->bodyInput('enabled') !== '1')) { throw new \DomainException('Invalid form values.'); }
                    $authorize = function () use ($actor,$customerId): void {
                        $fresh = $this->app->auth()->refreshUser();
                        if ((int)($fresh['id']??0)!==$actor || (int)($fresh['customer_id']??0)!==$customerId
                            || !in_array('customer',(array)($fresh['roles']??[]),true) || in_array('admin',(array)($fresh['roles']??[]),true)) {
                            throw new FormsSettingsAccessDenied('Email settings access changed.');
                        }
                    };
                    $receipt = $this->app->formDelivery()->saveSettings($customerId, $serviceId, $raw, $values['enabled'], $revision, $actor, (int)$saved['website_id'], $authorize);
                    if ($json) return $this->settingsJson(['ok'=>true,'snapshot'=>FormsSettingsSnapshot::forReceipt($receipt,$identity)]);
                    \App\Support\FlashMessages::add('success', 'Email alert settings saved.');
                    return $this->app->redirect($settingsPath);
                } catch (FormsSettingsAccessDenied) {
                    return $json ? $this->settingsJson(['ok'=>false,'message'=>'Email settings access changed. Keep your edits and reopen this website.'],403)
                        : new Response('Email settings access changed. Keep your edits and reopen this website.',403);
                } catch (FormsSettingsConflict $conflict) {
                    $current = FormsSettingsSnapshot::forReceipt($conflict->current,$identity);
                    if ($json) return $this->settingsJson(['ok'=>false,'current'=>$current,'message'=>'These settings changed in another tab. Keep your edits and compare a fresh copy.'],409);
                    $saved['recipient'] = $current['values']['recipient']; $saved['enabled'] = $current['values']['enabled'];
                    $saved['revision'] = (int)$current['revision']; $snapshot = $current;
                    $notice = 'These settings changed in another tab. Compare the saved address below with your edits before saving again.'; $status = 409; $savePaused = true;
                } catch (InvalidFormAlertRecipient $exception) {
                    $notice = $exception->customerMessage();
                    if ($json) return $this->settingsJson(['ok'=>false,'errors'=>['recipient'=>$notice]],422);
                    $recipientInvalid = true;
                    $status = 422;
                } catch (\DomainException) {
                    if ($json) return $this->settingsJson(['ok'=>false,'message'=>'This form could not be verified. Keep your edits and review a fresh copy.'],422);
                    $notice = 'Check the email address and reopen these settings if the page is out of date. Your edits have not been confirmed saved.'; $status = 422; $savePaused = true;
                } catch (\Throwable) {
                    if ($json) return $this->settingsJson(['ok'=>false,'message'=>'Saving could not be confirmed. Keep your edits and compare a fresh copy before making another change.'],503);
                    $notice = 'Saving could not be confirmed. Your edits are still below. Check the saved settings before trying again.'; $status = 503; $savePaused = true;
                }
            }
        }
        $context = array_merge($saved, ['values'=>$values, 'revision'=>$revision, 'settingsSnapshot'=>$snapshot, 'notice'=>$notice, 'recipientInvalid'=>$recipientInvalid, 'unsaved'=>$unsaved, 'savePaused'=>$savePaused, 'workspaceSection'=>'email', 'message'=>null, 'settingsPath'=>$settingsPath, 'sourceMessagePath'=>$sourceMessagePath]);
        return $this->app->render('customer/email-alert-settings', $context, $status);
    }

    /** @param array<mixed> $body */
    private function settingsJson(array $body,int $status=200):Response
    {
        return new Response(json_encode($body,JSON_THROW_ON_ERROR),$status,
            ['Content-Type'=>'application/json; charset=utf-8','Cache-Control'=>'no-store','Vary'=>'Accept']);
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
        if (!is_string($csrf) || !\App\Support\CsrfToken::verify($csrf)) {
            \App\Support\FlashMessages::add('warning', 'Your session expired. Reopen this message before trying again.');
        } else {
            try {
                $this->app->formDelivery()->retryForCustomer($customerId, $serviceId, $submissionId, $this->revision($request->input('revision')), (int)$user['id']);
                \App\Support\FlashMessages::add('success', 'The email alert is queued. This does not confirm delivery.');
            } catch (\App\Services\FormDeliveryConflict|\DomainException) {
                \App\Support\FlashMessages::add('warning', 'This email alert cannot be retried safely with the current settings. Review its status and email settings.');
            } catch (\Throwable) {
                \App\Support\FlashMessages::add('warning', 'The retry could not be confirmed. Check the status before trying again.');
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
        if (!is_string($csrf) || !\App\Support\CsrfToken::verify($csrf)) {
            \App\Support\FlashMessages::add('warning', 'Your session needs refreshing. Reopen this message and try again.');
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
                \App\Support\FlashMessages::add('success', $action === 'archive' ? 'Message moved to the archive.' : 'Message restored to your inbox.');
            } else {
                \App\Support\FlashMessages::add('warning', 'This message changed in another tab. Check its current status below.');
            }
        } catch (\DomainException) {
            \App\Support\FlashMessages::add('warning', 'Open the current message before changing its inbox status.');
        } catch (\Throwable) {
            \App\Support\FlashMessages::add('warning', 'The change could not be confirmed. Check the saved message before trying again.');
        }
        return $this->app->redirect($path);
    }

    /**
     * Organize or review messages from the registered customer form route.
     *
     * @psalm-api
     */
    public function changeInboxBatch(Request $request): Response
    {
        try {
            $user = $this->app->auth()->refreshUser();
            if ($user === null) { return $this->app->redirect('/login'); }
            $roles = (array) ($user['roles'] ?? []);
            if (in_array('admin', $roles, true)) { return $this->app->redirect('/admin'); }
            if (!in_array('customer', $roles, true)) { return $this->app->render('customer/messages-unavailable', [], 404); }
            $service = $this->positiveId($request->route('id'));
            $customer = $this->positiveId($user['customer_id'] ?? null);
            $actor = $this->positiveId($user['id'] ?? null);
            $path = $this->messagePath($request, $service, null);
        } catch (\Throwable) {
            return $this->app->render('customer/messages-unavailable', [], 404);
        }

        $csrf = $request->bodyInput('_csrf');
        if (!is_string($csrf) || !\App\Support\CsrfToken::verify($csrf)) {
            \App\Support\FlashMessages::add('warning', 'Your session needs refreshing. Select your messages again.');
            return $this->app->redirect($path);
        }
        try {
            $action = $request->bodyInput('action');
            $selected = $request->bodyInput('selection');
            if (!in_array($action, ['archive', 'restore', 'review', 'reopen'], true) || !is_array($selected) || !array_is_list($selected)
                || $selected === [] || count($selected) > \App\Services\FormService::INBOX_PAGE_SIZE) {
                throw new \DomainException('Select messages from one inbox page.');
            }
            $revisions = [];
            foreach ($selected as $item) {
                if (!is_string($item) || strlen($item) > 41 || preg_match('/\A([1-9][0-9]*):(0|[1-9][0-9]*)\z/D', $item, $parts) !== 1) {
                    throw new \DomainException('Open the current inbox before selecting messages.');
                }
                $id = filter_var($parts[1], FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
                if ($id === false || isset($revisions[$id])) {
                    throw new \DomainException('Open the current inbox before selecting messages.');
                }
                $revisions[$id] = $this->revision($parts[2]);
            }
            $review = $action === 'review' || $action === 'reopen';
            $result = $review
                ? $this->app->forms()->changeReviewBatch($customer, $service, $revisions, $actor, $action === 'review')
                : $this->app->forms()->changeInboxBatch($customer, $service, $revisions, $actor, $action === 'archive');
            if ($result === 'unavailable') {
                return $this->app->render('customer/messages-unavailable', [], 404);
            }
            if ($result === 'saved') {
                $count = count($revisions);
                $message = match ($action) {
                    'review' => "Marked $count selected messages as reviewed.",
                    'reopen' => "Marked $count selected messages as needing review.",
                    'archive' => "Moved $count to the archive.",
                    default => "Restored $count to the inbox.",
                };
                \App\Support\FlashMessages::add('success', $message);
            } else {
                \App\Support\FlashMessages::add('warning', $review
                    ? 'One of the selected messages changed. No review status changed. Check the list and select again.'
                    : 'One of the selected messages changed. Nothing moved. Check the list and select again.');
            }
        } catch (\DomainException) {
            \App\Support\FlashMessages::add('warning', 'Select one or more messages from this page and try again.');
        } catch (\Throwable) {
            \App\Support\FlashMessages::add('warning', 'The update could not be confirmed. Check the saved inbox before trying again.');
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
        $reader = $detail && $request->header('Accept') === FormMessageReader::TYPE;
        $user = $reader ? $this->app->auth()->refreshUser() : $this->app->auth()->user();
        if ($user === null || $user === []) {
            return $reader ? FormMessageReader::unavailable(403) : $this->app->redirect('/login');
        }
        if ($this->app->auth()->hasRole('admin')) {
            return $reader ? FormMessageReader::unavailable(403) : $this->app->redirect('/admin');
        }
        try {
            $serviceId = $this->positiveId($request->route('id'));
            $before = $this->inboxCursor($request);
            $submission = $detail ? $this->positiveId($request->route('submissionId')) : null;
            $messageSearch = \App\Services\FormService::messageSearch($request->input('q', ''));
            $dates = $this->messageDates($request);
            $review = \App\Services\FormService::reviewFilter($request->input('review', ''));
            $canChangeInbox = in_array('customer', (array)($user['roles'] ?? []), true);
            $directOwner = $canChangeInbox && !$this->app->auth()->inCustomerSupport();
            $directSession = $directOwner && \App\Services\PlatformSuperAdmin::isDirectSession();
            $readerRevision = null;
            if ($reader) {
                if (!$directSession) { return FormMessageReader::unavailable(403); }
                if ($messageSearch === null || $dates === null || $review === null
                    || !in_array($request->input('view', ''), ['', 'archived'], true)
                    || !in_array($request->input('alerts', ''), ['', 'attention'], true)) {
                    return FormMessageReader::unavailable(400);
                }
                try {
                    $readerRevision = $this->revision($request->header('X-SiteCritter-Revision'));
                } catch (\DomainException) {
                    return FormMessageReader::unavailable(400);
                }
            }
            $context = $this->app->forms()->workspace((int)($user['customer_id'] ?? 0), $serviceId, $before,
                $submission, $request->input('view') === 'archived', $request->input('alerts') === 'attention', $messageSearch ?? '', $this->sourcePage($request), $dates, $review ?? '',
                $detail && $messageSearch !== null && $dates !== null && $review !== null,
                includeSavedAlertRecipient: $detail && $directOwner && !$reader);
            if ($readerRevision !== null) {
                return FormMessageReader::receipt($serviceId, $readerRevision, $context);
            }
            $context['canChangeInbox'] = $canChangeInbox;
            $context['canExportMessages'] = $directOwner;
            $context['directMessageOwner'] = $directSession;
            $context['canPreviewRetention'] = $context['directMessageOwner'];
            $customerOnly = $directSession
                && array_intersect(['support', 'support_agent', 'admin'], (array) ($user['roles'] ?? [])) === [];
            $address = self::historyAddress($context['message']['submitted_email'] ?? null);
            if ($customerOnly && $submission !== null && $messageSearch !== null && $dates !== null && $review !== null
                && $address !== null) {
                $context['canFindByAddress'] = true;
                $history = $this->historyPage($request->input('same_email'));
                if ($history !== null) {
                    $cursor = $history === 'recent' ? null : $history;
                    $context['historyRequested'] = true;
                    $context['historyBefore'] = $cursor;
                    $context['addressHistory'] = FormInboxHistory::read(
                        $this->app->db()->pdo(), (int)$user['customer_id'], $serviceId,
                        $context['website']['id'], $submission, $address, $cursor,
                    );
                }
            }
            if (!$detail && $customerOnly) {
                $context['inboxAlertState'] = \App\Services\FormsDeliveryService::inboxAlertStatus($context['delivery_settings']);
            }
            $context['canBrowseForms'] = $customerOnly && !empty($context['canEdit']);
            if ($context['canBrowseForms']) {
                $customer = (int) $user['customer_id'];
                $website = $context['website']['id'];
                $first = $detail ? null : $this->optionalCursor($request->input('form_pages'));
                $sourcePage = $context['messageSourcePage'];
                $empty = !$detail && $before === null && $sourcePage === null && empty($context['archiveView'])
                    && empty($context['alertAttention']) && $messageSearch === '' && $review === '' && !$dates?->active()
                    && ($context['folderCounts']['inbox'] ?? null) === 0 && ($context['folderCounts']['archive'] ?? null) === 0;
                if ($first !== null || $empty) {
                    $context['formPageStart'] = $first;
                    $context['formSources'] = FormInboxSources::read($this->app->db()->pdo(), $customer, $serviceId,
                        $website, $first ?? 1, withTotals: $first !== null);
                } elseif ($detail || $sourcePage !== null) {
                    $page = $detail ? BuilderPageVersion::revision($context['message']['recorded_page_id'] ?? null) : $sourcePage;
                    if ($page !== null && !array_filter(array_column($context['messages'], 'page_removed'))) {
                        $sources = FormInboxSources::read($this->app->db()->pdo(), $customer, $serviceId, $website, $page, single: true);
                        $context['sourceForm'] = $sources->pages[0] ?? null;
                    }
                }
            }
            $context['batchInbox'] = $canChangeInbox && $request->input('organize') === '1';
        } catch (RuntimeException $error) {
            if ($reader) { return FormMessageReader::unavailable(404); }
            return $this->app->render('customer/messages-unavailable', [], 404);
        }
        $notices = [];
        if ($messageSearch === null) { $notices[] = 'Use up to 120 characters to search sender names, email addresses or message text. Showing this folder without a search.'; }
        if ($dates === null) { $notices[] = 'Enter valid dates, with the starting date on or before the ending date. Showing this folder without a date filter.'; }
        if ($review === null) { $notices[] = 'Choose a valid review filter. Showing any review status.'; }
        $context['messageNotice'] = implode(' ', $notices);
        $response = $this->app->render($detail ? 'customer/message-detail' : 'customer/messages-index', $context, $notices !== [] ? 422 : 200);
        // The list also contains private submission excerpts and may include contact details in its search URL.
        return $response->withHeaders(['Cache-Control'=>'private, no-store, max-age=0', 'Referrer-Policy'=>'no-referrer']);
    }

    private function messagePath(Request $request, int $service, ?int $submission): string
    {
        $search = \App\Services\FormService::messageSearch($request->input('q', '')) ?? '';
        $dates = $this->messageDates($request);
        $review = \App\Services\FormService::reviewFilter($request->input('review', ''));
        $query = http_build_query(['review'=>$review === '' ? null : $review,
            'view'=>$request->input('view') === 'archived' ? 'archived' : null,
            'before'=>$this->inboxCursor($request), 'alerts'=>$request->input('alerts') === 'attention' ? 'attention' : null,
            'q'=>$search === '' ? null : $search, 'source_page'=>$this->sourcePage($request),
            'received_from'=>$dates?->from, 'received_through'=>$dates?->through,
            'organize'=>$request->input('organize') === '1' ? '1' : null]);
        return '/services/' . $service . '/forms' . ($submission !== null ? '/' . $submission : '') . ($query !== '' ? '?' . $query : '');
    }

    private function messageDates(Request $request): ?\App\Services\FormInboxDateRange
    {
        return \App\Services\FormInboxDateRange::fromInput($request->input('received_from'), $request->input('received_through'));
    }

    private function sourcePage(Request $request): ?int
    {
        $source = $request->input('source_page');
        return $source === null || $source === '' ? null : $this->positiveId($source);
    }

    private function inboxCursor(Request $request): ?int
    {
        $cursor = $request->input('before');
        return $cursor === null || $cursor === '' ? null : $this->positiveId($cursor);
    }

    private static function historyAddress(mixed $value): ?string
    {
        return is_string($value) && filter_var($value, FILTER_VALIDATE_EMAIL) !== false ? $value : null;
    }

    /** @return 'recent'|int|null */
    private function historyPage(mixed $value): string|int|null
    {
        return $value === 'recent' ? 'recent' : $this->optionalCursor($value);
    }

    private function optionalCursor(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        try {
            return $this->positiveId($value);
        } catch (RuntimeException) {
            // Navigation hints are independent of inbox filters.
            return null;
        }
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
