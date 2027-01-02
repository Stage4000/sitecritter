<?php

declare(strict_types=1);

namespace App\View;

use App\Application;
use App\Services\CatalogService;
use App\Services\PlatformSuperAdmin;
use App\Support\FlashMessages;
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
        // Page and layout inputs must not replace framework-owned context.
        $shared = [
            'app' => $this->app,
            'authUser' => $this->app->auth()->user(),
            'flashes' => FlashMessages::consume(),
        ];

        $content = $this->renderFile($template, array_merge($data, $shared));

        $layoutData = ['content' => $content];
        if ($layout === 'layouts/app') {
            $pageLabel = match ($template) {
                'public/learning' => is_string($data['articleTitle'] ?? null) ? $data['articleTitle'] : 'Field notes',
                'auth/forgot-password' => 'Reset password',
                'auth/reset-password' => 'Choose a new password',
                'customer/dashboard' => 'Dashboard',
                'support/service' => 'Service overview',
                'support/draft' => 'Edit draft',
                'support/unavailable' => 'Unavailable during customer support',
                'customer/catalog' => 'Plans',
                'customer/domain-order' => 'Domain registration',
                'customer/profile' => 'Account settings',
                'customer/account-review' => 'Service and data review',
                'customer/signup-trial' => 'Website trial',
                'customer/invoice-details' => 'Invoice details',
                'customer/builder-import-check' => 'Site import check',
                'customer/builder-index' => 'Website Builder',
                'customer/builder-find' => 'Find website text',
                'customer/builder-page-form' => ($data['mode'] ?? '') === 'create' ? 'Create page' : 'Edit page',
                'customer/builder-starter-pages' => 'Add starter pages',
                'customer/builder-project-preview' => 'Site preview',
                'customer/builder-publication' => 'Publishing and redirects',
                'customer/builder-sections' => 'Saved sections',
                'customer/builder-section-detail' => 'Section details',
                'customer/articles-index' => 'Articles',
                'customer/article-editor' => 'Article editor',
                'customer/article-planner' => 'Publishing calendar',
                'customer/article-topics' => 'Article topics',
                'customer/forum-index' => 'Forum',
                'customer/forum-threads' => 'Forum discussions',
                'customer/forum-reports' => 'Forum reports',
                'customer/paid-access-index' => 'Paid access',
                'customer/paid-access-editor' => 'Offer details',
                'customer/messages-index' => 'Website messages',
                'customer/message-detail' => 'Message details',
                'customer/email-alert-settings' => 'Email alerts',
                'customer/store-product-list' => 'Products',
                'customer/store-product-editor' => 'Product editor',
                'customer/store-variant-list' => 'Product variants',
                'customer/store-settings' => 'Store settings',
                'customer/store-quotes' => 'Quotes',
                'customer/store-estimate-index' => 'Estimates',
                'customer/statistics' => 'Website statistics',
                'admin/dashboard' => 'Admin dashboard',
                'admin/customers' => 'Customers',
                'admin/customer-detail' => 'Customer details',
                'admin/customer-new' => 'Add customer',
                'admin/services' => 'Services',
                'admin/service-detail' => 'Service details',
                'admin/products' => 'Products and plans',
                'admin/domain-rate' => 'Annual domain pricing',
                'admin/templates' => 'Starter templates',
                'admin/jobs' => 'Jobs',
                'admin/job-detail' => 'Job details',
                'admin/staff' => 'Staff',
                'admin/audit' => 'Audit log',
                'admin/platform-settings' => 'Platform settings',
                'admin/operator-alerts' => 'Operator alerts',
                'admin/trial-offers' => 'Trial offers',
                'customer/service-detail' => 'Service overview',
                'customer/site-connection' => 'Website connection',
                'customer/site-connection-unavailable' => 'Website connection unavailable',
                'customer/media-index' => 'Media',
                'customer/media-photo-page' => 'Create a photo page',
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
            $layoutData['signup_plan_id'] = CatalogService::signupPlanId($data['signup_plan_id'] ?? null);
            $layoutData['staffSupportInbox'] = ($data['staffSupportInbox'] ?? false) === true;
            if (realpath($this->basePath) === dirname(__DIR__, 2) . '/views') {
                if ($this->app->auth()->inCustomerSupport()) {
                    $content = $this->renderFile('support/session-context', $shared) . $content;
                }
                return DefaultLayout::render(
                    $this->app,
                    $shared['authUser'],
                    $shared['flashes'],
                    $brand,
                    $layoutData['documentTitle'],
                    $layoutData['signup_plan_id'],
                    $layoutData['staffSupportInbox'],
                    $content,
                );
            }
        }

        // Layouts receive framework state and explicit layout fields, never page-local input.
        return $this->renderFile($layout, array_merge($shared, $layoutData));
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
        $scope = new ViewScope(trim($template, '/'), $data);
        $template = $scope->template;
        if (preg_match('#\A[A-Za-z0-9_-]+(?:/[A-Za-z0-9_-]+)*\z#D', $template) !== 1) {
            throw new RuntimeException('View not found: ' . $template);
        }
        $file = $this->basePath . '/' . $template . '.php';
        if (!is_file($file)) {
            throw new RuntimeException('View not found: ' . $template);
        }

        $priorBufferLevel = ob_get_level();
        ob_start();
        try {
            require $file;
            if (ob_get_level() !== $priorBufferLevel + 1) {
                throw new RuntimeException('View did not balance its output buffers.');
            }
            return (string) ob_get_contents();
        } finally {
            while (ob_get_level() > $priorBufferLevel) {
                if (!ob_end_clean()) {
                    break;
                }
            }
        }
    }
}
