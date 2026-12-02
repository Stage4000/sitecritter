<?php
declare(strict_types=1);
namespace App\Services;

/** A rejected product draft with no committed write; correct it explicitly. */
final class StoreProductValidation extends \DomainException {}
