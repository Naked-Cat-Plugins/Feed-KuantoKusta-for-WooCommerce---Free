<?php
/**
 * Base for the Feed KuantoKusta tests.
 *
 * @package FeedKuantoKusta
 */

/**
 * Every test starts as if the plugin's settings were never saved, with taxes off so prices are the
 * ones entered, and gets helpers to create products and render the feed.
 */
abstract class KK_TestCase extends NakedCat_Tests_TestCase {

	/**
	 * The plugin's option prefix.
	 */
	const PREFIX = 'wc_feed_kuantokusta_';

	/**
	 * The main plugin instance.
	 *
	 * @var WC_Feed_KuantoKusta
	 */
	protected $kk;

	/**
	 * A token in every SKU this test creates, used to render a feed with only its products.
	 *
	 * @var string
	 */
	protected $token;

	/**
	 * Products created so far, to give each SKU a different number.
	 *
	 * @var int
	 */
	private $sku_count = 0;

	/**
	 * Set up.
	 */
	protected function setUp(): void {
		parent::setUp();
		if ( self::pro_active() ) {
			$this->markTestSkipped( 'The Feed KuantoKusta PRO add-on is active on this install: the free plugin is tested without it. Deactivate it and run again.' );
		}
		$this->kk    = WC_Feed_KuantoKusta();
		$this->token = 'nkkt' . wp_rand( 100000, 999999 );
		if ( $this->in_isolation() ) {
			// A test in a separate process changes no setting: if that process dies, nothing would put them back
			return;
		}
		// Registered first, so it runs last: the plugin reads its settings again once the originals are back
		$this->on_teardown(
			function () {
				$this->kk->init_settings();
			}
		);
		// The PRO add-on shares this prefix and keeps its license key in wc_feed_kuantokusta_pro_key
		$this->forget_options( self::PREFIX, array( '/licen/', '/_activation_key$/', '/_pro_key$/' ) );
		$this->set_option( 'woocommerce_calc_taxes', 'no' );
		$this->set_option( 'woocommerce_weight_unit', 'kg' );
		$this->set_option( 'woocommerce_price_num_decimals', '2' );
		// Saved by the settings screen on every real shop: with no product type chosen the feed is empty
		$this->set_option( self::PREFIX . 'plugin_mode', 'comparison' );
		$this->set_option( self::PREFIX . 'product_types', array( 'simple', 'variable' ) );
		$this->kk->init_settings();
	}

	/**
	 * Whether this test runs in a separate process.
	 *
	 * @return bool
	 */
	protected function in_isolation() {
		return (bool) ( new ReflectionProperty( PHPUnit\Framework\TestCase::class, 'inIsolation' ) )->getValue( $this );
	}

	/**
	 * Whether the PRO add-on is loaded.
	 *
	 * @return bool
	 */
	public static function pro_active() {
		return class_exists( 'WC_Feed_KuantoKusta_Pro' ) || defined( 'KUANTOKUSTA_PRO_REQUIRED_FREE' );
	}

	/**
	 * WooCommerce's admin functions (settings fields, product data fields), loaded only in wp-admin.
	 */
	protected function load_wc_admin() {
		include_once WC_ABSPATH . 'includes/admin/wc-admin-functions.php';
		include_once WC_ABSPATH . 'includes/admin/wc-meta-box-functions.php';
		include_once WC_ABSPATH . 'includes/admin/class-wc-admin-settings.php';
	}

	/**
	 * Save a plugin setting for this test only and have the plugin read it.
	 *
	 * @param string $name  Setting name, without the prefix (plugin_mode, product_types...).
	 * @param mixed  $value Value.
	 */
	protected function set_kk( $name, $value ) {
		$this->set_option( self::PREFIX . $name, $value );
		$this->kk->init_settings();
	}

	/**
	 * A published simple product with this test's SKU token, deleted in tearDown().
	 *
	 * @param float $price Regular price.
	 * @param array $props More WC_Product setters, as prop => value.
	 * @param array $meta  Meta data, as key => value.
	 * @return WC_Product
	 */
	protected function kk_product( $price = 10, $props = array(), $meta = array() ) {
		$product = $this->make_product( $price, array_merge( array( 'sku' => $this->next_sku() ), $props ) );
		foreach ( $meta as $key => $value ) {
			$product->update_meta_data( $key, $value );
		}
		$product->save();
		return wc_get_product( $product->get_id() );
	}

