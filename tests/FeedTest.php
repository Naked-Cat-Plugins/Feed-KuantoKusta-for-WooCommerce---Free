<?php
/**
 * The products feed: which products are in it and what each node says.
 *
 * @package FeedKuantoKusta
 */

/**
 * Feed generation tests.
 */
class FeedTest extends KK_TestCase {

	/**
	 * The feed is registered with WordPress.
	 */
	public function test_feed_registered() {
		global $wp_rewrite;
		$this->assertNotFalse( has_action( 'init', array( $this->kk, 'add_products_feed' ) ) );
		$this->assertContains( 'kuantokusta', $wp_rewrite->feeds );
		$this->assertNotFalse( has_action( 'do_feed_kuantokusta', array( $this->kk, 'render_products_feed' ) ) );
	}

	/**
	 * Well-formed XML with the blog charset, one node per product.
	 */
	public function test_xml_well_formed() {
		$product = $this->kk_product( 10, array( 'name' => 'Tom & Jerry <b>"quoted"</b>' ) );
		$xml     = $this->render_feed();
		$this->assertStringStartsWith( '<?xml version="1.0" encoding="' . get_option( 'blog_charset' ) . '"?>', $xml );
		$nodes = $this->nodes( $xml );
		$this->assertCount( 1, $nodes );
		$this->assertStringContainsString( 'Jerry', $nodes[ $product->get_id() ]['designation'] );
	}

	/**
	 * A simple product in comparison mode: every field.
	 */
	public function test_simple_product_comparison() {
		$this->set_kk( 'plugin_mode', 'comparison' );
		$this->set_kk( 'description_type', 'full' );
		$product = $this->kk_product(
			20,
			array(
				'name'              => 'KK simple',
				'sale_price'        => '15',
				'description'       => 'Full description',
				'short_description' => 'Short description',
				'weight'            => '1.5',
			)
		);
		$node    = $this->node( $product->get_id() );
		$this->assertSame( 'comparison', $node['mode'] );
		$this->assertSame( 'simple', $node['woocommerce_product_type'] );
		$this->assertSame( (string) $product->get_id(), $node['id_product'] );
		$this->assertSame( $product->get_permalink(), $node['product_url'] );
		$this->assertSame( 'KK simple', $node['designation'] );
		$this->assertSame( '20', $node['regular_price'] );
		$this->assertSame( '15', $node['current_price'] );
		$this->assertSame( '1', $node['stock'] );
		$this->assertSame( '<p>Full description</p>', $node['description'] );
		$this->assertSame( $product->get_sku(), $node['reference'] );
		$this->assertSame( '1.5 kg', $node['weight'] );
		$this->assertSame( '', $node['upc_ean'] );
		$this->assertSame( '', $node['shipping_cost'] );
		foreach ( array( 'stock_qty', 'stock_availability', 'preparation_days_max', 'delivery_days_max' ) as $marketplace_only ) {
			$this->assertArrayNotHasKey( $marketplace_only, $node );
		}
	}

	/**
	 * Marketplace mode: stock quantity, availability, preparation and delivery days, and no comparison stock.
	 */
	public function test_simple_product_marketplace() {
		$this->set_kk( 'plugin_mode', 'marketplace' );
		$this->set_kk( 'preparation_days_max_default', '3' );
		$this->set_kk( 'delivery_days_max_default', '4' );
		$product = $this->kk_product(
			10,
			array(
				'manage_stock'   => true,
				'stock_quantity' => 7,
			)
		);
		$node    = $this->node( $product->get_id() );
		$this->assertSame( 'marketplace', $node['mode'] );
		$this->assertArrayNotHasKey( 'stock', $node );
		$this->assertSame( '7', $node['stock_qty'] );
		$this->assertSame( 'Y', $node['stock_availability'] );
		$this->assertSame( '3', $node['preparation_days_max'] );
		$this->assertSame( '4', $node['delivery_days_max'] );
	}

