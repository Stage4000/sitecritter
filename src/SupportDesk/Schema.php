<?php
declare(strict_types=1);
namespace App\SupportDesk;

use PDO;

/** Additive, explicit installation; never runs during a web request. */
final class Schema
{
    public static function install(PDO $db): void
    {
        $mysql = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
        if (!in_array($db->getAttribute(PDO::ATTR_DRIVER_NAME), ['mysql', 'sqlite'], true)) {
            throw new \RuntimeException('Support requires MySQL or SQLite.');
        }
        $id = $mysql ? 'BIGINT PRIMARY KEY AUTO_INCREMENT' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
        $opaque = $mysql ? 'VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin' : 'VARCHAR(64)';
        $tables = [
            "CREATE TABLE IF NOT EXISTS support_workspaces (
                id $id, customer_id BIGINT NULL, name VARCHAR(160) NOT NULL,
                enabled INTEGER NOT NULL DEFAULT 0, created_at BIGINT NOT NULL)",
            "CREATE TABLE IF NOT EXISTS support_members (
                workspace_id BIGINT NOT NULL, user_id BIGINT NOT NULL,
                role VARCHAR(20) NOT NULL, active INTEGER NOT NULL DEFAULT 1,
                PRIMARY KEY (workspace_id, user_id))",
            "CREATE TABLE IF NOT EXISTS support_sites (
                id $id, workspace_id BIGINT NOT NULL, public_key VARCHAR(64) NOT NULL UNIQUE,
                name VARCHAR(160) NOT NULL, origin VARCHAR(255) NOT NULL, enabled INTEGER NOT NULL DEFAULT 0)",
            "CREATE TABLE IF NOT EXISTS support_conversations (
                id $id, workspace_id BIGINT NOT NULL, site_id BIGINT NOT NULL,
                requester_hash VARCHAR(64) NOT NULL, requester_expires BIGINT NOT NULL,
                creation_key VARCHAR(64) NOT NULL, subject VARCHAR(160) NOT NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'open', assigned_user_id BIGINT NULL,
                version BIGINT NOT NULL DEFAULT 1, created_at BIGINT NOT NULL, updated_at BIGINT NOT NULL,
                UNIQUE (site_id, creation_key))",
            "CREATE TABLE IF NOT EXISTS support_messages (
                id $id, workspace_id BIGINT NOT NULL, conversation_id BIGINT NOT NULL,
                author_kind VARCHAR(20) NOT NULL, author_id BIGINT NOT NULL,
                client_id VARCHAR(64) NOT NULL, visibility VARCHAR(20) NOT NULL,
                body TEXT NOT NULL, created_at BIGINT NOT NULL,
                UNIQUE (conversation_id, author_kind, author_id, client_id))",
            "CREATE TABLE IF NOT EXISTS support_events (
                id $id, workspace_id BIGINT NOT NULL, conversation_id BIGINT NOT NULL,
                kind VARCHAR(30) NOT NULL, message_id BIGINT NULL,
                actor_id BIGINT NULL, version BIGINT NOT NULL, created_at BIGINT NOT NULL)",
            "CREATE TABLE IF NOT EXISTS support_assignment_events (
                id $id, workspace_id BIGINT NOT NULL, conversation_id BIGINT NOT NULL,
                assigned_user_id BIGINT NULL, actor_user_id BIGINT NOT NULL,
                version BIGINT NOT NULL, created_at BIGINT NOT NULL)",
            "CREATE TABLE IF NOT EXISTS support_reads (
                workspace_id BIGINT NOT NULL, conversation_id BIGINT NOT NULL,
                user_id BIGINT NOT NULL, message_id BIGINT NOT NULL,
                PRIMARY KEY (workspace_id, conversation_id, user_id))",
            "CREATE TABLE IF NOT EXISTS support_devices (
                selector VARCHAR(32) PRIMARY KEY, secret_hash VARCHAR(64) NOT NULL,
                user_id BIGINT NOT NULL,workspace_id BIGINT NOT NULL,password_fingerprint VARCHAR(64) NOT NULL,
                expires_at BIGINT NOT NULL,idle_until BIGINT NOT NULL,revoked INTEGER NOT NULL DEFAULT 0,
                created_at BIGINT NOT NULL)",
            "CREATE TABLE IF NOT EXISTS support_workspace_settings (
                workspace_id BIGINT PRIMARY KEY, version BIGINT NOT NULL, recovery_days INTEGER NOT NULL DEFAULT 0)",
            "CREATE TABLE IF NOT EXISTS support_site_settings (
                site_id BIGINT PRIMARY KEY, color VARCHAR(7) NOT NULL)",
            "CREATE TABLE IF NOT EXISTS support_admin_operations (
                user_id BIGINT NOT NULL, operation_id VARCHAR(64) NOT NULL, request_hash VARCHAR(64) NOT NULL,
                workspace_id BIGINT NOT NULL, result_json TEXT NOT NULL, created_at BIGINT NOT NULL,
                PRIMARY KEY(user_id,operation_id))",
            "CREATE TABLE IF NOT EXISTS support_admin_events (
                id $id, workspace_id BIGINT NOT NULL, user_id BIGINT NOT NULL, kind VARCHAR(40) NOT NULL,
                version BIGINT NOT NULL, details_json TEXT NOT NULL, created_at BIGINT NOT NULL)",
            "CREATE TABLE IF NOT EXISTS support_requester_keys (
                conversation_id BIGINT PRIMARY KEY, proof_hash VARCHAR(64) NOT NULL,
                expires_at BIGINT NOT NULL, revoked INTEGER NOT NULL DEFAULT 0)",
            "CREATE TABLE IF NOT EXISTS support_recovery_operations (
                conversation_id BIGINT NOT NULL, operation_id VARCHAR(64) NOT NULL, request_hash VARCHAR(64) NOT NULL,
                access_expires BIGINT NOT NULL, created_at BIGINT NOT NULL, PRIMARY KEY(conversation_id,operation_id))",
            "CREATE TABLE IF NOT EXISTS support_recovery_enrollments (
                conversation_id BIGINT NOT NULL,operation_id $opaque NOT NULL,request_hash $opaque NOT NULL,
                original_creation_proof_hash $opaque NOT NULL,result_state_token $opaque NOT NULL,
                result_action VARCHAR(8) NOT NULL,access_expires BIGINT NOT NULL,recovery_expires BIGINT NOT NULL,
                created_at BIGINT NOT NULL,PRIMARY KEY(conversation_id,operation_id))",
            "CREATE TABLE IF NOT EXISTS support_limits (
                scope_key VARCHAR(64) PRIMARY KEY,hits BIGINT NOT NULL,expires_at BIGINT NOT NULL)",
            "CREATE TABLE IF NOT EXISTS support_builder_widgets (
                website_id BIGINT PRIMARY KEY,site_id BIGINT NULL,version BIGINT NOT NULL,updated_at BIGINT NOT NULL)",
            "CREATE TABLE IF NOT EXISTS support_builder_operations (
                user_id BIGINT NOT NULL,operation_id VARCHAR(64) NOT NULL,request_hash VARCHAR(64) NOT NULL,
                website_id BIGINT NOT NULL,result_json TEXT NOT NULL,created_at BIGINT NOT NULL,
                PRIMARY KEY(user_id,operation_id))",
        ];
        foreach ($tables as $sql) { $db->exec($sql . ($mysql ? ' ENGINE=InnoDB' : '')); }
        $activityIndex = 'sc_support_conversations_activity';
        if ($mysql) {
            $existing = $db->query("SHOW INDEX FROM support_conversations WHERE Key_name='sc_support_conversations_activity'");
            if ($existing === false) { throw new \RuntimeException('Could not inspect the Support activity index.'); }
            if ($existing->fetchColumn() === false) {
                $db->exec("CREATE INDEX $activityIndex ON support_conversations(workspace_id, updated_at, id)");
            }
        } else {
            $db->exec("CREATE INDEX IF NOT EXISTS $activityIndex ON support_conversations(workspace_id, updated_at, id)");
        }
        $eventIndex = 'sc_support_events_workspace';
        if ($mysql) {
            $existing = $db->query("SHOW INDEX FROM support_events WHERE Key_name='sc_support_events_workspace'");
            if ($existing === false) { throw new \RuntimeException('Could not inspect the Support event index.'); }
            if ($existing->fetchColumn() === false) {
                $db->exec("CREATE INDEX $eventIndex ON support_events(workspace_id, id)");
            }
        } else {
            $db->exec("CREATE INDEX IF NOT EXISTS $eventIndex ON support_events(workspace_id, id)");
        }
        foreach (['sc_support_assignment_recipient' => '(workspace_id, assigned_user_id, id)',
            'sc_support_assignment_ticket' => '(workspace_id, conversation_id, id)'] as $name => $columns) {
            if ($mysql) {
                $existing = $db->query("SHOW INDEX FROM support_assignment_events WHERE Key_name='$name'");
                if ($existing === false) { throw new \RuntimeException('Could not inspect the Support assignment index.'); }
                if ($existing->fetchColumn() === false) { $db->exec("CREATE INDEX $name ON support_assignment_events$columns"); }
            } else {
                $db->exec("CREATE INDEX IF NOT EXISTS $name ON support_assignment_events$columns");
            }
        }
    }
}
