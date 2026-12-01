<?php

declare(strict_types=1);

namespace App\Services;

final class TemplateDemoDesign
{
    public static function variant(mixed $name): string
    {
        return is_string($name) && in_array($name, ['auto','stay','advisory','table','studio'], true)
            ? $name : 'studio';
    }

    public static function styles(): string
    {
        return <<<'CSS'
.template-demo { --demo-cta:#163d43; --demo-page:#f5f8fa; background:var(--demo-page); }
.template-demo header .brand { font-size:1.1rem; }
.template-demo .hero .button { background:var(--demo-cta); color:#fff; }
.template-demo .hero-image img, .template-demo .gallery-card img { max-width:none; width:100%; }
.template-demo .gallery-grid { grid-template-columns:repeat(2,minmax(0,1fr)); }
.template-demo main > section:first-child .shell { padding-block:.75rem; }
.template-demo--auto { --demo-cta:#8b300b; --demo-page:#f3efe8; }
.template-demo--auto header { background:#182630; color:#f9f5eb; border:0; }
.template-demo--auto header a, .template-demo--auto .hero .lead, .template-demo--auto .hero .content-copy { color:#f9f5eb; }
.template-demo--auto .hero { background:#253846; color:#fff9ef; padding:3rem 0; border-bottom:8px solid #c4511f; }
.template-demo--auto .hero h1 { text-transform:uppercase; letter-spacing:-.035em; }
.template-demo--auto .hero .shell { display:grid; grid-template-columns:minmax(0,1fr) minmax(0,1fr); gap:.7rem 1.5rem; }
.template-demo--auto .hero-image { grid-column:2; grid-row:1 / span 4; margin:0; align-self:center; }
.template-demo--auto .hero-image img, .template-demo--auto .gallery-card img { border-radius:.25rem; }
.template-demo--auto .hero .button { width:fit-content; }
.template-demo--stay { --demo-cta:#69472e; --demo-page:#f9f3e9; color:#372b23; font-family:Georgia,serif; }
.template-demo--stay .hero { text-align:center; background:#f7eddb; padding:4.25rem 0 2.75rem; }
.template-demo--stay .hero h1 { font-weight:400; margin-inline:auto; max-width:16ch; }
.template-demo--stay .hero .lead { margin-inline:auto; }
.template-demo--stay .hero-image { max-width:840px; margin-inline:auto; }
.template-demo--stay .hero-image img { border-radius:48% 48% .65rem .65rem / 38% 38% .65rem .65rem; }
.template-demo--stay .gallery-card img { border-radius:8rem 8rem .5rem .5rem / 4rem 4rem .5rem .5rem; }
.template-demo--advisory { --demo-cta:#233d73; --demo-page:#f8fafc; }
.template-demo--advisory header { border-bottom:2px solid #233d73; }
.template-demo--advisory .hero { padding:3.5rem 0 3rem; background:#e9eef9; }
.template-demo--advisory .hero h1 { font-family:Georgia,serif; font-weight:400; max-width:18ch; }
.template-demo--advisory .hero-image { width:min(74%,760px); margin-inline:auto 0; }
.template-demo--advisory .hero-image img, .template-demo--advisory .gallery-card img { border-radius:0; box-shadow:none; }
.template-demo--advisory .gallery-grid { grid-template-columns:1.45fr 1fr; }
.template-demo--table { --demo-cta:#7a2843; --demo-page:#fff4eb; }
.template-demo--table header { background:#fff0df; border-bottom:1px dashed #7a2843; }
.template-demo--table .hero { background:#f7dccb; text-align:center; border-bottom:1px dashed #7a2843; }
.template-demo--table .hero h1 { font-family:Georgia,serif; font-style:italic; color:#65233b; }
.template-demo--table .hero .lead { margin-inline:auto; }
.template-demo--table .hero-image { max-width:710px; margin-inline:auto; }
.template-demo--table .hero-image img { border-radius:50% .9rem 50% .9rem / 20% .9rem 20% .9rem; }
.template-demo--studio { --demo-cta:#184e46; --demo-page:#f2f8f5; }
.template-demo--studio .hero { background:#dfefea; }
.template-demo--studio .hero h1 { max-width:17ch; letter-spacing:-.045em; }
.template-demo--studio .hero-image img { border-radius:1.4rem; border:8px solid #fff; }
@media(max-width:690px) {
    .template-demo--auto .hero .shell, .template-demo .gallery-grid { grid-template-columns:minmax(0,1fr); }
    .template-demo--auto .hero-image { grid-column:auto; grid-row:auto; }
    .template-demo--advisory .hero-image { width:100%; }
}
CSS;
    }
}
