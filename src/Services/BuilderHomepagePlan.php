<?php

declare(strict_types=1);

namespace App\Services;

use JsonException;

/** Personalize a server-built starter. The browser never supplies a page schema. */
final class BuilderHomepagePlan
{
    // Keys map directly to the existing editor fields. Block limits are in UTF-8 bytes.
    private const TEXT = [
        'title' => [100, 'page title'],
        'hero_heading' => [300, 'headline'],
        'hero_subheading' => [800, 'short line'],
        'hero_body' => [16000, 'introduction'],
        'button_label' => [120, 'button text'],
        'form_heading' => [300, 'form heading'],
        'form_intro' => [4000, 'form introduction'],
        'form_submit_label' => [120, 'send button text'],
        'form_success_message' => [1200, 'thank you message'],
    ];

    /**
     * @param array<mixed> $context From createPageDraftForCustomerService with a catalog design.
     * @return array{draft:array<mixed>,fields:array<string,string>,version:string}
     */
    public static function prepare(array $context, string $identity, mixed $input): array
    {
        $blocks = $context['block_stack'];
        $last = is_array($blocks) ? count($blocks) - 1 : 0;
        if ($last < 1 || ($blocks[0]['type'] ?? '') !== 'hero' || ($blocks[$last]['type'] ?? '') !== 'form'
            || empty($blocks[$last]['enabled'])) {
            throw new BuilderPageValidationException(['design' => 'Choose a design with an opening and a contact form.']);
        }

        $fields = ['title' => 'Home', 'destination' => 'contact', 'address' => ''];
        foreach (self::TEXT as $key => $_) {
            if ($key !== 'title') {
                $fields[$key] = (string) $context['editor'][$key];
            }
        }
        $fields['form_phone'] = (string) $context['editor']['form_phone'];
        $fields = self::validated($fields, $input);
        $url = self::destination($fields['destination'], $fields['address']);
        $blocks[0]['heading'] = $fields['hero_heading'];
        $blocks[0]['subheading'] = $fields['hero_subheading'];
        $blocks[0]['body'] = $fields['hero_body'];
        $blocks[0]['button'] = ['label' => $fields['button_label'], 'url' => $url];

        // Leave the form's choice, message prompts, layout and all mixed sections intact.
        $blocks[$last]['heading'] = $fields['form_heading'];
        $blocks[$last]['intro'] = $fields['form_intro'];
        $blocks[$last]['submit_label'] = $fields['form_submit_label'];
        $blocks[$last]['success_message'] = $fields['form_success_message'];
        $blocks[$last]['collect_phone'] = $fields['form_phone'] === 'optional';

        $context['block_stack'] = BuilderBlockStack::parse(json_encode($blocks, JSON_THROW_ON_ERROR), [], '');
        $context['page']['title'] = $fields['title'];
        $context['editor'] = array_replace(
            $context['editor'], array_intersect_key($fields, $context['editor']), ['button_url' => $url]
        );
        $version = hash('sha256', json_encode([
            $identity, $context['website']['name'], $context['website']['theme'], $context['page'],
            $context['editor']['accent_color'], $context['block_stack'],
        ], JSON_THROW_ON_ERROR));
        return ['draft' => $context, 'fields' => $fields, 'version' => $version];
    }

    /**
     * @param array<string,string> $defaults
     * @return array<string,string>
     */
    private static function validated(array $defaults, mixed $input): array
    {
        try {
            $edits = is_string($input) && strlen($input) <= 65536
                ? json_decode($input, false, 3, JSON_THROW_ON_ERROR) : null;
        } catch (JsonException) {
            $edits = null;
        }
        if (!$edits instanceof \stdClass) {
            throw new BuilderPageValidationException(['design' => 'Reopen setup and check the design.']);
        }
        foreach ((array) $edits as $key => $value) {
            if (!isset($defaults[$key]) || !is_string($value)
                || preg_match('/[\x00-\x09\x0b\x0c\x0e-\x1f\x7f]/', $value)
                || (!in_array($key, ['hero_body', 'form_intro', 'form_success_message'], true)
                    && preg_match('/[\r\n]/', $value))) {
                throw new BuilderPageValidationException(['design' => 'Check your homepage text and try again.']);
            }
            $defaults[$key] = trim(str_replace(["\r\n", "\r"], "\n", $value));
        }
        foreach (self::TEXT as $field => [$limit, $label]) {
            if ($defaults[$field] === '' && !in_array($field, ['hero_subheading', 'hero_body', 'form_intro'], true)) {
                throw new BuilderPageValidationException([$field => "Enter the {$label}."]);
            }
            if (strlen($defaults[$field]) > $limit) {
                throw new BuilderPageValidationException([$field => "Shorten the {$label} to fit this block."]);
            }
        }
        if (!in_array($defaults['form_phone'], ['hidden', 'optional'], true)) {
            throw new BuilderPageValidationException(['form_phone' => 'Check the optional phone field.']);
        }
        return $defaults;
    }

    private static function destination(string $type, string $address): string
    {
        if ($type === 'contact' && $address === '') {
            return '#contact';
        }
        if ($type === 'phone') {
            $number = str_replace([' ', '-', '(', ')'], '', $address);
            if (!preg_match('/^\+?[0-9]{7,15}$/D', $number)) {
                throw new BuilderPageValidationException(['address' => 'Enter a phone number with 7 to 15 digits.']);
            }
            return 'tel:' . $number;
        }
        if ($type === 'email') {
            if (!filter_var($address, FILTER_VALIDATE_EMAIL) || preg_match('/[?#%&"\\\\]/', $address)) {
                throw new BuilderPageValidationException(['address' => 'Enter a single email address.']);
            }
            return 'mailto:' . $address;
        }
        if ($type === 'web') {
            if (strlen($address) > 2048 || !str_starts_with($address, 'https://')
                || !filter_var($address, FILTER_VALIDATE_URL) || parse_url($address, PHP_URL_USER) !== null
                || str_contains($address, '\\')) {
                throw new BuilderPageValidationException(['address' => 'Use a full https:// link without sign-in details.']);
            }
            return $address;
        }
        throw new BuilderPageValidationException(['destination' => 'Choose where the button goes.']);
    }
}
