<?php
declare(strict_types=1);

namespace App\Services;

use App\Application;
use DomainException;
use JsonException;
use PDO;
use RuntimeException;
use stdClass;

/** Saved authored content only. No publication, file copy, import or recovery operation. */
final class BuilderContentExport
{
    public const FORMAT = 'sitecritter-builder-content';
    public const FILENAME = 'sitecritter-builder-content.json';
    public const MAX_PAGES = 100;
    public const MAX_BYTES = 6291456;
    private const THEME_KEYS = ['accent', 'footer_text', 'default_seo_title', 'default_seo_description',
        'business_name', 'business_phone', 'business_email', 'business_address', 'social_links'];

    public function __construct(private readonly Application $app) {}

    public function download(int $customer, int $service): string
    {
        if ($customer < 1 || $service < 1) { throw new DomainException('Saved content is unavailable.', 404); }
        // Do not hydrate the full service workspace: submissions, accounts,
        // uploads, member information and provider configuration are not inputs.
        $query = $this->app->db()->pdo()->prepare(
            'SELECT s.service_type, pl.builder_enabled, w.id, w.builder_enrolled, w.name, w.theme_json,
                    wp.id AS page_id, wp.title, wp.slug, wp.seo_title, wp.seo_description, wp.is_homepage, r.content_json
             FROM services s JOIN customers c ON c.id = s.customer_id
             JOIN plans pl ON pl.id = s.plan_id JOIN websites w ON w.service_id = s.id
             LEFT JOIN website_pages wp ON wp.website_id = w.id
             LEFT JOIN website_page_revisions r ON r.id = wp.current_revision_id AND r.page_id = wp.id
             WHERE s.id = :service AND s.customer_id = :customer AND c.status = :active
             ORDER BY w.id, wp.is_homepage DESC, wp.id ASC LIMIT 101'
        );
        $query->execute(['service' => $service, 'customer' => $customer, 'active' => 'active']);
        $website = $query->fetch(PDO::FETCH_ASSOC);
        if (!is_array($website)
            || !BuilderEnrollmentPolicy::allows(['service_type' => $website['service_type'],
                'builder_enabled' => $website['builder_enabled'], 'website' => $website])) {
            throw new DomainException('Saved content is unavailable.', 404);
        }
        $name = $this->text($website['name']);
        $rawTheme = $website['theme_json'];
        if ($rawTheme !== null && $rawTheme !== '') {
            if (!is_string($rawTheme) || strlen($rawTheme) > self::MAX_BYTES
                || !$this->object($rawTheme) instanceof stdClass) { throw new RuntimeException('Saved settings could not be read.'); }
        }
        $settings = new BuilderSiteSettings();
        $theme = array_intersect_key($settings->hydrate($rawTheme), array_flip(self::THEME_KEYS));
        $theme['accent'] = BuilderSiteSettings::accentColor($theme['accent']) ?? '#0d6efd';
        // Scope and current revisions come from the same read statement. A
        // separately authorized site ID must never authorize a later tenant read.
        $pages = [];
        $page = $website;
        $bytes = 0;
        do {
            if ($page['id'] !== $website['id']) { throw new RuntimeException('Ambiguous saved website.'); }
            if ($page['page_id'] === null) { continue; }
            if (count($pages) === self::MAX_PAGES) { throw new RuntimeException('Too many saved pages.'); }
            if (!in_array($page['is_homepage'], [0, 1, '0', '1'], true)) { throw new RuntimeException('Invalid page metadata.'); }
            $record = ['title' => $this->text($page['title']), 'slug' => $this->text($page['slug']),
                'seo_title' => $page['seo_title'] === null ? null : $this->text($page['seo_title']),
                'seo_description' => $page['seo_description'] === null ? null : $this->text($page['seo_description']),
                'is_homepage' => (bool) $page['is_homepage'], 'content' => $this->schema($page['content_json'])];
            $bytes += strlen($this->encode($record));
            if ($bytes > self::MAX_BYTES) { throw new RuntimeException('Saved content exceeds the download limit.'); }
            $pages[] = $record;
        } while (($page = $query->fetch(PDO::FETCH_ASSOC)) !== false);
        $body = $this->encode(['format' => self::FORMAT, 'version' => 1,
            'access_rules_included' => false,
            'exclusions' => ['Access rules', 'Asset files', 'Published HTML', 'Submissions and member records',
                'Account and provider settings', 'Backup, import and restore instructions'],
            'website' => ['name' => $name, 'theme' => $theme], 'pages' => $pages]) . "\n";
        if (strlen($body) > self::MAX_BYTES) { throw new RuntimeException('Saved content exceeds the download limit.'); }
        return $body;
    }

