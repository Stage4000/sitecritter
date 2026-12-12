<?php
declare(strict_types=1);

return [
    'Site Health offers new connection checks only while direct hosting delivery is active and not held' => static function (): void {
        $service = ['service_type'=>'website_hosting','status'=>'active','suspension_reason'=>null,'parent_hold_service_id'=>null];
        $mayCheck = App\Services\SiteConnectionService::mayOfferCheck(...);
        test_assert_same(true,$mayCheck($service));
        test_assert_same(true,$mayCheck(['suspension_reason'=>'  '] + $service));
        foreach ([['suspension_reason'=>'Fixture hold'],['parent_hold_service_id'=>4],['status'=>'on_hold'],
            ['status'=>'suspending'],['status'=>'suspended'],['status'=>'reactivating'],['status'=>'runtime_ready'],
            ['service_type'=>'email_service']] as $change) {
            test_assert_same(false,$mayCheck($change + $service));
        }
    },

    'Site overview refreshes role and activation and denies foreign service reads before health rendering' => static function (): void {
        $auth=new class extends App\Services\AuthService {
            public ?array $current=['id'=>1,'customer_id'=>1,'roles'=>['customer']];public int $refreshes=0;
            public function __construct() {}
            public function refreshUser():?array {$this->refreshes++;return $this->current;}
            public function user():?array {return $this->current;}
            public function hasRole(string $role):bool {return in_array($role,$this->current['roles']??[],true);}
        };
        $app=new class($auth) extends App\Application {
            public int $reads=0;public string $destination='';
            public function __construct(private readonly App\Services\AuthService $identity){parent::__construct([]);}
            public function auth():App\Services\AuthService {return $this->identity;}
            public function services():App\Services\ServiceQueryService {
                $this->reads++;
                return new class extends App\Services\ServiceQueryService {
                    public function __construct(){}
                    public function forCustomer(int $customerId,int $serviceId):?array {
                        test_assert_same(1,$customerId);test_assert_same(20,$serviceId);return null;
                    }
                };
            }
            public function redirect(string $url,int $status=302):App\Http\Response {$this->destination=$url;return new App\Http\Response('',$status);}
            public function render(string $template,array $data=[],int $status=200):App\Http\Response {throw new RuntimeException('Denied request must never render health data');}
        };
        $controller=new App\Controllers\CustomerController($app);
        $request=new App\Http\Request('GET','/services/20',[],[],'',[],[],['id'=>'20']);
        $session=$_SESSION??[];
        try {
            $_SESSION=[];
            foreach([null,['id'=>1,'customer_id'=>1,'roles'=>[]],['id'=>1,'customer_id'=>1,'roles'=>['member']],['id'=>1,'customer_id'=>1,'roles'=>['admin']]] as $user){
                $auth->current=$user;$controller->serviceDetail($request);test_assert_same(0,$app->reads);
                test_assert_same(in_array('admin',$user['roles']??[],true)?'/admin':'/login',$app->destination);
            }
            $auth->current=['id'=>1,'customer_id'=>1,'roles'=>['customer']];$controller->serviceDetail($request);
            test_assert_same(1,$app->reads);test_assert_same('/dashboard',$app->destination);test_assert_same(5,$auth->refreshes);
        } finally {$_SESSION=$session;}
    },
    'Site query SQL refuses foreign or absent service IDs without hydrating domains certificates or backups' => static function (): void {
        $app=new App\Application(['db'=>['dsn'=>'sqlite::memory:','user'=>'','pass'=>'','options'=>[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]]]);
        $pdo=$app->db()->pdo();
        $pdo->exec('CREATE TABLE customers(id INTEGER,name TEXT);CREATE TABLE products(id INTEGER,name TEXT);
            CREATE TABLE plans(id INTEGER,product_id INTEGER,name TEXT,storage_gb INTEGER,email_accounts INTEGER,builder_enabled INTEGER);
            CREATE TABLE services(id INTEGER,customer_id INTEGER,plan_id INTEGER,service_type TEXT,parent_service_id INTEGER);
            INSERT INTO customers VALUES(1,"Owner"),(2,"Other");INSERT INTO products VALUES(1,"Hosting");
            INSERT INTO plans VALUES(1,1,"Plan",5,0,1);INSERT INTO services VALUES(10,1,1,"website_hosting",NULL),(20,2,1,"website_hosting",NULL),(21,1,1,"email_service",20);');
        foreach([[1,20],[2,10],[1,999],[1,21]] as [$customer,$service]){test_assert_same(null,$app->services()->forCustomer($customer,$service));}
        test_assert_same(3,(int)$pdo->query('SELECT COUNT(*) FROM services')->fetchColumn());
    },
];
