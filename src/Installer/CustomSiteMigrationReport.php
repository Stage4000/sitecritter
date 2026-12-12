<?php

declare(strict_types=1);

namespace App\Installer;

use RuntimeException;

/** A read-only report for the declared synthetic migration fixture, with no app or hosting dependencies. */
final class CustomSiteMigrationReport
{
    private const FIXTURE = 'harbor-notes-demo';
    private const ARTIFACTS = [
        ['kind' => 'static', 'source' => 'public/index.html', 'target' => 'public/index.html'],
        ['kind' => 'php', 'source' => 'public/status.php', 'target' => 'public/health.php'],
        ['kind' => 'database', 'source' => 'database/notes.json', 'target' => 'database/notes.json'],
        ['kind' => 'asset', 'source' => 'public/harbor.css', 'target' => 'public/harbor.css', 'optional' => true],
    ];
    private const LEGACY_MAPPING_LENGTH = 3;
    private const SUPPORTED_PHP = ['8.2', '8.3', '8.4', '8.5'];
    private const FILE_LIMIT = 524288;

    public function __construct(private readonly RecoveryFileTree $files = new RecoveryFileTree()) {}

    /** @return array<string, mixed> */
    public function verifyCandidate(string $sourceRoot, string $targetRoot, string $expectedSha256, bool $reviewedProfiles = false): array
    {
        if (preg_match('/^[a-f0-9]{64}$/D', $expectedSha256) !== 1) {
            throw new RuntimeException('An expected source SHA-256 is required.');
        }

        $report = $this->inspect($sourceRoot, $targetRoot);
        $current = $reviewedProfiles ? $report['review_checkpoint_sha256'] : $report['source']['snapshot_sha256'];
        $blockers = $report['blockers'];
        $matches = hash_equals($expectedSha256, $current);
        if (!$matches) {
            if ($reviewedProfiles) {
                $blockers['review_checkpoint_changed'] = 'The source artifacts or declared source or target runtime profile changed. Review the current plan again.';
            } else {
                $blockers['source_checkpoint_changed'] = 'The source artifacts differ from the recorded source checkpoint.';
            }
        }
        if (array_filter($report['mapping'], static fn (array $item): bool => $item['comparison'] !== 'matched') !== []) {
            $blockers['candidate_target_mismatch'] = 'Review the mappings for missing or changed fixture artifacts.';
        }

        $verified = $blockers === [];
        $report['blockers'] = $blockers;
        $report['scope'] = $reviewedProfiles ? 'synthetic_reviewed_profile_verification' : 'synthetic_candidate_verification';
        $report[$reviewedProfiles ? 'review_checkpoint_matches' : 'source_checkpoint_matches'] = $matches;
        $report['decision'] = $verified ? 'verified' : 'blocked';
        $report['decision_explanation'] = $verified
            ? ($reviewedProfiles
                ? 'The candidate matches the reviewed source artifacts and declared runtime profiles. Installed runtime and recovery checks are separate.'
                : 'The declared candidate artifacts match the recorded source checkpoint. Runtime and recovery checks are separate.')
            : 'Resolve the listed blockers before relying on the candidate comparison.';

        return $report;
    }

