<?php
namespace Burst;

use Burst\Admin\Admin;
use Burst\Admin\Capability\Capability;
use Burst\Frontend\Frontend;
use Burst\Frontend\Frontend_Admin;
use Burst\Frontend\MainWP_Proxy;
use Burst\Pro\Pro;
use Burst\Integrations\Integrations;
use Burst\Traits\Admin_Helper;
use Burst\Admin\AutoInstaller\Auto_Installer;
use Burst\Admin\Search_Console\Search_Console;

	// ignore the 'only one object' rule, as it is a trick for compatibility.
    //phpcs:ignore
	class Burst {

	use Admin_Helper;

	private static ?Burst $instance = null;
	private bool $booted            = false;

	public Admin $admin;
	public Pro $pro;
	public Frontend $frontend;
	public Frontend_Admin $frontend_admin;
	public Integrations $integrations;

	public ?bool $user_can_manage          = null;
	public ?bool $user_can_view            = null;
	public ?bool $user_can_view_sales      = null;
	public ?bool $has_admin_access         = null;
	public ?bool $is_logged_in_rest        = null;
	public ?bool $is_shareable_link_viewer = null;
	public ?bool $is_mainwp_request        = null;
	public string $admin_url;
	/**
	 * Constructor
	 */
	private function __construct() {
		add_action( 'plugins_loaded', [ $this, 'init' ], 9 );
	}

	/**
	 * Return instance of the class
	 */
	public static function instance(): Burst {
		// Single entrypoint for everyone.
		if ( self::$instance instanceof self ) {
			return self::$instance;
		}
		// constructor registers hooks.
		self::$instance = new self();
		return self::$instance;
	}

	/**
	 * Initialize the constants
	 */
	private function constants(): void {
		$plugin_file = defined( 'BURST_PRO_FILE' ) ? BURST_PRO_FILE : BURST_FREE_FILE;
		define( 'BURST_FILE', $plugin_file );
		define( 'BURST_PATH', defined( 'BURST_PRO_FILE' ) ? dirname( BURST_PRO_FILE ) . '/' : dirname( BURST_FREE_FILE ) . '/' );

		$plugin_url = plugin_dir_url( BURST_FILE );
		// Use stored scheme as fallback for cron contexts where is_ssl() and home_url() are unreliable.
		$stored_scheme = get_option( 'burst_site_scheme', 'http' );
		$scheme        = ( is_ssl() || str_starts_with( home_url(), 'https://' ) || $stored_scheme === 'https' ) ? 'https' : 'http';
		$plugin_url    = set_url_scheme( $plugin_url, $scheme );
		define( 'BURST_URL', $plugin_url );
		define( 'BURST_DASHBOARD_URL', admin_url( 'admin.php?page=burst' ) );
		define( 'BURST_PLUGIN', plugin_basename( BURST_FILE ) );
		define( 'BURST_PLUGIN_NAME', defined( 'BURST_PRO' ) ? 'Burst Pro' : 'Burst Statistics' );
		define( 'BURST_VERSION', '3.7.7' );
		define( 'BURST_PUBLIC_KEY', 'bst_7k9mQpX2vL4nWzR8jYhF6tGcU5eBxN3dS1aM0iKoHgJfVq' );
		// deprecated constant.
        //phpcs:ignore
        define( 'burst_version', BURST_VERSION );
		define( 'BURST_ITEM_ID', 889 );
		define( 'BURST_PRODUCT_NAME', 'Burst Pro' );
		if ( ! defined( 'BURST_TRACK_ONLY' ) ) {
			define( 'BURST_TRACK_ONLY', false );
		}
	}

	/**
	 * Initialize the plugin
	 */
	public function init(): void {
		if ( $this->booted ) {
			return;
		}

		$this->bootstrap();
		$this->booted = true;
	}

	/**
	 * Register the hooks that keep the Application Password Burst mints for
	 * MainWP inside the Burst API and remove it when it is no longer used.
	 *
	 * Runs first in the bootstrap, before anything checks a credential, and
	 * not behind the integration setting: a password minted earlier is still a
	 * valid WordPress credential after the integration is switched off. The
	 * callbacks are named by class, so MainWP_Proxy only loads when a hook fires.
	 *
	 * Side effects: registers actions and filters.
	 */
	private function register_mainwp_app_password_scope(): void {
		// The hook name is MainWP_Proxy::PURGE_APP_PASSWORD_HOOK; reading the
		// constant here would load the class on every request.
		add_action( 'burst_purge_mainwp_app_password', [ MainWP_Proxy::class, 'purge_idle_app_passwords' ] );
		add_action( 'wp_authenticate_application_password_errors', [ MainWP_Proxy::class, 'reject_app_password_outside_api' ], 10, 3 );
		add_action( 'application_password_did_authenticate', [ MainWP_Proxy::class, 'remember_mainwp_app_password_auth' ], 10, 2 );
		add_filter( 'rest_request_before_callbacks', [ MainWP_Proxy::class, 'restrict_app_password_to_burst_routes' ], 10, 3 );
		// REST requests end at priority 10 of parse_request; whatever gets past
		// that is a page render.
		add_action( 'parse_request', [ MainWP_Proxy::class, 'log_out_on_page_render' ], 11, 0 );
	}

	/**
	 * Bootstrap plugin components in a predictable order.
	 */
	private function bootstrap(): void {

		$this->constants();

		$this->register_mainwp_app_password_scope();

		// not using the formdata.
		//phpcs:ignore
		if ( isset( $_GET['install_pro'] ) ) {
			new Auto_Installer( 'burst-statistics' );
		}

		$this->integrations = new Integrations();
		$this->integrations->init();

		if ( is_user_logged_in() && ! BURST_TRACK_ONLY ) {
			$this->frontend_admin = new Frontend_Admin();
			$this->frontend_admin->init();
		}

		if ( $this->has_admin_access( true ) ) {
			$this->admin = new Admin();
			$this->admin->init();
			$capability = new Capability();
			$capability->init();
		}

		// The Google Search Console OAuth popup returns to admin-post.php and must be
		// handled even when the broader admin bootstrap gate above is closed. The
		// callback itself requires the Burst capability and its single-use OAuth nonce.
		if ( is_admin() && $this->get_option_bool( 'enable_search_console' ) ) {
			( new Search_Console() )->register_oauth_callback();
		}

		// The Uptime Monitor domain verification challenge must be reachable from AWS
		// outside the admin session.
		if ( ! $this->has_admin_access( true ) ) {
			add_action( 'rest_api_init', [ '\Burst\Admin\Uptime\Uptime', 'register_challenge_route' ] );
		}

		if ( defined( 'BURST_PRO_FILE' ) ) {
			$this->pro = new Pro();
			$this->pro->init();
		}

		$this->frontend = new Frontend();
		$this->frontend->init();
	}
}
