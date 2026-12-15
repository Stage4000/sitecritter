<?php

declare(strict_types=1);

namespace App\Services;

final class FloralStarter
{
    public const ACCENT = '#8d3052';

    /** @return list<array<string,mixed>> */
    public static function pages(): array
    {
        return [
            StarterPage::make('Flowers', '/', self::ACCENT, 'Explore arrangements shaped by the season, from small gestures to flowers for a whole room.', [
                StarterPage::hero('hero-consultation-title-rail', 'Let the season pick the flowers', 'Bunches, table flowers and installations',
                    'Choose the feeling first. We’ll bring together what is opening now, with a little movement from grasses and trailing stems.', 'Find an arrangement', '/arrangements', illustrated: true),
                ['type' => 'cards', 'heading' => 'What are the flowers for?', 'style' => ['layout' => 'portfolio-mosaic', 'tone' => 'tint'],
                    'items' => [
                        ['heading' => 'A small gesture', 'body' => 'A loose bunch for a neighbour, a thank-you or the end of a long week.'],
                        ['heading' => 'An evening together', 'body' => 'Low bowls and little bud vases that leave space for conversation across the table.'],
                        ['heading' => 'A gathering', 'body' => 'From the first flowers at the entrance to the last stem on the cake table.'],
                    ]],
                ['type' => 'cta', 'heading' => 'Have a date in mind?', 'style' => ['layout' => 'action-ticket', 'tone' => 'dark'],
                    'body' => 'Tell us about the place, the people and a colour you love.', 'button' => ['label' => 'Send a brief', 'url' => '/brief']],
            ]),
            StarterPage::make('Arrangements', '/arrangements', self::ACCENT, 'Build a floral brief around the shape of the space and the colours you love.', [
                StarterPage::hero('hero-title-bridge', 'Start with a palette', 'A field guide to colour',
                    'A palette leaves room for a market surprise. Choose a direction, then tell us which tones feel right.', 'Describe your flowers', '/brief'),
                ['type' => 'features', 'heading' => 'Four starting points', 'style' => ['layout' => 'workshop-board'],
                    'items' => ['Orchard · apple green, ivory and blush', 'Ember · persimmon, rust and rose', 'Dusk · plum, violet and ink', 'Meadow · butter yellow, white and sage']],
                ['type' => 'process', 'heading' => 'Fitting the space', 'style' => ['layout' => 'timeline', 'tone' => 'tint'],
                    'steps' => [
                        ['heading' => 'Choose a focal point', 'body' => 'A doorway calls for height. A dining table usually needs a lower profile.'],
                        ['heading' => 'Measure the surface', 'body' => 'Include the vase opening and the width you can spare.'],
                        ['heading' => 'Think about the light', 'body' => 'Describe the room at the time your guests will see it.'],
                    ]],
            ]),
            StarterPage::make('Your brief', '/brief', self::ACCENT, 'Ask the florist about availability and share the outline of a gathering.', [
                StarterPage::hero('hero-afterword-invitation', 'Tell us about the occasion', 'An inquiry starts the conversation',
                    'Include the date, the kind of arrangement and an approximate budget if you know it.', 'Browse palettes', '/arrangements'),
                ['type' => 'faq', 'heading' => 'A few details', 'style' => ['layout' => 'stacked'],
                    'entries' => [
                        ['question' => 'Can I request a particular flower?', 'answer' => 'Mention it in your note. We can discuss alternatives if it is out of season.'],
                        ['question' => 'Do I need to know the exact quantities?', 'answer' => 'A rough table count or an idea of the room size is enough for a first conversation.'],
                    ]],
                StarterPage::inquiry('Share your ideas', 'Use the message box for your date and colour preferences. Leave out private addresses and payment details.',
                    'Send flower brief', 'Your brief was recorded. Your order and date still need confirmation.'),
            ]),
        ];
    }
}
