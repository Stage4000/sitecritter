<?php
declare(strict_types=1);
use Tests\Support\BuilderPublicationFixture;
require_once dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';
$with = static function(callable $test): void {$f=new BuilderPublicationFixture();try {$test($f);}finally{$f->cleanup();}};
return [
    'redirect restore checks the chosen release independently of the current draft' => static function () use ($with): void {
        $with(static function (BuilderPublicationFixture $f): void {
            $service = $f->publication;
            $service->save(1, 10, 1, $f->revision(), '/old  ->  /', []);
            $f->publish();
            $pdo = $f->app->db()->pdo();
            $pdo->exec("UPDATE website_redirect_drafts SET rules_text = 'invalid rule'");
            $before = $pdo->query('SELECT total_changes()')->fetchColumn();
            test_assert_same(false, array_key_exists('restore_draft', $service->context(1, 10)));
            $context = $service->context(1, 10, includeRestore: true);
            test_assert_same(['rules' => '/old  ->  /', 'omitted' => []], $context['restore_draft']);
            test_assert_same($before, $pdo->query('SELECT total_changes()')->fetchColumn());
            $service->revert(1, 10, 1, $f->revision());
            $review = $service->review(1, 10);
            test_assert_same(false, array_key_exists('restore_draft', $review));
            test_assert_same('/old  ->  /', $review['redirect_state']['rules_text']);
        });
    },
    'unreadable settings and unverified releases cannot replace a valid draft' => static function () use ($with): void {
        $with(static function (BuilderPublicationFixture $f): void {
            $id = $f->publish();
            $service = $f->publication;
            $service->save(1, 10, 1, $f->revision(), '/draft -> /', []);
            $pdo = $f->app->db()->pdo();
            foreach ([
                ['draft_json', '{bad', 'redirect draft is invalid'],
                ['draft_json', '{"rules":"","omitted":[999]}', 'pages belonging to this website'],
                ['payload_json', '{}', 'could not be verified'],
            ] as [$field, $value, $message]) {
                $set = $pdo->prepare("UPDATE website_builder_releases SET $field = :value WHERE id = :id");
                $set->execute(['value' => $value, 'id' => $id]);
                $before = $pdo->query('SELECT total_changes()')->fetchColumn();
                $review = $service->review(1, 10, includeRestore: true);
                test_assert_same(null, $review['restore_draft'] ?? null);
                test_assert_same('/draft -> /', $review['redirect_state']['rules_text']);
                test_assert_throws(fn () => $service->revert(1, 10, 1, $f->revision()), RuntimeException::class, $message);
                test_assert_same($before, $pdo->query('SELECT total_changes()')->fetchColumn());
            }
        });
    },
    'invalid stored release choices preserve redirect draft and audit history' => static function () use ($with): void {
        $with(static function ($f): void {
            $id = $f->publish();
            $pdo = $f->app->db()->pdo();
            $set = $pdo->prepare('UPDATE website_builder_releases SET draft_json = :draft WHERE id = :id');
            $set->execute(['draft' => '{"rules":"","omitted":["1"]}', 'id' => $id]);
            $before = $pdo->query('SELECT * FROM website_redirect_drafts')->fetchAll(PDO::FETCH_ASSOC);
            $audits = (int) $pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn();
            test_assert_throws(
                fn () => $f->publication->revert(1, 10, 1, $f->revision()),
                RuntimeException::class,
                'saved release page choices are invalid'
            );
            test_assert_same($before, $pdo->query('SELECT * FROM website_redirect_drafts')->fetchAll(PDO::FETCH_ASSOC));
            test_assert_same($audits, (int) $pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn());
        });
    },

    'a lost redirect draft rolls back its mutation and audit instead of reporting success' => static function() use($with): void {
        $with(static function($f): void {
            $pdo=$f->app->db()->pdo();
            $f->publication->save(1,10,1,0,'',[]);
            $before=$pdo->query('SELECT * FROM website_redirect_drafts')->fetchAll(PDO::FETCH_ASSOC);
            $audits=(int)$pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn();
            $pdo->exec('CREATE TEMP TRIGGER remove_redirect_draft AFTER UPDATE ON website_redirect_drafts
                BEGIN DELETE FROM website_redirect_drafts WHERE website_id=NEW.website_id; END');
            test_assert_throws(
                fn()=>$f->publication->save(1,10,1,$f->revision(),'',[]),
                RuntimeException::class,
                'Redirect settings are unavailable'
            );
            test_assert_same($before,$pdo->query('SELECT * FROM website_redirect_drafts')->fetchAll(PDO::FETCH_ASSOC));
            test_assert_same($audits,(int)$pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn());
        });
    },
    'legacy regeneration imports and incomplete backup restore cannot mutate checked release sites' => static function()use($with):void{$with(static function($f):void{
        $f->publish();$f->rename();$selected=$f->publication->selected(1,10);$changes=$f->app->db()->pdo()->query('SELECT total_changes()')->fetchColumn();
        foreach([fn()=>$f->app->builder()->restorePublishedSiteForService(10),fn()=>$f->app->builder()->syncPublishedOutputForService(10),fn()=>$f->app->builder()->suspendPublishedSiteForService(10,'Synthetic hold'),fn()=>$f->app->imports()->queueSiteImport(1,10,[],1)]as$action){test_assert_throws($action,RuntimeException::class,'checked releases');}
        $restore=new ReflectionMethod(App\Services\BackupService::class,'websiteFromRestoreSnapshot');test_assert_throws(fn()=>$restore->invoke($f->app->backups(),10,[]),RuntimeException::class,'checked releases');
        test_assert_same($changes,$f->app->db()->pdo()->query('SELECT total_changes()')->fetchColumn());test_assert_same($selected,$f->publication->selected(1,10));test_assert_same([],glob($f->source->root.'/published/*'));
    });},
    'public form authority follows checked publication draft isolation rollback omission and withdrawal' => static function()use($with):void{$with(static function($f):void{
        $pdo=$f->app->db()->pdo();foreach(['submitted_name','submitted_email','submitted_phone','submitted_message','created_at']as$column){$pdo->exec('ALTER TABLE website_form_submissions ADD COLUMN '.$column.' TEXT');}
        $values=['title'=>'Contact','slug'=>'/contact','hero_heading'=>'Contact','hero_body'=>'Send the sample team a note.','form_enabled'=>'1','form_heading'=>'Contact our team','form_intro'=>'Use this form.','form_submit_label'=>'Send message','form_success_message'=>'Original receipt accepted.'];
        $f->app->builder()->saveDraft(1,10,$f->source->contactPageId,$values,null);$first=$f->publish();
        $request=new App\Http\Request('POST','/forms/submit/20/'.$f->source->contactPageId,[],['name'=>'Sample visitor','email'=>'visitor@example.invalid','message'=>'A synthetic message.'],'',[]);
        test_assert_same('Original receipt accepted.',$f->app->forms()->submit(20,$f->source->contactPageId,$request));
        $payload=$pdo->query('SELECT payload_json FROM website_builder_releases LIMIT 1')->fetchColumn();$q=$pdo->prepare('UPDATE website_builder_releases SET payload_json=:payload WHERE id=:id');$q->execute(['payload'=>'{"id":"bad","manifestJson":"bad","files":{}}','id'=>$first]);
        test_assert_throws(fn()=>$f->app->forms()->submit(20,$f->source->contactPageId,$request),RuntimeException::class,'not found');$q->execute(['payload'=>$payload,'id'=>$first]);
        $f->app->builder()->saveDraft(1,10,$f->source->contactPageId,array_replace($values,['form_success_message'=>'New receipt accepted.']),null);
        test_assert_same('Original receipt accepted.',$f->app->forms()->submit(20,$f->source->contactPageId,$request));
        $f->publish();test_assert_same('New receipt accepted.',$f->app->forms()->submit(20,$f->source->contactPageId,$request));
        $f->publication->rollback(1,10,1,$f->revision(),$first);test_assert_same('Original receipt accepted.',$f->app->forms()->submit(20,$f->source->contactPageId,$request));
        $f->publication->save(1,10,1,$f->revision(),'/contact -> /',[$f->source->contactPageId]);$f->publish();test_assert_throws(fn()=>$f->app->forms()->submit(20,$f->source->contactPageId,$request),RuntimeException::class,'not found');
        $f->publication->rollback(1,10,1,$f->revision(),$first);$f->publication->withdraw(1,10,1,$f->revision());test_assert_throws(fn()=>$f->app->forms()->submit(20,$f->source->contactPageId,$request),RuntimeException::class,'not found');
    });},
    'checked-release sites reject legacy publish bypass and explicit withdrawal retains history' => static function()use($with):void{$with(static function($f):void{
        test_assert_throws(fn()=>$f->app->builder()->publishWebsite(1,10,1),RuntimeException::class,'checked releases');
        $id=$f->publish();$f->publication->withdraw(1,10,1,$f->revision());test_assert_same(null,$f->publication->selected(1,10));
        $f->publication->rollback(1,10,1,$f->revision(),$id);test_assert_same($id,$f->publication->selected(1,10)['id']);
    });},
    'managed paths changed after publish deny old serving and rollback without replacing immutable bytes' => static function()use($with):void{$with(static function($f):void{
        $f->publication->save(1,10,1,$f->revision(),'/former/contact/ -> /contact/',[]);
        $first=$f->publish();$f->publication->save(1,10,1,$f->revision(),'',[$f->source->contactPageId]);$second=$f->publish();
        $registry=new class implements App\Services\ManagedPathRegistry{public array $roots=[];public function rootsForService(int $serviceId,int $customerId):array{return $this->roots;}};
        $app=new class($f->app,$registry)extends App\Application{public function __construct(private App\Application $source,App\Services\ManagedPathRegistry $registry){parent::__construct($source->config(),managedPathRegistry:$registry);}public function db():App\Database\Database{return $this->source->db();}};
        $p=new App\Services\BuilderRedirectPublication($app);$registry->roots=['/unrelated'];
        $p->rollback(1,10,1,$f->revision(),$first);
        $delivery=$p->selectedDelivery(1,10);
        test_assert_same($first,$delivery['artifact']['id']);
        test_assert_same($p->selected(1,10),$delivery['artifact']);
        test_assert_same([
            '/former/contact'=>'https://site.customer-1.invalid/contact/',
            '/former/contact/'=>'https://site.customer-1.invalid/contact/',
        ],$delivery['redirects']);
        foreach (['/former','/contact'] as $root) {
            $registry->roots=[$root];
            test_assert_throws(fn()=>$p->selectedDelivery(1,10),RuntimeException::class,'conflicts with managed content');
            test_assert_throws(fn()=>$p->rollback(1,10,1,$f->revision(),$first),RuntimeException::class,'conflicts with managed content');
        }
        $p->rollback(1,10,1,$f->revision(),$second);test_assert_same($second,$p->selected(1,10)['id']);
    });},
    'corrupt current release refuses delivery but keeps prior verified rollback reachable' => static function()use($with):void{$with(static function($f):void{
        $first=$f->publish();$f->rename();$second=$f->publish();$q=$f->app->db()->pdo()->prepare('UPDATE website_builder_releases SET payload_json=:payload WHERE id=:id');$q->execute(['payload'=>'{"id":"bad","manifestJson":"bad","files":{}}','id'=>$second]);
        test_assert_throws(fn()=>$f->publication->selected(1,10),RuntimeException::class,'checksum');
        $failedContext=$f->publication->context(1,10);
        test_assert_same('The saved release record or files could not be verified.', $failedContext['selected_error']);
        test_assert_same(null,$failedContext['selected_page_bindings']);
        test_assert_same([], $failedContext['selected_only_page_paths']);
        $f->publication->rollback(1,10,1,$f->revision(),$first);test_assert_same($first,$f->publication->selected(1,10)['id']);
    });},
    'deleted draft page cannot change selected routes until explicit publication' => static function()use($with):void{$with(static function($f):void{
        $first=$f->publish();$pdo=$f->app->db()->pdo();
        test_assert_same([], $f->publication->context(1,10)['selected_only_page_paths']);
        $pdo->exec('DELETE FROM website_pages WHERE id=' . $f->source->contactPageId);
        $before=$pdo->query('SELECT total_changes()')->fetchColumn();
        test_assert_same(['/contact'], $f->publication->context(1,10)['selected_only_page_paths']);
        test_assert_same($before,$pdo->query('SELECT total_changes()')->fetchColumn());
        test_assert_same($first,$f->publication->selected(1,10)['id']);
        $f->publication->save(1,10,1,$f->revision(),'/contact -> /',[]);test_assert_same($first,$f->publication->selected(1,10)['id']);
        $second=$f->publish();test_assert_true(!isset($f->publication->selected(1,10)['files']['contact/index.html']));
        test_assert_throws(fn()=>$f->publication->rollback(1,10,1,$f->revision(),$first),RuntimeException::class,'unavailable');
        test_assert_same($second,$f->publication->selected(1,10)['id']);
        test_assert_same([], $f->publication->context(1,10)['selected_only_page_paths']);
    });},
    'referenced owned uploads are snapshotted stale approvals refused and rollback ignores later upload edits' => static function()use($with):void{$with(static function($f):void{
        $dir=$f->source->root.'/uploads/service-10';mkdir($dir,0700,true);$bytes=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aN1kAAAAASUVORK5CYII=');file_put_contents($dir.'/sample.png',$bytes);
        $f->app->db()->pdo()->exec("INSERT INTO website_assets (id,website_id,public_path,stored_name,alt_text) VALUES(1,20,'/uploads/service-10/sample.png','sample.png','Sample image')");
        $f->app->builder()->saveDraft(1,10,$f->source->homePageId,['title'=>'Home','slug'=>'/','is_homepage'=>1,'hero_heading'=>'Home','hero_body'=>'Useful public sample.','hero_image_url'=>'/uploads/service-10/sample.png'],null);
        $first=$f->publish();$selected=$f->publication->selected(1,10);$path='media/'.hash('sha256',$bytes).'.png';test_assert_same($bytes,$selected['files'][$path]);test_assert_true(str_contains($selected['files']['index.html'],'/'.$path));
        $review=$f->publication->review(1,10);file_put_contents($dir.'/sample.png',$bytes.'changed');
        test_assert_throws(fn()=>$f->publication->publish(1,10,1,$f->revision(),$review['candidate']['id']),RuntimeException::class,'changed');
        test_assert_same($selected,$f->publication->selected(1,10));$f->publication->rollback(1,10,1,$f->revision(),$first);test_assert_same($bytes,$f->publication->selected(1,10)['files'][$path]);

        $relocated = $dir . '-relocated';
        test_assert_true(rename($dir, $relocated));
        try {
            test_assert_true(symlink($relocated, $dir));
            $redirected = $f->publication->review(1, 10);
            test_assert_same(null, $redirected['candidate']);
            test_assert_same('A referenced upload cannot be safely snapshotted.', $redirected['release_error']);
            test_assert_same($bytes, $f->publication->selected(1, 10)['files'][$path]);
        } finally {
            if (is_link($dir)) {
                test_assert_true(DIRECTORY_SEPARATOR === '\\' ? rmdir($dir) : unlink($dir));
            }
        }
    });},
    'foreign uploads protected drafts held websites and changed public origin cannot be published' => static function()use($with):void{
        $with(static function($f):void{$f->app->builder()->saveDraft(1,10,$f->source->homePageId,['title'=>'Home','slug'=>'/','is_homepage'=>1,'hero_heading'=>'Home','hero_body'=>'Useful public sample.','hero_image_url'=>'/uploads/service-999/foreign.png'],null);test_assert_true($f->publication->review(1,10)['candidate']===null);});
        foreach(["UPDATE services SET status='suspended'","UPDATE domains SET domain_name='other.customer-2.invalid'"]as$sql){$with(static function($f)use($sql):void{$f->app->db()->pdo()->exec($sql);test_assert_true($f->publication->review(1,10)['candidate']===null);});}
        $with(static function($f):void{$pdo=$f->app->db()->pdo();$revision=$pdo->query('SELECT current_revision_id FROM website_pages ORDER BY id LIMIT 1')->fetchColumn();$q=$pdo->prepare('UPDATE website_page_revisions SET content_json=:body WHERE id=:id');$q->execute(['id'=>$revision,'body'=>json_encode(['sections'=>[],'page_access'=>['mode'=>'members','offer_id'=>1,'offer_revision'=>1,'visitor_copy'=>'Private sample']])]);test_assert_true($f->publication->review(1,10)['candidate']===null);});
    },
    'checked HTTPS release survives recorded TLS activation and rejects subsequent pending DNS' => static function () use ($with): void {
        $with(static function ($f): void {
            $pdo = $f->app->db()->pdo();
            $before = $f->publish();
            $pdo->exec("UPDATE domains SET status = 'ssl_active' WHERE service_id = 10 AND is_primary = 1");
            test_assert_same($before, $f->publication->selectedDelivery(1, 10)['artifact']['id']);
            $f->rename();
            $after = $f->publish();
            test_assert_true($after !== $before);
            test_assert_same($after, $f->publication->selectedDelivery(1, 10)['artifact']['id']);
            $pdo->exec("UPDATE domains SET status = 'pending_dns' WHERE service_id = 10 AND is_primary = 1");
            test_assert_same(null, $f->publication->review(1, 10)['candidate']);
            test_assert_throws(fn () => $f->publication->selectedDelivery(1, 10), RuntimeException::class, 'origin');
        });
    },
    'redirect save updates and audits only its own locked website when the customer has another site' => static function () use ($with): void {
        $with(static function ($f): void {
            $pdo = $f->app->db()->pdo();
            $pdo->exec("INSERT INTO services (id,customer_id,plan_id,name,service_type,status,billing_status)
                VALUES (11,1,1,'Second synthetic website','website_hosting','active','paid')");
            $pdo->exec("INSERT INTO websites (id,service_id,name,theme_json,publish_status,builder_enrolled)
                VALUES (21,11,'Second synthetic website','{}','draft',1)");
            $pdo->exec("INSERT INTO website_redirect_drafts (website_id,revision,rules_text,omitted_json)
                VALUES (21,3,'/neighbor -> /','[]')");
            $neighbor = $pdo->query('SELECT * FROM website_redirect_drafts WHERE website_id = 21')->fetch(PDO::FETCH_ASSOC);
            $f->publication->save(1,10,1,0,'/old -> /contact',[]);
            test_assert_same(1,$f->revision());
            test_assert_same($neighbor,$pdo->query('SELECT * FROM website_redirect_drafts WHERE website_id = 21')->fetch(PDO::FETCH_ASSOC));
            test_assert_same(20,(int)$pdo->query("SELECT entity_id FROM audit_logs WHERE action = 'builder.release_save'")->fetchColumn());
        });
    },
    'redirect draft edit revert explicit publish and rollback keep selected files independent' => static function()use($with):void{$with(static function($f):void{
        $first=$f->publish();$before=$f->publication->selected(1,10);$f->rename();
        test_assert_same(['artifact'=>$before,'redirects'=>[]],$f->publication->selectedDelivery(1,10));
        test_assert_same(['/contact -> /reach'],$f->publication->context(1,10)['suggestions']);
        $f->publication->save(1,10,1,$f->revision(),'/contact -> /reach',[]);
        test_assert_same($before,$f->publication->selected(1,10));
        $second=$f->publish();test_assert_true($first!==$second);$selected=$f->publication->selected(1,10);
        test_assert_true(isset($selected['files']['reach/index.html'])&&!isset($selected['files']['contact/index.html']));
        test_assert_same([['from'=>'/contact','to'=>'/reach/']],json_decode($selected['manifestJson'],true)['redirects']);
        $f->publication->save(1,10,1,$f->revision(),'/older -> /reach',[]);$f->publication->revert(1,10,1,$f->revision());
        test_assert_same('/contact -> /reach',$f->publication->context(1,10)['redirect_state']['rules_text']);
        $f->publication->rollback(1,10,1,$f->revision(),$first);test_assert_same($before,$f->publication->selected(1,10));
        test_assert_same(['artifact'=>$before,'redirects'=>[]],$f->publication->selectedDelivery(1,10));
        $f->publication->withdraw(1,10,1,$f->revision());
        test_assert_same(null,$f->publication->selectedDelivery(1,10));
        test_assert_same([],glob($f->source->root.'/published/*'));
    });},
    'redirect publication rejects stale draft page and asset approvals' => static function()use($with):void{$with(static function($f):void{
        $review=$f->publication->review(1,10);$f->publication->save(1,10,1,0,'',[]);
        test_assert_throws(fn()=>$f->publication->publish(1,10,1,0,$review['candidate']['id']),RuntimeException::class,'changed');
        $review=$f->publication->review(1,10);$f->rename();
        test_assert_throws(fn()=>$f->publication->publish(1,10,1,$f->revision(),$review['candidate']['id']),RuntimeException::class,'changed');
        test_assert_same(null,$f->publication->selected(1,10));
    });},
    'redirect publication refuses loops conflicts foreign destinations reserved routes and long chains' => static function()use($with):void{$with(static function($f):void{
        foreach(['/a -> /b\n/b -> /a','/contact -> /','/old -> https://other.invalid','/uploads -> /','/a -> /b\n/b -> /c\n/c -> /d\n/d -> /e\n/e -> /f\n/f -> /contact']as$rules){
            test_assert_throws(fn()=>$f->publication->save(1,10,1,0,str_replace('\\n',"\n",$rules),[]),RuntimeException::class);
        }test_assert_same(0,$f->revision());
        test_assert_throws(fn()=>$f->publication->save(1,10,1,0,'',[999]),RuntimeException::class);
    });},
    'removed page release omits its bytes navigation canonical and sitemap but preserves editor draft' => static function()use($with):void{$with(static function($f):void{
        $f->publish();$f->publication->save(1,10,1,$f->revision(),'/contact -> /',[$f->source->contactPageId]);$f->publish();
        $selected=$f->publication->selected(1,10);test_assert_true(!isset($selected['files']['contact/index.html']));
        test_assert_true(!str_contains($selected['files']['sitemap.xml'],'/contact'));
        test_assert_count(2,$f->app->builder()->websiteForCustomerService(1,10)['website']['pages']);
    });},
    'broken internal links identify repair source and block publish while external links do not' => static function()use($with):void{$with(static function($f):void{
        foreach(['/missing','https://outage.other.invalid/no-response']as$link){$f->app->builder()->saveDraft(1,10,$f->source->homePageId,['title'=>'Home','slug'=>'/','is_homepage'=>1,'hero_heading'=>'Home','hero_body'=>'Useful public sample.','button_label'=>'Read more','button_url'=>$link],null);
            $review=$f->publication->review(1,10);if($link==='/missing'){test_assert_true($review['candidate']===null);test_assert_same($f->source->homePageId,$review['report']['issues'][0]['page_id']);test_assert_true($review['report']['issues'][0]['repair']!=='');}else{test_assert_true($review['candidate']!==null);$f->publish();}}
    });},
    'actor revocation tenancy origin hold and failed audit leave release selection untouched' => static function()use($with):void{
        foreach(["UPDATE users SET is_active=0","UPDATE users SET customer_id=2","DELETE FROM user_roles","INSERT INTO user_roles VALUES(1,2)"]as$sql){$with(static function($f)use($sql):void{$f->app->db()->pdo()->exec($sql);test_assert_throws(fn()=>$f->publication->save(1,10,1,0,'',[]),DomainException::class);test_assert_same(0,$f->revision());});}
        $with(static function($f):void{$first=$f->publish();$f->app->db()->pdo()->exec("UPDATE domains SET customer_id=2");test_assert_throws(fn()=>$f->publication->selected(1,10),RuntimeException::class,'origin');});
        $with(static function($f):void{$f->app->db()->pdo()->exec("CREATE TRIGGER fail_audit BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(ABORT,'fixture audit failure');END");test_assert_throws(fn()=>$f->publish(),PDOException::class);test_assert_same(0,$f->revision());test_assert_same(null,$f->publication->selected(1,10));test_assert_same(0,(int)$f->app->db()->pdo()->query('SELECT COUNT(*) FROM website_builder_releases')->fetchColumn());});
    },
    'release checksums prevent tampered rollback without changing selected release' => static function()use($with):void{$with(static function($f):void{
        $first=$f->publish();$f->rename();$second=$f->publish();$pdo=$f->app->db()->pdo();$q=$pdo->prepare('UPDATE website_builder_releases SET payload_json=:payload WHERE id=:id');$q->execute(['payload'=>'{"id":"bad","manifestJson":"bad","files":{}}','id'=>$first]);
        test_assert_throws(fn()=>$f->publication->rollback(1,10,1,$f->revision(),$first),RuntimeException::class,'checksum');test_assert_same($second,$f->publication->selected(1,10)['id']);
    });},
];
