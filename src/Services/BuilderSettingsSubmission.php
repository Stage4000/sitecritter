<?php

declare(strict_types=1);

namespace App\Services;

/** Public website presentation fields only; never provider credentials or session-backed recovery. */
class BuilderSettingsSubmission
{
    public const MAX_BYTES = 65536;
    /** @var list<string> */
    private const FIELDS = ['website_name', 'accent_color', 'font_pair', 'content_language', 'footer_text', 'default_seo_title', 'default_seo_description',
        'business_name', 'business_phone', 'business_email', 'business_address', 'social_links'];

    /**
     * @param array<mixed> $input
     * @param array<string,array<string,string>>|null $styleChoices
     * @return array{values: array<string, string>, errors: array<string, string>, too_large: bool}
     */
    public function read(array $input, ?array $styleChoices = null): array
    {
        $values = [];
        $errors = [];
        $bytes = 0;
        foreach (array_merge(self::FIELDS, array_keys(BuilderTextTypography::settingChoices())) as $field) {
            if (!array_key_exists($field, $input)) {
                continue;
            }
            if (!is_string($input[$field])) {
                $errors[$field] = 'Enter a single text value for ' . str_replace('_', ' ', $field) . '.';
                continue;
            }
            $bytes += strlen($input[$field]);
            if ($bytes > self::MAX_BYTES) {
                return ['values' => [], 'errors' => ['_form' => 'These settings exceed the 64 KiB limit and could not be retained. Use your browser Back button to recover the text, then shorten it before saving.'], 'too_large' => true];
            }
            if (preg_match('//u', $input[$field]) !== 1) {
                $errors[$field] = 'Enter valid UTF-8 text for ' . str_replace('_', ' ', $field) . '.';
                continue;
            }
            $values[$field] = $input[$field];
        }
        if (!isset($errors['website_name']) && trim($values['website_name'] ?? '') === '') {
            $errors['website_name'] = 'Enter a website name.';
        } elseif (isset($values['website_name']) && mb_strlen(trim($values['website_name']), 'UTF-8') > 255) {
            $errors['website_name'] = 'Use at most 255 characters for the website name.';
        }
        if (isset($values['accent_color']) && BuilderSiteSettings::accentColor($values['accent_color']) === null) $errors['accent_color'] = 'Choose a valid accent color.';
        if (isset($values['font_pair']) && !BuilderTypography::valid($values['font_pair'])) {
            $errors['font_pair'] = 'Choose one of the available typography styles.';
        }
        if (isset($values['content_language']) && BuilderSiteSettings::documentLanguage($values['content_language']) === null) {
            $errors['content_language'] = 'Choose one of the listed website content languages.';
            unset($values['content_language']);
        }
        foreach ($styleChoices ?? BuilderTextTypography::settingChoices() as $key => $choices) {
            if (isset($values[$key]) && !isset($choices[$values[$key]])) {
                $errors[$key] = 'Choose an available font or size.';
                unset($values[$key]);
            }
        }
        if (isset($values['business_email']) && trim($values['business_email']) !== ''
            && filter_var(trim($values['business_email']), FILTER_VALIDATE_EMAIL) === false) {
            $errors['business_email'] = 'Enter a valid public business email address.';
        }
        if (isset($values['social_links'])) {
            $retained = [];
            $settings = new BuilderSiteSettings();
            foreach (preg_split('/\r\n|\r|\n/', $values['social_links']) ?: [] as $index => $line) {
                if ($this->hasCredentials($line)) {
                    $errors['social_links'] = 'Links containing credentials were not retained. Re-enter a public profile URL without credentials.';
                    continue;
                }
                $retained[] = $line;
                if (trim($line) !== '' && $settings->socialLinkFromLine($line) === null) {
                    $errors['social_links'] ??= 'Enter a valid public profile URL on line ' . ($index + 1) . '.';
                }
            }
            $values['social_links'] = implode(PHP_EOL, $retained);
        }
        return ['values' => $values, 'errors' => $errors, 'too_large' => false];
    }

    private function hasCredentials(string $line): bool
    {
        preg_match_all('~(?:https?:)?//[^\s|]+~i', $line, $matches);
        $parts = explode('|', $line, 2);
        $candidate = trim($parts[count($parts) - 1]);
        if (preg_match('~^\S+$~', $candidate) === 1 && !str_contains($candidate, '://') && !str_starts_with($candidate, '//')) {
            $matches[0][] = 'https://' . $candidate;
        }
        foreach ($matches[0] as $url) {
            if (preg_match('~^(?:https?:)?//[^/\s]*@~i', $url) === 1) {
                return true;
            }
            $parts = parse_url($url);
            if (!is_array($parts)) {
                continue;
            }
            $parameters = array_merge(explode('&', (string) ($parts['query'] ?? '')), explode('&', (string) ($parts['fragment'] ?? '')));
            foreach ($parameters as $parameter) {
                $key = strtolower((string) preg_replace('/[^a-z]/i', '', rawurldecode(explode('=', $parameter, 2)[0])));
                if (in_array($key, ['token', 'accesstoken', 'authtoken', 'apikey', 'password', 'secret', 'clientsecret'], true)) {
                    return true;
                }
            }
        }
        return false;
    }
}
