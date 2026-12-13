<?php

declare(strict_types=1);

namespace Tests\Support;

use PDO;

/** Extend the minimal Builder fixture with the editable template columns. */
final class BuilderStarterSchema
{
    public static function prepare(PDO $pdo): void
    {
        $pdo->exec('ALTER TABLE templates ADD COLUMN created_at TEXT;
            ALTER TABLE templates ADD COLUMN updated_at TEXT;
            ALTER TABLE template_pages ADD COLUMN seo_title TEXT;
            ALTER TABLE template_pages ADD COLUMN seo_description TEXT;
            ALTER TABLE template_pages ADD COLUMN content_json TEXT;
            ALTER TABLE template_pages ADD COLUMN created_at TEXT;
            ALTER TABLE template_pages ADD COLUMN updated_at TEXT;');
    }
}
