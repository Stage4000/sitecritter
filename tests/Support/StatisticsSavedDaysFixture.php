<?php
declare(strict_types=1);

function statistics_saved_days_schema(PDO $db): void
{
    $db->exec('CREATE TABLE website_statistics_pilot_days (
        service_id INTEGER NOT NULL, customer_id INTEGER NOT NULL, website_binding INTEGER NOT NULL,
        reporting_zone TEXT COLLATE BINARY NOT NULL, local_date TEXT NOT NULL, views INTEGER NOT NULL,
        visitor_days INTEGER NOT NULL, finalized_at_utc TEXT NOT NULL,
        PRIMARY KEY (service_id,customer_id,website_binding,reporting_zone,local_date))');
}

function statistics_saved_day(PDO $db, string $date, int $views, int $visitors, string $finalized,
    int $service = 10, int $customer = 1, int $website = 0, string $zone = 'UTC'): void
{
    $db->prepare('INSERT INTO website_statistics_pilot_days VALUES(?,?,?,?,?,?,?,?)')
        ->execute([$service,$customer,$website,$zone,$date,$views,$visitors,$finalized]);
}
