<?php
defined( 'ABSPATH' ) || exit;

final class Guest_Key_Access {

	const APP_ID = '8bc1d546-6f74-4f3a-91a3-6ed7ed9fc551';
	const META = '_guest_key_access';
	const TTL = 2 * HOUR_IN_SECONDS;
	const MIN_TTL = 30 * MINUTE_IN_SECONDS;
	const MAX_TTL = DAY_IN_SECONDS;
	const DURATION_OPTION = 'guest_key_duration_minutes';
	const ROUTE = '/guest-key/v1/mcp';
	const CRON = 'guest_key_expire';
	private static $authenticated_user_id = 0;
	private static $holding_lock = false;

	public static function init() {
		add_action( 'wp_authenticate_application_password_errors', array( __CLASS__, 'authenticate' ), 10, 3 );
		add_action( 'application_password_did_authenticate', array( __CLASS__, 'authenticated' ), 10, 2 );
		add_action( 'application_password_failed_authentication', array( __CLASS__, 'authentication_failed' ) );
		add_action( 'set_current_user', array( __CLASS__, 'authorize_authenticated_user' ) );
		add_filter( 'rest_authentication_errors', array( __CLASS__, 'authorize_rest' ), 85 );
		add_action( self::CRON, array( __CLASS__, 'expire' ), 10, 2 );
		add_action( 'wp_ajax_guest_key_create', array( __CLASS__, 'ajax_create' ) );
		add_action( 'wp_ajax_guest_key_revoke', array( __CLASS__, 'ajax_revoke' ) );
	}

	public static function administrator( $user_id = null ) {
		$user_id = null === $user_id ? get_current_user_id() : (int) $user_id;
		if ( ! $user_id ) {
			return false;
		}
		$user = get_userdata( $user_id );
		return $user && in_array( 'administrator', $user->roles, true )
			&& user_can( $user, 'manage_options' ) && ( ! is_multisite() || is_super_admin( $user_id ) );
	}

	private static function valid_minutes( $value ) {
		if ( ( ! is_int( $value ) && ! is_string( $value ) ) || ! preg_match( '/^[0-9]{1,4}$/', (string) $value ) ) { return false; }
		$value = (int) $value;
		return $value >= 30 && $value <= 1440 ? $value : false;
	}

	public static function duration() {
		$minutes = self::valid_minutes( get_option( self::DURATION_OPTION, self::TTL / MINUTE_IN_SECONDS ) );
		return false === $minutes ? self::TTL : $minutes * MINUTE_IN_SECONDS;
	}

	public static function set_duration( $minutes ) {
		if ( Guest_Key_Browser::is_guest_session() || self::is_guest_request( get_current_user_id() ) || ! self::administrator() || Guest_Key_Site_Access::toolbar_hidden( get_current_user_id() ) ) { return new WP_Error( 'guest_key_forbidden', __( 'Only an administrator may change the access duration.', 'guest-key' ) ); }
		$minutes = self::valid_minutes( $minutes );
		if ( false === $minutes ) { return new WP_Error( 'guest_key_duration', __( 'Enter a whole number of minutes from 30 to 1440 (24 hours).', 'guest-key' ) ); }
		update_option( self::DURATION_OPTION, $minutes, false );
		return true;
	}

	/** Snapshot the duration when issuing access; settings changes must not extend existing keys. */
	public static function grant_ttl( $grant ) {
		if ( ! array_key_exists( 'ttl', $grant ) ) { return self::TTL; }
		$ttl = $grant['ttl'];
		return is_int( $ttl ) && $ttl >= self::MIN_TTL && $ttl <= self::MAX_TTL ? $ttl : 0;
	}

	public static function endpoint() {
		return rest_url( ltrim( self::ROUTE, '/' ) );
	}

	public static function grant( $user_id ) {
		$value = get_user_meta( $user_id, self::META, true );
		return is_array( $value ) ? $value : array();
	}

	public static function grants() {
		$grants = array();
		foreach ( get_users( array( 'blog_id' => 0, 'meta_key' => self::META, 'fields' => 'ID' ) ) as $user_id ) {
			$grant = self::grant( $user_id );
			if ( isset( $grant['uuid'], $grant['expires'], $grant['blog_id'], $grant['network_id'] ) && (int) $grant['network_id'] === get_current_network_id() ) {
				$grants[ $user_id ] = $grant;
			}
		}
		return $grants;
	}

