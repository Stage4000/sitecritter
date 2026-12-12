<?php

declare(strict_types=1);

use App\Services\ForumPublicationConflict;
use Tests\Support\ForumPublicationFixture;
use Tests\Support\ForumPublicationPdo;

require_once dirname(__DIR__) . '/Support/ForumPublicationFixture.php';

return [
    'Forum publication reads are private and do not create selection metadata or audit records' => static function (): void {
        $f = new ForumPublicationFixture(); $s = $f->service();
        test_assert_same(null, $s->workspace(1,10,1)['publication']);
        test_assert_same(null, $s->publicReading(str_repeat('a',32)));
        test_assert_throws(fn () => $s->reviewRead(1,10,1,[100],0), DomainException::class);
        test_assert_same([], $f->rows('forum_publications')); test_assert_same([], $f->rows('audit_logs'));
    },
    'Forum review prepares a private opaque key and projects only selected opening messages' => static function (): void {
        $f = new ForumPublicationFixture(); $review = $f->review(); $rows = $f->rows('forum_publications');
        test_assert_count(1,$rows); test_assert_same('private',$rows[0]['state']); test_assert_same(0,(int)$rows[0]['revision']);
        test_assert_true(preg_match('/^[a-f0-9]{32}$/D',$rows[0]['public_key'])===1);
        test_assert_same(null,$rows[0]['snapshot_json']); test_assert_same(null,$f->service()->publicReading($rows[0]['public_key']));
        $snapshot = $review['snapshot'];
        test_assert_same(['schema','site','categories','threads'],array_keys($snapshot));
        test_assert_same(['name','accent'],array_keys($snapshot['site']));
        test_assert_same(['id','name','description'],array_keys($snapshot['categories'][0]));
        test_assert_same(['id','categoryId','title','body'],array_keys($snapshot['threads'][0]));
        test_assert_same([100],array_column($snapshot['threads'],'id'));
        test_assert_true(!str_contains(json_encode($snapshot,JSON_THROW_ON_ERROR),'PRIVATE'));
        $before=[$f->rows('forum_publications'),$f->rows('audit_logs')];
        test_assert_same($review,$f->service()->reviewRead(1,10,1,[100],0));
        test_assert_same($before,[$f->rows('forum_publications'),$f->rows('audit_logs')]);
    },
    'Forum publication rejects invalid foreign archived and oversized selections without writes' => static function (): void {
        $f=new ForumPublicationFixture();$s=$f->service();
        foreach ([[],[100,100],['100',100],['0100'],['+100'],['1e2'],[true],[['100']],[0],[-1],range(1,51)] as $ids) {
            test_assert_throws(fn ()=>$s->review(1,10,1,$ids,0),InvalidArgumentException::class);
        }
        test_assert_throws(fn ()=>$s->review(1,10,1,[102],0),InvalidArgumentException::class);
        foreach ([[103],[104],[999]] as $ids) {
            test_assert_throws(fn ()=>$s->review(1,10,1,$ids,0),DomainException::class);
        }
        test_assert_same([],$f->rows('forum_publications'));test_assert_same([],$f->rows('audit_logs'));
        $normalized=$s->review(1,10,1,['100'],0);test_assert_same([100],$normalized['ids']);
        test_assert_same([100],array_column($normalized['snapshot']['threads'],'id'));
        test_assert_same('private',$f->rows('forum_publications')[0]['state']);
    },
    'Forum selection survives title filtering and pagination without exporting unselected private openings' => static function (): void {
        $f=new ForumPublicationFixture();$insert=$f->pdo->prepare('INSERT INTO forum_threads(id,category_id,create_key,title,body_text,is_locked,revision) VALUES(?,30,?,?,?,0,1)');
        for ($id=200;$id<229;++$id) {$insert->execute([$id,str_pad(dechex($id),32,'0',STR_PAD_LEFT),'Batch % '.$id,'Unapproved opening']);}
        $s=$f->service();$first=$s->workspace(1,10,1,'%',null,[100]);
        test_assert_count(25,$first['candidates']);test_assert_same(204,$first['nextBefore']);
        test_assert_same([100],array_column($first['selection'],'id'));
        test_assert_true(!array_key_exists('body',$first['candidates'][0]));
        $older=$s->workspace(1,10,1,'%',204,[100]);test_assert_same([203,202,201,200],array_column($older['candidates'],'id'));
        test_assert_same(null,$older['nextBefore']);test_assert_same([100],array_column($older['selection'],'id'));
        test_assert_same([],$s->workspace(1,10,1,'not present',null,[100])['candidates']);
        $r=$s->review(1,10,1,[100],0);test_assert_same([100],array_column($r['snapshot']['threads'],'id'));
        test_assert_throws(fn()=>$s->workspace(1,10,1,str_repeat('x',121)),InvalidArgumentException::class);
        test_assert_throws(fn()=>$s->workspace(1,10,1,'',0),InvalidArgumentException::class);
    },
    'Forum typography is approved, backward compatible, and never projects private theme data' => static function (): void {
        $f = new ForumPublicationFixture(); $s = $f->service();
        $legacy = $f->publish();
        test_assert_same(1, $s->publicReading($legacy['key'])['snapshot']['schema']);
        $theme = $f->pdo->prepare('UPDATE websites SET theme_json=? WHERE id=20');
        $theme->execute(['{"accent":"#abc","font_pair":"editorial","business_email":"PRIVATE-DESIGN","footer_text":"PRIVATE-DESIGN"}']);
        $r = $f->review([100], 1);
        test_assert_same(['name','accent','fontPair'], array_keys($r['snapshot']['site']));
        test_assert_same(2, $r['snapshot']['schema']);
        test_assert_same('editorial', $r['snapshot']['site']['fontPair']);
        test_assert_true(!str_contains(json_encode($r['snapshot'], JSON_THROW_ON_ERROR), 'PRIVATE-DESIGN'));
        test_assert_same(1, $s->publicReading($legacy['key'])['snapshot']['schema']);
        $theme->execute(['{"accent":"#abc","font_pair":"humanist"}']);
        test_assert_throws(fn () => $s->publish(1,10,1,[100],1,$r['fingerprint'],true), ForumPublicationConflict::class);
        $r = $f->review([100], 1);
        $published = $s->publish(1,10,1,[100],1,$r['fingerprint'],true);
        test_assert_same('humanist', $s->publicReading($published['key'])['snapshot']['site']['fontPair']);
        $theme->execute(['{"font_pair":"</style><script>"}']);
        $default = $f->review([100], 2);
        test_assert_same(1, $default['snapshot']['schema']);
        test_assert_same('humanist', $s->publicReading($published['key'])['snapshot']['site']['fontPair']);
        $forged = $r['snapshot']; $forged['site']['fontPair'] = 'arbitrary-css';
        $raw = json_encode($forged, JSON_THROW_ON_ERROR);
        test_assert_same(null, \App\Services\ForumPublicationSnapshot::decode($raw, hash('sha256', $raw)));
    },
    'Forum publish binds confirmation reviewed source revision and actor before emitting a receipt' => static function (): void {
        $f=new ForumPublicationFixture();$s=$f->service();$r=$f->review();$before=$f->rows('forum_publications');
        test_assert_throws(fn ()=>$s->publish(1,10,1,[100],0,$r['fingerprint'],false),InvalidArgumentException::class);
        test_assert_throws(fn ()=>$s->publish(1,10,1,[100],0,str_repeat('f',64),true),ForumPublicationConflict::class);
        test_assert_throws(fn ()=>$s->publish(1,10,1,[101],0,$r['fingerprint'],true),ForumPublicationConflict::class);
        test_assert_same($before,$f->rows('forum_publications'));
        $f->pdo->exec("UPDATE forum_threads SET body_text='Changed private draft',revision=revision+1 WHERE id=100");
        test_assert_throws(fn ()=>$s->publish(1,10,1,[100],0,$r['fingerprint'],true),ForumPublicationConflict::class);
        test_assert_same($before,$f->rows('forum_publications'));
        $r=$f->review();$published=$s->publish(1,10,1,[100],0,$r['fingerprint'],true);
        test_assert_same('published',$published['state']);test_assert_same(1,$published['revision']);
        test_assert_same($r['snapshot'],$s->publicReading($published['key'])['snapshot']);
        $logs=$f->rows('audit_logs');
        test_assert_same($published,$s->publish(1,10,1,[100],0,$r['fingerprint'],true));
        test_assert_same($logs,$f->rows('audit_logs'));
        test_assert_throws(fn ()=>$s->publish(1,10,1,[101],0,$r['fingerprint'],true),ForumPublicationConflict::class);
    },
    'Forum approved content remains immutable while later source and theme edits stay private' => static function (): void {
        $f=new ForumPublicationFixture();$published=$f->publish();$s=$f->service();$approved=$s->publicReading($published['key']);
        $f->pdo->exec("UPDATE forum_threads SET title='Private title edit',body_text='Private opening edit',revision=2 WHERE id=100;
            UPDATE forum_categories SET name='Private category edit',description='Private description edit',revision=2 WHERE id=30;
            UPDATE websites SET name='Private site edit',theme_json='{\"accent\":\"#abcdef\"}' WHERE id=20");
        test_assert_same($approved,$s->publicReading($published['key']));
        $r=$f->review([100],1);$p=$s->publish(1,10,1,[100],1,$r['fingerprint'],true);
        test_assert_same(2,$p['revision']);test_assert_same($r['snapshot'],$s->publicReading($p['key'])['snapshot']);
        test_assert_true($approved['snapshot']!==$r['snapshot']);
    },
    'Forum current owner role activation site binding and enrollment fence publication writes' => static function (): void {
        foreach ([
            'UPDATE users SET is_active=0 WHERE id=1',
            'UPDATE users SET customer_id=2 WHERE id=1',
            'DELETE FROM user_roles WHERE user_id=1',
            'INSERT INTO user_roles VALUES(1,2)',
            'UPDATE services SET customer_id=2 WHERE id=10',
            'UPDATE websites SET builder_enrolled=0 WHERE id=20',
            'UPDATE plans SET builder_enabled=0 WHERE id=1',
        ] as $sql) {
            $f=new ForumPublicationFixture();$r=$f->review();$before=$f->rows('forum_publications');$f->pdo->exec($sql);
            test_assert_throws(fn ()=>$f->service()->publish(1,10,1,[100],0,$r['fingerprint'],true),DomainException::class);
            test_assert_same($before,$f->rows('forum_publications'));
        }
        $f=new ForumPublicationFixture();
        foreach ([[2,10,2],[1,10,3],[1,10,4],[1,10,5],[1,12,1]] as [$customer,$service,$actor]) {
            test_assert_throws(fn ()=>$f->service()->workspace($customer,$service,$actor),DomainException::class);
        }
    },
    'Forum held websites retain private review and can withdraw without reactivating public delivery' => static function (): void {
        foreach (["UPDATE services SET status='suspended' WHERE id=10",'UPDATE services SET parent_hold_service_id=11 WHERE id=10'] as $sql) {
            $f=new ForumPublicationFixture();$p=$f->publish();$s=$f->service();$f->pdo->exec($sql);
            test_assert_same(null,$s->publicReading($p['key']));
            $w=$s->workspace(1,10,1);test_assert_same(false,$w['canPublish']);test_assert_true(is_string($w['publicationPausedReason']));
            $r=$s->reviewRead(1,10,1,[100],1);test_assert_same([100],array_column($r['snapshot']['threads'],'id'));
            test_assert_throws(fn ()=>$s->publish(1,10,1,[100],1,$r['fingerprint'],true),DomainException::class);
            $withdrawn=$s->withdraw(1,10,1,1,true);test_assert_same('withdrawn',$withdrawn['state']);
            test_assert_same(null,$s->publicReading($p['key']));
        }
        $f=new ForumPublicationFixture();$p=$f->publish();$f->pdo->exec('UPDATE websites SET builder_enrolled=0 WHERE id=20');
        test_assert_same('withdrawn',$f->service()->withdraw(1,10,1,1,true)['state']);
    },
    'Forum withdrawal is confirmed revision checked immediate and idempotent only for its bound operation' => static function (): void {
        $f=new ForumPublicationFixture();$p=$f->publish();$s=$f->service();
        test_assert_throws(fn ()=>$s->withdraw(1,10,1,1,false),InvalidArgumentException::class);
        test_assert_throws(fn ()=>$s->withdraw(1,10,1,0,true),ForumPublicationConflict::class);
        $w=$s->withdraw(1,10,1,1,true);test_assert_same('withdrawn',$w['state']);test_assert_same(2,$w['revision']);
        test_assert_same(null,$s->publicReading($p['key']));$rows=$f->rows('forum_publications');test_assert_same(null,$rows[0]['snapshot_json']);test_assert_same(null,$rows[0]['snapshot_sha256']);
        $logs=$f->rows('audit_logs');test_assert_same($w,$s->withdraw(1,10,1,1,true));test_assert_same($logs,$f->rows('audit_logs'));
        test_assert_throws(fn ()=>$s->withdraw(2,10,2,1,true),DomainException::class);
    },
    'Forum public reads fail closed for checksum JSON shape binding and eligibility drift' => static function (): void {
        foreach ([
            "UPDATE forum_publications SET snapshot_sha256='bad'",
            "UPDATE forum_publications SET snapshot_json='{'",
            'UPDATE services SET customer_id=2 WHERE id=10',
            'UPDATE websites SET service_id=11 WHERE id=20',
            'UPDATE websites SET builder_enrolled=0 WHERE id=20',
            'UPDATE plans SET builder_enabled=0 WHERE id=1',
        ] as $sql) {
            $f=new ForumPublicationFixture();$p=$f->publish();
            if (str_contains($sql,'SET service_id=11')) { $f->pdo->exec('DELETE FROM websites WHERE id=21'); }
            $f->pdo->exec($sql);test_assert_same(null,$f->service()->publicReading($p['key']));
        }
        foreach (['extra','unknown-category','duplicate-thread','bad-accent'] as $fault) {
            $f=new ForumPublicationFixture();$p=$f->publish();$row=$f->rows('forum_publications')[0];$snapshot=json_decode($row['snapshot_json'],true,32,JSON_THROW_ON_ERROR);
            if ($fault==='extra') { $snapshot['private_evidence']='Not approved'; }
            if ($fault==='unknown-category') { $snapshot['threads'][0]['categoryId']=999; }
            if ($fault==='duplicate-thread') { $snapshot['threads'][]=$snapshot['threads'][0]; }
            if ($fault==='bad-accent') { $snapshot['site']['accent']='red;background:url(https://example.invalid)'; }
            $json=json_encode($snapshot,JSON_THROW_ON_ERROR);$q=$f->pdo->prepare('UPDATE forum_publications SET snapshot_json=?,snapshot_sha256=?');$q->execute([$json,hash('sha256',$json)]);
            test_assert_same(null,$f->service()->publicReading($p['key']));
        }
    },
    'Forum audit failure rolls back publication and its outcome without exposing a receipt' => static function (): void {
        $f=new ForumPublicationFixture();$r=$f->review();$before=[$f->rows('forum_publications'),$f->rows('audit_logs')];
        $f->pdo->exec("CREATE TRIGGER deny_publication_audit BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(ABORT,'Synthetic audit fault'); END");
        test_assert_throws(fn ()=>$f->service()->publish(1,10,1,[100],0,$r['fingerprint'],true),PDOException::class);
        test_assert_same($before,[$f->rows('forum_publications'),$f->rows('audit_logs')]);test_assert_true(!$f->pdo->inTransaction());
    },
    'Forum failed and unconfirmed commit outcomes cannot produce false receipts or duplicate publication' => static function (): void {
        foreach (['before','after'] as $fault) {
            $f=new ForumPublicationFixture();$r=$f->review();$before=[$f->rows('forum_publications'),$f->rows('audit_logs')];
            test_assert_true($f->pdo instanceof ForumPublicationPdo);$f->pdo->commitFault=$fault;
            test_assert_throws(fn ()=>$f->service()->publish(1,10,1,[100],0,$r['fingerprint'],true),RuntimeException::class);
            test_assert_true(!$f->pdo->inTransaction());
            if ($fault==='before') { test_assert_same($before,[$f->rows('forum_publications'),$f->rows('audit_logs')]); }
            else {
                test_assert_same('published',$f->rows('forum_publications')[0]['state']);$logs=$f->rows('audit_logs');
                $receipt=$f->service()->publish(1,10,1,[100],0,$r['fingerprint'],true);test_assert_same(1,$receipt['revision']);test_assert_same($logs,$f->rows('audit_logs'));
            }
        }
    },
    'Forum reading serializes safe hex accent tokens and falls back for invalid saved colors' => static function (): void {
        $renderer = new \App\Services\ForumPublicRenderer();
        foreach (['#0Af' => '#0af', '#00A0FF' => '#00a0ff', 'blue' => '#0d6efd', '#1234567' => '#0d6efd'] as $given => $expected) {
            $html = $renderer->render(
                ['site' => ['name' => 'Example Forum', 'accent' => $given], 'categories' => [], 'threads' => []],
                static fn (string $kind, ?int $id): string => '/forum/'
            );
            test_assert_true(str_contains($html, '--accent:' . $expected . ';'), $given);
        }
    },
];
