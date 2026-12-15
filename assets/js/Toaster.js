/**
 * Short-lived notifications in the corner of the screen.
 */
export class Toaster {
	#container;
	#duration;

	/**
	 * @param {HTMLElement} container Live region that holds the toasts.
	 * @param {number}      duration  Milliseconds before a toast is dismissed.
	 */
	constructor( container, duration = 4500 ) {
		this.#container = container;
		this.#duration = duration;
	}

	success( message ) {
		this.#show( message, 'success' );
	}

	error( message ) {
		this.#show( message, 'error' );
	}

	#show( message, type ) {
		const toast = document.createElement( 'div' );
		toast.className = `lvl-ls-toast lvl-ls-toast--${ type }`;
		toast.textContent = message;

		if ( type === 'error' ) {
			toast.setAttribute( 'role', 'alert' );
		}

		this.#container.append( toast );

		window.setTimeout( () => {
			toast.classList.add( 'lvl-ls-toast--leaving' );
			toast.addEventListener( 'animationend', () => toast.remove(), { once: true } );
		}, this.#duration );
	}
}
