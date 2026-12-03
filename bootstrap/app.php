<?php

declare(strict_types=1);

$rootPath = dirname(__DIR__);

require_once $rootPath . '/src/Support/helpers.php';
// Remove legacy auth request payloads before any web route can persist a session.
// CLI bootstraps without session state do not create a session or old-input data.
sanitize_old_input();

spl_autoload_register(static function (string $class) use ($rootPath): void {
    $prefix = 'App\\';

    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $relative = substr($class, strlen($prefix));
    $path = $rootPath . '/src/' . str_replace('\\', '/', $relative) . '.php';

    if (is_file($path)) {
        require_once $path;
    }
});

$config = require $rootPath . '/config/app.php';

$app = new App\Application($config);

$app->router()->get('/', [App\Controllers\HomeController::class, 'index']);
$app->router()->get('/login', [App\Controllers\AuthController::class, 'showLogin']);
$app->router()->post('/login', [App\Controllers\AuthController::class, 'login']);
$app->router()->get('/register', [App\Controllers\AuthController::class, 'showRegister']);
$app->router()->post('/register', [App\Controllers\AuthController::class, 'register']);
$app->router()->post('/logout', [App\Controllers\AuthController::class, 'logout']);

$app->router()->get('/dashboard', [App\Controllers\CustomerController::class, 'dashboard']);
$app->router()->get('/services/{id}/media', [App\Controllers\MediaController::class, 'index']);
$app->router()->post('/services/{id}/media', [App\Controllers\MediaController::class, 'upload']);
$app->router()->get('/services/{id}/media/{assetId}/image', [App\Controllers\MediaController::class, 'image']);
$app->router()->get('/account', [App\Controllers\ProfileController::class, 'show']);
$app->router()->post('/account', [App\Controllers\ProfileController::class, 'save']);
$app->router()->get('/support/services/{id}', [App\Controllers\CustomerSupportController::class, 'service']);
$app->router()->get('/support/services/{id}/pages/{pageId}', [App\Controllers\CustomerSupportController::class, 'draft']);
$app->router()->post('/support/services/{id}/pages/{pageId}', [App\Controllers\CustomerSupportController::class, 'draft']);
$app->router()->get('/templates/{id}/preview', static fn (App\Http\Request $request, App\Application $app) =>
    (new App\Controllers\TemplatePreviewController($app))->show($request));
