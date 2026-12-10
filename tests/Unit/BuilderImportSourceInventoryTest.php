<?php

declare(strict_types=1);

use App\Services\BuilderImportSourceInventory;

return [
    'Private import source inventory counts exact linked and unmatched storage without reading file contents' => static function (): void {
        $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
        $pdo->exec("CREATE TABLE services(id INTEGER PRIMARY KEY,customer_id INTEGER,service_type TEXT);
            CREATE TABLE import_jobs(id INTEGER PRIMARY KEY,service_id INTEGER,storage_path TEXT);
            INSERT INTO services VALUES(10,1,'website_hosting'),(11,2,'website_hosting'),(12,1,'email_service');");
        $root = sys_get_temp_dir() . '/sc-import-inventory-' . bin2hex(random_bytes(8));
        $dir = $root . '/service-10';
        mkdir($dir, 0700, true);
        $linked = $dir . '/20261210020000-00000001.zip';
        $unmatched = $dir . '/20261210020000-00000002.json';
        $duplicate = $dir . '/20261210020000-00000003.html';
        $missing = $dir . '/20261210020000-00000004.htm';
        $invalid = $dir . '/unrecognized.txt';
        $content = 'not customer data';
        foreach ([$linked,$unmatched,$duplicate,$invalid] as $file) {
            file_put_contents($file,$content);
        }
        $add = $pdo->prepare('INSERT INTO import_jobs VALUES(?,?,?)');
        foreach ([[$linked,10],[$duplicate,10],[$duplicate,10],[$missing,10],[$invalid,10],[$unmatched,11]] as $i=>[$file,$service]) {
            $add->execute([$i+1,$service,$file]);
        }
        $before = $pdo->query('SELECT * FROM import_jobs')->fetchAll();
        $pdo->exec('PRAGMA query_only=ON');
        try {
            test_assert_same(['result'=>'review','linked'=>1,'unmatched_files'=>1,'missing_files'=>1,'unusable_records'=>3,'unrecognized_entries'=>1],
                BuilderImportSourceInventory::inspect($pdo,1,10,$root));
            test_assert_throws(static fn()=>BuilderImportSourceInventory::inspect($pdo,2,10,$root), DomainException::class, 'not bound');
            test_assert_throws(static fn()=>BuilderImportSourceInventory::inspect($pdo,1,12,$root), DomainException::class, 'not bound');
            test_assert_throws(static fn()=>BuilderImportSourceInventory::inspect($pdo,1,10,'/'), DomainException::class, 'unavailable');
            if (PHP_OS_FAMILY !== 'Windows') {
                $link = $dir . '/20261210020000-00000005.zip';
                symlink($linked,$link);
                test_assert_same(2,BuilderImportSourceInventory::inspect($pdo,1,10,$root)['unrecognized_entries']);
                unlink($link);
                symlink($dir,$root.'/service-11');
                test_assert_throws(static fn()=>BuilderImportSourceInventory::inspect($pdo,2,11,$root), DomainException::class, 'safely');
                unlink($root.'/service-11');
            }
            test_assert_same($before,$pdo->query('SELECT * FROM import_jobs')->fetchAll());
            test_assert_same($content,file_get_contents($unmatched));
        } finally {
            foreach ([$linked,$unmatched,$duplicate,$invalid] as $file) {
                unlink($file);
            }
            rmdir($dir);
            rmdir($root);
        }
    },
    'Private import source inventory refuses over-limit records or entries instead of reporting an incomplete cleanup list' => static function (): void {
        $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
        $pdo->exec("CREATE TABLE services(id INTEGER PRIMARY KEY,customer_id INTEGER,service_type TEXT);
            CREATE TABLE import_jobs(id INTEGER PRIMARY KEY,service_id INTEGER,storage_path TEXT);
            INSERT INTO services VALUES(10,1,'website_hosting');
            WITH RECURSIVE entries(id) AS (SELECT 1 UNION ALL SELECT id+1 FROM entries WHERE id<1001)
            INSERT INTO import_jobs SELECT id,10,'/unrecognized' FROM entries;");
        $pdo->exec('PRAGMA query_only=ON');
        $root = sys_get_temp_dir() . '/sc-import-inventory-' . bin2hex(random_bytes(8));
        mkdir($root,0700);
        try {
            test_assert_throws(static fn()=>BuilderImportSourceInventory::inspect($pdo,1,10,$root), DomainException::class, 'Too many saved import records');
            $pdo->exec('PRAGMA query_only=OFF');
            $pdo->exec('DELETE FROM import_jobs');
            $pdo->exec('PRAGMA query_only=ON');
            $dir = $root . '/service-10';
            mkdir($dir,0700);
            try {
                for ($i=0; $i<1001; $i++) {
                    file_put_contents($dir . '/fixture-' . $i, '');
                }
                test_assert_throws(static fn()=>BuilderImportSourceInventory::inspect($pdo,1,10,$root), DomainException::class, 'Too many saved entries');
            } finally {
                foreach (glob($dir . '/fixture-*') ?: [] as $file) {
                    unlink($file);
                }
                rmdir($dir);
            }
        } finally {
            rmdir($root);
        }
    },
];
