<?php
declare(strict_types=1);

use App\Services\CustomerDomainDirectory;
use Tests\Support\AnnualDomainFixture;

require_once dirname(__DIR__) . '/Support/AnnualDomainFixture.php';

// Populate the last schema before standalone offers. Neither a website subscription
// nor a historical line item is evidence of an accepted future registration price.
function seed_managed_domain_before_upgrade(PDO $db): array
{
    AnnualDomainFixture::legacyOwner($db);
    $db->exec("INSERT INTO subscriptions(id,customer_id,service_id,status,current_amount,next_invoice_at,created_at,updated_at)
        VALUES (60,60,60,'active',14.95,'2028-04-02 05:00:00',NOW(),NOW());
        INSERT INTO orders(id,customer_id,status,total_amount,paid_at,created_at,updated_at)
        VALUES (60,60,'paid',12.75,'2027-03-31 22:00:00',NOW(),NOW());
        INSERT INTO order_items(id,order_id,service_id,description,unit_amount,quantity,total_amount,created_at)
        VALUES (60,60,60,'Evergreen.com annual registration',12.75,1,12.75,NOW());");
    return managed_domain_snapshot($db);
}

function managed_domain_snapshot(PDO $db): array
{
    $rows = [];
    foreach (['customers','plans','services','subscriptions','orders','order_items','domains'] as $table) {
        $row = $db->query("SELECT * FROM $table WHERE id=60")->fetch(PDO::FETCH_ASSOC);
        test_assert_true(is_array($row));
        $rows[$table] = $row;
    }
    return $rows;
}

function test_managed_domain_upgrade(PDO $db, array $before): void
{
    test_assert_same($before, managed_domain_snapshot($db));
    foreach (['annual_domain_offers','domain_registration_terms','standalone_domain_links','standalone_renewal_choices'] as $table) {
        test_assert_same(0, (int) $db->query("SELECT COUNT(*) FROM $table")->fetchColumn());
    }
    $day = new DateTimeImmutable('2028-03-15T00:00:00Z');
    $mine = CustomerDomainDirectory::listing($db, 60, $day, 'evergreen', 'soon');
    test_assert_same([60], array_column($mine['records'], 'id'));
    test_assert_same(0, CustomerDomainDirectory::listing($db, 1, $day, 'evergreen')['counts']['all']);
    echo "[PASS] The standalone schema preserves existing custody, expiry, billing and opt-out without inventing terms.\n";
}
