<?php
declare(strict_types=1);

namespace App\Services;

/** Public presentation fields only; never raw theme JSON or provider credentials. */
final class BuilderSettingsSnapshot
{
    /**
     * @param array<mixed> $website
     * @return array{identity:string,version:string,values:array<string,string>}
     */
    public static function forWebsite(array $website, int $service): array
    {
        $settings = new BuilderSiteSettings();
        $theme = $settings->hydrateStored($website['theme'] ?? $website['theme_json'] ?? null);
        $accent = BuilderSiteSettings::accentColor($theme['accent']) ?? '#0d6efd';
        if (strlen($accent) === 4) $accent = '#' . $accent[1] . $accent[1] . $accent[2] . $accent[2] . $accent[3] . $accent[3];
        $values = ['website_name' => (string) $website['name'], 'accent_color' => strtolower($accent), 'font_pair' => $theme['font_pair']];
        foreach (['content_language', 'footer_text', 'default_seo_title', 'default_seo_description', 'business_name', 'business_phone', 'business_email', 'business_address'] as $field) {
            $values[$field] = (string) $theme[$field];
        }
        foreach (BuilderTextTypography::settingChoices() as $key => $choices) $values[$key] = (string) $theme[$key];
        $business = (string) $theme['business_name'];
        $values['business_name'] = $business !== '' ? $business : $values['website_name'];
        $publicLinks = (new BuilderSettingsSubmission())->read(['website_name'=>$values['website_name'], 'social_links'=>$settings->socialLinksToText($theme)]);
        $values['social_links'] = $publicLinks['values']['social_links'] ?? '';
        foreach ($values as &$value) $value = str_replace(["\r\n", "\r"], "\n", $value);
        unset($value);
        $identity = $service . ':' . $website['id'];
        return ['identity' => $identity, 'version' => hash('sha256', json_encode([$identity, $values], JSON_THROW_ON_ERROR)), 'values' => $values];
    }
}
