/**
 * Overview cards and the "Your IP" badge in the header.
 */
export class StatsPanel {
	#root;
	#api;
	#formatter;
	#currentIp;

	/**
	 * @param {HTMLElement} root      App root.
	 * @param {ApiClient}   api       REST client.
	 * @param {Formatter}   formatter Formatter.
	 */
	constructor( root, api, formatter ) {
		this.#root = root;
		this.#api = api;
		this.#formatter = formatter;
		this.#currentIp = root.querySelector( '[data-current-ip]' ).textContent.trim();
	}

	/**
	 * The admin's IP as detected by the server.
	 *
	 * @return {string} IP address.
	 */
	get currentIp() {
		return this.#currentIp;
	}

	async refresh() {
		const stats = await this.#api.get( 'stats' );

		for ( const element of this.#root.querySelectorAll( '[data-stat]' ) ) {
			const value = stats[ element.dataset.stat ];

			if ( typeof value === 'number' ) {
				element.textContent = this.#formatter.number( value );
			}
		}

		this.#currentIp = stats.current_ip;
		this.#root.querySelector( '[data-current-ip]' ).textContent = stats.current_ip;
		this.#root.querySelector( '[data-ip-whitelisted]' ).hidden = ! stats.current_ip_whitelisted;
		this.#root.querySelector( '[data-action="whitelist-self"]' ).hidden = stats.current_ip_whitelisted;
	}
}
