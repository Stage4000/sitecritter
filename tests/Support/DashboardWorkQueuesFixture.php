<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Services\DashboardWorkQueues;
use PDO;

/** Only the columns needed for aggregate reads, with deliberately mixed site ownership. */
final class DashboardWorkQueuesFixture
{
    public readonly PDO $pdo;
    public array $user = ['id' => 7, 'customer_id' => 1, 'roles' => ['customer'], 'auth_generation' => 3];
    public array $services = [];

    public function __construct()
    {
        $db = $this->pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $db->exec(<<<'SQL'
            CREATE TABLE customers(id INTEGER PRIMARY KEY, status TEXT);
            CREATE TABLE users(id INTEGER PRIMARY KEY, customer_id INTEGER, is_active INTEGER, auth_generation INTEGER);
            CREATE TABLE roles(id INTEGER PRIMARY KEY, name TEXT);
            CREATE TABLE user_roles(user_id INTEGER, role_id INTEGER);
            CREATE TABLE services(id INTEGER PRIMARY KEY, customer_id INTEGER, plan_id INTEGER, status TEXT,
                service_type TEXT, parent_hold_service_id INTEGER, parent_service_id INTEGER, suspension_reason TEXT);
            CREATE TABLE plans(id INTEGER PRIMARY KEY, builder_enabled INTEGER);
            CREATE TABLE websites(id INTEGER PRIMARY KEY, service_id INTEGER, builder_enrolled INTEGER);
            INSERT INTO customers VALUES (1,'active'), (2,'active');
            INSERT INTO users VALUES (7,1,1,3), (8,2,1,3);
            INSERT INTO roles VALUES (1,'customer'), (2,'admin');
            INSERT INTO user_roles VALUES (7,1), (8,1);
            INSERT INTO plans VALUES (1,1);

            CREATE TABLE website_pages(id INTEGER PRIMARY KEY, website_id INTEGER);
            CREATE TABLE website_form_submissions(website_id INTEGER, page_id INTEGER, source_page_id INTEGER,
                source_page_title TEXT, inbox_reviewed_at TEXT, inbox_archived_at TEXT);
            INSERT INTO website_pages VALUES (1,110),(2,111),(3,119);
            INSERT INTO website_form_submissions VALUES
                (110,1,1,'Private landing page',NULL,NULL), (110,NULL,77,'Detached page',NULL,NULL),
                (110,1,1,'Read','yesterday',NULL), (110,1,1,'Filed',NULL,'today'),
                (110,2,2,'Wrong website',NULL,NULL), (110,1,2,'Mismatched source',NULL,NULL),
                (110,NULL,NULL,NULL,NULL,NULL), (111,2,NULL,NULL,NULL,NULL),
                (119,3,3,'Neighbor only',NULL,NULL);

            CREATE TABLE forum_categories(id INTEGER PRIMARY KEY, website_id INTEGER);
            CREATE TABLE forum_threads(id INTEGER PRIMARY KEY, category_id INTEGER);
            CREATE TABLE forum_thread_reports(id INTEGER PRIMARY KEY, thread_id INTEGER);
            CREATE TABLE forum_report_decisions(report_id INTEGER, revision INTEGER, is_resolved INTEGER);
            INSERT INTO forum_categories VALUES (1,110),(2,112),(3,119);
            INSERT INTO forum_threads VALUES (1,1),(2,2),(3,3);
            INSERT INTO forum_thread_reports VALUES (1,1),(2,1),(3,1),(4,2),(5,3);
            INSERT INTO forum_report_decisions VALUES (1,1,1),(1,2,0),(2,1,0),(2,2,1);

            CREATE TABLE website_articles(id INTEGER PRIMARY KEY, website_id INTEGER, revision INTEGER);
            CREATE TABLE website_article_revisions(article_id INTEGER, revision INTEGER);
            CREATE TABLE website_blog_scheduled_releases(article_id INTEGER, website_id INTEGER, service_id INTEGER,
                customer_id INTEGER, article_revision INTEGER, plan_version INTEGER, planned_at_utc TEXT,
                expected_generation INTEGER, status TEXT);
            CREATE TABLE website_blog_publication_plans(article_id INTEGER, article_revision INTEGER, plan_version INTEGER,
                planned_at_utc TEXT, cancelled INTEGER);
            CREATE TABLE website_blog_release_heads(website_id INTEGER, generation INTEGER);
            INSERT INTO website_articles VALUES (1,110,2),(2,110,1),(3,110,1),(4,110,1),(5,113,1),(6,110,1);
            INSERT INTO website_article_revisions SELECT id,revision FROM website_articles;
            INSERT INTO website_blog_publication_plans SELECT id,1,1,'2030-04-20 09:00:00',id=4 FROM website_articles;
            INSERT INTO website_blog_scheduled_releases
                SELECT id,website_id,website_id-100,1,1,1,'2030-04-20 09:00:00',0,'scheduled' FROM website_articles;
            UPDATE website_blog_scheduled_releases SET status='selected' WHERE article_id=3;
            UPDATE website_blog_scheduled_releases SET status='needs_review' WHERE article_id IN (4,6);
            UPDATE website_blog_scheduled_releases SET customer_id=2 WHERE article_id=6;
            INSERT INTO website_blog_release_heads VALUES (113,1);
        SQL);
        $names = [
            10 => 'Salt Mill Bakery', 11 => 'Studio North', 12 => 'Harbour & Pine', 13 => 'The Paper Garden',
            14 => 'Field Notes', 15 => 'Café <em>Étoile</em>', 19 => 'Another customer',
        ];
        foreach ($names as $id => $name) {
            $website = $id + 100;
            $owner = $id === 19 ? 2 : 1;
            $builder = (int) ($id !== 11);
            $db->exec("INSERT INTO services VALUES ($id,$owner,1,'active','website_hosting',NULL,NULL,NULL);
                INSERT INTO websites VALUES ($website,$id,$builder)");
            if ($id === 14 || $id === 15) {
                $db->exec("INSERT INTO website_form_submissions VALUES ($website,NULL,$id,'Contact',NULL,NULL)");
            }
            $this->services[$id] = [
                'id' => $id, 'customer_id' => $owner, 'service_type' => 'website_hosting', 'name' => $name,
                'status' => 'active', 'billing_status' => 'paid', 'plan_name' => 'Studio', 'product_name' => 'Hosting',
                'builder_enabled' => 1, 'dashboard_domains' => ['site' . $id . '.example.invalid'],
                'website' => ['id' => $website, 'service_id' => $id, 'builder_enrolled' => $builder,
                    'name' => $name, 'pages' => [], 'publish_status' => 'draft'],
            ];
        }
    }

    public function queues(string $search = '', string $status = ''): array
    {
        return DashboardWorkQueues::forCustomer($this->pdo, $this->user, $this->services, $search, $status);
    }
}
