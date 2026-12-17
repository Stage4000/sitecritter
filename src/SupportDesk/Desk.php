<?php
declare(strict_types=1);
namespace App\SupportDesk;

use PDO;

/** Shared ticket/chat store. No transport or notification success can affect message durability. */
final class Desk
{
    private readonly \Closure $clock;
    public function __construct(private readonly PDO $db, ?callable $clock = null)
    {
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->clock = $clock === null ? static fn(): int => time() : \Closure::fromCallable($clock);
    }

    private function now(): int { return ($this->clock)(); }
    /** @param array<mixed> $args
     * @return array<mixed>|null */
    private function one(string $sql, array $args): ?array
    {
        $s = $this->db->prepare($sql); $s->execute($args);
        return $s->fetch(PDO::FETCH_ASSOC) ?: null;
    }
    /** @param array<mixed> $args */
    private function run(string $sql, array $args): void
    { $s = $this->db->prepare($sql); $s->execute($args); }

    /** @template T
     * @param callable(): T $action
     * @param list<string> $tables
     * @return T
     */
    private function transaction(callable $action, array $tables=Transaction::TABLES): mixed
    {
        return Transaction::run($this->db, $action, $tables);
    }

    private function writeLock(bool $shared = false): string
    {
        return $this->db->inTransaction() && $this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'
            ? ($shared ? ' LOCK IN SHARE MODE' : ' FOR UPDATE') : '';
    }

    private function text(string $value, int $max, string $name): string
    {
        $value = trim($value);
        if ($value === '' || strlen($value) > $max || !preg_match('//u', $value) ||
            preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', $value)) {
            throw new SupportError("Invalid $name.");
        }
        return $value;
    }
    private function key(string $key): string
    {
        if (!preg_match('/^[A-Za-z0-9_-]{16,64}$/D', $key)) { throw new SupportError('Invalid operation ID.'); }
        return $key;
    }

    /** Membership is read on EVERY operation. Platform administrators have no implicit bypass. */
    /** @return array<mixed> */
    private function member(int $workspace, int $user): array
    {
        $m = $this->one(
            'SELECT m.role FROM support_members m JOIN users u ON u.id=m.user_id
             JOIN support_workspaces w ON w.id=m.workspace_id
             WHERE m.workspace_id=? AND m.user_id=? AND m.active=1 AND u.is_active=1 AND w.enabled=1 AND (u.customer_id=w.customer_id OR (u.customer_id IS NULL AND w.customer_id IS NULL))' . $this->writeLock(true),
            [$workspace, $user]
        );
        if (!$m || !in_array($m['role'], ['agent', 'manager'], true)) {
            throw new SupportError('Support access denied.', 403);
        }
        return $m;
    }

    /** @return array<mixed> */
    private function access(int $workspace, int $id, Actor $actor): array
    {
        $c = $this->one(
            'SELECT c.* FROM support_conversations c JOIN support_workspaces w ON w.id=c.workspace_id
             JOIN support_sites s ON s.id=c.site_id AND s.workspace_id=c.workspace_id
             WHERE c.id=? AND c.workspace_id=? AND w.enabled=1' . ($actor->kind==='visitor'?' AND s.enabled=1':'') . $this->writeLock(), [$id, $workspace]
        );
        if (!$c) { throw new SupportError('Conversation not found.', 404); }
        if ($actor->kind === 'agent') { $this->member($workspace, $actor->userId); }
        elseif ((int)$c['requester_expires'] <= $this->now() ||
            !hash_equals((string)$c['requester_hash'], hash('sha256', $actor->token))) {
            throw new SupportError('Conversation not found.', 404);
        }
        return $c;
    }

