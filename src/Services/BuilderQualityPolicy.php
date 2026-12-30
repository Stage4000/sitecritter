<?php

declare(strict_types=1);

namespace App\Services;

class BuilderQualityPolicy
{
    final public const MAX_BLOCK_TOKEN_BYTES = 80;
    private const MAX_UPLOAD_ENTRIES = 16384;

    private ?string $indexedUploadDirectory = null;

    /** @var array<string, string>|null */
    private ?array $indexedUploadPaths = null;

    /**
     * @param array<mixed> $schema
     * @return array{errors: list<string>, warnings: list<string>, publish_blocked: bool}
     */
    public function evaluatePage(array $schema, string $uploadsRoot = '', ?int $serviceId = null): array
    {
        $blocks = BuilderBlockStack::stored($schema);
        if ($blocks !== null) {
            return $this->evaluateBlocks($blocks, $uploadsRoot, $serviceId);
        }

        $errors = [];
        $warnings = [];

        $hero = $this->sectionByType($schema, 'hero');
        $content = $this->sectionByType($schema, 'content');
        $features = $this->sectionByType($schema, 'features');
        $gallery = $this->sectionByType($schema, 'gallery');
        $form = $this->sectionByType($schema, 'form');

        $heroHeading = trim((string) ($hero['heading'] ?? ''));
        $heroSubheading = trim((string) ($hero['subheading'] ?? ''));
        $heroBody = trim((string) ($hero['body'] ?? ''));
        $contentBody = trim((string) ($content['body'] ?? ''));

        if ($heroHeading === '') {
            $errors[] = 'Hero headline is required for a stable mobile and desktop layout.';
        }

        if (strlen($heroHeading) > 96) {
            $errors[] = 'Hero headline is too long and likely to wrap poorly on phones. Keep it under 96 characters.';
        } elseif (strlen($heroHeading) > 72) {
            $warnings[] = 'Hero headline is long. Keep it under 72 characters for cleaner mobile wrapping.';
        }

        if (strlen($heroSubheading) > 220) {
            $errors[] = 'Hero subheading is too long for responsive hero spacing. Keep it under 220 characters.';
        } elseif (strlen($heroSubheading) > 160) {
            $warnings[] = 'Hero subheading is long and may reduce above-the-fold clarity on phones.';
        }

        $buttonLabel = trim((string) (($hero['button']['label'] ?? '')));
        if ($buttonLabel !== '' && strlen($buttonLabel) > 26) {
            $warnings[] = 'Call-to-action button label is long and may overflow narrow buttons on mobile.';
        }

        $featureItems = array_values(array_filter(array_map(
            static fn (mixed $item): string => trim((string) $item),
            (array) ($features['items'] ?? [])
        )));
        if (count($featureItems) > 6) {
            $warnings[] = 'Feature list has more than 6 items. Large lists tend to look crowded on mobile.';
        }
        if (count($featureItems) === 0) {
            $warnings[] = 'Feature section is empty. Consider adding at least 2-3 highlights.';
        }

        foreach ($featureItems as $item) {
            if (strlen($item) > 68) {
                $warnings[] = 'A feature bullet is long and may create awkward wrapping on small screens.';
                break;
            }
        }

        $galleryItems = array_values(array_filter(array_map(
            static fn (mixed $item): string => trim((string) $item),
            (array) ($gallery['items'] ?? [])
        )));
        if (count($galleryItems) > 8) {
            $warnings[] = 'Gallery has more than 8 images. Large galleries can make mobile pages feel heavy.';
        }

        $textBlocks = [
            $heroHeading,
            $heroSubheading,
            $heroBody,
            trim((string) ($content['heading'] ?? '')),
            $contentBody,
            trim((string) ($features['heading'] ?? '')),
            trim((string) ($gallery['heading'] ?? '')),
            trim((string) ($form['heading'] ?? '')),
            trim((string) ($form['intro'] ?? '')),
        ];

        foreach ($featureItems as $item) {
            $textBlocks[] = $item;
        }

        foreach ($textBlocks as $text) {
            $maxToken = $this->longestTokenLength($text);

            if ($maxToken > 80) {
                $errors[] = 'Very long unbroken text was detected. Add spaces or shorter words to prevent mobile overflow.';
                break;
            }

            if ($maxToken > 46) {
                $warnings[] = 'Long unbroken text may overflow on smaller screens.';
                // Keep scanning: a later block may exceed the publish-blocking limit.
            }
        }

        if ($heroBody === '' && $contentBody === '' && $featureItems === []) {
            $errors[] = 'Page needs meaningful content beyond headings before publishing.';
        }

        $this->evaluateImageQuality($hero['image_url'] ?? null, 'Hero image', $warnings, $uploadsRoot, $serviceId, true);

        foreach ($galleryItems as $galleryImage) {
            $this->evaluateImageQuality($galleryImage, 'Gallery image', $warnings, $uploadsRoot, $serviceId, false);
        }

        return [
            'errors' => array_values(array_unique($errors)),
            'warnings' => array_values(array_unique($warnings)),
            'publish_blocked' => $errors !== [],
        ];
    }

