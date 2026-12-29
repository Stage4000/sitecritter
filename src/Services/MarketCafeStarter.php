<?php

declare(strict_types=1);

namespace App\Services;

/** The three linked pages of the café design, seeded only into an empty catalog. */
final class MarketCafeStarter
{
    public const ACCENT = '#98402c';

    /** @return list<array<string,mixed>> */
    public static function pages(): array
    {
        $room = StarterPage::artwork('/assets/builder-demos/table-hero.webp');
        $dish = StarterPage::artwork('/assets/builder-demos/table-detail.webp');

        return [
            StarterPage::make('Home', '/', self::ACCENT, 'A neighbourhood café for slow lunches, market cooking and a seat by the window.', [
                StarterPage::hero('hero-picture-action-stage', 'Stay for lunch.', 'A café by the market',
                    'Pull up a chair in the sun. We put the bread on the table first, while you decide what to share.',
                    'Read the menu', '/menu') + $room,
                [
                    'type' => 'cards', 'heading' => 'From the morning stalls', 'style' => ['layout' => 'section-cards-dining-counter-dispatch'],
                    'items' => [
                        ['heading' => 'Something to share', 'body' => 'Warm flatbread, bright pickles and a bowl of white beans to pass around.',
                            'button' => ['label' => 'Find a first plate', 'url' => '/menu']] + $dish,
                        ['heading' => 'A longer lunch', 'body' => 'Choose a spot by the window or settle into a booth with friends.',
                            'button' => ['label' => 'Ask for a table', 'url' => '/reservations']],
                    ],
                ],
                [
                    'type' => 'features', 'heading' => 'A day at the café',
                    'style' => ['layout' => 'section-features-seasonal-shelf-sign-cards', 'tone' => 'tint'],
                    'items' => ['Morning · Espresso and still-warm olive oil cake', 'Midday · Plates of roast roots and fresh herbs', 'Afternoon · A pot of mint tea and a second slice'],
                ],
                ['type' => 'cta', 'heading' => 'Who’s joining you?', 'style' => ['layout' => 'section-cta-shared-table-correspondence', 'tone' => 'dark'],
                    'body' => 'Send the day, the time and how many places to set. Wait for a reply before making the trip.',
                    'button' => ['label' => 'Request a table', 'url' => '/reservations']],
            ]),
            StarterPage::make('Menu', '/menu', self::ACCENT, 'Explore a sample lunch menu of small plates, seasonal vegetables and something sweet.', [
                StarterPage::hero('hero-picture-caption-opening', 'The lunch menu', 'A sample from the kitchen',
                    'A few things to pass around. Dishes and prices change with the market, so ask what’s on before you visit.',
                    'Ask for a table', '/reservations') + $dish,
                [
                    'type' => 'pricing', 'heading' => 'For the table',
                    'style' => ['layout' => 'section-pricing-cafe-counter-menu-folio', 'tone' => 'tint'],
                    'plans' => [
                        ['heading' => 'Warm flatbread', 'price' => '$7', 'body' => 'Blistered edges, rosemary salt and grassy olive oil.'],
                        ['heading' => 'White beans & lemon', 'price' => '$11', 'body' => 'Slow-cooked beans, preserved lemon, parsley and a spoonful of chilli oil.'],
                        ['heading' => 'Roots from the market', 'price' => '$16', 'body' => 'Roast carrots, red onion and squash over whipped labneh, finished with toasted seeds.'],
                        ['heading' => 'Citrus olive oil cake', 'price' => '$8', 'body' => 'A thick slice with orange peel, soft cream and a little sea salt.'],
                    ],
                ],
                ['type' => 'content', 'heading' => 'A note on ingredients', 'style' => ['layout' => 'section-content-menu-field-notes'],
                    'body' => 'Ask the team about ingredients and preparation before ordering. The dishes above are examples of what we cook.'],
                ['type' => 'cta', 'heading' => 'Lunch with friends?', 'style' => ['layout' => 'action-ticket', 'tone' => 'dark'],
                    'body' => 'Ask about a date or tell us what you’d like to know about the menu.',
                    'button' => ['label' => 'Plan a visit', 'url' => '/reservations']],
            ]),
            StarterPage::make('Reservations', '/reservations', self::ACCENT, 'Request a table or ask the café about the current menu and seating.', [
                StarterPage::hero('hero-compact-directory-header', 'Ask for a table', 'Reservations & questions',
                    'Start with a day and a time. A request holds no seats until you hear back from the café.',
                    'Send a request', '#contact', spacing: 'compact'),
                [
                    'type' => 'faq', 'heading' => 'Before you visit',
                    'style' => ['layout' => 'section-faq-group-table-booking-register', 'tone' => 'tint'],
                    'entries' => [
                        ['question' => 'How do I know my table is booked?', 'answer' => 'Look for a personal confirmation with your date, arrival time and party size. The form receipt only confirms your message arrived.'],
                        ['question' => 'Can I ask about seating?', 'answer' => 'Yes. Mention the space you need, such as room for a pushchair or a seat away from the door. Please leave out private medical details.'],
                        ['question' => 'What if our plans change?', 'answer' => 'Reply to your confirmation with the original booking date and the change you’d like to make.'],
                    ],
                ],
                StarterPage::inquiry('Tell us your plans', 'Include the date, preferred time and number of guests. Leave out payment details.',
                    'Send table request', 'We received your message. Your table still needs confirmation from the café.'),
                ['type' => 'cta', 'heading' => 'What’s cooking?', 'style' => ['layout' => 'briefing-ribbon', 'spacing' => 'compact'],
                    'body' => 'Take a look at a sample lunch before you choose a day.',
                    'button' => ['label' => 'See the menu', 'url' => '/menu']],
            ]),
        ];
    }
}
