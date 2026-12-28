<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use DomainException;
use PDO;
use RuntimeException;
use Throwable;

final class PaidAccessOffers
{
    public const TERMS = ['once' => 'One payment', 'monthly' => 'Monthly subscription', 'yearly' => 'Yearly subscription'];
    public const MAX_PAGES = 30;
    private const PAGE_SIZE = 25;

    public function __construct(private readonly Application $app, private readonly PaidAccessCheckout $checkout)
    {
    }

    /** @return array{service:array{id:int},website:array<mixed>,canEdit:bool,offer:array<mixed>|null,offers:list<array<mixed>>,pages:list<array<mixed>>,before:?int,nextBefore:?int,canAcceptPayments:bool,previousOffer:array{revision:int,name:string,term:string,amount_minor:int,pages:list<int>}|null} */
    public function workspace(int $customerId, int $serviceId, ?int $offerId, ?int $before, bool $list, bool $compare = false): array
    {
        $site = $this->ownedSite($customerId, $serviceId);
        $websiteId = (int) $site['id'];
        $offer = null;
        $previousOffer = null;
        $offers = [];
        $pages = [];
        $nextBefore = null;

        if ($list) {
            $offers = $this->rows('SELECT o.id, r.revision, r.name, r.term, r.currency, r.amount_minor
                FROM paid_access_offers o INNER JOIN paid_access_offer_revisions r
                    ON r.website_id = o.website_id AND r.offer_id = o.id AND r.revision = o.current_revision
                WHERE o.website_id = :website AND o.id < :before ORDER BY o.id DESC LIMIT ' . (self::PAGE_SIZE + 1),
                ['website' => $websiteId, 'before' => $before ?? PHP_INT_MAX]);
            if (count($offers) > self::PAGE_SIZE) {
                array_pop($offers);
                $nextBefore = (int) $offers[self::PAGE_SIZE - 1]['id'];
            }
        } else {
            if ($offerId !== null) {
                $offer = $this->rows('SELECT o.id, r.revision, r.name, r.term, r.currency, r.amount_minor, r.page_ids_json
                    FROM paid_access_offers o INNER JOIN paid_access_offer_revisions r
                        ON r.website_id = o.website_id AND r.offer_id = o.id AND r.revision = o.current_revision
                    WHERE o.website_id = :website AND o.id = :offer', ['website' => $websiteId, 'offer' => $offerId])[0] ?? null;
                if ($offer === null) {
                    throw new DomainException('Offer draft unavailable.');
                }
                $offer['pages'] = $this->pageIds(json_decode((string) $offer['page_ids_json'], true, 512, JSON_THROW_ON_ERROR));
                if ($compare && (int) $offer['revision'] > 1) {
                    $previousOffer = $this->previousOffer($websiteId, $offerId, (int) $offer['revision'] - 1);
                }
            }
            $pages = $this->rows('SELECT id, title, slug FROM website_pages WHERE website_id = :website ORDER BY title, id', ['website' => $websiteId]);
        }

        return [
            'service' => ['id' => $serviceId], 'website' => $site, 'canEdit' => true,
            'offer' => $offer, 'offers' => $offers, 'pages' => $pages, 'before' => $before, 'nextBefore' => $nextBefore,
            'canAcceptPayments' => $this->checkout->isAvailable(), 'previousOffer' => $previousOffer,
        ];
    }

    /** @return array{revision:int,name:string,term:string,amount_minor:int,pages:list<int>}|null */
    private function previousOffer(int $website, int $offer, int $revision): ?array
    {
        $prior = $this->rows('SELECT name,term,currency,amount_minor,page_ids_json
            FROM paid_access_offer_revisions WHERE website_id=:website AND offer_id=:offer AND revision=:revision',
            ['website'=>$website, 'offer'=>$offer, 'revision'=>$revision])[0] ?? null;
        if ($prior === null || !is_string($prior['name'] ?? null) || !is_string($prior['term'] ?? null)
            || !isset(self::TERMS[$prior['term']]) || ($prior['currency'] ?? null) !== 'USD'
            || !is_string($prior['page_ids_json'] ?? null)) {
            return null;
        }
        $amount = filter_var($prior['amount_minor'] ?? null, FILTER_VALIDATE_INT,
            ['options'=>['min_range'=>1,'max_range'=>99_999_999]]);
        if ($amount === false) { return null; }
        try {
            $pages = $this->pageIds(json_decode($prior['page_ids_json'], true, 512, JSON_THROW_ON_ERROR));
        } catch (\JsonException|DomainException) {
            return null;
        }
        return ['revision'=>$revision, 'name'=>$prior['name'], 'term'=>$prior['term'], 'amount_minor'=>$amount, 'pages'=>$pages];
    }

    /** @param array<mixed> $input */
    public function save(int $customerId, int $serviceId, ?int $offerId, int $revision, array $input, int $actorId): int
    {
        if (($offerId === null && $revision !== 0) || ($offerId !== null && ($revision < 1 || $revision >= 4_294_967_295))) {
            throw new DomainException('The saved draft version could not be verified.', 409);
        }
        $key = $input['create_key'] ?? null;
        if ($offerId === null && (!is_string($key) || preg_match('/\A[a-f0-9]{32}\z/D', $key) !== 1)) {
            throw new DomainException('Open a new offer before saving this draft.', 409);
        }
        $terms = $this->terms($input);
        $pageIds = $this->pageIds($input['pages'] ?? null);
        $terms['page_ids_json'] = json_encode($pageIds, JSON_THROW_ON_ERROR);

        $pdo = $this->app->db()->pdo();
        $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        if ($lock !== '') {
            $engines = $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()
                AND ENGINE = 'InnoDB' AND TABLE_NAME IN ('paid_access_offers', 'paid_access_offer_revisions',
                    'audit_logs', 'websites', 'services', 'plans', 'website_pages', 'users', 'user_roles', 'roles')");
            if ($engines === false || (int) $engines->fetchColumn() !== 10) {
                throw new RuntimeException('Offer draft writes require transactional storage.');
            }
        }
        if ($pdo->inTransaction() || !$pdo->beginTransaction()) {
            throw new RuntimeException('Could not start an offer draft transaction.');
        }
        try {
            PaidAccessActor::requireCurrent($pdo, $actorId, $customerId, $lock);
            $site = $this->ownedSite($customerId, $serviceId, $lock);
            $websiteId = (int) $site['id'];
            if ($offerId === null) {
                $initial = $this->rows('SELECT o.id, r.name, r.term, r.currency, r.amount_minor, r.page_ids_json
                    FROM paid_access_offers o INNER JOIN paid_access_offer_revisions r
                        ON r.website_id = o.website_id AND r.offer_id = o.id AND r.revision = 1
                    WHERE o.website_id = :website AND o.create_key = :create_key' . $lock,
                    ['website' => $websiteId, 'create_key' => (string) $key])[0] ?? null;
                if ($initial !== null) {
                    foreach ($terms as $field => $value) {
                        if ((string) $initial[$field] !== (string) $value) {
                            throw new DomainException('This form already saved an offer. Open your saved offers before trying again.', 409);
                        }
                    }
                    $this->commit($pdo);
                    return (int) $initial['id'];
                }
            }
            $this->requireSitePages($websiteId, $pageIds, $lock);
            if ($offerId === null) {
                $create = $pdo->prepare('INSERT INTO paid_access_offers (website_id, create_key, current_revision)
                    VALUES (:website, :create_key, 1)');
                $create->execute(['website' => $websiteId, 'create_key' => $key]);
                $offerId = (int) $pdo->lastInsertId();
            } else {
                $update = $pdo->prepare('UPDATE paid_access_offers SET current_revision = current_revision + 1
                    WHERE website_id = :website AND id = :offer AND current_revision = :current');
                $update->execute(['website' => $websiteId, 'offer' => $offerId, 'current' => $revision]);
                if ($update->rowCount() !== 1) {
                    throw new DomainException('This draft changed in another tab. Open the saved version to compare your edits.', 409);
                }
            }
            $write = $pdo->prepare('INSERT INTO paid_access_offer_revisions
                (website_id, offer_id, revision, name, term, currency, amount_minor, page_ids_json, created_at)
                VALUES (:website, :offer, :revision, :name, :term, :currency, :amount_minor, :page_ids_json, NOW())');
            $write->execute($terms + ['website' => $websiteId, 'offer' => $offerId, 'revision' => $revision + 1]);
            $this->app->audit()->log($actorId, 'paid_access.offer_draft_saved', 'paid_access_offer', $offerId, [
                'website_id' => $websiteId, 'revision' => $revision + 1,
            ]);
            $this->commit($pdo);
            return $offerId;
        } catch (Throwable $error) {
            if ($pdo->inTransaction() && !$pdo->rollBack()) {
                throw new RuntimeException('Could not confirm the offer draft rollback.', 0, $error);
            }
            throw $error;
        }
    }

    private function commit(PDO $pdo): void
    {
        if (!$pdo->commit()) {
            throw new RuntimeException('Could not confirm the offer draft save.');
        }
    }

    /**
     * @param array<mixed> $input
     * @return array{name:string,term:string,currency:string,amount_minor:int}
     */
    private function terms(array $input): array
    {
        $name = $input['name'] ?? null;
        if (!is_string($name) || strlen($name) > 600 || trim($name) === '' || preg_match('/\A[^\x00-\x1f\x7f]{1,150}\z/u', $name) !== 1) {
            throw new DomainException('Enter an offer name up to 150 characters.');
        }
        $term = $input['term'] ?? null;
        if (!is_string($term) || !isset(self::TERMS[$term])) {
            throw new DomainException('Choose a one-time payment, monthly subscription or yearly subscription.');
        }
        $price = $input['price'] ?? null;
        try {
            $amount = UsdAmount::minorUnits(is_string($price) ? trim($price) : null);
        } catch (RuntimeException $error) {
            throw new DomainException('Enter a USD price from 0.01 to 999,999.99 with up to two decimal places.', 0, $error);
        }
        return ['name' => trim($name), 'term' => $term, 'currency' => 'USD', 'amount_minor' => $amount];
    }

    /** @return list<int> */
    private function pageIds(mixed $raw): array
    {
        if (!is_array($raw) || !array_is_list($raw) || count($raw) < 1 || count($raw) > self::MAX_PAGES) {
            throw new DomainException('Choose between 1 and ' . self::MAX_PAGES . ' pages from this website.');
        }
        $ids = [];
        foreach ($raw as $value) {
            $id = is_int($value) || is_string($value) ? filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
            if ($id === false) {
                throw new DomainException('Choose only pages from this website.');
            }
            $ids[] = $id;
        }
        sort($ids, SORT_NUMERIC);
        return array_values(array_unique($ids));
    }

    /** @param list<int> $ids */
    private function requireSitePages(int $websiteId, array $ids, string $lock): void
    {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $pages = $this->rows('SELECT id FROM website_pages WHERE website_id = ? AND id IN (' . $placeholders . ')' . $lock,
            [$websiteId, ...$ids]);
        if (count($pages) !== count($ids)) {
            throw new DomainException('One of the selected pages is unavailable. Choose pages from this website.');
        }
    }

    /** @return array<mixed> */
    private function ownedSite(int $customerId, int $serviceId, string $lock = ''): array
    {
        $site = $this->rows('SELECT w.id, w.name, w.builder_enrolled, s.service_type, p.builder_enabled
            FROM websites w INNER JOIN services s ON s.id = w.service_id INNER JOIN plans p ON p.id = s.plan_id
            WHERE s.id = :service AND s.customer_id = :customer' . $lock,
            ['service' => $serviceId, 'customer' => $customerId])[0] ?? null;
        if ($site === null || !BuilderEnrollmentPolicy::allows($site + ['website' => $site])) {
            throw new DomainException('Website offer drafts are unavailable.');
        }
        return $site;
    }

    /**
     * @param array<int|string,int|string> $parameters
     * @return list<array<mixed>>
     */
    private function rows(string $sql, array $parameters): array
    {
        $query = $this->app->db()->pdo()->prepare($sql);
        $query->execute($parameters);
        return array_values($query->fetchAll(PDO::FETCH_ASSOC));
    }

    public static function formatPrice(int $minor): string
    {
        return intdiv($minor, 100) . '.' . str_pad((string) ($minor % 100), 2, '0', STR_PAD_LEFT);
    }
}
