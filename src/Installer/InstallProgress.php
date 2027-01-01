<?php
declare(strict_types=1);

namespace App\Installer;

use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;

/** Public installer status deliberately excludes configuration and command output. */
final class InstallProgress
{
    /** @return array<string, int> Stage name from the receipt to its one-based position. */
    private static function stageNumbers(bool $install): array
    {
        // Historical update receipts use the original 14 stages. Only fresh
        // installs collect the initial identity and run a final acceptance probe.
        $stages = [
            'preflight', 'configuration', 'packages', 'system_user', 'directories', 'download',
            ...($install ? ['identity'] : []),
            'maintenance', 'configuration_files', 'database', 'migrations', 'health_check',
            'activation', 'services',
            ...($install ? ['acceptance'] : []),
            'complete',
        ];
        $numbers = array_combine($stages, range(1, count($stages)));
        if ($install) {
            // Both quickstart scripts call the bootstrap download step "release".
            $numbers['release'] = $numbers['download'];
        }
        return $numbers;
    }

    /** @return array<string, string> */
    public function read(string $path): array
    {
        $bytes = @file_get_contents($path, false, null, 0, 4097);
        if ($bytes === false || strlen($bytes) > 4096) {
            throw new RuntimeException('Installer status is unavailable or too large.');
        }
        try { $input = json_decode($bytes, true, 16, JSON_THROW_ON_ERROR); }
        catch (\JsonException) { throw new RuntimeException('Installer status is invalid.'); }
        if (!is_array($input)) { throw new RuntimeException('Installer status is invalid.'); }
        $rules = [
            'mode' => ['install', 'update'],
            'stage' => array_keys(self::stageNumbers(($input['mode'] ?? null) === 'install')),
            'state' => ['running', 'failed', 'completed'],
            'rollback' => ['not_started', 'manual_recovery_required', 'not_available'],
        ];
        $result = [];
        foreach ($rules as $key => $allowed) {
            if (!is_string($input[$key] ?? null) || !in_array($input[$key], $allowed, true)) {
                throw new RuntimeException('Installer status has an invalid field.');
            }
            $result[$key] = $input[$key];
        }
        // The writer records completion only after runtime acceptance. A write
        // failure during that final stage can still record a failed attempt.
        if (($result['state'] === 'completed' && ($result['stage'] !== 'complete' || $result['rollback'] !== 'not_available'))
            || ($result['stage'] === 'complete' && $result['state'] === 'running')) {
            throw new RuntimeException('Installer status contains inconsistent completion evidence.');
        }
        foreach (['current_version', 'target_version'] as $key) {
            $value = $input[$key] ?? null;
            if (!is_string($value) || !preg_match($key === 'current_version' ? '/^(none|[a-f0-9]{40})$/D' : '/^[a-f0-9]{40}$/D', $value)) {
                throw new RuntimeException('Installer status has an invalid version.');
            }
            $result[$key] = $value;
        }
        $updated = $input['updated_at'] ?? null;
        if (!is_string($updated) || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/D', $updated)) {
            throw new RuntimeException('Installer status has an invalid timestamp.');
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z', $updated, new DateTimeZone('UTC'));
        if ($date === false || $date->format('Y-m-d\TH:i:s\Z') !== $updated) {
            throw new RuntimeException('Installer status has an invalid timestamp.');
        }
        $result['updated_at'] = $updated;
        // Older status records lack these fields. Never infer acceptance from a
        // completed install or a material bundle's checksum.
        if (($input['recovery_evidence'] ?? 'not_recorded') !== 'not_recorded'
            || ($input['update_automation'] ?? 'blocked_pending_recovery') !== 'blocked_pending_recovery') {
            throw new RuntimeException('Installer cannot attest backup or rollback acceptance.');
        }
        $result['recovery_evidence'] = 'not_recorded';
        $result['update_automation'] = 'blocked_pending_recovery';
        return $result;
    }

    /** @param array<string, string> $status */
    public function render(array $status): string
    {
        $numbers = self::stageNumbers($status['mode'] === 'install');
        $text = sprintf("%s: %s\nCurrent version: %s\nTarget version: %s\nStage %d/%d: %s\nRollback: %s\nUpdated: %s\n",
            ucfirst($status['mode']), $status['state'], $status['current_version'], $status['target_version'],
            $numbers[$status['stage']], $numbers['complete'], str_replace('_', ' ', $status['stage']),
            str_replace('_', ' ', $status['rollback']), $status['updated_at'])
            . "Recovery evidence: not recorded\nDatabase rollback: not demonstrated\nCode rollback: not demonstrated\nUpdate automation: blocked pending recovery acceptance\n";
        if ($status['state'] === 'running') {
            $text .= "This is the last recorded state. Confirm the installer is still running before intervening.\n";
        }
        if ($status['rollback'] === 'manual_recovery_required') {
            $text .= "If interrupted, preserve the installer state, any migration-pending marker and the shared data. Review recovery before any retry.\n";
        }
        return $text;
    }
}
