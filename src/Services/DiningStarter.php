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
                StarterPage::hero(
                    'hero-table-medallion-masthead', 'Supper at the long table', 'A neighborhood supper club',
                    'Bread to pass around, a table set for company and a menu that changes with the garden.',
                    'Read the menu', '/menu', spacing: 'normal'
                ) + StarterPage::artwork('/assets/builder-demos/supper-hero.webp'),
                [
                    'type' => 'cards', 'heading' => 'Two ways to gather',
                    'style' => ['layout' => 'section-cards-guesthouse-extra-folders'],
                    'items' => [
                        [
                            'heading' => 'A seat at the table',
                            'body' => 'Come on your own or bring a friend. Pull up a chair and pass the first plate to your neighbor.',
                            'button' => ['label' => 'Explore the courses', 'url' => '/menu'],
                        ],
                        [
                            'heading' => 'A room of your own',
                            'body' => 'Bring the whole table together for a birthday, a reunion or dinner after a day of work.',
                            'button' => ['label' => 'Plan a private dinner', 'url' => '/gather'],
                        ],
                    ],
                ],
                [
                    'type' => 'content', 'heading' => 'A note from the kitchen',
                    'style' => ['layout' => 'section-content-menu-field-notes'],
                    'body' => 'The first peas tell us when spring has arrived. Later, tomatoes take over the counter. Our menu follows those small changes, right down to the last bowl of strawberries.',
                ],
            ]),
            StarterPage::make('Menu', '/menu', self::ACCENT, 'A sample evening menu of spring peas, roast fennel and strawberries.', [
                StarterPage::hero(
                    'hero-picture-caption-opening', 'An evening in early summer', 'A sample menu',
                    'Tonight, fennel takes the middle of the table. We roast it until the edges catch, then spoon over a sharp green sauce.',
                    'Ask about a date', '/gather', spacing: 'compact'
                ) + StarterPage::artwork('/assets/builder-demos/supper-detail.webp'),
                [
                    'type' => 'pricing', 'heading' => 'From the kitchen',
                    'style' => ['layout' => 'section-pricing-tea-tasting-service-column'],
                    'body' => 'These sample dishes and prices change with the market. Ask for the current menu before making plans.',
                    'plans' => [
                        [
                            'heading' => 'Peas on toast', 'price' => '$12', 'badge' => 'To begin',
                            'body' => 'Charred sourdough, crushed peas, lemon ricotta and a handful of mint.',
                        ],
                        [
                            'heading' => 'Roast fennel', 'price' => '$24', 'badge' => 'Main course',
                            'body' => 'Caramelized fennel, creamy white beans, salsa verde and olive oil.',
                        ],
                        [
                            'heading' => 'Strawberries', 'price' => '$9', 'badge' => 'Something sweet',
                            'body' => 'Warm berries, toasted oat crumble and a jug of cold cream.',
                        ],
                    ],
                ],
                [
                    'type' => 'faq', 'heading' => 'Before you join us',
                    'style' => ['layout' => 'section-faq-group-table-booking-register', 'tone' => 'dark'],
                    'entries' => [
                        ['question' => 'Can I come on my own?', 'answer' => 'Yes. Choose the shared table when you write and tell us which evening you have in mind.'],
                        ['question' => 'How can I check ingredients?', 'answer' => 'Ask for the kitchen’s current ingredient list and discuss any dietary needs before deciding to join us.'],
                        ['question' => 'Does sending a request save my place?', 'answer' => 'A request starts a conversation. Wait for the date, price and number of seats to be confirmed before you travel.'],
                    ],
                ],
            ]),
            StarterPage::make('Private dining', '/gather', self::ACCENT, 'Ask about a seat at a shared supper or plan a private evening.', [
                StarterPage::hero(
                    'hero-invitation-broadside', 'Shared tables and private dining', 'Who’s coming to dinner?',
                    'Start with a possible date and a rough headcount. A single place at supper is just as welcome as a roomful of friends.',
                    'Ask about dinner', '#contact', spacing: 'normal'
                ),
                [
                    'type' => 'process', 'heading' => 'Planning your evening',
                    'style' => ['layout' => 'section-process-event-room-reset-workorder', 'tone' => 'tint'],
                    'steps' => [
                        ['heading' => 'Choose a table', 'body' => 'Tell us if you would like to join a shared supper or gather a group of your own.'],
                        ['heading' => 'Talk through the menu', 'body' => 'Check the dishes, serving style and price for your date.'],
                        ['heading' => 'Agree on the details', 'body' => 'Confirm the arrival time and final number of places with the host.'],
                    ],
                ],
                [
                    'type' => 'form', 'enabled' => true, 'collect_phone' => false,
                    'style' => ['layout' => 'section-form-guesthouse-access-route-enquiry'],
                    'heading' => 'A place at the table',
                    'intro' => 'Ask about a shared supper or a private dinner. Sending a message doesn’t reserve seats.',
                    'message_label' => 'What do you have in mind?',
                    'message_hint' => 'Include a date and how many people are coming. Leave out payment details.',
                    'submit_label' => 'Send dinner inquiry',
                    'success_message' => 'Thanks for writing. We’ve received your inquiry. No seats have been reserved.',
                    'choice' => [
                        'label' => 'Which table interests you?',
                        'options' => ['Shared table', 'Private dinner', 'Help me choose'],
                        'required' => false,
                    ],
                ],
            ]),
        ];
    }
}
