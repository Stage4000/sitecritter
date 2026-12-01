<?php if (isset($signup_plan_id)): ?>
    <aside class="site-auth-plan" aria-labelledby="signup-plan-heading">
        <h2 id="signup-plan-heading"><?= isset($signup_plan) ? 'Your plan choice' : 'Review plans after signing in' ?></h2>
        <?php if (isset($signup_plan)): ?>
            <p class="site-auth-plan-name"><?= e($signup_plan['product_name']) ?> · <?= e($signup_plan['name']) ?></p>
            <p><?= format_money($signup_plan['price_monthly']) ?> / month</p>
            <p><?= \App\Services\FreeWebsiteSignup::eligible($signup_plan)
                ? 'You’ll review this free plan before starting your website. No payment is required.'
                : 'You’ll review the current price and details before creating an order.' ?></p>
        <?php else: ?>
            <p>That plan can’t be confirmed right now. You can choose from the current plans after account setup.</p>
        <?php endif; ?>
    </aside>
<?php endif; ?>
