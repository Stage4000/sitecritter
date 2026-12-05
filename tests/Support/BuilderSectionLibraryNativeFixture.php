<?php

declare(strict_types=1);

use App\Application;
use App\Database\Database;

/** Generic PDO fault seam: only an explicitly supplied isolated native test connection. */
final class BuilderSectionLibraryNativePdo extends PDO
{
    public ?string $commitFault = null;
    public bool $beginFault = false;
    public bool $rollbackFault = false;

    public function beginTransaction(): bool
    {
        return $this->beginFault ? false : parent::beginTransaction();
    }

    public function commit(): bool
    {
        $fault = $this->commitFault;
        $this->commitFault = null;
        if ($fault === 'before') { return false; }
        $result = parent::commit();
        if ($fault === 'after') { throw new RuntimeException('Synthetic section commit acknowledgement loss.'); }
        return $result;
    }

    public function rollBack(): bool
    {
        return $this->rollbackFault ? false : parent::rollBack();
    }
}

/** No environment/config discovery, daemon startup or database creation occurs here. */
function builder_section_native_app(PDO $pdo, string $ownedRoot): Application
{
    return new class($pdo, $ownedRoot) extends Application {
        private readonly Database $connection;

        public function __construct(PDO $pdo, string $ownedRoot)
        {
            parent::__construct([
                'url' => 'https://platform.example.test',
                'paths' => ['uploads' => $ownedRoot . '/uploads', 'views' => dirname(__DIR__, 2) . '/views'],
            ]);
            $this->connection = new class($pdo) extends Database {
                public function __construct(private readonly PDO $connection) { parent::__construct([]); }
                public function pdo(): PDO { return $this->connection; }
            };
        }

        public function db(): Database { return $this->connection; }
    };
}

