<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/** Fixed local helper. No shell, environment credentials, inherited stderr or message files. */
final readonly class WebmailReader
{
    public function __construct(private string $helper = __DIR__ . '/../../bin/webmail-read.py') {}

    /**
     * @param array{term:string,field:'both'|'sender'|'subject'} $search
     * @return array<string,mixed>
     */
    public function read(
        WebmailAccess $access,
        #[\SensitiveParameter] string $password,
        string $view,
        int $before,
        int $uid,
        int $validity,
        #[\SensitiveParameter] array $search,
        string $folder = '',
    ): array {
        $input = json_encode([
            'host' => $access->host, 'address' => $access->address, 'password' => $password,
            'folder' => $folder, 'view' => $view, 'before' => $before, 'uid' => $uid, 'validity' => $validity,
            'search' => $search['term'], 'field' => $search['field'],
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (strlen($input) > 4096 || !function_exists('proc_open')) {
            throw new RuntimeException('Mailbox reader unavailable.');
        }
        $process = @proc_open(['/usr/bin/python3', '-I', '-B', $this->helper],
            [['pipe', 'r'], ['pipe', 'w'], ['file', '/dev/null', 'a']], $pipes, '/', [], ['bypass_shell' => true]);
        if (!is_resource($process)) {
            throw new RuntimeException('Mailbox reader unavailable.');
        }
        $closed = false;
        try {
            if (@fwrite($pipes[0], $input) !== strlen($input)) {
                throw new RuntimeException('Mailbox request incomplete.');
            }
            fclose($pipes[0]);
            $output = '';
            $deadline = hrtime(true) + 10_000_000_000;
            stream_set_blocking($pipes[1], false);
            do {
                $chunk = fread($pipes[1], 16384);
                if (!is_string($chunk) || strlen($output) + strlen($chunk) > 524288 || hrtime(true) >= $deadline) {
                    throw new RuntimeException('Mailbox response incomplete.');
                }
                $output .= $chunk;
                if ($chunk === '') {
                    usleep(10000);
                }
            } while (!feof($pipes[1]));
            fclose($pipes[1]);
            $exit = proc_close($process);
            $closed = true;
            if ($exit !== 0) {
                throw new RuntimeException('Mailbox reader unavailable.');
            }
        } finally {
            foreach ($pipes as $pipe) {
                if (is_resource($pipe)) fclose($pipe);
            }
            if (!$closed) {
                proc_terminate($process, 9);
                proc_close($process);
            }
        }
        /** @var mixed $reply */
        $reply = json_decode($output, true, 12, JSON_THROW_ON_ERROR);
        if (!is_array($reply) || !isset($reply['state']) || !is_string($reply['state'])) {
            throw new RuntimeException('Invalid mailbox response.');
        }
        /** @var array<string,mixed> $reply */
        return $reply;
    }
}
