<?php
declare(strict_types=1);

/** A real SQLite connection with one precise driver fault, never a live database. */
function integrationStorageApp(PDO $connection): App\Application
{
    return new class($connection) extends App\Application {
        private App\Database\Database $fixtureDatabase;
        public function __construct(PDO $connection) {
            parent::__construct([]);
            $this->fixtureDatabase = new class($connection) extends App\Database\Database {
                public function __construct(private readonly PDO $connection) {}
                public function pdo(): PDO { return $this->connection; }
            };
        }
        public function db(): App\Database\Database { return $this->fixtureDatabase; }
        public function auth(): App\Services\AuthService {
            return new class extends App\Services\AuthService {
                public function __construct() {}
                public function refreshUser(): ?array { return ['id'=>1,'roles'=>['admin']]; }
            };
        }
    };
}

return [
    'a missing billing clock result returns unavailable history instead of fabricated zero payments or a fatal error' => static function (): void {
        $db = new class('sqlite::memory:') extends PDO {
            public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false {
                return $query === 'SELECT CURRENT_TIMESTAMP' ? false : parent::query(...func_get_args());
            }
        };
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->exec('CREATE TABLE users(id INTEGER PRIMARY KEY,is_active INTEGER);INSERT INTO users VALUES(1,1);
            CREATE TABLE platform_owner(singleton INTEGER PRIMARY KEY,user_id INTEGER);INSERT INTO platform_owner VALUES(1,1)');
        $prior = $_SESSION ?? [];
        try {
            $_SESSION = [];
            test_assert_same(['available'=>false,'rows'=>[]], (new App\Services\AdminPaymentHistory(integrationStorageApp($db)))->recent());
        } finally { $_SESSION = $prior; }
    },
    'a failed catalog engine probe refuses editing and rolls back its owned transaction' => static function (): void {
        $db = new class('sqlite::memory:') extends PDO {
            public function getAttribute(int $attribute): mixed {
                return $attribute === PDO::ATTR_DRIVER_NAME ? 'mysql' : parent::getAttribute($attribute);
            }
            public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false {
                return str_contains($query, 'information_schema.TABLES') ? false : parent::query(...func_get_args());
            }
        };
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $catalog = new App\Services\CatalogService(integrationStorageApp($db));
        test_assert_throws(static fn () => $catalog->updateProductPlan(1,
            ['product_name'=>'Fixture product','description'=>'Fixture only','plan_name'=>'Fixture plan','edit_version'=>str_repeat('a',64),'price'=>'12.50'],1),
            RuntimeException::class, 'not currently authorized');
        test_assert_true(!$db->inTransaction());
    },
];
