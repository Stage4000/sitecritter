<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\StoreProductConflict;
use DomainException;
use Throwable;

final class StoreProductsController
{
    private const FIELDS = ['name', 'sku', 'description', 'price', 'available'];

    public function __construct(private readonly Application $app)
    {
    }

    public function index(Request $request): Response { return $this->handle($request, 'list'); }
    public function create(Request $request): Response { return $this->handle($request, 'create'); }
    public function store(Request $request): Response { return $this->handle($request, 'store'); }
    public function edit(Request $request): Response { return $this->handle($request, 'edit'); }
    public function update(Request $request): Response { return $this->handle($request, 'update'); }
    public function preview(Request $request): Response { return $this->handle($request, 'preview'); }

    private function handle(Request $request, string $action): Response
    {
        try {
            $user = $this->app->auth()->refreshUser();
            if ($user === null) {
                return $this->app->redirect('/login');
            }
            if (in_array('admin', (array) ($user['roles'] ?? []), true)) {
                return $this->app->redirect('/admin');
            }
            $customerId = $this->number($user['customer_id'] ?? null, 1);
            $actorId = $this->number($user['id'] ?? null, 1);
            $serviceId = $this->number($request->route('id'), 1);
            $productId = in_array($action, ['edit', 'update', 'preview'], true)
                ? $this->number($request->route('productId'), 1) : null;
            $before = $action === 'list' && $request->input('before') !== null
                ? $this->number($request->input('before'), 1) : null;
            $products = $this->app->storeProducts();
            $context = $products->workspace($customerId, $serviceId, $productId, $before, $action === 'list');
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
        if ($action === 'list' || $action === 'preview') {
            return $this->app->render('customer/store-product-' . $action, $context);
        }
        $values = $product ?? ['name' => '', 'sku' => '', 'description' => '', 'available' => 0];
        $values['price'] = $product['price_usd'] ?? '';
        $revision = (int) ($product['revision'] ?? 0);
        $notice = '';
        $status = 200;
        $recovery = false;

        if ($action === 'store' || $action === 'update') {
            $raw = $request->only(self::FIELDS);
            $values = array_map(static fn (mixed $value): string => is_string($value) ? $value : '', $raw);
            $expected = null;
            try {
                $expected = $this->number($request->input('revision'), 0);
                $revision = $expected;
                $token = $request->input('_csrf');
                if (!is_string($token) || !verify_csrf($token)) {
                    throw new DomainException('Your session needs refreshing. Review your edits and save again.');
                }
                $saved = $products->saveDraft($customerId, $serviceId, $productId, $revision, $raw, $actorId);
                flash('success', 'Product draft saved.');
                return $this->app->redirect($productsPath . '/' . $saved);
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
        ], $status);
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
