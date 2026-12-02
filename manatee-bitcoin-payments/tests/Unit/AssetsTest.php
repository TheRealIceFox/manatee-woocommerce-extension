<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class AssetsTest extends TestCase
{
    public function testAssetRoutesAreScoped(): void
    {
        self::assertSame('/v1/btc/payments', Manatee_Assets::payments_path('btc'));
        self::assertSame('/v1/bch/payments', Manatee_Assets::payments_path('bch'));
        self::assertSame('/v1/xmr/payments', Manatee_Assets::payments_path('xmr'));
    }

    public function testBitcoinUriUsesBip21Scheme(): void
    {
        self::assertSame(
            'bitcoin:bc1qexample?amount=0.00025000',
            Manatee_Assets::payment_uri('btc', 'bc1qexample', 25000)
        );
    }

    public function testCoinAmountIsFormattedWithoutFloatingPointArithmetic(): void
    {
        self::assertSame('0.00000000', Manatee_Assets::coin_amount(0));
        self::assertSame('0.00000001', Manatee_Assets::coin_amount(1));
        self::assertSame('0.00010000', Manatee_Assets::coin_amount(10000));
        self::assertSame('1.23456789', Manatee_Assets::coin_amount(123456789));
        self::assertSame('21000000.00000000', Manatee_Assets::coin_amount(2100000000000000));
    }

    public function testCashAddrNetworkPrefixIsPreservedInUri(): void
    {
        self::assertSame(
            'bchtest:qexample?amount=0.00025000',
            Manatee_Assets::payment_uri('bch', 'bchtest:qexample', 25000)
        );
        self::assertSame(
            'bchreg:qexample?amount=0.00025000',
            Manatee_Assets::payment_uri('bch', 'bchreg:qexample', 25000)
        );
    }

    public function testMoneroAmountsAndUrisNeverUseBitcoinFormatting(): void
    {
        $atomic = '9007199254740993';
        self::assertSame('9007.199254740993', Manatee_Assets::xmr_coin_amount($atomic));
        self::assertSame(
            '9,007,199,254,740,993 piconero (9007.199254740993 XMR)',
            Manatee_Assets::display_amount('xmr', $atomic)
        );
        $uri = Manatee_Assets::payment_uri('xmr', '5AmoneroAddress', $atomic);
        self::assertSame('monero:5AmoneroAddress?tx_amount=9007.199254740993', $uri);
        self::assertStringNotContainsString('bitcoin:', $uri);
        self::assertStringNotContainsString('sats', Manatee_Assets::display_amount('xmr', $atomic));
    }
}
