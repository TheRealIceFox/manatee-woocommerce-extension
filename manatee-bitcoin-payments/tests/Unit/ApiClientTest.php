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