    /**
     * @return array{review_checkpoint_sha256:string,decision:string,source:array{snapshot_sha256:string,...},
     *     blockers:array<string,string>,mapping:list<array{comparison:string,...}>,...}
     */
    public function inspect(string $sourceRoot, string $targetRoot, ?string $previousReport = null): array
    {
        $sourceRoot = $this->localPath($sourceRoot);
        $targetRoot = $this->localPath($targetRoot);
        if (str_starts_with(strtolower($sourceRoot) . '/', strtolower($targetRoot) . '/')
            || str_starts_with(strtolower($targetRoot) . '/', strtolower($sourceRoot) . '/')) {
            throw new RuntimeException('Source and target fixtures must be separate.');
        }
        $sourceProfile = $this->profile($sourceRoot);
        $targetProfile = $this->profile($targetRoot);
        $prior = $previousReport === null ? null : $this->previousMapping($previousReport);

        $blockers = [];
        if (!in_array($sourceProfile['php_version'], self::SUPPORTED_PHP, true)
            || !in_array($targetProfile['php_version'], self::SUPPORTED_PHP, true)) {
            $blockers['php_runtime_unsupported'] = 'The fixture requires a PHP version outside this rehearsal profile.';
        } elseif (version_compare($targetProfile['php_version'], $sourceProfile['php_version'], '<')) {
            $blockers['php_target_older'] = 'The target fixture declares an older PHP version than the source requires.';
        }
        if ($sourceProfile['database_engine'] !== 'sqlite' || $targetProfile['database_engine'] !== 'sqlite') {
            $blockers['database_engine_unsupported'] = 'The database rehearsal accepts the declared SQLite logical export only.';
        }

        $mapping = [];
        $sourceInventory = [];
        $targetInventory = [];
        foreach (self::ARTIFACTS as $index => $artifact) {
            $sourceId = 'source:' . $artifact['source'];
            $targetId = 'target:' . $artifact['target'];
            $source = $this->observation($sourceRoot, $artifact['source'], $artifact['kind']);
            $target = $this->observation($targetRoot, $artifact['target'], $artifact['kind']);
            $optional = $artifact['optional'] ?? false;
            if ($optional && $source === null && $target === null && !isset($prior[$index])) {
                continue;
            }
            $sourceInventory[$artifact['kind']] = $source;
            $targetInventory[$artifact['kind']] = $target;
            if ($source === null && !$optional) {
                $blockers['required_source_artifact_missing'] = 'One or more required source fixture artifacts are missing.';
            }
            $comparison = match (true) {
                $source === null => 'source_missing',
                $target === null => 'target_missing',
                $source['sha256'] === $target['sha256'] => 'matched',
                default => 'target_changed',
            };
            $mapping[] = [
                'kind' => $artifact['kind'], 'source_id' => $sourceId, 'target_id' => $targetId,
                'source' => $source, 'target' => $target, 'comparison' => $comparison,
                'source_since_previous' => isset($prior[$index]) ? $this->change($prior[$index]['source'], $source) : null,
                'target_since_previous' => isset($prior[$index]) ? $this->change($prior[$index]['target'], $target) : null,
            ];
        }

        $sourceSummary = $this->inventorySummary($sourceInventory);
        // Target artifacts are expected to change during staging. Pin the source
        // bytes, both declarations and the mapping, not the unfinished target.
        $reviewCheckpoint = hash('sha256', json_encode([
            'version'=>1,'fixture'=>self::FIXTURE,'source_snapshot'=>$sourceSummary['snapshot_sha256'],
            'source_profile'=>$sourceProfile,'target_profile'=>$targetProfile,'mapping'=>self::ARTIFACTS,
        ], JSON_THROW_ON_ERROR));

        return [
            'schema_version' => 1,
            'fixture_id' => self::FIXTURE,
            'review_checkpoint_sha256' => $reviewCheckpoint,
            'scope' => 'synthetic_inventory_only',
            'decision' => $blockers === [] ? 'review' : 'blocked',
            'decision_explanation' => $blockers === []
                ? 'Review the fixture comparison before planning any cutover.'
                : 'Resolve the listed blockers before planning a cutover.',
            'blockers' => $blockers,
            'preflight' => [
                'webroot' => 'public',
                'source_runtime' => $this->runtimeInventory($sourceProfile),
                'target_runtime' => $this->runtimeInventory($targetProfile),
                'routes' => [
                    ['source' => '/', 'target' => '/', 'kind' => 'static'],
                    ['source' => '/status.php', 'target' => '/health.php', 'kind' => 'php'],
                ],
                'scheduled_jobs' => [],
                'required_configuration' => [
                    'Set the document root to public and keep the logical database export outside it.',
                    'Verify that PHP handles the target health route and that PDO SQLite is available for the database rehearsal.',
                ],
                'unsupported' => [
                    'Application layouts outside the declared Harbor Notes fixture.',
                    'Other database engines and undeclared PHP extensions, jobs and server configuration.',
                ],
                'unresolved' => [
                    'Confirm the target web server, route handling, PHP version and enabled extensions before rehearsing.',
                    'The fixture declares no scheduled jobs. Review job schedules, configuration names and ownership separately for a real site.',
                ],
            ],
            'source' => $sourceSummary,
            'target' => $this->inventorySummary($targetInventory),
            'mapping' => $mapping,
            'cutover' => [
                'Take and verify a restorable backup before changing the source.',
                'Rehearse the copy on a separate target. Review missing and changed items, then verify the page, stylesheet, PHP response and database results.',
                'Arrange a write freeze and compare a fresh source and target inventory. Switch traffic only after the operator has approved the rehearsal and rollback plan.',
            ],
            'rollback' => [
                'Stop the cutover if verification fails. Keep the original site and backup available.',
                'Return traffic to the verified original site. Reconcile any writes made on the target before reopening writes on the source.',
            ],
        ];
    }

