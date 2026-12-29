/**
 * Screen of one channel.
 */
( function () {
	'use strict';

	const { __, sprintf } = wp.i18n;
	const { h, mount, frag, api, ui, fields, router, bus } = window.fnfe;

	const BOTS = [ 'telegram', 'bale' ];

	/** Tabs of a bot channel. */
	function botTabs( id, active ) {
		return ui.Tabs( {
			label: __( 'Sections', 'blackswan-forms-notifier-for-elementor' ),
			class: 'fnfe-tabs--page',
			active: active,
			tabs: [
				{ id: 'settings', label: __( 'Settings', 'blackswan-forms-notifier-for-elementor' ), icon: 'settings' },
				{ id: 'chats', label: __( 'Chats', 'blackswan-forms-notifier-for-elementor' ), icon: 'chat' },
				{ id: 'admins', label: __( 'Admins', 'blackswan-forms-notifier-for-elementor' ), icon: 'users' },
				{ id: 'connection', label: __( 'Connection', 'blackswan-forms-notifier-for-elementor' ), icon: 'bolt' },
			],
			onSelect: ( tab ) => router.go( tab === 'settings' ? 'channels/' + id : 'bots/' + id + '/' + tab ),
		} );
	}

	/** Header of a channel: tile, state, problems, switch, test. panel may be null. */
	ui.channelHeader = ( shell, id, panel ) => {
		const meta = ui.channelMeta( id );
		const toggle = ui.Switch( {
			checked: meta.enabled,
			/* translators: %s: channel name */
			ariaLabel: sprintf( __( 'Use %s', 'blackswan-forms-notifier-for-elementor' ), meta.label ),
			onChange( on ) {
				ui.toggleChannel( meta, on ).then( () => {
					if ( panel && panel.sync ) {
						panel.sync( 'channels.' + id + '.enabled', on );
					}
				}, ( error ) => {
					toggle.set( ! on );
					ui.fail( error );
				} );
			},
		} );
		shell.header( {
			title: meta.label,
			sub: ui.tx( meta.description ),
			lead: ui.Tile( id, 'l' ),
			crumbs: [ { label: __( 'Channels', 'blackswan-forms-notifier-for-elementor' ), path: 'channels' }, { label: meta.label } ],
			help: { telegram: 'bots-connect', bale: 'bots-connect', sms: 'sms_routing', whatsapp: 'whatsapp', webhook: 'webhooks' }[ id ] || 'channels',
			actions: [
				ui.channelPill( meta ),
				toggle,
				ui.Button( { label: __( 'Send test', 'blackswan-forms-notifier-for-elementor' ), icon: 'send', variant: meta.enabled && meta.ready && ! ( panel && panel.dirty() ) ? 'primary' : 'secondary', onClick: () => testDialog( meta, panel ) } ),
			],
		} );
	};

	function testDialog( meta, panel ) {
		const receivers = panel ? fields.list( panel.get( 'channels.' + meta.id + '.receivers' ) ) : [];
		const typed = meta.capabilities.receivers === 'list';
		const draft = { to: '', text: '' };
		const out = h( 'div', null );
		const grid = h( 'div', { class: 'fnfe-grid' } );
		const other = fields.render( { key: 'to', type: 'text', label: __( 'Address', 'blackswan-forms-notifier-for-elementor' ), attrs: { dir: 'ltr' } }, '', ( text ) => {
			draft.to = text.trim();
		}, {} );
		if ( typed ) {
			const usable = receivers.filter( ( row ) => row.enabled !== false && ! /^[{[]/.test( row.address ) );
			const options = usable.map( ( row ) => ( { value: row.address, label: row.label ? row.label : row.address } ) );
			options.push( { value: '', label: __( 'Another address…', 'blackswan-forms-notifier-for-elementor' ) } );
			draft.to = options[ 0 ].value;
			other.hidden = draft.to !== '';
			grid.appendChild( fields.render( { key: 'pick', type: 'select', label: __( 'Send to', 'blackswan-forms-notifier-for-elementor' ), options: options }, draft.to, ( value ) => {
				draft.to = value;
				other.hidden = value !== '';
			}, {} ) );
			grid.appendChild( other );
		} else {
			grid.appendChild( h( 'p', { class: 'fnfe-field fnfe-field--full fnfe-muted' }, __( 'This channel has one fixed destination.', 'blackswan-forms-notifier-for-elementor' ) ) );
		}
		if ( meta.id === 'sms' || meta.id === 'whatsapp' ) {
			grid.appendChild( fields.render( { key: 'text', type: 'textarea', label: __( 'Text (optional)', 'blackswan-forms-notifier-for-elementor' ), desc: __( 'A pattern text works too.', 'blackswan-forms-notifier-for-elementor' ) }, '', ( text ) => {
				draft.text = text;
			}, {} ) );
		}
		const dialog = ui.Modal( {
			/* translators: %s: channel name */
			title: sprintf( __( 'Send a test through %s', 'blackswan-forms-notifier-for-elementor' ), meta.label ),
			desc: panel && panel.dirty() ? __( 'Uses the values on the screen, also the ones you have not saved.', 'blackswan-forms-notifier-for-elementor' ) : '',
			lead: ui.Tile( meta.id ),
			body: frag( grid, out ),
			footer: [
				ui.Button( { label: __( 'Close', 'blackswan-forms-notifier-for-elementor' ), variant: 'ghost', onClick: () => dialog.close() } ),
				ui.Button( { label: __( 'Send test', 'blackswan-forms-notifier-for-elementor' ), icon: 'send', variant: 'primary', onClick() {
					mount( out, null );
					const overlay = panel ? panel.overlay() : { values: {}, secrets: {} };
					const action = draft.text.trim() && 'test_' + meta.id;
					return ( action
						? api.post( 'channels/' + meta.id + '/action/' + action, { params: { to: draft.to, text: draft.text }, values: overlay.values, secrets: overlay.secrets } )
						: api.post( 'channels/' + meta.id + '/test', { to: draft.to, values: overlay.values, secrets: overlay.secrets } )
					).then( ( result ) => {
						mount( out, ui.Result( result ) );
						bus.emit( 'changed' );
					}, ( error ) => mount( out, ui.Result( { ok: false, message: error.message } ) ) );
				} } ),
			],
		} );
	}

	/** Section that was open last, per channel. */
	const opened = {};

	/**
	 * Side navigation of a form: only the chosen section is on the screen, the others keep their unsaved values.
	 * items: { id, title, el }; current: id to open; onSelect( id ).
	 */
	ui.sections = ( items, current, onSelect ) => {
		const usable = ( item ) => ! item.el.hidden && Boolean( item.title );
		const links = items.map( ( item ) => h( 'a', { href: '#' + item.id, dataset: { id: item.id }, onClick( event ) {
			event.preventDefault();
			event.stopPropagation();
			current = item.id;
			update();
			onSelect( item.id );
			if ( item.el.getBoundingClientRect().top < 0 ) {
				window.scrollTo( 0, 0 );
			}
		} }, item.title ) );
		const el = h( 'nav', { class: 'fnfe-subnav', 'aria-label': __( 'Sections', 'blackswan-forms-notifier-for-elementor' ) }, links );
		let shown = null;
		function update() {
			// A condition of the form may have taken the open section away.
			const active = items.find( ( item ) => item.id === current && usable( item ) ) || items.find( usable );
			items.forEach( ( item, i ) => {
				const on = item === active;
				links[ i ].hidden = ! usable( item );
				item.el.classList.toggle( 'is-closed', ! on );
				if ( on ) {
					links[ i ].setAttribute( 'aria-current', 'true' );
					if ( el.scrollWidth > el.clientWidth ) {
						// On a phone the sections are one row that scrolls sideways.
						links[ i ].scrollIntoView( { block: 'nearest', inline: 'center' } );
					}
					const fold = item.el.querySelector( '.fnfe-fold--card' );
					if ( fold && fold.open && item !== shown ) {
						fold.open();
					}
				} else {
					links[ i ].removeAttribute( 'aria-current' );
				}
			} );
			shown = active;
		}
		update();
		el.update = update;
		/** Open the section that holds a node. */
		el.reveal = ( node ) => {
			const item = items.find( ( one ) => one.el.contains( node ) );
			if ( item ) {
				current = item.id;
				update();
				onSelect( item.id );
			}
		};
		return el;
	};

	/** Gateways that are in use or have an account, as cards that open their fields. */
	function gateways( id, panel, list ) {
		const prefix = 'channels.' + id + '.';
		const used = [];
		const add = ( value ) => fields.list( Array.isArray( value ) ? value : [ value ] ).forEach( ( item ) => item && used.indexOf( item ) === -1 && used.push( item ) );
		[ 'default_provider', 'default_fallbacks', 'provider', 'fallback_provider' ].forEach( ( key ) => add( panel.get( prefix + key ) ) );
		fields.list( panel.get( prefix + 'routes' ) ).forEach( ( row ) => {
			add( row.provider );
			add( row.fallbacks );
		} );
		const shown = list.filter( ( item ) => used.indexOf( item.id ) > -1 || item.configured ).sort( ( a, b ) => ( used.indexOf( b.id ) > -1 ) - ( used.indexOf( a.id ) > -1 ) );
		if ( ! shown.length ) {
			return null;
		}
		return h( 'div', { class: 'fnfe-gateways' }, shown.map( ( item ) => h(
			'button',
			{ type: 'button', class: 'fnfe-gateway', 'aria-pressed': panel.get( prefix + 'edit_provider' ) === item.id, onClick: () => panel.set( prefix + 'edit_provider', item.id ) },
			h( 'span', { class: 'fnfe-gateway__name' }, item.label ),
			h( 'span', { class: 'fnfe-gateway__line' }, used.indexOf( item.id ) === 0 ? ui.Badge( __( 'Default', 'blackswan-forms-notifier-for-elementor' ), 'info' ) : used.indexOf( item.id ) > 0 ? ui.Badge( __( 'In use', 'blackswan-forms-notifier-for-elementor' ), 'mute' ) : null, item.configured ? ui.Badge( __( 'Account set', 'blackswan-forms-notifier-for-elementor' ), 'ok', 'check' ) : ui.Badge( __( 'Account missing', 'blackswan-forms-notifier-for-elementor' ), 'warn', 'alert' ), item.supports && item.supports.pattern ? ui.Badge( __( 'Patterns', 'blackswan-forms-notifier-for-elementor' ), 'mute' ) : null )
		) ) );
	}

	/** Request body an endpoint receives, for the webhook screen. */
	function payloadCard() {
		const sample = { event: 'submission.created', delivery: '8f14e45fceea167a5a36dedd4bea2543', sent_at: '2026-01-01T10:00:00Z', site: { name: 'Example', url: 'https://example.com' }, form: { id: 12, key: '45:a1b2c3d', name: 'Contact', source: 'pro' }, submission: { id: 981, status: 'new', lang: 'en', page_url: 'https://example.com/contact/' }, fields: { name: 'Sara', email: 'sara@example.com' }, fields_meta: [ { id: 'name', label: 'Name', type: 'text', value: 'Sara' } ], files: [], text: '…' };
		return h( 'section', { class: 'fnfe-card' }, ui.Fold( { class: 'fnfe-fold--card', title: __( 'What an endpoint receives', 'blackswan-forms-notifier-for-elementor' ), desc: __( 'Standard JSON body.', 'blackswan-forms-notifier-for-elementor' ) }, ui.Code( JSON.stringify( sample, null, 2 ), 'json' ) ) );
	}

	window.fnfe.screens.register( 'channels/:id', {
		title: __( 'Channel', 'blackswan-forms-notifier-for-elementor' ),
		cap: 'manage',
		render( container, params, shell ) {
			const id = params.id;
			let panel = null;
			let nav = null;
			const extra = [];
			let alive = true;
			let providers = [];
			const slot = h( 'div', { class: 'fnfe-gatewayslot' } );
			const meta = ui.channelMeta( id );
			if ( ! meta ) {
				shell.header( { title: __( 'Channel', 'blackswan-forms-notifier-for-elementor' ), crumbs: [ { label: __( 'Channels', 'blackswan-forms-notifier-for-elementor' ), path: 'channels' }, { label: id } ] } );
				mount( container, ui.Empty( { icon: 'channels', title: __( 'This channel does not exist', 'blackswan-forms-notifier-for-elementor' ), text: __( 'The plugin that added it may be inactive.', 'blackswan-forms-notifier-for-elementor' ), actions: ui.Button( { label: __( 'All channels', 'blackswan-forms-notifier-for-elementor' ), href: '#/channels' } ) } ) );
				return null;
			}
			ui.channelHeader( shell, id, null );
			const body = h( 'div', null, ui.Skeleton( 'form', 6 ) );
			mount( container, frag( BOTS.indexOf( id ) > -1 ? botTabs( id, 'settings' ) : null, body ) );

			const problems = h( 'div', null );
			const drawProblems = () => {
				const now = ui.channelMeta( id );
				mount( problems, now && now.enabled && now.problems.length ? ui.Callout( 'warning', h( 'ul', { class: 'fnfe-list-plain' }, now.problems.map( ( text ) => h( 'li', null, text ) ) ), { title: __( 'Not ready to send', 'blackswan-forms-notifier-for-elementor' ) } ) : null );
			};

			function load() {
				mount( body, ui.Skeleton( 'form', 6 ) );
				Promise.all( [ api.get( 'channels/' + id ), api.get( 'settings', { tab: id } ) ] ).then( ( pair ) => {
					if ( ! alive ) {
						return;
					}
					// The switch of the channel lives in the header.
					const enabledKey = 'channels.' + id + '.enabled';
					let sections = pair[ 0 ].sections.map( ( section ) => Object.assign( {}, section, { fields: section.fields.filter( ( field ) => field.key !== enabledKey ) } ) ).filter( ( section ) => section.fields.length );
					sections = wp.hooks.applyFilters( 'fnfe.channelScreen.sections', sections, id );
					panel = fields.panel( {
						shell: shell,
						channel: id,
						sections: sections,
						data: pair[ 1 ],
						onSaved: () => ui.refreshChannels(),
						onAction: ( action ) => ( action.id === 'connect' ? ui.refreshChannels() : null ),
						onDraw: place,
					} );
					extra.length = 0;
					if ( id === 'webhook' ) {
						extra.push( { id: 'fnfe-s-payload', title: __( 'What an endpoint receives', 'blackswan-forms-notifier-for-elementor' ), el: payloadCard() } );
					}
					mount( body, h( 'div', { class: 'fnfe-split' }, h( 'div', { class: 'fnfe-split__side' } ), h( 'div', { class: 'fnfe-split__main' }, problems, panel.el, extra.map( ( item ) => item.el ) ) ) );
					drawProblems();
					place();
					ui.channelHeader( shell, id, panel );
					if ( sections.some( ( section ) => section.id === id + '_providers' ) ) {
						api.get( 'providers/' + id ).then( ( data ) => {
							providers = data.items;
							place();
						}, () => {} );
					}
				}, ( error ) => alive && mount( body, ui.ErrorState( error, load ) ) );
			}

			/** Navigation and gateway cards follow every redraw of the form. */
			function place() {
				const side = body.querySelector( '.fnfe-split__side' );
				if ( ! panel || ! side ) {
					return;
				}
				nav = ui.sections( panel.sections.concat( extra ), opened[ id ], ( section ) => {
					opened[ id ] = section;
				} );
				mount( side, nav );
				nav.update();
				const section = panel.el.querySelector( '#fnfe-s-' + id + '_providers .fnfe-grid' );
				if ( section && providers.length ) {
					mount( slot, gateways( id, panel, providers ) );
					section.parentNode.insertBefore( slot, section );
				}
			}

			const offs = [
				bus.on( 'channels', () => {
					if ( panel && ui.channelMeta( id ) ) {
						ui.channelHeader( shell, id, panel );
						drawProblems();
					}
				} ),
				bus.on( 'reveal', ( info ) => nav && nav.reveal( info.el ) ),
				bus.on( 'draft', ( info ) => {
					if ( nav ) {
						nav.update();
					}
					if ( panel && providers.length && info && /provider|fallbacks|routes/.test( info.key || '' ) ) {
						mount( slot, gateways( id, panel, providers ) );
					}
				} ),
			];
			load();
			return () => {
				alive = false;
				offs.forEach( ( off ) => off() );
			};
		},
	} );

	ui.botTabs = botTabs;
}() );
