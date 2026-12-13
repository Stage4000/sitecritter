<?php

declare(strict_types=1);

namespace App\Installer;

use App\Application;
use App\Services\FloralStarter;
use App\Services\IndustryStarterCatalog;
use App\Services\ListeningRoomStarter;
use App\Services\PotteryStarter;
use PDO;
use RuntimeException;

/** Add catalog entries during setup, never while a customer browses the Builder. */
final class BuilderStarterLibrary
{
    /** @return list<array{name:string,category:string,description:string,accent_color:string,is_active:int,template_pages_json:string}> */
    public static function definitions(): array
    {
        $definitions = IndustryStarterCatalog::definitions();
        foreach ([
            ['Listening Room', 'live music', 'Introduce the room, compare session formats and take visitor questions.',
                ListeningRoomStarter::ACCENT, ListeningRoomStarter::pages()],
            ['Pottery Workshop', 'arts and education', 'Guide first-time makers from a workshop choice to a studio visit.',
                PotteryStarter::ACCENT, PotteryStarter::pages()],
            ['Seasonal Florist', 'flowers and events', 'Compare floral arrangements, pick a palette and send an event brief.',
                FloralStarter::ACCENT, FloralStarter::pages()],
        ] as [$name, $category, $description, $accent, $pages]) {
            $definitions[] = [
                'name' => $name, 'category' => $category, 'description' => $description, 'accent_color' => $accent,
                'is_active' => 1, 'template_pages_json' => json_encode($pages, JSON_THROW_ON_ERROR),
            ];
        }
        return $definitions;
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