    /**
     * @param list<array<string, mixed>> $blocks
     * @return array{errors: list<string>, warnings: list<string>, publish_blocked: bool}
     */
    private function evaluateBlocks(array $blocks, string $uploadsRoot, ?int $serviceId): array
    {
        $errors = [];
        $warnings = [];
        $meaningful = false;
        $headingBlock = null;
        foreach ($blocks as $index => $block) {
            if (($block['draft_only'] ?? null) === true) {
                continue;
            }
            $label = 'Block ' . ($index + 1);
            $type = ($block['type'] ?? '');
            $heading = trim((string) ($block['heading'] ?? ''));
            if ($heading !== '' && in_array($type, ['hero', 'content', 'cta'], true)) {
                $headingBlock ??= $index + 1;
            }
            $subheading = trim((string) ($block['subheading'] ?? ''));
            $body = trim((string) ($block['body'] ?? ''));
            $intro = trim((string) ($block['intro'] ?? ''));
            $image = (string) ($block['image_url'] ?? '');
            $items = (array) ($block['items'] ?? []);
            if ($type === 'form' && empty($block['enabled'])) {
                continue;
            }
            $pairedText = [];
            if ($type === 'faq') {
                foreach ((array) ($block['entries'] ?? []) as $entry) {
                    $question = trim((string) ($entry['question'] ?? ''));
                    $answer = trim((string) ($entry['answer'] ?? ''));
                    if ($question === '' || $answer === '') {
                        if ($question !== '' || $answer !== '') {
                            $warnings[] = $label . ': incomplete questions or answers will not appear.';
                        }
                        continue;
                    }
                    $pairedText[] = $question;
                    $pairedText[] = $answer;
                }
            }
            if ($type === 'facts') {
                foreach ((array) ($block['facts'] ?? []) as $fact) {
                    if (!is_array($fact)) {
                        continue;
                    }
                    $value = trim((string) ($fact['value'] ?? ''));
                    $name = trim((string) ($fact['label'] ?? ''));
                    if ($value !== '' && $name !== '') {
                        $pairedText[] = $value;
                        $pairedText[] = $name;
                    } elseif ($value !== '' || $name !== '') {
                        $warnings[] = $label . ': quick facts need both a value and a label to appear.';
                    }
                }
            }
            if ($type === 'pricing') {
                $completePricing = false;
                foreach ((array) ($block['plans'] ?? []) as $entryIndex=>$plan) {
                    if (!is_array($plan)) continue;
                    $name = trim((string) ($plan['heading'] ?? ''));
                    $price = trim((string) ($plan['price'] ?? ''));
                    $entryLabel = $label . ', package ' . ($entryIndex + 1);
                    if ($name !== '' && $price !== '') {
                        $completePricing = true;
                        foreach (['heading','price','unit','body','badge'] as $key) $pairedText[] = (string) ($plan[$key] ?? '');
                        foreach ((array) ($plan['features'] ?? []) as $feature) $pairedText[] = (string) $feature;
                        $pairedText[] = (string) ($plan['button']['label'] ?? '');
                    } elseif ($name !== '' || $price !== '' || !empty($plan['body']) || !empty($plan['features']) || !empty($plan['button']['url'])) {
                        $warnings[] = $entryLabel . ': complete its name and price for this package to appear.';
                    }
                    if ((trim((string) ($plan['button']['label'] ?? '')) === '') !== (trim((string) ($plan['button']['url'] ?? '')) === '')) {
                        $warnings[] = $entryLabel . ': complete both the link label and destination to show the button.';
                    }
                }
            }
            // Pricing's introduction is rendered only alongside a complete package.
            if ($type === 'pricing' && !$completePricing) $body = '';
            if (in_array($type, ['cards', 'process', 'testimonials'], true)) {
                $field = match ($type) { 'cards' => 'items', 'process' => 'steps', default => 'quotes' };
                foreach ((array) ($block[$field] ?? []) as $entryIndex => $entry) {
                    if (!is_array($entry)) { continue; }
                    $first = trim((string) ($entry[$type === 'testimonials' ? 'quote' : 'heading'] ?? ''));
                    $second = trim((string) ($entry[$type === 'testimonials' ? 'name' : 'body'] ?? ''));
                    $nestedImage = (string) ($entry['image_url'] ?? '');
                    $actionLabel = trim((string) ($entry['button']['label'] ?? ''));
                    $actionUrl = trim((string) ($entry['button']['url'] ?? ''));
                    $entryLabel = $label . ', entry ' . ($entryIndex + 1);
                    if ($first !== '' && $second !== '') {
                        $pairedText[] = $first;
                        $pairedText[] = $second;
                        $pairedText[] = (string) ($entry['role'] ?? '');
                        $pairedText[] = $actionLabel;
                    } elseif ($first !== '' || $second !== '' || $nestedImage !== '' || $actionLabel !== '' || $actionUrl !== '' || !empty($entry['role'])) {
                        $warnings[] = $entryLabel . ': complete both required text fields for this entry to appear.';
                    }
                    if (($actionLabel === '') !== ($actionUrl === '')) {
                        $warnings[] = $entryLabel . ': add both a link label and destination for the action to appear.';
                    }
                    if ($nestedImage !== '') {
                        $imageWarnings = [];
                        $this->evaluateImageQuality($nestedImage, $entryLabel . ' image', $imageWarnings, $uploadsRoot, $serviceId, false);
                        foreach ($imageWarnings as $warning) {
                            $warnings[] = str_replace('A gallery image', $entryLabel . ' image', $warning);
                        }
                    }
                }
            }
            $cta = $type === 'cta' && trim((string) ($block['button']['label'] ?? '')) !== ''
                && trim((string) ($block['button']['url'] ?? '')) !== '';
            // Headings are optional in a stack. Useful copy, media, paired text,
            // actions, and forms count without a mandatory hero.
            $meaningful = $meaningful || $body !== '' || $subheading !== '' || $intro !== ''
                || $image !== '' || (in_array($type, ['features', 'gallery'], true) && $items !== []) || $cta || $pairedText !== [] || ($type === 'form' && !empty($block['enabled']));
            if ($type === 'hero' && strlen($heading) > 96) {
                $errors[] = $label . ': keep the hero headline under 96 characters.';
            }
            if ($type === 'hero' && strlen($subheading) > 220) {
                $errors[] = $label . ': keep the hero subheading under 220 characters.';
            }
            if (($type === 'features' && count($items) > 6) || ($type === 'gallery' && count($items) > 8)) {
                $warnings[] = $label . ': a large list or gallery may feel crowded on phones.';
            }
            foreach ([$heading, $subheading, $body, $intro, ...($type === 'features' ? $items : []), ...$pairedText] as $text) {
                $length = $this->longestTokenLength((string) $text);
                if ($length > self::MAX_BLOCK_TOKEN_BYTES) {
                    $errors[] = $label . ': add spaces to very long words to prevent mobile overflow.';
                } elseif ($length > 46) {
                    $warnings[] = $label . ': a long unbroken word may wrap on smaller screens.';
                }
            }
            if ($image !== '') {
                $this->evaluateImageQuality($image, $label . ' image', $warnings, $uploadsRoot, $serviceId, $type === 'hero');
            }
            if ($type === 'gallery') {
                foreach ($items as $imagePath) {
                    $this->evaluateImageQuality($imagePath, $label . ' gallery image', $warnings, $uploadsRoot, $serviceId, false);
                }
            }
        }
        if (!$meaningful) {
            $errors[] = $headingBlock === null
                ? 'Add at least one block with content before publishing.'
                : 'Add body text to block ' . $headingBlock . ' or add a block with content. A heading alone is not enough to publish.';
        }
        return [
            'errors' => array_values(array_unique($errors)),
            'warnings' => array_values(array_unique($warnings)),
            'publish_blocked' => $errors !== [],
        ];
    }

