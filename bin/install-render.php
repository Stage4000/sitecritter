<?php

declare(strict_types=1);

$rootPath = dirname(__DIR__);

require $rootPath . '/src/Support/helpers.php';

spl_autoload_register(static function (string $class) use ($rootPath): void {
    $prefix = 'App\\';

    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $relative = substr($class, strlen($prefix));
    $path = $rootPath . '/src/' . str_replace('\\', '/', $relative) . '.php';

    if (is_file($path)) {
        require_once $path;
    }
});

$artifact = $argv[1] ?? null;

if (!is_string($artifact) || $artifact === '') {
    fwrite(STDERR, "Usage: php bin/install-render.php <env|apache-vhost|worker-service|scheduler-service|scheduler-timer|github-tarball>\n");
    exit(1);
}

$config = new App\Installer\InstallerConfig();
$renderer = new App\Installer\InstallerRenderer($config);

try {
    switch ($artifact) {
        case 'env':
            echo $renderer->renderEnv($config->fromEnvironment());
            break;
        case 'apache-vhost':
            echo $renderer->renderApacheVhost($config->fromEnvironment());
            break;
        case 'worker-service':
            echo $renderer->renderWorkerService($config->fromEnvironment());
            break;
        case 'scheduler-service':
            echo $renderer->renderSchedulerService($config->fromEnvironment());
            break;
        case 'scheduler-timer':
            echo $renderer->renderSchedulerTimer($config->fromEnvironment());
            break;
        case 'github-tarball':
            $repo = (string) (getenv('INSTALLER_GITHUB_REPO') ?: '');
            $branch = (string) (getenv('INSTALLER_GITHUB_BRANCH') ?: 'main');
            echo $config->githubTarballUrl($repo, $branch) . PHP_EOL;
            break;
        default:
            throw new RuntimeException('Unsupported installer artifact: ' . $artifact);
    }
} catch (Throwable $throwable) {
    fwrite(STDERR, $throwable->getMessage() . PHP_EOL);
    exit(1);
}
