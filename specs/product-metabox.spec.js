/**
 * The KuantoKusta tab on the product edit screen: its fields, hiding them when the product is
 * hidden from the feed, and saving them with the product.
 */
const { test, expect } = require( '@playwright/test' );
const { fixtures, setKK, productMeta, PRO_ACTIVE } = require( './helpers' );

test.describe( 'Product KuantoKusta tab', () => {
	test.beforeEach( () => {
		test.skip( fixtures().proActive, PRO_ACTIVE );
		setKK( 'plugin_mode', 'marketplace' );
		setKK( 'shipping_cost_default', '2.5' );
	} );

	test( 'shows and saves the fields', async ( { page } ) => {
		const id = fixtures().simpleId;
		await page.goto( `/wp-admin/post.php?post=${ id }&action=edit` );
		await page.click( '#woocommerce-product-data li.kuantokusta_options a' );
		const panel = page.locator( '#kuantokusta' );
		await expect( panel ).toBeVisible();
		await expect( panel.locator( '#_kuantokusta_shipping' ) ).toHaveValue( '4.25' );
		await expect( panel.locator( '#_kuantokusta_shipping' ) ).toHaveAttribute( 'placeholder', /\(2\.5\)/ );
		await expect( panel.locator( '#_kuantokusta_preparation_days_max' ) ).toBeVisible();

		// Hidden from the feed: the other fields are hidden too
		await panel.locator( '#_kuantokusta_hide' ).check();
		await expect( panel.locator( '#_kuantokusta_shipping' ) ).toBeHidden();
		await panel.locator( '#_kuantokusta_hide' ).uncheck();
		await expect( panel.locator( '#_kuantokusta_shipping' ) ).toBeVisible();

		await panel.locator( '#_kuantokusta_shipping' ).fill( '5.5' );
		await panel.locator( '#_kuantokusta_preparation_days_max' ).fill( '3' );
		await panel.locator( '#_kuantokusta_delivery_days_max' ).fill( '6' );
		await Promise.all( [ page.waitForURL( /message=/ ), page.click( '#publish' ) ] );

		expect( productMeta( id, '_kuantokusta_shipping' ) ).toBe( '5.5' );
		expect( productMeta( id, '_kuantokusta_preparation_days_max' ) ).toBe( '3' );
		expect( productMeta( id, '_kuantokusta_delivery_days_max' ) ).toBe( '6' );
		expect( productMeta( id, '_kuantokusta_hide' ) ).toBe( '' );

		await page.click( '#woocommerce-product-data li.kuantokusta_options a' );
		await expect( panel.locator( '#_kuantokusta_shipping' ) ).toHaveValue( '5.5' );
	} );

	test( 'hiding a product from the feed', async ( { page } ) => {
		const id = fixtures().simpleId;
		await page.goto( `/wp-admin/post.php?post=${ id }&action=edit` );
		await page.click( '#woocommerce-product-data li.kuantokusta_options a' );
		await page.locator( '#_kuantokusta_hide' ).check();
		await Promise.all( [ page.waitForURL( /message=/ ), page.click( '#publish' ) ] );
		expect( productMeta( id, '_kuantokusta_hide' ) ).toBe( 'yes' );
		// Back as it was for the other specs
		await page.click( '#woocommerce-product-data li.kuantokusta_options a' );
		await page.locator( '#_kuantokusta_hide' ).uncheck();
		await Promise.all( [ page.waitForURL( /message=/ ), page.click( '#publish' ) ] );
		expect( productMeta( id, '_kuantokusta_hide' ) ).toBe( '' );
	} );
} );