    private function longestTokenLength(string $text): int
    {
        $tokens = preg_split('/\s+/', $text) ?: [];
        $maxLength = 0;

        foreach ($tokens as $token) {
            $clean = preg_replace('/[^\p{L}\p{N}_-]/u', '', $token) ?? '';
            $length = strlen($clean);
            if ($length > $maxLength) {
                $maxLength = $length;
            }
        }

        return $maxLength;
    }

    /**
     * @param list<string> $warnings
     */
    private function evaluateImageQuality(
        mixed $value,
        string $label,
        array &$warnings,
        string $uploadsRoot,
        ?int $serviceId,
        bool $heroImage
    ): void {
        $path = trim((string) $value);
        if ($path === '') {
            return;
        }

        $localPath = $this->findLocalUploadPath($path, $uploadsRoot, $serviceId);
        if ($localPath === null) {
            return;
        }

        if ($localPath === false || @lstat($localPath) === false) {
            $warnings[] = $label . ' points to a missing upload path.';
            return;
        }

        $dimensions = self::readLocalDimensions($localPath);
        if ($dimensions === false) {
            $warnings[] = $label . ' could not be inspected. Use JPG/PNG/WebP images for predictable rendering.';
            return;
        }

        $width = (int) $dimensions[0];
        $height = (int) $dimensions[1];
        if ($height < 1) {
            return;
        }

        $ratio = $width / $height;

        if ($heroImage) {
            if ($width < 1200) {
                $warnings[] = 'Hero image resolution is low for desktop displays. Use at least 1200px width.';
            }
            if ($ratio < 1.2 || $ratio > 2.4) {
                $warnings[] = 'Hero image aspect ratio is unusual and may crop awkwardly across devices.';
            }

            return;
        }

        if ($width < 640) {
            $warnings[] = 'A gallery image is low resolution and may appear blurry on larger screens.';
        }
        if ($ratio < 0.75 || $ratio > 2.0) {
            $warnings[] = 'A gallery image has an extreme aspect ratio and may look inconsistent in responsive grids.';
        }
    }

