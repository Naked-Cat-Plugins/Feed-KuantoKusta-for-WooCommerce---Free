<?php
/**
 * The KuantoKusta tab in WooCommerce > Settings.
 *
 * @package FeedKuantoKusta
 */

/**
 * Settings tests.
 */
class SettingsTest extends KK_TestCase {

	/**
	 * The setting IDs get_settings() returns.
	 *
	 * @return string[]
	 */
	private function setting_ids() {
		$ids = array();
		foreach ( $this->kk->get_settings() as $setting ) {
			if ( ! empty( $setting['id'] ) ) {
				$ids[] = $setting['id'];
			}
		}
		return $ids;
	}

	/**
	 * The tab, its screen and its save are hooked, and the plugins list links to it.
	 */
	public function test_tab_registered() {
		$tabs = apply_filters( 'woocommerce_settings_tabs_array', array() );
		$this->assertArrayHasKey( 'kuantokusta', $tabs );
		$this->assertNotFalse( has_action( 'woocommerce_settings_tabs_kuantokusta', array( $this->kk, 'settings_tab' ) ) );
		$this->assertNotFalse( has_action( 'woocommerce_update_options_kuantokusta', array( $this->kk, 'update_settings' ) ) );
		$links = apply_filters( 'plugin_action_links_' . plugin_basename( KUANTOKUSTA_FREE_PLUGIN_FILE ), array() );
		$this->assertStringContainsString( 'page=wc-settings&amp;tab=kuantokusta', $links['kk_settings'] );
	}

	/**
	 * Comparison mode: no stock, preparation or delivery settings.
	 */
	public function test_fields_comparison() {
		$this->set_kk( 'plugin_mode', 'comparison' );
		$ids = $this->setting_ids();
		foreach ( array( 'plugin_mode', 'product_types', 'variable_show_method', 'description_type', 'shipping_cost_default' ) as $name ) {
			$this->assertContains( self::PREFIX . $name, $ids );
		}
		foreach ( array( 'stock_default', 'preparation_days_max_default', 'delivery_days_max_default' ) as $name ) {
			$this->assertNotContains( self::PREFIX . $name, $ids );
		}
	}

	/**
	 * Marketplace mode adds the stock, preparation and delivery settings.
	 */
	public function test_fields_marketplace() {
		$this->set_kk( 'plugin_mode', 'marketplace' );
		$ids = $this->setting_ids();
		foreach ( array( 'stock_default', 'preparation_days_max_default', 'delivery_days_max_default' ) as $name ) {
			$this->assertContains( self::PREFIX . $name, $ids );
		}
	}

	/**
	 * The wc_settings_kuantokusta_settings filter adds settings, which get the plugin's prefix.
	 */
	public function test_settings_filter() {
		$this->add_test_filter(
			'wc_settings_kuantokusta_settings',
			function ( $settings, $mode ) {
				$settings['extra'] = array(
					'name' => 'Extra ' . $mode,
					'type' => 'text',
					'id_'  => 'extra',
				);
				return $settings;
			},
			10,
			2
		);
		$this->set_kk( 'plugin_mode', 'marketplace' );
		$settings = $this->kk->get_settings();
		$this->assertSame( self::PREFIX . 'extra', $settings['extra']['id'] );
		$this->assertSame( 'Extra marketplace', $settings['extra']['name'] );
	}

	/**
	 * The settings screen shows every field, the feed URL and the documentation.
	 */
	public function test_screen() {
		$this->set_kk( 'plugin_mode', 'marketplace' );
		$this->as_user( $this->make_user( 'administrator' ) );
		$this->load_wc_admin();
		ob_start();
		$this->kk->settings_tab();
		$html = ob_get_clean();
		foreach ( $this->setting_ids() as $id ) {
			$this->assertStringContainsString( 'id="' . $id . '"', $html );
		}
		$this->assertStringContainsString( esc_url( get_feed_link( 'kuantokusta' ) ), $html );
		$this->assertStringContainsString( 'kuantokusta_product_node_default_xml_fields', $html );
		// The brand filters run only in the PRO add-on, which documents them itself
		if ( ! self::pro_active() ) {
			$this->assertStringNotContainsString( 'kuantokusta_product_node_default_brand', $html );
		}
		$this->assertStringContainsString( 'KuantoKusta settings (' . $this->kk->version . ')', $html );
	}

	/**
	 * Saving keeps what was posted and the plugin reads it on the next request.
	 */
	public function test_save() {
		$this->set_kk( 'plugin_mode', 'marketplace' );
		$this->load_wc_admin();
		$this->add_test_filter( 'wp_redirect', '__return_false' );
		$old_post = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$this->on_teardown(
			function () use ( $old_post ) {
				$_POST = $old_post;
			}
		);
		$_POST = array(
			self::PREFIX . 'plugin_mode'                  => 'marketplace',
			self::PREFIX . 'product_types'                => array( 'simple', 'variable' ),
			self::PREFIX . 'variable_show_method'         => 'variation',
			self::PREFIX . 'description_type'             => 'short',
			self::PREFIX . 'stock_default'                => '4',
			self::PREFIX . 'shipping_cost_default'        => '2.99',
			self::PREFIX . 'preparation_days_max_default' => '2',
			self::PREFIX . 'delivery_days_max_default'    => '3',
		);
		$this->kk->update_settings();
		$this->kk->init_settings();
		$this->assertSame( 'marketplace', $this->kk->mode );
		$this->assertSame( array( 'simple', 'variable' ), $this->kk->get_setting( 'product_types' ) );
		$this->assertSame( 'variation', $this->kk->get_setting( 'variable_show_method' ) );
		$this->assertSame( 'short', $this->kk->get_setting( 'description_type' ) );
		$this->assertSame( '4', $this->kk->get_setting( 'stock_default' ) );
		$this->assertSame( '2.99', $this->kk->get_setting( 'shipping_cost_default' ) );
		$this->assertSame( '2', $this->kk->get_setting( 'preparation_days_max_default' ) );
		$this->assertSame( '3', $this->kk->get_setting( 'delivery_days_max_default' ) );
	}

	/**
	 * Settings that were never saved read as empty, never as another plugin's value.
	 */
	public function test_get_setting_unknown() {
		$this->assertSame( '', $this->kk->get_setting( 'does_not_exist' ) );
	}
}
