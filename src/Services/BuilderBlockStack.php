<?php

declare(strict_types=1);

namespace App\Services;

use DomainException;
use JsonException;

final class BuilderBlockStack
{
    public const VERSION = 2;
    public const MAX_BLOCKS = 30;
    public const MAX_ITEMS = 12;
    private const MAX_FAQ_ENTRIES = 8;
    private const MAX_FACTS = 6;
    public const TYPES = ['hero', 'content', 'features', 'gallery', 'form', 'cta', 'faq', 'facts', 'cards', 'process', 'testimonials', 'pricing'];

    /** @param array<mixed> $schema
     * @return list<array<string, mixed>>|null */
    public static function stored(array $schema): ?array
    {
        if (($schema['version'] ?? null) !== self::VERSION
            || !is_array($schema['sections'] ?? null)
            || !array_is_list($schema['sections'])) {
            return null;
        }
        return $schema['sections'];
    }

    /**
     * @param array<mixed> $assets
     * @param list<string> $privatePaths Exact already-authorized project paths for this saved draft.
     * @return list<array<string, mixed>>
     */
    public static function parse(mixed $raw, array $assets, string $platformUrl, array $privatePaths = []): array
    {
        if (!is_string($raw) || strlen($raw) > BuilderPageSubmission::MAX_BYTES) {
            self::invalid('The block stack could not be read. Keep the editor open and try again.');
        }
        try {
            $rows = json_decode($raw, false, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            self::invalid('The block stack could not be read. Keep the editor open and try again.');
        }
        if (!is_array($rows) || count($rows) > self::MAX_BLOCKS) {
            self::invalid('Use no more than ' . self::MAX_BLOCKS . ' blocks on a page.');
        }

        $owned = [];
        foreach (array_keys($assets) as $key) {
            $path = self::uploadedPath($assets[$key]);
            if ($path !== null) {
                $owned[$path] = true;
                $owned[rtrim($platformUrl, '/') . $path] = true;
            }
        }

        foreach ($privatePaths as $path) {
            if (BuilderPrivateProjectMedia::privatePath($path)) {
                $owned[$path] = true;
                $owned[rtrim($platformUrl,'/') . $path] = true;
            }
        }

        $blocks = [];
        $hasForm = false;
        $anchors = [];
        $position = 0;
        foreach ($rows as $row) {
            ++$position;
            $type = self::blockType($row);
            if (!$row instanceof \stdClass || $type === null) {
                self::invalid('Choose a supported type for block ' . $position . '.');
            }
            $style = self::options(isset($row->style) && $row->style instanceof \stdClass ? (array) $row->style : [], $type);
            $block = [
                'type' => $type,
                'heading' => self::text($row->heading ?? '', 300, $position, 'Heading'),
                'style' => $style,
            ];
            if (property_exists($row, 'anchor')) {
                $anchor = self::sectionAnchor($row->anchor);
                if ($anchor === null || $type === 'form') {
                    self::invalid('Check the section link in block ' . $position . '. Contact forms use #contact.');
                }
                if (isset($anchors[$anchor])) {
                    self::invalid('Blocks ' . $anchors[$anchor] . ' and ' . $position . ' need different section links.');
                }
                $anchors[$anchor] = $position;
                $block['anchor'] = $anchor;
            }
            if (property_exists($row, 'draft_only')) {
                $draftOnly = self::flag($row->draft_only, $position);
                if ($draftOnly && $type === 'form') {
                    self::invalid('Use the contact form settings to pause the form in block ' . $position . '.');
                }
                if ($draftOnly) { $block['draft_only'] = true; }
            }
            $fonts = BuilderTextTypography::normalize($type, $row->text_styles ?? null);
            if ($fonts !== []) $block['text_styles'] = $fonts;
            if ($type === 'hero' || $type === 'content' || $type === 'cta' || $type === 'pricing') {
                $block['body'] = self::text($row->body ?? '', 16000, $position, 'Body text');
            }
            if (property_exists($row, 'body_marks')) {
                $marks = isset($block['body']) && in_array($type, ['hero', 'content', 'cta'], true)
                    ? BuilderInlineText::runs($block['body'], $row->body_marks) : null;
                if ($marks === null) {
                    self::invalid('Check the highlighted words and links in block ' . $position . '. Use up to '
                        . BuilderInlineText::MAX_RUNS . ' formatted phrases.');
                }
                if ($marks !== []) {
                    $block['body_marks'] = $marks;
                }
            }
            if ($type === 'hero' || $type === 'content') {
                $block['image_url'] = self::image($row->image_url ?? '', $owned, $platformUrl, $position);
                if (property_exists($row, 'image_focus')) {
                    $block['image_focus'] = self::imageFocus($row->image_focus, $block['image_url'], $position);
                }
                if (property_exists($row, 'image_alt')) {
                    $block['image_alt'] = self::text($row->image_alt, 400, $position, 'Image description');
                }
            }
            if ($type === 'hero') {
                $block['subheading'] = self::text($row->subheading ?? '', 800, $position, 'Subheading');
            }
            if ($type === 'hero' || $type === 'cta') {
                $button = $row->button ?? new \stdClass();
                if (!$button instanceof \stdClass) {
                    self::invalid('Enter a button label and link in block ' . $position . '.');
                }
                $buttonUrl = self::text($button->url ?? '', 2048, $position);
                if ($buttonUrl !== '' && !self::safeLink($buttonUrl)) {
                    self::invalid('Use a valid web link, page path, email address, or phone link in block ' . $position . '.');
                }
                $block['button'] = ['label' => self::text($button->label ?? '', 120, $position, 'Button text'), 'url' => $buttonUrl];
            }
            if ($type === 'features' || $type === 'gallery') {
                $items = $row->items ?? [];
                if (!is_array($items) || !array_is_list($items) || count($items) > self::MAX_ITEMS) {
                    self::invalid('Use up to ' . self::MAX_ITEMS . ' items in block ' . $position . '.');
                }
                $settings = [];
                if ($type === 'gallery' && property_exists($row, 'photo_settings')) {
                    try {
                        $settings = BuilderImageSettings::gallery($row->photo_settings, count($items));
                    } catch (DomainException $error) {
                        self::invalid('Block ' . $position . ': ' . $error->getMessage());
                    }
                }
                $block['items'] = [];
                $photos = [];
                foreach (array_keys($items) as $key) {
                    $value = $type === 'features' ? self::text($items[$key], 500, $position, 'Bullet point ' . ($key + 1))
                        : self::image($items[$key], $owned, $platformUrl, $position);
                    if ($value !== '') {
                        $block['items'][] = $value;
                        if ($settings !== []) {
                            $photos[] = $settings[$key];
                        }
                    }
                }
                if (array_filter($photos) !== []) {
                    $block['photo_settings'] = $photos;
                }
            }
            if ($type === 'faq') {
                $entries = $row->entries ?? [];
                if (!is_array($entries) || count($entries) > self::MAX_FAQ_ENTRIES) {
                    self::invalid('Use up to ' . self::MAX_FAQ_ENTRIES . ' questions in block ' . $position . '.');
                }
                $block['entries'] = [];
                foreach (array_values($entries) as $index => $entry) {
                    if (!$entry instanceof \stdClass) {
                        self::invalid('Enter a question and answer for each FAQ entry in block ' . $position . '.');
                    }
                    $block['entries'][] = [
                        'question' => self::text($entry->question ?? '', 240, $position, 'Question ' . ($index + 1)),
                        'answer' => self::text($entry->answer ?? '', 6000, $position, 'Answer ' . ($index + 1)),
                    ];
                }
            }
            if ($type === 'facts') {
                $facts = $row->facts ?? [];
                if (!is_array($facts) || count($facts) > self::MAX_FACTS) {
                    self::invalid('Use up to ' . self::MAX_FACTS . ' quick facts in block ' . $position . '.');
                }
                $block['facts'] = [];
                foreach (array_values($facts) as $index => $fact) {
                    if (!$fact instanceof \stdClass) {
                        self::invalid('Enter a value and label for each quick fact in block ' . $position . '.');
                    }
                    $block['facts'][] = [
                        'value' => self::text($fact->value ?? '', 120, $position, 'Value ' . ($index + 1)),
                        'label' => self::text($fact->label ?? '', 240, $position, 'Label ' . ($index + 1)),
                    ];
                }
            }
            if (in_array($type, ['cards', 'process', 'testimonials'], true)) {
                $field = match ($type) { 'cards' => 'items', 'process' => 'steps', default => 'quotes' };
                $entries = $row->{$field} ?? [];
                if (!is_array($entries) || count($entries) > 6) {
                    self::invalid('Use up to 6 entries in block ' . $position . '.');
                }
                $block[$field] = [];
                foreach (array_values($entries) as $index => $entry) {
                    if (!$entry instanceof \stdClass) {
                        self::invalid('Enter structured entries in block ' . $position . '.');
                    }
                    $label = match ($type) { 'cards' => 'Card', 'process' => 'Step', default => 'Quote' } . ' ' . ($index + 1);
                    $values = $type === 'testimonials'
                        ? ['quote' => 4000, 'name' => 160, 'role' => 240]
                        : ['heading' => 240, 'body' => 4000];
                    $item = [];
                    foreach ($values as $key => $limit) {
                        $item[$key] = self::text($entry->{$key} ?? '', $limit, $position, $label . ' ' . $key);
                    }
                    if ($type !== 'process') {
                        $item['image_url'] = self::image($entry->image_url ?? '', $owned, $platformUrl, $position);
                        $item['image_alt'] = self::text($entry->image_alt ?? '', 400, $position, $label . ' image description');
                        if (property_exists($entry, 'image_focus')) {
                            $item['image_focus'] = self::imageFocus($entry->image_focus, $item['image_url'], $position);
                        }
                    }
                    if ($type === 'cards') {
                        $button = $entry->button ?? new \stdClass();
                        if (!$button instanceof \stdClass) {
                            self::invalid('Enter a card action in block ' . $position . '.');
                        }
                        $url = self::text($button->url ?? '', 2048, $position);
                        if ($url !== '' && !self::safeLink($url)) {
                            self::invalid('Use a valid web link, page path, email address, or phone link in block ' . $position . '.');
                        }
                        $item['button'] = ['label' => self::text($button->label ?? '', 120, $position, $label . ' button text'), 'url' => $url];
                    }
                    $block[$field][] = $item;
                }
            }
            if ($type === 'pricing') {
                $plans = $row->plans ?? [];
                if (!is_array($plans) || count($plans) > 6) {
                    self::invalid('Use up to 6 packages in pricing block ' . $position . '.');
                }
                $block['plans'] = [];
                foreach (array_values($plans) as $index => $plan) {
                    if (!$plan instanceof \stdClass) self::invalid('Enter structured packages in block ' . $position . '.');
                    $item = [];
                    $label = 'Package ' . ($index + 1);
                    foreach (['heading'=>240, 'body'=>4000, 'price'=>120, 'unit'=>120, 'badge'=>120] as $field=>$limit) {
                        $item[$field] = self::text($plan->{$field} ?? '', $limit, $position, $label . ' ' . $field);
                    }
                    $features = $plan->features ?? [];
                    if (!is_array($features) || count($features) > 12) self::invalid('Use up to 12 features per package in block ' . $position . '.');
                    $item['features'] = [];
                    $features = array_values($features);
                    foreach (array_keys($features) as $line) {
                        $item['features'][] = self::text($features[$line], 400, $position, $label . ' feature ' . ($line + 1));
                    }
                    $featured = $plan->featured ?? false;
                    if (!is_bool($featured)) self::invalid('Choose whether to highlight the package in block ' . $position . '.');
                    $item['featured'] = $featured;
                    $button = $plan->button ?? new \stdClass();
                    if (!$button instanceof \stdClass) self::invalid('Enter a package button in block ' . $position . '.');
                    $url = self::text($button->url ?? '', 2048, $position);
                    if ($url !== '' && !self::safeLink($url)) self::invalid('Use a valid web link, page path, email address, or phone link in block ' . $position . '.');
                    $item['button'] = ['label'=>self::text($button->label ?? '', 120, $position, $label . ' button text'), 'url'=>$url];
                    $planStyles = BuilderTextTypography::normalize('pricing-plan', $plan->text_styles ?? null);
                    if ($planStyles !== []) $item['text_styles'] = $planStyles;
                    $block['plans'][] = $item;
                }
            }
            if ($type === 'form') {
                if ($hasForm) {
                    self::invalid('Add only one contact form to each page.');
                }
                $hasForm = true;
                $block['enabled'] = self::flag($row->enabled ?? false, $position);
                $block['collect_phone'] = self::flag($row->collect_phone ?? true, $position);
                if (property_exists($row, 'choice')) {
                    if (!$row->choice instanceof \stdClass) {
                        self::invalid('Check the choice question in block ' . $position . '.');
                    }
                    $question = FormChoiceQuestion::validate((array) $row->choice);
                    if (is_string($question)) {
                        self::invalid('Check the choice question in block ' . $position . '. ' . $question);
                    }
                    $block['choice'] = $question->schema();
                }
                $block['layout'] = self::formLayout($row->layout ?? null) ?? $style['layout'];
                $block['intro'] = self::text($row->intro ?? '', 4000, $position, 'Introduction');
                foreach (['message_label' => 80, 'message_hint' => 180] as $key => $limit) {
                    if (!property_exists($row, $key)) continue;
                    $value = self::text($row->$key, 4 * $limit, $position, $key === 'message_label' ? 'Message label' : 'Help text');
                    if (mb_strlen($value, 'UTF-8') > $limit || preg_match('/[\r\n\t]/', $value)) {
                        self::invalid('Use a shorter, single-line message prompt in block ' . $position . '.');
                    }
                    if ($value !== '') $block[$key] = $value;
                }
                $block['submit_label'] = self::text($row->submit_label ?? '', 120, $position, 'Submit button') ?: 'Send message';
                $block['success_message'] = self::text($row->success_message ?? '', 1200, $position, 'After-submit message') ?: 'Thanks. Your submission was received.';
            }
            $blocks[] = $block;
        }
        return $blocks;
    }

    /** Only fixed tokens are ever used to construct attributes or CSS selectors.
     * @param array<mixed> $raw
     * @return array{layout:string,tone:string,spacing:string,space_top?:string,space_bottom?:string,animation?:'soft-fade'|'rise',illustrated?:true,expand_photos?:true,fit_photos?:true,compare_photos?:true} */
    public static function options(array $raw, ?string $type = null): array
    {
        $layout = self::optionString($raw['layout'] ?? null);
        $tone = self::optionString($raw['tone'] ?? null);
        $spacing = self::optionString($raw['spacing'] ?? null);
        return [
            'layout' => is_string($layout) && (in_array($layout, ['stacked', 'split', 'ledger', 'timeline', 'featured-deck', 'policy-sidebar', 'editorial-columns', 'action-ticket', 'service-matrix', 'property-stripe', 'training-circuit', 'menu-index', 'repair-callout', 'portfolio-mosaic', 'outcome-ledger', 'fulfillment-runbook', 'margin-notes', 'quote-casebook', 'workshop-board', 'inquiry-sheet', 'partner-spotlight', 'archive-storyboard', 'briefing-ribbon'], true) || BuilderCompositionCatalog::supports($layout, $type)) ? $layout : 'stacked',
            'tone' => is_string($tone) && in_array($tone, ['light', 'tint', 'dark'], true) ? $tone : 'light',
            'spacing' => is_string($spacing) && in_array($spacing, ['compact', 'normal', 'roomy'], true) ? $spacing : 'normal',
        ] + BuilderBlockSpacing::options($raw) + self::motionOptions($raw) + (
            ($type === null || $type === 'hero') && ($raw['illustrated'] ?? null) === true
            && in_array($raw['layout'] ?? null, ['hero-editorial-masthead', 'hero-document-cover', 'hero-consultation-title-rail'], true)
                ? ['illustrated' => true] : []
        ) + (($type === null || $type === 'gallery') ? array_filter([
            'compare_photos' => ($raw['compare_photos'] ?? null) === true,
            'expand_photos' => ($raw['expand_photos'] ?? null) === true,
            'fit_photos' => ($raw['fit_photos'] ?? null) === true,
        ]) : []);
    }

    /** Namespaced fragments stay independent of headings, order and built-in page IDs. */
    public static function sectionAnchor(mixed $name): ?string
    {
        return is_string($name) && strlen($name) <= 56
            && preg_match('/\Asection-[a-z0-9]+(?:-[a-z0-9]+)*\z/', $name) === 1 ? $name : null;
    }

    /**
     * Rendering and suggestions may read a stored revision without parsing a new submission.
     * Never advertise a hidden block or give an ambiguous ID to the first block in a pair.
     *
     * @param array<mixed> $sections
     * @return array<int, string>
     */
    public static function sectionAnchors(array $sections): array
    {
        $names = [];
        $visible = [];
        foreach ($sections as $index => $block) {
            if (!is_int($index) || !is_array($block) || ($block['type'] ?? '') === 'form'
                || !in_array($block['type'] ?? null, self::TYPES, true)) {
                continue;
            }
            $name = self::sectionAnchor($block['anchor'] ?? null);
            if ($name === null) continue;
            if (isset($names[$name])) {
                unset($visible[$names[$name]]);
                continue;
            }
            $names[$name] = $index;
            if (($block['draft_only'] ?? false) !== true) $visible[$index] = $name;
        }
        return $visible;
    }

    private static function blockType(mixed $row): ?string
    {
        $name = $row instanceof \stdClass ? self::optionString($row->type ?? null) : null;
        return $name !== null && in_array($name, self::TYPES, true) ? $name : null;
    }

    private static function uploadedPath(mixed $asset): ?string
    {
        $path = is_array($asset) ? self::optionString($asset['public_path'] ?? null) : null;
        return $path !== null && str_starts_with($path, '/uploads/') ? $path : null;
    }

    /** @return 'stacked'|'split'|null */
    private static function formLayout(mixed $value): ?string
    {
        return match ($value) {'stacked' => 'stacked', 'split' => 'split', default => null};
    }

    private static function optionString(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }

    /** @param array<mixed> $raw
     * @return array{animation?:'soft-fade'|'rise'} */
    private static function motionOptions(array $raw): array
    {
        return match ($raw['animation'] ?? null) {
            'soft-fade' => ['animation' => 'soft-fade'],
            'rise' => ['animation' => 'rise'],
            default => [],
        };
    }

    /** @param list<array<string, mixed>> $blocks */
    public static function hasPublicOnlyContent(array $blocks): bool
    {
        foreach ($blocks as $block) {
            if (is_array($block['body_marks'] ?? null) && array_column($block['body_marks'], 'href')) {
                return true;
            }
            if (!empty($block['image_url']) || ($block['type'] === 'gallery' && !empty($block['items']))
                || ($block['type'] === 'form' && !empty($block['enabled'])) || !empty($block['button']['url'])) {
                return true;
            }
            foreach (($block['type'] === 'pricing' ? ($block['plans'] ?? []) : ($block['type'] === 'cards' ? ($block['items'] ?? []) : ($block['type'] === 'testimonials' ? ($block['quotes'] ?? []) : []))) as $entry) {
                if (!empty($entry['image_url']) || !empty($entry['button']['url'])) {
                    return true;
                }
            }
        }
        return false;
    }

    /** @return array<string, mixed>|null */
    private static function recoveryGalleryPhoto(mixed $source): ?array
    {
        if (!$source instanceof \stdClass) {
            return null;
        }
        $photo = [];
        foreach (['alt', 'caption'] as $key) {
            $value = self::optionString($source->{$key} ?? null);
            if ($value !== null) {
                $photo[$key] = $value;
            }
        }
        self::recoverFocus($photo, $source->focus ?? null, 'focus');
        return $photo === [] ? null : $photo;
    }

    /** Request-local editor recovery; only controlled types and scalar fields are retained.
     * @return list<array<string,mixed>>|null */
    public static function recover(string $raw): ?array
    {
        try {
            $rows = json_decode($raw, false, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }
        if (!is_array($rows)) {
            return null;
        }
        $result = [];
        $anchors = [];
        foreach (array_slice($rows, 0, self::MAX_BLOCKS) as $row) {
            $type = self::blockType($row);
            if (!$row instanceof \stdClass || $type === null) {
                continue;
            }
            $block = ['type' => $type, 'style' => self::options(($row->style ?? null) instanceof \stdClass ? (array) $row->style : [], $type)];
            $anchor = self::sectionAnchor($row->anchor ?? null);
            if ($type !== 'form' && $anchor !== null && !isset($anchors[$anchor])) {
                $anchors[$anchor] = true;
                $block['anchor'] = $anchor;
            }
            if ($type !== 'form' && ($row->draft_only ?? null) === true) {
                $block['draft_only'] = true;
            }
            $fonts = BuilderTextTypography::normalize($type, $row->text_styles ?? null);
            if ($fonts !== []) $block['text_styles'] = $fonts;
            foreach (['heading', 'body', 'subheading', 'image_url', 'image_alt', 'intro', 'submit_label', 'success_message'] as $key) {
                if (is_string($row->{$key} ?? null)) {
                    $block[$key] = $row->{$key};
                }
            }
            if (in_array($type, ['hero', 'content', 'cta'], true) && isset($row->body_marks) && is_string($row->body ?? null)) {
                $marks = BuilderInlineText::runs(trim($row->body), $row->body_marks);
                if ($marks !== null && $marks !== []) {
                    $block['body_marks'] = $marks;
                }
            }
            foreach (['enabled', 'collect_phone'] as $key) {
                if (is_bool($row->{$key} ?? null)) {
                    $block[$key] = $row->{$key};
                }
            }
            if ($type === 'form') {
                if (($row->choice ?? null) instanceof \stdClass) {
                    $choice = $row->choice;
                    $block['choice'] = [
                        'label' => is_string($choice->label ?? null) ? $choice->label : '',
                        'options' => is_array($choice->options ?? null)
                            ? array_slice(array_values(array_filter($choice->options, is_string(...))), 0, FormChoiceQuestion::MAX_OPTIONS) : [],
                        'required' => ($choice->required ?? null) === true,
                    ];
                }
                foreach (['message_label', 'message_hint'] as $key) {
                    if (is_string($row->$key ?? null)) $block[$key] = $row->$key;
                }
            }
            $layout = self::formLayout($row->layout ?? null);
            if ($layout !== null) {
                $block['layout'] = $layout;
            }
            if (($row->button ?? null) instanceof \stdClass) {
                $block['button'] = self::recoveryButton($row->button);
            }
            if (is_array($row->items ?? null)) {
                $block['items'] = array_values(array_filter($row->items, is_string(...)));
            }
            $imageUrl = self::optionString($block['image_url'] ?? null) ?? '';
            if (($type === 'hero' || $type === 'content') && isset($row->image_focus)
                && $imageUrl !== '' && $imageUrl !== '0') {
                self::recoverFocus($block, $row->image_focus);
            }
            if ($type === 'gallery' && is_array($row->photo_settings ?? null) && is_array($row->items ?? null)
                && count($row->photo_settings) === count($row->items) && count($row->items) <= self::MAX_ITEMS) {
                $photos = [];
                foreach ($row->items as $index => $image) {
                    if (!is_string($image)) {
                        continue;
                    }
                    $photos[] = self::recoveryGalleryPhoto($row->photo_settings[$index] ?? null);
                }
                if (array_filter($photos) !== []) {
                    $block['photo_settings'] = $photos;
                }
            }
            if ($type === 'faq' && is_array($row->entries ?? null)) {
                $block['entries'] = [];
                foreach (self::recoveryObjects($row->entries, self::MAX_FAQ_ENTRIES) as $entry) {
                    $block['entries'][] = [
                        'question' => self::optionString($entry->question ?? null) ?? '',
                        'answer' => self::optionString($entry->answer ?? null) ?? '',
                    ];
                }
            }
            if ($type === 'facts' && is_array($row->facts ?? null)) {
                $block['facts'] = [];
                foreach (self::recoveryObjects($row->facts, self::MAX_FACTS) as $fact) {
                    $block['facts'][] = [
                        'value' => self::optionString($fact->value ?? null) ?? '',
                        'label' => self::optionString($fact->label ?? null) ?? '',
                    ];
                }
            }
            if (in_array($type, ['cards', 'process', 'testimonials'], true)) {
                $field = match ($type) { 'cards' => 'items', 'process' => 'steps', default => 'quotes' };
                $block[$field] = [];
                if (is_array($row->{$field} ?? null)) {
                    foreach (array_slice($row->{$field}, 0, 6) as $entry) {
                        if (!$entry instanceof \stdClass) { continue; }
                        $keys = $type === 'testimonials' ? ['quote', 'name', 'role', 'image_url', 'image_alt']
                            : ($type === 'cards' ? ['heading', 'body', 'image_url', 'image_alt'] : ['heading', 'body']);
                        $item = [];
                        foreach ($keys as $key) {
                            $item[$key] = is_string($entry->{$key} ?? null) ? $entry->{$key} : '';
                        }
                        if (!empty($item['image_url']) && isset($entry->image_focus)) {
                            self::recoverFocus($item, $entry->image_focus);
                        }
                        if ($type === 'cards') {
                            $item['button'] = self::recoveryButton($entry->button ?? null);
                        }
                        $block[$field][] = $item;
                    }
                }
            }
            if ($type === 'pricing' && is_array($row->plans ?? null)) {
                $block['plans'] = [];
                foreach (array_slice($row->plans, 0, 6) as $plan) {
                    if (!$plan instanceof \stdClass) continue;
                    $item = [];
                    foreach (['heading','body','price','unit','badge'] as $key) $item[$key] = is_string($plan->{$key} ?? null) ? $plan->{$key} : '';
                    $item['features'] = is_array($plan->features ?? null) ? array_slice(array_values(array_filter($plan->features,is_string(...))),0,12) : [];
                    $item['featured'] = is_bool($plan->featured ?? null) ? $plan->featured : false;
                    $item['button'] = self::recoveryButton($plan->button ?? null);
                    $planStyles = BuilderTextTypography::normalize('pricing-plan', $plan->text_styles ?? null);
                    if ($planStyles !== []) $item['text_styles'] = $planStyles;
                    $block['plans'][] = $item;
                }
            }
            $result[] = $block;
        }
        return $result;
    }

    /** @return array{label:string,url:string} */
    private static function recoveryButton(mixed $button): array
    {
        if (!$button instanceof \stdClass) {
            return ['label' => '', 'url' => ''];
        }
        return [
            'label' => self::optionString($button->label ?? null) ?? '',
            'url' => self::optionString($button->url ?? null) ?? '',
        ];
    }

    /** @param array<mixed> $rows
     * @return list<\stdClass> */
    private static function recoveryObjects(array $rows, int $limit): array
    {
        return array_values(array_filter(array_slice($rows, 0, $limit), static fn(mixed $row): bool => $row instanceof \stdClass));
    }

    /** @return array{int,int} */
    private static function imageFocus(mixed $point, string $image, int $position): array
    {
        if ($image === '') {
            self::invalid('Choose an image before setting its focus in block ' . $position . '.');
        }
        try {
            return BuilderImageSettings::focus($point);
        } catch (DomainException $error) {
            self::invalid('Block ' . $position . ': ' . $error->getMessage());
        }
    }

    /** @param array<string,mixed> $target */
    private static function recoverFocus(array &$target, mixed $point, string $key = 'image_focus'): void
    {
        if ($point !== null) {
            try {
                $target[$key] = BuilderImageSettings::focus($point);
            } catch (DomainException) {
                // An invalid crop must not discard the author's recoverable text.
            }
        }
    }

    private static function text(mixed $value, int $max, int $position, string $label = 'Link or image address'): string
    {
        if (is_string($value) && strlen($value) > $max) {
            $size = strlen($value);
            self::invalid("Shorten {$label} in block {$position}. It uses {$size} of {$max} bytes. Some characters use more than one byte.");
        }
        if (!is_string($value) || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value) === 1) {
            self::invalid('Shorten or correct the text in block ' . $position . '.');
        }
        return trim($value);
    }

    private static function flag(mixed $value, int $position): bool
    {
        if (!is_bool($value)) {
            self::invalid('Check the contact form settings in block ' . $position . '.');
        }
        return $value;
    }

    /** @param array<string,true> $owned */
    private static function image(mixed $value, array $owned, string $platformUrl, int $position): string
    {
        $value = self::text($value, 2048, $position);
        if (BuilderLibraryMedia::supports($value)) return $value;
        if ($value === '' || isset($owned[$value])) {
            return $value;
        }
        $parts = parse_url($value);
        $platformHost = parse_url($platformUrl, PHP_URL_HOST);
        if (!is_array($parts) || strtolower($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])
            || isset($parts['user']) || isset($parts['pass'])
            || strcasecmp(rtrim($parts['host'], '.'), rtrim(is_string($platformHost) ? $platformHost : '', '.')) === 0
            || preg_match('/[\x00-\x20\x7f\\\\]/', $value) === 1
            || filter_var($value, FILTER_VALIDATE_URL) === false) {
            self::invalid('Choose an uploaded image for this website or enter a valid HTTPS image URL in block ' . $position . '.');
        }
        return $value;
    }

    private static function safeLink(string $url): bool
    {
        if (str_starts_with($url, '//') || preg_match('/[\x00-\x20\x7f\\\\]/', $url) === 1) {
            return false;
        }
        if (preg_match('#^https?://#i', $url) === 1) {
            return filter_var($url, FILTER_VALIDATE_URL) !== false;
        }
        return preg_match('/^(mailto:|tel:)/i', $url) === 1 || preg_match('/^[^\/?#]*:/', $url) !== 1;
    }

    private static function invalid(string $message): never
    {
        throw new BuilderPageValidationException(['block_stack_json' => $message]);
    }
}
