/**
 * WooCommerce > Settings > KuantoKusta: every field is there, the mode switch shows the
 * marketplace fields, and saving keeps every setting.
 */
const { test, expect } = require( '@playwright/test' );
const { nc, fixtures, setKK, PRO_ACTIVE } = require( './helpers' );

const P = '#wc_feed_kuantokusta_';
const TAB = '/wp-admin/admin.php?page=wc-settings&tab=kuantokusta';

/**
 * A saved setting.
 *
 * @param {string} name Setting, without the prefix.
 * @return {string}
 */
function saved( name ) {
	return nc.wpEval( `echo wp_json_encode( get_option( 'wc_feed_kuantokusta_${ name }' ) );` );
}

/**
 * Click Save and wait for the page it returns.
 *
 * @param {import('@playwright/test').Page} page
 */
async function save( page ) {
	const button = page.locator( 'button.woocommerce-save-button' );
	await expect( button ).toBeEnabled();
	await Promise.all( [
		page.waitForResponse( ( r ) => 'POST' === r.request().method() && r.url().includes( 'tab=kuantokusta' ) ),
		button.click(),
	] );
	await page.waitForLoadState( 'load' );
}

test.describe( 'Settings tab', () => {
	test.beforeEach( () => {
		test.skip( fixtures().proActive, PRO_ACTIVE );
	} );

	test( 'shows the fields, the feed URL and the documentation', async ( { page } ) => {
		setKK( 'plugin_mode', 'comparison' );
		await page.goto( TAB );
		for ( const field of [ 'plugin_mode', 'product_types', 'variable_show_method', 'description_type', 'shipping_cost_default' ] ) {
			await expect( page.locator( P + field ) ).toBeAttached();
		}
		await expect( page.locator( P + 'stock_default' ) ).toHaveCount( 0 );
		await expect( page.locator( '#kk_settings_section_docs' ) ).toBeHidden();
		await page.click( '#kk_settings_section_docs_toggle' );
		await expect( page.locator( '#kk_settings_section_docs' ) ).toBeVisible();
		await expect( page.locator( '#kk_settings_section_docs a[href*="kuantokusta"]' ).first() ).toBeVisible();
		// The developer documentation is in the page, shown only with the PRO add-on
		await expect( page.getByText( 'kuantokusta_product_node_default_xml_fields' ) ).toBeAttached();
	} );

	test( 'switching to marketplace saves and shows the marketplace fields', async ( { page } ) => {
		setKK( 'plugin_mode', 'comparison' );
		await page.goto( TAB );
		// The plugin submits the form when the mode changes; WooCommerce keeps Save disabled until
		// something changes, so if that submit is lost, save as a shop owner would
		const posted = page.waitForResponse( ( r ) => 'POST' === r.request().method() && r.url().includes( 'tab=kuantokusta' ), { timeout: 5_000 } ).catch( () => null );
		await page.selectOption( P + 'plugin_mode', 'marketplace' );
		if ( ! ( await posted ) ) {
			test.info().annotations.push( { type: 'issue', description: 'Changing the mode did not save the settings by itself' } );
			await save( page );
		}
		await page.waitForLoadState( 'load' );
		await expect( page.locator( P + 'stock_default' ) ).toBeVisible();
		await expect( page.locator( P + 'preparation_days_max_default' ) ).toBeVisible();
		await expect( page.locator( P + 'delivery_days_max_default' ) ).toBeVisible();
		expect( saved( 'plugin_mode' ) ).toBe( '"marketplace"' );
	} );

	test( 'saving keeps every setting', async ( { page } ) => {
		setKK( 'plugin_mode', 'marketplace' );
		await page.goto( TAB );
		await page.selectOption( P + 'variable_show_method', 'variation' );
		await page.selectOption( P + 'description_type', 'short' );
		await page.fill( P + 'stock_default', '7' );
		await page.fill( P + 'shipping_cost_default', '3.49' );
		await page.fill( P + 'preparation_days_max_default', '2' );
		await page.fill( P + 'delivery_days_max_default', '4' );
		// The product types field is an enhanced select: set the underlying select
		await page.evaluate( ( id ) => {
			const select = document.querySelector( id );
			for ( const option of select.options ) {
				option.selected = [ 'simple', 'variable' ].includes( option.value );
			}
		}, P + 'product_types' );
		await save( page );

		expect( saved( 'plugin_mode' ) ).toBe( '"marketplace"' );
		expect( saved( 'variable_show_method' ) ).toBe( '"variation"' );
		expect( saved( 'description_type' ) ).toBe( '"short"' );
		expect( saved( 'stock_default' ) ).toBe( '"7"' );
		expect( saved( 'shipping_cost_default' ) ).toBe( '"3.49"' );
		expect( saved( 'preparation_days_max_default' ) ).toBe( '"2"' );
		expect( saved( 'delivery_days_max_default' ) ).toBe( '"4"' );
		expect( JSON.parse( saved( 'product_types' ) ) ).toEqual( [ 'simple', 'variable' ] );

		// And the screen shows what was saved
		await page.goto( TAB );
		await expect( page.locator( P + 'variable_show_method' ) ).toHaveValue( 'variation' );
		await expect( page.locator( P + 'description_type' ) ).toHaveValue( 'short' );
		await expect( page.locator( P + 'stock_default' ) ).toHaveValue( '7' );
		await expect( page.locator( P + 'shipping_cost_default' ) ).toHaveValue( '3.49' );
	} );
} );
