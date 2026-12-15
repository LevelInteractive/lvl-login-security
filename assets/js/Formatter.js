/**
 * Localized date, number and string formatting.
 */
export class Formatter {
	#relative;
	#dateTime;
	#number;

	/**
	 * @param {string|undefined} locale BCP 47 locale, e.g. "en-US".
	 */
	constructor( locale ) {
		this.#relative = new Intl.RelativeTimeFormat( locale, { numeric: 'auto' } );
		this.#dateTime = new Intl.DateTimeFormat( locale, { dateStyle: 'medium', timeStyle: 'short' } );
		this.#number = new Intl.NumberFormat( locale );
	}

	/**
	 * "in 45 minutes", "3 hours ago".
	 *
	 * @param {string} iso ISO 8601 date.
	 * @return {string} Relative time.
	 */
	relative( iso ) {
		const seconds = ( new Date( iso ).getTime() - Date.now() ) / 1000;
		const units = [
			[ 'year', 31536000 ],
			[ 'month', 2592000 ],
			[ 'week', 604800 ],
			[ 'day', 86400 ],
			[ 'hour', 3600 ],
			[ 'minute', 60 ],
		];

		for ( const [ unit, size ] of units ) {
			if ( Math.abs( seconds ) >= size ) {
				return this.#relative.format( Math.round( seconds / size ), unit );
			}
		}

		return this.#relative.format( Math.round( seconds ), 'second' );
	}

	/**
	 * Full local date and time.
	 *
	 * @param {string} iso ISO 8601 date.
	 * @return {string} Formatted date.
	 */
	dateTime( iso ) {
		return this.#dateTime.format( new Date( iso ) );
	}

	number( value ) {
		return this.#number.format( value );
	}

	/**
	 * Fill %s / %1$s placeholders, matching the PHP translations.
	 *
	 * @param {string} template Translated string.
	 * @param {...*}   args     Values.
	 * @return {string} Filled string.
	 */
	sprintf( template, ...args ) {
		let index = 0;

		return template.replace( /%(?:(\d+)\$)?s/g, ( match, position ) => {
			const value = position ? args[ Number( position ) - 1 ] : args[ index++ ];
			return value === undefined ? match : String( value );
		} );
	}
}
