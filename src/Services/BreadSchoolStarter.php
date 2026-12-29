<?php

declare(strict_types=1);

namespace App\Services;

final class BreadSchoolStarter
{
    public const ACCENT = '#943328';

    /** @return list<array<string,mixed>> */
    public static function pages(): array
    {
        return [
            StarterPage::make('Bread school', '/', self::ACCENT, 'Learn to read dough by touch, from a first fold to a finished country loaf.', [
                StarterPage::hero('hero-product-stage', 'Flour on your hands.', 'Bread & pastry school',
                    'Press a fingertip into a risen loaf. Does the dent stay, spring back or slowly soften? Learn what the dough is telling you.',
                    'Choose a class', '/classes', spacing: 'compact')
                    + StarterPage::artwork('/assets/builder-demos/bakery-detail.webp'),
                ['type' => 'cards', 'heading' => 'Two ways to start', 'style' => ['layout' => 'section-cards-market-kitchen-order-two-level-plates', 'tone' => 'tint'],
                    'items' => [
                        ['heading' => 'Seasonal pastry', 'body' => 'Roll a neat rectangle, fold in butter and match a filling to what’s ripe at the market.',
                            'button' => ['label' => 'Explore the classes', 'url' => '/classes']]
                            + StarterPage::artwork('/assets/builder-demos/bakery-hero.webp'),
                        ['heading' => 'The country loaf', 'body' => 'Mix, fold and shape a loaf by hand. Learn how to judge a rise without relying on a timer.',
                            'button' => ['label' => 'Ask about bread', 'url' => '/visit']],
                    ]],
                ['type' => 'cta', 'heading' => 'Ask the baker', 'style' => ['layout' => 'section-cta-consultation-statement', 'tone' => 'light'],
                    'body' => 'Tell us what you’ve tried and where you get stuck.',
                    'button' => ['label' => 'Ask the school', 'url' => '/visit']],
            ]),
            StarterPage::make('Classes', '/classes', self::ACCENT, 'Compare country bread and seasonal pastry classes, then ask about a suitable date.', [
                StarterPage::hero('hero-captioned-reference', 'At the pastry bench', 'Seasonal pastry',
                    'Roll the dough, cut a clean edge and tuck fruit into a soft layer of custard. Watch the corners lift in the oven.',
                    'Ask about pastry', '/visit', tone: 'tint', spacing: 'compact')
                    + StarterPage::artwork('/assets/builder-demos/bakery-hero.webp'),
                ['type' => 'content', 'heading' => 'The country loaf',
                    'style' => ['layout' => 'section-content-workshop-picture-interlude'],
                    'body' => "Start with flour and water. Try a fold, then feel the dough change as it gains strength.\n\nCompare loaves at different stages of proofing. Cut into a cooled loaf and look for the clues in its crumb."]
                    + StarterPage::artwork('/assets/builder-demos/bakery-detail.webp'),
                ['type' => 'process', 'heading' => 'From class to kitchen',
                    'style' => ['layout' => 'section-process-workshop-reading-steps', 'tone' => 'tint'],
                    'steps' => [
                        ['heading' => 'Watch once', 'body' => 'Look for the position of the hands and the way the dough moves.'],
                        ['heading' => 'Try a turn', 'body' => 'Repeat the movement at your bench and ask for a second look.'],
                        ['heading' => 'Make it yours', 'body' => 'Note what the dough felt like so you can recognise the same point at home.'],
                    ]],
                ['type' => 'cta', 'heading' => 'Find a date', 'style' => ['layout' => 'section-cta-consultation-statement'],
                    'body' => 'Ask about the next class, group sizes and current fees before making plans.',
                    'button' => ['label' => 'Request class details', 'url' => '/visit']],
            ]),
            StarterPage::make('Visit', '/visit', self::ACCENT, 'Plan a visit to the teaching kitchen and send a class inquiry.', [
                StarterPage::hero('hero-editorial-masthead', 'Pull up a stool', 'Your first visit',
                    'Choose a class or tell us what you’d like to bake. Ask about a date before you travel.',
                    'Send a class inquiry', '#contact', illustrated: true, spacing: 'compact'),
                ['type' => 'faq', 'heading' => 'At the kitchen door', 'style' => ['layout' => 'section-faq-question-chapters', 'tone' => 'tint'],
                    'entries' => [
                        ['question' => 'Which class suits a first bake?', 'answer' => 'Try the country loaf to get a feel for dough. Choose pastry if you enjoy careful measuring, rolling and folding.'],
                        ['question' => 'Can I bring a friend?', 'answer' => 'Include your group size when you ask about dates. Check that there’s space for everyone before booking.'],
                        ['question' => 'What should I wear?', 'answer' => 'Choose closed shoes and sleeves that roll up. Bring a notebook for sketches, timing and questions.'],
                    ]],
                ['type' => 'form', 'style' => ['layout' => 'section-form-contact-studio'],
                    'enabled' => true, 'collect_phone' => false, 'heading' => 'Ask about a class',
                    'intro' => 'Use this form for dates, fees or help choosing a class.',
                    'choice' => ['label' => 'Which class interests you?', 'options' => ['The country loaf', 'Seasonal pastry', 'Help me choose'], 'required' => false],
                    'message_label' => 'Dates and questions', 'message_hint' => 'Tell us a preferred day and how many people are coming.',
                    'submit_label' => 'Send class inquiry', 'success_message' => 'Thank you for your inquiry. Your place is not yet booked.'],
            ]),
        ];
    }
}
