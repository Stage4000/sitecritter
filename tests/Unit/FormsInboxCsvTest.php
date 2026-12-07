<?php

declare(strict_types=1);

use App\Services\FormsInboxCsv;

$row = ['id'=>18, 'created_at'=>'2026-12-05 11:22:33', 'page_title'=>'Contact, "help"',
    'submitted_name'=>"\u{00A0}=1+2", 'submitted_email'=>'synthetic@example.test', 'submitted_phone'=>'+1 555 0100',
    'submitted_message'=>"First line\r\nSecond line\0", 'internal_recipient'=>'hidden@example.test'];

return [
    'Forms CSV quotes multiline text and treats spreadsheet metacharacters as text' => static function () use ($row): void {
        $stream = fopen('php://memory', 'w+');
        fwrite($stream, FormsInboxCsv::render([$row]));
        rewind($stream);
        $heading = fgetcsv($stream, escape: '');
        $cells = fgetcsv($stream, escape: '');
        fclose($stream);
        test_assert_same(['Message ID', 'Received (as saved)', 'Page', 'Name', 'Email', 'Phone', 'Message'], $heading);
        test_assert_same(['18','2026-12-05 11:22:33','Contact, "help"', "'\u{00A0}=1+2",
            'synthetic@example.test', "'+1 555 0100", "First line\nSecond line"], $cells);
    },
    'Forms CSV refuses both row and byte overflow without returning a truncated file' => static function () use ($row): void {
        foreach ([array_fill(0, 101, $row), [$row, array_replace($row, ['submitted_message'=>str_repeat('x', 524288)])]] as $case) {
            try {
                FormsInboxCsv::render($case);
                throw new RuntimeException('Expected the whole export to be refused.');
            } catch (LengthException) {
                // The caller cannot accidentally deliver a prefix.
            }
        }
    },
];
