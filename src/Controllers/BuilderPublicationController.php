<?php

declare(strict_types=1);
namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\View\BuilderPublicationView;
use App\View\DefaultLayout;
use App\Services\BlogCheckedPublication;
use App\Services\BuilderRedirectPublication;
use App\Services\BuilderReleaseDestinationUnavailable;
use App\Support\CsrfToken;
use DomainException;
use RuntimeException;

final class BuilderPublicationController
{
    public function __construct(private readonly Application $app) {}

    /** @psalm-api Registered GET release review route. */
    public function show(Request $request): Response { return $this->handle($request, false); }
    /** @psalm-api Registered POST release review route. */
    public function update(Request $request): Response { return $this->handle($request, true); }

    private function handle(Request $request, bool $write): Response
    {
        $user = $this->app->auth()->refreshUser();
        if ($user === null) { return $this->app->redirect('/login'); }
        $roles = is_array($user['roles'] ?? null) ? $user['roles'] : [];
        if (!in_array('customer', $roles, true) || in_array('admin', $roles, true)) { return new Response('Website unavailable.', 403); }
        $customer = (int) $user['customer_id']; $service = (int) $request->route('id');
        $publication = new BuilderRedirectPublication($this->app);
        try {
            $context = $publication->context($customer, $service, includeRestore: $write && $request->bodyInput('action') === 'check_pages');
        }
        catch (RuntimeException) { return new Response('Website release workspace unavailable. Return to Builder or ask the operator to check the code-only migration.', 404, ['Cache-Control' => 'private, no-store']); }
        $error = null; $notice = null; $status = 200; $submitted = null;
        $recheck = false;
        $checkPages = false;
        $restoreAttempt = false;
        $missingRestoreConfirmation = false;
        $confirmedCandidate = null;
        if ($write) {
            try {
                $csrf = $request->bodyInput('_csrf');
                if (!is_string($csrf) || !CsrfToken::verify($csrf)) { throw new RuntimeException('Your session changed. Refresh this page before saving.'); }
                $revision = filter_var($request->bodyInput('revision'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
                if ($revision === false) { throw new RuntimeException('Reopen the release workspace before saving.'); }
                // The moved-page submitter carries the owner's current unsaved text and page choices.
                $action = self::releaseAction($request->bodyInput('action'), $request->bodyInput('stage_move') !== null);
                if (in_array($action, ['save', 'stage_suggestion', 'recheck', 'revert', 'check_pages'], true)) {
                    $submitted = self::redirectInput($request, $revision);
                    $rules = $submitted['rules'];
                    $ids = $submitted['omitted'];
                    if (in_array($action, ['save', 'stage_suggestion'], true) && strlen($rules) > 8192) {
                        throw new RuntimeException('Your edits are still below. Shorten the redirect text to 8 KiB before saving.');
                    }
                    if ($action === 'check_pages') {
                        // Keep the original submission for comparison. Even an
                        // identical trial is never an approval of the saved site.
                        $checkPages = true;
                    } elseif ($action === 'recheck') {
                        // Rechecking uses only saved state, but the form may contain unsaved work.
                        $recheck = true;
                    } elseif ($action === 'stage_suggestion') {
                        $choice = $request->bodyInput('stage_move') ?? $request->bodyInput('suggestion');
                        if (!is_string($choice)) { throw new RuntimeException('Choose a listed address change to add to the unsaved text.'); }
                        $staged=$publication->stageSuggestion($customer,$service,$revision,$choice,$rules,$ids);
                        $submitted['rules']=$staged['rules'];
                        $notice=$staged['changed'] ? 'Suggestion added to the unsaved redirect text. Save the redirect draft to keep it. The selected release has not changed.'
                            : 'That redirect is already in the supplied text. No duplicate was added and no change was saved.';
                    } elseif ($action === 'revert') {
                        $restoreAttempt = true;
                        if ($request->bodyInput('restore_confirm') !== '1') {
                            $missingRestoreConfirmation = true;
                            throw new RuntimeException('Confirm that you want to replace your current redirect draft and page exclusions. Nothing was restored.');
                        }
                        $publication->revert($customer, $service, (int) $user['id'], $revision);
                        $notice = 'Redirect draft restored from the selected release. Published routes have not changed.';
                    } else {
                        $publication->save($customer, $service, (int) $user['id'], $revision, $rules, $ids);
                        $notice = 'Redirect draft saved. The selected release has not changed.';
                    }
                } elseif ($action === 'publish' && ($candidate = self::confirmedSelection($request->bodyInput('confirm'), $request->bodyInput('candidate'))) !== null) {
                    // Native review forms carry the open redirect editor too. A
                    // candidate-only client still selects just the saved version.
                    if ($request->bodyInput('redirects') !== null || $request->bodyInput('omitted') !== null) {
                        $submitted = self::redirectInput($request, $revision);
                        if (!self::sameRedirectDraft($context['redirect_state'], $submitted)) {
                            throw new RuntimeException('Your redirects or page exclusions differ from the saved draft. Review the edits below before selecting a release.');
                        }
                        $submitted = null;
                    }
                    $confirmedCandidate = $publication->publish($customer, $service, (int) $user['id'], $revision, $candidate);
                    $notice = 'Checked release selected. Hosting and live deployment are separate steps.';
                } elseif ($action === 'rollback' && ($release = self::confirmedSelection($request->bodyInput('confirm'), $request->bodyInput('release'))) !== null) {
                    $publication->rollback($customer, $service, (int) $user['id'], $revision, $release);
                    $notice = 'Previous verified release selected. Current editor drafts have not changed.';
                } elseif ($action === 'withdraw' && $request->bodyInput('confirm') === '1') {
                    $publication->withdraw($customer, $service, (int) $user['id'], $revision);
                    $notice = 'Selected release withdrawn. Editor drafts and immutable history are retained.';
                } else { throw new RuntimeException('Choose an explicit action and confirm publication or rollback.'); }
                if (!$checkPages && !$recheck && $action !== 'stage_suggestion') {
                    $context = $publication->context($customer, $service);
                    $submitted = null;
                }
            } catch (\PDOException) { $error = 'The change could not be confirmed. Check the saved state before trying again.'; $status = 503; }
            catch (BuilderReleaseDestinationUnavailable) {
                $error = 'The publishing address could not be confirmed. This request did not change the selected release.';
                $status = 409;
            }
            catch (RuntimeException|DomainException $exception) { $error = $exception->getMessage(); $status = 409; }
        }
        if ($checkPages && $submitted !== null) {
            // Reuse the authorized snapshot without building a full candidate for an unsaved proposal.
            try {
                $context['page_choice_report'] = $publication->checkPageChoices($user, $context, $submitted);
            } catch (\PDOException) {
                $context['page_choice_error'] = 'The page choices could not be checked. Try again when your saved pages are available.';
                $status = 503;
            } catch (DomainException) {
                return new Response('Your website permissions changed. Reopen the website as its owner.', 403, ['Cache-Control' => 'private, no-store']);
            } catch (RuntimeException $exception) {
                $context['page_choice_error'] = $exception->getMessage();
                $status = 409;
            }
        } else {
            try { $review = $publication->review($customer, $service, includeRestore: true); $context = array_merge($context, $review); }
            catch (RuntimeException) {
                // A saved rule may no longer be valid after editing pages. Keep recovery available.
                try { $context = $publication->context($customer, $service, includeRestore: true); }
                catch (RuntimeException) { return new Response('The saved release workspace could not be displayed. Reopen it to check the saved state.', 503, ['Cache-Control' => 'private, no-store']); }
                $context['candidate'] = null;
                $context['release_error'] = 'The release review could not be checked. Reopen the workspace and try again.';
            }
        }
        $context['confirmed_candidate'] = $confirmedCandidate;
        $context['restore_attempt'] = $restoreAttempt;
        $context['missing_restore_confirmation'] = $missingRestoreConfirmation;
        $context['in_customer_support'] = $this->app->auth()->inCustomerSupport();
        $context['open_page_choices'] = !$write && $request->input('choose_pages') === '1';
        $blog = new BlogCheckedPublication($this->app);
        if ($blog->canGuideOwner($user)) {
            $context['blog_selection'] = $blog->hasSelection($customer, $service);
        }
        if ($recheck && $submitted !== null) {
            $context['rechecked'] = true;
            if (self::sameRedirectDraft($context['redirect_state'] ?? null, $submitted)) {
                $submitted = null;
            }
        }
        if (!$write && $request->input('from_preview') !== null) {
            // This hint can only warn. Approval still requires the current
            // server-generated candidate and the existing confirmed POST.
            /** @var mixed $previous */
            $previous = $request->input('from_preview');
            if (!is_string($previous) || ($context['candidate']['id'] ?? null) !== $previous) {
                $error = 'The saved website changed after your preview. Check the current pages and links again before approving.';
            } else {
                $context['preview_matches'] = true;
            }
        }
        $headers = ['Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'private, no-store'];
        try {
            $body = BuilderPublicationView::body($context, $user, $error, $notice, $submitted);
        } catch (RuntimeException) {
            return new Response('The saved release workspace could not be displayed. Reopen it to check the saved state.', 503, $headers);
        }
        return new Response(DefaultLayout::renderContent($this->app, $body), $status, $headers);
    }

    /** @return array{rules:string,omitted:list<int>,revision:int} */
    private static function redirectInput(Request $request, int $revision): array
    {
        $rules = $request->bodyInput('redirects');
        $omitted = $request->bodyInput('omitted') ?? [];
        if (!is_string($rules) || !is_array($omitted) || count($omitted) > 100) { throw new RuntimeException('Enter plain-text rules and the listed page choices.'); }
        $ids = array_values(array_map(self::omittedPage(...), $omitted));
        // A browser counts characters and sends CRLF. Retain the editable text even
        // when multibyte characters put the form over the stricter storage limit.
        if (strlen($rules) > 32768 || !mb_check_encoding($rules, 'UTF-8')
            || mb_strlen(str_replace("\r\n", "\n", $rules), 'UTF-8') > 8192) {
            throw new RuntimeException('Keep the redirect text within 8,192 characters.');
        }
        return ['rules' => $rules, 'omitted' => $ids, 'revision' => $revision];
    }

    private static function releaseAction(mixed $action, bool $movedPage): string
    {
        if ($movedPage) {
            if ($action !== null) {
                throw new RuntimeException('Choose one release action at a time.');
            }
            return 'stage_suggestion';
        }
        return is_string($action) ? $action : '';
    }

    private static function omittedPage(mixed $id): int
    {
        $value = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($value === false) {
            throw new RuntimeException('Choose pages from this website.');
        }
        return $value;
    }

    private static function confirmedSelection(mixed $confirmation, mixed $value): ?string
    {
        return $confirmation === '1' && is_string($value) ? $value : null;
    }

    /** @param array{rules:string,omitted:list<int>,revision:int} $submitted */
    private static function sameRedirectDraft(mixed $state, array $submitted): bool
    {
        if (!is_array($state) || ($state['revision'] ?? null) !== $submitted['revision']
            || !is_string($state['omitted_json'] ?? null) || !is_string($state['rules_text'] ?? null)) {
            return false;
        }
        /** @var mixed $savedIds */
        $savedIds = json_decode($state['omitted_json'], true);
        if (!is_array($savedIds) || !array_is_list($savedIds)) {
            return false;
        }
        // Browsers post CRLF and order checkboxes by appearance, not by the original save.
        sort($savedIds);
        sort($submitted['omitted']);
        return $submitted['omitted'] === $savedIds
            && str_replace("\r\n", "\n", $submitted['rules']) === str_replace("\r\n", "\n", $state['rules_text']);
    }
}
