<?php
/**
 * Requirements notice, the notice for an old PRO add-on, and the settings opened after activation.
 *
 * @package FeedKuantoKusta
 */

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/**
 * Notice tests.
 */
class NoticesTest extends KK_TestCase {

	/**
	 * Output of a callable.
	 *
	 * @param callable $callback The callable.
	 * @return string
	 */
	private function capture( $callback ) {
		ob_start();
		call_user_func( $callback );
		return ob_get_clean();
	}

	/**
	 * The minimum WooCommerce version is the floor, in one place, and the headers say the same.
	 */
	public function test_minimum_versions() {
		$this->assertSame( '10.6', KUANTOKUSTA_FREE_REQUIRED_WC );
		$headers = get_file_data(
			KUANTOKUSTA_FREE_PLUGIN_FILE,
			array(
				'wp'  => 'Requires at least',
				'php' => 'Requires PHP',
				'wc'  => 'WC requires at least',
			)
		);
		$this->assertSame(
			array(
				'wp'  => '6.9',
				'php' => '7.4',
				'wc'  => KUANTOKUSTA_FREE_REQUIRED_WC,
			),
			$headers
		);
		$readme = get_file_data(
			dirname( KUANTOKUSTA_FREE_PLUGIN_FILE ) . '/readme.txt',
			array(
				'wp'  => 'Requires at least',
				'php' => 'Requires PHP',
			)
		);
		$this->assertSame(
			array(
				'wp'  => '6.9',
				'php' => '7.4',
			),
			$readme
		);
	}

	/**
	 * The plugin loads from the minimum WooCommerce version on, and not below it.
	 */
	public function test_woocommerce_version_check() {
		$this->assertTrue( fkkwc_woocommerce_ok(), 'The installed WooCommerce passes.' );
		$this->assertTrue( fkkwc_woocommerce_ok( '10.6' ) );
		$this->assertTrue( fkkwc_woocommerce_ok( '10.6.0' ) );
		$this->assertTrue( fkkwc_woocommerce_ok( '11.3.1' ) );
		$this->assertFalse( fkkwc_woocommerce_ok( '10.5.9' ) );
		$this->assertFalse( fkkwc_woocommerce_ok( '9.2.0' ) );
		$this->assertFalse( has_action( 'admin_notices', 'fkkwc_admin_notices_woocommerce_not_active' ), 'No requirements notice on this install.' );
	}

	/**
	 * The requirements notice names the minimum version, and only for users who can activate plugins.
	 */
	public function test_requirements_notice() {
		$this->as_user( $this->make_user( 'administrator' ) );
		$html = $this->capture( 'fkkwc_admin_notices_woocommerce_not_active' );
		$this->assertStringContainsString( 'WooCommerce (' . KUANTOKUSTA_FREE_REQUIRED_WC . ' or above)', $html );

		$this->as_user( $this->make_user( 'shop_manager' ) );
		$this->assertSame( '', trim( $this->capture( 'fkkwc_admin_notices_woocommerce_not_active' ) ) );
	}

	/**
	 * Without the PRO add-on the feed is added and there is no PRO notice.
	 */
	public function test_without_pro() {
		$this->assertFalse( has_action( 'admin_notices', 'fkkwc_admin_notices_pro_incompatible' ) );
		$this->assertNotFalse( has_action( 'init', array( $this->kk, 'add_products_feed' ) ) );
	}

	/**
	 * A PRO add-on older than 5.0: a notice, and no feed from the free plugin.
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_old_pro() {
		define( 'KUANTOKUSTA_PRO_REQUIRED_FREE', '4.9' );
		$instance = new WC_Feed_KuantoKusta();
		$this->assertNotFalse( has_action( 'admin_notices', 'fkkwc_admin_notices_pro_incompatible' ) );
		$this->assertFalse( has_action( 'init', array( $instance, 'add_products_feed' ) ) );
		$this->as_user( $this->make_user( 'administrator' ) );
		$this->assertStringContainsString( 'KuantoKusta PRO (5.0 or above)', $this->capture( 'fkkwc_admin_notices_pro_incompatible' ) );
	}

	/**
	 * A PRO add-on from 5.0 on: no notice, the feed is added.
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_current_pro() {
		define( 'KUANTOKUSTA_PRO_REQUIRED_FREE', '5.0' );
		$instance = new WC_Feed_KuantoKusta();
		$this->assertFalse( has_action( 'admin_notices', 'fkkwc_admin_notices_pro_incompatible' ) );
		$this->assertNotFalse( has_action( 'init', array( $instance, 'add_products_feed' ) ) );
	}

	/**
	 * The redirect to the settings, which the plugin hooks to admin_init as a closure.
	 *
	 * @return Closure
	 */
	private function redirect_closure() {
		global $wp_filter;
		foreach ( $wp_filter['admin_init']->callbacks as $callbacks ) {
			foreach ( $callbacks as $callback ) {
				if ( ! $callback['function'] instanceof Closure ) {
					continue;
				}
				$reflection = new ReflectionFunction( $callback['function'] );
				if ( realpath( $reflection->getFileName() ) !== realpath( KUANTOKUSTA_FREE_PLUGIN_FILE ) ) {
					continue;
				}
				$lines = array_slice( file( $reflection->getFileName() ), $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1 );
				if ( false !== strpos( implode( '', $lines ), 'fkkwc_activation_redirect_' ) ) {
					return $callback['function'];
				}
			}
		}
		$this->fail( 'The settings redirect is not hooked to admin_init.' );
	}

