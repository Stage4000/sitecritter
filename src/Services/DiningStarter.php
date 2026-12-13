<?php

declare(strict_types=1);

namespace App\Services;

final class DiningStarter
{
    public const ACCENT = '#932f46';

    /** @return list<array<string,mixed>> */
    public static function pages(): array
    {
        return [
            StarterPage::make('Home', '/', self::ACCENT, 'Discover shared suppers and private gatherings around a seasonal table.', [
                StarterPage::hero('hero-table-medallion-masthead', 'Supper at the long table', 'One menu. A room full of conversation.',
                    'We start with the market, pass warm bread down the table and leave room for something sweet.', 'Read the menu', '/menu'),
                ['type' => 'cards', 'heading' => 'Two ways to gather', 'style' => ['layout' => 'featured-deck', 'tone' => 'tint'],
                    'items' => [
                        ['heading' => 'Shared supper', 'body' => 'Come solo or bring a friend. Meet your neighbors over platters passed from seat to seat.',
                            'button' => ['label' => 'See a sample supper', 'url' => '/menu']],
                        ['heading' => 'A room of your own', 'body' => 'Bring your people together for a birthday, reunion or dinner after a day of work.',
                            'button' => ['label' => 'Plan a private dinner', 'url' => '/gather']],
                    ]],
                ['type' => 'content', 'heading' => 'A note from the kitchen', 'style' => ['layout' => 'margin-notes'],
                    'body' => 'The first peas tell us when spring has arrived. Later, tomatoes take over the counter. Our menu follows those small changes.'],
            ]),
            StarterPage::make('Menu', '/menu', self::ACCENT, 'A sample evening menu with seasonal plates, a shared main and dessert.', [
                StarterPage::hero('hero-compact-directory-header', 'An evening in early summer', 'Sample menu',
                    'Here is how a night at our table might unfold. Ask for the current menu before making plans.', 'Ask about a date', '/gather'),
                ['type' => 'features', 'heading' => 'From the kitchen', 'style' => ['layout' => 'menu-index', 'tone' => 'dark'],
                    'items' => ['Sourdough, whipped butter and garden radishes', 'Crushed peas, lemon ricotta and mint',
                        'Roast fennel, white beans and salsa verde', 'Strawberries, oat crumble and cold cream']],
                ['type' => 'faq', 'heading' => 'Before you join us', 'style' => ['layout' => 'policy-sidebar'],
                    'entries' => [
                        ['question' => 'Will these dishes be on my table?', 'answer' => 'This is a sample supper. The final dishes depend on what comes in from the market.'],
                        ['question' => 'How can I check ingredients?', 'answer' => 'Contact the kitchen before choosing a date to discuss ingredients and shared preparation areas.'],
                    ]],
            ]),
            StarterPage::make('Private dining', '/gather', self::ACCENT, 'Ask about hosting your own gathering around the table.', [
                StarterPage::hero('hero-invitation-broadside', 'Who’s coming to dinner?', 'Private dining',
                    'Start with the occasion, a rough headcount and a date that works for you.', 'Browse the sample menu', '/menu'),
                ['type' => 'process', 'heading' => 'Planning your evening', 'style' => ['layout' => 'briefing-ribbon'],
                    'steps' => [
                        ['heading' => 'Share an idea', 'body' => 'Tell us what brings everyone together.'],
                        ['heading' => 'Shape the menu', 'body' => 'Discuss the dishes, timing and seating with the kitchen.'],
                        ['heading' => 'Confirm the details', 'body' => 'Review the final plan and cost before agreeing to a date.'],
                    ]],
                StarterPage::inquiry('Tell us about your gathering', 'Include a preferred date and approximate group size. No payment details are needed.',
                    'Ask about dinner', 'Your inquiry was recorded. Your date is not reserved yet.'),
            ]),
        ];
    }
}
