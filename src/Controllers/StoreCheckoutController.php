<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Support\CsrfToken;
use App\Services\StoreCheckoutDrafts;
use App\View\StoreSavedQuoteView;
use App\View\StoreQuoteOptionView;
use App\View\DefaultLayout;
use App\Services\StoreProductConflict;
use App\Services\StoreQuoteQuantityValidation;
use DomainException;
use Throwable;

final class StoreCheckoutController
{
    public function __construct(private readonly Application $app)
    {
    }

    public function index(Request $request): Response { return $this->show($request, false); }
    public function detail(Request $request): Response { return $this->show($request, true); }
    public function productQuote(Request $request): Response { return $this->editor($request, false, false); }
    public function saveProductQuote(Request $request): Response { return $this->editor($request, false, true); }
    public function variantQuote(Request $request): Response { return $this->editor($request, true, false); }
    public function saveVariantQuote(Request $request): Response { return $this->editor($request, true, true); }

    private function show(Request $request, bool $detail): Response
    {
        try {
            $operator = $this->operator($request);
            if ($operator instanceof Response) {
                return $operator;
            }
            [$customer, $service] = $operator;
            $draft = $detail ? $this->identifier($request->route('draftId')) : null;
            $rawSearch = $request->input('q');
            $invalidSearch = $rawSearch !== null && (!is_string($rawSearch) || !mb_check_encoding($rawSearch, 'UTF-8')
                || mb_strlen($rawSearch, 'UTF-8') > 80 || preg_match('/[\x00-\x1F\x7F]/', $rawSearch) === 1);
            $search = !$invalidSearch && is_string($rawSearch) ? trim($rawSearch) : '';
            $related = null;
            if ($request->input('related') !== null) {
                try { $related = $this->identifier($request->input('related')); }
                catch (DomainException $error) { if (!$detail) { throw $error; } }
            }
            $rawFrom = $request->input('saved_from');
            $rawThrough = $request->input('saved_through');
            $from = null;
            $through = null;
            $invalidDates = false;
            try {
                $from = $this->savedDate($rawFrom);
                $through = $this->savedDate($rawThrough);
                if ($from !== null && $through !== null && $from > $through) { throw new DomainException('Invalid saved dates.'); }
            } catch (DomainException) {
                $invalidDates = true;
                $from = null;
                $through = null;
            }
            $before = null;
            $after = null;
            $rawBefore = $request->input('before');
            $rawAfter = $request->input('after');
            if (!$invalidSearch && !$invalidDates && ($rawBefore !== null || $rawAfter !== null)) {
                try {
                    if ($rawBefore !== null && $rawAfter !== null) {
                        throw new DomainException('Choose one quote page direction.');
                    }
                    $before = $rawBefore === null ? null : $this->identifier($rawBefore);
                    $after = $rawAfter === null ? null : $this->identifier($rawAfter);
                } catch (DomainException $error) {
                    if (!$detail) { throw $error; }
                    // An invalid list hint never blocks a valid saved quote.
                    $search = '';
                    $before = null;
                    $after = null;
                }
            }
            $context = $this->app->storeCheckoutDrafts()->workspace($customer, $service, $draft,
                $detail ? null : $before, $detail ? '' : $search, after: $detail ? null : $after, relatedDraftId: $detail ? null : $related, fromDate: $detail ? null : $from, throughDate: $detail ? null : $through);
        } catch (DomainException) {
            return $this->app->render('customer/store-products-unavailable', [], 404);
        } catch (Throwable) {
            return $this->app->render('customer/store-products-unavailable', [], 503);
        }
        if ($detail && $request->input('download') === 'text') {
            return new Response(\App\Services\StoreQuoteText::render($context['draft']), 200, [
                'Content-Type' => 'text/plain; charset=utf-8',
                'Content-Disposition' => 'attachment; filename="sitecritter-quote-' . (int) $context['draft']['id'] . '.txt"',
                'Cache-Control' => 'private, no-store, max-age=0',
                'X-Content-Type-Options' => 'nosniff',
                'Referrer-Policy' => 'no-referrer',
            ]);
        }
        $links = $this->links($service);
        $query = [];
        if ($search !== '') { $query['q'] = $search; }
        if ($related !== null) { $query['related'] = $related; }
        if ($from !== null) { $query['saved_from'] = $from; }
        if ($through !== null) { $query['saved_through'] = $through; }
        if ($before !== null) { $query['before'] = $before; }
        if ($after !== null) { $query['after'] = $after; }
        $suffix = $query === [] ? '' : '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        $content = $detail
            ? StoreSavedQuoteView::detail(
                $this->app, $service, $context, $links, $suffix,
                self::productListReturnPath($links['productsPath'], self::productListContext($request)),
            )
            : StoreSavedQuoteView::index(
                $this->app, $service, $context, $links, $suffix, $search, $related, $invalidSearch, $invalidDates,
                $invalidDates ? (is_string($rawFrom) && strlen($rawFrom) <= 10 ? $rawFrom : '') : ($from ?? ''),
                $invalidDates ? (is_string($rawThrough) && strlen($rawThrough) <= 10 ? $rawThrough : '') : ($through ?? ''),
            );
        return new Response($content, !$detail && ($invalidSearch || $invalidDates) ? 422 : 200,
            ['Content-Type' => 'text/html; charset=utf-8']);
    }

