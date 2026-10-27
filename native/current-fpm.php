<?php
declare(strict_types=1);
namespace SiteCritter\Native;
use PDO;
use RuntimeException;

/** Fresh primary intent only. No application bootstrap, executable entry or credentials. */
final class CurrentFpmAuthority
{
    public function __construct(private readonly PDO $pdo) {}
    private function id(mixed $value): int
    {
        if ((!is_int($value)&&!is_string($value)) || preg_match('/\A[1-9][0-9]*\z/D',(string)$value)!==1) { throw new RuntimeException('fpm_authority_refused'); }
        $id=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if ($id===false) { throw new RuntimeException('fpm_authority_refused'); } return $id;
    }
    /** @return array<string,int|string|null> */
    public function current(int $jobId,int $attemptId,string $operation,bool $lockedSnapshot=false): array
    {
        $this->id($jobId);$this->id($attemptId);
        if (!in_array($operation,['start','stop','refresh'],true)||($this->pdo->inTransaction()!==$lockedSnapshot)) { throw new RuntimeException('fpm_authority_refused'); }
        $q=$this->pdo->prepare("SELECT f.intent_epoch,j.type,j.status AS job_status,j.payload_json,j.attempts,j.reserved_by,
            a.status AS attempt_status,a.attempt_number,a.worker_name,a.payload_json AS attempt_payload,
            s.id AS service_id,s.customer_id,s.service_type,s.status AS service_status,s.billing_status,s.parent_hold_service_id,s.suspension_reason,
            c.status AS customer_status,w.site_path,d.domain_name,d.customer_id AS domain_customer,d.status AS domain_status,d.is_primary
            FROM jobs j JOIN job_attempts a ON a.job_id=j.id
            JOIN services s ON CAST(JSON_UNQUOTE(JSON_EXTRACT(j.payload_json,'$.service_id')) AS UNSIGNED)=s.id
            JOIN hosting_admission_fences f ON f.service_id=s.id JOIN customers c ON c.id=s.customer_id LEFT JOIN websites w ON w.service_id=s.id LEFT JOIN domains d ON d.service_id=s.id AND :read_domains=1
            WHERE j.id=:job AND a.id=:attempt AND OCTET_LENGTH(j.payload_json)<=4096 AND OCTET_LENGTH(a.payload_json)<=4096
            AND a.id=(SELECT MAX(a2.id) FROM job_attempts a2 WHERE a2.job_id=j.id)
            AND j.id=(SELECT MAX(j2.id) FROM jobs j2 WHERE j2.type IN ('service.provision','service.suspend','service.reactivate')
                AND CAST(JSON_UNQUOTE(JSON_EXTRACT(j2.payload_json,'$.service_id')) AS UNSIGNED)=s.id)
            ORDER BY d.id LIMIT 101".($lockedSnapshot?" LOCK IN SHARE MODE":""));
        $q->execute(['job'=>$jobId,'attempt'=>$attemptId,'read_domains'=>$operation==='stop'?0:1]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if ($rows===[]||count($rows)>100) { throw new RuntimeException('fpm_authority_refused'); } $row=$rows[0];
        $payload=json_decode((string)$row['payload_json'],true,16,JSON_THROW_ON_ERROR);
        if (!is_array($payload)||$row['payload_json']!==json_encode($payload,JSON_THROW_ON_ERROR)
            ||$this->id($payload['service_id']??null)!==$this->id($row['service_id'])||$this->id($payload['expected_customer_id']??null)!==$this->id($row['customer_id'])
            ||$row['attempt_payload']!==$row['payload_json']||$this->id($row['attempts'])!==$this->id($row['attempt_number'])||$row['service_type']!=='website_hosting'
            ||$row['job_status']!==$row['attempt_status']) { throw new RuntimeException('fpm_authority_refused'); }
        if ($row['job_status']==='running') {
            if (!is_string($row['reserved_by'])||$row['reserved_by']===''||$row['worker_name']!==$row['reserved_by']) { throw new RuntimeException('fpm_authority_refused'); }
        } elseif ($operation!=='refresh'||$row['job_status']!=='completed') { throw new RuntimeException('fpm_authority_refused'); }
        $hosts=[];$primary=0;
        if ($operation==='stop') {
            if ($row['type']!=='service.suspend'||!in_array($row['service_status'],['suspending','suspended','failed'],true)) { throw new RuntimeException('fpm_authority_refused'); }
        } else {
            if (!in_array($row['type'],['service.provision','service.reactivate'],true)||$row['customer_status']!=='active'
                ||!in_array($row['billing_status'],['paid','current'],true)||$row['parent_hold_service_id']!==null||!in_array($row['suspension_reason'],[null,''],true)
                ||!in_array($row['service_status'],$row['job_status']==='completed'?($row['type']==='service.provision'?['active','runtime_ready']:['active']):['queued','provisioning','reactivating','failed'],true)) { throw new RuntimeException('fpm_authority_refused'); }
            foreach ($rows as $domain) {
                $name=$domain['domain_name'];
                if (!is_string($name)||strlen($name)>253||preg_match('/\A(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{0,61}[a-z0-9]\z/D',$name)!==1
                    ||$this->id($domain['domain_customer'])!==$this->id($row['customer_id'])||$domain['domain_status']!=='dns_ready'
                    ||!in_array($domain['is_primary'],[0,'0',false,1,'1',true],true)||in_array($name,$hosts,true)) { throw new RuntimeException('fpm_authority_refused'); }
                $hosts[]=$name;$primary+=(int)$domain['is_primary'];
            }
            if ($primary!==1) { throw new RuntimeException('fpm_authority_refused'); }
        }
        sort($hosts,SORT_STRING);
        return ['intent_epoch'=>$this->id($row['intent_epoch']),'service_id'=>$this->id($row['service_id']),'customer_id'=>$this->id($row['customer_id']),'job_id'=>$jobId,'attempt_id'=>$attemptId,
            'type'=>(string)$row['type'],'status'=>(string)$row['job_status'],'website_path'=>$row['site_path'],'hosts_sha256'=>hash('sha256',json_encode($hosts,JSON_THROW_ON_ERROR))];
    }
}
