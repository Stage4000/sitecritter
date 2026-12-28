<?php

declare(strict_types=1);

return [
    'Assisted visits keep hosting status and Builder without advertising customer-only tools' => static function (): void {
        $previous = $_SESSION ?? [];
        try {
            foreach (['session', 'actor', 'direct'] as $mode) {
                $_SESSION = $mode === 'session' ? [\App\Services\CustomerSupportGrants::SESSION_KEY => ['synthetic' => true]] : [];
                $authUser = ['id' => 1, 'customer_id' => 1, 'roles' => ['customer']];
                if ($mode === 'actor') {
                    $authUser['support_mode'] = 'admin_switch';
                }
                $service = ['id' => 10, 'service_type' => 'website_hosting'];
                $canEdit = true;
                $workspaceSection = 'overview';
                ob_start();
                try {
                    require dirname(__DIR__, 2) . '/views/customer/partials/site-navigation.php';
                    $links = (string) ob_get_contents();
                } finally {
                    ob_end_clean();
                }
                $rendered = \App\View\SiteNavigationView::render(
                    10, 'website_hosting', $authUser, 'overview', true, false, false, false, false, false, true, false
                );
                foreach ([$links, $rendered] as $markup) {
                    foreach (['', '#backups', '/builder', '/statistics'] as $path) {
                        test_assert_true(str_contains($markup, 'href="/services/10' . $path . '"'));
                    }
                    foreach (['/forms', '/articles', '/forum', '/media', '/paid-access', '/store/products',
                        '/forms/email-settings', '/builder/releases', '/switch-website'] as $path) {
                        test_assert_same($mode === 'direct', str_contains($markup, 'href="/services/10' . $path . '"'));
                    }
                }
            }
        } finally {
            $_SESSION = $previous;
        }
    },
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
