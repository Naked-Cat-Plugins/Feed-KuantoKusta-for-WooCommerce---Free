/**
 * Creates what the specs need on whichever install they run against, and puts everything back at
 * the end: the plugin's settings (license options left alone), a simple product, a hidden product
 * and a variable product.
 *
 * Runs through ~/.claude/skills/nakedcat-plugin-tests/bin/run-tests.sh, which provides the
 * install, the test admin and the shared helpers.
 */
const fs = require( 'fs' );
const path = require( 'path' );
const crypto = require( 'crypto' );

if ( ! process.env.NAKEDCAT_TESTS_LIB ) {
	throw new Error( 'Run the specs through ~/.claude/skills/nakedcat-plugin-tests/bin/run-tests.sh' );
}
const nc = require( process.env.NAKEDCAT_TESTS_LIB + '/js/helpers.js' );

const AUTH = path.join( __dirname, '.auth' );
const FIXTURES = path.join( AUTH, 'fixtures.json' );
const BACKUP = path.join( AUTH, 'options-backup.json' );

// The plugin's options, without the license ones (the PRO add-on shares the prefix)
const OPTIONS_SQL = `SELECT option_name, option_value, autoload FROM {$wpdb->options} WHERE option_name LIKE 'wc\\\\_feed\\\\_kuantokusta\\\\_%' AND option_name NOT LIKE '%licen%' AND option_name NOT LIKE '%\\\\_activation\\\\_key' AND option_name NOT LIKE '%\\\\_pro\\\\_key'`;

/**
 * Put the plugin's options back as they were before the run: whatever the specs saved goes, the
 * originals are written back as they were.
 */
function restoreOptions() {
	if ( ! fs.existsSync( BACKUP ) ) {
		return;
	}
	const rows = fs.readFileSync( BACKUP, 'utf8' );
	nc.wpEval( `global $wpdb;
		foreach ( $wpdb->get_col( str_replace( 'option_name, option_value, autoload', 'option_name', "${ OPTIONS_SQL }" ) ) as $name ) {
			$wpdb->delete( $wpdb->options, array( 'option_name' => $name ) );
		}
		foreach ( json_decode( base64_decode( '${ Buffer.from( rows ).toString( 'base64' ) }' ), true ) as $row ) {
			$wpdb->insert( $wpdb->options, $row );
		}
		wp_cache_flush();` );
	fs.rmSync( BACKUP, { force: true } );
}

module.exports = async () => {
	fs.mkdirSync( AUTH, { recursive: true } );
	const proActive = '1' === nc.wpEval( `echo class_exists( 'WC_Feed_KuantoKusta_Pro' ) ? 1 : 0;` );
	if ( proActive ) {
		fs.writeFileSync( FIXTURES, JSON.stringify( { proActive } ) );
		return async () => fs.rmSync( FIXTURES, { force: true } );
	}

	// A backup left by a run that crashed is the real one: put it back first
	restoreOptions();
	fs.writeFileSync( BACKUP, nc.wpEval( `global $wpdb; echo wp_json_encode( $wpdb->get_results( "${ OPTIONS_SQL }", ARRAY_A ) );` ) );

	// Prices as entered, with a dot for decimals, whatever the install uses
	const undo = [
		nc.setOption( 'woocommerce_calc_taxes', 'no' ),
		nc.setOption( 'woocommerce_price_decimal_sep', '.' ),
		nc.setOption( 'woocommerce_price_thousand_sep', ',' ),
	];

	const token = `nkkt${ crypto.randomInt( 100000, 999999 ) }`;
	const created = JSON.parse(
		nc.wpEval( `
			$simple = new WC_Product_Simple();
			$simple->set_props( array( 'name' => 'KK e2e simple', 'status' => 'publish', 'sku' => '${ token }-1', 'regular_price' => '20', 'sale_price' => '15' ) );
			$simple->update_meta_data( '_kuantokusta_shipping', '4.25' );
			// Older than the variable product, so the feed's order (newest first) is known
			$simple->set_date_created( time() - 120 );
			$simple->save();
			$hidden = new WC_Product_Simple();
			$hidden->set_props( array( 'name' => 'KK e2e hidden', 'status' => 'publish', 'sku' => '${ token }-2', 'regular_price' => '9' ) );
			$hidden->update_meta_data( '_kuantokusta_hide', 'yes' );
			$hidden->save();
			$attribute = new WC_Product_Attribute();
			$attribute->set_name( 'size' ); $attribute->set_options( array( 'S', 'M' ) ); $attribute->set_visible( true ); $attribute->set_variation( true );
			$variable = new WC_Product_Variable();
			$variable->set_props( array( 'name' => 'KK e2e variable', 'status' => 'publish', 'sku' => '${ token }-3' ) );
			$variable->set_attributes( array( $attribute ) );
			$variable->save();
			$variations = array();
			foreach ( array( 'S' => '11', 'M' => '12' ) as $size => $price ) {
				$v = new WC_Product_Variation();
				$v->set_props( array( 'parent_id' => $variable->get_id(), 'status' => 'publish', 'regular_price' => $price ) );
				$v->set_attributes( array( 'size' => $size ) );
				$variations[] = $v->save();
			}
			WC_Product_Variable::sync( $variable->get_id() );
			wc_delete_product_transients( $variable->get_id() );
			echo wp_json_encode( array( 'simpleId' => $simple->get_id(), 'hiddenId' => $hidden->get_id(), 'variableId' => $variable->get_id(), 'variationIds' => $variations ) );` )
	);
	const fixtures = { proActive, token, ...created };
	fs.writeFileSync( FIXTURES, JSON.stringify( fixtures ) );

	return async () => {
		for ( const id of [ ...fixtures.variationIds, fixtures.variableId, fixtures.hiddenId, fixtures.simpleId ] ) {
			nc.deleteProduct( id );
		}
		restoreOptions();
		undo.reverse().forEach( ( put ) => put() );
		fs.rmSync( FIXTURES, { force: true } );
	};
};
