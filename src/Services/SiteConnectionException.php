<?php
declare(strict_types=1);
namespace App\Services;

/** Only application-owned fixed messages may cross the owner response boundary. */
abstract class SiteConnectionException extends \RuntimeException
{
    public function __construct(public readonly string $reason, string $message, int $status)
    {
        parent::__construct($message, $status);
    }
}
