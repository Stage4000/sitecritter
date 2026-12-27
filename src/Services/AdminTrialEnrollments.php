<?php
declare(strict_types=1);
namespace App\Services;

use App\Application;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use PDO;
use RuntimeException;

/** Read-only operational inventory; never enrollment, billing or runtime authority. */
final class AdminTrialEnrollments
{
    public const STATES = ['all' => 'All trials', 'pending' => 'Pending', 'active' => 'Active',
        'ended' => 'Trial period ended', 'converted' => 'Converted', 'canceled' => 'Canceled',
        'attention' => 'Needs attention'];

    public function __construct(private readonly Application $app) {}

    /** @return array{state:string,q:string,before:?array{at:string,id:int}} */
    public static function filters(mixed $state, mixed $search, mixed $cursor): array
    {
        $state ??= 'all'; $search ??= '';
        if (!is_string($state) || !isset(self::STATES[$state]) || !is_string($search)
            || preg_match('//u', $search) !== 1 || mb_strlen($search) > 120 || preg_match('/[\x00-\x1f\x7f]/', $search)) {
            throw new InvalidArgumentException('Choose a trial filter and a customer search of at most 120 characters.');
        }
        $before = null;
        if ($cursor !== null) {
            if (!is_string($cursor) || strlen($cursor) > 45
                || preg_match('/\A([1-9][0-9]{3}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}Z)~([1-9][0-9]*)\z/D', $cursor, $m) !== 1) {
                throw new InvalidArgumentException('Open the first page of trial records.');
            }
            $at = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z', $m[1], new DateTimeZone('UTC'));
            $id = PlatformSuperAdmin::id($m[2]);
            if ($at === false || $at->format('Y-m-d\TH:i:s\Z') !== $m[1] || $id === null) {
                throw new InvalidArgumentException('Open the first page of trial records.');
            }
            $before = ['at' => $at->format('Y-m-d H:i:s'), 'id' => $id];
        }
        return ['state' => $state, 'q' => trim($search), 'before' => $before];
    }

