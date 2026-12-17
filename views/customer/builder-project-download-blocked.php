<?php
if (($template ?? null) === 'customer/builder-project-download-blocked' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$serviceId, $title] = $scope('serviceId', 'title');
}
$title = 'SiteCritter project download blocked';
?>
<div class="container py-4 site-workspace text-break">
    <h1 class="h3">This project couldn’t be downloaded</h1>
    <p>A saved draft uses a block that can’t be copied into an editable project.</p>
    <p>Nothing was downloaded or published. Your saved drafts are unchanged.</p>
    <p>Return to the review to check which saved drafts were considered. Keep the original drafts if you need those blocks.</p>
    <a class="btn btn-primary" style="min-height:44px" href="/services/<?= (int) $serviceId ?>/builder/project-source-review">Return to project review</a>
</div>
