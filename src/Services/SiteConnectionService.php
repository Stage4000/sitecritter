<?php
declare(strict_types=1);
namespace App\Services;

use App\Application;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Throwable;

/**
 * Explicit owner-only, bounded read observations. Never changes hosting or saved DNS/TLS state.
 *
 * @phpstan-type ConnectionHead array{customer_id:positive-int,domain_id:positive-int,website_id:positive-int|null,revision:positive-int,challenge_version:positive-int,active_check_id:positive-int|null,hostname:string,target_binding:string,challenge_id:string,challenge_proof:string,created_at:string,expires_at:string}
 * @psalm-type ConnectionHead = array{customer_id:positive-int,domain_id:positive-int,website_id:positive-int|null,revision:positive-int,challenge_version:positive-int,active_check_id:positive-int|null,hostname:string,target_binding:string,challenge_id:string,challenge_proof:string,created_at:string,expires_at:string}
 */
final class SiteConnectionService
{
    /** Whether a saved service is eligible to offer a new connection check.
     * @param array<mixed> $service
     */
    public static function mayOfferCheck(array $service): bool
    {
        /** @var mixed $reason */
        $reason = $service['suspension_reason'] ?? null;
        return ($service['service_type'] ?? null) === 'website_hosting'
            && ($service['status'] ?? null) === 'active'
            && empty($service['parent_hold_service_id'])
            && ($reason === null || (is_string($reason) && trim($reason) === ''));
    }

    private readonly SiteConnectionObserver $observer;

    public function __construct(private readonly Application $app, ?SiteConnectionObserver $observer = null,
        private readonly ?DateTimeImmutable $clock = null)
    {
        $this->observer = $observer ?? new SiteConnectionProbe();
    }

    /**
     * Return only safe, bounded display fields from the latest attempt for the
     * exact current target and file. An in-flight attempt must not be hidden
     * by showing an older success.
     *
     * @phpstan-return array{id:int,domainId:int,hostname:string,completedAt:string,stale:bool,dns:string,tls:string,content:string,tlsExpiresAt?:string,tlsExpiryAttention?:bool,verificationExpired?:true,observedCertificateExpired?:true}|null
     * @psalm-return array{id:int,domainId:int,hostname:string,completedAt:string,stale:bool,dns:string,tls:string,content:string,tlsExpiresAt?:string,tlsExpiryAttention?:bool,verificationExpired?:true,observedCertificateExpired?:true}|null
     *
     * @psalm-api Called by the routed customer website detail screen.
     * @return array{id:int,completedAt:string,stale:bool,dns:string,tls:string,content:string,tlsExpiresAt?:string,tlsExpiryAttention?:bool,verificationExpired?:true,observedCertificateExpired?:true}|null
     */
    public function launchObservation(int $customer, int $service, int $actor): ?array
    {
        return $this->transaction(function (string $lock) use ($customer, $service, $actor): ?array {
            $scope = $this->scope($customer, $service, $actor, $lock);
            if ($scope['blocked'] !== null || $scope['target'] === null) {
                return null;
            }

            $row = $this->launchRecord($customer, $service, $scope['binding'], $scope['target']);
            return $this->launchSummary($row, $scope['binding'], $scope['target']);
        });
    }

    /**
     * Resolve the saved destination again when the owner opens the phone check.
     * A custom site may have no Builder row. Never probe the host or create a check.
     *
     * @return array{serviceId:int,websiteId:?int,domainId:int,address:string}
     */
    public function phoneAddress(int $customer, int $service, int $actor): array
    {
        return $this->transaction(function (string $lock) use ($customer, $service, $actor): array {
            $scope = $this->scope($customer, $service, $actor, $lock);
            $target = $scope['target'];
            if ($scope['blocked'] !== null || $target === null) {
                throw new SiteConnectionConflict();
            }

            $domain = $this->row(
                'SELECT id, domain_name, is_primary, status, delegation_error FROM domains
                 WHERE id=? AND service_id=? AND customer_id=? AND is_primary=1' . $lock,
                [$target['domainId'], $service, $customer]
            );
            $certificate = $this->row(
                'SELECT domain_id, provider, common_name, status, issued_at, expires_at, last_error FROM certificates
                 WHERE service_id=? AND domain_id=? ORDER BY id DESC LIMIT 1' . $lock,
                [$service, $target['domainId']]
            );
            $websiteId = $scope['website']['id'] ?? null;
            $website = $websiteId === null ? null : $this->row(
                'SELECT builder_enrolled, publish_status FROM websites WHERE id=? AND service_id=?' . $lock,
                [$websiteId, $service]
            );
            if ($domain === null || $certificate === null || ($websiteId !== null && $website === null)) {
                throw new SiteConnectionConflict();
            }

            $policy = new SiteHealthChecklist();
            $saved = $scope['service'] + ['domains' => [$domain], 'certificates' => [$certificate], 'website' => $website];
            $address = $policy->savedPublicAddress($saved, $this->clock);
            if ($address === null || $address !== $target['httpsUrl']) {
                throw new SiteConnectionConflict();
            }

            $row = $this->launchRecord($customer, $service, $scope['binding'], $target);
            $observation = $this->launchSummary($row, $scope['binding'], $target);
            // An unfinished or unreadable latest check must not reveal a previous success.
            if (($row !== null && $observation === null) || $policy->savedAddressHasRecentFailure($saved, $observation)) {
                throw new SiteConnectionConflict();
            }

            return ['serviceId' => $service, 'websiteId' => $websiteId, 'domainId' => $target['domainId'], 'address' => $address];
        });
    }

