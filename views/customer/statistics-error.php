<section class="container py-4" id="statistics-error" aria-labelledby="statistics-error-title">
    <h1 id="statistics-error-title">Statistics unavailable</h1>
    <p><?= ($status ?? 503) === 404 ? 'This website is not available to your account.' : 'We could not load this website. Try opening it again from your dashboard.' ?></p>
    <a class="btn btn-outline-primary" href="/dashboard">Return to dashboard</a>
</section>
