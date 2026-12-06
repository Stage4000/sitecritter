<?php
declare(strict_types=1);

// Actual PHP activation/authority serialization, with explicit SQLite and OS
// observation fakes. This emits test data only, never a runtime proof or grant.
require dirname(__DIR__).'/bootstrap.php';
require dirname(__DIR__).'/Support/FrontendActivationFixture.php';

use SiteCritter\Native\CurrentAdmissionAuthority;
use SiteCritter\Native\FrontendActivationLedger;

if (PHP_SAPI!=='cli'||count($argv)!==6||!in_array($argv[1],['prepared','armed','accepted'],true)) {
    throw new RuntimeException('fixture_arguments');
}
foreach (array_slice($argv,2) as $hash) {
    if (preg_match('/\A[a-f0-9]{64}\z/D',$hash)!==1) { throw new RuntimeException('fixture_digest'); }
}
[$app,$pdo,$observer,$job,$activation]=frontend_activation_fixture();
$observer->inputOverrides=['profile_sha256'=>$argv[2],'inventory_sha256'=>$argv[5]];
$observer->observationTransform=static fn(array $receipt): array=>array_replace($receipt,['artifact_sha256'=>$argv[3],'manifest_sha256'=>$argv[4]]);
$stop=$argv[1]==='prepared'?'hold':($argv[1]==='armed'?'publish':null);
$sentinel=new RuntimeException('fixture_stop');
$observer->hook=static function(string $stage) use($stop,$sentinel): void { if ($stage===$stop) { throw $sentinel; } };
try { $activation->run($job); } catch (RuntimeException $error) { if ($error!==$sentinel) { throw $error; } }
$row=$pdo->query('SELECT context_json,receipt_json,phase,lease_sequence,renewal_state FROM hosting_frontend_activations')->fetch(PDO::FETCH_ASSOC);
if (!$row||$row['phase']!==($argv[1]==='accepted'?'accepted':$argv[1])) { throw new RuntimeException('fixture_phase'); }
$context=FrontendActivationLedger::decode($row['context_json']);
$q=$pdo->prepare('SELECT status FROM jobs WHERE id=:id');$q->execute(['id'=>$context['job_id']]);
$row['claim_status']=$q->fetchColumn();$row['lease_sequence']=(int)$row['lease_sequence'];
$authority=new CurrentAdmissionAuthority($pdo,'panel.sitecritter.invalid');
$sql=$argv[1]==='accepted'?$authority->currentActivated(frontend_activation_request()):null;
$privateProbe=null;
if ($argv[1]==='armed') {
    $privateProbe=$authority->currentArmedProbe(frontend_activation_request(),$context['activation_id'],$context['job_id'],
        $context['attempt_id'],$context['pins']['generation'],hash('sha256',$row['context_json']),hash('sha256',$row['receipt_json']));
}
$privateHold=$argv[1]==='prepared'
    ?(new FrontendActivationLedger($pdo))->currentPreparedHold($context['activation_id'],$context['job_id'],
        $context['attempt_id'],hash('sha256',$row['context_json']))
    :null;
echo FrontendActivationLedger::json(['row'=>$row,'sql'=>$sql,'private_probe'=>$privateProbe,'private_hold'=>$privateHold]);
