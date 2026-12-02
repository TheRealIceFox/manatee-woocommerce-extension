<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class WebhookControllerTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['wpdb'] = new ManateeTestWebhookDatabase();
        $GLOBALS['manatee_test_logs'] = [];
        $GLOBALS['manatee_test_orders'] = [];
        $GLOBALS['manatee_test_transients'] = [];
        $GLOBALS['manatee_test_stock_increases'] = [];
        $GLOBALS['manatee_test_options'] = [
            'woocommerce_manatee_bitcoin_settings' => [
                'webhook_secret' => 'webhook-secret',
                'order_status_detected' => 'wc-on-hold',
                'order_status_confirmed' => 'processing',
            ],
        ];
    }

    public function testWebhookWithEmptySecretIsRejectedBeforeMutation(): void
    {
        $GLOBALS['manatee_test_options']['woocommerce_manatee_bitcoin_settings']['webhook_secret'] = '';
        $order = $this->orderWithPaymentId('pay_123');
        $GLOBALS['manatee_test_orders'][$order->get_id()] = $order;

        $response = (new Manatee_Webhook_Controller())->handle($this->signedRequest(
            [
                'type' => 'payment.detected',
                'data' => ['payment_id' => 'pay_123', 'order_id' => $order->get_id()],
            ],
            'webhook-secret'
        ));

        self::assertSame(401, $response->get_status());
        self::assertSame([], $order->get_notes());
        self::assertSame('', $order->get_meta(Manatee_Order_Meta::PAYMENT_STATUS, true));
    }

    public function testUnknownSignedEventIsIgnoredWithoutDedupeOrOrderMutation(): void
    {
        $order = $this->orderWithPaymentId('pay_123');
        $GLOBALS['manatee_test_orders'][$order->get_id()] = $order;

        $response = (new Manatee_Webhook_Controller())->handle($this->signedRequest(
            [
                'type' => 'payment.refunded',
                'data' => ['payment_id' => 'pay_123', 'order_id' => $order->get_id()],
            ],
            'webhook-secret',
            'evt_unknown'
        ));

        self::assertSame(200, $response->get_status());
        self::assertSame('ignored', $response->get_data()['message']);
        self::assertSame([], $GLOBALS['manatee_test_transients']);
        self::assertSame([], $order->get_notes());
        self::assertSame('', $order->get_meta(Manatee_Order_Meta::PAYMENT_STATUS, true));
    }

    public function testPaymentIdMismatchReturnsConflictWithoutMutation(): void
    {
        $order = $this->orderWithPaymentId('pay_expected');
        $GLOBALS['manatee_test_orders'][$order->get_id()] = $order;

        $response = (new Manatee_Webhook_Controller())->handle($this->signedRequest(
            [
                'type' => 'payment.detected',
                'data' => ['payment_id' => 'pay_other', 'order_id' => $order->get_id()],
            ],
            'webhook-secret'
        ));

        self::assertSame(409, $response->get_status());
        self::assertSame([], $order->get_notes());
        self::assertSame('', $order->get_meta(Manatee_Order_Meta::PAYMENT_STATUS, true));
    }

    public function testBchWebhookUpdatesMatchingBchOrder(): void
    {
        $order = $this->orderWithPaymentId('pay_bch_123');
        $order->update_meta_data(Manatee_Order_Meta::PAYMENT_ASSET, 'bch');
        $order->update_meta_data(Manatee_Order_Meta::PAYMENT_NETWORK, 'testnet');
        $GLOBALS['manatee_test_orders'][$order->get_id()] = $order;

        $response = (new Manatee_Webhook_Controller())->handle($this->signedRequest(
            [
                'type' => 'payment.detected',
                'data' => [
                    'payment_id' => 'pay_bch_123',
                    'order_id' => $order->get_id(),
                    'asset' => 'bch',
                    'network' => 'testnet',
                    'txid' => 'bch_tx_123',
                ],
            ],
            'webhook-secret',
            'evt_bch_detected'
        ));

        self::assertSame(200, $response->get_status());
        self::assertSame('detected', $order->get_meta(Manatee_Order_Meta::PAYMENT_STATUS, true));
        self::assertSame(['Bitcoin Cash payment detected. TXID: bch_tx_123'], $order->get_notes());
    }

    public function testXmrDetectedAndConfirmedWebhooksUpdateOnlyTheMatchingOrder(): void
    {
        $order = $this->orderWithPaymentId('pay_xmr_123');
        $order->update_meta_data(Manatee_Order_Meta::PAYMENT_ASSET, 'xmr');
        $order->update_meta_data(Manatee_Order_Meta::PAYMENT_NETWORK, 'stagenet');
        $GLOBALS['manatee_test_orders'][$order->get_id()] = $order;
        $controller = new Manatee_Webhook_Controller();

        $detected = $controller->handle($this->signedRequest(
            [
                'type' => 'payment.detected',
                'data' => [
                    'payment_id' => 'pay_xmr_123',
                    'order_id' => $order->get_id(),
                    'asset' => 'xmr',
                    'network' => 'stagenet',
                    'txid' => 'xmr_tx_detected',
                    'confirmations' => 1,
                ],
            ],
            'webhook-secret',
            'evt_xmr_detected'
        ));
        self::assertSame(200, $detected->get_status());
        self::assertSame('detected', $order->get_meta(Manatee_Order_Meta::PAYMENT_STATUS, true));
        self::assertSame(['Monero payment detected. TXID: xmr_tx_detected'], $order->get_notes());

        $confirmed = $controller->handle($this->signedRequest(
            [
                'type' => 'payment.confirmed',
                'data' => [
                    'payment_id' => 'pay_xmr_123',
                    'order_id' => $order->get_id(),
                    'asset' => 'xmr',
                    'network' => 'stagenet',
                    'txid' => 'xmr_tx_confirmed',
                    'confirmations' => 12,
                ],
            ],
            'webhook-secret',
            'evt_xmr_confirmed'
        ));
        self::assertSame(200, $confirmed->get_status());
        self::assertSame('confirmed', $order->get_meta(Manatee_Order_Meta::PAYMENT_STATUS, true));
        self::assertSame(12, $order->get_meta(Manatee_Order_Meta::CONFIRMATIONS, true));
        self::assertTrue($order->was_payment_completed());
        self::assertSame('Monero payment confirmed with 12 confirmations.', $order->get_notes()[1]);
    }

    public function testXmrWebhookAcceptsSharedAndLegacyStagenetSecrets(): void
    {
        $GLOBALS['manatee_test_options']['woocommerce_manatee_bitcoin_settings']['xmr_webhook_secret'] = 'xmr-webhook-secret';
        $order = $this->orderWithPaymentId('pay_xmr_separate_secret');
        $order->update_meta_data(Manatee_Order_Meta::PAYMENT_ASSET, 'xmr');
        $order->update_meta_data(Manatee_Order_Meta::PAYMENT_NETWORK, 'stagenet');
        $GLOBALS['manatee_test_orders'][$order->get_id()] = $order;
        $payload = [
            'type' => 'payment.detected',
            'data' => [
                'payment_id' => 'pay_xmr_separate_secret',
                'order_id' => $order->get_id(),
                'asset' => 'xmr',
                'network' => 'stagenet',
            ],
        ];

        $shared = (new Manatee_Webhook_Controller())->handle(
            $this->signedRequest($payload, 'webhook-secret', 'evt_xmr_shared_secret')
        );
        $accepted = (new Manatee_Webhook_Controller())->handle(
            $this->signedRequest($payload, 'xmr-webhook-secret', 'evt_xmr_right_secret')
        );

        self::assertSame(200, $shared->get_status());
        self::assertSame(200, $accepted->get_status());
        self::assertSame('detected', $order->get_meta(Manatee_Order_Meta::PAYMENT_STATUS, true));
    }

    public function testWebhookCannotCrossAssetBoundary(): void
    {
        $order = $this->orderWithPaymentId('pay_123');
        $order->update_meta_data(Manatee_Order_Meta::PAYMENT_ASSET, 'btc');
        $order->update_meta_data(Manatee_Order_Meta::PAYMENT_NETWORK, 'testnet');
        $GLOBALS['manatee_test_orders'][$order->get_id()] = $order;

        $response = (new Manatee_Webhook_Controller())->handle($this->signedRequest(
            [
                'type' => 'payment.detected',
                'data' => [
                    'payment_id' => 'pay_123',
                    'order_id' => $order->get_id(),
                    'asset' => 'bch',
                    'network' => 'testnet',
                ],
            ],
            'webhook-secret',
            'evt_wrong_asset'
        ));

        self::assertSame(409, $response->get_status());
        self::assertSame('', $order->get_meta(Manatee_Order_Meta::PAYMENT_STATUS, true));
        self::assertSame([], $GLOBALS['manatee_test_transients']);
    }

    public function testBchWebhookRequiresAssetField(): void
    {
        $order = $this->orderWithPaymentId('pay_bch_123');
        $order->update_meta_data(Manatee_Order_Meta::PAYMENT_ASSET, 'bch');
        $GLOBALS['manatee_test_orders'][$order->get_id()] = $order;

        $response = (new Manatee_Webhook_Controller())->handle($this->signedRequest(
            [
                'type' => 'payment.detected',
                'data' => ['payment_id' => 'pay_bch_123', 'order_id' => $order->get_id()],
            ],
            'webhook-secret',
            'evt_bch_missing_asset'
        ));

        self::assertSame(400, $response->get_status());
        self::assertSame('', $order->get_meta(Manatee_Order_Meta::PAYMENT_STATUS, true));
    }

    public function testXmrWebhookRequiresAssetField(): void
    {
        $order = $this->orderWithPaymentId('pay_xmr_123');
        $order->update_meta_data(Manatee_Order_Meta::PAYMENT_ASSET, 'xmr');
        $order->update_meta_data(Manatee_Order_Meta::PAYMENT_NETWORK, 'stagenet');
        $GLOBALS['manatee_test_orders'][$order->get_id()] = $order;

        $response = (new Manatee_Webhook_Controller())->handle($this->signedRequest(
            [
                'type' => 'payment.detected',
                'data' => [
                    'payment_id' => 'pay_xmr_123',
                    'order_id' => $order->get_id(),
                    'network' => 'stagenet',
                ],
            ],
            'webhook-secret',
            'evt_xmr_missing_asset'
        ));

        self::assertSame(400, $response->get_status());
        self::assertSame('', $order->get_meta(Manatee_Order_Meta::PAYMENT_STATUS, true));
    }

    public function testWebhookCannotCrossNetworkBoundary(): void
    {
        $order = $this->orderWithPaymentId('pay_bch_123');
        $order->update_meta_data(Manatee_Order_Meta::PAYMENT_ASSET, 'bch');
        $order->update_meta_data(Manatee_Order_Meta::PAYMENT_NETWORK, 'testnet');
        $GLOBALS['manatee_test_orders'][$order->get_id()] = $order;

        $response = (new Manatee_Webhook_Controller())->handle($this->signedRequest(
            [
                'type' => 'payment.confirmed',
                'data' => [
                    'payment_id' => 'pay_bch_123',
                    'order_id' => $order->get_id(),
                    'asset' => 'bch',
                    'network' => 'mainnet',
                ],
            ],
            'webhook-secret',
            'evt_wrong_network'
        ));

        self::assertSame(409, $response->get_status());
        self::assertFalse($order->was_payment_completed());
    }

    public function testDuplicateEventDoesNotCreateSecondNoteOrStatusChange(): void
    {
        $order = $this->orderWithPaymentId('pay_123');
        $GLOBALS['manatee_test_orders'][$order->get_id()] = $order;
        $controller = new Manatee_Webhook_Controller();
        $request = $this->signedRequest(
            [
                'type' => 'payment.detected',
                'data' => ['payment_id' => 'pay_123', 'order_id' => $order->get_id(), 'txid' => 'abc'],
            ],
            'webhook-secret',
            'evt_duplicate'
        );

        self::assertSame(200, $controller->handle($request)->get_status());
        self::assertSame(200, $controller->handle($request)->get_status());

        self::assertCount(1, $order->get_notes());
        self::assertSame(['on-hold'], $order->get_status_updates());
    }

    public function testRepeatedStateWithDifferentEventIdDoesNotCreateDuplicateNote(): void
    {
        $order = $this->orderWithPaymentId('pay_123');
        $GLOBALS['manatee_test_orders'][$order->get_id()] = $order;
        $controller = new Manatee_Webhook_Controller();
        $payload = [
            'type' => 'payment.detected',
            'data' => ['payment_id' => 'pay_123', 'order_id' => 1, 'txid' => 'abc'],
        ];

        self::assertSame(200, $controller->handle($this->signedRequest($payload, 'webhook-secret', 'evt_detected_1'))->get_status());
        self::assertSame(200, $controller->handle($this->signedRequest($payload, 'webhook-secret', 'evt_detected_2'))->get_status());

        self::assertCount(1, $order->get_notes());
        self::assertSame(['on-hold'], $order->get_status_updates());
    }

    public function testLegacyBodyOnlySignatureIsRejected(): void
    {
        $order = $this->orderWithPaymentId('pay_123');
        $GLOBALS['manatee_test_orders'][$order->get_id()] = $order;

        $response = (new Manatee_Webhook_Controller())->handle($this->legacySignedRequest(
            [
                'type' => 'payment.detected',
                'data' => ['payment_id' => 'pay_123', 'order_id' => $order->get_id(), 'txid' => 'abc'],
            ],
            'webhook-secret',
            'evt_legacy'
        ));

        self::assertSame(401, $response->get_status());
        self::assertSame('', $order->get_meta(Manatee_Order_Meta::PAYMENT_STATUS, true));
        self::assertSame([], $order->get_notes());
    }

    public function testTimestampedSignatureRejectsStaleTimestamp(): void
    {
        $order = $this->orderWithPaymentId('pay_123');
        $GLOBALS['manatee_test_orders'][$order->get_id()] = $order;

        $response = (new Manatee_Webhook_Controller())->handle($this->signedRequest(
            [
                'type' => 'payment.detected',
                'data' => ['payment_id' => 'pay_123', 'order_id' => $order->get_id(), 'txid' => 'abc'],
            ],
            'webhook-secret',
            'evt_stale',
            (string) (time() - 10 * MINUTE_IN_SECONDS)
        ));

        self::assertSame(401, $response->get_status());
        self::assertSame('', $order->get_meta(Manatee_Order_Meta::PAYMENT_STATUS, true));
        self::assertSame([], $order->get_notes());
    }

    public function testInvalidTimestampedSignatureCannotDowngradeToValidLegacySignature(): void
    {
        $payload = [
            'type' => 'payment.detected',
            'data' => ['payment_id' => 'pay_123', 'order_id' => 1],
        ];
        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        $timestamp = (string) (time() - 10 * MINUTE_IN_SECONDS);
        $request = new WP_REST_Request($body, [
            'x-manatee-event-id' => 'evt_no_downgrade',
            'x-manatee-event-type' => 'payment.detected',
            'x-manatee-timestamp' => $timestamp,
            'x-manatee-signature' => 'sha256=' . hash_hmac('sha256', $timestamp . '.' . $body, 'webhook-secret'),
            'x-signature' => 'sha256=' . hash_hmac('sha256', $body, 'webhook-secret'),
        ]);

        $response = (new Manatee_Webhook_Controller())->handle($request);

        self::assertSame(401, $response->get_status());
        self::assertSame([], $GLOBALS['manatee_test_transients']);
    }

    public function testScopedWebhookRequiresNetworkField(): void
    {
        $order = $this->orderWithPaymentId('pay_bch_123');
        $order->update_meta_data(Manatee_Order_Meta::PAYMENT_ASSET, 'bch');
        $order->update_meta_data(Manatee_Order_Meta::PAYMENT_NETWORK, 'testnet');
        $GLOBALS['manatee_test_orders'][$order->get_id()] = $order;

        $response = (new Manatee_Webhook_Controller())->handle($this->signedRequest(
            [
                'type' => 'payment.detected',
                'data' => ['payment_id' => 'pay_bch_123', 'order_id' => 1, 'asset' => 'bch'],
            ],
            'webhook-secret',
            'evt_missing_network'
        ));

        self::assertSame(400, $response->get_status());
        self::assertSame('', $order->get_meta(Manatee_Order_Meta::PAYMENT_STATUS, true));
    }

    public function testWebhookRejectsConflictingHeaderAndBodyEventTypes(): void
    {
        $payload = [
            'type' => 'payment.detected',
            'data' => ['payment_id' => 'pay_123', 'order_id' => 1],
        ];
        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        $timestamp = (string) time();
        $request = new WP_REST_Request($body, [
            'x-manatee-event-id' => 'evt_type_mismatch',
            'x-manatee-event-type' => 'payment.confirmed',
            'x-manatee-timestamp' => $timestamp,
            'x-manatee-signature' => 'sha256=' . hash_hmac('sha256', $timestamp . '.' . $body, 'webhook-secret'),
        ]);

        $response = (new Manatee_Webhook_Controller())->handle($request);

        self::assertSame(400, $response->get_status());
        self::assertSame([], $GLOBALS['manatee_test_transients']);
    }

    public function testWebhookRejectsStatusThatConflictsWithEventType(): void
    {
        $order = $this->orderWithPaymentId('pay_123');
        $GLOBALS['manatee_test_orders'][$order->get_id()] = $order;

        $response = (new Manatee_Webhook_Controller())->handle($this->signedRequest(
            [
                'type' => 'payment.detected',
                'data' => ['payment_id' => 'pay_123', 'order_id' => 1, 'status' => 'confirmed'],
            ],
            'webhook-secret',
            'evt_status_mismatch'
        ));

        self::assertSame(400, $response->get_status());
        self::assertSame('', $order->get_meta(Manatee_Order_Meta::PAYMENT_STATUS, true));
    }

    public function testPaidOrderIgnoresLateExpiredEventWithoutMetaNoteOrStatusMutation(): void
    {
        $order = $this->orderWithPaymentId('pay_123', 1, 'processing', true);
        $GLOBALS['manatee_test_orders'][$order->get_id()] = $order;

        $response = (new Manatee_Webhook_Controller())->handle($this->signedRequest(
            [
                'type' => 'payment.expired',
                'data' => ['payment_id' => 'pay_123', 'order_id' => $order->get_id()],
            ],
            'webhook-secret',
            'evt_late_expired'
        ));

        self::assertSame(200, $response->get_status());
        self::assertSame([], $order->get_notes());
        self::assertSame([], $order->get_status_updates());
        self::assertSame('', $order->get_meta(Manatee_Order_Meta::PAYMENT_STATUS, true));
    }

    public function testConfirmedAfterCancelledUpdatesMetaButDoesNotCompletePayment(): void
    {
        $order = $this->orderWithPaymentId('pay_123', 1, 'cancelled', false);
        $GLOBALS['manatee_test_orders'][$order->get_id()] = $order;

        $response = (new Manatee_Webhook_Controller())->handle($this->signedRequest(
            [
                'type' => 'payment.confirmed',
                'data' => [
                    'payment_id' => 'pay_123',
                    'order_id' => $order->get_id(),
                    'txid' => 'tx_123',
                    'confirmations' => 3,
                ],
            ],
            'webhook-secret'
        ));

        self::assertSame(200, $response->get_status());
        self::assertFalse($order->was_payment_completed());
        self::assertSame('cancelled', $order->get_status());
        self::assertSame('confirmed', $order->get_meta(Manatee_Order_Meta::PAYMENT_STATUS, true));
        self::assertSame('tx_123', $order->get_meta(Manatee_Order_Meta::TXID, true));
        self::assertSame(3, $order->get_meta(Manatee_Order_Meta::CONFIRMATIONS, true));
        self::assertSame(
            ['Bitcoin payment confirmed after order was cancelled or failed. Manual review required.'],
            $order->get_notes()
        );
    }

    public function testLateDetectedEventCannotRollBackConfirmedCancelledPayment(): void
    {
        $order = $this->orderWithPaymentId('pay_123', 1, 'cancelled');
        $order->update_meta_data(Manatee_Order_Meta::PAYMENT_STATUS, 'confirmed');
        $order->update_meta_data(Manatee_Order_Meta::CONFIRMATIONS, 3);
        $GLOBALS['manatee_test_orders'][$order->get_id()] = $order;

        $response = (new Manatee_Webhook_Controller())->handle($this->signedRequest(
            [
                'type' => 'payment.detected',
                'data' => [
                    'payment_id' => 'pay_123',
                    'order_id' => 1,
                    'txid' => 'tx_123',
                    'confirmations' => 0,
                ],
            ],
            'webhook-secret',
            'evt_late_detected'
        ));

        self::assertSame(200, $response->get_status());
        self::assertSame('confirmed', $order->get_meta(Manatee_Order_Meta::PAYMENT_STATUS, true));
        self::assertSame(3, $order->get_meta(Manatee_Order_Meta::CONFIRMATIONS, true));
        self::assertSame([], $order->get_notes());
    }

    public function testOrderPaymentStatusReturnsCurrentMetaForValidOrderKey(): void
    {
        $order = $this->orderWithPaymentId('pay_123', 42);
        $order->update_meta_data(Manatee_Order_Meta::PAYMENT_STATUS, 'detected');
        $order->update_meta_data(Manatee_Order_Meta::CONFIRMATIONS, 1);
        $GLOBALS['manatee_test_orders'][$order->get_id()] = $order;

        $response = (new Manatee_Webhook_Controller())->order_payment_status(new WP_REST_Request('', [], [
            'order_id' => '42',
            'key' => $order->get_order_key(),
        ]));

        self::assertSame(200, $response->get_status());
        self::assertSame([
            'payment_status' => 'detected',
            'status_label' => 'Payment seen, waiting for confirmations',
            'confirmations' => 1,
            'confirmation_label' => '1 confirmation',
            'is_terminal' => false,
            'order_cancelled_after_payment' => false,
        ], $response->get_data());
    }

    public function testOrderPaymentStatusFlagsCancelledOrderAfterDetectedPayment(): void
    {
        $order = $this->orderWithPaymentId('pay_123', 42, 'cancelled');
        $order->update_meta_data(Manatee_Order_Meta::PAYMENT_STATUS, 'detected');
        $GLOBALS['manatee_test_orders'][$order->get_id()] = $order;

        $response = (new Manatee_Webhook_Controller())->order_payment_status(new WP_REST_Request('', [], [
            'order_id' => '42',
            'key' => $order->get_order_key(),
        ]));

        self::assertSame(200, $response->get_status());
        self::assertTrue($response->get_data()['order_cancelled_after_payment']);
    }

    public function testOrderPaymentStatusRejectsInvalidOrderKey(): void
    {
        $order = $this->orderWithPaymentId('pay_123', 42);
        $GLOBALS['manatee_test_orders'][$order->get_id()] = $order;

        $response = (new Manatee_Webhook_Controller())->order_payment_status(new WP_REST_Request('', [], [
            'order_id' => '42',
            'key' => 'wrong-key',
        ]));

        self::assertSame(403, $response->get_status());
        self::assertSame(['message' => 'Invalid order key.'], $response->get_data());
    }

    public function testPaymentIdLookupAcquiresTheMatchingOrderLock(): void
    {
        $order = $this->orderWithPaymentId('pay_lookup', 42);
        $GLOBALS['manatee_test_orders'][42] = $order;
        $name = Manatee_Webhook_Lock::name(42);
        $GLOBALS['wpdb']->locks[$name] = true;
        $request = $this->signedRequest(['type' => 'payment.confirmed', 'data' => ['payment_id' => 'pay_lookup']], 'webhook-secret');
        $controller = new Manatee_Webhook_Controller();
        self::assertSame(503, $controller->handle($request)->get_status());
        self::assertFalse($order->was_payment_completed());
        unset($GLOBALS['wpdb']->locks[$name]);
        self::assertSame(200, $controller->handle($request)->get_status());
        self::assertTrue($order->was_payment_completed());
    }

    public function testBusyOrderReturnsRetryableResponseWithoutMutation(): void
    {
        $order = $this->orderWithPaymentId('pay_123');
        $GLOBALS['manatee_test_orders'][1] = $order;
        $name = Manatee_Webhook_Lock::name(1);
        $GLOBALS['wpdb']->locks[$name] = true;
        $request = $this->signedRequest(['type' => 'payment.confirmed', 'data' => ['payment_id' => 'pay_123', 'order_id' => 1]], 'webhook-secret');
        $controller = new Manatee_Webhook_Controller();
        self::assertSame(503, $controller->handle($request)->get_status());
        self::assertFalse($order->was_payment_completed());
        self::assertSame([], $GLOBALS['manatee_test_transients']);
        self::assertTrue($GLOBALS['wpdb']->locks[$name]);
        unset($GLOBALS['wpdb']->locks[$name]);
        self::assertSame(200, $controller->handle($request)->get_status());
        self::assertTrue($order->was_payment_completed());
        self::assertSame([], $GLOBALS['wpdb']->locks);
    }

    public function testDatabaseLockFailureFailsClosed(): void
    {
        $GLOBALS['manatee_test_orders'][1] = $this->orderWithPaymentId('pay_123');
        $GLOBALS['wpdb']->fail = true;
        $request = $this->signedRequest(['type' => 'payment.confirmed', 'data' => ['payment_id' => 'pay_123', 'order_id' => 1]], 'webhook-secret');
        self::assertSame(503, (new Manatee_Webhook_Controller())->handle($request)->get_status());
        self::assertFalse($GLOBALS['manatee_test_orders'][1]->was_payment_completed());
    }

    public function testOrderIsReloadedAfterLockAcquisition(): void
    {
        $stale = $this->orderWithPaymentId('pay_123');
        $fresh = $this->orderWithPaymentId('pay_123');
        $fresh->update_meta_data(Manatee_Order_Meta::PAYMENT_STATUS, 'confirmed');
        $GLOBALS['manatee_test_orders'][1] = $stale;
        $GLOBALS['wpdb']->onAcquire = static function () use ($fresh): void {
            $GLOBALS['manatee_test_orders'][1] = $fresh;
        };
        $request = $this->signedRequest(['type' => 'payment.expired', 'data' => ['payment_id' => 'pay_123', 'order_id' => 1]], 'webhook-secret');
        self::assertSame(200, (new Manatee_Webhook_Controller())->handle($request)->get_status());
        self::assertSame('confirmed', $fresh->get_meta(Manatee_Order_Meta::PAYMENT_STATUS, true));
        self::assertSame([], $fresh->get_status_updates());
        self::assertSame([], $stale->get_status_updates());
    }

    public function testCompletedDeliveryIsRecheckedInsideLock(): void
    {
        $order = $this->orderWithPaymentId('pay_123');
        $GLOBALS['manatee_test_orders'][1] = $order;
        $GLOBALS['wpdb']->onAcquire = static function (): void {
            set_transient('manatee_event_' . md5('evt_race'), '1');
        };
        $request = $this->signedRequest(['type' => 'payment.confirmed', 'data' => ['payment_id' => 'pay_123', 'order_id' => 1]], 'webhook-secret', 'evt_race');
        self::assertSame(200, (new Manatee_Webhook_Controller())->handle($request)->get_status());
        self::assertFalse($order->was_payment_completed());
        self::assertSame([], $GLOBALS['wpdb']->locks);
    }

    public function testExceptionReleasesLockAndDoesNotMarkDeliveryCompleted(): void
    {
        $order = new class (1) extends WC_Order {
            public function save(): void
            {
                throw new RuntimeException('fixture save failure');
            }
        };
        $order->update_meta_data(Manatee_Order_Meta::PAYMENT_INTENT_ID, 'pay_123');
        $GLOBALS['manatee_test_orders'][1] = $order;
        $request = $this->signedRequest(['type' => 'payment.detected', 'data' => ['payment_id' => 'pay_123', 'order_id' => 1]], 'webhook-secret');
        try {
            (new Manatee_Webhook_Controller())->handle($request);
            self::fail('Expected save failure');
        } catch (RuntimeException $error) {
            self::assertSame('fixture save failure', $error->getMessage());
        }
        self::assertSame([], $GLOBALS['wpdb']->locks);
        self::assertSame([], $GLOBALS['manatee_test_transients']);
    }

    public function testUnsignedHeaderCannotSupplyMissingBodyEventType(): void
    {
        $GLOBALS['manatee_test_orders'][1] = $this->orderWithPaymentId('pay_123');
        $body = json_encode(['data' => ['payment_id' => 'pay_123', 'order_id' => 1]], JSON_THROW_ON_ERROR);
        $timestamp = (string) time();
        $request = new WP_REST_Request($body, [
            'x-manatee-event-id' => 'evt_header_only',
            'x-manatee-event-type' => 'payment.confirmed',
            'x-manatee-timestamp' => $timestamp,
            'x-manatee-signature' => 'sha256=' . hash_hmac('sha256', $timestamp . '.' . $body, 'webhook-secret'),
        ]);
        self::assertSame(400, (new Manatee_Webhook_Controller())->handle($request)->get_status());
        self::assertFalse($GLOBALS['manatee_test_orders'][1]->was_payment_completed());
    }

    private function orderWithPaymentId(string $paymentId, int $id = 1, string $status = 'pending', bool $paid = false): WC_Order
    {
        $order = new WC_Order($id, $status, $paid);
        $order->update_meta_data(Manatee_Order_Meta::PAYMENT_INTENT_ID, $paymentId);

        return $order;
    }

    private function signedRequest(array $payload, string $secret, string $eventId = 'evt_1', ?string $timestamp = null): WP_REST_Request
    {
        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        $timestamp ??= (string) time();
        $signature = hash_hmac('sha256', $timestamp . '.' . $body, $secret);

        return new WP_REST_Request($body, [
            'x-manatee-event-id' => $eventId,
            'x-manatee-event-type' => (string) ($payload['type'] ?? ''),
            'x-manatee-timestamp' => $timestamp,
            'x-manatee-signature' => 'sha256=' . $signature,
        ]);
    }

    private function legacySignedRequest(array $payload, string $secret, string $eventId = 'evt_legacy'): WP_REST_Request
    {
        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        $signature = hash_hmac('sha256', $body, $secret);

        return new WP_REST_Request($body, [
            'x-event-id' => $eventId,
            'x-event-type' => (string) ($payload['type'] ?? ''),
            'x-signature' => 'sha256=' . $signature,
        ]);
    }
}
