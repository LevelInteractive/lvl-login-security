<?php
/**
 * REST routes for a user's own two-factor settings.
 *
 * @package Level\LoginSecurity
 */

declare(strict_types=1);

namespace Level\LoginSecurity\Rest;

use Level\LoginSecurity\TwoFactor\SetupService;

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Every route acts on the logged-in user only. Cookie-authenticated requests
 * must carry the wp_rest nonce (WordPress checks it before these run).
 */
class TwoFactorController extends RestController {

	/**
	 * Route base.
	 */
	public const BASE = '/two-factor';

	/**
	 * Constructor.
	 *
	 * @param SetupService $setup Setup rules.
	 */
	public function __construct( private readonly SetupService $setup ) {}

	/**
	 * Register routes.
	 */
	public function register_routes(): void {
		$own      = array( $this, 'is_logged_in' );
		$code_arg = array(
			'code' => array(
				'type'              => 'string',
				'required'          => true,
				'maxLength'         => 32,
				'sanitize_callback' => 'sanitize_text_field',
			),
		);

		$routes = array(
			''               => array(
				array( \WP_REST_Server::READABLE, 'status', array() ),
				array( \WP_REST_Server::DELETABLE, 'disable', array() ),
			),
			'/totp'          => array( array( \WP_REST_Server::CREATABLE, 'begin_totp', array() ) ),
			'/totp/confirm'  => array( array( \WP_REST_Server::CREATABLE, 'confirm_totp', $code_arg ) ),
			'/email'         => array( array( \WP_REST_Server::CREATABLE, 'send_email_code', array() ) ),
			'/email/confirm' => array( array( \WP_REST_Server::CREATABLE, 'confirm_email', $code_arg ) ),
			'/backup-codes'  => array( array( \WP_REST_Server::CREATABLE, 'regenerate_backup_codes', array() ) ),
			'/devices'       => array( array( \WP_REST_Server::DELETABLE, 'forget_devices', array() ) ),
		);

		foreach ( $routes as $path => $endpoints ) {
			register_rest_route(
				self::NAMESPACE,
				self::BASE . $path,
				array_map(
					fn ( array $endpoint ): array => array(
						'methods'             => $endpoint[0],
						'callback'            => array( $this, $endpoint[1] ),
						'permission_callback' => $own,
						'args'                => $endpoint[2],
					),
					$endpoints
				)
			);
		}
	}

	/**
	 * Permission callback: any logged-in user, for their own account.
	 */
	public function is_logged_in(): bool {
		return is_user_logged_in();
	}

	/**
	 * GET /two-factor
	 */
	public function status(): \WP_REST_Response|\WP_Error {
		return $this->respond( fn (): array => $this->setup->status( wp_get_current_user() ) );
	}

	/**
	 * DELETE /two-factor
	 */
	public function disable(): \WP_REST_Response|\WP_Error {
		return $this->respond(
			function (): array {
				$this->setup->disable( wp_get_current_user() );

				return $this->setup->status( wp_get_current_user() );
			}
		);
	}

	/**
	 * POST /two-factor/totp
	 */
	public function begin_totp(): \WP_REST_Response|\WP_Error {
		return $this->respond( fn (): array => $this->setup->begin_totp( wp_get_current_user() ) );
	}

	/**
	 * POST /two-factor/totp/confirm
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function confirm_totp( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		return $this->respond(
			fn (): array => $this->with_status( $this->setup->confirm_totp( wp_get_current_user(), (string) $request['code'] ) )
		);
	}

	/**
	 * POST /two-factor/email
	 */
	public function send_email_code(): \WP_REST_Response|\WP_Error {
		return $this->respond(
			function (): array {
				$this->setup->send_email_code( wp_get_current_user() );

				return array( 'sent' => true );
			}
		);
	}

	/**
	 * POST /two-factor/email/confirm
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function confirm_email( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		return $this->respond(
			fn (): array => $this->with_status( $this->setup->confirm_email( wp_get_current_user(), (string) $request['code'] ) )
		);
	}

	/**
	 * POST /two-factor/backup-codes
	 */
	public function regenerate_backup_codes(): \WP_REST_Response|\WP_Error {
		return $this->respond(
			fn (): array => $this->with_status( $this->setup->regenerate_backup_codes( wp_get_current_user() ) )
		);
	}

	/**
	 * DELETE /two-factor/devices
	 */
	public function forget_devices(): \WP_REST_Response|\WP_Error {
		return $this->respond(
			function (): array {
				$this->setup->forget_devices( wp_get_current_user() );

				return $this->setup->status( wp_get_current_user() );
			}
		);
	}

	/**
	 * Status plus any backup codes to show once.
	 *
	 * @param string[] $backup_codes New backup codes, or none.
	 * @return array<string, mixed>
	 */
	private function with_status( array $backup_codes ): array {
		return array(
			'status'      => $this->setup->status( wp_get_current_user() ),
			'backupCodes' => $backup_codes,
		);
	}
}