    /** Null means inspection is unavailable; false means the owned upload is missing. */
    private function findLocalUploadPath(string $path, string $uploadsRoot, ?int $serviceId): string|false|null
    {
        if ($serviceId === null || $serviceId < 1 || $uploadsRoot === '') {
            return null;
        }
        $prefix = '/uploads/service-' . $serviceId . '/';
        if (!str_starts_with($path, $prefix)) {
            return null;
        }
        $name = substr($path, strlen($prefix));
        if (!self::isUploadImageName($name)) {
            return null;
        }
        clearstatcache(true);
        $root = realpath($uploadsRoot);
        if ($root === false || $root === DIRECTORY_SEPARATOR || !is_dir($root)) {
            return null;
        }
        $directory = $root . '/service-' . $serviceId;
        if (is_link($directory)) {
            return null;
        }
        if (!file_exists($directory)) {
            return false;
        }
        if (realpath($directory) !== $directory || !is_dir($directory)) {
            return null;
        }

        if ($this->indexedUploadDirectory !== $directory) {
            $this->indexedUploadDirectory = $directory;
            $this->indexedUploadPaths = self::indexLocalUploadPaths($directory);
        }
        if ($this->indexedUploadPaths === null) {
            return null;
        }

        // Authored URLs select entries; they never construct the opened path.
        return $this->indexedUploadPaths[$name] ?? false;
    }

