<?php

declare(strict_types=1);

namespace App\Services;

final class WalkingStarter
{
    public const ACCENT = '#79502d';

    /** @return list<array<string,mixed>> */
    public static function pages(): array
    {
        return [
            StarterPage::make('Welcome', '/', self::ACCENT, 'Plan a walking break with a quiet guesthouse as your base.', [
                StarterPage::hero('hero-retreat-picture-poster', 'A weekend on foot', 'A guesthouse walking guide',
                    'Unpack once. Spend Saturday on the wooded ridge and follow the river on a slow Sunday morning.', 'Choose a walk', '/walks'),
                ['type' => 'process', 'heading' => 'An unhurried weekend', 'style' => ['layout' => 'timeline', 'tone' => 'tint', 'spacing' => 'roomy'],
                    'steps' => [
                        ['heading' => 'Friday evening', 'body' => 'Settle in and take a short stroll through the village.'],
                        ['heading' => 'Saturday on the ridge', 'body' => 'Pack lunch for the high woods. Leave the afternoon open for the walk back.'],
                        ['heading' => 'Sunday by the water', 'body' => 'Take the short river path while the village wakes up. Stop for coffee on the way back.'],
                    ]],
                ['type' => 'cta', 'heading' => 'Before you pack', 'style' => ['layout' => 'repair-callout', 'tone' => 'dark', 'spacing' => 'roomy'],
                    'body' => 'Arriving by train or looking for a step-free room? Ask us about the details before you book.',
                    'button' => ['label' => 'Plan a stay', 'url' => '/stay']],
            ]),
            StarterPage::make('Walks', '/walks', self::ACCENT, 'Compare a riverside wander and a longer woodland outing.', [
                StarterPage::hero('hero-practical-reading-spread', 'River path or ridge?', 'Two ideas for a day outside',
                    'These are sample outings. Check current maps, access and local conditions before heading out.', 'Ask a local question', '/stay'),
                ['type' => 'cards', 'heading' => 'Choose your pace', 'style' => ['layout' => 'section-cards-marina-office-visitor-route-cards', 'tone' => 'tint'],
                    'items' => [
                        ['heading' => 'The river bend', 'body' => 'For a slow morning with a sketchbook. Watch for ripples under the willows and stop for a coffee on the way back.']
                            + StarterPage::artwork('/assets/builder-demos/walk-river.webp'),
                        ['heading' => 'The high woods', 'body' => 'For a longer outing under the trees. Pack a lunch and leave room in the day for the climb.']
                            + StarterPage::artwork('/assets/builder-demos/walk-ridge.webp'),
                    ]],
                ['type' => 'facts', 'heading' => 'Things to check locally', 'style' => ['layout' => 'ledger', 'spacing' => 'roomy'],
                    'facts' => [
                        ['value' => 'Paths and gates', 'label' => 'Access'],
                        ['value' => 'Forecast and daylight', 'label' => 'Conditions'],
                        ['value' => 'Last bus', 'label' => 'Return travel'],
                    ]],
            ]),
            StarterPage::make('Plan a stay', '/stay', self::ACCENT, 'Check arrival details and ask about a walking break.', [
                StarterPage::hero('hero-opening-letter', 'A little planning before you arrive', 'Guest information',
                    'Tell us how you plan to travel and what kind of walking you enjoy.', 'Ask about your dates', '#contact'),
                ['type' => 'faq', 'heading' => 'Planning ahead', 'style' => ['layout' => 'policy-sidebar', 'spacing' => 'roomy'],
                    'entries' => [
                        ['question' => 'Can I arrive without a car?', 'answer' => 'Share your arrival station and day so we can discuss the last part of your journey.'],
                        ['question' => 'How do I check step-free access?', 'answer' => 'Ask us about entrances, stairs and room layouts before you book.'],
                        ['question' => 'Does an inquiry hold a room?', 'answer' => 'No. Please wait for a separate booking confirmation before arranging travel.'],
                    ]],
                StarterPage::inquiry('Ask about a stay', 'Include your preferred dates, party size and any questions about the property.',
                    'Send inquiry', 'Your inquiry was recorded. No room has been reserved.') + [
                        'message_label' => 'Dates and questions',
                        'message_hint' => 'Share an approximate arrival date and the number of guests. Leave out payment details.',
                        'choice' => [
                            'label' => 'Which walk interests you?',
                            'options' => ['The river bend', 'The high woods', 'A shorter alternative', 'Just the stay'],
                            'required' => false,
                        ],
                    ],
            ]),
        ];
    }
}
