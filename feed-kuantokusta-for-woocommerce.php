<?php
/**
 * Plugin Name:          Feed KuantoKusta for WooCommerce - Free
 * Plugin URI:           https://www.webdados.pt/wordpress/plugins/feed-kuantokusta-para-woocommerce/
 * Description:          This plugin allows you to generate a WooCommerce product feed to submit to KuantoKusta, a portuguese price comparison website and marketplace.
 * Version:              5.7
 * Author:               Naked Cat Plugins (by Webdados)
 * Author URI:           https://nakedcatplugins.com
 * Text Domain:          feed-kuantokusta-for-woocommerce
 * Domain Path:          /languages
 * Requires at least:    6.9
 * Tested up to:         7.2
 * Requires PHP:         7.4
 * WC requires at least: 10.6
 * WC tested up to:      11.3
 * Requires Plugins:     woocommerce
 **/

/* WooCommerce CRUD ready (except products exclusion via the _kuantokusta_hide meta) - Can be fixed with the wc_get_products meta argument (slow? need to measure query speed) */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

/* The lowest WooCommerce version this plugin runs on: the check and the notice both use it */
define( 'KUANTOKUSTA_FREE_REQUIRED_WC', '10.6' );

/**
 * Whether WooCommerce is active and recent enough for the plugin to load.
 *
 * @param string|null $wc_version The WooCommerce version to check, the installed one when null.
 * @return bool
 */
function fkkwc_woocommerce_ok( $wc_version = null ) {
	if ( null === $wc_version ) {
		if ( ! class_exists( 'WooCommerce' ) || ! defined( 'WC_VERSION' ) ) {
			return false;
		}
		$wc_version = WC_VERSION;
	}
	return version_compare( $wc_version, KUANTOKUSTA_FREE_REQUIRED_WC, '>=' );
}

/**
 * Initialize the plugin.
 * Our own order class and the main classes.
 *
 * @return void
 */
function fkkwc_init() {
	if ( fkkwc_woocommerce_ok() ) { // We check again because WooCommerce could have "died"
		define( 'KUANTOKUSTA_FREE_PLUGIN_FILE', __FILE__ );
		require_once __DIR__ . '/includes/class-wc-feed-kuantokusta.php';
		$GLOBALS['WC_Feed_KuantoKusta'] = WC_Feed_KuantoKusta();
		/* Add settings links - This is here because inside the main class we cannot call the correct plugin_basename( __FILE__ ) */
		add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), array( WC_Feed_KuantoKusta(), 'add_settings_link' ) );
	} else {
		add_action( 'admin_notices', 'fkkwc_admin_notices_woocommerce_not_active' );
	}
}
add_action( 'init', 'fkkwc_init', 1 );

/**
 * On activation, set a transient so we can redirect to the settings page.
 */
function fkkwc_activation_redirect() {
	// Only when activated alone in wp-admin: never with WP-CLI, the REST API or a bulk activation.
	if ( ! ( defined( 'WP_CLI' ) && WP_CLI ) && is_admin() && ! isset( $_REQUEST['checked'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		set_transient( 'fkkwc_activation_redirect_' . get_current_user_id(), true, 30 );
	}
}
register_activation_hook( __FILE__, 'fkkwc_activation_redirect' );

/**
 * Redirect to the settings page after single (non-bulk) activation.
 */
add_action(
	'admin_init',
	function () {
		// Do not redirect during AJAX requests or WP-CLI commands.
		if ( wp_doing_ajax() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return;
		}
		$transient_key = 'fkkwc_activation_redirect_' . get_current_user_id();
		if ( get_transient( $transient_key ) ) {
			delete_transient( $transient_key );
			// Do not redirect on bulk activation.
			if ( ! isset( $_GET['activate-multi'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				wp_safe_redirect( admin_url( 'admin.php?page=wc-settings&tab=kuantokusta' ) );
				exit;
			}
		}
	}
);

/**
 * Load the main class.
 *
 * @return WC_Feed_KuantoKusta
 */
function WC_Feed_KuantoKusta() { //phpcs:ignore WordPress.NamingConventions.ValidFunctionName.FunctionNameInvalid
	return WC_Feed_KuantoKusta::instance();
}

/**
 * Admin nag for InvoiceXpress for WooCommerce.
 */
add_action(
	'admin_init',
	function () {
		if (
		( ! defined( 'WEBDADOS_INVOICEXPRESS_NAG' ) )
		&&
		( ! class_exists( '\Webdados\InvoiceXpressWooCommerce\Plugin' ) )
		&&
		empty( get_transient( 'webdados_invoicexpress_nag' ) )
		&&
		apply_filters( 'kk_webdados_invoicexpress_nag', true )
		) {
			define( 'WEBDADOS_INVOICEXPRESS_NAG', true );
			require_once 'webdados-invoicexpress-nag/webdados-invoicexpress-nag.php';
		}
	}
);

/* Recomment ifthenpay */
if ( ! defined( 'NAKEDCAT_RECOMMEND_IFTHENPAY' ) ) {
	require_once 'recommend-ifthenpay/recommend-ifthenpay.php';
}

/**
 * Dependencies notice
 *
 * @return void
 */
function fkkwc_admin_notices_woocommerce_not_active() {
	// Only for those who can do something about it
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	?>
	<div class="notice notice-error is-dismissible">
		<p>
			<?php
			echo wp_kses_post(
				sprintf(
					/* translators: %s: minimum WooCommerce version */
					__( '<strong>Feed KuantoKusta for WooCommerce</strong> is installed and active but <strong>WooCommerce (%s or above)</strong> is not.', 'feed-kuantokusta-for-woocommerce' ),
					KUANTOKUSTA_FREE_REQUIRED_WC
				)
			);
			?>
		</p>
	</div>
	<?php
}

/**
 * Incompatible version of KuantoKusta PRO notice
 *
 * @return void
 */
function fkkwc_admin_notices_pro_incompatible() {
	?>
	<div class="notice notice-error is-dismissible">
		<p>
			<?php
			echo wp_kses_post(
				__( '<strong>Feed KuantoKusta for WooCommerce</strong> is installed and active but <strong>KuantoKusta PRO (5.0 or above)</strong> is not. You need to update the PRO plugin or disable it for the feed to be generated.', 'feed-kuantokusta-for-woocommerce' )
			);
			?>
		</p>
	</div>
	<?php
}

/**
 * Declare compatibility with WooCommerce High Performance Order Storage and Cart & Checkout Blocks.
 */
add_action(
	'before_woocommerce_init',
	function () {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
	}
);

/* If you're reading this you must know what you're doing ;-) Greetings from sunny Portugal! */
