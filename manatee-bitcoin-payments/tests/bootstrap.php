<?php

declare(strict_types=1);

if (!defined('ABSPATH')) {
    define('ABSPATH', __DIR__);
}
define('MINUTE_IN_SECONDS', 60);
define('WEEK_IN_SECONDS', 7 * 24 * 60 * 60);

$GLOBALS['manatee_test_http_requests'] = [];
$GLOBALS['manatee_test_http_response'] = [
    'status' => 200,
    'body' => '{}',
];
$GLOBALS['manatee_test_logs'] = [];
$GLOBALS['manatee_test_options'] = [];
$GLOBALS['manatee_test_orders'] = [];
$GLOBALS['manatee_test_transients'] = [];
$GLOBALS['manatee_test_stock_increases'] = [];
$GLOBALS['manatee_test_stock_reductions'] = [];
$GLOBALS['manatee_test_notices'] = [];
$GLOBALS['manatee_test_cart_emptied'] = false;
$GLOBALS['manatee_test_timezone'] = new DateTimeZone('UTC');

class WP_Error
{
    public function __construct(private readonly string $message)
    {
    }

    public function get_error_message(): string
    {
        return $this->message;
    }
}

class WC_Order
{
    private array $meta = [];
    private array $notes = [];
    private array $statusUpdates = [];
    private bool $saved = false;
    private bool $paymentCompleted = false;

    public function __construct(
        private readonly int $id = 1,
        private string $status = 'pending',
        private bool $paid = false,
        private string $total = '49.99',
        private string $currency = 'EUR',
        private string $orderKey = 'wc_order_key',
        private string $paymentMethod = 'manatee_bitcoin'
    ) {
    }

    public function read_meta_data($force_read = false): void
    {
    }

    public function get_meta($key, $single = true)
    {
        return $this->meta[$key] ?? '';
    }

    public function update_meta_data($key, $value): void
    {
        $this->meta[$key] = $value;
    }

    public function get_id(): int
    {
        return $this->id;
    }

    public function get_total(): string
    {
        return $this->total;
    }

    public function get_currency(): string
    {
        return $this->currency;
    }

    public function get_order_key(): string
    {
        return $this->orderKey;
    }

    public function get_payment_method(): string
    {
        return $this->paymentMethod;
    }

    public function has_status($status): bool
    {
        $statuses = is_array($status) ? $status : [$status];
        return in_array($this->status, $statuses, true);
    }

    public function update_status(string $status, string $note = ''): void
    {
        $this->status = $status;
        $this->statusUpdates[] = $status;
    }

    public function get_status(): string
    {
        return $this->status;
    }

    public function is_paid(): bool
    {
        return $this->paid;
    }

    public function payment_complete($transaction_id = ''): void
    {
        $this->paid = true;
        $this->paymentCompleted = true;
        $this->status = 'processing';
    }

    public function was_payment_completed(): bool
    {
        return $this->paymentCompleted;
    }

    public function add_order_note(string $note): void
    {
        $this->notes[] = $note;
    }

    public function get_notes(): array
    {
        return $this->notes;
    }

    public function get_status_updates(): array
    {
        return $this->statusUpdates;
    }

    public function save(): void
    {
        $this->saved = true;
    }

    public function was_saved(): bool
    {
        return $this->saved;
    }
}

class WC_Payment_Gateway
{
    public string $id = '';
    public string $icon = '';
    public bool $has_fields = false;
    public string $method_title = '';
    public string $method_description = '';
    public array $supports = [];
    public array $form_fields = [];
    public string $title = '';
    public string $description = '';
    public string $enabled = 'no';
    protected array $settings = [];

    public function init_settings(): void
    {
        $this->settings = get_option('woocommerce_' . $this->id . '_settings', []);
    }

    public function get_option($key, $default = '')
    {
        return $this->settings[$key] ?? $default;
    }

    public function get_field_key($key): string
    {
        return 'woocommerce_' . $this->id . '_' . $key;
    }

    public function process_admin_options(): bool
    {
        return true;
    }

    public function is_available(): bool
    {
        return 'yes' === $this->enabled;
    }

    public function get_return_url(WC_Order $order): string
    {
        return 'https://shop.example.test/order-received/' . $order->get_id();
    }
}

class WP_REST_Request
{
    public function __construct(private readonly string $body, private readonly array $headers = [], private readonly array $params = [])
    {
    }

    public function get_body(): string
    {
        return $this->body;
    }

    public function get_header(string $name): string
    {
        $normalized = strtolower($name);
        foreach ($this->headers as $header => $value) {
            if (strtolower((string) $header) === $normalized) {
                return (string) $value;
            }
        }

        return '';
    }

    public function get_param(string $name)
    {
        return $this->params[$name] ?? null;
    }
}

