<style>
.site-workspace { max-width: 960px; margin: 0 auto; padding: 24px 16px; color: #182230; font-size: 18px; line-height: 1.6; overflow-wrap: anywhere; }
.site-workspace a { color: #124a83; text-decoration: underline; }
.site-workspace a:focus-visible { outline: 3px solid #124a83; outline-offset: 3px; }
.site-navigation, .site-workspace nav { display: flex; flex-wrap: wrap; gap: 8px; margin: 16px 0 24px; }
.site-navigation .site-link, .site-workspace .site-link { display: inline-flex; align-items: center; min-height: 44px; padding: 8px 14px; border: 1px solid #63758a; border-radius: 6px; }
.site-navigation .site-link { color: #124a83; background: #fff; text-decoration: none; }
.site-navigation .site-link:hover { text-decoration: underline; }
.site-navigation .site-link:focus-visible { outline: 3px solid #124a83; outline-offset: 3px; }
.site-navigation .site-link[aria-current] { background: #eaf3fc; border-color: #124a83; font-weight: 650; }
.site-workspace .message-card { display: block; padding: 16px; margin: 12px 0; border: 1px solid #63758a; border-radius: 8px; overflow-wrap: anywhere; }
.site-workspace .message-card span { display: block; color: #344054; }
.site-workspace .message-body { white-space: pre-wrap; overflow-wrap: anywhere; padding: 16px; background: #f3f5f7; border-radius: 8px; }
.site-workspace .email-retry-button { font: inherit; min-height: 48px; padding: 10px 16px; background: #124a83; color: #fff; border: 2px solid #124a83; border-radius: 6px; cursor: pointer; }
.site-workspace .email-retry-button:focus-visible { outline: 3px solid #182230; outline-offset: 4px; }
.site-workspace dt { font-weight: 700; margin-top: 12px; }.site-workspace dd { margin-left: 0; overflow-wrap: anywhere; }
</style>
<nav class="site-navigation" aria-label="Website navigation">
    <a class="site-link" href="/services/<?= e((string)$service['id']) ?>" <?= ($workspaceSection ?? '') === 'overview' ? 'aria-current="page"' : '' ?>>Overview</a>
    <?php if ($canEdit): ?><a class="site-link" href="/services/<?= e((string)$service['id']) ?>/builder" <?= ($workspaceSection ?? '') === 'builder' ? 'aria-current="' . (!empty($workspaceBuilderEditor) ? 'location' : 'page') . '"' : '' ?>>Edit website</a><?php endif; ?>
    <a class="site-link" href="/services/<?= e((string)$service['id']) ?>/forms" <?= ($workspaceSection ?? 'messages') === 'messages' ? 'aria-current="' . (($message ?? null) === null ? 'page' : 'location') . '"' : '' ?>>Messages</a>
    <a class="site-link" href="/services/<?= e((string)$service['id']) ?>/forms/email-settings" <?= ($workspaceSection ?? 'messages') === 'email' ? 'aria-current="page"' : '' ?>>Email alerts</a>
    <?php if ($canEdit): ?><a class="site-link" href="/services/<?= e((string)$service['id']) ?>/articles" <?= ($workspaceSection ?? 'messages') === 'articles' ? 'aria-current="' . (!empty($workspaceArticleIndex) ? 'page' : 'location') . '"' : '' ?>>Articles</a><?php endif; ?>
    <?php if ($canEdit): ?><a class="site-link" href="/services/<?= e((string)$service['id']) ?>/forum" <?= ($workspaceSection ?? '') === 'forum' ? 'aria-current="' . (!empty($workspaceForumEditor) ? 'location' : 'page') . '"' : '' ?>>Forum</a><?php endif; ?>
    <?php if ($canEdit): ?><a class="site-link" href="/services/<?= e((string)$service['id']) ?>/store/products" <?= ($workspaceSection ?? '') === 'products' ? 'aria-current="' . (!empty($workspaceProductsIndex) ? 'page' : 'location') . '"' : '' ?>>Products</a><?php endif; ?>
    <?php if ($canEdit): ?><a class="site-link" href="/services/<?= e((string)$service['id']) ?>/paid-access" <?= ($workspaceSection ?? '') === 'paid-access' ? 'aria-current="' . (!empty($workspaceOfferIndex) ? 'page' : 'location') . '"' : '' ?>>Paid access</a><?php endif; ?>
</nav>
