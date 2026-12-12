<?php
declare(strict_types=1);

use App\SupportDesk\Desk;
use App\SupportDesk\Schema;
use App\SupportDesk\SupportError;
use App\SupportDesk\VisitorAccessCredential;

return [
    'Visitor cookie issues a host-only partitioned HttpOnly credential scoped to one site' => static function (): void {
        $site = 'browser-site-000001';
        $creation = 'fixture-creation-000001';
        $capability = str_repeat('a', 64);
        $name = VisitorAccessCredential::name($site);
        $header = VisitorAccessCredential::set($site, $creation, $capability, 600);
        test_assert_same($name . '=v1.' . $creation . '.' . $capability
            . '; Max-Age=600; Path=/; Secure; HttpOnly; SameSite=None; Partitioned', $header);
        $jar = [$name => 'v1.' . $creation . '.' . $capability];
        test_assert_same(['creationId' => $creation, 'capability' => $capability], VisitorAccessCredential::read($site, $jar));
        test_assert_same(null, VisitorAccessCredential::read('browser-site-000002', $jar));
        test_assert_same($name . '=; Max-Age=0; Path=/; Secure; HttpOnly; SameSite=None; Partitioned',
            VisitorAccessCredential::clear($site));
    },
    'Visitor access cookie fails closed on unknown formats or invalid lifetimes' => static function (): void {
        $site = 'browser-site-000001';
        $name = VisitorAccessCredential::name($site);
        $capability = str_repeat('a', 64);
        test_assert_same(null, VisitorAccessCredential::read($site, [$name => 'v2.fixture-creation-000001.' . $capability]));
        test_assert_same(null, VisitorAccessCredential::read($site, [$name => ['bogus']]));
        test_assert_throws(static fn () => VisitorAccessCredential::set($site, 'fixture-creation-000001', $capability, 86401),
            SupportError::class, 'Invalid visitor access cookie');
        test_assert_throws(static fn () => VisitorAccessCredential::set($site, 'too-short', $capability, 600),
            SupportError::class, 'Invalid visitor access cookie');
    },
    'Cookie receipt is read-only, scoped to the saved site and consumes only live matching access' => static function (): void {
        $db = new PDO('sqlite::memory:');
        $db->exec('CREATE TABLE users (id INTEGER PRIMARY KEY,is_active INTEGER,password_hash TEXT)');
        Schema::install($db);
        $db->exec("INSERT INTO support_workspaces VALUES(1,1,'Synthetic workspace',1,0);
            INSERT INTO support_sites VALUES(1,1,'browser-site-000001','First','https://first.example',1);
            INSERT INTO support_sites VALUES(2,1,'browser-site-000002','Second','https://second.example',1)");
        $now = 1000;
        $desk = new Desk($db, static function () use (&$now): int { return $now; });
        $site = 'browser-site-000001';
        $id = 'fixture-creation-000001';
        $token = str_repeat('a', 64);
        test_assert_same(['state' => 'pending', 'creation_id' => $id], $desk->visitorCookieReceipt($site, $id, $token));
        $ticket = $desk->start($site, $id, $token, 'Synthetic subject', 'Synthetic body');
        $receipt = $desk->visitorCookieReceipt($site, $id, $token);
        test_assert_same(['state' => 'active', 'creation_id' => $id, 'workspace_id' => 1,
            'conversation_id' => (int)$ticket['id'], 'access_expires' => 87400,
            'capability_hash' => hash('sha256', $token)], $receipt);
        test_assert_same(['state' => 'pending', 'creation_id' => $id], $desk->visitorCookieReceipt('browser-site-000002', $id, $token));
        test_assert_throws(static fn () => $desk->visitorCookieReceipt($site, $id, str_repeat('b', 64)),
            SupportError::class, 'Conversation not found');
        $now += 86400;
        test_assert_throws(static fn () => $desk->visitorCookieReceipt($site, $id, $token),
            SupportError::class, 'Conversation not found');
        test_assert_same(1, (int) $db->query('SELECT COUNT(*) FROM support_conversations')->fetchColumn());
        test_assert_same(1, (int) $db->query('SELECT COUNT(*) FROM support_messages')->fetchColumn());
    },
];