$app->router()->get('/catalog', [App\Controllers\CustomerController::class, 'catalog']);
$app->router()->get('/trials/{id}', [App\Controllers\SignupTrialController::class, 'show']);
$app->router()->post('/trials/{id}', [App\Controllers\SignupTrialController::class, 'accept']);
$app->router()->post('/trials/{id}/cancel', [App\Controllers\SignupTrialController::class, 'cancel']);
$app->router()->post('/trials/{id}/setup', [App\Controllers\SignupTrialController::class, 'provision']);
$app->router()->post('/orders', [App\Controllers\CustomerController::class, 'createOrder']);
$app->router()->post('/orders/free-website', [App\Controllers\CustomerController::class, 'startFreeWebsite']);
$app->router()->post('/billing/checkout', [App\Controllers\CustomerController::class, 'startStripeCheckout']);
$app->router()->get('/services/{id}', [App\Controllers\CustomerController::class, 'serviceDetail']);
$app->router()->post('/services/{id}/enroll-builder', [App\Controllers\CustomerController::class, 'enrollBuilder']);
$app->router()->post('/services/{id}/domains', [App\Controllers\CustomerController::class, 'attachDomain']);
$app->router()->post('/services/{id}/domains/search', [App\Controllers\CustomerController::class, 'searchDomain']);
$app->router()->post('/services/{id}/domains/register', [App\Controllers\CustomerController::class, 'registerDomain']);
$app->router()->post('/services/{id}/domains/{domainId}/renew', [App\Controllers\CustomerController::class, 'renewDomain']);
$app->router()->post('/services/{id}/domains/{domainId}/sync', [App\Controllers\CustomerController::class, 'syncDomain']);
$app->router()->post('/services/{id}/domains/{domainId}/verify', [App\Controllers\CustomerController::class, 'verifyDomain']);
$app->router()->post('/services/{id}/ssl/request', [App\Controllers\CustomerController::class, 'requestSsl']);
$app->router()->post('/services/{id}/backups', [App\Controllers\CustomerController::class, 'createBackup']);
$app->router()->post('/services/{id}/mailboxes', [App\Controllers\CustomerController::class, 'createMailbox']);
$app->router()->post('/services/{id}/mailboxes/{mailboxId}/password', [App\Controllers\CustomerController::class, 'updateMailboxPassword']);
$app->router()->post('/services/{id}/mailboxes/{mailboxId}/status', [App\Controllers\CustomerController::class, 'updateMailboxStatus']);
$app->router()->post('/services/{id}/mailboxes/{mailboxId}/responder', [App\Controllers\CustomerController::class, 'updateMailboxResponder']);
$app->router()->post('/services/{id}/forwarders', [App\Controllers\CustomerController::class, 'createForwarder']);
$app->router()->get('/services/{id}/builder', [App\Controllers\BuilderController::class, 'index']);
$app->router()->post('/services/{id}/builder', [App\Controllers\BuilderController::class, 'reviewLinks']);
$app->router()->get('/services/{id}/builder/blog-layout', [App\Controllers\BlogController::class, 'layout']);
$app->router()->post('/services/{id}/builder/blog-layout', [App\Controllers\BlogController::class, 'saveLayout']);
$app->router()->get('/services/{id}/builder/blog-layout/preview', [App\Controllers\BlogController::class, 'previewIndex']);
$app->router()->post('/services/{id}/builder/assets', [App\Controllers\BuilderController::class, 'uploadAsset']);
$app->router()->post('/services/{id}/builder/imports', [App\Controllers\BuilderController::class, 'uploadImport']);
$app->router()->get('/services/{id}/builder/pages/create', [App\Controllers\BuilderController::class, 'createPage']);
$app->router()->post('/services/{id}/builder/pages', [App\Controllers\BuilderController::class, 'storePage']);
$app->router()->get('/services/{id}/builder/pages/{pageId}', [App\Controllers\BuilderController::class, 'editPage']);
$app->router()->post('/services/{id}/builder/pages/{pageId}', [App\Controllers\BuilderController::class, 'updatePage']);
$app->router()->get('/services/{id}/builder/pages/{pageId}/preview', [App\Controllers\BuilderController::class, 'previewPage']);
$app->router()->post('/services/{id}/builder/templates/apply', [App\Controllers\BuilderController::class, 'applyTemplate']);
$app->router()->post('/services/{id}/builder/settings', [App\Controllers\BuilderController::class, 'updateSettings']);
$app->router()->get('/services/{id}/builder/support', [App\Controllers\BuilderController::class, 'supportWidget']);
$app->router()->post('/services/{id}/builder/support', [App\Controllers\BuilderController::class, 'supportWidget']);
$app->router()->post('/services/{id}/builder/publish', [App\Controllers\BuilderController::class, 'publish']);
$app->router()->get('/services/{id}/builder/releases', [App\Controllers\BuilderPublicationController::class, 'show']);
$app->router()->post('/services/{id}/builder/releases', [App\Controllers\BuilderPublicationController::class, 'update']);
$app->router()->post('/services/{id}/builder/unpublish', [App\Controllers\BuilderController::class, 'unpublish']);
$app->router()->post('/forms/submit/{websiteId}/{pageId}', [App\Controllers\PublicFormController::class, 'submit']);
$app->router()->post('/webhooks/stripe', [App\Controllers\WebhookController::class, 'stripe']);

