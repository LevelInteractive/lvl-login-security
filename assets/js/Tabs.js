/**
 * Accessible tabs (WAI-ARIA pattern) that remember the open tab in the URL hash.
 */
export class Tabs {
	#tabs;
	#panels;

	/**
	 * @param {HTMLElement} root Element containing the tabs and panels.
	 */
	constructor( root ) {
		this.#tabs = [ ...root.querySelectorAll( '[role="tab"]' ) ];
		this.#panels = [ ...root.querySelectorAll( '[role="tabpanel"]' ) ];
	}

	bind() {
		for ( const tab of this.#tabs ) {
			tab.addEventListener( 'click', () => this.select( tab.dataset.tab ) );
			tab.addEventListener( 'keydown', ( event ) => this.#onKeydown( event ) );
		}

		const fromHash = window.location.hash.replace( '#', '' );

		if ( this.#tabs.some( ( tab ) => tab.dataset.tab === fromHash ) ) {
			this.select( fromHash, false );
		}
	}

	/**
	 * @param {string}  id          Tab ID (data-tab).
	 * @param {boolean} updateHash  Whether to write the hash.
	 */
	select( id, updateHash = true ) {
		for ( const tab of this.#tabs ) {
			const active = tab.dataset.tab === id;
			tab.setAttribute( 'aria-selected', String( active ) );
			tab.tabIndex = active ? 0 : -1;
		}

		for ( const panel of this.#panels ) {
			panel.hidden = panel.dataset.panel !== id;
		}

		if ( updateHash ) {
			window.history.replaceState( null, '', `#${ id }` );
		}
	}

	#onKeydown( event ) {
		const index = this.#tabs.indexOf( event.currentTarget );
		const last = this.#tabs.length - 1;
		const targets = {
			ArrowRight: index === last ? 0 : index + 1,
			ArrowLeft: index === 0 ? last : index - 1,
			Home: 0,
			End: last,
		};

		if ( ! ( event.key in targets ) ) {
			return;
		}

		event.preventDefault();
		const next = this.#tabs[ targets[ event.key ] ];
		this.select( next.dataset.tab );
		next.focus();
	}
}
