<?php

declare(strict_types=1);

namespace App\View;

use App\Application;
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

        return $this->renderFile($layout, array_merge($shared, $data, ['content' => $content]));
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

        extract($data, EXTR_SKIP);

        ob_start();
        require $file;

        return (string) ob_get_clean();
    }
}
