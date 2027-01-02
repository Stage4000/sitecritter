<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/**
 * One-page starting points. Only the chosen composition enters the ordinary
 * block editor. No template row, site setting or saved page is changed on GET.
 *
 * @phpstan-type StarterSection array{type:string,heading:string,style:array{layout:string,...},text_styles?:array<string,string>,...}
 */
final class BuilderPageDesigns
{
    /** Shared section filters in the public and signed-in design galleries. */
    public const SECTION_LABELS = [
        'pricing' => 'Pricing', 'faq' => 'FAQ', 'process' => 'How it works',
        'facts' => 'Key facts', 'features' => 'Features', 'cards' => 'Service cards',
    ];

    /** Plain-language alternatives for finding designs. They never control access or page content. */
    public const SEARCH_TERMS = [
        'flowers' => 'floral bouquets flower arrangements',
        'vinyl' => 'music vinyl records listening party',
        'surf' => 'surfing instructor beach classes',
        'supper' => 'dining food menu table reservation',
        'stay' => 'lodge vacation rental holidays weekend getaway',
        'studio' => 'interiors decorator renovation portfolio',
        'workshop' => 'car repair garage mechanic vehicle maintenance',
        'advisory' => 'business consultant coaching facilitator',
        'gather' => 'dining venue supper club catering',
        'rooms' => 'hotel motel inn guesthouse bed breakfast lodging accommodation',
        'materials' => 'art workshop color class course',
        'office-hours' => 'editor author writer book chapter draft',
        'residency' => 'artist residency open call printmaking woodland studio',
        'bakery' => 'baker pastries sourdough bread orders',
        'pilates' => 'exercise instructor movement classes',
        'gardens' => 'gardener landscaper planting landscape design',
        'portraits' => 'photographer photos animal portraits',
        'stoneware' => 'clay pottery maker handmade tableware',
        'courtyard' => 'house listing realtor agent home viewing',
    ];

    /**
     * Only galleries with section filters need to build the compositions.
     *
     * @return array<string,array{label:string,title:string,description:string,accent:string,art:string,sections?:list<string>}>
     */
    public static function directory(bool $includeSections = false): array
    {
        $designs = [
            'flowers' => [
                'art' => 'photo',
                'label' => 'Wedding florist',
                'title' => 'Flowers in season',
                'description' => 'Show your work, walk couples through a proposal and check a wedding date.',
                'accent' => '#923635',
            ],
            'vinyl' => [
                'art' => 'photo',
                'label' => 'Record shop',
                'title' => 'The listening room',
                'description' => 'Introduce an album night, explain how it works and collect seat requests.',
                'accent' => '#a73511',
            ],
            'surf' => [
                'art' => 'photo',
                'label' => 'Outdoor lessons',
                'title' => 'Surf school',
                'description' => 'Compare lesson prices, explain where to meet and invite a booking enquiry.',
                'accent' => '#006679',
            ],
            'supper' => [
                'art' => 'illustration',
                'label' => 'Restaurant',
                'title' => 'At the table',
                'description' => 'Share a seasonal menu, answer dining questions and take table or group requests.',
                'accent' => '#a53820',
            ],
            'stay' => [
                'art' => 'illustration',
                'label' => 'Hospitality',
                'title' => 'Woodland stays',
                'description' => 'A cabin retreat with trip planning and booking questions.',
                'accent' => '#206052',
            ],
            'studio' => [
                'art' => 'illustration',
                'label' => 'Interior design',
                'title' => 'Inside the studio',
                'description' => 'A design story, material selection and project brief.',
                'accent' => '#315842',
            ],
            'workshop' => [
                'art' => 'illustration',
                'label' => 'Auto service',
                'title' => 'Workshop',
                'description' => 'Explain service options, walk through a repair and collect vehicle details for a visit request.',
                'accent' => '#934409',
            ],
            'advisory' => [
                'art' => 'illustration',
                'label' => 'Consulting',
                'title' => 'Team workshops',
                'description' => 'Facilitated sessions, preparation and a first conversation.',
                'accent' => '#2046a0',
            ],
            'gather' => [
                'art' => 'illustration',
                'label' => 'Private events',
                'title' => 'The garden room',
                'description' => 'An invitation to a private dinner with a sample menu and party request.',
                'accent' => '#9d3a50',
            ],
            'rooms' => [
                'art' => 'illustration',
                'label' => 'Accommodation',
                'title' => 'Rooms and rates',
                'description' => 'Compare nightly rates, see the rooms and ask about arrival times.',
                'accent' => '#625032',
            ],
            'materials' => [
                'art' => 'illustration',
                'label' => 'Creative classes',
                'title' => 'The colour lab',
                'description' => 'A hands-on design class with a schedule, materials and a place request.',
                'accent' => '#753891',
            ],
            'office-hours' => [
                'art' => 'photo',
                'label' => 'Writing and editing',
                'title' => 'Editorial office hours',
                'description' => 'A manuscript clinic with three ways to get feedback and a project enquiry.',
                'accent' => '#3642a5',
            ],
            'residency' => [
                'art' => 'photo',
                'label' => 'Arts and culture',
                'title' => 'An artist in residence',
                'description' => 'A call for artists with studio access, selection steps and application questions.',
                'accent' => '#186456',
            ],
            'bakery' => [
                'art' => 'photo',
                'label' => 'Neighbourhood bakery',
                'title' => 'The morning bake',
                'description' => 'Share bread and pastry prices, list weekend pickup times and take requests.',
                'accent' => '#a12b24',
            ],
            'pilates' => [
                'art' => 'photo',
                'label' => 'Fitness studio',
                'title' => 'Mat Pilates',
                'description' => 'Help visitors choose a class, find the studio and ask about a place on the mat.',
                'accent' => '#1c46ad',
            ],
            'gardens' => [
                'art' => 'photo',
                'label' => 'Landscaping',
                'title' => 'Gardens to live in',
                'description' => 'Walk through a residential garden design, compare services and invite a project brief.',
                'accent' => '#355737',
            ],
            'portraits' => [
                'art' => 'photo',
                'label' => 'Pet photography',
                'title' => 'Dog portrait studio',
                'description' => 'Show print options, help owners choose a session and ask what makes their dog perk up.',
                'accent' => '#1a43be',
            ],
            'stoneware' => [
                'art' => 'photo',
                'label' => 'Ceramics shop',
                'title' => 'The cobalt collection',
                'description' => 'Tell the story of a pottery collection, list prices and take requests for the next kiln load.',
                'accent' => '#233899',
            ],
            'courtyard' => [
                'art' => 'photo',
                'label' => 'Real estate',
                'title' => 'Courtyard house',
                'description' => 'Present a property for sale, share open house details and arrange a private viewing.',
                'accent' => '#a23d20',
            ],
        ];

        if ($includeSections) {
            foreach (array_keys($designs) as $key) {
                $designs[$key]['sections'] = array_column(self::sections($key), 'type');
            }
        }

        return $designs;
    }

    /**
     * A section key is the originating design and its role, never an array
     * position. Reordering a starter must not change an earlier selection.
     *
     * @return array<string, StarterSection>
     */
    public static function choices(): array
    {
        $choices = [];
        foreach (array_keys(self::directory()) as $key) {
            foreach (self::sections($key) as $section) {
                $id = $key . '.' . $section['type'];
                $choices[$id] = $section;
            }
        }

        return $choices;
    }

