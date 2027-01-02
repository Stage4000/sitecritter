<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Support\CsrfToken;
use App\Support\DevelopmentWebRequest;
use App\Support\FlashMessages;
use App\Services\OperatorAlertConflict;
use App\Services\OperatorAlertFilters;
use App\Services\OperatorAlertQueueService;
use App\Services\PlatformSuperAdmin;
use App\Services\PlatformFailureJournal;
use App\Services\StripeReconciliationEvidence;
use DomainException;
use InvalidArgumentException;
use Throwable;

final class AdminOperatorAlertsController
{
    private const HEADERS = ['Cache-Control'=>'private, no-store, max-age=0', 'Referrer-Policy'=>'no-referrer', 'X-Content-Type-Options'=>'nosniff'];

    public function __construct(private readonly Application $app) {}

    /**
     * Routed by the controller dispatcher for GET /admin/alerts.
     * @psalm-api
     */
    public function index(Request $request): Response
    {
        try {
            $actor=$this->actor();
            $reference=$request->input('request_ref');
            $download = $request->input('download_error_summary');
            $browse = $request->input('browse_error_refs');
            if ($download !== null) {
                return $download === '1' && $reference === '' && $browse === null ? $this->downloadErrorSummary() : $this->unavailable(422);
            }
            if ($browse !== null) {
                return $browse === '1' && $reference === ''
                    ? $this->browseReferences($request->input('before_ref'), $request->input('error_category'), $request->input('error_day')) : $this->unavailable(422);
            }
            if ($reference !== null) { return $this->requestReference($reference, $request->input('return_before'), $request->input('return_category'), $request->input('return_day')); }
            $filters=$this->filters($request);
            $before=$this->cursor($request->input('before'));
            $listing=(new OperatorAlertQueueService($this->app))->listing($actor,$filters,$before);
            return $this->app->render('admin/operator-alerts',$listing+[
                'webRequest' => DevelopmentWebRequest::capture($this->app->config('url')),
                'requestCaptureCoverage'=>$this->requestCaptureCoverage(),
                'filterSuffix'=>OperatorAlertFilters::suffix($filters),
                'detailSuffix'=>OperatorAlertFilters::suffix($filters,$before),
            ])->withHeaders(self::HEADERS);
        } catch (InvalidArgumentException) { return $this->unavailable(422); }
        catch (DomainException $error) { return $this->unavailable($error->getCode()===404?404:403); }
        catch (Throwable) { return $this->unavailable(503); }
    }

    /** @return 'off'|'unavailable'|'empty'|'retained'|'near_capacity'|'limited'|'full' */
    private function requestCaptureCoverage(): string
    {
        if ($this->app->config('platform_failure_capture', false) !== true) {
            return 'off';
        }
        $summary = (new PlatformFailureJournal($this->app->config('paths.root', '')))->summary();
        if ($summary['status'] !== 'available') {
            return 'unavailable';
        }

        if ($summary['capacityState'] === 'full' || $summary['capacityState'] === 'limited') {
            return $summary['capacityState'];
        }
        if ($summary['nearCapacity']) {
            return 'near_capacity';
        }

        return $summary['latest'] === null && $summary['futureCount'] === 0 ? 'empty' : 'retained';
    }