	/**
	 * Comparison stock: the quantity when stock is managed, 1 or 0 when it is not.
	 */
	public function test_comparison_stock() {
		$this->set_kk( 'plugin_mode', 'comparison' );
		$managed      = $this->kk_product(
			10,
			array(
				'manage_stock'   => true,
				'stock_quantity' => 4,
			)
		);
		$in_stock     = $this->kk_product( 10 );
		$out_of_stock = $this->kk_product( 10, array( 'stock_status' => 'outofstock' ) );
		$nodes        = $this->nodes( $this->render_feed() );
		$this->assertSame( '4', $nodes[ $managed->get_id() ]['stock'] );
		$this->assertSame( '1', $nodes[ $in_stock->get_id() ]['stock'] );
		$this->assertSame( '0', $nodes[ $out_of_stock->get_id() ]['stock'], 'Out of stock products stay in the feed, with stock 0.' );
	}

	/**
	 * Marketplace stock: the default stock setting for products that do not manage stock, 1 without it, 0 out of stock.
	 */
	public function test_marketplace_stock_default() {
		$this->set_kk( 'plugin_mode', 'marketplace' );
		$in_stock     = $this->kk_product( 10 );
		$out_of_stock = $this->kk_product( 10, array( 'stock_status' => 'outofstock' ) );

		$nodes = $this->nodes( $this->render_feed() );
		$this->assertSame( '1', $nodes[ $in_stock->get_id() ]['stock_qty'], 'Without a default stock setting, 1.' );
		$this->assertSame( 'Y', $nodes[ $in_stock->get_id() ]['stock_availability'] );
		$this->assertSame( '0', $nodes[ $out_of_stock->get_id() ]['stock_qty'] );
		$this->assertSame( 'N', $nodes[ $out_of_stock->get_id() ]['stock_availability'] );

		$this->set_kk( 'stock_default', '6' );
		$nodes = $this->nodes( $this->render_feed() );
		$this->assertSame( '6', $nodes[ $in_stock->get_id() ]['stock_qty'] );
		$this->assertSame( '0', $nodes[ $out_of_stock->get_id() ]['stock_qty'] );
	}

	/**
	 * Products hidden from the feed on their KuantoKusta tab are left out.
	 */
	public function test_hidden_product() {
		$shown  = $this->kk_product( 10 );
		$hidden = $this->kk_product( 10, array(), array( '_kuantokusta_hide' => 'yes' ) );
		$nodes  = $this->nodes( $this->render_feed() );
		$this->assertArrayHasKey( $shown->get_id(), $nodes );
		$this->assertArrayNotHasKey( $hidden->get_id(), $nodes );
	}

	/**
	 * Only published products.
	 */
	public function test_unpublished_product() {
		$draft = $this->kk_product( 10, array( 'status' => 'draft' ) );
		$this->assertArrayNotHasKey( $draft->get_id(), $this->nodes( $this->render_feed() ) );
	}

	/**
	 * The product types setting limits which products are in the feed.
	 */
	public function test_product_types() {
		$simple   = $this->kk_product( 10 );
		$variable = $this->kk_variable_product(
			array(
				array(
					'size'          => 'S',
					'regular_price' => '5',
				),
			)
		);

		$this->set_kk( 'product_types', array( 'simple' ) );
		$nodes = $this->nodes( $this->render_feed() );
		$this->assertArrayHasKey( $simple->get_id(), $nodes );
		$this->assertArrayNotHasKey( $variable->get_id(), $nodes );

		$this->set_kk( 'product_types', array( 'variable' ) );
		$nodes = $this->nodes( $this->render_feed() );
		$this->assertArrayNotHasKey( $simple->get_id(), $nodes );
		$this->assertArrayHasKey( $variable->get_id(), $nodes );
	}

	/**
	 * Variable products, "Only base variable product": one node, with the lowest price.
	 */
	public function test_variable_base() {
		$this->set_kk( 'variable_show_method', 'base' );
		$variable = $this->kk_variable_product(
			array(
				array(
					'size'          => 'S',
					'regular_price' => '12',
				),
				array(
					'size'          => 'M',
					'regular_price' => '9',
				),
			)
		);
		$nodes    = $this->nodes( $this->render_feed() );
		$this->assertCount( 1, $nodes );
		$node = $nodes[ $variable->get_id() ];
		$this->assertSame( 'variable', $node['woocommerce_product_type'] );
		$this->assertSame( '9', $node['current_price'] );
	}