    /**
     * Public previews, website previews and the unsaved page share the same
     * closed catalog. Each hero links to #contact, so both ends travel together.
     *
     * @return list<StarterSection>|null
     */
    public static function selectedSections(mixed $selection): ?array
    {
        if (!is_string($selection) || strlen($selection) > 1024) {
            return null;
        }
        $ids = explode(',', $selection);
        $count = count($ids);
        if ($count < 2 || $count > BuilderBlockStack::MAX_BLOCKS || count(array_unique($ids)) !== $count) {
            return null;
        }

        $choices = self::choices();
        $sections = [];
        foreach ($ids as $position => $id) {
            $section = $choices[$id] ?? null;
            if ($section === null || ($section['type'] === 'hero') !== ($position === 0)
                || ($section['type'] === 'form') !== ($position === $count - 1)) {
                return null;
            }
            $sections[] = $section;
        }

        return $sections;
    }

    /** @return array{id:int,template_name:string,title:string,slug:string,content:array<mixed>} */
    public static function page(string $key, ?string $selection = null, ?string $style = null): array
    {
        $design = self::directory()[$key] ?? null;
        if ($design === null) {
            throw new RuntimeException('That page design is unavailable.');
        }
        $sections = $selection === null ? self::sections($key) : self::selectedSections($selection);
        if ($sections === null) {
            throw new RuntimeException('Those design sections are unavailable.');
        }
        $accent = $design['accent'];
        if ($style !== null) {
            ['accent' => $accent, 'sections' => $sections] = BuilderDesignStyle::apply($style, $accent, $sections);
        }

        return [
            'id' => 0,
            'template_name' => $design['label'],
            'title' => $design['title'],
            'slug' => '/' . $key,
            'content' => [
                'version' => BuilderBlockStack::VERSION,
                'theme' => ['accent' => $accent],
                'sections' => BuilderBlockStack::parse(json_encode($sections, JSON_THROW_ON_ERROR), [], ''),
            ],
        ];
    }

    // Author these short navigation labels alongside the starters. The URL uses
    // the stable catalog key and role, never the editable heading or position.
    private const MENU_LABELS = [
        'flowers' => ['content' => 'Bouquets', 'process' => 'How it works', 'faq' => 'FAQ'],
        'vinyl' => ['facts' => 'Visit', 'content' => 'On the turntable', 'features' => 'House rules'],
        'surf' => ['pricing' => 'Lessons', 'content' => 'Meet us', 'faq' => 'FAQ'],
        'supper' => ['features' => 'Menu', 'content' => 'Group dining', 'faq' => 'Your visit'],
        'stay' => ['content' => 'The cabin', 'process' => 'Plan a stay', 'faq' => 'FAQ'],
        'studio' => ['features' => 'Services', 'content' => 'Materials'],
        'workshop' => ['cards' => 'Services', 'process' => 'Repairs', 'content' => 'Estimates'],
        'advisory' => ['content' => 'Our approach', 'features' => 'Consultations', 'faq' => 'FAQ'],
        'gather' => ['facts' => 'Events', 'content' => 'Menu', 'faq' => 'FAQ'],
        'rooms' => ['pricing' => 'Rooms', 'content' => 'Directions', 'faq' => 'FAQ'],
        'materials' => ['facts' => 'Workshop', 'process' => 'Schedule', 'content' => 'What to bring'],
        'office-hours' => ['cards' => 'Topics', 'content' => 'The session', 'features' => 'How to prepare'],
        'residency' => ['content' => 'The space', 'process' => 'Apply', 'faq' => 'FAQ'],
        'bakery' => ['pricing' => 'Menu', 'content' => 'Our loaf', 'faq' => 'Pickup'],
        'pilates' => ['cards' => 'Classes', 'content' => 'The studio', 'facts' => 'First visit'],
        'gardens' => ['content' => 'A garden tour', 'features' => 'Services', 'process' => 'Our process'],
        'portraits' => ['cards' => 'Sessions', 'content' => 'Prints', 'faq' => 'Before you come'],
        'stoneware' => ['content' => 'The workshop', 'pricing' => 'Pieces', 'process' => 'Ordering'],
        'courtyard' => ['facts' => 'At a glance', 'content' => 'Inside', 'features' => 'Open house'],
    ];

    public static function menuLabel(string $anchor): ?string
    {
        foreach (self::MENU_LABELS as $key => $labels) {
            $prefix = 'section-' . $key . '-';
            if (str_starts_with($anchor, $prefix)) {
                return $labels[substr($anchor, strlen($prefix))] ?? null;
            }
        }
        return null;
    }

    /** @return list<StarterSection> */
    private static function sections(string $key): array
    {
        $sections = match ($key) {
            'supper' => self::supper(),
            'stay' => self::stay(),
            'studio' => self::studio(),
            'workshop' => self::workshop(),
            'advisory' => self::advisory(),
            'flowers' => self::flowers(),
            'vinyl' => self::vinyl(),
            'surf' => self::surf(),
            'gather' => self::gather(),
            'rooms' => self::rooms(),
            'materials' => self::materials(),
            'office-hours' => self::officeHours(),
            'residency' => self::residency(),
            'bakery' => self::bakery(),
            'pilates' => self::pilates(),
            'gardens' => self::gardens(),
            'portraits' => self::portraits(),
            'stoneware' => self::stoneware(),
            'courtyard' => self::courtyard(),
            default => throw new RuntimeException('That page design is unavailable.'),
        };
        foreach ($sections as $index => $section) {
            if (isset(self::MENU_LABELS[$key][$section['type']])) {
                $sections[$index]['anchor'] = 'section-' . $key . '-' . $section['type'];
            }
        }
        return $sections;
    }

