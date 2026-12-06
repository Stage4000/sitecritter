<?php
declare(strict_types=1);
namespace SiteCritter\Native;
use App\Hosting\ApacheSiteConfig;
use PDO;
use RuntimeException;

/** Read-only global inventory source. No credentials, bridge operation or authority SQL.
 * current() and internally bracketed read() share one private PDO and existing
 * CurrentFpmAuthority. Future composition must bind it to the accepted primary
 * with migration022 epoch triggers. Never use a replica.
 * No transaction is opened or held across filesystem/renderer work.
 */
final class CurrentFrontendInventory
{
    public function __construct(private readonly PDO $pdo,private readonly bool $trialEntitlements=false) {}

    /** @return array<string,int|string|null> */
    public function current(mixed $jobId,mixed $attemptId,mixed $operation): array
    {
        if (!is_int($jobId) || $jobId<1 || !is_int($attemptId) || $attemptId<1 || !in_array($operation,['start','stop','refresh'],true)) {
            throw new RuntimeException('frontend_inventory_request');
        }
        $q=$this->pdo->prepare('SELECT type FROM jobs WHERE id=:id');$q->execute(['id'=>$jobId]);
        if ($q->fetchColumn()==='service.frontend_publish') {
            if ($operation!=='start') { throw new RuntimeException('frontend_claim_operation'); }
            $reader=new CurrentFrontendPublicationAuthority($this->pdo,$this->trialEntitlements);$claim=$reader->claim($jobId,$attemptId,false);
            $payload=(new CurrentFpmAuthority($this->pdo,$this->trialEntitlements))->claimedPayload($claim);
            return isset($payload['previous_activation_id'])?(new FrontendActivationLedger($this->pdo,$this->trialEntitlements))->reproofAuthority($jobId,$attemptId):$reader->current($jobId,$attemptId);
        }
        $value=(new CurrentFpmAuthority($this->pdo,$this->trialEntitlements))->current($jobId,$attemptId,$operation);
        if ($operation==='refresh' && $value['status']!=='completed') { throw new RuntimeException('frontend_refresh_requires_completed'); }
        return $value;
    }

    /**
     * @return array{authority:array<string,int|string|null>,inventory:list<array{domain_name:string,service_id:int,customer_id:int,status:string,is_primary:int}>}
     */
    public function read(mixed $jobId,mixed $attemptId,mixed $operation): array
    {
        // Same PDO instance is essential: an independently injected replica/global
        // reader cannot borrow the current epoch of another primary connection.
        $before=$this->current($jobId,$attemptId,$operation);
        $rows=$this->inventory();
        $after=$this->current($jobId,$attemptId,$operation);
        if ($before!==$after) { throw new RuntimeException('frontend_inventory_epoch_changed'); }
        return ['authority'=>$before,'inventory'=>$rows];
    }

    /**
     * Internal initial-hold projection on the same primary connection. Global
     * inventory must match the hash pinned when the service was prepared.
     * This does not reserve the root floor or create any dispatch operation.
     * @return array{context_json:string,inventory_json:string}
     */
    public function readPreparedHold(int $activationId,int $jobId,int $attemptId,string $contextSha256): array
    {
        $ledger=new FrontendActivationLedger($this->pdo,$this->trialEntitlements);
        $before=$ledger->currentPreparedHold($activationId,$jobId,$attemptId,$contextSha256);
        $context=FrontendActivationLedger::decode($before);
        $rows=$this->canonicalInventory();
        $pin=FrontendActivationLedger::sha($context['pins']['inventory_sha256']);
        if (!hash_equals($pin,hash('sha256',$rows))
            || $ledger->currentPreparedHold($activationId,$jobId,$attemptId,$contextSha256)!==$before
            || $this->canonicalInventory()!==$rows) {
            throw new RuntimeException('frontend_inventory_prepared_hold_changed');
        }
        return ['context_json'=>$before,'inventory_json'=>$rows];
    }

