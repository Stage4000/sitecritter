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
        string $attachment = '',
    ): array {
        return $this->request($access, $password, null, [
            'folder' => $folder, 'view' => $view, 'before' => $before, 'uid' => $uid, 'validity' => $validity,
            'search' => $search['term'], 'field' => $search['field'],
            'fileContext' => $uid > 0 ? $access->downloadContext() : '', 'attachment' => $attachment,
        ]);
    }

    /** @return array<string,mixed> */
    public function organize(
        WebmailAccess $access,
        #[\SensitiveParameter] string $password,
        string $action,
        int $uid,
        int $validity,
        string $folder,
        ?string $destination,
    ): array {
        if (!$access->canOrganize) throw new RuntimeException('Mailbox actions unavailable.');
        return $this->request($access, $password, '--organize', [
            'action' => $action, 'uid' => $uid, 'validity' => $validity,
            'folder' => $folder, 'destination' => $destination,
        ]);
    }

    /**
     * @param list<string> $copies
     * @return array<string,mixed>
     */
    public function saveDraft(
        WebmailAccess $access,
        #[\SensitiveParameter] string $password,
        #[\SensitiveParameter] string $to,
        #[\SensitiveParameter] array $copies,
        #[\SensitiveParameter] string $subject,
        #[\SensitiveParameter] string $body,
    ): array {
        if (!$access->canSaveDraft) throw new RuntimeException('Mailbox drafts unavailable.');
        return $this->request($access, $password, '--save-draft', [
            'to' => $to, 'cc' => $copies, 'subject' => $subject, 'body' => $body,
        ]);
    }

    /**
     * @param '--organize'|'--save-draft'|null $mode
     * @param array<string,int|string|list<string>|null> $data
     * @return array<string,mixed>
     */
    private function request(
        WebmailAccess $access,
        #[\SensitiveParameter] string $password,
        ?string $mode,
        #[\SensitiveParameter] array $data,
    ): array {
        $input = json_encode([
            'host' => $access->host, 'address' => $access->address, 'password' => $password,
        ] + $data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (strlen($input) > ($mode === '--save-draft' ? 262144 : 4096) || !function_exists('proc_open')) {
            throw new RuntimeException('Mailbox reader unavailable.');
        }
        $command = ['/usr/bin/python3', '-I', '-B', $this->helper];
        if ($mode !== null) $command[] = $mode;
        $process = @proc_open($command,
            [['pipe', 'r'], ['pipe', 'w'], ['file', '/dev/null', 'a']], $pipes, '/', [], ['bypass_shell' => true]);
        if (!is_resource($process)) {
            throw new RuntimeException('Mailbox reader unavailable.');
        }
        $closed = false;
        try {
            // A UTF-8 message can exceed one pipe buffer. The helper reads
            // to EOF under its own hard deadline before issuing an IMAP call.
            $written = 0;
            while ($written < strlen($input)) {
                $count = @fwrite($pipes[0], substr($input, $written, 16384));
                if ($count === false || $count === 0) throw new RuntimeException('Mailbox request incomplete.');
                $written += $count;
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
