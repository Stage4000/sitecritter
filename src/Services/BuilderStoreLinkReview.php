<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use DomainException;
use InvalidArgumentException;
use RuntimeException;

/** Local, owner-scoped advisory for the Store addresses produced by Builder. */
final class BuilderStoreLinkReview
{
    public const WITHDRAWN = 'The Store catalog is no longer published.';
    public const REMOVED = 'This product is not in the published Store catalog.';

    public function __construct(private readonly Application $app) {}

    public static function isAdvisory(mixed $reason): bool
    {
        return $reason === self::WITHDRAWN || $reason === self::REMOVED;
    }

    /** @return callable(string): (true|array{reason:string,repair:string}|null) */
    public function forOwner(int $customer, int $service, int $actor): callable
    {
        try {
            $probe = StoreCatalogUrls::publicUrl($this->app->config('url'), str_repeat('0', 32));
        } catch (InvalidArgumentException) {
            return static fn (string $url): null => null;
        }
        $prefix = substr($probe, 0, -32);
        $loaded = false;
        $catalog = null;
        return function (string $url) use ($prefix, $customer, $service, $actor, &$loaded, &$catalog): true|array|null {
            if (!str_starts_with($url, $prefix)
                || preg_match('~\A[a-f0-9]{32}(?:/list|/products/([1-9][0-9]{0,18}))?\z~D', substr($url, strlen($prefix)), $match) !== 1) {
                return null;
            }
            if (!$loaded) {
                $loaded = true;
                try {
                    $catalog = (new StoreCatalogPublicationService($this->app))->linkReviewCatalog($customer, $service, $actor);
                } catch (DomainException|InvalidArgumentException|RuntimeException) {
                    return null;
                }
            }
            if ($catalog === null || substr($url, 0, strlen($prefix) + 32) !== $catalog['url']) {
                return null;
            }
            $repair = 'Edit this block and choose another Store destination or remove the link.';
            if ($catalog['products'] === null) {
                return ['reason' => self::WITHDRAWN, 'repair' => $repair];
            }
            if (isset($match[1]) && !in_array($match[1], $catalog['products'], true)) {
                return ['reason' => self::REMOVED, 'repair' => $repair];
            }
            return true;
        };
    }
}
