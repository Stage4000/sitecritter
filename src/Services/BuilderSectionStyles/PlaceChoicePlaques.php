<?php
declare(strict_types=1);
namespace App\Services\BuilderSectionStyles;

final class PlaceChoicePlaques
{
 public static function css(): string
 {
  return <<<'CSS'
.builder-cards[data-layout="section-cards-setting-enquiry-plaques"] { container-type:inline-size;container-name:place-choice;--place-paper:#fff; }
.builder-cards[data-layout="section-cards-setting-enquiry-plaques"][data-tone="tint"] { --place-paper:#edf5fa; }
.builder-cards[data-layout="section-cards-setting-enquiry-plaques"][data-tone="dark"] { --place-paper:#152a36; }
.builder-cards[data-layout="section-cards-setting-enquiry-plaques"] .builder-structured-list { display:grid;grid-template-columns:minmax(0,1fr);gap:2.5rem;min-width:0;margin:2rem 0 0;padding:0; }
.builder-cards[data-layout="section-cards-setting-enquiry-plaques"] .builder-entry { display:grid;grid-template-columns:minmax(0,1fr);gap:1rem;min-width:0;width:100%;max-width:100%;margin:0;padding:0 0 2rem;border:0;border-block-end:1px solid currentColor;border-radius:0;overflow:visible; }
.builder-cards[data-layout="section-cards-setting-enquiry-plaques"] .builder-entry-copy { display:contents; }
.builder-cards[data-layout="section-cards-setting-enquiry-plaques"] .builder-entry h3 { grid-row:2;min-width:0;max-width:100%;margin:0;padding:0;font-size:1.5em;line-height:1.4;overflow-wrap:anywhere; }
.builder-cards[data-layout="section-cards-setting-enquiry-plaques"] .builder-entry .content-copy { grid-row:3;min-width:0;max-width:100%;margin:0;padding:0;line-height:1.8;overflow-wrap:anywhere; }
.builder-cards[data-layout="section-cards-setting-enquiry-plaques"] .builder-entry-action { grid-row:4;display:inline-flex;align-items:center;justify-content:center;width:fit-content;min-height:44px;min-width:0;max-width:100%;margin:0;white-space:normal;overflow-wrap:anywhere;text-align:center; }
.builder-cards[data-layout="section-cards-setting-enquiry-plaques"] .builder-entry-action:focus-visible { outline:3px solid var(--builder-ink,currentColor);outline-offset:4px; }
.builder-cards[data-layout="section-cards-setting-enquiry-plaques"] .builder-entry > img { grid-row:1;display:block;width:100%;height:auto;max-width:100%;margin:0;border-radius:0;box-shadow:none;object-fit:contain; }
.builder-cards[data-layout="section-cards-setting-enquiry-plaques"] .builder-entry:not(:has(> img)) h3 { grid-row:1; }
.builder-cards[data-layout="section-cards-setting-enquiry-plaques"] .builder-entry:not(:has(> img)) .content-copy { grid-row:2; }
.builder-cards[data-layout="section-cards-setting-enquiry-plaques"] .builder-entry:not(:has(> img)) .builder-entry-action { grid-row:3; }
@container place-choice (min-width:64em) {
 .builder-cards[data-layout="section-cards-setting-enquiry-plaques"] .builder-entry { grid-template-columns:repeat(2,minmax(0,1fr));gap:2.5rem;padding:0 0 2.5rem;align-items:stretch; }
 .builder-cards[data-layout="section-cards-setting-enquiry-plaques"] .builder-entry > img { grid-column:1;grid-row:1;min-height:23rem;height:100%;object-fit:cover; }
 .builder-cards[data-layout="section-cards-setting-enquiry-plaques"] .builder-entry h3,
 .builder-cards[data-layout="section-cards-setting-enquiry-plaques"] .builder-entry:not(:has(> img)) h3 { grid-column:1;grid-row:1;position:relative;z-index:1;align-self:end;width:calc(100% - 32px);max-width:none;margin:16px;padding:20px 20px 100px;background:var(--place-paper); }
 .builder-cards[data-layout="section-cards-setting-enquiry-plaques"] .builder-entry-action,
 .builder-cards[data-layout="section-cards-setting-enquiry-plaques"] .builder-entry:not(:has(> img)) .builder-entry-action { grid-column:1;grid-row:1;position:relative;z-index:2;align-self:end;justify-self:start;margin:36px;max-width:calc(100% - 72px); }
 .builder-cards[data-layout="section-cards-setting-enquiry-plaques"] .builder-entry .content-copy,
 .builder-cards[data-layout="section-cards-setting-enquiry-plaques"] .builder-entry:not(:has(> img)) .content-copy { grid-column:2;grid-row:1;align-self:center;padding-block:1rem; }
 .builder-cards[data-layout="section-cards-setting-enquiry-plaques"] .builder-entry:not(:has(> img)) h3 { margin:0;width:100%;padding:20px 20px 100px;border:1px solid currentColor; }
 .builder-cards[data-layout="section-cards-setting-enquiry-plaques"] .builder-entry:not(:has(> img)) .builder-entry-action { margin:20px;max-width:calc(100% - 40px); }
 .builder-cards[data-layout="section-cards-setting-enquiry-plaques"] .builder-entry:not(:has(.builder-entry-action)) h3 { padding-block-end:20px; }
}
CSS;
 }
}
