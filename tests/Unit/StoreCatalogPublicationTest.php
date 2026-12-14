<?php

declare(strict_types=1);

use App\Services\StoreCatalogPublicationConflict;
use Tests\Support\StoreCatalogPublicationFixture;
use Tests\Support\StoreCatalogPublicationPdo;

require_once dirname(__DIR__).'/Support/StoreCatalogPublicationFixture.php';
function store_catalog_test_state(StoreCatalogPublicationFixture $f):array{return[$f->rows('store_catalog_publications'),$f->rows('store_catalog_publication_media'),$f->rows('audit_logs')];}
function store_catalog_test_private(array $value):void{
    $json=json_encode($value,JSON_THROW_ON_ERROR);
    foreach(['PRIVATE','owner@example.invalid','/uploads/','stock_quantity','low_stock_threshold','image_asset_id','original_name','stored_name','"sku"','private_quote']as$secret){test_assert_true(!str_contains($json,$secret),'Unapproved internal catalog data entered a public/review projection.');}
}
return[
    'Store catalog GET projections remain private and create no publication metadata media or audit' => static function():void{
        $f=new StoreCatalogPublicationFixture();try{$s=$f->service();$before=store_catalog_test_state($f);test_assert_same(null,$s->workspace(1,10,1)['publication']);test_assert_same(null,$s->publicCatalog(str_repeat('a',32)));test_assert_throws(fn()=>$s->reviewRead(1,10,1,[100],0),DomainException::class);test_assert_true($before===store_catalog_test_state($f));}finally{$f->close();}
    },
    'Store catalog review projects exact USD prices all available options and authored decorative photo alternatives only' => static function():void{
        $f=new StoreCatalogPublicationFixture();try{$r=$f->review([100,101,102]);$snapshot=$r['snapshot'];store_catalog_test_private($snapshot);
            test_assert_same(['schema','site','products'],array_keys($snapshot));test_assert_same(['name','accent'],array_keys($snapshot['site']));
            test_assert_same([100,101,102],array_column($snapshot['products'],'id'));test_assert_same(['12.34','0.00','99999999.99'],array_column($snapshot['products'],'price'));test_assert_same(['USD','USD','USD'],array_column($snapshot['products'],'currency'));
            $product=$snapshot['products'][0];test_assert_same(['id','name','description','currency','price','options','photo'],array_keys($product));test_assert_count(31,$product['options']);test_assert_same(range(200,230),array_column($product['options'],'id'));test_assert_same(['id','name'],array_keys($product['options'][0]));
            test_assert_same(['sha256','extension','alt'],array_keys($product['photo']));test_assert_same('Authored <bowl> photo',$product['photo']['alt']);test_assert_same('',$snapshot['products'][1]['photo']['alt']);test_assert_same(null,$snapshot['products'][2]['photo']);
            $row=$f->rows('store_catalog_publications')[0];test_assert_same('private',$row['state']);test_assert_same(null,$row['snapshot_json']);test_assert_same([],$f->rows('store_catalog_publication_media'));test_assert_same(null,$f->service()->publicCatalog($row['public_key']));
            $before=store_catalog_test_state($f);test_assert_same($r,$f->service()->reviewRead(1,10,1,[100,101,102],0));test_assert_true($before===store_catalog_test_state($f));
        }finally{$f->close();}
    },
    'Store catalog selection denies unavailable foreign malformed duplicate and over-limit product IDs without metadata writes' => static function():void{
        $f=new StoreCatalogPublicationFixture();try{$s=$f->service();foreach([[],[100,100],['0100'],[true],[['100']],range(1,51)]as$ids){test_assert_throws(fn()=>$s->review(1,10,1,$ids,0),InvalidArgumentException::class);}foreach([[104],[105],[999]]as$ids){test_assert_throws(fn()=>$s->review(1,10,1,$ids,0),DomainException::class);}test_assert_throws(fn()=>$s->review(1,10,1,[103],0),InvalidArgumentException::class);test_assert_same([],store_catalog_test_state($f)[0]);test_assert_same([],$f->rows('audit_logs'));}finally{$f->close();}
    },
    'Store catalog fifty-product boundary is complete and an over-limit selection cannot prepare a partial snapshot' => static function():void{
        $f=new StoreCatalogPublicationFixture();try{$ids=range(300,349);foreach($ids as$id){$f->insertProduct($id);}test_assert_same($ids,array_column($f->review($ids)['snapshot']['products'],'id'));$before=store_catalog_test_state($f);test_assert_throws(fn()=>$f->review(array_merge([100],$ids)),InvalidArgumentException::class);test_assert_true($before===store_catalog_test_state($f));}finally{$f->close();}
    },
    'Store catalog option caps reject complete selections rather than silently publishing a first page' => static function():void{
        $f=new StoreCatalogPublicationFixture();try{$insert=$f->pdo->prepare('INSERT INTO website_store_variants(id,website_id,product_id,revision,name,sku,stock_quantity,available,created_at,updated_at) VALUES(?,20,?,1,?,?,0,1,NOW(),NOW())');
            for($id=400;$id<469;++$id){$insert->execute([$id,100,'Extra option '.$id,'PRIVATE_EXTRA_'.$id]);}
            test_assert_count(100,$f->review()['snapshot']['products'][0]['options']);$insert->execute([469,100,'One too many','PRIVATE_EXTRA_469']);test_assert_throws(fn()=>$f->review(),InvalidArgumentException::class);$f->pdo->exec('DELETE FROM website_store_variants WHERE id=469');
            for($product=300;$product<304;++$product){$f->insertProduct($product);for($n=0;$n<100;++$n){$id=$product*100+$n;$insert->execute([$id,$product,'Option '.$n,'PRIVATE_EXTRA_'.$id]);}}
            $r=$f->review([100,300,301,302,303]);test_assert_same(500,array_sum(array_map(static fn(array$p):int=>count($p['options']),$r['snapshot']['products'])));
            $f->insertProduct(304);$insert->execute([30400,304,'Overflow option','PRIVATE_EXTRA_30400']);test_assert_throws(fn()=>$f->review([100,300,301,302,303,304]),InvalidArgumentException::class);
        }finally{$f->close();}
    },
    'Store catalog publication pins immutable selected photo bytes and keeps private source changes or deletion private' => static function():void{
        $f=new StoreCatalogPublicationFixture();try{$r=$f->review([100,101,102]);$photo=$r['snapshot']['products'][0]['photo'];$bytes=file_get_contents($f->photoPath());$p=$f->service()->publish(1,10,1,[100,101,102],0,$r['fingerprint'],true);test_assert_same(1,$p['revision']);test_assert_count(1,$f->rows('store_catalog_publication_media'));
            $approved=$f->service()->publicCatalog($p['key']);test_assert_same($r['snapshot'],$approved['snapshot']);$media=$f->service()->publicMedia($p['key'],$photo['sha256'],$photo['extension']);test_assert_same($bytes,$media['bytes']);test_assert_same('image/png',$media['mime']);
            $f->pdo->exec("UPDATE website_store_products SET name='Private edit',description='Private description',price_usd='99.99',revision=2 WHERE id=100;UPDATE website_store_variants SET name='Private option edit',stock_quantity=999,revision=2 WHERE id=200;UPDATE websites SET name='Private brand edit',theme_json='{\"accent\":\"#abcdef\"}' WHERE id=20");unlink($f->photoPath());
            test_assert_same($approved,$f->service()->publicCatalog($p['key']));test_assert_same($media,$f->service()->publicMedia($p['key'],$photo['sha256'],$photo['extension']));
            test_assert_throws(fn()=>$f->service()->publish(1,10,1,[100,101,102],0,$r['fingerprint'],true),StoreCatalogPublicationConflict::class);
        }finally{$f->close();}
    },
    'Private reselection keeps a removed approved product reference without changing the public copy' => static function (): void {
        $f = new StoreCatalogPublicationFixture();
        try {
            $service = $f->service();
            $review = $f->review([100, 102]);
            $approved = $service->publish(1, 10, 1, [100, 102], 0, $review['fingerprint'], true);
            $f->pdo->exec('DELETE FROM website_store_products WHERE id=102');
            $before = store_catalog_test_state($f);
            $workspace = $service->workspace(1, 10, 1);
            test_assert_same([100, 102], $workspace['publication']['productIds']);
            test_assert_same([100, 102], array_column($workspace['selection'], 'id'));
            $missing = $workspace['selection'][1];
            test_assert_same($review['snapshot']['products'][1]['name'], $missing['name']);
            test_assert_same(false, $missing['eligible']);
            test_assert_same(false, $missing['photo']);
            test_assert_same(0, $missing['optionCount']);
            test_assert_same($review['snapshot'], $service->publicCatalog($approved['key'])['snapshot']);
            test_assert_same($before, store_catalog_test_state($f));
        } finally { $f->close(); }
    },
    'Store catalog managed release uploads symlink supports review private public photo delivery and withdrawal' => static function():void{
        $f=new StoreCatalogPublicationFixture();try{
            $link=$f->managedUploads();test_assert_true(is_link($link));test_assert_same($link,$f->app->config('paths.uploads'));test_assert_same(realpath($f->root.'/shared/uploads'),realpath($link));
            $bytes=file_get_contents($f->photoPath());$r=$f->review();$photo=$r['snapshot']['products'][0]['photo'];$query=['selected'=>[100],'expected_revision'=>'0','fingerprint'=>$r['fingerprint']];
            $preview='/services/10/store/publication/preview/media/'.$photo['sha256'].'.'.$photo['extension'];
            [$status,$headers,$body]=$f->dispatch('GET',$preview,[],$query);test_assert_same(200,$status);test_assert_true($body===$bytes);test_assert_true(str_contains($headers['Cache-Control'],'private'));
            test_assert_same('image/png',$headers['Content-Type']);
            test_assert_same('nosniff',$headers['X-Content-Type-Options']);
            test_assert_same('same-origin',$headers['Cross-Origin-Resource-Policy']);
            [$status,$headHeaders,$body]=$f->dispatch('HEAD',$preview,[],$query);test_assert_same(200,$status);test_assert_same('',$body);test_assert_same((string)strlen($bytes),$headHeaders['Content-Length']);
            test_assert_same('image/png',$headHeaders['Content-Type']);
            test_assert_same('nosniff',$headHeaders['X-Content-Type-Options']);
            test_assert_same('same-origin',$headHeaders['Cross-Origin-Resource-Policy']);
            $p=$f->service()->publish(1,10,1,[100],0,$r['fingerprint'],true);$public='/store/'.$p['key'].'/media/'.$photo['sha256'].'.'.$photo['extension'];$f->actor=null;
            [$status,$headers,$body]=$f->dispatch('GET',$public);test_assert_same(200,$status);test_assert_true($body===$bytes);test_assert_same('image/png',$headers['Content-Type']);
            test_assert_same('inline; filename="product-photo.png"',$headers['Content-Disposition']);
            test_assert_same("default-src 'none'; sandbox",$headers['Content-Security-Policy']);
            [$status,$headHeaders,$body]=$f->dispatch('HEAD',$public);test_assert_same(200,$status);test_assert_same('',$body);
            test_assert_same($headers,$headHeaders);test_assert_same((string)strlen($bytes),$headHeaders['Content-Length']);
            $f->service()->withdraw(1,10,1,1,true);test_assert_same(404,$f->dispatch('GET',$public)[0]);test_assert_same(404,$f->dispatch('HEAD',$public)[0]);test_assert_same([],$f->rows('store_catalog_publication_media'));
        }finally{$f->close();}
    },
    'Store catalog identical-byte root directory and file rebinding during an open is rejected without writes' => static function():void{
        // Namespace interception is confined to real child PHP processes; the parent suite is never patched.
        $bootstrap=var_export(dirname(__DIR__).'/bootstrap.php',true);$fixture=var_export(dirname(__DIR__).'/Support/StoreCatalogPublicationFixture.php',true);
        $code=<<<'CHILD'
        namespace App\Services {
            function fopen(string $filename,string $mode,bool $include=false,mixed $context=null):mixed {
                if (isset($GLOBALS['catalog_open_hook'])&&$filename===$GLOBALS['catalog_open_leaf']) {($GLOBALS['catalog_open_hook'])();unset($GLOBALS['catalog_open_hook']);}
                return $context===null?\fopen($filename,$mode,$include):\fopen($filename,$mode,$include,$context);
            }
        }
        namespace {
        CHILD;
        $code.='require '.$bootstrap.';require '.$fixture.';';
        $code.=<<<'CHILD'
            $f=new Tests\Support\StoreCatalogPublicationFixture();
            try {
                $link=$f->managedUploads();$leaf=$f->photoPath();$bytes=file_get_contents($leaf);$mutated=false;$fault=$argv[1];
                $GLOBALS['catalog_open_leaf']=$leaf;
                $GLOBALS['catalog_open_hook']=static function()use($f,$link,$leaf,$bytes,$fault,&$mutated):void {
                    if ($fault==='root') {
                        $target=$f->root.'/replacement-uploads';mkdir($target,0700);mkdir($target.'/service-10',0700);file_put_contents($target.'/service-10/photo-500.png',$bytes);
                        if(!unlink($link)||!symlink($target,$link))throw new RuntimeException('Synthetic root swap failed.');
                    } elseif ($fault==='directory') {
                        $directory=dirname($leaf);if(!rename($directory,$directory.'-original'))throw new RuntimeException('Synthetic directory swap failed.');mkdir($directory,0700);file_put_contents($leaf,$bytes);
                    } else {
                        if(!rename($leaf,$leaf.'.original'))throw new RuntimeException('Synthetic file swap failed.');file_put_contents($leaf,$bytes);
                    }
                    $mutated=true;
                };
                $rejected=false;try{$f->review();}catch(App\Services\StoreCatalogPublicationValidation){$rejected=true;}
                echo json_encode(['mutated'=>$mutated,'rejected'=>$rejected,'publications'=>count($f->rows('store_catalog_publications')),'media'=>count($f->rows('store_catalog_publication_media')),'audit'=>count($f->rows('audit_logs'))],JSON_THROW_ON_ERROR);
            } finally {$f->close();}
        }
        CHILD;
        foreach(['root','directory','file']as$fault){$process=proc_open([PHP_BINARY,'-r',$code,$fault],[['pipe','r'],['pipe','w'],['pipe','w']],$pipes);test_assert_true(is_resource($process));fclose($pipes[0]);$output=stream_get_contents($pipes[1]);$errors=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);test_assert_same(0,proc_close($process));test_assert_same('',$errors);test_assert_same(['mutated'=>true,'rejected'=>true,'publications'=>0,'media'=>0,'audit'=>0],json_decode($output,true,8,JSON_THROW_ON_ERROR));}
    },
    'Store catalog private reviewed media is fingerprint bound current and read-only' => static function():void{
        $f=new StoreCatalogPublicationFixture();try{$r=$f->review();$photo=$r['snapshot']['products'][0]['photo'];$before=store_catalog_test_state($f);$media=$f->service()->reviewMedia(1,10,1,[100],0,$r['fingerprint'],$photo['sha256'],$photo['extension']);test_assert_same(file_get_contents($f->photoPath()),$media['bytes']);test_assert_true($before===store_catalog_test_state($f));
            test_assert_throws(fn()=>$f->service()->reviewMedia(2,10,2,[100],0,$r['fingerprint'],$photo['sha256'],$photo['extension']),DomainException::class);
            file_put_contents($f->photoPath(),$media['bytes'].'changed');test_assert_throws(fn()=>$f->service()->reviewMedia(1,10,1,[100],0,$r['fingerprint'],$photo['sha256'],$photo['extension']),StoreCatalogPublicationConflict::class);test_assert_true($before===store_catalog_test_state($f));
        }finally{$f->close();}
    },
    'Store catalog reviewed product option and image changes reject stale publication without replacing approved data' => static function():void{
        foreach(['product','option','photo']as$change){$f=new StoreCatalogPublicationFixture();try{$r=$f->review();$before=store_catalog_test_state($f);
            if($change==='product'){$f->pdo->exec("UPDATE website_store_products SET name='Changed product',revision=2 WHERE id=100");}elseif($change==='option'){$f->pdo->exec("UPDATE website_store_variants SET name='Changed option',revision=2 WHERE id=200");}else{file_put_contents($f->photoPath(),file_get_contents($f->photoPath()).'changed');}
            test_assert_throws(fn()=>$f->service()->publish(1,10,1,[100],0,$r['fingerprint'],true),StoreCatalogPublicationConflict::class);test_assert_true($before===store_catalog_test_state($f));
        }finally{$f->close();}}
    },
    'Store catalog rejects unsafe corrupt oversized and excessive-dimension photos without copying bytes to publication storage' => static function():void{
        foreach(['corrupt','oversize','dimension','pixels','symlink','hard-link','directory-link','path']as$fault){$f=new StoreCatalogPublicationFixture();try{$path=$f->photoPath();$bytes=file_get_contents($path);
            if($fault==='corrupt'){file_put_contents($path,'not an image');}elseif($fault==='oversize'){file_put_contents($path,$bytes.str_repeat('x',2097153-strlen($bytes)));}elseif($fault==='dimension'){file_put_contents($path,substr_replace($bytes,pack('N',8193),16,4));}elseif($fault==='pixels'){file_put_contents($path,substr_replace($bytes,pack('NN',8192,8192),16,8));}elseif($fault==='symlink'){rename($path,$path.'.real');symlink($path.'.real',$path);}elseif($fault==='hard-link'){test_assert_true(link($path,$path.'.shared'));}elseif($fault==='directory-link'){$directory=dirname($path);rename($directory,$directory.'-real');symlink($directory.'-real',$directory);}else{$f->pdo->exec("UPDATE website_assets SET public_path='/uploads/service-11/foreign.png' WHERE id=500");}
            if(in_array($fault,['dimension','pixels'],true)){test_assert_true(\App\Services\BlogReleaseMedia::validImage(file_get_contents($path),'png'));}
            test_assert_throws(fn()=>$f->review(),InvalidArgumentException::class);test_assert_same([],$f->rows('store_catalog_publication_media'));test_assert_same([],$f->rows('store_catalog_publications'));test_assert_same([],$f->rows('audit_logs'));
        }finally{$f->close();}}
    },
    'Store catalog aggregates distinct image bytes and rejects over-budget review without partial public approval' => static function():void{
        $f=new StoreCatalogPublicationFixture();try{$ids=[];$base=base64_decode(StoreCatalogPublicationFixture::PNG,true);for($n=0;$n<9;++$n){$product=300+$n;$asset=600+$n;$f->insertProduct($product);$f->photo($asset);file_put_contents($f->photoPath($asset),$base.str_repeat(chr(65+$n),2097152-strlen($base)));$q=$f->pdo->prepare('UPDATE website_store_products SET image_asset_id=?,image_alt_text=\'\' WHERE id=?');$q->execute([$asset,$product]);$ids[]=$product;}
            test_assert_throws(fn()=>$f->review($ids),InvalidArgumentException::class);test_assert_same([],$f->rows('store_catalog_publication_media'));test_assert_same([],$f->rows('store_catalog_publications'));test_assert_count(8,$f->review(array_slice($ids,0,8))['snapshot']['products']);
        }finally{$f->close();}
    },
    'Store catalog fresh customer roles direct sessions current ownership and eligibility fence all mutations and public reads' => static function():void{
        foreach(['UPDATE users SET is_active=0 WHERE id=1','DELETE FROM user_roles WHERE user_id=1','INSERT INTO user_roles VALUES(1,2)','INSERT INTO user_roles VALUES(1,3)','UPDATE users SET customer_id=2 WHERE id=1','UPDATE services SET customer_id=2 WHERE id=10','UPDATE websites SET builder_enrolled=0 WHERE id=20']as$sql){$f=new StoreCatalogPublicationFixture();try{$r=$f->review();$before=store_catalog_test_state($f);$f->pdo->exec($sql);test_assert_throws(fn()=>$f->service()->publish(1,10,1,[100],0,$r['fingerprint'],true),DomainException::class);test_assert_true($before===store_catalog_test_state($f));}finally{$f->close();}}
        $f=new StoreCatalogPublicationFixture();try{foreach(['customer_support_session','admin_customer_preview']as$key){$_SESSION[$key]=[];test_assert_throws(fn()=>$f->review(),DomainException::class);unset($_SESSION[$key]);}foreach([3,4,5]as$actor){test_assert_throws(fn()=>$f->service()->workspace(1,10,$actor),DomainException::class);}}finally{$f->close();}
    },
    'Store catalog held and de-enrolled owners can withdraw exact bound publication while public catalog and photos fail closed' => static function():void{
        foreach(["UPDATE services SET status='suspended' WHERE id=10",'UPDATE services SET parent_hold_service_id=11 WHERE id=10','UPDATE websites SET builder_enrolled=0 WHERE id=20']as$sql){$f=new StoreCatalogPublicationFixture();try{$p=$f->publish();$r=$f->service()->publicCatalog($p['key']);$photo=$r['snapshot']['products'][0]['photo'];$f->pdo->exec($sql);test_assert_same(null,$f->service()->publicCatalog($p['key']));test_assert_same(null,$f->service()->publicMedia($p['key'],$photo['sha256'],$photo['extension']));$w=$f->service()->workspace(1,10,1);test_assert_same(false,$w['canPublish']);$withdrawn=$f->service()->withdraw(1,10,1,1,true);test_assert_same('withdrawn',$withdrawn['state']);test_assert_same([],$f->rows('store_catalog_publication_media'));}finally{$f->close();}}
    },
    'Store catalog audit and media failures atomically roll back snapshot bytes selection and outcome' => static function():void{
        foreach(['audit_logs','store_catalog_publication_media']as$table){$f=new StoreCatalogPublicationFixture();try{$r=$f->review();$before=store_catalog_test_state($f);$f->pdo->exec("CREATE TRIGGER deny_catalog_write BEFORE INSERT ON ".$table." BEGIN SELECT RAISE(ABORT,'Synthetic write fault'); END");test_assert_throws(fn()=>$f->service()->publish(1,10,1,[100],0,$r['fingerprint'],true),PDOException::class);test_assert_true($before===store_catalog_test_state($f));test_assert_true(!$f->pdo->inTransaction());}finally{$f->close();}}
    },
    'Store catalog stored media drift cannot be accepted as a successful replay and snapshot privacy keys fail closed' => static function():void{
        $f=new StoreCatalogPublicationFixture();try{$r=$f->review();$p=$f->service()->publish(1,10,1,[100],0,$r['fingerprint'],true);$photo=$r['snapshot']['products'][0]['photo'];$f->pdo->exec('DELETE FROM store_catalog_publication_media');$before=store_catalog_test_state($f);test_assert_same(null,$f->service()->publicMedia($p['key'],$photo['sha256'],$photo['extension']));test_assert_throws(fn()=>$f->service()->publish(1,10,1,[100],0,$r['fingerprint'],true),StoreCatalogPublicationConflict::class);test_assert_true($before===store_catalog_test_state($f));
            $snapshot=$r['snapshot'];$snapshot['products'][0]['sku']='Not approved';$json=json_encode($snapshot,JSON_THROW_ON_ERROR);$q=$f->pdo->prepare('UPDATE store_catalog_publications SET snapshot_json=?,snapshot_sha256=?');$q->execute([$json,hash('sha256',$json)]);test_assert_same(null,$f->service()->publicCatalog($p['key']));
        }finally{$f->close();}
    },
    'Store catalog unconfirmed commit yields no false receipt and only bound authorized replay avoids duplicate media and audit' => static function():void{
        foreach(['before','after']as$fault){$f=new StoreCatalogPublicationFixture();try{$r=$f->review();$before=store_catalog_test_state($f);test_assert_true($f->pdo instanceof StoreCatalogPublicationPdo);$f->pdo->commitFault=$fault;test_assert_throws(fn()=>$f->service()->publish(1,10,1,[100],0,$r['fingerprint'],true),RuntimeException::class);test_assert_true(!$f->pdo->inTransaction());if($fault==='before'){test_assert_true($before===store_catalog_test_state($f));}else{$saved=store_catalog_test_state($f);$receipt=$f->service()->publish(1,10,1,[100],0,$r['fingerprint'],true);test_assert_same(1,$receipt['revision']);test_assert_true($saved===store_catalog_test_state($f));}}finally{$f->close();}}
    },
];
