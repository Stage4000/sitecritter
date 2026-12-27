<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\BuilderMediaPlacements;
use App\Services\CustomerSupportGrants;
use App\Services\WebsiteMedia;
use App\Support\CsrfToken;
use DomainException;
use Throwable;

final class MediaController
{
    private const PRIVATE_HEADERS = ['Cache-Control' => 'private, no-store, max-age=0', 'Referrer-Policy' => 'no-referrer',
        'X-Frame-Options' => 'SAMEORIGIN'];

    public function __construct(private readonly Application $app) {}

    public function index(Request $request): Response
    {
        try {
            $actor = $this->customer();
            if ($actor instanceof Response) { return $actor; }
            $service = $this->number($request->route('id'));
            $search = $request->input('q', '');
            $invalidSearch = !is_string($search) || strlen($search) > 120 || preg_match('//u', $search) !== 1
                || preg_match('/[\x00-\x1F\x7F]/', $search);
            $before = $this->optionalNumber($request->input('before'));
            $after = $this->optionalNumber($request->input('after'));
            $image = $this->optionalNumber($request->input('image'));
            $filter = $this->descriptionFilter($request->input('default_description', ''));
            $context = $this->media()->workspace((int) $actor['customer_id'], $service, (int) $actor['id'],
                $invalidSearch ? '' : $search, $before, $filter, $after, $image);
            $nativeProduct = $this->nativeProduct($request, $actor, $service);
            $picker = $request->input('pick') === '1';
            $gallery = $request->input('gallery', '');
            if ($picker || $nativeProduct !== null || !in_array($gallery, ['full', 'banner', 'square', 'portrait'], true)) {
                $gallery = '';
            }
            $usage = null;
            if ($request->input('used_in_builder') !== null) {
                if ($picker || $nativeProduct !== null || $invalidSearch) { throw new DomainException('Image placement report unavailable.'); }
                $customer = $this->number($actor['customer_id'] ?? null);
                $user = $this->number($actor['id'] ?? null);
                $assetId = $this->number($request->input('used_in_builder'));
                $usage = (new BuilderMediaPlacements($this->app))->inspect($customer, $service, $user, $assetId);
                // An edited default can remove the selected photo from a filtered page.
                // Keep its report available without changing the owner's search or cursor.
                $listed = array_column($context['assets'], null, 'id')[$assetId] ?? null;
                $source = $listed ?? $this->media()->reference($customer, $service, $user, $assetId);
                $usage['in_results'] = $listed !== null;
                $usage['available'] = $source['available'];
                $usage['description'] = $source['alt_text'];
            }
            return $this->app->render('customer/media-index', $context + [
                'notice' => '', 'searchError' => $invalidSearch ? 'Use a shorter image name or description to search.' : '',
                'description' => '', 'picker' => $picker, 'gallery' => $gallery,
                'nativeProduct' => $nativeProduct, 'builderImageUsage' => $usage,
                'beforeImages' => $before, 'afterImages' => $after,
            ], $invalidSearch ? 422 : 200)->withHeaders(self::PRIVATE_HEADERS);
        } catch (DomainException) { return $this->unavailable(404); }
        catch (Throwable) { return $this->unavailable(503); }
    }

