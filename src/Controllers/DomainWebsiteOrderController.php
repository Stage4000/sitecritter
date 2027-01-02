<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\AnnualDomainOffers;
use App\Services\CustomerSupportGrants;
use App\Services\DomainWebsiteOrder;
use App\Services\StandaloneDomainOrder;
use App\Support\CsrfToken;
use DomainException;
use RuntimeException;

/** @phpstan-import-type Review from DomainWebsiteOrder */
final class DomainWebsiteOrderController
{
    private const HEADERS = [
        'Cache-Control' => 'private, no-store',
        'Referrer-Policy' => 'no-referrer',
        'X-Robots-Tag' => 'noindex',
    ];
    private const PATH = '/domains/website';
    private const REVIEWS = 'domain_website_reviews';

    public function __construct(private readonly Application $app) {}

    /** @psalm-api Routed under the test-only domain checkout. */
    public function handle(Request $request): Response
    {
        if (!AnnualDomainOffers::enabled($this->app)) {
            return self::missing();
        }
        $post = $request->method() === 'POST';
        if (!$post && $this->app->auth()->refreshUser() === null) {
            return $this->app->redirect('/login')->withHeaders(self::HEADERS);
        }
        if ($post && !CsrfToken::verifyInput($request->bodyInput('_csrf'))) {
            return $this->page(['error'=>'Your session changed. Reopen your orders before continuing.'], 403);
        }
        $orders = new DomainWebsiteOrder($this->app);
        try {
            if (!$orders->enabled()) {
                return self::missing();
            }
            try {
                $owner = (new StandaloneDomainOrder($this->app))->owner();
            } catch (DomainException) {
                return new Response('Sign in directly as the customer to review orders.', 403, self::HEADERS);
            }
            if ($request->route('id') !== null) {
                $id = CustomerSupportGrants::id($request->route('id'));
                $record = $id === null ? null : $orders->record($id);
                if ($id === null || $record === null) {
                    return self::missing();
                }
                if ($post) {
                    $key = self::field($request->bodyInput('retry'));
                    $saved = $_SESSION[self::REVIEWS][$key] ?? null;
                    $line = self::field($request->bodyInput('line'));
                    if (!is_array($saved) || ($saved['order'] ?? null) !== $id
                        || !is_int($saved['issued'] ?? null) || $request->bodyInput('confirm') !== 'yes') {
                        throw new DomainException('Reopen this order and confirm which item to retry.');
                    }
                    if (!$orders->attempt($id, $line, $saved['issued'])) {
                        return $this->receipt($orders->record($id),
                            'We couldn’t confirm this item at the saved terms. Check the order before trying again.');
                    }
                    return $this->saved($id);
                }
                return $this->receipt($record);
            }
            if (!$post) {
                $before = CustomerSupportGrants::id($request->input('before'));
                return $this->page(['sites' => $orders->websites()] + $orders->history($before));
            }
            if ($request->path() === self::PATH . '/review') {
                $name = self::field($request->bodyInput('name'));
                $plan = CustomerSupportGrants::id($request->bodyInput('website'));
                try {
                    $review = $orders->review($name, $plan ?? 0);
                } catch (DomainException $error) {
                    return $this->page(['sites'=>$orders->websites(), 'name'=>$name,
                        'selected'=>$plan, 'error'=>$error->getMessage()] + $orders->history(), 422);
                }
                return $this->page(['review'=>$review, 'key'=>self::remember($review)]);
            }

            $key = self::field($request->bodyInput('review'));
            /** @var Review|array{order:int,issued:int}|null $review */
            $review = $_SESSION[self::REVIEWS][$key] ?? null;
            if (!is_array($review) || !isset($review['terms'])
                || $review['terms']['customer'] !== $owner['customer']
                || $review['terms']['actor'] !== $owner['actor']) {
                throw new DomainException('That review isn’t available. Check your saved orders first.');
            }
            $choice = self::field($request->bodyInput('renewal'));
            if (!in_array($choice, ['manual','automatic'], true) || $request->bodyInput('accept') !== 'yes') {
                $fresh = $orders->review($review['terms']['domain'], $review['site']['plan']);
                if ($review['issued'] <= time() - 900 || $fresh['terms'] !== $review['terms'] || !hash_equals($fresh['site']['version'], $review['site']['version'])) {
                    throw new DomainException('Check the domain, website and prices again.');
                }
                return $this->page(['review'=>$review, 'key'=>$key, 'choice'=>$choice,
                    'error'=>'Choose a renewal option for this domain and confirm both items.'], 422);
            }
            return $this->saved($orders->place($key, $review, $choice));
        } catch (DomainException $error) {
            return $this->page(['error'=>$error->getMessage()], 409);
        } catch (RuntimeException) {
            return $this->page(['error'=>'We couldn’t confirm the result. Check saved orders before submitting again.'], 503);
        }
    }

    private static function field(mixed $value): string
    {
        return is_string($value) && strlen($value) <= 255 ? $value : '';
    }

    /** @param Review|array{order:int,issued:int} $data */
    private static function remember(array $data): string
    {
        $key = bin2hex(random_bytes(16));
        $window = is_array($_SESSION[self::REVIEWS] ?? null) ? array_slice($_SESSION[self::REVIEWS], -11, null, true) : [];
        $window[$key] = $data;
        $_SESSION[self::REVIEWS] = $window;
        return $key;
    }

    /** @param array<string,mixed>|null $record */
    private function receipt(?array $record, ?string $error = null): Response
    {
        if ($record === null) {
            return self::missing();
        }
        $key = $record['domain_service'] === null || $record['invoice_id'] === null
            ? self::remember(['order'=>(int) $record['id'], 'issued'=>time()]) : '';
        unset($record['line_key'], $record['request_digest'], $record['contact_digest'], $record['offer_version']);
        return $this->page(['record'=>$record, 'key'=>$key, 'error'=>$error], $error === null ? 200 : 409);
    }

    private function saved(int $id): Response
    {
        return $this->app->redirect(self::PATH . '/' . $id, 303)->withHeaders(self::HEADERS);
    }

    private static function missing(): Response
    {
        return new Response('Order unavailable.', 404, self::HEADERS);
    }

    /** @param array<string,mixed> $order */
    private function page(array $order, int $status = 200): Response
    {
        $body = $this->app->view()->render('customer/domain-website-order', ['order'=>$order,'responseStatus'=>$status]);
        return new Response($body, $status, self::HEADERS + ['Content-Type'=>'text/html; charset=utf-8']);
    }
}
