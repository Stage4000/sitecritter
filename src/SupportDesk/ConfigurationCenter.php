<?php
declare(strict_types=1);

namespace App\SupportDesk;

use PDO;
use Throwable;

/**
 * Native forms and enhanced requests share this protocol. The HTTP adapter owns
 * platform authentication, CSRF and origin verification; every operation below
 * independently rechecks assigned manager authority through Settings.
 */
final class ConfigurationCenter
{
    private Settings $settings;
    private ConfigurationForms $forms;

    /** @param array<string,mixed> $session */
    public function __construct(PDO $db, array &$session, ?callable $clock = null)
    {
        $this->settings = new Settings($db);
        $this->forms = new ConfigurationForms($session, $clock);
    }

    /** @return array<string,mixed> */
    public function load(int $user): array
    {
        $detail = $this->settings->assignedDetail($user);
        return $this->view($user, $detail, 'Current assigned settings are shown.');
    }

    /** @param array<string,mixed> $detail
     * @param array<string,string> $values
     * @return array<string,mixed>
     */
    private function view(int $user, array $detail, string $notice, bool $error = false,
        array $values = [], ?string $reuse = null, ?string $requireReview = null): array
    {
        $workspace = (int)$detail['workspace']['id'];
        $version = (int)$detail['workspace']['version'];
        $bindings = $this->forms->bindings($user, $workspace, $version, $reuse);
        if ($requireReview !== null && isset($bindings[$requireReview])) {
            $token = (string)$bindings[$requireReview]['token'];
            $this->forms->block($token);
            $bindings[$requireReview]['blocked'] = true;
        }
        return [
            'available' => true,
            'user_id' => $user,
            'detail' => $detail,
            'forms' => $bindings,
            'pending' => $this->forms->pending(),
            'notice' => $notice,
            'error' => $error,
            'values' => $values,
        ];
    }

    /** @return array<string,mixed> */
    public static function unavailable(string $notice, bool $error = true): array
    {
        return [
            'available' => false,
            'user_id' => 0,
            'detail' => null,
            'forms' => [],
            'pending' => null,
            'notice' => $notice,
            'error' => $error,
            'values' => [],
        ];
    }

    /** @param array<string,mixed> $input */
    private static function text(array $input, string $key, int $limit = 2048): string
    {
        $value = $input[$key] ?? '';
        if (!is_string($value) || strlen($value) > $limit || !preg_match('//u', $value)) {
            throw new SupportError('Check the configuration form values.');
        }
        return $value;
    }

    /** @param array<string,mixed> $input */
    private static function integer(array $input, string $key): int
    {
        $value = $input[$key] ?? '';
        if (!is_string($value) || !preg_match('/\A[0-9]{1,15}\z/D', $value)) {
            throw new SupportError('This configuration form is incomplete. Reload current settings.', 409);
        }
        return (int)$value;
    }

    /** @param array<string,mixed> $input */
    private static function checkbox(array $input, string $key): bool
    {
        $value = $input[$key] ?? '0';
        if (!is_string($value) || !in_array($value, ['0', '1'], true)) {
            throw new SupportError('Choose the configuration checkbox value.');
        }
        return $value === '1';
    }

    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    private static function operationData(string $action, array $input): array
    {
        return match ($action) {
            'workspace' => [
                'name' => self::text($input, 'name'),
                'enabled' => self::checkbox($input, 'enabled'),
                'recovery_days' => self::integer($input, 'recovery_days'),
            ],
            'member' => [
                'user' => self::integer($input, 'member'),
                'role' => self::text($input, 'role', 20),
                'active' => self::checkbox($input, 'active'),
            ],
            'site' => [
                'site' => self::integer($input, 'site'),
                'name' => self::text($input, 'site_name'),
                'origin' => self::text($input, 'origin'),
                'color' => self::text($input, 'color', 40),
                'enabled' => self::checkbox($input, 'site_enabled'),
            ],
            'revoke-visitors' => ['site' => self::integer($input, 'site')],
            default => throw new SupportError('Unknown assigned configuration action.', 404),
        };
    }

    /**
     * Return only editable display fields. In particular password, CSRF and
     * envelope values can never be echoed as retained user input.
     * @param array<string,mixed> $input
     * @return array<string,string>
     */
    private static function safeValues(array $input, string $action): array
    {
        $keys = match ($action) {
            'workspace' => ['name', 'enabled', 'recovery_days'],
            'member' => ['member', 'role', 'active'],
            'site' => ['site', 'site_name', 'origin', 'color', 'site_enabled'],
            'revoke-visitors' => ['site'],
            default => [],
        };
        $values = ['action' => $action];
        foreach ($keys as $key) {
            $value = $input[$key] ?? '';
            $values[$key] = is_string($value) && preg_match('//u', $value)
                ? substr($value, 0, 2048) : '';
        }
        return $values;
    }

