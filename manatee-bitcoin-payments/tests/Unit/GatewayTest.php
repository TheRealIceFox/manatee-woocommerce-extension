<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class GatewayTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $GLOBALS['manatee_test_http_requests'] = [];
        $GLOBALS['manatee_test_http_response'] = [
            'status' => 200,
            'body' => '{}',
        ];
        $GLOBALS['manatee_test_options'] = [];
        $GLOBALS['manatee_test_orders'] = [];
        $GLOBALS['manatee_test_logs'] = [];
        $GLOBALS['manatee_test_notices'] = [];
        $GLOBALS['manatee_test_transients'] = [];
        $GLOBALS['manatee_test_stock_reductions'] = [];
        $GLOBALS['manatee_test_cart_emptied'] = false;
        $GLOBALS['manatee_test_timezone'] = new DateTimeZone('UTC');
        $_POST = [];
    }

    public function testProcessPaymentShowsCapacityNoticeForConcurrentPaymentLimit(): void
    {
        $GLOBALS['manatee_test_options']['woocommerce_manatee_bitcoin_settings'] = [
            'api_base_url' => 'https://api.example.test',
            'api_key' => 'api-secret',
            'confirmations_required' => '2',
            'payment_expiry_minutes' => '30',
            'webhook_url_override' => '',
        ];
        $GLOBALS['manatee_test_http_response'] = [
            'status' => 402,
            'body' => json_encode([
                'error' => 'plan_limit_exceeded',
                'limit' => 'active_webhooks',
                'plan' => 'beta',
                'current' => 3,
                'allowed' => 3,
            ], JSON_THROW_ON_ERROR),
        ];
        $order = new WC_Order(42, 'pending', false, '51.00', 'EUR', 'order-key');
        $GLOBALS['manatee_test_orders'][42] = $order;

        Manatee_Admin_Usage_Overview::cache('https://api.example.test', 'api-secret', ['stale' => true]);
        $result = (new Manatee_Bitcoin_Gateway())->process_payment(42);

        self::assertSame([
            'result' => 'failure',
            'message' => 'Payment processor is busy at the moment. Try again later or contact the shop admin if this persists.',
        ], $result);
        self::assertSame([
            [
                'message' => 'Payment processor is busy at the moment. Try again later or contact the shop admin if this persists.',
                'type' => 'error',
            ],
        ], $GLOBALS['manatee_test_notices']);
        self::assertSame([], $GLOBALS['manatee_test_transients']);
        self::assertSame('pending', $order->get_status());
        self::assertSame([], $GLOBALS['manatee_test_stock_reductions']);
        self::assertFalse($GLOBALS['manatee_test_cart_emptied']);
        self::assertCount(1, $GLOBALS['manatee_test_http_requests']);
        self::assertCount(1, $order->get_notes());
        self::assertStringContainsString('3 of 3 active', $order->get_notes()[0]);
        self::assertStringContainsString('confirmed, expired, or cancelled payments release a slot', $order->get_notes()[0]);
    }

    public function testCheckoutGroupsBitcoinAndBitcoinCashUnderOneGateway(): void
    {
        $GLOBALS['manatee_test_options']['woocommerce_manatee_bitcoin_settings'] = [
            'enable_btc' => 'yes',
            'enable_bch' => 'yes',
        ];
        $gateway = new Manatee_Bitcoin_Gateway();

        ob_start();
        $gateway->payment_fields();
        $html = (string) ob_get_clean();

        self::assertSame('Pay with crypto', $gateway->title);
        self::assertStringContainsString('Choose a cryptocurrency', $html);
        self::assertStringContainsString('Bitcoin', $html);
        self::assertStringContainsString('Bitcoin Cash', $html);
        self::assertSame(1, substr_count($html, 'name="manatee_asset" value="btc"'));
        self::assertSame(1, substr_count($html, 'name="manatee_asset" value="bch"'));
    }

    public function testCheckoutOffersXmrOnlyForReadyStagenetWallet(): void
    {
        $GLOBALS['manatee_test_options']['woocommerce_manatee_bitcoin_settings'] = [
            'enable_btc' => 'no',
            'enable_bch' => 'no',
            'enable_xmr' => 'yes',
            'environment_mode' => 'test',
            'api_base_url' => 'https://api.example.test',
            'api_key' => 'api-secret',
        ];
        $GLOBALS['manatee_test_http_response'] = [
            'status' => 200,
            'body' => '{"asset":"xmr","network":"stagenet","configured":true,"ready":true}',
        ];
        $gateway = new Manatee_Bitcoin_Gateway();

        ob_start();
        $gateway->payment_fields();
        $html = (string) ob_get_clean();

        self::assertStringContainsString('Monero', $gateway->description);
        self::assertStringContainsString('Monero', $html);
        self::assertSame(1, substr_count($html, 'name="manatee_asset" value="xmr"'));
        self::assertStringNotContainsString('name="manatee_asset" value="btc"', $html);
        self::assertStringNotContainsString('name="manatee_asset" value="bch"', $html);
        self::assertSame('https://api.example.test/v1/xmr/receive-wallet-status', $GLOBALS['manatee_test_http_requests'][0]['url']);

        $GLOBALS['manatee_test_transients'] = [];
        $GLOBALS['manatee_test_http_requests'] = [];
        $GLOBALS['manatee_test_http_response']['body'] = '{"asset":"xmr","network":"stagenet","configured":false,"ready":false}';
        ob_start();
        $gateway = new Manatee_Bitcoin_Gateway();
        $gateway->payment_fields();
        $unreadyHtml = (string) ob_get_clean();
        self::assertStringNotContainsString('name="manatee_asset" value="xmr"', $unreadyHtml);
    }

    public function testTestModeOffersAllAssetsWithTheSharedTestKey(): void
    {
        $GLOBALS['manatee_test_options']['woocommerce_manatee_bitcoin_settings'] = [
            'enable_btc' => 'yes',
            'enable_bch' => 'yes',
            'enable_xmr' => 'yes',
            'environment_mode' => 'test',
            'api_base_url' => 'https://api.example.test',
            'api_key' => 'testnet-api-secret',
        ];
        $GLOBALS['manatee_test_http_response'] = [
            'status' => 200,
            'body' => '{"asset":"xmr","network":"stagenet","configured":true,"ready":true}',
        ];

        $gateway = new Manatee_Bitcoin_Gateway();

        self::assertSame(['btc', 'bch', 'xmr'], $gateway->get_enabled_assets());
        self::assertSame(
            'Bearer testnet-api-secret',
            $GLOBALS['manatee_test_http_requests'][0]['args']['headers']['Authorization']
        );
    }

    public function testLiveModeOffersXmrForReadyMainnetWallet(): void
    {
        $GLOBALS['manatee_test_options']['woocommerce_manatee_bitcoin_settings'] = [
            'enable_btc' => 'yes',
            'enable_bch' => 'yes',
            'enable_xmr' => 'yes',
            'environment_mode' => 'live',
            'api_base_url' => 'https://api.example.test',
            'api_key' => 'api-secret',
        ];

        $GLOBALS['manatee_test_http_response'] = [
            'status' => 200,
            'body' => '{"asset":"xmr","network":"mainnet","configured":true,"ready":true}',
        ];

        $gateway = new Manatee_Bitcoin_Gateway();
        self::assertSame(['btc', 'bch', 'xmr'], $gateway->get_enabled_assets());
        self::assertSame('https://api.example.test/v1/xmr/receive-wallet-status', $GLOBALS['manatee_test_http_requests'][0]['url']);
    }

    public function testLiveModeRejectsStagenetXmrWallet(): void
    {
        $GLOBALS['manatee_test_options']['woocommerce_manatee_bitcoin_settings'] = [
            'enable_btc' => 'yes',
            'enable_bch' => 'yes',
            'enable_xmr' => 'yes',
            'environment_mode' => 'live',
            'api_base_url' => 'https://api.example.test',
            'api_key' => 'api-secret',
        ];
        $GLOBALS['manatee_test_http_response'] = [
            'status' => 200,
            'body' => '{"asset":"xmr","network":"stagenet","configured":true,"ready":true}',
        ];

        self::assertSame(['btc', 'bch'], (new Manatee_Bitcoin_Gateway())->get_enabled_assets());
    }

    public function testTestModeAcceptsReadyLocalRegtestWallet(): void
    {
        $GLOBALS['manatee_test_options']['woocommerce_manatee_bitcoin_settings'] = [
            'enable_btc' => 'no',
            'enable_bch' => 'no',
            'enable_xmr' => 'yes',
            'environment_mode' => 'test',
            'api_base_url' => 'https://api.example.test',
            'api_key' => 'api-secret',
        ];
        $GLOBALS['manatee_test_http_response'] = [
            'status' => 200,
            'body' => '{"asset":"xmr","network":"regtest","configured":true,"ready":true}',
        ];

        $gateway = new Manatee_Bitcoin_Gateway();
        self::assertSame([ 'xmr' ], $gateway->get_enabled_assets());
    }

    public function testTestModeAcceptsReadyLocalRegtestWalletWithSharedApiKey(): void
    {
        $GLOBALS['manatee_test_options']['woocommerce_manatee_bitcoin_settings'] = [
            'enable_btc' => 'yes',
            'enable_bch' => 'yes',
            'enable_xmr' => 'yes',
            'environment_mode' => 'test',
            'api_base_url' => 'https://api.example.test',
            'api_key' => 'shared-regtest-secret',
        ];
        $GLOBALS['manatee_test_http_response'] = [
            'status' => 200,
            'body' => '{"asset":"xmr","network":"regtest","configured":true,"ready":true}',
        ];

        $gateway = new Manatee_Bitcoin_Gateway();

        self::assertSame(['btc', 'bch', 'xmr'], $gateway->get_enabled_assets());
        self::assertSame(
            'Bearer shared-regtest-secret',
            $GLOBALS['manatee_test_http_requests'][0]['args']['headers']['Authorization']
        );
    }

    public function testXmrCheckoutCreatesAtomicPaymentAndRendersMoneroInstructions(): void
    {
        $GLOBALS['manatee_test_options']['woocommerce_manatee_bitcoin_settings'] = [
            'api_base_url' => 'https://api.example.test',
            'api_key' => 'testnet-api-secret',
            'enable_btc' => 'no',
            'enable_bch' => 'no',
            'enable_xmr' => 'yes',
            'environment_mode' => 'test',
            'xmr_confirmations_required' => '12',
        ];
        $GLOBALS['manatee_test_http_response'] = [
            'status' => 200,
            'body' => '{"asset":"xmr","network":"stagenet","configured":true,"ready":true}',
        ];
        $gateway = new Manatee_Bitcoin_Gateway();
        self::assertSame(['xmr'], $gateway->get_enabled_assets()); // Caches the readiness response before payment creation.

        $GLOBALS['manatee_test_http_response']['body'] = json_encode([
            'id' => 'pay_xmr_123',
            'asset' => 'xmr',
            'network' => 'stagenet',
            'address' => '5AmoneroAddress',
            'amount_atomic' => '9007199254740993',
            'atomic_unit' => 'piconero',
            'status' => 'pending',
            'expires_at' => '2026-08-18T12:00:00Z',
        ], JSON_THROW_ON_ERROR);
        $_POST['manatee_asset'] = 'xmr';
        $order = new WC_Order(186, 'pending', false, '51.00', 'EUR', 'xmr-order-key');
        $GLOBALS['manatee_test_orders'][186] = $order;

        $result = $gateway->process_payment(186);
        self::assertSame('success', $result['result']);
        self::assertSame('https://api.example.test/v1/xmr/payments', $GLOBALS['manatee_test_http_requests'][1]['url']);
        self::assertSame('Bearer testnet-api-secret', $GLOBALS['manatee_test_http_requests'][1]['args']['headers']['Authorization']);
        self::assertSame('9007199254740993', $order->get_meta(Manatee_Order_Meta::AMOUNT_ATOMIC, true));
        $payload = json_decode($GLOBALS['manatee_test_http_requests'][1]['args']['body'], true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(12, $payload['required_confirmations']);

        $method = new ReflectionMethod(Manatee_Bitcoin_Gateway::class, 'render_payment_instructions');
        $method->setAccessible(true);
        ob_start();
        $method->invoke($gateway, 186);
        $html = (string) ob_get_clean();
        self::assertStringContainsString('9,007,199,254,740,993 piconero (9007.199254740993 XMR)', $html);
        self::assertStringContainsString('href="monero:5AmoneroAddress?tx_amount=9007.199254740993"', $html);
        self::assertStringNotContainsString('sats', $html);
    }

    public function testLegacyBitcoinCheckoutCopyBecomesAssetNeutralWhenBchIsEnabled(): void
    {
        $GLOBALS['manatee_test_options']['woocommerce_manatee_bitcoin_settings'] = [
            'enable_btc' => 'yes',
            'enable_bch' => 'yes',
            'title' => 'Bitcoin',
            'description' => 'Pay securely with Bitcoin.',
        ];

        $gateway = new Manatee_Bitcoin_Gateway();

        self::assertSame('Pay with crypto', $gateway->title);
        self::assertSame('Choose Bitcoin or Bitcoin Cash.', $gateway->description);
    }

    public function testLegacyBitcoinCheckoutCopyIsPreservedForBtcOnlyStore(): void
    {
        $GLOBALS['manatee_test_options']['woocommerce_manatee_bitcoin_settings'] = [
            'enable_btc' => 'yes',
            'enable_bch' => 'no',
            'title' => 'Bitcoin',
            'description' => 'Pay securely with Bitcoin.',
        ];

        $gateway = new Manatee_Bitcoin_Gateway();

        self::assertSame('Bitcoin', $gateway->title);
        self::assertSame('Pay securely with Bitcoin.', $gateway->description);
    }

    public function testBchPayloadUsesAssetSpecificConfirmations(): void
    {
        $GLOBALS['manatee_test_options']['woocommerce_manatee_bitcoin_settings'] = [
            'bch_confirmations_required' => '4',
            'payment_expiry_minutes' => '30',
        ];
        $gateway = new Manatee_Bitcoin_Gateway();
        $method = new ReflectionMethod(Manatee_Bitcoin_Gateway::class, 'build_payment_payload');
        $method->setAccessible(true);

        $payload = $method->invoke($gateway, new WC_Order(), 'bch');

        self::assertSame(4, $payload['required_confirmations']);
    }

    public function testXmrSettingsExplainEnvironmentWalletRequirement(): void
    {
        $gateway = new Manatee_Bitcoin_Gateway();
        self::assertStringContainsString('configured, synchronized view-only receive wallet', $gateway->form_fields['enable_xmr']['description']);
        self::assertStringContainsString('Live mode uses XMR Mainnet', $gateway->form_fields['enable_xmr']['description']);
        self::assertStringContainsString('BTC/BCH Testnet4 with XMR Stagenet', $gateway->form_fields['connection_section']['description']);
        self::assertStringContainsString('Stagenet, local Regtest, and Mainnet', $gateway->form_fields['xmr_confirmations_required']['description']);
        self::assertSame('Environment API Key', $gateway->form_fields['api_key']['title']);
        self::assertSame('Environment Webhook Secret', $gateway->form_fields['webhook_secret']['title']);
        self::assertArrayNotHasKey('xmr_api_key', $gateway->form_fields);
        self::assertArrayNotHasKey('xmr_webhook_secret', $gateway->form_fields);
        self::assertArrayNotHasKey('stagenet', $gateway->form_fields['environment_mode']['options']);
        self::assertSame(10, $gateway->form_fields['xmr_confirmations_required']['custom_attributes']['min']);
        self::assertSame(60, $gateway->form_fields['xmr_confirmations_required']['custom_attributes']['max']);
    }

    public function testUsageOverviewShowsRemainingQuotaAndActiveWebhooksFromCache(): void
    {
        $GLOBALS['manatee_test_options']['woocommerce_manatee_bitcoin_settings'] = [
            'api_base_url' => 'https://api.example.test',
            'api_key' => 'api-secret',
        ];
        $GLOBALS['manatee_test_http_response'] = [
            'status' => 200,
            'body' => json_encode([
                'plan' => 'beta',
                'plan_usage' => ['payments_confirmed' => 7],
                'limits' => [
                    'payments_confirmed_monthly' => 25,
                    'max_active_webhooks' => 3,
                ],
                'networks' => ['mainnet' => [], 'testnet' => []],
                'active_payments_with_webhook' => ['mainnet' => 2, 'testnet' => 1],
            ], JSON_THROW_ON_ERROR),
        ];
        $gateway = new Manatee_Bitcoin_Gateway();
        $field = ['description' => 'Cached briefly.'];

        $html = $gateway->generate_manatee_usage_overview_html('usage_overview', $field);
        $gateway->generate_manatee_usage_overview_html('usage_overview', $field);

        self::assertStringContainsString('Mainnet confirmed payments remaining', $html);
        self::assertStringContainsString('<strong>18</strong>', $html);
        self::assertStringContainsString('<strong>2 / 3</strong>', $html);
        self::assertStringContainsString('<strong>1 / 3</strong>', $html);
        self::assertCount(1, $GLOBALS['manatee_test_http_requests']);
    }

    public function testConnectionActionsSubmitGatewaySettingsBeforeTesting(): void
    {
        $gateway = new Manatee_Bitcoin_Gateway();
        $connectionHtml = $gateway->generate_manatee_connection_test_html('connection_test', [
            'title' => 'Connection Test',
            'description' => 'Save and test.',
        ]);
        $usageHtml = $gateway->generate_manatee_usage_overview_html('usage_overview', [
            'description' => 'Cached briefly.',
        ]);

        foreach ([$connectionHtml, $usageHtml] as $html) {
            self::assertStringContainsString('type="submit"', $html);
            self::assertStringContainsString('name="manatee_test_connection_after_save"', $html);
            self::assertStringNotContainsString('admin-post.php?action=manatee_test_connection', $html);
        }
        self::assertStringContainsString('<input type="hidden" name="save" value="1" />', $usageHtml);
    }

    public function testBothAssetTogglesExplainReceiveWalletRequirement(): void
    {
        $gateway = new Manatee_Bitcoin_Gateway();

        self::assertSame(
            'Enable this only after configuring a BTC receive wallet for the selected API key network in Manatee.',
            $gateway->form_fields['enable_btc']['description']
        );
        self::assertSame(
            'Enable this only after configuring a BCH receive wallet for the selected API key network in Manatee.',
            $gateway->form_fields['enable_bch']['description']
        );
    }

    public function testConnectionTestMarkerIsOnlyAcceptedForExplicitAction(): void
    {
        $gateway = new Manatee_Bitcoin_Gateway();
        $method = new ReflectionMethod(Manatee_Bitcoin_Gateway::class, 'should_test_connection_after_save');
        $method->setAccessible(true);

        self::assertFalse($method->invoke($gateway));

        $_POST[Manatee_Admin_Actions::SAVE_AND_TEST_FIELD] = '0';
        self::assertFalse($method->invoke($gateway));

        $_POST[Manatee_Admin_Actions::SAVE_AND_TEST_FIELD] = '1';
        self::assertTrue($method->invoke($gateway));
    }

    public function testProcessPaymentCreatesBchPaymentAndStoresScope(): void
    {
        $GLOBALS['manatee_test_options']['woocommerce_manatee_bitcoin_settings'] = [
            'api_base_url' => 'https://api.example.test',
            'api_key' => 'api-secret',
            'enable_btc' => 'yes',
            'enable_bch' => 'yes',
            'bch_confirmations_required' => '3',
        ];
        $GLOBALS['manatee_test_http_response'] = [
            'status' => 200,
            'body' => json_encode([
                'id' => 'pay_bch_123',
                'asset' => 'bch',
                'network' => 'testnet',
                'address' => 'bchtest:qexample',
                'amount_sats' => 125000,
                'status' => 'pending',
            ], JSON_THROW_ON_ERROR),
        ];
        $_POST['manatee_asset'] = 'bch';
        $order = new WC_Order(42, 'pending', false, '51.00', 'EUR', 'order-key');
        $GLOBALS['manatee_test_orders'][42] = $order;

        $result = (new Manatee_Bitcoin_Gateway())->process_payment(42);

        self::assertSame('success', $result['result']);
        self::assertSame('https://api.example.test/v1/bch/payments', $GLOBALS['manatee_test_http_requests'][0]['url']);
        self::assertSame(
            'manatee_wc_order_42_bch_' . substr(hash('sha256', 'order-key'), 0, 32),
            $GLOBALS['manatee_test_http_requests'][0]['args']['headers']['Idempotency-Key']
        );
        self::assertStringNotContainsString('order-key', $GLOBALS['manatee_test_http_requests'][0]['args']['headers']['Idempotency-Key']);
        self::assertSame('bch', $order->get_meta(Manatee_Order_Meta::PAYMENT_ASSET, true));
        self::assertSame('testnet', $order->get_meta(Manatee_Order_Meta::PAYMENT_NETWORK, true));
        self::assertSame([42], $GLOBALS['manatee_test_stock_reductions']);
        self::assertTrue($GLOBALS['manatee_test_cart_emptied']);
    }

    public function testPaymentInstructionsShowSatoshisAndBchAmount(): void
    {
        $order = new WC_Order(84, 'pending');
        $order->update_meta_data(Manatee_Order_Meta::PAYMENT_ADDRESS, 'bchreg:qexample');
        $order->update_meta_data(Manatee_Order_Meta::AMOUNT_SATS, 125000);
        $order->update_meta_data(Manatee_Order_Meta::PAYMENT_ASSET, 'bch');
        $order->update_meta_data(Manatee_Order_Meta::PAYMENT_STATUS, 'pending');
        $GLOBALS['manatee_test_orders'][84] = $order;

        $method = new ReflectionMethod(Manatee_Bitcoin_Gateway::class, 'render_payment_instructions');
        $method->setAccessible(true);

        ob_start();
        try {
            $method->invoke(new Manatee_Bitcoin_Gateway(), 84);
            $html = (string) ob_get_clean();
        } catch (Throwable $throwable) {
            ob_end_clean();
            throw $throwable;
        }

        self::assertStringContainsString('125,000 sats (0.00125000 BCH)', $html);
    }

    public function testPaymentInstructionsLocalizeExpiryInStoreTimezone(): void
    {
        $GLOBALS['manatee_test_options']['date_format'] = 'd.m.Y';
        $GLOBALS['manatee_test_options']['time_format'] = 'g:i a';
        $GLOBALS['manatee_test_timezone'] = new DateTimeZone('Europe/Berlin');

        $order = new WC_Order(85, 'pending');
        $order->update_meta_data(Manatee_Order_Meta::PAYMENT_ADDRESS, 'bchreg:qexample');
        $order->update_meta_data(Manatee_Order_Meta::AMOUNT_SATS, 125000);
        $order->update_meta_data(Manatee_Order_Meta::PAYMENT_ASSET, 'bch');
        $order->update_meta_data(Manatee_Order_Meta::PAYMENT_STATUS, 'pending');
        $order->update_meta_data(Manatee_Order_Meta::EXPIRES_AT, '2026-08-18T12:00:00Z');
        $GLOBALS['manatee_test_orders'][85] = $order;

        $method = new ReflectionMethod(Manatee_Bitcoin_Gateway::class, 'render_payment_instructions');
        $method->setAccessible(true);

        ob_start();
        try {
            $method->invoke(new Manatee_Bitcoin_Gateway(), 85);
            $html = (string) ob_get_clean();
        } catch (Throwable $throwable) {
            ob_end_clean();
            throw $throwable;
        }

        self::assertStringContainsString(
            '<time datetime="2026-08-18T12:00:00Z" data-manatee-local-time>18.08.2026 14:00</time>',
            $html
        );
    }

    public function testProcessPaymentRejectsDisabledSubmittedAsset(): void
    {
        $GLOBALS['manatee_test_options']['woocommerce_manatee_bitcoin_settings'] = [
            'enable_btc' => 'yes',
            'enable_bch' => 'no',
        ];
        $_POST['manatee_asset'] = 'bch';
        $GLOBALS['manatee_test_orders'][42] = new WC_Order(42);

        $result = (new Manatee_Bitcoin_Gateway())->process_payment(42);

        self::assertSame(['result' => 'failure'], $result);
        self::assertSame([], $GLOBALS['manatee_test_http_requests']);
        self::assertSame('Please choose an available cryptocurrency.', $GLOBALS['manatee_test_notices'][0]['message']);
    }

    public function testPaymentPayloadUsesFiatAmountAndCurrency(): void
    {
        $GLOBALS['manatee_test_options']['woocommerce_manatee_bitcoin_settings'] = [
            'api_base_url' => 'https://api.example.test',
            'api_key' => 'api-secret',
            'confirmations_required' => '2',
            'payment_expiry_minutes' => '30',
            'webhook_url_override' => '',
        ];

        $gateway = new Manatee_Bitcoin_Gateway();
        $order = new WC_Order(42, 'pending', false, '51.00', 'eur', 'order-key');

        $method = new ReflectionMethod(Manatee_Bitcoin_Gateway::class, 'build_payment_payload');
        $method->setAccessible(true);

        $payload = $method->invoke($gateway, $order);

        self::assertSame('51.00', $payload['fiat_amount']);
        self::assertSame('EUR', $payload['fiat_currency']);
        self::assertSame('https://shop.example.test/wp-json/manatee/v1/webhook', $payload['webhook_url']);
        self::assertSame(2, $payload['required_confirmations']);
        self::assertSame(1800, $payload['expires_in']);
        self::assertSame(0, $payload['underpayment_tolerance_ppm']);
        self::assertSame('woocommerce_order_42', $payload['reference']);
        self::assertArrayNotHasKey('amount_sats', $payload);
    }

    public function testCancelledWooOrderCancelsPendingManateePayment(): void
    {
        $GLOBALS['manatee_test_options']['woocommerce_manatee_bitcoin_settings'] = [
            'api_base_url' => 'https://api.example.test',
            'api_key' => 'api-secret',
        ];
        $GLOBALS['manatee_test_http_response'] = [
            'status' => 200,
            'body' => '{"id":"pay_123","status":"cancelled"}',
        ];

        $gateway = new Manatee_Bitcoin_Gateway();
        $order = new WC_Order(42, 'cancelled');
        $order->update_meta_data(Manatee_Order_Meta::PAYMENT_INTENT_ID, 'pay_123');
        $order->update_meta_data(Manatee_Order_Meta::PAYMENT_STATUS, 'pending');

        $gateway->maybe_cancel_manatee_payment(42, $order);

        self::assertCount(1, $GLOBALS['manatee_test_http_requests']);
        self::assertSame('POST', $GLOBALS['manatee_test_http_requests'][0]['method']);
        self::assertSame('https://api.example.test/v1/btc/payments/pay_123/cancel', $GLOBALS['manatee_test_http_requests'][0]['url']);
        self::assertSame('Bearer api-secret', $GLOBALS['manatee_test_http_requests'][0]['args']['headers']['Authorization']);
        self::assertSame('cancelled', $order->get_meta(Manatee_Order_Meta::PAYMENT_STATUS, true));
        self::assertSame(['Manatee Bitcoin payment cancelled after WooCommerce order cancellation.'], $order->get_notes());
        self::assertTrue($order->was_saved());
    }

    public function testCancelledWooOrderUsesStoredBchScope(): void
    {
        $GLOBALS['manatee_test_options']['woocommerce_manatee_bitcoin_settings'] = [
            'api_base_url' => 'https://api.example.test',
            'api_key' => 'api-secret',
        ];
        $GLOBALS['manatee_test_http_response'] = [
            'status' => 200,
            'body' => '{"id":"pay_bch_123","asset":"bch","status":"cancelled"}',
        ];
        $order = new WC_Order(43, 'cancelled');
        $order->update_meta_data(Manatee_Order_Meta::PAYMENT_INTENT_ID, 'pay_bch_123');
        $order->update_meta_data(Manatee_Order_Meta::PAYMENT_STATUS, 'pending');
        $order->update_meta_data(Manatee_Order_Meta::PAYMENT_ASSET, 'bch');

        (new Manatee_Bitcoin_Gateway())->maybe_cancel_manatee_payment(43, $order);

        self::assertSame('https://api.example.test/v1/bch/payments/pay_bch_123/cancel', $GLOBALS['manatee_test_http_requests'][0]['url']);
        self::assertSame(['Manatee Bitcoin Cash payment cancelled after WooCommerce order cancellation.'], $order->get_notes());
    }

    public function testCancelledWooOrderUsesStoredXmrScopeAndSharedCredential(): void
    {
        $GLOBALS['manatee_test_options']['woocommerce_manatee_bitcoin_settings'] = [
            'api_base_url' => 'https://api.example.test',
            'api_key' => 'testnet-api-secret',
        ];
        $GLOBALS['manatee_test_http_response'] = [
            'status' => 200,
            'body' => '{"id":"pay_xmr_123","asset":"xmr","status":"cancelled"}',
        ];
        $order = new WC_Order(44, 'cancelled');
        $order->update_meta_data(Manatee_Order_Meta::PAYMENT_INTENT_ID, 'pay_xmr_123');
        $order->update_meta_data(Manatee_Order_Meta::PAYMENT_STATUS, 'pending');
        $order->update_meta_data(Manatee_Order_Meta::PAYMENT_ASSET, 'xmr');

        (new Manatee_Bitcoin_Gateway())->maybe_cancel_manatee_payment(44, $order);

        self::assertSame('https://api.example.test/v1/xmr/payments/pay_xmr_123/cancel', $GLOBALS['manatee_test_http_requests'][0]['url']);
        self::assertSame('Bearer testnet-api-secret', $GLOBALS['manatee_test_http_requests'][0]['args']['headers']['Authorization']);
        self::assertSame(['Manatee Monero payment cancelled after WooCommerce order cancellation.'], $order->get_notes());
    }

    public function testCancelledWooOrderDoesNotCancelDetectedManateePayment(): void
    {
        $GLOBALS['manatee_test_options']['woocommerce_manatee_bitcoin_settings'] = [
            'api_base_url' => 'https://api.example.test',
            'api_key' => 'api-secret',
        ];

        $gateway = new Manatee_Bitcoin_Gateway();
        $order = new WC_Order(42, 'cancelled');
        $order->update_meta_data(Manatee_Order_Meta::PAYMENT_INTENT_ID, 'pay_123');
        $order->update_meta_data(Manatee_Order_Meta::PAYMENT_STATUS, 'detected');

        $gateway->maybe_cancel_manatee_payment(42, $order);

        self::assertSame([], $GLOBALS['manatee_test_http_requests']);
        self::assertSame('detected', $order->get_meta(Manatee_Order_Meta::PAYMENT_STATUS, true));
        self::assertSame(['WooCommerce order was cancelled, but the Manatee payment was already in progress. Manual review may be required.'], $order->get_notes());
        self::assertSame('yes', $order->get_meta(Manatee_Order_Meta::CANCEL_REVIEW_NOTE_ADDED, true));
        self::assertTrue($order->was_saved());
    }

    public function testCancelledWooOrderIgnoresAlreadyExpiredManateePayment(): void
    {
        $GLOBALS['manatee_test_options']['woocommerce_manatee_bitcoin_settings'] = [
            'api_base_url' => 'https://api.example.test',
            'api_key' => 'api-secret',
        ];

        $order = new WC_Order(42, 'cancelled');
        $order->update_meta_data(Manatee_Order_Meta::PAYMENT_INTENT_ID, 'pay_123');
        $order->update_meta_data(Manatee_Order_Meta::PAYMENT_STATUS, 'expired');

        (new Manatee_Bitcoin_Gateway())->maybe_cancel_manatee_payment(42, $order);

        self::assertSame([], $GLOBALS['manatee_test_http_requests']);
        self::assertSame([], $order->get_notes());
        self::assertFalse($order->was_saved());
    }

    public function testCancelledWooOrderDoesNotAddDetectedManualReviewNoteTwice(): void
    {
        $GLOBALS['manatee_test_options']['woocommerce_manatee_bitcoin_settings'] = [
            'api_base_url' => 'https://api.example.test',
            'api_key' => 'api-secret',
        ];

        $gateway = new Manatee_Bitcoin_Gateway();
        $order = new WC_Order(42, 'cancelled');
        $order->update_meta_data(Manatee_Order_Meta::PAYMENT_INTENT_ID, 'pay_123');
        $order->update_meta_data(Manatee_Order_Meta::PAYMENT_STATUS, 'detected');

        $gateway->maybe_cancel_manatee_payment(42, $order);
        $gateway->maybe_cancel_manatee_payment(42, $order);

        self::assertSame([], $GLOBALS['manatee_test_http_requests']);
        self::assertSame(['WooCommerce order was cancelled, but the Manatee payment was already in progress. Manual review may be required.'], $order->get_notes());
        self::assertSame('yes', $order->get_meta(Manatee_Order_Meta::CANCEL_REVIEW_NOTE_ADDED, true));
    }

    public function testAdminOrderDetailsRenderOnlyOncePerOrder(): void
    {
        $gateway = new Manatee_Bitcoin_Gateway();
        $order = new WC_Order(77);
        $order->update_meta_data(Manatee_Order_Meta::PAYMENT_INTENT_ID, 'pay_123');
        $order->update_meta_data(Manatee_Order_Meta::BITCOIN_ADDRESS, 'bcrt1qexample');
        $order->update_meta_data(Manatee_Order_Meta::PAYMENT_STATUS, 'pending');

        ob_start();
        try {
            $gateway->render_admin_order_details($order);
            $gateway->render_admin_order_details($order);
            $html = (string) ob_get_clean();
        } catch (Throwable $throwable) {
            ob_end_clean();
            throw $throwable;
        }

        self::assertSame(1, substr_count($html, 'Manatee Crypto Payment'));
        self::assertStringContainsString('pay_123', $html);
        self::assertStringContainsString('bcrt1qexample', $html);
    }
}
