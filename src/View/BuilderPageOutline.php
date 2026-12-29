<?php

declare(strict_types=1);

namespace App\View;

use App\Services\BuilderBlockStack;
use App\Services\BuilderPageAccess;
use App\Services\BuilderPageNavigation;
use App\Services\BuilderPrivateProjectMedia;
use RuntimeException;

/**
 * A map of the current draft, not a claim about the live release. The overview
 * needs no customer copy, image paths, offer data or preview requests.
 * @psalm-api Used by the customer Builder page browser.
 */
final readonly class BuilderPageOutline
{
    public const SECTIONS = [
        'hero' => 'Hero', 'content' => 'Text', 'features' => 'Features', 'gallery' => 'Gallery',
        'form' => 'Form', 'cta' => 'Call to action', 'faq' => 'FAQ', 'facts' => 'Facts',
        'cards' => 'Cards', 'process' => 'Steps', 'testimonials' => 'Testimonials', 'pricing' => 'Pricing',
    ];

    public const FILTERS = [
        'members' => 'Members only', 'unlisted' => 'Hidden from menu',
        'held' => 'Draft-only blocks', 'unknown' => 'Outline unavailable',
    ] + self::SECTIONS;

    /**
     * @param list<string> $sections
     * @param list<int> $positions Original one-based positions for structured drafts.
     */
    private function __construct(
        public bool $readable = false,
        public bool $members = false,
        public bool $unlisted = false,
        public int $held = 0,
        public array $sections = [],
        public array $positions = [],
        public bool $privatePictures = false,
    ) {
    }

    /** @param array<string,mixed> $page */
    public static function fromPage(array $page): self
    {
        $raw = $page['current_content_json'] ?? null;
        if (!is_string($raw) || BuilderPageVersion::revision($page['current_revision_id'] ?? null) === null) {
            return new self();
        }
        $schema = json_decode($raw, true);
        if (!is_array($schema)) {
            return new self();
        }
        try {
            if (BuilderPageAccess::policy($schema) !== null) {
                return new self(readable: true, members: true);
            }
        } catch (RuntimeException) {
            return new self();
        }

        $classic = ($schema['version'] ?? null) === 1;
        $blocks = $classic ? ($schema['sections'] ?? null) : BuilderBlockStack::stored($schema);
        if (!is_array($blocks) || !array_is_list($blocks) || count($blocks) > BuilderBlockStack::MAX_BLOCKS) {
            return new self();
        }
        $sections = $positions = [];
        $held = 0;
        $privatePictures = false;
        foreach ($blocks as $index => $block) {
            if (!is_array($block) || !is_string($block['type'] ?? null) || !isset(self::SECTIONS[$block['type']])) {
                return new self();
            }
            $privatePictures = $privatePictures || BuilderPrivateProjectMedia::placements($block) !== [];
            if (($block['draft_only'] ?? false) === true) {
                ++$held;
                continue;
            }
            $type = $block['type'];
            // Classic drafts also store empty editor fields and disabled forms.
            if ($type === 'form' && ($block['enabled'] ?? false) !== true) {
                continue;
            }
            if ($classic && empty($block['heading']) && empty($block['body']) && empty($block['items'])
                && empty($block['image_url']) && empty($block['button']['url']) && $type !== 'form') {
                continue;
            }
            $sections[] = $type;
            if (!$classic) $positions[] = $index + 1;
        }
        return new self(true, false, BuilderPageNavigation::hidden($schema), $held, $sections, $positions, $privatePictures);
    }

    public function canPreview(): bool
    {
        return $this->readable && !$this->members;
    }

    public function canCopy(): bool
    {
        return $this->canPreview() && !$this->privatePictures;
    }

    /** @return list<string> One hit per page, even for repeated blocks. */
    public function filters(): array
    {
        $keys = $this->sections;
        if (!$this->readable) {
            $keys[] = 'unknown';
        }
        if ($this->members) {
            $keys[] = 'members';
        }
        if ($this->held > 0) {
            $keys[] = 'held';
        }
        if ($this->unlisted) {
            $keys[] = 'unlisted';
        }
        return array_values(array_unique($keys));
    }
}
