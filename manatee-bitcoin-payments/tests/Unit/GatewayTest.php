<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class GatewayTest extends TestCase
{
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
}
