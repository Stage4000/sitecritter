<?php
declare(strict_types=1);
namespace App\Services\BuilderHeroStyles;
final class HeroVisualDirectionReview
{
    public static function css(): string
    {
        return HeroStudioSpotlight::css() . WorkshopReview::css();
    }
}
