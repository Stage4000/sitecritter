<?php

declare(strict_types=1);

namespace App\Services;

final class TextileStarter
{
    public const ACCENT = '#125950';

    /** @return list<array<string,mixed>> */
    public static function pages(): array
    {
        return [
            StarterPage::make('Studio', '/', self::ACCENT, 'Explore small collections of woven cloth and custom textiles for interiors.', [
                StarterPage::hero('hero-studio-closing-signature', 'Cloth for everyday life', 'Woven in small runs',
                    'A pencil line becomes a repeat. A repeat becomes a length of linen. In the studio, we design fabric around the way a room is used.', 'View the collection', '/collection'),
                ['type' => 'facts', 'heading' => 'Inside the studio', 'style' => ['layout' => 'property-stripe', 'tone' => 'dark', 'spacing' => 'roomy'],
                    'facts' => [
                        ['value' => 'Linen and wool', 'label' => 'Materials'],
                        ['value' => 'Warp and weft', 'label' => 'Pattern studies'],
                        ['value' => 'By commission', 'label' => 'Custom pieces'],
                    ]],
                ['type' => 'cta', 'heading' => 'Working on a room?', 'body' => 'Start with a swatch, a window or a colour you keep coming back to.',
                    'style' => ['layout' => 'action-ticket', 'spacing' => 'roomy'], 'button' => ['label' => 'Discuss a commission', 'url' => '/commissions']],
            ]),
            StarterPage::make('Collection', '/collection', self::ACCENT, 'Three textile studies in rhythm, texture and natural light.', [
                StarterPage::hero('hero-editorial-masthead', 'Studies in repetition', 'The collection',
                    'Look closely at a stripe, a check and a loose weave. Each plays with light in a different way.', 'Request a material study', '/commissions'),
                ['type' => 'cards', 'heading' => 'Three cloth studies', 'style' => ['layout' => 'section-cards-materials-exchange-choice-swatchboard'],
                    'items' => [
                        ['heading' => 'Tide line', 'body' => 'An uneven indigo stripe on chalk linen. The pattern loosens toward the hem.']
                            + StarterPage::artwork('/assets/builder-demos/cloth-stripe.webp'),
                        ['heading' => 'Orchard grid', 'body' => 'Olive and rust cross in a dense wool check designed for a reading chair.']
                            + StarterPage::artwork('/assets/builder-demos/cloth-check.webp'),
                        ['heading' => 'Morning mist', 'body' => 'An open weave softens the edges of a bright window without losing the view.']
                            + StarterPage::artwork('/assets/builder-demos/cloth-mist.webp'),
                    ]],
                ['type' => 'content', 'heading' => 'Choosing by daylight', 'style' => ['layout' => 'editorial-columns', 'spacing' => 'roomy'],
                    'body' => 'Pin the swatch where the fabric will hang. Look again at dusk, then under the lamp you use most. A warm thread can disappear in one light and sing in another.'],
            ]),
            StarterPage::make('Commissions', '/commissions', self::ACCENT, 'Plan a custom textile from the first sketch to the finished piece.', [
                StarterPage::hero('hero-project-brief', 'Begin with the room', 'Custom textiles',
                    'A window that catches the afternoon sun. A bench that needs a softer edge. Tell us what you want the cloth to do.', 'Send a project outline', '#contact'),
                ['type' => 'features', 'heading' => 'A useful first brief', 'style' => ['layout' => 'workshop-board', 'tone' => 'tint', 'spacing' => 'roomy'],
                    'items' => ['What you are making', 'Approximate dimensions and units', 'Colours and finishes nearby', 'When the piece is needed']],
                StarterPage::inquiry('Send a project outline', 'A few lines are enough to start. Leave out your address and payment information.',
                    'Send outline', 'Your project outline was recorded. No order was placed.') + [
                        'message_label' => 'Tell us about the room',
                        'message_hint' => 'Describe the light, colours and textures you want to live with.',
                        'choice' => [
                            'label' => 'What would you like to make?',
                            'options' => ['Curtains or blinds', 'Upholstery', 'A wall hanging', 'Something else'],
                            'required' => false,
                        ],
                    ],
            ]),
        ];
    }
}
