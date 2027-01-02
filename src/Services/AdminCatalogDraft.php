<?php

declare(strict_types=1);

namespace App\Services;

/** Request-only recovery of known catalog fields. Never writes session or browser storage. */
final class AdminCatalogDraft
{
    public const TEMPLATE_JSON_BYTES = 262144;

    /** @param array<mixed> $input
     * @return array{kind:string,planId:?int,values:array<string,string>,errors:array<string,string>,omitted:list<string>,message:string,paused:bool}
     */
    public static function capture(string $kind, array $input, ?int $planId = null): array
    {
        $fields = self::fields($kind);
        $values = $errors = $omitted = [];
        foreach ($fields as $field => [$limit, $label]) {
            if (!array_key_exists($field, $input)) { continue; }
            $value = $input[$field];
            if (!is_string($value) || preg_match('//u', $value) !== 1
                || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value) === 1) {
                $errors[$field] = $label . ' must be plain text without control characters; that field was not retained.';
                $omitted[] = $field;
            } elseif (strlen($value) > $limit) {
                $errors[$field] = $label . ' exceeds ' . number_format($limit) . ' bytes and was not retained. Reduce it before saving.';
                $omitted[] = $field;
            } else {
                $values[$field] = $value;
            }
        }
        $required = match ($kind) {
            'create_product' => ['service_type','product_name','plan_name','storage_gb','email_accounts'],
            'edit_product' => ['product_name','plan_name','price','edit_version'],
            default => ['name','category','template_pages_json'],
        };
        foreach ($required as $field) {
            if (!isset($errors[$field]) && trim($values[$field] ?? '') === '') {
                $errors[$field] = $fields[$field][1] . ' is required.';
            }
        }
        if ($kind === 'edit_product' && !array_key_exists('description', $input)) {
            $errors['description'] = 'The description field was missing. Check it before saving.';
        }
        foreach (['storage_gb', 'email_accounts'] as $field) {
            if (!isset($values[$field]) || isset($errors[$field])) {
                continue;
            }
            try {
                if ($field === 'storage_gb') {
                    CatalogQuota::storage($values[$field]);
                } elseif (($values['service_type'] ?? null) === 'email_service') {
                    RecurringPrice::seats($values[$field]);
                } else {
                    CatalogQuota::includedMail($values[$field]);
                }
            } catch (\RuntimeException $error) {
                $errors[$field] = $error->getMessage();
            }
        }
        foreach (['builder_enabled','free_website_signup','is_active'] as $field) {
            if (isset($values[$field]) && !in_array($values[$field], ['', '0', '1'], true)) {
                $errors[$field] = $fields[$field][1] . ' must use its checkbox.';
            }
        }
        return ['kind'=>$kind, 'planId'=>$planId, 'values'=>$values, 'errors'=>$errors, 'omitted'=>$omitted,
            'message'=>'', 'paused'=>false];
    }

    /** @return array<string,array{int,string}> */
    private static function fields(string $kind): array
    {
        return match ($kind) {
            'create_product' => [
                'service_type'=>[32,'Service type'], 'product_name'=>[255,'Product name'],
                'description'=>[2000,'Description'], 'plan_name'=>[255,'Plan name'],
                'price_monthly'=>[32,'Monthly price'], 'billing_unit_amount'=>[32,'Unit price'],
                'storage_gb'=>[10,'Storage'], 'email_accounts'=>[10,'Email accounts'],
                'builder_enabled'=>[1,'Builder selection'], 'free_website_signup'=>[1,'Free website selection'], 'currency'=>[3,'Currency'],
            ],
            'edit_product' => [
                'product_name'=>[255,'Product name'], 'description'=>[2000,'Description'],
                'plan_name'=>[255,'Plan name'], 'price'=>[32,'Price'], 'edit_version'=>[64,'Saved version'],
            ],
            'create_template' => [
                'name'=>[255,'Template name'], 'category'=>[255,'Category'], 'description'=>[2000,'Description'],
                'accent_color'=>[7,'Accent color'], 'is_active'=>[1,'Active selection'],
                'template_pages_json'=>[self::TEMPLATE_JSON_BYTES,'Template pages JSON'],
            ],
            default => throw new \LogicException('Unknown catalog draft kind.'),
        };
    }

    /** Body fields only: URL query parameters never become mutation or recovery input.
     * @return array<string,mixed>
     */
    public static function body(\App\Http\Request $request, string $kind): array
    {
        $input = [];
        foreach (array_keys(self::fields($kind)) as $field) {
            $value = $request->bodyInput($field);
            if ($value !== null) { $input[$field] = $value; }
        }
        return $input;
    }

    /** Existing services remain the business-rule authority. Unknown failures are never rendered verbatim. */
    public static function validationMessage(string $message): ?string
    {
        return in_array($message, [
            'Billing currently supports USD prices only.',
            'Price must be an exact nonnegative USD decimal with at most two decimal places.',
            'Price must be an exact nonnegative USD decimal within the catalog storage range.',
            'Invoice amount must be between 1 and 99999999 USD cents.',
            'Choose a valid number of inboxes.',
            'The total exceeds the supported invoice amount.',
            'Choose a supported service type.',
            'Website hosting uses a monthly plan price.',
            'Free signup requires a $0.00 USD website hosting plan.',
            'This plan has billing terms that cannot be edited here.',
            'Create a separate paid plan instead of changing a free website plan.',
            'Enter valid product and plan details within the stated limits.',
            'Template name and category are required.',
            'Provide at least one template page definition.',
            'Template pages JSON is invalid.',
            'Each template page must include title and content.',
        ], true) ? $message : null;
    }

    /** @param array<mixed> $draft */
    public static function value(array $draft, string $key, string $default = ''): string
    {
        $value = $draft['values'][$key] ?? $default;
        return is_string($value) ? $value : $default;
    }

    /** A rejected number stays editable as text rather than being silently emptied by the browser. */
    public static function numberType(string $value): string
    {
        return $value === '' || preg_match('/\A[0-9]+(?:\.[0-9]+)?\z/D', $value) === 1 ? 'number' : 'text';
    }
}
