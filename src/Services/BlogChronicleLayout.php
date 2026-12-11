<?php

declare(strict_types=1);

namespace App\Services;

/** Shared responsive geometry for the saved preview and checked Chronicle artifacts. */
final class BlogChronicleLayout
{
    public static function styles(): string
    {
        return '.blog-index-chronicle{display:block;counter-reset:blog-story;margin-block:24px;border-top:1px solid #66788b}'
            . '.blog-index-chronicle>.blog-chronicle-card{counter-increment:blog-story;display:grid;grid-template-columns:minmax(0,1fr);gap:.35rem;align-items:start;min-width:0;margin:0;padding:1.5rem 0 1.5rem 1rem;border:0;border-left:3px solid var(--blog-accent,#124a83);border-bottom:1px solid #9aa7b5;border-radius:0;overflow-wrap:anywhere}'
            . '.blog-index-chronicle>.blog-chronicle-card::before{content:counter(blog-story,decimal-leading-zero);grid-column:1;grid-row:1;color:inherit;opacity:.78;font-size:.875rem;font-weight:700;letter-spacing:.08em;line-height:1.5;padding-top:.2rem}'
            . '.blog-index-chronicle .blog-card-copy{grid-column:1;grid-row:2;min-width:0}'
            . '.blog-index-chronicle h2{font-size:clamp(1.45rem,3.3vw,2.35rem);line-height:1.17;margin:0 0 .65rem;max-width:25ch}'
            . '.blog-index-chronicle h2 a{display:inline-flex;align-items:center;min-height:44px;max-width:100%;text-decoration-thickness:.07em;text-underline-offset:.16em}'
            . '.blog-index-chronicle .blog-card-copy>p{max-width:64ch;margin:.45rem 0;color:inherit}'
            . '.blog-index-chronicle .blog-card-photo{grid-column:1;grid-row:3;display:block;width:100%;height:auto;max-height:17rem;object-fit:contain;object-position:left center;margin:1rem 0 0}'
            . '.blog-article-chronicle{min-width:0;overflow-wrap:anywhere}'
            . '.blog-article-chronicle .blog-chronicle-intro{display:grid;gap:1.25rem;align-items:start;margin-block:1.5rem 2rem;padding-block:1.5rem;border-block:1px solid #9aa7b5}'
            . '.blog-article-chronicle .blog-chronicle-intro :is(h1,h2){font-size:clamp(2rem,5vw,3.6rem);line-height:1.08;max-width:22ch;margin:.2rem 0 1rem}'
            . '.blog-article-chronicle .blog-chronicle-intro img{display:block;width:100%;height:auto;max-height:30rem;object-fit:contain;object-position:left center;margin:0}'
            . '.blog-article-chronicle>:is(p,.article-body,.article-preview-body,.article-body-structured){max-width:68ch;margin-inline:auto}'
            . '.blog-article-chronicle>p{font-size:1.12em;line-height:1.55}'
            . '@media(min-width:48rem){.blog-index-chronicle>.blog-chronicle-card{grid-template-columns:4.5rem minmax(0,1fr);gap:0 1.5rem;padding-block:2rem}'
            . '.blog-index-chronicle>.blog-chronicle-card.has-photo{grid-template-columns:4.5rem minmax(0,1fr) minmax(12rem,35%)}'
            . '.blog-index-chronicle .blog-card-copy{grid-column:2;grid-row:1}'
            . '.blog-index-chronicle .blog-card-photo{grid-column:3;grid-row:1;max-height:18rem;margin:0;object-position:center top}'
            . '.blog-article-chronicle .blog-chronicle-intro:has(img){grid-template-columns:minmax(0,1fr) minmax(0,42%);gap:2rem}'
            . '.blog-article-chronicle .blog-chronicle-intro img{object-position:center top}}';
    }
}
