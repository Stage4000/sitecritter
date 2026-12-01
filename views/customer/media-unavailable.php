<section aria-labelledby="media-unavailable-heading" class="site-workspace">
    <h1 id="media-unavailable-heading">Media unavailable</h1>
    <p><?= !empty($temporarilyUnavailable) ? 'We could not load the images right now. If an upload was interrupted, check the latest images before trying it again. Keep any draft edits open in their original tab.' : 'These images are not available to your account or this website. Open the website from your dashboard and choose Media.' ?></p>
    <a class="btn btn-primary" href="/dashboard">Return to your dashboard</a>
</section>
