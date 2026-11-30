<?php
declare(strict_types=1);
namespace App\Services;

/** A denied admission never authorizes restoration effects or automatic takeover. */
final class RestoreExecutionRejected extends \RuntimeException {}
