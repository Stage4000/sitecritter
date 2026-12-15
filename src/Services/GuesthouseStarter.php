<?php

declare(strict_types=1);

namespace App\Services;

final class GuesthouseStarter
{
    public const ACCENT = '#205b4a';

    /** @return list<array<string,mixed>> */
    public static function pages(): array
    {
        return [
            StarterPage::make('Home', '/', self::ACCENT, 'Two quiet guest rooms, breakfast at a shared table and a footpath through the trees.', [
                StarterPage::hero('hero-practical-scene-note', 'A woodland stay', 'A two-room guesthouse',
                    'Wake to the kettle on the stove. Take your coffee out to the terrace and watch the mist lift from the hillside.',
                    'Find your room', '/stay', spacing: 'compact') + StarterPage::artwork('/assets/builder-demos/stay-hero.webp'),
                ['type' => 'content', 'heading' => 'The long way to the bakery', 'style' => ['layout' => 'editorial-columns'],
                    'body' => 'Follow the lane into the village in ten minutes, or take the path behind the house. It winds through the orchard and comes out at the old mill. There’s a hand-drawn map by the boots.'],
                ['type' => 'facts', 'heading' => 'A day at the house', 'style' => ['layout' => 'section-facts-guesthouse-check-in-arrival-plain-keys', 'tone' => 'tint'],
                    'facts' => [
                        ['label' => 'Breakfast', 'value' => '8 to 10 am'],
                        ['label' => 'Check-out', 'value' => 'By 11 am'],
                        ['label' => 'Check-in', 'value' => '3 to 7 pm'],
                    ]],
                ['type' => 'cta', 'heading' => 'Coming by train?', 'body' => 'Plan the last stretch from the station or ask about an arrival time.',
                    'style' => ['layout' => 'action-ticket'], 'button' => ['label' => 'Plan your visit', 'url' => '/visit']],
            ]),
            StarterPage::make('Stay', '/stay', self::ACCENT, 'Compare beds, steps and bathrooms in the Garden room and Loft before asking about dates.', [
                StarterPage::hero('hero-picture-caption-opening', 'Garden or treetops?', 'The rooms',
                    'Both rooms sleep two. We leave fresh bread, fruit and a pot of preserves on the breakfast table each morning.',
                    'Ask about dates', '/visit', spacing: 'compact') + StarterPage::artwork('/assets/builder-demos/stay-detail.webp'),
                ['type' => 'cards', 'heading' => 'Choose your view', 'style' => ['layout' => 'section-cards-guesthouse-room-choices-footnotes', 'tone' => 'tint'],
                    'items' => [
                        ['heading' => 'Garden room', 'body' => 'One queen bed, a reading chair by the window and an en suite shower. On the ground floor, with two stone steps at the front door.'],
                        ['heading' => 'The loft', 'body' => 'Two single beds under the eaves and a private bathroom across the landing. A flight of fifteen stairs leads up from the hall.'],
                    ]],
                ['type' => 'features', 'heading' => 'Spaces we share', 'style' => ['layout' => 'section-features-guesthouse-quiet-hours-and-shared-spaces'],
                    'items' => ['Tea and coffee in the breakfast room', 'A shelf of walking maps in the hall', 'A terrace facing the woods', 'Quiet hours from 10 pm to 7 am']],
            ]),
            StarterPage::make('Visit', '/visit', self::ACCENT, 'Plan your journey from the station and ask the hosts about rooms, dates or arrival arrangements.', [
                StarterPage::hero('hero-opening-letter', 'The last mile', 'Getting here',
                    'From the village station, take the lane past the mill. The walk takes about twenty minutes and ends with a short gravel slope.',
                    'Contact the hosts', '#contact', tone: 'dark', spacing: 'normal'),
                ['type' => 'faq', 'heading' => 'Arriving at the house', 'style' => ['layout' => 'section-faq-guesthouse-early-and-late-arrival-questions'],
                    'entries' => [
                        ['question' => 'Where can I park?', 'answer' => 'Each room has one space on the gravel drive. Please leave the gate to the orchard clear.'],
                        ['question' => 'Can I arrive after 7 pm?', 'answer' => 'Ask before you travel. We’ll check when a host can meet you at the house and agree a time to hand over the key.'],
                        ['question' => 'Can I check the entrance dimensions?', 'answer' => 'Tell us which part of the route you’d like measured. We can share doorway widths and step heights before you decide.'],
                    ]],
                StarterPage::inquiry('A note to the hosts', 'Share your dates, the number of guests and a room preference. We’ll check availability and send a rate. Please leave out payment details.',
                    'Ask about a stay', 'We received your inquiry. Your stay still needs to be confirmed.'),
            ]),
        ];
    }
}
