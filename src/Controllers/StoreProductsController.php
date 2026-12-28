<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\CustomerSupportGrants;
use App\Services\StoreProductConflict;
use App\Services\StoreProducts;
use App\Services\StoreWritePermissionChanged;
use App\Services\StoreSettingsConflict;
use App\Services\StoreSettingsSnapshot;
use App\Services\WebsiteMedia;
use App\Support\CsrfToken;
use App\Support\FlashMessages;
use App\View\StoreWorksheetRecoveryView;
use DomainException;
use Throwable;
use App\View\DefaultLayout;
use App\View\StoreProductSheetView;

final class StoreProductsController
{
    private const FIELDS = ['name', 'sku', 'description', 'price', 'available', 'image_asset_id', 'image_alt_text'];
    private const VARIANT_FIELDS = ['name', 'sku', 'stock_quantity', 'available'];

    public function __construct(private readonly Application $app)
    {
    }

    public function index(Request $request): Response { return $this->handle($request, 'list'); }
    /** @psalm-api Routed from the Store products panel for an in-page, write-free preview. */
    public function draftSheet(Request $request): Response
    {
        $headers = ['Cache-Control'=>'private, no-store, max-age=0', 'Referrer-Policy'=>'no-referrer', 'X-Content-Type-Options'=>'nosniff'];
        try {
            $user = $this->app->auth()->refreshUser();
            if ($user === null) { return $this->app->redirect('/login')->withHeaders($headers); }
            $roles = (array) ($user['roles'] ?? []);
            if (!in_array('customer', $roles, true) || in_array('admin', $roles, true) || in_array('support', $roles, true)
                || $this->app->auth()->inCustomerSupport() || isset($_SESSION['admin_customer_preview'])) {
                throw new DomainException('Product sheet preview is unavailable for this session.');
            }
            $customer = $this->number($user['customer_id'] ?? null, 1);
            $service = $this->number($request->route('id'), 1);
            $previewing = $request->method() === 'POST';
            /** @var mixed $raw */
            $raw = $previewing ? ($request->bodyInput('sheet') ?? '') : null;
            if ($previewing) {
                $token = $request->bodyInput('_csrf');
                if (!is_string($token) || !\App\Support\CsrfToken::verify($token)) {
                    return $this->app->render('customer/store-products-unavailable',
                        ['notice'=>'Your session needs refreshing. No product drafts were saved.'], 419)->withHeaders($headers);
                }
            }
            $result = $this->app->storeProducts()->draftSheetPreview($customer, $service, $raw);
            $hasIssues = $result['notice'] !== '' || array_filter($result['rows'], static fn (array $row): bool => $row['issue'] !== null) !== [];
            $retain = is_string($raw) && strlen($raw) <= \App\Services\StoreProductDraftSheet::MAX_BYTES && mb_check_encoding($raw, 'UTF-8');
            $siteName = $result['site']['name'] ?? null;
            if (!is_string($siteName)) throw new DomainException('Product sheet preview is unavailable.');
            $body = StoreProductSheetView::body($siteName, '/services/' . $service . '/store/products',
                $retain ? $raw : '', $previewing, $hasIssues, $result['notice'], $result['rows']);
            return new Response(DefaultLayout::renderContent($this->app, $body), $hasIssues ? 422 : 200,
                ['Content-Type'=>'text/html; charset=utf-8'] + $headers);
        } catch (DomainException) {
            return $this->app->render('customer/store-products-unavailable', [], 404)->withHeaders($headers);
        } catch (Throwable) {
            return $this->app->render('customer/store-products-unavailable', [], 503)->withHeaders($headers);
        }
    }

    public function catalogWorksheet(Request $request): Response
    {
        $headers = ['Cache-Control'=>'private, no-store, max-age=0', 'Referrer-Policy'=>'no-referrer', 'X-Content-Type-Options'=>'nosniff'];
        try {
            $identity = $this->identity();
            if ($identity instanceof Response) return $identity->withHeaders($headers);
            [$customerId] = $identity;
            $serviceId = $this->number($request->route('id'), 1);
            $search = $request->input('q', '');
            $availability = $request->input('availability', '');
            $optionStock = $request->input('option_stock', '');
            if (!is_string($search) || !is_string($availability) || !is_string($optionStock)) {
                throw new \App\Services\StoreProductValidation('Choose valid catalog filters.');
            }
            $data = $this->app->storeProducts()->catalogWorksheet($customerId, $serviceId, $search, $availability, $optionStock);
            return new Response(self::renderCatalogWorksheet($data), 200, [
                'Content-Type'=>'text/csv; charset=utf-8',
                'Content-Disposition'=>'attachment; filename="sitecritter-product-drafts-' . $serviceId . '.csv"',
            ] + $headers);
        } catch (\App\Services\StoreProductValidation) {
            return $this->app->render('customer/store-products-unavailable', [], 422)->withHeaders($headers);
        } catch (DomainException) {
            return $this->app->render('customer/store-products-unavailable', [], 404)->withHeaders($headers);
        } catch (Throwable) {
            return $this->app->render('customer/store-products-unavailable', [], 503)->withHeaders($headers);
        }
    }
    /** @param array<mixed> $context */
    private static function renderCatalogWorksheet(array $context): string
    {
        if (!is_array($context['website'] ?? null) || !is_string($context['website']['name'] ?? null)
            || !is_string($context['recordedAt'] ?? null) || !is_array($context['products'] ?? null)) {
            throw new \RuntimeException('Catalog export unavailable.');
        }
        $recordedAt = $context['recordedAt'];
        $website = $context['website']['name'];
        $stream = fopen('php://temp', 'w+');
        if ($stream === false) throw new \RuntimeException('Catalog export unavailable.');
        try {
            if (fwrite($stream, "\xEF\xBB\xBF") === false) throw new \RuntimeException('Catalog export unavailable.');
            $write = static function (array $cells) use ($stream): void {
                if (fputcsv($stream, array_map(self::catalogCell(...), $cells), ',', '"', '', "\r\n") === false) {
                    throw new \RuntimeException('Catalog export unavailable.');
                }
            };
            $write(['Recorded at UTC', 'Website', 'Product ID', 'Revision', 'Product name', 'SKU', 'Saved price USD', 'Saved availability']);
            $rows = array_map(static fn (mixed $row): array => self::catalogCells($row, $recordedAt, $website), $context['products']);
            foreach ($rows as $row) {
                $write($row);
            }
            rewind($stream);
            $csv = stream_get_contents($stream);
            if ($csv === false) throw new \RuntimeException('Catalog export unavailable.');
            return $csv;
        } finally {
            fclose($stream);
        }
    }

