<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\BuilderHomepagePlan;
use App\Services\BuilderPageDesigns;
use App\Services\BuilderPageValidationException;
use App\Services\CustomerSupportGrants;
use App\Services\PlatformSuperAdmin;
use App\Support\CsrfToken;
use DomainException;
use PDOException;
use RuntimeException;

/** Read-only bridge from the empty Builder desk to the normal create-page form. */
final class BuilderHomepageGuideController
{
    private const PRIVATE_HEADERS = [
        'Cache-Control' => 'private, no-store',
        'Referrer-Policy' => 'no-referrer',
        'X-Content-Type-Options' => 'nosniff',
    ];

    public function __construct(private readonly Application $app) {}

    /** @psalm-api Registered as a customer Builder POST action. */
    public function prepare(Request $request): Response
    {
        $operation = $request->bodyInput('operation');
        $opening = $operation === 'open';
        $checking = $operation === 'check';
        $service = CustomerSupportGrants::id($request->route('id'));
        $user = $this->app->auth()->refreshUser();
        $real = $this->app->auth()->refreshRealUser();
        $actor = CustomerSupportGrants::id($user['id'] ?? null);
        $customer = CustomerSupportGrants::id($user['customer_id'] ?? null);
        if ($service === null || $actor === null || $customer === null || !PlatformSuperAdmin::isDirectSession()
            || $this->app->auth()->inCustomerSupport() || !self::customer($user) || !self::customer($real)
            || CustomerSupportGrants::id($real['id'] ?? null) !== $actor
            || CustomerSupportGrants::id($real['customer_id'] ?? null) !== $customer) {
            return self::failure($opening, 404, 'Website unavailable. Sign in as the website owner.');
        }
        if (!CsrfToken::verifyInput($request->bodyInput('_csrf'))) {
            return self::failure($opening, 403, 'Your session has changed. Reopen Builder to continue.');
        }

        $design = $request->bodyInput('design');
        $sections = $request->bodyInput('design_sections') ?? '';
        $style = $request->bodyInput('design_style') ?? '';
        if ((!$opening && !$checking && $operation !== 'preview') || !is_string($design) || !isset(BuilderPageDesigns::directory()[$design])
            || !is_string($sections) || !is_string($style)) {
            return self::failure($opening, 422, 'Select an available design.');
        }
        try {
            $builder = $this->app->builder();
            $context = $builder->createPageDraftForCustomerService(
                $customer, $service, null, $design, $sections === '' ? null : $sections, $style === '' ? null : $style
            );
            // Opening the native form does not call canvasPreview. Apply the same
            // active service requirement again even for an accepted preview.
            if (($context['service']['status'] ?? null) !== 'active'
                || ($context['service']['parent_hold_service_id'] ?? null) !== null) {
                return self::failure($opening, 404, 'This website is unavailable. Reopen Builder to check your service.');
            }
            /** @var mixed $site */
            $site = $context['website'] ?? null;
            if (!is_array($site) || !isset($site['id']) || !is_array($site['pages'] ?? null)) {
                return self::failure($opening, 404, 'This website is unavailable. Reopen Builder to check your service.');
            }
            $identity = implode(':', [$actor, $customer, $service, (int) $site['id']]);
            if ($request->bodyInput('identity') !== $identity || $site['pages'] !== []) {
                return self::failure($opening, 409, 'This website has changed. Reopen Builder to check your pages.');
            }
            $plan = BuilderHomepagePlan::prepare(
                $context, $identity, $request->bodyInput('personalization'), $request->bodyInput('section_edits')
            );
            $draft = $plan['draft'];
            if ($operation === 'preview') {
                $html = $builder->canvasPreview(
                    $customer, $service, 0, json_encode($draft['block_stack'], JSON_THROW_ON_ERROR),
                    $draft['page']['title'], $draft['editor']['accent_color'], ['path' => '/', 'visibility' => 'visible']
                );
                return self::json([
                    'html' => $html, 'fields' => $plan['fields'], 'version' => $plan['version'],
                    'source' => $plan['source'], 'sections' => $plan['sections'],
                    'count' => count($draft['block_stack']), 'identity' => $identity,
                ]);
            }
            /** @var mixed $submittedVersion */
            $submittedVersion = $request->bodyInput('version');
            if (!is_string($submittedVersion) || !hash_equals($plan['version'], $submittedVersion)) {
                return self::failure($opening, 409, 'Your preview has changed. Check the latest preview before continuing.');
            }
            // Check without navigating away from the owner's unsaved writing. The later native
            // open still runs every identity, service, page and version check independently.
            if ($checking) {
                return self::json(['identity' => $identity, 'version' => $plan['version']]);
            }
        } catch (BuilderPageValidationException $error) {
            return self::failure($opening, 422, $error->getMessage(), (string) array_key_first($error->errors));
        } catch (PDOException) {
            return self::failure($opening, 503, 'Builder is temporarily unavailable. Try again in a moment.');
        } catch (RuntimeException|DomainException) {
            return self::failure($opening, 404, 'This website or design is unavailable. Reopen Builder or choose another design.');
        }

        return $this->app->render('customer/builder-page-form', $draft + $builder->editorLinkOptions($draft) + [
            'mode' => 'create', 'guided_homepage' => true,
            'pixabay' => ['enabled' => $this->app->pixabay()->enabled(), 'query' => '', 'error' => null, 'results' => []],
        ])->withHeaders(self::PRIVATE_HEADERS);
    }

    /** @param array<mixed>|null $user */
    private static function customer(?array $user): bool
    {
        /** @var mixed $roles */
        $roles = $user['roles'] ?? [];
        return is_array($roles) && in_array('customer', $roles, true)
            && !array_intersect($roles, ['admin', 'support', 'support_agent'])
            && ($user['support_mode'] ?? null) !== 'admin_switch';
    }

    private static function failure(bool $opening, int $status, string $message, string $field = ''): Response
    {
        if (!$opening) {
            return self::json(['message' => $message, 'field' => $field], $status);
        }
        return new Response($message . ' Use Back to return to Builder. Nothing was saved.', $status,
            self::PRIVATE_HEADERS + ['Content-Type' => 'text/plain; charset=utf-8']);
    }

    /** @param array<string,mixed> $payload */
    private static function json(array $payload, int $status = 200): Response
    {
        return new Response(json_encode($payload, JSON_THROW_ON_ERROR), $status,
            self::PRIVATE_HEADERS + ['Content-Type' => 'application/json; charset=utf-8']);
    }
}
