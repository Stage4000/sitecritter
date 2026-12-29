<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use PDO;
use RuntimeException;

class TemplateService
{
    public function __construct(private readonly Application $app)
    {
    }

    /**
     * Only active template metadata belongs in the first-page chooser.
     * @return list<array{id:int,name:string,template_id:int,page_count:int,outline:string}>
     */
    public function homepageChoices(): array
    {
        $rows = $this->app->db()->query(
            'SELECT tp.id, t.name, tp.template_id, tp.title, tp.is_homepage
             FROM template_pages tp JOIN templates t ON t.id = tp.template_id
             WHERE t.is_active = 1 ORDER BY t.name, t.id, tp.is_homepage DESC, tp.sort_order, tp.id'
        )->fetchAll(PDO::FETCH_ASSOC);

        $titles = [];
        foreach ($rows as $row) {
            $titles[(int) $row['template_id']][] = (string) $row['title'];
        }

        $choices = [];
        foreach ($rows as $row) {
            if ((int) $row['is_homepage'] !== 1) {
                continue;
            }
            $id = (int) $row['template_id'];
            $pages = $titles[$id];
            $outline = implode(' · ', array_slice($pages, 0, 3));
            $choices[] = [
                'id' => (int) $row['id'], 'name' => (string) $row['name'], 'template_id' => $id,
                'page_count' => count($pages),
                'outline' => count($pages) > 3 ? $outline . ' + ' . (count($pages) - 3) . ' more' : $outline,
            ];
        }

        return $choices;
    }

    /**
     * @return array<mixed>
     */
    public function activeTemplates(): array
    {
        $statement = $this->app->db()->query(
            'SELECT *
             FROM templates
             WHERE is_active = 1
             ORDER BY category ASC, name ASC'
        );

        $templates = $statement->fetchAll(PDO::FETCH_ASSOC);

        foreach ($templates as &$template) {
            $template['theme'] = self::savedJsonArray($template['theme_json'] ?? null);
        }
        unset($template);

        return $templates;
    }

    /**
     * @return array<mixed>
     */
    public function activeTemplatePageOptions(): array
    {
        $statement = $this->app->db()->query(
            'SELECT
                tp.id AS page_id,
                tp.template_id,
                tp.title AS page_title,
                tp.slug AS page_slug,
                tp.is_homepage,
                tp.sort_order,
                t.name AS template_name,
                t.category AS template_category,
                t.description AS template_description,
                t.theme_json AS template_theme_json
             FROM template_pages tp
             INNER JOIN templates t ON t.id = tp.template_id
             WHERE t.is_active = 1
             ORDER BY t.category ASC, t.name ASC, tp.is_homepage DESC, tp.sort_order ASC, tp.id ASC'
        );

        $options = $statement->fetchAll(PDO::FETCH_ASSOC);

        foreach ($options as &$option) {
            $theme = self::savedJsonArray($option['template_theme_json'] ?? null);
            $option['template_accent'] = is_string($theme['accent'] ?? null) ? $theme['accent'] : '#0d6efd';
        }
        unset($option);

        return $options;
    }

    /**
     * @return array<mixed>
     */
    public function activeTemplatePage(int $templatePageId): ?array
    {
        $statement = $this->app->db()->pdo()->prepare(
            'SELECT
                tp.*,
                t.name AS template_name,
                t.category AS template_category,
                t.description AS template_description,
                t.theme_json AS template_theme_json
             FROM template_pages tp
             INNER JOIN templates t ON t.id = tp.template_id
             WHERE tp.id = :id
               AND t.is_active = 1
             LIMIT 1'
        );
        $statement->execute(['id' => $templatePageId]);
        $page = $statement->fetch(PDO::FETCH_ASSOC);

        if ($page === false) {
            return null;
        }

        $page['content'] = self::savedJsonArray($page['content_json'] ?? null);
        $page['template_theme'] = self::savedJsonArray($page['template_theme_json'] ?? null);

        return $page;
    }

    /**
     * @return array<mixed>
     */
    public function adminTemplates(): array
    {
        $statement = $this->app->db()->query(
            'SELECT t.*, COUNT(tp.id) AS page_count
             FROM templates t
             LEFT JOIN template_pages tp ON tp.template_id = t.id
             GROUP BY t.id
             ORDER BY t.id DESC'
        );

        $templates = $statement->fetchAll(PDO::FETCH_ASSOC);

        foreach ($templates as &$template) {
            $template['theme'] = self::savedJsonArray($template['theme_json'] ?? null);
        }
        unset($template);

        return $templates;
    }

