<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class ApiClientTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['manatee_test_http_requests'] = [];
        $GLOBALS['manatee_test_logs'] = [];
        $GLOBALS['manatee_test_http_response'] = [
            'status' => 200,
            'body' => json_encode([
                'id' => 'pay_123',
                'address' => 'tb1qexample',
                'amount_sats' => 85000,
                'fiat_amount' => '51.00',
                'fiat_currency' => 'EUR',
                'exchange_rate' => '60000',
                'exchange_rate_timestamp' => '2026-06-17T12:00:00Z',
                'pricing_source' => 'static',
                'status' => 'pending',
                'expires_at' => '2026-06-17T12:00:00Z',
            ], JSON_THROW_ON_ERROR),
        ];
    }

    public function testCreatePaymentUsesCurrentBtcPaymentsEndpointAndPayload(): void
    {
        $client = new Manatee_API_Client('https://api.example.test/', 'api-secret', new Manatee_Logger(true));

        $result = $client->create_payment_intent([
            'fiat_amount' => '51.00',
            'fiat_currency' => 'EUR',
            'webhook_url' => 'https://shop.example.test/wp-json/manatee/v1/webhook',
            'reference' => 'woocommerce_order_42',
        ], 'idem-42');

        self::assertSame('pay_123', $result['id']);
        self::assertCount(1, $GLOBALS['manatee_test_http_requests']);

        $request = $GLOBALS['manatee_test_http_requests'][0];
        self::assertSame('POST', $request['method']);
        self::assertSame('https://api.example.test/v1/btc/payments', $request['url']);
        self::assertSame(0, $request['args']['redirection']);
        self::assertSame('Bearer api-secret', $request['args']['headers']['Authorization']);
        self::assertSame('idem-42', $request['args']['headers']['Idempotency-Key']);
        $payload = json_decode($request['args']['body'], true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('51.00', $payload['fiat_amount']);
        self::assertSame('EUR', $payload['fiat_currency']);
        self::assertArrayNotHasKey('amount_sats', $payload);
    }

    public function testGetPaymentUsesCurrentBtcPaymentsEndpoint(): void
    {
        $client = new Manatee_API_Client('https://api.example.test', 'api-secret', new Manatee_Logger(true));

        $client->get_payment_intent('pay_123');

        self::assertSame('GET', $GLOBALS['manatee_test_http_requests'][0]['method']);
        self::assertSame('https://api.example.test/v1/btc/payments/pay_123', $GLOBALS['manatee_test_http_requests'][0]['url']);
    }

    public function testBchPaymentOperationsUseBchRoutes(): void
    {
        $GLOBALS['manatee_test_http_response']['body'] = json_encode([
            'id' => 'pay_bch_123',
            'asset' => 'bch',
            'network' => 'testnet',
            'address' => 'bchtest:qexample',
            'amount_sats' => 85000,
        ], JSON_THROW_ON_ERROR);
        $client = new Manatee_API_Client('https://api.example.test', 'api-secret', new Manatee_Logger(true));

        $client->create_payment_intent(['fiat_amount' => '51.00', 'fiat_currency' => 'EUR'], 'idem-bch', 'bch');
        $client->get_payment_intent('pay_bch_123', 'bch');
        $client->cancel_payment_intent('pay_bch_123', 'bch');

        self::assertSame('https://api.example.test/v1/bch/payments', $GLOBALS['manatee_test_http_requests'][0]['url']);
        self::assertSame('https://api.example.test/v1/bch/payments/pay_bch_123', $GLOBALS['manatee_test_http_requests'][1]['url']);
        self::assertSame('https://api.example.test/v1/bch/payments/pay_bch_123/cancel', $GLOBALS['manatee_test_http_requests'][2]['url']);
    }

    public function testBchCreateRejectsResponseWithoutAssetScope(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('did not include an asset');

        (new Manatee_API_Client('https://api.example.test', 'api-secret', new Manatee_Logger(true)))
            ->create_payment_intent(['amount_sats' => 10000], 'idem-bch', 'bch');
    }

    public function testXmrPaymentOperationsUseXmrRoutesAndAtomicAmounts(): void
    {
        $GLOBALS['manatee_test_http_response']['body'] = json_encode([
            'id' => 'pay_xmr_123',
            'asset' => 'xmr',
            'network' => 'stagenet',
            'address' => '5AmoneroAddress',
            'amount_atomic' => '9007199254740993',
            'atomic_unit' => 'piconero',
        ], JSON_THROW_ON_ERROR);
        $client = new Manatee_API_Client('https://api.example.test', 'api-secret', new Manatee_Logger(true));

        $result = $client->create_payment_intent(['fiat_amount' => '51.00', 'fiat_currency' => 'EUR'], 'idem-xmr', 'xmr');
        $client->get_payment_intent('pay_xmr_123', 'xmr');
        $client->cancel_payment_intent('pay_xmr_123', 'xmr');

        self::assertSame('9007199254740993', $result['amount_atomic']);
        self::assertSame('https://api.example.test/v1/xmr/payments', $GLOBALS['manatee_test_http_requests'][0]['url']);
        self::assertSame('https://api.example.test/v1/xmr/payments/pay_xmr_123', $GLOBALS['manatee_test_http_requests'][1]['url']);
        self::assertSame('https://api.example.test/v1/xmr/payments/pay_xmr_123/cancel', $GLOBALS['manatee_test_http_requests'][2]['url']);
    }

    public function testXmrWalletStatusUsesItsReadinessEndpoint(): void
    {
        $GLOBALS['manatee_test_http_response']['body'] = '{"asset":"xmr","network":"stagenet","configured":true,"ready":true}';
        $status = (new Manatee_API_Client('https://api.example.test', 'api-secret', new Manatee_Logger(true)))->get_xmr_receive_wallet_status();

        self::assertTrue($status['configured']);
        self::assertTrue($status['ready']);
        self::assertSame('https://api.example.test/v1/xmr/receive-wallet-status', $GLOBALS['manatee_test_http_requests'][0]['url']);
    }

    public function testBchCreateRejectsResponseWithoutNetworkScope(): void
    {
        $GLOBALS['manatee_test_http_response']['body'] = json_encode([
            'id' => 'pay_bch_123',
            'asset' => 'bch',
            'address' => 'bchtest:qexample',
            'amount_sats' => 85000,
        ], JSON_THROW_ON_ERROR);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('did not include a network');

        (new Manatee_API_Client('https://api.example.test', 'api-secret', new Manatee_Logger(true)))
            ->create_payment_intent(['amount_sats' => 10000], 'idem-bch', 'bch');
    }

    public function testRequestsRejectNonHttpApiBaseUrlBeforeTransport(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('base URL is empty');

        try {
            (new Manatee_API_Client('ftp://api.example.test', 'api-secret', new Manatee_Logger(true)))
                ->get_usage();
        } finally {
            self::assertSame([], $GLOBALS['manatee_test_http_requests']);
        }
    }

    public function testHttpApiBaseUrlIsRejectedBeforeSendingCredentials(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('requires HTTPS');

        try {
            new Manatee_API_Client('http://host.docker.internal:8080', 'api-secret', new Manatee_Logger(true));
        } finally {
            self::assertSame([], $GLOBALS['manatee_test_http_requests']);
        }
    }

    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
    #[\PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
    public function testLocalHttpRequiresExplicitOptInAndTestMode(): void
    {
        define('MANATEE_ALLOW_INSECURE_LOCAL_API', true);
        $GLOBALS['manatee_test_options']['woocommerce_manatee_bitcoin_settings'] = ['environment_mode' => 'test'];

        $client = new Manatee_API_Client('http://host.docker.internal:8080', 'local-key', new Manatee_Logger(true));
        $client->get_usage();
        self::assertSame('http://host.docker.internal:8080/v1/usage', $GLOBALS['manatee_test_http_requests'][0]['url']);
        self::assertSame(0, $GLOBALS['manatee_test_http_requests'][0]['args']['redirection']);

        try {
            new Manatee_API_Client('http://api.example.test', 'local-key', new Manatee_Logger(true));
            self::fail('Public HTTP must remain disabled.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('requires HTTPS', $exception->getMessage());
        }

        $GLOBALS['manatee_test_options']['woocommerce_manatee_bitcoin_settings'] = ['environment_mode' => 'live'];
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('requires HTTPS');
        new Manatee_API_Client('http://host.docker.internal:8080', 'live-key', new Manatee_Logger(true));
    }

    public function testPaymentOperationsRejectUnsupportedAsset(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new Manatee_API_Client('https://api.example.test', 'api-secret', new Manatee_Logger(true)))
            ->get_payment_intent('pay_123', 'eth');
    }

    public function testConnectionUsesUsageEndpoint(): void
    {
        $GLOBALS['manatee_test_http_response'] = [
            'status' => 200,
            'body' => '{"usage":{"payments_created":0}}',
        ];

        $client = new Manatee_API_Client('https://api.example.test', 'api-secret', new Manatee_Logger(true));

        $client->test_connection();

        self::assertSame('GET', $GLOBALS['manatee_test_http_requests'][0]['method']);
        self::assertSame('https://api.example.test/v1/usage', $GLOBALS['manatee_test_http_requests'][0]['url']);
        self::assertSame('Bearer api-secret', $GLOBALS['manatee_test_http_requests'][0]['args']['headers']['Authorization']);
    }

    public function testCreatePaymentRejectsIncompleteApiResponse(): void
    {
        $GLOBALS['manatee_test_http_response'] = [
            'status' => 200,
            'body' => '{"id":"pay_123"}',
        ];

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('payment id, address, or amount');

        (new Manatee_API_Client('https://api.example.test', 'api-secret', new Manatee_Logger(true)))
            ->create_payment_intent(['amount_sats' => 10000], 'idem-42');
    }

    public function testCreatePaymentRejectsNegativeAmountFromApi(): void
    {
        $GLOBALS['manatee_test_http_response'] = [
            'status' => 200,
            'body' => '{"id":"pay_123","address":"tb1qexample","amount_sats":-85000}',
        ];

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('payment id, address, or amount');

        (new Manatee_API_Client('https://api.example.test', 'api-secret', new Manatee_Logger(true)))
            ->create_payment_intent(['amount_sats' => 10000], 'idem-42');
    }

    public function testHttpErrorsLogOnlyRedactedBodyPreview(): void
    {
        $GLOBALS['manatee_test_http_response'] = [
            'status' => 500,
            'body' => 'Authorization: Bearer secret-token ' . str_repeat('a', 600),
        ];

        try {
            (new Manatee_API_Client('https://api.example.test', 'api-secret', new Manatee_Logger(true)))
                ->create_payment_intent(['amount_sats' => 10000], 'idem-42');
        } catch (RuntimeException) {
            // Expected.
        }

        $context = $GLOBALS['manatee_test_logs'][0]['context']['context'];
        self::assertSame('/v1/btc/payments', $context['endpoint_path']);
        self::assertSame(500, $context['status_code']);
        self::assertStringContainsString('Bearer ***', $context['body_preview']);
        self::assertLessThanOrEqual(500, strlen($context['body_preview']));
    }

    public function testPlanLimitResponseThrowsStructuredException(): void
    {
        $GLOBALS['manatee_test_http_response'] = [
            'status' => 402,
            'body' => json_encode([
                'error' => 'plan_limit_exceeded',
                'limit' => 'active_webhooks',
                'plan' => 'beta',
                'current' => 3,
                'allowed' => 3,
                'message' => 'Server-provided detail is not exposed.',
            ], JSON_THROW_ON_ERROR),
        ];

        try {
            (new Manatee_API_Client('https://api.example.test', 'api-secret', new Manatee_Logger(true)))
                ->create_payment_intent(['amount_sats' => 10000], 'idem-42');
            self::fail('Expected a structured API exception.');
        } catch (Manatee_API_Exception $exception) {
            self::assertSame(402, $exception->get_status_code());
            self::assertSame('plan_limit_exceeded', $exception->get_error_code());
            self::assertSame('active_webhooks', $exception->get_limit());
            self::assertSame(3, $exception->get_current());
            self::assertSame(3, $exception->get_allowed());
            self::assertTrue($exception->is_active_webhook_limit());
            self::assertStringNotContainsString('Server-provided detail', $exception->getMessage());
        }
    }
}
