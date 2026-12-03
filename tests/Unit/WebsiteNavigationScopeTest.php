<?php

declare(strict_types=1);

return [
    'Shared website navigation does not replace the caller catalog terms or return context' => static function (): void {
        $previousSession = $_SESSION ?? [];
        try {
            $_SESSION = [];
            $service = ['id'=>10, 'service_type'=>'website_hosting'];
            $canEdit = true;
            $authUser = ['id'=>1, 'customer_id'=>1, 'roles'=>['customer']];
            $workspaceSection = 'products';
            $current = ['price_cents'=>1925, 'revision'=>7, 'name'=>'Retained catalog terms'];
            $path = '/services/10/store/estimates/8?before=12';
            $label = 'Review changed prices';
            $section = 'estimate-review';
            $ownerModule = ['retained'=>true];
            $requiresBuilder = 'caller setting';
            $descendant = 'caller location';
            $groupKey = 'caller group';
            $group = ['caller'=>'configuration'];
            $links = ['retained'=>'destinations'];
            $before = [$current, $path, $label, $section, $ownerModule, $requiresBuilder, $descendant, $groupKey, $group, $links];
            ob_start();
            try {
                require dirname(__DIR__, 2) . '/views/customer/partials/site-navigation.php';
                $html = (string) ob_get_contents();
            } finally {
                ob_end_clean();
            }
            test_assert_same($before, [$current, $path, $label, $section, $ownerModule, $requiresBuilder, $descendant, $groupKey, $group, $links]);
            test_assert_true(str_contains($html, 'href="/services/10/store/products"'));
            test_assert_true(str_contains($html, 'href="/services/10/forms"'));
            test_assert_true(str_contains($html, 'aria-current="location"'));
        } finally {
            $_SESSION = $previousSession;
        }
    },
];
