<?php
declare(strict_types=1);

namespace App\Services;

/** Discovery categories only. Storage, rendering and insertion do not consult them. */
final class BuilderBlockCategories
{
    /** @return array<string,array{label:string,types:list<string>,keywords:string}> */
    public static function all(): array
    {
        return [
            'header' => ['label'=>'Header / intro / hero','types'=>['hero'],'keywords'=>'welcome banner header intro hero'],
            'article' => ['label'=>'Article','types'=>['content'],'keywords'=>'article editorial written story'],
            'list' => ['label'=>'Lists & steps','types'=>['facts','process'],'keywords'=>'list checklist steps timeline facts'],
            'features' => ['label'=>'Features & cards','types'=>['features','cards'],'keywords'=>'feature benefit cards services portfolio'],
            'people' => ['label'=>'People & testimonials','types'=>['testimonials'],'keywords'=>'team people clients reviews testimonials'],
            'gallery' => ['label'=>'Galleries & media','types'=>['gallery'],'keywords'=>'gallery images photos media'],
            'faq' => ['label'=>'Questions & answers','types'=>['faq'],'keywords'=>'faq help questions answers'],
            'form' => ['label'=>'Forms','types'=>['form'],'keywords'=>'contact forms inquiry signup'],
            'action' => ['label'=>'Calls to action','types'=>['cta'],'keywords'=>'call to action cta button'],
            'pricing' => ['label'=>'Pricing','types'=>['pricing'],'keywords'=>'pricing plans compare cost'],
        ];
    }
}
