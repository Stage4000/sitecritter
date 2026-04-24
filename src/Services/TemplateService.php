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
            $template['theme'] = $template['theme_json']
                ? json_decode((string) $template['theme_json'], true) ?: []
                : [];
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
            $theme = $option['template_theme_json']
                ? json_decode((string) $option['template_theme_json'], true) ?: []
                : [];
            $option['template_accent'] = (string) ($theme['accent'] ?? '#0d6efd');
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

        if (!$page) {
            return null;
        }

        $page['content'] = $page['content_json']
            ? json_decode((string) $page['content_json'], true) ?: []
            : [];
        $page['template_theme'] = $page['template_theme_json']
            ? json_decode((string) $page['template_theme_json'], true) ?: []
            : [];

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
            $template['theme'] = $template['theme_json']
                ? json_decode((string) $template['theme_json'], true) ?: []
                : [];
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
    public function templateWithPages(int $templateId): ?array
    {
        $statement = $this->app->db()->pdo()->prepare(
            'SELECT * FROM templates WHERE id = :id LIMIT 1'
        );
        $statement->execute(['id' => $templateId]);
        $template = $statement->fetch(PDO::FETCH_ASSOC);

        if (!$template) {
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
        $template['theme'] = $template['theme_json']
            ? json_decode((string) $template['theme_json'], true) ?: []
            : [];

        foreach ($template['pages'] as &$page) {
            $page['content'] = json_decode((string) $page['content_json'], true) ?: [];
        }
        unset($page);

        return $template;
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