$app->router()->get('/admin/staff', [App\Controllers\AdminStaffController::class, 'index']);
$app->router()->get('/admin', [App\Controllers\AdminController::class, 'dashboard']);
$app->router()->post('/admin/billing/renewals/run', [App\Controllers\AdminController::class, 'runRenewalSweep']);
$app->router()->post('/admin/billing/collections/run', [App\Controllers\AdminController::class, 'runCollectionsSweep']);
$app->router()->post('/admin/domains/delegation/run', [App\Controllers\AdminController::class, 'runDelegationSweep']);
$app->router()->post('/admin/domains/registrar-sync/run', [App\Controllers\AdminController::class, 'runRegistrarSyncSweep']);
$app->router()->post('/admin/ssl/renewals/run', [App\Controllers\AdminController::class, 'runSslRenewalSweep']);
$app->router()->post('/admin/dns/reconcile/run', [App\Controllers\AdminController::class, 'runDnsReconciliationSweep']);
$app->router()->post('/admin/mail/reconcile/run', [App\Controllers\AdminController::class, 'runMailboxReconciliationSweep']);
$app->router()->get('/admin/alerts', [App\Controllers\AdminOperatorAlertsController::class, 'index']);
$app->router()->get('/admin/alerts/{id}', [App\Controllers\AdminOperatorAlertsController::class, 'show']);
$app->router()->post('/admin/alerts/{id}/triage', [App\Controllers\AdminOperatorAlertsController::class, 'update']);
$app->router()->post('/admin/alerts/{id}/acknowledge', [App\Controllers\AdminOperatorAlertsController::class, 'legacyAcknowledge']);
$app->router()->get('/admin/customers', [App\Controllers\AdminController::class, 'customers']);
$app->router()->get('/admin/support', static function (App\Http\Request $request, App\Application $app): App\Http\Response {
    return (new App\Controllers\AdminSupportInboxController($app))->index();
});
$app->router()->get('/admin/customers/new', [App\Controllers\AdminCustomerController::class, 'create']);
$app->router()->post('/admin/customers', [App\Controllers\AdminCustomerController::class, 'store']);
$app->router()->get('/admin/customers/{id}', [App\Controllers\AdminController::class, 'customerDetail']);
$app->router()->post('/admin/customers/{id}/free-website-enrollment', [App\Controllers\AdminFreeWebsiteEnrollmentController::class, 'approve']);
$app->router()->post('/admin/customers/{id}/preview', [App\Controllers\AdminCustomerPreviewController::class, 'start']);
$app->router()->get('/admin/customer-preview', [App\Controllers\AdminCustomerPreviewController::class, 'show']);
$app->router()->post('/admin/customer-preview/end', [App\Controllers\AdminCustomerPreviewController::class, 'end']);
$app->router()->post('/admin/customers/{id}/switch', [App\Controllers\CustomerSupportController::class, 'switchAdmin']);
$app->router()->post('/admin/customer-support/end', [App\Controllers\CustomerSupportController::class, 'end']);
$app->router()->get('/admin/products', [App\Controllers\AdminController::class, 'products']);
$app->router()->get('/admin/trial-offers', [App\Controllers\AdminSignupTrialOffersController::class, 'index']);
$app->router()->post('/admin/trial-offers/{id}', [App\Controllers\AdminSignupTrialOffersController::class, 'save']);
$app->router()->post('/admin/products', [App\Controllers\AdminController::class, 'storeProduct']);
$app->router()->post('/admin/products/{id}/edit', [App\Controllers\AdminController::class, 'updateProduct']);
$app->router()->post('/admin/products/{id}/remove-from-sale', [App\Controllers\AdminController::class, 'removeProductFromSale']);
$app->router()->get('/admin/templates', [App\Controllers\AdminController::class, 'templates']);
$app->router()->post('/admin/templates', [App\Controllers\AdminController::class, 'storeTemplate']);
$app->router()->get('/admin/services', [App\Controllers\AdminController::class, 'services']);
$app->router()->get('/admin/services/{id}', [App\Controllers\AdminController::class, 'serviceDetail']);
$app->router()->post('/admin/services/{id}/waive-initial-invoice', [App\Controllers\AdminController::class, 'waiveInitialInvoice']);
$app->router()->post('/admin/services/{id}/suspend', [App\Controllers\AdminController::class, 'suspendService']);
$app->router()->post('/admin/services/{id}/reactivate', [App\Controllers\AdminController::class, 'reactivateService']);
$app->router()->post('/admin/services/{id}/backups/{backupId}/restore', [App\Controllers\AdminController::class, 'restoreBackup']);
$app->router()->get('/admin/jobs', [App\Controllers\AdminController::class, 'jobs']);
$app->router()->get('/admin/jobs/{id}', [App\Controllers\AdminController::class, 'jobDetail']);
$app->router()->post('/admin/jobs/{id}/registrar-review', [App\Controllers\AdminController::class, 'reviewRegistrarOperation']);
$app->router()->post('/admin/platform-settings/namesilo-markup', [App\Controllers\PlatformSuperAdminController::class, 'changeNameSiloMarkup']);
$app->router()->get('/admin/platform-settings', [App\Controllers\PlatformSuperAdminController::class, 'index']);
$app->router()->post('/admin/platform-settings/save', [App\Controllers\PlatformSuperAdminController::class, 'save']);
$app->router()->post('/admin/platform-settings/display-name', [App\Controllers\PlatformSuperAdminController::class, 'changeDisplayName']);
$app->router()->post('/admin/platform-settings/pixabay-key', [App\Controllers\PlatformSuperAdminController::class, 'replacePixabayKey']);
$app->router()->post('/admin/platform-settings/namesilo-key', [App\Controllers\PlatformSuperAdminController::class, 'replaceNameSiloKey']);
$app->router()->post('/admin/platform-settings/stripe-payment-key', [App\Controllers\PlatformSuperAdminController::class, 'replaceStripeSecretKey']);
$app->router()->post('/admin/platform-settings/stripe-webhook-secret', [App\Controllers\PlatformSuperAdminController::class, 'replaceStripeWebhookSecret']);
$app->router()->post('/admin/platform-settings/super-admins', [App\Controllers\PlatformSuperAdminController::class, 'changeGrant']);
$app->router()->get('/admin/audit', [App\Controllers\AdminController::class, 'audit']);


