<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Support\CsrfToken;
use App\Services\StoreEstimateNotFound;
use App\Services\StoreProductConflict;
use DomainException;
use Throwable;

final class StoreEstimatesController
{
    public function __construct(private readonly Application $app) {}
    public function index(Request $request): Response { return $this->privateResponse($this->page($request, 'index')); }
    public function newForm(Request $request): Response { return $this->privateResponse($this->page($request, 'new')); }
    public function detail(Request $request): Response { return $this->privateResponse($this->page($request, 'detail')); }
    public function picker(Request $request): Response { return $this->privateResponse($this->page($request, 'add')); }
    public function review(Request $request): Response { return $this->privateResponse($this->page($request, 'review')); }
    public function confirmRemove(Request $request): Response { return $this->privateResponse($this->page($request, 'remove')); }
    public function copy(Request $request): Response { return $this->privateResponse($this->page($request, 'copy')); }
    public function reuseForm(Request $request): Response { return $this->privateResponse($this->page($request, 'reuse')); }
    public function reuse(Request $request): Response { return $this->privateResponse($this->mutate($request, 'reuse')); }
    public function create(Request $request): Response { return $this->privateResponse($this->mutate($request, 'create')); }
    public function save(Request $request): Response { return $this->privateResponse($this->mutate($request, 'draft')); }
    public function add(Request $request): Response { return $this->privateResponse($this->mutate($request, 'add')); }
    public function accept(Request $request): Response { return $this->privateResponse($this->mutate($request, 'review')); }
    public function remove(Request $request): Response { return $this->privateResponse($this->mutate($request, 'remove')); }

