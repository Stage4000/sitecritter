<?php
$forms = $browseForms ? ($formSources ?? null) : null;
$moreForms = $forms && ($forms->next !== null || $forms->incomplete || count($forms->pages) > 1);
$oneForm = !$moreForms ? ($forms->pages[0] ?? null) : null;
$builder = '/services/' . (int) $service['id'] . '/builder';
$reviewDraft = $oneForm && $oneForm['version']->hasUnpublishedChanges()
    && ($oneForm['draft'] || $oneForm['published']);
?>
<?php if ($oneForm): ?>
    <p class="site-inbox-form-label">
        Contact form <span aria-hidden="true">·</span> <bdi><?= e($oneForm['title']) ?></bdi>
    </p>
    <p><?= match (true) {
        $oneForm['published'] === true && $oneForm['draft'] !== true =>
            'The published page still includes this form. Your saved draft will leave it out when you publish.',
        $oneForm['published'] === true =>
            'This form is on the published page. The first message will appear here, even if email alerts are off.',
        $oneForm['draft'] === true =>
            'Your form is saved in Builder. Preview the page and publish it to start collecting messages.',
        $oneForm['draft'] === false =>
            'This form is paused in Builder. Turn it on and publish the page to start collecting messages.',
        default => 'The saved page no longer has a form. Add a Contact form in Builder to collect messages.',
    } ?></p>
<?php elseif ($moreForms): ?>
    <p>Contact form messages arrive here. Check which pages have a published form.</p>
<?php elseif ($forms): ?>
    <p>Add a <strong>Contact form</strong> block in Builder. You can try it in preview without sending a message, then publish the page.</p>
<?php else: ?>
    <p>When someone submits a form on this website, you’ll see their message here.</p>
<?php endif; ?>
<div class="site-inbox-get-started">
    <?php if ($reviewDraft): ?>
        <a class="btn btn-primary" href="<?= e($builder . '/releases') ?>">Review saved website</a>
    <?php endif; ?>
    <?php if ($oneForm): ?>
        <a class="btn <?= $reviewDraft ? 'btn-outline-secondary' : 'btn-primary' ?>" href="<?= e($oneForm['edit']) ?>"><?= $oneForm['position'] ? 'Edit form' : 'Edit page' ?></a>
    <?php elseif ($moreForms): ?>
        <a class="btn btn-primary" href="<?= e($formPageUrl()) ?>">View form pages</a>
    <?php elseif ($forms): ?>
        <a class="btn btn-primary" href="<?= e($builder) ?>">Open Builder</a>
    <?php endif; ?>
    <?php if (!empty($directMessageOwner)): ?>
        <a class="<?= $reviewDraft ? 'site-inbox-home' : 'btn btn-outline-secondary' ?>" href="<?= e($messageWorkspacePath . '/email-settings') ?>">Manage email alerts</a>
    <?php endif; ?>
    <?php if ($moreForms): ?><a class="site-inbox-home" href="<?= e($builder) ?>">Open Builder</a><?php endif; ?>
    <a class="site-inbox-home" href="/services/<?= (int)$service['id'] ?>">Website overview</a>
</div>
