<?php
/**
 * The KuantoKusta tab on the product edit screen.
 *
 * @package FeedKuantoKusta
 */

/**
 * Product metabox tests.
 */
class ProductMetaboxTest extends KK_TestCase {

	/**
	 * Set up.
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->load_wc_admin();
		$this->as_user( $this->make_user( 'administrator' ) );
		$old_post   = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$old_global = $GLOBALS['post'] ?? null;
		$this->on_teardown(
			function () use ( $old_post, $old_global ) {
				$_POST           = $old_post;
				$GLOBALS['post'] = $old_global; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			}
		);
	}

	/**
	 * The panel's HTML for a product.
	 *
	 * @param WC_Product $product The product.
	 * @return string
	 */
	private function panel( $product ) {
		$GLOBALS['post'] = get_post( $product->get_id() ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		ob_start();
		$this->kk->woocommerce_product_data_panels();
		return ob_get_clean();
	}

	/**
	 * The tab is added to the product data box.
	 */
	public function test_tab() {
		$tabs = apply_filters( 'woocommerce_product_data_tabs', array() );
		$this->assertArrayHasKey( 'kuantokusta', $tabs );
		$this->assertSame( 'kuantokusta', $tabs['kuantokusta']['target'] );
	}

	/**
	 * Comparison mode: hide and shipping fields, no preparation or delivery days, the Brand pointing to PRO.
	 */
	public function test_panel_comparison() {
		$this->set_kk( 'plugin_mode', 'comparison' );
		$this->set_kk( 'shipping_cost_default', '4.5' );
		$html = $this->panel( $this->kk_product() );
		$this->assertStringContainsString( 'id="_kuantokusta_hide"', $html );
		$this->assertStringContainsString( 'id="_kuantokusta_shipping"', $html );
		$this->assertStringContainsString( '(4.5)', $html, 'The shipping placeholder shows the default.' );
		$this->assertStringNotContainsString( 'id="_kuantokusta_preparation_days_max"', $html );
		$this->assertStringNotContainsString( 'id="_kuantokusta_delivery_days_max"', $html );
		$this->assertStringContainsString( '_kuantokusta_brand_field', $html );
	}

	/**
	 * Marketplace mode adds preparation and delivery days.
	 */
	public function test_panel_marketplace() {
		$this->set_kk( 'plugin_mode', 'marketplace' );
		$html = $this->panel( $this->kk_product() );
		$this->assertStringContainsString( 'id="_kuantokusta_preparation_days_max"', $html );
		$this->assertStringContainsString( 'id="_kuantokusta_delivery_days_max"', $html );
	}

	/**
	 * The old EAN field is only shown while it holds a value and the WooCommerce GTIN field is empty.
	 */
	public function test_panel_ean() {
		$html = $this->panel( $this->kk_product() );
		$this->assertStringNotContainsString( 'id="_kuantokusta_ean"', $html );
		$this->assertStringContainsString( 'The EAN / UPC is now set on the WooCommerce', $html );

		$html = $this->panel( $this->kk_product( 10, array(), array( '_kuantokusta_ean' => '5600000000002' ) ) );
		$this->assertStringContainsString( 'id="_kuantokusta_ean"', $html );
		$this->assertStringContainsString( '5600000000002', $html );

		$html = $this->panel( $this->kk_product( 10, array( 'global_unique_id' => '5600000000003' ), array( '_kuantokusta_ean' => '5600000000002' ) ) );
		$this->assertStringNotContainsString( 'id="_kuantokusta_ean"', $html );
	}

	/**
	 * Saving the product keeps every field.
	 */
	public function test_save() {
		$product = $this->kk_product();
		$_POST   = array(
			'_kuantokusta_hide'                 => 'yes',
			'_kuantokusta_ean'                  => '5600000000004',
			'_kuantokusta_shipping'             => '3.75',
			'_kuantokusta_preparation_days_max' => '2',
			'_kuantokusta_delivery_days_max'    => '5',
		);
		$this->kk->woocommerce_process_product_meta( $product->get_id() );
		$product = wc_get_product( $product->get_id() );
		$this->assertSame( 'yes', $product->get_meta( '_kuantokusta_hide' ) );
		$this->assertSame( '5600000000004', $product->get_meta( '_kuantokusta_ean' ) );
		$this->assertSame( '3.75', $product->get_meta( '_kuantokusta_shipping' ) );
		$this->assertSame( '2', $product->get_meta( '_kuantokusta_preparation_days_max' ) );
		$this->assertSame( '5', $product->get_meta( '_kuantokusta_delivery_days_max' ) );

		// Unticked and emptied
		$_POST = array();
		$this->kk->woocommerce_process_product_meta( $product->get_id() );
		$product = wc_get_product( $product->get_id() );
		$this->assertSame( '', $product->get_meta( '_kuantokusta_hide' ) );
		$this->assertSame( '', $product->get_meta( '_kuantokusta_shipping' ) );
	}

	/**
	 * Filling in the WooCommerce GTIN field removes the old EAN.
	 */
	public function test_save_gtin_removes_old_ean() {
		$product = $this->kk_product( 10, array(), array( '_kuantokusta_ean' => '5600000000005' ) );
		$_POST   = array(
			'_kuantokusta_ean'  => '5600000000005',
			'_global_unique_id' => '5600000000006',
		);
		$this->kk->woocommerce_process_product_meta( $product->get_id() );
		$product = wc_get_product( $product->get_id() );
		$this->assertFalse( $product->meta_exists( '_kuantokusta_ean' ) );
	}

	/**
	 * The kuantokusta_process_product_meta filter saves extra fields, and kuantokusta_process_product_meta_end runs.
	 */
	public function test_save_hooks() {
		$product = $this->kk_product();
		$ended   = 0;
		$this->add_test_filter(
			'kuantokusta_process_product_meta',
			function ( $meta ) {
				$meta['_kuantokusta_extra'] = 'extra';
				return $meta;
			}
		);
		$this->add_test_filter(
			'kuantokusta_process_product_meta_end',
			function ( $post_id ) use ( &$ended ) {
				$ended = $post_id;
			}
		);
		$_POST = array();
		$this->kk->woocommerce_process_product_meta( $product->get_id() );
		$this->assertSame( 'extra', wc_get_product( $product->get_id() )->get_meta( '_kuantokusta_extra' ) );
		$this->assertSame( $product->get_id(), $ended );
	}

	/**
	 * The save is hooked to WooCommerce's product save.
	 */
	public function test_save_hooked() {
		$this->assertNotFalse( has_action( 'woocommerce_process_product_meta', array( $this->kk, 'woocommerce_process_product_meta' ) ) );
		$this->assertNotFalse( has_action( 'woocommerce_product_data_panels', array( $this->kk, 'woocommerce_product_data_panels' ) ) );
	}
}
