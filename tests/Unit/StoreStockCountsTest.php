<?php

declare(strict_types=1);
use App\Services\StoreStockCounts;
use App\Services\StoreStockCountValidation;
use App\Services\StoreProductConflict;
use App\Services\StoreWritePermissionChanged;
require_once dirname(__DIR__).'/Support/StoreStockCountFixture.php';

function count_test_state(PDO $db):array
{
    $state=[];
    foreach(['website_store_products','website_store_variants','website_store_checkout_drafts','website_store_stock_count_operations','audit_logs','jobs'] as $table) {
        $state[$table]=$db->query('SELECT * FROM '.$table.' ORDER BY 1')->fetchAll(PDO::FETCH_ASSOC);
    }
    return $state;
}
function count_test_throws(string $class,callable $fn):void
{
    try{$fn();}catch(Throwable $e){test_assert_true($e instanceof $class,'Expected '.$class.', got '.get_class($e));return;}
    throw new RuntimeException('Expected rejection '.$class);
}
function count_test_ready(StoreStockCounts $service,array $input):array
{
    $input['fingerprint']=$service->review(1,10,1,1,$input)['fingerprint'];$input['confirm']='1';return $input;
}
function count_test_fingerprint(array $input,int $actor=1):string
{
    return hash('sha256',json_encode([1,10,1,$actor,StoreStockCounts::intent($input)],JSON_THROW_ON_ERROR));
}
return [
    'Stock count workspace and review are read-only and zero differs from blank' => static function():void {
        with_store_stock_count_fixture(static function($send,PDO $db,$fixture,$app):void {
            stock_count_seed($db);$model=new StoreStockCounts($app);$before=count_test_state($db);
            $work=$model->workspace(1,10,1,1);test_assert_same(3,count($work['variants']));
            $review=$model->review(1,10,1,1,stock_count_input([1=>'0',2=>'']));
            test_assert_same(1,count($review['countRows']));test_assert_same('0',$review['countRows'][0]['count']);test_assert_same('-7',$review['countRows'][0]['delta']);
            test_assert_same($before,count_test_state($db));
        });
    },
    'Stock batch commits compatible history and receipt together without touching catalog terms' => static function():void {
        with_store_stock_count_fixture(static function($send,PDO $db,$fixture,$app):void {
            stock_count_seed($db);$model=new StoreStockCounts($app);$products=$db->query('SELECT * FROM website_store_products')->fetchAll();
            $ready=count_test_ready($model,stock_count_input());$result=$model->apply(1,10,1,1,$ready);
            test_assert_same(false,$result['replayed']);test_assert_same(['0','5'],array_column($result['receipt']['rows'],'count'));
            test_assert_same($ready['operation_key'],$result['operationKey']);
            test_assert_same(1,(int)$db->query('SELECT COUNT(*) FROM website_store_stock_count_operations')->fetchColumn());
            test_assert_same(2,(int)$db->query('SELECT COUNT(*) FROM audit_logs WHERE action="store.variant_draft_saved"')->fetchColumn());
            test_assert_same($products,$db->query('SELECT * FROM website_store_products')->fetchAll());
            test_assert_same('12.00',$db->query('SELECT price_usd FROM website_store_products')->fetchColumn());
            test_assert_same(1,(int)$db->query('SELECT available FROM website_store_variants WHERE id=1')->fetchColumn());
            $history=$app->storeProducts()->stockHistoryWorkspace(1,10,1,1,1)['history'];
            test_assert_same(1,count($history));test_assert_same('7',$history[0]['previous']);test_assert_same('0',$history[0]['current']);
            test_assert_same($result['receipt'],$model->receipt(1,10,1,1,$ready['operation_key'])['receipt']);
        });
    },
    'Exact replay precedes stale source checks and never repeats a count or audit' => static function():void {
        with_store_stock_count_fixture(static function($send,PDO $db,$fixture,$app):void {
            stock_count_seed($db);$model=new StoreStockCounts($app);$ready=count_test_ready($model,stock_count_input());$first=$model->apply(1,10,1,1,$ready);
            $db->exec('UPDATE website_store_products SET revision=revision+1 WHERE id=1; UPDATE website_store_variants SET stock_quantity=99,revision=revision+1 WHERE id=1');
            $before=count_test_state($db);$again=$model->apply(1,10,1,1,$ready);
            test_assert_same(true,$again['replayed']);test_assert_same($first['receipt'],$again['receipt']);test_assert_same($before,count_test_state($db));
            $changed=$ready;$changed['rows'][1]['count']='2';$changed['fingerprint']=count_test_fingerprint($changed);
            count_test_throws(StoreProductConflict::class,static fn()=>$model->apply(1,10,1,1,$changed));test_assert_same($before,count_test_state($db));
        });
    },
    'One stale option or product refuses the complete batch without partial stock or audit' => static function():void {
        foreach(['UPDATE website_store_variants SET stock_quantity=6,revision=revision+1 WHERE id=2','UPDATE website_store_products SET revision=revision+1 WHERE id=1'] as $sql) {
            with_store_stock_count_fixture(static function($send,PDO $db,$fixture,$app)use($sql):void {
                stock_count_seed($db);$model=new StoreStockCounts($app);$ready=count_test_ready($model,stock_count_input());$db->exec($sql);$before=count_test_state($db);
                count_test_throws(StoreProductConflict::class,static fn()=>$model->apply(1,10,1,1,$ready));test_assert_same($before,count_test_state($db));
            });
        }
    },
    'Current authority and exact site product option scope fence new and replayed operations' => static function():void {
        with_store_stock_count_fixture(static function($send,PDO $db,$fixture,$app):void {
            stock_count_seed($db);$model=new StoreStockCounts($app);$input=stock_count_input();$ready=count_test_ready($model,$input);$model->apply(1,10,1,1,$ready);
            foreach(['UPDATE users SET is_active=0 WHERE id=1'=>StoreWritePermissionChanged::class,'DELETE FROM user_roles WHERE user_id=1'=>StoreWritePermissionChanged::class,'UPDATE websites SET builder_enrolled=0 WHERE id=20'=>DomainException::class] as $sql=>$exception) {
                $db->beginTransaction();$db->exec($sql);$db->commit();$before=count_test_state($db);
                count_test_throws($exception,static fn()=>$model->apply(1,10,1,1,$ready));test_assert_same($before,count_test_state($db));
                $db->exec('UPDATE users SET is_active=1 WHERE id=1; INSERT OR IGNORE INTO user_roles VALUES(1,1);UPDATE websites SET builder_enrolled=1 WHERE id=20');
            }
            count_test_throws(DomainException::class,static fn()=>$model->receipt(2,12,1,2,$ready['operation_key']));
            count_test_throws(DomainException::class,static fn()=>$model->review(1,11,1,1,$input));
            $foreign=stock_count_input([99=>'1']);count_test_throws(DomainException::class,static fn()=>$model->review(1,10,1,1,$foreign));
            $wrong=$input;$wrong['website_id']='21';count_test_throws(StoreProductConflict::class,static fn()=>$model->review(1,10,1,1,$wrong));
        });
    },
    'Held services and unavailable options retain established count permission semantics' => static function():void {
        with_store_stock_count_fixture(static function($send,PDO $db,$fixture,$app):void {
            stock_count_seed($db);$db->exec("UPDATE services SET status='suspended',parent_hold_service_id=11 WHERE id=10");$model=new StoreStockCounts($app);
            $ready=count_test_ready($model,stock_count_input([3=>'8']));$model->apply(1,10,1,1,$ready);
            test_assert_same(8,(int)$db->query('SELECT stock_quantity FROM website_store_variants WHERE id=3')->fetchColumn());test_assert_same(0,(int)$db->query('SELECT available FROM website_store_variants WHERE id=3')->fetchColumn());
        });
    },
    'Counts enforce exact50 and explicit51 bound with zero blank and max values' => static function():void {
        with_store_stock_count_fixture(static function($send,PDO $db,$fixture,$app):void {
            stock_count_seed($db,50);$model=new StoreStockCounts($app);test_assert_same(50,count($model->workspace(1,10,1,1)['variants']));
            $rows=array_fill(1,50,'0');$rows[1]='2147483647';$ready=count_test_ready($model,stock_count_input($rows));
            test_assert_same(50,count($model->apply(1,10,1,1,$ready)['receipt']['rows']));
            $db->exec("INSERT INTO website_store_variants(id,website_id,product_id,revision,name,sku,stock_quantity,available,created_at,updated_at) VALUES(51,20,1,1,'Option51','LAST',0,1,NOW(),NOW())");
            count_test_throws(StoreStockCountValidation::class,static fn()=>$model->workspace(1,10,1,1));
            test_assert_same(1,count($model->workspace(1,10,1,1,'LAST')['variants']));
            count_test_throws(StoreStockCountValidation::class,static fn()=>StoreStockCounts::intent(stock_count_input(array_fill(1,51,'0'))));
        });
    },
    'Malformed counts shapes notes and revisions never become partial intentions' => static function():void {
        foreach(['-1','1.5','01','1e2','2147483648',' 1',[],null] as $bad) {
            count_test_throws(StoreStockCountValidation::class,static fn()=>StoreStockCounts::intent(stock_count_input([1=>$bad])));
        }
        count_test_throws(StoreStockCountValidation::class,static fn()=>StoreStockCounts::intent(stock_count_input([1=>''])));
        $base=stock_count_input();
        foreach([['note'=>str_repeat('a',501)],['note'=>"\xFF"],['note'=>"<b>\0"],['operation_key'=>str_repeat('A',64)],['website_id'=>['20']],['rows'=>[]]] as $bad) {
            count_test_throws(StoreStockCountValidation::class,static fn()=>StoreStockCounts::intent(array_replace($base,$bad)));
        }
        $base['note']=str_repeat('😀',500);test_assert_same(2000,strlen(StoreStockCounts::intent($base)['note']));test_assert_same(500,mb_strlen(StoreStockCounts::intent($base)['note'],'UTF-8'));
        $base['note'].='😀';count_test_throws(StoreStockCountValidation::class,static fn()=>StoreStockCounts::intent($base));
    },
    'Audit or receipt insertion failure rolls back every count and existing history' => static function():void {
        foreach(['audit_logs','website_store_stock_count_operations'] as $table) {
            with_store_stock_count_fixture(static function($send,PDO $db,$fixture,$app)use($table):void {
                stock_count_seed($db);$model=new StoreStockCounts($app);$ready=count_test_ready($model,stock_count_input());$before=count_test_state($db);
                $db->exec("CREATE TRIGGER count_fail BEFORE INSERT ON $table BEGIN SELECT RAISE(ABORT,'synthetic count failure');END");
                count_test_throws(Throwable::class,static fn()=>$model->apply(1,10,1,1,$ready));test_assert_same($before,count_test_state($db));
            });
        }
    },
    'Commit failure before durable save and after durable commit remain safely recoverable' => static function():void {
        foreach(['before','after'] as $fault) {
            with_store_stock_count_fixture(static function($send,StoreStockCountFixturePdo $db,$fixture,$app)use($fault):void {
                stock_count_seed($db);$model=new StoreStockCounts($app);$ready=count_test_ready($model,stock_count_input());$before=count_test_state($db);$db->commitFault=$fault;
                count_test_throws(RuntimeException::class,static fn()=>$model->apply(1,10,1,1,$ready));
                if($fault==='before')test_assert_same($before,count_test_state($db));
                $recovered=$model->apply(1,10,1,1,$ready);test_assert_same($fault==='after',$recovered['replayed']);
                test_assert_same(1,(int)$db->query('SELECT COUNT(*) FROM website_store_stock_count_operations')->fetchColumn());test_assert_same(2,(int)$db->query('SELECT COUNT(*) FROM audit_logs WHERE action="store.variant_draft_saved"')->fetchColumn());
            });
        }
    },
    'Refreshed in-transaction session denial and missing receipt storage stop all stock writes' => static function():void {
        with_store_stock_count_fixture(static function($send,PDO $db,$fixture,$app):void {
            stock_count_seed($db);$model=new StoreStockCounts($app);$ready=count_test_ready($model,stock_count_input());$before=count_test_state($db);
            count_test_throws(StoreWritePermissionChanged::class,static fn()=>$model->apply(1,10,1,1,$ready,static function():void{throw new StoreWritePermissionChanged('Changed');}));test_assert_same($before,count_test_state($db));
            $db->exec('DROP TABLE website_store_stock_count_operations');
            count_test_throws(Throwable::class,static fn()=>$model->apply(1,10,1,1,$ready));test_assert_same(7,(int)$db->query('SELECT stock_quantity FROM website_store_variants WHERE id=1')->fetchColumn());
        });
    },
    'Actual routes preserve fields errors headers authority CSRF and body-only mutation input' => static function():void {
        with_store_stock_count_fixture(static function($send,PDO $db):void {
            stock_count_seed($db);$base='/services/10/store/products/1/stock-count';$before=count_test_state($db);$input=stock_count_input()+['_csrf'=>'store-fixture-token'];
            $get=$send('GET',$base);test_assert_same(200,$get['status']);test_assert_true(str_contains($get['body'],'Counted units for Option 1'));
            test_assert_same('private, no-store, max-age=0',$get['headers']['Cache-Control']);
            test_assert_same(403,$send('POST',$base,array_replace($input,['_csrf'=>'wrong']))['status']);
            $query=$base.'?'.http_build_query($input);test_assert_same(403,$send('POST',$query,[])['status']);
            test_assert_same(422,$send('POST',$query,['_csrf'=>'store-fixture-token'])['status']);
            test_assert_same(403,$send('GET',$base,[],1,['support'])['status']);test_assert_same(404,$send('GET',$base,[],2)['status']);
            $bad=$input;$bad['rows'][1]['count']='-1';$bad['note']='<script>private note</script>';
            $failure=$send('POST',$base,$bad);test_assert_same(422,$failure['status']);test_assert_true(str_contains($failure['body'],'value="-1"'));test_assert_true(str_contains($failure['body'],'&lt;script&gt;private note&lt;/script&gt;'));
            test_assert_same($before,count_test_state($db));
            $review=$send('POST',$base,$input);test_assert_same(200,$review['status']);test_assert_true(str_contains($review['body'],'Nothing has been changed.'));
        });
    },
    'Actual apply503 retains exact request and receipt lookup after lost acknowledgement is read-only' => static function():void {
        with_store_stock_count_fixture(static function($send,StoreStockCountFixturePdo $db,$fixture,$app):void {
            stock_count_seed($db);$base='/services/10/store/products/1/stock-count';$model=new StoreStockCounts($app);
            $input=count_test_ready($model,stock_count_input())+['_csrf'=>'store-fixture-token'];$db->commitFault='after';
            $failed=$send('POST',$base.'/apply',$input);test_assert_same(503,$failed['status']);test_assert_true(str_contains($failed['body'],'Retry this exact reviewed request'));
            test_assert_true(str_contains($failed['body'],'name="operation_key" value="'.$input['operation_key'].'"'));$before=count_test_state($db);
            test_assert_same(200,$send('GET',$base.'/receipts/'.$input['operation_key'])['status']);test_assert_same($before,count_test_state($db));
            test_assert_same(302,$send('POST',$base.'/apply',$input)['status']);test_assert_same($before,count_test_state($db));
        });
    },
    'Stored receipt tampering and invalid shapes fail closed without reflecting arbitrary fields' => static function():void {
        with_store_stock_count_fixture(static function($send,PDO $db,$fixture,$app):void {
            stock_count_seed($db);$model=new StoreStockCounts($app);$ready=count_test_ready($model,stock_count_input());$model->apply(1,10,1,1,$ready);
            $original=$db->query('SELECT result_json,result_hash FROM website_store_stock_count_operations')->fetch(PDO::FETCH_ASSOC);
            foreach(['bad-digest','unknown-field','bad-number','bad-time','oversized-note'] as $kind) {
                $value=json_decode($original['result_json'],true,32,JSON_THROW_ON_ERROR);
                if($kind==='unknown-field')$value['unprojected_secret']='never reflect this field';
                if($kind==='bad-number')$value['rows'][0]['count']='-1';
                if($kind==='bad-time')$value['recordedAt']='2030-02-30 00:00:00';
                if($kind==='oversized-note')$value['note']=str_repeat('n',501);
                $json=json_encode($value,JSON_THROW_ON_ERROR);$hash=$kind==='bad-digest'?str_repeat('0',64):hash('sha256',$json);
                $update=$db->prepare('UPDATE website_store_stock_count_operations SET result_json=?,result_hash=?');$update->execute([$json,$hash]);
                $state=count_test_state($db);$reply=$send('GET','/services/10/store/products/1/stock-count/receipts/'.$ready['operation_key']);
                test_assert_same(503,$reply['status']);test_assert_true(!str_contains($reply['body'],'never reflect this field'));test_assert_same($state,count_test_state($db));
                $update->execute([$original['result_json'],$original['result_hash']]);
            }
        });
    },
    'Native retained count controls keep captured values and overlimit requests give explicit recovery' => static function():void {
        with_store_stock_count_fixture(static function($send,PDO $db,$fixture,$app):void {
            stock_count_seed($db);$base='/services/10/store/products/1/stock-count';$input=stock_count_input()+['_csrf'=>'store-fixture-token'];
            $db->exec('UPDATE website_store_variants SET stock_quantity=9,revision=2 WHERE id=1');
            $reply=$send('POST',$base,$input);test_assert_same(409,$reply['status']);
            test_assert_true(str_contains($reply['body'],'Captured stock 7'));test_assert_true(str_contains($reply['body'],'Currently saved 9'));
            test_assert_true(str_contains($reply['body'],'value="0"'));test_assert_true(str_contains($reply['body'],'value="1"'));test_assert_true(str_contains($reply['body'],'Physical count'));
            $note=$input;$note['note']=str_repeat('é',501);$note['rows'][1]['revision']='2';$note['rows'][1]['recorded']='9';
            $failure=$send('POST',$base,$note);test_assert_same(422,$failure['status']);test_assert_true(str_contains($failure['body'],$note['note']));
        });
    },

    'Saved receipt history is scoped paged immutable and discoverable without the original request key' => static function():void {
        with_store_stock_count_fixture(static function($send,PDO $db,$fixture,$app):void {
            stock_count_seed($db);$model=new StoreStockCounts($app);
            for($n=1;$n<=27;$n++) {
                $input=stock_count_input([1=>'7'],hash('sha256','count-history-'.$n));$input['note']='Count session '.$n;
                $model->apply(1,10,1,1,count_test_ready($model,$input));
            }
            $before=count_test_state($db);$first=$model->workspace(1,10,1,1);test_assert_same(25,count($first['savedCounts']));test_assert_same(27,$first['savedCounts'][0]['id']);
            $older=$model->workspace(1,10,1,1,'','',null,$first['savedCountsNextBefore']);test_assert_same(2,count($older['savedCounts']));test_assert_same(null,$older['savedCountsNextBefore']);
            test_assert_same([],array_intersect(array_column($first['savedCounts'],'id'),array_column($older['savedCounts'],'id')));
            $base='/services/10/store/products/1/stock-count';$entry=$send('GET',$base);test_assert_same(200,$entry['status']);
            test_assert_true(str_contains($entry['body'],'Saved stock count receipts'));test_assert_true(str_contains($entry['body'],'?receipt=27'));test_assert_true(str_contains($entry['body'],'Count session 27'));
            $old=$send('GET',$base.'?receipt=1');test_assert_same(200,$old['status']);test_assert_true(str_contains($old['body'],'Count session 1'));
            $db->exec('UPDATE website_store_variants SET stock_quantity=9,revision=2 WHERE id=1');
            test_assert_same('7',$model->savedReceipt(1,10,1,1,1)['receipt']['rows'][0]['count']);
            test_assert_same(404,$send('GET','/services/11/store/products/1/stock-count?receipt=1')['status']);test_assert_same(404,$send('GET','/services/12/store/products/1/stock-count?receipt=1',[],2)['status']);
            foreach(['receipt[]=1','receipt=01','receipt=1e0','receipt=99999'] as $query)test_assert_same(404,$send('GET',$base.'?'.$query)['status']);
            test_assert_same($before['website_store_stock_count_operations'],count_test_state($db)['website_store_stock_count_operations']);
            test_assert_same(0,(int)$db->query('SELECT COUNT(*) FROM audit_logs WHERE action="store.variant_draft_saved"')->fetchColumn());
        });
    },
    'An unverified receipt preserves the other history and cannot be opened or replayed' => static function (): void {
        with_store_stock_count_fixture(static function ($send, PDO $db, $fixture, $app): void {
            stock_count_seed($db);
            $model = new StoreStockCounts($app);
            $base = '/services/10/store/products/1/stock-count';
            foreach (['Available note', 'Unavailable private note'] as $i => $note) {
                $input = stock_count_input([1=>'7'], hash('sha256', 'receipt-integrity-' . $i));
                $input['note'] = $note;
                $ready = count_test_ready($model, $input);
                $model->apply(1, 10, 1, 1, $ready);
            }
            $db->exec("UPDATE website_store_stock_count_operations SET result_hash='" . str_repeat('0', 64) . "' WHERE id=2");
            $before = count_test_state($db);
            $first = $model->workspace(1, 10, 1, 1)['savedCounts'];
            test_assert_same([2, 1], array_column($first, 'id'));
            test_assert_same(['id'=>2,'unverified'=>true], $first[0]);
            $page = $send('GET', $base);
            test_assert_same(200, $page['status']);
            foreach (['This receipt could not be verified.', 'Available note', '?receipt=1', 'Review counts'] as $copy) {
                test_assert_true(str_contains($page['body'], $copy));
            }
            test_assert_true(!str_contains($page['body'], 'Unavailable private note') && !str_contains($page['body'], '?receipt=2'));
            test_assert_same(503, $send('GET', $base . '?receipt=2')['status']);
            test_assert_same(404, $send('GET', '/services/11/store/products/1/stock-count?receipt=2')['status']);
            test_assert_same(503, $send('POST', $base . '/apply', $ready + ['_csrf'=>'store-fixture-token'])['status']);
            test_assert_same($before, count_test_state($db));
        });
    },
    'Human paused recovery keeps counts and note while opaque replay values stay only hidden' => static function():void {
        with_store_stock_count_fixture(static function($send,StoreStockCountFixturePdo $db,$fixture,$app):void {
            stock_count_seed($db);$model=new StoreStockCounts($app);$input=count_test_ready($model,stock_count_input())+['_csrf'=>'store-fixture-token'];$db->commitFault='after';
            $reply=$send('POST','/services/10/store/products/1/stock-count/apply',$input);test_assert_same(503,$reply['status']);
            test_assert_true(str_contains($reply['body'],'Your retained counts'));test_assert_true(str_contains($reply['body'],'Option 1'));test_assert_true(str_contains($reply['body'],'Entered count: <strong>0</strong>'));
            test_assert_true(str_contains($reply['body'],'Physical count'));test_assert_true(!str_contains($reply['body'],'<pre'));
            test_assert_true(!str_contains($reply['body'],'&quot;operation_key&quot;'));test_assert_true(!str_contains($reply['body'],'&quot;fingerprint&quot;'));
            test_assert_true(str_contains($reply['body'],'name="operation_key"'));test_assert_true(str_contains($reply['body'],'name="fingerprint"'));
        });
    },

    'Missing or malformed captured fields never silently rebase retained counts onto fresh stock' => static function():void {
        with_store_stock_count_fixture(static function($send,PDO $db):void {
            stock_count_seed($db);$base='/services/10/store/products/1/stock-count';$input=stock_count_input()+['_csrf'=>'store-fixture-token'];
            foreach(['website_id','product_revision','operation_key'] as $missing) {
                $bad=$input;unset($bad[$missing]);$before=count_test_state($db);$reply=$send('POST',$base,$bad);
                test_assert_same(422,$reply['status']);test_assert_true(str_contains($reply['body'],'Some submitted values were too large or malformed'));
                test_assert_true(str_contains($reply['body'],'type="submit" disabled>Review counts'));
                test_assert_true(str_contains($reply['body'],'value="0"'));test_assert_true(str_contains($reply['body'],'Physical count'));test_assert_same($before,count_test_state($db));
            }
        });
    },


    'Edited filtered counts preserve their complete captured set and refuse a stale next review' => static function():void {
        with_store_stock_count_fixture(static function($send,PDO $db,$fixture,$app):void {
            stock_count_seed($db);$base='/services/10/store/products/1/stock-count';
            $db->exec('UPDATE website_store_variants SET stock_quantity=0 WHERE id IN (1,2)');
            $input=stock_count_input([1=>'2',2=>'4'])+['_csrf'=>'store-fixture-token','stock'=>'out'];
            $input['rows'][1]['recorded']='0';$input['rows'][2]['recorded']='0';
            test_assert_same(200,$send('POST',$base,$input)['status']);
            $db->exec('UPDATE website_store_variants SET stock_quantity=6,revision=2 WHERE id=1');$before=count_test_state($db);
            $model=new StoreStockCounts($app);$captured=$model->capturedWorkspace(1,10,1,1,$input);
            test_assert_same([1,2],array_map('intval',array_column($captured['variants'],'id')));
            test_assert_same(false,$captured['capturedRowsUnavailable']);
            test_assert_same(6,(int)$captured['variants'][0]['stock_quantity']);
            $reply=$send('POST',$base,$input+['action'=>'edit']);test_assert_same(200,$reply['status']);
            foreach([1=>'2',2=>'4'] as $id=>$count) {
                test_assert_true(preg_match('/name="rows\['.$id.'\]\[count\]"[^>]*value="'.$count.'"/',$reply['body'])===1);
                test_assert_true(str_contains($reply['body'],'name="rows['.$id.'][recorded]" value="0"'));
                test_assert_true(str_contains($reply['body'],'name="rows['.$id.'][revision]" value="1"'));
            }
            test_assert_true(!str_contains($reply['body'],'name="rows[3][count]"'));
            test_assert_true(str_contains($reply['body'],'Currently saved 6'));test_assert_true(str_contains($reply['body'],'Physical count'));
            $stale=$send('POST',$base,$input);test_assert_same(409,$stale['status']);
            test_assert_true(str_contains($stale['body'],'Entered count: <strong>2</strong>'));
            test_assert_true(str_contains($stale['body'],'Entered count: <strong>4</strong>'));test_assert_same($before,count_test_state($db));
            $missing=$input;$missing['rows'][99999]=['revision'=>'1','recorded'=>'0','count'=>'8'];
            $blocked=$model->capturedWorkspace(1,10,1,1,$missing);test_assert_same(true,$blocked['capturedRowsUnavailable']);
            test_assert_same([1,2],array_map('intval',array_column($blocked['variants'],'id')));
            $reply=$send('POST',$base,$missing+['action'=>'edit']);test_assert_same(200,$reply['status']);
            test_assert_true(str_contains($reply['body'],'Review is blocked'));test_assert_true(str_contains($reply['body'],'Option #99999'));
            test_assert_true(str_contains($reply['body'],'Entered count: <strong>8</strong>'));
            test_assert_true(str_contains($reply['body'],'type="submit" disabled>Review counts'));test_assert_same($before,count_test_state($db));
        });
    },

];
