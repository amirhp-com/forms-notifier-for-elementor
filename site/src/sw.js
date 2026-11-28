// Keeps the whole site on the device: pages open from the cache and are refreshed in the background.
const VERSION = '__VERSION__';
const CACHE = `site-${ VERSION }`;
const PRECACHE = __PRECACHE__;

self.addEventListener( 'install', ( e ) => {
	e.waitUntil( caches.open( CACHE ).then( ( c ) => c.addAll( PRECACHE ) ).then( () => self.skipWaiting() ) );
} );

self.addEventListener( 'activate', ( e ) => {
	e.waitUntil( caches.keys().then( ( keys ) => Promise.all( keys.filter( ( k ) => k.startsWith( 'site-' ) && k !== CACHE ).map( ( k ) => caches.delete( k ) ) ) ).then( () => self.clients.claim() ) );
} );

self.addEventListener( 'fetch', ( e ) => {
	const req = e.request;
	const url = new URL( req.url );
	if ( req.method !== 'GET' || url.origin !== location.origin || url.pathname.endsWith( '/sw.js' ) ) return;
	e.respondWith( ( async () => {
		const cache = await caches.open( CACHE );
		const key = req.mode === 'navigate' ? url.origin + url.pathname.replace( /index\.html$/, '' ) : req;
		const cached = await cache.match( key );
		const network = fetch( req ).then( ( res ) => {
			if ( res.ok && res.type === 'basic' ) cache.put( key, res.clone() );
			return res;
		} );
		if ( cached ) {
			e.waitUntil( network.catch( () => {} ) );
			return cached;
		}
		try {
			return await network;
		} catch ( err ) {
			if ( req.mode === 'navigate' ) return ( await cache.match( PRECACHE[ 0 ] ) ) || Response.error();
			throw err;
		}
	} )() );
} );
