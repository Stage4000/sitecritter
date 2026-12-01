<?php
declare(strict_types=1);

// Synthetic identity seam only. No application credentials or installed database.
$directory=$argv[1]??'';$action=$argv[2]??'';
if(PHP_SAPI!=='cli'||!is_file($directory.'/.support-browser-fixture')){exit(2);}
$db=new PDO('sqlite:'.$directory.'/fixture.sqlite',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
if($action==='configure'){
    $origins=array_slice($argv,3);
    if(count($origins)!==3){exit(2);}
    foreach($origins as $index=>$origin){
        $host=['client-a','client-b','in-house'][$index];
        if(!preg_match('#\Ahttps://'.preg_quote($host,'#').'\.test:[0-9]+\z#D',$origin)){exit(2);}
    }
    $db->exec('DELETE FROM support_sites');
    foreach($origins as $index=>$origin){
        $id=$index+1;
        $db->prepare('INSERT INTO support_sites VALUES(?,?,?,?,?,1)')->execute([$id,$id,'embed-site-00000'.$id,['Client A help','Client B help','In-house help'][$index],$origin]);
        $db->prepare('INSERT INTO support_workspace_settings VALUES(?,1,7)')->execute([$id]);
        $db->prepare('INSERT INTO support_site_settings VALUES(?,?)')->execute([$id,['#003366','#fff5cc','#17654b'][$index]]);
    }
    file_put_contents($directory.'/bootstrap/app.php', <<<'PHP'
<?php
declare(strict_types=1);
$root=dirname(__DIR__);
spl_autoload_register(static function(string $class)use($root):void{
 if(str_starts_with($class,'App\\SupportDesk\\'))require $root.'/src/SupportDesk/'.substr($class,16).'.php';
});
function csrf_token():string{return $_SESSION['_csrf_token']??=bin2hex(random_bytes(32));}
final class SupportEmbedDb{public function __construct(private PDO $db){}public function pdo():PDO{return $this->db;}}
final class SupportEmbedAuth{
 public function __construct(private PDO $db){}
 public function refreshUser():?array{
  $actor=$_SERVER['HTTP_X_FIXTURE_ACTOR']??'';
  if(!in_array($actor,['1','2','3'],true))return null;
  $query=$this->db->prepare('SELECT id FROM users WHERE id=? AND is_active=1');$query->execute([$actor]);
  return $query->fetch(PDO::FETCH_ASSOC)?:null;
 }
}
final class SupportEmbedApp{
 public function __construct(private PDO $db){}
 public function db():SupportEmbedDb{return new SupportEmbedDb($this->db);}
 public function auth():SupportEmbedAuth{return new SupportEmbedAuth($this->db);}
}
return new SupportEmbedApp(new PDO('sqlite:'.$root.'/fixture.sqlite',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]));
PHP);
}elseif($action==='counts'){
    echo json_encode(['conversations'=>$db->query('SELECT workspace_id,COUNT(*) AS total FROM support_conversations GROUP BY workspace_id ORDER BY workspace_id')->fetchAll(PDO::FETCH_ASSOC),
        'messages'=>(int)$db->query('SELECT COUNT(*) FROM support_messages')->fetchColumn()],JSON_THROW_ON_ERROR);
}elseif($action==='disable-a'){
    $db->exec('UPDATE support_sites SET enabled=0 WHERE id=1');
}elseif($action==='expire-a'){
    $db->exec('UPDATE support_conversations SET requester_expires=0 WHERE workspace_id=1');
}else{exit(2);}
