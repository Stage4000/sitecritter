<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\AnnualDomainOffers;
use App\Services\DomainWebsiteLinks;
use App\Services\PlatformSuperAdmin;
use App\Services\StandaloneDomainOrder;
use App\Services\StandaloneRenewalChoice;
use App\Support\CsrfToken;
use DomainException;
use RuntimeException;

final class DomainOrderController
{
    private const REVIEWS = 'annual_domain_reviews';
    private const HEADERS = [
        'Cache-Control' => 'private, no-store',
        'Referrer-Policy' => 'no-referrer',
        'X-Robots-Tag' => 'noindex',
    ];

    public function __construct(private readonly Application $app) {}

    /** @psalm-api Domain search, review and receipts are dispatched by the router. */
    public function handle(Request $request): Response
    {
        if (!AnnualDomainOffers::enabled($this->app)) {
            return self::unavailable();
        }
        $user = $this->app->auth()->refreshUser();
        if ($user === null && $request->method() === 'GET') {
            return $this->app->redirect('/login')->withHeaders(self::HEADERS);
        }
        if ($user === null || !PlatformSuperAdmin::isDirectSession() || $user['roles'] !== ['customer']
            || empty($user['customer_id']) || ($request->method() === 'POST' && !CsrfToken::verifyInput($request->bodyInput('_csrf')))) {
            return new Response('Sign in as the customer and reopen Domains.', 403, self::HEADERS);
        }

        $orders = new StandaloneDomainOrder($this->app);
        try {
            if ($request->method() === 'POST') {
                if ($request->route('id') !== null) {
                    return $this->manage($request, $orders);
                }
                if ($request->path() === '/domains/order') {
                    return $this->place($request, $orders);
                }
                return $this->search($request, $orders);
            }
            if ($request->route('id') !== null) {
                $id = self::number($request->route('id'));
                if ($id === null) {
                    return self::unavailable();
                }
                $record = $orders->records($id)['records'][0] ?? null;
                if ($record === null) {
                    return self::unavailable();
                }
                try {
                    $link = (new DomainWebsiteLinks($this->app))->review($id);
                } catch (DomainException | RuntimeException) {
                    // A link lookup must never hide the saved term dates or
                    // imply that the customer needs to buy this name again.
                    $link = null;
                }
                try {
                    $decision = (new StandaloneRenewalChoice($this->app))->review($id);
                } catch (DomainException | RuntimeException) {
                    $decision = null;
                }
                return $this->page(['record'=>$record, 'link'=>$link, 'decision'=>$decision]);
            }
            $before = self::number($request->input('before'));
            $window = $orders->records(null, $before);
            try {
                $paired = new \App\Services\DomainWebsiteOrder($this->app);
                $window['pairedOrders'] = $paired->history()['recent'] !== [] || $paired->websites() !== [];
            } catch (DomainException | RuntimeException) {
                // A combined order lookup must not hide existing registrations.
                $window['pairedOrders'] = false;
            }
            $window['ending'] = self::domainInput($request->input('ending'));
            $window['older'] = $before !== null;
            return $this->page($window + ['offers' => (new AnnualDomainOffers($this->app))->listing()]);
        } catch (DomainException) {
            return new Response('Check your account details or sign in again.', 403, self::HEADERS);
        } catch (RuntimeException) {
            return $this->page(['problem' => 'We couldn’t confirm the latest domain records. Check your saved domains before trying again.'], 503);
        }
    }

