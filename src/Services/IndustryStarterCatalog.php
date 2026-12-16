<?php

declare(strict_types=1);

namespace App\Services;

/** Optional starter content. Installing it never applies a template to a site. */
final class IndustryStarterCatalog
{
    /** @return list<array{name:string,category:string,description:string,accent_color:string,is_active:int,template_pages_json:string}> */
    public static function definitions(): array
    {
        return [
            self::entry('Advisory Studio', 'consulting',
                'Guide a team from a decision brief to a workshop or a project inquiry.', AdvisoryStarter::ACCENT, AdvisoryStarter::pages()),
            self::entry('Guesthouse and Local Stay', 'lodging and tourism',
                'Compare two rooms, plan an arrival and ask about dates without reserving a stay.', GuesthouseStarter::ACCENT, GuesthouseStarter::pages()),
            self::entry('Neighborhood Auto Repair', 'automotive repair',
                'Explain shop services, walk through estimates and take visit requests.', AutoRepairStarter::ACCENT, AutoRepairStarter::pages()),
            self::entry('Supper Club and Private Dining', 'food and catering',
                'A seasonal menu, shared tables and a short private dining inquiry.', DiningStarter::ACCENT, DiningStarter::pages()),
            self::entry('Textile Design Studio', 'creative studios',
                'Show a collection, explain custom work and take commission inquiries.', TextileStarter::ACCENT, TextileStarter::pages()),
            self::entry('Walking Holiday Guide', 'travel and lodging',
                'Help guests choose a walk, prepare for the trail and ask about their stay.', WalkingStarter::ACCENT, WalkingStarter::pages()),
        ];
    }

    /**
     * @param list<array<string,mixed>> $pages
     * @return array{name:string,category:string,description:string,accent_color:string,is_active:int,template_pages_json:string}
     */
    private static function entry(string $name, string $category, string $description, string $accent, array $pages): array
    {
        return ['name' => $name, 'category' => $category, 'description' => $description, 'accent_color' => $accent,
            'is_active' => 1, 'template_pages_json' => json_encode($pages, JSON_THROW_ON_ERROR)];
    }
}