	/**
	 * Variable products, "Each product variation": one node per variation, titled after the
	 * variation description, its SKU or its ID, with its own price, stock and image.
	 */
	public function test_variable_each_variation() {
		$this->set_kk( 'variable_show_method', 'variation' );
		$this->set_kk( 'plugin_mode', 'comparison' );
		$parent_image    = $this->kk_image( 'parent.jpg' );
		$variation_image = $this->kk_image( 'variation.jpg' );
		$variable        = $this->kk_variable_product(
			array(
				array(
					'size'           => 'S',
					'regular_price'  => '12',
					'sale_price'     => '10',
					'description'    => 'Small one',
					'manage_stock'   => true,
					'stock_quantity' => 3,
					'image_id'       => $variation_image,
				),
				array(
					'size'          => 'M',
					'regular_price' => '9',
					'sku'           => $this->token . '-medium',
				),
				array(
					'size'          => 'L',
					'regular_price' => '8',
				),
			),
			array(
				'image_id' => $parent_image,
				'weight'   => '2',
			)
		);
		$children        = $variable->get_children();
		$nodes           = $this->nodes( $this->render_feed() );
		$this->assertCount( 3, $nodes );
		$this->assertArrayNotHasKey( $variable->get_id(), $nodes, 'No node for the variable product itself.' );

		list( $small, $medium, $large ) = $children;
		$s                              = $nodes[ $variable->get_id() . '-' . $small ];
		$m                              = $nodes[ $variable->get_id() . '-' . $medium ];
		$l                              = $nodes[ $variable->get_id() . '-' . $large ];

		$this->assertSame( 'variation', $s['woocommerce_product_type'] );
		$this->assertStringEndsWith( ' - Small one', $s['designation'] );
		$this->assertStringEndsWith( ' (' . $this->token . '-medium)', $m['designation'] );
		$this->assertStringEndsWith( ' (' . $variable->get_sku() . ')', $l['designation'], 'A variation without a SKU of its own is titled with the product SKU.' );

		$this->assertSame( '12', $s['regular_price'] );
		$this->assertSame( '10', $s['current_price'] );
		$this->assertSame( '9', $m['current_price'] );
		$this->assertSame( '3', $s['stock'] );
		$this->assertSame( 'Y', $m['stock'] );

		$this->assertSame( wp_get_attachment_url( $variation_image ), $s['image_url'] );
		$this->assertSame( wp_get_attachment_url( $parent_image ), $m['image_url'], 'A variation without an image uses the product image.' );

		$this->assertSame( $this->token . '-medium', $m['reference'] );
		$this->assertSame( $variable->get_sku(), $l['reference'], 'A variation without a SKU uses the product SKU.' );
		$this->assertSame( '2 kg', $l['weight'], 'A variation without a weight uses the product weight.' );
		$this->assertStringContainsString( 'Small one', $s['description'] );
	}

	/**
	 * Marketplace mode on variations: stock quantity from the variation, or the default stock.
	 */
	public function test_variation_marketplace_stock() {
		$this->set_kk( 'variable_show_method', 'variation' );
		$this->set_kk( 'plugin_mode', 'marketplace' );
		$this->set_kk( 'stock_default', '5' );
		$variable               = $this->kk_variable_product(
			array(
				array(
					'size'           => 'S',
					'regular_price'  => '12',
					'manage_stock'   => true,
					'stock_quantity' => 3,
				),
				array(
					'size'          => 'M',
					'regular_price' => '9',
				),
			)
		);
		list( $small, $medium ) = $variable->get_children();
		$nodes                  = $this->nodes( $this->render_feed() );
		$this->assertSame( '3', $nodes[ $variable->get_id() . '-' . $small ]['stock_qty'] );
		$this->assertSame( '5', $nodes[ $variable->get_id() . '-' . $medium ]['stock_qty'] );
		$this->assertSame( 'Y', $nodes[ $variable->get_id() . '-' . $medium ]['stock_availability'] );
	}

	/**
	 * Shipping cost: the default setting, overridden per product, where 0 means free shipping (not the default).
	 */
	public function test_shipping_cost() {
		$this->set_kk( 'shipping_cost_default', '3.5' );
		$default  = $this->kk_product( 10 );
		$override = $this->kk_product( 10, array(), array( '_kuantokusta_shipping' => '6.25' ) );
		$free     = $this->kk_product( 10, array(), array( '_kuantokusta_shipping' => '0' ) );
		$nodes    = $this->nodes( $this->render_feed() );
		$this->assertSame( '3.5', $nodes[ $default->get_id() ]['shipping_cost'] );
		$this->assertSame( '6.25', $nodes[ $override->get_id() ]['shipping_cost'] );
		$this->assertSame( '0', $nodes[ $free->get_id() ]['shipping_cost'] );
	}