    /**
     * @param array{domainId:int,hostname:string,httpsUrl:string} $target
     * @return array<mixed>|null
     */
    private function launchRecord(int $customer, int $service, string $binding, array $target): ?array
    {
        return $this->row(
            "SELECT o.id, o.state, o.hostname, o.target_binding, o.challenge_id, o.requested_at,
                    o.completed_at, o.observation_json, h.expires_at AS verification_expires_at
             FROM site_connection_heads h
             JOIN site_connection_operations o ON o.service_id=h.service_id AND o.customer_id=h.customer_id
                AND o.target_binding=h.target_binding AND o.challenge_id=h.challenge_id
                AND o.challenge_version=h.challenge_version AND o.domain_id=h.domain_id AND o.hostname=h.hostname
             WHERE h.service_id=? AND h.customer_id=? AND h.target_binding=? AND h.domain_id=? AND h.hostname=?
               AND o.operation='check'
             ORDER BY o.id DESC LIMIT 1",
            [$service, $customer, $binding, $target['domainId'], $target['hostname']]
        );
    }

    /**
     * @param array<mixed>|null $row
     * @param array{domainId:int,hostname:string,httpsUrl:string} $target
     * @return array{id:int,domainId:int,hostname:string,completedAt:string,stale:bool,dns:string,tls:string,content:string,tlsExpiresAt?:string,tlsExpiryAttention?:bool,verificationExpired?:true,observedCertificateExpired?:true}|null
     */
    private function launchSummary(?array $row, string $binding, array $target): ?array
    {
        $recordId = CustomerSupportGrants::id($row['id'] ?? null);
        if ($row === null || $recordId === null || $row['state'] !== 'completed' || $row['hostname'] !== $target['hostname']
            || !$this->storedTime($row['completed_at']) || $row['completed_at'] > $this->now()
            || !$this->storedTime($row['verification_expires_at'])) {
            return null;
        }
        $result = $this->observation($row, $binding, $row['challenge_id']);
        if ($result['matchesCurrentTarget'] !== true || !is_string($result['completedAt'] ?? null)
            || !is_bool($result['isStale'] ?? null)
            || !is_array($result['dns'] ?? null) || !is_string($result['dns']['state'] ?? null)
            || !is_array($result['tls'] ?? null) || !is_string($result['tls']['state'] ?? null)
            || !is_array($result['content'] ?? null) || !is_string($result['content']['state'] ?? null)) {
            return null;
        }

        $summary = ['id'=>$recordId, 'completedAt'=>$result['completedAt'], 'stale'=>$result['isStale'],
            'dns'=>$result['dns']['state'], 'tls'=>$result['tls']['state'], 'content'=>$result['content']['state']];
        if ($row['verification_expires_at'] <= $this->now()) {
            $summary['verificationExpired'] = true;
        }
        if ($summary['tls'] === 'passed' && is_string($result['tlsExpiresAt'] ?? null)) {
            $expiry = $result['tlsExpiresAt'];
            $summary['tlsExpiresAt'] = $expiry;
            $summary['tlsExpiryAttention'] = !$summary['stale'] && !isset($summary['verificationExpired'])
                && $expiry <= $this->utc($this->offset(86400));
            if ($expiry <= $this->utc($this->now())) {
                $summary['observedCertificateExpired'] = true;
            }
        }
        return ['id'=>$recordId, 'domainId'=>$target['domainId'], 'hostname'=>$target['hostname']] + $summary;
    }

    /**
     * Read exactly one completed check within the authorized website, without
     * using the current result or a history page as a fallback.
     *
     * @return array<string,mixed>
     */
    public function savedObservation(int $customer, int $service, int $actor, int $check): array
    {
        if ($check < 1) { throw new SiteConnectionValidation(); }

        return $this->transaction(function (string $lock) use ($customer, $service, $actor, $check): array {
            $scope = $this->scope($customer, $service, $actor, $lock);
            $row = $this->row(
                "SELECT * FROM site_connection_operations WHERE id=? AND service_id=? AND customer_id=?
                 AND operation='check' AND state='completed' AND completed_at IS NOT NULL AND observation_json IS NOT NULL",
                [$check, $service, $customer]
            );
            if ($row === null) { throw new SiteConnectionNotFound(); }

            $head = $this->head($service, $lock);
            $result = $this->observation($row, $scope['binding'], $head !== null && $head['customer_id'] === $customer ? $head['challenge_id'] : null);
            if (!is_string($result['completedAt'] ?? null)) { throw new SiteConnectionUnavailable(); }
            return $result;
        });
    }

