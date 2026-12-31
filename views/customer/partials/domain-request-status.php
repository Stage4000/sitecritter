<?php
/** Service-scoped saved requests. A domain search filters only the connected domains below. */
$registrationReview = $service['registrationReview'];
$olderRequests = !empty($service['reviewingOlderRequests']);
$reviewUrl = '/services/' . (int) $service['id'];
$reviewParams = ($domainSearch ?? '') === '' ? [] : ['domain_search' => $domainSearch];
?>
<?php if ($registrationReview === null || $registrationReview['items'] || $olderRequests): ?>
    <section id="domain-requests" tabindex="-1" aria-labelledby="domain-requests-title" class="border-bottom pb-3 mb-3">
        <h3 id="domain-requests-title" class="h6 fw-semibold"><?= $olderRequests ? 'Earlier domain requests' : 'Domain requests to check' ?></h3>
        <?php if ($registrationReview === null): ?>
            <p>Saved requests are unavailable. If you already asked to register or renew a domain, check with support before trying again.</p>
        <?php elseif (!$registrationReview['items']): ?>
            <p>No earlier open requests were found. Return to the latest requests to check for changes.</p>
        <?php else: ?>
            <p class="small mb-3">Don’t repeat an open request. These records don’t confirm a charge, ownership or a new expiry date.</p>
            <ul class="list-unstyled mb-3">
                <?php foreach ($registrationReview['items'] as $domainRequest): ?>
                    <li class="border-top py-2">
                        <strong class="d-block mb-1" style="overflow-wrap:anywhere"><?= str_replace('.', '.<wbr>', e($domainRequest['name'])) ?></strong>
                        <div class="d-flex flex-wrap align-items-center gap-2 small">
                            <span class="px-2 py-1 rounded fw-semibold <?= $domainRequest['uncertain'] ? 'text-warning-emphasis bg-warning-subtle' : 'text-body-secondary bg-body-tertiary' ?>">
                                <?= $domainRequest['uncertain'] ? 'Outcome unknown' : 'On hold' ?>
                            </span>
                            <span class="text-body-secondary">
                                <?= $domainRequest['renewal'] ? 'Renewal' : 'Registration' ?>
                                · <?= (int) $domainRequest['years'] ?> <?= $domainRequest['years'] === 1 ? 'year' : 'years' ?>
                            </span>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
            <?php $requestOutcomes = array_column($registrationReview['items'], 'uncertain'); ?>
            <?php if (in_array(true, $requestOutcomes, true)): ?>
                <p class="small mb-2"><strong>Outcome unknown</strong> means support needs to verify the registrar’s records before you pay or submit again.</p>
            <?php endif; ?>
            <?php if (in_array(false, $requestOutcomes, true)): ?>
                <p class="small mb-2"><strong>On hold</strong> means no order was sent to the registrar for that request.</p>
            <?php endif; ?>
        <?php endif; ?>
        <p class="small bg-body-tertiary p-1 p-sm-2 rounded mb-0">Give SiteCritter support the domain name and service #<?= (int) $service['id'] ?>. Keep transfer codes private.</p>
        <?php if ($olderRequests || isset($registrationReview['nextBefore'])): ?>
            <nav class="d-flex flex-wrap gap-2 mt-2" aria-label="Domain request history">
                <?php if ($olderRequests): ?>
                    <a class="btn btn-outline-secondary px-1 px-sm-3" href="<?= e($reviewUrl . ($reviewParams ? '?' . http_build_query($reviewParams) : '')) ?>#domains">Latest requests</a>
                <?php endif; ?>
                <?php if (isset($registrationReview['nextBefore'])): ?>
                    <a class="btn btn-outline-secondary px-1 px-sm-3" href="<?= e($reviewUrl . '?' . http_build_query($reviewParams + ['requests_before' => $registrationReview['nextBefore']])) ?>#domain-requests">Earlier requests</a>
                <?php endif; ?>
            </nav>
        <?php endif; ?>
    </section>
<?php endif; ?>
