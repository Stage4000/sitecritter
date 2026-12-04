<?php
declare(strict_types=1);
namespace App\Services;
final class SiteConnectionValidation extends SiteConnectionException
{
    public function __construct() { parent::__construct('invalid', 'Check the form values and confirm the intended action.', 422); }
}
