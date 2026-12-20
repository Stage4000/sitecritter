<?php

declare(strict_types=1);

namespace App\Services;

use LengthException;
use RuntimeException;

final class FormsInboxCsv
{
    public const MAX_MESSAGES = 100;
    private const MAX_BYTES = 524288;
    private const COLUMNS = ['id', 'created_at', 'page_title', 'submitted_name', 'submitted_email', 'submitted_phone', 'submitted_message'];

    /** @param list<array<string, mixed>> $messages */
    public static function render(array $messages): string
    {
        if (count($messages) > self::MAX_MESSAGES) {
            throw new LengthException('Too many messages for one download.');
        }
        $stream = fopen('php://memory', 'w+');
        if ($stream === false) { throw new RuntimeException('Download unavailable.'); }
        try {
            $headings = ['Message ID', 'Received (as saved)', 'Page', 'Name', 'Email', 'Phone', 'Message'];
            $columns = self::COLUMNS;
            // Keep existing exports stable for sites without a choice answer.
            foreach ($messages as $message) {
                if (isset($message['choice_answer'])) {
                    $headings = [...$headings, 'Question', 'Answer'];
                    $columns = [...$columns, 'choice_question', 'choice_answer'];
                    break;
                }
            }
            self::write($stream, $headings);
            foreach ($messages as $message) {
                $fields = [];
                foreach ($columns as $column) {
                    if (!array_key_exists($column, $message)) {
                        throw new RuntimeException('Download unavailable.');
                    }
                    $fields[] = self::cell($message[$column]);
                }
                self::write($stream, $fields);
            }
            rewind($stream);
            $csv = stream_get_contents($stream);
            if ($csv === false) { throw new RuntimeException('Download unavailable.'); }
            return $csv;
        } finally {
            fclose($stream);
        }
    }

    /**
     * @param resource $stream
     * @param list<string> $fields
     */
    private static function write($stream, array $fields): void
    {
        if (fputcsv($stream, $fields, ',', '"', '', "\r\n") === false) {
            throw new RuntimeException('Download unavailable.');
        }
        $bytes = ftell($stream);
        if ($bytes === false) { throw new RuntimeException('Download unavailable.'); }
        if ($bytes > self::MAX_BYTES) { throw new LengthException('Download is too large.'); }
    }

    private static function cell(mixed $value): string
    {
        if (!is_string($value) && !is_int($value) && $value !== null) {
            throw new RuntimeException('Download unavailable.');
        }
        $text = (string) $value;
        if (!mb_check_encoding($text, 'UTF-8')) { throw new RuntimeException('Download unavailable.'); }
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $text) ?? '';
        // In spreadsheets, even a formula preceded by whitespace can be interpreted.
        return preg_match('/\A(?:[\p{Z}\p{Cc}\p{Cf}]*[=+\-@]|[\t\r\n])/u', $text) === 1 ? "'" . $text : $text;
    }
}
