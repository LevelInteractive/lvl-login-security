<?php
/**
 * Lockout REST endpoints.
 *
 * @package Level\LoginSecurity
 */

declare(strict_types=1);

namespace Level\LoginSecurity\Rest;

use Level\LoginSecurity\Lockout\Lockout;
use Level\LoginSecurity\Lockout\LockoutRepository;
use Level\LoginSecurity\Lockout\LockoutService;
use Level\LoginSecurity\Network\ClientIp;
use Level\LoginSecurity\Support\Clock;

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * GET/POST   /lvl-login-security/v1/lockouts
 * POST       /lvl-login-security/v1/lockouts/{id}/permanent
 * DELETE     /lvl-login-security/v1/lockouts/{id}
 */
class LockoutsController extends RestController {

	/**
	 * Constructor.
	 *
	 * @param LockoutService    $service    Lockout rules.
	 * @param LockoutRepository $repository Lockout storage (for listing).
	 * @param ClientIp          $client_ip  Current client IP.
	 * @param Clock             $clock      Time source.
	 */
	public function __construct(
		private readonly LockoutService $service,
		private readonly LockoutRepository $repository,
		private readonly ClientIp $client_ip,
		private readonly Clock $clock
	) {}

	/**
	 * Register routes.
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/lockouts',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'index' ),
					'permission_callback' => array( $this, 'can_manage' ),
					'args'                => array(
						'status'   => array(
							'type'    => 'string',
							'enum'    => LockoutRepository::STATUSES,
							'default' => 'active',
						),
						'search'   => array(
							'type'              => 'string',
							'default'           => '',
							'maxLength'         => 100,
							'sanitize_callback' => 'sanitize_text_field',
						),
						'page'     => array(
							'type'    => 'integer',
							'minimum' => 1,
							'default' => 1,
						),
						'per_page' => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 100,
							'default' => 20,
						),
					),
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
			'/lockouts/(?P<id>\d+)/permanent',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'make_permanent' ),
				'permission_callback' => array( $this, 'can_manage' ),
				'args'                => array( 'id' => $this->id_arg() ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/lockouts/(?P<id>\d+)',
			array(
				'methods'             => \WP_REST_Server::DELETABLE,
				'callback'            => array( $this, 'delete' ),
				'permission_callback' => array( $this, 'can_manage' ),
				'args'                => array( 'id' => $this->id_arg() ),
			)
		);
	}

	/**
	 * Paginated list.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function index( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		return $this->respond(
			function () use ( $request ): array {
				$now      = $this->clock->now();
				$per_page = (int) $request['per_page'];
				$result   = $this->repository->paginate(
					(string) $request['status'],
					(string) $request['search'],
					(int) $request['page'],
					$per_page,
					$now
				);

				return array(
					'items' => array_map( static fn ( Lockout $lockout ): array => $lockout->to_array( $now ), $result['items'] ),
					'total' => $result['total'],
					'pages' => max( 1, (int) ceil( $result['total'] / $per_page ) ),
				);
			}
		);
	}

	/**
	 * Permanently block an IP or range.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function create( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		return $this->respond(
			fn (): array => $this->service
				->block_permanently( (string) $request['ip'], (string) $request['note'], $this->client_ip->get() )
				->to_array( $this->clock->now() ),
			201
		);
	}

	/**
	 * Flag a lockout as permanent.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function make_permanent( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		return $this->respond(
			fn (): array => $this->service->make_permanent( (int) $request['id'] )->to_array( $this->clock->now() )
		);
	}

	/**
	 * Unlock (delete) a lockout.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function delete( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		return $this->respond(
			function () use ( $request ): array {
				$this->service->unlock( (int) $request['id'] );

				return array( 'deleted' => true );
			}
		);
	}
}
