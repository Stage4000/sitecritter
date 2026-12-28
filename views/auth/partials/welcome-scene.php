<?php
[$entryTopic, $entryTitle, $entryDescription] = match ($template ?? '') {
    'auth/register' => [
        'Getting started', 'A place for your work.',
        'Create an account to see what’s available. You decide whether to place an order.',
    ],
    'auth/forgot-password' => ['Account recovery', 'Need a hand signing in?', !empty($recovery_available)
        ? 'Use the email address currently on your account. You won’t need your old password.'
        : 'SiteCritter support can help you get back into your account.'],
    'auth/reset-password' => !empty($reset_valid)
        ? ['Account recovery', 'A fresh start.', 'Once you save your new password, this reset link expires.']
        : ['Account recovery', 'Need another link?', 'Each reset link works once and expires after 30 minutes.'],
    default => isset($support_return)
        ? ['SiteCritter support', 'Back to your inbox.', 'Sign in to pick up your support conversation.']
        : ['Your workspace', 'Welcome back.', 'Manage your websites, billing and support in one place.'],
};
?>
<aside class="site-auth-story" aria-labelledby="site-auth-story-heading">
    <div class="site-auth-story-copy">
        <p class="site-auth-eyebrow"><?= e($entryTopic) ?></p>
        <h2 id="site-auth-story-heading"><?= e($entryTitle) ?></h2>
        <p><?= e($entryDescription) ?></p>
    </div>
    <div class="site-auth-story-art">
        <img src="/assets/scenes/sitecritter-account-doorway-v1-512.webp"
             srcset="/assets/scenes/sitecritter-account-doorway-v1-512.webp 512w, /assets/scenes/sitecritter-account-doorway-v1-1024.webp 1024w, /assets/scenes/sitecritter-account-doorway-v1-1536.webp 1536w"
             sizes="(min-width: 64rem) 520px, 1px" width="1536" height="1024" alt=""
             loading="lazy" decoding="async">
    </div>
</aside>