    public function upload(Request $request, bool $legacy = false): Response
    {
        $description = '';
        try {
            $actor = $this->customer();
            if ($actor instanceof Response) { return $actor; }
            $service = $this->number($request->route('id'));
            $customerId = $this->number($actor['customer_id'] ?? null);
            $actorId = $this->number($actor['id'] ?? null);
            $this->media()->workspace($customerId, $service, $actorId);
            $nativeProduct = $this->nativeProduct($request, $actor, $service, true);
        } catch (DomainException) { return $this->unavailable(404); }
        catch (Throwable) { return $this->unavailable(503); }
        try {
            $token = $request->bodyInput('_csrf');
            if (!is_string($token) || !CsrfToken::verify($token)) {
                throw new DomainException('Your session needs refreshing. Open Media in a new tab before trying the upload again.');
            }
            $description = $request->bodyInput('alt_text') ?? '';
            $file = $request->file('asset');
            if (!is_string($description) || $file === null) {
                throw new DomainException('Choose an image and enter a short description, or leave the description blank.');
            }
            $asset = $this->media()->upload($customerId, $service, $actorId, $file, $description);
            \App\Support\FlashMessages::add('success', $asset['reused']
                ? 'This image is already in this website’s media library. Your storage and drafts have not changed.'
                : 'Image added to this website’s media library. Your pages, articles and product drafts have not changed.');
            $picker = $this->pickerToken($request);
            $path = $legacy ? '/services/' . $service . '/builder#builder-media' : '/services/' . $service . '/media';
            if (!$legacy) {
                $query = [];
                if ($picker !== null) { $query['pick'] = '1'; }
                elseif ($nativeProduct !== null) { $query['native_product'] = $nativeProduct['id']; }
                // An exact duplicate can predate the first 24 results. Point to that
                // record, never a name search that could return a different image.
                if ($asset['reused']) { $query['image'] = $asset['id']; }
                if ($query !== []) { $path .= '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986); }
                if ($picker !== null) { $path .= '#request=' . $picker; }
            }
            return $this->app->redirect($path, 303)->withHeaders(self::PRIVATE_HEADERS);
        } catch (DomainException $error) {
            $notice = $error->getMessage() . ' Your image was not added; choose the file again.';
            $status = 422;
        } catch (Throwable) {
            $notice = 'We could not confirm the upload. Open the latest images in a new tab before trying again. Your drafts have not changed.';
            $status = 503;
        }
        // A failed write may have waited behind a role or website transfer.
        // Reauthorize the response instead of returning the earlier private list.
        try {
            $fresh = $this->customer();
            if ($fresh instanceof Response) { return $fresh; }
            $context = $this->media()->workspace((int) $fresh['customer_id'], $service, (int) $fresh['id']);
            $nativeProduct = $this->nativeProduct($request, $fresh, $service, true);
        } catch (DomainException) { return $this->unavailable(404); }
        catch (Throwable) { return $this->unavailable(503); }
        $safeDescription = is_string($description) && strlen($description) <= 255 && preg_match('//u', $description) === 1
            && !preg_match('/[\x00-\x1F\x7F]/', $description) ? $description : '';
        return $this->app->render('customer/media-index', $context + ['notice' => $notice, 'description' => $safeDescription,
            'picker' => $this->pickerToken($request) !== null, 'nativeProduct' => $nativeProduct,
            'checkLatest' => $status === 503], $status)->withHeaders(self::PRIVATE_HEADERS);
    }

    /**
     * The visual editor browses the same private collection as Media. Do not
     * redirect a fetch to the login screen or return the workspace view model.
     * @psalm-api Registered as an HTTP action in bootstrap/app.php.
     */
    public function picker(Request $request): Response
    {
        $accept = $request->header('Accept');
        if (!is_string($accept) || preg_match('~(?:^|,)\s*application/json\s*(?:[,;]|$)~i', $accept) !== 1) {
            return $this->pickerJson(['error' => 'Open the image picker in Builder.'], 406);
        }
        try {
            $actor = $this->pickerActor();
            if ($actor === null) {
                return $this->pickerJson(['error' => 'Sign in to your customer account and reopen Media.'], 403);
            }
            [$customer, $user] = $actor;
            $service = CustomerSupportGrants::id($request->route('id'));
            if ($service === null) { throw new DomainException('Website media unavailable.'); }
            if ($request->method() === 'POST') {
                return $this->pickerUpload($request, $customer, $service, $user);
            }
            $search = $request->input('q', '');
            if (!is_string($search) || !$this->validSearch($search)) {
                return $this->pickerJson(['error' => 'Use a shorter image name or description to search.'], 422);
            }
            $before = CustomerSupportGrants::id($request->input('before'));
            if ($request->input('before') !== null && $before === null) {
                return $this->pickerJson(['error' => 'Return to the first page of images and try again.'], 422);
            }
            /** @var array{assets:list<array{id:int,original_name:string,alt_text:string,public_path:?string,available:bool}>,nextBefore:?int} $workspace */
            $workspace = $this->media()->workspace($customer, $service, $user, $search, $before);
            $assets = [];
            foreach ($workspace['assets'] as $asset) {
                $assets[] = $this->pickerAsset($asset) + ['available' => $asset['available']];
            }
            return $this->pickerJson(['service' => $service, 'assets' => $assets, 'nextBefore' => $workspace['nextBefore']]);
        } catch (DomainException) {
            return $this->pickerJson(['error' => 'Media is unavailable for this website.'], 404);
        } catch (Throwable) {
            return $this->pickerJson(['error' => $request->method() === 'POST'
                ? 'The upload could not be confirmed. Check Media before trying again.'
                : 'Images are temporarily unavailable. Try again shortly.'], 503);
        }
    }

    private function pickerUpload(Request $request, int $customer, int $service, int $user): Response
    {
        $token = $request->bodyInput('_csrf');
        if (!is_string($token) || !CsrfToken::verify($token)) {
            return $this->pickerJson(['error' => 'Your session needs refreshing. Open Media in a new tab and try again.'], 403);
        }
        $media = $this->media();
        $media->workspace($customer, $service, $user);
        $file = $request->file('asset');
        $description = $request->bodyInput('alt_text');
        if ($file === null || !is_string($description)) {
            return $this->pickerJson(['error' => 'Choose one image. You can leave its description blank.'], 422);
        }
        try {
            $saved = $media->upload($customer, $service, $user, $file, $description);
        } catch (DomainException $error) {
            // The native service supplies the same validation and storage allowance messages as Media.
            return $this->pickerJson(['error' => $error->getMessage()], 422);
        }

        // Upload can wait for a role or site transfer. Verify both the active
        // customer and the exact stored asset before disclosing its path.
        if ($this->pickerActor() !== [$customer, $user]) {
            return $this->pickerJson(['error' => 'Your access changed. Reopen Media before trying again.'], 403);
        }
        $asset = $media->reference($customer, $service, $user, $saved['id']);
        if (!$asset['available'] || $asset['public_path'] !== $saved['public_path']) {
            return $this->pickerJson(['error' => 'The image could not be verified. Check Media before trying again.'], 503);
        }
        return $this->pickerJson(['service' => $service, 'asset' => $this->pickerAsset($asset), 'reused' => $saved['reused']]);
    }

    /** @param array<string, mixed> $asset
     * @return array<string, mixed> */
    private function pickerAsset(array $asset): array
    {
        return [
            'id' => $asset['id'], 'original_name' => $asset['original_name'],
            'alt_text' => $asset['alt_text'], 'public_path' => $asset['public_path'],
        ];
    }

    /** @return array{int, int}|null */
    private function pickerActor(): ?array
    {
        $actor = $this->customer();
        if ($actor instanceof Response || array_intersect((array) ($actor['roles'] ?? []), ['support', 'support_agent']) !== []
            || ($actor['support_mode'] ?? null) === 'admin_switch'
            || array_key_exists(CustomerSupportGrants::SESSION_KEY, $_SESSION ?? [])) {
            return null;
        }
        return [$this->number($actor['customer_id'] ?? null), $this->number($actor['id'] ?? null)];
    }

    private function validSearch(string $search): bool
    {
        return strlen($search) <= 120 && preg_match('//u', $search) === 1 && !preg_match('/[\x00-\x1F\x7F]/', $search);
    }

    /** @param array<string, mixed> $data */
    private function pickerJson(array $data, int $status = 200): Response
    {
        return new Response(json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), $status,
            self::PRIVATE_HEADERS + ['Content-Type' => 'application/json; charset=utf-8', 'Vary' => 'Accept',
                'X-Content-Type-Options' => 'nosniff', 'Cross-Origin-Resource-Policy' => 'same-origin']);
    }

