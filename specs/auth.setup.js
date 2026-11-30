/**
 * Logs in as the run's test admin and saves the session for the other specs.
 */
const { test: setup, expect } = require( '@playwright/test' );
const path = require( 'path' );
const { nc } = require( './helpers' );

setup( 'authenticate as admin', async ( { page } ) => {
	await nc.login( page );
	await expect( page ).toHaveURL( /wp-admin/, { timeout: 15_000 } );
	await page.context().storageState( { path: path.join( __dirname, '.auth/admin.json' ) } );
} );
