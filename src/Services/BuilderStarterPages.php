<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use DomainException;
use PDO;
use PDOException;
use RuntimeException;

/**
 * Plan an additive import. The chooser, review and final write share this
 * projection. The final projection runs under the draft transaction's locks.
 *
 * @phpstan-type Draft array{title:string,slug:string,schema:array<mixed>,input:array<mixed>,isHomepage:0}
 * @phpstan-type Plan array{websiteId:int,siteName:string,existing:int,addresses:list<string>,pageTitles:array<string,string>,template:array<mixed>,options:array<int,array<mixed>>,drafts:list<Draft>,errors:array<string,string>,version:string,designVersion:string,hidden:bool}
 */
final class BuilderStarterPages
{
    public function __construct(private readonly Application $app) {}

    /** @param array<mixed> $user */
    public function directOwner(array $user): bool
    {
        /** @var mixed */
        $roles = $user['roles'] ?? null;
        return is_array($roles) && in_array('customer', $roles, true)
            && !array_intersect($roles, ['admin', 'support', 'support_agent'])
            && ($user['support_mode'] ?? null) !== 'admin_switch'
            && !array_key_exists(CustomerSupportGrants::SESSION_KEY, $_SESSION ?? [])
            && PlatformSuperAdmin::isDirectSession() && !$this->app->auth()->inCustomerSupport();
    }

