<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\BlogReleaseMedia;
use App\Services\StoreCatalogPublicationService;
use App\Services\StoreCatalogQuery;
use App\Services\StoreCatalogRenderer;
use App\Services\StoreCatalogShoppingList;
use App\Services\StoreCatalogShoppingListRenderer;
use App\Services\StoreCatalogUrls;
use DomainException;
use InvalidArgumentException;
use Throwable;

/** Anonymous delivery of the approved catalog and pinned photos; no app layout or private catalog read. */
/**
 * @psalm-import-type ShoppingProduct from StoreCatalogShoppingList
 * @phpstan-import-type ShoppingProduct from StoreCatalogShoppingList
 */
final class PublicStoreCatalogController
{
    private const HEADERS = [
        'Cache-Control' => 'no-store, max-age=0',
        'Referrer-Policy' => 'no-referrer',
        'X-Content-Type-Options' => 'nosniff',
        'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'",
    ];

    public function __construct(private readonly Application $app) {}

    public function index(Request $request): Response { return $this->document($request, 'index'); }
    public function product(Request $request): Response { return $this->document($request, 'product'); }

    /**
     * Routed public shopping-list request.
     *
     * @psalm-api
     */
    public function shoppingList(Request $request): Response
    {
        if (!$this->readMethod($request)) { return $this->methodUnavailable(); }
        $key = $this->key($request);
        if ($key === null) { return $this->unavailable($request, 404); }
        try {
            $catalog = (new StoreCatalogPublicationService($this->app))->publicCatalog($key);
            if ($catalog === null) { return $this->unavailable($request, 404); }

            if (!is_array($catalog['publication'] ?? null) || !is_int($catalog['publication']['revision'] ?? null)
                || $catalog['publication']['revision'] < 1 || !is_array($catalog['snapshot'] ?? null)) {
                return $this->unavailable($request, 503);
            }
            $saved = $catalog['snapshot'];
            if (!is_array($saved['site'] ?? null) || !is_string($saved['site']['name'] ?? null)
                || !is_array($saved['products'] ?? null)) {
                return $this->unavailable($request, 503);
            }

            return $this->renderShoppingList($request, $key, $catalog['publication']['revision'], $saved['site']['name'],
                StoreCatalogShoppingList::products($saved['products']), $request->input('version'),
                $request->input('qty'), $request->input('choice'), $request->input('download'), $request->input('remove'));
        } catch (Throwable) {
            return $this->unavailable($request, 503);
        }
    }

    /** @param list<ShoppingProduct> $products */
    private function renderShoppingList(Request $request, string $key, int $revision, string $site,
        array $products, mixed $submitted, mixed $quantities, mixed $options, mixed $download, mixed $remove): Response
    {
        $status = 200;
        $notice = null;
        $list = StoreCatalogShoppingList::calculate($products, null, null);
        if ($submitted !== null || $quantities !== null || $options !== null || $remove !== null) {
            if ($submitted !== (string)$revision) {
                $status = 409;
                $notice = 'The catalog version changed or was missing. Start a fresh list from the products shown below.';
            } else {
                try {
                    if ($remove !== null && $download !== null) {
                        throw new InvalidArgumentException('Update your list before downloading an estimate.');
                    }
                    $list = StoreCatalogShoppingList::calculate($products, $quantities, $options, $remove);
                    if ($list['problemIds'] !== []) {
                        $status = 422;
                        $notice = 'Choose an available option for each marked product before calculating the list.';
                    } elseif ($list['lines'] === []) {
                        $notice = 'Your list is empty. Enter a quantity to add a product.';
                    }
                } catch (InvalidArgumentException $error) {
                    $status = 422;
                    $notice = $error->getMessage();
                }
            }
        }

        $downloadUrl = null;
        $headers = ['X-Robots-Tag'=>'noindex, nofollow'];
        if ($status === 200 && $list['subtotal'] !== null && ($download === null || $download === '1')) {
            if ($download === '1') {
                return $this->response($request, StoreCatalogShoppingList::estimateText($site, $list['lines'], $list['subtotal']),
                    200, $headers + ['Content-Type'=>'text/plain; charset=utf-8',
                        'Content-Disposition'=>'attachment; filename="sitecritter-shopping-estimate.txt"']);
            }
            $downloadUrl = StoreCatalogUrls::path($key, 'shopping-list') . '?' . http_build_query([
                'download'=>'1', 'version'=>$revision, 'qty'=>$list['quantities'],
                'choice'=>array_intersect_key($list['options'], $list['quantities']),
            ], '', '&', PHP_QUERY_RFC3986);
        }
        if ($download !== null && $status === 200) {
            $status = 422;
            $notice = 'Calculate a shopping estimate before downloading it.';
        }
        return $this->response($request, (new StoreCatalogShoppingListRenderer())->render(
            $key, $revision, $site, $products, $list, $notice, $downloadUrl), $status, $headers);
    }

