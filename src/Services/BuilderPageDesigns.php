<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/**
 * One-page starting points. Only the chosen composition enters the ordinary
 * block editor. No template row, site setting or saved page is changed on GET.
 */
final class BuilderPageDesigns
{
    /** @return array<string,array{label:string,title:string,description:string,accent:string}> */
    public static function directory(): array
    {
        return [
            'supper' => [
                'label' => 'Restaurant',
                'title' => 'At the table',
                'description' => 'Seasonal plates, private gatherings and table requests.',
                'accent' => '#a53820',
            ],
            'stay' => [
                'label' => 'Hospitality',
                'title' => 'Woodland stays',
                'description' => 'A cabin retreat with trip planning and booking questions.',
                'accent' => '#206052',
            ],
            'studio' => [
                'label' => 'Interior design',
                'title' => 'Inside the studio',
                'description' => 'A design story, material selection and project brief.',
                'accent' => '#315842',
            ],
            'workshop' => [
                'label' => 'Auto service',
                'title' => 'Workshop',
                'description' => 'From the first sign of trouble to a visit request.',
                'accent' => '#934409',
            ],
            'advisory' => [
                'label' => 'Consulting',
                'title' => 'Team workshops',
                'description' => 'Facilitated sessions, preparation and a first conversation.',
                'accent' => '#2046a0',
            ],
        ];
    }

    /** @return array{id:int,template_name:string,title:string,slug:string,content:array<mixed>} */
    public static function page(string $key): array
    {
        $design = self::directory()[$key] ?? null;
        if ($design === null) {
            throw new RuntimeException('That page design is unavailable.');
        }
        $sections = match ($key) {
            'supper' => self::supper(),
            'stay' => self::stay(),
            'studio' => self::studio(),
            'workshop' => self::workshop(),
            'advisory' => self::advisory(),
            default => throw new RuntimeException('That page design is unavailable.'),
        };

        return [
            'id' => 0,
            'template_name' => $design['label'],
            'title' => $design['title'],
            'slug' => '/' . $key,
            'content' => [
                'version' => BuilderBlockStack::VERSION,
                'theme' => ['accent' => $design['accent']],
                'sections' => BuilderBlockStack::parse(json_encode($sections, JSON_THROW_ON_ERROR), [], ''),
            ],
        ];
    }

    /** @return list<array<mixed>> */
    private static function supper(): array
    {
        return [
            [
                'type' => 'hero',
                'style' => ['layout' => 'hero-table-medallion-masthead'],
                'heading' => 'Come hungry. Stay late.',
                'subheading' => 'Supper around a shared table',
                'body' => 'Bread to tear by hand, vegetables still warm from the oven and a last spoonful of something sweet.',
                'image_url' => '/assets/builder-demos/table-detail.webp',
                'image_alt' => 'Illustrated plate of roasted vegetables and fresh herbs on a terracotta table.',
                'button' => ['label' => 'Ask for a table', 'url' => '#contact'],
            ],
            [
                'type' => 'features',
                'style' => ['layout' => 'section-features-shared-kitchen-preparation-plates', 'tone' => 'tint'],
                'heading' => 'A little of everything',
                'items' => [
                    'To start. A pool of green olive oil, torn sourdough and a bowl of marinated olives.',
                    'To share. Charred carrots with whipped ricotta, braised beans and herbs from the market.',
                    'To finish. A slice of citrus tart with a cloud of cream. Two forks encouraged.',
                ],
            ],
            [
                'type' => 'content',
                'style' => ['layout' => 'section-content-photo-led-occasion-article'],
                'heading' => 'Bring the whole table',
                'body' => "A birthday, an overdue catch-up or the first night everyone is back in town. Tell us what you’re celebrating.\n\nShare a date and a rough head count. We can talk through a menu for the group and a comfortable place to sit.",
                'image_url' => '/assets/builder-demos/table-hero.webp',
                'image_alt' => 'Illustrated dining room with curved booths and round tables under pendant lights.',
            ],
            self::contact('section-form-field-chapters', 'Join us for dinner',
                'When would you like to come and how many seats do you need? We’ll reply to confirm availability.',
                'Request a table', 'Thanks for asking. Your table is confirmed once you hear back from us.'),
        ];
    }