	/**
	 * A published variable product with this test's SKU token, and its variations, deleted in tearDown().
	 *
	 * @param array $variations One array per variation: 'size' (attribute value) plus WC_Product_Variation props.
	 * @param array $props      More WC_Product_Variable setters.
	 * @return WC_Product_Variable
	 */
	protected function kk_variable_product( $variations, $props = array() ) {
		$attribute = new WC_Product_Attribute();
		$attribute->set_name( 'size' );
		$attribute->set_options( wp_list_pluck( $variations, 'size' ) );
		$attribute->set_visible( true );
		$attribute->set_variation( true );

		$product = new WC_Product_Variable();
		$product->set_name( 'nakedcat test variable' );
		$product->set_status( 'publish' );
		$product->set_sku( $this->next_sku() );
		$product->set_attributes( array( $attribute ) );
		$product->set_props( $props );
		$id  = $product->save();
		$ids = array();
		$this->on_teardown(
			function () use ( $id, &$ids ) {
				foreach ( $ids as $variation_id ) {
					$variation = wc_get_product( $variation_id );
					if ( $variation ) {
						$variation->delete( true );
					}
				}
				$product = wc_get_product( $id );
				if ( $product ) {
					$product->delete( true );
				}
			}
		);

		foreach ( $variations as $args ) {
			$variation = new WC_Product_Variation();
			$variation->set_parent_id( $id );
			$variation->set_attributes( array( 'size' => $args['size'] ) );
			unset( $args['size'] );
			$variation->set_status( 'publish' );
			$variation->set_props( $args );
			$ids[] = $variation->save();
		}
		WC_Product_Variable::sync( $id );
		wc_delete_product_transients( $id );
		return wc_get_product( $id );
	}

	/**
	 * The next SKU with this test's token.
	 *
	 * @return string
	 */
	protected function next_sku() {
		++$this->sku_count;
		return $this->token . '-' . $this->sku_count;
	}

	/**
	 * An image attachment (no file on disk), deleted in tearDown().
	 *
	 * @param string $name File name.
	 * @return int Attachment ID.
	 */
	protected function kk_image( $name ) {
		$id = wp_insert_attachment(
			array(
				'post_mime_type' => 'image/jpeg',
				'post_title'     => $name,
				'post_status'    => 'inherit',
			),
			$this->token . '-' . $name
		);
		$this->assertIsInt( $id );
		$this->on_teardown(
			function () use ( $id ) {
				wp_delete_post( $id, true );
			}
		);
		return $id;
	}

	/**
	 * A product category (with an optional parent), deleted in tearDown().
	 *
	 * @param string $name   Name.
	 * @param int    $parent_id Parent term ID.
	 * @return int Term ID.
	 */
	protected function kk_category( $name, $parent_id = 0 ) {
		$term = wp_insert_term( $name . ' ' . $this->token, 'product_cat', array( 'parent' => $parent_id ) );
		$this->assertIsArray( $term );
		$id = (int) $term['term_id'];
		$this->on_teardown(
			function () use ( $id ) {
				wp_delete_term( $id, 'product_cat' );
			}
		);
		return $id;
	}

	/**
	 * Render the whole feed as KuantoKusta gets it, limited to this test's products: the products
	 * query only finds SKUs with this test's token (the install's own products are left out).
	 *
	 * @param array $get Query arguments (LIMIT, TOTAL_PRODUTOS, sku).
	 * @return string The XML.
	 */
	protected function render_feed( $get = array() ) {
		$token = $this->token;
		$only  = function ( $args ) use ( $token ) {
			$args['sku'] = $token;
			return $args;
		};
		add_filter( 'kuantokusta_query_args', $only, 1 );
		$old_get = $_GET; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$_GET    = $get; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		// The feed defines KK_IS_FEED and sends headers: in a test run both are expected to complain
		// after the first time, and only those two messages are let through.
		set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler
			function ( $errno, $message ) {
				return false !== strpos( $message, 'KK_IS_FEED' ) || false !== strpos( $message, 'Cannot modify header information' );
			},
			E_WARNING
		);
		ob_start();
		try {
			$this->kk->render_products_feed();
		} finally {
			$xml = ob_get_clean();
			restore_error_handler();
			remove_filter( 'kuantokusta_query_args', $only, 1 );
			$_GET = $old_get;
		}
		return $xml;
	}

	/**
	 * The product nodes of a feed, as id_product => fields (name => text), checking the XML is well-formed.
	 *
	 * @param string $xml The feed.
	 * @return array
	 */
	protected function nodes( $xml ) {
		$previous = libxml_use_internal_errors( true );
		$doc      = simplexml_load_string( $xml, 'SimpleXMLElement', LIBXML_NOCDATA );
		$errors   = libxml_get_errors();
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );
		$this->assertNotFalse( $doc, 'The feed is not well-formed XML: ' . implode( ' ', wp_list_pluck( $errors, 'message' ) ) . "\n" . $xml );
		$this->assertSame( 'products', $doc->getName() );
		$out = array();
		foreach ( $doc->product as $node ) {
			$fields = array();
			foreach ( $node->children() as $child ) {
				$fields[ $child->getName() ] = trim( (string) $child );
			}
			$out[ $fields['id_product'] ] = $fields;
		}
		return $out;
	}

	/**
	 * The feed's node for one product (or "parent-variation" id), failing when it is not there.
	 *
	 * @param string|int $id  The id_product.
	 * @param array      $get More query arguments.
	 * @return array
	 */
	protected function node( $id, $get = array() ) {
		$nodes = $this->nodes( $this->render_feed( $get ) );
		$this->assertArrayHasKey( (string) $id, $nodes, 'Product ' . $id . ' is not in the feed.' );
		return $nodes[ (string) $id ];
	}
}
