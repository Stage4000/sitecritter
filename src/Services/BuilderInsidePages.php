<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/**
 * Small companion pages for an existing site. The names are stable entry points,
 * not links between drafts. Each page works even if it is the only one added.
 */
final class BuilderInsidePages
{
    public const DESIGNS = [
        'inside-about' => [
            'title' => 'About', 'alternative' => 'About the studio', 'slug' => '/about', 'cover' => 'gardens-detail',
            'description' => 'An origin story, working principles and a personal invitation.',
        ],
        'inside-services' => [
            'title' => 'Services', 'alternative' => 'Design services', 'slug' => '/services', 'cover' => 'gardens-hero',
            'description' => 'Three ways to work together, the next steps and a project brief.',
        ],
        'inside-project' => [
            'title' => 'Project', 'alternative' => 'The olive court', 'slug' => '/project', 'cover' => 'courtyard-hero',
            'description' => 'A photo essay with a design challenge, decisions and details.',
        ],
        'inside-contact' => [
            'title' => 'Contact', 'alternative' => 'Project inquiry', 'slug' => '/contact', 'cover' => 'courtyard-detail',
            'description' => 'A short introduction, inquiry form and answers to common questions.',
        ],
    ];

    /**
     * @param array{pages:array<mixed>,theme:array<mixed>,...} $website
     * @return array{id:int,template_name:string,title:string,slug:string,content:array<mixed>}
     */
    public static function page(string $key, array $website): array
    {
        $design = self::DESIGNS[$key] ?? throw new RuntimeException('That page design is unavailable.');
        if ($website['pages'] === []) {
            throw new RuntimeException('Save a first page before adding an inside page.');
        }
        $sections = match ($key) {
            'inside-about' => self::about(),
            'inside-services' => self::services(),
            'inside-project' => self::project(),
            'inside-contact' => self::contact(),
        };

        return [
            'id' => 0,
            'template_name' => 'Garden studio · ' . $design['title'],
            'title' => self::draftTitle($design['title'], $design['alternative'], $website),
            'slug' => $design['slug'],
            'content' => [
                'version' => BuilderBlockStack::VERSION,
                'theme' => ['accent' => '#265443'],
                'sections' => BuilderBlockStack::parse(json_encode($sections, JSON_THROW_ON_ERROR), [], ''),
            ],
        ];
    }

    /**
     * Only suggest a title for the new draft. Leave saved names, labels and
     * addresses alone. Hidden and members-only pages must not influence it.
     * @param array{pages:array<mixed>,theme:array<mixed>,...} $website
     */
    private static function draftTitle(string $title, string $alternative, array $website): string
    {
        $links = BuilderSiteHeader::links($website['pages']);
        $header = BuilderSiteHeader::stored($website['theme']['site_header'] ?? null);
        $taken = [];
        foreach ($links as $link) {
            $taken[mb_strtolower(trim($link['title']), 'UTF-8')] = true;
        }
        if ($header !== null) {
            foreach ($header->reconcile($links) as $item) {
                $taken[mb_strtolower(trim($item['label']), 'UTF-8')] = true;
            }
        }
        if (!isset($taken[mb_strtolower($title, 'UTF-8')])) {
            return $title;
        }
        $candidate = $alternative;
        for ($n = 2; isset($taken[mb_strtolower($candidate, 'UTF-8')]); ++$n) {
            $candidate = $alternative . ' ' . $n;
        }
        return $candidate;
    }

    /** @return list<array<string,mixed>> */
    private static function about(): array
    {
        return [
            [
                'type' => 'hero',
                'style' => ['layout' => 'hero-setting-title-plaque'],
                'text_styles' => ['heading' => 'display'],
                'subheading' => 'About the studio',
                'heading' => 'It started with a cutting.',
                'body' => 'A neighbour handed us a sprig of purple salvia over the fence. By autumn, we were swapping sketches for the narrow strip between our houses.',
                'button' => ['label' => 'Write to the studio', 'url' => '#contact'],
            ] + self::photo('gardens-detail'),
            [
                'type' => 'content',
                'style' => ['layout' => 'section-content-studio-three-zone-article'],
                'heading' => 'Two chairs at the far end',
                'body' => "We laid the path with stones left over from a kitchen floor. We moved the chairs every evening for a week before we found the last of the sun.\n\nThat experiment still shapes our work. Before we draw a border, we want to know where you like to sit.",
            ] + self::photo('gardens-hero'),
            [
                'type' => 'features',
                'style' => ['layout' => 'section-features-garden-shared-bed-plan'],
                'heading' => 'What we look for on a first walk',
                'items' => [
                    'The view you see most often, even if it’s through the kitchen window.',
                    'The route your feet have already worn across the grass.',
                    'The plants you would dig up and take with you if you moved.',
                ],
            ],
            self::inquiry('section-form-letterhead-enquiry', 'A note from your garden',
                'What’s the one thing you would keep?', 'Tell us about a favourite corner or a plant with a story.'),
        ];
    }

