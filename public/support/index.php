<?php
declare(strict_types=1);

// The appliance selects index.php for directory requests. This public shell
// contains no session data; every support API call authorizes independently.
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
readfile(__DIR__ . '/index.html');
