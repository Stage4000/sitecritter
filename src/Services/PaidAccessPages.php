<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use DomainException;
use PDO;
use PDOStatement;

final class PaidAccessPages
{
    private const TABLES = ['paid_access_private_pages', 'paid_access_private_page_revisions', 'paid_access_private_publications',
        'paid_access_page_grants', 'paid_access_private_page_attachments', 'paid_access_private_assets'];
    private const DRAFT = ' INNER JOIN paid_access_private_page_revisions draft ON draft.website_id = p.website_id
        AND draft.page_id = p.id AND draft.revision = p.draft_revision';
    private const CURRENT_PUBLICATION = ' INNER JOIN paid_access_private_publications pub ON pub.website_id = p.website_id
        AND pub.page_id = p.id AND pub.generation = p.generation';
    private const MEMBER_PAGES = PaidAccessWebsite::MEMBER_JOINS . ' INNER JOIN paid_access_page_grants g ON g.website_id = m.website_id AND g.member_id = m.id
        INNER JOIN paid_access_private_pages p ON p.website_id = g.website_id AND p.id = g.page_id AND p.generation = g.generation'
        . self::CURRENT_PUBLICATION . ' INNER JOIN paid_access_private_page_revisions content ON content.website_id = pub.website_id
        AND content.page_id = pub.page_id AND content.revision = pub.revision';
    private const READABLE = PaidAccessWebsite::CURRENT_MEMBER . ' AND p.is_published = 1 AND g.revoked_at IS NULL
        AND (g.expires_at IS NULL OR g.expires_at > :now)';
    private const MEMBER_ATTACHMENT = ' LEFT JOIN paid_access_private_page_attachments attachment ON attachment.website_id = pub.website_id
        AND attachment.page_id = pub.page_id AND attachment.revision = pub.revision
        LEFT JOIN paid_access_private_assets a ON a.website_id = attachment.website_id AND a.id = attachment.asset_id';
    private const MAX_REVISION = 4_294_967_295;

    private readonly PaidAccessWebsite $scope;

    public function __construct(private readonly Application $app)
    {
        $this->scope = new PaidAccessWebsite($app);
    }

