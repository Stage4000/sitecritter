<?php

declare(strict_types=1);

namespace App;

use App\Controllers\AdminController;
use App\Controllers\AuthController;
use App\Controllers\BuilderController;
use App\Controllers\CustomerController;
use App\Controllers\HomeController;
use App\Controllers\ProfileController;
use App\Controllers\PublicFormController;
use App\Controllers\WebhookController;
use App\Database\Database;
use App\Http\Request;
use App\Http\Response;
use App\Http\Router;
use App\Services\AuthService;
use App\Services\AuditService;
use App\Services\BillingService;
use App\Services\CatalogService;
use App\Services\BuilderService;
use App\Services\DnsService;
use App\Services\DomainService;
use App\Services\RegistrarService;
use App\Services\EmailService;
use App\Services\FormService;
use App\Services\ImportService;
use App\Services\JobQueue;
use App\Services\NotificationService;
use App\Services\OnboardingService;
use App\Services\OperatorAlertService;
use App\Services\PixabayService;
use App\Services\PlatformIntegrationCredentials;
use App\Services\ProvisioningService;
use App\Services\HostingRuntimeService;
use App\Hosting\HostingRuntimeAdapter;
use App\Services\ProvisioningStepService;
use App\Services\RateLimiterService;
use App\Services\BackupService;
use App\Services\ServiceQueryService;
use App\Services\ServiceLifecycleService;
use App\Services\ServiceOperationsService;
use App\Services\SslService;
use App\Services\TemplateService;
use App\View\View;
use RuntimeException;

class Application
{
    private Router $router;

    private ?Database $database = null;

    private ?View $view = null;

    private ?AuthService $auth = null;

    private ?AuditService $audit = null;

    private ?CatalogService $catalog = null;

    private ?JobQueue $queue = null;

    private ?ServiceLifecycleService $serviceLifecycle = null;

    private ?BillingService $billing = null;

    private ?ProvisioningService $provisioning = null;
    private ?HostingRuntimeService $hostingRuntime = null;

    private ?ServiceQueryService $services = null;

    private ?DomainService $domains = null;

    private ?DnsService $dns = null;

    private ?SslService $ssl = null;

    private ?BackupService $backups = null;

    private ?BuilderService $builder = null;

    private \App\Services\ManagedContentPaths $managedContentPaths;

    private ?TemplateService $templates = null;

    private ?FormService $forms = null;

    private ?EmailService $email = null;

    private ?NotificationService $notifications = null;

    private ?OnboardingService $onboarding = null;

    private ?ServiceOperationsService $operations = null;

    private ?ImportService $imports = null;

    private ?OperatorAlertService $alerts = null;

    private ?RateLimiterService $rateLimiter = null;

    private ?ProvisioningStepService $provisioningSteps = null;

    private ?PixabayService $pixabay = null;

    /**
     * @param array<string, mixed> $config
     */
    public function __construct(private readonly array $config, ?HostingRuntimeAdapter $hostingRuntimeAdapter = null, ?\App\Services\ManagedPathRegistry $managedPathRegistry = null)
    {
        $this->router = new Router();
        $this->managedContentPaths = new \App\Services\ManagedContentPaths($this, $managedPathRegistry ?? new \App\Services\NoManagedPathEnrollment());
        $this->hostingRuntime = new HostingRuntimeService($this, $hostingRuntimeAdapter);
    }

