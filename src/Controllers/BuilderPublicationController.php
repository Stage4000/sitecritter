<?php

declare(strict_types=1);
namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\View\BuilderPublicationView;
use App\View\DefaultLayout;
use App\Services\BuilderRedirectPublication;
use App\Support\CsrfToken;
use DomainException;
use RuntimeException;

final class BuilderPublicationController
{
    public function __construct(private readonly Application $app) {}

    public function show(Request $request): Response { return $this->handle($request, false); }
    public function update(Request $request): Response { return $this->handle($request, true); }

    private function handle(Request $request, bool $write): Response
    {
        $user = $this->app->auth()->refreshUser();
        if ($user === null) { return $this->app->redirect('/login'); }
        if (!in_array('customer', $user['roles'], true) || in_array('admin', $user['roles'], true)) { return new Response('Website unavailable.', 403); }
        $customer = (int) $user['customer_id']; $service = (int) $request->route('id');
        $publication = new BuilderRedirectPublication($this->app);
        try { $context = $publication->context($customer, $service); }
        catch (RuntimeException) { return new Response('Website release workspace unavailable. Return to Builder or ask the operator to check the code-only migration.', 404, ['Cache-Control' => 'private, no-store']); }
        $error = null; $notice = null; $status = 200; $submitted = null;
        if ($write) {
            try {
                $csrf = $request->bodyInput('_csrf');
                if (!is_string($csrf) || !CsrfToken::verify($csrf)) { throw new RuntimeException('Your session changed. Refresh this page before saving.'); }
                $revision = filter_var($request->bodyInput('revision'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
                if ($revision === false) { throw new RuntimeException('Reopen the release workspace before saving.'); }
                $action = $request->bodyInput('action');
                // A moved-page shortcut is a submitter of the redirect form, so the
                // owner's current text and page choices travel with the suggestion.
                if ($request->bodyInput('stage_move') !== null) {
                    if ($action !== null) { throw new RuntimeException('Choose one release action at a time.'); }
                    $action = 'stage_suggestion';
                }
                if ($action === 'save' || $action === 'stage_suggestion') {
                    $rules = $request->bodyInput('redirects');
                    $omitted = $request->bodyInput('omitted') ?? [];
                    if (!is_string($rules) || !is_array($omitted) || count($omitted) > 100) { throw new RuntimeException('Enter plain-text rules and the listed page choices.'); }
                    $ids = [];
                    foreach ($omitted as $id) {
                        $value = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                        if ($value === false) { throw new RuntimeException('Choose pages from this website.'); } $ids[] = $value;
                    }
                    if (strlen($rules) <= 8192 && mb_check_encoding($rules, 'UTF-8')) {
                        // A failed save must not rebase the owner's older text onto another tab's revision.
                        $submitted = ['rules' => $rules, 'omitted' => $ids, 'revision' => $revision];
                    }
                    if ($action === 'stage_suggestion') {
                        $choice = $request->bodyInput('stage_move') ?? $request->bodyInput('suggestion');
                        if ($submitted === null) { throw new RuntimeException('Keep the redirect text within 8 KiB before adding a suggestion.'); }
                        if (!is_string($choice)) { throw new RuntimeException('Choose a listed address change to add to the unsaved text.'); }
                        $staged=$publication->stageSuggestion($customer,$service,$revision,$choice,$rules,$ids);
                        $submitted['rules']=$staged['rules'];
                        $notice=$staged['changed'] ? 'Suggestion added to the unsaved redirect text. Save the redirect draft to keep it. The selected release has not changed.'
                            : 'That redirect is already in the supplied text. No duplicate was added and no change was saved.';
                    } else {
                        $publication->save($customer, $service, (int) $user['id'], $revision, $rules, $ids);
                        $notice = 'Redirect draft saved. The selected release has not changed.';
                    }
                } elseif ($action === 'revert') {
                    $publication->revert($customer, $service, (int) $user['id'], $revision);
                    $notice = 'Redirect draft restored from the selected release. Published routes have not changed.';
                } elseif ($action === 'publish' && $request->bodyInput('confirm') === '1' && is_string($request->bodyInput('candidate'))) {
                    $publication->publish($customer, $service, (int) $user['id'], $revision, $request->bodyInput('candidate'));
                    $notice = 'Checked release selected. Host activation and production deployment remain held.';
                } elseif ($action === 'rollback' && $request->bodyInput('confirm') === '1' && is_string($request->bodyInput('release'))) {
                    $publication->rollback($customer, $service, (int) $user['id'], $revision, $request->bodyInput('release'));
                    $notice = 'Previous verified release selected. Current editor drafts have not changed.';
                } elseif ($action === 'withdraw' && $request->bodyInput('confirm') === '1') {
                    $publication->withdraw($customer, $service, (int) $user['id'], $revision);
                    $notice = 'Selected release withdrawn. Editor drafts and immutable history are retained.';
                } else { throw new RuntimeException('Choose an explicit action and confirm publication or rollback.'); }
                if ($action !== 'stage_suggestion') {
                    $context = $publication->context($customer, $service);
                    $submitted = null;
                }
            } catch (\PDOException) { $error = 'The change could not be confirmed. Check the saved state before trying again.'; $status = 503; }
            catch (RuntimeException|DomainException $exception) { $error = $exception->getMessage(); $status = 409; }
        }
        try { $review = $publication->review($customer, $service); $context = array_merge($context, $review); }
        catch (RuntimeException) {
            $context['candidate'] = null;
            $context['release_error'] = 'The release review could not be checked. Reopen the workspace and try again.';
        }
        $headers = ['Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'private, no-store'];
        try {
            $body = BuilderPublicationView::body($context, $user, $error, $notice, $submitted);
        } catch (RuntimeException) {
            return new Response('The saved release workspace could not be displayed. Reopen it to check the saved state.', 503, $headers);
        }
        return new Response(DefaultLayout::renderContent($this->app, $body), $status, $headers);
    }
}