    private static function isUploadImageName(string $name): bool
    {
        return preg_match('/\A[a-zA-Z0-9_-]+\.(?:png|jpe?g|gif|webp)\z/iD', $name) === 1;
    }

    /** @return array<string, string>|null */
    private static function indexLocalUploadPaths(string $directory): ?array
    {
        $paths = [];
        $entries = 0;
        try {
            $iterator = new \FilesystemIterator($directory, \FilesystemIterator::SKIP_DOTS | \FilesystemIterator::CURRENT_AS_FILEINFO);
            /** @var \SplFileInfo $entry */
            foreach ($iterator as $entry) {
                if (++$entries > self::MAX_UPLOAD_ENTRIES) {
                    // Do not turn an incomplete inventory into missing-file warnings.
                    return null;
                }
                $name = $entry->getFilename();
                if (self::isUploadImageName($name)) {
                    $paths[$name] = $entry->getPathname();
                }
            }
        } catch (\UnexpectedValueException) {
            return null;
        }

        return $paths;
    }

    /** @return array{int,int}|false */
    private static function readLocalDimensions(string $path): array|false
    {
        // Quality reporting only needs image headers, not the entire upload.
        $limit = 512 * 1024;
        clearstatcache(true);
        $entry = @lstat($path);
        if ($entry === false || ($entry['mode'] & 0170000) !== 0100000 || $entry['nlink'] !== 1
            || $entry['size'] < 1 || realpath($path) !== $path) {
            return false;
        }
        $file = @fopen($path, 'rb');
        if ($file === false) {
            return false;
        }
        try {
            $opened = fstat($file);
            if ($opened === false || !self::sameInspectionFile($entry, $opened)) {
                return false;
            }
            $length = min($limit, $entry['size']);
            $bytes = @stream_get_contents($file, $length);
            $finished = fstat($file);
            clearstatcache(true);
            $current = @lstat($path);
            if (!is_string($bytes) || strlen($bytes) !== $length || $finished === false || $current === false
                || realpath($path) !== $path || !self::sameInspectionFile($entry, $finished)
                || !self::sameInspectionFile($entry, $current)) {
                return false;
            }
        } finally {
            fclose($file);
        }
        $dimensions = @getimagesizefromstring($bytes);
        return $dimensions === false ? false : [$dimensions[0], $dimensions[1]];
    }

    /**
     * @param array<mixed> $first
     * @param array<mixed> $second
     */
    private static function sameInspectionFile(array $first, array $second): bool
    {
        foreach (['dev', 'ino', 'mode', 'nlink', 'size', 'mtime', 'ctime'] as $key) {
            if ($first[$key] !== $second[$key]) {
                return false;
            }
        }
        return true;
    }

    /**
     * @param array<mixed> $schema
     * @return array<mixed>
     */
    private function sectionByType(array $schema, string $type): array
    {
        foreach ((array) ($schema['sections'] ?? []) as $section) {
            if (!is_array($section)) {
                continue;
            }

            if (($section['type'] ?? null) === $type) {
                return $section;
            }
        }

        return [];
    }
}
