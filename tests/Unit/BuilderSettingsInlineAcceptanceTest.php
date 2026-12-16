<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/Support/BuilderDraftControllerFixture.php';

function settings_inline_request($app, array $body): array {
    $user=$app->auth()->user();
    $context=$app->builder()->websiteForCustomerService(1,10);
    $snapshot=App\Services\BuilderSettingsSnapshot::forWebsite($context['website'],10);
    $body += ['_csrf'=>'synthetic-browser-token','settings_identity'=>($user['id']??7).':1:10:20','settings_version'=>$snapshot['version']];
    return builder_draft_response($app->router()->dispatch(new App\Http\Request('POST','/services/10/builder/settings',[],$body,'',['HTTP_ACCEPT'=>'application/json']),$app));
}
return [
    'Settings JSON receipts are scoped public snapshots and repeated acknowledgements do not duplicate writes' => static function():void {
        with_builder_draft_controller(static function($app):void {
            $version=App\Services\BuilderSettingsSnapshot::forWebsite($app->builder()->websiteForCustomerService(1,10)['website'],10)['version'];
            $body=['website_name'=>' Saved site ','footer_text'=>' Saved footer ','smtp_password'=>'PRIVATE-SMTP','password'=>'PRIVATE-SMTP','settings_version'=>$version];
            $r=settings_inline_request($app,$body);test_assert_same(200,$r['status']);test_assert_same('no-store',$r['headers']['Cache-Control']);
            $receipt=json_decode($r['body'],true,512,JSON_THROW_ON_ERROR);test_assert_same(['ok','snapshot'],array_keys($receipt));
            test_assert_same('7:1:10:20',$receipt['snapshot']['identity']);test_assert_same('Saved site',$receipt['snapshot']['values']['website_name']);
            test_assert_same('Saved footer',$receipt['snapshot']['values']['footer_text']);test_assert_same(['website_name','accent_color','font_pair','content_language','footer_text','default_seo_title','default_seo_description',
                'business_name','business_phone','business_email','business_address','text_display_family','text_display_size',
                'text_heading_family','text_heading_size','text_subheading_family','text_subheading_size','text_body_family','text_body_size',
                'text_small_family','text_small_size','social_links'],array_keys($receipt['snapshot']['values']));
            test_assert_same(false,str_contains($r['body'],'PRIVATE-SMTP'));test_assert_same(false,str_contains(serialize($_SESSION),'PRIVATE-SMTP'));
            $retry=settings_inline_request($app,$body);test_assert_same($receipt,json_decode($retry['body'],true,512,JSON_THROW_ON_ERROR));
            test_assert_same(1,(int)$app->db()->pdo()->query("SELECT COUNT(*) FROM service_events WHERE event_type='website_settings_updated'")->fetchColumn());
            test_assert_same(false,$app->db()->pdo()->inTransaction());
        });
    },
    'Settings JSON validation does not return secrets or adopt a peer revision and stale drafts receive comparison only' => static function():void {
        with_builder_draft_controller(static function($app):void {
            $old=App\Services\BuilderSettingsSnapshot::forWebsite($app->builder()->websiteForCustomerService(1,10)['website'],10)['version'];
            $r=settings_inline_request($app,['website_name'=>'','settings_version'=>$old,'social_links'=>'Private | https://u:PRIVATE-SMTP@example.test']);
            test_assert_same(422,$r['status']);test_assert_same(false,str_contains($r['body'],'PRIVATE-SMTP'));test_assert_same(false,isset(json_decode($r['body'],true)['snapshot']));
            $app->builder()->updateWebsiteSettings(1,10,['website_name'=>'Peer site'],null);
            $r=settings_inline_request($app,['website_name'=>'Stale draft','settings_version'=>$old]);test_assert_same(409,$r['status']);
            $current=json_decode($r['body'],true)['current'];test_assert_same('Peer site',$current['values']['website_name']);
            test_assert_same('Peer site',$app->db()->pdo()->query('SELECT name FROM websites WHERE id=20')->fetchColumn());
            $r=settings_inline_request($app,['website_name'=>'Stale draft','settings_version'=>$current['version']]);test_assert_same(200,$r['status']);
        });
    },
    'Settings keep saved social links when a profile address is mistyped' => static function():void {
        with_builder_draft_controller(static function($app):void {
            $saved='Community | https://social.example.test/original';
            $response=settings_inline_request($app,['website_name'=>'Saved Site','social_links'=>$saved]);
            test_assert_same(200,$response['status']);
            $pdo=$app->db()->pdo();
            $before=$pdo->query('SELECT theme_json FROM websites WHERE id=20')->fetchColumn();
            $input="Public | https://social.example.test/new\n\nCommunity | https://";
            $response=settings_inline_request($app,['website_name'=>'Unsent Name','social_links'=>$input]);
            test_assert_same(422,$response['status']);
            $error=json_decode($response['body'],true,512,JSON_THROW_ON_ERROR)['errors']['social_links'];
            test_assert_true(str_contains($error,'line 3'));
            test_assert_same($before,$pdo->query('SELECT theme_json FROM websites WHERE id=20')->fetchColumn());
            test_assert_same('Saved Site',$pdo->query('SELECT name FROM websites WHERE id=20')->fetchColumn());

            $html=builder_draft_request($app,'/services/10/builder/settings',[
                '_csrf'=>'synthetic-browser-token','website_name'=>'Unsent Name','social_links'=>$input,
            ]);
            test_assert_same(422,$html['status']);
            test_assert_true(str_contains($html['body'],'Enter a valid public profile URL on line 3.'));
            test_assert_true(str_contains($html['body'],$input));
            test_assert_true(str_contains($html['body'],'aria-describedby="settings-social-links-help settings-social-links-error" aria-invalid="true"'));
            test_assert_same($before,$pdo->query('SELECT theme_json FROM websites WHERE id=20')->fetchColumn());

            $corrected=str_replace('Community | https://','Community | https://social.example.test/corrected',$input);
            $response=settings_inline_request($app,['website_name'=>'Saved Site','social_links'=>$corrected]);
            test_assert_same(200,$response['status']);
            $receipt=json_decode($response['body'],true,512,JSON_THROW_ON_ERROR)['snapshot']['values']['social_links'];
            test_assert_same("Public | https://social.example.test/new\nCommunity | https://social.example.test/corrected",$receipt);
            $response=settings_inline_request($app,['website_name'=>'Saved Site','social_links'=>'']);
            test_assert_same(200,$response['status']);
            test_assert_same('',json_decode($response['body'],true,512,JSON_THROW_ON_ERROR)['snapshot']['values']['social_links']);
        });
    },
    'Settings JSON rejects malformed CSRF identity versions and noncustomer roles before mutating metadata' => static function():void {
        with_builder_draft_controller(static function($app):void {
            foreach ([['_csrf'=>['bad']],[ 'settings_identity'=>'8:2:10:20'],['settings_version'=>[]]] as $input) {
                $r=settings_inline_request($app,$input+['website_name'=>'Refused']);test_assert_true(in_array($r['status'],[403,419,422],true));
            }
            $app->signedIn['roles']=[];$r=settings_inline_request($app,['website_name'=>'Refused']);test_assert_same(403,$r['status']);
            $app->signedIn['roles']=['admin'];$r=settings_inline_request($app,['website_name'=>'Refused']);test_assert_same(403,$r['status']);
            test_assert_same('Synthetic Site',$app->db()->pdo()->query('SELECT name FROM websites WHERE id=20')->fetchColumn());
            test_assert_same(false,isset($_SESSION['_old_input']));
        });
    },
    'Settings snapshots and HTML suppress credential-bearing legacy links as well as unknown theme secrets' => static function():void {
        with_builder_draft_controller(static function($app):void {
            $theme=['smtp_password'=>'PRIVATE-SMTP','social_links'=>[['label'=>'Private','url'=>'https://example.test/?access_token=PRIVATE-SMTP'],['label'=>'Public','url'=>'https://social.example.test/']]];
            $q=$app->db()->pdo()->prepare('UPDATE websites SET theme_json=? WHERE id=20');$q->execute([json_encode($theme,JSON_THROW_ON_ERROR)]);
            $snapshot=App\Services\BuilderSettingsSnapshot::forWebsite($app->builder()->websiteForCustomerService(1,10)['website'],10);
            test_assert_same(false,str_contains(json_encode($snapshot,JSON_THROW_ON_ERROR),'PRIVATE-SMTP'));
            $get=builder_draft_request($app,'/services/10/builder',[],'GET');test_assert_same(false,str_contains($get['body'],'PRIVATE-SMTP'));
            $r=settings_inline_request($app,$snapshot['values']);test_assert_same(200,$r['status']);
            test_assert_same(false,str_contains($app->db()->pdo()->query('SELECT theme_json FROM websites WHERE id=20')->fetchColumn(),'PRIVATE-SMTP'));
        });
    },
];
