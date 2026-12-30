<?php

declare(strict_types=1);

namespace App\Services;

final class InspectionStarter
{
    public const ACCENT = '#a43a14';

    /** @return list<array<string,mixed>> */
    public static function pages(): array
    {
        return [
            StarterPage::make('Home', '/', self::ACCENT, 'Arrange an independent workshop inspection before buying a used car. See what the report covers and ask for a visit.', [
                StarterPage::hero('hero-workbench-intro', 'See past the paint.', 'Used car inspections',
                    'Bring the car to our workshop before you commit. Take away a written report with visible wear, gaps in the records and questions for the seller.',
                    'Inside the inspection', '/inspection', tone: 'dark', spacing: 'compact') + StarterPage::artwork('/assets/builder-demos/auto-hero.webp'),
                [
                    'type' => 'process', 'heading' => 'Before you buy', 'style' => ['layout' => 'training-circuit', 'tone' => 'light', 'spacing' => 'roomy'],
                    'steps' => [
                        ['heading' => 'Ask the seller', 'body' => 'Get permission to bring the car to the workshop. Ask if the service records can come too.'],
                        ['heading' => 'Agree on a visit', 'body' => 'Tell us about the car. We confirm the checks, fee and available times with you before booking.'],
                        ['heading' => 'Read the report', 'body' => 'Go through the findings with us. Take a list of questions back to the seller while you decide.'],
                    ],
                ],
                [
                    'type' => 'cta', 'heading' => 'Have a car in mind?',
                    'body' => 'Start with the year, make and model. We can discuss access with you before you set a date.',
                    'style' => ['layout' => 'split', 'tone' => 'dark', 'spacing' => 'normal'],
                    'button' => ['label' => 'Ask about a visit', 'url' => '/appointment'],
                ],
            ]),
            StarterPage::make('Inspection', '/inspection', self::ACCENT, 'Read an example inspection report and see which checks depend on access to the car.', [
                StarterPage::hero('hero-project-brief', 'Inside the inspection', 'How to read the report',
                    'Look at a brake disc under the workshop light. A visible ridge is a useful observation. Measuring the disc and checking the service history tell you more.',
                    'Discuss a car', '/appointment', spacing: 'normal') + StarterPage::artwork('/assets/builder-demos/auto-detail.webp'),
                [
                    'type' => 'cards', 'heading' => 'A sample report', 'style' => ['layout' => 'service-matrix', 'tone' => 'tint'],
                    'items' => [
                        ['heading' => 'Observed', 'body' => 'The front tires show more wear on their inner edges. Ask when the alignment was last checked.'],
                        ['heading' => 'Record needed', 'body' => 'The service book has a gap between entries. Ask the seller for invoices covering that period.'],
                        ['heading' => 'Access limited', 'body' => 'A fixed cover blocked the view of the lower engine. The report marks that area as unchecked.'],
                    ],
                ],
                [
                    'type' => 'faq', 'heading' => 'What the report covers', 'style' => ['layout' => 'policy-sidebar'],
                    'entries' => [
                        ['question' => 'Will you take the car apart?', 'answer' => 'We check accessible areas with the car assembled. We identify anything we cannot inspect and explain where further investigation could help.'],
                        ['question' => 'Does a report guarantee the car?', 'answer' => 'No. It records observations on the day. Hidden faults and future repairs are outside its scope. It does not replace a statutory inspection or a warranty.'],
                        ['question' => 'What if the seller cannot bring it in?', 'answer' => 'Ask us about access before making arrangements. We need the car at our workshop and permission from the seller for the agreed checks.'],
                    ],
                ],
            ]),
            StarterPage::make('Visit', '/appointment', self::ACCENT, 'Ask about a car, workshop access and a possible inspection date. The service desk confirms the fee and timing separately.', [
                StarterPage::hero('hero-compact-directory-header', 'Tell us about the car', 'An inspection request',
                    'You can ask a question while you’re still talking to the seller. Wait for a confirmed time before bringing the car in.',
                    'Start a request', '#contact', tone: 'dark', spacing: 'compact'),
                [
                    'type' => 'form', 'enabled' => true, 'collect_phone' => false,
                    'style' => ['layout' => 'inquiry-sheet', 'tone' => 'light'],
                    'heading' => 'Ask the workshop',
                    'intro' => 'Keep the seller’s details private. Leave out license plates, vehicle identification numbers and payment details.',
                    'choice' => [
                        'label' => 'Where are you in the process?',
                        'options' => ['Comparing cars', 'Talking to the seller', 'Ready to arrange a visit'],
                        'required' => false,
                    ],
                    'message_label' => 'Car and questions',
                    'message_hint' => 'Include the year, make and model if known. Is there anything you want us to look at?',
                    'submit_label' => 'Send inspection request',
                    'success_message' => 'The workshop received your request. A visit still needs to be confirmed.',
                ],
            ]),
        ];
    }
}
