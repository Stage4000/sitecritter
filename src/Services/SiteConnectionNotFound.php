<?php
declare(strict_types=1);
namespace App\Services;
final class SiteConnectionNotFound extends SiteConnectionException
{
    public function __construct() { parent::__construct('unavailable', 'This website connection page is unavailable.', 404); }
}
