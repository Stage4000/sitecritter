<?php
declare(strict_types=1);

// Separate entrypoint avoids modifications to the actively maintained installer/router.
use App\Services\AdminSupportPolicy;
use App\SupportDesk\{Actor,Desk,DeviceSessions,Limiter,SupportError,Settings,Recovery,RecoveryEnrollment};

// The fixed error type must be available even if application bootstrap fails
// before registering the platform autoloader.
require_once dirname(__DIR__).'/src/SupportDesk/SupportError.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

/** @param array<mixed> $data */
function support_reply(array $data,int $status=200): never {
    http_response_code($status);echo json_encode($data,JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE);exit;
}
/** @param array<mixed> $input */
function support_string(array $input,string $name,string $default=''): string {
    $v=$input[$name]??$default;if (!is_string($v)) {throw new SupportError('Invalid '.$name);}
    return $v;
}
/** @param array<mixed> $input */
function support_int(array $input,string $name,int $default=0): int {
    $v=$input[$name]??$default;
    if (!(is_int($v) || (is_string($v)&&preg_match('/^[0-9]{1,15}$/D',$v))) || (int)$v<0) {
        throw new SupportError('Invalid '.$name);
    } return (int)$v;
}
try {
    // Must be configured explicitly: no trusting a caller-controlled Host or forwarded header.
    $origin=(string)getenv('SUPPORT_PUBLIC_ORIGIN');
    if (!preg_match('#^https://[a-z0-9.-]+(?::[0-9]+)?$#D',$origin)) {
        throw new SupportError('Support is not configured.',503);
    }
    $method=$_SERVER['REQUEST_METHOD']??'GET';
    if (!in_array($method,['GET','POST'],true)) {throw new SupportError('Method not allowed.',405);}
    if ($method==='POST') {
        if (($_SERVER['HTTP_ORIGIN']??'')!==$origin) {throw new SupportError('Origin denied.',403);}
        if (!str_starts_with(strtolower($_SERVER['CONTENT_TYPE']??''),'application/json')) {
            throw new SupportError('JSON required.',415);
        }
        $raw=file_get_contents('php://input',false,null,0,16385);
        if ($raw===false || strlen($raw)>16384) {throw new SupportError('Request too large.',413);}
        $input=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
        if (!is_array($input)||array_is_list($input)) {throw new SupportError('Object required.');}
    } else { $input=$_GET; }
    $action=support_string($input,'action','bootstrap');
    $workspace=support_int($input,'workspace');
    // Validate the request and identify the action before opening the platform
    // session or bootstrapping its dependencies. Startup failures use the same
    // JSON error contract as failures while handling an admitted request.
    if (!@session_start()) { throw new RuntimeException('Support session unavailable.'); }
    $app = require dirname(__DIR__).'/bootstrap/app.php';
    $db=$app->db()->pdo();$desk=new Desk($db);$devices=new DeviceSessions($db);$limits=new Limiter($db);
    $remote=(string)($_SERVER['REMOTE_ADDR']??'unknown');
    $limits->take('support-ip:'.$remote,180);
    $user=$app->auth()->refreshUser();
    $cookie=$_COOKIE['__Secure-sc-support']??'';
    $device=is_string($cookie)?$cookie:'';
    $platformId=$user===null?0:(int)$user['id'];

    $cookieMode = support_string($input, 'visitor_transport') === 'cookie-v1';
    $cookieActions = ['visitor-cookie-init', 'visitor-cookie-status', 'visitor-cookie-migrate', 'visitor-cookie-clear'];
    if (in_array($action, $cookieActions, true)) {
        if ($method !== 'POST' || !$cookieMode) { throw new SupportError('Cookie transport POST required.', 405); }
        $site = support_string($input, 'site');
        $binding = Actor::readVisitorCookie($site, $_COOKIE);
        if ($action === 'visitor-cookie-status') {
            if ($binding === null) { support_reply(['state' => 'unavailable']); }
            try {
                $receipt = $desk->visitorCookieReceipt($site, $binding['creationId'], $binding['capability']);
            } catch (SupportError $error) {
                if ($error->status !== 404) { throw $error; }
                support_reply(['state' => 'stale', 'creation_id' => $binding['creationId']]);
            }
            support_reply($receipt);
        }
        $creation = support_string($input, 'creation_id');
        if ($binding !== null && !hash_equals($binding['creationId'], $creation)) {
            throw new SupportError('Browser conversation changed. Reopen support before continuing.', 409);
        }
        if ($action === 'visitor-cookie-clear') {
            header('Set-Cookie: ' . Actor::clearVisitorCookie($site), false);
            support_reply(['state' => 'cleared']);
        }
        if ($action === 'visitor-cookie-migrate') {
            $token = support_string($input, 'capability');
            if ($binding !== null && !hash_equals($binding['capability'], $token)) {
                throw new SupportError('Browser access changed. Reopen support before continuing.', 409);
            }
        } else {
            $token = $binding['capability'] ?? bin2hex(random_bytes(32));
        }
        $receipt = $desk->visitorCookieReceipt($site, $creation, $token);
        $ttl = $receipt['state'] === 'active'
            ? min(Actor::VISITOR_COOKIE_MAX_AGE, max(1, $receipt['access_expires'] - time()))
            : Actor::VISITOR_COOKIE_MAX_AGE;
        header('Set-Cookie: ' . Actor::setVisitorCookie($site, $creation, $token, $ttl), false);
        // An acknowledged response is not proof that the browser accepted the cookie.
        // The client must read visitor-cookie-status before sending or purging legacy access.
        support_reply($receipt);
    }

    $visitorBinding = null;
    $visitorReceipt = null;
    if ($cookieMode && in_array($action, ['start','visitor-history','visitor-send','visitor-recovery-status','visitor-recovery-save'], true)) {
        if ($method !== 'POST') { throw new SupportError('POST required.', 405); }
        if (array_key_exists('capability', $input)) { throw new SupportError('Unexpected body credential.', 400); }
        $site = support_string($input, 'site');
        $visitorBinding = Actor::readVisitorCookie($site, $_COOKIE);
        if ($visitorBinding === null) { throw new SupportError('Browser access cookie is unavailable.', 401); }
        $visitorReceipt = $desk->visitorCookieReceipt($site, $visitorBinding['creationId'], $visitorBinding['capability']);
        if ($action === 'start') {
            if (!hash_equals($visitorBinding['creationId'], support_string($input, 'client_id'))) {
                throw new SupportError('Browser conversation changed. Reopen support before continuing.', 409);
            }
        } elseif ($visitorReceipt['state'] !== 'active'
            || $workspace !== $visitorReceipt['workspace_id']
            || support_int($input, 'conversation') !== $visitorReceipt['conversation_id']
            || !hash_equals($visitorReceipt['creation_id'], support_string($input, 'creation_id'))
            || !hash_equals($visitorReceipt['capability_hash'], support_string($input, 'access_fingerprint'))) {
            throw new SupportError('Conversation not found.', 404);
        }
    }

    if (in_array($action,['visitor-recovery-status','visitor-recovery-save'],true)) {
        if ($method!=='POST') {throw new SupportError('POST required.',405);}
        $site=support_string($input,'site');
        $conversation=support_int($input,'conversation');
        $capability=$visitorBinding['capability']??support_string($input,'capability');
        $scope=hash('sha256',json_encode([$site,$workspace,$conversation,$capability],JSON_THROW_ON_ERROR));
        $enrollment=new RecoveryEnrollment($db);
        if ($action==='visitor-recovery-status') {
            $limits->take('visitor-recovery-status:'.$scope,30);
            support_reply($enrollment->status($site,$workspace,$conversation,$capability));
        }
        $limits->take('visitor-recovery-save:'.$scope,6,3600);
        support_reply($enrollment->save($site,$workspace,$conversation,$capability,
            support_string($input,'operation_id'),support_string($input,'expected_state'),
            support_string($input,'proof_hash')));
    }
    if ($action==='recover') {
        if ($method!=='POST') {throw new SupportError('POST required.',405);}
        $site=support_string($input,'site');$limits->take('visitor-recovery:'.$remote.':'.$site,6,3600);
        $creation=support_string($input,'creation_id');
        $replacement=support_string($input,'replacement_capability');
        $result=(new Recovery($db))->recover($site,$creation,support_string($input,'proof'),
            support_string($input,'operation_id'),$replacement,support_string($input,'replacement_proof'));
        if ($cookieMode) {
            $ttl=min(Actor::VISITOR_COOKIE_MAX_AGE, max(1, $result['access_expires'] - time()));
            header('Set-Cookie: '.Actor::setVisitorCookie($site,$creation,$replacement,$ttl),false);
        }
        support_reply($result);
    }
    if ($action==='start' || $action==='visitor-history' || $action==='visitor-send') {
        $capability=$visitorBinding['capability']??support_string($input,'capability');
        $visitor=Actor::visitor($capability);
        if ($action==='start') {
            if ($method!=='POST') {throw new SupportError('POST required.',405);}
            $site=support_string($input,'site');
            $limits->take('site-start:'.$site,30,3600);
            $limits->take('visitor-start:'.$remote.':'.$site,6,3600);
            $creation = support_string($input,'client_id');
            $ticket = $desk->start($site,$creation,$capability,
                support_string($input,'subject'),support_string($input,'body'),support_string($input,'recovery_hash'));
            if ($visitorBinding !== null) {
                // A delayed acknowledgement must not reset a newer browser cookie.
                $ticket['capability_hash'] = Actor::visitorFingerprint($capability);
            }
            support_reply($ticket, 201);
        }
        // Capability must never occur in a URL, including GET query strings.
        if ($method!=='POST') {throw new SupportError('POST required.',405);}
        $conversation=support_int($input,'conversation');
        if ($action==='visitor-history') {
            support_reply($desk->history($workspace,$conversation,$visitor,support_int($input,'after')));
        }
        $limits->take('visitor-send:'.$workspace.':'.$conversation.':'.hash('sha256',$capability),20);
        support_reply($desk->send($workspace,$conversation,$visitor,support_string($input,'client_id'),support_string($input,'body')));
    }

    // Existing platform session takes precedence. Switching accounts must not inherit a prior device.
    // The separate customer-consented read-only session does not authorize this
    // direct PHP entrypoint or expand access beyond its router allowlist.
    if (isset($_SESSION['customer_support_session'])||isset($_SESSION['admin_customer_preview'])) {
        throw new SupportError('End the customer preview or support session before opening the agent inbox.',403);
    }
    // The embedded admin page needs a live staff session on every request.
    // This opt-in only narrows access: standalone and visitor clients are unchanged.
    if (($_SERVER['HTTP_X_SITECRITTER_SUPPORT_SURFACE']??'')==='admin-panel') {
        if ($user===null || $platformId===0) {throw new SupportError('Sign in required.',401);}
        if (!AdminSupportPolicy::canOpenStaffInbox($app,$user)) {
            throw new SupportError('The staff inbox is not available to your account.',403);
        }
    }
    if ($platformId===0 && getenv('SUPPORT_TRUSTED_DEVICES_ENABLED')!=='1') {
        throw new SupportError('Sign in required.',401);
    }
    if ($platformId===0 && $workspace===0 && $method==='GET' && $action==='workspaces') {
        $discovered=$devices->discover($device);
        $workspace=$discovered['workspace_id'];$userId=$discovered['user_id'];
    } else {
        $userId=$platformId>0?$platformId:$devices->authenticate($device,$workspace);
    }
    $actor=Actor::agent($userId);
    $csrf=$platformId>0?csrf_token():hash_hmac('sha256','support-csrf',$device);
    if ($method==='POST' && !hash_equals($csrf,(string)($_SERVER['HTTP_X_CSRF_TOKEN']??''))) {
        throw new SupportError('Session verification failed.',403);
    }
    if ($method==='POST' && (string)($_SERVER['HTTP_X_SUPPORT_USER']??'')!==(string)$userId) {
        throw new SupportError('Account changed. Reload support before continuing.',401);
    }
    if (str_starts_with($action,'setup-')) {
        if (getenv('SUPPORT_LEGACY_WORKSPACE_SETUP_ENABLED')!=='1') {throw new SupportError('Support setup is unavailable.',404);}
        if (!$platformId) {throw new SupportError('Sign in to SiteCritter to manage support settings.',403);}
        $settings=new Settings($db);
        if ($action==='setup-workspaces') {support_reply(['workspaces'=>$settings->workspaces($userId),'csrf'=>$csrf,'user_id'=>$userId]);}
        if ($action==='setup-detail') {support_reply($settings->detail($userId,$workspace)+['user_id'=>$userId]);}
        if ($method!=='POST') {throw new SupportError('POST required.',405);}
        $limits->take('support-setup-security:'.$userId,30,900);
        $data=$input['data']??null;
        if (!is_array($data)||array_is_list($data)) {throw new SupportError('Settings values required.');}
        support_reply($settings->change($userId,support_string($input,'password'),support_string($input,'operation_id'),
            substr($action,6),$workspace,support_int($input,'version'),$data));
    }
    $workspaces=static function () use ($desk,$actor,$platformId,$workspace): array {
        $rows=$desk->workspaces($actor);
        // A remembered device is scoped to one workspace, not the user's other teams.
        return $platformId>0?$rows:array_values(array_filter($rows,static fn(array $row): bool=>(int)$row['id']===$workspace));
    };
    if ($action==='workspaces') {
        support_reply(['workspaces'=>$workspaces(),'csrf'=>$csrf,'user_id'=>$userId,'persistent'=>$platformId===0,
            'legacy_workspace_setup'=>getenv('SUPPORT_LEGACY_WORKSPACE_SETUP_ENABLED')==='1',
            'assigned_configuration'=>$platformId>0 && (new Settings($db))->configurationAvailable($userId),
            'remember_enabled'=>$platformId>0 && getenv('SUPPORT_TRUSTED_DEVICES_ENABLED')==='1']);
    }
    if ($action==='bootstrap' || $action==='inbox') {
        $inbox=$desk->inboxPage($workspace,$actor,support_int($input,'before',PHP_INT_MAX),support_string($input,'status'),
            support_string($input,'search'),support_string($input,'assignment'),support_string($input,'reading'),
            support_string($input,'order'),array_key_exists('before_activity',$input) ? support_int($input,'before_activity') : null);
        support_reply(['tickets'=>$inbox['tickets'],'next'=>$inbox['next'],'unread_activity'=>$desk->unreadActivity($workspace,$actor),
            'assignment_activity'=>$desk->assignmentActivity($workspace,$actor),
            'csrf'=>$csrf,'user_id'=>$userId,'persistent'=>$platformId===0,
            'remember_enabled'=>$platformId>0 && getenv('SUPPORT_TRUSTED_DEVICES_ENABLED')==='1',
            'workspaces'=>$workspaces(),'agents'=>$desk->agents($workspace,$actor)]);
    }
    if ($action==='history') {
        support_reply($desk->history($workspace,support_int($input,'conversation'),$actor,support_int($input,'after')));
    }
    if ($action==='devices') {
        if (!$platformId) {throw new SupportError('Sign in to SiteCritter to manage remembered devices.',403);}
        support_reply($devices->listing($userId,$device,support_string($input,'before'),support_string($input,'expiry','all'))+['user_id'=>$userId]);
    }
    if ($method!=='POST') {throw new SupportError('POST required.',405);}
    if (in_array($action,['remember','revoke-device','revoke-other-devices'],true)) {
        if (!$platformId) {throw new SupportError('Sign in to SiteCritter to manage remembered devices.',403);}
        $limits->take('support-device-security:'.$userId,10,900);
    }
    if ($action==='revoke-device') {
        $selector=support_string($input,'device');
        $devices->revokeOwned($userId,$selector,support_string($input,'password'));
        if (str_starts_with($device,$selector.'.')) {header('Set-Cookie: '.DeviceSessions::CLEAR_COOKIE);}
        support_reply(['revoked'=>true]);
    }
    if ($action==='revoke-other-devices') {
        $count=$devices->revokeOthers($userId,$device,support_string($input,'password'));
        support_reply(['revoked_count'=>$count]);
    }
    if ($action==='remember') {
        if (getenv('SUPPORT_TRUSTED_DEVICES_ENABLED')!=='1') {throw new SupportError('Remembered devices are not enabled.',503);}
        if (!$platformId) {throw new SupportError('Sign in again to remember a device.',401);}
        $token=$devices->enroll($userId,$workspace,support_string($input,'password'));
        setcookie('__Secure-sc-support',$token,['expires'=>time()+2592000,'path'=>'/support-api.php','secure'=>true,'httponly'=>true,'samesite'=>'Strict']);
        support_reply(['remembered'=>true,'absolute_days'=>30,'idle_days'=>7]);
    }
    if ($action==='logout-device') {
        $devices->revoke($device);
        setcookie('__Secure-sc-support','',['expires'=>1,'path'=>'/support-api.php','secure'=>true,'httponly'=>true,'samesite'=>'Strict']);
        support_reply(['revoked'=>true,'note'=>'The platform login remains separate.']);
    }
    if ($action==='send' || $action==='note') {
        $limits->take('agent-send:'.$workspace.':'.$userId,60);
        support_reply($desk->send($workspace,support_int($input,'conversation'),$actor,
            support_string($input,'client_id'),support_string($input,'body'),$action==='note'));
    }
    if ($action==='public-transcript') {
        if ($platformId<1) {throw new SupportError('Sign in to SiteCritter to download a conversation.',403);}
        $limits->take('agent-transcript:'.$workspace.':'.$userId,10);
        support_reply($desk->publicTranscript($workspace,support_int($input,'conversation'),$actor));
    }
    if ($action==='batch-update') {
        $limits->take('agent-batch:'.$workspace.':'.$userId,30);
        $tickets=$input['tickets']??null;
        if (!is_array($tickets)) {throw new SupportError('Choose the tickets to update.');}
        $status=support_string($input,'status');$assignment=$input['assignment']??null;
        $keepAssignment=$assignment==='keep';
        $assigned=$keepAssignment||$assignment==='unassigned'?null:support_int($input,'assignment');
        support_reply($desk->updateBatch($workspace,$actor,$tickets,$status==='keep'?null:$status,$assigned,$keepAssignment));
    }
    if ($action==='update') {
        $assigned=isset($input['assigned'])?support_int($input,'assigned'):null;
        support_reply($desk->update($workspace,support_int($input,'conversation'),$actor,
            support_int($input,'version'),support_string($input,'status'),$assigned));
    }
    if ($action==='read') {
        $desk->markRead($workspace,support_int($input,'conversation'),$actor,support_int($input,'message'));
        support_reply(['read'=>true]);
    }
    throw new SupportError('Unknown support action.',404);
} catch (SupportError $e) {
    if ($e->status===429) {header('Retry-After: 60');}
    support_reply(['error'=>$e->getMessage()],$e->status);
} catch (JsonException) {
    support_reply(['error'=>'Invalid JSON.'],400);
} catch (Throwable $e) {
    // Avoid SQL details, message contents or credentials in responses and logs.
    error_log('Support request failed: '.$e::class);
    support_reply(['error'=>SupportError::unavailableMessage($method ?? '', $action ?? '')],503);
}
