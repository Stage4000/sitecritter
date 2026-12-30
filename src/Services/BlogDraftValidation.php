<?php
declare(strict_types=1);
namespace App\Services;

/** A rejected draft with no committed write; safe to correct explicitly. */
final class BlogDraftValidation extends \DomainException
{
    public const ADDRESS = 'Enter a short web address using letters and numbers.';
    public const INVALID_TEXT = 'Invalid article text.';
    public const BYTE_LIMITS = [
        'title' => 200,
        'slug' => 150,
        'summary' => 500,
        'seo_title' => 200,
        'seo_description' => 500,
        'author_name' => 120,
        'category' => 80,
        'alt_text' => 255,
    ];

    /**
     * Native maxlength counts UTF-16 units. Report the same byte lengths as
     * the draft validator, including line breaks as submitted by the browser.
     *
     * @param array<string, mixed> $values
     * @return array<string, int>
     */
    public static function overLimit(array $values): array
    {
        $over = [];
        foreach (self::BYTE_LIMITS as $field => $limit) {
            if (!isset($values[$field]) || !is_string($values[$field])) {
                continue;
            }
            $used = strlen($values[$field]);
            if ($used > $limit) {
                $over[$field] = $used;
            }
        }
        return $over;
    }
}
