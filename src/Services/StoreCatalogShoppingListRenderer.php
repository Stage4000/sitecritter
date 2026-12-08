<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Independent, script-free presentation of approved catalog items and selected quantities.
 *
 * @psalm-import-type ShoppingProduct from StoreCatalogShoppingList
 * @phpstan-import-type ShoppingProduct from StoreCatalogShoppingList
 */
final class StoreCatalogShoppingListRenderer
{
    /**
     * @param list<ShoppingProduct> $products
     * @param array{quantities:array<int,int>,options:array<int,int>,problemIds:list<int>,lines:list<array{name:string,quantity:int,option:?string,amount:string}>,subtotal:?string} $list
     */
    public function render(string $key, int $revision, string $site, array $products, array $list, ?string $notice, ?string $downloadUrl = null): string
    {
        $e = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $index = StoreCatalogUrls::path($key);
        $action = StoreCatalogUrls::path($key, 'shopping-list');
        ob_start();
        ?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <meta name="color-scheme" content="light dark">
    <title>Shopping list · <?= $e($site) ?></title>
    <style>
    :root{color-scheme:light dark;--paper:#f5f7fa;--surface:#fff;--ink:#182a38;--muted:#465d6c;--line:#cbd6de;--action:#005f64;--warn:#8a231e;font:100%/1.55 system-ui,sans-serif}
    *{box-sizing:border-box}body{margin:0;background:var(--paper);color:var(--ink);overflow-wrap:anywhere}main{max-width:62rem;margin:auto;padding:2rem 1.25rem 3rem}h1,h2{line-height:1.22}a{color:var(--action);text-underline-offset:.21em}a,button{min-height:44px}a{display:inline-flex;align-items:center}:is(a,button,input,select):focus-visible{outline:3px solid var(--action);outline-offset:3px}
    .intro,.results,.card,.notice{padding:clamp(1rem,3vw,1.4rem);border:1px solid var(--line);border-radius:1rem;background:var(--surface);min-width:0}.intro{border-inline-start:.27rem solid var(--action)}h1{margin:.35rem 0 .75rem;font-size:clamp(1.75rem,5vw,2.45rem)}.intro p:last-child{margin-bottom:0}.kicker{font-weight:650;color:var(--action);margin:0}.muted{color:var(--muted)}
    .notice{border-color:var(--warn);margin:1.25rem 0}.notice p{margin:.25rem 0}.results{margin:1.5rem 0;border-inline-start:.27rem solid var(--action)}.results h2{margin-top:0}.summary-list{padding-inline-start:1.4rem}.summary-list li+li{margin-top:.65rem}.summary-list span{display:block}.subtotal{font-size:1.23rem}
    .products{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,17rem),1fr));gap:1rem}.card{margin:0;width:100%}.card legend{max-width:100%;font-weight:700;padding:0 .25rem;line-height:1.25}.card label{display:block;margin:.6rem 0 .2rem;font-weight:650}.card select,.card input{display:block;min-height:44px;max-width:100%;border:1px solid var(--line);border-radius:.35rem;background:var(--surface);color:var(--ink);padding:.42rem .65rem;font:inherit}.card input{width:7rem}.card select{width:100%}.card .problem{color:var(--warn);margin:.5rem 0}.actions{display:flex;flex-wrap:wrap;gap:.75rem 1rem;margin:1.35rem 0}.actions button{background:var(--action);color:var(--surface);border:1px solid var(--action);border-radius:.45rem;font:inherit;font-weight:700;padding:.65rem 1rem}
    @media(prefers-color-scheme:dark){:root{--paper:#10222c;--surface:#182f3b;--ink:#f1f6fa;--muted:#c1d0da;--line:#506a79;--action:#9ce8db;--warn:#ffad99}}
    @media print{nav,form,.notice,.estimate-download{display:none}body,.intro,.results{background:white;color:black}main{padding:0}}
    </style>
</head>
<body>
<main>
    <nav aria-label="Catalog navigation"><a href="<?= $e($index) ?>">Back to products</a></nav>
    <header class="intro">
        <p class="kicker"><?= $e($site) ?></p><h1>Shopping list</h1>
        <p>Pick quantities from this catalog to calculate a merchandise estimate. This does not place an order, reserve stock, or include tax or delivery.</p>
    </header>
    <?php if ($notice !== null): ?>
        <div class="notice" role="alert"><p><?= $e($notice) ?></p>
            <?php if ($list['problemIds'] !== []): ?><ul>
                <?php foreach ($products as $product): if (!in_array($product['id'], $list['problemIds'], true)) { continue; } ?>
                    <li><a href="#choice-<?= $e((string)$product['id']) ?>">Choose an option for <?= $e($product['name']) ?></a></li>
                <?php endforeach; ?>
            </ul><?php endif; ?>
        </div>
    <?php endif; ?>
    <?php if ($list['lines'] !== []): ?>
        <section class="results" aria-labelledby="list-summary">
            <h2 id="list-summary">Your merchandise estimate</h2>
            <ul class="summary-list">
                <?php foreach ($list['lines'] as $line): ?><li>
                    <strong><?= $e($line['name']) ?></strong>
                    <span>Quantity: <?= $line['quantity'] ?><?= $line['option'] === null ? '' : ' · ' . $e($line['option']) ?></span>
                    <span><?= $e($line['amount']) ?> USD</span>
                </li><?php endforeach; ?>
            </ul>
            <?php if ($list['subtotal'] !== null): ?><p class="subtotal"><strong>Merchandise subtotal: <?= $e($list['subtotal']) ?> USD</strong></p><?php endif; ?>
            <p class="muted">Prices shown are from the approved catalog. No payment is taken.</p>
            <?php if ($downloadUrl !== null): ?><a class="estimate-download" download="sitecritter-shopping-estimate.txt" href="<?= $e($downloadUrl) ?>">Download estimate (text)</a><?php endif; ?>
        </section>
    <?php endif; ?>
    <form method="get" action="<?= $e($action) ?>" aria-label="Build your shopping list">
        <input type="hidden" name="version" value="<?= $revision ?>">
        <div class="actions"><button type="submit">Calculate list</button><a href="<?= $e($action) ?>">Start over</a></div>
        <div class="products">
        <?php foreach ($products as $product):
            $id = $product['id']; $idText = $e((string)$id); $problem = in_array($id, $list['problemIds'], true);
            ?>
            <fieldset class="card">
                <legend><?= $e($product['name']) ?></legend>
                <p><?= $e($product['price']) ?> USD each<?= $product['options'] === [] ? '' : ' for any listed option' ?></p>
                <?php if ($product['options'] !== []): ?>
                    <label for="choice-<?= $idText ?>">Option</label>
                    <select id="choice-<?= $idText ?>" name="choice[<?= $idText ?>]"<?= $problem ? ' aria-invalid="true" aria-describedby="choice-note-' . $idText . '"' : '' ?>>
                        <option value="">Choose an option</option>
                        <?php foreach ($product['options'] as $option): ?>
                            <option value="<?= $e((string)$option['id']) ?>"<?= ($list['options'][$id] ?? null) === $option['id'] ? ' selected' : '' ?>><?= $e($option['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php if ($problem): ?><p class="problem" id="choice-note-<?= $idText ?>">Choose one of this product’s listed options.</p><?php endif; ?>
                <?php endif; ?>
                <label for="qty-<?= $idText ?>">Quantity</label>
                <input id="qty-<?= $idText ?>" name="qty[<?= $idText ?>]" type="number" min="0" max="99" step="1" inputmode="numeric" value="<?= $e((string)($list['quantities'][$id] ?? 0)) ?>">
            </fieldset>
        <?php endforeach; ?>
        </div>
        <div class="actions"><button type="submit">Update estimate</button></div>
    </form>
</main>
</body>
</html>
        <?php
        return (string)ob_get_clean();
    }
}
