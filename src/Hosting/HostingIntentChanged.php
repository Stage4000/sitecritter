<?php
declare(strict_types=1);

namespace App\Hosting;

/** Expected stale work: never turn a newer lifecycle request into failed state. */
final class HostingIntentChanged extends \RuntimeException {}
