<?php
declare(strict_types=1);

use App\SupportDesk\Desk;
use App\SupportDesk\Schema;
use App\SupportDesk\SupportError;

final class SupportCommitFixture extends PDO
{
    public bool $acknowledge = false;
    public bool $commitBeforeFailure = false;

    public function commit(): bool
    {
        if ($this->acknowledge) { return parent::commit(); }
        if ($this->commitBeforeFailure) { parent::commit(); }
        return false;
    }
}

return [
    'support failures distinguish an initial read from updates and uncertain writes' => static function (): void {
        $welcome = SupportError::unavailableMessage('GET', 'workspaces');
        test_assert_true(str_contains($welcome, 'Reload the page'));
        test_assert_same(false, str_contains($welcome, 'operation ID'));
        foreach (['bootstrap', 'inbox', 'messages', ''] as $action) {
            $read = SupportError::unavailableMessage('GET', $action);
            test_assert_true(str_contains($read, 'Try again'));
            test_assert_same(false, str_contains($read, 'operation ID'));
            test_assert_same(false, str_contains(strtolower($read), 'reload'));
        }
        foreach (['remember', 'revoke-device', 'revoke-other-devices'] as $action) {
            test_assert_same('Device change could not be confirmed. Refresh your device list before trying again.',
                SupportError::unavailableMessage('POST', $action));
        }
        foreach (['reply', 'update', 'workspaces'] as $action) {
            test_assert_same('Request could not be confirmed. Retry using the same operation ID.',
                SupportError::unavailableMessage('POST', $action));
        }
    },
    'support does not acknowledge an unconfirmed commit and retries only the same operation identity' => static function (): void {
        foreach ([false, true] as $committed) {
            $db = new SupportCommitFixture('sqlite::memory:');
            $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $db->exec('CREATE TABLE users (id INTEGER PRIMARY KEY,is_active INTEGER,password_hash TEXT)');
            Schema::install($db);
            $db->exec("INSERT INTO support_workspaces VALUES (1,1,'Synthetic',1,0);
                INSERT INTO support_sites VALUES (1,1,'synthetic-site-0001','Fixture','https://fixture.example',1)");
            $db->commitBeforeFailure = $committed;
            $desk = new Desk($db);
            $operation = static fn (): array => $desk->start('synthetic-site-0001', 'creation-identity-01',
                str_repeat('a', 64), 'Synthetic ticket', 'Synthetic message');
            test_assert_throws($operation, RuntimeException::class, 'commit could not be confirmed');
            test_assert_same(false, $db->inTransaction());
            test_assert_same($committed ? 1 : 0, (int) $db->query('SELECT COUNT(*) FROM support_messages')->fetchColumn());
            $db->acknowledge = true;
            $id = $operation()['id'];
            test_assert_same($id, $operation()['id']);
            test_assert_same(1, (int) $db->query('SELECT COUNT(*) FROM support_conversations')->fetchColumn());
            test_assert_same(1, (int) $db->query('SELECT COUNT(*) FROM support_messages')->fetchColumn());
            test_assert_same(1, (int) $db->query('SELECT COUNT(*) FROM support_events')->fetchColumn());
        }
    },
];