    /**
     * @param array<string,string>|null $fields Null only when opening the chooser.
     * @return Plan
     */
    public function plan(int $customer, int $service, int $actor, int $template, ?array $fields, bool $writing = false): array
    {
        $pdo = $this->app->db()->pdo();
        if ($writing && !$pdo->inTransaction()) {
            throw new RuntimeException('Adding pages requires a draft transaction.');
        }
        $lock = $writing && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        $website = self::website($pdo, $customer, $service, $actor, $lock);
        $design = $pdo->prepare('SELECT id, name, category FROM templates WHERE id = ? AND is_active = 1' . $lock);
        $design->execute([$template]);
        $starter = $design->fetch(PDO::FETCH_ASSOC);
        if (!is_array($starter)) {
            throw new DomainException('Design unavailable.');
        }
        $source = $pdo->prepare('SELECT id, title, slug, seo_title, seo_description, content_json FROM template_pages
            WHERE template_id = ? ORDER BY is_homepage DESC, sort_order, id LIMIT 101' . $lock);
        $source->execute([$template]);
        $pages = $source->fetchAll(PDO::FETCH_ASSOC);
        if (count($pages) < 2 || count($pages) > 100) {
            throw new DomainException('Choose pages individually for this design.');
        }

        $existing = $addresses = $pageTitles = [];
        foreach ($website['pages'] as $saved) {
            $path = (string) $saved['slug'];
            $existing[] = $path;
            if (BuilderLinkReview::pagePath($path) === $path && !str_starts_with($path, '//')) {
                $addresses[] = $path;
                $name = trim((string) $saved['title']);
                $pageTitles[$path] = $name !== '' ? $name : $path;
            }
        }
        $titles = self::savedTitles($website);
        $suggested = array_merge(['/'], $existing);
        $policy = new BuilderTemplateDraftPolicy();
        $destinations = $options = $errors = $chosen = [];
        $hidden = ($fields['hide'] ?? null) === '1';
        foreach ($pages as $page) {
            $id = (int) $page['id'];
            $from = (string) $page['slug'];
            if (BuilderLinkReview::pagePath($from) !== $from || isset($options[$id]) || in_array($from, array_column($options, 'from'), true)) {
                throw new DomainException('Ambiguous design addresses.');
            }
            $metadata = $policy->draftPageMetadata($page, $suggested, true);
            $suggested[] = $metadata['slug'];
            $selected = ($fields['take_' . $id] ?? null) === '1';
            $link = $selected ? '' : trim($fields['link_' . $id] ?? '');
            $title = trim($fields['title_' . $id] ?? self::draftTitle($metadata['title'], $page['content_json'], $titles));
            $titles[mb_strtolower($title, 'UTF-8')] = true;
            $slug = trim($fields['slug_' . $id] ?? $metadata['slug']);
            $opening = [];
            foreach (['headline', 'subhead', 'intro', 'button'] as $part) {
                $key = $part . '_' . $id;
                if (!isset($fields[$key])) continue;
                $copy = trim(str_replace(["\r\n", "\r"], "\n", $fields[$key]));
                $opening[$part] = $copy;
                if (!$selected) continue;
                if ($part === 'headline' && ($copy === '' || strlen($copy) > 300)) {
                    $errors[$key] = 'Use a short opening heading. Letters with accents and symbols can take more space.';
                } elseif ($part === 'subhead' && strlen($copy) > 800) {
                    $errors[$key] = 'Shorten the opening subheading. Accents and symbols can take more space.';
                } elseif ($part === 'button' && ($copy === '' || strlen($copy) > 120)) {
                    $errors[$key] = 'Enter a short button label. Accents and symbols can take more space.';
                } elseif ($part === 'intro' && mb_strlen($copy) > 800) {
                    $errors[$key] = 'Shorten the introduction to 800 characters or fewer.';
                } elseif (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $copy)) {
                    $errors[$key] = 'Use plain text for the page opening.';
                }
            }
            $options[$id] = compact('id', 'from', 'title', 'slug', 'selected', 'link', 'opening') + [
                'sample' => $metadata['title'], 'suggested' => $metadata['slug'],
                'occupied' => in_array($from, $existing, true), 'links' => [],
            ];
            if (!$selected) {
                if ($link !== '') {
                    if (!in_array($link, $addresses, true)) {
                        $errors['link_' . $id] = 'Choose a saved address from this site, or clear the field to keep the original link.';
                    } else {
                        $destinations[$from] = $link;
                    }
                }
                continue;
            }
            if (!isset($fields['title_' . $id], $fields['slug_' . $id])) {
                $errors['take_' . $id] = 'Check the title and address for this page.';
            }
            $chosen[$id] = [$title, $slug];
            if ($title === '' || mb_strlen($title) > 255 || preg_match('/[\x00-\x1f\x7f]/', $title)) {
                $errors['title_' . $id] = 'Enter a single-line title of up to 255 characters.';
            }
            $issue = $this->addressIssue($service, $slug, $existing, $destinations);
            if ($issue !== null) {
                $errors['slug_' . $id] = $issue;
            }
            $destinations[$from] = $slug;
        }
        foreach (array_keys($fields ?? []) as $key) {
            if ($key !== 'hide' && (!preg_match('/\A(?:title|slug|take|link|headline|subhead|intro|button)_([1-9][0-9]*)\z/', $key, $parts) || !isset($options[$parts[1]]))) {
                $errors['selection'] = 'A page is no longer in this design. Check the available options.';
            }
        }
        if ($fields !== null && $chosen === []) {
            $errors['selection'] = 'Select at least one page to add.';
        }

        $drafts = [];
        if ($errors === []) {
            foreach ($pages as $page) {
                $id = (int) $page['id'];
                if (!isset($chosen[$id])) {
                    continue;
                }
                [$title, $slug] = $chosen[$id];
                try {
                    $draft = $this->draft($page, $destinations, $existing, $hidden, $options[$id]['opening']);
                } catch (BuilderPageValidationException) {
                    $errors['take_' . $id] = 'This design page cannot be added safely. Deselect it or choose a different design.';
                    continue;
                }
                $options[$id]['links'] = $draft['links'];
                $options[$id]['opening'] = $draft['opening'];
                $options[$id]['blocks'] = count($draft['schema']['sections']);
                $drafts[] = [
                    'title' => $title, 'slug' => $slug, 'isHomepage' => 0, 'schema' => $draft['schema'],
                    'input' => [
                        'seo_title' => $title === $page['title'] ? $page['seo_title'] : $title,
                        'seo_description' => $page['seo_description'],
                    ],
                ];
            }
        }
        $designVersion = hash('sha256', json_encode([$starter, $pages], JSON_THROW_ON_ERROR));
        $version = hash('sha256', json_encode([
            $customer, $actor, BuilderReplacementReview::version($website), $designVersion, $chosen, $destinations, $hidden, $drafts,
        ], JSON_THROW_ON_ERROR));

        return compact('options', 'drafts', 'addresses', 'pageTitles', 'errors', 'version', 'designVersion', 'hidden') + [
            'websiteId' => $website['id'], 'siteName' => $website['name'],
            'existing' => count($existing), 'template' => $starter,
        ];
    }

