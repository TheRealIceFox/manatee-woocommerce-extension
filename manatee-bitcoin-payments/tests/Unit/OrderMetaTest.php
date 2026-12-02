<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class OrderMetaTest extends TestCase
{
    public function testCurrentApiPaymentResponseIsPersistedToWooOrderMeta(): void
    {
        $order = new WC_Order();

        Manatee_Order_Meta::set_payment_intent($order, [
            'id' => 'pay_123',
            'address' => 'tb1qexample',
            'amount_sats' => 85000,
            'status' => 'pending',
            'expires_at' => '2026-06-17T12:00:00Z',
        ]);

        self::assertSame('pay_123', $order->get_meta(Manatee_Order_Meta::PAYMENT_INTENT_ID, true));
        self::assertSame('tb1qexample', $order->get_meta(Manatee_Order_Meta::BITCOIN_ADDRESS, true));
        self::assertSame(85000, $order->get_meta(Manatee_Order_Meta::AMOUNT_SATS, true));
        self::assertSame('pending', $order->get_meta(Manatee_Order_Meta::PAYMENT_STATUS, true));
        self::assertSame('2026-06-17T12:00:00Z', $order->get_meta(Manatee_Order_Meta::EXPIRES_AT, true));
        self::assertSame('btc', $order->get_meta(Manatee_Order_Meta::PAYMENT_ASSET, true));
    }

    public function testBchAssetAndNetworkArePersisted(): void
    {
        $order = new WC_Order();

        Manatee_Order_Meta::set_payment_intent($order, [
            'id' => 'pay_bch_123',
            'asset' => 'bch',
            'network' => 'testnet',
            'address' => 'bchtest:qexample',
            'amount_sats' => 25000,
        ], 'bch');

        self::assertSame('bch', Manatee_Order_Meta::get_asset($order));
        self::assertSame('testnet', $order->get_meta(Manatee_Order_Meta::PAYMENT_NETWORK, true));
        self::assertSame('bchtest:qexample', $order->get_meta(Manatee_Order_Meta::PAYMENT_ADDRESS, true));
    }

    public function testXmrAtomicAmountIsPersistedWithoutSatoshiConversion(): void
    {
        $order = new WC_Order();

        Manatee_Order_Meta::set_payment_intent($order, [
            'id' => 'pay_xmr_123',
            'asset' => 'xmr',
            'network' => 'stagenet',
            'address' => '5AmoneroAddress',
            'amount_atomic' => '9007199254740993',
            'atomic_unit' => 'piconero',
        ], 'xmr');

        self::assertSame('xmr', Manatee_Order_Meta::get_asset($order));
        self::assertSame('9007199254740993', $order->get_meta(Manatee_Order_Meta::AMOUNT_ATOMIC, true));
        self::assertSame('piconero', $order->get_meta(Manatee_Order_Meta::ATOMIC_UNIT, true));
        self::assertSame('', $order->get_meta(Manatee_Order_Meta::AMOUNT_SATS, true));
    }

    public function testCheckoutContextIsPersistedToWooOrderMeta(): void
    {
        $order = new WC_Order();

        Manatee_Order_Meta::set_checkout_context($order, '49.99', 'eur', '60000', '2026-06-29T12:00:00+00:00', 'static', 'test');

        self::assertSame('49.99', $order->get_meta(Manatee_Order_Meta::FIAT_AMOUNT, true));
        self::assertSame('EUR', $order->get_meta(Manatee_Order_Meta::CURRENCY, true));
        self::assertSame('60000', $order->get_meta(Manatee_Order_Meta::EXCHANGE_RATE, true));
        self::assertSame('2026-06-29T12:00:00+00:00', $order->get_meta(Manatee_Order_Meta::RATE_TIMESTAMP, true));
        self::assertSame('static', $order->get_meta(Manatee_Order_Meta::PRICING_SOURCE, true));
        self::assertSame('test', $order->get_meta(Manatee_Order_Meta::ENVIRONMENT_MODE, true));
    }
}
