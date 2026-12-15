/**
 * A small form that collects a one-time code and hands it to a callback.
 */
export class CodeForm {
	#form;
	#input;

	/**
	 * @param {HTMLFormElement} form Form with an input named "code".
	 */
	constructor( form ) {
		this.#form = form;
		this.#input = form.elements.namedItem( 'code' );
	}

	/**
	 * @param {function(string): Promise<void>} onSubmit Receives the code without spaces.
	 */
	bind( onSubmit ) {
		this.#form.addEventListener( 'submit', async ( event ) => {
			event.preventDefault();

			this.#setBusy( true );

			try {
				await onSubmit( this.#input.value.replace( /\s+/g, '' ) );
			} finally {
				this.#setBusy( false );
			}
		} );
	}

	reset() {
		this.#input.value = '';
	}

	focus() {
		this.#input.focus();
	}

	#setBusy( busy ) {
		this.#form.setAttribute( 'aria-busy', String( busy ) );

		for ( const button of this.#form.querySelectorAll( 'button' ) ) {
			button.disabled = busy;
		}
	}
}