    private function editor(Request $request, bool $hasVariant, bool $saving): Response
    {
        try {
            $operator = $this->operator($request);
            if ($operator instanceof Response) {
                return $operator;
            }
            [$customer, $service, $actor] = $operator;
            $product = $this->identifier($request->route('productId'));
            $variant = $hasVariant ? $this->identifier($request->route('variantId')) : null;
            $checkout = $this->app->storeCheckoutDrafts();
            $links = $this->links($service);
            $catalog = $this->app->storeProducts()->workspace($customer, $service);
        } catch (DomainException) {
            return $this->app->render('customer/store-products-unavailable', [], 404);
        } catch (Throwable) {
            return $this->app->render('customer/store-products-unavailable', [], 503);
        }

        $productListContext = self::productListContext($request);
        $productListReturnPath = self::productListReturnPath($links['productsPath'], $productListContext);
        $productListSuffix = $productListContext === [] ? '' : '?' . http_build_query($productListContext, '', '&', PHP_QUERY_RFC3986);
        $productPath = $links['productsPath'] . '/' . $product;
        $sourcePath = $variant === null ? $productPath : $productPath . '/variants/' . $variant;
        // This optional cursor only controls the return link, never quote eligibility or ownership.
        $choicesBefore = $hasVariant ? filter_var($request->input('choices_before'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
        $rawChoiceSearch = $request->input($hasVariant ? 'choices_q' : 'q');
        $choiceSearchInvalid = $rawChoiceSearch !== null && (!is_string($rawChoiceSearch) || !mb_check_encoding($rawChoiceSearch, 'UTF-8')
            || mb_strlen($rawChoiceSearch, 'UTF-8') > 80 || preg_match('/[\\x00-\\x1F\\x7F]/', $rawChoiceSearch) === 1);
        $choiceSearch = !$choiceSearchInvalid && is_string($rawChoiceSearch) ? trim($rawChoiceSearch) : '';
        $choiceReturnQuery = array_filter(['before'=>$choicesBefore === false ? null : $choicesBefore, 'q'=>$choiceSearch === '' ? null : $choiceSearch], static fn ($value): bool => $value !== null) + $productListContext;
        $choiceFormQuery = array_filter(['choices_before'=>$choicesBefore === false ? null : $choicesBefore, 'choices_q'=>$choiceSearch === '' ? null : $choiceSearch], static fn ($value): bool => $value !== null) + $productListContext;
        $variantPickerPath = $productPath . '/quote' . ($choiceReturnQuery === [] ? '' : '?' . http_build_query($choiceReturnQuery, '', '&', PHP_QUERY_RFC3986));
        $quotePath = $sourcePath . '/quote' . ($choiceFormQuery === [] ? '' : '?' . http_build_query($choiceFormQuery, '', '&', PHP_QUERY_RFC3986));
        $notice = '';
        $status = 200;
        $recovery = false;
        $quantityInvalid = false;
        $quantity = '1';
        $key = '';
        $expectedProduct = null;
        $expectedVariant = null;
        $prefillQuantity = null;
        if (!$saving && $request->input('quantity') !== null) {
            try {
                $quantity = (string) $checkout->quantity($request->input('quantity'));
                $prefillQuantity = $quantity;
                $variantPickerPath .= (str_contains($variantPickerPath, '?') ? '&' : '?') . 'quantity=' . $quantity;
            } catch (StoreQuoteQuantityValidation) {
                // Optional navigation hints cannot override the editor's safe default.
            }
        }
        if ($saving) {
            $input = $request->input('quantity');
            $quantity = is_string($input) && strlen($input) <= 10 ? $input : '';
            $key = StoreCheckoutDrafts::validOperationKey($request->input('operation_key')) ?? '';
            try {
                $expectedProduct = $this->identifier($request->input('product_revision'));
                $expectedVariant = $variant === null ? null : $this->identifier($request->input('variant_revision'));
                $csrf = $request->input('_csrf');
                if (!is_string($csrf) || !CsrfToken::verify($csrf)) {
                    throw new DomainException('Your session needs refreshing. Review the estimate and save again.');
                }
                $id = $checkout->save($customer, $service, $actor, $product, $variant, $expectedProduct, $expectedVariant, $input, $key);
                return $this->app->redirect($links['quotesPath'] . '/' . $id . $productListSuffix);
            } catch (StoreProductConflict $error) {
                $notice = $error->getMessage();
                $status = 409;
                $recovery = true;
            } catch (StoreQuoteQuantityValidation $error) {
                $notice = $error->getMessage();
                $status = 422;
                $quantityInvalid = true;
            } catch (DomainException $error) {
                $recovery = $expectedProduct === null || ($hasVariant && $expectedVariant === null);
                $notice = $recovery ? 'The saved details could not be verified. Review the source draft before preparing another quote.' : $error->getMessage();
                $status = 422;
            } catch (Throwable) {
                $notice = 'We could not confirm the save. Check your checkout drafts before preparing another quote.';
                $status = 503;
                $recovery = true;
            }
        }

        $form = [
            'source' => null, 'quantity' => $quantity, 'quantityInvalid' => $quantityInvalid, 'key' => $key, 'productRevision' => $expectedProduct,
            'submittedQuantity' => $saving && $quantity !== '' ? $quantity : null,
            'variantRevision' => $expectedVariant, 'quotePath' => $quotePath,
            'sourcePath' => $sourcePath, 'variantPickerPath' => $variantPickerPath,
            'productListReturnPath' => $productListReturnPath,
            'fromOlderChoices' => $choicesBefore !== false,
            'prefilledQuantity' => $prefillQuantity !== null, 'hasSelectedVariant' => $hasVariant, 'recovery' => $recovery, 'notice' => $notice,
        ];
        // A conflict or uncertain write is recoverable without reading changing source data again.
        if (!$recovery) {
            try {
                $estimate = $checkout->estimate($customer, $service, $product, $variant);
                $form['source'] = $estimate['source'];
                if (!$saving && !$hasVariant && $estimate['source']['product_available'] && $estimate['source']['has_variants']) {
                    $before = $request->input('before');
                    $before = $before === null ? null : $this->identifier($before);
                    $choices = $this->app->storeProducts()->variantWorkspace($customer, $service, $product, null, $before, true, forQuote: true, search: $choiceSearch);
                    if ($choiceSearchInvalid) { $choices = array_replace($choices, ['variants'=>[], 'nextBefore'=>null]); }
                    $body = StoreQuoteOptionView::body(
                        $service, $choices, $this->app->auth()->user(), $productPath, $links['quotesPath'],
                        $prefillQuantity, $productListContext, $productListReturnPath, $choiceSearch, $choiceSearchInvalid,
                    );
                    return new Response(DefaultLayout::renderContent($this->app, $body), $choiceSearchInvalid ? 422 : 200,
                        ['Content-Type' => 'text/html; charset=utf-8']);
                }
                if ($saving && ($expectedProduct !== $estimate['source']['product_revision'] || $expectedVariant !== $estimate['source']['variant_revision'])) {
                    $form['notice'] = 'The saved product changed. Review it before preparing another quote.';
                    $status = 409;
                    $form['recovery'] = true;
                } elseif ($estimate['eligibility'] !== '') {
                    $form['notice'] = $estimate['eligibility'];
                    $form['recovery'] = true;
                    $status = 422;
                }
                if (!$saving) {
                    $form['key'] = bin2hex(random_bytes(32));
                    $form['productRevision'] = $estimate['source']['product_revision'];
                    $form['variantRevision'] = $estimate['source']['variant_revision'];
                }
            } catch (DomainException) {
                return $this->app->render('customer/store-products-unavailable', [], 404);
            } catch (Throwable) {
                return $this->app->render('customer/store-products-unavailable', [], 503);
            }
        }
        try {
            $body = \App\View\StoreQuoteEditorView::body(
                $service, $catalog['website'] ?? null, $this->app->auth()->user(),
                ($catalog['canEdit'] ?? false) === true, $links['productsPath'], $links['quotesPath'], $form,
            );
        } catch (\RuntimeException) {
            return $this->app->render('customer/store-products-unavailable', [], 503);
        }
        return new Response(\App\View\DefaultLayout::renderContent($this->app, $body), $status,
            ['Content-Type' => 'text/html; charset=utf-8']);
    }

    /**
     * Optional, independently validated navigation hints; never influence the
     * saved quote, its source, or the authorization check.
     * @psalm-api Normalized navigation inputs for the Store quote HTTP routes.
     * @return array<string,string|int>
     */
    public static function productListContext(Request $request): array
    {
        $query = [];
        /** @var mixed $search */
        $search = $request->input('product_q');
        if (is_string($search) && mb_check_encoding($search, 'UTF-8')
            && mb_strlen($search, 'UTF-8') <= 80 && preg_match('/[\x00-\x1F\x7F]/', $search) === 0
            && trim($search) !== '') {
            $query['product_q'] = trim($search);
        }
        /** @var mixed $availability */
        $availability = $request->input('product_availability');
        if (is_string($availability) && in_array($availability, ['available', 'unavailable'], true)) {
            $query['product_availability'] = $availability;
        }
        /** @var mixed $stock */
        $stock = $request->input('product_option_stock');
        if (is_string($stock) && in_array($stock, ['out', 'low'], true)) {
            $query['product_option_stock'] = $stock;
        }
        /** @var mixed $cursor */
        $cursor = $request->input('product_before');
        if (is_string($cursor) && preg_match('/\A[1-9][0-9]{0,18}\z/D', $cursor) === 1) {
            $before = filter_var($cursor, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1, 'max_range'=>PHP_INT_MAX - 1]]);
            if ($before !== false) {
                $query['product_before'] = $before;
            }
        }
        return $query;
    }

