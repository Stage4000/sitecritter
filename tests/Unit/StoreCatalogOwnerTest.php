<?php

declare(strict_types=1);

use Tests\Support\StoreCatalogPublicationFixture;
use Tests\Support\StoreCatalogPublicationPdo;

require_once dirname(__DIR__).'/Support/StoreCatalogPublicationFixture.php';

function catalog_owner_xpath(string $html):DOMXPath
{
    $dom=new DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8">'.$html);return new DOMXPath($dom);
}
/** @return array<string,mixed> */
function catalog_owner_post(array $fields=[]):array {return $fields+['_csrf'=>'store-catalog-publication-fixture','expected_revision'=>'0'];}
/** @return array<mixed> */
function catalog_owner_state(StoreCatalogPublicationFixture $f):array
{
    return [$f->rows('store_catalog_publications'),$f->rows('store_catalog_publication_media'),$f->rows('audit_logs')];
}
/** @return array{int,array<mixed>,string} */
function catalog_owner_link(StoreCatalogPublicationFixture $f,string $url,string $method='GET'):array
{
    $parts=parse_url($url);parse_str($parts['query']??'',$query);return $f->dispatch($method,$parts['path'],[],$query);
}
/** @return array{string,string} */
function catalog_owner_review(StoreCatalogPublicationFixture $f,array $ids=['100']):array
{
    [$status,,$html]=$f->dispatch('POST','/services/10/store/publication',catalog_owner_post(['action'=>'review','selected'=>$ids,'q'=>'Hand','before'=>'250']));
    test_assert_same(200,$status);
    return [$html,catalog_owner_xpath($html)->query('//input[@name="fingerprint"]')->item(0)->getAttribute('value')];
}