    /** @return array<mixed> */
    public function workspace(int $customer, int $service, ?int $page): array
    {
        $site = $this->scope->ownedSite($customer, $service);
        $website = (int) $site['id'];
        $available = $this->scope->ownedPortal($website, $customer, $service) !== null;
        $params = ['website' => $website];
        $rows = [];
        $detail = null;
        $members = [];
        $grants = [];
        if ($page === null) {
            $rows = $this->scope->query('SELECT p.id, p.is_published, draft.title FROM paid_access_private_pages p' . self::DRAFT
                . ' WHERE p.website_id = :website ORDER BY p.id DESC', $params)->fetchAll(PDO::FETCH_ASSOC);
        } else {
            $detail = $this->draft($website, $page);
            if ((bool) $detail['is_published']) {
                $members = $this->scope->query('SELECT id, name FROM paid_access_members WHERE website_id = :website AND revoked_at IS NULL ORDER BY name, id',
                    $params)->fetchAll(PDO::FETCH_ASSOC);
                $grants = $this->scope->query('SELECT g.member_id, g.revision, g.expires_at, g.revoked_at, m.name FROM paid_access_page_grants g
                    INNER JOIN paid_access_members m ON m.website_id = g.website_id AND m.id = g.member_id AND m.revoked_at IS NULL
                    WHERE g.website_id = :website AND g.page_id = :page AND g.generation = :generation ORDER BY m.name, m.id',
                    $params + ['page' => $page, 'generation' => (int) $detail['generation']])->fetchAll(PDO::FETCH_ASSOC);
            }
        }

        $attachments = $available ? $this->scope->query('SELECT id, label FROM paid_access_private_assets
            WHERE website_id = :website ORDER BY label, id', $params)->fetchAll(PDO::FETCH_ASSOC) : [];

        return ['website' => $site, 'available' => $available, 'page' => $detail, 'pages' => $rows,
            'members' => $members, 'grants' => $grants, 'attachments' => $attachments];
    }

    public function save(int $customer, int $service, int $actor, ?int $page, int $expected, mixed $key, mixed $title, mixed $body, mixed $attachment = null): int
    {
        $title = $this->text($title, 120, 'Enter a title up to 120 characters.');
        $body = $this->text($body, 8000, 'Enter page text up to 8,000 characters.', true);
        if ($page === null && (!is_string($key) || preg_match('/\A[a-f0-9]{32}\z/D', $key) !== 1 || $expected !== 0)) {
            throw new DomainException('Reopen the private page form before saving.', 409);
        }
        if ($page !== null && ($expected < 1 || $expected >= self::MAX_REVISION)) {
            throw new DomainException('Review the current draft before saving.', 409);
        }

        $asset = $this->attachmentChoice($attachment);
        return $this->scope->ownerWrite($customer, $service, $actor, self::TABLES, function (int $website, bool $portal) use ($actor, $page, $expected, $key, $title, $body, $asset): int {
            if (!$portal) {
                throw new DomainException('Add a website member to open private pages.');
            }
            if ($page === null) {
                $this->changed($this->scope->query('INSERT INTO paid_access_private_pages (website_id, create_key)
                    SELECT :website, :create_key WHERE NOT EXISTS (SELECT 1 FROM paid_access_private_pages WHERE website_id = :prior_site AND create_key = :prior_key)',
                    ['website' => $website, 'prior_site' => $website, 'create_key' => (string) $key, 'prior_key' => (string) $key]),
                    'This form already saved a page. Reopen the page list before trying again.');
                $page = (int) $this->app->db()->pdo()->lastInsertId();
            } else {
                $this->changed($this->scope->query('UPDATE paid_access_private_pages SET draft_revision = draft_revision + 1
                    WHERE website_id = :website AND id = :page AND draft_revision = :expected',
                    ['website' => $website, 'page' => $page, 'expected' => $expected]), 'The draft changed. Review the saved version before trying again.');
            }
            $this->scope->query('INSERT INTO paid_access_private_page_revisions (website_id, page_id, revision, title, body)
                VALUES (:website, :page, :revision, :title, :body)',
                ['website' => $website, 'page' => $page, 'revision' => $expected + 1, 'title' => $title, 'body' => $body]);
            if ($asset === null && $expected > 0) {
                $asset = (int) $this->scope->query('SELECT asset_id FROM paid_access_private_page_attachments
                    WHERE website_id = :website AND page_id = :page AND revision = :revision',
                    ['website' => $website, 'page' => $page, 'revision' => $expected])->fetchColumn();
            }
            if ($asset !== null && $asset > 0) {
                $this->changed($this->scope->query('INSERT INTO paid_access_private_page_attachments (website_id, page_id, revision, asset_id)
                    SELECT a.website_id, :page, :revision, a.id FROM paid_access_private_assets a
                    WHERE a.website_id = :website AND a.id = :asset',
                    ['website' => $website, 'page' => $page, 'revision' => $expected + 1, 'asset' => $asset]),
                    'Choose a private PDF from this website.');
            }
            $this->audit($actor, $website, $page, 'draft_saved', ['revision' => $expected + 1]);

            return $page;
        });
    }

    public function publish(int $customer, int $service, int $actor, int $page, int $expected, int $generation, bool $publish): void
    {
        $this->scope->ownerWrite($customer, $service, $actor, self::TABLES, function (int $website) use ($actor, $page, $expected, $generation, $publish): void {
            $draft = $this->draft($website, $page);
            if ((int) $draft['draft_revision'] !== $expected || (int) $draft['generation'] !== $generation || $generation >= self::MAX_REVISION
                || ($publish && (bool) $draft['is_published'] && (int) $draft['published_revision'] === $expected)
                || (!$publish && !(bool) $draft['is_published'])) {
                throw new DomainException('This page changed. Review the current draft and publication first.', 409);
            }
            $next = $generation + 1;
            if ($publish) {
                $this->scope->query('INSERT INTO paid_access_private_publications (website_id, page_id, generation, revision, published_at)
                    VALUES (:website, :page, :generation, :revision, :published_at)',
                    ['website' => $website, 'page' => $page, 'generation' => $next, 'revision' => $expected, 'published_at' => time()]);
            }
            $this->changed($this->scope->query('UPDATE paid_access_private_pages SET is_published = :published, generation = :next
                WHERE website_id = :website AND id = :page AND generation = :expected_generation AND draft_revision = :expected_draft',
                ['website' => $website, 'page' => $page, 'published' => (int) $publish, 'next' => $next,
                    'expected_generation' => $generation, 'expected_draft' => $expected]), 'This page changed. Review the current publication first.');
            $this->audit($actor, $website, $page, $publish ? 'published' : 'unpublished', ['generation' => $next]);
        });
    }

    public function grant(int $customer, int $service, int $actor, int $page, int $generation, int $member, int $days, ?int $restore = null): void
    {
        if (!in_array($days, [0, 7, 30], true)) {
            throw new DomainException('Choose a duration.');
        }
        $this->scope->ownerWrite($customer, $service, $actor, self::TABLES, function (int $website) use ($actor, $page, $generation, $member, $days, $restore): void {
            $params = $this->requirePublication($website, $page, $generation, $member);
            $now = time();
            $params['expires'] = $days === 0 ? null : $now + 86_400 * $days;
            if ($restore === null) {
                $this->changed($this->scope->query('INSERT INTO paid_access_page_grants (website_id, page_id, generation, member_id, expires_at)
                    SELECT :website, :page, :generation, :member, :expires WHERE NOT EXISTS (SELECT 1 FROM paid_access_page_grants
                        WHERE website_id = :old_site AND page_id = :old_page AND generation = :old_generation AND member_id = :old_member)',
                    $params + ['old_site' => $website, 'old_page' => $page, 'old_generation' => $generation, 'old_member' => $member]),
                    'An access record already exists for this member. Review its status below.');
            } else {
                $this->changed($this->scope->query('UPDATE paid_access_page_grants SET expires_at = :expires, revoked_at = NULL, revision = revision + 1
                    WHERE website_id = :website AND page_id = :page AND generation = :generation AND member_id = :member
                        AND revision = :revision AND (revoked_at IS NOT NULL OR (expires_at IS NOT NULL AND expires_at <= :now))',
                    $params + ['revision' => $restore, 'now' => $now]), 'Access changed. Review this member’s current access before restoring it.');
            }
            $this->audit($actor, $website, $page, $restore === null ? 'granted' : 'restored', ['generation' => $generation, 'member' => $member]);
        });
    }

    public function revoke(int $customer, int $service, int $actor, int $page, int $generation, int $member, int $revision): void
    {
        $this->scope->ownerWrite($customer, $service, $actor, self::TABLES, function (int $website) use ($actor, $page, $generation, $member, $revision): void {
            $params = $this->requirePublication($website, $page, $generation, $member);
            $this->changed($this->scope->query('UPDATE paid_access_page_grants SET revoked_at = :now, revision = revision + 1
                WHERE website_id = :website AND page_id = :page AND generation = :generation AND member_id = :member AND revision = :revision AND revoked_at IS NULL',
                $params + ['revision' => $revision, 'now' => time()]), 'Access changed. Review this member’s current access before removing it.');
            $this->audit($actor, $website, $page, 'revoked', ['generation' => $generation, 'member' => $member]);
        });
    }

    /** @return list<array<mixed>> */
    public function memberPages(string $key, int $member): array
    {
        return array_values($this->scope->query('SELECT p.id, content.title, g.expires_at' . self::MEMBER_PAGES . ' WHERE ' . self::READABLE . ' ORDER BY p.id DESC',
            ['portal' => $key, 'member' => $member, 'now' => time()])->fetchAll(PDO::FETCH_ASSOC));
    }

    /** @return array<mixed>|null */
    public function memberPage(string $key, int $member, int $page, bool $head = false): ?array
    {
        $columns = $head ? '1 AS admitted' : 'w.name AS website, p.id, pub.generation, content.title, content.body, a.label AS attachment_label';
        $joins = $head ? '' : self::MEMBER_ATTACHMENT;
        $row = $this->scope->query('SELECT ' . $columns . self::MEMBER_PAGES . $joins . ' WHERE ' . self::READABLE . ' AND p.id = :page',
            ['portal' => $key, 'member' => $member, 'page' => $page, 'now' => time()])->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $row;
    }

    /** @return array<mixed>|null */
    public function memberAttachment(string $key, int $member, int $page, int $generation, bool $head): ?array
    {
        $columns = $head ? 'LENGTH(a.content) AS length' : 'LENGTH(a.content) AS length, a.content';
        $row = $this->scope->query('SELECT ' . $columns . self::MEMBER_PAGES . self::MEMBER_ATTACHMENT
            . ' WHERE ' . self::READABLE . ' AND p.id = :page AND pub.generation = :generation AND a.id IS NOT NULL',
            ['portal' => $key, 'member' => $member, 'page' => $page, 'generation' => $generation, 'now' => time()])->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $row;
    }

    /** @return array<mixed> */
    private function draft(int $website, int $page): array
    {
        $row = $this->scope->query('SELECT p.id, p.draft_revision, p.generation, p.is_published, draft.title, draft.body, pub.revision AS published_revision,
            live.title AS published_title, chosen.asset_id AS attachment_id, live_asset.label AS published_attachment_label
            FROM paid_access_private_pages p' . self::DRAFT . ' LEFT JOIN paid_access_private_publications pub
            ON pub.website_id = p.website_id AND pub.page_id = p.id AND pub.generation = p.generation AND p.is_published = 1
            LEFT JOIN paid_access_private_page_revisions live ON live.website_id = pub.website_id AND live.page_id = pub.page_id AND live.revision = pub.revision
            LEFT JOIN paid_access_private_page_attachments chosen ON chosen.website_id = draft.website_id AND chosen.page_id = draft.page_id AND chosen.revision = draft.revision
            LEFT JOIN paid_access_private_page_attachments published ON published.website_id = pub.website_id AND published.page_id = pub.page_id AND published.revision = pub.revision
            LEFT JOIN paid_access_private_assets live_asset ON live_asset.website_id = published.website_id AND live_asset.id = published.asset_id
            WHERE p.website_id = :website AND p.id = :page', ['website' => $website, 'page' => $page])->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            throw new DomainException('Private page unavailable.', 404);
        }

        return $row;
    }

    /** @return array{website:int,page:int,generation:int,member:int} */
    private function requirePublication(int $website, int $page, int $generation, int $member): array
    {
        $params = ['website' => $website, 'page' => $page, 'generation' => $generation, 'member' => $member];
        $valid = $this->scope->query('SELECT 1 FROM paid_access_private_pages p' . self::CURRENT_PUBLICATION . '
            INNER JOIN paid_access_members m ON m.website_id = p.website_id AND m.id = :member AND m.revoked_at IS NULL
            WHERE p.website_id = :website AND p.id = :page AND p.generation = :generation AND p.is_published = 1', $params)->fetchColumn();
        if ($valid === false) {
            throw new DomainException('The publication or member changed. Open the current page before granting access.', 409);
        }

        return $params;
    }

    private function attachmentChoice(mixed $value): ?int
    {
        if ($value === null) {
            return null;
        }
        if ($value === '') {
            return 0;
        }
        $id = (is_string($value) || is_int($value)) ? filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
        if ($id === false) {
            throw new DomainException('Choose a private PDF from this website.');
        }

        return $id;
    }

    private function text(mixed $value, int $maximum, string $notice, bool $multiline = false): string
    {
        if (!is_string($value) || strlen($value) > $maximum * 4 || !mb_check_encoding($value, 'UTF-8')) {
            throw new DomainException($notice);
        }
        $blocked = $multiline ? '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/' : '/[\x00-\x1F\x7F]/';
        $value = trim(str_replace(["\r\n", "\r"], "\n", $value));
        if ($value === '' || mb_strlen($value, 'UTF-8') > $maximum || preg_match($blocked, $value) === 1) {
            throw new DomainException($notice);
        }

        return $value;
    }

    private function changed(PDOStatement $write, string $notice): void
    {
        if ($write->rowCount() !== 1) {
            throw new DomainException($notice, 409);
        }
    }

    /** @param array<string, int> $context */
    private function audit(int $actor, int $website, int $page, string $action, array $context): void
    {
        $this->app->audit()->log($actor, 'paid_access.private_page_' . $action, 'paid_access_private_page', $page, ['website_id' => $website] + $context);
    }
}
