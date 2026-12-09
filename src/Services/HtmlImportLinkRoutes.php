<?php

declare(strict_types=1);

namespace App\Services;

/** Source archive addresses that can be translated to an admitted native page. */
final class HtmlImportLinkRoutes
{
    /** @var string */
    private const ROOT = '/';
    /** @var array<string,string> */
    private array $files = [];
    /** @var array<string,string> */
    private array $directories = [];
    /** @var array<string,true> */
    private array $nativeRoutes = [];
    private string $prefix = '';

    /**
     * @param array<int,string> $files
     * @param array<int,string> $routes
     */
    public function __construct(array $files, array $routes)
    {
        foreach ($routes as $index => $slug) {
            if ($slug === self::ROOT && isset($files[$index])) {
                $separator = strrpos($files[$index], '/');
                $this->prefix = $separator === false ? '' : substr($files[$index], 0, $separator + 1);
                break;
            }
        }
        foreach ($routes as $index => $slug) {
            if (!isset($files[$index])) {
                continue;
            }
            $relative = substr($files[$index], strlen($this->prefix));
            $this->files[$relative] = $slug;
            $this->nativeRoutes[$slug] = true;
            if (preg_match('~(?:^|/)index\\.html?$~iD', $relative) === 1) {
                $separator = strrpos($relative, '/');
                $directory = $separator === false ? '' : substr($relative, 0, $separator);
                $this->directories[$directory] = $slug;
            }
        }
    }

    public function target(string $sourceFile, string $href): ?string
    {
        // A URL with an origin, escapes, parameters or an anchor does not
        // represent an exact saved Builder page. Never guess its meaning.
        if ($href === '' || strlen($href) > 512 || str_contains($href, '//')
            || preg_match('~^[A-Za-z0-9./-]+$~D', $href) !== 1) {
            return null;
        }
        $source = substr($sourceFile, strlen($this->prefix));
        $separator = strrpos($source, '/');
        $parents = str_starts_with($href, '/') || $separator === false ? [] : explode('/', substr($source, 0, $separator));
        $path = ltrim($href, '/');
        $directory = str_ends_with($path, '/') || $path === '' || preg_match('~(?:^|/)\\.\\.?$~D', $path) === 1;
        foreach (explode('/', rtrim($path, '/')) as $part) {
            if ($part === '.') {
                continue;
            }
            if ($part === '..') {
                if ($parents === []) {
                    return null;
                }
                array_pop($parents);
                continue;
            }
            if ($part === '' && $path !== '') {
                return null;
            }
            if ($part !== '') {
                $parents[] = $part;
            }
        }
        $resolved = implode('/', $parents);
        if ($directory) {
            return $this->directories[$resolved] ?? null;
        }

        $native = '/' . $resolved;
        return $this->files[$resolved] ?? $this->directories[$resolved] ?? (isset($this->nativeRoutes[$native]) ? $native : null);
    }
}