    /**
     * Reserve existing titles and custom menu labels, even if a page is temporarily hidden.
     * @param array<mixed> $website
     * @return array<array-key,true>
     */
    public static function savedTitles(array $website): array
    {
        $taken = [];
        $titles = array_column((array) ($website['pages'] ?? []), 'title');
        foreach (array_filter($titles, 'is_string') as $title) {
            $taken[mb_strtolower(trim($title), 'UTF-8')] = true;
        }
        /** @var mixed */
        $theme = is_string($website['theme_json'] ?? null) ? json_decode($website['theme_json'], true) : null;
        $header = BuilderSiteHeader::stored(is_array($theme) ? ($theme['site_header'] ?? null) : null);
        foreach ($header->items ?? [] as $item) {
            $taken[mb_strtolower(trim($item['label']), 'UTF-8')] = true;
        }
        return $taken;
    }

    /**
     * The sample, single-page editor and chooser start with the same suggestion.
     * Only use this for a new draft before the owner supplies a title.
     * @param array<array-key,true> $taken
     */
    public static function draftTitle(string $title, mixed $content, array $taken): string
    {
        if (!isset($taken[mb_strtolower($title, 'UTF-8')])) {
            return $title;
        }

        /** @var mixed */
        $schema = is_string($content) ? json_decode($content, true) : $content;
        /** @var mixed */
        $heading = is_array($schema) && !array_key_exists('page_access', $schema)
            ? ($schema['sections'][0]['heading'] ?? null) : null;
        $label = is_string($heading) ? rtrim(trim($heading), '.') : '';
        if ($label === '' || mb_strlen($label) > 45 || preg_match('/[<>\x00-\x1f\x7f]/', $label)) {
            $label = $title;
        }
        $next = $label;
        for ($index = 2; isset($taken[mb_strtolower($next, 'UTF-8')]); ++$index) {
            $suffix = ' ' . $index;
            $next = rtrim(mb_substr($label, 0, 255 - strlen($suffix))) . $suffix;
        }
        return $next;
    }

