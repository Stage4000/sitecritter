<?php
declare(strict_types=1);
namespace App\Services;
final class PaidAccessMemberConflict extends \DomainException
{
    public function __construct(){parent::__construct('This member or access selection changed. Review the current saved state before confirming again.',409);}
}