    public function image(Request $request): Response
    {
        try {
            $actor = $this->customer();
            if ($actor instanceof Response) { return $actor; }
            $image = $this->media()->image($this->number($actor['customer_id'] ?? null), $this->number($request->route('id')),
                $this->number($actor['id'] ?? null), $this->number($request->route('assetId')));
            $headers = self::PRIVATE_HEADERS + ['Content-Type' => $image['mime'],
                'X-Content-Type-Options' => 'nosniff', 'Cross-Origin-Resource-Policy' => 'same-origin',
                'Content-Security-Policy' => "default-src 'none'; sandbox"];
            if ($request->input('download') === '1') {
                // The ASCII fallback takes its extension from the decoded bytes, not the display name.
                $extension = $image['extension'];
                $headers['Content-Disposition'] = "attachment; filename=\"site-image.$extension\"; filename*=UTF-8''"
                    . rawurlencode($image['downloadName']);
            }
            return new Response($image['bytes'], 200, $headers);
        } catch (DomainException) { return new Response('Image preview unavailable.', 404, self::PRIVATE_HEADERS); }
        catch (Throwable) { return new Response('Image preview unavailable.', 503, self::PRIVATE_HEADERS); }
    }

    /** @return array<mixed>|Response */
    private function customer(): array|Response
    {
        $user = $this->app->auth()->refreshUser();
        if ($user === null) { return $this->app->redirect('/login')->withHeaders(self::PRIVATE_HEADERS); }
        if (in_array('admin', (array) ($user['roles'] ?? []), true)) {
            return $this->app->redirect('/admin')->withHeaders(self::PRIVATE_HEADERS);
        }
        if ($this->app->auth()->inCustomerSupport() || !in_array('customer', (array) ($user['roles'] ?? []), true)) {
            throw new DomainException('Website media unavailable.');
        }
        $this->number($user['customer_id'] ?? null);
        return $user;
    }

