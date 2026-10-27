<?php
declare(strict_types=1);
namespace SiteCritter\Native;
use App\Hosting\ApacheFrontendCandidate;
use App\Hosting\ApacheRenderTarget;
use RuntimeException;

/** Source dispatcher, no application/bootstrap, credentials or production factory.
 * A future verified factory supplies one accepted primary PDO and independently
 * pinned source profile/bundle/config identity. Request fields cannot supply them.
 */
final class FrontendSourceBridge
{
    public const LIMIT=8388608;
    /**
     * @param array<mixed> $profile
     * @param array<mixed> $pins
     */
    public function __construct(private readonly CurrentFrontendInventory $primary,private readonly array $profile,
        private readonly array $pins,private readonly string $sitesRoot='/var/lib/sitecritter/tenants') {}

    /** @param array<mixed> $value */
    public static function canonical(array $value): string
    {
        return json_encode(self::sortValue($value),JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_PRESERVE_ZERO_FRACTION);
    }
    /**
     * @param array<mixed> $value
     * @return array<mixed>
     */
    private static function sortValue(array $value): array
    {
        if (!array_is_list($value)) { ksort($value,SORT_STRING); }
        foreach ($value as $key=>$item) { if (is_array($item)) { $value[$key]=self::sortValue($item); } }
        return $value;
    }
    private function hash(mixed $v): bool { return is_string($v) && preg_match('/\A[a-f0-9]{64}\z/D',$v)===1; }
    /**
     * @param array<mixed> $request
     * @return array<mixed>
     */
    public function dispatch(array $request): array
    {
        $op=$request['operation']??null;$keys=array_keys($request);sort($keys);
        $expected=['attempt_id','job_id','mode','operation','version'];
        if ($op==='render') { $expected=array_merge($expected,['expected_authority','inventory_sha256','profile_sha256','bundle_sha256','generation','retained_routes']);sort($expected); }
        if ($keys!==$expected || ($request['version']??null)!==1 || !in_array($op,['current','inventory','render'],true)
            || !is_int($request['job_id']) || $request['job_id']<1 || !is_int($request['attempt_id']) || $request['attempt_id']<1
            || !in_array($request['mode'],['start','stop','refresh'],true)) { throw new RuntimeException('frontend_request'); }
        $pinKeys=array_keys($this->pins);sort($pinKeys);$profileKeys=array_keys($this->profile);sort($profileKeys);
        foreach ($this->pins as $pin) { if (!$this->hash($pin)) { throw new RuntimeException('frontend_staging'); } }
        if ($pinKeys!==['bundle_sha256','profile_sha256','source_sha256']
            || $profileKeys!==['panel_host','panel_public','panel_socket','version'] || ($this->profile['version']??null)!==1
            || hash('sha256',self::canonical($this->profile))!==($this->pins['profile_sha256']??null)) { throw new RuntimeException('frontend_staging'); }
        if ($op==='current') { $result=$this->primary->current($request['job_id'],$request['attempt_id'],$request['mode']); }
        else {
            $read=$this->primary->read($request['job_id'],$request['attempt_id'],$request['mode']);$result=$read;
            if ($op==='render') {
                if (!is_array($request['expected_authority']) || self::canonical($request['expected_authority'])!==self::canonical($read['authority'])
                    || !$this->hash($request['inventory_sha256']) || $request['inventory_sha256']!==hash('sha256',self::canonical($read['inventory']))
                    || $request['profile_sha256']!==$this->pins['profile_sha256'] || $request['bundle_sha256']!==$this->pins['bundle_sha256']
                    || !is_int($request['generation']) || $request['generation']<1
                    || preg_match('~\A/(?:[A-Za-z0-9_-]+/)*[A-Za-z0-9_-]+\z~D',$this->sitesRoot)!==1) { throw new RuntimeException('frontend_render_binding'); }
                $sid=$read['authority']['service_id'];$cid=$read['authority']['customer_id'];
                if (!is_int($sid) || !is_int($cid)) { throw new RuntimeException('frontend_render_target'); }
                $target=new ApacheRenderTarget($sid,$cid,$this->sitesRoot.'/service-'.$sid.'/public',$this->sitesRoot.'/service-'.$sid.'/data');
                if ($request['mode']!=='stop' && !in_array($read['authority']['website_path'],[null,$target->publicPath],true)) { throw new RuntimeException('frontend_render_target'); }
                $groups=[];
                foreach ($read['inventory'] as $row) {
                    $id=$row['service_id'];
                    if (!isset($groups[$id])) { $groups[$id]=['service_id'=>$id,'customer_id'=>$row['customer_id'],'mode'=>'held','hosts'=>[]]; }
                    if ($groups[$id]['customer_id']!==$row['customer_id']) { throw new RuntimeException('frontend_inventory_binding'); }
                    $groups[$id]['hosts'][]=$row['domain_name'];
                }
                if (!is_array($request['retained_routes']) || !array_is_list($request['retained_routes']) || count($request['retained_routes'])>64) { throw new RuntimeException('frontend_retained_routes'); }
                $retainedServices=[];$lastRetained=0;
                foreach ($request['retained_routes'] as $retained) {
                    if (!is_array($retained)) { throw new RuntimeException('frontend_retained_routes'); }
                    $retainedKeys=array_keys($retained);sort($retainedKeys);
                    if ($retainedKeys!==['customer_id','hosts','service_id'] || !is_int($retained['service_id']) || $retained['service_id']<=$lastRetained
                        || !is_int($retained['customer_id']) || $retained['customer_id']<1 || !is_array($retained['hosts']) || !array_is_list($retained['hosts'])
                        || $retained['hosts']===[] || count($retained['hosts'])>100 || isset($retainedServices[$retained['service_id']])) { throw new RuntimeException('frontend_retained_routes'); }
                    $id=$retained['service_id'];$lastRetained=$id;$retainedServices[$id]=true;
                    if (isset($groups[$id]) && $groups[$id]['customer_id']!==$retained['customer_id']) { throw new RuntimeException('frontend_retained_rebinding'); }
                    $groups[$id]??=['service_id'=>$id,'customer_id'=>$retained['customer_id'],'mode'=>'held','hosts'=>[]];
                    $lastHost=null;
                    foreach ($retained['hosts'] as $host) {
                        if (!is_string($host) || ($lastHost!==null && strcmp($lastHost,$host)>=0)) { throw new RuntimeException('frontend_retained_routes'); }
                        $lastHost=$host;
                        if (!in_array($host,$groups[$id]['hosts'],true)) { $groups[$id]['hosts'][]=$host; }
                    }
                }
                // A target with retired names must stay path-free held until an
                // explicit old/new handoff exists; do not silently drop history.
                if ($request['mode']!=='stop' && isset($retainedServices[$sid])) {
                    $currentHosts=[];foreach ($read['inventory'] as $row) { if ($row['service_id']===$sid) { $currentHosts[]=$row['domain_name']; } }
                    foreach ($groups[$sid]['hosts'] as $host) { if (!in_array($host,$currentHosts,true)) { throw new RuntimeException('frontend_target_retained_names'); } }
                }
                if ($request['mode']!=='stop') { $groups[$sid]=['service_id'=>$sid,'customer_id'=>$cid,'mode'=>'admission','public_path'=>$target->publicPath,'data_path'=>$target->dataPath]; }
                ksort($groups,SORT_NUMERIC);
                $profile=$this->profile;$profile['generation']=$request['generation'];
                $candidate=(new ApacheFrontendCandidate())->render($profile,$read['inventory'],array_values($groups));
                $after=$this->primary->current($request['job_id'],$request['attempt_id'],$request['mode']);
                if (self::canonical($after)!==self::canonical($read['authority'])) { throw new RuntimeException('frontend_render_epoch_changed'); }
                $result=['authority'=>$after,'inventory_sha256'=>$request['inventory_sha256'],'target_fingerprint'=>$target->fingerprint(),'candidate'=>$candidate];
            }
        }
        $reply=['version'=>1,'operation'=>$op,'source_sha256'=>$this->pins['source_sha256'],'profile_sha256'=>$this->pins['profile_sha256'],'bundle_sha256'=>$this->pins['bundle_sha256'],'result'=>$result];
        if (strlen(json_encode($reply,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES))>($op==='current'?4096:self::LIMIT)) { throw new RuntimeException('frontend_response_limit'); }
        return $reply;
    }
}

// No accepted PDO/profile loader exists here. Direct fixed-path execution must
// refuse, rather than claim source staging is real host/connection acceptance.
if (realpath((string)($_SERVER['SCRIPT_FILENAME']??''))===__FILE__) { fwrite(STDERR,"Frontend source factory unavailable.\n");exit(78); }
