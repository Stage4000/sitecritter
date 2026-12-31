<div class="border-top mt-3 pt-3 text-break">
    <div class="d-flex flex-wrap justify-content-between align-items-baseline gap-2 mb-1">
        <h3 class="h6 fw-bold mb-0">Additional hosting at no charge</h3>
        <strong>$0.00 USD due</strong>
    </div>
    <p class="small mb-3">Nothing carries over to your next invoice.</p>
    <dl class="d-flex flex-wrap gap-2 mb-0">
        <div class="flex-fill">
            <dt class="small">Starts</dt>
            <dd class="mb-0"><?= e($waiver['startsAt']) ?></dd>
        </div>
        <div class="flex-fill">
            <dt class="small">Ends (exclusive)</dt>
            <dd class="mb-0"><?= e($waiver['endsAt']) ?></dd>
        </div>
    </dl>
    <dl class="d-flex flex-wrap gap-2 mt-2 mb-0">
        <div class="flex-fill">
            <dt class="small">Calculated prorate</dt>
            <dd class="mb-0"><?= e($waiver['amount']) ?> USD</dd>
        </div>
        <div class="flex-fill">
            <dt class="small">Waived</dt>
            <dd class="mb-0"><?= e($waiver['amount']) ?> USD</dd>
        </div>
    </dl>
</div>
