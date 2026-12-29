<?php

declare(strict_types=1);

namespace App\Installer;

use App\Application;
use App\Services\IndustryStarterCatalog;
use PDO;
use RuntimeException;

/** Add catalog entries during setup, never while a customer browses the Builder. */
final class BuilderStarterLibrary
{
    /** @return list<array{name:string,category:string,description:string,accent_color:string,is_active:int,template_pages_json:string}> */
    public static function definitions(): array
    {
        return IndustryStarterCatalog::definitions(includeLibrary: true);
    }

    public static function install(Application $app): void
    {
        $pdo = $app->db()->pdo();
        // Coordinate with the existing optional sc-dev importer. Each template and its pages
        // commit together, so an interrupted upgrade can resume without duplicate pages.
        $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
        if ($mysql && (int) $app->db()->query("SELECT GET_LOCK('sitecritter_dev_industry_starters', 5)")->fetchColumn() !== 1) {
            throw new RuntimeException('The Builder starter library is already being updated.');
        }
        try {
            $app->templates()->seedDefaults();
            $find = $pdo->prepare('SELECT id FROM templates WHERE name = ? LIMIT 1');
            foreach (self::definitions() as $entry) {
                $find->execute([$entry['name']]);
                // An inactive or owner-edited template is still an existing choice.
                if ($find->fetchColumn() === false) {
                    $app->templates()->createTemplate($entry, null);
                }
            }
        } finally {
            if ($mysql) {
                $pdo->query("SELECT RELEASE_LOCK('sitecritter_dev_industry_starters')");
            }
        }
    }
}
