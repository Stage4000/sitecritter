<?php

declare(strict_types=1);
namespace App\Services;

final class BlogLayoutConflict extends \DomainException
{
    /** @param array{revision:string,values:array{layout:string,show_details:bool}} $current */
    public function __construct(public readonly array $current)
    {
        parent::__construct('The saved Blog layout changed. Compare a fresh copy before saving.');
    }
}