    /** @return array{latest: array<string,mixed>|null, ...<string,mixed>} */
    public function workspace(int $customer, int $service, int $actor, ?int $before = null, bool $currentHistory = false): array
    {
        if ($before !== null && $before < 1) { throw new SiteConnectionValidation(); }
        return $this->transaction(function (string $lock) use ($customer,$service,$actor,$before,$currentHistory): array {
            $scope = $this->scope($customer,$service,$actor,$lock);
            $head = $this->head($service,$lock);
            $now = $this->now();
            $matching = $head !== null && $head['customer_id'] === $customer && hash_equals($scope['binding'],$head['target_binding']);
            $challenge = null;
            if ($head !== null && $head['customer_id'] === $customer) {
                $challenge = ['id'=>$head['challenge_id'],'version'=>$head['challenge_version'],
                    'state'=>!$matching ? 'target_changed' : ($head['expires_at'] <= $now ? 'expired' : 'active'),
                    'filename'=>self::filename($head['challenge_id']),'relativePath'=>'/'.self::filename($head['challenge_id']),
                    'expectedUrl'=>'https://'.$head['hostname'].'/'.self::filename($head['challenge_id']),
                    'createdAt'=>$this->utc($head['created_at']),'expiresAt'=>$this->utc($head['expires_at'])];
            }
            $active = null;
            if ($matching && $head['active_check_id'] !== null) {
                $row = $this->row('SELECT id,state,requested_at FROM site_connection_operations WHERE id=? AND customer_id=? AND operation=\'check\'',[$head['active_check_id'],$customer]);
                if ($row !== null && $row['state'] === 'checking') {
                    $requestedAt = $row['requested_at'] ?? null;
                    if (!is_string($requestedAt) || !$this->storedTime($requestedAt)) { throw new SiteConnectionUnavailable(); }
                    $active = ['id'=>(int)$row['id'],'state'=>$requestedAt < $this->offset(-20) ? 'uncertain' : 'checking','requestedAt'=>$this->utc($requestedAt)];
                }
            }
            [$next,$limited] = $this->rate($customer,$service);
            $blocked = $scope['blocked'];
            if ($blocked === null && !$matching) { $blocked = $head === null ? 'challenge_required' : 'target_changed'; }
            if ($blocked === null && ($challenge['state'] ?? null) === 'expired') { $blocked = 'challenge_expired'; }
            if ($blocked === null && $active !== null && $active['state'] === 'checking') { $blocked = 'check_in_progress'; }
            if ($blocked === null && $limited) { $blocked = 'rate_limit'; }
            if ($blocked === null && $next !== null && $next > $now) { $blocked = 'cooldown'; }
            $historySql = "SELECT * FROM site_connection_operations WHERE service_id=? AND customer_id=? AND operation='check'";
            $historyParameters = [$service,$customer];
            if ($currentHistory && $head !== null && $matching) {
                $historySql .= ' AND target_binding=? AND challenge_id=? AND challenge_version=? AND domain_id=? AND hostname=?';
                array_push($historyParameters, $scope['binding'], $head['challenge_id'], $head['challenge_version'], $head['domain_id'], $head['hostname']);
            } elseif ($currentHistory) {
                // No current matching file: do not fall back to historical results.
                $historySql .= ' AND 1=0';
            }
            if ($before !== null) {
                $historySql .= ' AND id<?';
                $historyParameters[] = $before;
            }
            $history = $this->query($historySql . ' ORDER BY id DESC LIMIT 21', $historyParameters)->fetchAll(PDO::FETCH_ASSOC);
            $nextBefore = count($history)>20 ? (int)$history[19]['id'] : null;
            $history = array_map(fn (array $row): array => $this->observation($row,$scope['binding'],$head['challenge_id'] ?? null),array_slice($history,0,20));
            $finished = $matching ? $this->query(
                "SELECT * FROM site_connection_operations WHERE service_id=? AND customer_id=?
                 AND operation='check' AND state='completed' AND completed_at IS NOT NULL AND observation_json IS NOT NULL
                 AND target_binding=? AND challenge_id=? AND challenge_version=? AND domain_id=? AND hostname=?
                 ORDER BY id DESC LIMIT 2",
                [$service,$customer,$scope['binding'],$head['challenge_id'],$head['challenge_version'],$head['domain_id'],$head['hostname']]
            )->fetchAll(PDO::FETCH_ASSOC) : [];
            $latest = isset($finished[0]) ? $this->observation($finished[0],$scope['binding'],$head['challenge_id'] ?? null) : null;
            $comparison = $scope['blocked'] === null && $active === null && count($finished) === 2
                ? $this->compareFinishedChecks($finished[0], $finished[1], $scope['binding'], $head, $now) : null;
            /** @var mixed $observedExpiry */
            $observedExpiry = $latest['tlsExpiresAt'] ?? null;
            // This is only a visit shortcut for the current passing observation. Do not promote
            // a history record, in-flight check, stale proof or expired observed certificate.
            $openAddress = $scope['target'] !== null && $scope['blocked'] === null && $active === null
                && ($challenge['state'] ?? null) === 'active'
                && ($latest['matchesCurrentTarget'] ?? null) === true && ($latest['isStale'] ?? null) === false
                && ($latest['hostname'] ?? null) === $scope['target']['hostname'] && ($latest['state'] ?? null) === 'passed'
                && ($latest['dns']['state'] ?? null) === 'passed' && ($latest['tls']['state'] ?? null) === 'passed'
                && ($latest['content']['state'] ?? null) === 'passed'
                && ($observedExpiry === null || (is_string($observedExpiry) && $observedExpiry > $this->utc($now)))
                ? $scope['target']['httpsUrl'] : null;
            return ['service'=>['id'=>$service,'name'=>$scope['service']['name'],'status'=>$scope['service']['status']],
                'website'=>$scope['website'],'revision'=>$head === null ? 0 : $head['revision'],
                'targetBinding'=>$scope['binding'],'target'=>$scope['target'],
                'canPrepare'=>$scope['blocked']===null,'canCheck'=>$blocked===null,'blockedReason'=>$blocked,
                'nextCheckAt'=>$next===null ? null : $this->utc($next),'challenge'=>$challenge,'activeCheck'=>$active,
                'latest'=>$latest,'comparison'=>$comparison,'openAddress'=>$openAddress,
                'history'=>$history,'nextBefore'=>$nextBefore,'currentHistory'=>$currentHistory];
        });
    }

    /** @return array{previousId:int,previousAt:string,changes:array<string,array{from:string,to:string}>,certificateExpiryChange:?array{from:string,to:string},addressCountChange:?array{from:int,to:int},verificationHttpStatusChange:?array{from:int,to:int}} */
    public function selectedComparison(int $customer,int $service,int $actor,int $latest,int $earlier):array
    {
        if ($earlier < 1 || $latest <= $earlier) { throw new SiteConnectionNotFound(); }
        return $this->transaction(function (string $lock) use ($customer,$service,$actor,$latest,$earlier):array {
            $scope = $this->scope($customer,$service,$actor,$lock);
            $head = $this->head($service,$lock);
            if ($scope['blocked'] !== null || $head === null || $head['customer_id'] !== $customer
                || !hash_equals($scope['binding'], $head['target_binding']) || $head['active_check_id'] !== null) {
                throw new SiteConnectionNotFound();
            }
            $rows = $this->query(
                "SELECT * FROM site_connection_operations WHERE service_id=? AND customer_id=?
                 AND operation='check' AND state='completed' AND completed_at IS NOT NULL AND observation_json IS NOT NULL
                 AND target_binding=? AND challenge_id=? AND challenge_version=? AND domain_id=? AND hostname=?
                 AND id IN (?,?) ORDER BY id DESC LIMIT 2",
                [$service,$customer,$scope['binding'],$head['challenge_id'],$head['challenge_version'],$head['domain_id'],$head['hostname'],$latest,$earlier]
            )->fetchAll(PDO::FETCH_ASSOC);
            if (count($rows) !== 2) { throw new SiteConnectionNotFound(); }
            return $this->compareFinishedChecks($rows[0],$rows[1],$scope['binding'],$head,$this->now())
                ?? throw new SiteConnectionNotFound();
        });
    }