    private function downloadErrorSummary(): Response
    {
        if ($this->app->config('platform_failure_capture', false) !== true) {
            return $this->unavailable(404);
        }
        $journal = new PlatformFailureJournal($this->app->config('paths.root', ''));
        $asOf = time();
        $summary = $journal->summary($asOf);
        if ($summary['status'] !== 'available') {
            return $this->unavailable(503);
        }
        // Project aggregates only. A reference lookup or raw journal must never
        // be an attachment, even when the operator has access to that record.
        $report = [
            'format_version' => 1,
            'scope' => 'retained_platform_request_errors',
            'checked_at_utc' => gmdate('Y-m-d\TH:i:s\Z', $asOf),
            'recent_window_starts_utc' => gmdate('Y-m-d\TH:i:s\Z', $asOf - 86400),
            'recent_window_ends_utc' => gmdate('Y-m-d\TH:i:s\Z', $asOf),
            'counts_last_24_hours' => $summary['recentCounts'],
            'counts_all_retained' => $summary['counts'],
            'counts_by_utc_date' => $summary['dailyCounts'],
            'latest_nonfuture_error_utc' => $summary['latest'],
            'future_dated_count' => $summary['futureCount'],
            'journal_near_capacity' => $summary['nearCapacity'],
            'journal_capacity_state' => $summary['capacityState'],
            'complete_telemetry' => false,
        ];
        return new Response(json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n", 200, self::HEADERS + [
            'Content-Type' => 'application/json; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="sitecritter-platform-error-counts.json"',
        ]);
    }

    private function requestReference(mixed $raw, mixed $rawReturnBefore, mixed $rawReturnCategory, mixed $rawReturnDay): Response
    {
        if ($this->app->config('platform_failure_capture', false) !== true) {
            return $this->unavailable(404);
        }
        $value = is_string($raw) && strlen($raw) <= 96 ? strtolower(trim($raw)) : null;
        $lookup = ['status'=>'start','record'=>null];
        $status = 200;
        $journal = new PlatformFailureJournal($this->app->config('paths.root', ''));
        $summary = $value === '' ? $journal->summary() : null;
        if ($value !== '') {
            if ($value === null || preg_match('/\A[a-f0-9]{24}\z/D', $value) !== 1) {
                $lookup['status'] = 'invalid';
                $status = 422;
                $value = '';
            } else {
                $lookup = $journal->lookup($value);
                $status = match ($lookup['status']) {
                    'found' => 200,
                    'missing' => 404,
                    'invalid' => 422,
                    'unavailable' => 503,
                };
            }
        }
        $returnUrl = null;
        $referenceReturnFields = [];
        if ($lookup['status'] !== 'start' && is_string($rawReturnBefore)
            && ($rawReturnBefore === '' || preg_match('/\A[a-f0-9]{24}\z/D', $rawReturnBefore) === 1)) {
            $referenceReturnFields['return_before'] = $rawReturnBefore;
            $returnUrl = '/admin/alerts?request_ref=&browse_error_refs=1'
                . ($rawReturnBefore === '' ? '' : '&before_ref=' . $rawReturnBefore);
            if (is_string($rawReturnCategory) && in_array($rawReturnCategory, PlatformFailureJournal::CATEGORIES, true)) {
                $referenceReturnFields['return_category'] = $rawReturnCategory;
                $returnUrl .= '&error_category=' . $rawReturnCategory;
            }
            if (is_string($rawReturnDay) && PlatformFailureJournal::isSavedUtcDay($rawReturnDay)) {
                $referenceReturnFields['return_day'] = $rawReturnDay;
                $returnUrl .= '&error_day=' . $rawReturnDay;
            }
            if ($lookup['status'] === 'found') {
                $returnUrl .= '#saved-error-' . $value;
            }
        }
        return $this->app->render('admin/operator-alerts', [
            'requestReferenceLookup' => $lookup,
            'requestReferenceReturnUrl' => $returnUrl,
            'referenceReturnFields' => $referenceReturnFields,
            'requestReferenceValue' => $value,
            'requestFailureSummary' => $summary,
        ], $status)->withHeaders(self::HEADERS);
    }

    private function browseReferences(mixed $rawBefore, mixed $rawCategory, mixed $rawDay): Response
    {
        if ($this->app->config('platform_failure_capture', false) !== true) {
            return $this->unavailable(404);
        }
        $before = $rawBefore === null ? null : (is_string($rawBefore) ? strtolower(trim($rawBefore)) : '');
        $category = $rawCategory === null || $rawCategory === '' ? null : (is_string($rawCategory) ? $rawCategory : '');
        $day = $rawDay === null || $rawDay === '' ? null : (is_string($rawDay) ? $rawDay : '');
        $asOf = time();
        $page = (new PlatformFailureJournal($this->app->config('paths.root', '')))->page($before, $category, $day, $asOf);
        if ($category !== null && !in_array($category, PlatformFailureJournal::CATEGORIES, true)) {
            $category = null;
        }
        $status = match ($page['status']) {
            'available' => 200,
            'invalid' => 422,
            'stale' => 409,
            'unavailable' => 503,
        };
        return $this->app->render('admin/operator-alerts', [
            'requestReferenceLookup' => ['status'=>'start','record'=>null],
            'requestReferenceValue' => '',
            'requestFailurePage' => $page,
            'requestFailurePageOlder' => $before !== null,
            'requestFailureCategory' => $category ?? '',
            'requestFailureDay' => $day !== null && PlatformFailureJournal::isSavedUtcDay($day, $asOf) ? $day : '',
            'requestFailureReturnBefore' => $page['status'] === 'available' ? ($before ?? '') : '',
        ], $status)->withHeaders(self::HEADERS);
    }

    /**
     * Routed by the controller dispatcher for GET /admin/alerts/{id}.
     * @psalm-api
     */
    public function show(Request $request): Response
    {
        try {
            $actor=$this->actor(); $id=$this->positive($request->route('id'));
            $filters=$this->filters($request); $before=$this->cursor($request->input('before'));
            $detail=(new OperatorAlertQueueService($this->app))->detail($actor,$id,$filters,$before);
            return $this->detailResponse($detail,$filters,$before);
        } catch (InvalidArgumentException) { return $this->unavailable(422); }
        catch (DomainException $error) { return $this->unavailable($error->getCode()===404?404:403); }
        catch (Throwable) { return $this->unavailable(503); }
    }

    public function update(Request $request): Response { return $this->change($request,false); }
    public function legacyAcknowledge(Request $request): Response { return $this->change($request,true); }

    private function change(Request $request, bool $legacy): Response
    {
        $actor=null; $id=null; $filters=OperatorAlertFilters::DEFAULTS; $before=null; $revision=null; $fingerprint=null; $action=null; $reason=null;
        try {
            $actor=$this->actor(); $id=$this->positive($request->route('id'));
            $token=$request->bodyInput('_csrf');
            if (!is_string($token)||!CsrfToken::verify($token)) { return $this->unavailable(403); }
            $filters=$this->filters($request,true); $before=$this->cursor($request->bodyInput('before'));
            if ($legacy && ($request->bodyInput('expected_revision')===null || $request->bodyInput('fingerprint')===null)) {
                // An old dashboard button is navigation to a current receipt, never permission inferred from a stale form.
                (new OperatorAlertQueueService($this->app))->detail($actor,$id);
                FlashMessages::add('info','Review the current alert below before acknowledging it. No alert state was changed.');
                return $this->redirect($id,$filters,$before);
            }
            $revision=$this->revision($request->bodyInput('expected_revision'));
            $fingerprint=$request->bodyInput('fingerprint');
            if (!is_string($fingerprint)||preg_match('/\A[a-f0-9]{64}\z/D',$fingerprint)!==1) { $fingerprint=null; throw new InvalidArgumentException(); }
            $action=$legacy?'acknowledge':$request->bodyInput('action');
            if (!in_array($action,['acknowledge','resolve','reopen'],true)) { $action=null; throw new InvalidArgumentException(); }
            $reason=$request->bodyInput('reason');
            if ($reason===null||$reason==='') { $reason=null; }
            if ($reason!==null&&!in_array($reason,['fixed','no_action','superseded','needs_review'],true)) { $reason=null; throw new InvalidArgumentException(); }
            (new OperatorAlertQueueService($this->app))->act($actor,$id,$action,$revision,$fingerprint,$reason,$request->bodyInput('confirm')==='1');
            FlashMessages::add('success',match($action) {
                'acknowledge'=>'Alert acknowledged. This records a review, not a repair.',
                'resolve'=>'Alert resolved in the operator queue.',
                'reopen'=>'Alert reopened for review.',
            });
            return $this->redirect($id,$filters,$before);
        } catch (DomainException $error) { return $this->unavailable($error->getCode()===404?404:403); }
        catch (Throwable $error) {
            if ($actor===null||$id===null) { return $this->unavailable($error instanceof InvalidArgumentException?422:503); }
            $invalid=$error instanceof InvalidArgumentException;
            $conflict=$error instanceof OperatorAlertConflict;
            $status=$invalid?422:($conflict?409:503);
            $paused=!$invalid||$revision===null||$fingerprint===null;
            $notice=$invalid?'Check the decision and required confirmation. No new decision was confirmed.'
                :($conflict?'This alert changed after the page was opened. Your selected decision is retained below. Review a fresh copy before recording it.'
                    :'The decision outcome could not be confirmed. Your selected decision is retained below. Check a fresh saved copy before trying again.');
            try {
                $detail=(new OperatorAlertQueueService($this->app))->detail($this->actor(),$id);
                return $this->detailResponse($detail,$filters,$before,$status,[
                    'notice'=>$notice,'paused'=>$paused,'attemptedAction'=>$action,'attemptedReason'=>$reason,
                    'formRevision'=>$revision,'formFingerprint'=>$fingerprint,
                ]);
            } catch (DomainException $denied) { return $this->unavailable($denied->getCode()===404?404:403); }
            catch (Throwable) { return $this->unavailable(503); }
        }
    }

    /** @param array<mixed> $detail
     * @param array<string,string> $filters
     * @param array<mixed> $recovery
     */
    private function detailResponse(array $detail,array $filters,?int $before,int $status=200,array $recovery=[]): Response
    {
        $alert=$detail['alert'] ?? null;
        if (!is_array($alert) || !is_int($alert['id'] ?? null) || $alert['id'] < 1) {
            return $this->unavailable(503);
        }
        $id=$alert['id']; $suffix=OperatorAlertFilters::suffix($filters,$before);
        if (($alert['isStripeReconciliation'] ?? false) === true) {
            try {
                $detail['stripeEvidence'] = StripeReconciliationEvidence::forAlert($this->app->db()->pdo(), $id);
            } catch (Throwable) {
                // Optional payment evidence must not break the authorized alert page.
                $detail['stripeEvidence'] = null;
            }
        }
        return $this->app->render('admin/operator-alert',$recovery+$detail+[
            'filters'=>$filters,'before'=>$before,'returnPath'=>'/admin/alerts'.$suffix,
            'detailPath'=>'/admin/alerts/'.$id.$suffix,'actionPath'=>'/admin/alerts/'.$id.'/triage',
            'notice'=>'','paused'=>false,'attemptedAction'=>null,'attemptedReason'=>null,
            'formRevision'=>$alert['revision'] ?? null,'formFingerprint'=>$alert['fingerprint'] ?? null,
        ],$status)->withHeaders(self::HEADERS);
    }

    private function actor(): int
    {
        $user=$this->app->auth()->refreshUser();
        if (!in_array('admin',(array)($user['roles']??[]),true)||!PlatformSuperAdmin::isDirectSession()
            ||(new PlatformSuperAdmin($this->app))->accessFor($user)===null) { throw new DomainException('',403); }
        return $this->positive($user['id']??null);
    }

    /** @return array<string,string> */
    private function filters(Request $request,bool $post=false): array
    {
        $read=fn(string $key):mixed=>$post?$request->bodyInput($key):$request->input($key);
        $result=[];
        foreach (OperatorAlertFilters::DEFAULTS as $key=>$default) {
            $raw=$read($key); if ($raw===null) { $raw=$default; }
            $result[$key]=$raw;
        }
        return OperatorAlertFilters::normalize($result);
    }

    /** @param array<string,string> $filters */
    private function redirect(int $id,array $filters,?int $before): Response
    {
        return new Response('',303,self::HEADERS+['Location'=>'/admin/alerts/'.$id.OperatorAlertFilters::suffix($filters,$before)]);
    }
    private function positive(mixed $value): int
    {
        if((!is_int($value)&&!is_string($value))||preg_match('/\A[1-9][0-9]*\z/D',(string)$value)!==1
            ||filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])===false) { throw new InvalidArgumentException(); }
        return (int)$value;
    }
    private function revision(mixed $value): int { return $value===0||$value==='0'?0:$this->positive($value); }
    private function cursor(mixed $value): ?int { return OperatorAlertFilters::cursor($value); }
    private function unavailable(int $status): Response
    {
        return $this->app->render('admin/operator-alert-unavailable',['alertStatus'=>$status],$status)->withHeaders(self::HEADERS);
    }
}