    /** @param array<string,mixed> $input
     * @return array{status:int,model:array<string,mixed>}
     */
    public function submit(int $user, array $input): array
    {
        $action = '';
        $token = '';
        $validBinding = false;
        $scopeChecked = false;
        $began = false;
        $wasUncertain = false;
        $values = [];
        $detail = null;
        try {
            if (self::integer($input, 'account') !== $user) {
                return ['status' => 401, 'model' => self::unavailable('Account changed. Reload Support configuration before continuing.')];
            }
            $action = self::text($input, 'action', 30);
            if (!in_array($action, ConfigurationForms::ACTIONS, true)) {
                throw new SupportError('Unknown assigned configuration action.', 404);
            }
            $values = self::safeValues($input, $action);
            $workspace = self::integer($input, 'workspace');
            $version = self::integer($input, 'version');
            $token = self::text($input, 'form_token', 64);

            // Live authority is checked even for local retry/review operations.
            $detail = $this->settings->assignedDetail($user, $workspace);
            $scopeChecked = true;
            $record = $this->forms->bound($user, $workspace, $version, $action, $token);
            $validBinding = true;
            $wasUncertain = (bool)$record['uncertain'];
            $intent = self::text($input, 'intent', 20);
            if ($intent === 'resume') {
                $target = isset($input['target']) ? self::integer($input,'target') : (int)$record['target'];
                if ($action === 'member') {
                    $choices = array_merge($detail['members'],$detail['candidates']);
                    if (!in_array($target,array_map(static fn(array $row): int => (int)$row['id'],$choices),true)) {
                        throw new SupportError('That team selection is unavailable.',404);
                    }
                } elseif (in_array($action,['site','revoke-visitors'],true)) {
                    $ids = array_map(static fn(array $row): int => (int)$row['id'],$detail['sites']);
                    if (!in_array($target,$ids,true) && !($action === 'site' && $target === 0)) {
                        throw new SupportError('That widget selection is unavailable.',404);
                    }
                }
                $this->forms->uncertain($token,$target);
                return ['status'=>200,'model'=>$this->view(
                    $user,$detail,
                    ($record['hash'] ?? '') === ''
                        ? 'Original save inputs were not recorded. Review saved settings before starting a new change.'
                        : 'A previous save was not confirmed in this browser. Retry its original inputs or review saved settings.',
                    true,[],$token
                )];
            }
            if ($intent === 'review') {
                if (!self::checkbox($input, 'reviewed')) {
                    throw new SupportError('Confirm that you reviewed the saved values before keeping these edits.', 422);
                }
                if (self::integer($input, 'review_version') !== (int)$detail['workspace']['version']) {
                    throw new SupportError('Saved settings changed again. Review the updated saved values first.', 409);
                }
                $replacement = $this->forms->review(
                    $token, $user, $workspace, (int)$detail['workspace']['version']
                );
                return ['status' => 200, 'model' => $this->view(
                    $user, $detail,
                    'Saved settings reviewed. Your edits are kept. Enter your password and Save to apply them.',
                    false, $values, (string)$replacement['token']
                )];
            }
            if ($intent !== 'save') {
                throw new SupportError('Choose Save or review the current settings.');
            }
            if (in_array($action, ['workspace', 'site', 'revoke-visitors'], true)
                && !self::checkbox($input, 'confirmed')) {
                throw new SupportError('Confirm the effect of this change before saving.', 422);
            }
            $data = self::operationData($action, $input);
            $hash = $this->settings->requestFingerprint($action, $workspace, $version, $data);
            $target = (int)($data['site'] ?? $data['user'] ?? 0);
            $wasUncertain = $this->forms->begin($token, $hash, $target);
            $began = true;
            $password = self::text($input, 'password', 1024);
            $result = $this->settings->changeAssigned(
                $user, $password, $this->forms->operation($token),
                $action, $workspace, $version, $data
            );
            $this->forms->confirmed($token);
            try {
                $current = $this->settings->assignedDetail($user);
            } catch (SupportError) {
                return ['status' => 200, 'model' => self::unavailable(
                    'Change saved. Your manager access or assigned workspace has changed.', false
                )];
            }
            $view = $this->view($user,$current,'Change saved. Current assigned settings are shown.');
            if (isset($result['site_id'])) { $view['selection'] = ['site'=>(int)$result['site_id']]; }
            elseif ($action === 'member') { $view['selection'] = ['member'=>(int)$data['user']]; }
            return ['status'=>200,'model'=>$view];
        } catch (SupportError $error) {
            if (!$scopeChecked) {
                return ['status'=>$error->status,'model'=>self::unavailable($error->getMessage())];
            }
            $stale = $error->status === 409 && str_starts_with($error->getMessage(), 'Settings changed.');
            if ($began) {
                $this->forms->failed($token, $error->status, $wasUncertain, $stale);
            }
            try {
                $current = $this->settings->assignedDetail($user);
                if ($detail !== null && (int)$detail['workspace']['id'] !== (int)$current['workspace']['id']) {
                    return ['status' => 403, 'model' => self::unavailable('Your assigned support workspace changed. Reload configuration.')];
                }
                // An expired or stale form needs explicit saved-state review.
                $requireReview = $error->status === 409 && $this->forms->pending() === null
                    && in_array($action, ConfigurationForms::ACTIONS, true) ? $action : null;
                return ['status' => $error->status, 'model' => $this->view(
                    $user, $current, $error->getMessage(), true,
                    $values, $validBinding ? $token : null, $requireReview
                )];
            } catch (SupportError $scopeError) {
                return ['status' => $scopeError->status, 'model' => self::unavailable($scopeError->getMessage())];
            }
        } catch (Throwable $error) {
            if ($began) {
                $this->forms->failed($token, 503, $wasUncertain, false);
            }
            error_log('Support configuration request failed: '.$error::class);
            $notice = 'Save could not be confirmed. It may already be saved. Retry the original inputs or review saved settings before another change.';
            try {
                $current = $this->settings->assignedDetail($user);
                return ['status' => 503, 'model' => $this->view(
                    $user, $current, $notice, true, $values, $validBinding ? $token : null
                )];
            } catch (Throwable) {
                return ['status' => 503, 'model' => self::unavailable($notice)];
            }
        }
    }
}
