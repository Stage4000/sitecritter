<?php

declare(strict_types=1);

namespace App\Services;

/** An editable local service, from a first look at the work to a quote request. */
final class GardenCareStarter
{
    public const ACCENT = '#315749';

    /** @return list<array<string,mixed>> */
    public static function pages(): array
    {
        $path = StarterPage::artwork('/assets/builder-demos/gardens-hero.webp');
        $planting = StarterPage::artwork('/assets/builder-demos/gardens-detail.webp');

        return [
            StarterPage::make('Home', '/', self::ACCENT, 'Seasonal care, planting and one-off visits for small gardens and courtyards.', [
                StarterPage::hero('hero-retreat-picture-poster', 'Room to grow', 'Neighbourhood garden care',
                    'A path lost under the lavender. A bare patch by the gate. We work with the garden you have, one border at a time.',
                    'Request a quote', '/contact') + $path,
                [
                    'type' => 'cards', 'heading' => 'What needs attention?',
                    'style' => ['layout' => 'featured-deck', 'tone' => 'tint'],
                    'items' => [
                        ['heading' => 'A seasonal tidy', 'body' => 'Open up a path, cut back tired growth and make space for the next flush of flowers.'] + $planting,
                        ['heading' => 'A border refresh', 'body' => 'Keep the plants you love. Move crowded clumps and choose something for the gaps.'],
                        ['heading' => 'A regular hand', 'body' => 'Share the work through the seasons. Choose the jobs you enjoy and leave us the rest.'],
                    ],
                ],
                ['type' => 'cta', 'heading' => 'Start with a walk around', 'style' => ['layout' => 'section-cta-consultation-statement', 'tone' => 'dark'],
                    'body' => 'Before we bring the tools, we’ll talk about what stays, what changes and how much time you want to spend outside.',
                    'button' => ['label' => 'How we work', 'url' => '/about']],
            ]),
            StarterPage::make('About', '/about', self::ACCENT, 'What happens on a first garden visit, how we plan the work and what goes into a quote.', [
                StarterPage::hero('hero-practical-scene-note', 'How we work', 'Out in the garden',
                    'The sunniest corner might be where you hang the washing. We ask how you use the space before we suggest what to plant.',
                    'Plan a visit', '/contact', spacing: 'compact') + $planting,
                [
                    'type' => 'process', 'heading' => 'A first visit', 'style' => ['layout' => 'timeline', 'tone' => 'tint'],
                    'steps' => [
                        ['heading' => 'Walk the plot', 'body' => 'Show us a favourite plant, a difficult corner and where you like to sit.'],
                        ['heading' => 'Set priorities', 'body' => 'We’ll separate this season’s jobs from changes that can wait and agree on what to leave alone.'],
                        ['heading' => 'Review the quote', 'body' => 'Check the time, plants and disposal costs before deciding which jobs to book.'],
                    ],
                ],
                ['type' => 'content', 'heading' => 'A little space around the salvia',
                    'style' => ['layout' => 'section-content-run-in-story'],
                    'body' => 'Sometimes a border needs fewer plants. Lift one crowded clump, split it and move a piece to the other side of the path. The same purple catches your eye twice.'],
                ['type' => 'cta', 'heading' => 'What would you keep?', 'body' => 'Tell us about your patch and the help you have in mind.',
                    'style' => ['layout' => 'repair-callout', 'tone' => 'dark'], 'button' => ['label' => 'Ask for a quote', 'url' => '/contact']],
            ]),
            StarterPage::make('Contact', '/contact', self::ACCENT, 'Ask about a garden visit, the area we cover or a quote for seasonal work.', [
                StarterPage::hero('hero-consultation-title-rail', 'A garden visit', 'Quotes and enquiries',
                    'A few lines about your garden are enough to start. We’ll check the area and discuss what you need before arranging a time.',
                    'Request a quote', '#contact', spacing: 'compact'),
                [
                    'type' => 'faq', 'heading' => 'Before you write', 'style' => ['layout' => 'policy-sidebar'],
                    'entries' => [
                        ['question' => 'Do I need a planting plan?', 'answer' => 'No. Tell us what is working and where you could use another pair of hands.'],
                        ['question' => 'Can you reach my garden?', 'answer' => 'Start with your neighbourhood and mention any narrow gates or steps. Save keys and access codes for a separate conversation.'],
                        ['question' => 'Can I ask about just one visit?', 'answer' => 'Yes. Describe the job and let us know when you would like it done. A request does not commit you to ongoing care.'],
                    ],
                ],
                StarterPage::inquiry('Tell us about your garden', 'Include your neighbourhood, the approximate size of the space and the main job. Leave out your full address and access codes.',
                    'Send quote request', 'We received your message. Your garden visit has not been scheduled yet.'),
            ]),
        ];
    }
}
