<?php

declare(strict_types=1);

function recover_fixture_attempt(App\Application $app, int $job, int $attempt, bool $stopped): string
{
    $review = App\Services\InterruptedLifecycleReview::read($app, $job, $attempt);
    return $app->queue()->recoverInterrupted($job, $attempt, $stopped, 'reconciled',
        hash('sha256', 'fixture effect reconciliation'), $review['review_sha256']);
}
