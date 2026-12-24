// Serves the built site under the same path GitHub Pages uses.
import { createServer } from 'node:http';
import { readFile, stat } from 'node:fs/promises';
import { join, extname, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

const OUT = join( dirname( fileURLToPath( import.meta.url ) ), '_site' );
const BASE = '/blackswan-forms-notifier-for-elementor/';
const PORT = Number( process.env.PORT || 4000 );
const TYPES = { '.html': 'text/html; charset=utf-8', '.css': 'text/css', '.js': 'text/javascript', '.json': 'application/json', '.svg': 'image/svg+xml', '.png': 'image/png', '.woff2': 'font/woff2', '.xml': 'application/xml', '.txt': 'text/plain' };

createServer( async ( req, res ) => {
	const path = decodeURIComponent( new URL( req.url, 'http://x' ).pathname );
	if ( ! path.startsWith( BASE ) ) { res.writeHead( 302, { Location: BASE } ); return res.end(); }
	let file = join( OUT, path.slice( BASE.length ) );
	try {
		if ( ( await stat( file ) ).isDirectory() ) {
			if ( ! path.endsWith( '/' ) ) { res.writeHead( 301, { Location: path + '/' } ); return res.end(); }
			file = join( file, 'index.html' );
		}
		res.writeHead( 200, { 'Content-Type': TYPES[ extname( file ) ] || 'application/octet-stream' } );
		res.end( await readFile( file ) );
	} catch {
		res.writeHead( 404, { 'Content-Type': TYPES[ '.html' ] } );
		res.end( await readFile( join( OUT, '404.html' ) ) );
	}
} ).listen( PORT, () => console.log( `http://localhost:${ PORT }${ BASE }` ) );
