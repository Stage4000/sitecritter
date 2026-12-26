<?php

declare(strict_types=1);

namespace App\View;

use App\Application;
use App\Support\CsrfToken;

final class ArticleSourceImportView
{
    /**
     * Produce only the data the unsaved preview needs. A workspace-wide record
     * must not select a saved draft, a recovery mode, or renderer context.
     *
     * @param array<mixed> $workspace
     * @param array{values:array<string,mixed>,photosOmitted:int} $prepared
     * @return array<string,mixed>
     */
    public static function previewData(int $serviceId, array $workspace, array $prepared): array
    {
        $site = $workspace['website'] ?? null;
        if (!is_array($site) || !is_string($site['name'] ?? null)) {
            throw new \RuntimeException('The article preview workspace is unavailable.');
        }
        $assetRows = is_array($workspace['assets'] ?? null) ? $workspace['assets'] : [];
        $assets = array_values(array_filter(array_map(
            static function (mixed $asset): ?array {
                if (!is_array($asset) || !is_int($asset['id'] ?? null) || !is_string($asset['original_name'] ?? null)) {
                    return null;
                }
                return ['id' => $asset['id'], 'original_name' => $asset['original_name']];
            },
            $assetRows,
        ), is_array(...)));
        $topics = is_array($workspace['savedTopics'] ?? null) ? $workspace['savedTopics'] : [];

        return [
            'service' => ['id' => $serviceId],
            'website' => ['name' => $site['name']],
            'assets' => $assets,
            'savedTopics' => array_values(array_filter($topics, is_string(...))),
            'savedTopicsLimited' => ($workspace['savedTopicsLimited'] ?? false) === true,
            'canEdit' => ($workspace['canEdit'] ?? false) === true,
            'values' => $prepared['values'],
            'revision' => 0,
            'notice' => '',
            'unsaved' => true,
            'articleSourcePhotosOmitted' => $prepared['photosOmitted'],
            'articleSourcePreview' => true,
            'workspaceSection' => 'articles',
            'workspaceArticleIndex' => false,
            'message' => null,
        ];
    }

    public static function rejection(Application $app, int $serviceId, string $destination, string $notice): string
    {
        return DefaultLayout::renderContent($app, self::rejectionBody($serviceId, $destination, $notice));
    }

    public static function rejectionBody(int $serviceId, string $destination, string $notice): string
    {
        ob_start();
        try {
?><div class="site-workspace">
    <h1>Open an article source</h1>
    <p role="alert"><?= self::escape($notice) ?> Nothing was saved or published.</p>
    <p><a class="site-link d-inline-flex align-items-center" style="min-height:44px" href="/services/<?= $serviceId ?>/articles">Back to saved drafts</a></p>
    <?= self::form($serviceId, $destination) ?>
</div>
<?php
            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }

    public static function form(int $serviceId, string $destination): string
    {
        ob_start();
        try {
?><form data-article-source-import method="post" enctype="multipart/form-data" action="/services/<?= $serviceId ?>/articles/import-source">
    <?= CsrfToken::input() ?>
    <div class="mb-3">
        <label class="form-label" for="article-source-file">SiteCritter article source file</label>
        <input class="form-control" id="article-source-file" type="file" name="article_source" accept=".json,application/json" aria-describedby="article-source-help" required>
        <p class="form-text" id="article-source-help">Choose a JSON source downloaded from a saved SiteCritter article (up to 128 KB). Text and supported sections carry over; photos, publication and schedules do not.</p>
    </div>
    <div class="mb-3">
        <label class="form-label" for="article-source-destination">Destination article web address ending</label>
        <input class="form-control" id="article-source-destination" name="destination_slug" value="<?= self::escape($destination) ?>" maxlength="150"
            pattern="[a-z0-9]+(-[a-z0-9]+)*" aria-describedby="article-source-destination-help" required>
        <p class="form-text" id="article-source-destination-help">For example, garden-notes. The old address isn’t reused automatically. No existing draft or live article is replaced.</p>
    </div>
    <button class="btn btn-primary" type="submit">Open in new draft editor</button>
</form>
<?php
            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }
}
