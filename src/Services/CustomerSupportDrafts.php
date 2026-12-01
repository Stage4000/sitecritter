<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use DomainException;
use PDO;
use RuntimeException;
use stdClass;

final class CustomerSupportDrafts
{
    /** @var array<string,array{string,string,string,int}> */
    private const FIELDS = [
        'hero_heading' => ['hero', 'heading', 'Main heading', 300],
        'hero_subheading' => ['hero', 'subheading', 'Main subheading', 600],
        'hero_body' => ['hero', 'body', 'Introduction', 12000],
        'content_heading' => ['content', 'heading', 'Content heading', 300],
        'content_body' => ['content', 'body', 'Main content', 12000],
    ];

    public function __construct(private readonly Application $app)
    {
    }

    /** @return list<array<mixed>> */
    public function pages(int $customer, int $service): array
    {
        $statement = $this->app->db()->prepare(
            'SELECT p.id, p.title
             FROM website_pages p JOIN websites w ON w.id = p.website_id
             JOIN services s ON s.id = w.service_id JOIN plans pl ON pl.id = s.plan_id
             WHERE s.id = :service AND s.customer_id = :customer AND s.service_type = :type
               AND w.builder_enrolled = 1 AND pl.builder_enabled = 1 AND p.current_revision_id IS NOT NULL
             ORDER BY p.id LIMIT 100'
        );
        $statement->execute(['service' => $service, 'customer' => $customer, 'type' => 'website_hosting']);
        return array_values($statement->fetchAll(PDO::FETCH_ASSOC));
    }

    /** @return array{title:string,revision:int,fields:array<string,array{label:string,value:string,limit:int}>} */
    public function editor(int $customer, int $service, int $page): array
    {
        $row = $this->page($customer, $service, $page);
        $schema = $this->schema((string) $row['content_json']);
        $sections = $this->sections($schema);
        $fields = [];
        foreach (self::FIELDS as $name => [$type, $key, $label, $limit]) {
            $value = $sections[$type]->{$key} ?? null;
            if (is_string($value)) {
                $fields[$name] = ['label' => $label, 'value' => $value, 'limit' => $limit];
            }
        }
        return ['title' => (string) $row['title'], 'revision' => (int) $row['current_revision_id'], 'fields' => $fields];
    }

    /**
     * @param array{grant_id:int,admin_id:int,customer_id:int} $session
     * @param array<string,string> $input
     */
    public function save(array $session, ?int $target, int $service, int $page, int $expectedRevision, array $input): void
    {
        if ($input === [] || array_diff_key($input, self::FIELDS) !== []) {
            throw new DomainException('No allowed draft edits were submitted.');
        }
        foreach ($input as $name => $value) {
            if (preg_match('//u', $value) !== 1 || str_contains($value, "\0")) {
                throw new DomainException('A text field exceeded its limit or was invalid.');
            }
            // HTML maxlength counts UTF-16 code units, after textarea line-ending normalization.
            $text = str_replace("\r\n", "\n", $value);
            $characters = preg_match_all('/./us', $text);
            $supplementary = preg_match_all('/[\x{10000}-\x{10FFFF}]/u', $text);
            if ($characters === false || $supplementary === false || $characters + $supplementary > self::FIELDS[$name][3]) {
                throw new DomainException('A text field exceeded its limit or was invalid.');
            }
        }
        $customer = $session['customer_id'];
        $admin = $session['admin_id'];
        $pdo = $this->app->db()->pdo();
        BuilderDraftTransaction::run($pdo, function () use ($pdo, $session, $admin, $target, $customer, $service, $page, $expectedRevision, $input): void {
            $this->assertSwitch($session, $admin, $target);
            $row = $this->page($customer, $service, $page, true);
            if ((int) $row['current_revision_id'] !== $expectedRevision) {
                throw new DomainException('The draft changed. Reload the editor before trying again.');
            }
            $schema = $this->schema((string) $row['content_json']);
            $sections = $this->sections($schema);
            $changed = false;
            foreach ($input as $name => $value) {
                [$type, $key] = self::FIELDS[$name];
                $section = $sections[$type] ?? null;
                if (!$section || !is_string($section->{$key} ?? null)) {
                    throw new DomainException('This draft section cannot be edited from support.');
                }
                if ($section->{$key} !== $value) {
                    $section->{$key} = $value;
                    $changed = true;
                }
            }
            if (!$changed) {
                return;
            }
            $this->assertSwitch($session, $admin, $target);
            // The real actor and original target are recorded before any draft writes, in this transaction.
            $this->app->audit()->log($admin, 'customer.support_draft_write', 'website_page', $page, [
                'support_grant_id' => $session['grant_id'], 'customer_id' => $customer, 'customer_user_id' => $target,
                'service_id' => $service, 'previous_revision_id' => $expectedRevision,
            ]);
            $statement = $this->app->db()->prepare(
                'INSERT INTO website_page_revisions (page_id, revision_number, content_json, created_at)
                 VALUES (:page, :number, :content, CURRENT_TIMESTAMP)'
            );
            $statement->execute([
                'page' => $page, 'number' => (int) $row['latest_revision_number'] + 1,
                'content' => json_encode($schema, JSON_THROW_ON_ERROR),
            ]);
            $next = (int) $pdo->lastInsertId();
            $update = $this->app->db()->prepare(
                'UPDATE website_pages SET current_revision_id = :next, updated_at = CURRENT_TIMESTAMP
                 WHERE id = :id AND current_revision_id = :previous'
            );
            $update->execute(['next' => $next, 'id' => $page, 'previous' => $expectedRevision]);
            if ($next < 1 || $update->rowCount() !== 1) {
                throw new RuntimeException('The support draft write could not be confirmed.');
            }
        });
    }

