<?php
if (($template ?? null) === 'customer/domain-dates' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$dates] = $scope('dates');
}
$index = '/websites?view=domains';
?>
<link rel="stylesheet" href="/assets/domain-dates.css?v=calendar-1">
<div class="container site-workspace domain-dates">
    <a class="dates-back" href="/websites">
        <svg width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M17 10H3m7-7-7 7 7 7"/></svg>
        Websites
    </a>
    <h1>Domain dates</h1>
    <?php if (!isset($dates)): ?>
        <section class="dates-empty" aria-labelledby="dates-error">
            <h2 id="dates-error">We couldn’t load your domains</h2>
            <p>Try again in a moment or open a website to check individual domain records.</p>
            <a class="btn btn-primary" href="<?= e($index) ?>">Try again</a>
        </section>
    <?php elseif (!$dates['counts']['all'] && $dates['query'] === ''): ?>
        <section class="dates-empty" aria-labelledby="dates-first">
            <h2 id="dates-first">No domains connected yet</h2>
            <p>Open a website and choose Domains to connect an address you own. Dates for registered domains will appear here when available.</p>
            <a class="btn btn-primary" href="/websites">View websites</a>
        </section>
    <?php else: ?>
        <?php
        $filters = ['all' => 'All', 'past' => 'Past dates', 'soon' => 'Next 30 days', 'review' => 'Check record', 'later' => 'Later', 'external' => 'External'];
        $chosen = $dates['filter'];
        $total = $dates['counts'][$chosen];
        $today = new DateTimeImmutable($dates['today'], new DateTimeZone('UTC'));
        $url = static function (string $filter, int $number = 1) use ($index, $dates): string {
            return $index . ($filter === 'all' ? '' : '&show=' . $filter)
                . ($dates['query'] === '' ? '' : '&q=' . rawurlencode($dates['query']))
                . ($number > 1 ? '&page=' . $number : '') . '#date-results';
        };
        ?>
        <p class="dates-intro">Saved expiry dates across your websites. Open a record to check for updates before renewing.</p>
        <form action="/websites#date-results" method="get" role="search" aria-label="Find domains">
            <input type="hidden" name="view" value="domains">
            <?php if ($chosen !== 'all'): ?><input type="hidden" name="show" value="<?= e($chosen) ?>"><?php endif; ?>
            <label for="dates-search">Domain or service name</label>
            <div class="dates-query">
                <input class="form-control" type="search" name="q" maxlength="120" id="dates-search" value="<?= e($dates['query']) ?>">
                <button type="submit" class="btn btn-primary">Search</button>
                <?php if ($dates['query'] !== '' || $chosen !== 'all'): ?>
                    <a href="<?= e($index) ?>">Reset</a>
                <?php endif; ?>
            </div>
        </form>
        <nav class="dates-choices" aria-label="Filter domain dates">
            <?php foreach ($filters as $key => $label): ?>
                <a href="<?= e($url($key)) ?>"<?= $chosen === $key ? ' aria-current="page"' : '' ?>>
                    <span><?= e($label) ?></span> <strong><?= (int) $dates['counts'][$key] ?></strong>
                </a>
            <?php endforeach; ?>
        </nav>
        <section aria-labelledby="date-results">
            <h2 tabindex="-1" id="date-results"><?= $chosen === 'all' ? 'All domains' : e($filters[$chosen]) ?><?= $dates['query'] === '' ? '' : ' for “' . e($dates['query']) . '”' ?></h2>
            <p class="dates-caption"><?= (int) $total ?> <?= $total === 1 ? 'domain' : 'domains' ?> · <?php if ($chosen === 'soon'): ?>Today through <?= e($today->modify('+30 days')->format('M j, Y')) ?> UTC<?php elseif ($chosen === 'review'): ?>Check with support before repeating a request.<?php else: ?>Dates in UTC<?php endif; ?></p>
            <?php if (!$dates['records']): ?>
                <div class="dates-empty">
                    <p><?= $total > 0 ? 'The list changed while you were looking.' : 'No domains match this view.' ?></p>
                    <a href="<?= e($index) ?>">Show all domains</a>
                </div>
            <?php else: ?>
                <ul class="dates-rows">
                <?php foreach ($dates['records'] as $record): ?>
                    <?php
                    $group = $record['group'];
                    $date = $record['date'] === null ? null : new DateTimeImmutable($record['date'], $today->getTimezone());
                    $label = match ($group) {
                        'external' => 'Check with your registrar',
                        'review' => $record['failed'] ? 'Update failed' : 'Check record',
                        'past' => 'Date passed',
                        'soon' => $date == $today ? 'Due today' : ($date == $today->modify('+1 day') ? 'Due tomorrow' : 'Due in ' . $today->diff($date)->days . ' days'),
                        default => 'Saved expiry',
                    };
                    ?>
                    <li class="dates-row dates-<?= e($group) ?>">
                        <div class="dates-host">
                            <svg class="dates-symbol" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.65" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <?php if ($group === 'external'): ?>
                                    <circle cx="12" cy="12" r="9"/><ellipse cx="12" cy="12" rx="4" ry="9"/><path d="M3 12h18"/>
                                <?php elseif ($group === 'review'): ?>
                                    <path d="M10.3 4a2 2 0 0 1 3.4 0l8 14a2 2 0 0 1-1.7 3H4a2 2 0 0 1-1.7-3zM12 9v4m0 4h.01"/>
                                <?php else: ?>
                                    <rect x="3" y="5" width="18" height="16" rx="3"/><path d="M7 3v4m10-4v4M3 10h18M8 15h2m4 0h2"/>
                                <?php endif; ?>
                            </svg>
                            <div>
                                <h3><bdi><?= str_replace('.', '.<wbr>', e($record['domain'])) ?></bdi></h3>
                                <span class="dates-meta"><?= e($record['site']) ?> · #<?= (int) $record['service'] ?></span>
                                <?php if ($record['simulated']): ?><strong class="d-block">Simulated record</strong><?php endif; ?>
                            </div>
                        </div>
                        <div>
                            <strong class="dates-state"><?= e($label) ?></strong>
                            <?php if ($date !== null): ?>
                                <span class="dates-meta"><?= $group === 'review' ? 'Previous date · ' : '' ?><time datetime="<?= e($date->format('Y-m-d')) ?>"><?= e($date->format('M j, Y')) ?></time></span>
                            <?php elseif ($group === 'review'): ?>
                                <span class="dates-meta">No reliable date</span>
                            <?php endif; ?>
                        </div>
                        <a href="/services/<?= (int) $record['service'] ?>#connected-domain-<?= (int) $record['id'] ?>">
                            <span>View record<span class="visually-hidden"> for <?= e($record['domain']) ?></span></span>
                            <svg width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M3 10h14m-7-7 7 7-7 7"/></svg>
                        </a>
                    </li>
                <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <?php if ($dates['lastPage'] > 1): ?>
                <nav class="dates-paging" aria-label="Domain date pages">
                    <?php if ($dates['page'] > 1): ?><a rel="prev" href="<?= e($url($chosen, $dates['page'] - 1)) ?>">Previous page</a><?php endif; ?>
                    <span>Page <?= (int) $dates['page'] ?> of <?= (int) $dates['lastPage'] ?></span>
                    <?php if ($dates['page'] < $dates['lastPage']): ?><a rel="next" href="<?= e($url($chosen, $dates['page'] + 1)) ?>">Next page</a><?php endif; ?>
                </nav>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</div>
