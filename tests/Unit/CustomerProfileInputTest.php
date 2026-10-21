<?php
declare(strict_types=1);
use App\Services\CustomerProfileInput;

return [
    'Profile input retains only bounded noncredential name fields' => static function(): void {
        $input = CustomerProfileInput::fromArray(['full_name' => ' Alice <b>Owner</b> ', 'company_name' => ' Société & Co ',
            'password' => 'PRIVATE', 'email' => 'evil@example.invalid', 'customer_id' => 999]);
        test_assert_same(['full_name' => 'Alice <b>Owner</b>', 'company_name' => 'Société & Co'], $input->values);
        test_assert_same([], $input->errors);
        test_assert_same(false, str_contains(serialize($input), 'PRIVATE'));
    },
    'Profile names accept Unicode character boundary and reject malformed oversized control and structured values' => static function(): void {
        $value = str_repeat('界', 255);
        test_assert_same([], CustomerProfileInput::fromArray(['full_name' => $value, 'company_name' => 'Business'])->errors);
        foreach (['', str_repeat('a', 256), str_repeat('x', 1021), "bad\x00name", "bad\nname", "\xff", ['nested']] as $bad) {
            $input = CustomerProfileInput::fromArray(['full_name' => $bad, 'company_name' => 'Business']);
            test_assert_true(isset($input->errors['full_name']));
            test_assert_true(strlen($input->values['full_name']) <= 1020);
            test_assert_same('Business', $input->values['company_name']);
        }
    },
];
