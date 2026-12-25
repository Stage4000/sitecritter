<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\BuilderProjectArchive;
use App\Services\BuilderProjectDraftProjection;
use App\Services\BuilderProjectDraftSave;
use App\Services\BuilderRedirectPublication;
use App\Services\BuilderPrivateProjectMedia;
use App\Services\BuilderProjectPreviewTarget;
use App\Services\BuilderProjectSourcePreview;
use App\Services\BuilderProjectUnsupportedBlock;
use App\Services\PlatformSuperAdmin;
use App\Support\CsrfToken;
use DomainException;
use RuntimeException;
use ZipArchive;

final class BuilderProjectPreviewController
{
    /** @var int Complete upload, including native ZIP headers. */
    private const MAX_UPLOAD_BYTES = 16777216 + 65536;
    /** @var string */
    private const RECEIPT_SESSION_KEY = 'builder_project_preview_save';

    /** @var array<string,string> */
    private const HEADERS = ['Content-Type'=>'text/html; charset=utf-8','Cache-Control'=>'private, no-store','Referrer-Policy'=>'no-referrer','X-Content-Type-Options'=>'nosniff'];

    public function __construct(private readonly Application $app) {}

    /** @psalm-api Registered private Builder project preflight GET. */
    public function show(Request $request): Response { return $this->handle($request, false); }
    /** @psalm-api Registered private Builder project preflight upload. */
    public function preview(Request $request): Response { return $this->handle($request, true); }

    /** @psalm-api Direct-owner, read-only native project source review. */
    public function sourceReview(Request $request): Response
    {
        $identity = PlatformSuperAdmin::isDirectSession() ? $this->identity($request) : null;
        if ($identity === null) { return new Response('Website unavailable.',404,self::HEADERS); }
        [$customer,$service,$actor] = $identity;
        $source = new BuilderProjectSourcePreview($this->app);
        if (!$source->downloadEnabledFor($service)) {
            return new Response('Project download is not available for this website.',404,self::HEADERS);
        }
        try {
            $report = $source->inspect($customer,$service,$actor);
        } catch (DomainException) {
            return new Response('The project source could not be reviewed for this website.',404,self::HEADERS);
        } catch (RuntimeException) {
            return new Response('The project source could not be reviewed. Reopen Builder and try again.',503,self::HEADERS);
        }
        return new Response($this->app->view()->render('customer/builder-project-source-review', [
            'serviceId' => $service,
            'report' => $report,
            'canAttemptDownload' => BuilderProjectDraftProjection::canPrepare(
                $report['eligible_homepage'], $report['unavailable_pages'], count($report['pages'])
            ),
        ]), 200, self::HEADERS);
    }

    /** @psalm-api Direct-owner native project download route. */
    public function download(Request $request): Response
    {
        $identity = PlatformSuperAdmin::isDirectSession() ? $this->identity($request) : null;
        if ($identity === null) { return new Response('Website unavailable.',404,self::HEADERS); }
        [$customer,$service,$actor] = $identity;
        $csrf = $request->bodyInput('_csrf');
        if (!is_string($csrf) || !CsrfToken::verify($csrf)) {
            return new Response('Reopen Builder before downloading.',403,self::HEADERS);
        }
        $source = new BuilderProjectSourcePreview($this->app);
        if (!$source->downloadEnabledFor($service)) {
            return new Response('Project download is not available for this website.',404,self::HEADERS);
        }
        try {
            $bytes = $source->captureArchive($customer,$service,$actor);
        } catch (BuilderProjectUnsupportedBlock $blocker) {
            // The request passed the pilot gate, and capture rechecked the owner before throwing.
            // Share only the eligible route and ordinal, never raw section data or internal identifiers.
            return new Response($this->app->view()->render('customer/builder-project-download-blocked', [
                'serviceId' => $service,
                'blockedRoute' => $blocker->route,
                'blockedPosition' => $blocker->blockPosition,
            ]),422,self::HEADERS);
        } catch (DomainException) {
            return new Response('Project download is not available for this website.',404,self::HEADERS);
        } catch (\Throwable) {
            return new Response('The project download could not be prepared. Reopen Builder and try again.',503,self::HEADERS);
        }
        return new Response($bytes,200,[
            'Content-Type'=>'application/zip',
            'Content-Disposition'=>'attachment; filename="sitecritter-project.sitecritter"',
            'Content-Length'=>(string) strlen($bytes),
        ] + self::HEADERS);
    }

