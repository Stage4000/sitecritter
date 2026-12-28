<?php
declare(strict_types=1);
namespace App\SupportDesk;
final class SupportError extends \RuntimeException
{
    public function __construct(string $message, public readonly int $status = 400)
    { parent::__construct($message); }

    /** @psalm-api Called by the standalone public/support-api.php HTTP entry point. */
    public static function unavailableMessage(string $method, string $action): string
    {
        if ($method === 'GET') {
            // Only the initial workspace lookup precedes any editable conversation.
            // A later read can fail while a reply is being drafted.
            return $action === 'workspaces'
                ? 'Support could not load. Reload the page to try again. If this continues, ask your administrator to check Support setup.'
                : 'Support could not load this update. Try again in a moment.';
        }

        return in_array($action, ['remember', 'revoke-device', 'revoke-other-devices'], true)
            ? 'Device change could not be confirmed. Refresh your device list before trying again.'
            : 'Request could not be confirmed. Retry using the same operation ID.';
    }
}