    /**
     * @param array<mixed> $input
     */
    public function createTemplate(array $input, ?int $actorUserId): int
    {
        $name = trim((string) ($input['name'] ?? ''));
        $category = trim((string) ($input['category'] ?? ''));
        $description = trim((string) ($input['description'] ?? ''));
        $accent = trim((string) ($input['accent_color'] ?? '#0d6efd')) ?: '#0d6efd';

        if ($name === '' || $category === '') {
            throw new RuntimeException('Template name and category are required.');
        }

        $pages = $this->parseTemplatePages((string) ($input['template_pages_json'] ?? ''));

        if (!$pages) {
            throw new RuntimeException('Provide at least one template page definition.');
        }

        $pdo = $this->app->db()->pdo();
        $pdo->beginTransaction();

        try {
            $insertTemplate = $pdo->prepare(
                'INSERT INTO templates (name, category, description, theme_json, is_active, created_at, updated_at)
                 VALUES (:name, :category, :description, :theme_json, :is_active, NOW(), NOW())'
            );
            $insertTemplate->execute([
                'name' => $name,
                'category' => $category,
                'description' => $description ?: null,
                'theme_json' => json_encode(['accent' => $accent], JSON_THROW_ON_ERROR),
                'is_active' => !empty($input['is_active']) ? 1 : 0,
            ]);

            $templateId = (int) $pdo->lastInsertId();

            $insertPage = $pdo->prepare(
                'INSERT INTO template_pages
                    (template_id, title, slug, seo_title, seo_description, is_homepage, sort_order, content_json, created_at, updated_at)
                 VALUES
                    (:template_id, :title, :slug, :seo_title, :seo_description, :is_homepage, :sort_order, :content_json, NOW(), NOW())'
            );

            foreach ($pages as $index => $page) {
                $insertPage->execute([
                    'template_id' => $templateId,
                    'title' => $page['title'],
                    'slug' => $page['slug'],
                    'seo_title' => $page['seo_title'] ?? $page['title'],
                    'seo_description' => $page['seo_description'] ?? null,
                    'is_homepage' => !empty($page['is_homepage']) ? 1 : 0,
                    'sort_order' => $index,
                    'content_json' => json_encode($page['content'], JSON_THROW_ON_ERROR),
                ]);
            }

            $this->app->audit()->log($actorUserId, 'template.created', 'template', $templateId, [
                'name' => $name,
                'page_count' => count($pages),
            ]);

            $pdo->commit();
        } catch (\Throwable $throwable) {
            $pdo->rollBack();
            throw $throwable;
        }

        return $templateId;
    }

    /**
     * @return array<mixed>
     */
    public function templateWithPages(int $templateId, bool $forReplacement = false): ?array
    {
        $statement = $this->app->db()->pdo()->prepare(
            'SELECT * FROM templates WHERE id = :id LIMIT 1'
        );
        $statement->execute(['id' => $templateId]);
        $template = $statement->fetch(PDO::FETCH_ASSOC);

        if ($template === false) {
            return null;
        }

        $pages = $this->app->db()->pdo()->prepare(
            'SELECT *
             FROM template_pages
             WHERE template_id = :template_id
             ORDER BY is_homepage DESC, sort_order ASC, id ASC'
        );
        $pages->execute(['template_id' => $templateId]);
        $template['pages'] = $pages->fetchAll(PDO::FETCH_ASSOC);
        $theme = self::decodeSavedJsonArray($template['theme_json'] ?? null);
        $template['theme'] = $forReplacement ? $theme : ($theme ?? []);

        foreach ($template['pages'] as &$page) {
            $content = self::decodeSavedJsonArray($page['content_json'] ?? null);
            $page['content'] = $forReplacement ? $content : ($content ?? []);
        }
        unset($page);

        return $template;
    }

    /** @return array<mixed> */
    private static function savedJsonArray(mixed $raw): array
    {
        return self::decodeSavedJsonArray($raw) ?? [];
    }

    /** @return array<mixed>|null */
    private static function decodeSavedJsonArray(mixed $raw): ?array
    {
        if (!is_string($raw) || $raw === '') {
            return null;
        }

        /** @var mixed $decoded */
        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : null;
    }