	/**
	 * Where the redirect sends the user, or an empty string.
	 *
	 * @return string
	 */
	private function redirected_to() {
		$stop = function ( $location ) {
			throw new RuntimeException( $location ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
		};
		add_filter( 'wp_redirect', $stop, PHP_INT_MAX );
		try {
			call_user_func( $this->redirect_closure() );
			return '';
		} catch ( RuntimeException $e ) {
			return $e->getMessage();
		} finally {
			remove_filter( 'wp_redirect', $stop, PHP_INT_MAX );
		}
	}

	/**
	 * An administrator in wp-admin, with nothing pending.
	 *
	 * @param bool $admin In wp-admin.
	 */
	private function in_admin( $admin = true ) {
		$screen = $GLOBALS['current_screen'] ?? null;
		$this->on_teardown(
			function () use ( $screen ) {
				$GLOBALS['current_screen'] = $screen; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
				unset( $_REQUEST['checked'], $_GET['activate-multi'] );
				delete_transient( 'fkkwc_activation_redirect_' . get_current_user_id() );
			}
		);
		// What is_admin() asks
		$GLOBALS['current_screen'] = new class( $admin ) { // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			/**
			 * In wp-admin or not.
			 *
			 * @var bool
			 */
			private $admin;

			/**
			 * Constructor.
			 *
			 * @param bool $admin In wp-admin.
			 */
			public function __construct( $admin ) {
				$this->admin = $admin;
			}

			/**
			 * What is_admin() asks.
			 *
			 * @return bool
			 */
			public function in_admin() {
				return $this->admin;
			}
		};
	}

	/**
	 * Activated alone in wp-admin: the settings open, once.
	 */
	public function test_activation_redirect() {
		$this->as_user( $this->make_user( 'administrator' ) );
		$this->in_admin();
		fkkwc_activation_redirect();
		$this->assertStringContainsString( 'page=wc-settings&tab=kuantokusta', $this->redirected_to() );
		$this->assertSame( '', $this->redirected_to() );
	}

	/**
	 * Activated with other plugins, or outside wp-admin: no redirect.
	 */
	public function test_no_activation_redirect() {
		$this->as_user( $this->make_user( 'administrator' ) );
		$this->in_admin();
		$_REQUEST['checked'] = array( 'feed-kuantokusta-for-woocommerce/feed-kuantokusta-for-woocommerce.php', 'another/another.php' );
		fkkwc_activation_redirect();
		$this->assertFalse( get_transient( 'fkkwc_activation_redirect_' . get_current_user_id() ) );
		unset( $_REQUEST['checked'] );

		$this->in_admin( false );
		fkkwc_activation_redirect();
		$this->assertFalse( get_transient( 'fkkwc_activation_redirect_' . get_current_user_id() ) );
	}

	/**
	 * The page WordPress opens after a bulk activation never redirects.
	 */
	public function test_bulk_activation_page() {
		$this->as_user( $this->make_user( 'administrator' ) );
		$this->in_admin();
		set_transient( 'fkkwc_activation_redirect_' . get_current_user_id(), true, 30 );
		$_GET['activate-multi'] = 'true';
		$this->assertSame( '', $this->redirected_to() );
		$this->assertFalse( get_transient( 'fkkwc_activation_redirect_' . get_current_user_id() ) );
	}

	/**
	 * Activated with WP-CLI: no redirect, and a WP-CLI command after a wp-admin activation is not redirected.
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_wp_cli() {
		$this->as_user( $this->make_user( 'administrator' ) );
		$this->in_admin();
		set_transient( 'fkkwc_activation_redirect_' . get_current_user_id(), true, 30 );
		define( 'WP_CLI', true );
		$this->assertSame( '', $this->redirected_to() );
		$this->assertNotFalse( get_transient( 'fkkwc_activation_redirect_' . get_current_user_id() ), 'Kept for the next wp-admin page.' );
		delete_transient( 'fkkwc_activation_redirect_' . get_current_user_id() );
		fkkwc_activation_redirect();
		$this->assertFalse( get_transient( 'fkkwc_activation_redirect_' . get_current_user_id() ) );
	}
}
