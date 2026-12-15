<?php
declare(strict_types=1);

namespace Level\LoginSecurity\Tests\Unit\TwoFactor;

use Level\LoginSecurity\TwoFactor\UserState;

/**
 * UserState backed by an array instead of user meta.
 */
final class InMemoryUserState extends UserState {

	/**
	 * Stored values: [user_id][key] => value.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public array $data = array();

	public function get( int $user_id, string $key, mixed $fallback = null ): mixed {
		return $this->data[ $user_id ][ $key ] ?? $fallback;
	}

	public function set( int $user_id, string $key, mixed $value ): void {
		$this->data[ $user_id ][ $key ] = $value;
	}

	public function delete( int $user_id, string $key ): void {
		unset( $this->data[ $user_id ][ $key ] );
	}
}
