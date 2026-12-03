<?php
declare(strict_types=1);

use App\SupportDesk\{Actor,ConfigurationCenter,ConfigurationForms,Desk,DeviceSessions,Schema,Settings,SupportError};

final class AssignedConfigurationFailurePdo extends PDO
{
    public ?string $commitMode = null;
    public bool $failAudit = false;
    private bool $business = false;

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (str_starts_with($query,'UPDATE support_workspaces SET name=')) {
            $this->business = true;
        }
        if ($this->failAudit && str_starts_with($query,'INSERT INTO support_admin_events')) {
            $this->failAudit = false;
            throw new RuntimeException('Synthetic configuration audit failure');
        }
        return parent::prepare($query,$options);
    }

    public function commit(): bool
    {
        if ($this->business && $this->commitMode !== null) {
            $mode = $this->commitMode;
            $this->commitMode = null;
            $this->business = false;
            if ($mode === 'committed') {
                parent::commit();
            }
            return false;
        }
        return parent::commit();
    }
}

function assignedConfigurationDb(?PDO $db = null): PDO
{
    $db ??= new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $db->exec("CREATE TABLE users(id INTEGER PRIMARY KEY,customer_id INTEGER,name TEXT,email TEXT,password_hash TEXT,is_active INTEGER);
        CREATE TABLE roles(id INTEGER PRIMARY KEY,name TEXT);
        CREATE TABLE user_roles(user_id INTEGER,role_id INTEGER,PRIMARY KEY(user_id,role_id));
        INSERT INTO roles VALUES(1,'admin'),(2,'customer')");
    $insert = $db->prepare('INSERT INTO users VALUES(?,?,?,?,?,?)');
    foreach ([[1,1,'Client manager',1],[2,2,'Foreign manager',1],[3,null,'In-house manager',1],
        [4,1,'Client teammate',1],[5,1,'Inactive account',0],[6,null,'Unprivileged staff',1],[7,1,'Second manager',1]] as [$id,$owner,$name,$active]) {
        $insert->execute([$id,$owner,$name,'member'.$id.'@example.invalid',
            password_hash('synthetic-config-password',PASSWORD_DEFAULT),$active]);
        $db->prepare('INSERT INTO user_roles VALUES(?,?)')->execute([$id,$id===3?1:2]);
    }
    Schema::install($db);
    $db->exec("INSERT INTO support_workspaces VALUES(1,1,'Client A',1,0),(2,2,'Foreign client',1,0),(3,NULL,'In house',1,0);
        INSERT INTO support_members VALUES(1,1,'manager',1),(2,2,'manager',1),(3,3,'manager',1);
        INSERT INTO support_sites VALUES(1,1,'config-client-a-0001','Client widget','https://a.example',1),
            (2,2,'config-client-b-0001','Foreign widget','https://b.example',1),
            (3,3,'config-inhouse-0001','In-house widget','https://panel.example',1)");
    return $db;
}

function assignedConfigurationDenied(callable $operation, int $status): void
{
    try {
        $operation();
    } catch (SupportError $error) {
        test_assert_same($status,$error->status);
        return;
    }
    throw new RuntimeException('Expected assigned configuration denial.');
}

/** @return array<string,string> */
function assignedConfigurationPost(array $model, string $action, array $overrides = []): array
{
    $binding = $model['forms'][$action];
    $data = [
        'account'=>(string)$model['user_id'],'workspace'=>(string)$binding['workspace'],
        'version'=>(string)$binding['version'],'action'=>$action,'form_token'=>$binding['token'],
        'review_version'=>(string)$model['detail']['workspace']['version'],
        'intent'=>'save','password'=>'synthetic-config-password','confirmed'=>'1',
    ];
    if ($action === 'workspace') {
        $data += ['name'=>'Client A changed','enabled'=>'1','recovery_days'=>'0'];
    } elseif ($action === 'member') {
        $data += ['member'=>'4','role'=>'agent','active'=>'1'];
    } elseif ($action === 'site') {
        $data += ['site'=>'0','site_name'=>'New widget','origin'=>'https://new.example/','color'=>'#ABCDEF','site_enabled'=>'1'];
    } else {
        $data += ['site'=>'1'];
    }
    return array_replace($data,$overrides);
}

return [
    'assigned configuration resolves only the current owner and remains repairable when disabled' => static function(): void {
        $db = assignedConfigurationDb();
        $settings = new Settings($db);
        test_assert_same('Client A',$settings->assignedDetail(1)['workspace']['name']);
        test_assert_same('Foreign client',$settings->assignedDetail(2)['workspace']['name']);
        test_assert_same('In house',$settings->assignedDetail(3)['workspace']['name']);
        assignedConfigurationDenied(fn()=>$settings->assignedDetail(3,1),403);
        assignedConfigurationDenied(fn()=>$settings->assignedDetail(1,2),403);
        $db->exec('UPDATE support_workspaces SET enabled=0 WHERE id=1');
        test_assert_same(false,$settings->assignedDetail(1)['workspace']['enabled']);
        test_assert_same(true,$settings->configurationAvailable(1));
        $db->exec("INSERT INTO support_members VALUES(1,4,'agent',1)");
        assignedConfigurationDenied(fn()=>$settings->assignedDetail(4),403);
        test_assert_same(false,$settings->configurationAvailable(4));
        assignedConfigurationDenied(fn()=>$settings->assignedDetail(5),401);
        assignedConfigurationDenied(fn()=>$settings->assignedDetail(6),403);
        $db->exec("INSERT INTO support_members VALUES(2,1,'manager',1)");
        test_assert_same(1,$settings->assignedDetail(1)['workspace']['id'],'Foreign-owner membership cannot select another scope.');
        $db->exec("INSERT INTO support_workspaces VALUES(4,1,'Second private workspace',0,0);
            INSERT INTO support_members VALUES(4,1,'agent',1)");
        assignedConfigurationDenied(fn()=>$settings->assignedDetail(1),409);
        test_assert_same(false,$settings->configurationAvailable(1));
    },
    'configuration navigation hint fails closed independently of ordinary inbox reads' => static function(): void {
        $db = assignedConfigurationDb();
        $db->exec('DROP TABLE roles');
        test_assert_same(false,(new Settings($db))->configurationAvailable(1));
        test_assert_same(1,count((new Desk($db))->workspaces(Actor::agent(1))));
    },
    'assigned settings writes independently reject foreign scope targets and missing manager authority' => static function(): void {
        $db = assignedConfigurationDb();
        $settings = new Settings($db);
        $workspace = ['name'=>'Should not save','enabled'=>true,'recovery_days'=>0];
        assignedConfigurationDenied(fn()=>$settings->changeAssigned(1,'synthetic-config-password',
            'foreign-scope-operation','workspace',2,1,$workspace),403);
        assignedConfigurationDenied(fn()=>$settings->changeAssigned(1,'synthetic-config-password',
            'foreign-member-operation','member',1,1,['user'=>2,'role'=>'agent','active'=>true]),403);
        assignedConfigurationDenied(fn()=>$settings->changeAssigned(1,'synthetic-config-password',
            'foreign-widget-operation','site',1,1,['site'=>2,'name'=>'No','origin'=>'https://no.example','color'=>'#000000','enabled'=>false]),404);
        assignedConfigurationDenied(fn()=>$settings->changeAssigned(1,'synthetic-config-password',
            'create-is-not-supported','create-workspace',1,1,['name'=>'No']),404);
        test_assert_same(0,(int)$db->query('SELECT COUNT(*) FROM support_admin_operations')->fetchColumn());
        test_assert_same('Foreign client',$settings->assignedDetail(2)['workspace']['name']);
        $db->exec('UPDATE support_members SET active=0 WHERE user_id=1');
        assignedConfigurationDenied(fn()=>$settings->changeAssigned(1,'synthetic-config-password',
            'revoked-scope-operation','workspace',1,1,$workspace),404);
    },
    'configuration envelopes bind scope action version and independent operations while bounding metadata' => static function(): void {
        $session = [];
        $now = 1000;
        $forms = new ConfigurationForms($session,static function() use (&$now): int {return $now;});
        $first = $forms->bindings(1,1,1);
        $second = $forms->bindings(1,1,1);
        test_assert_true($first['workspace']['token'] !== $second['workspace']['token']);
        $record = $forms->bound(1,1,1,'workspace',$first['workspace']['token']);
        test_assert_true($record['operation'] !== $forms->operation($second['workspace']['token']));
        assignedConfigurationDenied(fn()=>$forms->bound(2,1,1,'workspace',$first['workspace']['token']),409);
        assignedConfigurationDenied(fn()=>$forms->bound(1,2,1,'workspace',$first['workspace']['token']),409);
        assignedConfigurationDenied(fn()=>$forms->bound(1,1,2,'workspace',$first['workspace']['token']),409);
        assignedConfigurationDenied(fn()=>$forms->bound(1,1,1,'site',$first['workspace']['token']),409);
        $hash = hash('sha256','bounded fake inputs');
        $forms->begin($first['workspace']['token'],$hash,0);
        $forms->uncertain($first['workspace']['token']);
        for ($i=0;$i<40;$i++) $forms->bindings(1,1,1);
        test_assert_true(count($session[ConfigurationForms::KEY]['forms'])<=24);
        test_assert_same($first['workspace']['token'],$forms->pending()['token']);
        assignedConfigurationDenied(fn()=>$forms->uncertain($second['site']['token']),409);
        $now += 1801;
        assignedConfigurationDenied(fn()=>$forms->bound(1,1,1,'workspace',$first['workspace']['token']),409);
        test_assert_same(null,$forms->pending());
        $forms->bindings(2,2,3);
        test_assert_same(2,$session[ConfigurationForms::KEY]['user']);
        test_assert_same(2,$session[ConfigurationForms::KEY]['workspace']);
    },
    'configuration save keeps editable inputs and passwords out of protocol metadata' => static function(): void {
        $db = assignedConfigurationDb();
        $session = [];
        $center = new ConfigurationCenter($db,$session);
        $model = $center->load(1);
        $post = assignedConfigurationPost($model,'workspace',['name'=>'Private display <tag>','enabled'=>'0']);
        $result = $center->submit(1,$post);
        test_assert_same(200,$result['status']);
        test_assert_same(false,$result['model']['detail']['workspace']['enabled']);
        test_assert_same('Private display <tag>',$result['model']['detail']['workspace']['name']);
        test_assert_same(2,$result['model']['detail']['workspace']['version']);
        test_assert_same(1,(int)$db->query('SELECT COUNT(*) FROM support_admin_events')->fetchColumn());
        $metadata = json_encode($session,JSON_THROW_ON_ERROR);
        test_assert_true(!str_contains($metadata,'Private display'));
        test_assert_true(!str_contains($metadata,'synthetic-config-password'));
        test_assert_true(!str_contains(json_encode($result,JSON_THROW_ON_ERROR),'synthetic-config-password'));
        test_assert_same(true,(new Settings($db))->configurationAvailable(1));
        test_assert_same(200,$center->submit(1,$post)['status']);
        test_assert_same(1,(int)$db->query('SELECT COUNT(*) FROM support_admin_events')->fetchColumn());
        $different = $center->submit(1,array_replace($post,['name'=>'Different input']));
        test_assert_same(409,$different['status']);
        test_assert_same('Private display <tag>',(new Settings($db))->assignedDetail(1)['workspace']['name']);
    },
    'stale native and enhanced forms require explicit saved state review before rebinding edits' => static function(): void {
        $db = assignedConfigurationDb();
        $session = [];
        $center = new ConfigurationCenter($db,$session);
        $tabA = $center->load(1);
        $tabB = $center->load(1);
        $center->submit(1,assignedConfigurationPost($tabA,'workspace',['name'=>'Saved by first tab']));
        $old = assignedConfigurationPost($tabB,'workspace',['name'=>'Keep second tab draft']);
        $stale = $center->submit(1,$old);
        test_assert_same(409,$stale['status']);
        test_assert_same('Saved by first tab',$stale['model']['detail']['workspace']['name']);
        test_assert_same('Keep second tab draft',$stale['model']['values']['name']);
        test_assert_same(true,$stale['model']['forms']['workspace']['blocked']);
        test_assert_same(409,$center->submit(1,array_replace($old,['version'=>'2']))['status']);
        $review = assignedConfigurationPost($stale['model'],'workspace',[
            'name'=>'Keep second tab draft','intent'=>'review','review_version'=>'2','reviewed'=>'0'
        ]);
        test_assert_same(422,$center->submit(1,$review)['status']);
        test_assert_same(409,$center->submit(1,array_replace($review,['reviewed'=>'1','review_version'=>'1']))['status']);
        $reviewed = $center->submit(1,array_replace($review,['reviewed'=>'1']));
        test_assert_same(200,$reviewed['status']);
        test_assert_same('Keep second tab draft',$reviewed['model']['values']['name']);
        test_assert_same(2,$reviewed['model']['forms']['workspace']['version']);
        test_assert_same(false,$reviewed['model']['forms']['workspace']['blocked']);
        test_assert_same(1,(int)$db->query('SELECT COUNT(*) FROM support_admin_events')->fetchColumn(),'Review must not write settings.');
        $saved = $center->submit(1,assignedConfigurationPost($reviewed['model'],'workspace',['name'=>'Keep second tab draft']));
        test_assert_same(200,$saved['status']);
        test_assert_same('Keep second tab draft',$saved['model']['detail']['workspace']['name']);
        test_assert_same(2,(int)$db->query('SELECT COUNT(*) FROM support_admin_events')->fetchColumn());
    },
    'uncertain committed settings retry keeps identity through wrong password and changed input attempts' => static function(): void {
        $db = assignedConfigurationDb(new AssignedConfigurationFailurePdo('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]));
        $session = [];
        $center = new ConfigurationCenter($db,$session);
        $model = $center->load(1);
        $post = assignedConfigurationPost($model,'workspace',['name'=>'Committed uncertain name']);
        $operation = $session[ConfigurationForms::KEY]['forms'][$post['form_token']]['operation'];
        $db->commitMode = 'committed';
        $uncertain = $center->submit(1,$post);
        test_assert_same(503,$uncertain['status']);
        test_assert_same('workspace',$uncertain['model']['pending']['action']);
        test_assert_same(1,(int)$db->query('SELECT COUNT(*) FROM support_admin_events')->fetchColumn());
        test_assert_same(422,$center->submit(1,array_replace($post,['password'=>'wrong']))['status']);
        test_assert_same($operation,$session[ConfigurationForms::KEY]['forms'][$post['form_token']]['operation']);
        test_assert_same(409,$center->submit(1,array_replace($post,['name'=>'Changed while uncertain']))['status']);
        $other = assignedConfigurationPost($uncertain['model'],'member');
        test_assert_same(409,$center->submit(1,$other)['status']);
        $saved = $center->submit(1,$post);
        test_assert_same(200,$saved['status']);
        test_assert_same(null,$saved['model']['pending']);
        test_assert_same(1,(int)$db->query('SELECT COUNT(*) FROM support_admin_events')->fetchColumn());
        test_assert_same(1,(int)$db->query('SELECT COUNT(*) FROM support_admin_operations')->fetchColumn());
    },
    'configuration audit failure rolls back settings and explicit retry commits the same operation' => static function(): void {
        $db = assignedConfigurationDb(new AssignedConfigurationFailurePdo('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]));
        $session = [];
        $center = new ConfigurationCenter($db,$session);
        $post = assignedConfigurationPost($center->load(1),'workspace',['name'=>'Atomic configuration']);
        $db->failAudit = true;
        $first = $center->submit(1,$post);
        test_assert_same(503,$first['status']);
        test_assert_same('Client A',(new Settings($db))->assignedDetail(1)['workspace']['name']);
        test_assert_same(0,(int)$db->query('SELECT COUNT(*) FROM support_admin_events')->fetchColumn());
        test_assert_same(200,$center->submit(1,$post)['status']);
        test_assert_same('Atomic configuration',(new Settings($db))->assignedDetail(1)['workspace']['name']);
        test_assert_same(1,(int)$db->query('SELECT COUNT(*) FROM support_admin_events')->fetchColumn());
    },
    'assigned team workflow revokes devices and reports loss of manager access without leaking a new scope' => static function(): void {
        $db = assignedConfigurationDb();
        $session = [];
        $center = new ConfigurationCenter($db,$session);
        $added = $center->submit(1,assignedConfigurationPost($center->load(1),'member'));
        test_assert_same(200,$added['status']);
        $token = (new DeviceSessions($db))->issue(4,1);
        test_assert_true($token !== '');
        $promoted = $center->submit(1,assignedConfigurationPost($added['model'],'member',['role'=>'manager']));
        test_assert_same(200,$promoted['status']);
        test_assert_same(1,(int)$db->query('SELECT revoked FROM support_devices WHERE user_id=4')->fetchColumn());
        $removed = $center->submit(1,assignedConfigurationPost($promoted['model'],'member',['member'=>'1','active'=>'0','role'=>'manager']));
        test_assert_same(200,$removed['status']);
        test_assert_same(false,$removed['model']['available']);
        test_assert_true(str_contains($removed['model']['notice'],'Change saved.'));
        test_assert_same([], $removed['model']['forms']);
        assignedConfigurationDenied(fn()=>$center->load(1),404);
        test_assert_same(true,(new Settings($db))->configurationAvailable(4));
    },
    'last manager and workspace activation effects require explicit choices and fresh password' => static function(): void {
        $db = assignedConfigurationDb();
        $session = [];
        $center = new ConfigurationCenter($db,$session);
        $model = $center->load(1);
        test_assert_same(422,$center->submit(1,assignedConfigurationPost($model,'workspace',['confirmed'=>'0']))['status']);
        test_assert_same(422,$center->submit(1,assignedConfigurationPost($model,'workspace',['password'=>'wrong']))['status']);
        $removed = $center->submit(1,assignedConfigurationPost($model,'member',['member'=>'1','role'=>'manager','active'=>'0']));
        test_assert_same(409,$removed['status']);
        test_assert_same(1,(int)$db->query('SELECT active FROM support_members WHERE workspace_id=1 AND user_id=1')->fetchColumn());
        test_assert_same(0,(int)$db->query('SELECT COUNT(*) FROM support_admin_events')->fetchColumn());
    },
    'widget configuration and visitor revocation remain tenant scoped with canonical origins and public embed identity' => static function(): void {
        $db = assignedConfigurationDb();
        $session = [];
        $center = new ConfigurationCenter($db,$session);
        $created = $center->submit(1,assignedConfigurationPost($center->load(1),'site'));
        test_assert_same(200,$created['status']);
        $id = $created['model']['selection']['site'];
        $row = $db->query('SELECT * FROM support_sites WHERE id='.(int)$id)->fetch(PDO::FETCH_ASSOC);
        test_assert_same(1,(int)$row['workspace_id']);
        test_assert_same('https://new.example',$row['origin']);
        test_assert_true((bool)preg_match('/\A[a-f0-9]{48}\z/D',$row['public_key']));
        test_assert_same('#abcdef',$db->query('SELECT color FROM support_site_settings WHERE site_id='.(int)$id)->fetchColumn());
        $created = $center->submit(1,assignedConfigurationPost($created['model'],'workspace',['recovery_days'=>'7']));
        test_assert_same(200,$created['status']);
        $desk = new Desk($db);
        $a = $desk->start('config-client-a-0001','configuration-start-a',str_repeat('a',64),'Own visitor','Own message',hash('sha256','own-proof'));
        $b = $desk->start('config-client-b-0001','configuration-start-b',str_repeat('b',64),'Foreign visitor','Foreign message');
        $changed = $center->submit(1,assignedConfigurationPost($created['model'],'site',[
            'site'=>'1','site_name'=>'Changed origin','origin'=>'https://changed.example/','color'=>'#112233'
        ]));
        test_assert_same(200,$changed['status']);
        test_assert_same(0,(int)$db->query('SELECT requester_expires FROM support_conversations WHERE id='.(int)$a['id'])->fetchColumn());
        test_assert_same(1,(int)$db->query('SELECT revoked FROM support_requester_keys WHERE conversation_id='.(int)$a['id'])->fetchColumn());
        test_assert_true((int)$db->query('SELECT requester_expires FROM support_conversations WHERE id='.(int)$b['id'])->fetchColumn()>time());
        $foreign = $center->submit(1,assignedConfigurationPost($changed['model'],'revoke-visitors',['site'=>'2']));
        test_assert_same(404,$foreign['status']);
        test_assert_same('https://b.example',$db->query('SELECT origin FROM support_sites WHERE id=2')->fetchColumn());
        test_assert_same(200,$center->submit(1,assignedConfigurationPost($changed['model'],'revoke-visitors',['site'=>'1']))['status']);
    },
    'transport retry resumption stores only identity and requires explicit review to abandon uncertainty' => static function(): void {
        $db = assignedConfigurationDb();
        $session = [];
        $center = new ConfigurationCenter($db,$session);
        $before = $center->load(1);
        $post = assignedConfigurationPost($before,'site');
        $saved = $center->submit(1,$post);
        test_assert_same(200,$saved['status']);
        $resume = array_replace($post,['intent'=>'resume','target'=>'0']);
        unset($resume['password']);
        $resumed = $center->submit(1,$resume);
        test_assert_same(200,$resumed['status']);
        test_assert_same('site',$resumed['model']['pending']['action']);
        test_assert_same(409,$center->submit(1,assignedConfigurationPost($resumed['model'],'workspace'))['status']);
        $review = array_replace($post,[
            'intent'=>'review','reviewed'=>'1',
            'review_version'=>(string)$resumed['model']['detail']['workspace']['version']
        ]);
        $accepted = $center->submit(1,$review);
        test_assert_same(200,$accepted['status']);
        test_assert_same(null,$accepted['model']['pending']);
        test_assert_true($accepted['model']['forms']['site']['token']!==$post['form_token']);
        test_assert_same(1,(int)$db->query('SELECT COUNT(*) FROM support_admin_events')->fetchColumn());
        test_assert_true(!str_contains(json_encode($session,JSON_THROW_ON_ERROR),'new.example'));
    },
    'unreceived save inputs cannot be silently rebound by retry resumption' => static function(): void {
        $db = assignedConfigurationDb();
        $session = [];
        $center = new ConfigurationCenter($db,$session);
        $model = $center->load(1);
        $post = assignedConfigurationPost($model,'workspace',['name'=>'Unsent original draft']);
        $resume = $center->submit(1,array_replace($post,['intent'=>'resume','target'=>'0']));
        test_assert_same(200,$resume['status']);
        test_assert_same(true,$resume['model']['forms']['workspace']['blocked']);
        test_assert_same(409,$center->submit(1,$post)['status']);
        test_assert_same(0,(int)$db->query('SELECT COUNT(*) FROM support_admin_operations')->fetchColumn());
        $review = array_replace($post,['intent'=>'review','reviewed'=>'1']);
        $reviewed = $center->submit(1,$review);
        test_assert_same(200,$reviewed['status']);
        $new = assignedConfigurationPost($reviewed['model'],'workspace',['name'=>'Reviewed original draft']);
        test_assert_same(200,$center->submit(1,$new)['status']);
        test_assert_same(409,$center->submit(1,$post)['status'],'A late old request must not execute after review.');
        test_assert_same(1,(int)$db->query('SELECT COUNT(*) FROM support_admin_operations')->fetchColumn());
    },
    'account switching and assignment changes reject old envelopes with no private response' => static function(): void {
        $db = assignedConfigurationDb();
        $session = [];
        $center = new ConfigurationCenter($db,$session);
        $post = assignedConfigurationPost($center->load(1),'workspace',['name'=>'Old account draft']);
        $switched = $center->submit(2,$post);
        test_assert_same(401,$switched['status']);
        test_assert_same(false,$switched['model']['available']);
        test_assert_same(null,$switched['model']['detail']);
        test_assert_same([], $switched['model']['values']);
        $db->exec('UPDATE support_workspaces SET customer_id=2 WHERE id=1');
        $lost = $center->submit(1,$post);
        test_assert_same(404,$lost['status']);
        test_assert_same(false,$lost['model']['available']);
        test_assert_same(0,(int)$db->query('SELECT COUNT(*) FROM support_admin_events')->fetchColumn());
    },
    'native rendering escapes configuration values and never emits password or workspace creation controls' => static function(): void {
        $db = assignedConfigurationDb();
        $db->prepare('UPDATE support_workspaces SET name=? WHERE id=1')->execute(['Client <img src=x onerror=alert(1)>']);
        $session = [];
        $model = (new ConfigurationCenter($db,$session))->load(1);
        $csrf = 'synthetic-csrf';
        $nonce = 'synthetic-nonce';
        $origin = 'https://panel.example';
        ob_start();
        require dirname(__DIR__,2).'/public/support/configuration/view.php';
        $html = ob_get_clean();
        test_assert_true(is_string($html));
        test_assert_true(str_contains($html,'Client &lt;img'));
        test_assert_true(!str_contains($html,'Client <img'));
        test_assert_true(!str_contains($html,'synthetic-config-password'));
        test_assert_true(!str_contains($html,'Create workspace'));
        test_assert_true(!str_contains($html,'name="workspace" type="select"'));
        test_assert_same(4,substr_count($html,'data-configuration-form='));
        test_assert_true(str_contains($html,'https://panel.example/support/embed.js'));
    },
];
