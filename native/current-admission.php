<?php
declare(strict_types=1);
namespace SiteCritter\Native;
use PDO;
use RuntimeException;

/** Read-only fresh primary authority. No application bootstrap or credentials. */
final class CurrentAdmissionAuthority
{
    /** Trial policy is trusted opt-in; no request key can change it. */
    public function __construct(private readonly PDO $pdo, private readonly string $controlPlaneHost, private readonly bool $trialEntitlements = false) {}

    private function id(mixed $value): int
    {
        if ((!is_int($value) && !is_string($value)) || preg_match('/\A[1-9][0-9]*\z/D',(string)$value)!==1) { throw new RuntimeException('admission_denied'); }
        $id=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if ($id===false) { throw new RuntimeException('admission_denied'); } return $id;
    }

    /** @param array<mixed> $request
     * @return array<string,int|string>
     */
    public function current(array $request): array { return $this->read($request,false); }

    /** Dormant v2 SQL gate. Future native v2 composition MUST use this path plus
     * the independent serving reader, never ordinary current as a fallback.
     * @param array<mixed> $request
     * @return array<string,int|string>
     */
    public function currentActivated(array $request): array { return $this->read($request,true); }


    /**
     * Read-only SQL evidence for a future protected, private probe. The caller
     * must independently pin the held root reservation and the actual probe
     * endpoint. This is deliberately unavailable through the public SQL bridge
     * and does not grant, publish, complete, or start customer serving.
     *
     * @param array<mixed> $request
     * @return array<string,int|string>
     */
    public function currentArmedProbe(
        array $request,
        int $activationId,
        int $jobId,
        int $attemptId,
        int $frontendGeneration,
        string $contextSha256,
        string $receiptSha256
    ): array {
        if (min($activationId,$jobId,$attemptId,$frontendGeneration)<1) { throw new RuntimeException('armed_probe_identity'); }
        FrontendActivationLedger::sha($contextSha256);FrontendActivationLedger::sha($receiptSha256);
        return $this->read($request,true,[
            'activation_id'=>$activationId,'job_id'=>$jobId,'attempt_id'=>$attemptId,
            'frontend_generation'=>$frontendGeneration,'context_sha256'=>$contextSha256,'receipt_sha256'=>$receiptSha256,
        ]);
    }
    /** @param array<mixed> $request
     * @param array{activation_id:int,job_id:int,attempt_id:int,frontend_generation:int,context_sha256:string,receipt_sha256:string}|null $probe
     * @return array<string,int|string>
     */
    private function read(array $request,bool $activated,?array $probe=null): array
    {
        $armed=$probe!==null;
        $keys=array_keys($request);sort($keys);
        if ($keys!==['customer_id','host','operation','service_id','version'] || $request['version']!==1 || $request['operation']!=='admit'
            || !is_int($request['service_id']) || !is_int($request['customer_id']) || !is_string($request['host'])
            || strlen($request['host'])>253 || preg_match('/\A(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{0,61}[a-z0-9]\z/D',$request['host'])!==1
            || $this->pdo->inTransaction()) { throw new RuntimeException('admission_denied'); }
        $service=$this->id($request['service_id']);$customer=$this->id($request['customer_id']);
        if (strlen($this->controlPlaneHost)>253 || preg_match('/\A(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{0,61}[a-z0-9]\z/D',$this->controlPlaneHost)!==1) { throw new RuntimeException('admission_denied'); }
        // One primary snapshot includes complete bounded global domain inventory,
        // acceptance, current intent/attempt and service/customer/website state.
        $activationFields=$activated?",z.id AS activation_id,z.lease_sequence AS activation_lease_sequence,z.job_id AS activation_job_id,z.attempt_id AS activation_attempt_id,z.context_json AS activation_context,z.receipt_json AS activation_receipt,
            zj.status AS activation_status,zj.payload_json AS activation_payload,zj.attempts AS activation_attempts,zj.reserved_by AS activation_worker,
            za.status AS activation_attempt_status,za.payload_json AS activation_attempt_payload,za.attempt_number AS activation_attempt_number,za.worker_name AS activation_attempt_worker":'';
        $phase=$armed?'armed':'accepted';
        $activationJoins=$activated?" JOIN hosting_frontend_activations z ON z.service_id=h.service_id AND z.phase='$phase' AND z.renewal_state='clear'
            AND z.id=(SELECT MAX(z2.id) FROM hosting_frontend_activations z2 WHERE z2.service_id=h.service_id)
            JOIN jobs zj ON zj.id=z.job_id AND zj.type='service.frontend_publish'
            AND zj.id=(SELECT MAX(zj2.id) FROM jobs zj2 WHERE zj2.type='service.frontend_publish' AND CAST(JSON_UNQUOTE(JSON_EXTRACT(zj2.payload_json,'$.service_id')) AS UNSIGNED)=h.service_id)
            JOIN job_attempts za ON za.id=z.attempt_id AND za.job_id=zj.id
            AND za.id=(SELECT MAX(za2.id) FROM job_attempts za2 WHERE za2.job_id=zj.id)":'';
        $activationWhere=$activated?' AND w.builder_enrolled=0':'';
        $q=$this->pdo->prepare("SELECT h.*".$activationFields.",s.status AS service_status,s.billing_status,s.service_type,s.customer_id AS actual_customer,
            s.parent_hold_service_id,s.suspension_reason,c.status AS customer_status,w.site_path,
            j.type,j.status AS job_status,j.payload_json,j.attempts,a.attempt_number,a.status AS attempt_status,a.payload_json AS attempt_payload,
            d.domain_name,d.service_id AS domain_service,d.customer_id AS domain_customer,d.status AS domain_status,d.is_primary".
            ($this->trialEntitlements ? TrialEntitlement::projectionSql(true) : '')."
            FROM hosting_admission_acceptance h JOIN hosting_admission_fences f ON f.service_id=h.service_id AND f.intent_epoch=h.intent_epoch AND f.generation_floor=h.generation JOIN services s ON s.id=h.service_id JOIN customers c ON c.id=s.customer_id
            JOIN websites w ON w.service_id=s.id JOIN jobs j ON j.id=h.job_id JOIN job_attempts a ON a.id=h.attempt_id AND a.job_id=j.id
            ".$activationJoins." CROSS JOIN domains d
            WHERE h.service_id=:service AND h.customer_id=:customer".$activationWhere."
            AND OCTET_LENGTH(j.payload_json)<=4096 AND OCTET_LENGTH(a.payload_json)<=4096
            AND a.id=(SELECT MAX(a2.id) FROM job_attempts a2 WHERE a2.job_id=j.id)
            AND j.id=(SELECT MAX(j2.id) FROM jobs j2 WHERE j2.type IN ('service.provision','service.suspend','service.reactivate')
              AND CAST(JSON_UNQUOTE(JSON_EXTRACT(j2.payload_json,'$.service_id')) AS UNSIGNED)=s.id)
            ORDER BY d.id LIMIT 10001");
        $q->execute(['service'=>$service,'customer'=>$customer]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if ($rows===[] || count($rows)>10000) { throw new RuntimeException('admission_denied'); } $row=$rows[0];
        $payload=json_decode((string)$row['payload_json'],true,16,JSON_THROW_ON_ERROR);
        $billingAllowed=in_array($row['billing_status'],['paid','current'],true)
            ||(!$armed&&$this->trialEntitlements&&$row['billing_status']==='trialing'&&is_array($payload)
                &&TrialEntitlement::allows($row['trial_entitlement_json']??null,$service,$customer,
                    $this->id($row['job_id']),$payload['trial_terms_sha256']??null));
        if (!is_array($payload) || $row['payload_json']!==json_encode($payload,JSON_THROW_ON_ERROR)
            || $this->id($payload['service_id']??null)!==$service || $this->id($payload['expected_customer_id']??null)!==$customer
            || $this->id($row['actual_customer'])!==$customer || $row['service_status']!=='active' || $row['customer_status']!=='active'
            || $row['service_type']!=='website_hosting' || !$billingAllowed
            || $row['parent_hold_service_id']!==null || !in_array($row['suspension_reason'],[null,''],true)
            || !in_array($row['type'],['service.provision','service.reactivate'],true) || $row['job_status']!=='completed' || $row['attempt_status']!=='completed'
            || $this->id($row['attempts'])!==$this->id($row['attempt_number']) || $row['attempt_payload']!==$row['payload_json']
            || $row['site_path']!=='/var/lib/sitecritter/tenants/service-'.$service.'/public') { throw new RuntimeException('admission_denied'); }
        $hosts=[];$inventory=[];$primary=0;
        foreach ($rows as $domain) {
            $host=$domain['domain_name'];
            if (!is_string($host) || strlen($host)>253 || preg_match('/\A(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{0,61}[a-z0-9]\z/D',$host)!==1
                || isset($inventory[$host])) { throw new RuntimeException('admission_denied'); }
            $inventory[$host]=$this->id($domain['domain_service']);
            if ($this->id($domain['domain_service'])===$service) {
                if ($this->id($domain['domain_customer'])!==$customer || $domain['domain_status']!=='dns_ready'
                    || !in_array($domain['is_primary'],[0,'0',false,1,'1',true],true)) { throw new RuntimeException('admission_denied'); }
                $hosts[]=$host;$primary+=(int)$domain['is_primary'];
            }
        }
        if ($hosts===[] || count($hosts)>100 || $primary!==1 || !in_array($request['host'],$hosts,true)) { throw new RuntimeException('admission_denied'); }
        foreach ($hosts as $host) { foreach ($inventory as $other=>$owner) {
            if (implode('.',array_slice(explode('.',$host),-2))===implode('.',array_slice(explode('.',$this->controlPlaneHost),-2))
                || ($owner!==$service && implode('.',array_slice(explode('.',$host),-2))===implode('.',array_slice(explode('.',$other),-2)))) { throw new RuntimeException('admission_denied'); }
        } }
        sort($hosts,SORT_STRING);
        $fingerprint=hash('sha256',json_encode([$service,$customer,'/var/lib/sitecritter/tenants/service-'.$service.'/public','/var/lib/sitecritter/tenants/service-'.$service.'/data'],JSON_THROW_ON_ERROR));
        $hash=hash('sha256',json_encode($hosts,JSON_THROW_ON_ERROR));
        if ($row['target_fingerprint']!==$fingerprint || $row['hosts_sha256']!==$hash) { throw new RuntimeException('admission_denied'); }
        $activation=[];
        if ($activated) {
            $context=FrontendActivationLedger::decode($row['activation_context']);$receipt=FrontendActivationLedger::decode($row['activation_receipt']);
            $claim=['payload_json'=>$row['activation_payload'],'attempt_payload'=>$row['activation_attempt_payload'],'attempts'=>$row['activation_attempts'],
                'attempt_number'=>$row['activation_attempt_number'],'job_status'=>$row['activation_status'],'attempt_status'=>$row['activation_attempt_status'],
                'reserved_by'=>$row['activation_worker'],'worker_name'=>$row['activation_attempt_worker']];
            $publication=(new CurrentFpmAuthority($this->pdo))->claimedPayload($claim);
            $purpose=$armed?'observed-frontend-v2':'serving-frontend-v2';
            if ($context['job_id']!==$this->id($row['activation_job_id'])||$context['attempt_id']!==$this->id($row['activation_attempt_id'])||$publication!==$context['payload']||$context['activation_id']!==$this->id($row['activation_id'])||$context['service_id']!==$service||$context['customer_id']!==$customer
                ||$context['runtime_job_id']!==$this->id($row['job_id'])||$context['runtime_attempt_id']!==$this->id($row['attempt_id'])
                ||$context['origin']['hosts_sha256']!==$hash||$context['origin']['website_path']!==$row['site_path']||$context['epoch_after']!==$this->id($row['intent_epoch'])||!FrontendActivationLedger::epochEdge($context)
                ||($receipt['purpose']??null)!==$purpose||$receipt['version']!==2||$receipt['context_sha256']!==hash('sha256',FrontendActivationLedger::json($context))||$receipt['generation']!==$context['pins']['generation']) { throw new RuntimeException('activation_admission_denied'); }
            foreach (['service_id','customer_id','job_id','attempt_id','generation','target_fingerprint','hosts_sha256','intent_epoch'] as $key) {
                if (!is_array($context['fpm_binding'])||!array_key_exists($key,$context['fpm_binding'])||(string)$context['fpm_binding'][$key]!== (string)$row[$key]) { throw new RuntimeException('activation_fpm_revoked'); }
            }
            $activation=['activation_id'=>$this->id($row['activation_id']),'activation_lease_sequence'=>FrontendActivationLedger::counter($row['activation_lease_sequence']),'activation_context_sha256'=>$receipt['context_sha256'],
                'activation_receipt_sha256'=>hash('sha256',FrontendActivationLedger::json($receipt)),'activation_claim_status'=>(string)$row['activation_status']];
            if ($probe!==null) {
                if (isset($context['reproof_of'])||($context['notice_activation_id']??null)!==$probe['activation_id']
                    ||$activation['activation_claim_status']!=='running'||$activation['activation_lease_sequence']!==0
                    ||$activation['activation_id']!==$probe['activation_id']||$context['job_id']!==$probe['job_id']||$context['attempt_id']!==$probe['attempt_id']
                    ||$receipt['generation']!==$probe['frontend_generation']||!hash_equals($activation['activation_context_sha256'],$probe['context_sha256'])
                    ||!hash_equals($activation['activation_receipt_sha256'],$probe['receipt_sha256'])) { throw new RuntimeException('armed_probe_denied'); }
                $activation['frontend_generation']=$receipt['generation'];
            }
        }
        return $activation+['intent_epoch'=>$this->id($row['intent_epoch']),'host'=>$request['host'],'service_id'=>$service,'customer_id'=>$customer,'job_id'=>$this->id($row['job_id']),
            'attempt_id'=>$this->id($row['attempt_id']),'generation'=>$this->id($row['generation']),'target_fingerprint'=>$fingerprint,'hosts_sha256'=>$hash];
    }
}

// No executable entry, credential lookup or application wiring. Trusted future
// transport composition must supply a fresh primary PDO, never a replica/cache.
