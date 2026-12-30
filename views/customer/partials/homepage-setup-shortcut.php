<?php
// The dashboard can contain several websites. Only mount the existing Builder
// guide for the exact empty site selected by onboarding, in its own view scope.
if (!isset($scope) || !$scope instanceof \App\View\ViewScope || !\App\Services\PlatformSuperAdmin::isDirectSession()) {
    return;
}
[$setupOwner, $setupServices, $setupDetail, $setupSupport] = $scope('authUser', 'services', 'service', 'inCustomerSupport');
if ($setupSupport || !is_array($setupOwner) || empty($setupOwner['id']) || empty($setupOwner['customer_id'])
    || !in_array('customer', (array) ($setupOwner['roles'] ?? []), true)
    || array_intersect(['admin', 'support', 'support_agent'], (array) $setupOwner['roles'])) {
    return;
}
foreach (is_array($setupDetail) ? [$setupDetail] : (array) $setupServices as $setupService) {
    if (!is_array($setupService) || (int) ($setupService['id'] ?? 0) !== $setupServiceId
        || (int) ($setupService['customer_id'] ?? 0) !== (int) $setupOwner['customer_id']
        || ($setupService['status'] ?? null) !== 'active' || isset($setupService['parent_hold_service_id'])
        || !\App\Services\BuilderEnrollmentPolicy::allows($setupService)) {
        continue;
    }
    $setupSite = $setupService['website'] ?? null;
    if (!is_array($setupSite) || empty($setupSite['id']) || ($setupSite['pages'] ?? null) !== []) {
        return;
    }
    ?>
    <div class="homepage-setup-shortcut">
        <?php
        (static function (array $authUser, array $service, array $website): void {
            require __DIR__ . '/builder-homepage-guide.php';
        })($setupOwner, $setupService, $setupSite);
        ?>
        <span class="homepage-setup-note">Pick a design, edit the example sections and set up your contact form.</span>
    </div>
    <?php
    break;
}