    /** @param array{grant_id:int,admin_id:int,customer_id:int} $session */
    private function assertSwitch(array $session, int $admin, ?int $target): void
    {
        $actor = (new CustomerSupportGrants($this->app))->admit($session, $admin, true);
        if (!$actor || ($actor['support_mode'] ?? null) !== 'admin_switch' || CustomerSupportGrants::id($actor['id'] ?? null) !== $target) {
            throw new DomainException('The support session expired or is no longer authorized.');
        }
    }

    /** @return array<mixed> */
    private function page(int $customer, int $service, int $page, bool $forUpdate = false): array
    {
        $lock = $forUpdate && $this->app->db()->pdo()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        $statement = $this->app->db()->prepare(
            'SELECT p.title, p.current_revision_id, r.content_json,
                    (SELECT MAX(history.revision_number) FROM website_page_revisions history WHERE history.page_id = p.id) AS latest_revision_number
             FROM website_pages p JOIN websites w ON w.id = p.website_id
             JOIN services s ON s.id = w.service_id JOIN plans pl ON pl.id = s.plan_id
             JOIN website_page_revisions r ON r.id = p.current_revision_id AND r.page_id = p.id
             WHERE p.id = :page AND s.id = :service AND s.customer_id = :customer AND s.service_type = :type
               AND w.builder_enrolled = 1 AND pl.builder_enabled = 1' . $lock
        );
        $statement->execute(['page' => $page, 'service' => $service, 'customer' => $customer, 'type' => 'website_hosting']);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            throw new DomainException('This Builder page is not available from this customer account.');
        }
        return $row;
    }

    private function schema(string $raw): stdClass
    {
        $schema = json_decode($raw, false, 64, JSON_THROW_ON_ERROR);
        if (!$schema instanceof stdClass || !is_array($schema->sections ?? null)
            || (property_exists($schema, 'page_access') && $schema->page_access !== null)) {
            throw new DomainException('This draft is not available for support editing.');
        }
        return $schema;
    }

    /** @return array<string,stdClass> */
    private function sections(stdClass $schema): array
    {
        $sections = [];
        foreach ($schema->sections as $section) {
            if ($section instanceof stdClass && in_array($section->type ?? null, ['hero', 'content'], true)) {
                if (isset($sections[$section->type])) {
                    throw new DomainException('This draft has an unsupported section layout.');
                }
                $sections[$section->type] = $section;
            }
        }
        return $sections;
    }
}