    /**
     * Internal E1 projection for a future held source, never public admission.
     * The prospective authority still requires the exact original running
     * activation, authorized host, FPM acceptance and pinned global inventory.
     * The caller owns the independently approved panel/profile and original
     * root hold. This projection neither observes nor publishes serving.
     * @return array{context_json:string,receipt_json:string,inventory_json:string}
     */
    public function readArmedHold(string $host,string $panelHost,int $activationId,int $jobId,int $attemptId,
        int $frontendGeneration,string $contextSha256,string $receiptSha256): array
    {
        $ledger=new FrontendActivationLedger($this->pdo,$this->trialEntitlements);
        $authority=new CurrentAdmissionAuthority($this->pdo,$panelHost,$this->trialEntitlements);
        $before=$ledger->record($activationId);
        if ($before['phase']!=='armed' || !is_string($before['context_json']) || strlen($before['context_json'])>16384
            || !is_string($before['receipt_json']) || strlen($before['receipt_json'])>8192
            || !hash_equals($contextSha256,hash('sha256',$before['context_json']))
            || !hash_equals($receiptSha256,hash('sha256',$before['receipt_json']))) {
            throw new RuntimeException('frontend_inventory_armed_hold_refused');
        }
        $context=FrontendActivationLedger::decode($before['context_json']);
        $request=['version'=>1,'operation'=>'admit','host'=>$host,'service_id'=>FrontendActivationLedger::id($context['service_id']),
            'customer_id'=>FrontendActivationLedger::id($context['customer_id'])];
        $identity=[$activationId,$jobId,$attemptId,$frontendGeneration,$contextSha256,$receiptSha256];
        $first=$authority->currentArmedProbe($request,...$identity);
        $receipt=FrontendActivationLedger::decode($before['receipt_json']);
        $keys=array_keys($receipt);sort($keys);
        if ($keys!==['artifact_sha256','context_sha256','generation','manifest_sha256','purpose','version']) {
            throw new RuntimeException('frontend_inventory_armed_hold_refused');
        }
        FrontendActivationLedger::sha($receipt['artifact_sha256']);FrontendActivationLedger::sha($receipt['manifest_sha256']);
        $rows=$this->canonicalInventory();
        $pin=FrontendActivationLedger::sha($context['pins']['inventory_sha256']);
        if (!hash_equals($pin,hash('sha256',$rows)) || $this->canonicalInventory()!==$rows
            || $authority->currentArmedProbe($request,...$identity)!==$first || $ledger->record($activationId)!==$before) {
            throw new RuntimeException('frontend_inventory_armed_hold_changed');
        }
        return ['context_json'=>$before['context_json'],'receipt_json'=>$before['receipt_json'],'inventory_json'=>$rows];
    }

    private function canonicalInventory(): string
    {
        $rows=$this->inventory();
        foreach ($rows as $key=>$row) {
            ksort($row,SORT_STRING);
            $rows[$key]=$row;
        }
        return json_encode($rows,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);
    }

    /** @return list<array{domain_name:string,service_id:int,customer_id:int,status:string,is_primary:int}> */
    private function inventory(): array
    {
        if ($this->inTransaction()) { throw new RuntimeException('frontend_inventory_snapshot'); }
        $q=$this->pdo->query('SELECT domain_name,service_id,customer_id,status,is_primary FROM domains ORDER BY id LIMIT 10001');
        if ($q===false) { throw new RuntimeException('frontend_inventory_unavailable'); }
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows)>10000 || $this->inTransaction()) { throw new RuntimeException('frontend_inventory_limit'); }
        $result=[];
        foreach ($rows as $row) {
            $keys=array_keys($row);sort($keys);
            if ($keys!==['customer_id','domain_name','is_primary','service_id','status']
                || !is_string($row['domain_name']) || (new ApacheSiteConfig())->hostname($row['domain_name'])!==$row['domain_name']
                || !is_string($row['status']) || strlen($row['status'])>64 || !in_array($row['is_primary'],[0,1,'0','1'],true)
                || isset($result[$row['domain_name']])) { throw new RuntimeException('frontend_inventory_row'); }
            $result[$row['domain_name']]=['domain_name'=>$row['domain_name'],'service_id'=>$this->id($row['service_id']),
                'customer_id'=>$this->id($row['customer_id']),'status'=>$row['status'],'is_primary'=>(int)$row['is_primary']];
        }
        ksort($result,SORT_STRING);
        return array_values($result);
    }

    /** @phpstan-impure Reads mutable connection state; query/fetch may change it. */
    private function inTransaction(): bool
    {
        return $this->pdo->inTransaction();
    }

    private function id(mixed $value): int
    {
        if ((!is_int($value) && !is_string($value)) || preg_match('/\A[1-9][0-9]*\z/D',(string)$value)!==1) { throw new RuntimeException('frontend_inventory_id'); }
        $id=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if ($id===false) { throw new RuntimeException('frontend_inventory_id'); }
        return $id;
    }
}
// Class-only source; no Application/bootstrap/env/SQL-bridge or executable entry.
