<?php

declare(strict_types=1);

namespace App\Services;

/** Optional starter content. Installing it never applies a template to a site. */
final class IndustryStarterCatalog
{
    /** @return list<array{name:string,category:string,description:string,accent_color:string,is_active:int,template_pages_json:string}> */
    public static function definitions(): array
    {
        $consulting = '#0f665b';
        $lodging = '#913c32';
        $automotive = '#9a3412';
        return [
            self::entry('Advisory Studio', 'consulting', 'A focused services site for a small consulting or advisory practice.', $consulting, [
                self::page('Home', '/', $consulting, 'Practical advice for your next decision', 'A small advisory practice with a clear process.', 'Use this space to explain whom you help and which decisions you help them make.', 'Explore services', '/services',
                    'Start with the problem', 'Describe one common situation that brings clients to you and what a productive first conversation looks like.', ['A focused discovery call', 'A written plan', 'A clear handoff']),
                self::page('Services', '/services', $consulting, 'Services shaped around your goals', 'Show the work a client can actually book.', 'Describe your advisory service, what is included, and where a referral might be a better fit.', 'Plan an introduction', '/contact',
                    'How engagements work', 'Describe what to bring, the deliverables, and how clients can review the work before agreeing to the next step.', ['Discovery', 'Recommendation', 'Follow-up']),
                self::page('Contact', '/contact', $consulting, 'Start a conversation', 'Add your practice’s preferred contact details.', 'Explain what a new client should include when they reach out. Replace this with the approved business contact information before publishing.', 'Review services', '/services',
                    'Prepare for the first meeting', 'List the background information a client may want to have ready, without requesting private details on this page.', ['Your goal', 'The decision ahead', 'Your preferred timeline']),
            ]),
            self::entry('Guesthouse and Local Stay', 'lodging and tourism', 'An independent lodging site with room details and a practical visitor guide, without a booking integration.', $lodging, [
                self::page('Home', '/', $lodging, 'Make yourself at home', 'A welcoming introduction for an independent guesthouse.', 'Introduce your property and describe what is nearby. Add your own details and photos before publishing.', 'Explore the stay', '/stay',
                    'A place to slow down', 'Describe the true character of the space so guests can judge whether it is a good fit.', ['The rooms', 'The surroundings', 'Getting here']),
                self::page('Stay', '/stay', $lodging, 'Find the room that suits your stay', 'Help guests compare space, accessibility, and amenities.', 'Add your actual room names, layouts, and house rules. This starter does not promise availability or accept a reservation.', 'Plan your visit', '/visit',
                    'Before you reserve', 'Explain check-in arrangements and verified accessibility details. Link to an approved booking channel after it is configured.', ['Room layouts', 'Shared spaces', 'House information']),
                self::page('Visit', '/visit', $lodging, 'Plan your visit', 'Make arrival simple and give guests useful local context.', 'Add your real address, verified directions, and contact information. Do not publish placeholder details.', 'Back to the stay', '/stay',
                    'Arriving and exploring', 'Explain travel options without promising services you do not offer, then suggest a few real nearby places.', ['Arrival directions', 'Parking or transit', 'Local places to visit']),
            ]),
            self::entry('Neighborhood Auto Repair', 'automotive repair', 'An independent repair shop site with service descriptions and appointment preparation, without accepting bookings.', $automotive, [
                self::page('Home', '/', $automotive, 'A local shop for the car you rely on', 'Introduce an independent repair shop and the drivers it serves.', 'Use this space to explain which vehicles you work on and what customers should expect when they bring one in.', 'Explore shop services', '/services',
                    'Know what happens after drop-off', 'Explain how the shop inspects a vehicle, discusses its findings, and gets approval before starting additional work.', ['Vehicle drop-off', 'Inspection and estimate', 'Approval before work']),
                self::page('Services', '/services', $automotive, 'Maintenance and repair services', 'Help drivers see whether the shop handles the work they need.', 'Replace these examples with the shop’s actual capabilities. Be specific about vehicle types, diagnostics, and work that needs a referral.', 'Prepare for a visit', '/appointment',
                    'Describe the work customers can request', 'Outline the shop’s process for routine care, warning lights, unfamiliar noises, and written estimates. Do not promise pricing or completion times before inspection.', ['Scheduled maintenance', 'Diagnostics and inspections', 'Repair estimates']),
                self::page('Appointment', '/appointment', $automotive, 'Get ready to contact the shop', 'An appointment guide, not a booking confirmation.', 'Add verified opening hours, contact details, and drop-off instructions. This starter does not accept appointments or communicate with a shop.', 'Review shop services', '/services',
                    'What to have ready', 'Share non-sensitive vehicle and symptom details with the shop through its approved contact channel. Do not post vehicle identifiers or personal details on this page.', ['Year, make and model', 'When the issue occurs', 'Preferred drop-off window']),
            ]),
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

    /**
     * @param list<string> $items
     * @return array<string,mixed>
     */
    private static function page(
        string $title, string $slug, string $accent, string $heading, string $subheading, string $intro,
        string $action, string $destination, string $section, string $description, array $items
    ): array {
        return ['title' => $title, 'slug' => $slug, 'is_homepage' => $slug === '/', 'seo_title' => $heading,
            'seo_description' => $subheading, 'content' => [
                'version' => 1, 'theme' => ['accent' => $accent], 'sections' => [
                    ['type' => 'hero', 'heading' => $heading, 'subheading' => $subheading, 'body' => $intro,
                        'button' => ['label' => $action, 'url' => $destination]],
                    ['type' => 'content', 'heading' => $section, 'body' => $description],
                    ['type' => 'features', 'heading' => 'At a glance', 'items' => $items],
                ],
            ]];
    }
}
