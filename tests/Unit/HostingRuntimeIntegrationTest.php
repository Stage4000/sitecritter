<?php
declare(strict_types=1);

use App\Hosting\RuntimeCapabilities;
use App\Hosting\RuntimeTarget;
use App\Services\BillingService;
use App\Services\ProvisioningService;
use App\Services\ServiceOperationsService;
use Tests\Support\HostingRuntimeApplication;

require_once dirname(__DIR__) . '/Support/HostingRuntimeFixture.php';

function hosting_runtime_fixture(callable $test, bool $available = true): void
{
    $root = sys_get_temp_dir() . '/sitecritter-runtime-' . bin2hex(random_bytes(8));
    mkdir($root . '/service-1/public/assets', 0700, true);
    mkdir($root . '/service-2/public', 0700, true);
    file_put_contents($root . '/service-1/public/index.php', '<?php echo "Customer";');
    file_put_contents($root . '/service-1/public/.htaccess', 'DirectoryIndex index.php');
    file_put_contents($root . '/service-1/public/assets/site.css', 'body{}');
    file_put_contents($root . '/service-2/public/index.html', 'Other tenant');
    try { $test(new HostingRuntimeApplication($root, $available), $root); }
    finally {
        $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($entries as $entry) {
            if ($entry->isDir() && !$entry->isLink()) { rmdir($entry->getPathname()); }
            else { unlink($entry->getPathname()); }
        }
        rmdir($root);
    }
}

function hosting_runtime_files(string $root): array
{
    $hashes = [];
    foreach (['service-1/public/index.php', 'service-1/public/.htaccess', 'service-1/public/assets/site.css', 'service-2/public/index.html'] as $path) {
        $hashes[$path] = hash_file('sha256', $root . '/' . $path);
    }
    return $hashes;
}

