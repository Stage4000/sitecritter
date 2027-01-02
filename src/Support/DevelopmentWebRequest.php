<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Correlate a single authorized request with a private development audit.
 * No client-supplied path, version marker or request identifier is read.
 */
final class DevelopmentWebRequest
{
    private const FILES = [
        'public/index.php',
        'bootstrap/app.php',
        'src/Application.php',
        'src/Controllers/AdminOperatorAlertsController.php',
        'src/Support/DevelopmentWebRequest.php',
    ];

    /** @return array{receipt:?string,observed:string}|null */
    public static function capture(mixed $url): ?array
    {
        if (!in_array($url, ['https://test.sitecritter.com', 'https://test.sitecritter.com/'], true)) {
            return null;
        }

        $now = time();
        $receipt = null;
        try {
            $receipt = self::receipt($now);
        } catch (\Throwable) {
            // Optional release evidence must never interrupt alert triage.
        }
        return ['receipt' => $receipt, 'observed' => gmdate('Y-m-d\TH:i:s\Z', $now)];
    }

    private static function receipt(int $now): ?string
    {
        // Use the compiled location. Resolving "current" again could silently
        // follow a release switch that the web process has not picked up.
        $root = dirname(__DIR__, 2);
        $included = get_included_files();
        $fields = ['sitecritter-web-v1', (string) $now, $root];
        foreach (self::FILES as $relative) {
            $path = $root . '/' . $relative;
            if (!in_array($path, $included, true)) {
                return null;
            }
            clearstatcache(true, $path);
            $info = @lstat($path);
            if ($info === false || ($info['mode'] & 0170000) !== 0100000 || $info['ino'] <= 0) {
                return null;
            }
            $fields[] = $relative;
            $fields[] = (string) $info['dev'];
            $fields[] = (string) $info['ino'];
        }
        return 'w1.' . $now . '.' . hash('sha256', implode("\0", $fields));
    }
}
