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
     * Customer workspace payloads contain saved or submitted content. Bind
     * their values explicitly, without importing keys into either PHP scope.
     *
     * @param array<string,mixed> $data
     */
    public function renderBoundWorkspace(string $template, array $data): string
    {
        $app = $this->app;
        $authUser = $app->auth()->user();
        $flashes = consume_flashes();
        $content = match ($template) {
            'customer/builder-publication' => $this->renderPublicationWorkspace($data, $authUser),
            'customer/article-editor' => $this->renderArticleWorkspace($data, $authUser),
            'customer/store-quote-editor' => $this->renderQuoteWorkspace($data, $authUser),
            default => throw new RuntimeException('Unsupported bound workspace: ' . $template),
        };

        $platformDisplayName = (new PlatformSuperAdmin($app))->configuredDisplayName();
        $documentTitle = $platformDisplayName ?? (string) $app->config('name');
        ob_start();
        require $this->basePath . '/layouts/app.php';
        return (string) ob_get_clean();
    }

    /** @param array<string,mixed> $data
     * @param array<mixed>|null $authUser
     */
    private function renderPublicationWorkspace(array $data, ?array $authUser): string
    {
        $submitted = $data['submitted'] ?? null;
        $redirect_state = $data['redirect_state'] ?? null;
        $candidate = $data['candidate'] ?? null;
        $suggestion_tokens = $data['suggestion_tokens'] ?? null;
        $selected_only_page_paths = $data['selected_only_page_paths'] ?? null;
        $service = $data['service'] ?? null;
        $website = $data['website'] ?? null;
        $publication_error = $data['publication_error'] ?? null;
        $publication_notice = $data['publication_notice'] ?? null;
        $selected_error = $data['selected_error'] ?? null;
        $selected_page_bindings = $data['selected_page_bindings'] ?? null;
        $report = $data['report'] ?? null;
        $release_error = $data['release_error'] ?? null;
        $suggestions = $data['suggestions'] ?? null;
        $releases = $data['releases'] ?? null;
        $workspaceBuilderEditor = $data['workspaceBuilderEditor'] ?? null;
        $workspaceArticleIndex = $data['workspaceArticleIndex'] ?? null;
        $workspaceForumEditor = $data['workspaceForumEditor'] ?? null;
        $workspaceProductsIndex = $data['workspaceProductsIndex'] ?? null;
        $workspaceOfferIndex = $data['workspaceOfferIndex'] ?? null;
        $workspaceHasSiteRecord = $data['workspaceHasSiteRecord'] ?? null;
        $message = $data['message'] ?? null;
        ob_start();
        require $this->basePath . '/customer/builder-publication.php';
        return (string) ob_get_clean();
    }

    /** @param array<string,mixed> $data
     * @param array<mixed>|null $authUser
     */
    private function renderArticleWorkspace(array $data, ?array $authUser): string
    {
        $article = $data['article'] ?? null;
        $service = $data['service'] ?? null;
        $recoveryRequired = $data['recoveryRequired'] ?? null;
        $articleDraftListContext = $data['articleDraftListContext'] ?? null;
        $values = $data['values'] ?? null;
        $website = $data['website'] ?? null;
        $articleListReturnPath = $data['articleListReturnPath'] ?? null;
        $articleSourcePreview = $data['articleSourcePreview'] ?? null;
        $articleSourcePhotosOmitted = $data['articleSourcePhotosOmitted'] ?? null;
        $draftCopySource = $data['draftCopySource'] ?? null;
        $notice = $data['notice'] ?? null;
        $unsaved = $data['unsaved'] ?? null;
        $draftIdentity = $data['draftIdentity'] ?? null;
        $revision = $data['revision'] ?? null;
        $assets = $data['assets'] ?? null;
        $savedTopics = $data['savedTopics'] ?? null;
        $savedTopicsLimited = $data['savedTopicsLimited'] ?? null;
        $revisions = $data['revisions'] ?? null;
        $versionsBefore = $data['versionsBefore'] ?? null;
        $versionHistoryOpen = $data['versionHistoryOpen'] ?? null;
        $workspaceSection = $data['workspaceSection'] ?? null;
        $workspaceBuilderEditor = $data['workspaceBuilderEditor'] ?? null;
        $workspaceArticleIndex = $data['workspaceArticleIndex'] ?? null;
        $workspaceForumEditor = $data['workspaceForumEditor'] ?? null;
        $workspaceProductsIndex = $data['workspaceProductsIndex'] ?? null;
        $workspaceOfferIndex = $data['workspaceOfferIndex'] ?? null;
        $workspaceHasSiteRecord = $data['workspaceHasSiteRecord'] ?? null;
        $message = $data['message'] ?? null;
        $canEdit = $data['canEdit'] ?? null;
        ob_start();
        require $this->basePath . '/customer/article-editor.php';
        return (string) ob_get_clean();
    }

    /** @param array<string,mixed> $data
     * @param array<mixed>|null $authUser
     */
    private function renderQuoteWorkspace(array $data, ?array $authUser): string
    {
        $quantityInvalid = $data['quantityInvalid'] ?? null;
        $recovery = $data['recovery'] ?? null;
        $source = $data['source'] ?? null;
        $notice = $data['notice'] ?? null;
        $sourcePath = $data['sourcePath'] ?? null;
        $productListReturnPath = $data['productListReturnPath'] ?? null;
        $hasSelectedVariant = $data['hasSelectedVariant'] ?? null;
        $variantPickerPath = $data['variantPickerPath'] ?? null;
        $fromOlderChoices = $data['fromOlderChoices'] ?? null;
        $quotesPath = $data['quotesPath'] ?? null;
        $prefilledQuantity = $data['prefilledQuantity'] ?? null;
        $submittedQuantity = $data['submittedQuantity'] ?? null;
        $quotePath = $data['quotePath'] ?? null;
        $key = $data['key'] ?? null;
        $productRevision = $data['productRevision'] ?? null;
        $variantRevision = $data['variantRevision'] ?? null;
        $quantity = $data['quantity'] ?? null;
        $service = $data['service'] ?? null;
        $website = $data['website'] ?? null;
        $productsPath = $data['productsPath'] ?? null;
        $estimatesPath = $data['estimatesPath'] ?? null;
        $settingsPath = $data['settingsPath'] ?? null;
        $storeNavProductsUrl = $data['storeNavProductsUrl'] ?? null;
        $storeNavEstimatesUrl = $data['storeNavEstimatesUrl'] ?? null;
        $storeNavQuotesUrl = $data['storeNavQuotesUrl'] ?? null;
        $storeSettingsPath = $data['storeSettingsPath'] ?? null;
        $storeBackToWebsiteTools = $data['storeBackToWebsiteTools'] ?? null;
        $storePageDescription = $data['storePageDescription'] ?? null;
        $storeNavigationContext = $data['storeNavigationContext'] ?? null;
        $storeHideTabsForPrint = $data['storeHideTabsForPrint'] ?? null;
        $workspaceSection = $data['workspaceSection'] ?? null;
        $workspaceBuilderEditor = $data['workspaceBuilderEditor'] ?? null;
        $workspaceArticleIndex = $data['workspaceArticleIndex'] ?? null;
        $workspaceForumEditor = $data['workspaceForumEditor'] ?? null;
        $workspaceProductsIndex = $data['workspaceProductsIndex'] ?? null;
        $workspaceOfferIndex = $data['workspaceOfferIndex'] ?? null;
        $workspaceHasSiteRecord = $data['workspaceHasSiteRecord'] ?? null;
        $message = $data['message'] ?? null;
        $canEdit = $data['canEdit'] ?? null;
        ob_start();
        require $this->basePath . '/customer/store-quote-editor.php';
        return (string) ob_get_clean();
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