    /**
     * Read the browser receipt without returning the bearer or messages.
     * The two cookie components remain bound to one enabled support site.
     *
     * @return array{state:'pending',creation_id:string}|array{
     *     state:'active',creation_id:string,workspace_id:int,conversation_id:int,access_expires:int,capability_hash:string}
     */
    public function visitorCookieReceipt(string $siteKey, string $creationId, string $capability): array
    {
        $fingerprint = Actor::visitorFingerprint($capability);
        $creationId = $this->key($creationId);
        $record = $this->one(
            'SELECT c.id, c.workspace_id, c.requester_expires, c.requester_hash
             FROM support_sites s JOIN support_workspaces w ON w.id=s.workspace_id
             LEFT JOIN support_conversations c ON c.site_id=s.id AND c.workspace_id=w.id AND c.creation_key=?
             WHERE s.public_key=? AND s.enabled=1 AND w.enabled=1',
            [$creationId, $siteKey]
        );
        if ($record === null) {
            throw new SupportError('Support unavailable.', 404);
        }
        if ($record['id'] === null) {
            return ['state' => 'pending', 'creation_id' => $creationId];
        }
        if ((int) $record['requester_expires'] <= $this->now()
            || !hash_equals((string) $record['requester_hash'], $fingerprint)) {
            throw new SupportError('Conversation not found.', 404);
        }

        return [
            'state' => 'active', 'creation_id' => $creationId, 'workspace_id' => (int) $record['workspace_id'],
            'conversation_id' => (int) $record['id'], 'access_expires' => (int) $record['requester_expires'],
            'capability_hash' => $fingerprint,
        ];
    }

    /** First slice requires a 256-bit client-created capability retained before sending.
     * Retries with the same creation ID/capability return the original ticket.
     * Origin checking belongs in the HTTP adapter; this secret, not Origin, authorizes history. */
    /** @return array<mixed> */
    public function start(string $siteKey, string $creationId, string $capability, string $subject, string $body, string $recovery = ''): array
    {
        Actor::visitor($capability);
        $creationId = $this->key($creationId);
        $subject = $this->text($subject, 160, 'subject');
        $body = $this->text($body, 12000, 'message');
        return $this->transaction(function () use ($siteKey, $creationId, $capability, $subject, $body, $recovery): array {
            $site = $this->one(
                'SELECT s.*,COALESCE(cfg.recovery_days,0) AS recovery_days FROM support_sites s JOIN support_workspaces w ON w.id=s.workspace_id
                 LEFT JOIN support_workspace_settings cfg ON cfg.workspace_id=w.id WHERE s.public_key=? AND s.enabled=1 AND w.enabled=1' . $this->writeLock(), [$siteKey]
            );
            if (!$site) { throw new SupportError('Support unavailable.', 404); }
            $existing = $this->one('SELECT * FROM support_conversations WHERE site_id=? AND creation_key=?',
                [$site['id'], $creationId]);
            if ($existing) {
                if ((int)$existing['requester_expires'] <= $this->now()) {
                    throw new SupportError('Conversation not found.',404);
                }
                if (!hash_equals($existing['requester_hash'], hash('sha256', $capability)) ||
                    $existing['subject'] !== $subject) {
                    throw new SupportError('Operation ID conflict.', 409);
                }
                $first = $this->one('SELECT body FROM support_messages WHERE conversation_id=? ORDER BY id LIMIT 1', [$existing['id']]);
                if (!$first || $first['body'] !== $body || !Recovery::creationMatches($this->db,(int)$existing['id'],$recovery)) { throw new SupportError('Operation ID conflict.', 409); }
                return $this->creationSummary($existing);
            }
            $now = $this->now();
            $this->run('INSERT INTO support_conversations
                (workspace_id,site_id,requester_hash,requester_expires,creation_key,subject,status,version,created_at,updated_at)
                VALUES (?,?,?,?,?,?,?,1,?,?)',
                [$site['workspace_id'],$site['id'],hash('sha256',$capability),$now+86400,
                 $creationId,$subject,'open',$now,$now]);
            $id = (int)$this->db->lastInsertId();
            Recovery::attach($this->db,$id,$recovery,(int)$site['recovery_days'],$now);
            $this->insertMessage((int)$site['workspace_id'], $id, Actor::visitor($capability), $creationId, 'public', $body, 1);
            return $this->creationSummary($this->access((int)$site['workspace_id'], $id, Actor::visitor($capability)));
        },[...Transaction::TABLES,'support_workspace_settings','support_requester_keys','support_recovery_enrollments']);
    }

