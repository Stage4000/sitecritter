<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli' || !isset($argv[1]) || !is_file($argv[1])) { exit(2); }
require dirname(__DIR__, 2) . '/bootstrap.php';
require dirname(__DIR__, 2) . '/Support/SiteConnectionFixture.php';

$fixture = new Tests\Support\SiteConnectionFixture();
$fixture->pdo->exec("UPDATE domains SET domain_name='valid.connection.invalid' WHERE id=30");
$fixture->observer = new App\Services\SiteConnectionProbe(null, new App\Services\SiteConnectionHttps($argv[1]));
try {
    while (($line = fgets(STDIN)) !== false) {
        $input = json_decode($line, true, 16, JSON_THROW_ON_ERROR);
        $value = match ($input['op']) {
            'route' => (static function () use ($fixture, $input): array {
                [$status, $headers, $body] = $fixture->dispatch($input['method'] ?? 'GET', $input['path'], $input['body'] ?? []);
                return ['status' => $status, 'headers' => $headers, 'body64' => base64_encode($body)];
            })(),
            'advance' => $fixture->advance((int) $input['seconds']),
            'target' => $fixture->pdo->exec("UPDATE domains SET domain_name='changed.connection.invalid' WHERE id=30"),
            'state' => (static function () use ($fixture): array {
                $head = $fixture->rows('site_connection_heads');
                $audit = json_encode($fixture->rows('audit_logs'), JSON_THROW_ON_ERROR);
                $legacy = [];
                foreach (['domains', 'services', 'certificates', 'jobs'] as $table) { $legacy[$table] = $fixture->rows($table); }
                return ['workspace' => $fixture->workspace(), 'operations' => count($fixture->rows('site_connection_operations')),
                    'legacyHash' => hash('sha256', json_encode($legacy, JSON_THROW_ON_ERROR)),
                    'auditContainsProof' => $head !== [] && str_contains($audit, $head[0]['challenge_proof'])];
            })(),
            default => throw new RuntimeException('Unexpected connection acceptance operation.'),
        };
        echo json_encode(['value' => $value], JSON_THROW_ON_ERROR), "\n";
        flush();
    }
} finally { $fixture->close(); }
