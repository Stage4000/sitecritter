<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Support\CsrfToken;
use App\Support\FlashMessages;
use App\Services\PaidAccessOffers;
use DomainException;
use Throwable;

final class PaidAccessController
{
    public function __construct(private readonly Application $app)
    {
    }

    public function index(Request $request): Response { return $this->handle($request, 'index'); }
    public function create(Request $request): Response { return $this->handle($request, 'create'); }
    public function edit(Request $request): Response { return $this->handle($request, 'edit'); }
    public function review(Request $request): Response { return $this->handle($request, 'review'); }

    private function handle(Request $request, string $action): Response
    {
        $isList = $action === 'index';
        try {
            $user = $this->app->auth()->refreshUser();
            if ($user === null) {
                return $this->app->redirect('/login');
            }
            if (in_array('admin', (array) ($user['roles'] ?? []), true)) {
                return $this->app->redirect('/admin');
            }
            if (!in_array('customer', (array) ($user['roles'] ?? []), true)) {
                throw new DomainException('Offer drafts are unavailable.');
            }
            $customerId = $this->number($user['customer_id'] ?? null);
            $actorId = $this->number($user['id'] ?? null);
            $serviceId = $this->number($request->route('id'));
            $offerId = $action === 'edit' || $action === 'review' ? $this->number($request->route('offerId')) : null;
            $before = $isList && $request->input('before') !== null ? $this->number($request->input('before')) : null;
            $copyFrom = $action === 'create' && $request->method() === 'GET' && $request->input('copy') !== null
                ? $this->number($request->input('copy')) : null;
            $offers = $this->app->paidAccessOffers();
            $comparisonAllowed = $action === 'review' && !$this->app->auth()->inCustomerSupport();
            $page = $offers->workspace($customerId, $serviceId, $offerId ?? $copyFrom, $before, $isList, $comparisonAllowed);
            $copiedOffer = $copyFrom !== null ? $this->copySource($page['offer']) : null;
            if ($copiedOffer !== null) {
                // Use the existing same-site lookup only to start a new editor.
                // The copy always saves through the normal revision-zero create.
                $page['offer'] = null;
            }
        } catch (DomainException) {
            return $this->app->render('customer/paid-access-unavailable', [], 404);
        } catch (Throwable) {
            return $this->app->render('customer/paid-access-unavailable', [], 503);
        }

        $path = '/services/' . $serviceId . '/paid-access';
        $page += ['workspaceSection' => 'paid-access', 'workspaceOfferIndex' => $isList, 'offersPath' => $path, 'comparisonAllowed'=>$comparisonAllowed];
        if ($isList || $action === 'review') {
            $response = $this->app->render('customer/paid-access-' . $action, $page);
            return $action !== 'review' ? $response : $response->withHeaders([
                'Cache-Control'=>'private, no-store', 'Referrer-Policy'=>'no-referrer',
            ]);
        }

        $offer = $page['offer'];
        $values = [
            'name' => $offer['name'] ?? '', 'term' => $offer['term'] ?? 'once',
            'price' => $offer !== null ? PaidAccessOffers::formatPrice((int) $offer['amount_minor']) : '',
            'pages' => $offer['pages'] ?? [],
        ];
        if ($copiedOffer !== null) {
            $values = [
                'name' => mb_substr('Copy of ' . $copiedOffer['name'], 0, 150, 'UTF-8'),
                'term' => $copiedOffer['term'],
                'price' => PaidAccessOffers::formatPrice($copiedOffer['amount_minor']),
                'pages' => array_values(array_intersect($copiedOffer['pages'], array_column($page['pages'], 'id'))),
            ];
        }
        $key = $offer === null && $request->method() === 'GET' ? bin2hex(random_bytes(16)) : '';
        $revision = (int) ($offer['revision'] ?? 0);
        $notice = '';
        $status = 200;
        if ($request->method() === 'POST') {
            $raw = $request->only(['name', 'term', 'price', 'pages', 'create_key']);
            foreach (['name', 'term', 'price'] as $field) {
                $values[$field] = is_string($raw[$field]) ? $raw[$field] : '';
            }
            $values['pages'] = is_array($raw['pages']) ? array_filter($raw['pages'], 'is_scalar') : [];
            $key = is_string($raw['create_key']) ? $raw['create_key'] : '';
            try {
                $token = $request->input('_csrf');
                if (!is_string($token) || !CsrfToken::verify($token)) {
                    throw new DomainException('Your session needs refreshing. Review your edits and save again.');
                }
                $revision = $this->number($request->input('revision'), 0);
                $saved = $offers->save($customerId, $serviceId, $offerId, $revision, $raw, $actorId);
                FlashMessages::add('success', 'Offer draft saved.');
                return $this->app->redirect($path . '/' . $saved . '/review');
            } catch (DomainException $error) {
                $notice = $error->getMessage();
                $status = $error->getCode() === 409 ? 409 : 422;
            } catch (Throwable) {
                $notice = 'We could not confirm the save. Check your saved offers before copying your edits.';
                $status = 503;
            }
        }

        $response = $this->app->render('customer/paid-access-editor', $page + [
            'values' => $values, 'createKey' => $key, 'revision' => $revision, 'notice' => $notice,
            'copiedOffer' => $copiedOffer,
            'setupOnly' => $action === 'create' && $request->method() === 'GET'
                && $offer === null && $copiedOffer === null && $page['pages'] === [],
            'recovery' => $status === 409 || $status === 503,
        ], $status);
        return $copiedOffer === null ? $response : $response->withHeaders(['Cache-Control' => 'private, no-store']);
    }

    /**
     * @param array<mixed>|null $offer
     * @return array{id:int,name:string,term:string,amount_minor:int,pages:list<int>}
     */
    private function copySource(?array $offer): array
    {
        if ($offer === null || !is_string($offer['name'] ?? null) || !is_string($offer['term'] ?? null)
            || !is_array($offer['pages'] ?? null) || !array_is_list($offer['pages'])) {
            throw new DomainException('Offer draft unavailable.');
        }
        $pages = [];
        foreach (array_keys($offer['pages']) as $index) { $pages[] = $this->number($offer['pages'][$index]); }
        return [
            'id' => $this->number($offer['id'] ?? null),
            'name' => $offer['name'],
            'term' => $offer['term'],
            'amount_minor' => $this->number($offer['amount_minor'] ?? null, 0),
            'pages' => $pages,
        ];
    }

    private function number(mixed $raw, int $min = 1): int
    {
        $value = is_int($raw) || is_string($raw) ? filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min]]) : false;
        if ($value === false) {
            throw new DomainException('The saved draft reference could not be verified.', 409);
        }
        return $value;
    }
}
