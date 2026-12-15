/**
 * Promise-based confirmation using a native <dialog>.
 */
export class ConfirmDialog {
	#dialog;
	#title;
	#body;
	#confirm;
	#cancel;

	/**
	 * @param {HTMLDialogElement} dialog      Dialog element.
	 * @param {string}            cancelLabel Text for the cancel button.
	 */
	constructor( dialog, cancelLabel ) {
		this.#dialog = dialog;
		this.#title = dialog.querySelector( '[data-dialog-title]' );
		this.#body = dialog.querySelector( '[data-dialog-body]' );
		this.#confirm = dialog.querySelector( '[data-dialog-confirm]' );
		this.#cancel = dialog.querySelector( '[data-dialog-cancel]' );
		this.#cancel.textContent = cancelLabel;
	}

	/**
	 * @param {Object}  options
	 * @param {string}  options.title        Heading.
	 * @param {string}  options.body         Explanation.
	 * @param {string}  options.confirmLabel Confirm button text.
	 * @param {boolean} options.danger       Style the confirm button as destructive.
	 * @return {Promise<boolean>} Whether the user confirmed.
	 */
	ask( { title, body, confirmLabel, danger = false } ) {
		this.#title.textContent = title;
		this.#body.textContent = body;
		this.#confirm.textContent = confirmLabel;
		this.#confirm.classList.toggle( 'lvl-ls-button--danger', danger );
		this.#confirm.classList.toggle( 'lvl-ls-button--primary', ! danger );
		this.#dialog.returnValue = '';

		return new Promise( ( resolve ) => {
			this.#dialog.addEventListener(
				'close',
				() => resolve( this.#dialog.returnValue === 'confirm' ),
				{ once: true }
			);
			this.#dialog.showModal();
			this.#cancel.focus();
		} );
	}
}
