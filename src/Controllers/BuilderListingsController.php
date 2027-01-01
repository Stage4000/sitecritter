<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\BuilderListingDrafts;
use App\Services\BuilderPageValidationException;
use App\Services\BuilderPublishedListing;
use App\Services\CustomerSupportGrants;
use App\Services\PlatformSuperAdmin;
use App\Support\CsrfToken;
use DomainException;
use PDOException;
use RuntimeException;

final class BuilderListingsController
{
    public function __construct(private readonly Application $app) {}

    /** @psalm-api Owner-only read and save actions from the Builder listings panel. */
    public function draft(Request $request): Response
    {
        $service = CustomerSupportGrants::id($request->route('id'));
        $page = CustomerSupportGrants::id($request->route('page'));
        $auth = $this->app->auth();
        $user = $auth->refreshUser();
        $real = $auth->refreshRealUser();
        $actor = CustomerSupportGrants::id($user['id'] ?? null);
        $customer = CustomerSupportGrants::id($user['customer_id'] ?? null);
        if ($service === null || $page === null || $actor === null || $customer === null
            || !PlatformSuperAdmin::isDirectSession() || $auth->inCustomerSupport()
            || array_key_exists(CustomerSupportGrants::SESSION_KEY, $_SESSION ?? [])
            || !self::owner($user) || !self::owner($real)
            || CustomerSupportGrants::id($real['id'] ?? null) !== $actor
            || CustomerSupportGrants::id($real['customer_id'] ?? null) !== $customer) {
            return self::unavailable();
        }
        if (!CsrfToken::verifyInput($request->bodyInput('_csrf'))) {
            return self::json(['message' => 'Your session changed. Copy any edits, then reopen Builder.'], 403);
        }

        $operation = $request->bodyInput('operation');
        $attempt = $request->bodyInput('attempt');
        $site = CustomerSupportGrants::id($request->bodyInput('site'));
        /** @var mixed $version */
        $version = $operation === 'read' ? '' : $request->bodyInput('version');
        if ($site === null || $request->bodyInput('identity') !== implode(':', [$actor, $customer, $service, $site])) {
            return self::unavailable();
        }
        if (!in_array($operation, ['read', 'save', 'compare'], true) || !is_string($attempt)
            || !preg_match('/\A[a-f0-9]{32}\z/', $attempt)
            || !is_string($version) || ($operation !== 'read' && !preg_match('/\A[a-f0-9]{64}\z/', $version))) {
            return self::json(['message' => 'Reopen this listing before saving.'], 422);
        }

        try {
            $drafts = new BuilderListingDrafts($this->app);
            $change = $operation === 'save' ? [
                'version' => $version,
                'seo_title' => $request->bodyInput('seo_title'),
                'seo_description' => $request->bodyInput('seo_description'),
            ] : null;
            $result = $drafts->listing($actor, $customer, $service, $site, $page, $change);
            if ($operation === 'compare') {
                $text = (new BuilderPublishedListing($this->app))->compare(
                    $actor, $customer, $service, $site, $page, $result['listing'], $version
                );
                return self::json([
                    'attempt' => $attempt, 'identity' => implode(':', [$actor, $customer, $service, $site]),
                    'page' => (string) $page, 'previous' => $version, 'outcome' => 'compared', 'published' => $text,
                ], 200);
            }
            return self::json($result + [
                'attempt' => $attempt, 'identity' => implode(':', [$actor, $customer, $service, $site]),
            ], $result['outcome'] === 'conflict' ? 409 : 200);
        } catch (BuilderPageValidationException $error) {
            return self::json(['message' => $error->getMessage(), 'field' => array_key_first($error->errors)], 422);
        } catch (PDOException) {
            return self::json(['message' => 'Builder could not confirm this request. Try again.'], 503);
        } catch (DomainException | RuntimeException) {
            return self::unavailable();
        }
    }

    /** @param array<mixed>|null $user */
    private static function owner(?array $user): bool
    {
        /** @var mixed $roles */
        $roles = $user['roles'] ?? [];
        return is_array($roles) && in_array('customer', $roles, true)
            && !array_intersect($roles, ['admin', 'support', 'support_agent'])
            && !isset($user['support_mode']);
    }

    private static function unavailable(): Response
    {
        return self::json(['message' => 'This listing is unavailable. Copy any edits and reopen Builder as the website owner.'], 404);
    }

    /** @param array<string,mixed> $payload */
    private static function json(array $payload, int $status): Response
    {
        return new Response(json_encode($payload, JSON_THROW_ON_ERROR), $status, [
            'Content-Type' => 'application/json; charset=utf-8',
            'Cache-Control' => 'private, no-store',
            'Referrer-Policy' => 'no-referrer',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