    /** @return array{id:int,revision:int,challengeId:string,replayed:bool,current:bool} */
    public function prepare(int $customer,int $service,int $actor,int $expectedRevision,string $targetBinding,string $requestKey,
        bool $replace=false,bool $confirmed=false): array
    {
        $this->inputs($expectedRevision,$targetBinding,$requestKey);
        $operation=$replace?'reset':'prepare';
        $fingerprint=$this->fingerprint([$operation,$customer,$service,$actor,$expectedRevision,$targetBinding,$replace,$confirmed]);
        return $this->transaction(function(string $lock) use($customer,$service,$actor,$expectedRevision,$targetBinding,$requestKey,$operation,$fingerprint,$replace,$confirmed):array {
            $scope=$this->scope($customer,$service,$actor,$lock); $this->actionable($scope,$targetBinding);
            $head=$this->head($service,$lock);
            $receipt=$this->receipt($service,$requestKey,$fingerprint,$lock);
            if($receipt!==null) {return $this->preparedReceipt($receipt,$head,true);}
            $this->expect($head,$expectedRevision);
            if($head!==null && $head['customer_id']===$customer && $head['expires_at']>$this->now() && (!$replace || !$confirmed)) {throw new SiteConnectionConflict();}
            $revision=$expectedRevision+1; $this->revision($revision);
            $version=$head===null?1:$head['challenge_version']+1; $this->revision($version);
            $id=bin2hex(random_bytes(16)); $proof=bin2hex(random_bytes(32)); $now=$this->now();
            if($head!==null && $head['active_check_id']!==null) {$this->supersede($head['active_check_id']);}
            $values=[$customer,$revision,$targetBinding,$scope['target']['domainId'],$scope['target']['hostname'],$scope['website']['id']??null,
                $id,$version,$proof,$now,$this->offset(3600),$now,$service];
            if($head===null) {
                $this->query('INSERT INTO site_connection_heads(customer_id,revision,target_binding,domain_id,hostname,website_id,challenge_id,challenge_version,challenge_proof,created_at,expires_at,updated_at,service_id) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)',$values);
            } else {
                $this->query('UPDATE site_connection_heads SET customer_id=?,revision=?,target_binding=?,domain_id=?,hostname=?,website_id=?,challenge_id=?,challenge_version=?,challenge_proof=?,created_at=?,expires_at=?,updated_at=?,active_check_id=NULL WHERE service_id=?',$values);
            }
            $row=$this->insertOperation($scope,$customer,$service,$actor,$operation,$requestKey,$fingerprint,$expectedRevision,$revision,$id,$version,'completed');
            $this->audit($actor,'site_connection.'.$operation,$service,['operation_id'=>$row,'revision'=>$revision]);
            $receipt=$this->row('SELECT * FROM site_connection_operations WHERE id=?',[$row]);
            if($receipt===null) {throw new SiteConnectionUnavailable();}
            return $this->preparedReceipt($receipt,$this->head($service,$lock),false);
        },$customer);
    }

    /** @return array{filename:string,bytes:string} */
    public function download(int $customer,int $service,int $actor,string $challengeId):array
    {
        $this->hex($challengeId,32);
        return $this->transaction(function(string $lock) use($customer,$service,$actor,$challengeId):array {
            $scope=$this->scope($customer,$service,$actor,$lock); $head=$this->head($service,$lock);
            if($head===null || $head['customer_id']!==$customer) {throw new SiteConnectionNotFound();}
            if(!hash_equals($head['challenge_id'],$challengeId)) {throw new SiteConnectionConflict();}
            $this->actionable($scope,$head['target_binding']);
            if($head['expires_at']<=$this->now()) {throw new SiteConnectionConflict();}
            return ['filename'=>self::filename($challengeId),'bytes'=>$this->proofBytes($head)];
        });
    }