    /** @return list<array<mixed>> */
    private static function stay(): array
    {
        return [
            [
                'type' => 'hero',
                'style' => ['layout' => 'hero-retreat-picture-poster'],
                'heading' => 'Wake up in the woods.',
                'subheading' => 'A cabin between the trees',
                'body' => 'Slow coffee on the terrace. A long walk through the pines. Back in time for the last of the light.',
                'image_url' => '/assets/builder-demos/stay-hero.webp',
                'image_alt' => 'Illustrated timber cabin with lit windows and a stone terrace in a misty forest.',
                'button' => ['label' => 'Ask about dates', 'url' => '#contact'],
            ],
            [
                'type' => 'content',
                'style' => ['layout' => 'section-content-trail-update-visitor-route-note'],
                'heading' => 'Settle in by the window',
                'body' => "The best seat in the cabin faces the garden. Leave your boots by the door and take the armchair for the afternoon.\n\nA blanket at the foot of the bed, warm timber underfoot and a view of the treetops make a quiet evening feel like a plan.",
                'image_url' => '/assets/builder-demos/stay-detail.webp',
                'image_alt' => 'Illustrated cabin bedroom with a green blanket and a reading chair by the window.',
            ],
            [
                'type' => 'process',
                'style' => ['layout' => 'section-process-itinerary-axis', 'tone' => 'tint'],
                'heading' => 'Plan a weekend away',
                'steps' => [
                    ['heading' => 'Pick a window', 'body' => 'Send your arrival and departure dates, with an alternative weekend if you have one.'],
                    ['heading' => 'Check the details', 'body' => 'Ask about the approach to the cabin, sleeping arrangements and the cost for your party.'],
                    ['heading' => 'Confirm the stay', 'body' => 'Review the dates, total and cancellation terms before booking.'],
                    ['heading' => 'Find your way', 'body' => 'Save the directions and arrival instructions before setting out for the woods.'],
                ],
            ],
            [
                'type' => 'faq',
                'style' => ['layout' => 'section-faq-venue-quiet-visit-sidebar'],
                'heading' => 'Before you pack',
                'entries' => [
                    ['question' => 'Can I arrive after dark?', 'answer' => 'Mention your expected arrival time so we can check the options for your date.'],
                    ['question' => 'What is the path like?', 'answer' => 'Ask us for details on the surface, distance from parking and steps to the terrace.'],
                    ['question' => 'Is a booking made when I send my dates?', 'answer' => 'No. We’ll confirm what’s available and explain how to reserve your stay.'],
                ],
            ],
            self::contact('section-form-optional-reply-desk', 'When would you like to stay?',
                'Include your dates, the number of guests and any questions about the cabin.',
                'Send my dates', 'We received your dates. Look out for a reply about availability.'),
        ];
    }

    /** @return list<array<mixed>> */
    private static function studio(): array
    {
        return [
            [
                'type' => 'hero',
                'style' => ['layout' => 'hero-invitation-running-start'],
                'heading' => 'Rooms with a point of view.',
                'subheading' => 'Interior design studio',
                'body' => 'Start with the pieces you love. We work out the light, texture and proportions that make them feel at home.',
                'image_url' => '/assets/builder-demos/studio-hero.webp',
                'image_alt' => 'Illustrated green studio with a curved desk, plants and an arched window.',
                'button' => ['label' => 'Tell us about a room', 'url' => '#contact'],
            ],
            [
                'type' => 'features',
                'style' => ['layout' => 'section-features-decor-sample-at-home-checklist'],
                'heading' => 'Look at the room again',
                'items' => [
                    'Morning light. Notice where the sun falls as you start your day.',
                    'Movement. Walk the route from the doorway to your favourite seat.',
                    'Texture. Put one cool surface next to a warm one and see what changes.',
                    'Evening colour. Look at paint and fabric under the lamps you actually use.',
                ],
            ],
            [
                'type' => 'content',
                'style' => ['layout' => 'section-content-studio-three-zone-article', 'tone' => 'tint'],
                'heading' => 'From our sample table',
                'body' => "Deep green linen, pale oak and a small detail in brass. This palette started with a reading chair and a wish for a warmer corner.\n\nWe put materials side by side before we draw a room around them. A quiet change in texture can do more than a new piece of furniture.",
                'image_url' => '/assets/builder-demos/studio-detail.webp',
                'image_alt' => 'Illustrated sample table with fabric swatches, a notebook and a brass lamp.',
            ],
            self::contact('section-form-delivery-brief-desk', 'A room you have in mind',
                'Which space are you working on? Tell us one thing you would change and one thing you want to keep.',
                'Share my project', 'Thank you for telling us about your space. We have your project notes.'),
        ];
    }

