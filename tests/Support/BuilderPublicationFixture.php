<?php

declare(strict_types=1);
namespace Tests\Support;

use App\Application;
use App\Services\BuilderRedirectPublication;
use PDO;
require_once __DIR__ . '/BuilderSocialLinksFixture.php';

final class BuilderPublicationFixture
{
    public readonly BuilderSocialLinksFixture $source;
    public readonly Application $app;
    public readonly BuilderRedirectPublication $publication;
    public function __construct(int $draftSaveService = 0)
    {
        $this->source = new BuilderSocialLinksFixture();
        $config = $this->source->application()->config();
        $config['builder']['release_bindings'][10] = ['website_id' => 20, 'customer_id' => 1, 'origin' => 'https://site.customer-1.invalid'];
        $config['builder_project_draft_save_service'] = $draftSaveService;
        $config['paths']['views'] = dirname(__DIR__, 2) . '/views';
        $this->app = new Application($config);
        $pdo = $this->app->db()->pdo();
        if ($pdo instanceof \Pdo\Sqlite) { $pdo->createFunction('NOW', static fn (): string => '2026-11-17 00:00:00'); }
        else { $pdo->sqliteCreateFunction('NOW', static fn (): string => '2026-11-17 00:00:00'); }
        $pdo->exec("ALTER TABLE customers ADD COLUMN status TEXT NOT NULL DEFAULT 'active'; ALTER TABLE services ADD COLUMN suspension_reason TEXT;
            ALTER TABLE users ADD COLUMN customer_id INTEGER; ALTER TABLE users ADD COLUMN is_active INTEGER;
            CREATE TABLE roles (id INTEGER PRIMARY KEY, name TEXT); CREATE TABLE user_roles(user_id INTEGER,role_id INTEGER);
            INSERT INTO users VALUES (1,'Sample owner',1,1); INSERT INTO roles VALUES (1,'customer'),(2,'admin'); INSERT INTO user_roles VALUES(1,1);
            ALTER TABLE domains ADD COLUMN customer_id INTEGER; ALTER TABLE domains ADD COLUMN status TEXT; ALTER TABLE domains ADD COLUMN is_primary INTEGER;
            INSERT INTO domains VALUES(1,10,'site.customer-1.invalid',1,'dns_ready',1);
            ALTER TABLE website_assets ADD COLUMN public_path TEXT; ALTER TABLE website_assets ADD COLUMN stored_name TEXT; ALTER TABLE website_assets ADD COLUMN alt_text TEXT;");
        $this->app->builder()->saveDraft(1,10,$this->source->homePageId,['title'=>'Home','slug'=>'/','is_homepage'=>1,'hero_heading'=>'Home','hero_body'=>'Public sample home.'],null);
        $this->app->builder()->saveDraft(1,10,$this->source->contactPageId,['title'=>'Contact','slug'=>'/contact','hero_heading'=>'Contact','hero_body'=>'Contact our sample team.'],null);
        $this->publication = new BuilderRedirectPublication($this->app);
    }
    public function revision(): int {return (int) $this->publication->context(1,10)['redirect_state']['revision'];}
    public function publish(): string {return $this->publication->publish(1,10,1,$this->revision(),$this->publication->review(1,10)['candidate']['id']);}
    public function rename(string $slug='/reach'): void {$this->app->builder()->saveDraft(1,10,$this->source->contactPageId,['title'=>'Contact','slug'=>$slug,'hero_heading'=>'Contact','hero_body'=>'Updated sample contact.'],null);}
    public function cleanup(): void {$this->source->cleanup();}
}