	/**
	 * Preparation and delivery days: the defaults, overridden per product.
	 */
	public function test_preparation_and_delivery_days() {
		$this->set_kk( 'plugin_mode', 'marketplace' );
		$this->set_kk( 'preparation_days_max_default', '2' );
		$this->set_kk( 'delivery_days_max_default', '3' );
		$default  = $this->kk_product( 10 );
		$override = $this->kk_product(
			10,
			array(),
			array(
				'_kuantokusta_preparation_days_max' => '8',
				'_kuantokusta_delivery_days_max'    => '9',
			)
		);
		$nodes    = $this->nodes( $this->render_feed() );
		$this->assertSame( '2', $nodes[ $default->get_id() ]['preparation_days_max'] );
		$this->assertSame( '3', $nodes[ $default->get_id() ]['delivery_days_max'] );
		$this->assertSame( '8', $nodes[ $override->get_id() ]['preparation_days_max'] );
		$this->assertSame( '9', $nodes[ $override->get_id() ]['delivery_days_max'] );
	}

	/**
	 * EAN: the WooCommerce GTIN field, then the old KuantoKusta field, the GTIN winning when both are set.
	 */
	public function test_ean() {
		$gtin   = $this->kk_product( 10, array( 'global_unique_id' => '5601234567890' ) );
		$legacy = $this->kk_product( 10, array(), array( '_kuantokusta_ean' => '5609876543210' ) );
		$both   = $this->kk_product( 10, array( 'global_unique_id' => '5601111111111' ), array( '_kuantokusta_ean' => '5602222222222' ) );
		$nodes  = $this->nodes( $this->render_feed() );
		$this->assertSame( '5601234567890', $nodes[ $gtin->get_id() ]['upc_ean'] );
		$this->assertSame( '5609876543210', $nodes[ $legacy->get_id() ]['upc_ean'] );
		$this->assertSame( '5601111111111', $nodes[ $both->get_id() ]['upc_ean'] );
	}

	/**
	 * Variations use the EAN of their product.
	 */
	public function test_variation_ean_from_product() {
		$this->set_kk( 'variable_show_method', 'variation' );
		$variable = $this->kk_variable_product(
			array(
				array(
					'size'          => 'S',
					'regular_price' => '5',
				),
			),
			array( 'global_unique_id' => '5603333333333' )
		);
		$node     = $this->node( $variable->get_id() . '-' . $variable->get_children()[0] );
		$this->assertSame( '5603333333333', $node['upc_ean'] );
	}

	/**
	 * Prices: the regular price and the current (sale) price, a current price above the regular one
	 * kept unless kuantokusta_avoid_current_higher_regular says otherwise.
	 */
	public function test_prices_and_avoid_current_higher_regular() {
		$product = $this->kk_product( 20 );
		$this->add_test_filter(
			'kuantokusta_product_node_default_current_price',
			function () {
				return 25;
			}
		);
		$node = $this->node( $product->get_id() );
		$this->assertSame( '20', $node['regular_price'] );
		$this->assertSame( '25', $node['current_price'] );

		$this->add_test_filter( 'kuantokusta_avoid_current_higher_regular', '__return_true' );
		$node = $this->node( $product->get_id() );
		$this->assertSame( '20', $node['current_price'] );
	}

	/**
	 * The same for variations.
	 */
	public function test_variation_avoid_current_higher_regular() {
		$this->set_kk( 'variable_show_method', 'variation' );
		$variable = $this->kk_variable_product(
			array(
				array(
					'size'          => 'S',
					'regular_price' => '20',
				),
			)
		);
		$id       = $variable->get_id() . '-' . $variable->get_children()[0];
		$this->add_test_filter(
			'kuantokusta_product_node_variation_current_price',
			function () {
				return 25;
			}
		);
		$this->assertSame( '25', $this->node( $id )['current_price'] );
		$this->add_test_filter( 'kuantokusta_avoid_current_higher_regular', '__return_true' );
		$this->assertSame( '20', $this->node( $id )['current_price'] );
	}

