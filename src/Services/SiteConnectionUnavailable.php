<?php
declare(strict_types=1);
namespace App\Services;
final class SiteConnectionUnavailable extends SiteConnectionException
{
    public function __construct() { parent::__construct('unconfirmed', 'The outcome could not be confirmed. Refresh the saved state before taking another action; no automatic retry will run.', 503); }
}
