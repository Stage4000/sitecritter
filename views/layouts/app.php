<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'layouts/app' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$app, $authUser, $content, $documentTitle, $flashes] = $scope('app', 'authUser', 'content', 'documentTitle', 'flashes');
    [$platformDisplayName, $signup_plan_id, $staffSupportInbox] = $scope('platformDisplayName', 'signup_plan_id', 'staffSupportInbox');
}
?><?php

// Retain this layout entry for callers that include the view directly.
echo \App\View\DefaultLayout::render(
    $app,
    $authUser,
    $flashes,
    $platformDisplayName ?? null,
    $documentTitle ?? (string) $app->config('name'),
    \App\Services\CatalogService::signupPlanId($signup_plan_id ?? null),
    ($staffSupportInbox ?? false) === true,
    $content,
);
