/**
 * The feed as KuantoKusta fetches it: an XML document with no-cache headers, the shop's products
 * and none of the hidden ones.
 */
const { test, expect } = require( '@playwright/test' );
const { nc, fixtures, feedUrl, setKK, PRO_ACTIVE } = require( './helpers' );

/**
 * The product nodes of a feed, parsed by the browser (which also says whether it is well-formed).
 *
 * @param {import('@playwright/test').Page} page
 * @param {string}                           xml
 * @return {Promise<{error: string, nodes: Object<string, Object<string, string>>}>}
 */
async function parse( page, xml ) {
	return page.evaluate( ( text ) => {
		const doc = new DOMParser().parseFromString( text, 'application/xml' );
		const error = doc.querySelector( 'parsererror' );
		const nodes = {};
		doc.querySelectorAll( 'products > product' ).forEach( ( product ) => {
			const fields = {};
			for ( const child of product.children ) {
				fields[ child.tagName ] = child.textContent.trim();
			}
			nodes[ fields.id_product ] = fields;
		} );
		return { error: error ? error.textContent : '', nodes };
	}, xml );
}

test.describe( 'KuantoKusta feed', () => {
	test.beforeEach( () => {
		test.skip( fixtures().proActive, PRO_ACTIVE );
		setKK( 'plugin_mode', 'comparison' );
		setKK( 'variable_show_method', 'variation' );
		// The product spec edits this product: start from what global-setup.js gave it
		nc.wpEval( `$p = wc_get_product( ${ fixtures().simpleId } ); $p->update_meta_data( '_kuantokusta_shipping', '4.25' ); $p->delete_meta_data( '_kuantokusta_hide' ); $p->save();` );
	} );

	test( 'is served as XML with no-cache headers', async ( { request } ) => {
		const response = await request.get( feedUrl() );
		expect( response.status() ).toBe( 200 );
		const headers = response.headers();
		expect( headers[ 'content-type' ] ).toBe( 'application/xml; charset=utf-8' );
		expect( headers[ 'cache-control' ] ).toContain( 'no-store' );
		expect( headers[ 'cache-control' ] ).toContain( 'no-cache' );
		expect( headers.pragma ).toBe( 'no-cache' );
		expect( Date.parse( headers.expires ) ).toBeLessThan( Date.now() );
		expect( await response.text() ).toMatch( /^<\?xml version="1\.0" encoding="UTF-8"\?>/ );
	} );

	test( 'lists the products, each variation, and not the hidden one', async ( { page, request } ) => {
		const f = fixtures();
		const { error, nodes } = await parse( page, await ( await request.get( feedUrl() ) ).text() );
		expect( error ).toBe( '' );
		// The sku argument leaves out every product whose SKU does not match, but not the install's
		// products that never had a SKU saved: check ours, not the whole list
		for ( const id of [ String( f.simpleId ), ...f.variationIds.map( ( v ) => `${ f.variableId }-${ v }` ) ] ) {
			expect( nodes ).toHaveProperty( [ id ] );
		}
		expect( nodes ).not.toHaveProperty( [ String( f.hiddenId ) ] );
		expect( nodes ).not.toHaveProperty( [ String( f.variableId ) ] );
		const simple = nodes[ f.simpleId ];
		expect( simple.mode ).toBe( 'comparison' );
		expect( simple.designation ).toBe( 'KK e2e simple' );
		expect( simple.regular_price ).toBe( '20' );
		expect( simple.current_price ).toBe( '15' );
		expect( simple.shipping_cost ).toBe( '4.25' );
		expect( simple.reference ).toBe( `${ f.token }-1` );
		expect( nodes[ `${ f.variableId }-${ f.variationIds[ 1 ] }` ].current_price ).toBe( '12' );
	} );

	test( 'marketplace mode and pagination', async ( { page, request } ) => {
		setKK( 'plugin_mode', 'marketplace' );
		setKK( 'variable_show_method', 'base' );
		const f = fixtures();
		const all = await parse( page, await ( await request.get( feedUrl() ) ).text() );
		expect( all.nodes ).toHaveProperty( [ String( f.simpleId ) ] );
		expect( all.nodes ).toHaveProperty( [ String( f.variableId ) ] );
		expect( all.nodes[ f.simpleId ].mode ).toBe( 'marketplace' );
		expect( all.nodes[ f.simpleId ].stock_availability ).toBe( 'Y' );
		expect( all.nodes[ f.simpleId ].stock ).toBeUndefined();

		const seen = [];
		for ( const offset of [ 0, 1 ] ) {
			const pageOf = await parse( page, await ( await request.get( feedUrl( { TOTAL_PRODUTOS: '1', LIMIT: String( offset ) } ) ) ).text() );
			expect( Object.keys( pageOf.nodes ) ).toHaveLength( 1 );
			seen.push( ...Object.keys( pageOf.nodes ) );
		}
		expect( new Set( seen ).size ).toBe( 2 );
		for ( const id of seen ) {
			expect( all.nodes ).toHaveProperty( [ id ] );
		}
	} );
} );
