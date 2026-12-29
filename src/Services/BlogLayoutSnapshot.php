<?php

declare(strict_types=1);
namespace App\Services;

final class BlogLayoutSnapshot
{
    public const LABELS = ['reading' => 'Reading', 'feature' => 'Photo feature', 'magazine' => 'Magazine', 'chronicle' => 'Chronicle', 'lookbook' => 'Lookbook'];

    public static function supported(mixed $value): bool
    {
        return is_string($value) && isset(self::LABELS[$value]);
    }

    public static function identity(int $actor, int $customer, int $service, int $website): string
    {
        return $actor . ':' . $customer . ':' . $service . ':' . $website;
    }

    /** @param array{layout:string,showDetails:bool,revision:int} $layout
     * @return array{revision:string,values:array{layout:string,show_details:bool}}
     */
    public static function receipt(array $layout): array
    {
        return ['revision'=>(string)$layout['revision'], 'values'=>[
            'layout'=>$layout['layout'], 'show_details'=>$layout['showDetails'],
        ]];
    }

    /** @param array{revision:string,values:array{layout:string,show_details:bool}} $receipt
     * @return array{identity:string,revision:string,values:array{layout:string,show_details:bool}}
     */
    public static function scoped(array $receipt, string $identity): array
    {
        return ['identity'=>$identity, 'revision'=>$receipt['revision'], 'values'=>$receipt['values']];
    }
}