    private function schema(mixed $raw): stdClass
    {
        // Stored JSON may expand Unicode accepted within the editor POST
        // budget. Bound stored and encoded content by the download ceiling.
        if (!is_string($raw) || strlen($raw) > self::MAX_BYTES) { throw new RuntimeException('Saved page could not be read.'); }
        $schema = $this->object($raw);
        if (!$schema instanceof stdClass || (property_exists($schema, 'version') && !in_array($schema->version, [1, 2], true))
            || !is_array($schema->sections ?? null) || !array_is_list($schema->sections)) {
            throw new RuntimeException('Saved page could not be read.');
        }
        // A content reference deliberately excludes page_access and operational
        // extensions. Keep authored objects, lists, nested values and block order.
        $content = new stdClass();
        foreach (get_object_vars($schema) as $key => $value) {
            if (in_array($key, ['version', 'theme', 'sections'], true)) { $content->{$key} = $value; }
        }
        return $content;
    }

    private function object(string $raw): mixed
    {
        try {
            $decoded = json_decode($raw, false, 64, JSON_THROW_ON_ERROR);
            // PHP's JSON decoder can round large integers/precise decimals to a
            // float. Refuse lossy content rather than quietly changing a value.
            // This scans numbers only; quoted strings are skipped linearly,
            // and structural validity is the decoder's authority.
            $before = $this->numbers($raw);
            $after = $this->numbers($this->encode($decoded));
            if ($before !== $after) { throw new RuntimeException('Saved numeric content cannot be represented faithfully.'); }
            return $decoded;
        } catch (JsonException $error) { throw new RuntimeException('Saved JSON could not be read.', 0, $error); }
    }

    /** @return list<string> */
    private function numbers(string $json): array
    {
        $result = [];
        $length = strlen($json);
        for ($position = 0; $position < $length; $position++) {
            if ($json[$position] === '"') {
                while (++$position < $length && $json[$position] !== '"') {
                    if ($json[$position] === '\\') { $position++; }
                }
                continue;
            }
            if ($json[$position] !== '-' && ($json[$position] < '0' || $json[$position] > '9')) { continue; }
            $size = strspn($json, '0123456789.eE+-', $position);
            $number = substr($json, $position, $size);
            $position += $size - 1;
            if (!str_contains($number, '.') && stripos($number, 'e') === false
                && filter_var($number, FILTER_VALIDATE_INT) === false) {
                throw new RuntimeException('Saved integer content exceeds the precision limit.');
            }
            $parts = preg_split('/[eE]/', $number);
            if ($parts === false) { throw new RuntimeException('Invalid saved number.'); }
            $exponent = $parts[1] ?? '0';
            if (strlen(ltrim($exponent, '+-0')) > 6) { throw new RuntimeException('Saved numeric content exceeds the precision limit.'); }
            $mantissa = $parts[0];
            $negative = str_starts_with($mantissa, '-');
            $mantissa = ltrim($mantissa, '-');
            $point = strpos($mantissa, '.');
            $power = (int) $exponent - ($point === false ? 0 : strlen($mantissa) - $point - 1);
            $digits = ltrim(str_replace('.', '', $mantissa), '0');
            if ($digits === '') { $result[] = '0'; continue; }
            $trimmed = rtrim($digits, '0');
            $power += strlen($digits) - strlen($trimmed);
            $result[] = ($negative ? '-' : '') . $trimmed . 'e' . $power;
        }
        return $result;
    }

    private function encode(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION, 64);
    }

    private function text(mixed $value): string
    {
        // Authoring and storage own field limits. Export must not impose a
        // second byte/character policy on legitimate saved metadata. The
        // complete JSON response still obeys the advertised byte ceiling.
        if (!is_string($value) || strlen($value) > self::MAX_BYTES || !mb_check_encoding($value, 'UTF-8')) {
            throw new RuntimeException('Saved text could not be read.');
        }
        return $value;
    }
}
