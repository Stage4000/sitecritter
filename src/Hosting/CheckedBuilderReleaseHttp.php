<?php

declare(strict_types=1);

namespace App\Hosting;

use App\Http\Response;
use App\Services\BuilderRedirectPublication;
use App\Services\BuilderReleaseFontFiles;
use JsonException;
use RuntimeException;

/** Read-only response logic for a frontend that already admitted this exact site identity. */
final class CheckedBuilderReleaseHttp
{
    private const HEADERS = ['Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff'];
    private const MEDIA_TYPES = [
        'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg',
        'gif' => 'image/gif', 'webp' => 'image/webp',
    ];

    public function __construct(private readonly BuilderRedirectPublication $publication) {}

    /**
     * Customer, service and host are from trusted admission, never public route inputs.
     * The frontend supplies the original request target so normalization cannot create an alias.
     */
    public function respond(int $customer, int $service, string $admittedHost, string $method, string $requestTarget): Response
    {
        if ($method !== 'GET' && $method !== 'HEAD') {
            return new Response('', 405, self::HEADERS + ['Allow' => 'GET, HEAD']);
        }
        if ($requestTarget === '' || strlen($requestTarget) > 4096 || str_contains($requestTarget, '#')
            || preg_match('/[^\x21-\x7e]/', $requestTarget)) {
            return $this->unavailable();
        }
        [$path, $query] = array_pad(explode('?', $requestTarget, 2), 2, null);
        if (preg_match('~\A/[a-z0-9_./-]*\z~D', $path) !== 1 || str_contains($path, '//')) {
            return $this->unavailable();
        }

        try {
            $host = (new ApacheSiteConfig())->hostname($admittedHost);
            if ($host !== $admittedHost) {
                return $this->unavailable();
            }
            $admittedOrigin = 'https://' . $host;
            $delivery = $this->publication->selectedHttpDelivery($customer, $service);
            if ($delivery === null) {
                return $this->unavailable();
            }
            $artifact = $delivery['artifact'];
            /** @var mixed $manifest */
            $manifest = json_decode($artifact['manifestJson'], true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($manifest) || !is_array($manifest['site'] ?? null)
                || ($manifest['site']['origin'] ?? null) !== $admittedOrigin
                || !is_array($manifest['pages'] ?? null)) {
                return $this->unavailable();
            }
            if (isset($delivery['redirects'][$path])) {
                return $this->redirect($delivery['redirects'][$path]);
            }
            if ($path === '/sitemap.xml') {
                return $this->document($artifact['files']['sitemap.xml'] ?? null, 'application/xml; charset=UTF-8', $method);
            }
            if (preg_match('~\A/media/[a-f0-9]{64}\.(png|jpe?g|gif|webp)\z~D', $path, $media) === 1) {
                return $this->document($artifact['files'][substr($path, 1)] ?? null, self::MEDIA_TYPES[$media[1]], $method);
            }
            $fontPath = substr($path, 1);
            $fontType = BuilderReleaseFontFiles::contentType($fontPath);
            if ($fontType !== null) {
                return $this->document($artifact['files'][$fontPath] ?? null, $fontType, $method);
            }
            /** @var mixed $page */
            foreach ($manifest['pages'] as $page) {
                if (!is_array($page) || !is_string($page['path'] ?? null)) {
                    return $this->unavailable();
                }
                $bare = $page['path'];
                $canonical = $bare === '/' ? '/' : $bare . '/';
                if ($path === $canonical) {
                    return $this->document($artifact['files'][ltrim($canonical, '/') . 'index.html'] ?? null, 'text/html; charset=UTF-8', $method);
                }
                if ($path === $bare) {
                    // The persisted path only confirms the match. Construct the
                    // redirect from the separately validated request path.
                    return $this->redirect($admittedOrigin . $path . '/' . ($query === null ? '' : '?' . $query));
                }
            }
        } catch (RuntimeException | JsonException) {
            // Binding drift, missing rows and integrity failures all deny before any bytes are returned.
        }

        return $this->unavailable();
    }

    private function document(?string $bytes, string $type, string $method): Response
    {
        if ($bytes === null) {
            return $this->unavailable();
        }
        return new Response($method === 'HEAD' ? '' : $bytes, 200, self::HEADERS + [
            'Content-Type' => $type, 'Content-Length' => (string) strlen($bytes),
        ]);
    }

    private function redirect(string $location): Response
    {
        return new Response('', 308, self::HEADERS + ['Location' => $location, 'Content-Length' => '0']);
    }

    private function unavailable(): Response
    {
        return new Response('', 404, self::HEADERS);
    }
}
