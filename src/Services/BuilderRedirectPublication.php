<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use PDO;
use RuntimeException;

/**
 * Panel state and immutable releases. No provider, filesystem selection or host activation.
 * @phpstan-import-type Report from BuilderLinkReview
 * @phpstan-type Workspace array{
 *     service:array<mixed>,website:array<mixed>,support_widget_enabled:bool,
 *     redirect_state:array{revision:int,rules_text:string,omitted_json:string,selected_release_id:?string},
 *     releases:array<mixed>,suggestions:list<string>,suggestion_tokens:array<string,string>,
 *     restore_draft?:array{rules:string,omitted:list<int>}|null,
 *     selected_error:?string,selected_page_bindings:array<int,array{path:string,revision:int}>|null,
 *     selected_only_page_paths:list<string>,
 *     selected_routing:array{origin:string,redirects:list<array{from:non-empty-string,to:string}>}|null
 * }
 */
final class BuilderRedirectPublication
{
    // Room for the six-megabyte output limit, base64, escaped slashes and the manifest.
    private const MAX_DELIVERY_PAYLOAD_BYTES = 18 * 1024 * 1024;

    public function __construct(private readonly Application $app) {}

    /**
     * Suggestions only. Read the saved exclusions without rendering a site,
     * reading release payloads or requiring a publishable destination.
     * @return list<int>|null Null means membership could not be checked.
     */
    public function linkExclusions(int $customer, int $service, int $website): ?array
    {
        try {
            $q = $this->app->db()->prepare('SELECT d.website_id, d.omitted_json
                FROM websites w JOIN services s ON s.id = w.service_id
                LEFT JOIN website_redirect_drafts d ON d.website_id = w.id
                WHERE w.id = :website AND s.id = :service AND s.customer_id = :customer');
            $q->execute(['website' => $website, 'service' => $service, 'customer' => $customer]);
            $row = $q->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row)) {
                return null;
            }
            if ($row['website_id'] === null) {
                return [];
            }
            return is_string($row['omitted_json'])
                ? self::omittedPageIds(json_decode($row['omitted_json'], true, 8, JSON_THROW_ON_ERROR)) : null;
        } catch (RuntimeException | \JsonException) {
            // Leave the editor available without guessing what can be linked.
            return null;
        }
    }

    /**
     * Extra page planning tools are for the active site's direct customer.
     * The release writer still rechecks the actor, website and revision under lock.
     * @param array<mixed> $actor
     * @param array<mixed> $service
     */
    public static function mayPlanPages(array $actor, array $service, bool $inSupport): bool
    {
        $roles = (array) ($actor['roles'] ?? []);
        $customer = CustomerSupportGrants::id($actor['customer_id'] ?? null);

        return !$inSupport && PlatformSuperAdmin::isDirectSession() && !isset($actor['support_mode'])
            && in_array('customer', $roles, true)
            && array_intersect($roles, ['admin', 'support', 'support_agent']) === []
            && CustomerSupportGrants::id($actor['id'] ?? null) !== null
            && $customer !== null && CustomerSupportGrants::id($service['customer_id'] ?? null) === $customer
            && ($service['status'] ?? null) === 'active' && !isset($service['parent_hold_service_id']);
    }

    /**
     * Check the owner's proposed exclusions against the same authorized page
     * snapshot as the saved review. No candidate, page, draft or receipt is written.
     * @param array<mixed> $actor Authenticated session user
     * @param Workspace $context Authorized release workspace, never request data
     * @param array{rules:string,omitted:list<int>,revision:int} $proposal
     * @return Report
     */
    public function checkPageChoices(array $actor, array $context, array $proposal): array
    {
        $customer = CustomerSupportGrants::id($context['service']['customer_id'] ?? null);
        $actorId = CustomerSupportGrants::id($actor['id'] ?? null);
        if ($customer === null || $actorId === null
            || !self::mayPlanPages($actor, $context['service'], $this->app->auth()->inCustomerSupport())) {
            throw new \DomainException('Open page choices as the website owner.');
        }
        PaidAccessActor::requireCurrent($this->app->db()->pdo(), $actorId, $customer, '');
        if ($context['redirect_state']['revision'] !== $proposal['revision']) {
            throw new RuntimeException('The saved draft changed. Compare your page choices with the current draft, then reopen it.');
        }
        return $this->validateDraft($context, $proposal['rules'], $proposal['omitted']);
    }

    /** Read the genuine checked origin gates without requiring any saved pages. */
    public function assertDraftDestinationReady(int $customer, int $service): void
    {
        $this->origin($this->app->builder()->websiteForCustomerService($customer,$service));
    }


    /** @return Workspace */
    public function context(int $customer, int $service, bool $includeRestore = false): array
    {
        return $this->workspace($customer, $service, $includeRestore)[0];
    }

    /**
     * Only the internal comparison needs verified files from the selection.
     * Keep those out of the public context even when preparing a new review.
     * @return array{Workspace,array<int,string>|null}
     */
    private function workspace(int $customer, int $service, bool $includeRestore = false): array
    {
        $selectedHtml = null;
        $websiteContext = $this->app->builder()->websiteForCustomerService($customer, $service);
        if (!is_array($websiteContext['website'] ?? null) || !is_array($websiteContext['service'] ?? null)) {
            throw new RuntimeException('The website release workspace could not be read.');
        }
        $context = [
            'website' => $websiteContext['website'],
            'service' => $websiteContext['service'],
            'support_widget_enabled' => ($websiteContext['support_widget_enabled'] ?? false) === true,
        ];
        $site = self::verifiedSiteId($context['website']['id'] ?? null);
        $q = $this->app->db()->prepare('SELECT revision, rules_text, omitted_json, selected_release_id FROM website_redirect_drafts WHERE website_id = :site');
        $q->execute(['site' => $site]);
        $state = self::redirectState($q->fetch(PDO::FETCH_ASSOC));
        $context['redirect_state'] = $state;
        $q = $this->app->db()->prepare('SELECT id, created_at FROM website_builder_releases WHERE website_id = :site ORDER BY created_at DESC, id');
        $q->execute(['site' => $site]);
        $context['releases'] = $q->fetchAll(PDO::FETCH_ASSOC);
        $context['suggestions'] = [];
        $context['suggestion_tokens'] = [];
        $context['selected_error'] = null;
        $context['selected_page_bindings'] = null;
        $context['selected_only_page_paths'] = [];
        $context['selected_routing'] = null;
        if ($state['selected_release_id'] !== null) {
            try {
                $selected = $this->release($site, $state['selected_release_id']);
                $manifest = self::selectedPages($selected['manifestJson']);
                $routing = self::routingFields($selected['manifestJson']);
                // A previous origin can legitimately differ after a domain change.
                // A selection belonging to another site can never be compared.
                if ($routing['site']['website_id'] !== $site || $routing['site']['customer_id'] !== $customer
                    || $routing['site']['service_id'] !== $service) {
                    throw new RuntimeException('Release belongs to another website.');
                }
                /** @var array{pages:list<array{id:int|string,slug:string,current_revision_id?:int|string|null}>} $website */
                $website = $context['website'];
                /** @var array<int,array{path:string,revision:int}> $selectedPages */
                $selectedPages = [];
                $html = [];
                foreach ($manifest as $published) {
                    $file = $published['path'] === '/' ? 'index.html' : ltrim($published['path'], '/') . '/index.html';
                    if (!isset($selected['files'][$file]) || isset($selectedPages[$published['page_id']])) {
                        throw new RuntimeException('Release page inventory is inconsistent.');
                    }
                    $html[$published['page_id']] = $selected['files'][$file];
                    $selectedPages[$published['page_id']] = [
                        'path' => $published['path'], 'revision' => $published['revision_id'],
                    ];
                }
                $currentIds = [];
                foreach ($website['pages'] as $page) {
                    $pageId = (int) $page['id'];
                    $currentIds[$pageId] = true;
                    $binding = $selectedPages[$pageId] ?? null;
                    if ($binding !== null && $binding['path'] !== $page['slug']) {
                        $line = $binding['path'] . ' -> ' . $page['slug'];
                        $context['suggestions'][] = $line;
                        $current = filter_var($page['current_revision_id'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
                        if ($current !== false) {
                            // The source release and exact destination revision are both part of the choice.
                            $token=hash('sha256',implode(chr(0),[$selected['id'],(int)$page['id'],$current,$line]));
                            $context['suggestion_tokens'][$token]=$line;
                        }
                    }
                }
                $selectedHtml = $html;
                $context['selected_page_bindings'] = $selectedPages;
                $context['selected_routing'] = ['origin' => $routing['site']['origin'], 'redirects' => $routing['redirects']];
                $context['selected_only_page_paths'] = array_column(array_diff_key($selectedPages, $currentIds), 'path');
            } catch (RuntimeException | \JsonException) {
                // Keep recovery reachable without exposing backend exception details.
                $context['selected_error'] = 'The saved release record or files could not be verified.';
            }
        }
        if ($includeRestore && $state['selected_release_id'] !== null && $context['selected_error'] === null) {
            $context['restore_draft'] = null;
            try {
                $context['restore_draft'] = $this->checkedRestoreDraft($site, $state['selected_release_id'], $context);
            } catch (RuntimeException) {
                // Incompatible historical settings must not block editing or publishing the current draft.
            }
        }
        return [$context, $selectedHtml];
    }

    /** @return array{revision:int,rules_text:string,omitted_json:string,selected_release_id:?string} */
    private static function redirectState(mixed $row): array
    {
        if ($row === false) {
            return ['revision' => 0, 'rules_text' => '', 'omitted_json' => '[]', 'selected_release_id' => null];
        }
        if (!is_array($row) || !is_string($row['rules_text'] ?? null) || !is_string($row['omitted_json'] ?? null)
            || !array_key_exists('selected_release_id', $row)) {
            throw new RuntimeException('The saved redirect draft could not be read.');
        }
        $revision = filter_var($row['revision'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if ($revision === false || ($row['selected_release_id'] !== null && !is_string($row['selected_release_id']))) {
            throw new RuntimeException('The saved redirect draft could not be read.');
        }
        return ['revision' => $revision, 'rules_text' => $row['rules_text'], 'omitted_json' => $row['omitted_json'],
            'selected_release_id' => $row['selected_release_id']];
    }

    /**
     * Prepare an explicit checked-site suggestion for the form without changing saved state.
     *
     * @psalm-api Called by the registered customer release workspace controller.
     * @param list<int> $omitted
     * @return array{rules:string,changed:bool}
     */
    public function stageSuggestion(int $customer,int $service,int $revision,string $choice,string $rules,array $omitted): array
    {
        if (strlen($rules) > 8192 || !mb_check_encoding($rules,'UTF-8')
            || preg_match('/\A[a-f0-9]{64}\z/D',$choice) !== 1) {
            throw new RuntimeException('Choose a listed address change and keep the redirect text within 8 KiB.');
        }
        $context=$this->context($customer,$service);
        $state=$context['redirect_state'];
        $options=$context['suggestion_tokens'];
        if ($state['revision'] !== $revision || !isset($options[$choice])) {
            throw new RuntimeException('The selected release, saved pages or redirect draft changed. Reopen the review to choose a current suggestion.');
        }
        $line=$options[$choice];
        $addressPair=explode(' -> ',$line,2);
        if (count($addressPair)!==2) {
            throw new RuntimeException('The saved address change could not be verified. Reopen the review.');
        }
        [$from,$to]=$addressPair;
        $changed=true;
        foreach (preg_split('/\R/u',$rules) ?: [] as $existing) {
            $parts=explode('->',$existing);
            if (count($parts)!==2 || BuilderLinkReview::pagePath(trim($parts[0]))!==$from) { continue; }
            if (BuilderLinkReview::pagePath(trim($parts[1]))!==$to) {
                throw new RuntimeException('Your text already redirects that starting address to a different destination. Review the existing line.');
            }
            $changed=false;
        }
        if ($changed) {
            $rules = self::appendRedirect($rules, $line);
        }
        $this->validateDraft($context,$rules,$omitted);
        return ['rules'=>$rules,'changed'=>$changed];
    }

    private static function appendRedirect(string $rules, string $line): string
    {
        $separator = $rules === '' || str_ends_with($rules, "\n") || str_ends_with($rules, "\r") ? '' : "\n";
        return $rules . $separator . $line;
    }

    /** @param list<int> $omitted */
    public function save(int $customer, int $service, int $actor, int $revision, string $rules, array $omitted): void
    {
        $this->write($customer, $service, $actor, $revision, 'save', function (int $site, array $context) use ($rules, $omitted): void {
            $this->validateDraft($context, $rules, $omitted);
            $this->updateDraft($site, $rules, $omitted);
        });
    }

    public function revert(int $customer, int $service, int $actor, int $revision): void
    {
        $this->write($customer, $service, $actor, $revision, 'revert', function (int $site, array $context): void {
            $state = self::redirectState($context['redirect_state'] ?? null);
            $id = $state['selected_release_id'];
            if ($id === null) {
                throw new RuntimeException('There is no selected release to restore from. Your saved redirect draft was not changed.');
            }
            if ($context['selected_error'] !== null) {
                throw new RuntimeException('The selected release could not be verified. Nothing was restored.');
            }
            $draft = $this->checkedRestoreDraft($site, $id, $context);
            $this->updateDraft($site, $draft['rules'], $draft['omitted']);
        });
    }

    /**
     * Read the original draft, including intentional exclusions. A page
     * missing from a release might simply have been created later.
     * @param array<mixed> $context
     * @return array{rules:string,omitted:list<int>}
     */
    private function checkedRestoreDraft(int $site, string $id, array $context): array
    {
        $draft = $this->releaseDraft($site, $id);
        $this->validateDraft($context, $draft['rules'], $draft['omitted']);
        return $draft;
    }

    /** @return array<mixed> */
    public function review(int $customer, int $service, bool $includeRestore = false): array
    {
        [$context, $selectedHtml] = $this->workspace($customer, $service, $includeRestore);
        $state = $context['redirect_state'];
        $omitted = self::omittedPageIds(json_decode($state['omitted_json'], true, 512, JSON_THROW_ON_ERROR));
        $report = $this->validateDraft($context, $state['rules_text'], $omitted);
        $context['report'] = $report;
        $context['candidate'] = null;
        $context['release_error'] = null;
        try {
            if (!$report['complete'] || $report['errors'] !== [] || $this->broken($report)) {
                throw new RuntimeException('Repair the listed internal links before publishing. External sites are not fetched or used to block publication.');
            }
            $context['candidate'] = $this->candidate($context, $report['positions']);
        } catch (BuilderReleaseSizeExceeded $error) {
            $context['release_error'] = $error->getMessage();
            $context['photo_review'] = $error->review;
        } catch (BuilderReleaseDomainUnavailable) {
            $context['release_error'] = 'We couldn’t confirm a ready primary domain for this publishing address. Your saved pages are unchanged.';
            $context['primary_unavailable'] = !empty($context['service']['domains'])
                && ($context['service']['service_type'] ?? null) === 'website_hosting';
        } catch (BuilderReleaseDestinationUnavailable $error) {
            $context['release_error'] = $error->guidance($service);
            $context['destination_unavailable'] = true;
        } catch (RuntimeException $error) {
            $context['release_error'] = $error->getMessage();
        }
        $context['impact'] = null;
        if ($context['candidate'] !== null && $selectedHtml !== null
            && $state['selected_release_id'] !== null && $state['selected_release_id'] !== $context['candidate']['id']) {
            $context['impact'] = BuilderReleaseImpact::compare(
                $state['selected_release_id'], $selectedHtml, $context['candidate']
            );
        }
        // A broken inbound link can prevent a candidate from existing at all.
        // Only suggest the exact saved move, independently of candidate approval.
        if ($context['candidate'] === null && $report['complete']
            && $report['issues'] !== [] && $context['suggestion_tokens'] !== [] && $context['selected_routing'] !== null) {
            try {
                if ($this->origin($context) === $context['selected_routing']['origin']) {
                    $context['link_repair_tokens'] = $this->linkRepairs(
                        $service, $context['website'], $omitted, $state['rules_text'], $context['suggestion_tokens'], $report
                    );
                }
            } catch (RuntimeException) {
                // A missing or unverifiable origin must not obscure the original check results.
            }
        }
        return $context;
    }

    /**
     * Reuse the redirect validator without rendering every page again for every issue.
     * A token remains only a suggestion. Staging rechecks the owner, revision, rules and exclusions.
     * @param array<mixed> $website
     * @param list<int> $omitted
     * @param array<string,string> $choices
     * @param Report $report
     * @return array<string,string>
     */
    private function linkRepairs(int $service, array $website, array $omitted, string $rules, array $choices, array $report): array
    {
        $occupied = $eligible = $suggestions = [];
        if (!is_array($website['pages'] ?? null)) {
            return [];
        }
        $pages = $website['pages'];
        foreach (array_keys($pages) as $key) {
            if (!is_array($pages[$key]) || !is_string($pages[$key]['slug'] ?? null)) {
                return [];
            }
            $page = $pages[$key];
            if (in_array((int) $page['id'], $omitted, true)) {
                continue;
            }
            $path = BuilderLinkReview::pagePath($page['slug']);
            if ($path === null || isset($occupied[$path])) {
                return [];
            }
            $occupied[$path] = true;
            try {
                BuilderPageAccess::publicSchema($page['current_content_json'] ?? null);
                $eligible[$path] = true;
            } catch (RuntimeException) {
                // Private and unverifiable pages still reserve their addresses.
            }
        }
        $destinations = array_fill_keys(array_column($report['issues'], 'destination'), true);
        $redirects = array_fill_keys(array_column($report['redirects'], 'from'), true);
        $validator = new BuilderLinkReview($this->app->managedContentPaths());
        foreach ($choices as $token => $line) {
            $pair = explode(' -> ', $line, 2);
            if (count($pair) !== 2) {
                continue;
            }
            [$from, $to] = $pair;
            if (!isset($destinations[$from], $eligible[$to]) || isset($redirects[$from])) {
                continue;
            }
            $proposed = self::appendRedirect($rules, $line);
            [$preview, $errors] = $validator->previewRedirects($service, $occupied, $eligible, $proposed);
            if ($errors === [] && ($preview[$from]['final'] ?? null) === $to) {
                $suggestions[$token] = $line;
            }
        }
        return $suggestions;
    }

    public function publish(int $customer, int $service, int $actor, int $revision, string $expected): string
    {
        return $this->write($customer, $service, $actor, $revision, 'publish', function (int $site, array $context) use ($expected, $actor): string {
            $state = self::redirectState($context['redirect_state'] ?? null);
            $report = $this->validateDraft($context, $state['rules_text'], self::omittedPageIds(json_decode($state['omitted_json'], true, 512, JSON_THROW_ON_ERROR)));
            if (!$report['complete'] || $report['errors'] !== [] || $this->broken($report)) {
                throw new RuntimeException('Repair the listed internal links before publishing.');
            }
            $artifact = $this->candidate($context);
            if (!hash_equals($artifact['id'], $expected)) {
                throw new RuntimeException('The saved pages, assets or website binding changed. Review this release again.');
            }
            $q = $this->app->db()->prepare('SELECT id FROM website_builder_releases WHERE website_id = :site AND id = :id');
            $q->execute(['site' => $site, 'id' => $artifact['id']]);
            if ($q->fetchColumn() === false) {
                $encoded = $artifact;
                $encoded['files'] = array_map('base64_encode', $artifact['files']);
                $q = $this->app->db()->prepare('INSERT INTO website_builder_releases (id, website_id, payload_json, draft_json, actor_user_id, created_at) VALUES (:id, :site, :payload, :draft, :actor, NOW())');
                $q->execute(['id' => $artifact['id'], 'site' => $site, 'payload' => json_encode($encoded, JSON_THROW_ON_ERROR),
                    'draft' => json_encode(['rules' => $state['rules_text'], 'omitted' => self::omittedPageIds(json_decode($state['omitted_json'], true, 512, JSON_THROW_ON_ERROR))], JSON_THROW_ON_ERROR), 'actor' => $actor]);
            }
            // Read back and verify immutable bytes before selecting. Selection and audit commit together.
            $this->release($site, $artifact['id']);
            $this->select($site, $artifact['id']);
            return $artifact['id'];
        });
    }

    public function rollback(int $customer, int $service, int $actor, int $revision, string $id): void
    {
        $this->write($customer, $service, $actor, $revision, 'rollback', function (int $site, array $context) use ($id): void {
            $artifact = $this->release($site, $id);
            $this->assertBinding($artifact, $context);
            $this->select($site, $id);
        });
    }

    public function withdraw(int $customer, int $service, int $actor, int $revision): void
    {
        $this->write($customer, $service, $actor, $revision, 'withdraw', function (int $site): void {
            $this->select($site, null);
        });
    }

    /** Used only after an existing trusted frontend admission decision, never from request-supplied IDs.
     * @return array{id:string,manifestJson:string,files:array<string,string>}|null
     */
    public function selected(int $customer, int $service): ?array
    {
        $context = $this->context($customer, $service);
        $id = $context['redirect_state']['selected_release_id'];
        if ($id === null) { return null; }
        $artifact = $this->release((int) $context['website']['id'], $id);
        $this->assertBinding($artifact, $context);
        return $artifact;
    }

    /**
     * Delivery data for existing checked release consumers, including an owned transaction.
     * @return array{artifact:array{id:string,manifestJson:string,files:array<string,string>},redirects:array<string,string>}|null
     */
    public function selectedDelivery(int $customer, int $service): ?array
    {
        $artifact = $this->selected($customer, $service);
        return $artifact === null ? null : $this->delivery($artifact);
    }

    /**
     * @psalm-api Fresh delivery data for the HTTP responder after trusted site admission.
     * @return array{artifact:array{id:string,manifestJson:string,files:array<string,string>},redirects:array<string,string>}|null
     */
    public function selectedHttpDelivery(int $customer, int $service): ?array
    {
        $pdo = $this->app->db()->pdo();
        if ($pdo->inTransaction()) {
            throw new RuntimeException('Checked release delivery requires fresh primary reads.');
        }
        $profile = $this->deliveryProfile($customer, $service);
        $id = $profile['selected_release_id'];
        if ($id === null) { return null; }
        if (!is_string($id) || preg_match('/\A[a-f0-9]{64}\z/D', $id) !== 1
            || filter_var($profile['selection_revision'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false
            || $profile['publish_status'] !== 'published') {
            throw new RuntimeException('Checked release delivery selection is invalid.');
        }
        $context = ['service' => $profile, 'website' => $profile['website']];
        $domains = [['customer_id' => $profile['primary_customer_id'], 'domain_name' => $profile['primary_domain'],
            'status' => $profile['primary_status']]];
        $origin = $this->origin($context, observedDomains: $domains);
        $artifact = $this->deliveryArtifact((int) $profile['website_id'], $id);
        $this->assertBinding($artifact, $context, $origin);
        $delivery = $this->delivery($artifact);

        // Include the revision to catch an intervening A → B → A selection.
        if ($this->deliveryProfile($customer, $service) !== $profile) {
            throw new RuntimeException('Checked release delivery authority changed.');
        }
        return $delivery;
    }

    /**
     * @param array{id:string,manifestJson:string,files:array<string,string>} $artifact
     * @return array{artifact:array{id:string,manifestJson:string,files:array<string,string>},redirects:array<string,string>}
     */
    private function delivery(array $artifact): array
    {
        $manifest = self::routingFields($artifact['manifestJson']);
        $origin = $manifest['site']['origin'];
        $redirects = [];
        foreach ($manifest['redirects'] as ['from' => $source, 'to' => $destination]) {
            $location = $origin . $destination;
            $redirects[$source] = $location;
            $redirects[$source . '/'] = $location;
        }
        return ['artifact' => $artifact, 'redirects' => $redirects];
    }

    /** @return array<mixed> */
    private function deliveryProfile(int $customer, int $service): array
    {
        $q = $this->app->db()->prepare('SELECT s.id, s.customer_id, s.plan_id, s.service_type,
            s.status, s.billing_status, s.parent_hold_service_id, s.suspension_reason, p.builder_enabled, c.status AS customer_status,
            w.id AS website_id, w.builder_enrolled, w.publish_status, w.site_path,
            d.selected_release_id, d.revision AS selection_revision,
            pd.id AS primary_domain_id, pd.customer_id AS primary_customer_id,
            pd.domain_name AS primary_domain, pd.status AS primary_status
            FROM services s JOIN customers c ON c.id = s.customer_id
            JOIN plans p ON p.id = s.plan_id JOIN websites w ON w.service_id = s.id
            LEFT JOIN website_redirect_drafts d ON d.website_id = w.id
            LEFT JOIN domains pd ON pd.service_id = s.id AND pd.is_primary = 1
            WHERE s.id = :service AND s.customer_id = :customer LIMIT 2');
        $q->execute(['service' => $service, 'customer' => $customer]);
        $profile = $q->fetch(PDO::FETCH_ASSOC);
        if ($profile === false || $q->fetch(PDO::FETCH_ASSOC) !== false
            || $profile['customer_status'] !== 'active' || !in_array($profile['suspension_reason'], [null, ''], true)) {
            throw new RuntimeException('Checked release delivery site is unavailable.');
        }
        $profile['website'] = ['id' => $profile['website_id'], 'builder_enrolled' => $profile['builder_enrolled']];
        if (!BuilderEnrollmentPolicy::allows($profile)) {
            throw new RuntimeException('Checked release delivery site is unavailable.');
        }
        return $profile;
    }

    /** @return array{id:string,manifestJson:string,files:array<string,string>} */
    private function deliveryArtifact(int $site, string $id): array
    {
        $size = match ($this->app->db()->pdo()->getAttribute(PDO::ATTR_DRIVER_NAME)) {
            'mysql' => 'OCTET_LENGTH(payload_json)',
            'sqlite' => 'LENGTH(CAST(payload_json AS BLOB))',
            default => throw new RuntimeException('Checked release delivery database is unavailable.'),
        };
        $q = $this->app->db()->prepare('SELECT payload_json FROM website_builder_releases
            WHERE website_id = :site AND id = :id AND ' . $size . ' <= ' . self::MAX_DELIVERY_PAYLOAD_BYTES);
        $q->execute(['site' => $site, 'id' => $id]);
        $raw = $q->fetchColumn();
        if (!is_string($raw)) {
            throw new RuntimeException('Checked release delivery payload is missing or exceeds its size bound.');
        }
        return self::decodeReleasePayload($id, $raw);
    }

    /**
     * @param array<mixed> $context
     * @param list<int> $omitted
     * @return Report
     */
    private function validateDraft(array $context, string $rules, array $omitted): array
    {
        if (strlen($rules) > 8192 || !mb_check_encoding($rules, 'UTF-8') || count($omitted) > 100 || count(array_unique($omitted)) !== count($omitted)) {
            throw new RuntimeException('Use up to 20 plain-text redirect rules and the listed page choices.');
        }
        /** @var mixed $website */
        $website = $context['website'] ?? null;
        if (!is_array($website) || !is_array($website['pages'] ?? null) || !array_is_list($website['pages'])) {
            throw new RuntimeException('The saved website pages could not be verified.');
        }
        $excluded = array_fill_keys($omitted, true);
        $known = [];
        $included = [];
        foreach ($website['pages'] as $page) {
            if (!is_array($page) || (!is_string($page['id'] ?? null) && !is_int($page['id'] ?? null))) {
                throw new RuntimeException('The saved website pages could not be verified.');
            }
            $id = filter_var($page['id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id === false || isset($known[$id])) {
                throw new RuntimeException('The saved website pages could not be verified.');
            }
            $known[$id] = true;
            if (!isset($excluded[$id])) { $included[] = $page; }
        }
        if (array_diff_key($excluded, $known) !== []) { throw new RuntimeException('Choose pages belonging to this website.'); }
        $website['pages'] = $included;
        $context['website'] = $website;
        $report = $this->app->builder()->reviewSavedLinks($context, $rules);
        if ($report['errors'] !== []) { throw new RuntimeException(implode(' ', $report['errors'])); }
        return $report;
    }

    /** @param array<mixed> $report */
    private function broken(array $report): bool
    {
        /** @var mixed $issues */
        $issues = $report['issues'] ?? null;
        if (!is_array($issues) || !array_is_list($issues)) { return true; }
        foreach ($issues as $issue) {
            if (!is_array($issue) || ($issue['reason'] ?? null) !== BuilderLinkReview::REDIRECT_ADVICE) { return true; }
        }
        return false;
    }

    /**
     * @param array<mixed> $context
     * @param array<int,list<int>>|null $positions
     * @return array{id:string,manifestJson:string,files:array<string,string>}
     */
    private function candidate(array $context, ?array $positions = null): array
    {
        $state = self::redirectState($context['redirect_state'] ?? null);
        $origin = $this->origin($context);
        $service = is_array($context['service'] ?? null) ? $context['service'] : [];
        $artifact = $this->app->builder()->buildWebsiteRelease((int) $service['customer_id'], (int) $service['id'],
            $origin, $state['rules_text'], self::omittedPageIds(json_decode($state['omitted_json'], true, 512, JSON_THROW_ON_ERROR)));
        return (new BuilderReleaseAssets($this->app))->snapshot($artifact, $context, $positions);
    }

    /** No origin from Host, form input or arbitrary URL. Installed runtime activation remains a separate held operation.
     * @param array<mixed> $context
     * @param list<array<mixed>>|null $observedDomains Primary domain read with the delivery profile
     */
    private function origin(array $context, bool $pinDomain = false, ?array $observedDomains = null): string
    {
        $service = is_array($context['service'] ?? null) ? $context['service'] : [];
        $website = is_array($context['website'] ?? null) ? $context['website'] : [];
        $serviceId = CustomerSupportGrants::id($service['id'] ?? null);
        $customerId = CustomerSupportGrants::id($service['customer_id'] ?? null);
        $websiteId = CustomerSupportGrants::id($website['id'] ?? null);
        if ($serviceId === null || $customerId === null || $websiteId === null) {
            throw new BuilderReleaseDestinationUnavailable();
        }
        if (($service['status'] ?? null) !== 'active' || !empty($service['parent_hold_service_id'])
            || (($service['billing_status'] ?? null) !== 'paid'
                && !(new FreeWebsiteSignup($this->app))->grantedTo($service)
                && !(new InitialInvoiceWaiverProof($this->app))->currentlyGrantsPublication($service)
                && !(new BuilderSubscriptionPayment($this->app))->currentlyGrantsPublication($service))) {
            throw new RuntimeException('This website is held or inactive. Publication is unavailable.');
        }
        /** @var mixed $bindings */
        $bindings = $this->app->config('builder.release_bindings', []);
        /** @var mixed $binding */
        $binding = is_array($bindings) ? ($bindings[$serviceId] ?? null) : null;
        $host = BuilderReleaseDestination::host($binding, $customerId, $websiteId);
        if ($host === null) {
            throw new BuilderReleaseDestinationUnavailable();
        }
        $origin = 'https://' . $host;
        $domains = $observedDomains;
        if ($domains === null) {
            $pdo = $this->app->db()->pdo();
            $lock = $pinDomain && $pdo->inTransaction() && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
            $q = $pdo->prepare('SELECT customer_id, domain_name, status FROM domains WHERE service_id = :service AND is_primary = 1' . $lock);
            $q->execute(['service' => $serviceId]);$domains = $q->fetchAll(PDO::FETCH_ASSOC);
        }
        if (count($domains) !== 1 || !BuilderReleaseDestination::matchesPrimary($domains[0], $customerId, $host)) {
            throw new BuilderReleaseDomainUnavailable();
        }
        return $origin;
    }

    /**
     * @template T
     * @param callable(int,array<mixed>):T $operation
     * @return T
     */
    private function write(int $customer, int $service, int $actor, int $revision, string $operationName, callable $operation): mixed
    {
        $pdo = $this->app->db()->pdo();
        return BuilderSettingsTransaction::run($pdo, function () use ($pdo, $customer, $service, $actor, $revision, $operationName, $operation): mixed {
            $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
            if ($lock !== '') {
                $engineQuery = $pdo->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('website_redirect_drafts', 'website_builder_releases', 'website_pages', 'website_page_revisions')");
                if ($engineQuery === false) { throw new RuntimeException('Cannot verify release table engines.'); }
                $tables = $engineQuery->fetchAll(PDO::FETCH_COLUMN);
                if (count($tables) !== 4 || array_filter($tables, static fn (mixed $engine): bool => !is_string($engine) || strtolower($engine) !== 'innodb') !== []) {
                    throw new RuntimeException('Release tables must use InnoDB before publishing.');
                }
            }
            PaidAccessActor::requireCurrent($pdo, $actor, $customer, $lock);
            $q = $pdo->prepare('SELECT w.id FROM websites w JOIN services s ON s.id = w.service_id WHERE s.id = :service AND s.customer_id = :customer' . $lock);
            $q->execute(['service' => $service, 'customer' => $customer]);
            $site = self::verifiedSiteId($q->fetchColumn());
            $q = $pdo->prepare('SELECT id FROM website_pages WHERE website_id = :site ORDER BY id' . $lock);
            $q->execute(['site' => $site]); $q->fetchAll();
            $context = $this->context($customer, $service);
            if (self::verifiedSiteId($context['website']['id'] ?? null) !== $site) {
                throw new RuntimeException('The website binding changed. Your saved changes were not applied.');
            }
            if ($context['redirect_state']['revision'] !== $revision) { throw new RuntimeException('These redirect settings changed. Reopen and compare your edits.'); }
            $q = $pdo->prepare('SELECT website_id FROM website_redirect_drafts WHERE website_id = :site');
            $q->execute(['site' => $site]);
            if ($q->fetchColumn() === false) {
                $q = $pdo->prepare("INSERT INTO website_redirect_drafts (website_id, revision, rules_text, omitted_json) VALUES (:site, 0, '', '[]')"); $q->execute(['site' => $site]);
            }
            $result = $operation($site, $context);
            $q = $pdo->prepare('SELECT revision, selected_release_id FROM website_redirect_drafts WHERE website_id = :site');$q->execute(['site' => $site]);$after = $q->fetch(PDO::FETCH_ASSOC);
            if ($after === false) { throw new RuntimeException('Redirect settings are unavailable. Reopen and try again.'); }
            $afterRevision = filter_var($after['revision'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
            if ($afterRevision === false || !array_key_exists('selected_release_id', $after)
                || ($after['selected_release_id'] !== null && !is_string($after['selected_release_id']))) {
                throw new RuntimeException('Redirect settings are unavailable. Reopen and try again.');
            }
            $this->app->audit()->log($actor, 'builder.release_' . $operationName, 'website', $site, ['service_id' => $service,
                'previous_release' => $context['redirect_state']['selected_release_id'], 'selected_release' => $after['selected_release_id'],
                'previous_revision' => $revision, 'revision' => $afterRevision]);
            return $result;
        });
    }

    private static function verifiedSiteId(mixed $raw): int
    {
        if ((!is_int($raw) && !is_string($raw))
            || ($site = filter_var($raw, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]])) === false) {
            throw new RuntimeException('Website unavailable.');
        }
        return $site;
    }

    /** @param list<int> $omitted */
    private function updateDraft(int $site, string $rules, array $omitted): void
    {
        $q = $this->app->db()->prepare('UPDATE website_redirect_drafts SET rules_text = :rules, omitted_json = :omitted, revision = revision + 1 WHERE website_id = :site');
        $q->execute(['rules' => $rules, 'omitted' => json_encode($omitted, JSON_THROW_ON_ERROR), 'site' => $site]);
    }

    private function select(int $site, ?string $id): void
    {
        $pdo = $this->app->db()->pdo();
        $pages = $id === null ? [] : self::selectedPages($this->release($site, $id)['manifestJson']);
        $q = $pdo->prepare('UPDATE website_pages SET is_published = 0 WHERE website_id = :site');$q->execute(['site' => $site]);
        foreach ($pages as $page) {
            $q = $pdo->prepare('SELECT id FROM website_page_revisions WHERE id = :revision AND page_id = :page');$q->execute(['revision' => $page['revision_id'], 'page' => $page['page_id']]);
            if ($q->fetchColumn() === false) { throw new RuntimeException('A selected page revision is unavailable. Restore its verified data before rollback.'); }
            $q = $pdo->prepare('UPDATE website_pages SET published_revision_id = :revision, is_published = 1 WHERE website_id = :site AND id = :page');
            $q->execute(['revision' => $page['revision_id'], 'site' => $site, 'page' => $page['page_id']]);
            if ($q->rowCount() !== 1) { throw new RuntimeException('A selected page is unavailable. Restore its verified data before rollback.'); }
        }
        $q = $pdo->prepare('UPDATE websites SET publish_status = :status, published_at = NOW() WHERE id = :site');$q->execute(['status' => $id === null ? 'unpublished' : 'published', 'site' => $site]);
        $q = $this->app->db()->prepare('UPDATE website_redirect_drafts SET selected_release_id = :id, revision = revision + 1 WHERE website_id = :site');
        $q->execute(['id' => $id, 'site' => $site]);
    }

    /** @return array{rules:string,omitted:list<int>} */
    private function releaseDraft(int $site, string $id): array
    {
        $q = $this->app->db()->prepare('SELECT draft_json FROM website_builder_releases WHERE website_id = :site AND id = :id');
        $q->execute(['site' => $site, 'id' => $id]); $raw = $q->fetchColumn();
        if (!is_string($raw)) { throw new RuntimeException('Release unavailable.'); }
        try {
            /** @var mixed $draft */
            $draft = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new RuntimeException('The saved release redirect draft is invalid.', 0, $exception);
        }
        if (!is_array($draft) || !is_string($draft['rules'] ?? null)) {
            throw new RuntimeException('The saved release redirect draft is invalid.');
        }
        return ['rules' => $draft['rules'], 'omitted' => self::omittedPageIds($draft['omitted'] ?? null)];
    }

    /** @return list<int> */
    private static function omittedPageIds(mixed $decoded): array
    {
        if (!is_array($decoded) || !array_is_list($decoded)) {
            throw new RuntimeException('The saved release page choices are invalid.');
        }
        $ids = [];
        foreach ($decoded as $id) {
            if (!is_int($id) || $id < 1) {
                throw new RuntimeException('The saved release page choices are invalid.');
            }
            $ids[] = $id;
        }
        return $ids;
    }

    /** @return list<array{page_id:int,revision_id:int,path:string}> */
    private static function selectedPages(string $encoded): array
    {
        /** @var mixed $manifest */
        $manifest = json_decode($encoded, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($manifest) || !is_array($manifest['pages'] ?? null) || !array_is_list($manifest['pages'])) {
            throw new RuntimeException('Checked release page metadata is invalid.');
        }
        $pages = [];
        foreach ($manifest['pages'] as $page) {
            if (!is_array($page) || !is_int($page['page_id'] ?? null) || $page['page_id'] < 1
                || !is_int($page['revision_id'] ?? null) || $page['revision_id'] < 1 || !is_string($page['path'] ?? null)) {
                throw new RuntimeException('Checked release page metadata is invalid.');
            }
            $pages[] = ['page_id' => $page['page_id'], 'revision_id' => $page['revision_id'], 'path' => $page['path']];
        }
        return $pages;
    }

    /** @return array{id:string,manifestJson:string,files:array<string,string>} */
    private function release(int $site, string $id): array
    {
        $q = $this->app->db()->prepare('SELECT payload_json FROM website_builder_releases WHERE website_id = :site AND id = :id');
        $q->execute(['site' => $site, 'id' => $id]); $raw = $q->fetchColumn();
        if (!is_string($raw)) { throw new RuntimeException('Release unavailable.'); }
        return self::decodeReleasePayload($id, $raw);
    }

    /** @return array{id:string,manifestJson:string,files:array<string,string>} */
    public static function decodeReleasePayload(string $id, string $raw): array
    {
        try { $artifact = json_decode($raw, true, 512, JSON_THROW_ON_ERROR); }
        catch (\JsonException $error) { throw new RuntimeException('Release record is invalid.', 0, $error); }
        if (!is_array($artifact) || !is_array($artifact['files'] ?? null) || !is_string($artifact['id'] ?? null)
            || !is_string($artifact['manifestJson'] ?? null)) { throw new RuntimeException('Release record is invalid.'); }
        $files = [];
        foreach ($artifact['files'] as $path => $encoded) {
            if (!is_string($path) || !is_string($encoded)) { throw new RuntimeException('Release bytes are invalid.'); }
            $bytes = base64_decode($encoded, true); if ($bytes === false) { throw new RuntimeException('Release bytes are invalid.'); }
            $files[$path] = $bytes;
        }
        $release = ['id' => $artifact['id'], 'manifestJson' => $artifact['manifestJson'], 'files' => $files];
        BuilderReleaseAssets::verify($release);
        if (!hash_equals($id, $release['id'])) { throw new RuntimeException('Release identity mismatch.'); }
        return $release;
    }

    /**
     * Reuse publication's destination policy without loading the editor, current drafts or inbox.
     * @param array<mixed> $context Database-owned service and website identity
     * @param array{id:string,manifestJson:string,files:array<string,string>}|null $artifact Verified release payload
     */
    public function verifyBackupDestination(array $context, ?array $artifact = null): string
    {
        $origin = $this->origin($context, pinDomain: true);
        if ($artifact !== null) {
            $this->assertBinding($artifact, $context, $origin);
        }
        return $origin;
    }

    /**
     * Read routing fields only after immutable artifact verification. This is
     * not a substitute for the identity and origin checks in assertBinding().
     *
     * @return array{site:array{website_id:int,service_id:int,customer_id:int,origin:string},pages:list<array{path:string}>,redirects:list<array{from:non-empty-string,to:string}>}
     */
    private static function routingFields(string $encoded): array
    {
        /** @var mixed $manifest */
        $manifest = json_decode($encoded, true, 512, JSON_THROW_ON_ERROR);
        $site = is_array($manifest) && is_array($manifest['site'] ?? null) ? $manifest['site'] : [];
        if (!is_array($manifest) || array_keys($site) !== ['website_id', 'service_id', 'customer_id', 'origin']
            || !is_int($site['website_id'] ?? null) || !is_int($site['service_id'] ?? null)
            || !is_int($site['customer_id'] ?? null) || !is_string($site['origin'] ?? null)
            || !is_array($manifest['pages'] ?? null) || !array_is_list($manifest['pages'])
            || !is_array($manifest['redirects'] ?? null) || !array_is_list($manifest['redirects'])) {
            throw new RuntimeException('Checked release routing metadata is invalid.');
        }
        $pages = array_map(static function (mixed $page): array {
            if (!is_array($page) || !is_string($page['path'] ?? null)) {
                throw new RuntimeException('Checked release page metadata is invalid.');
            }
            return ['path' => $page['path']];
        }, $manifest['pages']);
        $redirects = array_map(static function (mixed $rule): array {
            if (!is_array($rule) || !is_string($rule['from'] ?? null) || !str_starts_with($rule['from'], '/')
                || !is_string($rule['to'] ?? null)) {
                throw new RuntimeException('Checked release redirect metadata is invalid.');
            }
            return ['from' => $rule['from'], 'to' => $rule['to']];
        }, $manifest['redirects']);

        return ['site' => ['website_id' => $site['website_id'], 'service_id' => $site['service_id'],
            'customer_id' => $site['customer_id'], 'origin' => $site['origin']], 'pages' => $pages, 'redirects' => $redirects];
    }

    /**
     * @param array{id:string,manifestJson:string,files:array<array-key,string>} $artifact
     * @param array<mixed> $context
     */
    private function assertBinding(array $artifact, array $context, ?string $origin = null): void
    {
        $manifest = self::routingFields($artifact['manifestJson']);
        $site = $manifest['site'];
        $website = is_array($context['website'] ?? null) ? $context['website'] : [];
        $service = is_array($context['service'] ?? null) ? $context['service'] : [];
        $serviceId = (int) ($service['id'] ?? 0);
        if ($site !== ['website_id' => (int) ($website['id'] ?? 0), 'service_id' => $serviceId,
            'customer_id' => (int) ($service['customer_id'] ?? 0), 'origin' => $origin ?? $this->origin($context)]) {
            throw new RuntimeException('Release belongs to a different website or origin.');
        }
        $paths = array_map(static fn (array $page): array => ['slug' => $page['path']], $manifest['pages']);
        foreach ($manifest['redirects'] as $rule) {
            $paths[] = ['slug' => $rule['from']];
            $paths[] = ['slug' => BuilderLinkReview::pagePath($rule['to'])];
        }
        foreach (array_keys($artifact['files']) as $file) { if (is_string($file) && str_starts_with($file, 'media/')) { $paths[] = ['slug' => '/media']; break; } }
        $this->app->managedContentPaths()->assertServicePages($serviceId, $paths);
    }
}