	/**
	 * Prices include tax when taxes are on.
	 */
	public function test_prices_include_tax() {
		$this->set_option( 'woocommerce_calc_taxes', 'yes' );
		$this->set_option( 'woocommerce_prices_include_tax', 'no' );
		$this->set_option( 'woocommerce_tax_based_on', 'base' );
		// A tax class of its own with a 10% rate for every country, so the install's rates play no part
		$class = WC_Tax::create_tax_class( 'nakedcat test ' . $this->token );
		$this->assertIsArray( $class );
		$rate = WC_Tax::_insert_tax_rate(
			array(
				'tax_rate_country'  => '',
				'tax_rate'          => '10.0000',
				'tax_rate_name'     => 'nakedcat test',
				'tax_rate_priority' => 1,
				'tax_rate_shipping' => 0,
				'tax_rate_order'    => 0,
				'tax_rate_class'    => $class['slug'],
			)
		);
		$this->on_teardown(
			function () use ( $class, $rate ) {
				WC_Tax::_delete_tax_rate( $rate );
				WC_Tax::delete_tax_class_by( 'slug', $class['slug'] );
			}
		);
		$product = $this->kk_product(
			100,
			array(
				'sale_price' => '80',
				'tax_class'  => $class['slug'],
			)
		);
		$node    = $this->node( $product->get_id() );
		$this->assertSame( '110', $node['regular_price'] );
		$this->assertSame( '88', $node['current_price'] );
	}

	/**
	 * Image: the product image URL, empty without one.
	 */
	public function test_image() {
		$image   = $this->kk_image( 'product.jpg' );
		$with    = $this->kk_product( 10, array( 'image_id' => $image ) );
		$without = $this->kk_product( 10 );
		$nodes   = $this->nodes( $this->render_feed() );
		$this->assertSame( wp_get_attachment_url( $image ), $nodes[ $with->get_id() ]['image_url'] );
		$this->assertSame( '', $nodes[ $without->get_id() ]['image_url'] );
	}

	/**
	 * Category: the full path of the deepest category, for products and variations.
	 */
	public function test_category_path() {
		$this->set_kk( 'variable_show_method', 'variation' );
		$parent   = $this->kk_category( 'KK Parent' );
		$child    = $this->kk_category( 'KK Child', $parent );
		$product  = $this->kk_product( 10, array( 'category_ids' => array( $child ) ) );
		$variable = $this->kk_variable_product(
			array(
				array(
					'size'          => 'S',
					'regular_price' => '5',
				),
			),
			array( 'category_ids' => array( $child ) )
		);
		$expected = 'KK Parent ' . $this->token . ' > KK Child ' . $this->token;
		$nodes    = $this->nodes( $this->render_feed() );
		// The path is written inside CDATA after wp_kses_post(), so ">" arrives as "&gt;"
		$this->assertSame( $expected, html_entity_decode( $nodes[ $product->get_id() ]['category'] ) );
		$this->assertSame( $expected, html_entity_decode( $nodes[ $variable->get_id() . '-' . $variable->get_children()[0] ]['category'] ) );
	}

	/**
	 * Description: full or short as set, falling back to the other and then to the title.
	 */
	public function test_description() {
		$both     = $this->kk_product(
			10,
			array(
				'description'       => 'Long text',
				'short_description' => 'Short text',
			)
		);
		$short    = $this->kk_product( 10, array( 'short_description' => 'Only short' ) );
		$untitled = $this->kk_product( 10, array( 'name' => 'Nothing else' ) );

		$this->set_kk( 'description_type', 'full' );
		$nodes = $this->nodes( $this->render_feed() );
		$this->assertSame( '<p>Long text</p>', $nodes[ $both->get_id() ]['description'] );
		$this->assertSame( '<p>Only short</p>', $nodes[ $short->get_id() ]['description'] );
		$this->assertSame( '<p>Nothing else</p>', $nodes[ $untitled->get_id() ]['description'] );

		$this->set_kk( 'description_type', 'short' );
		$nodes = $this->nodes( $this->render_feed() );
		$this->assertSame( '<p>Short text</p>', $nodes[ $both->get_id() ]['description'] );
	}

