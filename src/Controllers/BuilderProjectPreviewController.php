<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\BuilderProjectArchive;
use App\Services\BuilderProjectPreviewTarget;
use App\Support\CsrfToken;
use DomainException;
use RuntimeException;
use ZipArchive;

final class BuilderProjectPreviewController
{
    /** @var int Complete upload, including native ZIP headers. */
    private const MAX_UPLOAD_BYTES = 16777216 + 65536;

    /** @var array<string,string> */
    private const HEADERS = ['Content-Type'=>'text/html; charset=utf-8','Cache-Control'=>'private, no-store','Referrer-Policy'=>'no-referrer','X-Content-Type-Options'=>'nosniff'];

    public function __construct(private readonly Application $app) {}

    /** @psalm-api Registered private Builder project preflight GET. */
    public function show(Request $request): Response { return $this->handle($request, false); }
    /** @psalm-api Registered private Builder project preflight upload. */
    public function preview(Request $request): Response { return $this->handle($request, true); }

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
        $status = 200;
        if ($upload) {
            /** @var mixed $csrf */
            $csrf = $request->bodyInput('_csrf');
            /** @var mixed $expected */
            $expected = $request->bodyInput('target');
            if (!is_string($csrf) || !CsrfToken::verify($csrf)) {
                $status = 403;
                $error = 'Your session changed. Reopen Builder before uploading a project.';
            } elseif (!$target['available'] || !is_string($expected) || !hash_equals($target['fingerprint'],$expected)) {
                $status = 409;
                $error = 'This target changed or is not a fresh Builder website. Nothing was imported.';
            } else {
                try {
                    $summary = $this->uploadedProject($request->file('project'));
                } catch (DomainException $exception) {
                    $summary = null;
                    $status = 400;
                    $error = $exception->getMessage();
                }
                if ($summary !== null) {
                    try { $fresh = $targetSource->current($customer,$service,$actor); }
                    catch (DomainException) { return new Response('Website unavailable.',404,self::HEADERS); }
                    catch (RuntimeException) { return new Response('Project preview is temporarily unavailable.',503,self::HEADERS); }
                    $target = $fresh;
                    if (!$target['available'] || !hash_equals($target['fingerprint'],$expected)) {
                        $status = 409;
                        $error = 'This target changed while the project was checked. Nothing was imported.';
                    } else { $report = $summary; }
                }
            }
        }

        return new Response($this->app->view()->render('customer/builder-project-preview',[
            'serviceId'=>$service,'target'=>$target,'report'=>$report,'previewError'=>$error,
        ]),$status,self::HEADERS);
    }

    /**
     * @param array<mixed>|null $file
     * @return array{pages:int,images:int,protected:int,unavailable:int,links:int}
     */
    private function uploadedProject(?array $file): array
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
        try { return BuilderProjectArchive::editableSummary($zip); }
        finally { $zip->close(); }
    }
}
