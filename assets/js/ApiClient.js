/**
 * Small wrapper around fetch() for the plugin's REST API.
 * Sends the wp_rest nonce so WordPress cookie authentication accepts the request.
 */
export class ApiClient {
	#baseUrl;
	#nonce;
	#fallbackError;

	/**
	 * @param {string} baseUrl       REST namespace URL, ending in a slash.
	 * @param {string} nonce         wp_rest nonce.
	 * @param {string} fallbackError Message used when the server gives none.
	 */
	constructor( baseUrl, nonce, fallbackError ) {
		this.#baseUrl = baseUrl;
		this.#nonce = nonce;
		this.#fallbackError = fallbackError;
	}

	get( path, params = {} ) {
		return this.#request( 'GET', path, { params } );
	}

	post( path, body = {} ) {
		return this.#request( 'POST', path, { body } );
	}

	delete( path ) {
		return this.#request( 'DELETE', path );
	}

	async #request( method, path, { params = {}, body = null } = {} ) {
		const url = this.#buildUrl( path );

		for ( const [ key, value ] of Object.entries( params ) ) {
			if ( value !== '' && value !== null && value !== undefined ) {
				url.searchParams.set( key, String( value ) );
			}
		}

		let response;

		try {
			response = await fetch( url, {
				method,
				credentials: 'same-origin',
				headers: {
					Accept: 'application/json',
					'X-WP-Nonce': this.#nonce,
					...( body ? { 'Content-Type': 'application/json' } : {} ),
				},
				body: body ? JSON.stringify( body ) : undefined,
			} );
		} catch {
			throw new Error( this.#fallbackError );
		}

		const data = await response.json().catch( () => null );

		if ( ! response.ok ) {
			throw new Error( data?.message || this.#fallbackError );
		}

		return data;
	}

	/**
	 * Supports both pretty permalinks (/wp-json/ns/) and plain ones (?rest_route=/ns/).
	 *
	 * @param {string} path Route relative to the namespace, e.g. "lockouts/5".
	 * @return {URL} Request URL.
	 */
	#buildUrl( path ) {
		const url = new URL( this.#baseUrl, window.location.href );
		const route = url.searchParams.get( 'rest_route' );

		if ( route !== null ) {
			url.searchParams.set( 'rest_route', route + path );
			return url;
		}

		return new URL( path, url );
	}
}
