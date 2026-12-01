<?php

declare(strict_types=1);

use App\Application;
use App\Services\NameSiloPricingCache;
use App\Services\PlatformSuperAdmin;
use App\Services\RegistrarService;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

$root = dirname(__DIR__);
require_once $root . '/src/Support/helpers.php';
if (env('NAMESILO_PRICING_SYNC_ENABLED', '0') !== '1') {
    fwrite(STDOUT, "NameSilo pricing sync is disabled.\n");
    exit(0);
}

try {
    /** @var Application $app */
    $app = require $root . '/bootstrap/app.php';
    // Require an explicit policy even though this command persists costs, not retail quotes.
    $markup = (new PlatformSuperAdmin($app))->configuredNameSiloMarkup()
        ?? NameSiloPricingCache::markupBasisPoints(env('NAMESILO_PRICING_MARKUP_PERCENT'));
    if ($markup < 0 || $markup > 10_000) {
        throw new RuntimeException('The NameSilo markup is not valid.');
    }
    $config = $app->config('registrar', []);
    $storage = $app->config('paths.storage');
    if (!is_array($config) || ($config['provider'] ?? null) !== 'namesilo' || !is_string($storage)) {
        throw new RuntimeException('Set the NameSilo registrar and private storage first.');
    }
    $registrar = RegistrarService::fromConfig($config);
    if (!$registrar->isConfigured()) {
        throw new RuntimeException('NameSilo needs its existing server-side registrar credential.');
    }
    $directory = $storage . '/registrar-pricing';
    if (is_link($directory) || (!is_dir($directory) && !@mkdir($directory, 0700) && !is_dir($directory))) {
        throw new RuntimeException('Private NameSilo pricing storage is unavailable.');
    }
    $outcome = (new NameSiloPricingCache($directory))->refreshIfDue($registrar, time());
    fwrite(STDOUT, 'NameSilo pricing sync: ' . $outcome . '.' . PHP_EOL);
} catch (Throwable) {
    // Provider credentials and raw responses never reach scheduled logs.
    fwrite(STDERR, "NameSilo pricing sync failed; the last validated snapshot was not replaced. Check the feature, markup, registrar and private storage settings.\n");
    exit(1);
}
