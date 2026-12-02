<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\StoreProductConflict;
use App\Services\StoreWritePermissionChanged;
use App\Services\WebsiteMedia;
use DomainException;
use Throwable;

final class StoreProductsController
{
    private const FIELDS = ['name', 'sku', 'description', 'price', 'available', 'image_asset_id', 'image_alt_text'];
    private const VARIANT_FIELDS = ['name', 'sku', 'stock_quantity', 'available'];

    public function __construct(private readonly Application $app)
    {
    }

    public function index(Request $request): Response { return $this->handle($request, 'list'); }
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
            $rawSearch = $productListQuery ? $request->input('q') : null;
            $invalidSearch = $rawSearch !== null && (!is_string($rawSearch) || !mb_check_encoding($rawSearch, 'UTF-8')
                || mb_strlen($rawSearch, 'UTF-8') > 80 || preg_match('/[\x00-\x1F\x7F]/', $rawSearch) === 1);
            $search = !$invalidSearch && is_string($rawSearch) ? trim($rawSearch) : '';
            $rawAvailability = $productListQuery ? $request->input('availability') : null;
            $invalidAvailability = $rawAvailability !== null && !in_array($rawAvailability, ['', 'available', 'unavailable'], true);
            $availability = !$invalidAvailability && is_string($rawAvailability) ? $rawAvailability : '';
            $products = $this->app->storeProducts();
            $context = $action === 'preview'
                ? $products->previewWorkspace($customerId, $serviceId, $productId ?? throw new DomainException('Product unavailable.'), $before)
                : $products->workspace($customerId, $serviceId, $productId, $before, $action === 'list',
                    $action === 'list' ? $search : '', $action === 'list' ? $availability : '');
        } catch (DomainException) {
            return $this->app->render('customer/store-products-unavailable', [], 404);
        } catch (Throwable) {
            return $this->app->render('customer/store-products-unavailable', [], 503);
        }

        $product = $context['product'];
        $productsPath = '/services/' . $serviceId . '/store/products';
        $context['workspaceSection'] = 'products';
        $context['workspaceProductsIndex'] = $action === 'list';
        $context['productsPath'] = $productsPath;
        $context['storeSettingsPath'] = '/services/' . $serviceId . '/store/settings';
        if ($action === 'list' || $action === 'preview') {
            if ($action === 'preview') {
                $context['productPhoto'] = $this->photo($customerId, $serviceId, $actorId, $product['image_asset_id'] ?? null);
            }
            $context['productSearch'] = $search;
            $context['productSearchInvalid'] = $invalidSearch;
            $context['productAvailability'] = $availability;
            $context['productAvailabilityInvalid'] = $invalidAvailability;
            return $this->app->render('customer/store-product-' . $action, $context, $invalidSearch || $invalidAvailability ? 422 : 200);
        }
        // The editor's list context never selects a site, draft, or return URL.
        $listQuery = [];
        if (in_array($action, ['edit', 'update'], true) && !$invalidSearch && !$invalidAvailability) {
            if ($search !== '') { $listQuery['q'] = $search; }
            if ($availability !== '') { $listQuery['availability'] = $availability; }
            $rawListBefore = $request->input('before');
            if ($rawListBefore !== null) {
                try { $listQuery['before'] = $this->number($rawListBefore, 1); }
                catch (DomainException) { $listQuery = []; }
            }
        }
        $listSuffix = $listQuery === [] ? '' : '?' . http_build_query($listQuery);
        $context['productListSuffix'] = $listSuffix;
        $context['productListLabel'] = isset($listQuery['q']) || isset($listQuery['availability'])
            ? 'Back to filtered products' : (isset($listQuery['before']) ? 'Back to older products' : 'Back to products');

        $values = $product ?? ['name' => '', 'sku' => '', 'description' => '', 'available' => 0];
        $values['image_asset_id'] = (string) ($product['image_asset_id'] ?? '');
        $values['image_alt_text'] = (string) ($product['image_alt_text'] ?? '');
        $values['price'] = $product['price_usd'] ?? '';
        $revision = (int) ($product['revision'] ?? 0);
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
                $description = (string) $selected['alt_text'];
                if (trim($values['image_alt_text']) === '' && strlen($description) <= 255
                    && !preg_match('/[\x00-\x1F\x7F]/', $description)) { $values['image_alt_text'] = $description; }
                $photoSelectionPending = true;
            }
        }

        if ($action === 'store' || $action === 'update') {
            $raw = $request->only(self::FIELDS);
            $values = array_map(static fn (mixed $value): string => is_string($value) ? $value : '', $raw);
            if (($raw['image_asset_id'] ?? null) === null) {
                $values['image_asset_id'] = (string) ($product['image_asset_id'] ?? '');
                $values['image_alt_text'] = (string) ($product['image_alt_text'] ?? '');
            }
            $expected = null;
            try {
                $expected = $this->number($request->input('revision'), 0);
                $revision = $expected;
                $this->verifyForm($request);
                $saved = $products->saveDraft($customerId, $serviceId, $productId, $revision, $raw, $actorId);
                flash('success', 'Product draft saved.');
                return $this->app->redirect($productsPath . '/' . $saved . $listSuffix);
            } catch (StoreWritePermissionChanged $error) {
                return $this->permissionChanged($error);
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
            'values' => $values, 'revision' => $revision, 'notice' => $notice, 'recovery' => $recovery,
            'productPhoto' => $this->photo($customerId, $serviceId, $actorId, $values['image_asset_id']),
            'photoSelectionPending' => $photoSelectionPending,
            'canChooseProductPhoto' => in_array('customer', (array) ($this->app->auth()->user()['roles'] ?? []), true)
                && !$this->app->auth()->inCustomerSupport(),
        ], $status);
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
            $products = $this->app->storeProducts();
            $context = $products->variantWorkspace($customerId, $serviceId, $productId, $variantId, $before, $action === 'list');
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
            return $this->app->render('customer/store-variant-list', $context);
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
                flash('success', 'Variant draft saved.');
                return $this->app->redirect($variantsPath . '/' . $saved);
            } catch (StoreWritePermissionChanged $error) {
                return $this->permissionChanged($error);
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
        ], $status);
    }

    private function handleSettings(Request $request, bool $saving): Response
    {
        try {
            $identity = $this->identity();
            if ($identity instanceof Response) {
                return $identity;
            }
            [$customerId, $actorId] = $identity;
            $serviceId = $this->number($request->route('id'), 1);
            $store = $this->app->storeProducts();
            $context = $store->settingsWorkspace($customerId, $serviceId);
        } catch (DomainException) {
            return $this->app->render('customer/store-products-unavailable', [], 404);
        } catch (Throwable) {
            return $this->app->render('customer/store-products-unavailable', [], 503);
        }

        $settingsPath = '/services/' . $serviceId . '/store/settings';
        $threshold = (string) $context['settings']['low_stock_threshold'];
        $revision = (int) $context['settings']['revision'];
        $notice = '';
        $recovery = false;
        $status = 200;
        if ($saving) {
            $raw = $request->input('low_stock_threshold');
            $threshold = is_string($raw) ? $raw : '';
            $expected = null;
            try {
                $expected = $this->number($request->input('revision'), 0);
                $revision = $expected;
                $this->verifyForm($request);
                $store->saveStockThreshold($customerId, $serviceId, $revision, $raw, $actorId);
                flash('success', 'Store settings saved.');
                return $this->app->redirect($settingsPath);
            } catch (StoreWritePermissionChanged $error) {
                return $this->permissionChanged($error);
            } catch (StoreProductConflict) {
                $notice = 'These store settings changed in another tab. Compare the latest setting with your entry below.';
                $status = 409;
                $recovery = true;
            } catch (DomainException $error) {
                $recovery = $expected === null;
                $notice = $recovery ? 'The settings version could not be verified. Review your saved settings first.' : $error->getMessage();
                $status = 422;
            } catch (Throwable) {
                $notice = 'We could not confirm the save. Check the saved settings before trying again.';
                $status = 503;
                $recovery = true;
            }
        }
        return $this->app->render('customer/store-settings', $context + [
            'workspaceSection' => 'products', 'settingsPath' => $settingsPath,
            'productsPath' => '/services/' . $serviceId . '/store/products', 'threshold' => $threshold,
            'revision' => $revision, 'notice' => $notice, 'recovery' => $recovery,
        ], $status);
    }

    private function permissionChanged(StoreWritePermissionChanged $error): Response
    {
        return $this->app->render('customer/store-products-unavailable', ['notice' => $error->getMessage()], 403);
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
        if (!is_string($token) || !verify_csrf($token)) {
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
