<?php
declare(strict_types=1);
/** @param array<string,mixed> $data */
function blog_view(string $name,array $data):string{extract($data);ob_start();try{require dirname(__DIR__,2).'/views/customer/'.$name.'.php';return (string)ob_get_contents();}finally{ob_end_clean();}}
/** @return array<string,mixed> */
function blog_view_context():array{return ['website'=>['name'=>'Test <script>site</script>','theme_json'=>'{"accent":"red; background:url(https://attacker.test)"}'],'service'=>['id'=>10],'canEdit'=>true,'workspaceSection'=>'articles','article'=>['id'=>3,'revision'=>2,'content'=>['title'=>'Saved <script>title</script>','body'=>'<img src=x onerror=alert(1)>','author_name'=>'Test','summary'=>'Summary']],'assets'=>[['id'=>4,'original_name'=>'<script>photo</script>']],'values'=>['title'=>'"><script>unsaved</script>','body'=>'</textarea><script>payload</script>','asset_id'=>'4'],'revision'=>2,'notice'=>'Unsaved <script>notice</script>','unsaved'=>true,'revisions'=>[['revision'=>1,'created_at'=>'2026-10-31']],'message'=>null,'before'=>null];}
return [
'Article editor preserves escaped edits and offers truthful draft-only actions'=>static function():void{
$html=blog_view('article-editor',blog_view_context());test_assert_true(!str_contains($html,'<script>')&&str_contains($html,'&lt;script&gt;unsaved&lt;/script&gt;'));test_assert_true(str_contains($html,'name="_csrf"')&&str_contains($html,'name="revision" value="2"')&&str_contains($html,'method="post" action="/services/10/articles/3"'));test_assert_true(str_contains($html,'Private draft — not published.')&&str_contains($html,'Your edits are not confirmed saved.')&&str_contains($html,'Preview saved draft (new tab)'));test_assert_true(str_contains($html,'min-height:48px')&&str_contains($html,':focus-visible')&&str_contains($html,'role="alert"'));test_assert_true(!str_contains($html,'>Publish<')&&!str_contains($html,'>Schedule<'));test_assert_same(2,substr_count($html,'href="/services/10/articles" aria-current="location"'));test_assert_true(str_contains($html,'data-unsaved="true"'));},
'Article recovery retains editable values and opens saved state without a submit form'=>static function():void{
    $context=blog_view_context();
    $context['recoveryRequired']=true;
    $html=blog_view('article-editor',$context);
    test_assert_true(str_contains($html,'data-unsaved="true" data-save-paused="true"'));
    test_assert_true(str_contains($html,'&lt;script&gt;unsaved&lt;/script&gt;'));
    test_assert_true(str_contains($html,'target="_blank" rel="noopener" href="/services/10/articles/3">Open latest saved draft (new tab)'));
    test_assert_true(!str_contains($html,'<form')&&!str_contains($html,'>Save draft<')&&!str_contains($html,'name="revision"'));
    $context['article']=null;
    $html=blog_view('article-editor',$context);
    test_assert_true(str_contains($html,'target="_blank" rel="noopener" href="/services/10/articles">Check your article list (new tab)'));
    test_assert_true(!str_contains($html,'<form')&&!str_contains($html,'>Save draft<'));
},
'Article preview escapes plain text and rejects external photo and theme injection'=>static function():void{
$c=blog_view_context();$c['selectedAsset']=['public_path'=>'//attacker.test/photo.jpg','alt_text'=>'Photo'];$html=blog_view('article-preview',$c);test_assert_true(!str_contains($html,'src="//')&&!str_contains($html,'background:url')&&!str_contains($html,'<img src=x'));test_assert_true(str_contains($html,'&lt;img src=x onerror=alert(1)&gt;'));$c['selectedAsset']['public_path']='/uploads/owned-photo.jpg';test_assert_true(str_contains(blog_view('article-preview',$c),'src="/uploads/owned-photo.jpg"'));},
'Article list explains first step and shows escaped bounded pagination'=>static function():void{
$c=blog_view_context();$c['articles']=[];$c['nextBefore']=null;$html=blog_view('articles-index',$c);test_assert_true(str_contains($html,'Your first article starts here')&&str_contains($html,'Publishing and automatic scheduling require a separate checked release review.'));$c['articles']=[['id'=>3,'title'=>'<script>bad</script>','updated_at'=>'2026-10-31']];$c['nextBefore']=3;$html=blog_view('articles-index',$c);test_assert_true(!str_contains($html,'<script>')&&str_contains($html,'/articles?before=3'));
    test_assert_true(str_contains($html,'href="/services/10/articles/3"')
        && str_contains($html,'aria-label="Edit draft: &lt;script&gt;bad&lt;/script&gt;">Edit draft</a>'));
    test_assert_true(str_contains($html,'href="/services/10/articles/3/preview?from_drafts=1"')
        && str_contains($html,'aria-label="Preview saved draft: &lt;script&gt;bad&lt;/script&gt;">Preview saved draft</a>'));
    $c['topic'] = 'Tips & Tools';
    $c['before'] = 10;
    $filtered = blog_view('articles-index', $c);
    test_assert_true(str_contains($filtered, 'href="/services/10/articles/3/preview?from_drafts=1&amp;topic=Tips%20%26%20Tools&amp;before=10"'));
    test_assert_true(str_contains($filtered, 'id="article-draft-3" tabindex="-1"'));
    test_assert_same(1, substr_count($html, 'href="/services/10/articles/3"'));
},
'Article list shows saved summaries without exposing markup or unsaved body'=>static function():void{
    $c=blog_view_context();
    $c['articles']=[['id'=>3,'title'=>'Saved title','summary'=>'Saved <b>overview</b> & notes','category'=>'News','updated_at'=>'2026-10-31']];
    $c['nextBefore']=null;
    $html=blog_view('articles-index',$c);
    test_assert_true(str_contains($html,'Saved &lt;b&gt;overview&lt;/b&gt; &amp; notes'));
    test_assert_true(!str_contains($html,'<b>overview</b>'));
    test_assert_true(!str_contains($html,'<img src=x onerror=alert(1)>'));
    $c['articles'][0]['summary']='   ';
    $blank=blog_view('articles-index',$c);
    $dom = new DOMDocument();
    @$dom->loadHTML('<?xml encoding="UTF-8">' . $blank);
    $xpath = new DOMXPath($dom);
    $blankArticle = $xpath->query('//article[.//*[@id="article-draft-3"]]')->item(0);
    test_assert_true($blankArticle instanceof DOMElement);
    test_assert_true(str_contains($blankArticle->textContent, 'Saved title'));
    test_assert_true(!str_contains($blankArticle->textContent, 'overview'), 'A blank saved summary must not retain the preceding summary text.');
},
];
