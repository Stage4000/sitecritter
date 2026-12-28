<?php
// Explicit sample data for actual PHP templates. No controllers, network, live
// account data or provider actions. These are view fixtures, not auth acceptance.
function screenshot_workspace_context(string $view, string $route, array $base): array
{
    $website = ['id'=>20,'name'=>'Synthetic workshop','theme_json'=>'{}'];
    $articleContent = ['title'=>'A new season at the workshop','slug'=>'new-season','summary'=>'Fresh ideas for the coming season.','body'=>"Welcome to our workshop.\n\nThis is synthetic article content for layout acceptance.",'author_name'=>'Sample Editor','category'=>'Workshop news','seo_title'=>'','seo_description'=>'','asset_id'=>'','alt_text'=>''];
    $article = ['id'=>1,'revision'=>1,'content'=>$articleContent];
    $category = ['id'=>1,'name'=>'Introductions','description'=>'Meet the workshop community.','archived'=>false,'revision'=>1];
    $thread = ['id'=>1,'title'=>'Welcome to the workshop','body'=>'Introduce yourself and share what you are making.','locked'=>false,'revision'=>1,'category'=>$category];
    $product = ['id'=>1,'name'=>'Workshop mug','sku'=>'MUG-01','description'=>'A sample ceramic mug.','price_usd'=>'12.50','available'=>1,'revision'=>1];
    $variant = ['id'=>1,'name'=>'Blue glaze','sku'=>'MUG-BLUE','stock_quantity'=>8,'available'=>1,'revision'=>1];
    $offer = ['id'=>1,'name'=>'Workshop tutorials','amount_minor'=>1250,'currency'=>'USD','term'=>'once','pages'=>[1],'revision'=>1];
    $message = ['id'=>1,'submitted_name'=>'Sample Visitor','submitted_email'=>'visitor@example.invalid','submitted_phone'=>null,'submitted_message'=>'Could you tell me about your next workshop?','created_at'=>'2026-11-14 12:00:00','page_title'=>'Contact','email_state'=>'disabled','email_can_retry'=>false,'inbox_revision'=>1,'inbox_archived_at'=>null];
    $report = ['id'=>1,'thread_id'=>1,'thread_title'=>$thread['title'],'thread_revision'=>1,'reported_revision'=>1,'is_resolved'=>false,'reason'=>'Please review this sample discussion.','created_at'=>'2026-11-14 12:00:00'];
    $prefix='/services/10';
    $data=array_replace($base,[
      'website'=>$website,'canEdit'=>true,'notice'=>'','temporary'=>false,'before'=>null,'nextBefore'=>null,
      'revision'=>1,'unsaved'=>false,'recovery'=>false,'recoveryRequired'=>false,'reloadRequired'=>false,'savePaused'=>false,
      'workspaceSection'=>'overview','message'=>null,
      'articles'=>[$articleContent+['id'=>1,'updated_at'=>'2026-11-14 12:00:00']], 'article'=>$article,'values'=>$articleContent,
      'assets'=>[],'selectedAsset'=>null,'revisions'=>[['revision'=>1,'created_at'=>'2026-11-14 12:00:00']],
      'sourceRevision'=>1,'currentRevision'=>1,'sourcePhotoUnavailable'=>false,'canRestore'=>true,
      'blogLayout'=>['layout'=>'reading','showDetails'=>true,'revision'=>1],'blogAccent'=>'#124a83','topic'=>null,
      'category'=>$category,'categories'=>[$category], 'thread'=>$thread,'threads'=>[$thread],
      'destinations'=>['before'=>null,'nextBefore'=>null,'categories'=>[array_replace($category,['id'=>2,'name'=>'Questions'])]],
      'reports'=>[$report],'report'=>$report,'resolved'=>false,'newReport'=>false,'decisions'=>[], 'submittedDecision'=>'','submittedAction'=>'','currentStatus'=>true,
      'productsPath'=>$prefix.'/store/products','product'=>$product,'products'=>[$product],'previewAccent'=>'#124a83',
      'canChooseProductPhoto'=>true,'productPhoto'=>null,'photoSelectionPending'=>false,
      'productPath'=>$prefix.'/store/products/1','variantsPath'=>$prefix.'/store/products/1/variants','variant'=>$variant,'variants'=>[$variant],
      'storeSettingsPath'=>$prefix.'/store/settings','settingsPath'=>$prefix.'/store/settings','threshold'=>'3','lowStockThreshold'=>3,
      'quotesPath'=>$prefix.'/store/quotes','drafts'=>[],'draft'=>['id'=>1,'product_name'=>$product['name'],'variant_name'=>null,'sku'=>$product['sku'],'quantity'=>2,'unit_price_minor'=>1250,'subtotal_minor'=>2500,'currency'=>'USD','created_at'=>'2026-10-27 12:34:56'],
      'sourcePath'=>$prefix.'/store/products/1','quotePath'=>$prefix.'/store/products/1/quote','variantPickerPath'=>$prefix.'/store/products/1/quote','hasSelectedVariant'=>false,
      'source'=>['product_name'=>$product['name'],'variant_name'=>null,'price'=>'12.50','sku'=>$product['sku'],'stock_quantity'=>null,'has_variants'=>false,'product_available'=>true],
      'key'=>str_repeat('a',64),'quantity'=>'2','productRevision'=>1,'variantRevision'=>null,
      'offersPath'=>$prefix.'/paid-access','offer'=>$offer,'offers'=>[$offer],'pages'=>[['id'=>1,'title'=>'Workshop guide','is_published'=>false]],'canAcceptPayments'=>false,'createKey'=>str_repeat('b',32),
      'downloadsPath'=>$prefix.'/paid-access/member-downloads','members'=>[],'grants'=>[],'portalKey'=>str_repeat('a',32),'issuedCode'=>null,
      'indexPath'=>$prefix.'/paid-access/private-pages','pagePath'=>$prefix.'/paid-access/private-pages','page'=>null,'title'=>'','pageBody'=>'','available'=>true,
      'messages'=>[$message],'archiveView'=>false,'canChangeInbox'=>true,'delivery_settings'=>['revision'=>1],
      'platform_enabled'=>false,'recipient'=>'owner@example.invalid','enabled'=>false,
    ]);
    if($view==='customer/store-stock-worksheet-unavailable')$data['notice']='Narrow the stock filters to download a complete worksheet.';
    if(str_contains($view,'store-stock-history')) {
        $data['variantPath']=$prefix.'/store/products/1/variants/1';
        $data['historyPath']=$data['variantPath'].'/stock-history';$data['historyQuery']=[];$data['variantListSuffix']='';
        $data['historyBefore']=null;$data['historyNextBefore']=null;
        $data['stockHistoryDownload']=['download'=>'1','through'=>1,'page'=>str_repeat('a',64)];
        $data['history']=[['id'=>1,'recordedAt'=>'2026-12-03 12:00:00','actor'=>'Synthetic owner',
          'hasDetails'=>true,'revision'=>'2','previous'=>'3','current'=>'8','change'=>'5','title'=>'Stock changed']];
    }
    if(str_contains($view,'article')||str_contains($view,'blog-'))$data['workspaceSection']='articles';
    if($view==='customer/article-time-preview'){$data['localTime']='';$data['timezone']='';$data['timezones']=['UTC','Europe/London'];$data['timeResult']=null;}
    if ($view === 'customer/blog-release-review') {
        $data['reviewPath'] = $prefix . '/articles/1/release';
        $data['approval'] = str_repeat('a', 48);
        $data['rollback'] = false;
        $data['notice'] = null;
        $data['review'] = ['current' => null, 'blocked' => null, 'history' => [], 'candidate' => [
            'origin' => 'https://workshop.example.invalid',
            'article' => ['title' => $articleContent['title'], 'revision' => 1, 'summary' => $articleContent['summary'], 'body' => $articleContent['body']],
            'articles' => [['title' => $articleContent['title'], 'revision' => 1, 'path' => '/blog/new-season/', 'photo' => null]],
        ]];
    }
    if($view==='customer/article-editor'&&str_ends_with($route,'/new')){$data['article']=null;$data['revision']=0;}
    if(str_contains($view,'forum-')){
      $data['forumAccent']='#124a83';
      $data['forumFontPair']='original';
      $data['workspaceSection']='forum';
      $data['values']=['name'=>$category['name'],'description'=>$category['description'],'title'=>$thread['title'],'body'=>$thread['body'],'threadRevision'=>'1','categoryRevision'=>'1','createKey'=>str_repeat('c',32),'key'=>str_repeat('d',32),'reason'=>$report['reason'],'revision'=>'0'];
      if(str_ends_with($route,'categories/new'))$data['category']=null;
      if(str_ends_with($route,'threads/new'))$data['thread']=null;
      if(str_ends_with($route,'/report'))$data['newReport']=true;
    }
    if($view==='customer/forum-replies'){
      $data['body']='';$data['posted']=false;$data['paused']=false;$data['available']=true;
      $data['repliesPath']=$prefix.'/forum/threads/1/replies';
      $data['replies']=[['id'=>1,'body_text'=>'A saved private follow-up.','created_at'=>'2026-11-14 12:00:00']];
    }
    if($view==='customer/forum-reply-decision'){
      $data['reason']='';$data['posted']=false;$data['paused']=false;$data['available']=true;$data['action']='hide';
      $data['reply']=['id'=>1,'body_text'=>'A saved private follow-up.','created_at'=>'2026-11-14 12:00:00','is_hidden'=>false,'revision'=>0];
      $data['decisions']=[];$data['values']=['revision'=>'0','threadRevision'=>'1','categoryRevision'=>'1'];
      $data['repliesPath']=$prefix.'/forum/threads/1/replies';$data['moderationPath']=$data['repliesPath'].'/1/moderation';
    }
    if(str_contains($view,'store-')){
      $data['workspaceSection']='products';$data['values']=$product+['price'=>'12.50'];
      if(str_contains($view,'variant-'))$data['values']=$variant;
      if(str_ends_with($route,'products/new'))$data['product']=null;
      if(str_ends_with($route,'variants/new'))$data['variant']=null;
      if(str_contains($route,'variants/{variantId}/quote')){
        $data['hasSelectedVariant']=true;$data['variantRevision']=1;
        $data['source']['variant_name']=$variant['name'];$data['source']['stock_quantity']=8;
      }
    }
    if(str_contains($view,'paid-access-')){
      $data['workspaceSection']='paid-access';$data['values']=['name'=>$offer['name'],'price'=>'12.50','term'=>'once','pages'=>[1]];
      if(str_ends_with($route,'/new'))$data['offer']=null;
    }
    if($view==='customer/private-pages'&&str_ends_with($route,'/{pageId}')){
      $data['page']=['id'=>1,'draft_revision'=>1,'generation'=>0,'is_published'=>false,'published_revision'=>0,'published_title'=>''];
      $data['title']='Workshop guide';$data['pageBody']='Synthetic private guide content.';$data['pagePath'].='/1';
    }
    if(str_contains($view,'message'))$data['workspaceSection']='messages';
    if ($view === 'customer/messages-index') {
        $data['directMessageOwner'] = true;
        $data['messages'] = [[
            'id' => $message['id'], 'inbox_revision' => $message['inbox_revision'], 'inbox_reviewed_at' => null,
            'submitted_name' => $message['submitted_name'], 'created_at' => $message['created_at'],
            'page_title' => $message['page_title'], 'email_state' => $message['email_state'],
            'message_preview' => $message['submitted_message'],
        ]];
    }
    if($view==='customer/message-detail')$data['message']=$message;
    if($view==='customer/blog-layout'){
      $data['layoutSnapshot']=App\Services\BlogLayoutSnapshot::scoped(App\Services\BlogLayoutSnapshot::receipt($data['blogLayout']),'1:1:10:20');
      $data['layoutRevision']=(string)$data['blogLayout']['revision'];$data['currentLayoutSnapshot']=null;
    }
    if($view==='customer/store-settings'){
      $data['settingsSnapshot']=App\Services\StoreSettingsSnapshot::receipt('1:1:10:20',(int)$data['revision'],(int)$data['threshold']);
      $data['currentSettingsSnapshot']=null;
    }
    if($view==='customer/email-alert-settings'){
      $data['workspaceSection']='email';$data['values']=['recipient'=>'owner@example.invalid','enabled'=>false];
      $data['settingsSnapshot']=App\Services\FormsSettingsSnapshot::forSettings(['website_id'=>20,'service_id'=>10,'customer_id'=>1]+$data,1);
    }
    if(str_starts_with($view,'member/')){
      $data['website']='Synthetic workshop';$data['path']='/my-access/'.str_repeat('a',32);$data['admitted']=false;$data['csrf']='synthetic-screenshot-token';
      $data['page']=['title'=>'Workshop guide','website'=>'Synthetic workshop','body'=>'Synthetic private guide content.'];
    }
    if($view==='customer/profile')$data['values']=$base['values'];
    if($view==='customer/statistics'){
      $data['site']=['id'=>10,'name'=>'Synthetic hosting service','website_name'=>'Synthetic workshop'];
      $data['period']=new App\Services\StatisticsPeriod([],new DateTimeImmutable('2026-11-08T12:00:00Z'));
      $data['report']=App\Services\StatisticsAggregate::unavailable($data['period']);
    }
    if($view==='customer/statistics-error')$data['status']=503;
    if($view==='customer/media-index'){$data['workspaceSection']='media';$data['search']='';$data['description']='';$data['picker']=false;$data['assets']=[];}
    if($view==='customer/media-unavailable')$data['temporarilyUnavailable']=true;
    if(str_starts_with($view,'customer/store-estimate-')){
      $line=['id'=>1,'estimate_id'=>1,'product_id'=>1,'product_revision'=>1,'variant_id'=>1,'variant_revision'=>1,
        'product_name'=>$product['name'],'variant_name'=>$variant['name'],'sku'=>$variant['sku'],'quantity'=>2,
        'unit_price_minor'=>1250,'subtotal_minor'=>2500,'source_status'=>'current'];
      $estimate=['id'=>1,'revision'=>2,'title'=>'Workshop supplies','notes'=>'Synthetic private planning note.',
        'created_at'=>'2026-11-14 12:00:00','updated_at'=>'2026-11-14 12:30:00'];
      $copy=['id'=>1,'draft_revision'=>2,'title'=>$estimate['title'],'notes'=>$estimate['notes'],'currency'=>'USD',
        'total_minor'=>2500,'created_at'=>'2026-11-14 12:30:00'];
      $data=array_replace($data,['workspaceSection'=>'products','estimatesPath'=>$prefix.'/store/estimates',
        'estimatePath'=>$prefix.'/store/estimates/1','estimate'=>$estimate,
        'estimates'=>[$estimate+['item_count'=>1,'has_copy'=>1,'current_copy_id'=>$copy['id']]],
        'line'=>$line,'lines'=>[$line],'totalMinor'=>2500,'copies'=>[$copy],'savedEstimate'=>$copy,
        'copyBefore'=>null,'nextCopyBefore'=>null,'currentCopyId'=>1,'entry'=>[],'paused'=>false,
        'listSearch'=>'','listSuffix'=>'',
        'pickerMode'=>'products','pickerSearch'=>'','selectedProduct'=>null,'selectedVariant'=>null,'pickerBefore'=>null,
        'current'=>['eligibility'=>'','source'=>['product_name'=>$product['name'],'variant_name'=>$variant['name'],
          'sku'=>$variant['sku'],'price'=>'12.50','product_revision'=>1,'variant_revision'=>1,'stock_quantity'=>8]]]);
      if(in_array($view,['customer/store-estimate-index','customer/store-estimate-new','customer/store-estimate-reuse'],true))unset($data['estimate']);
      if($view==='customer/store-estimate-recovery'){$data['status']=503;$data['notice']='We could not confirm the save. Check the saved estimate before retrying.';$data['entry']=['title'=>'Retained working name','quantities'=>[1=>'3']];}
      if($view==='customer/store-estimate-unavailable')$data['status']=503;
    }
    return $data;
}
