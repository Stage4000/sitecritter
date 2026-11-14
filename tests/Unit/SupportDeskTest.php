<?php
declare(strict_types=1);
return [
    'support lifecycle and tenant/session isolation' => static function (): void {
        // Standalone suite also runs without the full application bootstrap.
        require dirname(__DIR__).'/SupportDesk/run.php';
    },
];
