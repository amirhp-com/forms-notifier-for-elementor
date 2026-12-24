// Builds the project site from README.md, docs/ and the latest release.
// Usage: node site/build.mjs   (SITE_BASE, GITHUB_TOKEN and SITE_OUT are optional)
import { readFileSync, writeFileSync, mkdirSync, rmSync, copyFileSync, existsSync, readdirSync } from 'node:fs';
import { dirname, join, posix } from 'node:path';
import { fileURLToPath } from 'node:url';
import { createHash } from 'node:crypto';
import { Marked } from 'marked';
import { gfmHeadingId, getHeadingList } from 'marked-gfm-heading-id';

const HERE = dirname( fileURLToPath( import.meta.url ) );
const ROOT = join( HERE, '..' );
const OUT = process.env.SITE_OUT || join( HERE, '_site' );
const REPO = 'amirhp-com/forms-notifier-for-elementor';
const GH = `https://github.com/${ REPO }`;
const BASE = ( process.env.SITE_BASE ?? '/forms-notifier-for-elementor/' ).replace( /\/?$/, '/' );
const ORIGIN = 'https://amirhp-com.github.io';
const SLUG = 'blackswan-forms-notifier-for-elementor';

const read = ( p ) => readFileSync( join( ROOT, p ), 'utf8' );
const esc = ( s ) => String( s ).replace( /[&<>"']/g, ( c ) => ( { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ c ] ) );
const strip = ( html ) => html.replace( /<[^>]+>/g, '' ).replace( /&amp;/g, '&' ).replace( /&lt;/g, '<' ).replace( /&gt;/g, '>' ).replace( /&quot;/g, '"' ).replace( /&#39;/g, "'" );

/* ---------- plugin and release facts ---------- */

const header = read( `${ SLUG }/${ SLUG }.php` );
const meta = ( k ) => ( header.match( new RegExp( `\\*\\s*${ k }:\\s*(.+)` ) ) || [] )[ 1 ]?.trim() || '';
const plugin = { version: meta( 'Version' ), wp: meta( 'Requires at least' ), php: meta( 'Requires PHP' ) };

async function latestRelease() {
	const fallback = { version: plugin.version, url: `${ GH }/releases/latest`, size: 0, date: '', page: `${ GH }/releases/latest` };
	try {
		const headers = { Accept: 'application/vnd.github+json', 'User-Agent': 'site-build' };
		if ( process.env.GITHUB_TOKEN ) headers.Authorization = `Bearer ${ process.env.GITHUB_TOKEN }`;
		const r = await fetch( `https://api.github.com/repos/${ REPO }/releases/latest`, { headers } );
		if ( ! r.ok ) return fallback;
		const j = await r.json();
		const zip = ( j.assets || [] ).find( ( a ) => a.name.endsWith( '.zip' ) );
		if ( ! zip ) return fallback;
		return { version: j.tag_name.replace( /^v/, '' ), url: zip.browser_download_url, size: zip.size, date: j.published_at.slice( 0, 10 ), page: j.html_url };
	} catch {
		return fallback;
	}
}
const release = await latestRelease();
const mb = ( n ) => ( n ? `${ ( n / 1048576 ).toFixed( 1 ) } MB` : '' );

/* ---------- documents ---------- */

// Repository path => route (relative to BASE). Order and groups drive the sidebar.
const GROUPS = [
	{ label: 'Start here', items: [ [ 'docs/user-guide.md', 'User guide' ], [ 'docs/features.md', 'Features' ], [ 'docs/faq.md', 'Questions' ] ] },
	{ label: 'Set up', items: [ [ 'docs/bots.md', 'Telegram and Bale bots' ], [ 'docs/mini-app.md', 'Mini App' ], [ 'docs/sms-pattern-text.md', 'SMS pattern text' ], [ 'docs/webhooks.md', 'Webhooks' ], [ 'docs/cloudflare-worker.md', 'Cloudflare Worker' ], [ 'docs/multilingual.md', 'Multilingual sites' ] ] },
	{ label: 'Developers', items: [ [ 'docs/developer-guide.md', 'Developer guide' ], [ 'CHANGELOG.md', 'Changelog' ] ] },
	{ label: 'فارسی', lang: 'fa', items: [ [ 'docs/fa/user-guide.md', 'راهنمای کاربر' ], [ 'docs/fa/cloudflare-worker.md', 'ورکر کلادفلر' ] ] },
];
const routeOf = ( path ) => ( path === 'CHANGELOG.md' ? 'docs/changelog/' : path.replace( /\.md$/, '/' ) );
const ROUTES = new Map();
for ( const g of GROUPS ) for ( const [ path ] of g.items ) ROUTES.set( path, routeOf( path ) );

// Short descriptions come from the documentation table of README.md.
const readme = read( 'README.md' );
const blurbs = {};
for ( const m of readme.matchAll( /^\|\s*\[[^\]]+\]\(([^)]+)\)\s*\|\s*([^|]*?)\s*\|$/gm ) ) blurbs[ m[ 1 ] ] = m[ 2 ];

function resolveLink( href, fromPath ) {
	if ( /^(https?:|mailto:|tel:|#)/.test( href ) ) return href;
	const [ p, hash = '' ] = href.split( '#' );
	const target = posix.normalize( posix.join( posix.dirname( fromPath ), p ) );
	const h = hash ? `#${ hash }` : '';
	if ( ROUTES.has( target ) ) return BASE + ROUTES.get( target ) + h;
	if ( target === 'README.md' ) return BASE + h;
	if ( target === 'docs' || target === 'docs/' ) return `${ BASE }docs/`;
	return `${ GH }/blob/main/${ target }${ h }`;
}

function render( path ) {
	const md = new Marked( { gfm: true } );
	md.use( gfmHeadingId() );
	md.use( { walkTokens( t ) { if ( t.type === 'link' || t.type === 'image' ) t.href = resolveLink( t.href, path ); } } );
	// Lists numbered with Persian digits are plain paragraphs in Markdown; number them with Latin digits and let CSS show Persian ones.
	const source = read( path ).replace( /^(\s*)([۰-۹]+)\. /gm, ( _, sp, n ) => sp + n.replace( /[۰-۹]/g, ( c ) => '۰۱۲۳۴۵۶۷۸۹'.indexOf( c ) ) + '. ' );
	let html = md.parse( source );
	const heads = getHeadingList();
	const title = strip( heads.find( ( h ) => h.level === 1 )?.text || path );
	html = html
		.replace( /<table>/g, '<div class="tw"><table>' ).replace( /<\/table>/g, '</table></div>' )
		.replace( /<a href="(https?:\/\/(?!amirhp-com\.github\.io)[^"]+)"/g, '<a href="$1" rel="noopener"' )
		.replace( /<h([2-4]) id="([^"]+)">([\s\S]*?)<\/h\1>/g, ( _, l, id, inner ) => `<h${ l } id="${ id }">${ inner }<a class="hash" href="#${ id }" aria-label="Link to this section"></a></h${ l }>` );
	const toc = heads.filter( ( h ) => h.level === 2 || h.level === 3 ).map( ( h ) => ( { l: h.level, id: h.id, t: strip( h.text ) } ) );
	// Search records: one per section.
	const sections = [];
	const parts = html.split( /(?=<h[23] id=")/ );
	for ( const part of parts ) {
		const m = part.match( /^<h[23] id="([^"]+)">([\s\S]*?)<a class="hash"/ );
		const text = strip( part.replace( /^<h[1-3][^>]*>[\s\S]*?<\/h[1-3]>/, '' ) ).replace( /\s+/g, ' ' ).trim();
		sections.push( { id: m ? m[ 1 ] : '', h: m ? strip( m[ 2 ] ).trim() : title, x: text } );
	}
	return { html, toc, title, sections };
}

const docs = {};
for ( const g of GROUPS ) {
	for ( const [ path, label ] of g.items ) {
		const r = render( path );
		const fa = path.startsWith( 'docs/fa/' );
		docs[ routeOf( path ) ] = { path, label, group: g.label, lang: fa ? 'fa' : 'en', dir: fa ? 'rtl' : 'ltr', title: r.title, html: r.html, toc: r.toc, sections: r.sections, blurb: blurbs[ path ] || '' };
	}
}

// Overview page of the documentation.
{
	let html = '<h1>Documentation</h1><p class="lede">Guides for site owners first, then the reference for developers. Every page here is also in the <a href="' + GH + '/tree/main/docs" rel="noopener">repository</a>.</p>';
	for ( const g of GROUPS ) {
		const fa = g.lang === 'fa';
		html += `<section class="cards-group"${ fa ? ' lang="fa" dir="rtl"' : '' }><h2 id="${ fa ? 'persian' : g.label.toLowerCase().replace( /\s+/g, '-' ) }">${ esc( g.label ) }</h2><div class="cards">`;
		for ( const [ path ] of g.items ) {
			const d = docs[ routeOf( path ) ];
			const blurb = d.blurb || ( fa ? '' : '' );
			html += `<a class="card" href="${ BASE + routeOf( path ) }"><strong>${ esc( d.title ) }</strong>${ blurb ? `<span>${ esc( blurb ) }</span>` : '' }</a>`;
		}
		html += '</div></section>';
	}
	docs[ 'docs/' ] = { path: 'docs/', label: 'Overview', group: '', lang: 'en', dir: 'ltr', title: 'Documentation', html, toc: [], sections: [], blurb: '' };
}

const ORDER = [ 'docs/', ...GROUPS.flatMap( ( g ) => g.items.map( ( [ p ] ) => routeOf( p ) ) ) ];

/* ---------- assets ---------- */

rmSync( OUT, { recursive: true, force: true } );
mkdirSync( join( OUT, 'assets/img' ), { recursive: true } );
mkdirSync( join( OUT, 'assets/fonts' ), { recursive: true } );
const src = ( f ) => join( HERE, 'src', f );
const css = readFileSync( src( 'style.css' ), 'utf8' );
const js = readFileSync( src( 'app.js' ), 'utf8' );
const hash = createHash( 'sha256' ).update( css + js + JSON.stringify( docs ) + JSON.stringify( release ) ).digest( 'hex' ).slice( 0, 10 );
writeFileSync( join( OUT, 'assets/style.css' ), css );
writeFileSync( join( OUT, 'assets/app.js' ), js );
copyFileSync( src( 'fonts/bricolage.woff2' ), join( OUT, 'assets/fonts/bricolage.woff2' ) );
copyFileSync( join( ROOT, `${ SLUG }/assets/fonts/dastkhat/DastkhatFaNum-Variable.woff2` ), join( OUT, 'assets/fonts/dastkhat.woff2' ) );
const org = join( ROOT, '.wordpress-org' );
for ( const f of readdirSync( org ) ) if ( /\.(png|svg)$/.test( f ) ) copyFileSync( join( org, f ), join( OUT, 'assets/img', f ) );

const SHOTS = [ ...read( `${ SLUG }/readme.txt` ).split( '== Screenshots ==' )[ 1 ].split( '==' )[ 0 ].matchAll( /^(\d+)\.\s+(.+)$/gm ) ]
	.map( ( m ) => ( { n: m[ 1 ], text: m[ 2 ] } ) ).filter( ( s ) => existsSync( join( org, `screenshot-${ s.n }.png` ) ) );

/* ---------- page shell ---------- */

const v = `?v=${ hash }`;
const ICON = {
	search: '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>',
	menu: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg>',
	down: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 4v11m0 0-4.5-4.5M12 15l4.5-4.5M5 19.5h14"/></svg>',
	gh: '<svg viewBox="0 0 24 24" aria-hidden="true" class="fill"><path d="M12 2a10 10 0 0 0-3.16 19.49c.5.09.68-.22.68-.48v-1.7c-2.78.6-3.37-1.34-3.37-1.34-.45-1.16-1.11-1.47-1.11-1.47-.91-.62.07-.6.07-.6 1 .07 1.53 1.03 1.53 1.03.9 1.52 2.34 1.08 2.91.83.09-.65.35-1.09.63-1.34-2.22-.25-4.55-1.11-4.55-4.94 0-1.09.39-1.98 1.03-2.68-.1-.25-.45-1.27.1-2.65 0 0 .84-.27 2.75 1.02a9.6 9.6 0 0 1 5 0c1.91-1.29 2.75-1.02 2.75-1.02.55 1.38.2 2.4.1 2.65.64.7 1.03 1.59 1.03 2.68 0 3.84-2.34 4.68-4.57 4.93.36.31.68.92.68 1.85v2.75c0 .27.18.58.69.48A10 10 0 0 0 12 2Z"/></svg>',
};

function head( { title, description, path, lang = 'en', dir = 'ltr' } ) {
	return `<!doctype html>
<html lang="${ lang }" dir="${ dir }">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>${ esc( title ) }</title>
<meta name="description" content="${ esc( description ) }">
<link rel="canonical" href="${ ORIGIN + BASE + path }">
<meta property="og:title" content="${ esc( title ) }">
<meta property="og:description" content="${ esc( description ) }">
<meta property="og:image" content="${ ORIGIN + BASE }assets/img/banner-1544x500.png">
<meta property="og:url" content="${ ORIGIN + BASE + path }">
<meta name="twitter:card" content="summary_large_image">
<meta name="theme-color" content="#18202b">
<link rel="icon" href="${ BASE }assets/img/icon.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="${ BASE }assets/img/icon-256x256.png">
<link rel="preload" href="${ BASE }assets/fonts/bricolage.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="${ BASE }assets/style.css${ v }">
<script>document.documentElement.dataset.theme=localStorage.getItem('theme')||(matchMedia('(prefers-color-scheme: dark)').matches?'dark':'light')</script>
</head>`;
}

function topbar( current ) {
	const dl = `<a class="btn btn-dl btn-sm" href="${ esc( release.url ) }" data-release="url">${ ICON.down }<span>Download <span data-release="version">v${ esc( release.version ) }</span></span></a>`;
	return `<a class="skip" href="#main">Skip to content</a>
<header class="top">
	<div class="top-in">
		${ current === 'docs' ? `<button class="icon-btn menu-btn" type="button" aria-label="Open the list of guides" aria-expanded="false" aria-controls="side">${ ICON.menu }</button>` : '' }
		<a class="brand" href="${ BASE }"><img src="${ BASE }assets/img/icon.svg" alt="" width="28" height="28"><span>BlackSwan Forms Notifier</span></a>
		<nav class="top-nav" aria-label="Site">
			<a href="${ BASE }docs/"${ current === 'docs' ? ' aria-current="true"' : '' }>Docs</a>
			<a href="${ BASE }docs/developer-guide/">Developers</a>
			<a href="${ BASE }docs/changelog/">Changelog</a>
		</nav>
		<button class="search-btn" type="button" data-search aria-label="Search the documentation">${ ICON.search }<span>Search docs</span><kbd>/</kbd></button>
		<button class="icon-btn theme-btn" type="button" aria-label="Switch between light and dark"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="4.5"/><path d="M12 2.5v2M12 19.5v2M2.5 12h2M19.5 12h2M5.3 5.3l1.4 1.4M17.3 17.3l1.4 1.4M5.3 18.7l1.4-1.4M17.3 6.7l1.4-1.4"/></svg></button>
		<a class="icon-btn" href="${ GH }" rel="noopener" aria-label="Source code on GitHub">${ ICON.gh }</a>
		${ dl }
	</div>
</header>`;
}

const searchDialog = `<dialog class="search" aria-label="Search the documentation">
	<form method="dialog" class="search-box">
		${ ICON.search }
		<input type="search" placeholder="Search channels, hooks, settings…" aria-label="Search" autocomplete="off" spellcheck="false">
		<button type="submit" class="esc" aria-label="Close">Esc</button>
	</form>
	<ul class="results" role="listbox" aria-label="Results"></ul>
	<p class="search-foot"><span><kbd>↑</kbd><kbd>↓</kbd> to move</span><span><kbd>↵</kbd> to open</span></p>
</dialog>`;

const footer = `<footer class="foot">
	<div class="foot-in">
		<p><strong>BlackSwan Forms Notifier for Elementor</strong> is free software under the <a href="https://www.gnu.org/licenses/gpl-2.0.html" rel="noopener">GPLv2 or later</a>, by <a href="https://amirhp.com/" rel="noopener">Amirhossein Hosseinpour</a>.</p>
		<p class="muted">Not affiliated with or endorsed by Elementor or any service it connects to. Fonts: Bricolage Grotesque and Dastkhat, both under the SIL Open Font License.</p>
	</div>
</footer>`;

const boot = `<script>window.SITE=${ JSON.stringify( { base: BASE, v: hash, repo: REPO, version: release.version } ) }</script>
<script src="${ BASE }assets/app.js${ v }" defer></script>`;

/* ---------- documentation pages ---------- */

function sidebar( route ) {
	let html = `<nav class="side" id="side" aria-label="Guides"><a class="side-home" href="${ BASE }docs/"${ route === 'docs/' ? ' aria-current="page"' : '' }>Overview</a>`;
	for ( const g of GROUPS ) {
		const fa = g.lang === 'fa';
		html += `<div class="side-group"${ fa ? ' lang="fa" dir="rtl"' : '' }><p>${ esc( g.label ) }</p><ul>`;
		for ( const [ path, label ] of g.items ) {
			const r = routeOf( path );
			html += `<li><a href="${ BASE + r }"${ r === route ? ' aria-current="page"' : '' }>${ esc( label ) }</a></li>`;
		}
		html += '</ul></div>';
	}
	return html + '</nav>';
}

function tocHtml( d ) {
	if ( ! d.toc.length ) return '';
	return `<p>${ d.lang === 'fa' ? 'در این صفحه' : 'On this page' }</p><ul>${ d.toc.map( ( t ) => `<li class="l${ t.l }"><a href="#${ t.id }">${ esc( t.t ) }</a></li>` ).join( '' ) }</ul>`;
}

function pager( route ) {
	const i = ORDER.indexOf( route );
	const prev = ORDER[ i - 1 ], next = ORDER[ i + 1 ];
	const a = ( r, cls, label ) => ( r ? `<a class="${ cls }" href="${ BASE + r }"><span>${ label }</span><strong>${ esc( docs[ r ].label ) }</strong></a>` : '<span></span>' );
	return `<nav class="pager" aria-label="Previous and next guide">${ a( prev, 'prev', 'Previous' ) }${ a( next, 'next', 'Next' ) }</nav>`;
}

function editLink( d ) {
	if ( d.path === 'docs/' ) return '';
	return `<p class="edit"><a href="${ GH }/blob/main/${ d.path }" rel="noopener">${ d.lang === 'fa' ? 'این صفحه در گیت‌هاب' : 'View this page on GitHub' }</a></p>`;
}

function docPage( route ) {
	const d = docs[ route ];
	const desc = d.blurb || ( d.sections[ 0 ]?.x || '' ).slice( 0, 155 );
	return `${ head( { title: `${ d.title } · BlackSwan Forms Notifier for Elementor`, description: desc, path: route, lang: d.lang, dir: d.dir } ) }
<body class="docs">
${ topbar( 'docs' ) }
<div class="docs-grid">
	${ sidebar( route ) }
	<main id="main" tabindex="-1">
		<article class="prose" data-route="${ route }">${ d.html }</article>
		<div class="after">${ editLink( d ) }${ pager( route ) }</div>
	</main>
	<aside class="toc" aria-label="On this page">${ tocHtml( d ) }</aside>
</div>
<div class="scrim" hidden></div>
${ searchDialog }
${ footer }
${ boot }
</body>
</html>
`;
}

/* ---------- home page ---------- */

const CHANNELS = [
	[ 'Messengers', 'Telegram, Bale, WhatsApp, Eitaa, Rubika, Soroush Plus, Gap' ],
	[ 'SMS', '28 gateways, Iranian and international, plus WP SMS, Persian WooCommerce SMS and your own HTTP gateway' ],
	[ 'Email', 'Through the mail system of your site, HTML with a plain text part, files attached' ],
	[ 'Automation', 'Signed webhooks with presets for n8n, Make, Zapier, Pabbly Connect and IFTTT' ],
	[ 'Team chat', 'Slack, Discord, Google Chat, Microsoft Teams, Mattermost, Rocket.Chat' ],
	[ 'Push', 'ntfy, Pushover, Gotify' ],
];

const STEPS = [
	[ 'Saved', 'The submission is stored with all its fields, including fields Elementor adds in the future. Uploaded files are kept for the channels that need them.' ],
	[ 'Queued', 'Each receiver gets its own message in a queue, so a slow service never holds up the form or the other channels.' ],
	[ 'Sent and retried', 'A service that is down is tried again with growing pauses. An SMS gateway can fall back to a backup gateway.' ],
	[ 'Logged', 'Every attempt is kept with the answer of the service. When a delivery keeps failing, your admin channel is told.' ],
];

const home = `${ head( { title: 'BlackSwan Forms Notifier for Elementor: send form submissions to Telegram, SMS, WhatsApp and more', description: 'A free WordPress plugin that sends Elementor form submissions to Telegram, Bale, SMS, WhatsApp, email, webhooks and team chat, with templates, logs and retries.', path: '' } ) }
<body class="home">
${ topbar( 'home' ) }
<main id="main" tabindex="-1">
	<section class="hero">
		<div class="hero-in">
			<div class="hero-copy">
				<p class="eyebrow">Free WordPress plugin for Elementor forms</p>
				<h1>Every form your site receives, <em>sent where your team already is.</em></h1>
				<p class="hero-lede">Forms Notifier sends each submission of your Elementor forms to Telegram and Bale groups, SMS, WhatsApp, email, webhooks and team chat. It retries when a service is down and keeps a log of every answer.</p>
				<div class="hero-cta">
					<a class="btn btn-dl" href="${ esc( release.url ) }" data-release="url">${ ICON.down }<span>Download <span data-release="version">v${ esc( release.version ) }</span></span></a>
					<a class="btn btn-ghost" href="${ BASE }docs/user-guide/">Read the guide</a>
				</div>
				<p class="hero-meta"><span data-release="details">${ [ release.size ? `.zip, ${ mb( release.size ) }` : '.zip', release.date ? `released ${ release.date }` : '' ].filter( Boolean ).join( ', ' ) }</span><span>WordPress ${ esc( plugin.wp ) }+</span><span>PHP ${ esc( plugin.php ) }+</span><span>Elementor Pro</span></p>
			</div>
			<div class="board" aria-label="Example: one submission delivered to three channels" role="img">
				<div class="b-form">
					<p class="b-cap"><span>Contact form</span><span>/contact/</span></p>
					<dl>
						<div><dt>Name</dt><dd>Sara Rahimi</dd></div>
						<div><dt>Phone</dt><dd>+98 912 345 6789</dd></div>
						<div><dt>Message</dt><dd>Do you ship to Shiraz?</dd></div>
					</dl>
					<span class="b-send">Send</span>
				</div>
				<ol class="b-out">
					<li class="b-tg">
						<p class="b-where"><span>Telegram</span> Sales group › Leads</p>
						<div class="bubble"><b>New submission: Contact form</b><br>Name: Sara Rahimi<br>Phone: +98 912 345 6789<br>Message: Do you ship to Shiraz?</div>
						<p class="glass"><span>Done</span><span>Spam</span><span>Open</span></p>
						<p class="b-ok">Sent</p>
					</li>
					<li class="b-sms">
						<p class="b-where"><span>SMS</span> via Kavenegar</p>
						<div class="bubble">New lead from Contact form: Sara Rahimi, +98 912 345 6789</div>
						<p class="b-ok">Delivered</p>
					</li>
					<li class="b-hook">
						<p class="b-where"><span>Webhook</span> n8n</p>
						<pre class="bubble">POST /webhook/leads
{ "form": "Contact form",
  "fields": { "name": "Sara Rahimi" } }</pre>
						<p class="b-ok">200 OK</p>
					</li>
				</ol>
			</div>
		</div>
	</section>

	<section class="band channels" aria-labelledby="ch-h">
		<div class="wrap">
			<h2 id="ch-h"><span class="big">19</span> channels, one switch each</h2>
			<p class="sub">Turn on only what you use. Every channel has its own receivers, and any form can change them.</p>
			<dl class="ch-list">
				${ CHANNELS.map( ( [ k, val ] ) => `<div><dt>${ k }</dt><dd>${ esc( val ) }</dd></div>` ).join( '\n\t\t\t\t' ) }
			</dl>
			<p class="more"><a href="${ BASE }docs/features/">See the full feature list</a></p>
		</div>
	</section>

	<section class="band shots" aria-labelledby="sh-h">
		<div class="wrap">
			<h2 id="sh-h">Inside the admin</h2>
			<p class="sub">Settings, forms, submissions and the log, in English or Persian, in light or dark.</p>
		</div>
		<ul class="strip">
			${ SHOTS.map( ( s ) => `<li><a href="${ BASE }assets/img/screenshot-${ s.n }.png" data-shot><img src="${ BASE }assets/img/screenshot-${ s.n }.png" alt="${ esc( s.text ) }" loading="lazy" width="1280" height="800"></a><p>${ esc( s.text ) }</p></li>` ).join( '\n\t\t\t' ) }
		</ul>
	</section>

	<section class="band flow" aria-labelledby="fl-h">
		<div class="wrap">
			<h2 id="fl-h">After someone presses Send</h2>
			<ol class="steps">
				${ STEPS.map( ( [ t, d ] ) => `<li><h3>${ t }</h3><p>${ d }</p></li>` ).join( '\n\t\t\t\t' ) }
			</ol>
		</div>
	</section>

	<section class="band dev" aria-labelledby="dv-h">
		<div class="wrap dev-in">
			<div>
				<h2 id="dv-h">Built to be extended</h2>
				<p class="sub">Add a channel, an SMS gateway, a tag or a form source of your own. Change any payload before it leaves.</p>
				<ul class="facts">
					<li><a href="${ BASE }docs/developer-guide/"><strong>76</strong> actions and filters</a></li>
					<li><a href="${ BASE }docs/developer-guide/#rest-api"><strong>REST</strong> API for the admin and the Mini App</a></li>
					<li><a href="${ BASE }docs/developer-guide/#wp-cli"><strong>WP-CLI</strong> commands for the queue, the log, bots and test sends</a></li>
				</ul>
			</div>
			<pre class="code"><code><span class="c">// Add the environment to every webhook.</span>
add_filter( <span class="s">'fnfe_webhook_payload'</span>, <span class="k">function</span> ( $payload, $message, $endpoint ) {
	$payload[<span class="s">'environment'</span>] = wp_get_environment_type();
	<span class="k">return</span> $payload;
}, 10, 3 );</code></pre>
		</div>
	</section>

	<section class="band fa-band" lang="fa" dir="rtl" aria-labelledby="fa-h">
		<div class="wrap fa-in">
			<h2 id="fa-h">به فارسی</h2>
			<p>افزونه‌ی «BlackSwan Forms Notifier for Elementor» هر فرمی را که در المنتور ارسال می‌شود به تلگرام، بله، پیامک، واتس‌اپ، ایمیل، وب‌هوک و ابزارهای اتوماسیون می‌فرستد. پیشخوان افزونه کامل به فارسی و راست‌چین است و برای پیام‌ها تاریخ شمسی و اعداد فارسی دارد.</p>
			<p><a class="btn btn-ghost" href="${ BASE }docs/fa/user-guide/">راهنمای فارسی</a> <a class="btn btn-ghost" href="${ BASE }docs/fa/cloudflare-worker/">اتصال از راه ورکر کلادفلر</a></p>
		</div>
	</section>

	<section class="band install" aria-labelledby="in-h">
		<div class="wrap">
			<h2 id="in-h">Install in a minute</h2>
			<ol class="steps steps-3">
				<li><h3>Download</h3><p>Get the zip of the <a href="${ esc( release.page ) }" rel="noopener" data-release="page">latest release</a>.</p></li>
				<li><h3>Upload</h3><p>In WordPress open Plugins, Add New, Upload Plugin, choose the zip and activate it.</p></li>
				<li><h3>Connect</h3><p>Open Forms Notifier, scan your forms, set up one channel and press Send test.</p></li>
			</ol>
			<p class="hero-cta"><a class="btn btn-dl" href="${ esc( release.url ) }" data-release="url">${ ICON.down }<span>Download <span data-release="version">v${ esc( release.version ) }</span></span></a> <a class="btn btn-ghost" href="${ GH }/releases" rel="noopener">All releases</a></p>
		</div>
	</section>
</main>
<dialog class="lightbox" aria-label="Screenshot"><form method="dialog"><button class="icon-btn" aria-label="Close">✕</button></form><img alt=""><p></p></dialog>
${ searchDialog }
${ footer }
${ boot }
</body>
</html>
`;

/* ---------- write ---------- */

const pages = [ '' ];
writeFileSync( join( OUT, 'index.html' ), home );
for ( const route of ORDER ) {
	mkdirSync( join( OUT, route ), { recursive: true } );
	writeFileSync( join( OUT, route, 'index.html' ), docPage( route ) );
	pages.push( route );
}

// One bundle with every page, so moving between guides needs no request.
const bundle = { v: hash, order: ORDER, docs: Object.fromEntries( ORDER.map( ( r ) => {
	const d = docs[ r ];
	return [ r, { title: d.title, label: d.label, lang: d.lang, dir: d.dir, path: d.path, html: d.html, toc: tocHtml( d ), s: d.sections } ];
} ) ) };
writeFileSync( join( OUT, 'docs.json' ), JSON.stringify( bundle ) );

writeFileSync( join( OUT, '404.html' ), `${ head( { title: 'Page not found · BlackSwan Forms Notifier for Elementor', description: 'Page not found', path: '404.html' } ) }
<body class="docs">
${ topbar( 'other' ) }
<main id="main" class="nf"><h1>This page is not here</h1><p>It may have moved. Search the guides or start from the <a href="${ BASE }docs/">documentation overview</a>.</p></main>
${ searchDialog }
${ footer }
${ boot }
</body></html>
` );

writeFileSync( join( OUT, 'sitemap.xml' ), `<?xml version="1.0" encoding="UTF-8"?>\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">\n${ pages.map( ( p ) => `<url><loc>${ ORIGIN + BASE + p }</loc></url>` ).join( '\n' ) }\n</urlset>\n` );
writeFileSync( join( OUT, 'robots.txt' ), `User-agent: *\nAllow: /\nSitemap: ${ ORIGIN + BASE }sitemap.xml\n` );
writeFileSync( join( OUT, '.nojekyll' ), '' );

const precache = [ ...pages.map( ( p ) => BASE + p ), `${ BASE }docs.json`, `${ BASE }assets/style.css${ v }`, `${ BASE }assets/app.js${ v }`, `${ BASE }assets/fonts/bricolage.woff2`, `${ BASE }assets/fonts/dastkhat.woff2`, `${ BASE }assets/img/icon.svg` ];
writeFileSync( join( OUT, 'sw.js' ), readFileSync( src( 'sw.js' ), 'utf8' ).replace( '__VERSION__', hash ).replace( '__PRECACHE__', JSON.stringify( precache ) ) );

console.log( `Built ${ pages.length } pages into ${ OUT } (release v${ release.version }, ${ hash })` );
