<?php
use App\Services\RawHostingBillingCalendar;

// The same pair of months works in every year. May into June shows both
// month-end clipping and a 30-day prorate without suggesting an activation date.
$exampleStarts = [1, 16, 31];
?>
<details class="catalog-renewal">
    <summary>
        <svg aria-hidden="true" viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round">
            <rect x="3" y="5" width="18" height="16" rx="3"/><path d="M7 3v4m10-4v4M3 10h18m-13 5h3m3 0h2"/>
        </svg>
        What will my first renewal cost?
    </summary>
    <div class="renewal-body">
        <p>Paid Builder plans start with one month up front. Coverage begins when you can edit.</p>
        <fieldset>
            <legend>Try a Builder start date</legend>
            <div class="renewal-choices">
                <?php foreach ($exampleStarts as $day): ?>
                    <label>
                        <input type="radio" name="billing-example" value="<?= $day ?>"<?= $day === 16 ? ' checked' : '' ?>>
                        May <?= $day ?>
                    </label>
                <?php endforeach; ?>
            </div>
        </fieldset>
        <div aria-live="polite" aria-atomic="true">
            <?php foreach ($exampleStarts as $day): ?>
                <?php
                $start = new DateTimeImmutable("2027-05-$day 00:00:00", new DateTimeZone('UTC'));
                $examples = array_map(static fn (array $plan): array =>
                    RawHostingBillingCalendar::schedule($start, $plan['cents']), $examplePlans);
                $period = $examples[array_key_first($examples)];
                $partial = $period['first_end'] < $period['bridge_end'];
                ?>
                <div class="renewal-sample" data-day="<?= $day ?>">
                    <div class="renewal-period">
                        <p>
                            <?php if ($day === 31): ?>
                                <strong>June 30 · One day to cover</strong>
                                Your first month ends on June 30, one day before July 1.
                            <?php elseif ($day === 16): ?>
                                <strong>June 16 · 15 days to cover</strong>
                                Your first month ends on June 16. The gap to July 1 is half of June.
                            <?php else: ?>
                                <strong>June 1 · Full month</strong>
                                Billing lines up with the first. There’s no gap to cover.
                            <?php endif; ?>
                        </p>
                        <div class="renewal-month" aria-hidden="true">
                            <span>June 1</span><span>June 30</span>
                            <div class="renewal-days">
                                <?php for ($date = 1; $date <= 30; $date++): ?>
                                    <span<?= $partial && $date >= (int) $period['first_end']->format('j') ? ' class="partial-day"' : '' ?>></span>
                                <?php endfor; ?>
                            </div>
                        </div>
                    </div>
                    <?php foreach ($examplePlans as $key => $offer): ?>
                        <?php
                        $sample = $examples[$key];
                        $waived = $partial && RawHostingBillingCalendar::waivesPeriod('bridge', $sample['bridge_cents']);
                        ?>
                        <div class="renewal-plan">
                            <a href="#plan-<?= (int) $offer['id'] ?>"><bdi><?= e($offer['name']) ?></bdi></a>
                            <dl>
                                <div><dt>Up front</dt><dd><?= e(format_money($offer['price'])) ?></dd></div>
                                <?php if ($partial): ?>
                                    <div>
                                        <dt><?= e($sample['first_end']->format('F j')) ?> · Partial</dt>
                                        <dd><?= $waived ? '$0.00' : e(format_money($sample['bridge_cents'] / 100)) ?>
                                            <?php if ($waived): ?>
                                                <small><?= $sample['bridge_cents'] > 0 ? e(format_money($sample['bridge_cents'] / 100)) . ' waived' : 'Under $0.50' ?></small>
                                            <?php endif; ?>
                                        </dd>
                                    </div>
                                <?php endif; ?>
                                <div>
                                    <dt>Monthly from <?= e($sample['bridge_end']->format('F j')) ?></dt>
                                    <dd><?= e(format_money($offer['price'])) ?></dd>
                                </div>
                            </dl>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endforeach; ?>
        </div>
        <p class="renewal-note">Examples start at midnight UTC. Hosting only, in USD. A partial month under $0.50 is free. At $0.50 or more, you pay the prorated amount.</p>
    </div>
</details>
