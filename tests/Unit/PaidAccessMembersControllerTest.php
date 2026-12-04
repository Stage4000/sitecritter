<?php

declare(strict_types=1);
require_once dirname(__DIR__) . '/Fixtures/PaidMemberWorkspace.php';

function with_paid_member_controller(callable $test): void
{
    $directory = sys_get_temp_dir() . '/sc-paid-owner-' . bin2hex(random_bytes(8));
    mkdir($directory, 0700);
    file_put_contents($directory . '/.paid-member-workspace', 'disposable');
    $session = $_SESSION ?? [];
    $_SESSION = ['_paid_fixture_owner' => 1, '_csrf_token' => 'paid-owner-test'];
    try { paid_member_browser_seed($directory); $test(paid_member_browser_app($directory), $directory); }
    finally { foreach (glob($directory . '/*') ?: [] as $file) { unlink($file); } unlink($directory . '/.paid-member-workspace'); rmdir($directory); $_SESSION = $session; }
}
function paid_member_hidden(string $html, string $name): string
{
    preg_match('/name="' . preg_quote($name, '/') . '" value="([^"]*)"/', $html, $match);
    return html_entity_decode($match[1] ?? '', ENT_QUOTES, 'UTF-8');
}

return [
    'Paid member owner pages read current scope, reject query-only mutation fields, and retain private headers' => static function (): void {
        with_paid_member_controller(static function (PaidMemberBrowserApplication $app): void {
            $path='/services/10/paid-access/members';$db=$app->db()->pdo();
            $index=paid_member_browser_dispatch($app,'GET',$path);
            test_assert_same(200,$index['status']);test_assert_true(str_contains($index['body'],'Add your first member'));
            test_assert_same(0,(int)$db->query('SELECT COUNT(*) FROM paid_access_member_operations')->fetchColumn());
            $body=['action'=>'create','name'=>'Maya','site_token'=>paid_member_hidden($index['body'],'site_token'),'operation'=>str_repeat('1',32)];
            $denied=paid_member_browser_dispatch($app,'POST',$path,$body,['_csrf'=>'paid-owner-test']);
            test_assert_same(403,$denied['status']);test_assert_true(str_contains($denied['headers']['Cache-Control'],'no-store'));
            test_assert_same(0,(int)$db->query('SELECT COUNT(*) FROM paid_access_members')->fetchColumn());
            $created=paid_member_browser_dispatch($app,'POST',$path,$body+['_csrf'=>'paid-owner-test']);
            test_assert_same(303,$created['status']);test_assert_same($path.'/1',$created['headers']['Location']);
            $db->exec("UPDATE user_roles SET role_id=2 WHERE user_id=1");
            test_assert_same(403,paid_member_browser_dispatch($app,'GET',$path.'/1')['status']);
            $db->exec('UPDATE user_roles SET role_id=1 WHERE user_id=1');
            test_assert_same(404,paid_member_browser_dispatch($app,'GET','/services/11/paid-access/members')['status']);
        });
    },
    'Paid member unknown create preserves bound operation and exact retry does not duplicate a legal duplicate name' => static function (): void {
        with_paid_member_controller(static function (PaidMemberBrowserApplication $app): void {
            $db=$app->db()->pdo();$path='/services/10/paid-access/members';$index=paid_member_browser_dispatch($app,'GET',$path);
            $body=['_csrf'=>'paid-owner-test','action'=>'create','name'=>'Repeated name','site_token'=>paid_member_hidden($index['body'],'site_token'),'operation'=>str_repeat('2',32)];
            $db->exec("CREATE TRIGGER fail_member_audit BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(FAIL,'SECRET raw audit error');END");
            $unknown=paid_member_browser_dispatch($app,'POST',$path,$body);
            test_assert_same(503,$unknown['status']);test_assert_true(str_contains($unknown['body'],'Retry the same request'));test_assert_same($body['operation'],paid_member_hidden($unknown['body'],'operation'));
            test_assert_true(!str_contains($unknown['body'],'SECRET raw audit error'));test_assert_same(0,(int)$db->query('SELECT COUNT(*) FROM paid_access_members')->fetchColumn());
            $db->exec('DROP TRIGGER fail_member_audit');
            test_assert_same(303,paid_member_browser_dispatch($app,'POST',$path,$body)['status']);
            test_assert_same(303,paid_member_browser_dispatch($app,'POST',$path,$body)['status']);
            test_assert_same(1,(int)$db->query('SELECT COUNT(*) FROM paid_access_members')->fetchColumn());
            $body['operation']=str_repeat('3',32);test_assert_same(303,paid_member_browser_dispatch($app,'POST',$path,$body)['status']);
            test_assert_same(2,(int)$db->query('SELECT COUNT(*) FROM paid_access_members')->fetchColumn());
        });
    },
    'Paid member reviews distinguish typed colliding IDs and published revision, while stale source pauses an atomic grant' => static function (): void {
        with_paid_member_controller(static function (PaidMemberBrowserApplication $app): void {
            $path='/services/10/paid-access/members';$db=$app->db()->pdo();$context=$app->paidAccessMembers()->directory(1,10,1);
            $app->paidAccessMembers()->createMember(1,10,1,'Maya',$context['siteToken'],str_repeat('4',32));
            $choices=paid_member_browser_dispatch($app,'GET',$path.'/1/access');
            test_assert_same(200,$choices['status']);test_assert_true(str_contains($choices['body'],'Published drawing lesson'));test_assert_true(!str_contains($choices['body'],'UNPUBLISHED PRIVATE DRAFT'));
            foreach(['page:100:1','pdf:100']as$key){test_assert_true(str_contains($choices['body'],'value="'.$key.'"'));}
            $changes=[['kind'=>'page','id'=>100,'generation'=>1,'action'=>'grant','days'=>7,'revision'=>null],['kind'=>'pdf','id'=>100,'generation'=>0,'action'=>'grant','days'=>0,'revision'=>null]];
            $review=paid_member_browser_dispatch($app,'POST',$path.'/1/access',['_csrf'=>'paid-owner-test','action'=>'review','changes'=>$changes]);
            test_assert_same(200,$review['status']);test_assert_true(str_contains($review['body'],'7 days from confirmation'));test_assert_same(0,(int)$db->query('SELECT COUNT(*) FROM paid_access_page_grants')->fetchColumn());
            $db->exec('UPDATE paid_access_private_pages SET generation=2;INSERT INTO paid_access_private_publications VALUES(20,100,2,1,1700000001)');
            $stale=paid_member_browser_dispatch($app,'POST',$path.'/1/access',['_csrf'=>'paid-owner-test','action'=>'confirm','changes'=>$changes,'fingerprint'=>paid_member_hidden($review['body'],'fingerprint'),'operation'=>str_repeat('5',32),'confirmed'=>'1']);
            test_assert_same(409,$stale['status']);test_assert_true(str_contains($stale['body'],'Review retained choices'));test_assert_true(!str_contains($stale['body'],'Confirm access changes'));
            test_assert_same(0,(int)$db->query('SELECT COUNT(*) FROM paid_access_page_grants')->fetchColumn());test_assert_same(0,(int)$db->query('SELECT COUNT(*) FROM paid_access_asset_grants')->fetchColumn());
        });
    },
    'Paid member selection limit retains all previous 50 choices and explicitly rejects added choices' => static function (): void {
        with_paid_member_controller(static function (PaidMemberBrowserApplication $app): void {
            $context=$app->paidAccessMembers()->directory(1,10,1);$app->paidAccessMembers()->createMember(1,10,1,'Maya',$context['siteToken'],str_repeat('8',32));
            $db=$app->db()->pdo();$changes=[];
            for($id=200;$id<=250;$id++){$db->prepare('INSERT INTO paid_access_private_assets VALUES(?,20,?,?)')->execute([$id,'Bounded PDF '.$id,'%PDF-1.4 synthetic']);if($id<250){$changes[]=['kind'=>'pdf','id'=>$id,'generation'=>0,'action'=>'grant','days'=>0,'revision'=>null];}}
            $extra=['kind'=>'pdf','id'=>250,'generation'=>0,'action'=>'grant','days'=>0,'revision'=>''];
            $response=paid_member_browser_dispatch($app,'POST','/services/10/paid-access/members/1/access',['_csrf'=>'paid-owner-test','action'=>'browse','changes'=>$changes,'rows'=>['pdf:250'=>$extra],'picked'=>['pdf:250']]);
            test_assert_same(422,$response['status']);test_assert_true(str_contains($response['body'],'Your previous choices remain'));test_assert_true(str_contains($response['body'],'50 selected changes'));
            test_assert_same(0,(int)$db->query('SELECT COUNT(*) FROM paid_access_asset_grants')->fetchColumn());
        });
    },
    'Paid member sign-in code first response alone reveals raw code and exact replay does not rotate it' => static function (): void {
        with_paid_member_controller(static function (PaidMemberBrowserApplication $app): void {
            $path='/services/10/paid-access/members/1/code';$db=$app->db()->pdo();$context=$app->paidAccessMembers()->directory(1,10,1);
            $app->paidAccessMembers()->createMember(1,10,1,'Maya',$context['siteToken'],str_repeat('6',32));
            $review=paid_member_browser_dispatch($app,'GET',$path);$body=['_csrf'=>'paid-owner-test','action'=>'issue_code','fingerprint'=>paid_member_hidden($review['body'],'fingerprint'),'operation'=>str_repeat('7',32)];
            $issue=paid_member_browser_dispatch($app,'POST',$path,$body);test_assert_same(200,$issue['status']);test_assert_same(1,preg_match('/id="pm-issued-code"[^>]*>([a-f0-9]{64})</',$issue['body'],$match));$code=$match[1];
            test_assert_same(hash('sha256',$code),$db->query('SELECT code_hash FROM paid_access_members WHERE id=1')->fetchColumn());
            $replay=paid_member_browser_dispatch($app,'POST',$path,$body);test_assert_same(200,$replay['status']);test_assert_true(str_contains($replay['body'],'cannot be shown again'));test_assert_true(!str_contains($replay['body'],$code));
            test_assert_same(hash('sha256',$code),$db->query('SELECT code_hash FROM paid_access_members WHERE id=1')->fetchColumn());test_assert_true(!str_contains((string)json_encode($_SESSION),$code));
            $replace=paid_member_browser_dispatch($app,'GET',$path);test_assert_true(str_contains($replace['body'],'previous unused code will stop working'));
        });
    },
];