    /** @return list<StarterSection> */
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
                'style' => ['layout' => 'section-features-shared-kitchen-preparation-plates'],
                'heading' => 'A sample supper',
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
            [
                'type' => 'faq',
                'style' => ['layout' => 'section-faq-community-meal-visit-options'],
                'heading' => 'Before you pull up a chair',
                'entries' => [
                    ['question' => 'Can we plan a menu for the whole table?',
                        'answer' => 'Choose a group dinner below and tell us how many people are coming. We can talk through shared plates, timing and the price per person.'],
                    ['question' => 'Is the menu always the same?',
                        'answer' => 'The dishes above give a taste of our kitchen. Ask what’s in season for your date before settling on a menu.'],
                    ['question' => 'Can I check the seating first?',
                        'answer' => 'Ask about the entrance, space around the table or a quieter spot. Wait for us to confirm the seating arrangements before making plans.'],
                ],
            ],
            self::contact('section-form-field-chapters', 'Join us for dinner',
                'Request a table or start a conversation about a group dinner. Please wait for a reply before making plans.',
                'Send table request', 'We received your request. Your table still needs to be confirmed.',
                'Date, time and guests', 'Include your preferred evening, party size and any seating questions.') + [
                    'choice' => [
                        'label' => 'What are you planning?',
                        'options' => ['A table for dinner', 'A group dinner', 'A question before I book'],
                        'required' => false,
                    ],
                ],
        ];
    }

    /** @return list<StarterSection> */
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

    /** @return list<StarterSection> */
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

    /** @return list<StarterSection> */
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
                'type' => 'cards',
                'style' => ['layout' => 'section-cards-repair-coop-help-roster', 'tone' => 'tint'],
                'heading' => 'What brings you in?',
                'items' => [
                    ['heading' => 'Routine service',
                        'body' => 'Planning the next service? Tell us the mileage and what you had done on the last visit.',
                        'button' => ['label' => 'Plan a service', 'url' => '#contact']],
                    ['heading' => 'Something has changed',
                        'body' => 'A sound, a smell or a warning light can be hard to put into words. Start with what you noticed and when.',
                        'button' => ['label' => 'Describe a change', 'url' => '#contact']],
                    ['heading' => 'A repair estimate',
                        'body' => 'Have a list of work in mind? Ask which items need an inspection before we can put a price on them.',
                        'button' => ['label' => 'Ask for an estimate', 'url' => '#contact']],
                ],
            ],
            [
                'type' => 'process',
                'style' => ['layout' => 'section-process-repair-return-loop', 'tone' => 'dark'],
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
                'style' => ['layout' => 'section-content-repair-studio-before-after-reading-strip'],
                'heading' => 'What goes into an estimate?',
                'body' => "A parts list tells only half the story. Ask us to walk through the labour, any further checks and how long the work is likely to take.\n\nIf you have a service record, bring it to your visit so we can see what has already been done.",
                'image_url' => '/assets/builder-demos/auto-detail.webp',
                'image_alt' => 'Illustrated brake disc and ratchet under a work light on the workshop bench.',
            ],
            self::contact('section-form-service-case-folio', 'What are you driving?',
                'Tell the service desk what you need. This form is for visit requests. Please leave registration and identity numbers out.',
                'Request a visit', 'We received your request. Please wait for an appointment confirmation before visiting.',
                'Vehicle and visit details', 'Include the make, model, year, a short description and a day that works for you.') + [
                    'choice' => [
                        'label' => 'How can the workshop help?',
                        'options' => ['Routine service', 'Check a new issue', 'Discuss an estimate'],
                        'required' => false,
                    ],
                ],
        ];
    }

    /** @return list<StarterSection> */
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
            self::contact('section-form-contact-studio', 'What needs a decision?',
                'Outline the question, the size of your team and the timing you have in mind. Keep private client details out of this message.',
                'Start a conversation', 'Thank you. We received your workshop enquiry.'),
        ];
    }

    /** @return list<StarterSection> */
    private static function flowers(): array
    {
        return [
            [
                'type' => 'hero',
                'style' => ['layout' => 'hero-studio-closing-signature'],
                'heading' => 'Let it grow wild.',
                'subheading' => 'Garden flowers for city weddings',
                'body' => 'From the first stem in your bouquet to the last candle on the table, we work with what’s blooming the week you get married.',
                'image_url' => '/assets/builder-demos/flowers-hero.webp',
                'image_alt' => 'Coral poppies, burgundy ranunculus and pale roses arranged in a low stoneware bowl.',
                'button' => ['label' => 'Tell us your date', 'url' => '#contact'],
            ],
            [
                'type' => 'content',
                'style' => ['layout' => 'section-content-floral-studio-event-order-intro'],
                'heading' => 'A ribbon from the dress',
                'body' => "It started with a scrap of burgundy silk. We carried that colour through the ranunculus, then let the poppies take over.\n\nBring us a fabric swatch, a picture of the room or the name of a flower you remember from home.",
                'image_url' => '/assets/builder-demos/flowers-detail.webp',
                'image_alt' => 'A hand-tied posy with flowing wine-red silk ribbons on pink linen.',
            ],
            [
                'type' => 'process',
                'style' => ['layout' => 'section-process-florist-event-order-date-to-handoff'],
                'heading' => 'From the garden to your table',
                'steps' => [
                    ['heading' => 'Send the details', 'body' => 'Share the date, venue and rough guest count. We’ll check the studio calendar.'],
                    ['heading' => 'Walk us through the room', 'body' => 'We’ll look at table shapes, sight lines and where the light falls during dinner.'],
                    ['heading' => 'Choose your pieces', 'body' => 'Review a palette and an itemised proposal with delivery, setup and collection listed separately.'],
                    ['heading' => 'Enjoy the day', 'body' => 'We’ll meet your venue team, dress the tables and deliver your bouquet before the ceremony.'],
                ],
            ],
            [
                'type' => 'faq',
                'style' => ['layout' => 'section-faq-floral-studio-season-and-swap-questions', 'tone' => 'dark'],
                'heading' => 'Before you pick a palette',
                'entries' => [
                    ['question' => 'Can I order just a bouquet?', 'answer' => 'Yes. Ask about a studio pickup, with a matching buttonhole if you’d like one.'],
                    ['question' => 'What if a favourite bloom is out of season?', 'answer' => 'Tell us what you love about it. We can suggest an alternative with a similar shape, scent or shade.'],
                    ['question' => 'Can guests take the flowers home?', 'answer' => 'Let us know ahead of time. We can include paper wraps and mark which vessels stay with the venue.'],
                ],
            ],
            self::contact('section-form-floral-event-date-enquiry-slip', 'When is the wedding?',
                'Include the date, the venue or neighbourhood, and the pieces you have in mind. We’ll reply with availability.',
                'Ask about our date', 'Thank you. We’ll check the calendar and email you before reserving a date.'),
        ];
    }

    /** @return list<StarterSection> */
    private static function vinyl(): array
    {
        return [
            [
                'type' => 'hero',
                'style' => ['layout' => 'hero-cover-note', 'tone' => 'dark'],
                'heading' => 'Side A, then side B.',
                'subheading' => 'Album nights · Every Thursday',
                'body' => 'Two speakers, twelve chairs and one record, played from start to finish. Take a seat at the back of the shop.',
                'image_url' => '/assets/builder-demos/vinyl-hero.webp',
                'image_alt' => 'An orange chair between oak speakers in a listening room lined with vinyl records.',
                'button' => ['label' => 'Request a seat', 'url' => '#contact'],
            ],
            [
                'type' => 'facts',
                'style' => ['layout' => 'section-facts-recording-studio-session-start-keys'],
                'heading' => 'Plan your evening',
                'facts' => [
                    ['value' => '6:30 pm', 'label' => 'Doors open at the record shop'],
                    ['value' => '7 pm', 'label' => 'Needle drops in the back room'],
                    ['value' => '12 seats', 'label' => 'Choose a sofa or an individual chair'],
                    ['value' => '$8', 'label' => 'Pay at the counter on arrival'],
                ],
            ],
            [
                'type' => 'content',
                'style' => ['layout' => 'section-content-music-ensemble-start-note-and-stage', 'tone' => 'dark'],
                'heading' => 'This month, the bass leads.',
                'body' => "Our resident selector pulls four records from the dub shelves. Each week we play one pressing, from the crackle before the first drum hit to the runout groove.\n\nStay for tea after the last track. We’ll put a second copy at the counter so you can read the sleeve notes.",
                'image_url' => '/assets/builder-demos/vinyl-detail.webp',
                'image_alt' => 'A silver tonearm playing a record with an orange label on a walnut turntable.',
            ],
            [
                'type' => 'features',
                'style' => ['layout' => 'section-features-recording-studio-shared-listen-notes'],
                'heading' => 'A few house rules',
                'items' => [
                    'Arrive a little early. Browse the bins and ask the person at the counter for the door to the listening room.',
                    'Leave phones on silent. Save the conversation for the record flip so everyone catches the quieter tracks.',
                    'Need a different seat? Tell us when you write and we’ll describe the room and the route in.',
                ],
            ],
            self::contact('section-form-recording-studio-session-request-brief', 'Save a seat for Thursday',
                'Which Thursday would you like to join us? Tell us how many seats you need. We’ll confirm by email.',
                'Request seats', 'Your note reached the shop. Please wait for a reply before making the trip.'),
        ];
    }

    /** @return list<StarterSection> */
    private static function surf(): array
    {
        return [
            [
                'type' => 'hero',
                'style' => ['layout' => 'hero-practical-scene-note'],
                'heading' => 'Your first wave.',
                'subheading' => 'Surf lessons at East Beach',
                'body' => 'Learn to read the water, pick a wave and ride it to shore with a local coach. Four surfers per group, boards included.',
                'image_url' => '/assets/builder-demos/surf-hero.webp',
                'image_alt' => 'A surfer carrying a yellow board into a breaking turquoise wave.',
                'button' => ['label' => 'Find a lesson', 'url' => '#contact'],
            ],
            [
                'type' => 'pricing',
                'style' => ['layout' => 'section-pricing-repair-estimate-scope-tabs', 'tone' => 'tint'],
                'heading' => 'Who’s coming with you?',
                'body' => 'Each lesson includes a board, a wetsuit fitting and time with a coach on the sand and in the water.',
                'plans' => [
                    [
                        'heading' => 'Group lesson', 'price' => '$60', 'unit' => 'per surfer',
                        'body' => 'Meet other beginners on a weekend morning.',
                        'features' => ['90 minutes', 'Up to four surfers'],
                        'button' => ['label' => 'Ask about a group', 'url' => '#contact'],
                    ],
                    [
                        'heading' => 'Bring a friend', 'price' => '$160', 'unit' => 'for two',
                        'body' => 'Work on the same waves with a coach to yourselves.',
                        'features' => ['90 minutes', 'Choose a weekday or weekend'],
                        'badge' => 'Just the two of you', 'featured' => true,
                        'button' => ['label' => 'Ask about a pair', 'url' => '#contact'],
                    ],
                    [
                        'heading' => 'Private lesson', 'price' => '$110', 'unit' => 'per session',
                        'body' => 'Choose a skill and spend the hour getting it right.',
                        'features' => ['60 minutes', 'One surfer, one coach'],
                        'button' => ['label' => 'Ask about a solo session', 'url' => '#contact'],
                    ],
                ],
            ],
            [
                'type' => 'content',
                'style' => ['layout' => 'section-content-waterfront-marina-visitor-arrival-note'],
                'heading' => 'Meet at the yellow boards',
                'body' => "Follow the boardwalk past the café to the timber hut. Come fifteen minutes early to try on a wetsuit and find a board that fits.\n\nBring swimwear, a towel and a dry layer for the walk back.",
                'image_url' => '/assets/builder-demos/surf-detail.webp',
                'image_alt' => 'Yellow, mint and cream boards in a wooden rack beside the beach.',
            ],
            [
                'type' => 'faq',
                'style' => ['layout' => 'section-faq-recreation-rain-day-callout-decision-dock', 'tone' => 'dark'],
                'heading' => 'Planning around the tide',
                'entries' => [
                    ['question' => 'When do lessons start?', 'answer' => 'Start times move with the tide. Give us the days you’re here and we’ll send the available times.'],
                    ['question' => 'What if the waves are too big?', 'answer' => 'Check with us before travelling to the beach. We’ll talk through the conditions and possible dates with you.'],
                    ['question' => 'Can I use my own board?', 'answer' => 'Tell us the size and shape when you write. The coach will help you decide which board to bring.'],
                ],
            ],
            self::contact('section-form-outdoor-group-visit-request', 'Pick your beach day',
                'Tell us when you’ll be at East Beach. Ask about availability here. You can decide whether to book after you hear back.',
                'Request lesson times', 'Thanks for getting in touch. We’ve received your lesson request.',
                'When would you like to surf?', 'Include your dates, group size and any experience in the water.') + [
                    'choice' => [
                        'label' => 'Which lesson interests you?',
                        'options' => ['Group lesson', 'Bring a friend', 'Private lesson', 'Help me choose'],
                        'required' => false,
                    ],
                ],
        ];
    }

    /** @return list<StarterSection> */
    private static function gather(): array
    {
        return [
            [
                'type' => 'hero',
                'style' => ['layout' => 'hero-setting-title-plaque'],
                'heading' => 'The room is yours.',
                'subheading' => 'Private dinners in the garden room',
                'body' => 'Bring the people you never see enough of. Pass warm plates down the table as the last light comes through the windows.',
                'image_url' => '/assets/builder-demos/table-hero.webp',
                'image_alt' => BuilderLibraryMedia::alternative('/assets/builder-demos/table-hero.webp'),
                'button' => ['label' => 'Ask about a date', 'url' => '#contact'],
            ],
            [
                'type' => 'facts',
                'style' => ['layout' => 'section-facts-floral-event-order-count-and-room-map', 'tone' => 'tint'],
                'heading' => 'Plan an evening',
                'facts' => [
                    ['value' => '10–18', 'label' => 'Guests around one table'],
                    ['value' => '6 or 7 pm', 'label' => 'Choice of arrival times'],
                    ['value' => 'Three hours', 'label' => 'With the room to yourselves'],
                ],
            ],
            [
                'type' => 'content',
                'style' => ['layout' => 'section-content-menu-field-notes'],
                'heading' => 'A late summer menu',
                'body' => "Grilled peaches, torn basil and fresh curd to start.\n\nRoast carrots with tahini, blistered tomatoes and warm flatbread to share.\n\nPlum tart with brown sugar cream to finish. Dishes change with the market.",
                'image_url' => '/assets/builder-demos/table-detail.webp',
                'image_alt' => BuilderLibraryMedia::alternative('/assets/builder-demos/table-detail.webp'),
            ],
            [
                'type' => 'faq',
                'style' => ['layout' => 'section-faq-group-table-booking-register', 'tone' => 'tint'],
                'heading' => 'Before you send the invitations',
                'entries' => [
                    ['question' => 'When is the room reserved?', 'answer' => 'We’ll send the menu, price and deposit details for your date. Wait for our written confirmation before inviting your guests.'],
                    ['question' => 'Can we bring a cake?', 'answer' => 'Yes. Let us know the size and whether it needs chilling so we can leave space in the kitchen.'],
                    ['question' => 'Can we change the menu?', 'answer' => 'Tell us what the group needs before booking. The chef will get in touch to discuss the options.'],
                ],
            ],
            self::contact('section-form-contact-ticket', 'Ask about an evening',
                'Share the occasion, your preferred evening and a rough head count.',
                'Ask about the room', 'We received your request. Please wait for written confirmation before sending invitations.',
                'What are you planning?', 'Include a date and a rough head count.'),
        ];
    }

    /** @return list<StarterSection> */
    private static function rooms(): array
    {
        return [
            [
                'type' => 'hero',
                'style' => ['layout' => 'hero-scene-reading-room'],
                'heading' => 'A slower morning.',
                'subheading' => 'Rooms at the old forest inn',
                'body' => 'Pull the curtains back on the firs. Coffee is ready downstairs and the first walk starts at the kitchen gate.',
                'image_url' => '/assets/builder-demos/stay-detail.webp',
                'image_alt' => BuilderLibraryMedia::alternative('/assets/builder-demos/stay-detail.webp'),
                'button' => ['label' => 'Check your dates', 'url' => '#contact'],
            ],
            [
                'type' => 'pricing',
                'style' => ['layout' => 'section-pricing-guesthouse-stay-option-counterpanes'],
                'heading' => 'Find your room',
                'body' => 'Sample rates for two guests, with breakfast. Ask us for the total for your dates, including taxes.',
                'plans' => [
                    [
                        'heading' => 'The garden room', 'price' => '$145', 'unit' => 'per night',
                        'body' => 'A ground-floor room beside the herb beds.',
                        'features' => ['One queen bed', 'Walk-in shower', 'Patio with two chairs'],
                        'button' => ['label' => 'Ask about the garden', 'url' => '#contact'],
                    ],
                    [
                        'heading' => 'The canopy suite', 'price' => '$195', 'unit' => 'per night',
                        'badge' => 'Forest view', 'featured' => true,
                        'body' => 'Up one flight of stairs, level with the treetops.',
                        'features' => ['One king bed', 'Deep soaking tub', 'Reading nook by the window'],
                        'button' => ['label' => 'Ask about the suite', 'url' => '#contact'],
                    ],
                ],
            ],
            [
                'type' => 'content',
                'style' => ['layout' => 'section-content-guesthouse-stay-overview-room-window', 'tone' => 'tint'],
                'heading' => 'Look for the lantern',
                'body' => "Take the gravel turn at the edge of the village. The porch light marks the front desk, just beyond the stone steps.\n\nThe garden path goes directly to the lower rooms. Ask for directions to that entrance when you book.",
                'image_url' => '/assets/builder-demos/stay-hero.webp',
                'image_alt' => BuilderLibraryMedia::alternative('/assets/builder-demos/stay-hero.webp'),
            ],
            [
                'type' => 'faq',
                'style' => ['layout' => 'section-faq-guesthouse-early-and-late-arrival-questions'],
                'heading' => 'Coming and going',
                'entries' => [
                    ['question' => 'What time is check-in?', 'answer' => 'Meet us at the porch between 3 and 7 pm. For a later arrival, ask us to arrange a key pickup in advance.'],
                    ['question' => 'Can we leave our bags?', 'answer' => 'We can keep bags at reception from noon on arrival day until 4 pm on departure day.'],
                    ['question' => 'When do we return the key?', 'answer' => 'Please leave it at the front desk by 11 am. You’re welcome to stay for a last walk.'],
                ],
            ],
            self::contact('section-form-guesthouse-access-route-enquiry', 'Which room caught your eye?',
                'Send the dates you have in mind and we’ll check what’s available.',
                'Request availability', 'We received your request. Your stay still needs to be confirmed.',
                'Dates and guests', 'Include your arrival and departure dates, how many people are coming and any room questions.') + [
                    'choice' => [
                        'label' => 'Room preference',
                        'options' => ['The garden room', 'The canopy suite', 'Either room'],
                        'required' => false,
                    ],
                ],
        ];
    }

    /** @return list<StarterSection> */
    private static function materials(): array
    {
        return [
            [
                'type' => 'hero',
                'style' => ['layout' => 'hero-title-bridge'],
                'heading' => 'Mix a room in colour.',
                'subheading' => 'Saturday at the sample table',
                'body' => 'Choose a thread, a tile or the edge of a favourite print. Build a palette around it and leave with a sample board for one room.',
                'image_url' => '/assets/builder-demos/studio-detail.webp',
                'image_alt' => BuilderLibraryMedia::alternative('/assets/builder-demos/studio-detail.webp'),
                'button' => ['label' => 'Ask about a class date', 'url' => '#contact'],
            ],
            [
                'type' => 'facts',
                'style' => ['layout' => 'section-facts-bookshop-event-seat-info-gutter', 'tone' => 'tint'],
                'heading' => 'One morning in the studio',
                'facts' => [
                    ['value' => '10 am – 1 pm', 'label' => 'First Saturday of the month'],
                    ['value' => 'Eight seats', 'label' => 'At a shared worktable'],
                    ['value' => '$65', 'label' => 'Including your board and samples'],
                ],
            ],
            [
                'type' => 'process',
                'style' => ['layout' => 'section-process-course-first-day-readiness-line'],
                'heading' => 'How the morning unfolds',
                'steps' => [
                    ['heading' => 'Start with one object', 'body' => 'Pick two colours from something you already love. Give one the biggest surface and keep the other for small touches.'],
                    ['heading' => 'Put textures together', 'body' => 'Pair a matt paint chip with woven fabric, glazed tile or wood. See how the same shade changes from one finish to another.'],
                    ['heading' => 'Take it to the window', 'body' => 'Check the arrangement in daylight and under a lamp. Label the samples on the back before you fix them in place.'],
                ],
            ],
            [
                'type' => 'content',
                'style' => ['layout' => 'section-content-workshop-picture-interlude'],
                'heading' => 'Bring a room with you',
                'body' => 'A phone photo taken from the doorway is ideal. If you have a scrap of curtain fabric or a paint card, tuck it in your bag. We have plenty of reference photos for anyone starting from scratch.',
                'image_url' => '/assets/builder-demos/studio-hero.webp',
                'image_alt' => BuilderLibraryMedia::alternative('/assets/builder-demos/studio-hero.webp'),
            ],
            self::contact('section-form-workshop-access-request-mat', 'Pull up a chair',
                'Tell us which Saturday you have in mind and how many places you need.',
                'Request a place', 'We received your request. Please wait for confirmation before making travel plans.',
                'Your preferred Saturday and group size', 'For example, the first Saturday in April for two people.') + [
                    'choice' => [
                        'label' => 'What would you like to work with?',
                        'options' => ['A photo of my room', 'A fabric or paint sample', 'Materials from the studio'],
                        'required' => false,
                    ],
                ],
        ];
    }

    /** @return list<StarterSection> */
    private static function officeHours(): array
    {
        return [
            [
                'type' => 'hero',
                'style' => ['layout' => 'hero-project-brief', 'tone' => 'dark'],
                'heading' => 'Read it with an editor.',
                'subheading' => 'Office hours for independent writers',
                'body' => 'You’ve read it a hundred times. Let someone else read it once. Bring a chapter and one question you can’t quite answer.',
                'image_url' => '/assets/builder-demos/office-hero.webp',
                'image_alt' => BuilderLibraryMedia::alternative('/assets/builder-demos/office-hero.webp'),
                'button' => ['label' => 'Tell us about your draft', 'url' => '#contact'],
            ],
            [
                'type' => 'cards',
                'style' => ['layout' => 'section-cards-web-studio-project-type-route-cards'],
                'heading' => 'Where are you stuck?',
                'items' => [
                    ['heading' => 'The first page', 'body' => 'Read the opening aloud with us. Find the sentence that gives your reader a reason to stay.'],
                    ['heading' => 'The long middle', 'body' => 'Map the turning points on a single sheet. See which scenes carry the argument and which slow it down.'],
                    ['heading' => 'The final pass', 'body' => 'Compare a few versions of the same paragraph. Build a short list of edits you can repeat throughout the manuscript.'],
                ],
            ],
            [
                'type' => 'content',
                'style' => ['layout' => 'section-content-project-note', 'tone' => 'tint'],
                'heading' => 'An hour at the table',
                'body' => "Your editor reads up to ten pages before you meet. In the room, you’ll see the passages they marked and hear the questions that came up along the way.\n\nLeave with a marked copy and two specific things to try in the next draft.",
                'image_url' => '/assets/builder-demos/office-detail.webp',
                'image_alt' => BuilderLibraryMedia::alternative('/assets/builder-demos/office-detail.webp'),
            ],
            [
                'type' => 'features',
                'style' => ['layout' => 'section-features-editorial-preparation-notes'],
                'heading' => 'A few lines are enough to start',
                'items' => [
                    'The format. Is it an essay, a short story or a chapter of a longer work?',
                    'The reader. Who do you picture turning the pages?',
                    'The question. What would you like a fresh pair of eyes to notice?',
                ],
            ],
            self::contact('section-form-contact-letter', 'Tell us what you’re writing',
                'Send a short summary and a few possible meeting times. Keep the manuscript for the next step.',
                'Ask for a reading', 'Your request is in. Please wait for a confirmed time before sharing your pages.',
                'Project and timing', 'What would you like a reader to notice, and when would you like to meet? You can leave out names and private details.') + [
                    'choice' => [
                        'label' => 'Where would you like feedback?',
                        'options' => ['The first page', 'The long middle', 'The final pass', 'Still deciding'],
                        'required' => false,
                    ],
                ],
        ];
    }

    /** @return list<StarterSection> */
    private static function residency(): array
    {
        return [
            [
                'type' => 'hero',
                'style' => ['layout' => 'hero-campaign-poster'],
                'heading' => 'Two weeks in the woods.',
                'subheading' => 'Open call for artists and makers',
                'body' => 'Pack the project you keep putting off. Spend a fortnight in a private cabin with a shared workroom a short walk away.',
                'image_url' => '/assets/builder-demos/residency-hero.webp',
                'image_alt' => BuilderLibraryMedia::alternative('/assets/builder-demos/residency-hero.webp'),
                'button' => ['label' => 'Request the application', 'url' => '#contact'],
            ],
            [
                'type' => 'content',
                'style' => ['layout' => 'section-content-artist-residency-call-studio-frontpiece'],
                'heading' => 'A table of your own',
                'body' => 'Spread your studies across a long table beside the window. Put a print up on the pinboard, come back after a walk and see what changes.',
                'image_url' => '/assets/builder-demos/residency-detail.webp',
                'image_alt' => BuilderLibraryMedia::alternative('/assets/builder-demos/residency-detail.webp'),
            ],
            [
                'type' => 'process',
                'style' => ['layout' => 'section-process-artist-residency-preparation-pack', 'tone' => 'tint'],
                'heading' => 'What we look for',
                'steps' => [
                    ['heading' => 'A question', 'body' => 'Use a paragraph to tell us what you want to explore and why you want to do it here.'],
                    ['heading' => 'A work sample', 'body' => 'Choose three recent pieces. An unfinished study can tell us as much as a framed work.'],
                    ['heading' => 'A practical plan', 'body' => 'List the space and equipment you need. We review these details with you before offering a place.'],
                ],
            ],
            [
                'type' => 'faq',
                'style' => ['layout' => 'section-faq-artist-residency-public-output-questions'],
                'heading' => 'While you’re here',
                'entries' => [
                    ['question' => 'Do I need to finish a piece?', 'answer' => 'No. Use the time for early studies, a change of direction or the last part of a longer project.'],
                    ['question' => 'Is the studio open to visitors?', 'answer' => 'Most days are private. On the final Friday you can invite neighbours into the studio for an informal conversation.'],
                    ['question' => 'What does the place include?', 'answer' => 'We provide accommodation and studio space. Plan for your own travel, meals and materials.'],
                ],
            ],
            self::contact('section-form-artist-residency-studio-question-intake', 'Ask for the application',
                'Tell us what you make and when you’d like to come. You can ask about dates, costs, studio equipment or access before you apply.',
                'Request the details', 'Your request is in. You haven’t applied or reserved a place yet.',
                'Your idea and dates', 'A few lines about your project or questions are enough. Keep the work samples for your application.') + [
                    'choice' => [
                        'label' => 'What kind of work are you planning?',
                        'options' => ['Drawing', 'Writing', 'Textiles', 'Something else'],
                        'required' => false,
                    ],
                ],
        ];
    }

    /** @return list<StarterSection> */
    private static function bakery(): array
    {
        return [
            [
                'type' => 'hero',
                'style' => ['layout' => 'hero-product-stage', 'tone' => 'tint'],
                'heading' => 'Warm from the oven.',
                'subheading' => 'Saturday & Sunday · 8 am to noon',
                'body' => 'Rhubarb folded into butter pastry. A loaf with a deep, crackling crust. Pick your favourites for the weekend.',
                'image_url' => '/assets/builder-demos/bakery-hero.webp',
                'image_alt' => BuilderLibraryMedia::alternative('/assets/builder-demos/bakery-hero.webp'),
                'button' => ['label' => 'Request a pickup', 'url' => '#contact'],
            ],
            [
                'type' => 'pricing',
                'style' => ['layout' => 'section-pricing-cafe-counter-menu-folio'],
                'heading' => 'This weekend’s counter',
                'body' => 'Send your list by Thursday evening. We bake a small batch of each for walk-ins, too.',
                'plans' => [
                    [
                        'heading' => 'Country sourdough', 'price' => '$9', 'unit' => 'per loaf',
                        'body' => 'A little rye gives our everyday loaf a nutty finish.',
                        'features' => ['800 g round', 'Whole or sliced'],
                    ],
                    [
                        'heading' => 'Rhubarb Danish', 'price' => '$5', 'unit' => 'each',
                        'body' => 'Tart pink stems on vanilla custard, edged with crisp layers of pastry.',
                        'features' => ['Baked in the morning', 'Best eaten the same day'],
                    ],
                    [
                        'heading' => 'Cardamom knots', 'price' => '$16', 'unit' => 'for four',
                        'body' => 'Soft twists of dough brushed with brown sugar syrup.',
                        'features' => ['Freshly ground spice', 'Boxed to share'],
                    ],
                ],
            ],
            [
                'type' => 'content',
                'style' => ['layout' => 'section-content-maker-materials-captioned-register', 'tone' => 'dark'],
                'heading' => 'Friday’s work, Saturday’s toast.',
                'body' => "We mix flour, water, starter and salt while the shop is quiet. The dough rests overnight in linen baskets.\n\nBy the time the shutters go up, the first loaves have cooled enough to slice. Ask for a thick cut if you’re making toast.",
                'image_url' => '/assets/builder-demos/bakery-detail.webp',
                'image_alt' => BuilderLibraryMedia::alternative('/assets/builder-demos/bakery-detail.webp'),
            ],
            [
                'type' => 'faq',
                'style' => ['layout' => 'section-faq-pickup-options-bank-book'],
                'heading' => 'A bag with your name on it',
                'entries' => [
                    ['question' => 'How do I know it’s set aside?', 'answer' => 'Look for our reply with your items, total and collection day. If something sells out, we’ll ask before making a swap.'],
                    ['question' => 'Can I change my list?', 'answer' => 'Reply by Thursday evening so we can adjust the batch before mixing the dough.'],
                    ['question' => 'Where do I pay?', 'answer' => 'Come to the side counter by the blue door between 8 am and noon on your confirmed day. Give us your name and pay at the till.'],
                    ['question' => 'Can a friend collect?', 'answer' => 'Of course. Reply to your confirmation with their name and we’ll add it to the bag.'],
                ],
            ],
            self::contact('section-form-enquiry-pavilion', 'What can we set aside?',
                'Send a request for the coming weekend. We’ll email you to confirm what’s available before you come by.',
                'Send pickup request', 'Thank you. Please wait for our email confirming your items and pickup day.',
                'Items and quantities', 'For example, one sliced country loaf and two rhubarb danishes.') + [
                    'choice' => [
                        'label' => 'Which morning suits you?',
                        'options' => ['Saturday', 'Sunday', 'Either morning'],
                        'required' => false,
                    ],
                ],
        ];
    }

    /** @return list<StarterSection> */
    private static function pilates(): array
    {
        return [
            [
                'type' => 'hero',
                'style' => ['layout' => 'hero-workbench-intro'],
                'heading' => 'Room to move.',
                'subheading' => 'Small-group mat Pilates',
                'body' => 'Eight mats in a sunlit room. Move at your own pace with a teacher who can see every student and offer you a different way to try each exercise.',
                'image_url' => '/assets/builder-demos/pilates-hero.webp',
                'image_alt' => BuilderLibraryMedia::alternative('/assets/builder-demos/pilates-hero.webp'),
                'button' => ['label' => 'Ask about a class', 'url' => '#contact'],
            ],
            [
                'type' => 'cards',
                'style' => ['layout' => 'section-cards-movement-studio-first-visit-route-cards', 'tone' => 'tint'],
                'heading' => 'Find your class',
                'items' => [
                    ['heading' => 'Foundations', 'body' => 'Monday at 6 pm. Start here for your first class. Learn how to set up, breathe and move through a short sequence.'],
                    ['heading' => 'Morning flow', 'body' => 'Wednesday at 7 am. Know the basics? Link familiar movements together at a steady pace before work.'],
                    ['heading' => 'Slow stretch', 'body' => 'Saturday at 10 am. Settle into longer stretches with a soft ball and a little more time between movements.'],
                ],
            ],
            [
                'type' => 'content',
                'style' => ['layout' => 'section-content-movement-studio-first-class-room-intro'],
                'heading' => 'We’ll set out a mat.',
                'body' => "Follow the courtyard path to the glass doors beside the bike racks. Leave your shoes on the bench and pick a spot by the windows.\n\nMats, blocks and soft balls are here. Bring water and wear something you can reach and bend in.",
                'image_url' => '/assets/builder-demos/pilates-detail.webp',
                'image_alt' => BuilderLibraryMedia::alternative('/assets/builder-demos/pilates-detail.webp'),
            ],
            [
                'type' => 'facts',
                'style' => ['layout' => 'section-facts-beginner-studio-class-arrival-keys', 'tone' => 'dark'],
                'heading' => 'Your first visit',
                'facts' => [
                    ['value' => '10 min', 'label' => 'Arrive early to meet your teacher'],
                    ['value' => '50 min', 'label' => 'On the mat, including a warm-up'],
                    ['value' => '$18', 'label' => 'Per class, paid at the studio'],
                ],
            ],
            self::contact('section-form-letterhead-enquiry', 'Which class caught your eye?',
                'Tell us when you’d like to come. We’ll check the list and reply with an opening or another time.',
                'Ask about a place', 'Thanks for writing. Wait for a confirmation from the studio before coming in.',
                'Preferred date and questions', 'Include a day that works for you or ask us to help you choose.') + [
                    'choice' => [
                        'label' => 'Class preference',
                        'options' => ['Foundations', 'Morning flow', 'Slow stretch', 'Help me choose'],
                        'required' => false,
                    ],
                ],
        ];
    }

    /** @return list<StarterSection> */
    private static function gardens(): array
    {
        return [
            [
                'type' => 'hero',
                'style' => ['layout' => 'hero-picture-caption-opening', 'tone' => 'dark'],
                'text_styles' => ['heading' => 'display'],
                'heading' => 'A garden to linger in.',
                'subheading' => 'Residential design & planting',
                'body' => 'A winding path, tall grasses and two chairs in the last patch of sun. Tell us how you’d like to spend time outside.',
                'image_url' => '/assets/builder-demos/gardens-hero.webp',
                'image_alt' => BuilderLibraryMedia::alternative('/assets/builder-demos/gardens-hero.webp'),
                'button' => ['label' => 'Discuss a garden', 'url' => '#contact'],
            ],
            [
                'type' => 'content',
                'style' => ['layout' => 'section-content-cat-visits-quiet-room-folio'],
                'text_styles' => ['heading' => 'display'],
                'heading' => 'A path through the border',
                'body' => "Follow the stepping stones between drifts of purple salvia. The grasses brush your knees, then part to reveal two chairs in the evening sun.\n\nBring the same idea to a small garden by giving the path a gentle turn. Plant low on the inside and let the far side grow tall.",
                'image_url' => '/assets/builder-demos/gardens-detail.webp',
                'image_alt' => BuilderLibraryMedia::alternative('/assets/builder-demos/gardens-detail.webp'),
            ],
            [
                'type' => 'features',
                'style' => ['layout' => 'section-features-shared-trail-stewardship-planks'],
                'text_styles' => ['heading' => 'display'],
                'heading' => 'How much help do you need?',
                'items' => [
                    'Garden visit. Walk the plot with a designer to find a starting point.',
                    'Planting plan. Map out a bed with plants suited to your light and soil.',
                    'Design and installation. Bring paths, planting and seating together.',
                ],
            ],
            [
                'type' => 'process',
                'style' => ['layout' => 'section-process-museum-visit-folio', 'tone' => 'dark'],
                'text_styles' => ['heading' => 'display'],
                'heading' => 'Before we break ground',
                'steps' => [
                    ['heading' => 'Start with what you love', 'body' => 'Tell us what works today, what gets in the way and which tree absolutely has to stay.'],
                    ['heading' => 'Read the site', 'body' => 'Trace the sun from breakfast to dusk. Point out where rain pools and which corners dry out first.'],
                    ['heading' => 'Set the scope', 'body' => 'Share a budget range and pick one priority for this season. The rest can grow in stages.'],
                ],
            ],
            self::contact('section-form-studio-enquiry-wall', 'Tell us about your garden',
                'A few lines are enough. If you’re weighing up a visit, ask about dates and fees here.',
                'Send a project brief', 'Thank you. We’ve received your garden brief. No visit has been booked.',
                'Your space and plans', 'Share your neighbourhood, approximate garden size and one change you’d love to make.') + [
                    'text_styles' => ['heading' => 'display'],
                    'choice' => [
                        'label' => 'What would you like help with?',
                        'options' => ['Garden visit', 'Planting plan', 'Design and installation', 'Still deciding'],
                        'required' => false,
                    ],
                ],
        ];
    }

    /** @return list<StarterSection> */
    private static function portraits(): array
    {
        return [
            [
                'type' => 'hero',
                'style' => ['layout' => 'hero-captioned-reference'],
                'heading' => 'All ears.',
                'subheading' => 'Studio portraits for dogs with character.',
                'body' => 'Bring a favourite toy. We’ll catch the head tilt, the lopsided ears and the look that means you said “walk”.',
                'image_url' => '/assets/builder-demos/portraits-hero.webp',
                'image_alt' => BuilderLibraryMedia::alternative('/assets/builder-demos/portraits-hero.webp'),
                'button' => ['label' => 'Plan a session', 'url' => '#contact'],
            ],
            [
                'type' => 'cards',
                'style' => ['layout' => 'section-cards-photo-session-brief-service-docket', 'tone' => 'tint'],
                'heading' => 'Pick a pace',
                'items' => [
                    ['heading' => 'The quick sit', 'body' => 'A 20-minute visit for dogs with places to be. One backdrop, one favourite portrait to keep.'],
                    ['heading' => 'Room to roam', 'body' => 'An hour to sniff around, play and take breaks. Choose three portraits from two backdrop colours.'],
                    ['heading' => 'A pair of pals', 'body' => 'Bring two dogs from the same home. We’ll spend 75 minutes making a portrait of each and one together.'],
                ],
            ],
            [
                'type' => 'content',
                'style' => ['layout' => 'section-content-photography-selects-essay-cutout-plate'],
                'heading' => 'Save a spot on the shelf.',
                'body' => "A week after your visit, we’ll send a private gallery. Pick the expressions you know best. Your session includes a digital copy of each chosen portrait.\n\nFor a print, bring a photo of the room. We can try different sizes and frames with you before you order.",
                'image_url' => '/assets/builder-demos/portraits-detail.webp',
                'image_alt' => BuilderLibraryMedia::alternative('/assets/builder-demos/portraits-detail.webp'),
            ],
            [
                'type' => 'faq',
                'style' => ['layout' => 'section-faq-photo-studio-image-delivery-full-rail', 'tone' => 'dark'],
                'heading' => 'Before you come',
                'entries' => [
                    ['question' => 'Does my dog need to sit on cue?', 'answer' => 'No. A stretch, a shake or a moment with a toy can make a wonderful portrait.'],
                    ['question' => 'Can we have the studio to ourselves?', 'answer' => 'Yes. We see one household at a time and leave a gap between visits. Ask for the first session of the day if your dog likes a quiet start.'],
                    ['question' => 'What should I pack?', 'answer' => 'Bring a lead, a favourite toy and a few treats your dog knows. We have water bowls and a quiet corner for breaks.'],
                ],
            ],
            self::contact('section-form-pet-grooming-quiet-visit-intake', 'Who’s coming to the studio?',
                'Introduce your dog. We’ll reply with session fees, available times and a colour suggestion for their coat.',
                'Ask about a session', 'Thanks for the introduction. We’ll send prices and dates for you to choose from.',
                'Tell us about your dog', 'What’s their name? What gets their ears up? Mention any space or quiet they need.') + [
                    'choice' => [
                        'label' => 'Which session sounds right?',
                        'options' => ['The quick sit', 'Room to roam', 'A pair of pals', 'Help me choose'],
                        'required' => false,
                    ],
                ],
        ];
    }

    /** @return list<StarterSection> */
    private static function stoneware(): array
    {
        return [
            [
                'type' => 'hero',
                'style' => ['layout' => 'hero-launch-three-zone'],
                'heading' => 'Blue on clay.',
                'subheading' => 'Stoneware, painted by hand.',
                'body' => 'Breakfast bowls, generous jugs and a blue that runs a little differently each time we fire the kiln.',
                'image_url' => '/assets/builder-demos/stoneware-hero.webp',
                'image_alt' => BuilderLibraryMedia::alternative('/assets/builder-demos/stoneware-hero.webp'),
                'button' => ['label' => 'Request a piece', 'url' => '#contact'],
            ],
            [
                'type' => 'content',
                'style' => ['layout' => 'section-content-first-collection-reading-break', 'tone' => 'tint'],
                'heading' => 'Start with a handful of clay.',
                'body' => "I throw each piece on the wheel in my back garden workshop. When the clay firms up, I trim a small foot into the base and pull the handles by hand.\n\nThree sweeps of a wide brush leave a band of cobalt around the jug. Where the brush doubles back, the blue fires almost black.",
                'image_url' => '/assets/builder-demos/stoneware-detail.webp',
                'image_alt' => BuilderLibraryMedia::alternative('/assets/builder-demos/stoneware-detail.webp'),
            ],
            [
                'type' => 'pricing',
                'style' => ['layout' => 'section-pricing-photo-print-edition-three-labels'],
                'heading' => 'For the table',
                'body' => 'Sizes vary a little. Prices are for collection at the workshop.',
                'plans' => [
                    [
                        'heading' => 'Morning bowl', 'price' => '$32', 'unit' => 'each',
                        'body' => 'A deep pool of blue for yoghurt and fruit.',
                        'features' => ['14 cm across', 'Low foot'],
                    ],
                    [
                        'heading' => 'Loop jug', 'price' => '$86', 'unit' => 'each',
                        'body' => 'A wide handle and a narrow lip for an easy pour.',
                        'features' => ['Holds about one litre', 'Painted on both sides'],
                    ],
                    [
                        'heading' => 'Breakfast set', 'price' => '$144', 'unit' => 'per set',
                        'body' => 'Two bowls and a jug, chosen from the same firing.',
                        'features' => ['Three pieces', 'Packed in one gift box'],
                    ],
                ],
            ],
            [
                'type' => 'process',
                'style' => ['layout' => 'section-process-makers-market-foldout', 'tone' => 'dark'],
                'heading' => 'From kiln to kitchen',
                'steps' => [
                    ['heading' => 'Make a wish list', 'body' => 'Tell me which pieces you like, how many you need and when you hope to collect them.'],
                    ['heading' => 'See the actual pieces', 'body' => 'I’ll send a photo of what’s on the shelf, a total and a pickup window. If I need to make more, I’ll include the next firing date.'],
                    ['heading' => 'Collect at the workshop', 'body' => 'Reply to confirm a time. You can compare the glazes in daylight before you pay and take your pieces home.'],
                ],
            ],
            self::contact('section-form-special-order-ruled-request', 'What’s on your wish list?',
                'I’ll check the shelf and let you know what’s ready. You decide after you see the pieces.',
                'Check availability', 'Your request is in. Look for a reply with availability and pickup times.',
                'Quantities and timing', 'For example, two morning bowls and a jug for a gift next month.') + [
                    'choice' => [
                        'label' => 'Choose a piece',
                        'options' => ['Morning bowl', 'Loop jug', 'Breakfast set', 'A mix of pieces'],
                        'required' => false,
                    ],
                ],
        ];
    }

    /** @return list<StarterSection> */
    private static function courtyard(): array
    {
        return [
            [
                'type' => 'hero',
                'style' => ['layout' => 'hero-frontispiece-brief'],
                'heading' => 'Under the olive tree.',
                'subheading' => 'A courtyard home in Palm Springs',
                'body' => 'Slide back the glass doors and the living room opens onto the water. See the house in the morning, as the light moves across the terrace.',
                'image_url' => '/assets/builder-demos/courtyard-hero.webp',
                'image_alt' => BuilderLibraryMedia::alternative('/assets/builder-demos/courtyard-hero.webp'),
                'button' => ['label' => 'Request a viewing', 'url' => '#contact'],
            ],
            [
                'type' => 'facts',
                'style' => ['layout' => 'section-facts-property-walkthrough-room-notes-reverse', 'tone' => 'dark'],
                'heading' => 'The house at a glance',
                'facts' => [
                    ['value' => '$985,000', 'label' => 'Asking price'],
                    ['value' => '1,840 sq ft', 'label' => 'Interior living space'],
                    ['value' => '3 beds', 'label' => 'Two overlooking the courtyard'],
                    ['value' => '2 baths', 'label' => 'One off the main bedroom'],
                ],
            ],
            [
                'type' => 'content',
                'style' => ['layout' => 'section-content-lighting-showroom-room-first-brief'],
                'heading' => 'One room, two horizons.',
                'body' => "From the sofa you can follow the line of the pool to the olive tree. Turn to the dining table and a high window frames the mountains.\n\nA deep overhang shades the glass in the afternoon. Pale terrazzo runs from the kitchen to the quiet end of the house, where the bedrooms face a walled garden.",
                'image_url' => '/assets/builder-demos/courtyard-detail.webp',
                'image_alt' => BuilderLibraryMedia::alternative('/assets/builder-demos/courtyard-detail.webp'),
            ],
            [
                'type' => 'features',
                'style' => ['layout' => 'section-features-heritage-guided-tour-group-cues', 'tone' => 'tint'],
                'heading' => 'Saturday open house',
                'items' => [
                    'Visit between 10 am and noon. Request the address and we’ll send the next open date and parking directions.',
                    'Allow half an hour to walk through the rooms and garden. A printed floor plan is available at the door.',
                    'Prefer another time? Ask for a private appointment or a live video tour from the courtyard.',
                ],
            ],
            self::contact('section-form-property-enquiry-workbench', 'Come and take a look.',
                'Choose a way to visit. We’ll reply with the property address and confirm a date and time with you.',
                'Request a visit', 'Thank you. We’ll be in touch to arrange your visit. Please wait for confirmation before travelling.',
                'When would you like to visit?', 'Share a couple of times that work for you and any questions about the house.') + [
                    'choice' => [
                        'label' => 'How would you like to see the house?',
                        'options' => ['Saturday open house', 'Private appointment', 'Live video tour'],
                        'required' => false,
                    ],
                ],
        ];
    }

    /** @return StarterSection */
    private static function contact(string $layout, string $heading, string $intro, string $submit, string $confirmation,
        string $label = '', string $hint = ''): array
    {
        return [
            'type' => 'form',
            'style' => ['layout' => $layout],
            'enabled' => true,
            'collect_phone' => false,
            'heading' => $heading,
            'intro' => $intro,
            'message_label' => $label,
            'message_hint' => $hint,
            'submit_label' => $submit,
            'success_message' => $confirmation,
        ];
    }
}
