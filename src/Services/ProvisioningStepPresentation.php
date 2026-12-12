<?php

declare(strict_types=1);

namespace App\Services;

/** Fixed staff-facing guidance for saved provisioning evidence. */
final class ProvisioningStepPresentation
{
    /** @return array{string,string,string} */
    public static function describe(mixed $key, mixed $status): array
    {
        [$stepLabel, $nextCheck] = match ($key) {
            'lifecycle.mark_provisioning' => ['Start service setup', 'Check the saved service and billing status.'],
            'filesystem.ensure_site_structure' => ['Prepare website storage', 'Ask an operator to check website storage availability and permissions.'],
            'website.ensure_baseline_content' => ['Prepare website metadata', 'Check whether this service has its expected website record.'],
            'filesystem.ensure_backup_directory' => ['Prepare backup storage', 'Ask an operator to check backup storage availability and permissions.'],
            'runtime.ensure_active' => ['Prepare website runtime', 'Ask an operator to check whether the website runtime is available.'],
            'native.runtime_ready_held' => ['Prepare isolated runtime', 'Check the isolated runtime with an operator. This step does not publish the website.'],
            'filesystem.ensure_mail_storage' => ['Prepare mail storage', 'Ask an operator to check mail storage availability and permissions.'],
            'events.record_email_service_provisioned' => ['Record mail service setup', 'Check the saved email service and its activity history.'],
            'lifecycle.mark_active' => ['Record service activation', 'Check the saved service status before taking further action.'],
            default => ['Other provisioning step', 'Ask an operator to review this step.'],
        };
        $stepStatus = match ($status) {
            'running' => 'Running',
            'completed' => 'Completed',
            'failed' => 'Failed',
            default => 'Unknown',
        };
        return [$stepLabel, $nextCheck, $stepStatus];
    }
}
