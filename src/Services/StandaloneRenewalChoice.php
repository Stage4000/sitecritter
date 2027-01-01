<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use DomainException;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Revocable per-registration preference for the simulated registrar only.
 * Never updates the registrar auto-renew flag or any shared billing mandate.
 *
 * @phpstan-type Decision array{choice:string,revision:int,at:string,expired:bool,amount:string,terms:string}
 */
final class StandaloneRenewalChoice
{
    private const CHANGED = 'The saved renewal details have changed. Review the current choice and rate before trying again.';

    public function __construct(private readonly Application $app) {}

    /**
     * @param array<string,mixed> $registration The saved registration shown next to the form.
     * @return Decision
     */
    public function review(int $domain, array $registration): array
    {
        $owner = (new StandaloneDomainOrder($this->app))->owner();
        $decision = $this->current($owner['customer'], $domain, false);
        // The receipt and the current choice are read separately. Never mix
        // the displayed domain or price with a newer registration.
        if (!hash_equals($decision['terms'], self::terms($registration))) {
            throw new DomainException(self::CHANGED);
        }
        return $decision;
    }

    /**
     * The preference revision does not version the underlying annual terms.
     * This comparison value supplies neither authority nor a price.
     * @param array<string,mixed> $row
     */
    private static function terms(array $row): string
    {
        return hash('sha256', json_encode([
            (string) $row['service_id'], (string) $row['order_id'], $row['domain_name'],
            $row['expires_at'], $row['renewal_amount'],
        ], JSON_THROW_ON_ERROR));
    }

    /** @return Decision */
    private function current(int $customer, int $domain, bool $lock): array
    {
        $pdo = $this->app->db()->pdo();
        $suffix = $lock ? ' FOR UPDATE' : '';
        $stmt = $pdo->prepare("SELECT t.service_id, t.order_id, t.domain_name, t.expires_at,
                   t.renewal_choice, t.accepted_at, t.renewal_amount,
                   (t.expires_at <= UTC_TIMESTAMP()) AS expired
            FROM domain_registration_terms t
            JOIN services s ON s.id=t.service_id AND s.customer_id=t.customer_id
            JOIN domains d ON d.id=t.domain_id AND d.service_id=s.id AND d.customer_id=t.customer_id
                AND BINARY d.domain_name=BINARY t.domain_name
            JOIN orders o ON o.id=t.order_id AND o.customer_id=t.customer_id
            WHERE t.service_id=? AND t.customer_id=? AND t.registrar_provider='simulated'
                AND t.currency='USD' AND t.term_years=1 AND s.service_type='domain_service'
                AND s.status='simulated' AND s.parent_service_id IS NULL AND o.status='simulated'
                AND d.registrar_status='simulated' AND d.registrar_auto_renew=0" . $suffix);
        $stmt->execute([$domain, $customer]);
        $term = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($term === false) {
            throw new DomainException(self::CHANGED);
        }
        // Select the last revision before checking its owner. A broken binding
        // must not restore an older consent or the checkout default.
        $stmt = $pdo->prepare('SELECT revision, customer_id, renewal_choice, renewal_amount, currency, term_years, terms_version, accepted_at
            FROM standalone_renewal_choices WHERE service_id=? ORDER BY revision DESC LIMIT 1' . $suffix);
        $stmt->execute([$domain]);
        $latest = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($latest !== false && ((int) $latest['customer_id'] !== $customer || (int) $latest['revision'] < 1
            || $latest['terms_version'] !== 'standalone-choice-v1'
            || $latest['currency'] !== 'USD' || (int) $latest['term_years'] !== 1
            || $latest['renewal_amount'] !== $term['renewal_amount'])) {
            throw new DomainException(self::CHANGED);
        }
        $row = $latest === false ? $term : $latest;
        if (!in_array($row['renewal_choice'], ['manual', 'automatic'], true)) {
            throw new DomainException(self::CHANGED);
        }
        return ['choice'=>$row['renewal_choice'], 'revision'=>(int) ($row['revision'] ?? 0), 'terms'=>self::terms($term),
            'at'=>(string) $row['accepted_at'], 'expired'=>(bool) $term['expired'],
            'amount'=>RecurringPrice::line($term['renewal_amount'], 'USD', 1)['unit']];
    }

    public function change(int $domain, int $revision, string $choice, string $reviewedTerms): void
    {
        if (!in_array($choice, ['manual', 'automatic'], true)) {
            throw new DomainException(self::CHANGED);
        }
        $pdo = $this->app->db()->pdo();
        $this->app->auth()->refreshUser();
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql' || !$pdo->beginTransaction()) {
            throw new RuntimeException('Renewal choices need transactional storage.');
        }
        try {
            $owner = (new StandaloneDomainOrder($this->app))->owner(true);
            $current = $this->current($owner['customer'], $domain, true);
            if (!hash_equals($current['terms'], $reviewedTerms)
                || $current['revision'] !== $revision || $choice === $current['choice']
                || ($choice === 'automatic' && $current['expired'])) {
                throw new DomainException(self::CHANGED);
            }
            $insert = $pdo->prepare("INSERT INTO standalone_renewal_choices
                (service_id, revision, customer_id, actor_user_id, renewal_choice, renewal_amount,
                 currency, term_years, terms_version, accepted_at)
                VALUES (?, ?, ?, ?, ?, ?, 'USD', 1, 'standalone-choice-v1', UTC_TIMESTAMP())");
            $insert->execute([$domain, $revision + 1, $owner['customer'], $owner['actor'], $choice, $current['amount']]);
            $this->app->audit()->log($owner['actor'], 'domain.renewal_choice_saved', 'service', $domain,
                ['revision'=>$revision + 1, 'renewal'=>$choice]);
            if (!$pdo->commit()) {
                throw new RuntimeException('Renewal choice could not be confirmed.');
            }
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
    }
}