    /** @param array<mixed> $c
     * @return array<mixed> */
    private function creationSummary(array $c): array
    {
        $key=$this->one('SELECT expires_at FROM support_requester_keys WHERE conversation_id=?',[$c['id']]);
        return $this->summary($c,true)+['access_expires'=>(int)$c['requester_expires'],'recovery_expires'=>(int)($key['expires_at']??0)];
    }

    /** @param array<mixed> $c
     * @return array<mixed> */
    private function summary(array $c, bool $visitor = false): array
    {
        $summary = array_intersect_key($c, array_flip(['id','workspace_id','site_id','subject','status','assigned_user_id','version','created_at','updated_at']));
        if ($visitor) { unset($summary['assigned_user_id']); }
        return $summary;
    }

    private function insertMessage(int $workspace, int $id, Actor $actor, string $clientId, string $visibility, string $body, int $version): int
    {
        $this->run('INSERT INTO support_messages
            (workspace_id,conversation_id,author_kind,author_id,client_id,visibility,body,created_at)
            VALUES (?,?,?,?,?,?,?,?)',
            [$workspace,$id,$actor->kind,$actor->userId,$clientId,$visibility,$body,$this->now()]);
        $message = (int)$this->db->lastInsertId();
        $this->event($workspace,$id,'message',$message,$actor->userId ?: null,$version);
        return $message;
    }

