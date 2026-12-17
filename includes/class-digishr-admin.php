<?php
/**
 * Administrator-only forms, protected exports and native privacy integration.
 *
 * @package DigixDataServiceHours
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** HTTP controller; user data is never placed in public routes. */
final class DIGISHR_Admin {
	/** Register matching-schema routes and clean paused-host notices. */
	public static function boot() {
		$schema = (string) get_option( 'digishr_schema', '0' );
		if ( ! is_multisite() && version_compare( $schema, DIGISHR_VERSION, '<' ) && is_admin() && current_user_can( 'activate_plugins' ) ) {
			DIGISHR_Store::install();
		}
		if ( is_multisite() || DIGISHR_VERSION !== get_option( 'digishr_schema' ) || get_option( 'digishr_install_error' ) ) {
			add_action( 'admin_notices', array( __CLASS__, 'paused' ) );
			add_action( 'network_admin_notices', array( __CLASS__, 'paused' ) );
			return;
		}
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		foreach ( array( 'save', 'void', 'preview', 'commit', 'report', 'csv', 'print', 'erase', 'settings' ) as $action ) {
			add_action( 'admin_post_digishr_' . $action, array( __CLASS__, 'route' ) );
		}
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'erasers' ) );
		add_action( 'admin_init', array( __CLASS__, 'privacy' ) );
	}

	/** Keep unsupported activation useful without creating network data. */
	public static function paused() {
		if ( current_user_can( 'manage_options' ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'DigixData Service Hours is paused. It requires single-site WordPress, its matching schema and InnoDB transactional tables. Reactivate compatible code to repair missing storage; do not downgrade a newer schema.', 'digixdata-service-hours' ) . '</p></div>';
		}
	}

	/** Add the protected Tools screen. */
	public static function menu() {
		add_management_page( __( 'DigixData Service Hours', 'digixdata-service-hours' ), __( 'Service Hours', 'digixdata-service-hours' ), 'manage_options', 'digixdata-service-hours', array( __CLASS__, 'page' ) );
	}

	/** Enqueue local CSS only where needed. */
	public static function assets( $hook ) {
		if ( 'tools_page_digixdata-service-hours' === $hook ) {
			wp_enqueue_style( 'digishr-admin', plugins_url( '../assets/admin.css', __FILE__ ), array(), DIGISHR_VERSION );
		}
	}

	/** Stable nonce purpose, including a record ID for record-specific actions. */
	public static function purpose( $action, $id = 0 ) {
		return 'digishr_' . $action . ( $id > 0 ? '_' . $id : '' );
	}

	/** Read only scalar POST input. Validation remains in the storage boundary. */
	public static function post( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Raw scalar boundary; all callers authorize first and Store validates each typed field before use.
		return isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : null;
	}

	/** Terminate without exposing internal diagnostics. */
	public static function fail( $error, $status = 400 ) {
		wp_die(
			esc_html( $error->get_error_message() ),
			esc_html__( 'Service Hours error', 'digixdata-service-hours' ),
			array(
				'response'  => absint( $status ),
				'back_link' => true,
			)
		);
	}

	/** Protected link with no private field in its query string. */
	public static function url( $action, $id, $extra = array() ) {
		return wp_nonce_url(
			add_query_arg(
				array_merge(
					array(
						'action' => 'digishr_' . $action,
						'id'     => $id,
					),
					$extra
				),
				admin_url( 'admin-post.php' )
			),
			self::purpose( $action, $id )
		);
	}

	/** Bind a short-lived stateless import preview to its administrator. */
	public static function signature( $csv, $expires ) {
		return hash_hmac( 'sha256', hash( 'sha256', $csv ) . '|' . $expires . '|' . get_current_user_id(), wp_salt( 'nonce' ) );
	}

	/** Prepare a complete output before emitting CSV or a print document. */
	public static function output( $id, $format, $is_print = false ) {
		$stream = fopen( 'php://temp/maxmemory:2097152', 'w+' );
		if ( ! $stream ) {
			self::fail( DIGISHR_Store::error( __( 'Temporary output is unavailable. No download was started.', 'digixdata-service-hours' ) ), 503 );
		}
		$report = DIGISHR_Store::export( $id, $format, $stream );
		if ( is_wp_error( $report ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Request-owned memory stream, not a filesystem path.
			fclose( $stream );
			self::fail( $report, 503 );
		}
		rewind( $stream );
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow, noarchive' );
		if ( $is_print ) {
			header( 'Content-Type: text/html; charset=UTF-8' );
			require __DIR__ . '/print.php';
		} else {
			header( 'Content-Type: text/csv; charset=UTF-8' );
			header( 'Content-Disposition: attachment; filename="digixdata-service-hours-report-' . (int) $id . '-' . $format . '.csv"' );
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Entire stream is validated CSV, staged before headers and formula-neutralized by the store.
			fpassthru( $stream );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Request-owned memory stream, not a filesystem path.
		fclose( $stream );
		exit;
	}

	/** All privileged actions share explicit capability, nonce and HTTP-verb guards. */
	public static function route() {
		if ( ! current_user_can( 'manage_options' ) ) {
			self::fail( DIGISHR_Store::error( __( 'Administrator access is required.', 'digixdata-service-hours' ) ), 403 );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Purpose-specific verification immediately follows scalar parsing.
		$action = isset( $_REQUEST['action'] ) && is_string( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '';
		$action = str_replace( 'digishr_', '', $action );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Parsing an integer only; verified before storage access.
		$id = isset( $_REQUEST['id'] ) && is_string( $_REQUEST['id'] ) && ctype_digit( sanitize_text_field( wp_unslash( $_REQUEST['id'] ) ) ) ? absint( wp_unslash( $_REQUEST['id'] ) ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- This is the nonce being verified.
		$nonce    = isset( $_REQUEST['_wpnonce'] ) && is_string( $_REQUEST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) ) : '';
		$specific = in_array( $action, array( 'void', 'erase', 'csv', 'print' ), true ) ? $id : 0;
		if ( ! wp_verify_nonce( $nonce, self::purpose( $action, $specific ) ) ) {
			self::fail( DIGISHR_Store::error( __( 'Administrator access and a valid action nonce are required.', 'digixdata-service-hours' ) ), 403 );
		}
		$read = in_array( $action, array( 'csv', 'print' ), true );
		if ( ( $read ? 'get' : 'post' ) !== ( isset( $_SERVER['REQUEST_METHOD'] ) && is_string( $_SERVER['REQUEST_METHOD'] ) ? sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '' ) ) {
			self::fail( DIGISHR_Store::error( __( 'This action uses a different HTTP method.', 'digixdata-service-hours' ) ), 405 );
		}
		if ( ! DIGISHR_Store::ready() ) {
			self::fail( DIGISHR_Store::error( __( 'Service Hours storage is paused or unavailable.', 'digixdata-service-hours' ) ), 503 );
		}
		if ( $read ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Authorized above.
			$format = isset( $_GET['format'] ) && is_string( $_GET['format'] ) ? sanitize_key( wp_unslash( $_GET['format'] ) ) : 'detail';
			self::output( $id, 'print' === $action ? 'detail' : $format, 'print' === $action );
		}
		$result = null;
		switch ( $action ) {
			case 'save':
				if ( 'yes' !== self::post( 'reviewed' ) ) {
					self::fail( DIGISHR_Store::error( __( 'Review and confirm the service details before saving.', 'digixdata-service-hours' ) ) );
				}
				$data = array();
				foreach ( array( 'source_id', 'volunteer', 'email', 'service_date', 'minutes', 'program', 'award', 'activity' ) as $field ) {
					$data[ $field ] = self::post( $field );
				}
				$correct = self::post( 'correct_id' );
				$result  = is_string( $correct ) && ctype_digit( $correct ) && (int) $correct > 0 ? DIGISHR_Store::correct( (int) $correct, $data, self::post( 'reason' ) ) : DIGISHR_Store::apply( array( $data ) );
				break;
			case 'void':
				$result = DIGISHR_Store::void_entry( $id, self::post( 'reason' ) );
				break;
			case 'erase':
				$result = 'yes' === self::post( 'erase_confirm' ) ? DIGISHR_Store::erase_entry( $id ) : DIGISHR_Store::error( __( 'Confirm entry erasure and removal of affected saved reports.', 'digixdata-service-hours' ) );
				break;
			case 'preview':
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.NonceVerification.Missing -- Authorized above. Upload bytes are never executed/stored; validated by parse_csv after nonce/capability checks.
				$file = $_FILES['service_csv'] ?? null;
				if ( ! is_array( $file ) || ! isset( $file['error'], $file['size'], $file['tmp_name'] ) || UPLOAD_ERR_OK !== $file['error'] || ! is_int( $file['size'] ) || $file['size'] > 1048576 || ! is_string( $file['tmp_name'] ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
					self::fail( DIGISHR_Store::error( __( 'Choose a valid CSV upload of at most 1 MiB. Your host may impose a smaller upload limit.', 'digixdata-service-hours' ) ) );
				}
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Request-owned uploaded file; no URL or untrusted path is accepted.
				$csv  = file_get_contents( $file['tmp_name'], false, null, 0, 1048577 );
				$rows = DIGISHR_Store::parse_csv( $csv );
				if ( is_wp_error( $rows ) ) {
					self::fail( $rows );
				}
				$preview = DIGISHR_Store::preview( $rows );
				if ( is_wp_error( $preview ) ) {
					self::fail( $preview );
				}
				$expires = time() + 900;
				nocache_headers();
				header( 'X-Robots-Tag: noindex, nofollow, noarchive' );
				require __DIR__ . '/preview.php';
				exit;
			case 'commit':
				$encoded = self::post( 'csv' );
				$expires = self::post( 'expires' );
				$sign    = self::post( 'signature' );
				if ( ! is_string( $encoded ) || strlen( $encoded ) > 1398104 || ! is_string( $expires ) || ! ctype_digit( $expires ) || (int) $expires < time() || (int) $expires > time() + 900 || ! is_string( $sign ) || 'yes' !== self::post( 'reviewed' ) ) {
					self::fail( DIGISHR_Store::error( __( 'The reviewed preview expired or is malformed. Preview the original CSV again.', 'digixdata-service-hours' ) ), 403 );
				}
				// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decode signed CSV transport; never execute contents.
				$csv = base64_decode( $encoded, true );
				if ( ! is_string( $csv ) || ! hash_equals( self::signature( $csv, $expires ), $sign ) ) {
					self::fail( DIGISHR_Store::error( __( 'The preview signature is invalid. Preview the original CSV again.', 'digixdata-service-hours' ) ), 403 );
				}
				$rows   = DIGISHR_Store::parse_csv( $csv );
				$result = is_wp_error( $rows ) ? $rows : DIGISHR_Store::apply( $rows );
				break;
			case 'report':
				$data = array();
				foreach ( array( 'organization', 'program', 'award', 'from_date', 'to_date', 'key' ) as $field ) {
					$data[ $field ] = self::post( $field );
				}
				$result = DIGISHR_Store::make_report( $data );
				break;
			case 'settings':
				update_option( 'digishr_delete_data', 'yes' === self::post( 'delete_data' ), false );
				$result = true;
				break;
			default:
				$result = DIGISHR_Store::error( __( 'Unknown Service Hours action.', 'digixdata-service-hours' ) );
		}
		if ( is_wp_error( $result ) ) {
			self::fail( $result );
		}
		$args = array(
			'page'  => 'digixdata-service-hours',
			'saved' => $action,
		);
		if ( 'commit' === $action ) {
			$args['inserted'] = $result['inserted'];
			$args['skipped']  = $result['skipped'];
		}
		wp_safe_redirect( add_query_arg( $args, admin_url( 'tools.php' ) ) );
		exit;
	}

	/** Render the protected main page. */
	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			self::fail( DIGISHR_Store::error( __( 'Administrator access is required.', 'digixdata-service-hours' ) ), 403 );
		}
		if ( ! DIGISHR_Store::ready() ) {
			self::paused();
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination under an administrator capability guard.
		$page = isset( $_GET['entry_page'] ) ? max( 1, min( 100000, absint( $_GET['entry_page'] ) ) ) : 1;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination.
		$rpage   = isset( $_GET['report_page'] ) ? max( 1, min( 100000, absint( $_GET['report_page'] ) ) ) : 1;
		$entries = DIGISHR_Store::listing( 'entries', $page );
		$reports = DIGISHR_Store::listing( 'reports', $rpage );
		if ( is_wp_error( $entries ) || is_wp_error( $reports ) ) {
			self::fail( is_wp_error( $entries ) ? $entries : $reports, 503 );
		}
		$correct = null;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only correction form lookup; saves require POST and a nonce.
		if ( isset( $_GET['correct'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$correct = DIGISHR_Store::entry( absint( $_GET['correct'] ) );
			if ( ! $correct || is_wp_error( $correct ) || null !== $correct['voided_at'] ) {
				self::fail( DIGISHR_Store::error( __( 'Choose a current, active service entry to correct.', 'digixdata-service-hours' ) ) );
			}
		}
		require __DIR__ . '/page.php';
	}

	/** Register WordPress's protected email-based privacy tools. */
	public static function exporters( $items ) {
		$items['digishr-records'] = array(
			'exporter_friendly_name' => __( 'DigixData Service Hours', 'digixdata-service-hours' ),
			'callback'               => array( 'DIGISHR_Store', 'export_personal' ),
		);
		return $items;
	}

	/** Register bounded erasure. */
	public static function erasers( $items ) {
		$items['digishr-records'] = array(
			'eraser_friendly_name' => __( 'DigixData Service Hours', 'digixdata-service-hours' ),
			'callback'             => array( 'DIGISHR_Store', 'erase_personal' ),
		);
		return $items;
	}

	/** Give the site operator factual disclosure text. */
	public static function privacy() {
		wp_add_privacy_policy_content( __( 'DigixData Service Hours', 'digixdata-service-hours' ), '<p>' . esc_html__( 'This site stores volunteer names/identifiers, optional emails, dated service minutes, program/award references, activity descriptions, coordinator user IDs, correction reasons and saved report copies in its WordPress database. Access requires an administrator. The plugin sends no email or external requests. CSV files are processed in request-scoped temporary upload storage and are not retained. Email-based WordPress privacy tools export/erase matching records, remove affected saved reports and anonymize matching coordinator IDs. Contact this site operator for records without an email or personal details in free text. Deactivation and default uninstall retain data; an administrator can opt into deleting plugin data on uninstall. Exports, prints, signed originals and backups can remain outside these controls.', 'digixdata-service-hours' ) . '</p>' );
	}
}
