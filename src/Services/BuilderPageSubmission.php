<?php

declare(strict_types=1);

namespace App\Services;

/** Request-local editor recovery. Never stores authored content in a session. */
class BuilderPageSubmission
{
    public const MAX_BYTES = 262144;

    /** @var list<string> */
    private const FIELDS = [
        'title', 'slug', 'seo_title', 'seo_description', 'seo_title_default', 'is_homepage', 'hide_from_navigation',
        'accent_color', 'hero_heading', 'hero_subheading', 'hero_body', 'hero_image_url',
        'button_label', 'button_url', 'content_heading', 'content_body',
        'features_heading', 'features_items', 'gallery_heading', 'gallery_images',
        'form_enabled', 'form_heading', 'form_intro', 'form_submit_label',
        'form_success_message', 'form_layout', 'form_phone', 'section_order',
        'access_visibility', 'access_offer', 'access_visitor_copy', 'access_revision',
        'content_mode', 'block_stack_json', 'exclude_from_search', 'share_card',
    ];

    /**
     * @param array<mixed> $input
     * @return array{values: array<string, string>, errors: array<string, string>, too_large: bool}
     */
    public function read(array $input): array
    {
        $values = ['is_homepage' => '', 'form_enabled' => ''];
        $errors = [];
        $bytes = 0;
        foreach (self::FIELDS as $field) {
            if (!array_key_exists($field, $input)) {
                continue;
            }
            $value = $input[$field];
            if (!is_string($value)) {
                $errors[$field] = 'Enter a single text value for ' . str_replace('_', ' ', $field) . '.';
                continue;
            }
            $bytes += strlen($value);
            if ($bytes > self::MAX_BYTES) {
                // No silent truncation and no partial write after an oversized POST.
                return ['values' => [], 'errors' => ['_form' => 'This draft exceeds the 256 KiB editor limit and could not be retained. Use your browser Back button to recover the submitted text, then shorten it before saving.'], 'too_large' => true];
            }
            $values[$field] = $value;
        }
        foreach (['title', 'slug'] as $required) {
            if (!isset($errors[$required]) && trim($values[$required] ?? '') === '') {
                $errors[$required] = 'Enter a page ' . $required . '.';
            }
        }
        // The page and search titles are VARCHAR(255). The description is
        // TEXT, whose capacity is measured in bytes even with utf8mb4.
        foreach (['title' => 'page title', 'seo_title' => 'search title'] as $field => $label) {
            if (isset($values[$field]) && mb_strlen(trim($values[$field]), 'UTF-8') > 255) {
                $errors[$field] = "Use at most 255 characters for the {$label}.";
            }
        }
        if (isset($values['seo_description']) && strlen(trim($values['seo_description'])) > 65535) {
            $errors['seo_description'] = 'Shorten the search description to 65,535 bytes or less. Some characters take more than one byte.';
        }
        if (isset($values['content_mode']) && !in_array($values['content_mode'], ['', 'blocks'], true)) {
            $errors['block_stack_json'] = 'This editor mode is not recognized. Reload the page and try again.';
        }
        if (($values['content_mode'] ?? '') === 'blocks' && !isset($values['block_stack_json'])) {
            $errors['block_stack_json'] = 'The block stack is missing from this save. Reload the page and try again.';
        }
        if (isset($values['form_layout']) && !in_array($values['form_layout'], ['split', 'stacked'], true)) {
            $errors['form_layout'] = 'Choose a contact form layout.';
        }
        if (isset($values['hide_from_navigation']) && !in_array($values['hide_from_navigation'], ['0', '1'], true)) {
            $errors['hide_from_navigation'] = 'Choose whether this page appears in the site menu.';
        }
        if (isset($values['form_phone']) && !in_array($values['form_phone'], ['optional', 'hidden'], true)) {
            $errors['form_phone'] = 'Choose whether to show the phone field.';
        }
        if (isset($values['exclude_from_search']) && !in_array($values['exclude_from_search'], ['0', '1'], true)) {
            $errors['exclude_from_search'] = 'Choose whether to ask search engines not to show this page.';
        }
        return ['values' => $values, 'errors' => $errors, 'too_large' => false];
    }

    /**
     * @param array<mixed> $context Already authorized for this request's customer/service/page.
     * @param array<string, string> $values
     * @param array<string, string> $errors
     * @return array<mixed>
     */
    public function restore(array $context, array $values, array $errors): array
    {
        $page = (array) $context['page'];
        foreach (['title', 'slug', 'seo_title', 'seo_description', 'hide_from_navigation', 'share_card'] as $field) {
            if (array_key_exists($field, $values)) {
                $page[$field] = $values[$field];
            }
        }
        if (array_key_exists('is_homepage', $values)) {
            $page['is_homepage'] = !empty($values['is_homepage']) ? 1 : 0;
        }
        if (isset($values['exclude_from_search'])) {
            $page['exclude_from_search'] = $values['exclude_from_search'];
        }
        $context['page'] = $page;
        $context['editor'] = array_replace((array) $context['editor'], array_intersect_key($values, (array) $context['editor']));
        if (isset($context['access_editor'])) {
            $context['access_editor'] = array_replace((array) $context['access_editor'], array_intersect_key($values, (array) $context['access_editor']));
        }
        if (($values['content_mode'] ?? null) === 'blocks' && isset($values['block_stack_json'])) {
            $context['block_stack_submitted_json'] = $values['block_stack_json'];
            $context['block_stack'] = BuilderBlockStack::recover($values['block_stack_json']) ?? ($context['block_stack'] ?? null);
        }
        if (isset($errors['slug'], $values['slug']) && is_array($context['website'] ?? null)
            && is_array($context['website']['pages'] ?? null)) {
            $context['alternative_address'] = (new BuilderTemplateDraftPolicy())->alternativeAddress(
                $values['slug'], $context['website']['pages'], (int) ($page['id'] ?? 0)
            );
        }
        $context['draft_errors'] = $errors;
        $context['draft_unsaved'] = true;
        // Recovery never repeats a provider search, even if a query was posted.
        $context['pixabay'] = ['enabled' => false, 'query' => '', 'error' => null, 'results' => []];
        return $context;
    }
}