    /** @param array<string,string|int> $context
     * @psalm-api Same-site return URLs for the Store quote HTTP routes.
     */
    public static function productListReturnPath(string $path, array $context): ?string
    {
        if ($context === []) {
            return null;
        }
        $query = [];
        foreach (['product_q'=>'q', 'product_availability'=>'availability',
            'product_option_stock'=>'option_stock', 'product_before'=>'before'] as $input => $parameter) {
            if (isset($context[$input])) {
                $query[$parameter] = $context[$input];
            }
        }
        return $path . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    /** @return array{int,int,int}|Response */
    private function operator(Request $request): array|Response
    {
        $user = $this->app->auth()->refreshUser();
        if ($user === null) {
            return $this->app->redirect('/login');
        }
        $roles = (array) ($user['roles'] ?? []);
        if (in_array('admin', $roles, true)) {
            return $this->app->redirect('/admin');
        }
        if (!in_array('customer', $roles, true)) {
            return $this->app->render('customer/store-products-unavailable', [], 404);
        }
        return [$this->identifier($user['customer_id'] ?? null), $this->identifier($request->route('id')), $this->identifier($user['id'] ?? null)];
    }

    private function savedDate(mixed $input): ?string
    {
        if ($input === null || $input === '') { return null; }
        if (!is_string($input) || preg_match('/\A[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}\z/D', $input) !== 1) {
            throw new DomainException('Invalid saved date.');
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $input, new \DateTimeZone('UTC'));
        if ($date === false || $date->format('Y-m-d') !== $input) { throw new DomainException('Invalid saved date.'); }
        return $input;
    }

    private function identifier(mixed $value): int
    {
        if (!is_string($value) && !is_int($value)) {
            throw new DomainException('A saved reference could not be verified.');
        }
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            throw new DomainException('A saved reference could not be verified.');
        }
        return $id;
    }

    /** @return array{productsPath:string,quotesPath:string,workspaceSection:string} */
    private function links(int $service): array
    {
        $base = '/services/' . $service . '/store';
        return ['productsPath' => $base . '/products', 'quotesPath' => $base . '/quotes', 'workspaceSection' => 'products'];
    }
}
