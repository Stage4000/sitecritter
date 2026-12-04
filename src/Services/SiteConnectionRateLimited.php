<?php
declare(strict_types=1);
namespace App\Services;
final class SiteConnectionRateLimited extends SiteConnectionException
{
    public function __construct() { parent::__construct('rate_limit', 'Wait for the connection check cooldown before starting another check.', 429); }
}