    /** @return array{id:int,name:string,pages:non-empty-list<array<mixed>>, ...} */
    private static function website(PDO $pdo, int $customer, int $service, int $actor, string $lock): array
    {
        $roles = $pdo->prepare('SELECT r.name FROM users u INNER JOIN user_roles ur ON ur.user_id = u.id
            INNER JOIN roles r ON r.id = ur.role_id WHERE u.id = ? AND u.customer_id = ? AND u.is_active = 1' . $lock);
        $roles->execute([$actor, $customer]);
        $current = $roles->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('customer', $current, true) || array_intersect($current, ['admin', 'support', 'support_agent'])) {
            throw new DomainException('Website unavailable.');
        }
        $site = $pdo->prepare("SELECT w.id, w.name, w.service_id, w.theme_json FROM websites w
            INNER JOIN services s ON s.id = w.service_id INNER JOIN plans p ON p.id = s.plan_id
            INNER JOIN customers c ON c.id = s.customer_id
            WHERE s.id = ? AND s.customer_id = ? AND c.status = 'active' AND s.service_type = 'website_hosting'
            AND s.status = 'active' AND s.parent_service_id IS NULL AND s.parent_hold_service_id IS NULL
            AND p.builder_enabled <> 0 AND w.builder_enrolled = 1 ORDER BY w.id LIMIT 2" . $lock);
        $site->execute([$service, $customer]);
        $website = $site->fetch(PDO::FETCH_ASSOC);
        if (!is_array($website) || $site->fetch(PDO::FETCH_ASSOC) !== false) {
            throw new DomainException('Website unavailable.');
        }
        $pages = $pdo->prepare('SELECT id, title, slug, is_homepage, current_revision_id, published_revision_id, is_published, updated_at
            FROM website_pages WHERE website_id = ? ORDER BY id' . $lock);
        $pages->execute([$website['id']]);
        $existing = [];
        while (is_array($row = $pages->fetch(PDO::FETCH_ASSOC))) {
            $existing[] = $row;
        }
        if ($existing === []) {
            throw new DomainException('Start the website before adding pages.');
        }
        return [
            'id' => (int) $website['id'], 'name' => (string) $website['name'], 'pages' => $existing,
            'service_id' => $service, 'theme_json' => $website['theme_json'],
        ];
    }

    /**
     * @param array<mixed> $existing
     * @param array<string,string> $destinations
     */
    private function addressIssue(int $service, string $slug, array $existing, array $destinations): ?string
    {
        if (strlen($slug) > 255 || !preg_match('~\A/[a-z0-9]+(?:[-/][a-z0-9]+)*\z~D', $slug)) {
            return 'Use a path like /our-menu with lowercase letters, numbers, hyphens and slashes.';
        }
        if (in_array($slug, $existing, true)) {
            return 'A saved page uses this address. Choose another to keep both pages.';
        }
        if (in_array($slug, $destinations, true)) {
            return 'Two selected pages share this address. Give each a different path.';
        }
        try {
            $this->app->managedContentPaths()->assertServicePages($service, [['slug' => $slug]]);
        } catch (PDOException $error) {
            throw $error;
        } catch (RuntimeException) {
            return 'This path could not be cleared for a page. Choose another or check your website settings.';
        }
        return null;
    }

    /**
     * Read only the design's typed blocks, never posted content, page access or site settings.
     *
     * @param array<mixed> $page
     * @param array<string,string> $destinations
     * @param array<mixed> $existing
     * @param array<string,string> $edits
     * @return array{schema:array{sections:list<array<string,mixed>>, ...}, links:list<array<string,string>>, opening:array<string,string>}
     */
    private function draft(array $page, array $destinations, array $existing, bool $hidden, array $edits): array
    {
        $source = BuilderPageHistory::schema($page['content_json']);
        if ($source['sections'] === []) {
            throw new BuilderPageValidationException(['selection' => 'Empty starter page.']);
        }
        $links = [];
        // Normalize the bounded, typed input before collecting buttons. This
        // excludes unknown keys and media paths, even in an edited template.
        $platform = (string) $this->app->config('url');
        $blocks = BuilderBlockStack::parse(json_encode($source['sections'], JSON_THROW_ON_ERROR), [], $platform);
        // The original v1 local-services home linked to #contact without a form.
        // Use only a Contact destination the owner included in this review.
        if ($source['version'] === 1 && isset($destinations['/contact']) && !in_array('form', array_column($blocks, 'type'), true)) {
            $destinations['#contact'] = $destinations['/contact'];
        }

        // Only offer existing plain-text hero fields. Do not replace an
        // authored section, an inline formatting range or a private block.
        $opening = [];
        $first = $blocks[0] ?? [];
        if (($first['type'] ?? null) === 'hero' && empty($first['draft_only'])) {
            if (is_string($first['heading'] ?? null) && $first['heading'] !== '') {
                $opening['headline'] = $first['heading'];
            }
            if (is_string($first['subheading'] ?? null) && $first['subheading'] !== '') {
                $opening['subhead'] = $first['subheading'];
            }
            if (is_string($first['body'] ?? null) && mb_strlen($first['body']) <= 800 && empty($first['body_marks'])) {
                $opening['intro'] = $first['body'];
            }
            /** @var mixed */
            $button = $first['button'] ?? null;
            if (is_array($button) && is_string($button['label'] ?? null) && $button['label'] !== ''
                && is_string($button['url'] ?? null) && $button['url'] !== '') {
                $opening['button'] = $button['label'];
            }
        }
        if (array_diff_key($edits, $opening)) {
            throw new BuilderPageValidationException(['selection' => 'Check this design page again.']);
        }
        $sections = $blocks;
        foreach ($edits as $part => $copy) {
            $opening[$part] = $copy;
            if ($part === 'button') {
                if (!is_array($sections[0]['button'] ?? null)) {
                    throw new BuilderPageValidationException(['selection' => 'Check the opening button again.']);
                }
                $sections[0]['button']['label'] = $copy;
            } else {
                $property = match ($part) {
                    'headline' => 'heading', 'subhead' => 'subheading', 'intro' => 'body',
                    default => throw new BuilderPageValidationException(['selection' => 'Check the page opening again.']),
                };
                $sections[0][$property] = $copy;
            }
        }
        $sections = self::routeButtons($sections, $destinations, $existing, $links);
        /** @var mixed */
        $accent = $source['theme']['accent'] ?? null;
        $schema = [
            'version' => BuilderBlockStack::VERSION,
            'theme' => ['accent' => is_string($accent) && preg_match('/^#[0-9a-f]{6}$/iD', $accent) ? $accent : '#0d6efd'],
            'sections' => $blocks === $sections ? $blocks : BuilderBlockStack::parse(json_encode($sections, JSON_THROW_ON_ERROR), [], $platform),
            'hide_from_navigation' => $hidden,
        ];
        return compact('schema', 'links', 'opening');
    }

    /**
     * Remap selected paths and the legacy missing form above. Keep other fragments, queries,
     * contact details, media paths and ordinary text byte-for-byte.
     *
     * @param array<mixed> $items
     * @param array<string,string> $destinations
     * @param array<mixed> $existing
     * @param list<array<string,string>> $links
     * @return array<mixed>
     */
    private static function routeButtons(array $items, array $destinations, array $existing, array &$links): array
    {
        foreach ($items as $index => $item) {
            if (!is_array($item)) {
                continue;
            }
            foreach (['items', 'plans'] as $group) {
                if (is_array($item[$group] ?? null)) {
                    $item[$group] = self::routeButtons($item[$group], $destinations, $existing, $links);
                }
            }
            if (is_array($item['button'] ?? null) && is_string($item['button']['url'] ?? null)) {
                $url = $item['button']['url'];
                $from = null;
                $suffix = '';
                if (preg_match('~\A(/[^?#]*)(.*)\z~D', $url, $parts)) {
                    $from = BuilderLinkReview::pagePath($parts[1]);
                    $suffix = $parts[2];
                } elseif ($url === '#contact' && isset($destinations[$url])) {
                    $from = $url;
                }
                if ($from !== null) {
                    $to = $destinations[$from] ?? $from;
                    $kind = in_array($to, $existing, true) ? 'saved'
                        : (in_array($to, $destinations, true) ? 'new' : 'check');
                    $label = is_string($item['button']['label'] ?? null) ? $item['button']['label'] : '';
                    $href = isset($destinations[$from]) ? $to . $suffix : $url;
                    $links[] = compact('from', 'to', 'kind', 'label', 'href');
                    $item['button']['url'] = $href;
                }
            }
            $items[$index] = $item;
        }
        return $items;
    }
}
