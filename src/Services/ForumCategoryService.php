<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use DomainException;
use InvalidArgumentException;
use PDO;
use PDOException;
use PDOStatement;

final class ForumCategoryService
{
    private const PAGE_SIZE = 25;

    public function __construct(private readonly Application $app)
    {
    }

    /** @return array<mixed> */
    public function workspace(int $customerId, int $serviceId, ?int $categoryId = null, ?int $before = null, ?ForumCategoryFilters $filters = null): array
    {
        $filters ??= ForumCategoryFilters::fromInput(null, null, $before);
        $before = $filters->before;
        $params = ['service' => $serviceId, 'customer' => $customerId];
        $join = ' LEFT JOIN forum_categories c ON c.website_id = w.id';
        if ($categoryId !== null) {
            $join .= ' AND c.id = :category';
            $params['category'] = $categoryId;
        } else {
            if ($filters->errors !== []) {
                // Still verify the real site scope without retrieving an unfiltered directory.
                $join .= ' AND 1 = 0';
            } else {
                if ($before !== null) {
                    $join .= ' AND c.id < :before';
                    $params['before'] = $before;
                }
                if ($filters->search !== '') {
                    $join .= " AND c.name LIKE :category_search ESCAPE '!'";
                    $params['category_search'] = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $filters->search) . '%';
                }
                if ($filters->status !== 'all') {
                    $join .= ' AND c.is_archived = :category_status';
                    $params['category_status'] = $filters->status === 'archived' ? 1 : 0;
                }
            }
        }

        $rows = $this->query(
            'SELECT w.name AS website_name, w.theme_json, c.id, c.name, c.description, c.is_archived, c.revision'
            . ForumWorkspaceRules::SITE_JOINS . $join . ' WHERE ' . ForumWorkspaceRules::SITE_SCOPE
            . ' ORDER BY c.id DESC LIMIT ' . (self::PAGE_SIZE + 1),
            $params
        )->fetchAll(PDO::FETCH_ASSOC);
        if ($rows === [] || ($categoryId !== null && $rows[0]['id'] === null)) {
            throw new DomainException('Forum category unavailable.');
        }

        $categories = [];
        foreach (array_slice($rows, 0, self::PAGE_SIZE) as $row) {
            if ($row['id'] === null) {
                break;
            }
            $categories[] = [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'description' => (string) $row['description'],
                'archived' => (bool) $row['is_archived'],
                'revision' => (int) $row['revision'],
            ];
        }

        $savedTheme = (new BuilderSiteSettings())->hydrate(
            is_string($rows[0]['theme_json']) ? (array) json_decode($rows[0]['theme_json'], true) : []
        );

        return [
            'service' => ['id' => $serviceId],
            'website' => ['name' => (string) $rows[0]['website_name']],
            'forumAccent' => ForumWorkspaceRules::themeAccent($rows[0]['theme_json']),
            'forumFontPair' => BuilderTypography::normalize($savedTheme['font_pair'] ?? null),
            'canEdit' => true,
            'categories' => $categories,
            'category' => $categoryId === null ? null : $categories[0],
            'before' => $before,
            'categoryFilters' => $filters,
            'nextBefore' => count($rows) > self::PAGE_SIZE ? $categories[self::PAGE_SIZE - 1]['id'] : null,
        ];
    }

    /** @return array{id:int,revision:int,name:string,description:string} */
    public function save(int $customerId, int $serviceId, int $actorId, ?int $categoryId, ?int $revision, mixed $name, mixed $description): array
    {
        $name = ForumWorkspaceRules::text($name, 80, 'Enter a category name of 1 to 80 characters.');
        $description = ForumWorkspaceRules::text($description, 400, 'Use up to 400 characters for the description.', true, false);
        $params = [
            'service' => $serviceId,
            'customer' => $customerId,
            'name' => $name,
            'name_key' => hash('sha256', mb_convert_case($name, MB_CASE_FOLD, 'UTF-8')),
            'description' => $description,
        ];

        try {
            return ForumWriteAuthority::run($this->app->db()->pdo(), $customerId, $actorId, function () use ($categoryId, $revision, $params, $name, $description): array {
                if ($categoryId !== null) {
                    $this->update('name = :name, name_key = :name_key, description = :description', $categoryId, $revision, $params);
                    return ['id' => $categoryId, 'revision' => (int) $revision + 1, 'name' => $name, 'description' => $description];
                }

                $changed = $this->query(
                    'INSERT INTO forum_categories (website_id, name, name_key, description)
                     SELECT w.id, :name, :name_key, :description' . ForumWorkspaceRules::SITE_JOINS . ' WHERE ' . ForumWorkspaceRules::SITE_SCOPE,
                    $params
                )->rowCount();
                if ($changed !== 1) {
                    throw new DomainException('Forum unavailable.');
                }
                return ['id' => (int) $this->app->db()->pdo()->lastInsertId(), 'revision' => 1, 'name' => $name, 'description' => $description];
            });
        } catch (PDOException $error) {
            $driverCode = (int) ($error->errorInfo[1] ?? 0);
            if ($driverCode === 1062 || ($driverCode === 19 && str_contains($error->getMessage(), 'UNIQUE constraint failed: forum_categories.website_id, forum_categories.name_key'))) {
                throw new InvalidArgumentException('A category on this website already uses that name. Choose another name or open the existing category.');
            }
            throw $error;
        }
    }

    public function setArchived(int $customerId, int $serviceId, int $actorId, int $categoryId, int $revision, bool $archived): void
    {
        ForumWriteAuthority::run($this->app->db()->pdo(), $customerId, $actorId, function () use ($serviceId, $customerId, $categoryId, $revision, $archived): void {
            $this->update('is_archived = :archived', $categoryId, $revision, [
                'service' => $serviceId,
                'customer' => $customerId,
                'archived' => (int) $archived,
            ]);
        });
    }

    /** @param array<string, int|string> $params */
    private function update(string $fields, int $categoryId, ?int $revision, array $params): void
    {
        if ($revision === null || $revision < 1 || $revision >= 4294967295) {
            throw new InvalidArgumentException('Open the category again before saving.');
        }

        // Check the current website, customer, entitlement and revision in the same statement as the write.
        $params['category'] = $categoryId;
        $params['revision'] = $revision;
        $changed = $this->query(
            'UPDATE forum_categories SET ' . $fields . ', revision = revision + 1
             WHERE id = :category AND revision = :revision AND EXISTS (SELECT 1' . ForumWorkspaceRules::SITE_JOINS
            . ' WHERE w.id = forum_categories.website_id AND ' . ForumWorkspaceRules::SITE_SCOPE . ')',
            $params
        )->rowCount();
        if ($changed !== 1) {
            throw new ForumCategoryConflict('This category changed or is no longer available. Open it again to review the latest version.');
        }
    }

    /** @param array<string, int|string> $params */
    private function query(string $sql, array $params): PDOStatement
    {
        $statement = $this->app->db()->prepare($sql);
        $statement->execute($params);

        return $statement;
    }
}