    /** @return array{id:int,state:string,replayed:bool} */
    public function check(int $customer,int $service,int $actor,int $expectedRevision,string $targetBinding,string $challengeId,string $requestKey):array
    {
        $this->inputs($expectedRevision,$targetBinding,$requestKey); $this->hex($challengeId,32);
        $fingerprint=$this->fingerprint(['check',$customer,$service,$actor,$expectedRevision,$targetBinding,$challengeId]);
        $started=$this->transaction(function(string $lock) use($customer,$service,$actor,$expectedRevision,$targetBinding,$challengeId,$requestKey,$fingerprint):array {
            $scope=$this->scope($customer,$service,$actor,$lock); $this->actionable($scope,$targetBinding);
            $head=$this->head($service,$lock);
            $receipt=$this->receipt($service,$requestKey,$fingerprint,$lock);
            if($receipt!==null) {return ['id'=>$receipt['id'],'state'=>$receipt['state'],'replayed'=>true];}
            $this->expect($head,$expectedRevision);
            if($head===null || $head['customer_id']!==$customer || !hash_equals($head['target_binding'],$targetBinding)
                || !hash_equals($head['challenge_id'],$challengeId) || $head['expires_at']<=$this->now()) {throw new SiteConnectionConflict();}
            if($head['active_check_id']!==null) {
                $active=$this->row('SELECT state,requested_at FROM site_connection_operations WHERE id=?'.$lock,[$head['active_check_id']]);
                if($active!==null && $active['state']==='checking' && $active['requested_at']>=$this->offset(-20)) {throw new SiteConnectionConflict();}
            }
            [$next,$limited]=$this->rate($customer,$service);
            if($limited || ($next!==null && $next>$this->now())) {throw new SiteConnectionRateLimited();}
            if($head['active_check_id']!==null) {$this->supersede($head['active_check_id']);}
            $revision=$expectedRevision+1; $this->revision($revision);
            $id=$this->insertOperation($scope,$customer,$service,$actor,'check',$requestKey,$fingerprint,$expectedRevision,$revision,$challengeId,$head['challenge_version'],'checking');
            $this->query('UPDATE site_connection_heads SET revision=?,active_check_id=?,last_check_started_at=?,updated_at=? WHERE service_id=?',[$revision,$id,$this->now(),$this->now(),$service]);
            $this->audit($actor,'site_connection.started',$service,['operation_id'=>$id,'revision'=>$revision]);
            return ['id'=>$id,'state'=>'checking','replayed'=>false];
        },$customer);
        if($started['replayed']) {return $started;}
        // A second committed authority read closes the gap between durable start and transport admission.
        $probe=$this->transaction(function(string $lock) use($customer,$service,$actor,$started,$targetBinding,$challengeId):array {
            $scope=$this->scope($customer,$service,$actor,$lock); $this->actionable($scope,$targetBinding);
            $head=$this->active($this->head($service,$lock),$started['id'],$challengeId,$targetBinding);
            // The submitted ID only confirms the exact saved challenge. Transport uses the locked record.
            $target=$scope['target'] ?? throw new SiteConnectionConflict();
            return ['hostname'=>$target['hostname'],'challengeId'=>$head['challenge_id'],'bytes'=>$this->proofBytes($head)];
        });
        try {$observation=SiteConnectionObservation::validate($this->observer->observe($probe['hostname'],$probe['challengeId'],$probe['bytes']));}
        catch(Throwable) {$observation=SiteConnectionObservation::unavailable();}
        return $this->transaction(function(string $lock) use($customer,$service,$actor,$started,$targetBinding,$challengeId,$observation):array {
            $scope=$this->scope($customer,$service,$actor,$lock); $this->actionable($scope,$targetBinding);
            $head=$this->active($this->head($service,$lock),$started['id'],$challengeId,$targetBinding);
            $revision=$head['revision']+1; $this->revision($revision);
            $update=$this->query('UPDATE site_connection_operations SET state=\'completed\',completed_at=?,observation_json=?,result_revision=? WHERE id=? AND state=\'checking\'',
                [$this->now(),json_encode($observation,JSON_THROW_ON_ERROR),$revision,$started['id']]);
            if($update->rowCount()!==1) {throw new SiteConnectionConflict();}
            $this->query('UPDATE site_connection_heads SET revision=?,active_check_id=NULL,updated_at=? WHERE service_id=?',[$revision,$this->now(),$service]);
            $this->audit($actor,'site_connection.completed',$service,['operation_id'=>$started['id'],'revision'=>$revision,'outcome'=>$this->outcome($observation)]);
            return ['id'=>$started['id'],'state'=>'completed','replayed'=>false];
        },$customer);
    }

