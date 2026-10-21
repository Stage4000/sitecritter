<?php
declare(strict_types=1);

namespace App\Hosting;

/** Fixed source policy, not a customer-supplied host operation. */
final class NativePreparationStep
{
    /** @param array<string, int|string> $spec */
    private function __construct(public readonly string $id, public readonly array $spec) {}

    /** @return list<self> */
    public static function forTarget(RuntimeTarget $target): array
    {
        $target->assertConfigurationSafe();
        $account = 'scsite_' . $target->serviceId;
        $base = dirname($target->publicPath);
        $steps = [
            new self('group', ['kind' => 'group', 'name' => $account, 'system' => 1]),
            new self('account', ['kind' => 'account', 'name' => $account, 'group' => $account,
                'home' => $base, 'shell' => '/usr/sbin/nologin', 'supplementary_groups' => '', 'system' => 1,
                'create_home' => 0, 'login_locked' => 1]),
        ];
        // Root owns the jail boundary. Apache may traverse it to public, but has
        // no access to private data/backups. Tenant-owned public uses setgid so
        // new static files can retain the frontend group without adding the
        // tenant account to the shared www-data group.
        foreach ([
            ['jail', $base, 'root', 'root', 0711],
            ['public', $target->publicPath, $account, 'www-data', 02750],
            ['data', $target->dataPath, $account, $account, 0700],
            ['temporary', $target->dataPath . '/tmp', $account, $account, 0700],
            ['sessions', $target->dataPath . '/sessions', $account, $account, 0700],
            ['backups', $base . '/backups', 'root', 'root', 0700],
        ] as [$id, $path, $owner, $group, $mode]) {
            $steps[] = new self($id, ['kind' => 'directory', 'path' => $path, 'owner' => $owner, 'group' => $group, 'mode' => $mode]);
        }
        return $steps;
    }
}
