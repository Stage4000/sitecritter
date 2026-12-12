<?php

// Keep the included navigation's locals separate from its parent workspace.
(static function (
    array $service,
    bool $canEdit,
    ?array $authUser,
    ?string $workspaceSection,
    bool $workspaceBuilderEditor,
    bool $workspaceArticleIndex,
    bool $workspaceForumEditor,
    bool $workspaceProductsIndex,
    bool $workspaceOfferIndex,
    ?bool $workspaceHasSiteRecord,
    bool $hasMessage,
): void {
    $message = $hasMessage ? true : null;
    require __DIR__ . '/site-navigation.php';
})(
    ['id' => $service['id'], 'service_type' => $service['service_type'] ?? null],
    !empty($canEdit),
    isset($authUser) ? ['roles' => (array) ($authUser['roles'] ?? [])] : null,
    $isolatedSiteNavigationSection ?? $workspaceSection ?? null,
    !empty($workspaceBuilderEditor),
    !empty($workspaceArticleIndex),
    !empty($workspaceForumEditor),
    !empty($workspaceProductsIndex),
    !empty($workspaceOfferIndex),
    isset($workspaceHasSiteRecord) ? (bool) $workspaceHasSiteRecord : null,
    isset($message),
);
