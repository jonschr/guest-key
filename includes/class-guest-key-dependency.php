<?php
defined( 'ABSPATH' ) || exit;

final class Guest_Key_Dependency {

	const PLUGIN = 'mcp-adapter/mcp-adapter.php';
	// WordPress.org's canonical ZIP tracks the current release without a plugin-info lookup.
	const PACKAGE_URL = 'https://downloads.wordpress.org/plugin/mcp-adapter.zip';
	private static $changing = false;

	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'maybe_retry' ) );
		add_action( 'admin_post_guest_key_retry_mcp', array( __CLASS__, 'handle_retry' ) );
		add_action( 'activated_plugin', array( __CLASS__, 'external_activation' ), 10, 2 );
		add_action( 'deactivated_plugin', array( __CLASS__, 'external_activation' ), 10, 2 );
		add_filter( 'mcp_adapter_create_default_server', array( __CLASS__, 'default_server' ) );
	}

	public static function network() {
		$active = (array) get_site_option( 'active_sitewide_plugins', array() );
		return is_multisite() && isset( $active[ plugin_basename( GUEST_KEY_FILE ) ] );
	}

	public static function managed() {
		return (bool) get_option( 'guest_key_adapter_managed' ) || ( is_multisite() && get_site_option( 'guest_key_adapter_network_managed' ) );
	}

	public static function default_server( $enabled ) {
		// Leave separately managed MCP installations and their default endpoint alone.
		return self::managed() ? false : $enabled;
	}

	public static function external_activation( $plugin, $network_wide ) {
		if ( self::PLUGIN !== $plugin || self::$changing ) {
			return;
		}
		if ( $network_wide ) {
			delete_site_option( 'guest_key_adapter_network_managed' );
		} else {
			delete_option( 'guest_key_adapter_managed' );
		}
	}

	public static function activate( $network_wide = false ) {
		$result = Guest_Key_Access::locked( 0, static function () use ( $network_wide ) {
			return self::ensure( $network_wide );
		} );
		if ( is_wp_error( $result ) ) {
			self::record_error( $result );
		}
	}

	public static function can_retry() {
		return Guest_Key_Access::administrator() && ! Guest_Key_Browser::is_guest_session()
			&& ! Guest_Key_Access::is_guest_request( get_current_user_id() ) && ! rest_get_authenticated_app_password()
			&& wp_get_session_token() && ! Guest_Key_Site_Access::toolbar_hidden( get_current_user_id() )
			&& current_user_can( 'activate_plugins' ) && ( ! self::network() || current_user_can( 'manage_network_plugins' ) );
	}

	public static function retry( $force = false ) {
		if ( ! self::can_retry() ) { return new WP_Error( 'guest_key_setup_denied', __( 'Use a normal administrator browser session to retry MCP setup.', 'guest-key' ) ); }
		return Guest_Key_Access::locked( 0, static function () use ( $force ) {
			if ( ! $force && ( ! get_option( 'guest_key_dependency_error' ) || GUEST_KEY_VERSION === get_option( 'guest_key_dependency_retry_version' ) ) ) { return true; }
			// Retry old failures once with the new implementation, without polling on every page.
			update_option( 'guest_key_dependency_retry_version', GUEST_KEY_VERSION, false );
			$result = self::ensure();
			if ( is_wp_error( $result ) ) { self::record_error( $result ); }
			return $result;
		} );
	}

	public static function maybe_retry() {
		if ( wp_doing_ajax() || 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) || ! self::can_retry() ) { return; }
		self::retry();
	}

	public static function handle_retry() {
		if ( ! self::can_retry() ) { wp_die( esc_html__( 'Use a normal administrator browser session to retry MCP setup.', 'guest-key' ), '', array( 'response' => 403 ) ); }
		check_admin_referer( 'guest_key_retry_mcp' );
		self::retry( true );
		wp_safe_redirect( Guest_Key_Admin::page_url() . '#guest-key-diagnostics' );
		exit;
	}

	public static function diagnostic_message( $message ) {
		$message = wp_strip_all_tags( (string) $message );
		// Reports omit URLs, filesystem paths, authorization headers and application passwords.
		$message = preg_replace( '~https?://\S+|(?:[A-Za-z]:)?/(?:[^\s/]+/)+[^\s]*|\b(?:Basic|Bearer)\s+\S+|\b(?:[A-Za-z0-9]{4} ){5}[A-Za-z0-9]{4}\b|\b[A-Za-z0-9]{24}\b~i', '[redacted]', $message );
		return wp_html_excerpt( $message, 2000 );
	}

	public static function record_error( $error ) {
		update_option( 'guest_key_dependency_error', $error->get_error_message(), false );
		// Retain one failure after recovery so a successful retry does not erase the evidence.
		update_option( 'guest_key_dependency_last_error', array(
			'time_utc' => gmdate( 'c' ), 'code' => $error->get_error_code(),
			'message' => self::diagnostic_message( $error->get_error_message() ),
		), false );
	}

	public static function ensure( $network_wide = null ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$network_wide = null === $network_wide ? self::network() : $network_wide;
		if ( is_plugin_active( self::PLUGIN ) && ( ! $network_wide || is_plugin_active_for_network( self::PLUGIN ) ) ) {
			$data = get_plugin_data( WP_PLUGIN_DIR . '/' . self::PLUGIN, false, false );
			if ( version_compare( $data['Version'], '0.7.0', '<' ) ) {
				return new WP_Error( 'guest_key_adapter_old', __( 'Update the official MCP Adapter to version 0.7.0 or newer.', 'guest-key' ) );
			}
			delete_option( 'guest_key_dependency_error' );
			return true;
		}
		$cli = defined( 'WP_CLI' ) && WP_CLI;
		if ( ! $cli && ! current_user_can( 'activate_plugins' ) ) {
			return new WP_Error( 'guest_key_activate_denied', __( 'Your account cannot activate the MCP Adapter.', 'guest-key' ) );
		}
		if ( ! file_exists( WP_PLUGIN_DIR . '/' . self::PLUGIN ) ) {
			if ( ( ! $cli && ! current_user_can( 'install_plugins' ) ) || ( defined( 'DISALLOW_FILE_MODS' ) && DISALLOW_FILE_MODS ) ) {
				return new WP_Error( 'guest_key_install_denied', __( 'This site does not allow automatic plugin installation. Install the official MCP Adapter, then retry.', 'guest-key' ) );
			}
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
			$skin = new WP_Ajax_Upgrader_Skin();
			$installer = new Plugin_Upgrader( $skin );
			$result = $installer->install( self::PACKAGE_URL );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			if ( ! $result ) {
				$errors = $skin->get_errors();
				return new WP_Error( 'guest_key_install', __( 'WordPress could not install the MCP Adapter. Check filesystem permissions or configured FTP/SSH credentials, then retry. ', 'guest-key' ) . $errors->get_error_message() );
			}
		}
		$data = get_plugin_data( WP_PLUGIN_DIR . '/' . self::PLUGIN, false, false );
		if ( version_compare( $data['Version'], '0.7.0', '<' ) ) {
			return new WP_Error( 'guest_key_adapter_old', __( 'Update the official MCP Adapter to version 0.7.0 or newer.', 'guest-key' ) );
		}
		self::$changing = true;
		try {
			$result = activate_plugin( self::PLUGIN, '', $network_wide );
		} finally {
			self::$changing = false;
		}
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( $network_wide ) {
			update_site_option( 'guest_key_adapter_network_managed', true );
		} else {
			update_option( 'guest_key_adapter_managed', true, false );
		}
		delete_option( 'guest_key_dependency_error' );
		return true;
	}

	/** Deactivation cleanup only; MCP remains available between temporary grants. */
	public static function maybe_disable() {
		$network_wide = is_multisite() && (bool) get_site_option( 'guest_key_adapter_network_managed' );
		if ( ! self::managed() ) {
			return;
		}
		foreach ( Guest_Key_Access::grants() as $grant ) {
			if ( $grant['expires'] > time() && ( $network_wide || (int) $grant['blog_id'] === get_current_blog_id() ) ) {
				return;
			}
		}
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		self::$changing = true;
		try {
			deactivate_plugins( self::PLUGIN, false, $network_wide );
		} finally {
			self::$changing = false;
		}
		// Keep ownership for the next activation.
	}
}
