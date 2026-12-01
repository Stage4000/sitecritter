<?php

declare(strict_types=1);

function e(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$app = new class {
    public function config(string $key): string { return 'Synthetic'; }
    public function auth(): self { return $this; }
    public function inCustomerSupport(): bool { return false; }
};
$authUser = null;
$content = '<p>Synthetic page</p>';
$flashes = [
    ['type' => 'success', 'message' => 'Saved.'],
    ['type' => 'warning', 'message' => 'Check this.'],
    ['type' => 'danger', 'message' => 'Try again.'],
    ['type' => 'info', 'message' => 'Details.'],
    ['type' => '" onclick="synthetic', 'message' => '<script>synthetic()</script>'],
];
ob_start();
require $argv[1] ?? __DIR__ . '/../../views/layouts/app.php';
$html = (string) ob_get_clean();

$expected = [
    ['success', 'status', 'Success', 'Saved.'],
    ['warning', 'alert', 'Attention', 'Check this.'],
    ['danger', 'alert', 'Error', 'Try again.'],
    ['info', 'status', 'Notice', 'Details.'],
    ['info', 'status', 'Notice', '&lt;script&gt;synthetic()&lt;/script&gt;'],
];
foreach ($expected as [$style, $role, $label, $body]) {
    $pattern = '/class="alert site-notice site-notice--' . $style . '" role="' . $role
        . '">\s*<strong>' . $label . ':<\/strong> ' . preg_quote($body, '/') . '/';
    if (!preg_match($pattern, $html)) {
        throw new RuntimeException('Incorrect notice rendering: ' . $style);
    }
}
if (str_contains($html, 'onclick=') || str_contains($html, '<script>synthetic()') ||
    !str_contains($html, '/assets/app.css?v=notices-1')) {
    throw new RuntimeException('Unexpected markup or cache version in shared layout');
}
echo "Five notice cases passed (including checked escaping and fallback).\n";
