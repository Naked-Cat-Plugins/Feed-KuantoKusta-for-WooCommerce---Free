<?php
/**
 * The developer filters documented on the settings page change what the feed says.
 *
 * @package FeedKuantoKusta
 */

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Feed filter tests.
 */
class FeedFiltersTest extends KK_TestCase {

	/**
	 * Per-field filters: filter, mode, node field, value returned, value in the feed.
	 *
	 * @return array
	 */
	public static function field_filters() {
		$out = array();
		foreach ( array( 'default', 'variation' ) as $kind ) {
			$fields = array(
				'title'                    => array( 'comparison', 'designation', 'Filtered title', 'Filtered title' ),
				'regular_price'            => array( 'comparison', 'regular_price', 33, '33' ),
				'current_price'            => array( 'comparison', 'current_price', 3, '3' ),
				'categories'               => array( 'comparison', 'category', 'Cat A > Cat B', 'Cat A > Cat B' ),
				'image'                    => array( 'comparison', 'image_url', 'https://example.com/i.jpg', 'https://example.com/i.jpg' ),
				'description'              => array( 'comparison', 'description', 'Filtered description', 'Filtered description' ),
				'ean'                      => array( 'comparison', 'upc_ean', '5600000000001', '5600000000001' ),
				'reference'                => array( 'comparison', 'reference', 'REF-1', 'REF-1' ),
				'weight'                   => array( 'comparison', 'weight', '4', '4 kg' ),
				'shipping'                 => array( 'comparison', 'shipping_cost', '7.5', '7.5' ),
				'comparison_stock'         => array( 'comparison', 'stock', 42, '42' ),
				'marketplace_stock'        => array( 'marketplace', 'stock_qty', 13, '13' ),
				'marketplace_availability' => array( 'marketplace', 'stock_availability', 'N', 'N' ),
				'preparation_days_max'     => array( 'marketplace', 'preparation_days_max', '11', '11' ),
				'delivery_days_max'        => array( 'marketplace', 'delivery_days_max', '12', '12' ),
			);
			foreach ( $fields as $name => $args ) {
				$out[ $kind . ' ' . $name ] = array_merge( array( $kind, 'kuantokusta_product_node_' . $kind . '_' . $name ), $args );
			}
		}
		return $out;
	}

	/**
	 * Each per-field filter changes its field, for products and for variations.
	 *
	 * @param string $kind     default or variation.
	 * @param string $filter   Filter name.
	 * @param string $mode     Plugin mode.
	 * @param string $field    Node field.
	 * @param mixed  $value    Value the filter returns.
	 * @param string $expected Value in the feed.
	 */
	#[DataProvider( 'field_filters' )]
	public function test_field_filter( $kind, $filter, $mode, $field, $value, $expected ) {
		$this->set_kk( 'plugin_mode', $mode );
		$id = $this->filter_target( $kind );
		$this->add_test_filter(
			$filter,
			function () use ( $value ) {
				return $value;
			}
		);
		// CDATA fields go through wp_kses_post(), which writes ">" and "&" as entities
		$this->assertSame( $expected, html_entity_decode( $this->node( $id )[ $field ] ) );
	}

	/**
	 * A product (default) or a variation, and its id_product in the feed.
	 *
	 * @param string $kind default or variation.
	 * @return string
	 */
	private function filter_target( $kind ) {
		if ( 'default' === $kind ) {
			return (string) $this->kk_product( 10 )->get_id();
		}
		$this->set_kk( 'variable_show_method', 'variation' );
		$variable = $this->kk_variable_product(
			array(
				array(
					'size'          => 'S',
					'regular_price' => '10',
				),
			)
		);
		return $variable->get_id() . '-' . $variable->get_children()[0];
	}

	/**
	 * The kuantokusta_product_node_show and kuantokusta_variation_node_show filters leave products out.
	 */
	public function test_node_show_filters() {
		$this->set_kk( 'variable_show_method', 'variation' );
		$simple                 = $this->kk_product( 10 );
		$variable               = $this->kk_variable_product(
			array(
				array(
					'size'          => 'S',
					'regular_price' => '10',
				),
				array(
					'size'          => 'M',
					'regular_price' => '11',
				),
			)
		);
		list( $small, $medium ) = $variable->get_children();
		$this->add_test_filter(
			'kuantokusta_product_node_show',
			function ( $show, $product ) use ( $simple ) {
				return $product->get_id() === $simple->get_id() ? false : $show;
			},
			10,
			3
		);
		$this->add_test_filter(
			'kuantokusta_variation_node_show',
			function ( $show, $product, $variation ) use ( $small ) {
				return $variation->get_id() === $small ? false : $show;
			},
			10,
			3
		);
		$nodes = $this->nodes( $this->render_feed() );
		$this->assertSame( array( $variable->get_id() . '-' . $medium ), array_keys( $nodes ) );
	}

