<?php
declare(strict_types=1);
namespace App\Services;

final class StoreVariantBatchValidation extends \DomainException
{
    /** @param array<string,string> $errors */
    public function __construct(string $message,public readonly array $errors=[]){parent::__construct($message);}
}