    private function privateResponse(Response $response): Response
    {
        return $response->withHeaders(['Cache-Control' => 'private, no-store, max-age=0',
            'Referrer-Policy' => 'no-referrer', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function page(Request $request, string $mode): Response
    {
        $service = null;
        try {
            $operator = $this->operator($request);
            if ($operator instanceof Response) { return $operator; }
            [$customer, $service] = $operator;
            $id = in_array($mode, ['index', 'new'], true) ? null : $this->identifier($request->route('estimateId'));
            if ($mode === 'copy' && $request->input('download') === 'text') {
                if (!\App\Services\PlatformSuperAdmin::isDirectSession() || $this->app->auth()->inCustomerSupport()) {
                    return $this->unavailable(null, 404);
                }
                $copyId = $this->identifier($request->route('copyId'));
                $text = $this->app->storeEstimates()->copyText($customer, $service, $id ?? 0, $copyId);
                return new Response($text, 200, [
                    'Content-Type'=>'text/plain; charset=utf-8',
                    'Content-Disposition'=>'attachment; filename="sitecritter-estimate-' . $copyId . '.txt"',
                    'X-Robots-Tag'=>'noindex, nofollow',
                ]);
            }
            $context = $this->context($request, $mode, $customer, $service, $id);
            return $this->app->render('customer/store-estimate-' . $mode, self::namedViewData($context) + ['entry' => [], 'notice' => '', 'paused' => false]);
        } catch (DomainException) { return $this->unavailable($service, 404); }
        catch (Throwable) { return $this->unavailable($service, 503); }
    }

    /** @return array<mixed> */
    private function context(Request $request, string $mode, int $customer, int $service, ?int $id): array
    {
        $estimates = $this->app->storeEstimates();
        $links = $this->links($service, $id);
        if ($mode === 'reuse') {
            return $estimates->copy($customer, $service, $id ?? 0, $this->identifier($request->route('copyId'))) + $links;
        }
        if ($mode === 'review' || $mode === 'remove') {
            return $estimates->review($customer, $service, $id ?? 0, $this->identifier($request->route('lineId'))) + $links;
        }
        $before = $this->optionalId($request->input('before'));
        $search = '';
        if (in_array($mode, ['index', 'detail', 'add', 'copy'], true)) {
            $value = $request->input('q', '');
            if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || mb_strlen($value, 'UTF-8') > 80
                || preg_match('/[\x00-\x1F\x7F]/', $value) === 1) {
                throw new DomainException('Search could not be verified.');
            }
            $search = trim($value);
        }
        if ($mode === 'copy') {
            return $estimates->copy($customer, $service, $id ?? 0, $this->identifier($request->route('copyId')))
                + $links + ['listSuffix' => self::listSuffix($search, $before)];
        }
        $context = $estimates->workspace($customer, $service, $id, $before,
            $this->optionalId($request->input('copy_before')), $search);
        if ($mode === 'index' || $mode === 'detail') {
            $listBefore = $mode === 'index' ? $this->optionalId($context['before'] ?? null) : $before;
            return $context + $links + ['listSearch' => $search, 'listSuffix' => self::listSuffix($search, $listBefore)];
        }
        if ($mode !== 'add') { return $context + $links; }
        $product = $this->optionalId($request->input('product') ?? $request->input('product_id'));
        $variant = $this->optionalId($request->input('variant') ?? $request->input('variant_id'));
        if ($product === null) {
            if ($variant !== null) { throw new DomainException('Choose a product first.'); }
            $catalog = $this->app->storeProducts()->workspace($customer, $service, null, $before, true, $search, 'available');
            return array_replace($context, $catalog, $links, ['pickerMode' => 'products', 'pickerSearch' => $search, 'selectedProduct' => null]);
        }
        $current = $this->app->storeCheckoutDrafts()->estimate($customer, $service, $product, $variant);
        if ($variant === null && self::hasVariantChoices($current['source'])) {
            $choices = $this->app->storeProducts()->variantWorkspace($customer, $service, $product, null, $before, true, forQuote: true, search: $search);
            return array_replace($context, $choices, $links, ['pickerMode' => 'variants', 'pickerSearch' => $search, 'selectedProduct' => $product]);
        }
        return $context + $links + ['pickerMode' => 'form', 'current' => $current, 'selectedProduct' => $product, 'selectedVariant' => $variant, 'pickerSearch' => $search, 'pickerBefore' => $before];
    }

    private static function listSuffix(string $search, ?int $before): string
    {
        $listParams = $search === '' ? [] : ['q' => $search];
        if ($before !== null) { $listParams['before'] = $before; }
        return $listParams === [] ? '' : '?' . http_build_query($listParams, '', '&', PHP_QUERY_RFC3986);
    }

    private function mutate(Request $request, string $action): Response
    {
        $service = null; $id = null;
        $entry = $this->entry($request);
        try {
            $operator = $this->operator($request);
            if ($operator instanceof Response) { return $operator; }
            [$customer, $service, $actor] = $operator;
            $id = $action === 'create' ? null : $this->identifier($request->route('estimateId'));
            $token = $request->input('_csrf');
            if (!is_string($token) || !CsrfToken::verify($token)) { throw new DomainException('Your session needs refreshing. Review your entries and save again.'); }
            $model = $this->app->storeEstimates();
            $key = $request->input('operation_key');
            $revision = in_array($action, ['create', 'reuse'], true) ? 0 : $this->identifier($request->input('revision'));
            if ($action === 'create') {
                $result = $model->create($customer, $service, $actor, $request->input('title'), $request->input('notes', ''), $key);
            } elseif ($action === 'reuse') {
                $result = $model->reuseCopy($customer, $service, $actor, $id ?? 0, $this->identifier($request->route('copyId')),
                    $request->input('title'), $request->input('notes', ''), $key);
            } elseif ($action === 'draft') {
                $quantities = $request->input('quantities', []);
                if (!is_array($quantities)) { throw new DomainException('The entered quantities could not be verified.'); }
                $intent = $request->input('intent');
                if ($intent === 'copy') {
                    $result = $model->saveCopy($customer, $service, $actor, $id ?? 0, $revision,
                        $request->input('title'), $request->input('notes', ''), $quantities, $key);
                } elseif ($intent === 'draft') {
                    $result = $model->saveDraft($customer, $service, $actor, $id ?? 0, $revision,
                        $request->input('title'), $request->input('notes', ''), $quantities, $key);
                } else { throw new DomainException('Choose Save working estimate or Save immutable copy.'); }
            } elseif ($action === 'add') {
                $result = $model->add($customer, $service, $actor, $id ?? 0, $revision,
                    $this->identifier($request->input('product_id')), $this->optionalId($request->input('variant_id')),
                    $this->identifier($request->input('product_revision')), $this->optionalId($request->input('variant_revision')),
                    $request->input('quantity'), $key);
            } elseif ($action === 'review') {
                $result = $model->acceptTerms($customer, $service, $actor, $id ?? 0, $revision, $this->identifier($request->route('lineId')),
                    $this->identifier($request->input('product_revision')), $this->optionalId($request->input('variant_revision')),
                    $request->input('quantity'), $key);
            } else {
                $result = $model->remove($customer, $service, $actor, $id ?? 0, $revision, $this->identifier($request->route('lineId')), $key);
            }
            $path = $this->links($service, $result['estimate_id'])['estimatePath'];
            return $this->app->redirect($result['copy_id'] === null ? $path : $path . '/copies/' . $result['copy_id']);
        } catch (StoreEstimateNotFound) { return $this->unavailable($service, 404); }
        catch (StoreProductConflict $error) { return $this->recovery($service, $id, $entry, $error->getMessage(), 409); }
        catch (DomainException $error) {
            return $this->invalid($request, $action, $service, $id, $entry, $error->getMessage());
        } catch (Throwable) {
            $notice = $action === 'create'
                ? 'We could not confirm the save. Check the estimates list before trying again.'
                : 'We could not confirm the save. Check the saved working estimate and its copy history before trying again.';
            return $this->recovery($service, $id, $entry, $notice, 503);
        }
    }

    /** @param array<mixed> $entry */
    private function invalid(Request $request, string $action, ?int $service, ?int $id, array $entry, string $notice): Response
    {
        try {
            $operator = $this->operator($request);
            if ($operator instanceof Response) { return $operator; }
            [$customer, $service] = $operator;
            $mode = match ($action) { 'create' => 'new', 'draft' => 'detail', default => $action };
            $context = $this->context($request, $mode, $customer, $service, $id);
            if ($id !== null && $action !== 'reuse'
                && !self::sameEstimateRevision($context['estimate'] ?? null, $request->input('revision'))) {
                return $this->recovery($service, $id, $entry, 'The estimate changed while these entries were being checked. Open its current saved copy.', 409);
            }
            if ($action === 'add' || $action === 'review') {
                if (!$this->sameItemRevisions($context['current'] ?? null, $request->input('product_revision'),
                    $request->input('variant_revision'))) {
                    return $this->recovery($service, $id, $entry, 'The item terms changed while these entries were being checked. Review a fresh saved copy.', 409);
                }
            }
            return $this->app->render('customer/store-estimate-' . $mode, self::namedViewData($context) + ['entry' => $entry, 'notice' => $notice, 'paused' => true], 422);
        } catch (DomainException) { return $this->unavailable($service, 404); }
        catch (Throwable) { return $this->recovery($service, $id, $entry, 'We could not load a fresh saved estimate. Keep your entries and check the saved copy before trying again.', 503); }
    }

    /**
     * @param array<mixed> $context
     * @return array<string,mixed>
     */
    private static function namedViewData(array $context): array
    {
        $keys = array_map(static function (int|string $key): string {
            if (!is_string($key)) { throw new \RuntimeException('The saved estimate view is unavailable.'); }
            return $key;
        }, array_keys($context));
        return array_combine($keys, $context);
    }

    private static function hasVariantChoices(mixed $source): bool
    {
        if (!is_array($source) || !is_bool($source['product_available'] ?? null)
            || !is_bool($source['has_variants'] ?? null)) {
            throw new \RuntimeException('The saved estimate item is unavailable.');
        }
        return $source['product_available'] && $source['has_variants'];
    }

    private static function sameEstimateRevision(mixed $estimate, mixed $expected): bool
    {
        if (!is_array($estimate)) { return false; }
        $saved = filter_var($estimate['revision'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
        return $saved !== false && $saved === filter_var($expected, FILTER_VALIDATE_INT);
    }

    private function sameItemRevisions(mixed $current, mixed $expectedProduct, mixed $expectedVariant): bool
    {
        if (!is_array($current) || !is_array($current['source'] ?? null)) { return false; }
        $source = $current['source'];
        return is_int($source['product_revision'] ?? null)
            && $source['product_revision'] === filter_var($expectedProduct, FILTER_VALIDATE_INT)
            && array_key_exists('variant_revision', $source)
            && $source['variant_revision'] === $this->optionalId($expectedVariant);
    }

    /** @param array<mixed> $entry */
    private function recovery(?int $service, ?int $id, array $entry, string $notice, int $status): Response
    {
        return $this->app->render('customer/store-estimate-recovery', $this->links($service ?? 0, $id)
            + ['entry' => $entry, 'notice' => $notice, 'status' => $status], $status);
    }

    private function unavailable(?int $service, int $status): Response
    {
        return $this->app->render('customer/store-estimate-unavailable', $this->links($service ?? 0) + ['status' => $status], $status);
    }

    /** @return array{int,int,int}|Response */
    private function operator(Request $request): array|Response
    {
        $user = $this->app->auth()->refreshUser();
        if ($user === null) { return $this->app->redirect('/login'); }
        $roles = (array) ($user['roles'] ?? []);
        if (in_array('admin', $roles, true)) { return $this->app->redirect('/admin'); }
        if (!in_array('customer', $roles, true)) { return $this->unavailable(null, 404); }
        return [$this->identifier($user['customer_id'] ?? null), $this->identifier($request->route('id')), $this->identifier($user['id'] ?? null)];
    }

    private function identifier(mixed $value): int
    {
        if (!is_int($value) && !is_string($value)) { throw new DomainException('A saved reference could not be verified.'); }
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) { throw new DomainException('A saved reference could not be verified.'); }
        return $id;
    }

    private function optionalId(mixed $value): ?int { return $value === null || $value === '' ? null : $this->identifier($value); }

    /** @return array<mixed> */
    private function entry(Request $request): array
    {
        $entry = [];
        foreach (['title' => 600, 'notes' => 8000, 'quantity' => 10, 'operation_key' => 64] as $name => $limit) {
            $value = $request->input($name);
            if (is_string($value) && strlen($value) <= $limit && mb_check_encoding($value, 'UTF-8')) { $entry[$name] = $value; }
        }
        $quantities = $request->input('quantities');
        if (is_array($quantities) && count($quantities) <= 50) {
            $entry['quantities'] = [];
            foreach ($quantities as $id => $value) {
                if (filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false) {
                    $entry['quantities'][$id] = is_string($value) && strlen($value) <= 10 ? $value : '';
                }
            }
        }
        return $entry;
    }

    /** @return array{productsPath:string,quotesPath:string,estimatesPath:string,estimatePath:string,workspaceSection:string} */
    private function links(int $service, ?int $id = null): array
    {
        $base = '/services/' . $service . '/store';
        return ['productsPath' => $base . '/products', 'quotesPath' => $base . '/quotes', 'estimatesPath' => $base . '/estimates',
            'estimatePath' => $base . '/estimates' . ($id === null ? '' : '/' . $id), 'workspaceSection' => 'products'];
    }
}
