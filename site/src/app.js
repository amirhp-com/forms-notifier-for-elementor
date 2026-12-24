( () => {
	'use strict';
	const S = window.SITE;
	const $ = ( s, r = document ) => r.querySelector( s );
	const $$ = ( s, r = document ) => Array.from( r.querySelectorAll( s ) );
	const root = document.documentElement;

	/* ---------- theme ---------- */
	$( '.theme-btn' )?.addEventListener( 'click', () => {
		const next = root.dataset.theme === 'dark' ? 'light' : 'dark';
		root.dataset.theme = next;
		localStorage.setItem( 'theme', next );
	} );

	/* ---------- offline cache ---------- */
	if ( 'serviceWorker' in navigator && location.protocol === 'https:' ) {
		addEventListener( 'load', () => navigator.serviceWorker.register( S.base + 'sw.js', { scope: S.base } ).catch( () => {} ) );
	}

	/* ---------- all guides in one request ---------- */
	let bundle = null;
	let loading = null;
	const load = () => loading || ( loading = fetch( S.base + 'docs.json?v=' + S.v ).then( ( r ) => r.json() ).then( ( j ) => ( bundle = j ) ).catch( () => { loading = null; return null; } ) );
	( window.requestIdleCallback || ( ( f ) => setTimeout( f, 300 ) ) )( load );

	/* ---------- moving between guides without reloading ---------- */
	const article = $( 'article.prose' );
	const isDocs = !! article;

	const routeOf = ( url ) => {
		if ( url.origin !== location.origin || ! url.pathname.startsWith( S.base + 'docs/' ) ) return null;
		let r = url.pathname.slice( S.base.length ).replace( /index\.html$/, '' );
		if ( ! r.endsWith( '/' ) ) r += '/';
		return r;
	};

	function scrollToHash( hash ) {
		const id = hash ? decodeURIComponent( hash.slice( 1 ) ) : '';
		const el = id && document.getElementById( id );
		if ( el ) el.scrollIntoView();
		else scrollTo( 0, 0 );
	}

	function show( route, hash, push ) {
		const d = bundle && bundle.docs[ route ];
		if ( ! d ) return false;
		if ( push ) {
			history.replaceState( { ...( history.state || {} ), y: scrollY }, '' );
			history.pushState( { route }, '', S.base + route + ( hash || '' ) );
		}
		article.innerHTML = d.html;
		article.dataset.route = route;
		$( 'aside.toc' ).innerHTML = d.toc;
		root.lang = d.lang;
		root.dir = d.dir;
		document.title = d.title + ' · BlackSwan Forms Notifier for Elementor';
		$$( '.side a' ).forEach( ( a ) => {
			if ( routeOf( new URL( a.href ) ) === route ) a.setAttribute( 'aria-current', 'page' );
			else a.removeAttribute( 'aria-current' );
		} );
		const i = bundle.order.indexOf( route );
		const link = ( r, cls, label ) => r ? `<a class="${ cls }" href="${ S.base + r }"><span>${ label }</span><strong>${ esc( bundle.docs[ r ].label ) }</strong></a>` : '<span></span>';
		const edit = d.path === 'docs/' ? '' : `<p class="edit"><a href="https://github.com/${ S.repo }/blob/main/${ d.path }" rel="noopener">${ d.lang === 'fa' ? 'این صفحه در گیت‌هاب' : 'View this page on GitHub' }</a></p>`;
		$( '.after' ).innerHTML = edit + `<nav class="pager" aria-label="Previous and next guide">${ link( bundle.order[ i - 1 ], 'prev', 'Previous' ) }${ link( bundle.order[ i + 1 ], 'next', 'Next' ) }</nav>`;
		enhance();
		closeSide();
		if ( push ) {
			scrollToHash( hash );
			$( 'main' ).focus( { preventScroll: true } );
		}
		return true;
	}

	const esc = ( s ) => String( s ).replace( /[&<>"]/g, ( c ) => ( { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[ c ] ) );

	if ( isDocs ) {
		history.replaceState( { route: article.dataset.route }, '' );
		document.addEventListener( 'click', async ( e ) => {
			const a = e.target.closest( 'a[href]' );
			if ( ! a || e.defaultPrevented || e.button || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || a.target || a.hasAttribute( 'download' ) ) return;
			const url = new URL( a.href );
			const route = routeOf( url );
			if ( ! route ) return;
			if ( route === article.dataset.route && url.hash ) return; // same page: let the browser jump
			e.preventDefault();
			if ( ! bundle ) await load();
			if ( ! show( route, url.hash, true ) ) location.href = url.href;
		} );
		addEventListener( 'popstate', async ( e ) => {
			const route = routeOf( new URL( location.href ) );
			if ( ! route || route === article.dataset.route ) return;
			if ( ! bundle ) await load();
			if ( show( route, '', false ) ) scrollTo( 0, ( e.state && e.state.y ) || 0 );
			else location.reload();
		} );
	}

	/* ---------- page details: copy buttons, current section ---------- */
	let spy;
	function enhance() {
		$$( '.prose pre' ).forEach( ( pre ) => {
			if ( pre.querySelector( '.copy' ) ) return;
			const b = document.createElement( 'button' );
			b.type = 'button';
			b.className = 'copy';
			b.textContent = 'Copy';
			b.addEventListener( 'click', () => {
				navigator.clipboard.writeText( pre.querySelector( 'code' )?.innerText || pre.innerText ).then( () => {
					b.textContent = 'Copied';
					setTimeout( () => ( b.textContent = 'Copy' ), 1500 );
				} );
			} );
			pre.appendChild( b );
		} );
		spy?.disconnect();
		const links = new Map( $$( '.toc a' ).map( ( a ) => [ a.getAttribute( 'href' ).slice( 1 ), a ] ) );
		if ( ! links.size ) return;
		spy = new IntersectionObserver( ( entries ) => {
			const seen = entries.filter( ( x ) => x.isIntersecting );
			if ( ! seen.length ) return;
			links.forEach( ( a ) => a.removeAttribute( 'aria-current' ) );
			links.get( seen[ 0 ].target.id )?.setAttribute( 'aria-current', 'true' );
		}, { rootMargin: '-64px 0px -70% 0px' } );
		$$( '.prose h2[id], .prose h3[id]' ).forEach( ( h ) => spy.observe( h ) );
	}
	if ( isDocs ) enhance();

	/* ---------- guide list on small screens ---------- */
	const menu = $( '.menu-btn' );
	const side = $( '#side' );
	const scrim = $( '.scrim' );
	function closeSide() {
		if ( ! side ) return;
		side.classList.remove( 'open' );
		menu?.setAttribute( 'aria-expanded', 'false' );
		if ( scrim ) scrim.hidden = true;
	}
	menu?.addEventListener( 'click', () => {
		const open = ! side.classList.contains( 'open' );
		side.classList.toggle( 'open', open );
		menu.setAttribute( 'aria-expanded', String( open ) );
		scrim.hidden = ! open;
	} );
	scrim?.addEventListener( 'click', closeSide );

	/* ---------- search ---------- */
	const dlg = $( 'dialog.search' );
	const input = dlg && $( 'input', dlg );
	const list = dlg && $( '.results', dlg );
	let hits = [];
	let active = 0;

	const norm = ( s ) => s.toLowerCase().replace( /[ي]/g, 'ی' ).replace( /[ك]/g, 'ک' );

	function search( q ) {
		const words = norm( q ).split( /\s+/ ).filter( Boolean );
		if ( ! words.length || ! bundle ) return [];
		const out = [];
		for ( const route of bundle.order ) {
			const d = bundle.docs[ route ];
			for ( const s of d.s ) {
				const h = norm( s.h ), x = norm( s.x ), t = norm( d.title );
				let score = 0;
				let ok = true;
				for ( const w of words ) {
					const inH = h.includes( w ), inX = x.includes( w ), inT = t.includes( w );
					if ( ! inH && ! inX && ! inT ) { ok = false; break; }
					score += ( inH ? 10 : 0 ) + ( inT ? 3 : 0 ) + ( inX ? 1 : 0 ) + ( h.startsWith( w ) ? 5 : 0 );
				}
				if ( ok ) out.push( { route, d, s, score } );
			}
		}
		return out.sort( ( a, b ) => b.score - a.score ).slice( 0, 30 );
	}

	function snippet( text, q ) {
		const w = norm( q ).split( /\s+/ ).filter( Boolean )[ 0 ] || '';
		const i = Math.max( 0, norm( text ).indexOf( w ) );
		let start = Math.max( 0, i - 50 );
		if ( start ) start = text.indexOf( ' ', start ) + 1 || start;
		let s = ( start ? '…' : '' ) + text.slice( start, start + 150 ) + ( text.length > start + 150 ? '…' : '' );
		s = esc( s );
		for ( const word of norm( q ).split( /\s+/ ).filter( ( x ) => x.length > 1 ) ) {
			s = s.replace( new RegExp( '(' + word.replace( /[.*+?^${}()|[\]\\]/g, '\\$&' ) + ')', 'gi' ), '<mark>$1</mark>' );
		}
		return s;
	}

	function paint() {
		const q = input.value.trim();
		hits = search( q );
		active = 0;
		if ( ! q ) { list.innerHTML = '<li class="empty">Type a channel, a setting or a hook name.</li>'; return; }
		if ( ! bundle ) { list.innerHTML = '<li class="empty">Loading the guides…</li>'; load().then( paint ); return; }
		if ( ! hits.length ) { list.innerHTML = `<li class="empty">Nothing matches “${ esc( q ) }”. Try a shorter word.</li>`; return; }
		list.innerHTML = hits.map( ( r, i ) => `<li role="option" id="r${ i }" aria-selected="${ i === 0 }"${ r.d.dir === 'rtl' ? ' dir="rtl" lang="fa"' : '' }><a href="${ S.base + r.route + ( r.s.id ? '#' + r.s.id : '' ) }"><span class="r-doc">${ esc( r.d.label ) }</span><strong>${ esc( r.s.h ) }</strong><span class="r-x">${ snippet( r.s.x, q ) }</span></a></li>` ).join( '' );
	}

	function move( by ) {
		if ( ! hits.length ) return;
		active = ( active + by + hits.length ) % hits.length;
		$$( 'li[role=option]', list ).forEach( ( li, i ) => li.setAttribute( 'aria-selected', String( i === active ) ) );
		$( '#r' + active, list )?.scrollIntoView( { block: 'nearest' } );
	}

	function openSearch() {
		if ( ! dlg ) return;
		load();
		dlg.showModal();
		input.select();
		paint();
	}

	if ( dlg ) {
		$$( '[data-search]' ).forEach( ( b ) => b.addEventListener( 'click', openSearch ) );
		input.addEventListener( 'input', paint );
		input.addEventListener( 'keydown', ( e ) => {
			if ( e.key === 'ArrowDown' ) { e.preventDefault(); move( 1 ); }
			if ( e.key === 'ArrowUp' ) { e.preventDefault(); move( -1 ); }
			if ( e.key === 'Enter' ) {
				e.preventDefault();
				$( '#r' + active + ' a', list )?.click();
			}
		} );
		list.addEventListener( 'click', ( e ) => { if ( e.target.closest( 'a' ) ) dlg.close(); } );
		dlg.addEventListener( 'click', ( e ) => { if ( e.target === dlg ) dlg.close(); } );
		document.addEventListener( 'keydown', ( e ) => {
			const typing = /^(INPUT|TEXTAREA|SELECT)$/.test( document.activeElement?.tagName ) || document.activeElement?.isContentEditable;
			if ( ( e.key === '/' && ! typing ) || ( e.key.toLowerCase() === 'k' && ( e.metaKey || e.ctrlKey ) ) ) {
				e.preventDefault();
				openSearch();
			}
		} );
	}

	/* ---------- home: screenshots and the newest release ---------- */
	const box = $( 'dialog.lightbox' );
	if ( box ) {
		document.addEventListener( 'click', ( e ) => {
			const a = e.target.closest( 'a[data-shot]' );
			if ( ! a || e.metaKey || e.ctrlKey ) return;
			e.preventDefault();
			const img = $( 'img', a );
			$( 'img', box ).src = a.href;
			$( 'img', box ).alt = img.alt;
			$( 'p', box ).textContent = img.alt;
			box.showModal();
		} );
		box.addEventListener( 'click', ( e ) => { if ( e.target === box || e.target.tagName === 'IMG' ) box.close(); } );
	}

	// The page is rebuilt on every release; this only matters for a cached copy.
	if ( $( '[data-release]' ) ) {
		const apply = ( r ) => {
			if ( ! r || ! r.version ) return;
			$$( '[data-release="version"]' ).forEach( ( el ) => ( el.textContent = 'v' + r.version ) );
			$$( '[data-release="url"]' ).forEach( ( el ) => ( el.href = r.url ) );
			$$( '[data-release="page"]' ).forEach( ( el ) => ( el.href = r.page ) );
			if ( r.details ) $$( '[data-release="details"]' ).forEach( ( el ) => ( el.textContent = r.details ) );
		};
		let saved = null;
		try { saved = JSON.parse( localStorage.getItem( 'release' ) || 'null' ); } catch ( e ) {}
		if ( saved && saved.version !== S.version ) apply( saved );
		if ( ! saved || Date.now() - saved.at > 36e5 ) {
			fetch( 'https://api.github.com/repos/' + S.repo + '/releases/latest' ).then( ( r ) => ( r.ok ? r.json() : null ) ).then( ( j ) => {
				const zip = j && ( j.assets || [] ).find( ( a ) => /\.zip$/.test( a.name ) );
				if ( ! zip ) return;
				const r = { version: j.tag_name.replace( /^v/, '' ), url: zip.browser_download_url, page: j.html_url, details: '.zip, ' + ( zip.size / 1048576 ).toFixed( 1 ) + ' MB, released ' + j.published_at.slice( 0, 10 ), at: Date.now() };
				localStorage.setItem( 'release', JSON.stringify( r ) );
				if ( r.version !== S.version ) apply( r );
			} ).catch( () => {} );
		}
	}
} )();
