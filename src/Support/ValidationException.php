<?php
/**
 * Domain error raised for invalid admin actions.
 *
 * @package Level\LoginSecurity
 */

declare(strict_types=1);

namespace Level\LoginSecurity\Support;

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Carries a machine-readable code and HTTP status so the REST layer can map it to a WP_Error.
 */
class ValidationException extends \InvalidArgumentException {

	/**
	 * Constructor.
	 *
	 * @param string $error_code Machine-readable code.
	 * @param string $message    Translated, user-facing message.
	 * @param int    $status     HTTP status code.
	 */
	public function __construct(
		public readonly string $error_code,
		string $message,
		public readonly int $status = 400
	) {
		parent::__construct( $message );
	}

	/**
	 * Convert to a WP_Error for REST responses.
	 */
	public function to_wp_error(): \WP_Error {
		return new \WP_Error( 'lvl_login_security_' . $this->error_code, $this->getMessage(), array( 'status' => $this->status ) );
	}
}
