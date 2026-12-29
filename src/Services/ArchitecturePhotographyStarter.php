<?php

declare(strict_types=1);

namespace App\Services;

final class ArchitecturePhotographyStarter
{
    public const ACCENT = '#923f23';

    /** @return list<array<string,mixed>> */
    public static function pages(): array
    {
        return [
            StarterPage::make('Studio', '/', self::ACCENT, 'Architectural photography for homes, gardens and the places where the two meet.', [
                StarterPage::hero('hero-title-bridge', 'Where the light falls', 'Architecture & interiors',
                    'The last patch of sun on a wall. A ribbon of pool light on the ceiling. Architectural photography for homes and gardens.',
                    'Explore the courtyard', '/courtyard', spacing: 'compact')
                    + StarterPage::artwork('/assets/builder-demos/courtyard-hero.webp'),
                ['type' => 'content', 'heading' => 'The garden room',
                    'style' => ['layout' => 'section-content-photography-selects-essay-cutout-plate', 'tone' => 'tint'],
                    'body' => "The garden is another room. A pair of chairs gives it scale. A line of paving stones takes the eye from the terrace into the grasses.\n\nFor landscape designers, we pair these wider views with details of texture and planting."]
                    + StarterPage::artwork('/assets/builder-demos/gardens-hero.webp'),
                ['type' => 'cta', 'heading' => 'Have a space in mind?', 'style' => ['layout' => 'section-cta-web-studio-scope-call-slot', 'tone' => 'dark'],
                    'body' => 'Tell us which spaces matter and where the photographs will appear.',
                    'button' => ['label' => 'Brief the studio', 'url' => '/brief']],
            ]),
            StarterPage::make('Courtyard study', '/courtyard', self::ACCENT, 'A study of a courtyard house, from the edge of the pool to the living room.', [
                StarterPage::hero('hero-picture-caption-opening', 'Inside the courtyard', 'House study 01',
                    'The doors fold away. Follow the edge of the pool from the terrace all the way to the sofa.',
                    'Ask about a shoot', '/brief', tone: 'dark', spacing: 'compact')
                    + StarterPage::artwork('/assets/builder-demos/courtyard-detail.webp'),
                ['type' => 'content', 'heading' => 'One tree, two frames',
                    'style' => ['layout' => 'section-content-lighting-showroom-room-first-brief'],
                    'body' => "From the water, the olive tree breaks up a long stretch of terracotta. From the living room, its branches sit inside the frame of the open doors.\n\nWe return to a detail like this throughout a shoot. It gives a reader a way to place each photograph on the plan."]
                    + StarterPage::artwork('/assets/builder-demos/courtyard-hero.webp'),
                ['type' => 'process', 'heading' => 'How a series takes shape', 'style' => ['layout' => 'section-process-makers-market-foldout', 'tone' => 'tint'],
                    'steps' => [
                        ['heading' => 'Walk the plan', 'body' => 'Mark the approach, the spaces that connect and the materials worth seeing up close.'],
                        ['heading' => 'Follow the sun', 'body' => 'Choose the moment when a shadow reveals the depth of a window or the curve of a wall.'],
                        ['heading' => 'Edit in sequence', 'body' => 'Pair a wide frame with a quiet detail. Leave enough space for a designer to set a title.'],
                    ]],
                ['type' => 'cta', 'heading' => 'Plan a series', 'style' => ['layout' => 'section-cta-consultation-statement'],
                    'body' => 'Share the story behind your project. A short note is enough to start.',
                    'button' => ['label' => 'Send a brief', 'url' => '/brief']],
            ]),
            StarterPage::make('Commission', '/brief', self::ACCENT, 'Ask about a photography commission, usage and timing for a finished project.', [
                StarterPage::hero('hero-opening-letter', 'Tell us about the space', 'Photography commissions',
                    'An architect’s portfolio, a magazine feature and a planting study each need a different set of pictures.',
                    'Write a short brief', '#contact', spacing: 'compact'),
                ['type' => 'faq', 'heading' => 'Before the shoot', 'style' => ['layout' => 'section-faq-photo-studio-image-delivery-full-rail'],
                    'entries' => [
                        ['question' => 'What belongs in the brief?', 'answer' => 'Start with the type of space, the general area and a rough date. Leave out private addresses and entry details.'],
                        ['question' => 'Can several teams use the pictures?', 'answer' => 'Name the teams and how they want to use the images. Include print, press and web uses so the proposal can address each one.'],
                        ['question' => 'What if the garden is still growing in?', 'answer' => 'Mention which plants or views matter most. Interiors and gardens can be photographed at different times of year.'],
                    ]],
                ['type' => 'form', 'style' => ['layout' => 'section-form-letterhead-enquiry', 'tone' => 'tint'],
                    'heading' => 'Your project brief', 'intro' => 'Start with a space and the story behind it.',
                    'enabled' => true, 'collect_phone' => false,
                    'choice' => ['label' => 'What are you planning?', 'options' => ['A building study', 'Interiors', 'Landscape photography', 'A mixed series'], 'required' => false],
                    'message_label' => 'Project, timing and intended use', 'message_hint' => 'Which rooms or outdoor spaces should the photographs connect?',
                    'submit_label' => 'Send project brief', 'success_message' => 'Thank you for sharing the project. A shoot date still needs to be agreed.'],
            ]),
        ];
    }
}