    /** @return list<array<string,mixed>> */
    private static function services(): array
    {
        return [
            [
                'type' => 'hero',
                'style' => ['layout' => 'hero-consultation-title-rail', 'tone' => 'dark'],
                'text_styles' => ['heading' => 'display'],
                'subheading' => 'Design services',
                'heading' => 'From a single bed to a whole garden.',
                'body' => 'Choose the part you want help with. You can keep the digging, planting and tending in your own hands.',
                'button' => ['label' => 'Describe your project', 'url' => '#contact'],
            ] + self::photo('gardens-hero'),
            [
                'type' => 'cards',
                'style' => ['layout' => 'section-cards-illustrated-service-deck'],
                'heading' => 'Choose your starting point',
                'items' => [
                    [
                        'heading' => 'A second opinion',
                        'body' => 'Walk the garden together. Make a short list of changes to try before buying new plants.',
                    ] + self::photo('courtyard-detail'),
                    [
                        'heading' => 'A planting plan',
                        'body' => 'Keep the paths and beds. Work from a scale drawing with plant names, spacing and quantities.',
                    ] + self::photo('gardens-detail'),
                    [
                        'heading' => 'A new layout',
                        'body' => 'Plan routes, seating, shade and planting together, then divide the work into seasons.',
                    ] + self::photo('courtyard-hero'),
                ],
            ],
            [
                'type' => 'process',
                'style' => ['layout' => 'section-process-florist-event-order-date-to-handoff', 'tone' => 'dark'],
                'heading' => 'Before we draw',
                'steps' => [
                    ['heading' => 'Describe a day outside', 'body' => 'Start with who uses the space and what feels difficult right now.'],
                    ['heading' => 'Choose a starting point', 'body' => 'Decide which areas to tackle and how much maintenance feels manageable.'],
                    ['heading' => 'Agree on the work', 'body' => 'Confirm the drawings, visits, fees and timing in writing before design begins.'],
                ],
            ],
            self::inquiry('section-form-studio-enquiry-wall', 'Send a project brief',
                'A rough idea is enough to start.', 'Which space needs attention and what would you like to do there?') + [
                    'choice' => [
                        'label' => 'Where would you like to start?',
                        'options' => ['A second opinion', 'A planting plan', 'A new layout', 'Still deciding'],
                        'required' => false,
                    ],
                ],
        ];
    }

    /** @return list<array<string,mixed>> */
    private static function project(): array
    {
        return [
            [
                'type' => 'hero',
                'style' => ['layout' => 'hero-editorial-masthead'],
                'text_styles' => ['heading' => 'display'],
                'subheading' => 'Garden study · A narrow plot',
                'heading' => 'The olive court',
                'body' => 'One tree, a ribbon of water and enough shade for a long lunch. The brief was to bring the garden into view from every seat in the house.',
                'button' => ['label' => 'Discuss a similar space', 'url' => '#contact'],
            ] + self::photo('courtyard-hero'),
            [
                'type' => 'content',
                'style' => ['layout' => 'section-content-run-in-story', 'tone' => 'dark'],
                'heading' => 'Drawn from the sofa',
                'body' => "The first sketch was a view through the open doors. A broad pool would have left little room for the tree. Turning the water along the wall gave the olive a corner of its own.\n\nSeen from inside, the leaves catch the light just above the reflection of the house.",
            ] + self::photo('courtyard-detail'),
            [
                'type' => 'features',
                'style' => ['layout' => 'section-features-garden-nursery-take-placement-notes'],
                'heading' => 'A palette borrowed from the site',
                'items' => [
                    'Warm clay picks up the colour of the house in the afternoon.',
                    'Silver leaves soften the hard line of the roof.',
                    'A narrow band of blue carries the sky down to the terrace.',
                ],
            ],
            self::inquiry('section-form-property-enquiry-workbench', 'A view of your own',
                'Tell us what you see from your favourite seat.', 'What would you like to bring into view?'),
        ];
    }

    /** @return list<array<string,mixed>> */
    private static function contact(): array
    {
        return [
            [
                'type' => 'hero',
                'style' => ['layout' => 'hero-invitation-running-start'],
                'text_styles' => ['heading' => 'display'],
                'subheading' => 'Contact the studio',
                'heading' => 'What’s beyond your door?',
                'body' => 'A courtyard, a balcony or a patch of lawn. Tell us where you are in the planning and what you’re curious about.',
                'button' => ['label' => 'Send an inquiry', 'url' => '#contact'],
            ] + self::photo('courtyard-detail'),
            self::inquiry('section-form-contact-studio', 'Write to the studio',
                'Start with your neighbourhood and a question. Keep your full street address private.',
                'What would you like to change or find out?'),
            [
                'type' => 'faq',
                'style' => ['layout' => 'section-faq-question-card-grid'],
                'heading' => 'Before getting in touch',
                'entries' => [
                    ['question' => 'Do I need measurements?', 'answer' => 'A rough comparison is helpful. Room for a café table or space for a long lunch gives us a sense of scale.'],
                    ['question' => 'Can I ask about one area?', 'answer' => 'Yes. Tell us about the bed, path or corner you have in mind and how it fits into the rest of the garden.'],
                    ['question' => 'What if I want to do the planting?', 'answer' => 'Say which jobs you’d like to do. A planting plan gives you a guide to follow at your own pace.'],
                    ['question' => 'Does this book a visit?', 'answer' => 'This is an inquiry. Any visit, fee and date would be agreed separately.'],
                ],
            ],
        ];
    }

    /** @return array{image_url:string,image_alt:string} */
    private static function photo(string $file): array
    {
        $url = '/assets/builder-demos/' . $file . '.webp';

        return ['image_url' => $url, 'image_alt' => BuilderLibraryMedia::alternative($url)];
    }

    /** @return array<string,mixed> */
    private static function inquiry(string $layout, string $heading, string $intro, string $hint): array
    {
        return [
            'type' => 'form',
            'style' => ['layout' => $layout],
            'enabled' => true,
            'collect_phone' => false,
            'heading' => $heading,
            'intro' => $intro,
            'message_label' => 'Your note',
            'message_hint' => $hint,
            'submit_label' => 'Send inquiry',
            'success_message' => 'Thank you. Your inquiry has been submitted.',
        ];
    }
}