return [
    'catalog chooser retains native checked products across name search older pages and explicit removal without writes'=>static function():void {
        $f=new StoreCatalogPublicationFixture();
        try {
            $before=catalog_owner_state($f);
            [$status,,$html]=$f->dispatch('GET','/services/10/store/publication');test_assert_same(200,$status);
            test_assert_same(0,catalog_owner_xpath($html)->query('//input[@name="checked[]" and @value="103"]')->length);
            for($id=300;$id<327;$id++) {$f->insertProduct($id);}
            [$status,,$html]=$f->dispatch('GET','/services/10/store/publication');
            $cursor=catalog_owner_xpath($html)->query('//input[@name="next_before"]')->item(0)->getAttribute('value');
            [$status,,$html]=$f->dispatch('POST','/services/10/store/publication',catalog_owner_post([
                'action'=>'older','visible'=>['326'],'checked'=>['326'],'next_before'=>$cursor,
            ]));
            test_assert_same(200,$status);test_assert_same(1,catalog_owner_xpath($html)->query('//input[@name="selected[]" and @value="326"]')->length);
            [$status,,$html]=$f->dispatch('POST','/services/10/store/publication',catalog_owner_post([
                'action'=>'browse','selected'=>['326'],'visible'=>['100'],'checked'=>['100'],'q'=>'Hand',
            ]));
            test_assert_same(200,$status);test_assert_same(2,catalog_owner_xpath($html)->query('//input[@name="selected[]"]')->length);
            [$status,,$html]=$f->dispatch('POST','/services/10/store/publication',catalog_owner_post([
                'action'=>'browse','selected'=>['100','326'],'visible'=>['100'],'checked'=>['100'],'remove'=>['326'],
            ]));
            test_assert_same(200,$status);test_assert_same(1,catalog_owner_xpath($html)->query('//input[@name="selected[]" and @value="100"]')->length);
            test_assert_same($before,catalog_owner_state($f));
        } finally {$f->close();}
    },
    'review shows all available options exact zero and maximum prices authored alt and private photo URLs'=>static function():void {
        $f=new StoreCatalogPublicationFixture();
        try {
            [$html]=catalog_owner_review($f,['100','101','102']);$x=catalog_owner_xpath($html);
            test_assert_true(str_contains($html,'0.00 USD'));test_assert_true(str_contains($html,'99999999.99 USD'));
            test_assert_same(31,$x->query('//ul[contains(@class,"catalog-review-options")]/li')->length);
            test_assert_true(str_contains($html,'Authored &lt;bowl&gt; photo'));
            test_assert_same(1,$x->query('//img[@alt=""]')->length);
            test_assert_true(!str_contains($html,'PRIVATE_UNAVAILABLE_OPTION'));test_assert_true(!str_contains($html,'PRIVATE_LIBRARY_ALT'));
            test_assert_true(!str_contains($html,'PRIVATE_OPTION_SKU'));test_assert_true(!str_contains($html,'PRIVATE_QUOTE_CUSTOMER_PROVIDER_DATA'));
            test_assert_true(str_contains($html,'https://panel.example.invalid/store/'));
            foreach($x->query('//img') as $image) {test_assert_true(str_starts_with($image->getAttribute('src'),'/services/10/store/publication/preview/media/'));}
            test_assert_same('private',$f->rows('store_catalog_publications')[0]['state']);test_assert_same([],$f->rows('store_catalog_publication_media'));
        } finally {$f->close();}
    },
    'private catalog search and product links retain reviewed selection independently from chooser query and serve real photo GET HEAD'=>static function():void {
        $f=new StoreCatalogPublicationFixture();
        try {
            [$html]=catalog_owner_review($f,['100','101','102']);$before=catalog_owner_state($f);
            $preview=catalog_owner_xpath($html)->query('//a[contains(.,"Open private catalog preview")]')->item(0)->getAttribute('href');
            [$status,$headers,$html]=catalog_owner_link($f,$preview);test_assert_same(200,$status);test_assert_same('private, no-store, max-age=0',$headers['Cache-Control']);
            $x=catalog_owner_xpath($html);$query=[];
            foreach($x->query('//form//input[@type="hidden"]') as $field) {
                $name=$field->getAttribute('name');$value=$field->getAttribute('value');
                if(str_ends_with($name,'[]')) {$query[substr($name,0,-2)][]=$value;}else{$query[$name]=$value;}
            }
            $query['q']='<bowl>';$query['page']='1';
            [$status,,$html]=$f->dispatch('GET','/services/10/store/publication/preview',[],$query);test_assert_same(200,$status);
            test_assert_true(str_contains($html,'1 product matching your search'));
            test_assert_same('Hand',$query['selection_q']);test_assert_same('250',$query['selection_before']);test_assert_same(3,count($query['selected']));
            $x=catalog_owner_xpath($html);$product=$x->query('//a[contains(@href,"screen=product")]')->item(0)->getAttribute('href');
            [$status,,$html]=catalog_owner_link($f,$product);test_assert_same(200,$status);
            $x=catalog_owner_xpath($html);test_assert_same(31,$x->query('//ul[@aria-label="Published options"]/li')->length);
            $photo=$x->query('//img')->item(0)->getAttribute('src');
            [$status,$headers,$bytes]=catalog_owner_link($f,$photo);test_assert_same(200,$status);test_assert_same('image/png',$headers['Content-Type']);
            test_assert_same(hash_file('sha256',$f->photoPath()),hash('sha256',$bytes));
            [$status,$head,$empty]=catalog_owner_link($f,$photo,'HEAD');test_assert_same(200,$status);test_assert_same('',$empty);test_assert_same((string)strlen($bytes),$head['Content-Length']);
            test_assert_same($before,catalog_owner_state($f));
        } finally {$f->close();}
    },
    'query mutation fields cannot prepare or publish and stale source returns retained paused selection with original return context'=>static function():void {
        $f=new StoreCatalogPublicationFixture();
        try {
            [$status]=$f->dispatch('POST','/services/10/store/publication',[],catalog_owner_post(['action'=>'review','selected'=>['100']]));test_assert_same(403,$status);test_assert_same([], $f->rows('store_catalog_publications'));
            [$status]=$f->dispatch('GET','/services/10/store/publication',[],['action'=>'review','selected'=>['100']]);test_assert_same(200,$status);test_assert_same([], $f->rows('store_catalog_publications'));
            [$html,$fingerprint]=catalog_owner_review($f);
            $x=catalog_owner_xpath($html);test_assert_same(1,$x->query('//input[@name="q" and @value="Hand"]')->length);
            $f->pdo->exec("UPDATE website_store_products SET description='Changed privately',revision=revision+1 WHERE id=100");
            [$status,,$html]=$f->dispatch('POST','/services/10/store/publication',catalog_owner_post([
                'action'=>'publish','selected'=>['100'],'fingerprint'=>$fingerprint,'confirm_publish'=>'1','q'=>'Hand','before'=>'250',
            ]));
            test_assert_same(409,$status);$x=catalog_owner_xpath($html);
            test_assert_same(1,$x->query('//input[@name="selected[]" and @value="100"]')->length);
            test_assert_same(1,$x->query('//button[@value="review" and @disabled]')->length);
            test_assert_true(str_contains($html,'q=Hand&amp;before=250'));test_assert_same('private',$f->rows('store_catalog_publications')[0]['state']);
        } finally {$f->close();}
    },
    'unknown committed catalog publication pauses retry while preserving observed public truth and selected IDs'=>static function():void {
        $f=new StoreCatalogPublicationFixture();
        try {
            [,$fingerprint]=catalog_owner_review($f);
            if(!$f->pdo instanceof StoreCatalogPublicationPdo) {throw new RuntimeException('Expected outcome-capable fixture.');}
            $f->pdo->commitFault='after';
            [$status,,$html]=$f->dispatch('POST','/services/10/store/publication',catalog_owner_post([
                'action'=>'publish','selected'=>['100'],'fingerprint'=>$fingerprint,'confirm_publish'=>'1',
            ]));
            test_assert_same(503,$status);test_assert_same('published',$f->rows('store_catalog_publications')[0]['state']);
            test_assert_same(1,count($f->rows('store_catalog_publication_media')));
            test_assert_same(1,catalog_owner_xpath($html)->query('//button[@value="review" and @disabled]')->length);
            test_assert_true(str_contains($html,'outcome could not be confirmed'));test_assert_true(!str_contains($html,'Synthetic unconfirmed'));
        } finally {$f->close();}
    },
    'typed photo validation explains a correctable source failure and held or de-enrolled owners retain withdrawal'=>static function():void {
        $f=new StoreCatalogPublicationFixture();
        try {
            unlink($f->photoPath());
            [$status,,$html]=$f->dispatch('POST','/services/10/store/publication',catalog_owner_post(['action'=>'review','selected'=>['100']]));
            test_assert_same(422,$status);test_assert_true(str_contains($html,'A selected product photo is unavailable.'));
            test_assert_same([], $f->rows('store_catalog_publications'));
            $f->pdo->exec("UPDATE website_store_products SET image_asset_id=NULL,image_alt_text='',revision=revision+1 WHERE id=100");
            $f->publish();$f->pdo->exec("UPDATE services SET status='suspended' WHERE id=10");
            [$status,,$html]=$f->dispatch('GET','/services/10/store/publication');test_assert_same(200,$status);test_assert_true(str_contains($html,'paused'));
            $f->pdo->exec('UPDATE websites SET builder_enrolled=0 WHERE id=20');
            [$status,,$html]=$f->dispatch('GET','/services/10/store/publication');test_assert_same(200,$status);
            test_assert_same(0,catalog_owner_xpath($html)->query('//input[@name="checked[]"]')->length);
            test_assert_same(0,catalog_owner_xpath($html)->query('//nav[@aria-label="Store navigation"]')->length);
            [$status]=$f->dispatch('POST','/services/10/store/publication',catalog_owner_post(['action'=>'withdraw','expected_revision'=>'1','confirm_withdraw'=>'1']));
            test_assert_same(303,$status);test_assert_same('withdrawn',$f->rows('store_catalog_publications')[0]['state']);
        } finally {$f->close();}
    },
];