	/** Serialize credential and adapter changes across users and subsites. */
	public static function locked( $user_id, $callback ) {
		$switched = is_multisite() && get_current_blog_id() !== get_main_site_id();
		if ( $switched ) {
			switch_to_blog( get_main_site_id() );
		}
		$key = 'guest_key_access_lock';
		$token = wp_generate_uuid4() . '|' . ( time() + 10 * MINUTE_IN_SECONDS );
		$previous = get_option( $key );
		if ( is_string( $previous ) && (int) substr( $previous, strrpos( $previous, '|' ) + 1 ) < time() ) {
			self::release_lock( $key, $previous );
		}
		$acquired = add_option( $key, $token, '', false );
		if ( $switched ) {
			restore_current_blog();
		}
		if ( ! $acquired ) {
			return new WP_Error( 'guest_key_busy', __( 'Another access request is running for your account. Retry in a moment.', 'guest-key' ) );
		}
		try {
			self::$holding_lock = true;
			return $callback();
		} finally {
			self::$holding_lock = false;
			if ( $switched ) {
				switch_to_blog( get_main_site_id() );
			}
			self::release_lock( $key, $token );
			if ( $switched ) {
				restore_current_blog();
			}
		}
	}

	private static function release_lock( $key, $token ) {
		global $wpdb;
		// Compare-and-delete prevents a crashed or expired holder from deleting a new lock.
		$wpdb->delete( $wpdb->options, array( 'option_name' => $key, 'option_value' => $token ) );
		wp_cache_delete( $key, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
	}

	public static function create( $user_id ) {
		if ( Guest_Key_Browser::is_guest_session() || ! self::administrator( $user_id ) || ! user_can( $user_id, 'create_app_password', $user_id ) ) {
			return new WP_Error( 'guest_key_forbidden', __( 'Only an administrator may create Guest Key access.', 'guest-key' ) );
		}
		if ( ! wp_is_application_passwords_available_for_user( get_userdata( $user_id ) ) ) {
			return new WP_Error( 'guest_key_passwords_disabled', __( 'Application passwords are unavailable. Use HTTPS and check your site’s application-password policy.', 'guest-key' ) );
		}
		return self::locked( $user_id, static function () use ( $user_id ) {
			if ( ! Guest_Key_Site_Access::allowed( $user_id ) ) { return new WP_Error( 'guest_key_access_denied', __( 'Guest Key access is not currently enabled for your account. Contact the site’s controlling administrator.', 'guest-key' ) ); }
			// Revoke all passwords with our app identifier, including any orphan from an interrupted request.
			$old = self::grant( $user_id );
			$revoked = self::remove_passwords( $user_id );
			if ( is_wp_error( $revoked ) ) {
				return $revoked;
			}
			if ( $old ) {
				self::clear_schedule( $user_id, $old );
			}
			delete_user_meta( $user_id, self::META );
			$created = WP_Application_Passwords::create_new_application_password( $user_id, array(
				'app_id' => self::APP_ID,
				'name' => 'Guest Key — temporary administrator access',
			) );
			if ( is_wp_error( $created ) ) {
				return $created;
			}
			list( $password, $item ) = $created;
			$ttl = self::duration();
			$grant = array( 'uuid' => $item['uuid'], 'ttl' => $ttl, 'expires' => $item['created'] + $ttl, 'site' => Guest_Key_Site_Access::site(), 'blog_id' => get_current_blog_id(), 'network_id' => get_current_network_id() );
			if ( ! update_user_meta( $user_id, self::META, $grant ) ) {
				WP_Application_Passwords::delete_application_password( $user_id, $item['uuid'] );
				return new WP_Error( 'guest_key_storage', __( 'Could not save temporary access. No credential was issued.', 'guest-key' ) );
			}
			$scheduled = wp_schedule_single_event( $grant['expires'], self::CRON, array( $user_id, $grant['uuid'] ), true );
			if ( is_wp_error( $scheduled ) || ! $scheduled ) {
				self::remove_passwords( $user_id );
				delete_user_meta( $user_id, self::META );
				return new WP_Error( 'guest_key_schedule', __( 'WordPress could not schedule access cleanup. Please retry.', 'guest-key' ) );
			}
			$user = get_userdata( $user_id );
			$expires = gmdate( 'c', $grant['expires'] );
			try { $ready = Guest_Key_Dependency::ensure(); }
			catch ( Throwable $error ) { $ready = new WP_Error( 'guest_key_adapter_setup', $error->getMessage() ); }
			$mcp = array( 'ready' => ! is_wp_error( $ready ) );
			if ( is_wp_error( $ready ) ) {
				$mcp['error'] = array( 'code' => $ready->get_error_code(), 'message' => $ready->get_error_message() );
				Guest_Key_Dependency::record_error( $ready );
			}
			return array(
				'endpoint' => $mcp['ready'] ? self::endpoint() : null,
				'mcp' => $mcp,
				'rest_api' => rest_url(),
				'browser_login' => Guest_Key_Browser::url(),
				'commands' => rest_url( 'guest-key/v1/run' ),
				'username' => $user->user_login,
				'password' => $password,
				'expires' => $expires,
				'expires_label' => wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) . ' T', $grant['expires'] ),
				'bundle' => implode( "\n", array(
					'WordPress REST API (HTTP Basic): ' . rest_url(),
					'Username: ' . $user->user_login,
					'Application password: ' . $password,
					'Expires: ' . $expires,
					'',
					'Thread title: If your tool can rename this thread or conversation, name it "' . ( trim( wp_strip_all_tags( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ), true ) ) ?: wp_parse_url( home_url( '/' ), PHP_URL_HOST ) ) . ' edits". Otherwise, suggest this title to the user and continue.',
					'Use HTTP Basic authentication with these credentials for each HTTPS request, using any request tool available to you. If none supports authentication, tell the user. Keep credentials out of source files and logs.',
					'Request identification, if your tool supports custom headers: before the first programmatic HTTP request, set User-Agent: <client>/<version> (+<service-info-url>; user-directed AI agent; agent=<agent>; model=<model>). Use actual values and omit unknown fields or /version. Replace <service-info-url> with a real HTTPS page describing your client or service; its homepage is acceptable. Do not send placeholders or use the WordPress site URL as the service information URL. Keep interactive browser user agents unchanged. If custom headers are unavailable, continue without this header and report the limitation.',
					'1. Discover commands: GET ' . rest_url( 'guest-key/v1/help' ),
					'2. Read a command schema before using it: GET ' . add_query_arg( 'command', 'post list', rest_url( 'guest-key/v1/help' ) ),
					'3. Run commands: POST ' . rest_url( 'guest-key/v1/run' ) . ' with Content-Type: application/json. Read-only example: {"commands":[{"command":"post list","input":{"post_type":"any"}}]}',
					'Command names are JSON values, not shell commands. Check ok, results, and error before continuing. A failed batch stops at that command; earlier changes may already be saved, so do not blindly repeat the batch.',
					'Before layout or content edits, load "design guide" with input {"section":"wordpress"}. Never build a whole page as raw HTML or hardcode page content into theme files; use editable blocks or the existing builder. Reuse theme tokens and warn if missing. For custom file/code work, recommend a website professional and local development: a live-site outage can cut off the agent’s access and prevent recovery. For source context, use "file list", "file read", and "file search"; direct file editing, shell access, and SQL are not provided.',
					'Before the first WordPress/Gutenberg block write, check available skills for Block Runner (block-runner). If present, read and follow it without recommending installation. Only if missing, tell the user: "Before I write WordPress blocks, I strongly recommend installing the Block Runner skill. It helps generate and validate native, editable block markup, reducing invalid-block errors and manual repairs." Link https://github.com/humanmade/block-runner and load "design guide" with input {"section":"wordpress"} for installation and fallback guidance. Installation is optional; respect a prior decline. If skill availability cannot be checked, report uncertainty. If skills or local tooling are unavailable, explain that and continue with native block schema, serialization and editor validation checks. Guest Key does not install agent skills or provide shell access.',
					'If ordinary body text, headings, links, buttons or spacing need repeated styling corrections, stop adding individual overrides and recommend updating the underlying theme or shared style defaults to enforce consistency. Explain the sitewide scope before making shared changes; inspect existing overrides and verify representative pages plus newly inserted unstyled content. Use supported shared-style controls when authorized; theme file changes require local development and a reviewed deployment, and temporary Guest Key access cannot modify theme packages.',
					'',
					'Optional browser sign-in (same credentials): ' . Guest_Key_Browser::url(),
					$mcp['ready'] ? 'Optional MCP endpoint (Streamable HTTP, same HTTP Basic credentials): ' . self::endpoint() : 'Optional MCP unavailable: ' . $mcp['error']['message'] . ' Native REST commands and browser sign-in are ready.',
				) ),
			);
		} );
	}

	private static function remove_passwords( $user_id ) {
		foreach ( WP_Application_Passwords::get_user_application_passwords( $user_id ) as $item ) {
			if ( self::APP_ID === ( $item['app_id'] ?? '' ) ) {
				$result = WP_Application_Passwords::delete_application_password( $user_id, $item['uuid'] );
				if ( is_wp_error( $result ) || ! $result ) {
					return new WP_Error( 'guest_key_revoke_failed', __( 'Could not revoke the previous Guest Key password. Please retry.', 'guest-key' ) );
				}
			}
		}
		// Remove the actual native tokens too, so deactivating Guest Key cannot revive them.
		( new Guest_Key_Browser_Sessions( $user_id ) )->revoke();
		return true;
	}

	private static function clear_schedule( $user_id, $grant ) {
		$switched = (int) $grant['blog_id'] !== get_current_blog_id();
		if ( $switched ) {
			switch_to_blog( $grant['blog_id'] );
		}
		wp_clear_scheduled_hook( self::CRON, array( (int) $user_id, $grant['uuid'] ) );
		if ( $switched ) {
			restore_current_blog();
		}
	}

	public static function revoke( $user_id, $uuid = null ) {
		return self::locked( $user_id, static function () use ( $user_id, $uuid ) {
			return self::revoke_in_transaction( $user_id, $uuid );
		} );
	}

	/** Internal access-list changes share the credential transaction; never acquire a nested lock. */
	public static function revoke_in_transaction( $user_id, $uuid = null ) {
		if ( ! self::$holding_lock ) { return new WP_Error( 'guest_key_transaction', 'Credential cleanup requires an access transaction.' ); }

		$grant = self::grant( $user_id );
		// An old cron event must never delete a replacement credential.
		if ( $uuid && ( ! $grant || $grant['uuid'] !== $uuid ) ) {
			return true;
		}
		$result = self::remove_passwords( $user_id );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( $grant ) {
			self::clear_schedule( $user_id, $grant );
		}
		delete_user_meta( $user_id, self::META );
		return true;
	}

	public static function expire( $user_id, $uuid ) {
		$grant = self::grant( $user_id );
		if ( ! $grant || $grant['uuid'] !== $uuid || $grant['expires'] > time() ) {
			return;
		}
		$result = self::revoke( $user_id, $uuid );
		if ( is_wp_error( $result ) ) {
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::CRON, array( $user_id, $uuid ) );
			return;
		}
	}

	public static function authenticate( $error, $user, $item ) {
		if ( self::APP_ID !== ( $item['app_id'] ?? '' ) ) {
			return;
		}
		$grant = self::grant( $user->ID );
		if ( ! isset( $grant['uuid'], $grant['expires'], $grant['blog_id'], $grant['network_id'] ) || $grant['uuid'] !== $item['uuid'] || $grant['expires'] <= time() || ! self::grant_ttl( $grant ) || $item['created'] + self::grant_ttl( $grant ) <= time() ) {
			$error->add( 'guest_key_expired', __( 'Guest Key access has expired or been revoked.', 'guest-key' ) );
			return;
		}
		// The current user is not established yet. Capability filters (including Yoast's)
		// may call wp_get_current_user(), recursively starting authentication again.
		// Check administrator permissions only after authentication finishes. WordPress
		// retains its own normal application-password API request detection.
		if ( (int) $grant['blog_id'] !== get_current_blog_id() || (int) $grant['network_id'] !== get_current_network_id() || ! Guest_Key_Site_Access::grant_matches_site( $grant, $user->ID ) ) {
			$error->add( 'guest_key_scope', __( 'This credential is restricted to its issuing site.', 'guest-key' ) );
			return;
		}
		if ( ! Guest_Key_Site_Access::allowed( $user->ID ) ) {
			$error->add( 'guest_key_access_denied', __( 'Guest Key access is not enabled for this account.', 'guest-key' ) );
		}
	}

	/** Runs only after native password verification succeeds. No capability checks here. */
	public static function authenticated( $user, $item ) {
		self::$authenticated_user_id = self::APP_ID === ( $item['app_id'] ?? '' ) ? (int) $user->ID : 0;
	}

	public static function authentication_failed() {
		self::$authenticated_user_id = 0;
	}

	public static function is_guest_request( $user_id ) {
		return $user_id && (int) $user_id === self::$authenticated_user_id;
	}

	/** The global current user exists now, preventing capability-filter authentication loops. */
	public static function authorize_authenticated_user() {
		$user_id = get_current_user_id();
		if ( self::is_guest_request( $user_id ) && ! self::administrator( $user_id ) ) { wp_set_current_user( 0 ); }
	}

	public static function authorize_rest( $result ) {
		if ( is_wp_error( $result ) ) { return $result; }
		// Resolve lazy authentication before core's application-password error check at 90.
		wp_get_current_user();
		if ( self::$authenticated_user_id && ! self::administrator( self::$authenticated_user_id ) ) {
			return new WP_Error( 'guest_key_forbidden', __( 'Administrator access is required for this temporary key.', 'guest-key' ), array( 'status' => 403 ) );
		}
		return $result;
	}

	public static function can_connect() {
		// Regular administrator passwords use native authorization, without a temporary grant.
		$user_id = get_current_user_id();
		$uuid = rest_get_authenticated_app_password();
		if ( ! self::administrator( $user_id ) || ! $uuid ) { return false; }
		$item = WP_Application_Passwords::get_user_application_password( $user_id, $uuid );
		if ( ! $item ) { return false; }
		if ( self::APP_ID !== ( $item['app_id'] ?? '' ) ) { return true; }
		$grant = self::grant( $user_id );
		return Guest_Key_Site_Access::allowed( $user_id ) && $grant && $grant['expires'] > time()
			&& (int) $grant['blog_id'] === get_current_blog_id()
			&& $grant['uuid'] === $uuid;
	}

	public static function browser_request() {
		check_ajax_referer( 'guest_key_access', 'nonce' );
		if ( Guest_Key_Browser::is_guest_session() || ! self::administrator() || ! wp_get_session_token() || rest_get_authenticated_app_password() ) {
			wp_send_json_error( array( 'message' => __( 'Use an administrator’s logged-in browser session to manage access.', 'guest-key' ) ), 403 );
		}
		nocache_headers();
	}

	public static function ajax_create() {
		self::browser_request();
		$result = self::create( get_current_user_id() );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message(), 'access' => 'guest_key_access_denied' === $result->get_error_code() ? Guest_Key_Site_Access::view() : null ), 400 );
		}
		wp_send_json_success( $result );
	}

	public static function ajax_revoke() {
		self::browser_request();
		$result = self::revoke( get_current_user_id() );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		wp_send_json_success( array( 'adapter_active' => is_plugin_active( Guest_Key_Dependency::PLUGIN ) ) );
	}

	public static function deactivate( $network_wide = false ) {
		wp_clear_scheduled_hook( 'guest_key_license_refresh' );
		foreach ( self::grants() as $user_id => $grant ) {
			if ( $network_wide || (int) $grant['blog_id'] === get_current_blog_id() ) {
				$result = self::revoke( $user_id, $grant['uuid'] );
				if ( is_wp_error( $result ) ) {
					wp_die( esc_html__( 'Guest Key could not revoke temporary access. Retry deactivation after the current access request finishes.', 'guest-key' ) );
				}
			}
		}
		Guest_Key_Dependency::maybe_disable();
	}
}
