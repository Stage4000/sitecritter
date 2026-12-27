<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit(1); }
require dirname(__DIR__).'/bootstrap.php';
require_once dirname(__DIR__).'/Support/PaidAccessFixture.php';
with_paid_access_fixture(static function(callable $send, PDO $db, object $fixture): void {
    echo json_encode(['ready'=>true,'home'=>$fixture->homePageId,'contact'=>$fixture->contactPageId])."\n";
    while (($line=fgets(STDIN))!==false) {
        $input=json_decode($line,true,32,JSON_THROW_ON_ERROR);
        if (($input['actor']??'')==='revoke') { $db->exec('DELETE FROM user_roles WHERE user_id=1'); }
        if (($input['duplicateFixturePageTitles']??false)===true) {
            $db->prepare('UPDATE website_pages SET title = ? WHERE id IN (?,?)')
                ->execute(['Shared lesson title', $fixture->homePageId, $fixture->contactPageId]);
        }
        if (($input['removeFixtureContactPage']??false)===true) {
            $db->prepare('DELETE FROM website_pages WHERE id = ?')->execute([$fixture->contactPageId]);
        }
        if (($input['removeFixtureHomePage']??false)===true) {
            $db->prepare('DELETE FROM website_pages WHERE id = ?')->execute([$fixture->homePageId]);
        }
        if (($input['restoreFixtureHomePage']??false)===true) {
            $db->prepare('INSERT INTO website_pages (id,website_id,title,slug) VALUES (?,(SELECT id FROM websites WHERE service_id=10),?,?)')
                ->execute([$fixture->homePageId,'Home','/']);
        }
        if (($input['failAudit']??false)===true) { $db->exec("CREATE TRIGGER reject_offer_audit BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(ABORT,'synthetic offer audit failure'); END"); }
        try { $response=$send($input['method']??'GET',$input['path'],$input['form']??[],$input['customer']??1,$input['role']??'customer'); }
        finally { if (($input['failAudit']??false)===true) { $db->exec('DROP TRIGGER reject_offer_audit'); } }
        $response['state']=[
            'offers'=>$db->query('SELECT * FROM paid_access_offers ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),
            'revisions'=>$db->query('SELECT * FROM paid_access_offer_revisions ORDER BY offer_id,revision')->fetchAll(PDO::FETCH_ASSOC),
            'audits'=>(int)$db->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn(),
            'publication'=>$db->query('SELECT publish_status FROM websites ORDER BY id')->fetchAll(PDO::FETCH_COLUMN),
        ];
        echo json_encode($response,JSON_THROW_ON_ERROR)."\n";
    }
});