	/**
	 * Pagination: TOTAL_PRODUTOS products from LIMIT on.
	 */
	public function test_pagination() {
		// Different dates: the feed is ordered by date, and products created in the same second have no set order
		$ids  = array(
			$this->kk_product( 10, array( 'date_created' => time() - 300 ) )->get_id(),
			$this->kk_product( 10, array( 'date_created' => time() - 200 ) )->get_id(),
			$this->kk_product( 10, array( 'date_created' => time() - 100 ) )->get_id(),
		);
		$seen = array();
		foreach ( array( 0, 1, 2 ) as $offset ) {
			$nodes = $this->nodes(
				$this->render_feed(
					array(
						'TOTAL_PRODUTOS' => '1',
						'LIMIT'          => (string) $offset,
					)
				)
			);
			$this->assertCount( 1, $nodes );
			$seen = array_merge( $seen, array_keys( $nodes ) );
		}
		sort( $seen );
		sort( $ids );
		$this->assertSame( $ids, $seen );
		$this->assertCount(
			0,
			$this->nodes(
				$this->render_feed(
					array(
						'TOTAL_PRODUTOS' => '1',
						'LIMIT'          => '3',
					)
				)
			)
		);
	}

	/**
	 * The sku argument leaves out every product whose SKU does not contain it.
	 */
	public function test_sku_argument() {
		$product = $this->kk_product( 10 );
		$this->kk_product( 10 );
		$nodes = $this->nodes( $this->render_feed( array( 'sku' => $product->get_sku() ) ) );
		$this->assertSame( array( (string) $product->get_id() ), array_map( 'strval', array_keys( $nodes ) ) );
	}

	/**
	 * Prettified output when kuantokusta_prettify_xml says so, empty tags kept as pairs.
	 */
	public function test_prettify() {
		$product = $this->kk_product( 10 );
		$plain   = $this->render_feed();
		$this->add_test_filter( 'kuantokusta_prettify_xml', '__return_true' );
		$pretty = $this->render_feed();
		$this->assertNotSame( $plain, $pretty );
		$this->assertMatchesRegularExpression( '#\n  <product>\n    <mode>#', $pretty );
		$this->assertStringContainsString( '<weight></weight>', $pretty, 'Empty tags are not self-closed.' );
		$this->assertDoesNotMatchRegularExpression( '#<\w+/>#', $pretty );
		$this->assertSame( $this->nodes( $plain ), $this->nodes( $pretty ) );
		$this->assertArrayHasKey( $product->get_id(), $this->nodes( $pretty ) );
	}

	/**
	 * No transient or cache: a change to a product shows on the next request.
	 */
	public function test_no_cache_between_requests() {
		$product = $this->kk_product( 10 );
		$this->assertSame( '10', $this->node( $product->get_id() )['current_price'] );
		$product->set_regular_price( '11' );
		$product->save();
		$this->assertSame( '11', $this->node( $product->get_id() )['current_price'] );
	}

	/**
	 * The feed's own actions run: start and end once per feed, around every product.
	 */
	public function test_actions() {
		$product = $this->kk_product( 10 );
		$other   = $this->kk_product( 12 );
		$seen    = array();
		$this->add_test_filter(
			'kuantokusta_render_products_feed_start',
			function () use ( &$seen ) {
				$seen[] = 'start';
			}
		);
		$this->add_test_filter(
			'kuantokusta_render_products_feed_end',
			function () use ( &$seen ) {
				$seen[] = 'end';
			}
		);
		$this->add_test_filter(
			'kuantokusta_render_product_feed_product',
			function ( $p ) use ( &$seen ) {
				$seen[] = $p->get_id();
			}
		);
		$this->render_feed();
		$this->assertSame( 'start', $seen[0] );
		$this->assertSame( 'end', end( $seen ) );
		$this->assertCount( 4, $seen, 'Start, each product, end: ' . implode( ', ', $seen ) );
		$this->assertContains( $product->get_id(), $seen );
		$this->assertContains( $other->get_id(), $seen );
	}

	/**
	 * A site that never saved the settings uses Marketplace mode, the one the settings screen shows.
	 */
	public function test_mode_when_never_saved() {
		$this->set_kk( 'plugin_mode', 'comparison' );
		delete_option( self::PREFIX . 'plugin_mode' );
		$this->kk->init_settings();
		$this->assertSame( 'marketplace', $this->kk->mode );
		$this->assertSame( 'marketplace', $this->node( $this->kk_product( 10 )->get_id() )['mode'] );
	}
}
