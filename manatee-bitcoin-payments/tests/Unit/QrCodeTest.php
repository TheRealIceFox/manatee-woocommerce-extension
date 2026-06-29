<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class QrCodeTest extends TestCase
{
	public function testSvgDataUriIsGeneratedForBitcoinUri(): void
	{
		$dataUri = Manatee_QR_Code::svg_data_uri('bitcoin:tb1qexampleaddress?amount=0.00010000');

		self::assertStringStartsWith('data:image/svg+xml;charset=UTF-8,', $dataUri);

		$encoded = substr($dataUri, strlen('data:image/svg+xml;charset=UTF-8,'));
		$svg = rawurldecode($encoded);

		self::assertStringContainsString('<svg', $svg);
		self::assertStringContainsString('<path', $svg);
		self::assertStringContainsString('viewBox=', $svg);
	}

	public function testTooLongPayloadReturnsEmptyString(): void
	{
		self::assertSame('', Manatee_QR_Code::svg_data_uri(str_repeat('a', 200)));
	}
}