    /** @psalm-api Direct-owner draft Save route registered in bootstrap. */
    public function save(Request $request): Response
    {
        $identity = $this->identity($request);
        if ($identity === null) { return new Response('Website unavailable.',404,self::HEADERS); }
        [$customer,$service,$actor] = $identity;
        $drafts = new BuilderProjectDraftSave($this->app);
        if (!$drafts->enabledFor($service)) {
            /** @var mixed $prior */
            $prior = $_SESSION[self::RECEIPT_SESSION_KEY] ?? null;
            if (is_array($prior) && ($prior['identity'] ?? null) === $identity) {
                unset($_SESSION[self::RECEIPT_SESSION_KEY]);
            }
            return new Response('Draft Save is not enabled for this website.',404,self::HEADERS);
        }
        $csrf = $request->bodyInput('_csrf');
        if (!is_string($csrf) || !CsrfToken::verify($csrf)) { return new Response('Reopen Builder before saving.',403,self::HEADERS); }
        $receipt = $request->bodyInput('receipt');
        $issued = $_SESSION[self::RECEIPT_SESSION_KEY] ?? null;
        if (!is_array($issued) || !is_string($receipt) || !is_string($issued['token'] ?? null) || !hash_equals($issued['token'],$receipt)
            || ($issued['identity'] ?? null) !== $identity || !is_int($issued['expires'] ?? null) || time() >= $issued['expires']
            || !is_string($issued['target'] ?? null) || !is_string($issued['digest'] ?? null)) {
            return $this->saveConflict($service, 'This project preview expired or changed. Check the project again before saving.');
        }
        try {
            [$zip,$digest] = $this->uploadedZip($request->file('project'));
            try {
                if (!hash_equals($issued['digest'],$digest)) { throw new DomainException('Choose the exact package that was checked. Nothing was saved.'); }
                $page = $drafts->save($customer,$service,$actor,$issued['target'],$receipt,$digest,$zip);
            } finally { $zip->close(); }
        } catch (DomainException $error) {
            return $this->saveConflict($service, $error->getMessage());
        } catch (RuntimeException) {
            return new Response('The draft Save could not be confirmed. Reopen the same checked package to verify or retry.',503,self::HEADERS);
        }
        return new Response('',303,self::HEADERS + ['Location'=>'/services/' . $service . '/builder/pages/' . $page]);
    }

    private function saveConflict(int $service, string $message): Response
    {
        // No target, previous receipt or uploaded content on the recovery page.
        return new Response($this->app->view()->render('customer/builder-project-preview', [
            'serviceId' => $service,
            'saveConflict' => $message,
        ]), 409, self::HEADERS);
    }

    /** @psalm-api Authenticated draft-media route registered in bootstrap. */
    public function image(Request $request): Response
    {
        $headers = ['Cache-Control'=>'private, no-store','Referrer-Policy'=>'no-referrer','X-Content-Type-Options'=>'nosniff',
            'Cross-Origin-Resource-Policy'=>'same-origin'];
        $identity = $this->identity($request);
        $id = $request->route('assetId');
        if ($identity === null || !is_string($id)) { return new Response('',404,$headers); }
        [$customer,$service,$actor] = $identity;
        try {
            $target = (new BuilderProjectPreviewTarget($this->app))->current($customer,$service,$actor);
            if (!$target['checked']) { return new Response('',404,$headers); }
            $media = (new BuilderPrivateProjectMedia($this->app))->read($target['website'],$id);
        } catch (DomainException|RuntimeException) {
            return new Response('',404,$headers);
        }
        return new Response($media['bytes'],200,$headers + ['Content-Type'=>$media['mime'],'Content-Length'=>(string)strlen($media['bytes'])]);
    }

