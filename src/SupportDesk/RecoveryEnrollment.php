<?php

declare(strict_types=1);

namespace App\SupportDesk;

use PDO;
use RuntimeException;

/** Explicit protection of an existing browser-authorized ticket; all secrets remain client-held. */
final class RecoveryEnrollment
{
    public const TABLES = [...Recovery::TABLES, 'support_recovery_enrollments'];
    private readonly \Closure $clock;

    public function __construct(private readonly PDO $db, ?callable $clock = null)
    {
        $this->clock = $clock === null ? static fn (): int => time() : \Closure::fromCallable($clock);
    }

    /** @return array{state:string,state_token:?string,creation_id:string,recovery_expires:int,access_expires:int} */
    public function status(string $site, int $workspace, int $conversation, string $capability): array
    {
        $this->identifiers($site, $workspace, $conversation, $capability);
        // Requests never repair or install storage. Even an unprotected ticket requires receipt storage.
        $probe = $this->db->query('SELECT conversation_id,operation_id,request_hash,original_creation_proof_hash,
            result_state_token,result_action,access_expires,recovery_expires,created_at FROM support_recovery_enrollments LIMIT 0');
        if ($probe === false) { throw new RuntimeException('Recovery receipt storage could not be verified.'); }
        $probe->closeCursor();
        return $this->describe($this->current($site, $workspace, $conversation, $capability, false));
    }

    /** @return array{conversation_id:int,workspace_id:int,creation_id:string,access_expires:int,recovery_expires:int,action:string} */
    public function save(string $site, int $workspace, int $conversation, string $capability,
        string $operation, string $expectedState, string $proofHash): array
    {
        $this->identifiers($site, $workspace, $conversation, $capability);
        if (preg_match('/\A[A-Za-z0-9_-]{16,64}\z/D', $operation) !== 1
            || !$this->hash($expectedState) || !$this->hash($proofHash)) {
            throw new SupportError('Open the protection controls again before trying this action.', 400);
        }
        $request = hash('sha256', json_encode([$site, $workspace, $conversation, hash('sha256', $capability),
            $operation, $expectedState, $proofHash], JSON_THROW_ON_ERROR));
        return Transaction::run($this->db, function () use ($site, $workspace, $conversation, $capability,
            $operation, $expectedState, $proofHash, $request): array {
            $row = $this->current($site, $workspace, $conversation, $capability, true);
            $state = $this->describe($row);
            if ($state['state_token'] === null) {
                throw new SupportError('Protection is unavailable. Keep your saved code and review this conversation.', 409);
            }
            $prior = $this->one('SELECT request_hash,result_state_token,result_action,access_expires,recovery_expires
                FROM support_recovery_enrollments WHERE conversation_id=? AND operation_id=?' . $this->lock(), [$conversation, $operation]);
            if ($prior !== null) {
                if (!hash_equals($prior['request_hash'], $request)
                    || !hash_equals($prior['result_state_token'], $state['state_token'])
                    || !hash_equals((string) $row['proof_hash'], $proofHash)
                    || (int) $prior['access_expires'] !== (int) $row['requester_expires']
                    || (int) $prior['recovery_expires'] !== $state['recovery_expires']) {
                    throw new SupportError('This protection action changed. Review the current saved state.', 409);
                }
                return $this->receipt($row, (int) $prior['access_expires'], (int) $prior['recovery_expires'], $prior['result_action']);
            }
            if (!hash_equals($state['state_token'], $expectedState)) {
                throw new SupportError('Protection changed. Review the current saved state before replacing a code.', 409);
            }
            if (hash_equals($row['requester_hash'], $proofHash)
                || ($row['proof_hash'] !== null && hash_equals($row['proof_hash'], $proofHash))) {
                throw new SupportError('Prepare and save a fresh recovery code before activating it.', 400);
            }
            $anchor = $this->one('SELECT original_creation_proof_hash FROM support_recovery_enrollments
                WHERE conversation_id=? ORDER BY created_at,operation_id LIMIT 1' . $this->lock(), [$conversation]);
            $original = $anchor === null ? ($row['proof_hash'] ?? '') : $anchor['original_creation_proof_hash'];
            if (!is_string($original) || ($original !== '' && !$this->hash($original))) {
                throw new RuntimeException('The original recovery binding could not be verified.');
            }
            $expires = $state['recovery_expires'];
            $action = $row['proof_hash'] === null ? 'created' : 'replaced';
            if ($action === 'created') {
                $write = $this->db->prepare('INSERT INTO support_requester_keys(conversation_id,proof_hash,expires_at,revoked) VALUES(?,?,?,0)');
                $write->execute([$conversation, $proofHash, $expires]);
            } else {
                $write = $this->db->prepare('UPDATE support_requester_keys SET proof_hash=?
                    WHERE conversation_id=? AND proof_hash=? AND expires_at=? AND revoked=0');
                $write->execute([$proofHash, $conversation, $row['proof_hash'], $expires]);
            }
            if ($write->rowCount() !== 1) { throw new SupportError('Protection changed. Review this conversation before trying again.', 409); }
            $row['proof_hash'] = $proofHash; $row['recovery_expires'] = $expires; $row['recovery_revoked'] = 0;
            $result = $this->describe($row);
            if ($result['state_token'] === null) { throw new RuntimeException('The protection result could not be verified.'); }
            $now = ($this->clock)();
            $event = $this->db->prepare('INSERT INTO support_events(workspace_id,conversation_id,kind,message_id,actor_id,version,created_at)
                VALUES(?,?,?,NULL,NULL,?,?)');
            $event->execute([$workspace, $conversation, $action === 'created' ? 'requester-recovery-enrolled' : 'requester-recovery-replaced', $row['version'], $now]);
            $record = $this->db->prepare('INSERT INTO support_recovery_enrollments
                (conversation_id,operation_id,request_hash,original_creation_proof_hash,result_state_token,result_action,access_expires,recovery_expires,created_at)
                VALUES(?,?,?,?,?,?,?,?,?)');
            $record->execute([$conversation, $operation, $request, $original, $result['state_token'], $action,
                (int) $row['requester_expires'], $expires, $now]);
            return $this->receipt($row, (int) $row['requester_expires'], $expires, $action);
        }, self::TABLES);
    }

    /** @return array<mixed> */
    private function current(string $site, int $workspace, int $conversation, string $capability, bool $lock): array
    {
        $row = $this->one('SELECT c.id,c.workspace_id,c.site_id,c.requester_hash,c.requester_expires,c.creation_key,c.created_at,c.version,
            s.public_key,s.enabled AS site_enabled,w.enabled AS workspace_enabled,w.customer_id AS workspace_customer,
            cfg.version AS configuration_version,cfg.recovery_days,k.proof_hash,k.expires_at AS recovery_expires,k.revoked AS recovery_revoked
            FROM support_conversations c JOIN support_sites s ON s.id=c.site_id AND s.workspace_id=c.workspace_id
            JOIN support_workspaces w ON w.id=c.workspace_id
            LEFT JOIN support_workspace_settings cfg ON cfg.workspace_id=w.id
            LEFT JOIN support_requester_keys k ON k.conversation_id=c.id
            WHERE c.id=? AND c.workspace_id=? AND s.public_key=?' . ($lock ? $this->lock() : ''), [$conversation, $workspace, $site]);
        if ($row === null || !hash_equals($row['public_key'], $site)
            || (int) $row['site_enabled'] !== 1 || (int) $row['workspace_enabled'] !== 1
            || (int) $row['requester_expires'] <= ($this->clock)()
            || !hash_equals($row['requester_hash'], hash('sha256', $capability))) {
            throw new SupportError('Conversation not found.', 404);
        }
        return $row;
    }

    /** @param array<mixed> $row
     * @return array{state:string,state_token:?string,creation_id:string,recovery_expires:int,access_expires:int}
     */
    private function describe(array $row): array
    {
        $days = (int) ($row['recovery_days'] ?? 0); $now = ($this->clock)();
        $configured = $days >= 1 && $days <= 30;
        $expires = $row['proof_hash'] === null
            ? ($configured ? (int) $row['created_at'] + $days * 86400 : 0)
            : (int) $row['recovery_expires'];
        $eligible = $configured && $expires > $now && (int) ($row['recovery_revoked'] ?? 0) === 0;
        $state = $eligible ? ($row['proof_hash'] === null ? 'absent' : 'available') : 'unavailable';
        $token = $eligible ? hash('sha256', json_encode([
            (int) $row['id'], (int) $row['workspace_id'], (int) $row['site_id'], $row['public_key'],
            $row['workspace_customer'] === null ? null : (int) $row['workspace_customer'], $row['creation_key'], (int) $row['created_at'],
            $row['requester_hash'], (int) $row['requester_expires'], (int) $row['configuration_version'], $days,
            $row['proof_hash'], $expires, (int) ($row['recovery_revoked'] ?? 0),
        ], JSON_THROW_ON_ERROR)) : null;
        return ['state' => $state, 'state_token' => $token, 'creation_id' => $row['creation_key'],
            'recovery_expires' => $expires, 'access_expires' => (int) $row['requester_expires']];
    }

    /** @param array<mixed> $row
     * @return array{conversation_id:int,workspace_id:int,creation_id:string,access_expires:int,recovery_expires:int,action:string}
     */
    private function receipt(array $row, int $access, int $recovery, string $action): array
    {
        if (!in_array($action, ['created', 'replaced'], true)) { throw new RuntimeException('Recovery receipt could not be verified.'); }
        return ['conversation_id' => (int) $row['id'], 'workspace_id' => (int) $row['workspace_id'],
            'creation_id' => $row['creation_key'], 'access_expires' => $access, 'recovery_expires' => $recovery, 'action' => $action];
    }

    private function identifiers(string $site, int $workspace, int $conversation, string $capability): void
    {
        if (preg_match('/\A[A-Za-z0-9_-]{16,64}\z/D', $site) !== 1 || $workspace < 1 || $conversation < 1 || !$this->hash($capability)) {
            throw new SupportError('Conversation not found.', 404);
        }
    }
    private function hash(string $value): bool { return preg_match('/\A[a-f0-9]{64}\z/D', $value) === 1; }
    private function lock(): string { return $this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : ''; }
    /** @param list<mixed> $parameters
     * @return array<mixed>|null
     */
    private function one(string $sql, array $parameters): ?array
    {
        $query = $this->db->prepare($sql); $query->execute($parameters); $row = $query->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }
}