    public function media(Request $request): Response
    {
        if (!$this->readMethod($request)) { return $this->methodUnavailable(); }
        $key = $this->key($request);
        if ($key === null) { return $this->unavailable($request, 404); }
        try { $photo = StoreCatalogUrls::mediaParts($request->route('mediaFilename')); }
        catch (InvalidArgumentException) { return $this->unavailable($request, 404); }
        $sha = $photo['sha256'];
        $extension = $photo['extension'];
        try {
            $media = (new StoreCatalogPublicationService($this->app))->publicMedia($key, $sha, $extension);
            if ($media === null) { return $this->unavailable($request, 404); }
            // Serve only the fixed public raster response formats. Neither
            // header comes from a URL component or a stored media label.
            [$mime, $disposition] = match ($extension) {
                'png' => ['image/png', 'inline; filename="product-photo.png"'],
                'jpg' => ['image/jpeg', 'inline; filename="product-photo.jpg"'],
                'gif' => ['image/gif', 'inline; filename="product-photo.gif"'],
                'webp' => ['image/webp', 'inline; filename="product-photo.webp"'],
                default => throw new InvalidArgumentException('The catalog photo type is unavailable.'),
            };
            if ($media['mime'] !== $mime
                || !hash_equals($sha, hash('sha256', $media['bytes'])) || !BlogReleaseMedia::validImage($media['bytes'], $extension)) {
                return $this->unavailable($request, 404);
            }
            $headers = ['Content-Security-Policy' => "default-src 'none'; sandbox"] + self::HEADERS + [
                'Content-Type' => $mime, 'Content-Disposition' => $disposition,
                'Content-Length' => (string) strlen($media['bytes']),
            ];
            return new Response($request->method() === 'HEAD' ? '' : $media['bytes'], 200, $headers);
        } catch (DomainException | InvalidArgumentException) {
            return $this->unavailable($request, 404);
        } catch (Throwable) {
            return $this->unavailable($request, 503);
        }
    }

    private function document(Request $request, string $kind): Response
    {
        if (!$this->readMethod($request)) { return $this->methodUnavailable(); }
        $key = $this->key($request);
        if ($key === null) { return $this->unavailable($request, 404); }
        $id = null;
        if ($kind === 'product') {
            $raw = $request->route('productId');
            if (!is_string($raw) || preg_match('/\A[1-9][0-9]*\z/D', $raw) !== 1
                || ($id = filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])) === false) {
                return $this->unavailable($request, 404);
            }
        }
        try {
            $query = StoreCatalogQuery::normalize($request->input('q'), $request->input('page'), $request->input('sort'));
        } catch (InvalidArgumentException) { return $this->unavailable($request, 422, $key); }
        try {
            $catalog = (new StoreCatalogPublicationService($this->app))->publicCatalog($key);
            if ($catalog === null) { return $this->unavailable($request, 404); }
            if (!is_array($catalog['snapshot'] ?? null) || !is_array($catalog['snapshot']['products'] ?? null)
                || !is_array($catalog['publication'] ?? null) || !is_int($catalog['publication']['revision'] ?? null)
                || $catalog['publication']['revision'] < 1) {
                return $this->unavailable($request, 503);
            }
            $snapshot = $catalog['snapshot'];
            if ($id !== null && !in_array($id, array_column($snapshot['products'], 'id'), true)) {
                return $this->unavailable($request, 404);
            }
            $link = static function (string $page, ?int $product = null, array $input = []) use ($key): string {
                $path = StoreCatalogUrls::path($key, $page, $product);
                $normalized = StoreCatalogQuery::normalize($input['q'] ?? null, $input['page'] ?? null, $input['sort'] ?? null);
                $parameters = ($normalized['q'] === '' ? [] : ['q' => $normalized['q']])
                    + ($normalized['page'] === 1 ? [] : ['page' => $normalized['page']])
                    + ($normalized['sort'] === 'catalog' ? [] : ['sort' => $normalized['sort']]);
                return $path . ($parameters === [] ? '' : '?' . http_build_query($parameters, '', '&', PHP_QUERY_RFC3986));
            };
            $photoLink = static fn (array $photo): string => StoreCatalogUrls::mediaPath($key, $photo['sha256'], $photo['extension']);
            $html = (new StoreCatalogRenderer())->render($snapshot, $link, $photoLink, $kind, $id, $query,
                shoppingListRevision: $catalog['publication']['revision']);
            return $this->response($request, $html, 200);
        } catch (DomainException | InvalidArgumentException) {
            return $this->unavailable($request, 404);
        } catch (Throwable) {
            return $this->unavailable($request, 503);
        }
    }

    private function key(Request $request): ?string
    {
        $key = $request->route('publicationKey');
        return is_string($key) && preg_match('/\A[a-f0-9]{32}\z/D', $key) === 1 ? $key : null;
    }

    private function readMethod(Request $request): bool { return in_array($request->method(), ['GET', 'HEAD'], true); }

    private function methodUnavailable(): Response
    {
        return new Response('', 405, self::HEADERS + ['Allow' => 'GET, HEAD', 'Content-Length' => '0']);
    }

    /** @param array<string,string> $headers */
    private function response(Request $request, string $body, int $status, array $headers = []): Response
    {
        return new Response($request->method() === 'HEAD' ? '' : $body, $status,
            self::HEADERS + $headers + ['Content-Type' => 'text/html; charset=utf-8', 'Content-Length' => (string) strlen($body)]);
    }

    private function unavailable(Request $request, int $status, ?string $key = null): Response
    {
        $title = match ($status) { 422 => 'Check the catalog search', 503 => 'Catalog temporarily unavailable', default => 'Catalog unavailable' };
        $copy = match ($status) { 422 => 'Search product names with up to 120 characters and choose a valid page.',
            503 => 'Please try opening this page again later.', default => 'This catalog, product or photo is not available.' };
        $back = $status === 422 && $key !== null ? '<p><a href="' . StoreCatalogUrls::path($key) . '">Open catalog</a></p>' : '';
        $html = '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<title>' . $title . '</title><style>body{margin:0;background:#f6f8fa;color:#172c3a;font:1.05rem/1.65 system-ui,sans-serif}'
            . 'main{max-width:42rem;padding:3rem 1.4rem;margin:auto}h1{font-size:1.6rem}a{color:#005f64;display:inline-flex;align-items:center;min-height:44px}'
            . 'a:focus-visible{outline:3px solid #005f64;outline-offset:4px}</style></head><body><main><h1>' . $title . '</h1><p>' . $copy . '</p>' . $back . '</main></body></html>';
        return $this->response($request, $html, $status);
    }
}
