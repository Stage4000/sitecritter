<?php

declare(strict_types=1);

if(PHP_SAPI!=='cli') {exit(1);}
require dirname(__DIR__).'/bootstrap.php';
require dirname(__DIR__).'/Support/StoreCatalogPublicationFixture.php';
$fixture=new \Tests\Support\StoreCatalogPublicationFixture();
echo "{\"ready\":true}\n";
try {
    while(($line=fgets(STDIN))!==false) {
        $input=json_decode($line,true,32,JSON_THROW_ON_ERROR);
        $fixture->actor=array_key_exists('actor',$input)?$input['actor']:1;
        if(!empty($input['seedMany'])) {for($id=300;$id<327;$id++) {$fixture->insertProduct($id);}}
        if (($input['chooserDraftState'] ?? null) === 'unavailable') {
            $fixture->pdo->exec('UPDATE website_store_products SET available=0 WHERE website_id=20');
        } elseif (($input['chooserDraftState'] ?? null) === 'empty') {
            $fixture->pdo->exec('DELETE FROM website_store_variants WHERE website_id=20; DELETE FROM website_store_products WHERE website_id=20');
        }
        if(isset($input['privateEdit'])) {
            $fixture->pdo->prepare('UPDATE website_store_products SET name=?,description=?,revision=revision+1 WHERE id=100')->execute([$input['privateEdit']['name'],$input['privateEdit']['description']]);
        }
        if (isset($input['privateName'])) {
            $fixture->pdo->prepare('UPDATE website_store_products SET name=?,revision=revision+1 WHERE id=100')
                ->execute([$input['privateName']]);
        }
        if (($input['invalidatePriorCatalog'] ?? false) === true) {
            $fixture->pdo->prepare('UPDATE store_catalog_publications SET snapshot_sha256=? WHERE website_id=20')
                ->execute([str_repeat('0', 64)]);
        }
        if (isset($input['privatePrice'])) {
            $fixture->pdo->prepare('UPDATE website_store_products SET price_usd=?,revision=revision+1 WHERE id=100')
                ->execute([$input['privatePrice']]);
        }
        if (($input['privateOptionChanges'] ?? false) === true) {
            $fixture->pdo->exec("UPDATE website_store_variants SET name='Daylight <shade>',revision=revision+1 WHERE id=200;
                UPDATE website_store_variants SET available=0,revision=revision+1 WHERE id=201;
                UPDATE website_store_variants SET available=1,name='Soft glow',revision=revision+1 WHERE id=231");
        }
        if(!empty($input['removeSourcePhoto'])) {@unlink($fixture->photoPath());}
        if(!empty($input['clearPhotoBinding'])) {$fixture->pdo->exec("UPDATE website_store_products SET image_asset_id=NULL,image_alt_text='',revision=revision+1 WHERE id=100");}
        if(isset($input['commitFault'])) {
            if(!$fixture->pdo instanceof \Tests\Support\StoreCatalogPublicationPdo) {throw new RuntimeException('Outcome-capable fixture required.');}
            $fixture->pdo->commitFault=$input['commitFault'];
        }
        if(array_key_exists('held',$input)) {$fixture->pdo->prepare('UPDATE services SET status=? WHERE id=10')->execute([$input['held']?'suspended':'active']);}
        if(array_key_exists('enrolled',$input)) {$fixture->pdo->prepare('UPDATE websites SET builder_enrolled=? WHERE id=20')->execute([$input['enrolled']?1:0]);}
        $url=parse_url($input['path']??'/services/10/store/publication');parse_str($url['query']??'',$query);parse_str($input['formEncoded']??'',$body);
        [$status,$headers,$content]=$fixture->dispatch($input['method']??'GET',$url['path'],$body,$query);
        $binary=str_starts_with((string)($headers['Content-Type']??''),'image/');
        echo json_encode(['status'=>$status,'headers'=>$headers,'body'=>$binary?'':$content,'bodyBase64'=>$binary?base64_encode($content):null,
            'publications'=>$fixture->rows('store_catalog_publications'),
            'drafts'=>$fixture->pdo->query('SELECT id,website_id,revision,available FROM website_store_products ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),
            'media'=>$fixture->pdo->query('SELECT website_id,sha256,extension,mime,byte_count FROM store_catalog_publication_media ORDER BY sha256')->fetchAll(PDO::FETCH_ASSOC),
            'audit'=>$fixture->rows('audit_logs')],JSON_THROW_ON_ERROR)."\n";
    }
} finally {$fixture->close();}
