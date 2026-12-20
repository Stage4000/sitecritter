<?php
declare(strict_types=1);
return ['Saved version view confirms restoration and blocks missing media or uncertain outcomes'=>static function():void{
$render=static function(array $changes=[]):string{
$data=array_merge(['website'=>['name'=>'Site'],'service'=>['id'=>10],'canEdit'=>true,'workspaceSection'=>'articles','workspaceArticleIndex'=>false,'message'=>null,'article'=>['id'=>3,'content'=>['title'=>'<script>old</script>','body'=>'<img src=x>']],'sourceRevision'=>1,'currentRevision'=>4,'sourcePhotoUnavailable'=>false,'selectedAsset'=>null,'notice'=>'','canRestore'=>true],$changes);extract($data);ob_start();try{require dirname(__DIR__,2).'/views/customer/article-version.php';return (string)ob_get_contents();}finally{ob_end_clean();}};
$html=$render();test_assert_true(!str_contains($html,'<script>')&&str_contains($html,'&lt;script&gt;old&lt;/script&gt;'));test_assert_true(str_contains($html,'method="post" action="/services/10/articles/3/versions/1/restore"'));test_assert_true(str_contains($html,'name="confirm_restore" value="1" required')&&str_contains($html,'name="current_revision" value="4"')&&str_contains($html,'name="_csrf"'));test_assert_true(str_contains($html,'Nothing will be published.')&&str_contains($html,'Keep current draft'));
$html=$render(['sourceRevision'=>4]);test_assert_true(str_contains($html,'This is your current saved draft.')&&str_contains($html,'Open current draft')&&!str_contains($html,'/versions/4/restore')&&!str_contains($html,'Restore as a new draft'));
$html=$render(['sourcePhotoUnavailable'=>true]);
test_assert_true(str_contains($html,'One or more photos are unavailable for this saved version.'));
test_assert_true(str_contains($html,'does not change your current draft or verify what is published.'));
test_assert_true(str_contains($html,'href="/services/10/articles/3/versions/1/download"')&&!str_contains($html,'type="submit"'));
$html=$render(['canRestore'=>false,'notice'=>'Outcome unknown']);test_assert_true(str_contains($html,'role="alert"')&&!str_contains($html,'type="submit"'));
}];