/** Existing full migrations must already have been applied to the caller's random private schema. */
function builder_section_native_seed(PDO $pdo, string $ownedRoot): array
{
    if (!is_dir($ownedRoot) || is_link($ownedRoot)) {
        throw new RuntimeException('Owned section fixture directory is required.');
    }
    foreach (['uploads/service-10', 'uploads/service-11', 'published'] as $directory) {
        if (!mkdir($ownedRoot . '/' . $directory, 0700, true)) {
            throw new RuntimeException('Cannot create private section fixture directories.');
        }
    }
    file_put_contents($ownedRoot . '/published/index.html', '<!doctype html><p>Synthetic unchanged public release.</p>');
    $pdo->exec("INSERT INTO customers(id,name,billing_email,created_at,updated_at) VALUES
        (1,'Synthetic owner account','owner@example.invalid',NOW(),NOW()),
        (2,'Other synthetic account','other@example.invalid',NOW(),NOW());
        INSERT INTO users(id,customer_id,name,email,password_hash,is_active,created_at,updated_at) VALUES
        (1,1,'Synthetic owner','owner@example.invalid','unused',1,NOW(),NOW()),
        (2,2,'Other owner','other@example.invalid','unused',1,NOW(),NOW()),
        (3,NULL,'Synthetic admin','admin@example.invalid','unused',1,NOW(),NOW()),
        (4,1,'Support actor','support@example.invalid','unused',1,NOW(),NOW()),
        (5,1,'Second current editor','editor@example.invalid','unused',1,NOW(),NOW());
        INSERT INTO roles(id,name) VALUES(1,'customer'),(2,'admin'),(3,'support'),(4,'support_agent');
        INSERT INTO user_roles(user_id,role_id,created_at) VALUES(1,1,NOW()),(2,1,NOW()),(3,2,NOW()),(4,3,NOW()),(5,1,NOW());
        INSERT INTO products(id,name,service_type,created_at,updated_at) VALUES(1,'Synthetic hosting','website_hosting',NOW(),NOW());
        INSERT INTO plans(id,product_id,name,price_monthly,builder_enabled,created_at,updated_at)
        VALUES(1,1,'Synthetic Builder plan',0,1,NOW(),NOW());
        INSERT INTO services(id,customer_id,plan_id,name,service_type,status,billing_status,created_at,updated_at) VALUES
        (10,1,1,'First synthetic site','website_hosting','active','paid',NOW(),NOW()),
        (11,1,1,'Second owned site','website_hosting','active','paid',NOW(),NOW()),
        (12,2,1,'Other account site','website_hosting','active','paid',NOW(),NOW());
        INSERT INTO websites(id,service_id,name,site_path,publish_status,theme_json,builder_enrolled,created_at,updated_at) VALUES
        (20,10,'First synthetic site','/synthetic-unused-first','draft','{}',1,NOW(),NOW()),
        (21,11,'Second owned site','/synthetic-unused-second','draft','{}',1,NOW(),NOW()),
        (22,12,'Other account site','/synthetic-unused-other','draft','{}',1,NOW(),NOW());");
    $bytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aN1cAAAAASUVORK5CYII=', true);
    if (!is_string($bytes)) { throw new RuntimeException('Synthetic image bytes unavailable.'); }
    $ownedName = str_repeat('a', 24) . '.png';
    $otherName = str_repeat('b', 24) . '.png';
    file_put_contents($ownedRoot . '/uploads/service-10/' . $ownedName, $bytes);
    file_put_contents($ownedRoot . '/uploads/service-11/' . $otherName, $bytes);
    $asset = $pdo->prepare('INSERT INTO website_assets(id,website_id,original_name,stored_name,mime_type,size_bytes,public_path,alt_text,created_at,updated_at)
        VALUES(?,?,?,?,?,?,?,?,NOW(),NOW())');
    $ownedPath = '/uploads/service-10/' . $ownedName;
    $otherPath = '/uploads/service-11/' . $otherName;
    $asset->execute([100,20,'Synthetic owned photo.png',$ownedName,'image/png',strlen($bytes),$ownedPath,'Synthetic owned photo']);
    $asset->execute([101,21,'Other-site photo.png',$otherName,'image/png',strlen($bytes),$otherPath,'Other site']);
    $blocks = [
        ['type'=>'content','heading'=>'Synthetic saved section','body'=>'Private authored sample text.','image_url'=>'','image_alt'=>'',
            'style'=>['tone'=>'light','spacing'=>'normal','layout'=>'split']],
        ['type'=>'cards','heading'=>'Synthetic services','items'=>[['heading'=>'An authored card','body'=>'Saved nested body.',
            'image_url'=>$ownedPath,'image_alt'=>'Authored nested photo','button'=>['label'=>'Contact','url'=>'/contact']]],
            'style'=>['tone'=>'light','spacing'=>'normal','layout'=>'split']],
        ['type'=>'process','heading'=>'Synthetic process','steps'=>[['heading'=>'First step','body'=>'A saved instruction.']],
            'style'=>['tone'=>'light','spacing'=>'normal','layout'=>'split']],
        ['type'=>'testimonials','heading'=>'Synthetic quotation','quotes'=>[['quote'=>'Fictional fixture quotation.','name'=>'Fixture participant','role'=>'Synthetic',
            'image_url'=>$ownedPath,'image_alt'=>'Authored fixture portrait']],
            'style'=>['tone'=>'light','spacing'=>'normal','layout'=>'split']],
    ];
    $page = $pdo->prepare('INSERT INTO website_pages(id,website_id,title,slug,is_homepage,is_published,created_at,updated_at)
        VALUES(?,?,?, ?,1,0,NOW(),NOW())');
    $revision = $pdo->prepare('INSERT INTO website_page_revisions(id,page_id,revision_number,content_json,created_at) VALUES(?,?,1,?,NOW())');
    foreach ([[100,20,1000,'Owned source'],[101,21,1001,'Second-site source'],[102,22,1002,'Foreign source']] as [$id,$website,$version,$title]) {
        $page->execute([$id,$website,$title,'/']);
        $revision->execute([$version,$id,json_encode(['version'=>2,'sections'=>$blocks], JSON_THROW_ON_ERROR)]);
        $pdo->prepare('UPDATE website_pages SET current_revision_id=? WHERE id=?')->execute([$version,$id]);
    }
    return ['page'=>100,'revision'=>1000,'blocks'=>$blocks,'asset'=>100,'ownedPath'=>$ownedPath,'otherPath'=>$otherPath];
}

/** Exact source data, immutable public output and files for no-effect assertions. */
function builder_section_native_source_state(PDO $pdo, string $ownedRoot): array
{
    $state = [];
    foreach (['websites','website_pages','website_page_revisions','website_assets','website_redirect_drafts','website_builder_releases','service_events','jobs'] as $table) {
        $state[$table] = $pdo->query('SELECT * FROM ' . $table . ' ORDER BY 1')->fetchAll(PDO::FETCH_ASSOC);
    }
    $files = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($ownedRoot, FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) {
        if ($file->isFile() && !$file->isLink()) {
            $files[substr($file->getPathname(), strlen($ownedRoot)+1)] = hash_file('sha256', $file->getPathname());
        }
    }
    ksort($files);
    $state['files'] = $files;
    return $state;
}
