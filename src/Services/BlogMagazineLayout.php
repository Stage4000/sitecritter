<?php
declare(strict_types=1);

namespace App\Services;

/** Shared geometry for authenticated previews and newly checked magazine releases. */
final class BlogMagazineLayout
{
    public static function styles(): string
    {
        return '.blog-index-magazine{display:grid;grid-template-columns:minmax(0,1fr);gap:24px;margin-block:24px}'
            . '.blog-index-magazine>article{min-width:0;margin:0;padding:0;overflow:hidden}'
            . '.blog-index-magazine .blog-card-copy{min-width:0;padding:24px}'
            . '.blog-index-magazine h2{font-size:clamp(1.35rem,3vw,1.8rem);line-height:1.2;margin-top:0}'
            . '.blog-index-magazine h2 a{min-height:44px;display:inline-flex;align-items:center;max-width:100%}'
            . '.blog-index-magazine .blog-card-photo{display:block;width:100%;height:auto;max-height:24rem;object-fit:contain;margin:0}'
            . '.blog-index-magazine>article:first-child h2{font-size:clamp(1.8rem,4vw,2.6rem)}'
            . '.blog-article-magazine .blog-magazine-intro{text-align:center;margin-block:24px}'
            . '.blog-article-magazine .blog-magazine-intro :is(h1,h2){font-size:clamp(2rem,5vw,3.5rem);line-height:1.1;max-width:24ch;margin-inline:auto}'
            . '.blog-article-magazine .blog-magazine-intro img{display:block;width:100%;height:auto;max-height:36rem;object-fit:contain;margin:24px auto}'
            . '.blog-article-magazine>:is(p,.article-body,.article-preview-body,.article-body-structured){max-width:70ch;margin-inline:auto}'
            . '.blog-article-magazine>p{font-size:1.15em}'
            . '@media(min-width:48rem){.blog-index-magazine{grid-template-columns:repeat(2,minmax(0,1fr))}'
            . '.blog-index-magazine>article:first-child{grid-column:1/-1}'
            . '.blog-index-magazine>article:first-child:has(>.blog-card-photo){display:grid;grid-template-columns:repeat(2,minmax(0,1fr));align-items:center}'
            . '.blog-index-magazine>article:first-child .blog-card-copy{padding:32px}}';
    }
}
