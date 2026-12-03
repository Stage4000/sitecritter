<?php
declare(strict_types=1);
namespace App\Services;
final class SiteConnectionConflict extends SiteConnectionException
{
    public function __construct() { parent::__construct('changed', 'This connection check changed or expired. Review the current saved page before taking another action.', 409); }
}
