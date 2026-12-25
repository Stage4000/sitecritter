<?php

declare(strict_types=1);

use Tests\Support\StoreCatalogPublicationFixture;
require_once dirname(__DIR__).'/Support/StoreCatalogPublicationFixture.php';
function public_store_catalog_assert_private(string $body):void{
    foreach(['PRIVATE','/uploads/','/services/','/admin','/login','owner@example.invalid','_csrf','name="fingerprint"','<script','cdn.jsdelivr.net','stock_quantity','low_stock_threshold','original_name','stored_name']as$marker){test_assert_true(!str_contains($body,$marker),'Unapproved private or app context appeared in anonymous catalog output.');}
}
return[
    'Anonymous Store catalog routes render approved products exact prices complete options and immutable photo links without app context' => static function():void{
        $f=new StoreCatalogPublicationFixture();try{$p=$f->publish([100,101,102]);$key=$p['key'];$photo=$f->service()->publicCatalog($key)['snapshot']['products'][0]['photo'];$f->actor=null;$before=[$f->rows('store_catalog_publications'),$f->rows('store_catalog_publication_media'),$f->rows('audit_logs')];
            foreach(['/store/'.$key,'/store/'.$key.'/products/100','/store/'.$key.'/products/101','/store/'.$key.'/products/102']as$path){[$status,$headers,$body]=$f->dispatch('GET',$path);test_assert_same(200,$status);test_assert_true(str_starts_with(strtolower($body),'<!doctype html>'));test_assert_true(str_contains($body,'Catalog &lt;studio&gt;'));test_assert_true(str_contains($body,'Online ordering is unavailable'));test_assert_true(str_contains($headers['Cache-Control'],'no-store'));test_assert_true(str_contains($headers['Content-Security-Policy'],"default-src 'none'"));test_assert_true(str_contains($headers['Content-Security-Policy'],"img-src 'self'"));test_assert_same((string)strlen($body),$headers['Content-Length']);public_store_catalog_assert_private($body);}
            [$status,,$body]=$f->dispatch('GET','/store/'.$key.'/products/100');foreach(range(200,230)as$id){test_assert_true(str_contains($body,'Option &lt;'.$id.'&gt;'));}test_assert_true(str_contains($body,'alt="Authored &lt;bowl&gt; photo"'));test_assert_true(str_contains($body,'/store/'.$key.'/media/'.$photo['sha256'].'.png'));
            test_assert_true(str_contains($f->dispatch('GET','/store/'.$key.'/products/101')[2],'0.00'));test_assert_true(str_contains($f->dispatch('GET','/store/'.$key.'/products/101')[2],'alt=""'));
            test_assert_true(str_contains($f->dispatch('GET','/store/'.$key.'/products/102')[2],'99999999.99'));
            test_assert_same(0,$f->identityRefreshes);test_assert_true($before===[$f->rows('store_catalog_publications'),$f->rows('store_catalog_publication_media'),$f->rows('audit_logs')]);
        }finally{$f->close();}
    },
    'Anonymous Store catalog HTML and binary photo HEAD preserve GET status headers and length without response bodies' => static function():void{
        $f=new StoreCatalogPublicationFixture();try{$p=$f->publish();$key=$p['key'];$photo=$f->service()->publicCatalog($key)['snapshot']['products'][0]['photo'];$f->actor=null;$media='/store/'.$key.'/media/'.$photo['sha256'].'.png';
            foreach(['/store/'.$key,'/store/'.$key.'/products/100',$media,'/store/'.$key.'/products/101','/store/'.str_repeat('f',32)]as$path){[$get,$headers,$body]=$f->dispatch('GET',$path);[$head,$headHeaders,$empty]=$f->dispatch('HEAD',$path);test_assert_same($get,$head);test_assert_same($headers,$headHeaders);test_assert_same('',$empty);test_assert_same((string)strlen($body),$headers['Content-Length']);}
            [$status,$headers,$body]=$f->dispatch('GET',$media);test_assert_same(200,$status);test_assert_same(file_get_contents($f->photoPath()),$body);test_assert_same('image/png',$headers['Content-Type']);test_assert_same('inline; filename="product-photo.png"',$headers['Content-Disposition']);test_assert_true(!str_contains($headers['Content-Disposition'],'PRIVATE'));
        }finally{$f->close();}
    },
    'Anonymous Store catalog search and twelve-item pagination use only approved product and option names with native persistent navigation' => static function():void{
        $f=new StoreCatalogPublicationFixture();try{$ids=[100,101,102];for($id=300;$id<313;++$id){$f->insertProduct($id);$ids[]=$id;}$p=$f->publish($ids);$base='/store/'.$p['key'];$f->actor=null;$pages=[];
            foreach([1,2]as$page){[$status,,$body]=$f->dispatch('GET',$base,[],['page'=>(string)$page]);test_assert_same(200,$status);preg_match_all('#href="/store/'.$p['key'].'/products/([1-9][0-9]*)(?:\?[^\"]*)?"#',$body,$links);$pages[$page]=array_values(array_unique(array_map('intval',$links[1])));test_assert_count($page===1?12:4,$pages[$page]);test_assert_true(str_contains($body,'method="get"'));public_store_catalog_assert_private($body);}
            $found=array_merge($pages[1],$pages[2]);sort($found);test_assert_same($ids,$found);test_assert_same([],array_values(array_intersect($pages[1],$pages[2])));
            [$status,,$body]=$f->dispatch('GET',$base,[],['q'=>'Catalog item 312']);test_assert_same(200,$status);test_assert_true(str_contains($body,'products/312'));test_assert_true(!str_contains($body,'products/300'));test_assert_true(str_contains($body,'value="Catalog item 312"'));
            [$status,,$body]=$f->dispatch('GET',$base,[],['q'=>'%']);test_assert_same(200,$status);test_assert_true(!str_contains($body,'/products/'));
            foreach([['q'=>['x']],['q'=>"x\ny"],['q'=>str_repeat('x',121)],['page'=>'01'],['page'=>'6'],['page'=>['1']]]as$query){[$status,$headers,$body]=$f->dispatch('GET',$base,[],$query);test_assert_same(422,$status);test_assert_true(str_contains($headers['Cache-Control'],'no-store'));public_store_catalog_assert_private($body);}
        }finally{$f->close();}
    },
    'Public Store search finds only frozen approved option names and does not multiply products with several matches' => static function (): void {
        $f=new StoreCatalogPublicationFixture();
        try {
            $p=$f->publish([100,101]);
            $base='/store/'.$p['key'];
            $f->actor=null;
            $reads=[$f->rows('store_catalog_publications'),$f->rows('audit_logs')];
            $search=static fn(string $q): array => $f->dispatch('GET',$base,[],['q'=>$q]);
            [$status,,$body]=$search('oPtIoN <20');
            test_assert_same(200,$status);
            test_assert_true(str_contains($body,'1 product matching your search'));
            test_assert_same(1,substr_count($body,'/products/100?'));
            test_assert_true(str_contains($body,'Matching option: Option &lt;200&gt;'));
            test_assert_true(!str_contains($body,'/products/101'));
            public_store_catalog_assert_private($body);
            [$status,,$body]=$search('<225>');
            test_assert_same(200,$status);
            test_assert_true(str_contains($body,'Matching option: Option &lt;225&gt;'));
            // Unavailable options and private changes should not expand the anonymous result set.
            $f->pdo->exec("UPDATE website_store_variants SET name='Unpublished replacement' WHERE id=225");
            foreach (['Unpublished replacement','UNAVAILABLE_OPTION','%','<20> <21>'] as $unknown) {
                [$status,,$body]=$search($unknown);
                test_assert_same(200,$status);
                test_assert_true(str_contains($body,'No matching products'));
                test_assert_true(!str_contains($body,'/products/100'));
            }
            test_assert_true(str_contains($search('<225>')[2],'Matching option: Option &lt;225&gt;'));
            test_assert_same($reads,[$f->rows('store_catalog_publications'),$f->rows('audit_logs')]);
            test_assert_same(0,$f->identityRefreshes);
        } finally {$f->close();}
    },
    'Catalog estimate controls are confined to the visible published page and carry its revision' => static function (): void {
        $f = new StoreCatalogPublicationFixture();
        try {
            $ids = [100, 101, 102];
            foreach (range(300, 312) as $id) {
                $f->insertProduct($id);
                $ids[] = $id;
            }
            $publication = $f->publish($ids);
            $path = '/store/' . $publication['key'];
            $version = (string) $f->service()->publicCatalog($publication['key'])['publication']['revision'];
            $f->actor = null;
            foreach (['1' => 12, '2' => 4] as $page => $count) {
                [$status, , $body] = $f->dispatch('GET', $path, [], ['page' => (string) $page, 'sort' => 'price-high']);
                test_assert_same(200, $status);
                test_assert_true(str_contains($body, 'method="get" action="' . $path . '/list"'));
                test_assert_true(str_contains($body, 'name="version" value="' . $version . '"'));
                preg_match_all('#href="' . $path . '/products/(\d+)#', $body, $links);
                preg_match_all('/name="qty\[(\d+)\]"/', $body, $quantities);
                test_assert_same($count, count($quantities[1]));
                test_assert_same($links[1], $quantities[1]);
                public_store_catalog_assert_private($body);
            }
            [$status, , $body] = $f->dispatch('GET', $path, [], ['q' => 'missing']);
            test_assert_same(200, $status);
            test_assert_true(!str_contains($body, 'id="results-plan"'));
            test_assert_same(0, $f->identityRefreshes);
        } finally {
            $f->close();
        }
    },
    'Anonymous Store catalog denies unselected foreign malformed and unknown product or media paths and ignores caller scope aliases' => static function():void{
        $f=new StoreCatalogPublicationFixture();try{$p=$f->publish();$base='/store/'.$p['key'];$photo=$f->service()->publicCatalog($p['key'])['snapshot']['products'][0]['photo'];$f->actor=null;
            foreach([$base.'/products/101',$base.'/products/104',$base.'/products/105',$base.'/products/0100',$base.'/products/+100',$base.'/products/9223372036854775808',$base.'/media/'.str_repeat('0',64).'.png',$base.'/media/'.$photo['sha256'].'.jpg',$base.'/media/'.$photo['sha256'].'.PNG','/store/'.strtoupper('a'.substr($p['key'],1))]as$path){[$status,$headers,$body]=$f->dispatch('GET',$path,[],['customer'=>1,'service'=>10,'productId'=>100]);test_assert_same(404,$status);test_assert_true(str_contains($headers['Cache-Control'],'no-store'));public_store_catalog_assert_private($body);}
            [$status,,$body]=$f->dispatch('GET',$base.'/products/100',[],['customer'=>2,'service'=>12,'productId'=>105,'preview'=>'1']);test_assert_same(200,$status);public_store_catalog_assert_private($body);
        }finally{$f->close();}
    },
    'Anonymous Store catalog approved image bytes survive private edits and deletion but withdrawal immediately denies every catalog resource' => static function():void{
        $f=new StoreCatalogPublicationFixture();try{$p=$f->publish();$base='/store/'.$p['key'];$photo=$f->service()->publicCatalog($p['key'])['snapshot']['products'][0]['photo'];$media=$base.'/media/'.$photo['sha256'].'.png';$f->actor=null;$approved=$f->dispatch('GET',$base.'/products/100');$bytes=$f->dispatch('GET',$media);
            $f->pdo->exec("UPDATE website_store_products SET name='Private edit',revision=2 WHERE id=100");unlink($f->photoPath());test_assert_same($approved,$f->dispatch('GET',$base.'/products/100'));test_assert_same($bytes,$f->dispatch('GET',$media));
            $f->service()->withdraw(1,10,1,1,true);foreach([$base,$base.'/products/100',$media]as$path){test_assert_same(404,$f->dispatch('GET',$path)[0]);test_assert_same(404,$f->dispatch('HEAD',$path)[0]);test_assert_same('',$f->dispatch('HEAD',$path)[2]);}
        }finally{$f->close();}
    },
    'Anonymous Store catalog and media corruption outages holds and ownership drift fail closed with generic private diagnostics' => static function():void{
        foreach(['UPDATE services SET customer_id=2 WHERE id=10',"UPDATE services SET status='suspended' WHERE id=10",'UPDATE services SET parent_hold_service_id=11 WHERE id=10','UPDATE websites SET builder_enrolled=0 WHERE id=20']as$sql){$f=new StoreCatalogPublicationFixture();try{$p=$f->publish();$photo=$f->service()->publicCatalog($p['key'])['snapshot']['products'][0]['photo'];$f->actor=null;$f->pdo->exec($sql);test_assert_same(404,$f->dispatch('GET','/store/'.$p['key'])[0]);test_assert_same(404,$f->dispatch('GET','/store/'.$p['key'].'/media/'.$photo['sha256'].'.png')[0]);}finally{$f->close();}}
        $f=new StoreCatalogPublicationFixture();try{$p=$f->publish();$photo=$f->service()->publicCatalog($p['key'])['snapshot']['products'][0]['photo'];$f->actor=null;$f->pdo->exec("UPDATE store_catalog_publication_media SET content='PRIVATE_CORRUPT_MEDIA'");[$status,,$body]=$f->dispatch('GET','/store/'.$p['key'].'/media/'.$photo['sha256'].'.png');test_assert_same(404,$status);public_store_catalog_assert_private($body);
            $f->pdo->exec("UPDATE store_catalog_publications SET snapshot_json='PRIVATE_CORRUPT_JSON'");test_assert_same(404,$f->dispatch('GET','/store/'.$p['key'])[0]);$f->pdo->exec('DROP TABLE store_catalog_publication_media;DROP TABLE store_catalog_publications');[$status,,$body]=$f->dispatch('GET','/store/'.$p['key']);test_assert_same(503,$status);public_store_catalog_assert_private($body);test_assert_true(!str_contains($body,'SQLSTATE'));
        }finally{$f->close();}
    },
];
