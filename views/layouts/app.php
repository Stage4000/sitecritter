<?php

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
