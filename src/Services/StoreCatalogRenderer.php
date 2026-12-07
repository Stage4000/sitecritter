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
    public function render(array $snapshot,callable $link,callable $photoLink,string $kind='index',?int $id=null,array $query=[],?array $preview=null): string
    {
        if(!in_array($kind,['index','product'],true)) {throw new DomainException('Catalog unavailable.');}
        $query=StoreCatalogQuery::normalize($query['q']??null,$query['page']??null);
        if (!is_array($snapshot['site'] ?? null) || !is_string($snapshot['site']['name'] ?? null)
            || !is_array($snapshot['products'] ?? null) || !array_is_list($snapshot['products'])) {
            throw new DomainException('Catalog unavailable.');
        }
        $site=$snapshot['site'];
        $products=array_map(self::catalogItem(...), $snapshot['products']);
        $product=null;
        if($kind==='product') {
            foreach($products as $entry) {if($entry['id']===$id) {$product=$entry;break;}}
            if($product===null) {throw new DomainException('Product unavailable.');}
        }
        $filtered=[];
        $matchingOptions=[];
        if($kind==='index') {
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
        }
        $pages=max(1,(int)ceil(count($filtered)/12));
        $visible=$query['page']>$pages?[]:array_slice($filtered,($query['page']-1)*12,12);
        $accent=is_string($site['accent']??null)&&preg_match('/\A#(?:[a-fA-F0-9]{3}|[a-fA-F0-9]{6})\z/D',$site['accent'])===1?$site['accent']:'#0d6efd';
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
    <title><?= $escape($title) ?> · <?= $escape($site['name']) ?></title>
    <?php if($preview!==null): ?><meta name="robots" content="noindex,nofollow"><?php endif; ?>
    <style>
        :root{color-scheme:light dark;--paper:#f5f7fa;--surface:#fff;--ink:#182a38;--muted:#465d6c;--line:#cbd6de;--link:#005f64;--accent:<?= $escape($accent) ?>;font:100%/1.65 system-ui,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif}*{box-sizing:border-box}body{margin:0;background:var(--paper);color:var(--ink);overflow-wrap:anywhere}a{color:var(--link);text-underline-offset:.2em}a:hover{text-decoration-thickness:2px}:is(a,input,button):focus-visible{outline:3px solid var(--link);outline-offset:4px}.skip{position:absolute;top:-5rem;left:1rem;padding:.7rem 1rem;background:var(--surface)}.skip:focus{top:1rem;z-index:2}.shell{max-width:74rem;padding-inline:1.25rem;margin:auto}.masthead{background:var(--surface);border-bottom:1px solid var(--line);padding:1.4rem 0}.brand{display:inline-flex;align-items:center;min-height:44px;font-size:1.2rem;font-weight:750;text-decoration:none}.brand::before{content:"";background:var(--accent);width:.4rem;height:1.8rem;border-radius:4px;margin-right:.8rem}.masthead p{margin:.2rem 0 0;font-size:.9rem;color:var(--muted)}main{padding:2rem 0 3rem}h1,h2,h3{line-height:1.25;letter-spacing:-.025em}h1{font-size:clamp(1.8rem,5vw,2.6rem);margin:.25rem 0 1.1rem}h2{font-size:1.25rem;margin:0 0 .7rem}p{margin:0 0 1rem}.muted{color:var(--muted)}.search{display:flex;gap:.6rem;align-items:flex-end;flex-wrap:wrap;padding:1.1rem;background:var(--surface);border:1px solid var(--line);border-radius:.8rem;margin:1.5rem 0}.search>div{flex:1 1 16rem;min-width:0}.search label{display:block;font-size:.9rem;font-weight:650;margin-bottom:.35rem}.search input[type=search]{display:block;width:100%;min-height:44px;padding:.6rem .8rem;border:1px solid var(--line);background:var(--surface);color:var(--ink);border-radius:.4rem;font:inherit}.action{display:inline-flex;align-items:center;justify-content:center;min-height:44px;padding:.5rem 1rem;font:inherit;font-weight:650;border:1px solid var(--link);border-radius:.4rem;background:var(--surface);color:var(--link)}.result-count{font-size:.9rem;color:var(--muted)}.grid{list-style:none;padding:0;margin:0;display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,16rem),1fr));gap:1.25rem}.card,.panel{border:1px solid var(--line);background:var(--surface);border-radius:1rem;min-width:0}.card{overflow:hidden}.card-content{padding:1.2rem}.card h2 a{display:inline-flex;min-height:44px;align-items:center}.photo{display:block;width:100%;height:auto;aspect-ratio:4/3;object-fit:contain;background:var(--surface);border-bottom:1px solid var(--line)}.price{font-size:1.2rem;font-weight:750;margin:.4rem 0 0}.pages,.breadcrumbs{display:flex;align-items:center;gap:.6rem 1.25rem;flex-wrap:wrap;margin:1.5rem 0}.pages a,.breadcrumbs a{display:inline-flex;align-items:center;min-height:44px}.product-layout{display:grid;gap:1.5rem}.product-layout>.panel{padding:1.4rem}.product-layout>.photo{border:1px solid var(--line);border-radius:1rem}.description{white-space:pre-wrap}.options{display:flex;flex-wrap:wrap;list-style:none;padding:0;margin:0;gap:.6rem}.options li{padding:.45rem .8rem;border:1px solid var(--line);border-radius:.5rem;max-width:100%}.options-section{margin-top:2rem}.preview{padding:.75rem 0;border-bottom:1px solid var(--line);background:var(--surface)}.preview>.shell{display:flex;align-items:center;justify-content:space-between;gap:.6rem 1rem;flex-wrap:wrap}.preview a{display:inline-flex;align-items:center;min-height:44px}footer{padding:1.4rem 0;border-top:1px solid var(--line);color:var(--muted);font-size:.85rem}
        @media(min-width:52rem){main{padding-top:2.5rem}.product-layout{grid-template-columns:minmax(0,1fr) minmax(0,1fr)}.product-layout>.panel{padding:1.8rem}.options-section{grid-column:1/-1}.grid{grid-template-columns:repeat(3,minmax(0,1fr))}}
        .reading-intro{margin:0 0 1.25rem;padding:clamp(1rem,3.5vw,1.75rem);border:1px solid var(--line);border-inline-start:.25rem solid var(--accent);border-radius:1rem;background:var(--surface);min-width:0}
        .reading-intro h1{margin:.25rem 0 .6rem}.reading-intro p:last-child{margin-bottom:0}.reading-kicker{margin:0;color:var(--link);font-size:.8rem;font-weight:720;letter-spacing:.07em;text-transform:uppercase}
        .reading-count{color:var(--muted);font-size:.88rem;font-weight:550}.reading-list>li+li{border-top:1px solid var(--line);padding-top:.65rem}
        @media(forced-colors:active){.reading-intro{border-color:CanvasText}}
        .pages .reading-count{margin:0}.empty-panel{padding:clamp(1rem,3vw,1.6rem)}
        @media(prefers-color-scheme:dark){:root{--paper:#10222c;--surface:#182f3b;--ink:#f1f6fa;--muted:#c1d0da;--line:#506a79;--link:#9ce8db}}
    </style>
</head>
<body>
<a class="skip" href="#catalog-reading">Skip to products</a>
<?php if($preview!==null): ?><aside class="preview" aria-label="Private catalog preview"><div class="shell"><strong>Private preview · not a published update</strong><a href="<?= $escape($preview['backUrl']) ?>">Back to catalog review</a></div></aside><?php endif; ?>
<header class="masthead"><div class="shell"><a class="brand" href="<?= $url('index') ?>"><?= $escape($site['name']) ?></a><p>Product catalog · Online ordering is unavailable</p><?php if($preview===null): ?><a class="action" href="<?= $url('shopping-list') ?>">Plan a shopping list</a><?php endif; ?></div></header>
<div class="shell"><main id="catalog-reading" tabindex="-1">
    <?php if($product!==null): ?>
        <nav class="breadcrumbs" aria-label="Catalog navigation"><a href="<?= $url('index',null,$query) ?>">Back to products</a></nav>
        <header class="reading-intro"><p class="reading-kicker">Product details</p><h1><?= $escape($product['name']) ?></h1></header>
        <div class="product-layout"<?= $product['photo']===null?' style="grid-template-columns:minmax(0,1fr)"':'' ?>>
            <?php if($product['photo']!==null): ?><img class="photo" src="<?= $photo($product['photo']) ?>" alt="<?= $escape($product['photo']['alt']) ?>" width="640" height="480" loading="lazy" decoding="async"><?php endif; ?>
            <article class="panel" aria-label="Published product details"><p class="price"><?= $escape($product['price']) ?> USD</p><?php if($product['description']!==''): ?><p class="description"><?= $escape($product['description']) ?></p><?php endif; ?><p class="muted">Catalog information only. This page does not accept orders or confirm current stock.</p></article>
            <?php if($product['options']!==[]): ?><section class="options-section" aria-labelledby="catalog-options"><h2 id="catalog-options">Published options</h2><ul class="options" aria-label="Published options"><?php foreach($product['options'] as $option): ?><li><?= $escape($option['name']) ?></li><?php endforeach; ?></ul></section><?php endif; ?>
        </div>
    <?php else: ?>
        <header class="reading-intro">
            <p class="reading-kicker">Browse only</p>
            <h1>Product catalog</h1>
            <p class="muted">Explore the products, prices, and options shared by <?= $escape($site['name']) ?>.</p>
        </header>
        <form class="search" role="search" aria-label="Catalog products" method="get" action="<?= $preview===null?$url('index'):$escape($preview['searchAction']) ?>">
            <?php foreach($preview['searchHidden']??[] as $field=>$value): if(in_array($field,['q','page'],true)) {continue;} ?>
                <?php if(is_array($value)): foreach($value as $part): ?><input type="hidden" name="<?= $escape($field) ?>[]" value="<?= $escape($part) ?>"><?php endforeach; ?>
                <?php else: ?><input type="hidden" name="<?= $escape($field) ?>" value="<?= $escape($value) ?>"><?php endif; ?>
            <?php endforeach; ?>
            <input type="hidden" name="page" value="1">
            <div><label for="catalog-search">Search product names</label><input id="catalog-search" type="search" name="q" maxlength="120" aria-describedby="catalog-search-help" value="<?= $escape($query['q']) ?>"><small id="catalog-search-help" class="muted">Published option names work, too.</small></div>
            <button class="action" type="submit">Search catalog</button>
            <?php if($query['q']!==''): ?><a href="<?= $url('index') ?>">Clear search</a><?php endif; ?>
        </form>
        <p class="result-count"><?= count($filtered) ?> <?= count($filtered)===1?'product':'products' ?><?= $query['q']!==''?' matching your search':'' ?> · <?= count($visible) ?> on this page</p>
        <?php if($visible===[]): ?>
            <section class="panel empty-panel" aria-labelledby="catalog-empty">
                <?php if($products===[]): ?>
                    <h2 id="catalog-empty">No products have been published yet</h2><p>This catalog does not list any products right now.</p>
                <?php elseif($filtered===[]): ?>
                    <h2 id="catalog-empty">No matching products</h2><p>Try a shorter product or option name, or see the full catalog.</p>
                    <a class="action" href="<?= $url('index') ?>">See all products</a>
                <?php else: ?>
                    <h2 id="catalog-empty">No products on this page</h2><p>Return to the first page for these search results.</p>
                    <a class="action" href="<?= $url('index',null,['q'=>$query['q'],'page'=>1]) ?>">First page</a>
                <?php endif; ?>
            </section>
        <?php else: ?><ul class="grid" aria-label="Published products"><?php foreach($visible as $entry): ?><li class="card">
            <?php if($entry['photo']!==null): ?><img class="photo" src="<?= $photo($entry['photo']) ?>" alt="<?= $escape($entry['photo']['alt']) ?>" width="640" height="480" loading="lazy" decoding="async"><?php endif; ?>
            <div class="card-content"><h2><a href="<?= $url('product',$entry['id'],$query) ?>"><?= $escape($entry['name']) ?></a></h2><p class="price"><?= $escape($entry['price']) ?> USD</p><?php if(isset($matchingOptions[$entry['id']])): ?><p class="muted" style="margin-top:.5rem;margin-bottom:0">Matching option: <?= $escape($matchingOptions[$entry['id']]) ?></p><?php elseif($entry['options']!==[]): ?><p class="muted" style="margin-top:.5rem;margin-bottom:0"><?= count($entry['options']) ?> published options</p><?php endif; ?></div>
        </li><?php endforeach; ?></ul><?php endif; ?>
        <?php if($query['page']>1||$query['page']<$pages): ?><nav class="pages" aria-label="Catalog pages"><?php if($query['page']<=$pages): ?><p class="reading-count">Page <?= $query['page'] ?> of <?= $pages ?></p><?php endif; ?><?php if($query['page']>1): ?><a href="<?= $url('index',null,['q'=>$query['q'],'page'=>$query['page']-1]) ?>">Previous products</a><?php endif; ?><?php if($query['page']<$pages): ?><a href="<?= $url('index',null,['q'=>$query['q'],'page'=>$query['page']+1]) ?>">More products</a><?php endif; ?></nav><?php endif; ?>
    <?php endif; ?>
</main></div>
<footer><div class="shell"><?= $escape($site['name']) ?> · Published catalog information · Online ordering is unavailable</div></footer>
</body>
</html>
            <?php
            return (string)ob_get_contents();
        } finally {ob_end_clean();}
    }

    /** @return CatalogItem */
    private static function catalogItem(mixed $item): array
    {
        if (!is_array($item) || !is_int($item['id'] ?? null) || $item['id'] < 1
            || !is_string($item['name'] ?? null) || !is_string($item['description'] ?? null)
            || !is_string($item['price'] ?? null) || !is_array($item['options'] ?? null) || !array_is_list($item['options'])
            || !array_key_exists('photo',$item) || ($item['photo'] !== null && !is_array($item['photo']))) {
            throw new DomainException('Catalog unavailable.');
        }
        return ['id'=>$item['id'], 'name'=>$item['name'], 'description'=>$item['description'],
            'price'=>$item['price'], 'photo'=>$item['photo'], 'options'=>array_map(self::catalogOption(...),$item['options'])];
    }

    /** @return array{id:int,name:string} */
    private static function catalogOption(mixed $option): array
    {
        if (!is_array($option) || !is_int($option['id'] ?? null) || !is_string($option['name'] ?? null)) {
            throw new DomainException('Catalog unavailable.');
        }
        return ['id'=>$option['id'],'name'=>$option['name']];
    }

}
