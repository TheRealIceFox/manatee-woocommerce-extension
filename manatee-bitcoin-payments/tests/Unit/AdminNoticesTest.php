<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AdminNoticesTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['manatee_test_options'] = [
            'woocommerce_manatee_bitcoin_settings' => [
                'enabled' => 'yes',
                'api_base_url' => 'https://api.example.test',
                'api_key' => 'api-secret',
                'environment_mode' => 'live',
            ],
        ];
        $GLOBALS['manatee_test_capabilities'] = ['manage_woocommerce' => true];
        $GLOBALS['manatee_test_transients'] = [];
        $GLOBALS['manatee_test_http_requests'] = [];
        $GLOBALS['manatee_test_logs'] = [];
        $GLOBALS['manatee_test_http_response'] = ['status' => 200, 'body' => '{}'];
    }

    #[DataProvider('capacityCases')]
    public function testCapacityWarningReflectsConfiguredEnvironment(string $mode, int $allowed, array $active, bool $warn): void
    {
        $GLOBALS['manatee_test_options']['woocommerce_manatee_bitcoin_settings']['environment_mode'] = $mode;
        $GLOBALS['manatee_test_http_response']['body'] = json_encode([
            'limits' => ['max_active_webhooks' => $allowed],
            'active_payments_with_webhook' => $active,
        ], JSON_THROW_ON_ERROR);

        $html = $this->renderNotice();
        self::assertSame($warn, str_contains($html, 'no active webhook slots are available'));
        if ($warn) {
            self::assertStringContainsString('notice-warning', $html);
            self::assertStringContainsString('Cancel unused pending payments', $html);
            self::assertStringContainsString('3 of 3 in use', $html);
        }
        self::assertCount(1, $GLOBALS['manatee_test_http_requests']);
        self::assertSame('https://api.example.test/v1/usage', $GLOBALS['manatee_test_http_requests'][0]['url']);
    }

    public static function capacityCases(): array
    {
        return [
            'live full' => ['live', 3, ['mainnet' => 3], true],
            'live ignores test capacity' => ['live', 3, ['mainnet' => 1, 'testnet' => 3], false],
            'test full' => ['test', 3, ['testnet' => 3], true],
            'test ignores live capacity' => ['test', 3, ['mainnet' => 3, 'testnet' => 1], false],
            'shared BTC BCH XMR test capacity' => ['test', 3, ['testnet' => 2, 'stagenet' => 1], true],
            'local regtest full' => ['test', 3, ['regtest' => 3], true],
            'unlimited' => ['live', -1, ['mainnet' => 500], false],
            'legacy live' => ['no', 3, ['mainnet' => 3], true],
            'legacy test' => ['yes', 3, ['testnet' => 3], true],
        ];
    }

    public function testZeroCapacityWarnsEvenWithoutActivePayments(): void
    {
        $GLOBALS['manatee_test_http_response']['body'] = '{"limits":{"max_active_webhooks":0},"active_payments_with_webhook":{}}';
        self::assertStringContainsString('0 of 0 in use', $this->renderNotice());
    }

    public function testWarningDisappearsWhenRefreshedUsageHasFreeSlots(): void
    {
        Manatee_Admin_Usage_Overview::cache('https://api.example.test', 'api-secret', [
            'limits' => ['max_active_webhooks' => 3],
            'active_payments_with_webhook' => ['mainnet' => 3],
        ]);
        self::assertStringContainsString('3 of 3 in use', $this->renderNotice());
        self::assertSame([], $GLOBALS['manatee_test_http_requests']);

        Manatee_Admin_Usage_Overview::invalidate('https://api.example.test', 'api-secret');
        $GLOBALS['manatee_test_http_response']['body'] = '{"limits":{"max_active_webhooks":3},"active_payments_with_webhook":{"mainnet":2}}';
        self::assertSame('', $this->renderNotice());
    }

    public function testNoUsageRequestForUnauthorizedUsersOrDisabledGateway(): void
    {
        $GLOBALS['manatee_test_capabilities'] = [];
        self::assertSame('', $this->renderNotice());

        $GLOBALS['manatee_test_capabilities'] = ['manage_woocommerce' => true];
        $GLOBALS['manatee_test_options']['woocommerce_manatee_bitcoin_settings']['enabled'] = 'no';
        self::assertSame('', $this->renderNotice());
        self::assertSame([], $GLOBALS['manatee_test_http_requests']);
    }

    public function testNoRequestWithoutCredentials(): void
    {
        $GLOBALS['manatee_test_options']['woocommerce_manatee_bitcoin_settings']['api_key'] = '';
        self::assertSame('', $this->renderNotice());
        self::assertSame([], $GLOBALS['manatee_test_http_requests']);
    }

    public function testMissingUsageDoesNotClaimExhaustedCapacity(): void
    {
        self::assertSame('', $this->renderNotice());
    }

    public function testApiFailureIsCachedAndDoesNotRenderCapacityWarning(): void
    {
        $GLOBALS['manatee_test_http_response'] = ['status' => 401, 'body' => '{}'];
        self::assertSame('', $this->renderNotice());
        self::assertSame('', $this->renderNotice());
        self::assertCount(1, $GLOBALS['manatee_test_http_requests']);
    }

    private function renderNotice(): string
    {
        ob_start();
        Manatee_Admin_Notices::render_capacity_notice();
        return (string) ob_get_clean();
    }
}
