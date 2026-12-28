<?php

declare(strict_types=1);

namespace App\Services;

use DomainException;

/** Anonymous HTML reads only an approved catalog projection and approved photo URLs. */
/**
 * Renders the approved catalog for the registered public and private preview routes.
 *
 * @psalm-api
 * @psalm-type CatalogItem = array{id:int,name:string,description:string,price:string,photo:array<mixed>|null,options:list<array{id:int,name:string}>}
 * @phpstan-type CatalogItem array{id:int,name:string,description:string,price:string,photo:array<mixed>|null,options:list<array{id:int,name:string}>}
 */
final class StoreCatalogRenderer
{
    /**
     * @param array<mixed> $snapshot
     * @param callable(string,?int,array<mixed>):string $link
     * @param callable(array<mixed>):string $photoLink
     * @param array<mixed> $query
     * @param null|array{backUrl:string,searchAction:string,searchHidden:array<mixed>} $preview
     */
    public function render(array $snapshot,callable $link,callable $photoLink,string $kind='index',?int $id=null,array $query=[],?array $preview=null,?int $shoppingListRevision=null): string
    {
        if(!in_array($kind,['index','product'],true)) {throw new DomainException('Catalog unavailable.');}
        $query=StoreCatalogQuery::normalize($query['q']??null,$query['page']??null,$query['sort']??null);
        $site=self::publishedSite($snapshot['site']??null);$products=self::publishedRows($snapshot['products']??null);$product=null;
        if($kind==='product') {
            foreach($products as $entry) {if($entry['id']===$id) {$product=$entry;break;}}
            if($product===null) {throw new DomainException('Product unavailable.');}
        }
        $filtered=[];
        $matchingOptions=[];
        foreach($products as $entry) {
            if($query['q']===''||mb_stripos($entry['name'],$query['q'],0,'UTF-8')!==false) {
                $filtered[]=$entry;
                continue;
            }
            // Read only the names frozen into this catalog revision, not private variant data.
            foreach($entry['options'] as $option) {
                if(mb_stripos($option['name'],$query['q'],0,'UTF-8')!==false) {
                    $matchingOptions[$entry['id']]=$option['name'];
                    $filtered[]=$entry;
                    break;
                }
            }
        }
        $pages=max(1,(int)ceil(count($filtered)/StoreCatalogQuery::PAGE_SIZE));
        $filtered=StoreCatalogQuery::sorted($filtered,$query['sort']);
        $visible=$query['page']>$pages?[]:array_slice($filtered,($query['page']-1)*StoreCatalogQuery::PAGE_SIZE,StoreCatalogQuery::PAGE_SIZE);
        $position=$product===null?false:array_search($id,array_column($filtered,'id'),true);
        $positionQuery=static fn(int $offset):array=>array_replace($query,['page'=>intdiv($offset,StoreCatalogQuery::PAGE_SIZE)+1]);
        $returnQuery=$position===false?$query:$positionQuery($position);
        // The estimate uses the public revision behind these results. A private
        // preview has no corresponding public shopping list.
        $canEstimate = $preview === null && $shoppingListRevision !== null && $shoppingListRevision > 0;
        $accent=$site['accent'];
        $escape=static fn(mixed $value):string=>htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $url=static fn(string $view,?int $item=null,array $search=[]):string=>$escape($link($view,$item,$search));
        $photo=static fn(array $image):string=>$escape($photoLink($image));
        $title=$product['name']??'Product catalog';
        ob_start();
        try {
            ?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="color-scheme" content="light dark">
    <title><?= htmlspecialchars($title, ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8') ?> · <?= htmlspecialchars($site['name'], ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8') ?></title>
    <?php if($preview!==null): ?><meta name="robots" content="noindex,nofollow"><?php endif; ?>
    <style>
        :root{color-scheme:light dark;--paper:#f5f7fa;--surface:#fff;--ink:#182a38;--muted:#465d6c;--line:#cbd6de;--link:#005f64;--accent:<?= htmlspecialchars($accent, ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8') ?>;font:100%/1.65 system-ui,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif}*{box-sizing:border-box}body{margin:0;background:var(--paper);color:var(--ink);overflow-wrap:anywhere}a{color:var(--link);text-underline-offset:.2em}a:hover{text-decoration-thickness:2px}:is(a,input,select,button):focus-visible{outline:3px solid var(--link);outline-offset:4px}.skip{position:absolute;top:-5rem;left:1rem;padding:.7rem 1rem;background:var(--surface)}.skip:focus{top:1rem;z-index:2}.shell{max-width:74rem;padding-inline:1.25rem;margin:auto}.masthead{background:var(--surface);border-bottom:1px solid var(--line);padding:1.4rem 0}.brand{display:inline-flex;align-items:center;min-height:44px;font-size:1.2rem;font-weight:750;text-decoration:none}.brand::before{content:"";background:var(--accent);width:.4rem;height:1.8rem;border-radius:4px;margin-right:.8rem}.masthead p{margin:.2rem 0 0;font-size:.9rem;color:var(--muted)}main{padding:2rem 0 3rem}h1,h2,h3{line-height:1.25;letter-spacing:-.025em}h1{font-size:clamp(1.8rem,5vw,2.6rem);margin:.25rem 0 1.1rem}h2{font-size:1.25rem;margin:0 0 .7rem}p{margin:0 0 1rem}.muted{color:var(--muted)}.search{display:flex;gap:.6rem;align-items:flex-end;flex-wrap:wrap;padding:1.1rem;background:var(--surface);border:1px solid var(--line);border-radius:.8rem;margin:1.5rem 0}.search>div{flex:1 1 16rem;min-width:0}.search label{display:block;font-size:.9rem;font-weight:650;margin-bottom:.35rem}.search :is(input[type=search],select){display:block;width:100%;min-height:44px;padding:.6rem .8rem;border:1px solid var(--muted);background:var(--surface);color:var(--ink);border-radius:.4rem;font:inherit}.action{display:inline-flex;align-items:center;justify-content:center;min-height:44px;padding:.5rem 1rem;font:inherit;font-weight:650;border:1px solid var(--link);border-radius:.4rem;background:var(--surface);color:var(--link)}.result-count{font-size:.9rem;color:var(--muted)}.grid{list-style:none;padding:0;margin:0;display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,16rem),1fr));gap:1.25rem}.card,.panel{border:1px solid var(--line);background:var(--surface);border-radius:1rem;min-width:0}.card{overflow:hidden}.card-content{padding:1.2rem}.card h2 a{display:inline-flex;min-height:44px;align-items:center}.photo{display:block;width:100%;height:auto;aspect-ratio:4/3;object-fit:contain;background:var(--surface);border-bottom:1px solid var(--line)}.price{font-size:1.2rem;font-weight:750;margin:.4rem 0 0}.pages,.breadcrumbs{display:flex;align-items:center;gap:.6rem 1.25rem;flex-wrap:wrap;margin:1.5rem 0}.pages a,.breadcrumbs a{display:inline-flex;align-items:center;min-height:44px}.product-layout{display:grid;gap:1.5rem}.product-layout>.panel{padding:1.4rem}.product-layout>.photo{border:1px solid var(--line);border-radius:1rem}.description{white-space:pre-wrap}.options{display:flex;flex-wrap:wrap;list-style:none;padding:0;margin:0;gap:.6rem}.options li{padding:.45rem .8rem;border:1px solid var(--line);border-radius:.5rem;max-width:100%}.options-section{margin-top:2rem}.preview{padding:.75rem 0;border-bottom:1px solid var(--line);background:var(--surface)}.preview>.shell{display:flex;align-items:center;justify-content:space-between;gap:.6rem 1rem;flex-wrap:wrap}.preview a{display:inline-flex;align-items:center;min-height:44px}footer{padding:1.4rem 0;border-top:1px solid var(--line);color:var(--muted);font-size:.85rem}
        @media(min-width:52rem){main{padding-top:2.5rem}.product-layout{grid-template-columns:minmax(0,1fr) minmax(0,1fr)}.product-layout>.panel{padding:1.8rem}.options-section{grid-column:1/-1}.grid{grid-template-columns:repeat(3,minmax(0,1fr))}}
        .reading-intro{margin:0 0 1.25rem;padding:clamp(1rem,3.5vw,1.75rem);border:1px solid var(--line);border-inline-start:.25rem solid var(--accent);border-radius:1rem;background:var(--surface);min-width:0}
        .reading-intro h1{margin:.25rem 0 .6rem}.reading-intro p:last-child{margin-bottom:0}.reading-kicker{margin:0;color:var(--link);font-size:.8rem;font-weight:720;letter-spacing:.07em;text-transform:uppercase}
        .reading-count{color:var(--muted);font-size:.88rem;font-weight:550}.reading-list>li+li{border-top:1px solid var(--line);padding-top:.65rem}
        .product-estimate{margin:1.25rem 0 0}.product-estimate input[type=number]{display:block;width:100%;min-height:44px;padding:.6rem .8rem;border:1px solid var(--muted);background:var(--surface);color:var(--ink);border-radius:.4rem;font:inherit}
        @media(forced-colors:active){.reading-intro{border-color:CanvasText}}
        .pages .reading-count{margin:0}.empty-panel{padding:clamp(1rem,3vw,1.6rem)}
        @media(prefers-color-scheme:dark){:root{--paper:#10222c;--surface:#182f3b;--ink:#f1f6fa;--muted:#c1d0da;--line:#506a79;--link:#9ce8db}}
        /* Use the published site accent for shape, while text retains contrast-safe ink. */
        .masthead{box-shadow:0 1px 0 var(--line);border-bottom:0}
        .masthead .shell{display:flex;align-items:center;justify-content:space-between;gap:.5rem 1.5rem;flex-wrap:wrap}
        .masthead p{margin:0}.masthead .action{margin-left:auto}
        .brand{gap:.65rem;min-width:0}
        .brand::before{width:1.8rem;height:1.8rem;margin:0;border-radius:.4rem;transform:rotate(-12deg);box-shadow:inset -.45rem .45rem 0 color-mix(in srgb,var(--surface) 65%,transparent)}
        main{padding-top:1.6rem}
        .reading-intro{position:relative;isolation:isolate;overflow:hidden;min-height:11rem;padding:clamp(1.35rem,4vw,2.5rem);border:1px solid var(--line);border-radius:1.05rem}
        .reading-intro::before{content:"";position:absolute;z-index:-1;right:-3.5rem;top:-4.5rem;width:clamp(8rem,22vw,15rem);aspect-ratio:1;border:clamp(1.25rem,3vw,2.2rem) solid var(--accent);border-radius:26%;transform:rotate(27deg);opacity:.68}
        .reading-intro::after{content:"";position:absolute;z-index:-1;right:clamp(2rem,8vw,8rem);bottom:-4rem;width:5rem;aspect-ratio:1;border:1px solid var(--line);transform:rotate(27deg)}
        .reading-intro h1,.reading-intro p{position:relative;max-width:48rem}
        .reading-intro h1{font-size:clamp(2rem,5.5vw,3.5rem);line-height:1.09;letter-spacing:-.04em;margin:.5rem 0 .7rem}
        .reading-kicker{color:var(--ink);font-size:.74rem;letter-spacing:.13em}
        .reading-kicker::before{content:"";display:inline-block;width:1.1rem;height:.42rem;margin-right:.55rem;vertical-align:.14em;background:var(--accent);transform:skew(-25deg)}
        .search{box-shadow:0 .4rem 1.5rem rgba(16,31,40,.025)}
        .action{cursor:pointer;text-decoration:none}.action:hover{text-decoration:underline}
        .result-count{font-weight:650;margin:0 0 1rem}
        .grid{gap:1.35rem}
        .card{overflow:hidden;box-shadow:0 .7rem 2.2rem rgba(16,31,40,.04)}
        .card-content{padding:1.35rem;min-height:9.5rem}
        .card h2{margin:0 0 .35rem;line-height:1.3}
        .card h2 a{text-decoration:none}.card h2 a:hover{text-decoration:underline}
        .card .photo{background:var(--paper);padding:clamp(.55rem,2vw,1.2rem)}
        .card .price{font-size:1.12rem;font-variant-numeric:tabular-nums}
        .card:focus-within{outline:2px solid var(--link);outline-offset:2px}
        .product-layout>.panel{padding:clamp(1.35rem,3.5vw,2.5rem)}
        .product-layout>.photo{padding:clamp(.75rem,3vw,2rem);background:var(--surface)}
        .product-layout .price{font-size:clamp(1.5rem,2.5vw,2rem);margin:0 0 1rem}
        .product-estimate{box-shadow:none;border-radius:.8rem}
        .options-section{padding:1.3rem;border:1px solid var(--line);border-radius:1rem;background:var(--surface)}
        @media(max-width:30rem){.masthead p{flex-basis:100%;order:2}.masthead .action{margin-left:0}.reading-intro::before{right:-5rem;opacity:.5}.shell{padding-inline:.9rem}}
        @media(forced-colors:active){.reading-intro::before,.reading-intro::after,.reading-kicker::before,.brand::before{display:none}.card h2 a{text-decoration:underline}}
        .plan-switch {
            display: inline-flex;
            gap: .7rem;
            align-items: center;
            min-height: 44px;
            max-width: 100%;
            padding: .6rem .9rem;
            margin-bottom: 1rem;
            background: var(--surface);
            border: 1px solid var(--line);
            border-radius: .75rem;
            font-weight: 660;
            cursor: pointer;
        }
        .plan-switch input { flex: none; width: 1.2rem; height: 1.2rem; margin: 0; accent-color: var(--link); }
        .plan-switch:focus-within { outline: 3px solid var(--link); outline-offset: 3px; }
        .plan-switch:has(:checked) { border-color: var(--link); color: var(--link); }
        .results-plan { container: estimate / inline-size; }
        .results-plan .plan-control { display: none; }
        .plan-switch:has(:checked) + .results-plan .plan-control { display: flex; }
        .plan-intro { margin: 0 0 1rem; color: var(--muted); max-width: 65ch; }
        .results-plan .card { display: flex; flex-direction: column; }
        .plan-switch:has(:checked) + .results-plan .card:has(input:not(:placeholder-shown):valid) { border-color: var(--link); box-shadow: 0 0 0 1px var(--link); }
        .plan-fields {
            flex-wrap: wrap;
            align-items: end;
            margin-top: auto;
            gap: .75rem;
            padding: 1.2rem;
            border-top: 1px solid var(--line);
            background: color-mix(in srgb, var(--link) 4%, var(--surface));
        }
        .plan-fields label { flex: 1 1 10.5rem; min-width: 0; font-size: .85rem; font-weight: 650; }
        .plan-fields label:first-child { flex: 0 1 5.5rem; }
        .plan-fields :is(input,select) {
            display: block;
            min-width: 0;
            width: 100%;
            min-height: 44px;
            border: 1px solid var(--muted);
            border-radius: .5rem;
            padding: .5rem;
            margin-top: .35rem;
            color: var(--ink);
            background: var(--surface);
            font: inherit;
            font-size: 1rem;
            font-weight: 500;
            text-overflow: ellipsis;
        }
        .plan-actions {
            gap: .75rem;
            flex-wrap: wrap;
            align-items: center;
            margin-top: 1rem;
            padding: 1rem;
            border-radius: .85rem;
            background: var(--surface);
            border: 1px solid var(--line);
            box-shadow: 0 .45rem 2rem rgba(12,25,40,.11);
        }
        .plan-actions p { flex: 1 1 15rem; margin: 0; font-size: .9rem; color: var(--muted); }
        .plan-actions button { flex: 1 1 auto; }
        .plan-actions button[type=submit] { color: var(--surface); background: var(--link); }
        @media (min-width: 52rem) { .plan-actions button { flex-grow: 0; } }
        @media (max-width: 51.999rem) {
            .plan-actions { padding: .65rem; gap: .5rem; }
            .plan-actions button { padding-inline: .55rem; font-size: .9rem; }
            .plan-actions p { flex-basis: 100%; font-size: .84rem; }
        }
        @media (min-width: 19rem) and (min-height: 38rem) {
            /* Enlarged text can turn a short action bar into a full panel. */
            @container estimate (min-width: 17rem) {
                .plan-actions { position: sticky; bottom: .4rem; }
            }
            html:has(.plan-switch input:checked) { scroll-padding-bottom: 10rem; }
        }
        /* Without selector support the existing full shopping list remains available. */
        @supports not selector(:has(:checked)) { .plan-switch { display: none; } }
    </style>
</head>
<body>
<a class="skip" href="#catalog-reading">Skip to products</a>
<?php if($preview!==null): ?><aside class="preview" aria-label="Private catalog preview"><div class="shell"><strong>Private preview · not a published update</strong><a href="<?= $escape($preview['backUrl']) ?>">Back to catalog review</a></div></aside><?php endif; ?>
<header class="masthead"><div class="shell"><a class="brand" href="<?= $url('index') ?>"><?= $escape($site['name']) ?></a><p>Product catalog · Online ordering is unavailable</p><?php if($preview===null): ?><a class="action" href="<?= $url('shopping-list') ?>">Plan a shopping list</a><?php endif; ?></div></header>
<div class="shell"><main id="catalog-reading" tabindex="-1">
    <?php if($product!==null): ?>
        <nav class="breadcrumbs" aria-label="Catalog navigation">
            <a href="<?= $url('index',null,$returnQuery) ?>">Back to products</a>
            <?php if($position!==false&&$position>0&&isset($filtered[$position-1])): $previous=$filtered[$position-1]; ?>
                <a href="<?= $url('product',$previous['id'],$positionQuery($position-1)) ?>">Previous product: <?= $escape($previous['name']) ?></a>
            <?php endif; ?>
            <?php if($position!==false&&isset($filtered[$position+1])): $next=$filtered[$position+1]; ?>
                <a href="<?= $url('product',$next['id'],$positionQuery($position+1)) ?>">Next product: <?= $escape($next['name']) ?></a>
            <?php endif; ?>
        </nav>
        <header class="reading-intro"><p class="reading-kicker">Product details</p><h1><?= $escape($product['name']) ?></h1></header>
        <div class="product-layout"<?= $product['photo']===null?' style="grid-template-columns:minmax(0,1fr)"':'' ?>>
            <?php if($product['photo']!==null): ?><img class="photo" src="<?= $photo($product['photo']) ?>" alt="<?= $escape($product['photo']['alt']) ?>" width="640" height="480" loading="lazy" decoding="async"><?php endif; ?>
            <article class="panel" aria-label="Published product details"><p class="price"><?= $escape($product['price']) ?> USD</p><?php if($product['description']!==''): ?><p class="description"><?= $escape($product['description']) ?></p><?php endif; ?><p class="muted">Catalog information only. This page does not accept orders or confirm current stock.</p>
                <?php if ($canEstimate): ?>
                    <form class="search product-estimate" method="get" action="<?= $url('shopping-list') ?>" aria-label="Estimate this product">
                        <input type="hidden" name="version" value="<?= $escape($shoppingListRevision) ?>">
                        <?php if($product['options']!==[]): ?>
                            <div><label for="estimate-option">Option for estimate</label>
                                <select id="estimate-option" name="choice[<?= $escape($product['id']) ?>]" required>
                                    <option value="">Choose an option</option>
                                    <?php foreach($product['options'] as $option): ?><option value="<?= $escape($option['id']) ?>"><?= $escape($option['name']) ?></option><?php endforeach; ?>
                                </select>
                            </div>
                        <?php endif; ?>
                        <div><label for="estimate-quantity">Quantity for estimate</label>
                            <input id="estimate-quantity" type="number" name="qty[<?= $escape($product['id']) ?>]" value="1" min="1" max="99" step="1" inputmode="numeric" required>
                        </div>
                        <button class="action" type="submit">Start shopping estimate</button>
                        <p class="muted">Starts a new estimate. No order is placed.</p>
                    </form>
                <?php endif; ?>
            </article>
            <?php if($product['options']!==[]): ?><section class="options-section" aria-labelledby="catalog-options"><h2 id="catalog-options">Published options</h2><ul class="options" aria-label="Published options"><?php foreach($product['options'] as $option): ?><li><?= $escape($option['name']) ?></li><?php endforeach; ?></ul></section><?php endif; ?>
        </div>
    <?php else: ?>
        <header class="reading-intro">
            <p class="reading-kicker">Browse only</p>
            <h1>Product catalog</h1>
            <p class="muted">Explore the products, prices, and options shared by <?= $escape($site['name']) ?>.</p>
        </header>
        <form class="search" role="search" aria-label="Catalog products" method="get" action="<?= $preview===null?$url('index'):$escape($preview['searchAction']) ?>">
            <?php foreach(self::previewFields($preview['searchHidden']??[]) as [$field,$value]): ?>
                <input type="hidden" name="<?= htmlspecialchars($field, ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8') ?>" value="<?= htmlspecialchars($value, ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8') ?>">
            <?php endforeach; ?>
            <input type="hidden" name="page" value="1">
            <div><label for="catalog-search">Search product names</label><input id="catalog-search" type="search" name="q" maxlength="120" aria-describedby="catalog-search-help" value="<?= $escape($query['q']) ?>"><small id="catalog-search-help" class="muted">Published option names work, too.</small></div>
            <div><label for="catalog-sort">Sort products</label><select id="catalog-sort" name="sort" aria-describedby="catalog-sort-help">
                <?php foreach(StoreCatalogQuery::SORT_LABELS as $value=>$label): ?><option value="<?= $escape($value) ?>"<?= $query['sort']===$value?' selected':'' ?>><?= $escape($label) ?></option><?php endforeach; ?>
            </select><small class="muted" id="catalog-sort-help">Use Search catalog to apply this order.</small></div>
            <button class="action" type="submit">Search catalog</button>
            <?php if($query['q']!==''): ?><a href="<?= $url('index',null,['sort'=>$query['sort']]) ?>">Clear search</a><?php endif; ?>
        </form>
        <p class="result-count"><?= count($filtered) ?> <?= count($filtered)===1?'product':'products' ?><?= $query['q']!==''?' matching your search':'' ?> · <?= count($visible) ?> on this page</p>
        <?php if($visible===[]): ?>
            <section class="panel empty-panel" aria-labelledby="catalog-empty">
                <?php if($products===[]): ?>
                    <h2 id="catalog-empty">No products have been published yet</h2><p>This catalog does not list any products right now.</p>
                <?php elseif($filtered===[]): ?>
                    <h2 id="catalog-empty">No matching products</h2><p>Try a shorter product or option name, or see the full catalog.</p>
                    <a class="action" href="<?= $url('index',null,['sort'=>$query['sort']]) ?>">See all products</a>
                <?php else: ?>
                    <h2 id="catalog-empty">No products on this page</h2><p>Return to the first page for these search results.</p>
                    <a class="action" href="<?= $url('index',null,['q'=>$query['q'],'sort'=>$query['sort'],'page'=>1]) ?>">First page</a>
                <?php endif; ?>
            </section>
        <?php else: ?>
            <?php if ($canEstimate): ?>
                <label class="plan-switch">
                    <input type="checkbox" autocomplete="off" aria-controls="results-plan">
                    Estimate this page
                </label>
                <form class="results-plan" id="results-plan" method="get" action="<?= $url('shopping-list') ?>"
                      aria-label="Estimate products on this page" autocomplete="off">
                    <input type="hidden" name="version" value="<?= $escape($shoppingListRevision) ?>">
                    <p class="plan-intro plan-control">Enter quantities and choose options. Review your estimate before you search again or change pages.</p>
            <?php endif; ?>
            <ul class="grid" aria-label="Published products"><?php foreach($visible as $entry): ?><li class="card">
            <?php if($entry['photo']!==null): ?><img class="photo" src="<?= $photo($entry['photo']) ?>" alt="<?= $escape($entry['photo']['alt']) ?>" width="640" height="480" loading="lazy" decoding="async"><?php endif; ?>
            <div class="card-content"><h2><a href="<?= $url('product',$entry['id'],$query) ?>"><?= $escape($entry['name']) ?></a></h2><p class="price"><?= $escape($entry['price']) ?> USD</p><?php if(isset($matchingOptions[$entry['id']])): ?><p class="muted" style="margin-top:.5rem;margin-bottom:0">Matching option: <?= $escape($matchingOptions[$entry['id']]) ?></p><?php elseif($entry['options']!==[]): ?><p class="muted" style="margin-top:.5rem;margin-bottom:0"><?= count($entry['options']) ?> published options</p><?php endif; ?></div>
            <?php if ($canEstimate): ?>
                <div class="plan-fields plan-control">
                    <label>Quantity
                        <input type="number" name="qty[<?= $entry['id'] ?>]" min="1" max="99" step="1" inputmode="numeric"
                               placeholder="–" aria-label="Quantity for <?= $escape($entry['name']) ?>">
                    </label>
                    <?php if ($entry['options'] !== []): ?>
                        <label>Option
                            <select name="choice[<?= $entry['id'] ?>]" aria-label="Option for <?= $escape($entry['name']) ?>">
                                <option value="">Choose an option</option>
                                <?php foreach ($entry['options'] as $option): ?>
                                    <option value="<?= $option['id'] ?>"><?= $escape($option['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            </li><?php endforeach; ?></ul>
            <?php if ($canEstimate): ?>
                    <div class="plan-actions plan-control">
                        <p>Starts a new list. No order is placed.</p>
                        <button type="reset" class="action" aria-label="Clear all quantities and options">Clear all</button>
                        <button type="submit" class="action">Review estimate</button>
                    </div>
                </form>
            <?php endif; ?>
        <?php endif; ?>
        <?php if($query['page']>1||$query['page']<$pages): ?><nav class="pages" aria-label="Catalog pages"><?php if($query['page']<=$pages): ?><p class="reading-count">Page <?= $query['page'] ?> of <?= $pages ?></p><?php endif; ?><?php if($query['page']>1): ?><a href="<?= $url('index',null,['q'=>$query['q'],'sort'=>$query['sort'],'page'=>$query['page']-1]) ?>">Previous products</a><?php endif; ?><?php if($query['page']<$pages): ?><a href="<?= $url('index',null,['q'=>$query['q'],'sort'=>$query['sort'],'page'=>$query['page']+1]) ?>">More products</a><?php endif; ?></nav><?php endif; ?>
    <?php endif; ?>
</main></div>
<footer><div class="shell"><?= $escape($site['name']) ?> · Published catalog information · Online ordering is unavailable</div></footer>
</body>
</html>
            <?php
            return (string)ob_get_contents();
        } finally {ob_end_clean();}
    }
    /** @return array{name:string,accent:string} */
    private static function publishedSite(mixed $site): array
    {
        if (!is_array($site) || !is_string($site['name']??null)) { throw new DomainException('Catalog unavailable.'); }
        $accent = is_string($site['accent']??null) && preg_match('/\A#(?:[a-fA-F0-9]{3}|[a-fA-F0-9]{6})\z/D',$site['accent'])===1
            ? $site['accent'] : '#0d6efd';
        return ['name'=>$site['name'],'accent'=>$accent];
    }

    /** @return list<array{id:int,name:string,price:string,description:string,options:list<array{id:int,name:string}>,photo:array{sha256:string,extension:string,alt:string}|null}> */
    private static function publishedRows(mixed $products): array
    {
        if (!is_array($products) || !array_is_list($products)) { throw new DomainException('Catalog unavailable.'); }
        $rows=[];
        foreach ($products as $entry) {
            if (!is_array($entry) || !is_int($entry['id']??null) || $entry['id'] < 1 || !is_string($entry['name']??null)
                || !is_string($entry['price']??null) || !is_string($entry['description']??null)
                || !is_array($entry['options']??null) || !array_is_list($entry['options']) || !array_key_exists('photo',$entry)) {
                throw new DomainException('Catalog unavailable.');
            }
            $options=[];
            foreach ($entry['options'] as $option) {
                if (!is_array($option) || !is_int($option['id']??null) || !is_string($option['name']??null)) {
                    throw new DomainException('Catalog unavailable.');
                }
                $options[]=['id'=>$option['id'],'name'=>$option['name']];
            }
            $rows[]=['id'=>$entry['id'],'name'=>$entry['name'],'price'=>$entry['price'],
                'description'=>$entry['description'],'options'=>$options,'photo'=>self::publishedPhoto($entry['photo'])];
        }
        return $rows;
    }

    /** @return array{sha256:string,extension:string,alt:string}|null */
    private static function publishedPhoto(mixed $photo): ?array
    {
        if ($photo===null) { return null; }
        if (!is_array($photo) || !is_string($photo['sha256']??null) || !is_string($photo['extension']??null)
            || !is_string($photo['alt']??null)) { throw new DomainException('Catalog unavailable.'); }
        return ['sha256'=>$photo['sha256'],'extension'=>$photo['extension'],'alt'=>$photo['alt']];
    }

    /** @param array<mixed> $hidden
     * @return list<array{string,string}>
     */
    private static function previewFields(array $hidden): array
    {
        $fields=[];
        foreach (array_keys($hidden) as $field) {
            if (!is_string($field) || in_array($field,['q','page','sort'],true)) { continue; }
            if (is_array($hidden[$field])) {
                foreach (array_keys($hidden[$field]) as $index) {
                    $part=self::previewScalar($hidden[$field][$index]);
                    if ($part!==null) { $fields[]=[$field.'[]',$part]; }
                }
            } elseif (is_string($hidden[$field]) || is_int($hidden[$field])) {
                $fields[]=[$field,(string)$hidden[$field]];
            }
        }
        return $fields;
    }

    private static function previewScalar(mixed $part): ?string
    {
        return is_string($part) || is_int($part) ? (string)$part : null;
    }

}
