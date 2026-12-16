<?php
declare(strict_types=1);
namespace Tests\Support;

use App\Application;
use App\Database\Database;
use App\Http\Request;
use App\Http\Response;
use App\Services\AuthService;
use App\Services\BuilderRedirectPublication;
use PDO;
require_once __DIR__.'/BuilderPublicationFixture.php';

/** Disposable real routed Builder/library fixture; no live DB, mail or provider adapter. */
final class BuilderSectionLibraryFixture
{
    public readonly BuilderPublicationFixture $source;
    public readonly Application $app;
    public readonly PDO $pdo;
    public readonly string $photo;
    public readonly string $photoUrl;
    public readonly object $identity;
    private readonly array $oldSession;
    private readonly array $oldServer;
    public static function createSectionTables(PDO $pdo): void
    {
        $pdo->exec('CREATE TABLE website_builder_sections(id INTEGER PRIMARY KEY AUTOINCREMENT,website_id INTEGER NOT NULL,revision INTEGER NOT NULL DEFAULT 1,name TEXT NOT NULL,block_json TEXT NOT NULL,block_sha256 TEXT NOT NULL,source_page_id INTEGER NOT NULL,source_revision_id INTEGER NOT NULL,source_revision_number INTEGER NOT NULL,source_position INTEGER NOT NULL,source_title TEXT NOT NULL,created_by_user_id INTEGER NOT NULL,created_at TEXT NOT NULL,updated_at TEXT NOT NULL);
        CREATE TABLE website_builder_section_operations(id INTEGER PRIMARY KEY AUTOINCREMENT,website_id INTEGER NOT NULL,service_id INTEGER NOT NULL,customer_id INTEGER NOT NULL,actor_user_id INTEGER NOT NULL,operation_key_hash TEXT NOT NULL,request_hash TEXT NOT NULL,result_json TEXT NOT NULL,result_sha256 TEXT NOT NULL,created_at TEXT NOT NULL,UNIQUE(website_id,customer_id,operation_key_hash));');
    }

    public function __construct(string $googleFontsRoot = '')
    {
        $this->oldSession=$_SESSION??[];
        $this->oldServer=$_SERVER;
        $this->source=new BuilderPublicationFixture();
        $root=$this->source->source->root;
        $this->pdo=$this->source->app->db()->pdo();$pdo=$this->pdo;
        self::createSectionTables($pdo);
        $pdo->exec('ALTER TABLE website_assets ADD COLUMN original_name TEXT;ALTER TABLE website_assets ADD COLUMN size_bytes INTEGER;ALTER TABLE website_assets ADD COLUMN created_at TEXT;ALTER TABLE website_assets ADD COLUMN mime_type TEXT;
        INSERT INTO users VALUES(2,\'Other owner\',2,1),(3,\'Admin\',1,1);INSERT INTO user_roles VALUES(2,1),(3,2);');
        $this->photoUrl='/uploads/service-10/'.str_repeat('a',24).'.png';$this->photo=$root.$this->photoUrl;
        mkdir(dirname($this->photo),0700,true);file_put_contents($this->photo,self::photoBytes());
        $asset=$pdo->prepare('INSERT INTO website_assets(id,website_id,public_path,stored_name,alt_text,original_name,size_bytes,mime_type,created_at) VALUES(1,20,?,?,?,?,?,?,?)');
        $asset->execute([$this->photoUrl,basename($this->photo),'PRIVATE_LIBRARY_ALT','Synthetic owned photo.png',strlen(self::photoBytes()),'image/png','2026-12-04 00:00:00']);
        $identity=new class($pdo) extends AuthService {
            public ?int $actor=1;
            public function __construct(private readonly PDO $database){}
            public function user():?array{return $this->refreshUser();}
            public function refreshRealUser():?array{return $this->refreshUser();}
            public function refreshUser():?array {
                if($this->actor===null)return null;$q=$this->database->prepare('SELECT * FROM users WHERE id=? AND is_active=1');$q->execute([$this->actor]);$row=$q->fetch(PDO::FETCH_ASSOC);if(!$row)return null;
                $q=$this->database->prepare('SELECT r.name FROM roles r JOIN user_roles ur ON ur.role_id=r.id WHERE ur.user_id=?');$q->execute([$this->actor]);$row['roles']=$q->fetchAll(PDO::FETCH_COLUMN);return $row;
            }
            public function hasRole(string $role):bool{return in_array($role,$this->user()['roles']??[],true);}
        };
        $this->identity=$identity;$config=$this->source->app->config();$config['paths']['uploads']=$root.'/uploads';
        $config['builder_google_fonts_root']=$googleFontsRoot;$config['builder_google_fonts_website']=$googleFontsRoot===''?0:20;
        $this->app=new class($config,$this->source->app,$identity) extends Application {
            public function __construct(array $config,private readonly Application $source,private readonly AuthService $identity){parent::__construct($config);}
            public function db():Database{return $this->source->db();}
            public function auth():AuthService{return $this->identity;}
        };
        $this->app->builder()->saveDraft(1,10,$this->source->source->homePageId,['title'=>'Home','slug'=>'/','is_homepage'=>1,'content_mode'=>'blocks','block_stack_json'=>json_encode([
            ['type'=>'cards','heading'=>'Our services','items'=>[['heading'=>'Planning','body'=>'Authored planning details.','image_url'=>$this->photoUrl,'image_alt'=>'Authored planning photo','button'=>['label'=>'Get in touch','url'=>'/contact']]],'style'=>['tone'=>'tint','spacing'=>'roomy','layout'=>'split']],
            ['type'=>'process','heading'=>'Our approach','steps'=>[['heading'=>'Listen first','body'=>'Understand the project.']]],
            ['type'=>'form','heading'=>'Talk to us','enabled'=>true,'collect_phone'=>false,'intro'=>'Tell us what you need.','submit_label'=>'Send message','success_message'=>'Received.','layout'=>'split'],
        ],JSON_THROW_ON_ERROR)],1);
        $this->app->builder()->createPage(1,10,['title'=>'Legacy information','slug'=>'/legacy','hero_heading'=>'Legacy information','hero_body'=>'An existing legacy page.'],1);
        $this->app->builder()->saveDraft(1,10,$this->source->source->contactPageId,['title'=>'Contact','slug'=>'/contact','content_mode'=>'blocks','block_stack_json'=>json_encode([
            ['type'=>'content','heading'=>'Contact our team','body'=>'Keep this existing authored draft.','image_url'=>'','image_alt'=>'','style'=>['tone'=>'light','spacing'=>'normal','layout'=>'stacked']],
        ],JSON_THROW_ON_ERROR)],1);
    }
    public static function photoBytes():string
    {
        return (string)base64_decode('iVBORw0KGgoAAAANSUhEUgAAAKAAAABkCAIAAACO1KzYAAABJUlEQVR4nO3RUUlFARQF0ZvEYEbwywxGMsErYBUzmEI2zFkwAQbW8/b+qXDP/ED/GuB4gOMBjgc4HuB4gOMBjgc4HuB4gOMBjgc4HuB4gOMBjgc4HuB4gOMBjgc4HuB4gOMBjgc4HuB4gOMBjgc4HuB4gOMBjgc4HuB4gOMBjgc4HuB4gOMBjgc4HuB4gOMBjgc4HuB4gOMBjgc4HuB4z8fr+3K/P1/tAO8NAAMGDBgw4IvNAQADBgwYMOCjzQEAAwYMGDDgo80BAAMGDBgw4KPNAQADBgwYMOCjzQEAAwYMGDDgo80BAAMGDBgw4KPNAQADBgwYMOCjzQEAAwYMGDDgo80BAAMGDBgw4KPNAQADBgwYMOCjzQEAAwYMGDDgo80BAAMGDBgw4KPNAQADBgwYMOCjzQEAAwYMGDDgo80BAAMGDBgw4KPNAQADBgwYMOCjzQEAAwYMGDDgo80BAAMGDBjwWeA/ewuZpkQRwmUAAAAASUVORK5CYII=',true);
    }
    /** @return array{status:int,headers:array<string,string>,body:string} */
    public function dispatch(string $method,string $path,array $body=[],array $query=[],array $server=[]):array
    {
        $_SESSION['_csrf_token']='section-library-token';$_SERVER['REQUEST_URI']=$path;
        static $router=null;$router??=(require dirname(__DIR__,2).'/bootstrap/app.php')->router();
        $response=$router->dispatch(new Request($method,$path,$query,$body,'',$server),$this->app);
        return ['status'=>(new \ReflectionProperty(Response::class,'status'))->getValue($response),'headers'=>(new \ReflectionProperty(Response::class,'headers'))->getValue($response),'body'=>(new \ReflectionProperty(Response::class,'body'))->getValue($response)];
    }
    public function snapshot():array
    {
        return ['pages'=>$this->pdo->query('SELECT id,title,current_revision_id,published_revision_id FROM website_pages ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),'revisions'=>(int)$this->pdo->query('SELECT COUNT(*) FROM website_page_revisions')->fetchColumn(),'sections'=>(int)$this->pdo->query('SELECT COUNT(*) FROM website_builder_sections')->fetchColumn(),'operations'=>(int)$this->pdo->query('SELECT COUNT(*) FROM website_builder_section_operations')->fetchColumn(),'audits'=>(int)$this->pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn(),'releases'=>(int)$this->pdo->query('SELECT COUNT(*) FROM website_builder_releases')->fetchColumn()];
    }
    public function close():void { $_SESSION=$this->oldSession;$_SERVER=$this->oldServer;$this->source->cleanup(); }
}
