<?php
/**
 * Structured Manatee API error.
 *
 * @package Manatee_Bitcoin_Payments
 */

defined( 'ABSPATH' ) || exit;

/**
 * Represents a non-successful response returned by the Manatee API.
 */
class Manatee_API_Exception extends RuntimeException {
	/**
	 * HTTP response status.
	 *
	 * @var int
	 */
	private int $status_code;

	/**
	 * Stable API error code.
	 *
	 * @var string
	 */
	private string $error_code;

	/**
	 * Plan limit identifier, when present.
	 *
	 * @var string
	 */
	private string $limit;

	/**
	 * Current limit usage, when present.
	 *
	 * @var int|null
	 */
	private ?int $current;

	/**
	 * Allowed limit usage, when present.
	 *
	 * @var int|null
	 */
	private ?int $allowed;

	/**
	 * Create a structured API exception.
	 *
	 * @param int      $status_code HTTP response status.
	 * @param string   $error_code Stable API error code.
	 * @param string   $limit       Plan limit identifier.
	 * @param int|null $current     Current limit usage.
	 * @param int|null $allowed     Allowed limit usage.
	 */
	public function __construct(
		int $status_code,
		string $error_code = '',
		string $limit = '',
		?int $current = null,
		?int $allowed = null
	) {
		parent::__construct( sprintf( 'Manatee API returned HTTP %d.', $status_code ) );

		$this->status_code = $status_code;
		$this->error_code  = $error_code;
		$this->limit       = $limit;
		$this->current     = $current;
		$this->allowed     = $allowed;
	}

	/**
	 * Return the HTTP response status.
	 */
	public function get_status_code(): int {
		return $this->status_code;
	}

	/**
	 * Return the stable API error code.
	 */
	public function get_error_code(): string {
		return $this->error_code;
	}

	/**
	 * Return the plan limit identifier.
	 */
	public function get_limit(): string {
		return $this->limit;
	}

	/**
	 * Return the current limit usage, when supplied by the API.
	 */
	public function get_current(): ?int {
		return $this->current;
	}

	/**
	 * Return the allowed limit usage, when supplied by the API.
	 */
	public function get_allowed(): ?int {
		return $this->allowed;
	}

	/**
	 * Check whether the error represents exhausted concurrent payment capacity.
	 */
	public function is_active_webhook_limit(): bool {
		return 402 === $this->status_code
			&& 'plan_limit_exceeded' === $this->error_code
			&& 'active_webhooks' === $this->limit;
	}
}