    /**
     * Production HTTP entry point called from public/index.php.
     *
     * @psalm-api
     */
    public function run(): void
    {
        try {
            $response = $this->router->dispatch(Request::capture(), $this);
        } catch (\Throwable $failure) {
            if ($this->config('platform_failure_capture', false) !== true) {
                throw $failure;
            }
            $ref = (new \App\Services\PlatformFailureJournal($this->config('paths.root', '')))->record($failure);
            if (!headers_sent()) {
                http_response_code(500);
                header_remove('Location');
                header('Content-Type: text/plain; charset=UTF-8');
                header('Cache-Control: no-store');
                if ($ref !== null) {
                    header('X-SiteCritter-Error-Ref: ' . $ref);
                }
                if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'HEAD') {
                    echo "SiteCritter could not complete this request.
";
                    if ($ref !== null) {
                        echo 'Reference: ' . $ref . "
";
                    }
                }
            }
            return;
        }
        $response->send();
    }

    public function config(?string $key = null, mixed $default = null): mixed
    {
        if ($key === null) {
            return $this->config;
        }

        $segments = explode('.', $key);
        $value = $this->config;

        foreach ($segments as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }

            $value = $value[$segment];
        }

        return $value;
    }

    public function router(): Router
    {
        return $this->router;
    }

    public function db(): Database
    {
        if ($this->database === null) {
            $this->database = new Database($this->config('db'));
        }

        return $this->database;
    }

    public function view(): View
    {
        if ($this->view === null) {
            $this->view = new View($this->config('paths.views'), $this);
        }

        return $this->view;
    }

    public function auth(): AuthService
    {
        if ($this->auth === null) {
            $this->auth = new AuthService($this);
        }

        return $this->auth;
    }

    public function audit(): AuditService
    {
        if ($this->audit === null) {
            $this->audit = new AuditService($this);
        }

        return $this->audit;
    }

    public function catalog(): CatalogService
    {
        if ($this->catalog === null) {
            $this->catalog = new CatalogService($this);
        }

        return $this->catalog;
    }

    public function queue(): JobQueue
    {
        if ($this->queue === null) {
            $this->queue = new JobQueue($this);
        }

        return $this->queue;
    }

    public function serviceLifecycle(): ServiceLifecycleService
    {
        if ($this->serviceLifecycle === null) {
            $this->serviceLifecycle = new ServiceLifecycleService($this);
        }

        return $this->serviceLifecycle;
    }

    public function hostingRuntime(): HostingRuntimeService
    {
        return $this->hostingRuntime ??= new HostingRuntimeService($this);
    }

    public function billing(): BillingService
    {
        if ($this->billing === null) {
            $this->billing = new BillingService($this);
        }

        return $this->billing;
    }

    public function provisioning(): ProvisioningService
    {
        if ($this->provisioning === null) {
            $this->provisioning = new ProvisioningService($this);
        }

        return $this->provisioning;
    }

    public function services(): ServiceQueryService
    {
        if ($this->services === null) {
            $this->services = new ServiceQueryService($this);
        }

        return $this->services;
    }

    public function registrar(): RegistrarService
    {
        return RegistrarService::fromConfig((new PlatformIntegrationCredentials($this))->registrarConfig());
    }

    public function domains(): DomainService
    {
        if ($this->domains === null) {
            $this->domains = new DomainService($this);
        }

        return $this->domains;
    }

    public function dns(): DnsService
    {
        if ($this->dns === null) {
            $this->dns = new DnsService($this);
        }

        return $this->dns;
    }

    public function ssl(): SslService
    {
        if ($this->ssl === null) {
            $this->ssl = new SslService($this);
        }

        return $this->ssl;
    }

    public function backups(): BackupService
    {
        if ($this->backups === null) {
            $this->backups = new BackupService($this);
        }

        return $this->backups;
    }

    public function managedContentPaths(): \App\Services\ManagedContentPaths
    {
        return $this->managedContentPaths;
    }

    public function builder(): BuilderService
    {
        if ($this->builder === null) {
            $this->builder = new BuilderService($this);
        }

        return $this->builder;
    }

    public function templates(): TemplateService
    {
        if ($this->templates === null) {
            $this->templates = new TemplateService($this);
        }

        return $this->templates;
    }

    public function blog(): \App\Services\BlogService
    {
        return new \App\Services\BlogService($this);
    }

    public function forumCategories(): \App\Services\ForumCategoryService
    {
        return new \App\Services\ForumCategoryService($this);
    }

    public function forumThreads(): \App\Services\ForumThreadService
    {
        return new \App\Services\ForumThreadService($this);
    }

    public function forumReports(): \App\Services\ForumReportService
    {
        return new \App\Services\ForumReportService($this);
    }

    public function storeProducts(): \App\Services\StoreProducts
    {
        return new \App\Services\StoreProducts($this);
    }

    public function storeEstimates(): \App\Services\StoreEstimates
    {
        return new \App\Services\StoreEstimates($this);
    }

    public function storeCheckoutDrafts(): \App\Services\StoreCheckoutDrafts
    {
        return new \App\Services\StoreCheckoutDrafts($this);
    }

    public function paidAccessOffers(): \App\Services\PaidAccessOffers
    {
        return new \App\Services\PaidAccessOffers($this, new \App\Services\PaidAccessCheckout());
    }

    public function paidAccessDownloads(): \App\Services\PaidAccessDownloads
    {
        return new \App\Services\PaidAccessDownloads($this);
    }

    public function paidAccessPages(): \App\Services\PaidAccessPages
    {
        return new \App\Services\PaidAccessPages($this);
    }

    public function paidAccessMembers(): \App\Services\PaidAccessMemberWorkspace
    {
        return new \App\Services\PaidAccessMemberWorkspace($this);
    }

    public function memberDownloadSession(): \App\Services\MemberDownloadSession
    {
        return new \App\Services\MemberDownloadSession();
    }

    public function formDelivery(): \App\Services\FormsDeliveryService
    {
        return new \App\Services\FormsDeliveryService($this);
    }

    public function forms(): FormService
    {
        if ($this->forms === null) {
            $this->forms = new FormService($this);
        }

        return $this->forms;
    }

    public function email(): EmailService
    {
        if ($this->email === null) {
            $this->email = new EmailService($this);
        }

        return $this->email;
    }

    public function notifications(): NotificationService
    {
        if ($this->notifications === null) {
            $this->notifications = new NotificationService($this);
        }

        return $this->notifications;
    }

    public function onboarding(): OnboardingService
    {
        if ($this->onboarding === null) {
            $this->onboarding = new OnboardingService();
        }

        return $this->onboarding;
    }

    public function operations(): ServiceOperationsService
    {
        if ($this->operations === null) {
            $this->operations = new ServiceOperationsService($this);
        }

        return $this->operations;
    }

    public function imports(): ImportService
    {
        if ($this->imports === null) {
            $this->imports = new ImportService($this);
        }

        return $this->imports;
    }

    public function alerts(): OperatorAlertService
    {
        if ($this->alerts === null) {
            $this->alerts = new OperatorAlertService($this);
        }

        return $this->alerts;
    }

    public function provisioningSteps(): ProvisioningStepService
    {
        if ($this->provisioningSteps === null) {
            $this->provisioningSteps = new ProvisioningStepService($this);
        }

        return $this->provisioningSteps;
    }

    public function rateLimiter(): RateLimiterService
    {
        if ($this->rateLimiter === null) {
            $this->rateLimiter = new RateLimiterService($this);
        }

        return $this->rateLimiter;
    }

    public function pixabay(): PixabayService
    {
        if ($this->pixabay === null) {
            $this->pixabay = PixabayService::fromConfig((new PlatformIntegrationCredentials($this))->pixabayConfig());
        }

        return $this->pixabay;
    }

    public function resolve(string $class): object
    {
        return match ($class) {
            HomeController::class => new HomeController($this),
            AuthController::class => new AuthController($this),
            \App\Controllers\PasswordRecoveryController::class => new \App\Controllers\PasswordRecoveryController($this),
            CustomerController::class => new CustomerController($this),
            \App\Controllers\DomainOrderController::class => new \App\Controllers\DomainOrderController($this),
            \App\Controllers\DomainWebsiteOrderController::class => new \App\Controllers\DomainWebsiteOrderController($this),
            \App\Controllers\WebmailController::class => new \App\Controllers\WebmailController($this),
            \App\Controllers\CustomerInvoiceDetailsController::class => new \App\Controllers\CustomerInvoiceDetailsController($this),
            \App\Controllers\StatisticsController::class => new \App\Controllers\StatisticsController($this),
            ProfileController::class => new ProfileController($this),
            \App\Controllers\AccountReviewController::class => new \App\Controllers\AccountReviewController($this),
            \App\Controllers\SignupTrialController::class => new \App\Controllers\SignupTrialController($this),
            \App\Controllers\MediaDescriptionsController::class => new \App\Controllers\MediaDescriptionsController($this),
            \App\Controllers\MediaController::class => new \App\Controllers\MediaController($this),
            BuilderController::class => new BuilderController($this),
            \App\Controllers\BuilderImportCancellationController::class => new \App\Controllers\BuilderImportCancellationController($this),
            \App\Controllers\BuilderSectionsController::class => new \App\Controllers\BuilderSectionsController($this),
            \App\Controllers\BuilderProjectPreviewController::class => new \App\Controllers\BuilderProjectPreviewController($this),
            \App\Controllers\BuilderPublicationController::class => new \App\Controllers\BuilderPublicationController($this),
            \App\Controllers\BuilderStarterPagesController::class => new \App\Controllers\BuilderStarterPagesController($this),
            \App\Controllers\BuilderHomepageController::class => new \App\Controllers\BuilderHomepageController($this),
            \App\Controllers\BuilderHomepageGuideController::class => new \App\Controllers\BuilderHomepageGuideController($this),
            \App\Controllers\BuilderListingsController::class => new \App\Controllers\BuilderListingsController($this),
            \App\Controllers\BlogReleaseController::class => new \App\Controllers\BlogReleaseController($this),
            \App\Controllers\BlogTopicsController::class => new \App\Controllers\BlogTopicsController($this),
            \App\Controllers\BlogController::class => new \App\Controllers\BlogController($this),
            \App\Controllers\BlogDraftSourceImportController::class => new \App\Controllers\BlogDraftSourceImportController($this),
            \App\Controllers\BlogPlannerController::class => new \App\Controllers\BlogPlannerController($this),
            \App\Controllers\ForumController::class => new \App\Controllers\ForumController($this),
            \App\Controllers\ForumPublicationController::class => new \App\Controllers\ForumPublicationController($this),
            \App\Controllers\PublicForumController::class => new \App\Controllers\PublicForumController($this),
            \App\Controllers\StoreCatalogPublicationController::class => new \App\Controllers\StoreCatalogPublicationController($this),
            \App\Controllers\PublicStoreCatalogController::class => new \App\Controllers\PublicStoreCatalogController($this),
            \App\Controllers\ForumThreadController::class => new \App\Controllers\ForumThreadController($this),
            \App\Controllers\ForumReplyController::class => new \App\Controllers\ForumReplyController($this),
            \App\Controllers\ForumReplyModerationController::class => new \App\Controllers\ForumReplyModerationController($this),
            \App\Controllers\ForumReportController::class => new \App\Controllers\ForumReportController($this),
            \App\Controllers\StoreVariantBatchesController::class => new \App\Controllers\StoreVariantBatchesController($this),
            \App\Controllers\StoreProductsController::class => new \App\Controllers\StoreProductsController($this),
            \App\Controllers\StoreStockCountsController::class => new \App\Controllers\StoreStockCountsController($this),
            \App\Controllers\StoreEstimatesController::class => new \App\Controllers\StoreEstimatesController($this),
            \App\Controllers\StoreCheckoutController::class => new \App\Controllers\StoreCheckoutController($this),
            \App\Controllers\PaidAccessController::class => new \App\Controllers\PaidAccessController($this),
            \App\Controllers\PaidAccessMembersController::class => new \App\Controllers\PaidAccessMembersController($this),
            \App\Controllers\MemberDownloadOwnerController::class => new \App\Controllers\MemberDownloadOwnerController($this),
            \App\Controllers\MemberDownloadController::class => new \App\Controllers\MemberDownloadController($this),
            \App\Controllers\PrivatePageController::class => new \App\Controllers\PrivatePageController($this),
            \App\Controllers\FormsRetentionPreviewController::class => new \App\Controllers\FormsRetentionPreviewController($this),
            \App\Controllers\SiteWorkspaceController::class => new \App\Controllers\SiteWorkspaceController($this),
            \App\Controllers\SiteConnectionController::class => new \App\Controllers\SiteConnectionController($this),
            \App\Controllers\AdminStaffController::class => new \App\Controllers\AdminStaffController($this),
            \App\Controllers\PlatformSuperAdminController::class => new \App\Controllers\PlatformSuperAdminController($this),
            AdminController::class => new AdminController($this),
            \App\Controllers\AdminOperatorAlertsController::class => new \App\Controllers\AdminOperatorAlertsController($this),
            \App\Controllers\AdminCertificateExpiryController::class => new \App\Controllers\AdminCertificateExpiryController($this),
            \App\Controllers\AdminFreeWebsiteEnrollmentController::class => new \App\Controllers\AdminFreeWebsiteEnrollmentController($this),
            \App\Controllers\AdminSignupTrialOffersController::class => new \App\Controllers\AdminSignupTrialOffersController($this),
            \App\Controllers\AdminCustomerController::class => new \App\Controllers\AdminCustomerController($this),
            \App\Controllers\AdminCustomerPreviewController::class => new \App\Controllers\AdminCustomerPreviewController($this),
            \App\Controllers\AdminRawHostingAccessController::class => new \App\Controllers\AdminRawHostingAccessController($this),
            \App\Controllers\CustomerSupportController::class => new \App\Controllers\CustomerSupportController($this),
            PublicFormController::class => new PublicFormController($this),
            WebhookController::class => new WebhookController($this),
            default => throw new RuntimeException('Unable to resolve class: ' . $class),
        };
    }

    /**
     * @param array<string, mixed> $data
     */
    public function render(string $template, array $data = [], int $status = 200): Response
    {
        return new Response(
            $this->view()->render($template, ['responseStatus' => $status] + $data),
            $status,
            ['Content-Type' => 'text/html; charset=utf-8']
        );
    }

    public function redirect(string $location, int $status = 302): Response
    {
        return new Response('', $status, ['Location' => $location]);
    }
}
