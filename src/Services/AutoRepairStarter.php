<?php

declare(strict_types=1);

namespace App\Services;

final class AutoRepairStarter
{
    public const ACCENT = '#a43a14';

    /** @return list<array<string,mixed>> */
    public static function pages(): array
    {
        return [
            StarterPage::make('Home', '/', self::ACCENT, 'An independent neighborhood workshop for routine maintenance, diagnostics and written estimates.', [
                StarterPage::hero('hero-captioned-reference', 'Repairs on your terms', 'Neighborhood garage',
                    'We look after the cars that get you to work and back. Bring a service list or describe a change you’ve noticed behind the wheel.',
                    'See what we service', '/services', tone: 'dark', spacing: 'compact') + StarterPage::artwork('/assets/builder-demos/auto-hero.webp'),
                ['type' => 'facts', 'heading' => 'At the front desk', 'style' => ['layout' => 'property-stripe', 'spacing' => 'compact'],
                    'facts' => [
                        ['label' => 'Workshop', 'value' => 'Mon to Fri'],
                        ['label' => 'Key drop', 'value' => 'From 8 am'],
                        ['label' => 'Collection', 'value' => 'By 6 pm'],
                    ]],
                ['type' => 'process', 'heading' => 'From keys to collection', 'style' => ['layout' => 'timeline', 'tone' => 'tint'],
                    'steps' => [
                        ['heading' => 'Walk us through it', 'body' => 'We write down your concerns and agree on the inspection and its cost.'],
                        ['heading' => 'Review the findings', 'body' => 'The estimate separates parts from labor. Choose which items to approve before repairs begin.'],
                        ['heading' => 'Collect your car', 'body' => 'Go over the invoice with the service desk and take home a record for your next visit.'],
                    ]],
                ['type' => 'cta', 'heading' => 'Need a drop-off time?', 'body' => 'Let the desk know when you can bring the car in.',
                    'style' => ['layout' => 'repair-callout'], 'button' => ['label' => 'Request a visit', 'url' => '/appointment']],
            ]),
            StarterPage::make('Services', '/services', self::ACCENT, 'Review routine care, brake inspections and diagnostic visits for cars and small vans.', [
                StarterPage::hero('hero-checking-console', 'What brings you in?', 'Workshop services',
                    'For cars and small vans, we handle scheduled care and investigate changes in sound or performance. Ask us about your model before arranging a visit.',
                    'Ask the workshop', '/appointment', spacing: 'normal') + StarterPage::artwork('/assets/builder-demos/auto-detail.webp'),
                ['type' => 'cards', 'heading' => 'On the workbench', 'style' => ['layout' => 'featured-deck', 'tone' => 'tint'],
                    'items' => [
                        ['heading' => 'Routine care', 'body' => 'Bring the service record. We compare it with the maintenance schedule and price the items due.'],
                        ['heading' => 'Brake inspection', 'body' => 'We measure wear and explain what the measurements mean for the parts on your car.'],
                        ['heading' => 'Diagnostics', 'body' => 'Share when you first noticed the change. We agree on a time limit for investigation and check in before going further.'],
                    ]],
                ['type' => 'content', 'heading' => 'When you need another shop', 'style' => ['layout' => 'margin-notes'],
                    'body' => 'We leave bodywork, paint and windshield replacement to specialist shops. Tell us what you need before dropping off your keys.'],
            ]),
            StarterPage::make('Appointment', '/appointment', self::ACCENT, 'Request a workshop visit, share basic vehicle details and agree on a drop-off window with the service desk.', [
                StarterPage::hero('hero-compact-directory-header', 'Plan a drop-off', 'A request to the service desk',
                    'Send two days that could work for you. Wait for a confirmed time and drop-off instructions before bringing your car.',
                    'Write to the desk', '#contact', spacing: 'normal'),
                ['type' => 'features', 'heading' => 'Useful details for the desk', 'style' => ['layout' => 'workshop-board', 'tone' => 'dark'],
                    'items' => ['Year, make and model', 'Service due or change you noticed', 'When it first happened', 'Preferred weekday mornings']],
                StarterPage::inquiry('Request a workshop visit', 'A short description is enough. Leave out license plates, vehicle identification numbers and payment details. This inbox is for planned visits only.',
                    'Send visit request', 'Your request reached the service desk. The appointment still needs confirmation.'),
            ]),
        ];
    }
}