	/**
	 * The kuantokusta_query_args filter changes the products query.
	 */
	public function test_query_args_filter() {
		$first  = $this->kk_product( 10 );
		$second = $this->kk_product( 10 );
		$this->add_test_filter(
			'kuantokusta_query_args',
			function ( $args ) use ( $first ) {
				$args['exclude']   = isset( $args['exclude'] ) ? $args['exclude'] : array();
				$args['exclude'][] = $first->get_id();
				return $args;
			}
		);
		$nodes = $this->nodes( $this->render_feed() );
		$this->assertArrayNotHasKey( $first->get_id(), $nodes );
		$this->assertArrayHasKey( $second->get_id(), $nodes );
	}

	/**
	 * The node XML filters, and the xml_fields filters that add fields.
	 */
	public function test_node_and_xml_fields_filters() {
		$this->set_kk( 'variable_show_method', 'variation' );
		$simple    = $this->kk_product( 10 );
		$variable  = $this->kk_variable_product(
			array(
				array(
					'size'          => 'S',
					'regular_price' => '10',
				),
			)
		);
		$add_field = function ( $fields ) {
			$fields['brand'] = array(
				'value' => 'Brand & Co',
				'cdata' => true,
			);
			return $fields;
		};
		$this->add_test_filter( 'kuantokusta_product_node_default_xml_fields', $add_field );
		$this->add_test_filter( 'kuantokusta_product_node_variation_xml_fields', $add_field );
		$nodes = $this->nodes( $this->render_feed() );
		$this->assertSame( 'Brand & Co', html_entity_decode( $nodes[ $simple->get_id() ]['brand'] ) );
		$this->assertSame( 'Brand & Co', html_entity_decode( $nodes[ $variable->get_id() . '-' . $variable->get_children()[0] ]['brand'] ) );

		$mark = function ( $node ) {
			return str_replace( '<product>', '<product><marked>yes</marked>', $node );
		};
		$this->add_test_filter( 'kuantokusta_product_node_default', $mark );
		$this->add_test_filter( 'kuantokusta_product_node_variation', $mark );
		$nodes = $this->nodes( $this->render_feed() );
		$this->assertSame( 'yes', $nodes[ $simple->get_id() ]['marked'] );
		$this->assertSame( 'yes', $nodes[ $variable->get_id() . '-' . $variable->get_children()[0] ]['marked'] );
	}

	/**
	 * Variation titles: kuantokusta_product_node_pre_variation_title, and the switches for what is appended.
	 */
	public function test_variation_title_filters() {
		$this->set_kk( 'variable_show_method', 'variation' );
		$variable               = $this->kk_variable_product(
			array(
				array(
					'size'          => 'S',
					'regular_price' => '10',
					'description'   => 'Desc',
				),
				array(
					'size'          => 'M',
					'regular_price' => '10',
				),
			)
		);
		list( $small, $medium ) = $variable->get_children();
		$this->add_test_filter(
			'kuantokusta_product_node_pre_variation_title',
			function () {
				return 'Base';
			}
		);
		$nodes = $this->nodes( $this->render_feed() );
		$this->assertSame( 'Base - Desc', $nodes[ $variable->get_id() . '-' . $small ]['designation'] );
		$this->assertSame( 'Base (' . $variable->get_sku() . ')', $nodes[ $variable->get_id() . '-' . $medium ]['designation'] );

		$this->add_test_filter( 'kuantokusta_product_node_variation_title_append_sku_or_id', '__return_false' );
		$this->assertSame( 'Base', $this->node( $variable->get_id() . '-' . $medium )['designation'] );

		$this->add_test_filter( 'kuantokusta_product_node_variation_title_append_description', '__return_false' );
		$this->assertSame( 'Base', $this->node( $variable->get_id() . '-' . $small )['designation'] );
	}
}