    /** @return list<array<mixed>> */
    private static function workshop(): array
    {
        return [
            [
                'type' => 'hero',
                'style' => ['layout' => 'hero-captioned-afterbrief', 'tone' => 'dark'],
                'heading' => 'Let’s talk about your car.',
                'subheading' => 'Service and repairs',
                'body' => 'A new noise on a familiar road? Describe it in your own words. We’ll help you plan a workshop visit.',
                'image_url' => '/assets/builder-demos/auto-hero.webp',
                'image_alt' => 'Illustrated blue car in a workshop with a lift, a tool wall and a yellow cabinet.',
                'button' => ['label' => 'Request a visit', 'url' => '#contact'],
            ],
            [
                'type' => 'process',
                'style' => ['layout' => 'section-process-repair-return-loop'],
                'heading' => 'From drop-off to pickup',
                'steps' => [
                    ['heading' => 'Describe it', 'body' => 'Tell us when the issue first appeared and what has changed since.'],
                    ['heading' => 'Arrange a visit', 'body' => 'Agree on a time and the scope of the initial inspection.'],
                    ['heading' => 'Review the findings', 'body' => 'Discuss what the technician found and which options fit your car.'],
                    ['heading' => 'Approve the work', 'body' => 'Review parts, labour and timing before deciding what to go ahead with.'],
                    ['heading' => 'Collect your car', 'body' => 'Go over the completed work and ask about anything to watch for next.'],
                ],
            ],
            [
                'type' => 'content',
                'style' => ['layout' => 'section-content-repair-studio-before-after-reading-strip', 'tone' => 'tint'],
                'heading' => 'What goes into an estimate?',
                'body' => "A parts list tells only half the story. Ask us to walk through the labour, any further checks and how long the work is likely to take.\n\nIf you have a service record, bring it to your visit so we can see what has already been done.",
                'image_url' => '/assets/builder-demos/auto-detail.webp',
                'image_alt' => 'Illustrated brake disc and ratchet under a work light on the workshop bench.',
            ],
            self::contact('section-form-service-case-folio', 'What are you driving?',
                'Send the make, model, year and a short description of the issue. Please leave registration and identity numbers out.',
                'Ask the workshop', 'We received your request. Please wait for an appointment confirmation before visiting.'),
        ];
    }

    /** @return list<array<mixed>> */
    private static function advisory(): array
    {
        return [
            [
                'type' => 'hero',
                'style' => ['layout' => 'hero-brief-islands'],
                'heading' => 'Bring one hard decision.',
                'subheading' => 'Facilitated team workshops',
                'body' => 'Get the right people in a room, make the trade-offs visible and leave with a next step someone owns.',
                'image_url' => '/assets/builder-demos/advisory-hero.webp',
                'image_alt' => 'Illustrated meeting room with an oval table and cards pinned to a blue wall.',
                'button' => ['label' => 'Discuss a workshop', 'url' => '#contact'],
            ],
            [
                'type' => 'content',
                'style' => ['layout' => 'section-content-direction-brief-corner-plate'],
                'heading' => 'One question on the wall',
                'body' => "A team can spend weeks discussing growth without agreeing what to change. Try asking which customer problem deserves the next month of work.\n\nThat smaller question gives everyone a way in. We map the options, test the assumptions and name the missing evidence.",
                'image_url' => '/assets/builder-demos/advisory-detail.webp',
                'image_alt' => 'Illustrated notebook and pen beside a chart and a target.',
            ],
            [
                'type' => 'features',
                'style' => ['layout' => 'section-features-first-meeting-margin-notes', 'tone' => 'tint'],
                'heading' => 'A useful first conversation',
                'items' => [
                    'The decision. What can the team do once this question is settled?',
                    'The people. Who has the context, and who makes the final call?',
                    'The limits. Which dates, commitments and resources are fixed?',
                    'The result. What should everyone leave the session ready to do?',
                ],
            ],
            [
                'type' => 'faq',
                'style' => ['layout' => 'section-faq-question-chapters'],
                'heading' => 'Planning the session',
                'entries' => [
                    ['question' => 'What if we have several priorities?', 'answer' => 'Start with the one holding up other decisions. We can agree a narrower question together.'],
                    ['question' => 'Who should join?', 'answer' => 'Include people close to the work and someone who can commit to a decision.'],
                    ['question' => 'What do we need to prepare?', 'answer' => 'Bring a short description of the problem and one example of where it shows up. Leave sensitive records out.'],
                ],
            ],
            self::contact('section-form-parallel-reply-lanes', 'What needs a decision?',
                'Outline the question, the size of your team and the timing you have in mind. Keep private client details out of this message.',
                'Start a conversation', 'Thank you. We received your workshop enquiry.'),
        ];
    }

    /** @return array<mixed> */
    private static function contact(string $layout, string $heading, string $intro, string $submit, string $confirmation): array
    {
        return [
            'type' => 'form',
            'style' => ['layout' => $layout],
            'enabled' => true,
            'collect_phone' => false,
            'heading' => $heading,
            'intro' => $intro,
            'submit_label' => $submit,
            'success_message' => $confirmation,
        ];
    }
}
