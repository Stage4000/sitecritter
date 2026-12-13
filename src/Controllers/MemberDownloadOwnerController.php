<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Support\CsrfToken;
use App\Support\FlashMessages;
use App\Services\PaidAccessDownloads;
use DomainException;
use Throwable;

final class MemberDownloadOwnerController
{
    public function __construct(private readonly Application $app)
    {
    }

    public function workspace(Request $request): Response
    {
        try {
            $user = $this->app->auth()->refreshUser();
            if ($user === null) {
                return $this->app->redirect('/login');
            }
            $roles = (array) ($user['roles'] ?? []);
            if (in_array('admin', $roles, true)) {
                return $this->app->redirect('/admin');
            }
            if (!in_array('customer', $roles, true)) {
                return $this->app->render('customer/paid-access-unavailable', [], 404);
            }

            $customer = $this->number($user['customer_id'] ?? null);
            $actor = $this->number($user['id'] ?? null);
            $service = $this->number($request->route('id'));
            $downloads = $this->app->paidAccessDownloads();
            $context = $downloads->workspace($customer, $service);
            $path = '/services/' . $service . '/paid-access/member-downloads';
            $notice = '';
            $code = null;
            $status = 200;
            if ($request->method() === 'POST') {
                try {
                    $token = $request->bodyInput('_csrf');
                    if (!is_string($token) || !CsrfToken::verify($token)) {
                        throw new DomainException('Your session changed. Open this page again before saving.', 403);
                    }
                    $code = $this->change($request, $downloads, $customer, $service, $actor);
                    if ($code === null) {
                        FlashMessages::add('success', 'Member downloads updated.');
                        return new Response('', 303, ['Location' => $path, 'Cache-Control' => 'private, no-store']);
                    }
                } catch (DomainException $error) {
                    $notice = $error->getMessage();
                    $status = in_array($error->getCode(), [403, 404, 409], true) ? $error->getCode() : 422;
                } catch (Throwable) {
                    $notice = 'We could not confirm the change. Review this page before trying again.';
                    $status = 503;
                }
            }

            $html = $this->app->view()->render('customer/member-downloads', $context + [
                'service' => ['id' => $service], 'workspaceSection' => 'paid-access', 'canEdit' => true,
                'downloadsPath' => $path, 'notice' => $notice, 'issuedCode' => $code,
            ]);
            return new Response($html, $status, ['Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer']);
        } catch (DomainException) {
            return $this->app->render('customer/paid-access-unavailable', [], 404);
        } catch (Throwable) {
            return $this->app->render('customer/paid-access-unavailable', [], 503);
        }
    }

    private function change(Request $request, PaidAccessDownloads $downloads, int $customer, int $service, int $actor): ?string
    {
        $action = $request->bodyInput('action');
        if ($action === 'issue_code') {
            return $downloads->issueCode($customer, $service, $actor, $this->number($request->bodyInput('member')));
        }

        match ($action) {
            'add_member' => $downloads->createMember($customer, $service, $actor, $request->bodyInput('name')),
            'revoke_member' => $downloads->revokeMember($customer, $service, $actor, $this->number($request->bodyInput('member'))),
            'add_pdf' => $downloads->addPdf($customer, $service, $actor, $request->bodyInput('title'), $this->upload($request)),
            'grant' => $downloads->grant($customer, $service, $actor, $this->number($request->bodyInput('member')),
                $this->number($request->bodyInput('asset')), $this->number($request->bodyInput('days'), 0)),
            'restore_grant' => $downloads->grant($customer, $service, $actor, $this->number($request->bodyInput('member')),
                $this->number($request->bodyInput('asset')), $this->number($request->bodyInput('days'), 0), $this->number($request->bodyInput('revision'))),
            'revoke_grant' => $downloads->revokeGrant($customer, $service, $actor, $this->number($request->bodyInput('member')),
                $this->number($request->bodyInput('asset')), $this->number($request->bodyInput('revision'))),
            default => throw new DomainException('Choose an action on this page.'),
        };

        return null;
    }

    private function number(mixed $input, int $minimum = 1): int
    {
        $id = (is_string($input) || is_int($input)) ? filter_var($input, FILTER_VALIDATE_INT, ['options' => ['min_range' => $minimum]]) : false;
        if ($id === false) {
            throw new DomainException('Choose a valid item on this page.');
        }

        return $id;
    }

    private function upload(Request $request): string
    {
        $file = $request->file('pdf');
        $path = $file['tmp_name'] ?? null;
        if (($file['error'] ?? null) !== UPLOAD_ERR_OK || !is_string($path) || !is_uploaded_file($path)) {
            throw new DomainException('Choose a PDF file up to 1 MB.');
        }
        $bytes = file_get_contents($path, false, null, 0, PaidAccessDownloads::MAX_PDF_BYTES + 1);
        if (!is_string($bytes)) {
            throw new DomainException('We could not read the PDF. Choose the file again.');
        }

        return $bytes;
    }
}