    private function manage(Request $request, StandaloneDomainOrder $orders): Response
    {
        $domain = self::number($request->route('id'));
        if ($domain === null || $orders->records($domain)['records'] === []) {
            return self::unavailable();
        }
        $revision = self::formValue($request->bodyInput('revision'));
        $version = $revision === '0' ? 0 : self::number($revision);
        if (str_ends_with($request->path(), '/renewal')) {
            $target = ['renewalReturn'=>$domain];
            $preference = self::formValue($request->bodyInput('choice'));
            if ($version === null || !in_array($preference, ['manual','automatic'], true)
                || $request->bodyInput('confirm') !== 'yes') {
                return $this->page($target + ['problem'=>'Confirm the renewal choice for this domain.'], 422);
            }
            try {
                (new StandaloneRenewalChoice($this->app))->change($domain, $version, $preference);
            } catch (DomainException $error) {
                return $this->page($target + ['problem'=>$error->getMessage()], 409);
            } catch (RuntimeException) {
                return $this->page($target + ['problem'=>'We couldn’t confirm the change. Check the saved choice before trying again.'], 503);
            }
            return $this->app->redirect('/domains/' . $domain . '#renewal', 303)->withHeaders(self::HEADERS);
        }
        $choice = self::formValue($request->bodyInput('website'));
        $action = self::formValue($request->bodyInput('intent'));
        if ($version === null || $request->bodyInput('confirm') !== 'yes') {
            return $this->page(['returnTo'=>$domain, 'problem'=>'Review the website and confirm this change.'], 422);
        }

        $links = new DomainWebsiteLinks($this->app);
        try {
            if ($action === 'unlink' && $request->bodyInput('website') === null) {
                $links->unlink($domain, $version);
            } elseif ($action === 'link' && $choice !== null && preg_match('/\A([1-9][0-9]*)\.([1-9][0-9]*)\z/', $choice, $parts)
                && ($host = self::number($parts[1])) !== null && ($site = self::number($parts[2])) !== null) {
                $links->link($domain, $version, $host, $site);
            } else {
                return $this->page(['returnTo'=>$domain, 'problem'=>'Choose an available website.'], 422);
            }
        } catch (DomainException $error) {
            return $this->page(['returnTo'=>$domain, 'problem'=>$error->getMessage()], 409);
        } catch (RuntimeException) {
            return $this->page(['returnTo'=>$domain,
                'problem'=>'We couldn’t confirm this change. Check the saved website link before trying again.'], 503);
        }
        return $this->app->redirect('/domains/' . $domain . '#website-link', 303)->withHeaders(self::HEADERS);
    }

    private static function formValue(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }

    private static function number(mixed $value): ?int
    {
        if (!is_string($value) || !preg_match('/\A[1-9][0-9]*\z/', $value)) {
            return null;
        }
        return filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
    }

    private static function domainInput(mixed $input): string
    {
        return is_string($input) && strlen($input) <= 255 ? $input : '';
    }

    private function search(Request $request, StandaloneDomainOrder $orders): Response
    {
        $name = self::domainInput($request->bodyInput('name'));
        try {
            $terms = $orders->review($name);
        } catch (DomainException $e) {
            return $this->page(['name' => $name, 'problem' => $e->getMessage(),
                'offers' => (new AnnualDomainOffers($this->app))->listing()], 422);
        }
        // Keep several tabs independent. Submitted prices, names and account IDs
        // can never replace the server's review.
        $key = bin2hex(random_bytes(16));
        $pending = is_array($_SESSION[self::REVIEWS] ?? null)
            ? array_slice($_SESSION[self::REVIEWS], -7, null, true) : [];
        $pending[$key] = ['terms' => $terms, 'issued' => time()];
        $_SESSION[self::REVIEWS] = $pending;

        return $this->page(['review' => $terms, 'key' => $key]);
    }

    private function place(Request $request, StandaloneDomainOrder $orders): Response
    {
        $key = $request->bodyInput('review');
        $saved = is_string($key) ? ($_SESSION[self::REVIEWS][$key] ?? null) : null;
        $owner = $orders->owner();
        if (!is_string($key) || !is_array($saved) || !is_array($saved['terms'] ?? null)
            || ($saved['terms']['customer'] ?? null) !== $owner['customer']
            || ($saved['terms']['actor'] ?? null) !== $owner['actor']) {
            return $this->page(['problem' => 'That review isn’t available. Check your saved domains or start a new search.'], 409);
        }
        $choice = $request->bodyInput('renewal');
        try {
            if (!in_array($choice, ['manual', 'automatic'], true) || $request->bodyInput('accept') !== 'yes') {
                return $this->page(['review' => $orders->currentReview($saved, $owner), 'key' => $key, 'choice' => $choice,
                    'problem' => 'Choose a renewal option and confirm the contact and prices.'], 422);
            }
            $id = $orders->place($key, $saved, $choice);
        } catch (DomainException $e) {
            return $this->page(['problem' => $e->getMessage()], 409);
        }
        return $this->app->redirect('/domains/' . $id, 303)->withHeaders(self::HEADERS);
    }

    /** @param array<string,mixed> $data */
    private function page(array $data, int $status = 200): Response
    {
        $body = $this->app->view()->render('customer/domain-order', ['order' => $data, 'responseStatus' => $status]);
        return new Response($body, $status, self::HEADERS + ['Content-Type' => 'text/html; charset=utf-8']);
    }

    private static function unavailable(): Response
    {
        return new Response('Domain unavailable.', 404, self::HEADERS);
    }
}
