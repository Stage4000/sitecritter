<?php
declare(strict_types=1);
namespace App\Services;

final class FormsSettingsConflict extends \DomainException
{
    /** @param array{revision:string,values:array{recipient:string,enabled:bool},sending_active:bool} $current */
    public function __construct(public readonly array $current)
    {
        parent::__construct('These email settings changed. Compare them with a fresh copy.');
    }
}
