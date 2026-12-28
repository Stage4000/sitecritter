<?php

declare(strict_types=1);

use App\Services\AdminCatalogDraft;
use App\Services\CatalogService;
use Tests\Support\AdminCatalogFixture;

require_once dirname(__DIR__).'/Support/AdminCatalogFixture.php';

function admin_catalog_xpath(string $html): DOMXPath
{
    $dom=new DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8">'.$html);return new DOMXPath($dom);
}

return [
    'catalog records precede deliberate native creation and saved protections remain present' => static function (): void {
        $f=new AdminCatalogFixture();try {
            $products=$f->send('GET','/admin/products');$templates=$f->send('GET','/admin/templates');
            test_assert_same(200,$products['status']);test_assert_same(200,$templates['status']);
            test_assert_true(strpos($products['body'],'id="catalog-plans-title"')<strpos($products['body'],'id="add-product"'));
            test_assert_true(strpos($templates['body'],'id="template-library-title"')<strpos($templates['body'],'id="add-template"'));
            foreach([$products,$templates] as $r){$x=admin_catalog_xpath($r['body']);test_assert_same(0,$x->query('//details[.//h2[starts-with(@id,"add-")]][@open]')->length);}
            $x=admin_catalog_xpath($products['body']);test_assert_same(3,$x->query('//form[@action="/admin/products"]')->length);
            test_assert_same(1,$x->query('//form[@action="/admin/products/1/edit"]//input[@name="edit_version"]')->length);
            test_assert_same(1,$x->query('//form[@action="/admin/products/1/remove-from-sale"]//input[@name="confirm_remove" and @required]')->length);
            test_assert_true(str_contains($products['body'],'Existing subscription prices and billing terms are unchanged.'));
        }finally{$f->close();}
    },
    'rejected product price retains exact editable text and unchecked flags without catalog writes' => static function (): void {
        $f=new AdminCatalogFixture();try {
            $before=$f->state();$input=array_replace(AdminCatalogFixture::product(),['product_name'=>'Draft <script>offer</script>','price_monthly'=>'1e2']);unset($input['builder_enabled']);
            $r=$f->send('POST','/admin/products',$input);test_assert_same(422,$r['status']);test_assert_same($before,$r['state']);
            test_assert_same('private, no-store, max-age=0',$r['headers']['Cache-Control']);
            $x=admin_catalog_xpath($r['body']);$price=$x->query('//input[@id="product-website_hosting-price"]')->item(0);
            test_assert_same('text',$price->getAttribute('type'));test_assert_same('1e2',$price->getAttribute('value'));
            test_assert_same(0,$x->query('//input[@name="builder_enabled" and @checked]')->length);
            test_assert_same(1,$x->query('//details[@open][.//form[@action="/admin/products"]]//input[@name="product_name" and @value="Draft <script>offer</script>"]')->length);
            test_assert_true(!str_contains($r['body'],'<script>offer</script>'));test_assert_true(str_contains($r['body'],'Saved hosting'));
        }finally{$f->close();}
    },
    'invalid template JSON stays exact in its reopened form without resetting inactive choice' => static function (): void {
        $f=new AdminCatalogFixture();try {
            $before=$f->state();$json='[{"title":"</textarea><script>payload</script>"';$input=array_replace(AdminCatalogFixture::template(),['name'=>'Unfinished template','template_pages_json'=>$json]);unset($input['is_active']);
            $r=$f->send('POST','/admin/templates',$input);test_assert_same(422,$r['status']);test_assert_same($before,$r['state']);
            $x=admin_catalog_xpath($r['body']);test_assert_same($json,$x->query('//textarea[@name="template_pages_json"]')->item(0)->textContent);
            test_assert_same(0,$x->query('//input[@name="is_active" and @checked]')->length);test_assert_same(0,$x->query('//script[not(@src) and contains(.,"payload")]')->length);
            test_assert_true(str_contains($r['body'],'Saved template'));test_assert_same(1,$x->query('//details[@open][.//h2[@id="add-template"]]')->length);
        }finally{$f->close();}
    },
    'unsafe field shapes oversized UTF8 and unknown secrets are omitted explicitly before mutation' => static function (): void {
        $f=new AdminCatalogFixture();try {
            $before=$f->state();$input=array_replace(AdminCatalogFixture::product(),['product_name'=>str_repeat('x',256),'description'=>"bad\xFF",'builder_enabled'=>['1'],'plan_name'=>'Retained plan','password'=>'PRIVATE-password']);
            $r=$f->send('POST','/admin/products',$input);test_assert_same(422,$r['status']);test_assert_same($before,$r['state']);test_assert_same(0,$f->app->createCalls);
            test_assert_true(str_contains($r['body'],'was not retained'));test_assert_true(str_contains($r['body'],'Retained plan'));test_assert_true(!str_contains($r['body'],'PRIVATE-password'));test_assert_true(!str_contains($r['body'],str_repeat('x',256)));
            $oversized=array_replace(AdminCatalogFixture::template(),['template_pages_json'=>str_repeat('z',AdminCatalogDraft::TEMPLATE_JSON_BYTES+1)]);
            $r=$f->send('POST','/admin/templates',$oversized);test_assert_same(422,$r['status']);test_assert_same($before,$r['state']);
            test_assert_same('',admin_catalog_xpath($r['body'])->query('//textarea[@name="template_pages_json"]')->item(0)->textContent);
            test_assert_true(str_contains($r['body'],'262,144 bytes and was not retained'));
        }finally{$f->close();}
    },
    'query parameters never supply catalog mutation names prices versions or CSRF' => static function (): void {
        $f=new AdminCatalogFixture();try {
            $before=$f->state();$input=AdminCatalogFixture::product();unset($input['product_name']);
            $r=$f->send('POST','/admin/products?product_name=QUERY_ONLY_NAME',$input);test_assert_same(422,$r['status']);test_assert_same(0,$f->app->createCalls);test_assert_true(!str_contains($r['body'],'QUERY_ONLY_NAME'));
            $edit=['_csrf'=>'catalog-fixture-token','product_name'=>'Local edit','plan_name'=>'Local plan','description'=>'Copy'];
            $r=$f->send('POST','/admin/products/1/edit?price=77.00&edit_version='.str_repeat('a',64),$edit);test_assert_same(409,$r['status']);test_assert_same(0,$f->app->editCalls);
            $template=AdminCatalogFixture::template();unset($template['name']);$r=$f->send('POST','/admin/templates?name=QUERY_TEMPLATE',$template);test_assert_same(422,$r['status']);test_assert_true(!str_contains($r['body'],'QUERY_TEMPLATE'));
            $input=AdminCatalogFixture::product();unset($input['_csrf']);$r=$f->send('POST','/admin/products?_csrf=catalog-fixture-token',$input);test_assert_same(302,$r['status']);test_assert_same(0,$f->app->createCalls);
            test_assert_same($before,$f->state());
        }finally{$f->close();}
    },
    'stale edits preserve their draft separately without silently adopting the newer saved version' => static function (): void {
        $f=new AdminCatalogFixture();try {
            $before=$f->state();$saved=$f->app->catalog()->plansForManagement()[0];$version=CatalogService::productEditVersion($saved);$f->app->fault='stale';
            $r=$f->send('POST','/admin/products/1/edit',['_csrf'=>'catalog-fixture-token','product_name'=>'Unsaved replacement','plan_name'=>'Unsaved plan','description'=>'Not saved','price'=>'29.00','edit_version'=>$version]);
            test_assert_same(409,$r['status']);test_assert_same($before,$r['state']);$x=admin_catalog_xpath($r['body']);
            test_assert_same(0,$x->query('//form[@action="/admin/products/1/edit"]')->length);
            test_assert_same('Unsaved replacement',$x->query('//*[@aria-label="Retained product edit"]//input[@name="product_name"]')->item(0)->getAttribute('value'));
            test_assert_true(str_contains($r['body'],'Saved hosting'));test_assert_true(str_contains($r['body'],'Open latest saved plan (new tab)'));
        }finally{$f->close();}
    },
    'unknown create outcome retains copyable values without an automatic retry or raw exception' => static function (): void {
        $f=new AdminCatalogFixture();try {
            $before=$f->state();$f->app->fault='unknown';$input=array_replace(AdminCatalogFixture::product(),['product_name'=>'Unconfirmed draft']);
            $r=$f->send('POST','/admin/products',$input);test_assert_same(503,$r['status']);test_assert_same($before,$r['state']);$x=admin_catalog_xpath($r['body']);
            test_assert_same(0,$x->query('//form[@action="/admin/products"][input[@name="service_type" and @value="website_hosting"]]')->length);
            test_assert_same('Unconfirmed draft',$x->query('//*[@aria-label="Retained product draft"]//input[@name="product_name"]')->item(0)->getAttribute('value'));
            test_assert_true(!str_contains($r['body'],'PRIVATE'));test_assert_true(str_contains($r['body'],'Creation could not be confirmed.'));
            $r=$f->send('POST','/admin/templates',AdminCatalogFixture::template());test_assert_same(503,$r['status']);test_assert_same($before,$r['state']);
            test_assert_same(0,admin_catalog_xpath($r['body'])->query('//form[@action="/admin/templates"]')->length);
        }finally{$f->close();}
    },
    'role and CSRF rejection never expose submitted drafts or change saved records' => static function (): void {
        $f=new AdminCatalogFixture();try {
            $before=$f->state();$input=array_replace(AdminCatalogFixture::product(),['product_name'=>'PRIVATE draft']);$f->identity->actorId=2;
            $r=$f->send('POST','/admin/products',$input);test_assert_same(302,$r['status']);test_assert_true(!str_contains($r['body'],'PRIVATE draft'));
            $r=$f->send('POST','/admin/products/1/edit',$input);test_assert_same(403,$r['status']);$f->identity->actorId=1;
            $r=$f->send('POST','/admin/products',array_replace($input,['_csrf'=>['catalog-fixture-token']]));test_assert_same(302,$r['status']);
            $f->identity->onRefresh=static function ()use($f):void{$f->pdo->exec('UPDATE users SET is_active=0 WHERE id=1');};
            $r=$f->send('POST','/admin/products',array_replace($input,['price_monthly'=>'bad']));test_assert_same(302,$r['status']);test_assert_true(!str_contains($r['body'],'PRIVATE draft'));
            test_assert_same($before,$f->state());
        }finally{$f->close();}
    },
    'invalid service type is reported without moving retained values into another mutation form' => static function (): void {
        $f=new AdminCatalogFixture();try {
            $before=$f->state();$r=$f->send('POST','/admin/products',array_replace(AdminCatalogFixture::product(),['service_type'=>'unknown','product_name'=>'Type recovery']));
            test_assert_same(422,$r['status']);test_assert_same($before,$r['state']);test_assert_true(str_contains($r['body'],'&quot;unknown&quot;'));test_assert_true(str_contains($r['body'],'not been moved into a different product form'));
            $x=admin_catalog_xpath($r['body']);test_assert_same(0,$x->query('//form[@action="/admin/products"]//input[@value="Type recovery"]')->length);test_assert_true(str_contains($r['body'],'Type recovery'));
        }finally{$f->close();}
    },
];