    /**
     * @return array{service:array<mixed>,website:array{id:int,name:mixed}|null,target:array{domainId:int,hostname:string,httpsUrl:string}|null,binding:string,blocked:string|null}
     */
    private function scope(int $customer,int $service,int $actor,string $lock):array
    {
        if($customer<1 || $service<1 || $actor<1) {throw new SiteConnectionValidation();}
        if(!PlatformSuperAdmin::isDirectSession() || $this->app->auth()->inCustomerSupport()) {throw new SiteConnectionAccessDenied();}
        try {PaidAccessActor::requireCurrent($this->app->db()->pdo(),$actor,$customer,$lock);} catch(\DomainException) {throw new SiteConnectionAccessDenied();}
        $roles=$this->query('SELECT r.name FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=?'.($lock===''?'':' LOCK IN SHARE MODE'),[$actor])->fetchAll(PDO::FETCH_COLUMN);
        if(array_intersect($roles,['admin','support','support_agent'])!==[]) {throw new SiteConnectionAccessDenied();}
        if($this->row('SELECT id FROM customers WHERE id=?'.$lock,[$customer])===null) {throw new SiteConnectionNotFound();}
        $saved=$this->row("SELECT id,name,status,service_type,parent_hold_service_id,
            CASE WHEN suspension_reason IS NOT NULL AND TRIM(suspension_reason) <> '' THEN 1 ELSE 0 END AS recorded_delivery_hold
            FROM services WHERE id=? AND customer_id=?".$lock,[$service,$customer]);
        if($saved===null || $saved['service_type']!=='website_hosting') {throw new SiteConnectionNotFound();}
        $domains=$this->query('SELECT id,customer_id,domain_name FROM domains WHERE service_id=? AND is_primary=1 ORDER BY id'.$lock,[$service])->fetchAll(PDO::FETCH_ASSOC);
        $sites=$this->query('SELECT id,name FROM websites WHERE service_id=? ORDER BY id'.$lock,[$service])->fetchAll(PDO::FETCH_ASSOC);
        $website=count($sites)===1?['id'=>(int)$sites[0]['id'],'name'=>$sites[0]['name']]:null;
        $target=null; $blocked=null;
        if(count($domains)===0) {$blocked='missing_domain';}
        elseif(count($domains)!==1 || count($sites)>1 || (int)$domains[0]['customer_id']!==$customer) {$blocked='ambiguous_domain';}
        else {
            $hostname=$domains[0]['domain_name'];
            if(!is_string($hostname) || strlen($hostname)>253 || preg_match('/\A(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}\z/D',$hostname)!==1) {$blocked='invalid_domain';}
            else {$target=['domainId'=>(int)$domains[0]['id'],'hostname'=>$hostname,'httpsUrl'=>'https://'.$hostname.'/'];}
        }
        $binding=$this->fingerprint([$customer,$service,$target['domainId']??null,$target['hostname']??null,$website['id']??null]);
        if($blocked===null && $saved['status']!=='active') {$blocked='service_inactive';}
        if($blocked===null && ($saved['parent_hold_service_id']!==null || (int)$saved['recorded_delivery_hold']===1)) {$blocked='service_held';}
        unset($saved['recorded_delivery_hold']);
        return ['service'=>$saved,'website'=>$website,'target'=>$target,'binding'=>$binding,'blocked'=>$blocked];
    }

    /** @param array{blocked:?string,binding:string,target:array{domainId:int,hostname:string,httpsUrl:string}|null,...} $scope */
    private function actionable(array $scope,string $binding):void
    {
        if($scope['blocked']!==null || $scope['target']===null || !hash_equals($scope['binding'],$binding)) {throw new SiteConnectionConflict();}
    }
    /** @param ConnectionHead|null $head */
    private function expect(?array $head,int $revision):void
    {
        if(($head===null?0:$head['revision'])!==$revision) {throw new SiteConnectionConflict();}
    }
    /** @param ConnectionHead|null $head
     * @return ConnectionHead
     */
    private function active(?array $head,int $id,string $challenge,string $binding):array
    {
        if($head===null || $head['active_check_id']!==$id || !hash_equals($head['challenge_id'],$challenge)
            || !hash_equals($head['target_binding'],$binding) || $head['expires_at']<=$this->now()) {throw new SiteConnectionConflict();}
        $row=$this->row('SELECT state,result_revision FROM site_connection_operations WHERE id=?',[$id]);
        if($row===null || $row['state']!=='checking' || (int)$row['result_revision']!==$head['revision']) {throw new SiteConnectionConflict();}
        return $head;
    }
    /** @return ConnectionHead|null */
    private function head(int $service,string $lock):?array
    {
        $row=$this->row('SELECT * FROM site_connection_heads WHERE service_id=?'.$lock,[$service]);
        if ($row === null) { return null; }
        $serviceId = $this->headId($row['service_id'] ?? null);
        $customerId = $this->headId($row['customer_id'] ?? null);
        $domainId = $this->headId($row['domain_id'] ?? null);
        $revision = $this->headId($row['revision'] ?? null);
        $version = $this->headId($row['challenge_version'] ?? null);
        $websiteId = $row['website_id'] === null ? null : $this->headId($row['website_id']);
        $activeCheckId = $row['active_check_id'] === null ? null : $this->headId($row['active_check_id']);
        $challengeId = $this->headHex($row['challenge_id'] ?? null, 32);
        $challengeProof = $this->headHex($row['challenge_proof'] ?? null, 64);
        $binding = $this->headHex($row['target_binding'] ?? null, 64);
        $hostname = $row['hostname'] ?? null;
        $createdAt = $this->headTime($row['created_at'] ?? null);
        $expiresAt = $this->headTime($row['expires_at'] ?? null);
        $this->headTime($row['updated_at'] ?? null);
        if ($row['last_check_started_at'] !== null) { $this->headTime($row['last_check_started_at']); }
        if ($serviceId !== $service || $revision > 4294967295 || $version > 4294967295
            || !is_string($hostname) || strlen($hostname) > 253
            || preg_match('/\A(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}\z/D', $hostname) !== 1
            || !hash_equals($binding, $this->fingerprint([$customerId, $service, $domainId, $hostname, $websiteId]))
            || $expiresAt !== $this->add($createdAt, 3600)) {
            throw new SiteConnectionUnavailable();
        }
        return ['customer_id'=>$customerId,'domain_id'=>$domainId,'website_id'=>$websiteId,
            'revision'=>$revision,'challenge_version'=>$version,'active_check_id'=>$activeCheckId,
            'hostname'=>$hostname,'target_binding'=>$binding,'challenge_id'=>$challengeId,'challenge_proof'=>$challengeProof,
            'created_at'=>$createdAt,'expires_at'=>$expiresAt];
    }

    /** @return positive-int */
    private function headId(mixed $value): int
    {
        if ((!is_int($value) && !is_string($value)) || !$this->storedPositive($value)) {
            throw new SiteConnectionUnavailable();
        }
        $id = (int)$value;
        if ($id < 1) { throw new SiteConnectionUnavailable(); }
        return $id;
    }

    private function headHex(mixed $value, int $length): string
    {
        if (!is_string($value) || strlen($value) !== $length || preg_match('/\A[a-f0-9]+\z/D', $value) !== 1) {
            throw new SiteConnectionUnavailable();
        }
        return $value;
    }

    private function headTime(mixed $value): string
    {
        if (!is_string($value) || !$this->storedTime($value)) { throw new SiteConnectionUnavailable(); }
        return $value;
    }

    /** @return array{id:int,state:string,result_revision:int,challenge_id:string}|null */
    private function receipt(int $service,string $key,string $fingerprint,string $lock):?array
    {
        $row=$this->row('SELECT id,state,result_revision,challenge_id,request_fingerprint FROM site_connection_operations WHERE service_id=? AND request_key=?'.$lock,[$service,$key]);
        if ($row === null) { return null; }
        $recordedFingerprint = $row['request_fingerprint'] ?? null;
        if (!is_string($recordedFingerprint)) { throw new SiteConnectionUnavailable(); }
        if (!hash_equals($recordedFingerprint, $fingerprint)) { throw new SiteConnectionConflict(); }
        return $this->validatedReceipt($row);
    }
    /** @param array<mixed> $row
     * @return array{id:int,state:string,result_revision:int,challenge_id:string}
     */
    private function validatedReceipt(array $row): array
    {
        $state = $row['state'] ?? null;
        if (!is_string($state)) { throw new SiteConnectionUnavailable(); }
        return ['id'=>$this->headId($row['id'] ?? null),'state'=>$state,
            'result_revision'=>$this->headId($row['result_revision'] ?? null),
            'challenge_id'=>$this->headHex($row['challenge_id'] ?? null,32)];
    }
    /** @param array<mixed> $row
     * @param ConnectionHead|null $head
     * @return array{id:int,revision:int,challengeId:string,replayed:bool,current:bool}
     */
    private function preparedReceipt(array $row,?array $head,bool $replayed):array
    {
        $row = $this->validatedReceipt($row);
        return ['id'=>$row['id'],'revision'=>$row['result_revision'],'challengeId'=>$row['challenge_id'],'replayed'=>$replayed,
            'current'=>$head!==null && hash_equals($head['challenge_id'],$row['challenge_id']) && $head['expires_at']>$this->now()];
    }
    /** @param array{binding:string,target:array{domainId:int,hostname:string,httpsUrl:string}|null,...} $scope */
    private function insertOperation(array $scope,int $customer,int $service,int $actor,string $operation,string $key,string $fingerprint,int $expected,int $revision,string $challenge,int $version,string $state):int
    {
        $target = $scope['target'] ?? throw new SiteConnectionConflict();
        $this->query('INSERT INTO site_connection_operations(service_id,customer_id,actor_user_id,operation,request_key,request_fingerprint,expected_revision,result_revision,target_binding,domain_id,hostname,challenge_id,challenge_version,state,requested_at,completed_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
            [$service,$customer,$actor,$operation,$key,$fingerprint,$expected,$revision,$scope['binding'],$target['domainId'],$target['hostname'],$challenge,$version,$state,$this->now(),$state==='completed'?$this->now():null]);
        $id=(int)$this->app->db()->pdo()->lastInsertId(); if($id<1) {throw new SiteConnectionUnavailable();} return $id;
    }
    private function supersede(int $id):void {$this->query('UPDATE site_connection_operations SET state=\'superseded\',completed_at=? WHERE id=? AND state=\'checking\'',[$this->now(),$id]);}

    /** @return array{?string,bool} */
    private function rate(int $customer,int $service):array
    {
        $latest=$this->row('SELECT requested_at FROM site_connection_operations WHERE service_id=? AND operation=\'check\' ORDER BY id DESC LIMIT 1',[$service]);
        $next=$latest===null?null:$this->add($this->headTime($latest['requested_at'] ?? null),60);
        $rows=$this->query('SELECT requested_at FROM site_connection_operations WHERE customer_id=? AND operation=\'check\' AND requested_at>? ORDER BY requested_at,id',[$customer,$this->offset(-3600)])->fetchAll(PDO::FETCH_COLUMN);
        $limited=count($rows)>=10;
        if($limited) {$hour=$this->add($this->headTime($rows[count($rows)-10] ?? null),3600);if($next===null || $hour>$next) {$next=$hour;}}
        return [$next,$limited];
    }
    /** @param array<mixed> $row
     * @return array<string,mixed>
     */
    private function observation(array $row,string $binding,mixed $challengeId):array
    {
        $observedBinding = $row['target_binding'] ?? null;
        $observedChallenge = $row['challenge_id'] ?? null;
        if (!is_string($observedBinding) || !is_string($observedChallenge)) {
            throw new SiteConnectionUnavailable();
        }
        $savedState = $row['state'] ?? null;
        $requestedAt = $row['requested_at'] ?? null;
        $completedAt = $row['completed_at'] ?? null;
        $savedObservation = $row['observation_json'] ?? null;
        if (!in_array($savedState, ['checking','completed','superseded'], true)
            || !array_key_exists('completed_at', $row) || !array_key_exists('observation_json', $row)
            || !is_string($requestedAt) || !$this->storedTime($requestedAt)
            || ($completedAt !== null && (!is_string($completedAt) || !$this->storedTime($completedAt)))
            || ($savedObservation !== null && !is_string($savedObservation))) { throw new SiteConnectionUnavailable(); }
        $invalidCompletion = $savedState === 'completed' && $completedAt !== null
            && ($completedAt < $requestedAt || $completedAt > $this->now());
        if ($invalidCompletion) {
            // Keep the attempted check in history without presenting impossible evidence as a result.
            $completedAt = null;
            $savedObservation = null;
        }
        $completed = $completedAt === null ? null : $this->utc($completedAt);
        if ($invalidCompletion) {
            $observation = SiteConnectionObservation::unavailable();
            $state = 'uncertain';
        } elseif($savedObservation!==null) {
            if($savedState!=='completed' || $completed===null) {throw new SiteConnectionUnavailable();}
            $raw=json_decode($savedObservation,true,16,JSON_THROW_ON_ERROR);
            if(!is_array($raw)) {throw new SiteConnectionUnavailable();}
            $observation=SiteConnectionObservation::validate($raw);$state=$this->outcome($observation);
        } else {
            if($savedState==='completed') {throw new SiteConnectionUnavailable();}
            $observation=SiteConnectionObservation::unavailable();
            $state=$savedState==='checking' && $requestedAt<$this->offset(-20)?'uncertain':$savedState;
        }
        $observedExpiry = $observation['tlsExpiresAt'] ?? null;
        if ($observation['tls']['state'] === 'passed' && is_string($observedExpiry)
            && $completed !== null && $observedExpiry > $completed && $observedExpiry <= $this->utc($this->now())) {
            $observation['observedCertificateExpired'] = true;
        }
        foreach(['dns','tls','content'] as $part) {$observation[$part]['observedAt']=$savedObservation!==null && $observation[$part]['state']!=='not_checked'?$completed:null;}
        return ['id'=>(int)$row['id'],'hostname'=>$row['hostname'],'state'=>$state,
            'requestedAt'=>$this->utc($requestedAt),'completedAt'=>$completed,
            'matchesCurrentTarget'=>hash_equals($observedBinding,$binding) && is_string($challengeId) && hash_equals($observedChallenge,$challengeId),
            'isStale'=>$savedObservation!==null && $completedAt !== null && $completedAt<$this->offset(-900)]+$observation;
    }
    /**
     * @param array<mixed> $latest
     * @param array<mixed> $previous
     * @param ConnectionHead|null $head
     * @return array{previousId:int,previousAt:string,changes:array<string,array{from:string,to:string}>,certificateExpiryChange:?array{from:string,to:string},addressCountChange:?array{from:int,to:int},verificationHttpStatusChange:?array{from:int,to:int}}|null
     */
    private function compareFinishedChecks(array $latest, array $previous, string $binding, ?array $head, string $now): ?array
    {
        $previousTime = $previous['completed_at'] ?? null;
        $latestTime = $latest['completed_at'] ?? null;
        if (!$this->storedPositive($previous['id'] ?? null) || !is_string($previousTime) || !is_string($latestTime)
            || !$this->storedTime($previousTime) || !$this->storedTime($latestTime)
            || $previousTime > $latestTime || $latestTime > $now) {
            return null;
        }

        $before = $this->observation($previous, $binding, $head['challenge_id'] ?? null);
        $after = $this->observation($latest, $binding, $head['challenge_id'] ?? null);
        if (!is_string($before['completedAt'] ?? null) || !is_string($after['completedAt'] ?? null)) { return null; }
        $changes = [];
        foreach (['dns','tls','content'] as $step) {
            $from = $before[$step]['state'] ?? null;
            $to = $after[$step]['state'] ?? null;
            if (!is_string($from) || !is_string($to)) { return null; }
            if ($from !== $to) { $changes[$step] = ['from'=>$from,'to'=>$to]; }
        }
        $earlierExpiry = is_string($before['tlsExpiresAt'] ?? null) ? $before['tlsExpiresAt'] : null;
        $latestExpiry = is_string($after['tlsExpiresAt'] ?? null) ? $after['tlsExpiresAt'] : null;
        $expiryChange = $earlierExpiry !== null && $latestExpiry !== null && $earlierExpiry !== $latestExpiry
            ? ['from'=>$earlierExpiry,'to'=>$latestExpiry] : null;
        $oldCount = is_int($before['addressCount'] ?? null) ? $before['addressCount'] : null;
        $newCount = is_int($after['addressCount'] ?? null) ? $after['addressCount'] : null;
        $addressCountChange = is_int($oldCount) && is_int($newCount) && $oldCount > 0 && $newCount > 0
            && $oldCount !== $newCount ? ['from'=>$oldCount,'to'=>$newCount] : null;
        $oldStatus = is_int($before['httpStatus'] ?? null) ? $before['httpStatus'] : null;
        $newStatus = is_int($after['httpStatus'] ?? null) ? $after['httpStatus'] : null;
        // A successful HTTP response can still return the wrong verification file.
        $verificationHttpStatusChange = ($before['content']['state'] ?? null) === 'failed'
            && ($after['content']['state'] ?? null) === 'failed'
            && $oldStatus !== null && $newStatus !== null && $oldStatus !== $newStatus
            ? ['from'=>$oldStatus,'to'=>$newStatus] : null;
        return ['previousId'=>(int)$previous['id'],'previousAt'=>$this->utc($previousTime),'changes'=>$changes,
            'certificateExpiryChange'=>$expiryChange,'addressCountChange'=>$addressCountChange,
            'verificationHttpStatusChange'=>$verificationHttpStatusChange];
    }

    /** @param array{dns:array{state:string,...},tls:array{state:string,...},content:array{state:string,...},...} $value */
    private function outcome(array $value):string
    {
        $states=[$value['dns']['state'],$value['tls']['state'],$value['content']['state']];
        return $states===['passed','passed','passed']?'passed':(in_array('failed',$states,true)?'failed':'unavailable');
    }
    private function inputs(int $revision,string $binding,string $key):void {$this->revision($revision);$this->hex($binding,64);$this->hex($key,32);}
    private function revision(int $value):void {if($value<0 || $value>4294967295) {throw new SiteConnectionValidation();}}
    private function hex(string $value,int $length):void {if(strlen($value)!==$length || preg_match('/\A[a-f0-9]+\z/D',$value)!==1) {throw new SiteConnectionValidation();}}
    /** @param array<mixed> $value */
    private function fingerprint(array $value):string {return hash('sha256',json_encode($value,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES));}
    private static function filename(string $id):string {return 'sitecritter-connection-'.$id.'.txt';}
    /** @param ConnectionHead $head */
    private function proofBytes(array $head):string {return "SiteCritter connection check v1\n".$head['challenge_proof']."\n";}
    private function now():string {return ($this->clock??new DateTimeImmutable('now',new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');}
    private function offset(int $seconds):string {return $this->add($this->now(),$seconds);}
    private function add(string $time,int $seconds):string {return (new DateTimeImmutable($time,new DateTimeZone('UTC')))->modify(($seconds<0?'':'+').$seconds.' seconds')->format('Y-m-d H:i:s');}
    private function utc(string $time):string {return str_replace(' ','T',$time).'Z';}
    private function storedPositive(mixed $value):bool
    {
        return (is_int($value) || (is_string($value) && preg_match('/\A[1-9][0-9]*\z/D',$value)===1))
            && filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])!==false;
    }
    private function storedTime(mixed $time):bool
    {
        if(!is_string($time)) {return false;}
        $date=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$time,new DateTimeZone('UTC'));
        return $date!==false && $date->format('Y-m-d H:i:s')===$time;
    }
    /** @param array<mixed> $context */
    private function audit(int $actor,string $action,int $service,array $context):void {$this->app->audit()->log($actor,$action,'service',$service,$context);}
    /** @param list<mixed> $values */
    private function query(string $sql,array $values=[]):\PDOStatement
    {
        $query=$this->app->db()->pdo()->prepare($sql);if($query===false || !$query->execute($values)) {throw new SiteConnectionUnavailable();}return $query;
    }
    /** @param list<mixed> $values
     * @return array<mixed>|null
     */
    private function row(string $sql,array $values=[]):?array {$row=$this->query($sql,$values)->fetch(PDO::FETCH_ASSOC);return $row===false?null:$row;}
    /** @template T
     * @param callable(string):T $operation
     * @return T
     */
    private function transaction(callable $operation,?int $reserve=null):mixed {return SiteConnectionTransaction::run($this->app->db()->pdo(),$operation,$reserve);}
}
