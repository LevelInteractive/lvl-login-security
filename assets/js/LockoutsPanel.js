/**
 * Lockouts table (filter, search, pagination, row actions) and the permanent block form.
 */
export class LockoutsPanel {
	#panel;
	#api;
	#formatter;
	#toaster;
	#dialog;
	#i18n;
	#onChange;

	#rows;
	#tableWrap;
	#empty;
	#pagination;
	#rowTemplate;
	#form;

	#status = 'active';
	#search = '';
	#page = 1;
	#pages = 1;
	#lockouts = new Map();
	#searchTimer = 0;
	#requestId = 0;

	/**
	 * @param {Object}        deps
	 * @param {HTMLElement}   deps.panel     Lockouts tab panel.
	 * @param {HTMLTemplateElement} deps.rowTemplate Row template.
	 * @param {ApiClient}     deps.api       REST client.
	 * @param {Formatter}     deps.formatter Formatter.
	 * @param {Toaster}       deps.toaster   Notifications.
	 * @param {ConfirmDialog} deps.dialog    Confirmation dialog.
	 * @param {Object}        deps.i18n      Translated strings.
	 * @param {Function}      deps.onChange  Called after data changes.
	 */
	constructor( { panel, rowTemplate, api, formatter, toaster, dialog, i18n, onChange } ) {
		this.#panel = panel;
		this.#rowTemplate = rowTemplate;
		this.#api = api;
		this.#formatter = formatter;
		this.#toaster = toaster;
		this.#dialog = dialog;
		this.#i18n = i18n;
		this.#onChange = onChange;

		this.#rows = panel.querySelector( '[data-lockout-rows]' );
		this.#tableWrap = panel.querySelector( '[data-lockout-table]' );
		this.#empty = panel.querySelector( '[data-lockout-empty]' );
		this.#pagination = panel.querySelector( '[data-lockout-pagination]' );
		this.#form = panel.querySelector( '[data-block-form]' );
	}

