<style>
#statistics-error { color:#182b43; background:#f5f7fb; }
#statistics-error a { display:inline-flex; align-items:center; min-height:44px; color:#14528b; border-color:#14528b; background:transparent; }
#statistics-error a:hover { text-decoration:underline; }
#statistics-error a:focus-visible { outline:3px solid #14528b; outline-offset:3px; }
@media (prefers-color-scheme: dark) {
:root:not([data-bs-theme]) #statistics-error{ color:#e2eaf4; background:#101c2c; }
:root:not([data-bs-theme]) #statistics-error a{ color:#a4d8ff; border-color:#a4d8ff; }
:root:not([data-bs-theme]) #statistics-error a:focus-visible{ outline-color:#a4d8ff; }
}

:root[data-bs-theme="dark"] #statistics-error{ color:#e2eaf4; background:#101c2c; }
:root[data-bs-theme="dark"] #statistics-error a{ color:#a4d8ff; border-color:#a4d8ff; }
:root[data-bs-theme="dark"] #statistics-error a:focus-visible{ outline-color:#a4d8ff; }

</style>
<section class="container py-4" id="statistics-error" aria-labelledby="statistics-error-title">
    <h1 id="statistics-error-title">Statistics unavailable</h1>
    <p><?= ($status ?? 503) === 404 ? 'This website is not available to your account.' : 'We could not load this website. Try opening it again from your dashboard.' ?></p>
    <a class="btn btn-outline-primary" href="/dashboard">Return to dashboard</a>
</section>
