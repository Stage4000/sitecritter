<?php
declare(strict_types=1);
return [
    'discard is a hidden non-submit control only for an existing editable draft' => static function (): void {
        $render=static function(array $replace=[]):string{
            $context=array_replace(['website'=>['name'=>'Synthetic','theme_json'=>'{}'],'service'=>['id'=>10],
                'canEdit'=>true,'workspaceSection'=>'articles','workspaceArticleIndex'=>false,'article'=>['id'=>1,'content'=>['category'=>'Saved']],
                'assets'=>[],'values'=>['title'=>'Retained <draft>'],'revision'=>1,'notice'=>'','unsaved'=>false,'revisions'=>[]],$replace);
            extract($context,EXTR_SKIP);ob_start();try{require dirname(__DIR__,2).'/views/customer/article-editor.php';return(string)ob_get_contents();}finally{ob_end_clean();}
        };
        $html=$render();
        test_assert_true(str_contains($html,'<button type="button" data-article-discard aria-describedby="article-discard-help" hidden'));
        test_assert_true(str_contains($html,'does not save or check changes made elsewhere'));
        test_assert_true(str_contains($html,'Retained &lt;draft&gt;'));
        test_assert_true(!str_contains($render(['article'=>null]),'<button type="button" data-article-discard'));
        test_assert_true(!str_contains($render(['recoveryRequired'=>true]),'<button type="button" data-article-discard'));
    },
];