	bind() {
		this.#panel.querySelector( '[data-lockout-filter]' ).addEventListener( 'click', ( event ) => {
			const option = event.target.closest( '[data-status]' );

			if ( option ) {
				this.#setStatus( option );
			}
		} );

		this.#panel.querySelector( '[data-lockout-search]' ).addEventListener( 'input', ( event ) => {
			window.clearTimeout( this.#searchTimer );
			this.#searchTimer = window.setTimeout( () => {
				this.#search = event.target.value.trim();
				this.#page = 1;
				this.load();
			}, 300 );
		} );

		this.#pagination.addEventListener( 'click', ( event ) => {
			const button = event.target.closest( '[data-page]' );

			if ( ! button ) {
				return;
			}

			this.#page += button.dataset.page === 'next' ? 1 : -1;
			this.load();
		} );

		this.#rows.addEventListener( 'click', ( event ) => {
			const button = event.target.closest( '[data-action]' );
			const row = event.target.closest( '[data-id]' );

			if ( button && row ) {
				this.#runAction( button.dataset.action, this.#lockouts.get( Number( row.dataset.id ) ) );
			}
		} );

		this.#form.addEventListener( 'submit', ( event ) => {
			event.preventDefault();
			this.#block();
		} );
	}

	async load() {
		const requestId = ++this.#requestId;
		this.#tableWrap.setAttribute( 'aria-busy', 'true' );

		try {
			const result = await this.#api.get( 'lockouts', {
				status: this.#status,
				search: this.#search,
				page: this.#page,
				per_page: 20,
			} );

			// Ignore responses that arrive after a newer request was sent.
			if ( requestId !== this.#requestId ) {
				return;
			}

			// A deletion can leave us past the last page.
			if ( this.#page > result.pages ) {
				this.#page = result.pages;
				this.load();
				return;
			}

			this.#pages = result.pages;
			this.#render( result.items );
		} catch ( error ) {
			this.#toaster.error( error.message );
		} finally {
			if ( requestId === this.#requestId ) {
				this.#tableWrap.setAttribute( 'aria-busy', 'false' );
			}
		}
	}

	#setStatus( option ) {
		for ( const button of option.parentElement.querySelectorAll( '[data-status]' ) ) {
			button.setAttribute( 'aria-pressed', String( button === option ) );
		}

		this.#status = option.dataset.status;
		this.#page = 1;
		this.load();
	}

	#render( items ) {
		this.#lockouts = new Map( items.map( ( item ) => [ item.id, item ] ) );
		this.#rows.replaceChildren( ...items.map( ( item ) => this.#renderRow( item ) ) );

		this.#empty.hidden = items.length > 0;
		this.#empty.textContent = this.#i18n.noLockouts;

		this.#pagination.hidden = this.#pages <= 1;
		this.#pagination.querySelector( '[data-page="prev"]' ).disabled = this.#page <= 1;
		this.#pagination.querySelector( '[data-page="next"]' ).disabled = this.#page >= this.#pages;
		this.#pagination.querySelector( '[data-page-label]' ).textContent = this.#formatter.sprintf(
			this.#i18n.pageOf,
			this.#page,
			this.#pages
		);
	}

	#renderRow( item ) {
		const row = this.#rowTemplate.content.firstElementChild.cloneNode( true );
		const field = ( name ) => row.querySelector( `[data-field="${ name }"]` );

		row.dataset.id = String( item.id );
		field( 'ip' ).textContent = item.ip;
		field( 'note' ).textContent = item.note;
		field( 'note' ).hidden = ! item.note;
		field( 'username' ).textContent = item.username || '—';

		const reason = field( 'reason' );
		reason.textContent = item.reason_label;
		reason.classList.add( `lvl-ls-badge--${ item.reason.replace( /_/g, '-' ) }` );

		const created = field( 'created' );
		created.textContent = this.#formatter.relative( item.created_at );
		created.title = this.#formatter.dateTime( item.created_at );

		const expires = field( 'expires' );

		if ( item.is_permanent ) {
			const badge = document.createElement( 'span' );
			badge.className = 'lvl-ls-badge lvl-ls-badge--permanent';
			badge.textContent = this.#i18n.permanent;
			expires.append( badge );
		} else if ( item.is_active ) {
			expires.textContent = this.#formatter.relative( item.expires_at );
			expires.title = this.#formatter.dateTime( item.expires_at );
		} else {
			expires.textContent = this.#i18n.expired;
			expires.title = this.#formatter.dateTime( item.expires_at );
			row.classList.add( 'lvl-ls-table__row--muted' );
		}

		// Expired rows are history: unlocking or upgrading them makes no sense.
		row.querySelector( '[data-action="permanent"]' ).hidden = item.is_permanent || ! item.is_active;
		row.querySelector( '[data-action="unlock"]' ).hidden = ! item.is_active;
		// Ranges can't be whitelisted from here; use the whitelist form.
		row.querySelector( '[data-action="whitelist"]' ).hidden = item.ip.includes( '/' ) || ! item.is_active;

		return row;
	}

	async #runAction( action, lockout ) {
		if ( ! lockout ) {
			return;
		}

		const actions = {
			unlock: {
				title: this.#i18n.unlockTitle,
				body: this.#i18n.unlockBody,
				confirmLabel: this.#i18n.unlockConfirm,
				run: () => this.#api.delete( `lockouts/${ lockout.id }` ),
				done: this.#i18n.unlocked,
			},
			permanent: {
				title: this.#i18n.permanentTitle,
				body: this.#i18n.permanentBody,
				confirmLabel: this.#i18n.permanentConfirm,
				danger: true,
				run: () => this.#api.post( `lockouts/${ lockout.id }/permanent` ),
				done: this.#i18n.madePermanent,
			},
			whitelist: {
				title: this.#i18n.whitelistTitle,
				body: this.#i18n.whitelistBody,
				confirmLabel: this.#i18n.whitelistConfirm,
				run: () => this.#api.post( 'whitelist', { ip: lockout.ip } ),
				done: this.#i18n.whitelisted,
			},
		};

		const config = actions[ action ];

		if ( ! config ) {
			return;
		}

		const confirmed = await this.#dialog.ask( {
			title: config.title,
			body: this.#formatter.sprintf( config.body, lockout.ip ),
			confirmLabel: config.confirmLabel,
			danger: config.danger,
		} );

		if ( ! confirmed ) {
			return;
		}

		try {
			await config.run();
			this.#toaster.success( this.#formatter.sprintf( config.done, lockout.ip ) );
			this.#onChange();
		} catch ( error ) {
			this.#toaster.error( error.message );
		}
	}

	async #block() {
		if ( ! this.#form.reportValidity() ) {
			return;
		}

		const data = new FormData( this.#form );
		const submit = this.#form.querySelector( '[type="submit"]' );
		submit.disabled = true;

		try {
			const lockout = await this.#api.post( 'lockouts', {
				ip: String( data.get( 'ip' ) ).trim(),
				note: String( data.get( 'note' ) ).trim(),
			} );

			this.#form.reset();
			this.#toaster.success( this.#formatter.sprintf( this.#i18n.blocked, lockout.ip ) );
			this.#onChange();
		} catch ( error ) {
			this.#toaster.error( error.message );
		} finally {
			submit.disabled = false;
		}
	}
}
