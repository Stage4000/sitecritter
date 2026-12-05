<?php
declare(strict_types=1);
namespace Tests\Support;

final class BuilderPricingExample
{
    /** @return array<string,mixed> */
    public static function block(string $price = '$49'): array
    {
        return ['type'=>'pricing','heading'=>'Choose a workshop package','body'=>'Synthetic packages for fixture verification.',
            'style'=>['layout'=>'split','tone'=>'light','spacing'=>'normal'],
            'plans'=>[
                ['heading'=>'Starter <session>','price'=>$price,'unit'=>'one-time','body'=>"A practical introduction.\nBring your questions.",
                    'features'=>['One session','A take-home guide',''], 'featured'=>true,'badge'=>'Small groups',
                    'button'=>['label'=>'Ask & book','url'=>'/contact']],
                ['heading'=>'Team session','price'=>'Contact for a quote','unit'=>'per group','body'=>'Plan a session for your team.',
                    'features'=>['Tailored examples'], 'featured'=>false,'badge'=>'', 'button'=>['label'=>'Contact us','url'=>'/contact']],
                ['heading'=>'Incomplete draft','price'=>'','features'=>[]],
            ]];
    }
}
