<?php
declare(strict_types=1);

namespace App\SupportDesk;

use Closure;

/**
 * Per-platform-session form envelopes. Only IDs, hashes and protocol state live
 * here. Passwords and editable configuration values never enter this store.
 */
final class ConfigurationForms
{
    public const KEY = '_support_assigned_configuration';
    public const ACTIONS = ['workspace', 'member', 'site', 'revoke-visitors'];
    private const LIFETIME = 1800;
    private const LIMIT = 24;

    /** @var array<string,mixed> */
    private array $session;
    private Closure $clock;
    /** @var list<string> */
    private array $protected = [];

    /** @param array<string,mixed> $session */
    public function __construct(array &$session, ?callable $clock = null)
    {
        $this->session = &$session;
        $this->clock = $clock === null ? static fn(): int => time() : Closure::fromCallable($clock);
    }

    private function now(): int
    {
        return (int)($this->clock)();
    }

    /** @return array<string,mixed> */
    private function state(): array
    {
        $state = $this->session[self::KEY] ?? [];
        return is_array($state) ? $state : [];
    }

    /** @param array<string,mixed> $state */
    private function write(array $state): void
    {
        $this->session[self::KEY] = $state;
    }

    public function clear(): void
    {
        unset($this->session[self::KEY]);
    }

    /** @return array<string,array<string,mixed>> */
    private function records(): array
    {
        $state = $this->state();
        $records = $state['forms'] ?? [];
        if (!is_array($records)) {
            return [];
        }
        $valid = [];
        foreach ($records as $token => $record) {
            if (!is_string($token) || !preg_match('/\A[a-f0-9]{32}\z/D', $token)
                || !is_array($record) || !isset($record['created'])
                || !is_int($record['created']) || $record['created'] + self::LIFETIME <= $this->now()
                || !in_array($record['action'] ?? null, self::ACTIONS, true)
                || !is_string($record['operation'] ?? null)
                || !preg_match('/\A[a-f0-9]{32}\z/D', $record['operation'])
                || !is_int($record['user'] ?? null) || $record['user'] < 1
                || !is_int($record['workspace'] ?? null) || $record['workspace'] < 1
                || !is_int($record['version'] ?? null) || $record['version'] < 1) {
                continue;
            }
            $valid[$token] = $record;
        }
        return $valid;
    }

    private function scope(int $user, int $workspace): void
    {
        $state = $this->state();
        if (($state['user'] ?? null) !== $user || ($state['workspace'] ?? null) !== $workspace) {
            $this->write(['user' => $user, 'workspace' => $workspace, 'forms' => []]);
            return;
        }
        $state['forms'] = $this->records();
        $this->write($state);
    }

    /** @return array<string,mixed>|null */
    public function pending(): ?array
    {
        foreach ($this->records() as $token => $record) {
            if (($record['uncertain'] ?? false) === true) {
                return $this->publicRecord($token, $record);
            }
        }
        return null;
    }

    /** @param array<string,mixed> $record
     * @return array<string,mixed>
     */
    private function publicRecord(string $token, array $record): array
    {
        return [
            'token' => $token,
            'action' => $record['action'],
            'user' => $record['user'],
            'workspace' => $record['workspace'],
            'version' => $record['version'],
            'uncertain' => (bool)($record['uncertain'] ?? false),
            'blocked' => (bool)($record['blocked'] ?? false),
            'target' => (int)($record['target'] ?? 0),
        ];
    }

    /** @return array<string,mixed> */
    public function issue(int $user, int $workspace, int $version, string $action): array
    {
        if (!in_array($action, self::ACTIONS, true) || $user < 1 || $workspace < 1 || $version < 1) {
            throw new SupportError('Configuration form could not be prepared.', 409);
        }
        $this->scope($user, $workspace);
        $state = $this->state();
        $records = $this->records();
        while (count($records) >= self::LIMIT) {
            $removable = null;
            foreach ($records as $token => $record) {
                if (($record['uncertain'] ?? false) !== true && !in_array($token, $this->protected, true)) {
                    $removable = $token;
                    break;
                }
            }
            if ($removable === null) {
                throw new SupportError('Review the unconfirmed change before opening another form.', 409);
            }
            unset($records[$removable]);
        }
        $token = bin2hex(random_bytes(16));
        $record = [
            'action' => $action,
            'user' => $user,
            'workspace' => $workspace,
            'version' => $version,
            'operation' => bin2hex(random_bytes(16)),
            'created' => $this->now(),
            'hash' => '',
            'uncertain' => false,
            'confirmed' => false,
            'blocked' => false,
            'target' => 0,
        ];
        $records[$token] = $record;
        $state['forms'] = $records;
        $this->write($state);
        return $this->publicRecord($token, $record);
    }

