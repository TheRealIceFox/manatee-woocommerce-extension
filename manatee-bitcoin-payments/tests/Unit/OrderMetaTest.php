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
			'amount_sats' => 10000,
			'status' => 'pending',
			'expires_at' => '2026-06-17T12:00:00Z',
		]);

		self::assertSame('pay_123', $order->get_meta(Manatee_Order_Meta::PAYMENT_INTENT_ID, true));
		self::assertSame('tb1qexample', $order->get_meta(Manatee_Order_Meta::BITCOIN_ADDRESS, true));
		self::assertSame(10000, $order->get_meta(Manatee_Order_Meta::AMOUNT_SATS, true));
		self::assertSame('pending', $order->get_meta(Manatee_Order_Meta::PAYMENT_STATUS, true));
		self::assertSame('2026-06-17T12:00:00Z', $order->get_meta(Manatee_Order_Meta::EXPIRES_AT, true));
	}
}