    public function seedDefaults(): void
    {
        $count = (int) $this->app->db()->query('SELECT COUNT(*) FROM templates')->fetchColumn();

        if ($count > 0) {
            return;
        }

        $this->createTemplate([
            'name' => 'Local Services Starter',
            'category' => 'local service businesses',
            'description' => 'Single business homepage plus about and contact pages.',
            'accent_color' => '#0d6efd',
            'is_active' => 1,
            'template_pages_json' => json_encode([
                [
                    'title' => 'Home',
                    'slug' => '/',
                    'is_homepage' => true,
                    'content' => [
                        'version' => 1,
                        'theme' => ['accent' => '#0d6efd'],
                        'sections' => [
                            [
                                'type' => 'hero',
                                'heading' => 'Trusted local service for your business',
                                'subheading' => 'Simple messaging built for fast launches.',
                                'body' => 'Use this page to introduce the business, build trust, and drive calls or form submissions.',
                                'button' => ['label' => 'Request a quote', 'url' => '#contact'],
                            ],
                            [
                                'type' => 'content',
                                'heading' => 'Why customers choose us',
                                'body' => 'Add your differentiators, service area, and proof points here.',
                            ],
                            [
                                'type' => 'features',
                                'heading' => 'Core benefits',
                                'items' => ['Fast response', 'Clear pricing', 'Local expertise'],
                            ],
                        ],
                    ],
                ],
                [
                    'title' => 'About',
                    'slug' => '/about',
                    'is_homepage' => false,
                    'content' => [
                        'version' => 1,
                        'theme' => ['accent' => '#0d6efd'],
                        'sections' => [
                            [
                                'type' => 'hero',
                                'heading' => 'About our business',
                                'subheading' => 'Tell the story behind the company.',
                                'body' => 'Explain your background, process, and what clients can expect.',
                                'button' => ['label' => 'Contact us', 'url' => '/contact'],
                            ],
                            [
                                'type' => 'content',
                                'heading' => 'Our approach',
                                'body' => 'Describe how you work and what makes the experience better for customers.',
                            ],
                            [
                                'type' => 'features',
                                'heading' => 'What matters most',
                                'items' => ['Reliability', 'Communication', 'Quality'],
                            ],
                        ],
                    ],
                ],
                [
                    'title' => 'Contact',
                    'slug' => '/contact',
                    'is_homepage' => false,
                    'content' => [
                        'version' => 1,
                        'theme' => ['accent' => '#0d6efd'],
                        'sections' => [
                            [
                                'type' => 'hero',
                                'heading' => 'Get in touch',
                                'subheading' => 'Make it easy for visitors to take the next step.',
                                'body' => 'Add phone, email, business hours, and a simple contact invitation.',
                                'button' => ['label' => 'Call now', 'url' => 'tel:+15555555555'],
                            ],
                            [
                                'type' => 'content',
                                'heading' => 'Contact details',
                                'body' => 'List the best ways to reach the business.',
                            ],
                            [
                                'type' => 'features',
                                'heading' => 'Helpful details',
                                'items' => ['Phone support', 'Email replies', 'Service-area coverage'],
                            ],
                        ],
                    ],
                ],
            ], JSON_THROW_ON_ERROR),
        ], null);

        $this->createTemplate([
            'name' => 'Nonprofit Storytelling',
            'category' => 'nonprofits',
            'description' => 'Mission-driven starter template with impact-oriented messaging.',
            'accent_color' => '#198754',
            'is_active' => 1,
            'template_pages_json' => json_encode([
                [
                    'title' => 'Home',
                    'slug' => '/',
                    'is_homepage' => true,
                    'content' => [
                        'version' => 1,
                        'theme' => ['accent' => '#198754'],
                        'sections' => [
                            [
                                'type' => 'hero',
                                'heading' => 'Support a mission that matters',
                                'subheading' => 'Lead with impact and clarity.',
                                'body' => 'Use this area to explain the cause and invite visitors to learn more or donate.',
                                'button' => ['label' => 'Get involved', 'url' => '/about'],
                            ],
                            [
                                'type' => 'content',
                                'heading' => 'Our impact',
                                'body' => 'Describe the measurable work your organization is doing.',
                            ],
                            [
                                'type' => 'features',
                                'heading' => 'Ways to help',
                                'items' => ['Donate', 'Volunteer', 'Share the mission'],
                            ],
                        ],
                    ],
                ],
                [
                    'title' => 'About',
                    'slug' => '/about',
                    'is_homepage' => false,
                    'content' => [
                        'version' => 1,
                        'theme' => ['accent' => '#198754'],
                        'sections' => [
                            [
                                'type' => 'hero',
                                'heading' => 'Why we exist',
                                'subheading' => 'Explain the mission and the need.',
                                'body' => 'Provide background, vision, and leadership context.',
                                'button' => ['label' => 'Join us', 'url' => '/contact'],
                            ],
                            [
                                'type' => 'content',
                                'heading' => 'What we do',
                                'body' => 'Outline programs, services, or advocacy work.',
                            ],
                            [
                                'type' => 'features',
                                'heading' => 'What guides us',
                                'items' => ['Mission', 'Community', 'Stewardship'],
                            ],
                        ],
                    ],
                ],
            ], JSON_THROW_ON_ERROR),
        ], null);

        $this->createTemplate([
            'name' => 'Restaurant and Cafe Launch',
            'category' => 'restaurants and cafes',
            'description' => 'Launch-ready template for restaurants, cafes, and food concepts.',
            'accent_color' => '#dc6b24',
            'is_active' => 1,
            'template_pages_json' => json_encode([
                [
                    'title' => 'Home',
                    'slug' => '/',
                    'is_homepage' => true,
                    'content' => [
                        'version' => 1,
                        'theme' => ['accent' => '#dc6b24'],
                        'sections' => [
                            [
                                'type' => 'hero',
                                'heading' => 'Neighborhood dining with seasonal flavors',
                                'subheading' => 'Welcome guests with a clear promise and fast booking path.',
                                'body' => 'Use this homepage to spotlight your cuisine, hours, and what makes your dining experience memorable.',
                                'button' => ['label' => 'Book a table', 'url' => '/reservations'],
                            ],
                            [
                                'type' => 'content',
                                'heading' => 'Chef-driven menu',
                                'body' => 'Highlight your signature dishes, sourcing, and dining atmosphere in a simple narrative.',
                            ],
                            [
                                'type' => 'features',
                                'heading' => 'Guest favorites',
                                'items' => ['Seasonal menu', 'Weekend brunch', 'Private dining options'],
                            ],
                        ],
                    ],
                ],
                [
                    'title' => 'Menu',
                    'slug' => '/menu',
                    'is_homepage' => false,
                    'content' => [
                        'version' => 1,
                        'theme' => ['accent' => '#dc6b24'],
                        'sections' => [
                            [
                                'type' => 'hero',
                                'heading' => 'Today\'s menu',
                                'subheading' => 'Share the current offerings in an easy-to-scan layout.',
                                'body' => 'Organize starters, mains, and desserts so guests can choose quickly on mobile.',
                                'button' => ['label' => 'Reserve now', 'url' => '/reservations'],
                            ],
                            [
                                'type' => 'features',
                                'heading' => 'Menu sections',
                                'items' => ['Small plates', 'Chef specials', 'Desserts and drinks'],
                            ],
                            [
                                'type' => 'content',
                                'heading' => 'Dietary options',
                                'body' => 'Call out vegetarian, vegan, and gluten-aware dishes with clear labels.',
                            ],
                        ],
                    ],
                ],
                [
                    'title' => 'Reservations',
                    'slug' => '/reservations',
                    'is_homepage' => false,
                    'content' => [
                        'version' => 1,
                        'theme' => ['accent' => '#dc6b24'],
                        'sections' => [
                            [
                                'type' => 'hero',
                                'heading' => 'Reserve your table',
                                'subheading' => 'Collect booking requests with minimal friction.',
                                'body' => 'Provide reservation policies, availability windows, and group booking details.',
                                'button' => ['label' => 'Call host stand', 'url' => 'tel:+15555550101'],
                            ],
                            [
                                'type' => 'form',
                                'enabled' => true,
                                'heading' => 'Reservation request',
                                'intro' => 'Share your preferred date, party size, and timing.',
                                'submit_label' => 'Send request',
                                'success_message' => 'Thanks. We will confirm your reservation shortly.',
                            ],
                            [
                                'type' => 'content',
                                'heading' => 'Visit details',
                                'body' => 'Include parking info, dress expectations, and any special service notes.',
                            ],
                        ],
                    ],
                ],
            ], JSON_THROW_ON_ERROR),
        ], null);

        $this->createTemplate([
            'name' => 'Freelancer Portfolio Pro',
            'category' => 'consultants and freelancers',
            'description' => 'Focused portfolio template for solo professionals and small studios.',
            'accent_color' => '#2563eb',
            'is_active' => 1,
            'template_pages_json' => json_encode([
                [
                    'title' => 'Home',
                    'slug' => '/',
                    'is_homepage' => true,
                    'content' => [
                        'version' => 1,
                        'theme' => ['accent' => '#2563eb'],
                        'sections' => [
                            [
                                'type' => 'hero',
                                'heading' => 'Design and strategy for growth-stage teams',
                                'subheading' => 'Clarify your specialty and outcomes in one glance.',
                                'body' => 'Position your practice with clear services, proven results, and a focused call to action.',
                                'button' => ['label' => 'View services', 'url' => '/services'],
                            ],
                            [
                                'type' => 'features',
                                'heading' => 'What clients hire me for',
                                'items' => ['Brand strategy', 'Website design', 'Conversion copy'],
                            ],
                            [
                                'type' => 'gallery',
                                'heading' => 'Selected work',
                                'items' => [],
                            ],
                        ],
                    ],
                ],
                [
                    'title' => 'Services',
                    'slug' => '/services',
                    'is_homepage' => false,
                    'content' => [
                        'version' => 1,
                        'theme' => ['accent' => '#2563eb'],
                        'sections' => [
                            [
                                'type' => 'hero',
                                'heading' => 'Services and engagement options',
                                'subheading' => 'Set expectations for scope, timeline, and communication.',
                                'body' => 'Break down offers so potential clients can self-select the right path.',
                                'button' => ['label' => 'Start a project', 'url' => '/contact'],
                            ],
                            [
                                'type' => 'content',
                                'heading' => 'Typical engagement',
                                'body' => 'Describe discovery, delivery phases, and what each milestone includes.',
                            ],
                            [
                                'type' => 'features',
                                'heading' => 'Service tiers',
                                'items' => ['Audit sprint', 'Launch package', 'Ongoing advisory'],
                            ],
                        ],
                    ],
                ],
                [
                    'title' => 'Contact',
                    'slug' => '/contact',
                    'is_homepage' => false,
                    'content' => [
                        'version' => 1,
                        'theme' => ['accent' => '#2563eb'],
                        'sections' => [
                            [
                                'type' => 'hero',
                                'heading' => 'Let\'s discuss your project',
                                'subheading' => 'Make project intake easy on desktop and mobile.',
                                'body' => 'Invite leads to share goals, timeline, and budget in a short form.',
                                'button' => ['label' => 'Email directly', 'url' => 'mailto:hello@example.com'],
                            ],
                            [
                                'type' => 'form',
                                'enabled' => true,
                                'heading' => 'Project inquiry',
                                'intro' => 'Share your goals and I will follow up within one business day.',
                                'submit_label' => 'Send inquiry',
                                'success_message' => 'Thanks. Your project details were received.',
                            ],
                        ],
                    ],
                ],
            ], JSON_THROW_ON_ERROR),
        ], null);

        $this->createTemplate([
            'name' => 'Real Estate Listing Starter',
            'category' => 'real estate',
            'description' => 'Template for brokerages and agents featuring listings and inquiry flow.',
            'accent_color' => '#0ea5a4',
            'is_active' => 1,
            'template_pages_json' => json_encode([
                [
                    'title' => 'Home',
                    'slug' => '/',
                    'is_homepage' => true,
                    'content' => [
                        'version' => 1,
                        'theme' => ['accent' => '#0ea5a4'],
                        'sections' => [
                            [
                                'type' => 'hero',
                                'heading' => 'Find your next home with local market experts',
                                'subheading' => 'Lead with trust, neighborhood knowledge, and active listings.',
                                'body' => 'Introduce your team, coverage area, and client outcomes with clear next steps.',
                                'button' => ['label' => 'Browse listings', 'url' => '/properties'],
                            ],
                            [
                                'type' => 'features',
                                'heading' => 'Why buyers choose us',
                                'items' => ['Neighborhood expertise', 'Data-backed pricing', 'Negotiation support'],
                            ],
                        ],
                    ],
                ],
                [
                    'title' => 'Properties',
                    'slug' => '/properties',
                    'is_homepage' => false,
                    'content' => [
                        'version' => 1,
                        'theme' => ['accent' => '#0ea5a4'],
                        'sections' => [
                            [
                                'type' => 'hero',
                                'heading' => 'Featured properties',
                                'subheading' => 'Display active listings and simplify property inquiries.',
                                'body' => 'Use gallery slots for listing photos and summarize key property details.',
                                'button' => ['label' => 'Schedule showing', 'url' => '/contact'],
                            ],
                            [
                                'type' => 'gallery',
                                'heading' => 'Listing gallery',
                                'items' => [],
                            ],
                            [
                                'type' => 'content',
                                'heading' => 'Property details',
                                'body' => 'Highlight price ranges, neighborhoods, and buyer timelines.',
                            ],
                        ],
                    ],
                ],
                [
                    'title' => 'Agents',
                    'slug' => '/agents',
                    'is_homepage' => false,
                    'content' => [
                        'version' => 1,
                        'theme' => ['accent' => '#0ea5a4'],
                        'sections' => [
                            [
                                'type' => 'hero',
                                'heading' => 'Meet the agents',
                                'subheading' => 'Share credentials, specialties, and market coverage.',
                                'body' => 'Build trust with bios, certifications, and recent closing highlights.',
                                'button' => ['label' => 'Contact an agent', 'url' => '/contact'],
                            ],
                            [
                                'type' => 'features',
                                'heading' => 'Team strengths',
                                'items' => ['Buyer representation', 'Seller marketing', 'Relocation services'],
                            ],
                        ],
                    ],
                ],
                [
                    'title' => 'Contact',
                    'slug' => '/contact',
                    'is_homepage' => false,
                    'content' => [
                        'version' => 1,
                        'theme' => ['accent' => '#0ea5a4'],
                        'sections' => [
                            [
                                'type' => 'hero',
                                'heading' => 'Start your home search',
                                'subheading' => 'Capture contact details and preferences quickly.',
                                'body' => 'Collect location interests, budget range, and preferred move timeline.',
                                'button' => ['label' => 'Call office', 'url' => 'tel:+15555550123'],
                            ],
                            [
                                'type' => 'form',
                                'enabled' => true,
                                'heading' => 'Buyer inquiry form',
                                'intro' => 'Tell us what you are looking for and we will send matching options.',
                                'submit_label' => 'Request callback',
                                'success_message' => 'Thanks. An agent will reach out shortly.',
                            ],
                        ],
                    ],
                ],
            ], JSON_THROW_ON_ERROR),
        ], null);

        $this->createTemplate([
            'name' => 'Fitness Studio Membership',
            'category' => 'fitness and wellness',
            'description' => 'Conversion-focused template for coaches, gyms, and training studios.',
            'accent_color' => '#16a34a',
            'is_active' => 1,
            'template_pages_json' => json_encode([
                [
                    'title' => 'Home',
                    'slug' => '/',
                    'is_homepage' => true,
                    'content' => [
                        'version' => 1,
                        'theme' => ['accent' => '#16a34a'],
                        'sections' => [
                            [
                                'type' => 'hero',
                                'heading' => 'Train with coaches who keep you accountable',
                                'subheading' => 'Position your studio around clear outcomes and schedule flexibility.',
                                'body' => 'Use this page to introduce your coaching style and membership options.',
                                'button' => ['label' => 'View classes', 'url' => '/classes'],
                            ],
                            [
                                'type' => 'features',
                                'heading' => 'Member benefits',
                                'items' => ['Small-group training', 'Progress tracking', 'Nutrition guidance'],
                            ],
                        ],
                    ],
                ],
                [
                    'title' => 'Classes',
                    'slug' => '/classes',
                    'is_homepage' => false,
                    'content' => [
                        'version' => 1,
                        'theme' => ['accent' => '#16a34a'],
                        'sections' => [
                            [
                                'type' => 'hero',
                                'heading' => 'Class lineup and schedule',
                                'subheading' => 'Make class types and intensity levels easy to understand.',
                                'body' => 'Summarize each program, session duration, and beginner recommendations.',
                                'button' => ['label' => 'Start membership', 'url' => '/membership'],
                            ],
                            [
                                'type' => 'content',
                                'heading' => 'Weekly schedule',
                                'body' => 'Share key time blocks and any booking requirements for peak hours.',
                            ],
                            [
                                'type' => 'features',
                                'heading' => 'Popular classes',
                                'items' => ['Strength fundamentals', 'Conditioning circuit', 'Mobility recovery'],
                            ],
                        ],
                    ],
                ],
                [
                    'title' => 'Membership',
                    'slug' => '/membership',
                    'is_homepage' => false,
                    'content' => [
                        'version' => 1,
                        'theme' => ['accent' => '#16a34a'],
                        'sections' => [
                            [
                                'type' => 'hero',
                                'heading' => 'Choose your membership plan',
                                'subheading' => 'Guide prospects to the right plan with simple comparisons.',
                                'body' => 'Explain monthly pricing, session limits, and onboarding options.',
                                'button' => ['label' => 'Book intro call', 'url' => '/contact'],
                            ],
                            [
                                'type' => 'features',
                                'heading' => 'Plan options',
                                'items' => ['Starter access', 'Unlimited training', 'Hybrid coaching'],
                            ],
                        ],
                    ],
                ],
            ], JSON_THROW_ON_ERROR),
        ], null);

        $this->createTemplate([
            'name' => 'Community Event and Workshop',
            'category' => 'events and education',
            'description' => 'A practical event overview, session schedule, and attendance inquiry. No ticket checkout or reservation promise.',
            'accent_color' => '#7c3aed',
            'is_active' => 1,
            'template_pages_json' => json_encode([
                [
                    'title' => 'Home', 'slug' => '/', 'is_homepage' => true,
                    'content' => ['version' => 1, 'theme' => ['accent' => '#7c3aed'], 'sections' => [
                        ['type' => 'hero', 'heading' => 'Make something together',
                            'subheading' => 'A welcoming day of hands-on learning and local connections.',
                            'body' => 'Replace this starter copy with your event name, confirmed date, venue, and who the event is for. Publish only confirmed arrangements.',
                            'button' => ['label' => 'Explore the schedule', 'url' => '/schedule']],
                        ['type' => 'features', 'heading' => 'What to expect',
                            'items' => ['Short talks with time for questions', 'Small-group practical sessions', 'Space to meet other learners']],
                        ['type' => 'content', 'heading' => 'Before you make plans',
                            'body' => 'Add the venue address, transport options, accessibility information, and the date on which details were last confirmed. Contact the organizer before arranging travel.'],
                    ]],
                ],
                [
                    'title' => 'Schedule', 'slug' => '/schedule', 'is_homepage' => false,
                    'content' => ['version' => 1, 'theme' => ['accent' => '#7c3aed'], 'sections' => [
                        ['type' => 'hero', 'heading' => 'Plan your day',
                            'subheading' => 'A sample running order to replace with confirmed sessions.',
                            'body' => 'List session times, facilitators, locations, experience levels, and any materials to bring. Mark changes clearly.',
                            'button' => ['label' => 'Ask about attending', 'url' => '/attend']],
                        ['type' => 'features', 'heading' => 'Sample session blocks',
                            'items' => ['Welcome and introductions', 'Guided workshop and practical exercises', 'Questions, shared learning, and next steps']],
                        ['type' => 'content', 'heading' => 'Choose a session that suits you',
                            'body' => 'Explain any prerequisites, age guidance, capacity limits, break times, and quiet-space options. Do not imply a place is reserved by viewing this schedule.'],
                    ]],
                ],
                [
                    'title' => 'Attend', 'slug' => '/attend', 'is_homepage' => false,
                    'content' => ['version' => 1, 'theme' => ['accent' => '#7c3aed'], 'sections' => [
                        ['type' => 'hero', 'heading' => 'Start with a question',
                            'subheading' => 'Check practical details with the organizer before committing.',
                            'body' => 'Describe any attendance fees, cancellation terms, access needs, and how confirmed places are issued. This inquiry form does not sell tickets or reserve a place.',
                            'button' => ['label' => 'Send an attendance inquiry', 'url' => '#contact']],
                        ['type' => 'form', 'enabled' => true, 'heading' => 'Attendance inquiry',
                            'intro' => 'Tell us which sessions interest you and ask about access or availability. Do not include payment details or sensitive personal information.',
                            'submit_label' => 'Send inquiry',
                            'success_message' => 'Your inquiry was recorded. A place is not reserved; wait for confirmation from the organizer.'],
                    ]],
                ],
            ], JSON_THROW_ON_ERROR),
        ], null);

        $this->createTemplate([
            'name' => 'Product Launch and Early Access',
            'category' => 'products and startups',
            'description' => 'An honest product introduction, capabilities page, and early-access interest form without checkout or automatic enrollment.',
            'accent_color' => '#0891b2',
            'is_active' => 1,
            'template_pages_json' => json_encode([
                [
                    'title' => 'Home', 'slug' => '/', 'is_homepage' => true,
                    'content' => ['version' => 1, 'theme' => ['accent' => '#0891b2'], 'sections' => [
                        ['type' => 'hero', 'heading' => 'A clearer way to solve your everyday problem',
                            'subheading' => 'Introduce your product with one specific benefit.',
                            'body' => 'Replace this copy with the problem you address, the people you serve, and the product stage today. Separate available capabilities from planned work.',
                            'button' => ['label' => 'See what it does', 'url' => '/product']],
                        ['type' => 'features', 'heading' => 'Build confidence with specifics',
                            'items' => ['Explain one useful workflow', 'Show the setup and prerequisites', 'State current limits and support options']],
                        ['type' => 'content', 'heading' => 'A straightforward introduction',
                            'body' => 'Use verified examples or your own product screenshots when ready. Avoid invented customer endorsements, usage numbers, or guarantees.'],
                    ]],
                ],
                [
                    'title' => 'Product', 'slug' => '/product', 'is_homepage' => false,
                    'content' => ['version' => 1, 'theme' => ['accent' => '#0891b2'], 'sections' => [
                        ['type' => 'hero', 'heading' => 'Understand the product before you join',
                            'subheading' => 'Explain the workflow, current scope, and practical requirements.',
                            'body' => 'Describe what users can do today, supported environments, and any manual steps. Label roadmap ideas as planned rather than available.',
                            'button' => ['label' => 'Ask about early access', 'url' => '/early-access']],
                        ['type' => 'features', 'heading' => 'What to explain',
                            'items' => ['The input users provide and the result they receive', 'Any integration, setup, or data export requirements', 'Known limitations and how to request help']],
                        ['type' => 'content', 'heading' => 'Pricing and availability',
                            'body' => 'State confirmed pricing and access terms here when approved. This starter site does not collect payment, start a subscription, or promise a launch date.'],
                    ]],
                ],
                [
                    'title' => 'Early access', 'slug' => '/early-access', 'is_homepage' => false,
                    'content' => ['version' => 1, 'theme' => ['accent' => '#0891b2'], 'sections' => [
                        ['type' => 'hero', 'heading' => 'Tell us what you would like to try',
                            'subheading' => 'An interest inquiry, not an account or subscription.',
                            'body' => 'Explain how inquiries are handled and when people can expect a response. Provide a privacy notice and confirmed contact details before publication.',
                            'button' => ['label' => 'Send an interest inquiry', 'url' => '#contact']],
                        ['type' => 'form', 'enabled' => true, 'heading' => 'Early-access inquiry',
                            'intro' => 'Describe your use case and the questions you have. Do not send passwords, payment details, or confidential business data.',
                            'submit_label' => 'Send interest',
                            'success_message' => 'Your interest was recorded. No account, subscription, or access entitlement has been created.'],
                    ]],
                ],
            ], JSON_THROW_ON_ERROR),
        ], null);
        $this->createTemplate([
            'name' => 'Independent Bookshop and Reading Room',
            'category' => 'retail and culture',
            'description' => 'Staff reading picks, a browsable shelves guide, and a visit inquiry. No inventory claims, checkout, or automatic book reservations.',
            'accent_color' => '#9a3412',
            'is_active' => 1,
            'template_pages_json' => json_encode([
                [
                    'title' => 'Home', 'slug' => '/', 'is_homepage' => true,
                    'content' => ['version' => 1, 'theme' => ['accent' => '#9a3412'], 'sections' => [
                        ['type' => 'hero', 'heading' => 'Find your next good read',
                            'subheading' => 'A slower browse. A thoughtful recommendation. A place for readers.',
                            'body' => 'Sample bookshop starter: replace this introduction with your own story and confirmed opening details before publishing.',
                            'button' => ['label' => 'Explore our shelves', 'url' => '/shelves']],
                        ['type' => 'features', 'heading' => 'Make room for a new discovery',
                            'items' => ['Staff picks with a personal reading note', 'A changing mix of fiction and true stories', 'Books to share across ages and interests']],
                        ['type' => 'content', 'heading' => 'An independent point of view',
                            'body' => 'Introduce the people choosing your books and the kinds of stories you champion. Use your own recommendations, with permission for any quotations or cover images.'],
                    ]],
                ],
                [
                    'title' => 'Shelves', 'slug' => '/shelves', 'is_homepage' => false,
                    'content' => ['version' => 1, 'theme' => ['accent' => '#9a3412'], 'sections' => [
                        ['type' => 'hero', 'heading' => 'Follow your curiosity',
                            'subheading' => 'An editorial guide to the shelves, not a live stock list.',
                            'body' => 'Add current staff recommendations and explain what makes each one interesting. Check availability directly with the shop; this site does not track stock or sell books.',
                            'button' => ['label' => 'Plan a visit or ask a question', 'url' => '/visit']],
                        ['type' => 'features', 'heading' => 'Three ways to browse',
                            'items' => ['For a quiet afternoon: a character-led story', 'For a fresh perspective: history, ideas, and memoir', 'For a shared moment: illustrated books and read-aloud stories']],
                        ['type' => 'content', 'heading' => 'Looking for a particular title?',
                            'body' => 'Use the visit inquiry to ask about a title or edition. A request is not a reservation, special order, price quote, or promise that a book is in stock.'],
                    ]],
                ],
                [
                    'title' => 'Visit', 'slug' => '/visit', 'is_homepage' => false,
                    'content' => ['version' => 1, 'theme' => ['accent' => '#9a3412'], 'sections' => [
                        ['type' => 'hero', 'heading' => 'Make yourself at home among the books',
                            'subheading' => 'Check the practical details before setting out.',
                            'body' => 'Replace this sample with confirmed hours, address, step-free access, seating, transport, and contact details. Any reading groups or events need their own confirmed arrangements.',
                            'button' => ['label' => 'Ask the bookshop', 'url' => '#contact']],
                        ['type' => 'form', 'enabled' => true, 'heading' => 'Bookshop inquiry',
                            'intro' => 'Ask about a title, visiting, or access. Do not include payment information or sensitive personal details. Add your own privacy and response-time information before publishing.',
                            'submit_label' => 'Send bookshop inquiry',
                            'success_message' => 'Your inquiry was recorded. No book, event place, or order has been reserved or paid for. Wait for a reply from the shop.'],
                    ]],
                ],
            ], JSON_THROW_ON_ERROR),
        ], null);

        $this->createTemplate([
            'name' => 'Pet Sitting and Home Visits',
            'category' => 'pet care',
            'description' => 'A care approach, visit options, and a meet-and-greet inquiry. No automatic bookings, payments, or veterinary claims.',
            'accent_color' => '#0f766e',
            'is_active' => 1,
            'template_pages_json' => json_encode([
                [
                    'title' => 'Home', 'slug' => '/', 'is_homepage' => true,
                    'content' => ['version' => 1, 'theme' => ['accent' => '#0f766e'], 'sections' => [
                        ['type' => 'hero', 'heading' => 'Familiar routines, thoughtful care',
                            'subheading' => 'Introduce a pet-care service built around each household.',
                            'body' => 'Sample pet-care starter: describe the animals you support and your actual service area. Publish only verified experience, qualifications, insurance, and availability.',
                            'button' => ['label' => 'Explore the care approach', 'url' => '/care']],
                        ['type' => 'features', 'heading' => 'Start with the everyday details',
                            'items' => ['Learn the usual food, play, and rest routines', 'Agree the visit scope and update preferences', 'Plan a suitable introduction before any booking']],
                        ['type' => 'content', 'heading' => 'Care starts with a conversation',
                            'body' => 'Explain who provides visits, how suitability is assessed, and what happens if a requested service cannot be offered. Avoid promises of guaranteed availability or outcomes.'],
                    ]],
                ],
                [
                    'title' => 'Care', 'slug' => '/care', 'is_homepage' => false,
                    'content' => ['version' => 1, 'theme' => ['accent' => '#0f766e'], 'sections' => [
                        ['type' => 'hero', 'heading' => 'A clear plan for each visit',
                            'subheading' => 'Describe the services you actually offer, with their limits.',
                            'body' => 'Replace the sample outline with visit durations, supported animals, service boundaries, confirmed pricing, and cancellation terms. Suitability and a written agreement come before a booking.',
                            'button' => ['label' => 'Ask about a meet and greet', 'url' => '/meet']],
                        ['type' => 'features', 'heading' => 'A sample visit outline',
                            'items' => ['Check in and follow the agreed daily routine', 'Refresh the agreed food, water, and living areas', 'Share an update using the agreed contact method']],
                        ['type' => 'content', 'heading' => 'Know the boundaries',
                            'body' => 'This starter does not offer veterinary advice or emergency response. Explain your own escalation process before accepting care; urgent animal-health concerns belong with a veterinary professional.'],
                    ]],
                ],
                [
                    'title' => 'Meet and greet', 'slug' => '/meet', 'is_homepage' => false,
                    'content' => ['version' => 1, 'theme' => ['accent' => '#0f766e'], 'sections' => [
                        ['type' => 'hero', 'heading' => 'See whether we are a good fit',
                            'subheading' => 'An initial inquiry, not a confirmed care arrangement.',
                            'body' => 'Explain how introductions are arranged and when people can expect a response. Dates and care are confirmed separately after suitability, scope, and terms are agreed.',
                            'button' => ['label' => 'Send a care inquiry', 'url' => '#contact']],
                        ['type' => 'form', 'enabled' => true, 'heading' => 'Meet-and-greet inquiry',
                            'intro' => 'Share a general area, animal type, and the kind of visit you need. Do not send keys, access codes, your full address, payment information, or detailed health records in this form.',
                            'submit_label' => 'Send care inquiry',
                            'success_message' => 'Your inquiry was recorded. No visit, booking, payment, or care agreement has been confirmed. Wait for a personal reply.'],
                    ]],
                ],
            ], JSON_THROW_ON_ERROR),
        ], null);

    }

    /**
     * @return array<mixed>
     */
    private function parseTemplatePages(string $json): array
    {
        if (trim($json) === '') {
            return [];
        }

        try {
            $pages = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new RuntimeException('Template pages JSON is invalid.');
        }

        if (!is_array($pages) || $pages === []) {
            return [];
        }

        $hasHomepage = false;

        foreach ($pages as $page) {
            if (!is_array($page) || empty($page['title']) || !array_key_exists('content', $page)) {
                throw new RuntimeException('Each template page must include title and content.');
            }

            if (!empty($page['is_homepage'])) {
                $hasHomepage = true;
            }
        }

        if (!$hasHomepage) {
            $pages[0]['is_homepage'] = true;
            $pages[0]['slug'] = '/';
        }

        foreach ($pages as &$page) {
            $slug = trim((string) ($page['slug'] ?? '/'));
            $slug = '/' . trim($slug, '/');
            $page['slug'] = $slug === '/' ? '/' : $slug;
        }
        unset($page);

        return $pages;
    }
}