    private function descriptionFilter(mixed $value): string
    {
        if (!is_string($value)) { throw new DomainException('Choose a valid description filter.'); }
        return $value;
    }

    private function optionalNumber(mixed $value): ?int
    {
        return $value === null ? null : $this->number($value);
    }

    private function number(mixed $value): int
    {
        if ((!is_int($value) && !is_string($value))
            || ($number = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])) === false) {
            throw new DomainException('Website media unavailable.');
        }
        return $number;
    }

    private function media(): WebsiteMedia { return new WebsiteMedia($this->app); }

    /** Only a fixed, currently owned product editor is a native return destination.
     * @param array<mixed> $actor
     * @return array{id:int,name:string,path:string}|null
     */
    private function nativeProduct(Request $request, array $actor, int $service, bool $body = false): ?array
    {
        $value = $body ? $request->bodyInput('native_product') : $request->input('native_product');
        if ($value === null) { return null; }
        if ($body ? $this->pickerToken($request) !== null : $request->input('pick') === '1') {
            throw new DomainException('Choose one destination for this image.');
        }
        $id = $this->number($value);
        $context = $this->app->storeProducts()->workspace((int) $actor['customer_id'], $service, $id);
        return ['id' => $id, 'name' => (string) $context['product']['name'],
            'path' => '/services/' . $service . '/store/products/' . $id];
    }

    private function pickerToken(Request $request): ?string
    {
        $value = $request->bodyInput('picker_token');
        return is_string($value) && preg_match('/\A[a-f0-9]{32}\z/D', $value) === 1 ? $value : null;
    }

    private function unavailable(int $status): Response
    {
        try {
            return $this->app->render('customer/media-unavailable', ['temporarilyUnavailable' => $status === 503], $status)
                ->withHeaders(self::PRIVATE_HEADERS);
        } catch (Throwable) {
            // Rendering the usual shell can also need the unavailable auth database.
            return new Response('<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
                . '<title>Media unavailable</title><style>:root{color-scheme:light dark}body{font:1.1rem/1.6 system-ui;max-width:42rem;margin:2rem auto;padding:1rem}a{display:inline-block;padding:.75rem;min-height:44px;box-sizing:border-box}a:focus-visible{outline:3px solid currentColor;outline-offset:3px}</style>'
                . '<main><h1>Media unavailable</h1><p>We could not load Media right now. Before uploading again, check the latest images from your website. Keep any draft edits open in their original tab.</p>'
                . '<a href="/dashboard">Back to my websites</a></main></html>', 503,
                self::PRIVATE_HEADERS + ['Content-Type' => 'text/html; charset=utf-8']);
        }
    }
}
