<?php

declare(strict_types=1);

namespace App\View;

use App\Application;
use App\Services\PlatformSuperAdmin;
use RuntimeException;

class View
{
    public function __construct(
        private readonly string $basePath,
        private readonly Application $app
    ) {
    }

    /**
     * @param array<mixed> $data
     */
    public function render(string $template, array $data = [], string $layout = 'layouts/app'): string
    {
        $shared = [
            'app' => $this->app,
            'authUser' => $this->app->auth()->user(),
            'flashes' => consume_flashes(),
        ];

        $content = $this->renderFile($template, array_merge($shared, $data));

        $layoutData = ['content' => $content];
        if ($layout === 'layouts/app') {
            $pageLabel = match ($template) {
                'auth/forgot-password' => 'Reset password',
                'auth/reset-password' => 'Choose a new password',
                'customer/dashboard' => 'Dashboard',
                'customer/catalog' => 'Plans',
                'customer/service-detail' => 'Service overview',
                'customer/site-connection' => 'Website connection',
                'customer/site-connection-unavailable' => 'Website connection unavailable',
                'customer/media-index' => 'Media',
                'customer/media-unavailable' => 'Media unavailable',
                'customer/articles-unavailable' => 'Articles unavailable',
                'customer/forum-unavailable' => 'Forum unavailable',
                'customer/messages-unavailable' => 'Messages unavailable',
                'customer/store-products-unavailable' => 'Products unavailable',
                'customer/paid-access-unavailable' => 'Offer drafts unavailable',
                'customer/paid-members-index' => 'Members',
                'customer/paid-member-detail' => 'Member access',
                'customer/paid-member-choices' => 'Choose member access',
                'customer/paid-member-review' => 'Review member access',
                'customer/paid-member-code' => 'Member sign-in code',
                'customer/paid-member-remove' => 'Revoke member access',
                'customer/paid-member-recovery' => 'Review saved member change',
                'customer/paid-members-unavailable' => 'Member workspace unavailable',
                'customer/statistics-error' => 'Statistics unavailable',
                default => '',
            };
            $brand = (new PlatformSuperAdmin($this->app))->configuredDisplayName();
            $layoutData['platformDisplayName'] = $brand;
            $appLabel = $brand ?? (string) $this->app->config('name');
            $layoutData['documentTitle'] = $pageLabel === '' ? $appLabel : $pageLabel . ' | ' . $appLabel;
        }

        return $this->renderFile($layout, array_merge($shared, $data, $layoutData));
    }

    /**
     * Render only known workspace files; templates bind their named inputs
     * directly and workspace payloads are never imported into the layout.
     *
     * @param array<string,mixed> $data
     */
    public function renderBoundWorkspace(string $template, array $data): string
    {
        $file = match ($template) {
            'customer/builder-publication' => '/customer/builder-publication.php',
            'customer/article-editor' => '/customer/article-editor.php',
            'customer/store-quote-editor' => '/customer/store-quote-editor.php',
            'customer/article-source-import-error' => '/customer/article-source-import-error.php',
            'customer/store-quote-variant-picker' => '/customer/store-quote-variant-picker.php',
            default => throw new RuntimeException('Unsupported bound workspace: ' . $template),
        };
        $app = $this->app;
        $authUser = $app->auth()->user();
        $flashes = consume_flashes();
        $content = $this->renderBoundWorkspaceFile($file, $data, $authUser);
        $platformDisplayName = (new PlatformSuperAdmin($app))->configuredDisplayName();
        $documentTitle = $platformDisplayName ?? (string) $app->config('name');
        ob_start();
        try {
            require $this->basePath . '/layouts/app.php';
            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }

    /**
     * @param array<string,mixed> $workspaceFields
     * @param array<mixed>|null $authUser
     */
    private function renderBoundWorkspaceFile(string $file, array $workspaceFields, ?array $authUser): string
    {
        ob_start();
        try {
            require $this->basePath . $file;
            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }

    /** @param array<mixed> $data */
    public function renderStandalone(string $template, array $data): string
    {
        return $this->renderFile($template, $data);
    }

    /**
     * @param array<mixed> $data
     */
    private function renderFile(string $template, array $data = []): string
    {
        $file = $this->basePath . '/' . trim($template, '/') . '.php';

        if (!is_file($file)) {
            throw new RuntimeException('View not found: ' . $template);
        }

        unset($data['workspaceFields']);
        extract($data, EXTR_SKIP);

        ob_start();
        require $file;

        return (string) ob_get_clean();
    }
}
