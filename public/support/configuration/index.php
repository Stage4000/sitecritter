<?php
declare(strict_types=1);

use App\SupportDesk\{ConfigurationCenter, Limiter, SupportError};

session_start();
$app = require dirname(__DIR__, 3).'/bootstrap/app.php';
header('Cache-Control: no-store, private');
header('Referrer-Policy: same-origin');
header('X-Content-Type-Options: nosniff');
$nonce = bin2hex(random_bytes(16));
header("Content-Security-Policy: default-src 'none'; script-src 'self' 'nonce-".$nonce."'; style-src 'self'; connect-src 'self'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");
$json = str_contains(strtolower((string)($_SERVER['HTTP_ACCEPT'] ?? '')), 'application/json');
$status = 200;
$csrf = '';
$model = ConfigurationCenter::unavailable('Support configuration is unavailable.');
try {
    $origin = (string)getenv('SUPPORT_PUBLIC_ORIGIN');
    if (!preg_match('#\Ahttps://[a-z0-9.-]+(?::[0-9]+)?\z#D', $origin)) {
        throw new SupportError('Support is not configured.', 503);
    }
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if (!in_array($method, ['GET', 'POST'], true)) {
        throw new SupportError('Use the configuration form.', 405);
    }
    $user = $app->auth()->refreshUser();
    if ($user === null) {
        throw new SupportError('Sign in to SiteCritter to configure your assigned support.', 401);
    }
    if (isset($_SESSION['customer_support_session']) || isset($_SESSION['admin_customer_preview'])) {
        throw new SupportError('End the customer preview or support session before configuring support.', 403);
    }
    $userId = (int)$user['id'];
    $csrf = csrf_token();
    $db = $app->db()->pdo();
    $limits = new Limiter($db);
    $limits->take('support-configuration-ip:'.(string)($_SERVER['REMOTE_ADDR'] ?? 'unknown'), 180);
    $center = new ConfigurationCenter($db, $_SESSION);
    if ($method === 'POST') {
        if (($_SERVER['HTTP_ORIGIN'] ?? '') !== $origin) {
            throw new SupportError('Configuration origin denied.', 403);
        }
        if (!str_starts_with(strtolower((string)($_SERVER['CONTENT_TYPE'] ?? '')), 'application/x-www-form-urlencoded')) {
            throw new SupportError('Use the configuration form fields.', 415);
        }
        if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 16384 || strlen(http_build_query($_POST)) > 16384) {
            throw new SupportError('Configuration form is too large.', 413);
        }
        $postedCsrf = $_POST['_csrf'] ?? null;
        if (!is_string($postedCsrf) || $postedCsrf === '' || $csrf === '' || !hash_equals($csrf, $postedCsrf)) {
            throw new SupportError('Session verification failed. Reload configuration.', 403);
        }
        if (($_POST['intent'] ?? '') === 'save') {
            $limits->take('support-configuration-security:'.$userId, 30, 900);
        }
        $result = $center->submit($userId, $_POST);
        $status = $result['status'];
        $model = $result['model'];
        if (!$json && $status === 200 && $model['available'] && ($_POST['intent'] ?? '') === 'save') {
            $_SESSION['_support_configuration_notice'] = ['user' => $userId, 'workspace'=>$model['detail']['workspace']['id'], 'notice' => $model['notice'], 'selection'=>$model['selection'] ?? []];
            header('Location: /support/configuration/', true, 303);
            exit;
        }
    } else {
        // URL parameters can choose a member/site within the authorized detail,
        // never a workspace or account. Even a supplied workspace ID is checked.
        if (isset($_GET['workspace'])) {
            $requested = $_GET['workspace'];
            if (!is_string($requested) || !preg_match('/\A[0-9]{1,15}\z/D', $requested)) {
                throw new SupportError('Invalid assigned configuration selection.');
            }
            $settings = new App\SupportDesk\Settings($db);
            $settings->assignedDetail($userId, (int)$requested);
        }
        $model = $center->load($userId);
        $selection = [];
        foreach (['member', 'site'] as $kind) {
            if (!isset($_GET[$kind])) {
                continue;
            }
            $value = $_GET[$kind];
            if (!is_string($value) || !preg_match('/\A[0-9]{1,15}\z/D', $value)) {
                throw new SupportError('Invalid configuration selection.');
            }
            $id = (int)$value;
            $rows = $kind === 'site' ? $model['detail']['sites']
                : array_merge($model['detail']['candidates'], $model['detail']['members']);
            $allowed = $kind === 'site' && $id === 0;
            foreach ($rows as $row) {
                if ((int)$row['id'] === $id) {
                    $allowed = true;
                }
            }
            if (!$allowed) {
                throw new SupportError('That configuration selection is unavailable.', 404);
            }
            $selection[$kind] = $id;
        }
        $model['selection'] = $selection;
        $notice = $_SESSION['_support_configuration_notice'] ?? null;
        unset($_SESSION['_support_configuration_notice']);
        if (is_array($notice) && ($notice['user'] ?? null) === $userId && is_string($notice['notice'] ?? null)) {
            $model['notice'] = $notice['notice'];
            if (($notice['workspace'] ?? null) === $model['detail']['workspace']['id']) {
                foreach (['site','member'] as $kind) {
                    $chosen = $notice['selection'][$kind] ?? null;
                    if (is_int($chosen) && !isset($model['selection'][$kind])) {
                        $rows = $kind === 'site' ? $model['detail']['sites']
                            : array_merge($model['detail']['members'],$model['detail']['candidates']);
                        foreach ($rows as $row) {
                            if ((int)$row['id'] === $chosen) { $model['selection'][$kind] = $chosen; }
                        }
                    }
                }
            }
        }
    }
} catch (SupportError $error) {
    $status = $error->status;
    $model = ConfigurationCenter::unavailable($error->getMessage());
    if ($status === 429) {
        header('Retry-After: 60');
    }
} catch (Throwable $error) {
    $status = 503;
    $model = ConfigurationCenter::unavailable('Configuration could not be loaded. Reload and review current settings.');
    error_log('Support configuration entry failed: '.$error::class);
}
http_response_code($status);
if ($json) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['model' => $model, 'csrf' => $model['available'] ? $csrf : '', 'public_origin' => $model['available'] ? $origin : ''],
        JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
header('Content-Type: text/html; charset=utf-8');
require __DIR__.'/view.php';
