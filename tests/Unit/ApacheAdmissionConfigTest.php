<?php
declare(strict_types=1);
use App\Hosting\ApacheAdmissionConfig;
use App\Hosting\RuntimeTarget;

return [
    'Admission renderer defaults deny and protects both directory and PHP mapping with no module fallback' => static function(): void {
        $root=sys_get_temp_dir().'/sitecritter-admission-render-'.bin2hex(random_bytes(8));mkdir($root,0700);
        try {
            $target=RuntimeTarget::fromService(['id'=>1,'customer_id'=>2,'service_type'=>'website_hosting'],$root);
            $domains=[['service_id'=>1,'customer_id'=>2,'domain_name'=>'site.customer.invalid','status'=>'dns_ready','is_primary'=>1]];
            $renderer=new ApacheAdmissionConfig();$disabled=$renderer->render($target,$domains,'panel.control.invalid','active');
            test_assert_true(str_contains($disabled,'Service temporarily unavailable.'));test_assert_same(false,str_contains($disabled,'ProxyPassMatch'));
            $source=$renderer->render($target,$domains,'panel.control.invalid','active',true);
            test_assert_same(2,substr_count($source,'Require SiteCritterAdmission_1_2'));
            test_assert_same(2,substr_count($source,'AuthzSendForbiddenOnFailure On'));
            test_assert_same(2,substr_count($source,'RequireBasicAuth Off'));
            test_assert_same(false,str_contains($disabled,'AuthzSendForbiddenOnFailure'));
            test_assert_same(2,substr_count($source,'<IfModule !authnz_fcgi_module>'));
            test_assert_same(2,substr_count($source,'<IfModule !setenvif_module>'));
            test_assert_true(strpos($source,'AuthnzFcgiDefineProvider')<strpos($source,'<VirtualHost'));
            test_assert_true(str_contains($source,'SetEnvIfExpr true SITECRITTER_SERVICE_ID=1 SITECRITTER_CUSTOMER_ID=2'));
            test_assert_true(str_contains($source,'fcgi://127.0.0.1:991/'));
            foreach (['REMOTE_USER','AUTH_TYPE','FCGI_ROLE','FCGI_APACHE_ROLE','SITECRITTER_SERVICE_ID','SITECRITTER_CUSTOMER_ID'] as $variable) {
                test_assert_true(str_contains($source,'ProxyFCGISetEnvIf true !'.$variable));
            }
            test_assert_same(false,str_contains($renderer->render($target,$domains,'panel.control.invalid','suspended',true),'ProxyPassMatch'));
        } finally { rmdir($root); }
    },
];