    /** @return array{php_version: string, database_engine: string} */
    private function profile(string $root): array
    {
        $data = $this->json($this->files->readDeclaredFile($root, 'fixture.json', 4096));
        if (count($data) !== 3 || ($data['fixture_id'] ?? null) !== self::FIXTURE
            || !is_string($data['php_version'] ?? null) || preg_match('/^\d{1,2}\.\d{1,2}$/D', $data['php_version']) !== 1
            || !is_string($data['database_engine'] ?? null) || preg_match('/^[a-z0-9-]{1,24}$/D', $data['database_engine']) !== 1) {
            throw new RuntimeException('Invalid synthetic fixture profile.');
        }
        return ['php_version' => $data['php_version'], 'database_engine' => $data['database_engine']];
    }

    /** @param array{php_version: string, database_engine: string} $profile
     * @return array{php_version: string, php_supported: bool, database: string|null, required_extensions: list<string>}
     */
    private function runtimeInventory(array $profile): array
    {
        $sqlite = $profile['database_engine'] === 'sqlite';
        return [
            'php_version' => $profile['php_version'],
            'php_supported' => in_array($profile['php_version'], self::SUPPORTED_PHP, true),
            'database' => $sqlite ? 'SQLite' : null,
            'required_extensions' => $sqlite ? ['pdo_sqlite'] : [],
        ];
    }

    /** @return array{bytes:int, sha256:string, tables?:int, rows?:int}|null */
    private function observation(string $root, string $path, string $kind): ?array
    {
        $bytes = $this->files->readDeclaredFile($root, $path, self::FILE_LIMIT);
        if ($bytes === null) {
            return null;
        }
        if ($kind !== 'database') {
            return ['bytes' => strlen($bytes), 'sha256' => hash('sha256', $bytes)];
        }
        $data = $this->json($bytes);
        if (count($data) !== 3 || ($data['schema_version'] ?? null) !== 1 || ($data['table'] ?? null) !== 'notes'
            || !is_array($data['rows'] ?? null) || !array_is_list($data['rows']) || count($data['rows']) > 1000) {
            throw new RuntimeException('Invalid synthetic database export.');
        }
        $rows = [];
        foreach ($data['rows'] as $row) {
            if (!is_array($row) || count($row) !== 2 || !is_int($row['id'] ?? null) || $row['id'] < 1
                || isset($rows[$row['id']]) || !is_string($row['message'] ?? null) || strlen($row['message']) > 4096) {
                throw new RuntimeException('Invalid synthetic database row.');
            }
            $rows[$row['id']] = ['id' => $row['id'], 'message' => $row['message']];
        }
        ksort($rows, SORT_NUMERIC);
        $canonical = json_encode(['schema_version' => 1, 'table' => 'notes', 'rows' => array_values($rows)], JSON_THROW_ON_ERROR);
        return ['bytes' => strlen($bytes), 'sha256' => hash('sha256', $canonical), 'tables' => 1, 'rows' => count($rows)];
    }

