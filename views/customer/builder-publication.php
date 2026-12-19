<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/builder-publication' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$authUser, $candidate, $publication_error, $publication_notice, $redirect_state] = $scope('authUser', 'candidate', 'publication_error', 'publication_notice', 'redirect_state');
    [$release_error, $releases, $report, $selected_error, $selected_only_page_paths] = $scope('release_error', 'releases', 'report', 'selected_error', 'selected_only_page_paths');
    [$selected_page_bindings, $service, $submitted, $suggestion_tokens, $suggestions] = $scope('selected_page_bindings', 'service', 'submitted', 'suggestion_tokens', 'suggestions');
    [$website, $selected_routing, $link_repair_tokens, $rechecked, $impact] = $scope('website', 'selected_routing', 'link_repair_tokens', 'rechecked', 'impact');
}
?><?php

echo \App\View\BuilderPublicationView::body([
    'service' => $service, 'website' => $website, 'redirect_state' => $redirect_state,
    'impact' => $impact ?? null, 'candidate' => $candidate ?? null, 'selected_page_bindings' => $selected_page_bindings ?? null,
    'selected_only_page_paths' => $selected_only_page_paths ?? [], 'selected_routing' => $selected_routing ?? null,
    'suggestions' => $suggestions ?? [],
    'suggestion_tokens' => $suggestion_tokens ?? [], 'link_repair_tokens' => $link_repair_tokens ?? [],
    'selected_error' => $selected_error ?? null, 'rechecked' => $rechecked ?? false,
    'release_error' => $release_error ?? null, 'releases' => $releases ?? [], 'report' => $report ?? null,
], $authUser ?? null, $publication_error ?? null, $publication_notice ?? null, $submitted ?? null);
