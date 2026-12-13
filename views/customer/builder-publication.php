<?php

echo \App\View\BuilderPublicationView::body([
    'service' => $service, 'website' => $website, 'redirect_state' => $redirect_state,
    'candidate' => $candidate ?? null, 'selected_page_bindings' => $selected_page_bindings ?? null,
    'selected_only_page_paths' => $selected_only_page_paths ?? [], 'suggestions' => $suggestions ?? [],
    'suggestion_tokens' => $suggestion_tokens ?? [], 'selected_error' => $selected_error ?? null,
    'release_error' => $release_error ?? null, 'releases' => $releases ?? [], 'report' => $report ?? null,
], $authUser ?? null, $publication_error ?? null, $publication_notice ?? null, $submitted ?? null);
