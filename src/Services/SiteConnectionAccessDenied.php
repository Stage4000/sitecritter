<?php
declare(strict_types=1);
namespace App\Services;
final class SiteConnectionAccessDenied extends SiteConnectionException
{
    public function __construct() { parent::__construct('access_changed', 'Use the current website owner’s direct customer account.', 403); }
}
