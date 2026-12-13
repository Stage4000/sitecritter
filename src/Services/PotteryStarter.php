<?php

declare(strict_types=1);

namespace App\Services;

final class PotteryStarter
{
    public const ACCENT = '#a5422a';

    /** @return list<array<string,mixed>> */
    public static function pages(): array
    {
        return [
            StarterPage::make('Studio', '/', self::ACCENT, 'Find a hand-building workshop or try the pottery wheel for the first time.', [
                StarterPage::hero('hero-document-cover', 'Make a cup by hand', 'Clay workshops for beginners',
                    'Press your thumb into a ball of clay and turn it slowly. A small hollow grows into a cup that fits your hand.', 'Choose a workshop', '/workshops', illustrated: true),
                ['type' => 'process', 'heading' => 'From clay to cupboard', 'style' => ['layout' => 'briefing-ribbon', 'tone' => 'tint'],
                    'steps' => [
                        ['heading' => 'Shape', 'body' => 'Build the walls and try different handles.'],
                        ['heading' => 'Finish', 'body' => 'Choose a surface and leave the piece to dry.'],
                        ['heading' => 'Collect', 'body' => 'Check with the studio before coming back for your fired piece.'],
                    ]],
                ['type' => 'content', 'heading' => 'A place for first attempts', 'style' => ['layout' => 'margin-notes'],
                    'body' => 'Keep the thumbprint under the handle. Leave the little ridge that catches the light. Those are the parts you’ll recognise when your cup comes out of the kiln.'],
            ]),
            StarterPage::make('Workshops', '/workshops', self::ACCENT, 'Compare the feel of building by hand with the rhythm of throwing on a wheel.', [
                StarterPage::hero('hero-choice-working-stage', 'Two ways into clay', 'Start at the table or at the wheel',
                    'Pick the movement you want to learn. Ask about the next class and material costs before choosing a date.', 'Ask about a class', '/visit'),
                ['type' => 'cards', 'heading' => 'At the workbench', 'style' => ['layout' => 'service-matrix', 'tone' => 'dark'],
                    'items' => [
                        ['heading' => 'Pinch and coil', 'body' => 'Work slowly at the table. Add a coil, smooth the join and shape a small breakfast bowl.'],
                        ['heading' => 'Wheel basics', 'body' => 'Practise centring the clay and opening the form before pulling the walls of a cylinder.'],
                    ]],
                ['type' => 'features', 'heading' => 'What to check before booking', 'style' => ['layout' => 'menu-index'],
                    'items' => ['Session length', 'Clay and firing costs', 'Aprons and tools', 'Collection dates']],
            ]),
            StarterPage::make('First visit', '/visit', self::ACCENT, 'Prepare for a pottery workshop and contact the teaching studio.', [
                StarterPage::hero('hero-practical-scene-note', 'Come ready to get muddy', 'A little preparation',
                    'Wear something comfortable that can take a splash of clay. Bring your questions about the process.', 'Explore the workshops', '/workshops'),
                ['type' => 'facts', 'heading' => 'In your bag', 'style' => ['layout' => 'ledger'],
                    'facts' => [
                        ['value' => 'A small towel', 'label' => 'For wet hands'],
                        ['value' => 'A sketch', 'label' => 'If you have a shape in mind'],
                        ['value' => 'A notebook', 'label' => 'For glaze names and collection details'],
                    ]],
                StarterPage::inquiry('Talk to the studio', 'Tell us which technique you want to try and how many people would like to join.',
                    'Ask about lessons', 'Your inquiry was recorded. A workshop place has not been reserved.'),
            ]),
        ];
    }
}
