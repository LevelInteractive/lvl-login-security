<?php
/**
 * Whitelist REST endpoints.
 *
 * @package Level\LoginSecurity
 */

declare(strict_types=1);

namespace Level\LoginSecurity\Rest;

use Level\LoginSecurity\Whitelist\WhitelistEntry;
use Level\LoginSecurity\Whitelist\WhitelistService;

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * GET/POST /lvl-login-security/v1/whitelist
 * DELETE   /lvl-login-security/v1/whitelist/{id}
 */
class WhitelistController extends RestController {

	/**
	 * Constructor.
	 *
	 * @param WhitelistService $service Whitelist rules.
	 */
	public function __construct( private readonly WhitelistService $service ) {}

	/**
	 * Register routes.
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/whitelist',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'index' ),
					'permission_callback' => array( $this, 'can_manage' ),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create' ),
					'permission_callback' => array( $this, 'can_manage' ),
					'args'                => array(
						'ip'   => $this->ip_arg(),
						'note' => $this->note_arg(),
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/whitelist/(?P<id>\d+)',
			array(
				array(
					'methods'             => \WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update' ),
					'permission_callback' => array( $this, 'can_manage' ),
					'args'                => array(
						'id'   => $this->id_arg(),
						'note' => array_merge( $this->note_arg(), array( 'required' => true ) ),
					),
				),
				array(
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete' ),
					'permission_callback' => array( $this, 'can_manage' ),
					'args'                => array( 'id' => $this->id_arg() ),
				),
			)
		);
	}

	/**
	 * All entries.
	 */
	public function index(): \WP_REST_Response|\WP_Error {
		return $this->respond(
			fn (): array => array(
				'items' => array_map( static fn ( WhitelistEntry $entry ): array => $entry->to_array(), $this->service->all() ),
			)
		);
	}

	/**
	 * Add an entry.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function create( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		return $this->respond(
			fn (): array => $this->service->add( (string) $request['ip'], (string) $request['note'] )->to_array(),
			201
		);
	}

	/**
	 * Change an entry's note.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function update( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		return $this->respond(
			fn (): array => $this->service->update_note( (int) $request['id'], (string) $request['note'] )->to_array()
		);
	}

	/**
	 * Remove an entry.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function delete( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		return $this->respond(
			function () use ( $request ): array {
				$this->service->remove( (int) $request['id'] );

				return array( 'deleted' => true );
			}
		);
	}
}
