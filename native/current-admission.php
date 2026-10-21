<?php
declare(strict_types=1);
namespace SiteCritter\Native;
use PDO;
use RuntimeException;

/** Read-only fresh primary authority. No application bootstrap or credentials. */
final class CurrentAdmissionAuthority
{
    public function __construct(private readonly PDO $pdo, private readonly string $controlPlaneHost) {}

    private function id(mixed $value): int
    {
        if ((!is_int($value) && !is_string($value)) || preg_match('/\A[1-9][0-9]*\z/D',(string)$value)!==1) { throw new RuntimeException('admission_denied'); }
        $id=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if ($id===false) { throw new RuntimeException('admission_denied'); } return $id;
    }

    /** @param array<mixed> $request
     * @return array<string,int|string>
     */
    public function current(array $request): array
    {
        $keys=array_keys($request);sort($keys);
        if ($keys!==['customer_id','host','operation','service_id','version'] || $request['version']!==1 || $request['operation']!=='admit'
            || !is_int($request['service_id']) || !is_int($request['customer_id']) || !is_string($request['host'])
            || strlen($request['host'])>253 || preg_match('/\A(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{0,61}[a-z0-9]\z/D',$request['host'])!==1
            || $this->pdo->inTransaction()) { throw new RuntimeException('admission_denied'); }
        $service=$this->id($request['service_id']);$customer=$this->id($request['customer_id']);
        if (strlen($this->controlPlaneHost)>253 || preg_match('/\A(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{0,61}[a-z0-9]\z/D',$this->controlPlaneHost)!==1) { throw new RuntimeException('admission_denied'); }
        // One primary snapshot includes complete bounded global domain inventory,
        // acceptance, current intent/attempt and service/customer/website state.
        $q=$this->pdo->prepare("SELECT h.*,s.status AS service_status,s.billing_status,s.service_type,s.customer_id AS actual_customer,
            s.parent_hold_service_id,s.suspension_reason,c.status AS customer_status,w.site_path,
            j.type,j.status AS job_status,j.payload_json,j.attempts,a.attempt_number,a.status AS attempt_status,a.payload_json AS attempt_payload,
            d.domain_name,d.service_id AS domain_service,d.customer_id AS domain_customer,d.status AS domain_status,d.is_primary
            FROM hosting_admission_acceptance h JOIN hosting_admission_fences f ON f.service_id=h.service_id AND f.intent_epoch=h.intent_epoch AND f.generation_floor=h.generation JOIN services s ON s.id=h.service_id JOIN customers c ON c.id=s.customer_id
            JOIN websites w ON w.service_id=s.id JOIN jobs j ON j.id=h.job_id JOIN job_attempts a ON a.id=h.attempt_id AND a.job_id=j.id
            CROSS JOIN domains d
            WHERE h.service_id=:service AND h.customer_id=:customer
            AND OCTET_LENGTH(j.payload_json)<=4096 AND OCTET_LENGTH(a.payload_json)<=4096
            AND a.id=(SELECT MAX(a2.id) FROM job_attempts a2 WHERE a2.job_id=j.id)
            AND j.id=(SELECT MAX(j2.id) FROM jobs j2 WHERE j2.type IN ('service.provision','service.suspend','service.reactivate')
              AND CAST(JSON_UNQUOTE(JSON_EXTRACT(j2.payload_json,'$.service_id')) AS UNSIGNED)=s.id)
            ORDER BY d.id LIMIT 10001");
        $q->execute(['service'=>$service,'customer'=>$customer]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if ($rows===[] || count($rows)>10000) { throw new RuntimeException('admission_denied'); } $row=$rows[0];
        $payload=json_decode((string)$row['payload_json'],true,16,JSON_THROW_ON_ERROR);
        if (!is_array($payload) || $row['payload_json']!==json_encode($payload,JSON_THROW_ON_ERROR)
            || $this->id($payload['service_id']??null)!==$service || $this->id($payload['expected_customer_id']??null)!==$customer
            || $this->id($row['actual_customer'])!==$customer || $row['service_status']!=='active' || $row['customer_status']!=='active'
            || $row['service_type']!=='website_hosting' || !in_array($row['billing_status'],['paid','current'],true)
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
        return ['intent_epoch'=>$this->id($row['intent_epoch']),'host'=>$request['host'],'service_id'=>$service,'customer_id'=>$customer,'job_id'=>$this->id($row['job_id']),
            'attempt_id'=>$this->id($row['attempt_id']),'generation'=>$this->id($row['generation']),'target_fingerprint'=>$fingerprint,'hosts_sha256'=>$hash];
    }
}

// No executable entry, credential lookup or application wiring. Trusted future
// transport composition must supply a fresh primary PDO, never a replica/cache.
