<?php

declare(strict_types=1);

use App\Services\StripeService;

return [
    'stripe checkout session payload includes invoice metadata and price data' => static function (): void {
        test_assert_true(class_exists(StripeService::class), 'StripeService class is missing.');

        $captured = [];
        $service = new StripeService(
            'sk_test_123',
            'whsec_123',
            static function (string $method, string $url, array $headers, string $body) use (&$captured): array {
                $captured = compact('method', 'url', 'headers', 'body');

                return [
                    'status' => 200,
                    'body' => json_encode([
                        'id' => 'cs_test_123', 'object'=>'checkout.session', 'mode'=>'payment', 'status'=>'open',
                        'payment_status'=>'unpaid', 'metadata'=>['invoice_id'=>'55','customer_id'=>'22'],
                        'amount_total'=>1999, 'currency'=>'usd',
                        'url' => 'https://checkout.stripe.com/c/pay/cs_test_123',
                    ], JSON_THROW_ON_ERROR),
                ];
            }
        );

        $session = $service->createCheckoutSession(
            invoiceId: 55,
            customerId: 22,
            currency: 'USD',
            amountMinorUnits: 1999,
            successUrl: 'https://panel.example.test/dashboard?billing=success',
            cancelUrl: 'https://panel.example.test/dashboard?billing=cancelled'
        );

        test_assert_same('cs_test_123', $session['id']);
        test_assert_true(str_contains($captured['url'], '/checkout/sessions'));
        test_assert_true(str_contains($captured['body'], 'metadata%5Binvoice_id%5D=55'));
        test_assert_true(str_contains($captured['body'], 'line_items%5B0%5D%5Bprice_data%5D%5Bunit_amount%5D=1999'));
    },
    'Checkout refuses a creation response not bound to the exact unpaid invoice' => static function (): void {
        $valid = [
            'id'=>'cs_test_readback','object'=>'checkout.session','mode'=>'payment','status'=>'open','payment_status'=>'unpaid',
            'metadata'=>['invoice_id'=>'91','customer_id'=>'7'],'currency'=>'usd','amount_total'=>4925,
            'url'=>'https://checkout.stripe.com/c/pay/cs_test_readback',
        ];
        $mutations = [
            ['amount_total'=>4926], ['amount_total'=>'4925'], ['currency'=>'eur'],
            ['metadata'=>['invoice_id'=>'92','customer_id'=>'7']], ['metadata'=>['invoice_id'=>'91','customer_id'=>'8']],
            ['metadata'=>['customer_id'=>'7']], ['id'=>'not-a-session-id'], ['object'=>'payment_intent'],
            ['mode'=>'subscription'], ['status'=>'complete'], ['payment_status'=>'paid'],
        ];
        $create = static function (array $response): array {
            $stripe = new StripeService('sk_test_Fixture', '', static fn (): array =>
                ['status'=>200,'body'=>json_encode($response,JSON_THROW_ON_ERROR)]);
            return $stripe->createCheckoutSession(91,7,'USD',4925,'https://fixture.invalid/ok','https://fixture.invalid/cancel');
        };
        foreach ($mutations as $replace) {
            test_assert_throws(static fn ()=>$create(array_replace($valid,$replace)),RuntimeException::class,'does not match');
        }
        test_assert_same(['id'=>$valid['id'],'url'=>$valid['url']],$create($valid));
    },
    'stripe webhook signature verification accepts valid signatures' => static function (): void {
        test_assert_true(class_exists(StripeService::class), 'StripeService class is missing.');

        $service = new StripeService('sk_test_123', 'whsec_test');
        $payload = json_encode([
            'type' => 'checkout.session.completed',
            'data' => [
                'object' => [
                    'id' => 'cs_test_123',
                    'metadata' => ['invoice_id' => '101'],
                ],
            ],
        ], JSON_THROW_ON_ERROR);

        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp . '.' . $payload, 'whsec_test');
        $header = 't=' . $timestamp . ',v1=' . $signature;

        test_assert_true($service->verifySignature($payload, $header));

        $event = $service->verifyAndParseWebhook($payload, $header);
        test_assert_same('checkout.session.completed', $event['type']);
        test_assert_same(101, $service->extractInvoiceIdFromEvent($event));
        test_assert_same('cs_test_123', $service->extractSessionReferenceFromEvent($event));
    },
    'stripe webhook verification rejects invalid signatures' => static function (): void {
        test_assert_true(class_exists(StripeService::class), 'StripeService class is missing.');

        $service = new StripeService('sk_test_123', 'whsec_test');
        $payload = '{"type":"checkout.session.completed"}';
        $header = 't=' . time() . ',v1=invalid';

        test_assert_true(!$service->verifySignature($payload, $header));
        test_assert_throws(
            static fn (): array => $service->verifyAndParseWebhook($payload, $header),
            RuntimeException::class,
            'Invalid Stripe webhook signature'
        );
    },
    'stripe amount conversion returns integer minor units' => static function (): void {
        test_assert_true(class_exists(StripeService::class), 'StripeService class is missing.');

        $service = new StripeService('sk_test_123', 'whsec_test');

        test_assert_same(1900, $service->toMinorUnits('19'));
        test_assert_same(1999, $service->toMinorUnits('19.99'));
        test_assert_same(1250, $service->toMinorUnits(12.5));
    },
    'Exact USD cents preserve boundaries and never round partial cents' => static function(): void {
        $service = new StripeService('', '');
        foreach ([['0.01', 1], ['0.1', 10], ['0.50', 50], ['1', 100], ['19.99', 1999],
            ['999999.99', 99_999_999], [12.5, 1250], [19, 1900]] as [$amount, $expected]) {
            test_assert_same($expected, $service->toMinorUnits($amount, 'uSd'));
        }
        foreach (['', '0', '0.00', '-0', '-1', '+1', ' 1', '1 ', '01', '.50', '1.', '1,000.00',
            '1e2', '1.001', '19.999', '1000000', '99999999999999999999999', "1\0", 'NaN', 'INF',
            INF, -INF, NAN, 0.1 + 0.2, PHP_FLOAT_MAX] as $amount) {
            test_assert_throws(static fn() => $service->toMinorUnits($amount), RuntimeException::class);
        }
    },
    'Unsupported currency and out of range integer amounts fail before synthetic HTTP dispatch' => static function(): void {
        $requests = 0;
        $service = new StripeService('synthetic-key', '', static function(string $method,string $url,array $headers,string $body) use (&$requests): array {
            $requests++;
            parse_str($body, $sent);
            return ['status'=>200,'body'=>json_encode([
                'id'=>'cs_synthetic','object'=>'checkout.session','mode'=>'payment','status'=>'open','payment_status'=>'unpaid',
                'metadata'=>$sent['metadata'],'amount_total'=>(int)$sent['line_items'][0]['price_data']['unit_amount'],'currency'=>'usd',
                'url'=>'https://fixture.invalid/checkout',
            ],JSON_THROW_ON_ERROR)];
        });
        foreach (['JPY', 'EUR', 'KWD', 'ISK', 'UGX', 'XXX', '', ' USD', 'USD ', "USD\0"] as $currency) {
            test_assert_throws(static fn() => $service->toMinorUnits('19.99', $currency), RuntimeException::class, 'USD');
            test_assert_throws(static fn() => $service->createCheckoutSession(1, 1, $currency, 1999, 'https://fixture.invalid/ok', 'https://fixture.invalid/cancel'), RuntimeException::class, 'USD');
        }
        foreach ([0, -1, 100_000_000, PHP_INT_MAX] as $amount) {
            test_assert_throws(static fn() => $service->createCheckoutSession(1, 1, 'USD', $amount, 'https://fixture.invalid/ok', 'https://fixture.invalid/cancel'), RuntimeException::class);
        }
        test_assert_same(0, $requests);
        foreach ([1, 99_999_999] as $amount) {
            $service->createCheckoutSession(1, 1, 'USD', $amount, 'https://fixture.invalid/ok', 'https://fixture.invalid/cancel');
        }
        test_assert_same(2, $requests);
    },
];