class WP_REST_Response
{
    public function __construct(private readonly array $data, private readonly int $status)
    {
    }

    public function get_data(): array
    {
        return $this->data;
    }

    public function get_status(): int
    {
        return $this->status;
    }
}

if (!function_exists('sanitize_text_field')) {
    function sanitize_text_field($value): string
    {
        return trim(strip_tags((string) $value));
    }
}

if (!function_exists('__')) {
    function __($text, $domain = 'default'): string
    {
        return (string) $text;
    }
}

if (!function_exists('_n')) {
    function _n($single, $plural, $number, $domain = 'default'): string
    {
        return 1 === (int) $number ? (string) $single : (string) $plural;
    }
}

if (!function_exists('add_action')) {
    function add_action($hook_name, $callback, $priority = 10, $accepted_args = 1): void
    {
    }
}

if (!function_exists('current_user_can')) {
    function current_user_can($capability): bool
    {
        return $GLOBALS['manatee_test_capabilities'][$capability] ?? false;
    }
}

if (!function_exists('delete_transient')) {
    function delete_transient($transient): bool
    {
        unset($GLOBALS['manatee_test_transients'][$transient]);
        return true;
    }
}

if (!function_exists('get_option')) {
    function get_option($option, $default = false)
    {
        return $GLOBALS['manatee_test_options'][$option] ?? $default;
    }
}

if (!function_exists('get_transient')) {
    function get_transient($transient)
    {
        return $GLOBALS['manatee_test_transients'][$transient] ?? false;
    }
}

if (!function_exists('set_transient')) {
    function set_transient($transient, $value, $expiration = 0): bool
    {
        $GLOBALS['manatee_test_transients'][$transient] = $value;
        return true;
    }
}

if (!function_exists('sanitize_key')) {
    function sanitize_key($value): string
    {
        return preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) $value)) ?? '';
    }
}

if (!function_exists('esc_url_raw')) {
    function esc_url_raw($value): string
    {
        return trim((string) $value);
    }
}

if (!function_exists('wp_parse_url')) {
    function wp_parse_url($url, $component = -1)
    {
        return parse_url((string) $url, $component);
    }
}

if (!function_exists('esc_html')) {
    function esc_html($value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('esc_html__')) {
    function esc_html__($text, $domain = 'default'): string
    {
        return esc_html($text);
    }
}

if (!function_exists('esc_attr__')) {
    function esc_attr__($text, $domain = 'default'): string
    {
        return esc_html($text);
    }
}

if (!function_exists('esc_attr')) {
    function esc_attr($value): string
    {
        return esc_html($value);
    }
}

if (!function_exists('esc_html_e')) {
    function esc_html_e($text, $domain = 'default'): void
    {
        echo esc_html($text);
    }
}

if (!function_exists('esc_url')) {
    function esc_url($value, $protocols = null): string
    {
        return esc_html($value);
    }
}

if (!function_exists('wp_kses_post')) {
    function wp_kses_post($value): string
    {
        return (string) $value;
    }
}

if (!function_exists('wpautop')) {
    function wpautop($value): string
    {
        return '<p>' . (string) $value . '</p>';
    }
}

if (!function_exists('wp_unslash')) {
    function wp_unslash($value)
    {
        return $value;
    }
}

if (!function_exists('checked')) {
    function checked($checked, $current = true, $display = true): string
    {
        $result = (string) $checked === (string) $current ? 'checked="checked"' : '';
        if ($display) {
            echo $result;
        }

        return $result;
    }
}

if (!function_exists('number_format_i18n')) {
    function number_format_i18n($number): string
    {
        return number_format((float) $number, 0, '.', ',');
    }
}

if (!function_exists('wp_date')) {
    function wp_date($format, $timestamp = null, $timezone = null): string
    {
        $timestamp = null === $timestamp ? time() : (int) $timestamp;
        $timezone = $timezone instanceof DateTimeZone
            ? $timezone
            : $GLOBALS['manatee_test_timezone'];

        return (new DateTimeImmutable('@' . $timestamp))
            ->setTimezone($timezone)
            ->format((string) $format);
    }
}

if (!function_exists('absint')) {
    function absint($value): int
    {
        return abs((int) $value);
    }
}

if (!function_exists('untrailingslashit')) {
    function untrailingslashit($value): string
    {
        return rtrim((string) $value, '/');
    }
}

if (!function_exists('rest_url')) {
    function rest_url($path = ''): string
    {
        return 'https://shop.example.test/wp-json/' . ltrim((string) $path, '/');
    }
}

if (!function_exists('admin_url')) {
    function admin_url($path = ''): string
    {
        return 'https://shop.example.test/wp-admin/' . ltrim((string) $path, '/');
    }
}

if (!function_exists('wp_nonce_url')) {
    function wp_nonce_url($url, $action = -1, $name = '_wpnonce'): string
    {
        return (string) $url . '&amp;_wpnonce=test-nonce';
    }
}

if (!function_exists('wp_json_encode')) {
    function wp_json_encode($value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR);
    }
}