    private function event(int $workspace, int $id, string $kind, ?int $message, ?int $actor, int $version): void
    {
        $this->run('INSERT INTO support_events (workspace_id,conversation_id,kind,message_id,actor_id,version,created_at)
            VALUES (?,?,?,?,?,?,?)', [$workspace,$id,$kind,$message,$actor,$version,$this->now()]);
    }

    private function assignmentEvent(int $workspace, int $id, ?int $assigned, int $actor, int $version): void
    {
        $this->run('INSERT INTO support_assignment_events
            (workspace_id,conversation_id,assigned_user_id,actor_user_id,version,created_at)
            VALUES (?,?,?,?,?,?)', [$workspace,$id,$assigned,$actor,$version,$this->now()]);
    }

    /** @return array<mixed> */
    public function send(int $workspace, int $id, Actor $actor, string $clientId, string $body, bool $internal = false): array
    {
        $clientId = $this->key($clientId); $body = $this->text($body,12000,'message');
        if ($internal && $actor->kind !== 'agent') { throw new SupportError('Internal notes require an agent.',403); }
        return $this->transaction(function () use ($workspace,$id,$actor,$clientId,$body,$internal): array {
            $c = $this->access($workspace,$id,$actor);
            $visibility = $internal ? 'internal' : 'public';
            $prior = $this->one('SELECT id,body,visibility FROM support_messages
                WHERE conversation_id=? AND author_kind=? AND author_id=? AND client_id=?',
                [$id,$actor->kind,$actor->userId,$clientId]);
            if ($prior) {
                if ($prior['body'] !== $body || $prior['visibility'] !== $visibility) {
                    throw new SupportError('Operation ID conflict.',409);
                }
                return ['message_id'=>(int)$prior['id'],'duplicate'=>true];
            }
            // CAS serializes message/status writers. A conflict is retryable with the SAME client ID.
            // A fresh visitor reply needs attention now, even while the ticket
            // was pending. Earlier retries return above without reopening it.
            $currentStatus = match ($c['status'] ?? null) {
                'open' => 'open',
                'pending' => 'pending',
                'resolved' => 'resolved',
                default => throw new SupportError('Ticket status unavailable.', 409),
            };
            $reopen = !$internal && ($currentStatus === 'resolved'
                || ($currentStatus === 'pending' && $actor->kind === 'visitor'));
            $status = $reopen ? 'open' : $currentStatus;
            $this->cas($c,['status'=>$status,'assigned_user_id'=>$c['assigned_user_id']]);
            $message = $this->insertMessage($workspace,$id,$actor,$clientId,$visibility,$body,(int)$c['version']+1);
            return ['message_id'=>$message,'duplicate'=>false];
        });
    }

    /** @param array<mixed> $c
     * @param array<mixed> $values */
    private function cas(array $c, array $values): void
    {
        $s = $this->db->prepare('UPDATE support_conversations
            SET status=?, assigned_user_id=?,version=version+1,updated_at=? WHERE id=? AND workspace_id=? AND version=?');
        $s->execute([$values['status'],$values['assigned_user_id'],$this->now(),$c['id'],$c['workspace_id'],$c['version']]);
        if ($s->rowCount() !== 1) { throw new SupportError('Conversation changed; refresh and retry.',409); }
    }

    /** @return array<mixed> */
    public function update(int $workspace, int $id, Actor $actor, int $expectedVersion, string $status, ?int $assigned): array
    {
        if ($actor->kind !== 'agent') { throw new SupportError('Agent required.',403); }
        if (!in_array($status,['open','pending','resolved'],true)) { throw new SupportError('Invalid ticket state.'); }
        return $this->transaction(function () use ($workspace,$id,$actor,$expectedVersion,$status,$assigned): array {
            $c = $this->access($workspace,$id,$actor);
            if ((int)$c['version'] !== $expectedVersion) { throw new SupportError('Conversation changed; refresh and retry.',409); }
            if ($assigned !== null) { $this->member($workspace,$assigned); }
            $assignmentChanged = $c['assigned_user_id'] === null ? $assigned !== null
                : $assigned === null || (int)$c['assigned_user_id'] !== $assigned;
            $this->cas($c,['status'=>$status,'assigned_user_id'=>$assigned]);
            $this->event($workspace,$id,'ticket',null,$actor->userId,$expectedVersion+1);
            if ($assignmentChanged) { $this->assignmentEvent($workspace,$id,$assigned,$actor->userId,$expectedVersion+1); }
            return $this->summary($this->access($workspace,$id,$actor));
        });
    }

    /** Every selected version must still match; no partial updates or automatic retries.
     * @param array<mixed> $tickets
     * @return array{updated:int,unchanged:int,tickets:list<array<mixed>>}
     */
    public function updateBatch(int $workspace, Actor $actor, array $tickets, ?string $status, ?int $assigned, bool $keepAssignment): array
    {
        if ($actor->kind !== 'agent') { throw new SupportError('Agent required.',403); }
        if ($status !== null && !in_array($status,['open','pending','resolved'],true)) { throw new SupportError('Invalid ticket state.'); }
        if (($status === null && $keepAssignment) || !$tickets || !array_is_list($tickets) || count($tickets)>20
            || ($assigned !== null && $assigned<1)) { throw new SupportError('Choose 1 to 20 tickets and a status or assignment change.'); }
        $versions=[];
        foreach ($tickets as $ticket) {
            if (!is_array($ticket) || count($ticket)!==2 || !is_int($ticket['id']??null) || $ticket['id']<1
                || !is_int($ticket['version']??null) || $ticket['version']<1 || $ticket['version']>=PHP_INT_MAX
                || isset($versions[$ticket['id']])) { throw new SupportError('Each ticket needs one exact saved version.'); }
            $versions[$ticket['id']]=$ticket['version'];
        }
        ksort($versions,SORT_NUMERIC);
        return $this->transaction(function () use ($workspace,$actor,$versions,$status,$assigned,$keepAssignment): array {
            $current=[];
            // Acquire conversation locks in one stable order before changing any row.
            foreach ($versions as $id=>$expected) {
                $ticket=$this->access($workspace,$id,$actor);
                if ((int)$ticket['version']!==$expected) { throw new SupportError('A selected ticket changed. Nothing was updated; refresh and review the selection.',409); }
                $current[$id]=$ticket;
            }
            if (!$keepAssignment && $assigned!==null) { $this->member($workspace,$assigned); }
            $updated=0;$result=[];
            foreach ($current as $id=>$ticket) {
                $nextStatus=$status??$ticket['status'];
                $nextAssigned=$keepAssignment
                    ? ($ticket['assigned_user_id']===null ? null : (int)$ticket['assigned_user_id'])
                    : $assigned;
                $sameAssignment=$ticket['assigned_user_id']===null ? $nextAssigned===null
                    : $nextAssigned!==null && (int)$ticket['assigned_user_id']===(int)$nextAssigned;
                if ($ticket['status']!==$nextStatus || !$sameAssignment) {
                    $this->cas($ticket,['status'=>$nextStatus,'assigned_user_id'=>$nextAssigned]);
                    $this->event($workspace,$id,'ticket',null,$actor->userId,$versions[$id]+1);
                    if (!$sameAssignment) { $this->assignmentEvent($workspace,$id,$nextAssigned,$actor->userId,$versions[$id]+1); }
                    $ticket=$this->access($workspace,$id,$actor);++$updated;
                }
                $result[]=$this->summary($ticket);
            }
            return ['updated'=>$updated,'unchanged'=>count($result)-$updated,'tickets'=>$result];
        });
    }

    /** Ordered durable cursor. Internal note bodies are never returned to visitors. */
    /** @return array<mixed> */
    public function history(int $workspace, int $id, Actor $actor, int $after = 0): array
    {
        $c = $this->access($workspace,$id,$actor);
        if ($after < 0) { throw new SupportError('Invalid cursor.'); }
        $sql = 'SELECT id,author_kind,visibility,body,created_at FROM support_messages
            WHERE workspace_id=? AND conversation_id=? AND id>?';
        if ($actor->kind === 'visitor') { $sql .= " AND visibility='public'"; }
        $s = $this->db->prepare($sql.' ORDER BY id LIMIT 100');
        $s->execute([$workspace,$id,$after]); $messages=$s->fetchAll(PDO::FETCH_ASSOC);
        $cursor = $messages === [] ? $after : (int)$messages[count($messages)-1]['id'];
        $result = $this->summary($c);
        if ($actor->kind === 'visitor') { unset($result['assigned_user_id']); }
        return ['ticket'=>$result,'messages'=>$messages,'cursor'=>$cursor,'has_more'=>count($messages)===100];
    }

    /**
     * Export an authorized ticket's complete public messages, or no file at all.
     * @return array{ticket_id:int,format:'text',transcript:string}
     */
    public function publicTranscript(int $workspace, int $id, Actor $actor): array
    {
        if ($actor->kind !== 'agent') { throw new SupportError('Agent required.', 403); }
        return $this->transaction(function () use ($workspace, $id, $actor): array {
            $ticket = $this->access($workspace, $id, $actor);
            $query = $this->db->prepare(
                "SELECT author_kind,body,created_at FROM support_messages
                 WHERE workspace_id=? AND conversation_id=? AND visibility='public' ORDER BY id LIMIT 251"
            );
            $query->execute([$workspace, $id]);
            $text = "SiteCritter support ticket #{$id}\n"
                . 'Subject: ' . (string)$ticket['subject'] . "\n"
                . "Customer-visible conversation only. Times are UTC.\n";
            $count = 0;
            while (($row = $query->fetch(PDO::FETCH_ASSOC)) !== false) {
                $author = $row['author_kind'] === 'visitor' ? 'Customer' : 'Support';
                $entry = "\n[" . gmdate('Y-m-d H:i:s', (int)$row['created_at']) . ' UTC] '
                    . $author . "\n" . (string)$row['body'] . "\n";
                if (++$count > 250 || strlen($text) + strlen($entry) > 524288) {
                    throw new SupportError('This conversation is too large to save as one file. Use the inbox to review its complete history.', 413);
                }
                $text .= $entry;
            }
            return ['ticket_id'=>$id, 'format'=>'text', 'transcript'=>$text];
        });
    }

    /** @return list<array<mixed>> */
    public function workspaces(Actor $actor): array
    {
        if ($actor->kind !== 'agent') { throw new SupportError('Agent required.',403); }
        $query = $this->db->prepare('SELECT w.id,w.name FROM support_workspaces w
            JOIN support_members m ON m.workspace_id=w.id JOIN users u ON u.id=m.user_id
            WHERE u.id=? AND u.is_active=1 AND m.active=1 AND m.role IN (\'agent\',\'manager\')
            AND w.enabled=1 AND (u.customer_id=w.customer_id OR (u.customer_id IS NULL AND w.customer_id IS NULL)) ORDER BY w.id LIMIT 100');
        $query->execute([$actor->userId]);
        return array_values($query->fetchAll(PDO::FETCH_ASSOC));
    }

    /** Only current members of this authorized workspace are assignment choices.
     * @return list<array<mixed>>
     */
    public function agents(int $workspace, Actor $actor): array
    {
        if ($actor->kind !== 'agent') { throw new SupportError('Agent required.',403); }
        $this->member($workspace,$actor->userId);
        $query = $this->db->prepare('SELECT u.id,u.name FROM users u JOIN support_members m ON m.user_id=u.id JOIN support_workspaces w ON w.id=m.workspace_id
            WHERE m.workspace_id=? AND m.active=1 AND u.is_active=1 AND m.role IN (\'agent\',\'manager\') AND (u.customer_id=w.customer_id OR (u.customer_id IS NULL AND w.customer_id IS NULL)) ORDER BY u.id LIMIT 100');
        $query->execute([$workspace]);
        return array_values($query->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * Recent unread visitor events across the whole workspace, independent of
     * the current queue page or filters. Existing per-agent read receipts are
     * the source of truth; polling this list never acknowledges a message.
     *
     * @return array{items:list<array<mixed>>,has_more:bool}
     */
    public function unreadActivity(int $workspace, Actor $actor): array
    {
        if ($actor->kind !== 'agent') { throw new SupportError('Agent required.', 403); }
        $this->member($workspace, $actor->userId);
        $query = $this->db->prepare(
            "SELECT e.id AS event_id, c.id AS conversation_id, c.subject, c.status,
                    m.id AS message_id, m.created_at
             FROM support_events e
             JOIN support_messages m ON m.id=e.message_id AND m.workspace_id=e.workspace_id
                 AND m.conversation_id=e.conversation_id
             JOIN support_conversations c ON c.id=e.conversation_id AND c.workspace_id=e.workspace_id
             JOIN support_sites s ON s.id=c.site_id AND s.workspace_id=c.workspace_id
             LEFT JOIN support_reads r ON r.workspace_id=e.workspace_id
                 AND r.conversation_id=e.conversation_id AND r.user_id=?
             WHERE e.workspace_id=? AND e.kind='message' AND m.author_kind='visitor'
                 AND m.visibility='public' AND m.id>COALESCE(r.message_id,0)
             ORDER BY e.id DESC LIMIT 7"
        );
        $query->execute([$actor->userId, $workspace]);
        $items = [];
        while (($row = $query->fetch(PDO::FETCH_ASSOC)) !== false) {
            $items[] = $row;
        }
        $hasMore = count($items) > 6;
        if ($hasMore) { array_pop($items); }
        return ['items' => $items, 'has_more' => $hasMore];
    }

    /**
     * Recently assigned tickets across queue pages and filters. Only the latest
     * assignment for each currently assigned ticket is shown. This is a saved
     * activity list, not an unread/read receipt or a delivery acknowledgement.
     *
     * @return array{items:list<array<mixed>>,has_more:bool}
     */
    public function assignmentActivity(int $workspace, Actor $actor): array
    {
        if ($actor->kind !== 'agent') { throw new SupportError('Agent required.', 403); }
        $this->member($workspace, $actor->userId);
        $query = $this->db->prepare(
            'SELECT e.id AS event_id, c.id AS conversation_id, c.subject, c.status, e.created_at
             FROM support_assignment_events e
             JOIN support_conversations c ON c.id=e.conversation_id AND c.workspace_id=e.workspace_id
                 AND c.assigned_user_id=e.assigned_user_id
             JOIN support_sites s ON s.id=c.site_id AND s.workspace_id=c.workspace_id
             WHERE e.workspace_id=? AND e.assigned_user_id=?
                 AND NOT EXISTS (SELECT 1 FROM support_assignment_events newer
                     WHERE newer.workspace_id=e.workspace_id AND newer.conversation_id=e.conversation_id
                         AND newer.id>e.id)
             ORDER BY e.id DESC LIMIT 7'
        );
        $query->execute([$workspace, $actor->userId]);
        $items = [];
        while (($row = $query->fetch(PDO::FETCH_ASSOC)) !== false) { $items[] = $row; }
        $hasMore = count($items) > 6;
        if ($hasMore) { array_pop($items); }
        return ['items' => $items, 'has_more' => $hasMore];
    }

    /** @return list<array<mixed>> */
    public function inbox(int $workspace, Actor $actor, int $before = PHP_INT_MAX, string $status = '', string $search = '', string $assignment = '', string $reading = '',
        string $order = '', ?int $beforeActivity = null): array
    {
        return $this->inboxRows($workspace, $actor, $before, $status, $search, $assignment, $reading, $order, $beforeActivity, false);
    }

    /** @return array{tickets: list<array<mixed>>, next: array{before: int, before_activity?: int}|null} */
    public function inboxPage(int $workspace, Actor $actor, int $before = PHP_INT_MAX, string $status = '', string $search = '',
        string $assignment = '', string $reading = '', string $order = '', ?int $beforeActivity = null): array
    {
        $tickets = $this->inboxRows($workspace, $actor, $before, $status, $search, $assignment, $reading, $order, $beforeActivity, true);
        $next = null;
        if (count($tickets) > 100) {
            array_pop($tickets);
            $last = $tickets[99];
            $next = ['before' => (int) $last['id']];
            if ($order === 'activity') {
                $next['before_activity'] = (int) $last['updated_at'];
            }
        }
        return ['tickets' => $tickets, 'next' => $next];
    }

    /** @return list<array<mixed>> */
    private function inboxRows(int $workspace, Actor $actor, int $before, string $status, string $search, string $assignment, string $reading,
        string $order, ?int $beforeActivity, bool $lookAhead): array
    {
        if ($actor->kind !== 'agent') { throw new SupportError('Agent required.',403); }
        $this->member($workspace,$actor->userId);
        if (!in_array($status, ['', 'open', 'pending', 'resolved'], true)) { throw new SupportError('Choose a valid ticket status.'); }
        if (!in_array($assignment, ['', 'mine', 'unassigned'], true)) { throw new SupportError('Choose a valid ticket assignment filter.'); }
        if (!in_array($reading, ['', 'unread', 'read'], true)) { throw new SupportError('Choose a valid ticket reading filter.'); }
        $search = trim($search);
        if (!in_array($order, ['', 'activity'], true)) { throw new SupportError('Choose a valid ticket order.'); }
        $activityOrder = $order === 'activity';
        $parameters = [$actor->userId,$workspace];
        if ($activityOrder) {
            if (($beforeActivity === null && $before !== PHP_INT_MAX)
                || ($beforeActivity !== null && ($beforeActivity < 1 || $before < 1 || $before === PHP_INT_MAX))) {
                throw new SupportError('Choose a valid activity page.');
            }
            $cursorFilter = '';
            if ($beforeActivity !== null) {
                $cursorFilter = ' AND (c.updated_at<? OR (c.updated_at=? AND c.id<?))';
                array_push($parameters, $beforeActivity, $beforeActivity, $before);
            }
        } else {
            if ($beforeActivity !== null) { throw new SupportError('Choose a valid ticket page.'); }
            $cursorFilter = ' AND c.id<?';
            $parameters[] = $before;
        }
        if ($status !== '') { $parameters[]=$status; }
        $searchFilter = '';
        if ($search !== '') {
            $search = $this->text($search, 160, 'search text');
            if (preg_match('/\A#[1-9][0-9]*\z/', $search) === 1) {
                $ticket = filter_var(substr($search, 1), FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
                if ($ticket === false) { throw new SupportError('Enter a valid ticket number.'); }
                $parameters[] = $ticket;
                $searchFilter = ' AND c.id=?';
            } else {
                // Treat SQL wildcard/escape characters as literal subject text.
                $parameters[] = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search) . '%';
                $searchFilter = " AND LOWER(c.subject) LIKE LOWER(?) ESCAPE '!'";
            }
        }
        $assignmentFilter = '';
        if ($assignment === 'mine') { $assignmentFilter = ' AND c.assigned_user_id=?'; $parameters[]=$actor->userId; }
        elseif ($assignment === 'unassigned') { $assignmentFilter = ' AND c.assigned_user_id IS NULL'; }
        $sql = 'SELECT c.id,c.site_id,c.subject,c.status,c.assigned_user_id,c.version,c.updated_at,
            COALESCE((SELECT v.id FROM support_messages v WHERE v.workspace_id=c.workspace_id
             AND v.conversation_id=c.id AND v.author_kind=\'visitor\' ORDER BY v.id DESC LIMIT 1),0) AS last_visitor_message_id,
            (SELECT COUNT(*) FROM support_messages m WHERE m.conversation_id=c.id
             AND m.workspace_id=c.workspace_id AND m.author_kind=\'visitor\'
             AND m.id>COALESCE((SELECT r.message_id FROM support_reads r
              WHERE r.workspace_id=c.workspace_id AND r.conversation_id=c.id AND r.user_id=?),0)) AS unread
            FROM support_conversations c WHERE c.workspace_id=?' . $cursorFilter . ($status !== '' ? ' AND c.status=?' : '') . $searchFilter . $assignmentFilter;
        // Filter the same actor-scoped count before pagination, on both SQLite and MySQL.
        if ($reading !== '') { $sql = 'SELECT * FROM (' . $sql . ') support_inbox WHERE unread' . ($reading === 'unread' ? '>0' : '=0'); }
        $s = $this->db->prepare($sql . ($activityOrder ? ' ORDER BY updated_at DESC, id DESC' : ' ORDER BY id DESC') . ($lookAhead ? ' LIMIT 101' : ' LIMIT 100'));
        $s->execute($parameters); return array_values($s->fetchAll(PDO::FETCH_ASSOC));
    }

    public function markRead(int $workspace, int $id, Actor $actor, int $message): void
    {
        if ($actor->kind !== 'agent') { throw new SupportError('Agent required.',403); }
        $this->transaction(function () use ($workspace,$id,$actor,$message): void {
            $c = $this->access($workspace,$id,$actor);
            if (!$this->one('SELECT id FROM support_messages WHERE id=? AND workspace_id=? AND conversation_id=?',[$message,$workspace,$id])) {
                throw new SupportError('Invalid read cursor.');
            }
            // Atomic monotonic read cursor, without changing ticket version on polling.
            $mysql=$this->db->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql';
            $sql=$mysql
                ? 'INSERT INTO support_reads (workspace_id,conversation_id,user_id,message_id) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE message_id=GREATEST(message_id,VALUES(message_id))'
                : 'INSERT INTO support_reads (workspace_id,conversation_id,user_id,message_id) VALUES (?,?,?,?) ON CONFLICT(workspace_id,conversation_id,user_id) DO UPDATE SET message_id=MAX(message_id,excluded.message_id)';
            $this->run($sql,[$workspace,$id,$actor->userId,$message]);
        });
    }
}