    /** @param array{state:string,q:string,before:?array{at:string,id:int}} $filters */
    public static function url(array $filters, ?string $before = null): string
    {
        $query = ['view' => 'enrollments', 'state' => $filters['state'], 'q' => $filters['q']];
        if ($before !== null) { $query['before'] = $before; }
        return '/admin/trial-offers?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    /** @param array{state:string,q:string,before:?array{at:string,id:int}} $filters
     * @return array{records:list<array<mixed>>,next:?string,first:string}
     */
    public function read(array $filters): array
    {
        $authority = new PlatformSuperAdmin($this->app);
        if ($authority->currentAccess() === null) { throw new RuntimeException('Direct Super admin access required.'); }
        $clauses = []; $values = [];
        if (in_array($filters['state'], ['pending', 'active', 'converted', 'canceled'], true)) {
            $clauses[] = 'e.status=?'; $values[] = $filters['state'];
        } elseif ($filters['state'] === 'ended') {
            $clauses[] = "e.status IN ('pending','active') AND e.trial_ends_at<=UTC_TIMESTAMP()";
        } elseif ($filters['state'] === 'attention') {
            $clauses[] = "(s.id IS NULL OR sub.id IS NULL OR (e.status='converted' AND i.id IS NULL)
                OR (e.status IN ('pending','active') AND (s.status='failed' OR s.billing_status<>'trialing'
                    OR sub.status<>'trialing' OR sub.current_amount<>e.paid_amount OR sub.currency<>e.currency)))";
        }
        if ($filters['q'] !== '') {
            $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $filters['q']).'%';
            $clauses[] = "(c.name LIKE ? ESCAPE '!' OR c.billing_email LIKE ? ESCAPE '!')";
            $values[] = $pattern; $values[] = $pattern;
        }
        if ($filters['before'] !== null) {
            $clauses[] = '(e.accepted_at<? OR (e.accepted_at=? AND e.customer_id<?))';
            $values = [...$values, $filters['before']['at'], $filters['before']['at'], $filters['before']['id']];
        }
        $query = $this->app->db()->pdo()->prepare('SELECT e.customer_id,e.service_id,e.plan_id,e.accepted_by,
            e.offer_revision,e.trial_days,e.paid_amount,e.currency,e.terms_sha256,e.accepted_at,
            e.trial_starts_at,e.trial_ends_at,e.status,e.converted_at,e.converted_invoice_id,e.canceled_at,
            CASE WHEN OCTET_LENGTH(e.accepted_terms)<=8192 THEN e.accepted_terms ELSE NULL END AS accepted_terms,
            c.name AS customer_name,c.billing_email,s.id AS owned_service_id,s.status AS service_status,
            s.billing_status,sub.id AS subscription_id,sub.status AS subscription_status,
            sub.current_amount AS subscription_amount,sub.currency AS subscription_currency,
            i.id AS owned_invoice_id,i.status AS invoice_status,o.id AS owned_invoice_order_id,UTC_TIMESTAMP() AS database_now
            FROM signup_trial_enrollments e JOIN customers c ON c.id=e.customer_id
            LEFT JOIN services s ON s.id=e.service_id AND s.customer_id=e.customer_id AND s.plan_id=e.plan_id
                AND s.service_type=\'website_hosting\'
            LEFT JOIN subscriptions sub ON sub.service_id=s.id AND sub.customer_id=e.customer_id
            LEFT JOIN invoices i ON i.id=e.converted_invoice_id AND i.customer_id=e.customer_id
            LEFT JOIN orders o ON o.id=i.order_id AND o.customer_id=e.customer_id'.
            ($clauses === [] ? '' : ' WHERE '.implode(' AND ', $clauses)).'
            ORDER BY e.accepted_at DESC,e.customer_id DESC LIMIT 26');
        $query->execute($values); $rows = $query->fetchAll(PDO::FETCH_ASSOC);
        $more = count($rows) > 25; $rows = array_slice($rows, 0, 25); $records = [];
        foreach ($rows as $row) {
            try { $terms = SignupTrialConversionTerms::accepted($row); }
            catch (\Throwable) { $terms = null; }
            $records[] = ['customer_id' => (int)$row['customer_id'], 'customer_name' => (string)$row['customer_name'],
                'billing_email' => (string)$row['billing_email'], 'state' => (string)$row['status'], 'terms' => $terms,
                'accepted_at' => (string)$row['accepted_at'], 'ends_at' => (string)$row['trial_ends_at'],
                'ended' => in_array($row['status'], ['pending', 'active'], true) && $row['trial_ends_at'] <= $row['database_now'],
                'service_id' => PlatformSuperAdmin::id($row['owned_service_id']),
                'service_state' => $row['service_status'], 'billing_state' => $row['billing_status'],
                'subscription_state' => $row['subscription_status'], 'converted_at' => $row['converted_at'],
                'subscription_rate_matches' => $terms === null || $row['subscription_id'] === null ? null
                    : $row['subscription_amount'] === $terms['paid_amount'] && $row['subscription_currency'] === $terms['currency'],
                'invoice_id' => PlatformSuperAdmin::id($row['owned_invoice_id']), 'invoice_state' => $row['invoice_status'],
                'invoice_linkable' => PlatformSuperAdmin::id($row['owned_invoice_order_id']) !== null,
                'canceled_at' => $row['canceled_at']];
        }
        // Release fetched data if current direct authority changed during the read.
        if ($authority->currentAccess() === null) { throw new RuntimeException('Direct Super admin access required.'); }
        $last = $rows === [] ? null : $rows[count($rows)-1];
        $cursor = $more && $last !== null ? str_replace(' ', 'T', $last['accepted_at']).'Z~'.$last['customer_id'] : null;
        return ['records' => $records, 'next' => $cursor === null ? null : self::url($filters, $cursor), 'first' => self::url($filters)];
    }
}
