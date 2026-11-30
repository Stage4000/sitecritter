<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use Throwable;

final class MemberDownloadController
{
    private const PRIVATE_HEADERS = ['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer', 'X-Content-Type-Options' => 'nosniff'];

    public function __construct(private readonly Application $app)
    {
    }

    public function portal(Request $request): Response
    {
        $key = (string) $request->route('portalKey');
        try {
            $downloads = $this->app->paidAccessDownloads();
            $site = $downloads->portal($key);
            if ($site === null) {
                return $this->unavailable(404);
            }
            $path = '/my-access/' . $key;
            $session = $this->app->memberDownloadSession();
            $notice = '';
            $status = 200;
            if ($request->method() === 'POST') {
                if (!$session->verify($key, $request->bodyInput('_csrf'))) {
                    $notice = 'This page changed. Review it before trying again.';
                    $status = 403;
                } elseif ($request->bodyInput('action') === 'sign_out') {
                    $session->signOut($key);
                    return new Response('', 303, ['Location' => $path] + self::PRIVATE_HEADERS);
                } elseif ($request->bodyInput('action') === 'sign_in') {
                    $member = $downloads->redeem($key, $request->bodyInput('code'));
                    if ($member !== null) {
                        $session->signIn($key, $member);
                        return new Response('', 303, ['Location' => $path] + self::PRIVATE_HEADERS);
                    }
                    $notice = 'That code is unavailable. Ask the website owner for a new code.';
                    $status = 422;
                } else {
                    $notice = 'Choose an action on this page.';
                    $status = 422;
                }
            }

            $member = $session->member($key);
            $admitted = $member !== null && $downloads->currentMember($key, $member);
            if ($member !== null && !$admitted) {
                $session->signOut($key);
            }
            return $this->screen($site['name'], $path, $session->csrf($key), $admitted,
                $admitted ? $downloads->downloads($key, $member) : [], $notice, $status,
                $admitted ? $this->app->paidAccessPages()->memberPages($key, $member) : []);
        } catch (Throwable) {
            return $this->unavailable(503);
        }
    }

    public function download(Request $request): Response
    {
        $head = $request->method() === 'HEAD';
        try {
            $key = (string) $request->route('portalKey');
            $asset = filter_var($request->route('assetId'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $member = $this->app->memberDownloadSession()->member($key);
            $file = $member === null || $asset === false ? null : $this->app->paidAccessDownloads()->pdf($key, $member, $asset, $head);
            return $this->pdfResponse($file, $head);
        } catch (Throwable) {
            return $this->unavailable(503, $head);
        }
    }

    public function page(Request $request): Response
    {
        $head = $request->method() === 'HEAD';
        try {
            $key = (string) $request->route('portalKey');
            $id = filter_var($request->route('pageId'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $member = $this->app->memberDownloadSession()->member($key);
            $page = $member === null || $id === false ? null : $this->app->paidAccessPages()->memberPage($key, $member, $id, $head);
            if ($page === null) {
                return $this->unavailable(404, $head);
            }
            $html = $head ? '' : $this->app->view()->renderStandalone('member/private-page', ['page' => $page, 'path' => '/my-access/' . $key]);
            return new Response($html, 200, ['Content-Type' => 'text/html; charset=utf-8'] + self::PRIVATE_HEADERS);
        } catch (Throwable) {
            return $this->unavailable(503, $head);
        }
    }

    public function pageAttachment(Request $request): Response
    {
        $head = $request->method() === 'HEAD';
        try {
            $key = (string) $request->route('portalKey');
            $id = filter_var($request->route('pageId'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $generation = filter_var($request->route('generation'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $member = $this->app->memberDownloadSession()->member($key);
            $file = $member === null || $id === false || $generation === false ? null
                : $this->app->paidAccessPages()->memberAttachment($key, $member, $id, $generation, $head);

            return $this->pdfResponse($file, $head);
        } catch (Throwable) {
            return $this->unavailable(503, $head);
        }
    }

    /** @param array<mixed>|null $file */
    private function pdfResponse(?array $file, bool $head): Response
    {
        if ($file === null) {
            return $this->unavailable(404, $head);
        }
        $bytes = $head ? '' : $file['content'];
        if (!is_string($bytes)) {
            return $this->unavailable(503, $head);
        }

        return new Response($bytes, 200, [
            'Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="member-download.pdf"',
            'Content-Length' => (string) $file['length'], 'Accept-Ranges' => 'none',
        ] + self::PRIVATE_HEADERS);
    }

    /**
     * @param list<array<mixed>> $files
     * @param list<array<mixed>> $pages
     */
    private function screen(?string $website, string $path, string $csrf, bool $admitted, array $files, string $notice, int $status, array $pages = []): Response
    {
        $html = $this->app->view()->renderStandalone('member/downloads', compact('website', 'path', 'csrf', 'admitted', 'files', 'pages', 'notice'));

        return new Response($html, $status, ['Content-Type' => 'text/html; charset=utf-8'] + self::PRIVATE_HEADERS);
    }

    private function unavailable(int $status, bool $head = false): Response
    {
        if ($head) {
            return new Response('', $status, self::PRIVATE_HEADERS);
        }
        return $this->screen(null, '', '', false, [], $status === 404 ? 'This page or download is unavailable.'
            : 'We could not check access. Return to My access and try again.', $status);
    }
}
