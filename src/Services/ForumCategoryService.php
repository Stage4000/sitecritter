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
    private const SITE_JOINS = ' FROM websites w
        INNER JOIN services s ON s.id = w.service_id
        INNER JOIN plans p ON p.id = s.plan_id';
    private const SITE_SCOPE = "s.id = :service AND s.customer_id = :customer
        AND s.service_type = 'website_hosting' AND p.builder_enabled <> 0 AND w.builder_enrolled = 1";
    private const PAGE_SIZE = 25;

    public function __construct(private readonly Application $app)
    {
    }

    /** @return array<mixed> */
    public function workspace(int $customerId, int $serviceId, ?int $categoryId = null, ?int $before = null): array
    {
        $params = ['service' => $serviceId, 'customer' => $customerId];
        $join = ' LEFT JOIN forum_categories c ON c.website_id = w.id';
        if ($categoryId !== null) {
            $join .= ' AND c.id = :category';
            $params['category'] = $categoryId;
        } elseif ($before !== null) {
            $join .= ' AND c.id < :before';
            $params['before'] = $before;
        }

        $rows = $this->query(
            'SELECT w.name AS website_name, c.id, c.name, c.description, c.is_archived, c.revision'
            . self::SITE_JOINS . $join . ' WHERE ' . self::SITE_SCOPE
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

        return [
            'service' => ['id' => $serviceId],
            'website' => ['name' => (string) $rows[0]['website_name']],
            'canEdit' => true,
            'categories' => $categories,
            'category' => $categoryId === null ? null : $categories[0],
            'before' => $before,
            'nextBefore' => count($rows) > self::PAGE_SIZE ? $categories[self::PAGE_SIZE - 1]['id'] : null,
        ];
    }

    public function save(int $customerId, int $serviceId, ?int $categoryId, ?int $revision, mixed $name, mixed $description): void
    {
        $name = $this->text($name, 80, 'Enter a category name of 1 to 80 characters.', false);
        $description = $this->text($description, 400, 'Use up to 400 characters for the description.', true);
        $params = [
            'service' => $serviceId,
            'customer' => $customerId,
            'name' => $name,
            'name_key' => hash('sha256', mb_convert_case($name, MB_CASE_FOLD, 'UTF-8')),
            'description' => $description,
        ];

        try {
            if ($categoryId === null) {
                $changed = $this->query(
                    'INSERT INTO forum_categories (website_id, name, name_key, description)
                     SELECT w.id, :name, :name_key, :description' . self::SITE_JOINS . ' WHERE ' . self::SITE_SCOPE,
                    $params
                )->rowCount();
                if ($changed !== 1) {
                    throw new DomainException('Forum unavailable.');
                }
                return;
            }

            $this->update('name = :name, name_key = :name_key, description = :description', $categoryId, $revision, $params);
        } catch (PDOException $error) {
            $driverCode = (int) ($error->errorInfo[1] ?? 0);
            if ($driverCode === 1062 || ($driverCode === 19 && str_contains($error->getMessage(), 'UNIQUE constraint failed: forum_categories.website_id, forum_categories.name_key'))) {
                throw new InvalidArgumentException('A category on this website already uses that name. Choose another name or open the existing category.');
            }
            throw $error;
        }
    }

    public function setArchived(int $customerId, int $serviceId, int $categoryId, int $revision, bool $archived): void
    {
        $this->update('is_archived = :archived', $categoryId, $revision, [
            'service' => $serviceId,
            'customer' => $customerId,
            'archived' => (int) $archived,
        ]);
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
             WHERE id = :category AND revision = :revision AND EXISTS (SELECT 1' . self::SITE_JOINS
            . ' WHERE w.id = forum_categories.website_id AND ' . self::SITE_SCOPE . ')',
            $params
        )->rowCount();
        if ($changed !== 1) {
            throw new ForumCategoryConflict('This category changed or is no longer available. Open it again to review the latest version.');
        }
    }

    private function text(mixed $value, int $limit, string $error, bool $multiline): string
    {
        $controls = $multiline ? '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/' : '/[\x00-\x1F\x7F]/';
        if (!is_string($value) || strlen($value) > $limit * 4 || !mb_check_encoding($value, 'UTF-8') || preg_match($controls, $value)) {
            throw new InvalidArgumentException($error);
        }

        $value = str_replace(["\r\n", "\r"], "\n", $value);
        $value = preg_replace('/^[\p{Z}\s]+|[\p{Z}\s]+$/uD', '', $value) ?? $value;
        if ((!$multiline && $value === '') || mb_strlen($value, 'UTF-8') > $limit) {
            throw new InvalidArgumentException($error);
        }

        return $value;
    }

    /** @param array<string, int|string> $params */
    private function query(string $sql, array $params): PDOStatement
    {
        $statement = $this->app->db()->prepare($sql);
        $statement->execute($params);

        return $statement;
    }
}
