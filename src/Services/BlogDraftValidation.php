<?php
declare(strict_types=1);
namespace App\Services;

/** A rejected draft with no committed write; safe to correct explicitly. */
final class BlogDraftValidation extends \DomainException {}
