/**
 * Shows a new set of backup codes once, with copy and download buttons.
 */
export class BackupCodesView {
	#section;
	#list;
	#toaster;
	#i18n;
	#fileHeading;
	#codes = [];

	/**
	 * @param {HTMLElement} section     Section with [data-backup-list] and action buttons.
	 * @param {Object}      toaster     Toaster.
	 * @param {Object}      i18n        Translated strings.
	 * @param {string}      fileHeading First line of the copied or downloaded text.
	 */
	constructor( section, toaster, i18n, fileHeading ) {
		this.#section = section;
		this.#list = section.querySelector( '[data-backup-list]' );
		this.#toaster = toaster;
		this.#i18n = i18n;
		this.#fileHeading = fileHeading;
	}

	/**
	 * @param {function(): void} onDone Called when the user confirms they saved the codes.
	 */
	bind( onDone ) {
		this.#section.addEventListener( 'click', ( event ) => {
			const action = event.target.closest( '[data-action]' )?.dataset.action;

			if ( action === 'backup-copy' ) {
				this.#copy();
			} else if ( action === 'backup-download' ) {
				this.#download();
			} else if ( action === 'backup-done' ) {
				onDone();
			}
		} );
	}

	/**
	 * @param {string[]} codes Codes to show.
	 */
	show( codes ) {
		this.#codes = codes;
		this.#list.replaceChildren(
			...codes.map( ( code ) => {
				const item = document.createElement( 'li' );
				item.textContent = code;
				return item;
			} )
		);
		this.#section.hidden = false;
		this.#section.scrollIntoView( { behavior: 'smooth', block: 'start' } );
	}

	get #text() {
		return `${ this.#fileHeading }\n\n${ this.#codes.join( '\n' ) }\n`;
	}

	async #copy() {
		try {
			await navigator.clipboard.writeText( this.#text );
			this.#toaster.success( this.#i18n.codesCopied );
		} catch {
			this.#toaster.error( this.#i18n.copyFailed );
		}
	}

	#download() {
		const url = URL.createObjectURL( new Blob( [ this.#text ], { type: 'text/plain' } ) );
		const link = document.createElement( 'a' );
		link.href = url;
		link.download = 'backup-codes.txt';
		link.click();
		window.setTimeout( () => URL.revokeObjectURL( url ), 0 );
	}
}