$tests = [
    'Newer suspension reasons fence custom reactivation before effects and under final publication' => static function(): void {
        foreach (['before','backend','publication'] as $stage) {
            hosting_runtime_fixture(static function($app) use($stage): void {
                $app->provisioning()->handle($app->claimedJob(10));
                $suspend=$app->operations()->queueSuspend(1,'Synthetic first hold',null);
                $app->operations()->handleSuspend($app->claimedJob($suspend));
                $reactivate=$app->operations()->queueReactivate(1,null);
                $job=$app->claimedJob($reactivate);
                $service=$app->services()->forAdmin(1);
                $change=static function() use($app): void {
                    $app->db()->pdo()->exec("UPDATE services SET suspension_reason='Synthetic newer hold' WHERE id=1");
                };
                $calls=count($app->backend->calls);$mail=$app->mail->holds;
                if ($stage==='publication') {
                    $change();$published=false;
                    test_assert_throws(static function() use($app,$service,$reactivate,$job,&$published): void {
                        $app->hostingRuntime()->publishResult($service,'reactivate',$reactivate,
                            static function() use(&$published): void { $published=true; },\App\Hosting\ClaimedJobAttempt::fromJob($job));
                    },\App\Hosting\HostingIntentChanged::class);
                    test_assert_same(false,$published);
                } else {
                    if ($stage==='before') { $change(); } else { $app->backend->duringReconcile=$change; }
                    test_assert_throws(static fn()=>$app->operations()->handleReactivate($job),\App\Hosting\HostingIntentChanged::class);
                }
                test_assert_same($calls+($stage==='backend'?1:0),count($app->backend->calls));
                test_assert_same('Synthetic newer hold',$app->db()->pdo()->query('SELECT suspension_reason FROM services WHERE id=1')->fetchColumn());
                test_assert_same('reactivating',$app->db()->pdo()->query('SELECT status FROM services WHERE id=1')->fetchColumn());
                test_assert_same('suspended',$app->db()->pdo()->query('SELECT status FROM services WHERE id=3')->fetchColumn());
                test_assert_same($mail,$app->mail->holds);
                test_assert_same(false,$app->db()->pdo()->inTransaction());
            });
        }
    },
    'Custom lifecycle queue failure rolls back status and durable events' => static function(): void {
        hosting_runtime_fixture(static function($app,$root): void {
            $app->provisioning()->handle($app->claimedJob(10, ['service_id'=>1]));
            $pdo=$app->db()->pdo();
            $before=$pdo->query('SELECT * FROM services ORDER BY id')->fetchAll();
            $events=$pdo->query('SELECT * FROM service_events')->fetchAll();
            $app->jobs=new class extends \App\Services\JobQueue {
                public function __construct() {}
                public function dispatch(string $type,array $payload,?int $actorUserId=null): int { throw new RuntimeException('Synthetic queue failure'); }
            };
            test_assert_throws(static fn()=>$app->operations()->queueSuspend(1,'Synthetic hold',null),RuntimeException::class,'Synthetic queue failure');
            test_assert_same($before,$pdo->query('SELECT * FROM services ORDER BY id')->fetchAll());
            test_assert_same($events,$pdo->query('SELECT * FROM service_events')->fetchAll());
            test_assert_same(false,$pdo->inTransaction());
        });
    },
    'Latest failed custom suspension retries without duplicating or editing customer files' => static function(): void {
        hosting_runtime_fixture(static function($app,$root): void {
            $app->provisioning()->handle($app->claimedJob(10, ['service_id'=>1]));
            $job=$app->operations()->queueSuspend(1,'Synthetic hold',null);
            $before=hosting_runtime_files($root);
            $app->backend->fail=true;
            test_assert_throws(static fn()=>$app->operations()->handleSuspend($app->claimedJob($job, ['service_id'=>1])),RuntimeException::class);
            test_assert_same('failed',$app->db()->pdo()->query('SELECT status FROM services WHERE id=1')->fetchColumn());
            $app->backend->fail=false;
            $app->operations()->handleSuspend($app->claimedJob($job, ['service_id'=>1]));
            test_assert_same('suspended',$app->db()->pdo()->query('SELECT status FROM services WHERE id=1')->fetchColumn());
            test_assert_same('suspended',$app->db()->pdo()->query('SELECT state FROM fixture_runtime WHERE service_id=1')->fetchColumn());
            test_assert_same($before,hosting_runtime_files($root));
        });
    },
    'Old provisioning and suspension deliveries cannot undo newer lifecycle intent' => static function(): void {
        hosting_runtime_fixture(static function($app,$root): void {
            $app->provisioning()->handle($app->claimedJob(10, ['service_id'=>1]));
            $suspend=$app->operations()->queueSuspend(1,'Synthetic hold',null);
            $app->operations()->handleSuspend($app->claimedJob($suspend, ['service_id'=>1]));
            $pdo=$app->db()->pdo();
            $before=$pdo->query('SELECT * FROM services ORDER BY id')->fetchAll();
            $calls=$app->backend->calls;
            test_assert_throws(static fn()=>$app->provisioning()->handle($app->claimedJob(10, ['service_id'=>1])),RuntimeException::class,'superseded');
            test_assert_same($before,$pdo->query('SELECT * FROM services ORDER BY id')->fetchAll());
            test_assert_same($calls,$app->backend->calls);
            $reactivate=$app->operations()->queueReactivate(1,null);
            $app->operations()->handleReactivate($app->claimedJob($reactivate, ['service_id'=>1]));
            $before=$pdo->query('SELECT * FROM services ORDER BY id')->fetchAll();
            $calls=$app->backend->calls;
            $mail=$app->mail->holds;
            test_assert_throws(static fn()=>$app->operations()->handleSuspend($app->claimedJob($suspend, ['service_id'=>1])),RuntimeException::class,'superseded');
            test_assert_same($before,$pdo->query('SELECT * FROM services ORDER BY id')->fetchAll());
            test_assert_same($calls,$app->backend->calls);
            test_assert_same($mail,$app->mail->holds);
            test_assert_same('active',$pdo->query('SELECT state FROM fixture_runtime WHERE service_id=1')->fetchColumn());
        });
    },
    'Runtime rejects missing or foreign job identity before lifecycle changes' => static function(): void {
        hosting_runtime_fixture(static function($app,$root): void {
            $pdo=$app->db()->pdo();
            $before=$pdo->query('SELECT * FROM services')->fetchAll();
            test_assert_throws(static fn()=>$app->provisioning()->handle(['id'=>999,'payload'=>['service_id'=>1]]),RuntimeException::class,'mismatched');
            $pdo->exec("INSERT INTO jobs (id,type,status,payload_json) VALUES (11,'service.provision','queued','{\"service_id\":2}')");
            test_assert_throws(static fn()=>$app->provisioning()->handle(['id'=>11,'payload'=>['service_id'=>1]]),RuntimeException::class,'mismatched');
            test_assert_same($before,$pdo->query('SELECT * FROM services')->fetchAll());
            test_assert_same([],$app->backend->calls);
        });
    },
    'Runtime unavailable blocks provisioning before status, website, directories or mail changes' => static function(): void {
        hosting_runtime_fixture(static function($app, $root): void {
            $before = hosting_runtime_files($root);
            test_assert_throws(static fn() => $app->provisioning()->handle($app->claimedJob(10, ['service_id' => 1])), RuntimeException::class, 'hosting runtime adapter');
            test_assert_same('queued', $app->db()->pdo()->query('SELECT status FROM services WHERE id=1')->fetchColumn());
            test_assert_same(0, (int) $app->db()->pdo()->query('SELECT COUNT(*) FROM websites')->fetchColumn());
            test_assert_same(0, (int) $app->db()->pdo()->query('SELECT COUNT(*) FROM service_events')->fetchColumn());
            test_assert_true(!is_dir($root . '/service-1/data'));
            test_assert_same([], $app->messages->notifications);
            test_assert_same($before, hosting_runtime_files($root));
        }, false);
    },
    'Hosting provisioning and 20 retries preserve files and enrollment with observed runtime before active' => static function(): void {
        hosting_runtime_fixture(static function($app, $root): void {
            $before = hosting_runtime_files($root);
            for ($i=0; $i<20; $i++) { $app->provisioning()->handle($app->claimedJob(10, ['service_id'=>1])); }
            $pdo=$app->db()->pdo();
            test_assert_same('active', $pdo->query('SELECT status FROM services WHERE id=1')->fetchColumn());
            test_assert_same('active', $pdo->query('SELECT state FROM fixture_runtime WHERE service_id=1')->fetchColumn());
            test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM websites')->fetchColumn());
            test_assert_same(0, (int) $pdo->query('SELECT builder_enrolled FROM websites')->fetchColumn());
            test_assert_same(20, (int) $pdo->query("SELECT COUNT(*) FROM provisioning_steps WHERE step_key='runtime.ensure_active' AND status='completed'")->fetchColumn());
            test_assert_same(1, count(array_unique(array_column($app->backend->calls,2))));
            test_assert_same($before, hosting_runtime_files($root));
            test_assert_true(!file_exists($root . '/service-1/public/index.html'));
        });
    },
    'Custom-site suspend and reactivate reconcile backend, preserve source, and cascade mail' => static function(): void {
        hosting_runtime_fixture(static function($app, $root): void {
            $app->provisioning()->handle($app->claimedJob(10, ['service_id'=>1]));
            $before=hosting_runtime_files($root);
            $suspendJob=$app->operations()->queueSuspend(1, 'Synthetic hold', null);
            $app->operations()->handleSuspend($app->claimedJob($suspendJob, ['service_id'=>1,'reason'=>'Synthetic hold']));
            test_assert_same('suspended',$app->db()->pdo()->query('SELECT state FROM fixture_runtime WHERE service_id=1')->fetchColumn());
            test_assert_same(['suspended','active','suspended'],$app->db()->pdo()->query('SELECT status FROM services ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
            $reactivateJob=$app->operations()->queueReactivate(1, null);
            $queued=json_decode($app->db()->pdo()->query('SELECT payload_json FROM jobs WHERE id=' . $reactivateJob)->fetchColumn(),true,512,JSON_THROW_ON_ERROR);
            test_assert_same(hash('sha256','Synthetic hold'),$queued['release_suspension_reason_sha256']);
            test_assert_same('Synthetic hold',$app->db()->pdo()->query('SELECT suspension_reason FROM services WHERE id=1')->fetchColumn());
            test_assert_same('reactivating',$app->db()->pdo()->query('SELECT status FROM services WHERE id=1')->fetchColumn());
            $app->operations()->handleReactivate($app->claimedJob($reactivateJob));
            test_assert_same(null,$app->db()->pdo()->query('SELECT suspension_reason FROM services WHERE id=1')->fetchColumn());
            test_assert_same('active',$app->db()->pdo()->query('SELECT state FROM fixture_runtime WHERE service_id=1')->fetchColumn());
            test_assert_same(['active','active','active'],$app->db()->pdo()->query('SELECT status FROM services ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
            test_assert_same([true,true,false,false],array_column($app->mail->holds,'held'));
            test_assert_same([], $app->output->suspended);
            test_assert_same([], $app->output->restored);
            test_assert_same($before,hosting_runtime_files($root));
        });
    },
    'Backend failure prevents successful activation and is observable and retryable' => static function(): void {
        hosting_runtime_fixture(static function($app, $root): void {
            $before=hosting_runtime_files($root);
            $app->backend->fail=true;
            $app->backend->failureMessage='Synthetic secret: do-not-log-fixture-value';
            test_assert_throws(static fn()=>$app->provisioning()->handle($app->claimedJob(10, ['service_id'=>1])), RuntimeException::class, 'not confirmed');
            $pdo=$app->db()->pdo();
            test_assert_same('failed',$pdo->query('SELECT status FROM services WHERE id=1')->fetchColumn());
            test_assert_same(0,(int)$pdo->query("SELECT COUNT(*) FROM service_events WHERE event_type='active'")->fetchColumn());
            test_assert_same('failed',$pdo->query("SELECT status FROM provisioning_steps WHERE step_key='runtime.ensure_active'")->fetchColumn());
            test_assert_same('The provisioning step could not be confirmed. Review the job before retrying.', $pdo->query("SELECT message FROM provisioning_steps WHERE step_key='runtime.ensure_active'")->fetchColumn());
            test_assert_true(in_array('hosting.runtime_failed',array_column($app->auditLog->logs,'action'),true));
            test_assert_same('Website setup could not be completed.', $pdo->query("SELECT message FROM service_events WHERE event_type='failed'")->fetchColumn());
            $siteFailures = array_values(array_filter($app->auditLog->logs, static fn (array $entry): bool => $entry['action'] === 'provisioning.failed'));
            test_assert_same(['reason'=>'website_setup_unconfirmed','job_id'=>10], $siteFailures[0]['context'] ?? null);
            $reported=json_encode([$app->messages->notifications,$app->auditLog->logs,$pdo->query('SELECT * FROM service_events')->fetchAll(),$pdo->query('SELECT * FROM provisioning_steps')->fetchAll()],JSON_THROW_ON_ERROR);
            test_assert_true(!str_contains($reported,'do-not-log-fixture-value'));
            $app->backend->fail=false;
            $app->provisioning()->handle($app->claimedJob(10, ['service_id'=>1]));
            test_assert_same('active',$pdo->query('SELECT status FROM services WHERE id=1')->fetchColumn());
            test_assert_same($before,hosting_runtime_files($root));
        });
    },
    'Runtime failure leaves mail and child lifecycle untouched during custom suspension' => static function(): void {
        hosting_runtime_fixture(static function($app,$root): void {
            $app->provisioning()->handle($app->claimedJob(10));
            $job=$app->operations()->queueSuspend(1,'Synthetic hold',null);
            $app->backend->fail=true;
            $before=hosting_runtime_files($root);
            test_assert_throws(static fn()=>$app->operations()->handleSuspend($app->claimedJob($job, ['service_id'=>1])), RuntimeException::class);
            test_assert_same([],$app->mail->holds);
            test_assert_same('active',$app->db()->pdo()->query('SELECT status FROM services WHERE id=3')->fetchColumn());
            test_assert_same('failed',$app->db()->pdo()->query('SELECT status FROM services WHERE id=1')->fetchColumn());
            test_assert_same($before,hosting_runtime_files($root));
        });
    },
    'Unconfirmed hosting suspension and reactivation report fixed service notices' => static function (): void {
        foreach (['suspend' => 'Service suspension could not be confirmed.',
            'reactivate' => 'Service reactivation could not be confirmed.'] as $operation => $notice) {
            hosting_runtime_fixture(static function ($app) use ($operation, $notice): void {
                $app->provisioning()->handle($app->claimedJob(10));
                $jobId = $app->operations()->queueSuspend(1, 'Routine fixture hold', null);
                if ($operation === 'reactivate') {
                    $app->operations()->handleSuspend($app->claimedJob($jobId));
                    $jobId = $app->operations()->queueReactivate(1, null);
                }
                $app->backend->fail = true;
                $job = $app->claimedJob($jobId);
                $worker = $operation === 'suspend' ? 'handleSuspend' : 'handleReactivate';
                test_assert_throws(static fn () => $app->operations()->{$worker}($job), RuntimeException::class, 'not confirmed');
                $pdo = $app->db()->pdo();
                test_assert_same('failed', $pdo->query('SELECT status FROM services WHERE id=1')->fetchColumn());
                test_assert_same([$notice], $pdo->query("SELECT message FROM service_events WHERE service_id=1 AND event_type='failed'")->fetchAll(PDO::FETCH_COLUMN));
                test_assert_true(in_array($notice, array_column($app->messages->notifications, 'message'), true));
            });
        }
    },
    'Foreign website path fails preflight without altering service or invoking runtime' => static function(): void {
        hosting_runtime_fixture(static function($app,$root): void {
            $pdo=$app->db()->pdo();
            $insert=$pdo->prepare('INSERT INTO websites (service_id,site_path,builder_enrolled) VALUES (1,:path,0)');
            $insert->execute(['path'=>$root.'/service-2/public']);
            $before=$pdo->query('SELECT * FROM services')->fetchAll();
            test_assert_throws(static fn()=>$app->provisioning()->handle(['payload'=>['service_id'=>1]]), RuntimeException::class, 'destination');
            test_assert_same($before,$pdo->query('SELECT * FROM services')->fetchAll());
            test_assert_same([],$app->backend->calls);
        });
    },
    'Runtime target rejects invalid identity, traversal, foreign binding and directory replacement' => static function(): void {
        hosting_runtime_fixture(static function($app,$root): void {
            $service=['id'=>1,'customer_id'=>1,'service_type'=>'website_hosting'];
            foreach ([['id'=>0],['customer_id'=>0],['id'=>'1x'],['service_type'=>'email_service']] as $bad) {
                test_assert_throws(static fn()=>RuntimeTarget::fromService(array_replace($service,$bad),$root),RuntimeException::class);
            }
            foreach ([['service_id'=>2,'site_path'=>$root.'/service-1/public'],['service_id'=>1,'site_path'=>$root.'/service-1/public/../public']] as $bad) {
                test_assert_throws(static fn()=>RuntimeTarget::fromService($service,$root,$bad),RuntimeException::class);
            }
            file_put_contents($root.'/service-1/data','Not a directory');
            test_assert_throws(static fn()=>RuntimeTarget::fromService($service,$root),RuntimeException::class,'real service directories');
            test_assert_same([],$app->backend->calls);
        });
    },
    'Recovery support is explicitly absent from the default and synthetic runtime' => static function(): void {
        hosting_runtime_fixture(static function($app): void {
            $cap=$app->hostingRuntime()->capabilities();
            test_assert_same(false,$cap->filesRecovery);
            test_assert_same(false,$cap->databaseRecovery);
            test_assert_same(false,$cap->mailRecovery);
            test_assert_same(false,(new RuntimeCapabilities())->supports('provision'));
        });
    },
];
foreach (['tenant','operation','state','isolation'] as $bad) {
    $tests['Unconfirmed runtime receipt fails closed: '.$bad]=static function() use($bad): void {
        hosting_runtime_fixture(static function($app,$root) use($bad): void {
            $app->backend->badReceipt=$bad;
            test_assert_throws(static fn()=>$app->provisioning()->handle(['payload'=>['service_id'=>1]]),RuntimeException::class,'not confirmed');
            test_assert_same('failed',$app->db()->pdo()->query('SELECT status FROM services WHERE id=1')->fetchColumn());
            test_assert_same(0,(int)$app->db()->pdo()->query("SELECT COUNT(*) FROM service_events WHERE event_type='active'")->fetchColumn());
            test_assert_same([],$app->mail->holds);
        });
    };
}
return $tests;