    /** @return array{int,int,int}|null */
    private function identity(Request $request): ?array
    {
        $auth = $this->app->auth();
        if ($auth->inCustomerSupport() || isset($_SESSION[\App\Services\CustomerSupportGrants::SESSION_KEY])) { return null; }
        $user = $auth->refreshRealUser();
        if ($user === null || !is_array($user['roles'] ?? null) || !in_array('customer',$user['roles'],true)
            || in_array('admin',$user['roles'],true)) { return null; }
        $customer = filter_var($user['customer_id'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        $service = filter_var($request->route('id'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        $actor = filter_var($user['id'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        return $customer === false || $service === false || $actor === false ? null : [$customer,$service,$actor];
    }

    private function handle(Request $request, bool $upload): Response
    {
        $auth = $this->app->auth();
        if ($auth->inCustomerSupport() || isset($_SESSION[\App\Services\CustomerSupportGrants::SESSION_KEY])) {
            return new Response('Website unavailable.',404,self::HEADERS);
        }
        $user = $auth->refreshRealUser();
        if ($user === null) { return new Response('',303,self::HEADERS + ['Location'=>'/login']); }
        if (!is_array($user['roles'] ?? null) || !in_array('customer',$user['roles'],true) || in_array('admin',$user['roles'],true)) {
            return new Response('Website unavailable.',404,self::HEADERS);
        }
        $service = filter_var($request->route('id'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        $customer = filter_var($user['customer_id'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        $actor = filter_var($user['id'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if ($service === false || $customer === false || $actor === false) { return new Response('Website unavailable.',404,self::HEADERS); }
        $targetSource = new BuilderProjectPreviewTarget($this->app);
        try { $target = $targetSource->current($customer,$service,$actor); }
        catch (DomainException) { return new Response('Website unavailable.',404,self::HEADERS); }
        catch (RuntimeException) { return new Response('Project preview is temporarily unavailable.',503,self::HEADERS); }
        $error = null;
        $report = null;
        $saveReceipt = null;
        $fileMatch = null;
        $saveBlocked = null;
        $status = 200;
        $drafts = new BuilderProjectDraftSave($this->app);
        $canOfferSave = $drafts->enabledFor($service);
        if ($upload) {
            /** @var mixed $csrf */
            $csrf = $request->bodyInput('_csrf');
            /** @var mixed $expected */
            $expected = $request->bodyInput('target');
            $sessionVerified = is_string($csrf) && CsrfToken::verify($csrf);
            if ($sessionVerified) {
                // Checking a replacement supersedes the previous confirmation
                // for this exact website, even if the new file cannot be checked.
                /** @var mixed $prior */
                $prior = $_SESSION[self::RECEIPT_SESSION_KEY] ?? null;
                if (is_array($prior) && ($prior['identity'] ?? null) === [$customer,$service,$actor]) {
                    unset($_SESSION[self::RECEIPT_SESSION_KEY]);
                }
            }
            if (!$sessionVerified) {
                $status = 403;
                $error = 'Your session changed. Reopen Builder before uploading a project.';
            } elseif (!$target['available'] || !is_string($expected) || !hash_equals($target['fingerprint'],$expected)) {
                $status = 409;
                $error = 'This target changed or is not a fresh Builder website. Nothing was imported.';
            } else {
                $imageBytes = null;
                $archiveDigest = null;
                try {
                    [$zip,$archiveDigest] = $this->uploadedZip($request->file('project'));
                    try {
                        $inspection = BuilderProjectArchive::inspect($zip,true);
                        $summary = BuilderProjectArchive::summarizeEditable($inspection);
                        if (!$canOfferSave) {
                            $saveBlocked = 'Draft Save is not enabled for this website.';
                        } elseif ($target['checked']) {
                            try {
                                $imageBytes = $drafts->assertPrepared($inspection['manifest'],$inspection['editable_pages'] ?? [],$service);
                                try { (new BuilderRedirectPublication($this->app))->assertDraftDestinationReady($customer,$service); }
                                catch (RuntimeException | DomainException) {
                                    throw new DomainException('This target is not ready for a checked release. Check the website connection and reopen the project preview.');
                                }
                            } catch (DomainException $blocked) { $saveBlocked = $blocked->getMessage(); }
                        } else {
                            $saveBlocked = 'This target does not have a verified checked-release binding.';
                        }
                    } finally { $zip->close(); }
                } catch (DomainException $exception) {
                    $summary = null;
                    $status = 400;
                    $error = $exception->getMessage();
                }
                if ($summary !== null) {
                    try { $fresh = $targetSource->current($customer,$service,$actor,$imageBytes); }
                    catch (DomainException) { return new Response('Website unavailable.',404,self::HEADERS); }
                    catch (RuntimeException) { return new Response('Project preview is temporarily unavailable.',503,self::HEADERS); }
                    $target = $fresh;
                    if (!$target['available'] || !hash_equals($target['fingerprint'],$expected)) {
                        $status = 409;
                        $error = 'This target changed while the project was checked. Nothing was imported.';
                    } else {
                        $report = $summary;
                        $saveBlocked ??= $target['storageNotice'];
                        unset($_SESSION[self::RECEIPT_SESSION_KEY]);
                        if ($canOfferSave && $target['checked'] && $saveBlocked === null && is_string($archiveDigest)) {
                            $saveReceipt = bin2hex(random_bytes(32));
                            // Browser feedback only. Vary it per receipt so the page never
                            // contains a stable file fingerprint. Save verifies the original bytes.
                            $fileMatch = hash('sha256', $saveReceipt . ':' . $archiveDigest);
                            $_SESSION[self::RECEIPT_SESSION_KEY] = ['token'=>$saveReceipt,'identity'=>[$customer,$service,$actor],
                                'target'=>$target['fingerprint'],'digest'=>$archiveDigest,'expires'=>time()+300];
                        }
                    }
                }
            }
        }

        return new Response($this->app->view()->render('customer/builder-project-preview',[
            'serviceId'=>$service,'target'=>$target,'report'=>$report,'previewError'=>$error,'saveReceipt'=>$saveReceipt,'saveBlocked'=>$saveBlocked,
            'fileMatch' => $fileMatch, 'maxUpload' => self::MAX_UPLOAD_BYTES,
            'checkOnly' => !$canOfferSave || !$target['checked'],
        ]),$status,self::HEADERS);
    }

    /**
     * @param array<mixed>|null $file
     * @return array{ZipArchive,string}
     */
    private function uploadedZip(?array $file): array
    {
        $temporary = $file['tmp_name'] ?? null;
        $size = $file['size'] ?? null;
        if (($file['error'] ?? null) !== UPLOAD_ERR_OK || !is_string($temporary) || !is_uploaded_file($temporary)
            || !is_int($size) || $size < 1 || $size > self::MAX_UPLOAD_BYTES || filesize($temporary) !== $size) {
            throw new DomainException('Choose a readable SiteCritter project within the 16 MiB content limit.');
        }
        $zip = new ZipArchive();
        if ($zip->open($temporary,ZipArchive::RDONLY | ZipArchive::CHECKCONS) !== true) {
            throw new DomainException('This upload is not a readable SiteCritter project archive.');
        }
        $digest = hash_file('sha256',$temporary);
        if (!is_string($digest)) { $zip->close(); throw new DomainException('The uploaded package bytes could not be verified.'); }
        return [$zip,$digest];
    }
}