    /** @param array<string, array{bytes:int, sha256:string, tables?:int, rows?:int}|null> $inventory
     * @return array{static_files:int, php_files:int, database_tables:int, database_rows:int, asset_files:int, snapshot_sha256:string}
     */
    private function inventorySummary(array $inventory): array
    {
        return [
            'static_files' => (int) isset($inventory['static']),
            'php_files' => (int) isset($inventory['php']),
            'database_tables' => $inventory['database']['tables'] ?? 0,
            'database_rows' => $inventory['database']['rows'] ?? 0,
            'asset_files' => (int) isset($inventory['asset']),
            'snapshot_sha256' => hash('sha256', json_encode(array_map(static fn (?array $observation): ?string => $observation['sha256'] ?? null,
                $inventory), JSON_THROW_ON_ERROR)),
        ];
    }

    /** @return list<array{source:?string, target:?string}> */
    private function previousMapping(string $path): array
    {
        $path = $this->localPath($path);
        if (!str_ends_with(strtolower($path), '.json')) {
            throw new RuntimeException('A previous JSON report is required.');
        }
        $data = $this->json($this->files->readDeclaredFile(dirname($path), basename($path), 32768));
        $mapping = $data['mapping'] ?? null;
        if (($data['schema_version'] ?? null) !== 1 || ($data['fixture_id'] ?? null) !== self::FIXTURE
            || ($data['scope'] ?? null) !== 'synthetic_inventory_only'
            || !is_array($mapping) || !array_is_list($mapping)
            || !in_array(count($mapping), [self::LEGACY_MAPPING_LENGTH, count(self::ARTIFACTS)], true)) {
            throw new RuntimeException('Invalid previous migration report.');
        }
        $prior = [];
        foreach (array_slice(self::ARTIFACTS, 0, count($mapping)) as $index => $artifact) {
            $item = $mapping[$index];
            if (!is_array($item) || ($item['kind'] ?? null) !== $artifact['kind']
                || ($item['source_id'] ?? null) !== 'source:' . $artifact['source']
                || ($item['target_id'] ?? null) !== 'target:' . $artifact['target']
                || !array_key_exists('source', $item) || !array_key_exists('target', $item)) {
                throw new RuntimeException('Previous migration report has a different mapping.');
            }
            $prior[] = ['source' => $this->previousDigest($item['source']), 'target' => $this->previousDigest($item['target'])];
        }
        return $prior;
    }

    private function previousDigest(mixed $observation): ?string
    {
        if ($observation === null) {
            return null;
        }
        $digest = is_array($observation) ? ($observation['sha256'] ?? null) : null;
        if (!is_string($digest) || preg_match('/^[a-f0-9]{64}$/D', $digest) !== 1) {
            throw new RuntimeException('Invalid previous artifact digest.');
        }
        return $digest;
    }

    /** @param array{sha256:string}|null $current */
    private function change(?string $previous, ?array $current): string
    {
        return match (true) {
            $previous === ($current['sha256'] ?? null) => 'unchanged',
            $previous === null => 'added',
            $current === null => 'missing',
            default => 'changed',
        };
    }

    /** @return array<mixed> */
    private function json(?string $bytes): array
    {
        $parsed = $bytes === null ? null : json_decode($bytes, true, 12, JSON_THROW_ON_ERROR);
        if (!is_array($parsed)) {
            throw new RuntimeException('Required fixture JSON is unavailable or invalid.');
        }
        return $parsed;
    }

    private function localPath(string $path): string
    {
        $path = rtrim(str_replace('\\', '/', $path), '/');
        if ($path === '' || str_contains($path, '://') || str_starts_with($path, '//')) {
            throw new RuntimeException('A local fixture path is required.');
        }
        if (str_starts_with($path, '/') || preg_match('~^[a-zA-Z]:/~D', $path) === 1) {
            return $path;
        }
        $cwd = getcwd();
        if ($cwd === false || str_starts_with(str_replace('\\', '/', $cwd), '//')) {
            throw new RuntimeException('A local working directory is required.');
        }
        return rtrim(str_replace('\\', '/', $cwd), '/') . '/' . $path;
    }
}
