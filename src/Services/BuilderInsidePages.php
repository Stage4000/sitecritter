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
    public const STUDIO = [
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

    public const CUSTOMER_GUIDES = [
        'inside-workshops' => [
            'title' => 'Workshops', 'alternative' => 'Flower workshops', 'slug' => '/workshops', 'cover' => 'flowers-detail',
            'description' => 'Walk through a flower class and collect questions before anyone commits.',
            'studio' => 'Flower school', 'accent' => '#8d3249',
        ],
        'inside-orders' => [
            'title' => 'Group orders', 'alternative' => 'Bakery boxes', 'slug' => '/group-orders', 'cover' => 'bakery-hero',
            'description' => 'Help a host plan breakfast and ask about a pickup. No checkout needed.',
            'studio' => 'Neighbourhood bakery', 'accent' => '#933d23',
        ],
        'inside-visit' => [
            'title' => 'First visit', 'alternative' => 'Your first class', 'slug' => '/first-visit', 'cover' => 'pilates-detail',
            'description' => 'Show the Pilates room, explain the first class and answer practical questions.',
            'studio' => 'Pilates studio', 'accent' => '#244887',
        ],
        'inside-trade' => [
            'title' => 'Trade', 'alternative' => 'Trade inquiries', 'slug' => '/trade', 'cover' => 'stoneware-hero',
            'description' => 'Introduce made-to-order ceramics and invite a brief from a shop or restaurant.',
            'studio' => 'Ceramics workshop', 'accent' => '#244079',
        ],
    ];

    public const DESIGNS = self::STUDIO + self::CUSTOMER_GUIDES;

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
        return [
            'id' => 0,
            'template_name' => ($design['studio'] ?? 'Garden studio') . ' · ' . $design['title'],
            'title' => self::draftTitle($design['title'], $design['alternative'], $website),
            'slug' => $design['slug'],
            'content' => [
                'version' => BuilderBlockStack::VERSION,
                'theme' => ['accent' => $design['accent'] ?? '#265443'],
                'sections' => self::blocks($key),
            ],
        ];
    }

    /**
     * The editor and first release review compare only these built-in examples.
     * They never read another page to learn the sample text.
     * @return list<array<mixed>>
     */
    public static function blocks(string $key): array
    {
        $sections = match ($key) {
            'inside-about' => self::about(),
            'inside-services' => self::services(),
            'inside-project' => self::project(),
            'inside-contact' => self::contact(),
            'inside-workshops' => self::workshops(),
            'inside-orders' => self::orders(),
            'inside-visit' => self::visit(),
            'inside-trade' => self::trade(),
            default => throw new RuntimeException('That page design is unavailable.'),
        };
        return BuilderBlockStack::parse(json_encode($sections, JSON_THROW_ON_ERROR), [], '');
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

    /** @return list<array<string,mixed>> */
    private static function workshops(): array
    {
        return [
            [
                'type' => 'hero',
                'style' => ['layout' => 'hero-picture-caption-opening'],
                'subheading' => 'An evening at the flower bench',
                'heading' => 'A handful of spring',
                'body' => 'Learn to spiral stems in one hand, tie a ribbon with the other and take a little of the garden home.',
                'button' => ['label' => 'Ask about the next class', 'url' => '#contact'],
            ] + self::photo('flowers-detail'),
            [
                'type' => 'facts',
                'style' => ['layout' => 'section-facts-workshop-evening-clockboard', 'tone' => 'tint'],
                'heading' => 'How the evening unfolds',
                'facts' => [
                    ['label' => 'Meet at the stem bar and choose a palette', 'value' => '6:00 pm'],
                    ['label' => 'Watch the first spiral, then try it yourself', 'value' => '6:20 pm'],
                    ['label' => 'Tie, wrap and photograph your bouquet', 'value' => '7:30 pm'],
                ],
            ],
            [
                'type' => 'content',
                'style' => ['layout' => 'section-content-workshop-picture-interlude', 'spacing' => 'roomy'],
                'heading' => 'One colour to begin',
                'body' => "Start with the coral of a poppy. Hold it against a pale rose, then try a dark ranunculus. Notice which pairing makes the coral sing.\n\nThe stems at the bench follow the season. The exercise works with whatever is in the buckets.",
            ] + self::photo('flowers-hero'),
            self::inquiry('section-form-workshop-access-request-mat', 'Join us at the bench',
                'Ask about dates, materials, access or a private class. A message does not reserve a place.',
                'Which evenings work for you, and how many people would like to come?') + [
                    'choice' => [
                        'label' => 'What interests you?',
                        'options' => ['An open class', 'A private group', 'A gift for someone'],
                        'required' => false,
                    ],
                ],
        ];
    }

    /** @return list<array<string,mixed>> */
    private static function orders(): array
    {
        return [
            [
                'type' => 'hero',
                'style' => ['layout' => 'hero-table-medallion-masthead', 'tone' => 'dark'],
                'subheading' => 'Breakfast for a crowd',
                'heading' => 'Pass the pastry box.',
                'body' => 'A team breakfast, a morning after the wedding or a long table of neighbours. Start with how many people you want to feed.',
                'button' => ['label' => 'Plan a pickup', 'url' => '#contact'],
            ] + self::photo('bakery-hero'),
            [
                'type' => 'cards',
                'style' => ['layout' => 'section-cards-market-kitchen-order-two-level-plates'],
                'heading' => 'What goes on the table?',
                'items' => [
                    [
                        'heading' => 'A basket to share',
                        'body' => 'Thick slices of country sourdough for a slow start. Ask for whole loaves if you prefer to cut them at the table.',
                    ] + self::photo('bakery-detail'),
                    [
                        'heading' => 'Something for each plate',
                        'body' => 'Individual pastries filled with custard and seasonal fruit. Tell us how many seats to plan for.',
                    ] + self::photo('bakery-hero'),
                ],
            ],
            [
                'type' => 'features',
                'style' => ['layout' => 'section-features-shared-kitchen-preparation-plates', 'tone' => 'tint'],
                'heading' => 'Before you send a note',
                'items' => [
                    'Pick a day and a rough collection time.',
                    'Count the places at the table, including the hosts.',
                    'Ask about ingredients and preparation before deciding.',
                ],
            ],
            self::inquiry('section-form-special-order-ruled-request', 'Tell us about breakfast',
                'Ask about availability, the total price and a collection time. Your request does not place an order.',
                'What day, what time and how many people?') + [
                    'choice' => [
                        'label' => 'What should we plan for?',
                        'options' => ['Bread', 'Pastries', 'A mix of both'],
                        'required' => false,
                    ],
                ],
        ];
    }

    /** @return list<array<string,mixed>> */
    private static function visit(): array
    {
        return [
            [
                'type' => 'hero',
                'style' => ['layout' => 'hero-practical-scene-note'],
                'subheading' => 'Your first Pilates class',
                'heading' => 'Find your mat.',
                'body' => 'A row of blue mats, light from the tall windows and a quiet moment to settle in. Here’s a look around before you arrive.',
                'button' => ['label' => 'Ask a question', 'url' => '#contact'],
            ] + self::photo('pilates-detail'),
            [
                'type' => 'content',
                'style' => ['layout' => 'section-content-movement-studio-first-class-room-intro', 'tone' => 'tint'],
                'heading' => 'From the front row',
                'body' => "Choose a spot where you can see the teacher. There’s a little space between the mats for an arm to reach out to either side.\n\nIf a cue is unfamiliar, pause and watch the movement once before joining in.",
            ] + self::photo('pilates-hero'),
            [
                'type' => 'faq',
                'style' => ['layout' => 'section-faq-movement-class-first-visit-prep-questions'],
                'heading' => 'Packing your bag',
                'entries' => [
                    ['question' => 'Do I need my own mat?', 'answer' => 'Check what’s provided for your class before you travel. If you have a favourite mat, ask about bringing it along.'],
                    ['question' => 'What should I wear?', 'answer' => 'Choose something you can sit, reach and move in. Check the class notes for any sock requirements.'],
                    ['question' => 'How do I find the room?', 'answer' => 'Ask for the entrance nearest the studio or for details of the route from the street to the mat.'],
                ],
            ],
            self::inquiry('section-form-movement-studio-class-enquiry-pane', 'Before you arrive',
                'Ask about the timetable, equipment or getting into the building. Please leave private health details out of this form.',
                'Which class are you considering and what would you like to know?') + [
                    'choice' => [
                        'label' => 'What can we help with?',
                        'options' => ['Choosing a class', 'What to bring', 'Finding the room'],
                        'required' => false,
                    ],
                ],
        ];
    }

    /** @return list<array<string,mixed>> */
    private static function trade(): array
    {
        return [
            [
                'type' => 'hero',
                'style' => ['layout' => 'hero-product-stage'],
                'subheading' => 'Stoneware for shops and kitchens',
                'heading' => 'From wheel to shelf',
                'body' => 'A jug for every table, a stack of bowls for the pass or a small run for a shop window. Start with one piece and the place it will live.',
                'button' => ['label' => 'Share a trade brief', 'url' => '#contact'],
            ] + self::photo('stoneware-hero'),
            [
                'type' => 'process',
                'style' => ['layout' => 'section-process-makers-market-foldout', 'tone' => 'dark'],
                'heading' => 'Building a run',
                'steps' => [
                    ['heading' => 'Name the piece', 'body' => 'Send a rough size, a quantity and a sketch in words of how you’ll use it.'],
                    ['heading' => 'Agree on a sample', 'body' => 'Discuss glaze, dimensions and the cost of a trial piece before committing to a batch.'],
                    ['heading' => 'Set the kiln schedule', 'body' => 'Confirm the finish, total price and delivery window together before making begins.'],
                ],
            ],
            [
                'type' => 'content',
                'style' => ['layout' => 'section-content-maker-materials-captioned-register', 'spacing' => 'roomy'],
                'heading' => 'The curve of the rim',
                'body' => "The last pass of a thumb gives each bowl its edge. One lip turns out a little more than its neighbour.\n\nIf the pieces need to stack on a particular shelf, include the clear height and depth in your brief.",
            ] + self::photo('stoneware-detail'),
            self::inquiry('section-form-print-project-first-quote-reading-lane', 'A brief for the potter',
                'Tell us what you have in mind. A quote, sample or production slot needs a separate agreement.',
                'Which pieces, how many, and when would you need them?') + [
                    'choice' => [
                        'label' => 'Where will the pieces go?',
                        'options' => ['Shop', 'Restaurant or café', 'Another space'],
                        'required' => false,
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
