<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class LoggerTest extends TestCase
{
    public function testSensitiveContextKeysAreRedactedRecursively(): void
    {
        $GLOBALS['manatee_test_logs'] = [];

        $logger = new Manatee_Logger(true);
        $logger->error('test', [
            'api_key' => 'secret',
            'Authorization' => 'Bearer token',
            'nested' => [
                'webhook_secret' => 'secret',
                'signature' => str_repeat('a', 64),
            ],
        ]);

        $context = $GLOBALS['manatee_test_logs'][0]['context']['context'];
        self::assertSame('***', $context['api_key']);
        self::assertSame('***', $context['Authorization']);
        self::assertSame('***', $context['nested']['webhook_secret']);
        self::assertSame('***', $context['nested']['signature']);
    }

    public function testBearerAndLongSecretLikeStringsAreRedacted(): void
    {
        $logger = new Manatee_Logger(true);

        self::assertSame('Bearer ***', $logger->redact('Bearer verylongtokenvalue'));
        self::assertSame('***', $logger->redact(str_repeat('a', 64)));
    }
}
