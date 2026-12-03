<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';
require dirname(__DIR__) . '/Support/StoreEstimatesFixture.php';

with_store_estimates_fixture(static function(callable $send, PDO $db, object $fixture, App\Application $app, App\Services\AuthService $auth): void {
    // Separate connection on this fixture's file allows a real commit followed by lost acknowledgement.
    $connection = new class('sqlite:' . $fixture->root . '/fixture.sqlite', null, null,
        [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]) extends PDO {
        public bool $loseAcknowledgement = false;
        public function commit(): bool
        {
            $committed = parent::commit();
            if ($committed && $this->loseAcknowledgement) {
                $this->loseAcknowledgement = false;
                throw new RuntimeException('synthetic-post-commit-acknowledgement');
            }
            return $committed;
        }
    };
    $connection->sqliteCreateFunction('NOW', static fn(): string => gmdate('Y-m-d H:i:s'));
    $connection->exec('PRAGMA foreign_keys=ON');
    (new ReflectionProperty(App\Database\Database::class, 'pdo'))->setValue($app->db(), $connection);
    $state = static fn(): array => estimate_database_state($db) + ['published'=>scandir($fixture->root.'/published')];
    $armed = false;
    echo "{\"ready\":true}\n"; flush();
    while (($line=fgets(STDIN))!==false) {
        $input=json_decode($line,true,64,JSON_THROW_ON_ERROR);
        if (($input['control']??'')==='lose-next-commit') { $armed=true; echo json_encode(['status'=>200,'headers'=>[],'body'=>'','state'=>$state()],JSON_THROW_ON_ERROR)."\n";flush();continue; }
        $form=$input['form']??[];
        if (isset($input['formEncoded'])) { parse_str($input['formEncoded'],$form); }
        $hold=(bool)($input['holdOperations']??false);
        if ($hold) { $db->exec('ALTER TABLE website_store_estimate_operations RENAME TO held_estimate_operations'); }
        if ($input['failAudit']??false) { $db->exec("CREATE TRIGGER deny_estimate_audit BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(ABORT,'synthetic-audit-fault'); END"); }
        if ($armed && ($input['method']??'GET')==='POST') { $connection->loseAcknowledgement=true;$armed=false; }
        try {
            $result=$send($input['method']??'GET',$input['path'],$form,
                ($input['signedOut']??false)?null:($input['customer']??1),$input['roles']??['customer']);
        } finally {
            $connection->loseAcknowledgement=false;
            if ($hold) { $db->exec('ALTER TABLE held_estimate_operations RENAME TO website_store_estimate_operations'); }
            if ($input['failAudit']??false) { $db->exec('DROP TRIGGER deny_estimate_audit'); }
        }
        $result['state']=$state();
        echo json_encode($result,JSON_THROW_ON_ERROR)."\n";flush();
    }
});
