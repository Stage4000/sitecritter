<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\PlatformSuperAdmin;

final class TemplatePreviewController
{
    private const HEADERS = [
        'Content-Type' => 'text/html; charset=utf-8',
        'Cache-Control' => 'private, no-store',
        'Referrer-Policy' => 'no-referrer',
        'X-Robots-Tag' => 'noindex, nofollow',
        'X-Content-Type-Options' => 'nosniff',
        'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; img-src 'self'; form-action 'none'; base-uri 'none'; frame-ancestors 'none'",
    ];

    public function __construct(private readonly Application $app)
    {
    }

    public function show(Request $request): Response
    {
        $auth = $this->app->auth();
        $actor = $auth->refreshUser();
        if ($actor === null) {
            return $this->app->redirect('/login')->withHeaders(self::HEADERS);
        }

        $isCustomer = in_array('customer', $actor['roles'] ?? [], true) && (int) ($actor['customer_id'] ?? 0) > 0;
        $scopedCustomer = $isCustomer && ($auth->inCustomerSupport()
            || (PlatformSuperAdmin::isDirectSession() && !in_array('admin', $actor['roles'] ?? [], true)));
        $isSuperAdmin = !$scopedCustomer && (new PlatformSuperAdmin($this->app))->accessFor($actor) !== null;
        if (!$scopedCustomer && !$isSuperAdmin) {
            return new Response('Template previews are not available to this account.', 403, self::HEADERS);
        }

        $templateId = self::id($request->route('id'));
        $rawPage = $request->input('page');
        $pageId = self::id($rawPage);
        if ($templateId === null || ($rawPage !== null && $pageId === null)) {
            return new Response('Template preview not found.', 404, self::HEADERS);
        }

        $template = $this->app->templates()->templateWithPages($templateId);
        if ($template === null || (!$isSuperAdmin && (int) $template['is_active'] !== 1)) {
            return new Response('Template preview not found.', 404, self::HEADERS);
        }

        $html = $this->app->builder()->templatePreview($template, $pageId);
        return $html === null
            ? new Response('Template preview not found.', 404, self::HEADERS)
            : new Response($html, 200, self::HEADERS);
    }

    private static function id(mixed $value): ?int
    {
        if (!is_string($value) || !preg_match('/\A[1-9][0-9]*\z/D', $value)) {
            return null;
        }
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $id === false ? null : $id;
    }
}
