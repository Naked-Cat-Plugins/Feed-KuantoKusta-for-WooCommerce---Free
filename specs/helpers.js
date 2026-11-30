/**
 * The shared library plus what global-setup.js created for this run.
 */
const fs = require( 'fs' );
const path = require( 'path' );

const nc = require( process.env.NAKEDCAT_TESTS_LIB + '/js/helpers.js' );

const PRO_ACTIVE =
	'The Feed KuantoKusta PRO add-on is active on this install: the free plugin is tested without it. Deactivate it and run again.';

/**
 * What global-setup.js created. Read on use: spec files are loaded before global setup runs.
 *
 * @return {{proActive: boolean, token: string, simpleId: number, hiddenId: number, variableId: number, variationIds: number[]}}
 */
function fixtures() {
	return JSON.parse( fs.readFileSync( path.join( __dirname, '.auth/fixtures.json' ), 'utf8' ) );
}

/**
 * The feed URL, limited to this run's products by the feed's own sku argument.
 *
 * @param {Object} [args] More query arguments.
 * @return {string}
 */
function feedUrl( args = {} ) {
	const query = new URLSearchParams( { feed: 'kuantokusta', sku: fixtures().token, ...args } );
	return `${ nc.env.url }/?${ query.toString() }`;
}

/**
 * Set one of the plugin's settings (the originals come back at the end of the run).
 *
 * @param {string} name  Setting, without the prefix.
 * @param {string} value Value.
 */
function setKK( name, value ) {
	nc.wp( [ 'option', 'update', `wc_feed_kuantokusta_${ name }`, String( value ) ] );
}

/**
 * A product's meta value.
 *
 * @param {number} id  Product ID.
 * @param {string} key Meta key.
 * @return {string}
 */
function productMeta( id, key ) {
	return nc.wpEval( `echo wc_get_product( ${ Number( id ) } )->get_meta( ${ JSON.stringify( key ) } );` );
}

module.exports = { nc, fixtures, feedUrl, setKK, productMeta, PRO_ACTIVE };