    /**
     * A fresh GET gets independent operations per tab. An unconfirmed operation
     * remains the one retry target; its original version is never silently rebased.
     * @return array<string,array<string,mixed>>
     */
    public function bindings(int $user, int $workspace, int $version, ?string $reuse = null): array
    {
        $this->scope($user, $workspace);
        $records = $this->records();
        $pending = $this->pending();
        $forms = [];
        $this->protected = array_values(array_filter([$reuse,$pending['token'] ?? null],is_string(...)));
        foreach (self::ACTIONS as $action) {
            $record = $reuse !== null ? ($records[$reuse] ?? null) : null;
            if (is_array($record) && $record['action'] === $action) {
                $forms[$action] = $this->publicRecord($reuse, $record);
            } elseif ($pending !== null && $pending['action'] === $action) {
                $forms[$action] = $pending;
            } else {
                $forms[$action] = $this->issue($user, $workspace, $version, $action);
            }
        }
        $this->protected = [];
        return $forms;
    }

    /** @return array<string,mixed> */
    public function bound(int $user, int $workspace, int $version, string $action, string $token): array
    {
        $state = $this->state();
        $record = $this->records()[$token] ?? null;
        if (($state['user'] ?? null) !== $user || ($state['workspace'] ?? null) !== $workspace
            || $record === null || $record['user'] !== $user || $record['workspace'] !== $workspace
            || $record['version'] !== $version || $record['action'] !== $action) {
            throw new SupportError('This form is no longer current. Reload assigned settings and review them before trying again.', 409);
        }
        return $record;
    }

    /** @param array<string,mixed> $record */
    private function replace(string $token, array $record): void
    {
        $state = $this->state();
        $records = $this->records();
        if (!isset($records[$token])) {
            throw new SupportError('This form expired. Reload and review current settings.', 409);
        }
        $records[$token] = $record;
        $state['forms'] = $records;
        $this->write($state);
    }

    public function begin(string $token, string $hash, int $target): bool
    {
        $record = $this->records()[$token] ?? null;
        if ($record === null) {
            throw new SupportError('This form expired. Reload and review current settings.', 409);
        }
        $pending = $this->pending();
        if ($pending !== null && $pending['token'] !== $token) {
            throw new SupportError('Resolve the unconfirmed change first. Retry its original inputs or review saved settings.', 409);
        }
        if (($record['blocked'] ?? false) === true) {
            throw new SupportError('Review the saved settings before applying these edits.', 409);
        }
        if (($record['hash'] ?? '') !== '' && !hash_equals((string)$record['hash'], $hash)) {
            throw new SupportError('This change has different inputs. Retry the original inputs or explicitly review saved settings first.', 409);
        }
        $wasUncertain = (bool)$record['uncertain'];
        $record['hash'] = $hash;
        $record['target'] = $target;
        $this->replace($token, $record);
        return $wasUncertain;
    }

    public function operation(string $token): string
    {
        $record = $this->records()[$token] ?? null;
        if ($record === null) {
            throw new SupportError('This form expired. Reload and review current settings.', 409);
        }
        return (string)$record['operation'];
    }

    public function block(string $token): void
    {
        $record = $this->records()[$token] ?? null;
        if ($record !== null) {
            $record['blocked'] = true;
            $this->replace($token,$record);
        }
    }

    public function uncertain(string $token, int $target = 0): void
    {
        $pending = $this->pending();
        if ($pending !== null && $pending['token'] !== $token) {
            throw new SupportError('Resolve the active unconfirmed change before resuming another form.',409);
        }
        $record = $this->records()[$token] ?? null;
        if ($record === null) {
            throw new SupportError('This retry form expired. Review current saved settings.',409);
        }
        $record['uncertain'] = true;
        if (($record['hash'] ?? '') === '') {
            // Without recorded inputs an exact retry cannot be established.
            $record['target'] = $target;
            $record['blocked'] = true;
        }
        $this->replace($token,$record);
    }

    public function confirmed(string $token): void
    {
        $record = $this->records()[$token] ?? null;
        if ($record !== null) {
            $record['confirmed'] = true;
            $record['uncertain'] = false;
            $record['blocked'] = false;
            $this->replace($token, $record);
        }
    }

    public function failed(string $token, int $status, bool $wasUncertain, bool $stale): void
    {
        $record = $this->records()[$token] ?? null;
        if ($record === null) {
            return;
        }
        if ($status >= 500) {
            $record['uncertain'] = true;
        } elseif ($stale) {
            $record['blocked'] = true;
        } elseif (!$wasUncertain && !($record['confirmed'] ?? false)) {
            $record['hash'] = '';
        }
        $this->replace($token, $record);
    }

    /** Local protocol review only; this never performs a business mutation.
     * @return array<string,mixed>
     */
    public function review(string $token, int $user, int $workspace, int $version): array
    {
        $records = $this->records();
        $record = $records[$token] ?? null;
        $pending = $this->pending();
        if ($record === null || $record['user'] !== $user || $record['workspace'] !== $workspace
            || ($pending !== null && $pending['token'] !== $token)) {
            throw new SupportError('Review the active unconfirmed change first.', 409);
        }
        unset($records[$token]);
        $state = $this->state();
        $state['forms'] = $records;
        $this->write($state);
        return $this->issue($user, $workspace, $version, (string)$record['action']);
    }
}