    /** @return list<string> */
    private static function catalogCells(mixed $product, string $recordedAt, string $website): array
    {
        if (!is_array($product) || !is_scalar($product['available'] ?? null)
            || !is_scalar($product['id'] ?? null) || !is_scalar($product['revision'] ?? null)
            || !is_string($product['name'] ?? null) || !is_string($product['sku'] ?? null)
            || !is_string($product['price_usd'] ?? null)) {
            throw new \RuntimeException('Catalog export unavailable.');
        }
        $available = (int) $product['available'];
        if (!in_array($available, [0, 1], true)) throw new \RuntimeException('Catalog export unavailable.');
        return [$recordedAt, $website, (string) $product['id'], (string) $product['revision'],
            $product['name'], $product['sku'], $product['price_usd'], $available === 1 ? 'Available' : 'Unavailable'];
    }

    private static function catalogCell(mixed $value): string
    {
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) throw new \RuntimeException('Catalog export unavailable.');
        return preg_match('/\A(?:[\p{Z}\p{Cc}\p{Cf}]*[=+\-@]|[\t\r\n])/u', $value) === 1
            ? "'" . $value : $value;
    }

    public function create(Request $request): Response { return $this->handle($request, 'create'); }
    public function store(Request $request): Response { return $this->handle($request, 'store'); }
    public function edit(Request $request): Response { return $this->handle($request, 'edit'); }
    public function update(Request $request): Response { return $this->handle($request, 'update'); }
    public function preview(Request $request): Response { return $this->handle($request, 'preview'); }
    public function variants(Request $request): Response { return $this->handleVariant($request, 'list'); }
    public function createVariant(Request $request): Response { return $this->handleVariant($request, 'create'); }
    public function storeVariant(Request $request): Response { return $this->handleVariant($request, 'store'); }
    public function editVariant(Request $request): Response { return $this->handleVariant($request, 'edit'); }
    public function updateVariant(Request $request): Response { return $this->handleVariant($request, 'update'); }
    public function settings(Request $request): Response { return $this->handleSettings($request, false); }
    public function saveSettings(Request $request): Response { return $this->handleSettings($request, true); }

    private function handle(Request $request, string $action): Response
    {
        /** @var mixed $accept */
        $accept = $request->header('Accept');
        if ($action === 'update' && is_string($accept) && str_contains(strtolower($accept), 'application/json')) {
            return $this->saveInlineProduct($request);
        }
        try {
            $identity = $this->identity();
            if ($identity instanceof Response) {
                return $identity;
            }
            [$customerId, $actorId] = $identity;
            $serviceId = $this->number($request->route('id'), 1);
            $productId = in_array($action, ['edit', 'update', 'preview'], true)
                ? $this->number($request->route('productId'), 1) : null;
            $before = in_array($action, ['list', 'preview'], true) && $request->input('before') !== null
                ? $this->number($request->input('before'), 1) : null;
            $productListQuery = in_array($action, ['list', 'edit', 'update'], true);
            /** @var mixed $rawSearch */
            $rawSearch = $productListQuery ? $request->input('q') : null;
            $invalidSearch = $rawSearch !== null && (!is_string($rawSearch) || !mb_check_encoding($rawSearch, 'UTF-8')
                || mb_strlen($rawSearch, 'UTF-8') > 80 || preg_match('/[\x00-\x1F\x7F]/', $rawSearch) === 1);
            $search = !$invalidSearch && is_string($rawSearch) ? trim($rawSearch) : '';
            /** @var mixed $rawAvailability */
            $rawAvailability = $productListQuery ? $request->input('availability') : null;
            $invalidAvailability = $rawAvailability !== null && !in_array($rawAvailability, ['', 'available', 'unavailable'], true);
            $availability = !$invalidAvailability && is_string($rawAvailability) ? $rawAvailability : '';
            /** @var mixed $rawOptionStock */
            $rawOptionStock = $productListQuery ? $request->input('option_stock') : null;
            $invalidOptionStock = $rawOptionStock !== null && !StoreProducts::allowsProductStockFilter($rawOptionStock);
            $optionStock = !$invalidOptionStock && is_string($rawOptionStock) ? $rawOptionStock : '';
            // An invalid list filter must not fall back to a wider set of saved items.
            // Still read the owned site so the correction screen preserves normal scope.
            $list = $action === 'list' && !$invalidSearch && !$invalidAvailability && !$invalidOptionStock;
            if ($action === 'list' && !$list) { $before = null; }
            $products = $this->app->storeProducts();
            $context = $action === 'preview'
                ? $products->previewWorkspace($customerId, $serviceId, $productId ?? throw new DomainException('Product unavailable.'), $before)
                : $products->workspace($customerId, $serviceId, $productId, $before, $list,
                    $action === 'list' ? $search : '', $action === 'list' ? $availability : '', $action === 'list' ? $optionStock : '');
            /** @var mixed $website */
            $website = $context['website'] ?? null;
            /** @var mixed $product */
            $product = $context['product'] ?? null;
            if (!is_array($website) || ($product !== null && !is_array($product))) {
                throw new DomainException('Product workspace unavailable.');
            }
            $websiteId = $this->number($website['id'] ?? null, 1);
            if ($productId === null ? $product !== null : ($product === null || $this->number($product['id'] ?? null, 1) !== $productId)) {
                throw new DomainException('Product draft unavailable.');
            }
            /** @var mixed $storedPhoto */
            $storedPhoto = $product['image_asset_id'] ?? null;
            /** @var mixed $storedAlt */
            $storedAlt = $product['image_alt_text'] ?? '';
            /** @var mixed $storedPrice */
            $storedPrice = $product['price_usd'] ?? '';
            if (($storedPhoto !== null && !is_int($storedPhoto) && !is_string($storedPhoto)) || !is_string($storedAlt)
                || (!is_string($storedPrice) && !is_int($storedPrice) && !is_float($storedPrice))) {
                throw new DomainException('Product draft unavailable.');
            }
            $savedRevision = $product === null ? 0 : $this->number($product['revision'] ?? null, 0);
        } catch (DomainException) {
            return $this->app->render('customer/store-products-unavailable', [], 404);
        } catch (Throwable) {
            return $this->app->render('customer/store-products-unavailable', [], 503);
        }

        $productsPath = '/services/' . $serviceId . '/store/products';
        $context['workspaceSection'] = 'products';
        $context['workspaceProductsIndex'] = $action === 'list';
        $context['productsPath'] = $productsPath;
        $context['storeSettingsPath'] = '/services/' . $serviceId . '/store/settings';
        if ($action === 'list' || $action === 'preview') {
            if ($action === 'preview') {
                $context['productPhoto'] = $this->photo($customerId, $serviceId, $actorId, $storedPhoto);
            }
            $context['productSearch'] = $search;
            $context['productSearchInvalid'] = $invalidSearch;
            $context['productAvailability'] = $availability;
            $context['productAvailabilityInvalid'] = $invalidAvailability;
            $context['productOptionStock'] = $optionStock;
            $context['productOptionStockInvalid'] = $invalidOptionStock;
            return $this->app->render('customer/store-product-' . $action, $context, $invalidSearch || $invalidAvailability || $invalidOptionStock ? 422 : 200);
        }
        // The editor's list context never selects a site, draft, or return URL.
        $listQuery = [];
        if (in_array($action, ['edit', 'update'], true) && !$invalidSearch && !$invalidAvailability && !$invalidOptionStock) {
            if ($search !== '') { $listQuery['q'] = $search; }
            if ($availability !== '') { $listQuery['availability'] = $availability; }
            if ($optionStock !== '') { $listQuery['option_stock'] = $optionStock; }
            /** @var mixed $rawListBefore */
            $rawListBefore = $request->input('before');
            if ($rawListBefore !== null) {
                try { $listQuery['before'] = $this->number($rawListBefore, 1); }
                catch (DomainException) { $listQuery = []; }
            }
        }
        $listSuffix = $listQuery === [] ? '' : '?' . http_build_query($listQuery);
        $context['productListSuffix'] = $listSuffix;
        $context['productListLabel'] = isset($listQuery['q']) || isset($listQuery['availability']) || isset($listQuery['option_stock'])
            ? 'Back to filtered products' : (isset($listQuery['before']) ? 'Back to older products' : 'Back to products');

        $values = $product ?? ['name' => '', 'sku' => '', 'description' => '', 'available' => 0];
        $values['image_asset_id'] = (string) ($storedPhoto ?? '');
        $values['image_alt_text'] = $storedAlt;
        $values['price'] = $storedPrice;
        $revision = $savedRevision;
        $notice = '';
        $status = 200;
        $recovery = false;
        $photoSelectionPending = false;

        if (in_array($action, ['create', 'edit'], true) && $request->input('photo') !== null) {
            $selected = $this->photo($customerId, $serviceId, $actorId, $request->input('photo'));
            if ($selected === null || !$selected['available']) {
                $notice = 'That photo is unavailable for this website. Choose another image in Media.';
                $status = 422;
            } else {
                $values['image_asset_id'] = (string) $selected['id'];
                $description = $selected['alt_text'];
                if (trim($values['image_alt_text']) === '' && strlen($description) <= 255
                    && !preg_match('/[\x00-\x1F\x7F]/', $description)) { $values['image_alt_text'] = $description; }
                $photoSelectionPending = true;
            }
        }

        if ($action === 'store' || $action === 'update') {
            $raw = $request->only(self::FIELDS);
            $values = array_map(static fn (mixed $value): string => is_string($value) ? $value : '', $raw);
            if (($raw['image_asset_id'] ?? null) === null) {
                $values['image_asset_id'] = (string) ($storedPhoto ?? '');
                $values['image_alt_text'] = $storedAlt;
            }
            $expected = null;
            try {
                $expected = $this->number($request->input('revision'), 0);
                $revision = $expected;
                $this->verifyForm($request);
                $saved = $products->saveDraft($customerId, $serviceId, $productId, $revision, $raw, $actorId);
                FlashMessages::add('success', 'Product draft saved.');
                return $this->app->redirect($productsPath . '/' . $saved . $listSuffix);
            } catch (StoreWritePermissionChanged) {
                return $this->permissionChanged();
            } catch (StoreProductConflict) {
                $notice = $productId === null
                    ? 'The draft version could not be verified. Check your products before copying your edits.'
                    : 'This product changed in another tab. Compare the saved draft with your edits below.';
                $status = 409;
                $recovery = true;
            } catch (DomainException $error) {
                $recovery = $expected === null;
                $notice = $recovery ? 'The draft version could not be verified. Review your saved products first.' : $error->getMessage();
                $status = 422;
            } catch (Throwable) {
                $notice = 'We could not confirm the save. Check your saved products before copying your edits.';
                $status = 503;
                $recovery = true;
            }
        }

        return $this->app->render('customer/store-product-editor', $context + [
            'productDraftIdentity' => $actorId . ':' . $customerId . ':' . $serviceId . ':' . $websiteId . ':' . ($productId ?? 0),
            'values' => $values, 'revision' => $revision, 'notice' => $notice, 'recovery' => $recovery,
            'productPhoto' => $this->photo($customerId, $serviceId, $actorId, $values['image_asset_id']),
            'photoSelectionPending' => $photoSelectionPending,
            'canChooseProductPhoto' => in_array('customer', (array) ($this->app->auth()->user()['roles'] ?? []), true)
                && !$this->app->auth()->inCustomerSupport(),
        ], $status);
    }

    private function saveInlineProduct(Request $request): Response
    {
        $nonce = $request->bodyInput('draft_request_id');
        $nonce = is_string($nonce) && preg_match('/^[a-f0-9]{32}$/D', $nonce) ? $nonce : '';
        $reply = static fn (array $body, int $status = 200): Response => new Response(
            json_encode($body + ['request_id' => $nonce], JSON_THROW_ON_ERROR), $status,
            ['Content-Type' => 'application/json; charset=utf-8', 'Cache-Control' => 'private, no-store', 'Vary' => 'Accept']);
        try {
            $user = $this->app->auth()->refreshUser();
            if ($user === null) return $reply(['ok' => false, 'message' => 'Sign in before saving this product.'], 401);
            $roles = (array) ($user['roles'] ?? []);
            if (!in_array('customer', $roles, true) || in_array('admin', $roles, true)) {
                return $reply(['ok' => false, 'message' => 'Use this website’s customer account.'], 403);
            }
            $actor = $this->number($user['id'] ?? null, 1); $customer = $this->number($user['customer_id'] ?? null, 1);
            $service = $this->number($request->route('id'), 1); $product = $this->number($request->route('productId'), 1);
            $context = $this->app->storeProducts()->workspace($customer, $service, $product);
            $website = (int) $context['website']['id']; $identity = $actor . ':' . $customer . ':' . $service . ':' . $website . ':' . $product;
            if ($request->bodyInput('draft_identity') !== $identity) {
                return $reply(['ok' => false, 'message' => 'This form belongs to a different account or website. Open a fresh saved copy.'], 403);
            }
        } catch (DomainException) {
            return $reply(['ok' => false, 'message' => 'This product is unavailable. Keep your edits and reopen the website.'], 404);
        } catch (Throwable) {
            return $reply(['ok' => false, 'message' => 'The saved product could not be opened. Keep your edits and compare a fresh copy.'], 503);
        }
        $csrf = $request->bodyInput('_csrf');
        if (!is_string($csrf) || !CsrfToken::verify($csrf)) return $reply(['ok' => false, 'message' => 'Your session needs refreshing. Keep your edits and compare a fresh copy.'], 419);
        $version = $request->bodyInput('revision');
        if ($nonce === '' || !is_string($version) || !preg_match('/^[1-9][0-9]*$/D', $version)) {
            return $reply(['ok' => false, 'message' => 'The draft version could not be verified. Open a fresh saved copy.'], 409);
        }
        try {
            $expected = $this->number($version, 1); $raw = [];
            foreach (self::FIELDS as $field) $raw[$field] = $request->bodyInput($field);
            $authorize = function () use ($actor, $customer): void {
                $fresh = $this->app->auth()->refreshUser(); $roles = (array) ($fresh['roles'] ?? []);
                if ((int) ($fresh['id'] ?? 0) !== $actor || (int) ($fresh['customer_id'] ?? 0) !== $customer
                    || !in_array('customer', $roles, true) || in_array('admin', $roles, true)) {
                    throw new StoreWritePermissionChanged('Product access changed.');
                }
            };
            $receipt = $this->app->storeProducts()->saveDraftWithReceipt($customer, $service, $product, $expected, $raw, $actor, $website, $authorize);
            return $reply(['ok' => true, 'identity' => $identity, 'receipt' => $receipt]);
        } catch (StoreWritePermissionChanged) {
            return $reply(['ok' => false, 'message' => 'Product access changed. Keep your edits and compare a fresh copy.'], 403);
        } catch (StoreProductConflict) {
            return $reply(['ok' => false, 'message' => 'This product changed in another save. Compare a fresh saved copy before saving again.'], 409);
        } catch (\App\Services\StoreProductValidation $error) {
            return $reply(['ok' => false, 'errors' => ['draft' => $error->draftNotice()]], 422);
        } catch (DomainException) {
            return $reply(['ok' => false, 'message' => 'This draft could not be verified. Keep your edits and compare a fresh copy.'], 403);
        } catch (Throwable) {
            return $reply(['ok' => false, 'message' => 'Saving could not be confirmed. Keep your edits and compare a fresh saved copy.'], 503);
        }
    }

    /** No unverified library metadata is projected into the product editor.
     * @return array{id:int,original_name:string,public_path:string,alt_text:string,available:bool}|null
     */
    private function photo(int $customer, int $service, int $actor, mixed $id): ?array
    {
        if ($id === null || $id === '') { return null; }
        try { return (new WebsiteMedia($this->app))->reference($customer, $service, $actor, $this->number($id, 1)); }
        catch (Throwable) { return null; }
    }

    /** @psalm-api Private Store stock history route registered in the router. */
    public function stockHistory(Request $request): Response
    {
        $headers = ['Cache-Control'=>'private, no-store, max-age=0', 'Referrer-Policy'=>'no-referrer', 'X-Content-Type-Options'=>'nosniff'];
        $variantPath = null;
        try {
            $user = $this->app->auth()->refreshUser();
            if ($user === null) return $this->app->redirect('/login')->withHeaders($headers);
            $roles = (array) ($user['roles'] ?? []);
            if (in_array('admin', $roles, true)) return $this->app->redirect('/admin')->withHeaders($headers);
            if (!in_array('customer', $roles, true)) return $this->app->render('customer/store-products-unavailable', [], 403)->withHeaders($headers);
            $customer = $this->number($user['customer_id'] ?? null, 1);
            $actor = $this->number($user['id'] ?? null, 1);
            $service = $this->number($request->route('id'), 1);
            $product = $this->number($request->route('productId'), 1);
            $variant = $this->number($request->route('variantId'), 1);
            $variantPath = '/services/' . $service . '/store/products/' . $product . '/variants/' . $variant;
            $before = $request->input('before') === null ? null : $this->number($request->input('before'), 1);
            $download = $request->input('download') === '1';
            /** @var mixed $pageKey */
            $pageKey = $request->input('page');
            $through = $download && $request->input('through') !== null ? $this->number($request->input('through'), 1) : null;
            if ($download && (($pageKey === null) !== ($through === null)
                || ($pageKey !== null && (!is_string($pageKey) || preg_match('/\A[0-9a-f]{64}\z/D', $pageKey) !== 1)))) {
                throw new DomainException('Invalid stock records selection.');
            }
            $context = $this->app->storeProducts()->stockHistoryWorkspace($customer, $service, $product, $variant, $actor, $before, $through);
            // Return hints select only native list context, never a destination or source identity.
            $return = [];
            try {
                if ($request->input('list_before') !== null) $return['before'] = $this->number($request->input('list_before'), 1);
            } catch (DomainException) { /* Ignore a malformed optional list hint. */ }
            /** @var mixed $stock */
            $stock = $request->input('stock');
            if (is_string($stock) && in_array($stock, ['out','low','unavailable'], true)) $return['stock'] = $stock;
            /** @var mixed $search */
            $search = $request->input('q');
            if (is_string($search) && mb_check_encoding($search, 'UTF-8') && mb_strlen($search, 'UTF-8') <= 80
                && preg_match('/[\x00-\x1F\x7F]/', $search) !== 1 && trim($search) !== '') $return['q'] = trim($search);
            $historyQuery = $return;
            if (isset($historyQuery['before'])) { $historyQuery['list_before'] = $historyQuery['before']; unset($historyQuery['before']); }
            if ($download) {
                if ($through !== null && is_string($pageKey)) {
                    $currentKey = self::stockHistoryPageKey($context['history'] ?? null, $service, $product, $variant, $before, $through);
                    if ($currentKey === null || !hash_equals($currentKey, $pageKey)) {
                        $refreshQuery = ($before === null ? [] : ['before'=>$before]) + $historyQuery;
                        $refresh = $variantPath . '/stock-history' . ($refreshQuery === [] ? '' : '?' . http_build_query($refreshQuery, '', '&', PHP_QUERY_RFC3986));
                        return $this->app->render('customer/store-stock-history-unavailable',
                            ['variantPath'=>$variantPath, 'stockHistoryRefresh'=>$refresh], 409)->withHeaders($headers);
                    }
                }
                return new Response(self::stockHistoryText($context), 200, $headers + [
                    'Content-Type'=>'text/plain; charset=UTF-8',
                    'Content-Disposition'=>'attachment; filename="store-stock-history-' . $variant . '.txt"',
                ]);
            }
            $context['variantListSuffix'] = $return === [] ? '' : '?' . http_build_query($return, '', '&', PHP_QUERY_RFC3986);
            $context['historyQuery'] = $historyQuery;
            $through = CustomerSupportGrants::id($context['historyThrough'] ?? null);
            $pageKey = $through === null ? null
                : self::stockHistoryPageKey($context['history'] ?? null, $service, $product, $variant, $before, $through);
            $context['stockHistoryDownload'] = $pageKey === null ? null
                : ['download'=>'1'] + ($before === null ? [] : ['before'=>$before]) + ['through'=>$through, 'page'=>$pageKey] + $historyQuery;
            $context['variantsPath'] = '/services/' . $service . '/store/products/' . $product . '/variants';
            $context['variantPath'] = $context['variantsPath'] . '/' . $variant;
            $context['historyPath'] = $context['variantPath'] . '/stock-history';
            $context['workspaceSection'] = 'products';
            return $this->app->render('customer/store-stock-history', $context)->withHeaders($headers);
        } catch (\App\Services\StoreWritePermissionChanged) {
            return $this->app->render('customer/store-products-unavailable', [], 403)->withHeaders($headers);
        } catch (DomainException) {
            return $this->app->render('customer/store-products-unavailable', [], 404)->withHeaders($headers);
        } catch (Throwable) {
            return $this->app->render('customer/store-stock-history-unavailable', ['variantPath'=>$variantPath], 503)->withHeaders($headers);
        }
    }

    private static function stockHistoryPageKey(mixed $history, int $service, int $product, int $variant, ?int $before, int $through): ?string
    {
        if (!is_array($history) || $history === []) { return null; }
        $records = [];
        foreach ($history as $entry) {
            if (!is_array($entry) || !is_int($entry['id'] ?? null)) { return null; }
            // Match the downloadable record data, not editor names or current live quantity.
            $records[] = [$entry['id'], self::stockHistoryRecordText($entry)];
        }
        return hash('sha256', json_encode([$service, $product, $variant, $before, $through, $records], JSON_THROW_ON_ERROR));
    }

    /** @param array<mixed> $context */
    private static function stockHistoryText(array $context): string
    {
        if (!is_array($context['product'] ?? null) || !is_array($context['variant'] ?? null)
            || !is_array($context['history'] ?? null)) {
            throw new \UnexpectedValueException('Stock history is unavailable.');
        }
        $variant = $context['variant'];
        $quantity = self::stockHistoryLine($variant['stock_quantity'] ?? null);
        $lines = [
            'Saved stock history',
            'Product: ' . self::stockHistoryLine($context['product']['name'] ?? null),
            'Variant: ' . self::stockHistoryLine($variant['name'] ?? null),
            'SKU: ' . self::stockHistoryLine($variant['sku'] ?? null),
            'Stock on hand when downloaded: ' . $quantity,
            '',
            'Saved records for the requested history page. Older records may not exist.',
            'This report does not change or reserve stock. Editor identities are not included.',
            '',
            $context['history'] === []
                ? 'No stock records on this page.'
                : implode("\n\n", array_map(self::stockHistoryRecordText(...), $context['history'])),
        ];
        return implode("\n", $lines) . "\n";
    }

    private static function stockHistoryRecordText(mixed $entry): string
    {
        if (!is_array($entry)) {
            return 'Quantity details could not be verified.';
        }
        $lines = [
            self::stockHistoryLine($entry['title'] ?? null),
            'Recorded (server time): ' . self::stockHistoryLine($entry['recordedAt'] ?? null),
        ];
        if (($entry['hasDetails'] ?? null) !== true) {
            $lines[] = 'Quantity details could not be verified.';
        } else {
            $lines[] = 'Previous stock on hand: ' . self::stockHistoryLine($entry['previous'] ?? null, 'Not recorded yet');
            $lines[] = 'Saved stock on hand: ' . self::stockHistoryLine($entry['current'] ?? null);
            if (isset($entry['change'])) $lines[] = 'Quantity change: ' . self::stockHistoryLine($entry['change']);
            $lines[] = 'Saved variant version: ' . self::stockHistoryLine($entry['revision'] ?? null);
        }
        return implode("\n", $lines);
    }

    private static function stockHistoryLine(mixed $value, string $fallback = 'Not available'): string
    {
        if (!is_string($value) && !is_int($value)) return $fallback;
        $line = preg_replace('/[\p{Cc}\p{Cf}\p{Zl}\p{Zp}]+/u', ' ', (string) $value);
        return $line === null || trim($line) === '' ? $fallback : trim($line);
    }

    public function stockCountWorksheet(Request $request): Response
    {
        $headers = ['Cache-Control'=>'private, no-store, max-age=0', 'Referrer-Policy'=>'no-referrer', 'X-Content-Type-Options'=>'nosniff'];
        $variants = null;
        $filters = [];
        try {
            $user = $this->app->auth()->refreshUser();
            if ($user === null) return $this->app->redirect('/login')->withHeaders($headers);
            $roles = (array) ($user['roles'] ?? []);
            if (in_array('admin', $roles, true)) return $this->app->redirect('/admin')->withHeaders($headers);
            if (!in_array('customer', $roles, true)) {
                return $this->app->render('customer/store-products-unavailable', [], 403)->withHeaders($headers);
            }
            $customer = $this->number($user['customer_id'] ?? null, 1);
            $actor = $this->number($user['id'] ?? null, 1);
            $service = $this->number($request->route('id'), 1);
            $product = $this->number($request->route('productId'), 1);
            // Verify owner/site/product before rendering any filter-specific recovery.
            $this->app->storeProducts()->workspace($customer, $service, $product);
            $variants = ['service' => $service, 'product' => $product];
            $stock = $request->input('stock', '');
            $search = $request->input('q', '');
            if (!is_string($stock) || !is_string($search)) {
                throw new \App\Services\StoreProductValidation('Choose a stock status and a single name or SKU search.');
            }
            if (in_array($stock, ['', 'out', 'low', 'unavailable'], true) && mb_check_encoding($search, 'UTF-8')
                && mb_strlen($search, 'UTF-8') <= 80 && preg_match('/[\x00-\x1F\x7F]/', $search) !== 1) {
                if ($stock !== '') $filters['stock'] = $stock;
                if (trim($search) !== '') $filters['q'] = trim($search);
            }
            $data = $this->app->storeProducts()->stockCountWorksheet($customer, $service, $product, $actor, $stock, $search);
            return new Response(\App\Services\StoreStockWorksheet::render($data), 200, [
                'Content-Type'=>'text/csv; charset=utf-8',
                'Content-Disposition'=>'attachment; filename="sitecritter-stock-count-' . $product . '.csv"',
            ] + $headers);
        } catch (\App\Services\StoreWritePermissionChanged) {
            return $this->app->render('customer/store-products-unavailable', [], 403)->withHeaders($headers);
        } catch (\App\Services\StoreProductValidation $error) {
            return new Response(
                StoreWorksheetRecoveryView::render($this->app, $error->getMessage(), $variants, $filters),
                422,
                ['Content-Type' => 'text/html; charset=utf-8'] + $headers,
            );
        } catch (DomainException) {
            return $this->app->render('customer/store-products-unavailable', [], 404)->withHeaders($headers);
        } catch (Throwable) {
            return new Response(
                StoreWorksheetRecoveryView::render($this->app,
                    'We could not prepare the worksheet. Return to your saved variants and try a new download.',
                    $variants, $filters),
                503,
                ['Content-Type' => 'text/html; charset=utf-8'] + $headers,
            );
        }
    }

    private function handleVariant(Request $request, string $action): Response
    {
        try {
            $identity = $this->identity();
            if ($identity instanceof Response) {
                return $identity;
            }
            [$customerId, $actorId] = $identity;
            $serviceId = $this->number($request->route('id'), 1);
            $productId = $this->number($request->route('productId'), 1);
            $variantId = in_array($action, ['edit', 'update'], true) ? $this->number($request->route('variantId'), 1) : null;
            $before = $action === 'list' && $request->input('before') !== null
                ? $this->number($request->input('before'), 1) : null;
            $rawStock = $request->input('stock');
            $invalidStock = $action === 'list' && $rawStock !== null && !in_array($rawStock, ['', 'out', 'low', 'unavailable'], true);
            $stockFilter = $action === 'list' && !$invalidStock && is_string($rawStock) ? $rawStock : '';
            $rawVariantSearch = $request->input('q');
            $invalidVariantSearch = $action === 'list' && $rawVariantSearch !== null
                && (!is_string($rawVariantSearch) || !mb_check_encoding($rawVariantSearch, 'UTF-8')
                    || mb_strlen($rawVariantSearch, 'UTF-8') > 80 || preg_match('/[\x00-\x1F\x7F]/', $rawVariantSearch) === 1);
            $variantSearch = $action === 'list' && !$invalidVariantSearch && is_string($rawVariantSearch) ? trim($rawVariantSearch) : '';
            $list = $action === 'list' && !$invalidStock && !$invalidVariantSearch;
            if ($action === 'list' && !$list) { $before = null; }
            $products = $this->app->storeProducts();
            $context = $products->variantWorkspace($customerId, $serviceId, $productId, $variantId, $before, $list, false, $stockFilter, $variantSearch);
            $context['stockFilter'] = $stockFilter;
            $context['stockFilterInvalid'] = $invalidStock;
            $context['variantSearch'] = $variantSearch;
            $context['variantSearchInvalid'] = $invalidVariantSearch;
        } catch (DomainException) {
            return $this->app->render('customer/store-products-unavailable', [], 404);
        } catch (Throwable) {
            return $this->app->render('customer/store-products-unavailable', [], 503);
        }

        $productPath = '/services/' . $serviceId . '/store/products/' . $productId;
        $variantsPath = $productPath . '/variants';
        $context['productPath'] = $productPath;
        $context['variantsPath'] = $variantsPath;
        $context['workspaceSection'] = 'products';
        $context['storeSettingsPath'] = '/services/' . $serviceId . '/store/settings';
        if ($action === 'list') {
            return $this->app->render('customer/store-variant-list', $context, $invalidStock || $invalidVariantSearch ? 422 : 200);
        }

        // List context only affects links; the route still selects the exact site, product and draft.
        $listSuffix = '';
        $rawListBefore = $request->input('before');
        if ($rawListBefore !== null) {
            try {
                $listSuffix = '?before=' . $this->number($rawListBefore, 1);
            } catch (DomainException) {
                // A malformed return hint never blocks opening a variant draft form.
            }
        }

        $rawReturnStock = $request->input('stock');
        if (is_string($rawReturnStock) && in_array($rawReturnStock, ['out', 'low', 'unavailable'], true)) {
            $listSuffix .= ($listSuffix === '' ? '?' : '&') . 'stock=' . $rawReturnStock;
        }
        if (is_string($rawVariantSearch) && mb_check_encoding($rawVariantSearch, 'UTF-8')
            && mb_strlen($rawVariantSearch, 'UTF-8') <= 80 && preg_match('/[\x00-\x1F\x7F]/', $rawVariantSearch) !== 1
            && trim($rawVariantSearch) !== '') {
            $listSuffix .= ($listSuffix === '' ? '?' : '&') . http_build_query(['q' => trim($rawVariantSearch)], '', '&', PHP_QUERY_RFC3986);
        }

        $variant = $context['variant'];
        $values = $variant ?? ['name' => '', 'sku' => '', 'stock_quantity' => 0, 'available' => 0];
        $revision = (int) ($variant['revision'] ?? 0);
        $notice = '';
        $status = 200;
        $recovery = false;

        if ($action === 'store' || $action === 'update') {
            $raw = $request->only(self::VARIANT_FIELDS);
            $values = array_map(static fn (mixed $value): string => is_string($value) ? $value : '', $raw);
            $expected = null;
            try {
                $expected = $this->number($request->input('revision'), 0);
                $revision = $expected;
                $this->verifyForm($request);
                $saved = $products->saveVariant($customerId, $serviceId, $productId, $variantId, $revision, $raw, $actorId);
                FlashMessages::add('success', 'Variant draft saved.');
                return $this->app->redirect($variantsPath . '/' . $saved . $listSuffix);
            } catch (StoreWritePermissionChanged) {
                return $this->permissionChanged();
            } catch (StoreProductConflict) {
                $notice = $variantId === null
                    ? 'The draft version could not be verified. Check your saved variants before copying your edits.'
                    : 'This variant changed in another tab. Compare the saved variant with your edits below.';
                $status = 409;
                $recovery = true;
            } catch (DomainException $error) {
                $recovery = $expected === null;
                $notice = $recovery ? 'The draft version could not be verified. Review your saved variants first.' : $error->getMessage();
                $status = 422;
            } catch (Throwable) {
                $notice = 'We could not confirm the save. Check your saved variants before copying your edits.';
                $status = 503;
                $recovery = true;
            }
        }

        return $this->app->render('customer/store-variant-editor', $context + [
            'values' => $values, 'revision' => $revision, 'notice' => $notice, 'recovery' => $recovery,
            'variantListSuffix' => $listSuffix,
            'variantListLabel' => str_contains($listSuffix, 'q=') || str_contains($listSuffix, 'stock=')
                ? 'Back to filtered variants' : ($listSuffix === '' ? 'Back to variants and stock' : 'Back to older variants'),
        ], $status);
    }

    private function handleSettings(Request $request, bool $saving): Response
    {
        /** @var mixed $accept */
        $accept = $request->header('Accept');
        $json = $saving && is_string($accept) && str_contains(strtolower($accept), 'application/json');
        try {
            $user = $this->app->auth()->refreshUser();
            if ($user === null) {
                return $json ? $this->settingsJson(['ok'=>false], 401) : $this->app->redirect('/login');
            }
            $roles = (array) ($user['roles'] ?? []);
            if (in_array('admin', $roles, true)) {
                return $json ? $this->settingsJson(['ok'=>false], 403) : $this->app->redirect('/admin');
            }
            if (!in_array('customer', $roles, true)) { throw new DomainException('Store settings unavailable.'); }
            $customerId = $this->number($user['customer_id'] ?? null, 1);
            $actorId = $this->number($user['id'] ?? null, 1);
            $serviceId = $this->number($request->route('id'), 1);
            $store = $this->app->storeProducts();
            $context = $store->settingsWorkspace($customerId, $serviceId);
            /** @var mixed $website */
            $website = $context['website'] ?? null;
            /** @var mixed $service */
            $service = $context['service'] ?? null;
            /** @var mixed $settings */
            $settings = $context['settings'] ?? null;
            /** @var mixed $canEdit */
            $canEdit = $context['canEdit'] ?? null;
            if (!is_array($website) || !is_string($website['name'] ?? null)
                || !is_array($service) || ($service['id'] ?? null) !== $serviceId
                || !is_bool($canEdit) || !is_array($settings)
                || !is_int($settings['revision'] ?? null) || $settings['revision'] < 0
                || !is_int($settings['low_stock_threshold'] ?? null) || $settings['low_stock_threshold'] < 0
                || $settings['low_stock_threshold'] > StoreProducts::MAX_STOCK_QUANTITY) {
                throw new \RuntimeException('Saved Store settings could not be verified.');
            }
            $websiteId = $this->number($website['id'] ?? null, 1);
            $websiteName = $website['name'];
            $savedThreshold = $settings['low_stock_threshold'];
            $revision = $settings['revision'];
        } catch (DomainException) {
            return $json ? $this->settingsJson(['ok'=>false], 404) : $this->app->render('customer/store-products-unavailable', [], 404);
        } catch (Throwable) {
            return $json ? $this->settingsJson(['ok'=>false], 503) : $this->app->render('customer/store-products-unavailable', [], 503);
        }

        $settingsPath = '/services/' . $serviceId . '/store/settings';
        $threshold = (string) $savedThreshold;
        $identity = StoreSettingsSnapshot::identity($actorId, $customerId, $serviceId, $websiteId);
        $snapshot = StoreSettingsSnapshot::receipt($identity, $revision, $savedThreshold);
        $current = null;
        $notice = '';
        $recovery = false;
        $status = 200;
        if ($saving) {
            if ($request->bodyInput('settings_identity') !== $identity) {
                return $json ? $this->settingsJson(['ok'=>false], 403)
                    : new Response('This form belongs to a different account or website. Reopen its saved settings.', 403);
            }
            /** @var mixed $raw */
            $raw = $request->bodyInput('low_stock_threshold');
            $threshold = is_string($raw) ? $raw : '';
            $expected = null;
            $attempted = false;
            try {
                $rawRevision = $request->bodyInput('revision');
                if ((!is_string($rawRevision) && !is_int($rawRevision)) || !preg_match('/^(0|[1-9][0-9]*)$/D', (string) $rawRevision)) {
                    throw new DomainException('The settings version could not be verified.');
                }
                $expected = $this->number($rawRevision, 0);
                $revision = $expected;
                $token = $request->bodyInput('_csrf');
                if (!is_string($token) || !CsrfToken::verify($token)) {
                    if ($json) { return $this->settingsJson(['ok'=>false], 419); }
                    $recovery = true;
                    throw new DomainException('Your session needs refreshing. Keep this copy open while you compare fresh settings.');
                }
                $value = $store->validateStockThreshold($raw);
                $authorize = function () use ($actorId, $customerId): void {
                    $fresh = $this->app->auth()->refreshUser();
                    if ((int) ($fresh['id'] ?? 0) !== $actorId || (int) ($fresh['customer_id'] ?? 0) !== $customerId
                        || !in_array('customer', (array) ($fresh['roles'] ?? []), true)
                        || in_array('admin', (array) ($fresh['roles'] ?? []), true)) {
                        throw new StoreWritePermissionChanged('Your website permissions changed. Reopen its saved settings.');
                    }
                };
                $attempted = true;
                $saved = $store->saveStockThreshold($customerId, $serviceId, $revision, $raw, $actorId, $websiteId, $authorize);
                if ($json) { return $this->settingsJson(['ok'=>true, 'snapshot'=>StoreSettingsSnapshot::receipt($identity, $saved, $value)]); }
                FlashMessages::add('success', 'Store settings saved.');
                return $this->app->redirect($settingsPath);
            } catch (StoreWritePermissionChanged) {
                return $json ? $this->settingsJson(['ok'=>false], 403) : $this->permissionChanged();
            } catch (StoreSettingsConflict $error) {
                $current = StoreSettingsSnapshot::receipt($identity, $error->revision, $error->threshold);
                if ($json) { return $this->settingsJson(['ok'=>false, 'current'=>$current], 409); }
                $notice = 'These store settings changed in another tab. Compare the latest setting with your entry below.';
                $status = 409;
                $recovery = true;
            } catch (StoreProductConflict) {
                if ($json) { return $this->settingsJson(['ok'=>false], 409); }
                $notice = 'These store settings changed in another tab. Compare the latest setting with your entry below.';
                $status = 409;
                $recovery = true;
            } catch (DomainException) {
                $recovery = $recovery || $expected === null || $attempted;
                if ($json) { return $this->settingsJson($recovery ? ['ok'=>false] : ['ok'=>false, 'errors'=>['threshold'=>StoreProducts::STOCK_QUANTITY_NOTICE]], $attempted ? 403 : 422); }
                $notice = $recovery ? 'The settings version could not be verified. Review your saved settings first.' : StoreProducts::STOCK_QUANTITY_NOTICE;
                $status = 422;
            } catch (Throwable) {
                if ($json) { return $this->settingsJson(['ok'=>false], 503); }
                $notice = 'We could not confirm the save. Check the saved settings before trying again.';
                $status = 503;
                $recovery = true;
            }
        }
        return $this->app->render('customer/store-settings', [
            'website' => ['id'=>$websiteId, 'name'=>$websiteName], 'service' => ['id'=>$serviceId],
            'canEdit' => $canEdit, 'workspaceSection' => 'products', 'settingsPath' => $settingsPath,
            'productsPath' => '/services/' . $serviceId . '/store/products', 'threshold' => $threshold,
            'revision' => $revision, 'notice' => $notice, 'recovery' => $recovery,
            'settingsSnapshot' => $snapshot, 'currentSettingsSnapshot' => $current,
        ], $status);
    }

    /** @param array<mixed> $body */
    private function settingsJson(array $body, int $status = 200): Response
    {
        return new Response(json_encode($body, JSON_THROW_ON_ERROR), $status,
            ['Content-Type'=>'application/json; charset=utf-8', 'Cache-Control'=>'no-store', 'Vary'=>'Accept']);
    }

    private function permissionChanged(): Response
    {
        return $this->app->render('customer/store-products-unavailable', [], 403);
    }

    /** @return array{int,int}|Response */
    private function identity(): array|Response
    {
        $user = $this->app->auth()->refreshUser();
        if ($user === null) {
            return $this->app->redirect('/login');
        }
        if (in_array('admin', (array) ($user['roles'] ?? []), true)) {
            return $this->app->redirect('/admin');
        }
        return [$this->number($user['customer_id'] ?? null, 1), $this->number($user['id'] ?? null, 1)];
    }

    private function verifyForm(Request $request): void
    {
        $token = $request->bodyInput('_csrf');
        if (!is_string($token) || !CsrfToken::verify($token)) {
            throw new DomainException('Your session needs refreshing. Review your edits and save again.');
        }
    }

    private function number(mixed $raw, int $min): int
    {
        if (!is_string($raw) && !is_int($raw)) {
            throw new DomainException('Invalid identifier.');
        }
        $value = filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => PHP_INT_MAX - 1]]);
        if ($value === false) {
            throw new DomainException('Invalid identifier.');
        }
        return $value;
    }
}
