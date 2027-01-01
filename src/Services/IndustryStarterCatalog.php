<?php

declare(strict_types=1);

namespace App\Services;

/** Optional starter content. Installing it never applies a template to a site. */
final class IndustryStarterCatalog
{
    /** @return array<string,array{string,string,string,\Closure():list<array<string,mixed>>}> */
    private static function editions(bool $includeLibrary): array
    {
        $industry = [
            'Advisory Studio' => ['consulting',
                'Guide a team from a decision brief to a workshop or a project inquiry.', AdvisoryStarter::ACCENT, AdvisoryStarter::pages(...)],
            'Guesthouse and Local Stay' => ['lodging and tourism',
                'Compare two rooms, plan an arrival and ask about dates without reserving a stay.', GuesthouseStarter::ACCENT, GuesthouseStarter::pages(...)],
            'Neighborhood Auto Repair' => ['automotive repair',
                'Explain shop services, walk through estimates and take visit requests.', AutoRepairStarter::ACCENT, AutoRepairStarter::pages(...)],
            'Supper Club and Private Dining' => ['food and catering',
                'A seasonal menu, shared tables and a short private dining inquiry.', DiningStarter::ACCENT, DiningStarter::pages(...)],
            'Textile Design Studio' => ['creative studios',
                'Show a collection, explain custom work and take commission inquiries.', TextileStarter::ACCENT, TextileStarter::pages(...)],
            'Walking Holiday Guide' => ['travel and lodging',
                'Help guests choose a walk, prepare for the trail and ask about their stay.', WalkingStarter::ACCENT, WalkingStarter::pages(...)],
        ];
        if (!$includeLibrary) {
            return $industry;
        }

        return $industry + [
            'Listening Room' => ['live music', 'Introduce the room, compare session formats and take visitor questions.',
                ListeningRoomStarter::ACCENT, ListeningRoomStarter::pages(...)],
            'Pottery Workshop' => ['arts and education', 'Guide first-time makers from a workshop choice to a studio visit.',
                PotteryStarter::ACCENT, PotteryStarter::pages(...)],
            'Seasonal Florist' => ['flowers and events', 'Compare floral arrangements, pick a palette and send an event brief.',
                FloralStarter::ACCENT, FloralStarter::pages(...)],
            'Architecture Photography' => ['architectural photography',
                'Lead with a portfolio, walk a client through a house study and collect a project brief.',
                ArchitecturePhotographyStarter::ACCENT, ArchitecturePhotographyStarter::pages(...)],
            'Bread and Pastry School' => ['baking classes',
                'Introduce the teaching kitchen, compare bread and pastry classes and help visitors choose a date.',
                BreadSchoolStarter::ACCENT, BreadSchoolStarter::pages(...)],
            'Pre-purchase Car Inspection' => ['automotive inspection',
                'Walk buyers through a sample inspection, explain its limits and collect workshop requests.',
                InspectionStarter::ACCENT, InspectionStarter::pages(...)],
        ];
    }

    /** @return list<array{name:string,category:string,description:string,accent_color:string,is_active:int,template_pages_json:string}> */
    public static function definitions(bool $includeLibrary = false): array
    {
        $entries = [];
        foreach (self::editions($includeLibrary) as $name => [$category, $description, $accent, $pages]) {
            $entries[] = ['name' => $name, 'category' => $category, 'description' => $description, 'accent_color' => $accent,
                'is_active' => 1, 'template_pages_json' => json_encode($pages(), JSON_THROW_ON_ERROR)];
        }
        return $entries;
    }

    /**
     * @param array<mixed> $theme
     * @return list<array<string,mixed>>|null
     */
    public static function bundledPages(string $name, string $category, array $theme): ?array
    {
        // These two editions are seeded by TemplateService, not the optional
        // library installer. Preview only when the same bundled pages match.
        $edition = match ($name) {
            'Local Services Starter' => ['local service businesses', '',
                GardenCareStarter::ACCENT, GardenCareStarter::pages(...)],
            'Restaurant and Cafe Launch' => ['restaurants and cafes', '',
                MarketCafeStarter::ACCENT, MarketCafeStarter::pages(...)],
            default => self::editions(true)[$name] ?? null,
        };
        if ($edition === null || $edition[0] !== $category || $theme !== ['accent' => $edition[2]]) {
            return null;
        }
        return $edition[3]();
    }
}