$app->router()->get('/services/{id}/articles/topics', [App\Controllers\BlogTopicsController::class, 'index']);
$app->router()->post('/services/{id}/articles/topics/review', [App\Controllers\BlogTopicsController::class, 'review']);
$app->router()->post('/services/{id}/articles/topics/confirm', [App\Controllers\BlogTopicsController::class, 'confirm']);
$app->router()->get('/services/{id}/articles', [App\Controllers\BlogController::class, 'index']);
$app->router()->get('/services/{id}/articles/planner', [App\Controllers\BlogPlannerController::class, 'index']);
$app->router()->post('/services/{id}/articles/planner/review', [App\Controllers\BlogPlannerController::class, 'review']);
$app->router()->post('/services/{id}/articles/planner/move', [App\Controllers\BlogPlannerController::class, 'move']);
$app->router()->get('/services/{id}/articles/time-preview', [App\Controllers\BlogController::class, 'timePreview']);
$app->router()->get('/services/{id}/articles/new', [App\Controllers\BlogController::class, 'create']);
$app->router()->post('/services/{id}/articles/new', [App\Controllers\BlogController::class, 'saveNew']);
$app->router()->get('/services/{id}/articles/{articleId}/versions/{version}', [App\Controllers\BlogController::class, 'version']);
$app->router()->post('/services/{id}/articles/{articleId}/versions/{version}/restore', [App\Controllers\BlogController::class, 'restore']);
$app->router()->get('/services/{id}/articles/{articleId}/preview', [App\Controllers\BlogController::class, 'preview']);
$app->router()->get('/services/{id}/articles/{articleId}/download', [App\Controllers\BlogController::class, 'download']);
$app->router()->get('/services/{id}/articles/{articleId}/versions/{version}/download', [App\Controllers\BlogController::class, 'download']);
$app->router()->post('/services/{id}/articles/{articleId}/publication-plan', [App\Controllers\BlogController::class, 'savePublicationPlan']);
$app->router()->get('/services/{id}/articles/{articleId}/release', [App\Controllers\BlogReleaseController::class, 'show']);
$app->router()->post('/services/{id}/articles/{articleId}/release', [App\Controllers\BlogReleaseController::class, 'confirm']);
$app->router()->get('/services/{id}/articles/{articleId}', [App\Controllers\BlogController::class, 'edit']);
$app->router()->post('/services/{id}/articles/{articleId}', [App\Controllers\BlogController::class, 'save']);
$app->router()->get('/services/{id}/forum', [App\Controllers\ForumController::class, 'index']);
$app->router()->get('/services/{id}/forum/appearance-preview', [App\Controllers\ForumController::class, 'appearancePreview']);
$app->router()->get('/services/{id}/forum/publication', [App\Controllers\ForumPublicationController::class, 'workspace']);
$app->router()->post('/services/{id}/forum/publication', [App\Controllers\ForumPublicationController::class, 'workspace']);
$app->router()->get('/services/{id}/forum/publication/preview', [App\Controllers\ForumPublicationController::class, 'preview']);
$app->router()->get('/community/{publicationKey}', [App\Controllers\PublicForumController::class, 'index']);
$app->router()->get('/community/{publicationKey}/categories/{categoryId}', [App\Controllers\PublicForumController::class, 'category']);
$app->router()->get('/community/{publicationKey}/threads/{threadId}', [App\Controllers\PublicForumController::class, 'thread']);
$app->router()->add('HEAD', '/community/{publicationKey}', [App\Controllers\PublicForumController::class, 'index']);
$app->router()->add('HEAD', '/community/{publicationKey}/categories/{categoryId}', [App\Controllers\PublicForumController::class, 'category']);
$app->router()->add('HEAD', '/community/{publicationKey}/threads/{threadId}', [App\Controllers\PublicForumController::class, 'thread']);
$app->router()->get('/services/{id}/forum/categories/new', [App\Controllers\ForumController::class, 'category']);
$app->router()->post('/services/{id}/forum/categories/new', [App\Controllers\ForumController::class, 'category']);
$app->router()->get('/services/{id}/forum/categories/{categoryId}', [App\Controllers\ForumController::class, 'category']);
$app->router()->post('/services/{id}/forum/categories/{categoryId}', [App\Controllers\ForumController::class, 'category']);
$app->router()->get('/services/{id}/forum/threads', [App\Controllers\ForumThreadController::class, 'index']);
$app->router()->get('/services/{id}/forum/categories/{categoryId}/threads/new', [App\Controllers\ForumThreadController::class, 'create']);
$app->router()->post('/services/{id}/forum/categories/{categoryId}/threads/new', [App\Controllers\ForumThreadController::class, 'create']);
$app->router()->get('/services/{id}/forum/threads/{threadId}', [App\Controllers\ForumThreadController::class, 'thread']);
$app->router()->post('/services/{id}/forum/threads/{threadId}', [App\Controllers\ForumThreadController::class, 'thread']);
$app->router()->get('/services/{id}/forum/threads/{threadId}/replies', [App\Controllers\ForumReplyController::class, 'workspace']);
$app->router()->post('/services/{id}/forum/threads/{threadId}/replies', [App\Controllers\ForumReplyController::class, 'workspace']);
$app->router()->get('/services/{id}/forum/threads/{threadId}/replies/{replyId}/moderation', [App\Controllers\ForumReplyModerationController::class, 'workspace']);
$app->router()->post('/services/{id}/forum/threads/{threadId}/replies/{replyId}/moderation', [App\Controllers\ForumReplyModerationController::class, 'workspace']);
$app->router()->get('/services/{id}/forum/threads/{threadId}/move', [App\Controllers\ForumThreadController::class, 'move']);
$app->router()->post('/services/{id}/forum/threads/{threadId}/move', [App\Controllers\ForumThreadController::class, 'move']);
$app->router()->get('/services/{id}/forum/reports', [App\Controllers\ForumReportController::class, 'queue']);
$app->router()->get('/services/{id}/forum/threads/{threadId}/report', [App\Controllers\ForumReportController::class, 'create']);
$app->router()->post('/services/{id}/forum/threads/{threadId}/report', [App\Controllers\ForumReportController::class, 'create']);
$app->router()->get('/services/{id}/forum/reports/{reportId}', [App\Controllers\ForumReportController::class, 'report']);
$app->router()->post('/services/{id}/forum/reports/{reportId}', [App\Controllers\ForumReportController::class, 'report']);
$app->router()->get('/services/{id}/store/products', [App\Controllers\StoreProductsController::class, 'index']);
$app->router()->get('/services/{id}/store/products/new', [App\Controllers\StoreProductsController::class, 'create']);
$app->router()->post('/services/{id}/store/products/new', [App\Controllers\StoreProductsController::class, 'store']);
$app->router()->get('/services/{id}/store/products/{productId}/preview', [App\Controllers\StoreProductsController::class, 'preview']);
$app->router()->get('/services/{id}/store/products/{productId}', [App\Controllers\StoreProductsController::class, 'edit']);
$app->router()->post('/services/{id}/store/products/{productId}', [App\Controllers\StoreProductsController::class, 'update']);
$app->router()->get('/services/{id}/store/products/{productId}/variants', [App\Controllers\StoreProductsController::class, 'variants']);
$app->router()->get('/services/{id}/store/products/{productId}/variants/stock-count', [App\Controllers\StoreProductsController::class, 'stockCountWorksheet']);
$app->router()->get('/services/{id}/store/products/{productId}/variants/new', [App\Controllers\StoreProductsController::class, 'createVariant']);
$app->router()->post('/services/{id}/store/products/{productId}/variants/new', [App\Controllers\StoreProductsController::class, 'storeVariant']);
$app->router()->get('/services/{id}/store/products/{productId}/variants/{variantId}/stock-history', [App\Controllers\StoreProductsController::class, 'stockHistory']);
$app->router()->get('/services/{id}/store/products/{productId}/variants/{variantId}', [App\Controllers\StoreProductsController::class, 'editVariant']);
$app->router()->post('/services/{id}/store/products/{productId}/variants/{variantId}', [App\Controllers\StoreProductsController::class, 'updateVariant']);
$app->router()->get('/services/{id}/store/settings', [App\Controllers\StoreProductsController::class, 'settings']);
$app->router()->post('/services/{id}/store/settings', [App\Controllers\StoreProductsController::class, 'saveSettings']);
$app->router()->get('/services/{id}/store/estimates', [App\Controllers\StoreEstimatesController::class, 'index']);
$app->router()->get('/services/{id}/store/estimates/new', [App\Controllers\StoreEstimatesController::class, 'newForm']);
$app->router()->post('/services/{id}/store/estimates/new', [App\Controllers\StoreEstimatesController::class, 'create']);
$app->router()->get('/services/{id}/store/estimates/{estimateId}', [App\Controllers\StoreEstimatesController::class, 'detail']);
$app->router()->post('/services/{id}/store/estimates/{estimateId}', [App\Controllers\StoreEstimatesController::class, 'save']);
$app->router()->get('/services/{id}/store/estimates/{estimateId}/items/new', [App\Controllers\StoreEstimatesController::class, 'picker']);
$app->router()->post('/services/{id}/store/estimates/{estimateId}/items/new', [App\Controllers\StoreEstimatesController::class, 'add']);
$app->router()->get('/services/{id}/store/estimates/{estimateId}/items/{lineId}/review', [App\Controllers\StoreEstimatesController::class, 'review']);
$app->router()->post('/services/{id}/store/estimates/{estimateId}/items/{lineId}/review', [App\Controllers\StoreEstimatesController::class, 'accept']);
$app->router()->get('/services/{id}/store/estimates/{estimateId}/items/{lineId}/remove', [App\Controllers\StoreEstimatesController::class, 'confirmRemove']);
$app->router()->post('/services/{id}/store/estimates/{estimateId}/items/{lineId}/remove', [App\Controllers\StoreEstimatesController::class, 'remove']);
$app->router()->get('/services/{id}/store/estimates/{estimateId}/copies/{copyId}', [App\Controllers\StoreEstimatesController::class, 'copy']);
$app->router()->get('/services/{id}/store/estimates/{estimateId}/copies/{copyId}/reuse', [App\Controllers\StoreEstimatesController::class, 'reuseForm']);
$app->router()->post('/services/{id}/store/estimates/{estimateId}/copies/{copyId}/reuse', [App\Controllers\StoreEstimatesController::class, 'reuse']);
$app->router()->get('/services/{id}/store/quotes', [App\Controllers\StoreCheckoutController::class, 'index']);
$app->router()->get('/services/{id}/store/quotes/{draftId}', [App\Controllers\StoreCheckoutController::class, 'detail']);
$app->router()->get('/services/{id}/store/products/{productId}/quote', [App\Controllers\StoreCheckoutController::class, 'productQuote']);
$app->router()->post('/services/{id}/store/products/{productId}/quote', [App\Controllers\StoreCheckoutController::class, 'saveProductQuote']);
$app->router()->get('/services/{id}/store/products/{productId}/variants/{variantId}/quote', [App\Controllers\StoreCheckoutController::class, 'variantQuote']);
$app->router()->post('/services/{id}/store/products/{productId}/variants/{variantId}/quote', [App\Controllers\StoreCheckoutController::class, 'saveVariantQuote']);
$app->router()->get('/services/{id}/paid-access', [App\Controllers\PaidAccessController::class, 'index']);
$app->router()->get('/services/{id}/paid-access/member-downloads', [App\Controllers\MemberDownloadOwnerController::class, 'workspace']);
$app->router()->post('/services/{id}/paid-access/member-downloads', [App\Controllers\MemberDownloadOwnerController::class, 'workspace']);
$app->router()->get('/services/{id}/paid-access/private-pages', [App\Controllers\PrivatePageController::class, 'index']);
$app->router()->post('/services/{id}/paid-access/private-pages', [App\Controllers\PrivatePageController::class, 'index']);
$app->router()->get('/services/{id}/paid-access/private-pages/{pageId}', [App\Controllers\PrivatePageController::class, 'detail']);
$app->router()->post('/services/{id}/paid-access/private-pages/{pageId}', [App\Controllers\PrivatePageController::class, 'detail']);
$app->router()->get('/services/{id}/paid-access/new', [App\Controllers\PaidAccessController::class, 'create']);
$app->router()->post('/services/{id}/paid-access/new', [App\Controllers\PaidAccessController::class, 'create']);
$app->router()->get('/services/{id}/paid-access/{offerId}/review', [App\Controllers\PaidAccessController::class, 'review']);
$app->router()->get('/services/{id}/paid-access/{offerId}', [App\Controllers\PaidAccessController::class, 'edit']);
$app->router()->post('/services/{id}/paid-access/{offerId}', [App\Controllers\PaidAccessController::class, 'edit']);
$app->router()->get('/my-access/{portalKey}', [App\Controllers\MemberDownloadController::class, 'portal']);
$app->router()->post('/my-access/{portalKey}', [App\Controllers\MemberDownloadController::class, 'portal']);
$app->router()->get('/my-access/{portalKey}/downloads/{assetId}', [App\Controllers\MemberDownloadController::class, 'download']);
$app->router()->add('HEAD', '/my-access/{portalKey}/downloads/{assetId}', [App\Controllers\MemberDownloadController::class, 'download']);
$app->router()->get('/my-access/{portalKey}/pages/{pageId}', [App\Controllers\MemberDownloadController::class, 'page']);
$app->router()->add('HEAD', '/my-access/{portalKey}/pages/{pageId}', [App\Controllers\MemberDownloadController::class, 'page']);
$app->router()->get('/my-access/{portalKey}/pages/{pageId}/attachments/{generation}', [App\Controllers\MemberDownloadController::class, 'pageAttachment']);
$app->router()->add('HEAD', '/my-access/{portalKey}/pages/{pageId}/attachments/{generation}', [App\Controllers\MemberDownloadController::class, 'pageAttachment']);
$app->router()->get('/services/{id}/forms', [App\Controllers\SiteWorkspaceController::class, 'messages']);
$app->router()->get('/services/{id}/forms/email-settings', [App\Controllers\SiteWorkspaceController::class, 'emailSettings']);
$app->router()->post('/services/{id}/forms/email-settings', [App\Controllers\SiteWorkspaceController::class, 'saveEmailSettings']);
$app->router()->post('/services/{id}/forms/{submissionId}/retry-email', [App\Controllers\SiteWorkspaceController::class, 'retryEmail']);
$app->router()->post('/services/{id}/forms/{submissionId}/inbox-status', [App\Controllers\SiteWorkspaceController::class, 'changeInboxStatus']);
$app->router()->get('/services/{id}/forms/{submissionId}', [App\Controllers\SiteWorkspaceController::class, 'message']);

$app->router()->get('/services/{id}/statistics', [App\Controllers\StatisticsController::class, 'index']);

return $app;
