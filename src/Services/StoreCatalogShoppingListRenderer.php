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
     * @param array{quantities:array<int,int>,options:array<int,int>,problemIds:list<int>,lines:list<array{id:int,name:string,quantity:int,option:?string,amount:string}>,subtotal:?string} $list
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
    .products{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,17rem),1fr));gap:1rem}.card{margin:0;width:100%}.card legend{max-width:100%;font-weight:700;padding:0 .25rem;line-height:1.25}.card label{display:block;margin:.6rem 0 .2rem;font-weight:650}.card select,.card input{display:block;min-height:44px;max-width:100%;border:1px solid var(--muted);border-radius:.35rem;background:var(--surface);color:var(--ink);padding:.42rem .65rem;font:inherit}.card input{width:7rem}.card select{width:100%}.card .problem{color:var(--warn);margin:.5rem 0}.actions{display:flex;flex-wrap:wrap;gap:.75rem 1rem;margin:1.35rem 0}.actions button{background:var(--action);color:var(--surface);border:1px solid var(--action);border-radius:.45rem;font:inherit;font-weight:700;padding:.65rem 1rem}
    @media(prefers-color-scheme:dark){:root{--paper:#10222c;--surface:#182f3b;--ink:#f1f6fa;--muted:#c1d0da;--line:#506a79;--action:#9ce8db;--warn:#ffad99}}
    main{max-width:68rem;padding-top:1.4rem}
    nav{margin-bottom:1.25rem}
    .intro{position:relative;isolation:isolate;overflow:hidden;min-height:11.5rem;padding:clamp(1.35rem,4vw,2.5rem);border-inline-start:1px solid var(--line)}
    .intro::before{content:"";position:absolute;z-index:-1;right:-3.5rem;top:-5rem;width:clamp(8rem,24vw,15rem);aspect-ratio:1;border:clamp(1.2rem,3vw,2.2rem) solid var(--action);border-radius:27%;transform:rotate(27deg);opacity:.27}
    .intro h1,.intro p{position:relative;max-width:57ch}
    .intro h1{font-size:clamp(2rem,5vw,3.25rem);letter-spacing:-.035em}
    .kicker{font-size:.75rem;letter-spacing:.12em;text-transform:uppercase;color:var(--ink)}
    .kicker::before{content:"";display:inline-block;width:1.1rem;height:.45rem;margin-right:.55rem;background:var(--action);transform:skew(-25deg);vertical-align:.12em}
    .results{border-inline-start:1px solid var(--line);padding:clamp(1.25rem,3vw,2rem);container:estimate/inline-size}
    .results h2{font-size:1.25rem}
    .summary-list{list-style:none;padding:0;margin:1rem 0}
    .summary-list li{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:.2rem 1rem;padding:.85rem 0;border-bottom:1px solid var(--line)}
    .summary-list li+li{margin:0}.summary-list li>strong{grid-column:1/-1}.summary-list li>span:last-child{text-align:right;font-weight:700}
    .subtotal{display:flex;align-items:baseline;justify-content:flex-end;gap:1rem;margin:1.25rem 0;padding-top:1rem;border-top:2px solid var(--line);font-variant-numeric:tabular-nums}
    .products{gap:1.15rem;align-items:stretch}
    .card{padding:1.15rem;border-radius:1.05rem;box-shadow:0 .7rem 2.2rem rgba(16,31,40,.035)}
    .card legend{font-size:1.05rem;line-height:1.35}
    .card .product-photo{display:block;width:100%;height:auto;aspect-ratio:4/3;object-fit:contain;margin:.6rem 0 1rem;border:1px solid var(--line);border-radius:.7rem;background:var(--paper)}
    .card p{margin:.35rem 0 .85rem;color:var(--muted)}
    .card :is(select,input){border-radius:.45rem}
    .actions button{cursor:pointer;color:var(--paper)}
    .actions button:hover{filter:brightness(1.07)}
    .estimate-download{font-weight:700}
    .line-tools{display:flex;align-items:center;gap:.25rem 1.15rem;flex-wrap:wrap;grid-column:1/-1;grid-row:3}
    .line-tools :is(a,button),.line-update{font:inherit;font-weight:650;cursor:pointer;max-width:100%;overflow-wrap:anywhere}
    .line-tools button{color:var(--warn);background:none;padding:0;border:0;text-decoration:underline;text-underline-offset:.21em}
    .line-update{display:block;margin-top:.85rem;border-radius:.55rem;padding:.45rem .9rem;background:var(--surface);color:var(--action);border:1px solid currentColor}
    .card:target,.card:focus-within{border-color:var(--action)}
    .card :is(select,input){scroll-margin-top:6rem}
    .summary-list li>strong{grid-row:1}
    .summary-list li>span{grid-row:2}
    @media(max-width:24rem){.summary-list li>span:last-child{grid-row:3}.line-tools{grid-row:4}}
    @container estimate (max-width:17em){.summary-list li>span:last-child{grid-row:3}.line-tools{grid-row:4}}
    @media(max-width:24rem){main{padding-inline:min(.85rem,3vw)}.results{padding-inline:min(1.25rem,4vw)}.card{padding:1rem}.summary-list li{grid-template-columns:1fr}.summary-list li>span:last-child{text-align:left}}
    /* Stack at the actual text-scaled estimate width, not just the viewport. */
    @container estimate (max-width:17em){.results h2,.results .subtotal{font-size:1.05rem}.summary-list li{grid-template-columns:1fr}.summary-list li>span:last-child{text-align:left}}
    @media(forced-colors:active){.intro::before,.kicker::before{display:none}.intro,.results,.card{border-color:CanvasText}}
    @media print{:root{color-scheme:light;--ink:#000;--muted:#333}nav,form,.notice,.estimate-download,.actions,.line-tools{display:none}body,.intro,.results{background:white;color:black}main{padding:0}}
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
    <!-- Keep Calculate first in form order so pressing Enter never removes an item. -->
    <div class="actions">
        <button type="submit" form="shopping-list">Calculate list</button>
        <a href="<?= $e($action) ?>">Start over</a>
    </div>
    <?php if ($list['lines'] !== []): ?>
        <section class="results" aria-labelledby="list-summary">
            <h2 id="list-summary">Your merchandise estimate</h2>
            <ul class="summary-list">
                <?php foreach ($list['lines'] as $line): ?><li>
                    <strong><?= $e($line['name']) ?></strong>
                    <div class="line-tools">
                        <a href="#<?= $line['option'] === null ? 'qty' : 'choice' ?>-<?= $line['id'] ?>"
                           aria-label="Edit <?= $e($line['name']) ?>">Edit</a>
                        <button type="submit" form="shopping-list" name="remove" value="<?= $line['id'] ?>"
                                aria-label="Remove <?= $e($line['name']) ?> from list">Remove</button>
                    </div>
                    <span>Quantity: <?= $line['quantity'] ?><?= $line['option'] === null ? '' : ' · ' . $e($line['option']) ?></span>
                    <span><?= $e($line['amount']) ?> USD</span>
                </li><?php endforeach; ?>
            </ul>
            <?php if ($list['subtotal'] !== null): ?><p class="subtotal"><strong>Merchandise subtotal: <?= $e($list['subtotal']) ?> USD</strong></p><?php endif; ?>
            <p class="muted">Prices shown are from the approved catalog. No payment is taken.</p>
            <?php if ($downloadUrl !== null): ?><a class="estimate-download" download="sitecritter-shopping-estimate.txt" href="<?= $e($downloadUrl) ?>">Download estimate (text)</a><?php endif; ?>
        </section>
    <?php endif; ?>
    <form method="get" action="<?= $e($action) ?>" id="shopping-list" aria-label="Build your shopping list">
        <input type="hidden" name="version" value="<?= $revision ?>">
        <div class="products">
        <?php foreach ($products as $product):
            $id = $product['id']; $idText = $e((string)$id); $problem = in_array($id, $list['problemIds'], true);
            ?>
            <fieldset class="card">
                <legend><?= $e($product['name']) ?></legend>
                <?php if ($product['photo'] !== null): ?><img class="product-photo" src="<?= $e(StoreCatalogUrls::mediaPath($key, $product['photo']['sha256'], $product['photo']['extension'])) ?>" alt="<?= $e($product['photo']['alt']) ?>" width="640" height="480" loading="lazy" decoding="async"><?php endif; ?>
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
                <?php if (isset($list['quantities'][$id])): ?>
                    <button type="submit" class="line-update" aria-label="Update list for <?= $e($product['name']) ?>">Update list</button>
                <?php endif; ?>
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