if (!function_exists('is_wp_error')) {
    function is_wp_error($value): bool
    {
        return $value instanceof WP_Error;
    }
}

if (!function_exists('wp_remote_post')) {
    function wp_remote_post($url, $args)
    {
        $GLOBALS['manatee_test_http_requests'][] = [
            'method' => 'POST',
            'url' => $url,
            'args' => $args,
        ];

        return $GLOBALS['manatee_test_http_response'];
    }
}

if (!function_exists('wp_remote_get')) {
    function wp_remote_get($url, $args)
    {
        $GLOBALS['manatee_test_http_requests'][] = [
            'method' => 'GET',
            'url' => $url,
            'args' => $args,
        ];

        return $GLOBALS['manatee_test_http_response'];
    }
}

if (!function_exists('wp_remote_retrieve_response_code')) {
    function wp_remote_retrieve_response_code($response): int
    {
        return (int) ($response['status'] ?? 0);
    }
}

if (!function_exists('wp_remote_retrieve_body')) {
    function wp_remote_retrieve_body($response): string
    {
        return (string) ($response['body'] ?? '');
    }
}

if (!function_exists('wc_get_logger')) {
    function wc_get_logger(): object
    {
        return new class {
            public function log(string $level, string $message, array $context = []): void
            {
                $GLOBALS['manatee_test_logs'][] = compact('level', 'message', 'context');
            }
        };
    }
}

if (!function_exists('wc_get_order')) {
    function wc_get_order($order_id)
    {
        return $GLOBALS['manatee_test_orders'][(int) $order_id] ?? false;
    }
}

if (!function_exists('wc_add_notice')) {
    function wc_add_notice($message, $notice_type = 'success'): void
    {
        $GLOBALS['manatee_test_notices'][] = [
            'message' => (string) $message,
            'type' => (string) $notice_type,
        ];
    }
}

if (!function_exists('wc_get_orders')) {
    function wc_get_orders(array $args): array
    {
        $metaKey = $args['meta_key'] ?? null;
        $metaValue = $args['meta_value'] ?? null;

        foreach ($GLOBALS['manatee_test_orders'] as $order) {
            if ($order instanceof WC_Order && $metaKey !== null && $order->get_meta($metaKey, true) === $metaValue) {
                return [($args['return'] ?? 'objects') === 'ids' ? $order->get_id() : $order];
            }
        }

        return [];
    }
}

if (!function_exists('wc_get_order_statuses')) {
    function wc_get_order_statuses(): array
    {
        return [
            'wc-pending' => 'Pending payment',
            'wc-on-hold' => 'On hold',
            'wc-processing' => 'Processing',
            'wc-completed' => 'Completed',
            'wc-cancelled' => 'Cancelled',
            'wc-failed' => 'Failed',
        ];
    }
}

if (!function_exists('wc_maybe_increase_stock_levels')) {
    function wc_maybe_increase_stock_levels($order_id): void
    {
        $GLOBALS['manatee_test_stock_increases'][] = (int) $order_id;
    }
}

if (!function_exists('wc_reduce_stock_levels')) {
    function wc_reduce_stock_levels($order_id): void
    {
        $GLOBALS['manatee_test_stock_reductions'][] = (int) $order_id;
    }
}

if (!function_exists('WC')) {
    function WC(): object
    {
        return new class () {
            public object $cart;

            public function __construct()
            {
                $this->cart = new class () {
                    public function empty_cart(): void
                    {
                        $GLOBALS['manatee_test_cart_emptied'] = true;
                    }
                };
            }
        };
    }
}

require_once __DIR__ . '/../includes/class-manatee-logger.php';
require_once __DIR__ . '/../includes/class-manatee-assets.php';
require_once __DIR__ . '/../includes/class-manatee-api-exception.php';
require_once __DIR__ . '/../includes/class-manatee-api-client.php';
require_once __DIR__ . '/../includes/class-manatee-admin-actions.php';
require_once __DIR__ . '/../includes/class-manatee-admin-usage-overview.php';
require_once __DIR__ . '/../includes/class-manatee-order-meta.php';
require_once __DIR__ . '/../includes/class-manatee-qr-code.php';
require_once __DIR__ . '/../includes/class-manatee-webhook-lock.php';
require_once __DIR__ . '/../includes/class-manatee-webhook-controller.php';
require_once __DIR__ . '/../includes/class-manatee-bitcoin-gateway.php';
require_once __DIR__ . '/../includes/class-manatee-admin-notices.php';

require_once __DIR__ . '/Fixtures/WebhookDatabase.php';
