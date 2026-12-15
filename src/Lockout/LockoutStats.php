<?php
/**
 * Dashboard figures.
 *
 * @package Level\LoginSecurity
 */

declare(strict_types=1);

namespace Level\LoginSecurity\Lockout;

use Level\LoginSecurity\Network\ClientIp;
use Level\LoginSecurity\Support\Clock;
use Level\LoginSecurity\Whitelist\WhitelistService;

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Collects the numbers shown at the top of the admin screen.
 */
class LockoutStats {

	/**
	 * Constructor.
	 *
	 * @param LockoutRepository $lockouts  Lockout storage.
	 * @param WhitelistService  $whitelist Whitelist rules.
	 * @param ClientIp          $client_ip Current client IP.
	 * @param Clock             $clock     Time source.
	 */
	public function __construct(
		private readonly LockoutRepository $lockouts,
		private readonly WhitelistService $whitelist,
		private readonly ClientIp $client_ip,
		private readonly Clock $clock
	) {}

	/**
	 * Current figures.
	 *
	 * @return array{active: int, permanent: int, last_24h: int, whitelisted: int, current_ip: string, current_ip_whitelisted: bool}
	 */
	public function collect(): array {
		$now = $this->clock->now();
		$ip  = $this->client_ip->get();

		return array(
			'active'                 => $this->lockouts->count_active( $now ),
			'permanent'              => $this->lockouts->count_permanent(),
			'last_24h'               => $this->lockouts->count_automatic_since( $now - DAY_IN_SECONDS ),
			'whitelisted'            => $this->whitelist->count(),
			'current_ip'             => $ip,
			'current_ip_whitelisted' => $this->whitelist->contains( $ip ),
		);
	}
}
