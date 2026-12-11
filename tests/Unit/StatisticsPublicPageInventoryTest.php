<?php
declare(strict_types=1);

use App\Services\StatisticsPublicPageInventory;

return [
    'Page-ranking inventory admits only the exact current public Builder revisions for the selected owner' => static function ():void {
        $pdo=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
        $pdo->exec("CREATE TABLE services(id INTEGER PRIMARY KEY,customer_id INTEGER,service_type TEXT,status TEXT);
            CREATE TABLE websites(id INTEGER PRIMARY KEY,service_id INTEGER,publish_status TEXT,builder_enrolled INTEGER);
            CREATE TABLE website_pages(id INTEGER PRIMARY KEY,website_id INTEGER,is_published INTEGER,published_revision_id INTEGER);
            CREATE TABLE website_page_revisions(id INTEGER PRIMARY KEY,page_id INTEGER,content_json TEXT);
            INSERT INTO services VALUES(10,1,'website_hosting','active'),(11,2,'website_hosting','active');
            INSERT INTO websites VALUES(20,10,'published',1),(21,11,'published',1);
            INSERT INTO website_pages VALUES(31,20,1,41),(32,20,0,42),(33,20,1,43),(34,20,1,44),
                (35,21,1,45),(36,20,1,45),(37,20,1,47),(38,20,1,48);
            INSERT INTO website_page_revisions VALUES(41,31,'{}'),(42,32,'{}'),(43,33,'{}'),
                (44,34,'{}'),(45,35,'{}'),(47,37,'bad JSON'),(48,38,'[]');");
        $write=$pdo->prepare('UPDATE website_page_revisions SET content_json=? WHERE id=?');
        $public='{"sections":[{"type":"content"}]}';
        foreach ([41,42,44,45] as $revision) { $write->execute([$public,$revision]); }
        $write->execute(['{"sections":[],"page_access":{"mode":"members","offer_id":1,"offer_revision":1,"visitor_copy":"Private"}}',43]);
        $pins=[31=>41,32=>42,33=>43,34=>111,35=>45,36=>45,37=>47,38=>48];
        test_assert_same([31=>41],StatisticsPublicPageInventory::eligible($pdo,10,1,20,$pins));
        test_assert_same([],StatisticsPublicPageInventory::eligible($pdo,10,2,20,$pins));
        test_assert_same([],StatisticsPublicPageInventory::eligible($pdo,10,1,21,$pins));
        $pdo->exec('UPDATE websites SET builder_enrolled=0 WHERE id=20');
        test_assert_same([],StatisticsPublicPageInventory::eligible($pdo,10,1,20,$pins));
        $pdo->exec('UPDATE websites SET builder_enrolled=1 WHERE id=20');
        $pdo->exec("INSERT INTO websites VALUES(22,10,'published',1)");
        test_assert_same([],StatisticsPublicPageInventory::eligible($pdo,10,1,20,$pins));
        $pdo->exec('DELETE FROM websites WHERE id=22; UPDATE services SET status="suspended" WHERE id=10');
        test_assert_same([],StatisticsPublicPageInventory::eligible($pdo,10,1,20,$pins));
    },
    'Large current page inventories read exact revisions within a small memory budget' => static function ():void {
        $pdo=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
        $pdo->exec("CREATE TABLE services(id INTEGER PRIMARY KEY,customer_id INTEGER,service_type TEXT,status TEXT);
            CREATE TABLE websites(id INTEGER PRIMARY KEY,service_id INTEGER,publish_status TEXT,builder_enrolled INTEGER);
            CREATE TABLE website_pages(id INTEGER PRIMARY KEY,website_id INTEGER,is_published INTEGER,published_revision_id INTEGER);
            CREATE TABLE website_page_revisions(id INTEGER PRIMARY KEY,page_id INTEGER,content_json TEXT);
            INSERT INTO services VALUES(10,1,'website_hosting','active');
            INSERT INTO websites VALUES(20,10,'published',1)");
        $page=$pdo->prepare('INSERT INTO website_pages VALUES(?,20,1,?)');
        $revision=$pdo->prepare('INSERT INTO website_page_revisions VALUES(?,?,?)');
        $schema=json_encode(['sections'=>[['type'=>'content','body'=>str_repeat('a',256*1024)]]],JSON_THROW_ON_ERROR);
        $pins=[];
        for ($id=1; $id<=StatisticsPublicPageInventory::MAX_PAGES; ++$id) {
            $page->execute([$id,$id+100]);$revision->execute([$id+100,$id,$schema]);
            $pins[$id]=$id+100;
        }
        unset($schema,$revision,$page);
        memory_reset_peak_usage();
        $before=memory_get_usage();
        $eligible=StatisticsPublicPageInventory::eligible($pdo,10,1,20,$pins);
        $overhead=memory_get_peak_usage()-$before;
        test_assert_same($pins,$eligible);
        test_assert_true($overhead<12*1024*1024,'Page checks should not buffer the 25 MiB revision inventory.');
        $byteHeavy=json_encode(['sections'=>[['type'=>'content','body'=>str_repeat('☘',1500000)]]],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        $pdo->prepare('UPDATE website_page_revisions SET content_json=? WHERE id=101')->execute([$byteHeavy]);
        unset($pins[1]);
        test_assert_same($pins,StatisticsPublicPageInventory::eligible($pdo,10,1,20,[1=>101]+$pins));
    },
];
