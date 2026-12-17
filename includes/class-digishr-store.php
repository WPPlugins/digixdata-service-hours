<?php
/**
 * Transactional plugin-owned records and snapshots.
 *
 * @package DigixDataServiceHours
 */

// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fopen,WordPress.WP.AlternativeFunctions.file_system_operations_fwrite,WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Request-owned php://temp streams; WP_Filesystem cannot provide CSV stream handles.
// phpcs:disable Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition -- Stream cursor reads exactly one row per iteration.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Owns three explicit tables; all request values use prepared SQL. */
final class DIGISHR_Store {
	/**
	 * Return a whitelisted plugin table identifier.
	 *
	 * @throws InvalidArgumentException For an unknown internal table kind.
	 */
	public static function table( $kind = 'entries' ) {
		global $wpdb;
		if ( ! in_array( $kind, array( 'entries', 'reports', 'report_rows' ), true ) ) {
			throw new InvalidArgumentException( 'Unknown Service Hours table.' );
		}
		return $wpdb->prefix . 'digishr_' . $kind;
	}

	/** Return a user-safe error without exposing a database diagnostic. */
	public static function error( $message ) {
		return new WP_Error( 'digishr', $message );
	}

	/** Clean unsupported activation and repairable, non-destructive schema install. */
	public static function install() {
		if ( is_multisite() || version_compare( (string) get_option( 'digishr_schema', '0' ), DIGISHR_VERSION, '>' ) ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$entries = self::table();
		$reports = self::table( 'reports' );
		$rows    = self::table( 'report_rows' );
		$old     = $wpdb->suppress_errors();
		dbDelta(
			"CREATE TABLE $entries (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			source_key char(64) NOT NULL,
			source_id varchar(64) NOT NULL,
			payload_hash char(64) NOT NULL,
			volunteer varchar(160) NOT NULL,
			email varchar(254) NOT NULL DEFAULT '',
			service_date date NOT NULL,
			minutes int(10) unsigned NOT NULL,
			program varchar(120) NOT NULL,
			award varchar(120) NOT NULL DEFAULT '',
			activity text NOT NULL,
			created_at datetime NOT NULL,
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			voided_at datetime DEFAULT NULL,
			voided_by bigint(20) unsigned NOT NULL DEFAULT 0,
			void_reason text NOT NULL,
			replacement_id bigint(20) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY source_key (source_key),
			KEY email (email),
			KEY period (service_date)
		) ENGINE=InnoDB $charset;"
		);
		dbDelta(
			"CREATE TABLE $reports (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			request_key char(64) NOT NULL,
			request_hash char(64) NOT NULL,
			organization varchar(200) NOT NULL,
			from_date date NOT NULL,
			to_date date NOT NULL,
			program varchar(120) NOT NULL DEFAULT '',
			award varchar(120) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			row_count bigint(20) unsigned NOT NULL DEFAULT 0,
			total_minutes bigint(20) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY request_key (request_key)
		) ENGINE=InnoDB $charset;"
		);
		dbDelta(
			"CREATE TABLE $rows (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			report_id bigint(20) unsigned NOT NULL,
			entry_id bigint(20) unsigned NOT NULL,
			source_id varchar(64) NOT NULL,
			volunteer varchar(160) NOT NULL,
			email varchar(254) NOT NULL DEFAULT '',
			service_date date NOT NULL,
			minutes int(10) unsigned NOT NULL,
			program varchar(120) NOT NULL,
			award varchar(120) NOT NULL DEFAULT '',
			activity text NOT NULL,
			PRIMARY KEY  (id),
			KEY report_id (report_id),
			KEY entry_id (entry_id),
			KEY email (email)
		) ENGINE=InnoDB $charset;"
		);
		$wpdb->suppress_errors( $old );
		if ( ! self::engines() ) {
			update_option( 'digishr_install_error', true, false );
			return;
		}
		delete_option( 'digishr_install_error' );
		update_option( 'digishr_schema', DIGISHR_VERSION, false );
		add_option( 'digishr_delete_data', false, '', false );
	}

	/** Require transaction support for every table, including repaired installations. */
	public static function engines() {
		global $wpdb;
		foreach ( array( 'entries', 'reports', 'report_rows' ) as $kind ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Owned schema health; no user-controlled identifiers.
			$row = $wpdb->get_row( $wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', $wpdb->esc_like( self::table( $kind ) ) ), ARRAY_A );
			if ( ! $row || 'INNODB' !== strtoupper( $row['Engine'] ) ) {
				return false;
			}
		}
		return true;
	}

	/** Pause on unsupported hosts or unavailable/newer storage. */
	public static function ready() {
		return ! is_multisite() && DIGISHR_VERSION === get_option( 'digishr_schema' ) && ! get_option( 'digishr_install_error' ) && self::engines();
	}

	/** One atomic mutation/read snapshot, with rollback and explicit errors. */
	public static function transaction( $callback ) {
		global $wpdb;
		if ( ! self::ready() ) {
			return self::error( __( 'Service Hours is paused. Check its schema and transactional storage before retrying.', 'digixdata-service-hours' ) );
		}
		$old = $wpdb->suppress_errors();
		try {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Explicit transaction boundary for owned tables.
			if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
				return self::error( __( 'Storage is unavailable. No successful operation is claimed.', 'digixdata-service-hours' ) );
			}
			$result = call_user_func( $callback );
			if ( is_wp_error( $result ) ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->query( 'ROLLBACK' );
				return $result;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			if ( false === $wpdb->query( 'COMMIT' ) ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->query( 'ROLLBACK' );
				return self::error( __( 'The result could not be confirmed. Check the records/report list before retrying the same request.', 'digixdata-service-hours' ) );
			}
			return $result;
		} catch ( Throwable $error ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query( 'ROLLBACK' );
			return self::error( __( 'The operation failed and was rolled back. Keep the original input and retry.', 'digixdata-service-hours' ) );
		} finally {
			$wpdb->suppress_errors( $old );
		}
	}

	/** Validate a real database-supported calendar date. */
	public static function date( $value ) {
		if ( ! is_string( $value ) || ! preg_match( '/^[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}$/', $value ) ) {
			return false;
		}
		$date = DateTimeImmutable::createFromFormat( '!Y-m-d', $value, wp_timezone() );
		return $date && $date->format( 'Y-m-d' ) === $value;
	}

	/** Canonicalize complete input before any write. */
	public static function validate( $input ) {
		$limits = array(
			'source_id'    => 64,
			'volunteer'    => 160,
			'email'        => 254,
			'service_date' => 10,
			'minutes'      => 4,
			'program'      => 120,
			'award'        => 120,
			'activity'     => 2000,
		);
		$data   = array();
		foreach ( $limits as $name => $limit ) {
			$value = $input[ $name ] ?? null;
			if ( 'minutes' === $name && is_int( $value ) ) {
				$value = (string) $value;
			}
			if ( ! is_string( $value ) || strlen( $value ) > $limit || wp_check_invalid_utf8( $value ) !== $value || str_contains( $value, "\0" ) ) {
				return self::error( __( 'A required field is missing, malformed or too long. Check the documented field limits.', 'digixdata-service-hours' ) );
			}
			$data[ $name ] = 'activity' === $name ? sanitize_textarea_field( $value ) : sanitize_text_field( $value );
		}
		if ( ! preg_match( '/^[A-Za-z0-9][A-Za-z0-9._:-]{0,63}$/', $data['source_id'] ) || '' === $data['volunteer'] || '' === $data['program'] || '' === $data['activity'] ) {
			return self::error( __( 'Provide a source ID, volunteer, program and activity. Source IDs use letters, digits, periods, colons, underscores or hyphens.', 'digixdata-service-hours' ) );
		}
		if ( ! self::date( $data['service_date'] ) || $data['service_date'] > current_datetime()->format( 'Y-m-d' ) || ! preg_match( '/^[0-9]{1,4}$/', $data['minutes'] ) || (int) $data['minutes'] < 1 || (int) $data['minutes'] > 1440 || ( '' !== $data['email'] && ! is_email( $data['email'] ) ) ) {
			return self::error( __( 'Use a real completed-service date, 1–1440 whole minutes per dated record and a valid optional email.', 'digixdata-service-hours' ) );
		}
		$data['minutes'] = (int) $data['minutes'];
		return $data;
	}

	/** Strict CSV quoting prevents silently accepting truncated quoted fields. */
	public static function csv_syntax( $text ) {
		$state = 'start';
		$size  = strlen( $text );
		for ( $i = 0; $i < $size; ++$i ) {
			$c = $text[ $i ];
			if ( 'quoted' === $state ) {
				if ( '"' === $c ) {
					if ( $i + 1 < $size && '"' === $text[ $i + 1 ] ) {
						++$i;
					} else {
						$state = 'after';
					}
				}
			} elseif ( ',' === $c || "\r" === $c || "\n" === $c ) {
				$state = 'start';
			} elseif ( '"' === $c && 'start' === $state ) {
				$state = 'quoted';
			} elseif ( 'after' === $state || '"' === $c ) {
				return false;
			} else {
				$state = 'plain';
			}
		}
		return 'quoted' !== $state;
	}

	/** Parse a bounded, UTF-8 CSV; no uploaded file is retained. */
	public static function parse_csv( $text ) {
		if ( ! is_string( $text ) || strlen( $text ) > 1048576 || wp_check_invalid_utf8( $text ) !== $text || str_contains( $text, "\0" ) ) {
			return self::error( __( 'Upload a UTF-8 CSV of at most 1 MiB.', 'digixdata-service-hours' ) );
		}
		$text = preg_replace( '/^\xEF\xBB\xBF/', '', $text );
		if ( ! self::csv_syntax( $text ) ) {
			return self::error( __( 'CSV quoting is malformed. Use comma-separated RFC 4180 CSV with doubled quotes inside quoted fields.', 'digixdata-service-hours' ) );
		}
		$stream = fopen( 'php://temp', 'w+' );
		fwrite( $stream, $text );
		rewind( $stream );
		$header = array( 'source_id', 'volunteer', 'email', 'service_date', 'minutes', 'program', 'award', 'activity' );
		$rows   = array();
		$seen   = array();
		try {
			if ( fgetcsv( $stream, 0, ',', '"', '' ) !== $header ) {
				return self::error( __( 'The CSV header/order must be: source_id,volunteer,email,service_date,minutes,program,award,activity', 'digixdata-service-hours' ) );
			}
			while ( false !== ( $values = fgetcsv( $stream, 0, ',', '"', '' ) ) ) {
				if ( array( null ) === $values ) {
					continue;
				}
				if ( count( $values ) !== count( $header ) || count( $rows ) >= 500 ) {
					return self::error( __( 'Use exactly eight fields and at most 500 records per import batch. Split larger files into batches.', 'digixdata-service-hours' ) );
				}
				$row = self::validate( array_combine( $header, $values ) );
				if ( is_wp_error( $row ) ) {
					return $row;
				}
				$hash = hash( 'sha256', wp_json_encode( $row ) );
				if ( isset( $seen[ $row['source_id'] ] ) && $seen[ $row['source_id'] ] !== $hash ) {
					return self::error( __( 'One source ID has different details in this CSV. Nothing was imported.', 'digixdata-service-hours' ) );
				}
				$seen[ $row['source_id'] ] = $hash;
				$rows[]                    = $row;
			}
			return $rows ? $rows : self::error( __( 'The CSV has no service records.', 'digixdata-service-hours' ) );
		} finally {
			fclose( $stream );
		}
	}

	/** Read by stable source identity. */
	public static function source( $source_id, $lock = false ) {
		global $wpdb;
		if ( $lock ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Current read locks owned record within an explicit transaction.
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE source_key=%s FOR UPDATE', self::table(), hash( 'sha256', $source_id ) ), ARRAY_A );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Fresh owned record lookup.
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE source_key=%s', self::table(), hash( 'sha256', $source_id ) ), ARRAY_A );
		}
		return $wpdb->last_error ? self::error( __( 'Existing source IDs could not be read. No empty-ledger assumption was made.', 'digixdata-service-hours' ) ) : $row;
	}

	/** Preview existing and within-file duplicate IDs without a write. */
	public static function preview( $rows ) {
		$new  = 0;
		$skip = 0;
		$seen = array();
		foreach ( $rows as $row ) {
			$existing = self::source( $row['source_id'] );
			if ( is_wp_error( $existing ) ) {
				return $existing;
			}
			$hash = hash( 'sha256', wp_json_encode( $row ) );
			if ( $existing && $existing['payload_hash'] !== $hash ) {
				return self::error( __( 'An existing source ID has different details. Use the correction workflow or a distinct source ID; nothing was imported.', 'digixdata-service-hours' ) );
			}
			if ( $existing || isset( $seen[ $row['source_id'] ] ) ) {
				++$skip;
			} else {
				++$new;
			}
			$seen[ $row['source_id'] ] = true;
		}
		return array(
			'new'     => $new,
			'skipped' => $skip,
		);
	}

	/** Insert once inside a transaction; callers must not bypass validation. */
	private static function insert_one( $data ) {
		global $wpdb;
		$hash     = hash( 'sha256', wp_json_encode( $data ) );
		$existing = self::source( $data['source_id'], true );
		if ( is_wp_error( $existing ) ) {
			return $existing;
		}
		if ( $existing ) {
			return hash_equals( $existing['payload_hash'], $hash ) ? array(
				'id'       => (int) $existing['id'],
				'inserted' => false,
			) : self::error( __( 'A source ID conflicts with existing details. The whole batch was rolled back.', 'digixdata-service-hours' ) );
		}
		$record = array_merge(
			$data,
			array(
				'source_key'   => hash( 'sha256', $data['source_id'] ),
				'payload_hash' => $hash,
				'created_at'   => current_time( 'mysql', true ),
				'created_by'   => get_current_user_id(),
				'void_reason'  => '',
			)
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Atomic insert into the plugin-owned table; unique source key protects retries.
		$ok = $wpdb->insert( self::table(), $record );
		if ( false === $ok ) {
			return self::error( __( 'The record was not saved. The whole batch was rolled back; retry with the same source IDs.', 'digixdata-service-hours' ) );
		}
		return array(
			'id'       => (int) $wpdb->insert_id,
			'inserted' => true,
		);
	}

	/** All-or-nothing import, including conflict and storage-error recovery. */
	public static function apply( $rows ) {
		if ( ! is_array( $rows ) || ! $rows || count( $rows ) > 500 ) {
			return self::error( __( 'Use 1–500 service records in one import batch.', 'digixdata-service-hours' ) );
		}
		$clean = array();
		foreach ( $rows as $row ) {
			$row = self::validate( $row );
			if ( is_wp_error( $row ) ) {
				return $row;
			}
			$clean[] = $row;
		}
		return self::transaction(
			static function () use ( $clean ) {
				$result = array(
					'inserted' => 0,
					'skipped'  => 0,
					'ids'      => array(),
				);
				foreach ( $clean as $row ) {
					$saved = self::insert_one( $row );
					if ( is_wp_error( $saved ) ) {
						return $saved;
					}
					++$result[ $saved['inserted'] ? 'inserted' : 'skipped' ];
					$result['ids'][] = $saved['id'];
				}
				return $result;
			}
		);
	}

	/** Read one entry without treating storage failures as not found. */
	public static function entry( $id, $lock = false ) {
		global $wpdb;
		if ( $lock ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Current read locks owned record within an explicit transaction.
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d FOR UPDATE', self::table(), $id ), ARRAY_A );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Fresh owned record lookup.
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d', self::table(), $id ), ARRAY_A );
		}
		return $wpdb->last_error ? self::error( __( 'The service entry could not be read.', 'digixdata-service-hours' ) ) : $row;
	}

	/** Validate an explained correction/void. */
	public static function reason( $reason ) {
		return is_string( $reason ) && strlen( $reason ) <= 1000 && '' !== trim( sanitize_textarea_field( $reason ) );
	}

	/** Replace atomically, retaining the original and explained link. */
	public static function correct( $id, $input, $reason ) {
		$data = self::validate( $input );
		if ( is_wp_error( $data ) || ! self::reason( $reason ) ) {
			return is_wp_error( $data ) ? $data : self::error( __( 'A correction reason of at most 1000 bytes is required.', 'digixdata-service-hours' ) );
		}
		$reason = sanitize_textarea_field( $reason );
		return self::transaction(
			static function () use ( $id, $data, $reason ) {
				global $wpdb;
				$old = self::entry( $id, true );
				if ( is_wp_error( $old ) || ! $old ) {
					return self::error( __( 'The original entry could not be read.', 'digixdata-service-hours' ) );
				}
				if ( null !== $old['voided_at'] ) {
					$retry = self::source( $data['source_id'], true );
					return $retry && ! is_wp_error( $retry ) && (int) $old['replacement_id'] === (int) $retry['id'] && $old['void_reason'] === $reason && hash_equals( $retry['payload_hash'], hash( 'sha256', wp_json_encode( $data ) ) ) ? array(
						'id'       => (int) $retry['id'],
						'inserted' => false,
					) : self::error( __( 'This entry has already been voided or corrected. Refresh before making another change.', 'digixdata-service-hours' ) );
				}
				$new = self::insert_one( $data );
				if ( is_wp_error( $new ) || ! $new['inserted'] ) {
					return self::error( __( 'A correction needs its own new source ID. Nothing was changed.', 'digixdata-service-hours' ) );
				}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				$ok = $wpdb->update(
					self::table(),
					array(
						'voided_at'      => current_time( 'mysql', true ),
						'voided_by'      => get_current_user_id(),
						'void_reason'    => $reason,
						'replacement_id' => $new['id'],
					),
					array( 'id' => $id )
				);
				return 1 === $ok ? $new : self::error( __( 'The correction could not be completed. Both writes were rolled back.', 'digixdata-service-hours' ) );
			}
		);
	}

	/** Void once without replacing or overwriting the original. */
	public static function void_entry( $id, $reason ) {
		if ( ! self::reason( $reason ) ) {
			return self::error( __( 'A void reason of at most 1000 bytes is required.', 'digixdata-service-hours' ) );
		}
		return self::transaction(
			static function () use ( $id, $reason ) {
				global $wpdb;
				$row = self::entry( $id, true );
				if ( ! $row || is_wp_error( $row ) || null !== $row['voided_at'] ) {
					return self::error( __( 'The entry is missing, already voided or unreadable.', 'digixdata-service-hours' ) );
				}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				$ok = $wpdb->update(
					self::table(),
					array(
						'voided_at'   => current_time( 'mysql', true ),
						'voided_by'   => get_current_user_id(),
						'void_reason' => sanitize_textarea_field( $reason ),
					),
					array( 'id' => $id )
				);
				return 1 === $ok ? true : self::error( __( 'The void was not saved. Retry after checking the entry.', 'digixdata-service-hours' ) );
			}
		);
	}

	/** Paginated current/history records and reports. */
	public static function listing( $kind, $page = 1 ) {
		global $wpdb;
		$limit = 'reports' === $kind ? 20 : 50;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT %d OFFSET %d', self::table( $kind ), $limit, ( max( 1, (int) $page ) - 1 ) * $limit ), ARRAY_A );
		return $wpdb->last_error ? self::error( __( 'Records could not be read. This is not an empty result.', 'digixdata-service-hours' ) ) : $rows;
	}

	/** Atomically capture a complete period; retries share a stable request key. */
	public static function make_report( $input ) {
		foreach ( array(
			'organization' => 200,
			'program'      => 120,
			'award'        => 120,
			'from_date'    => 10,
			'to_date'      => 10,
			'key'          => 64,
		) as $name => $max ) {
			if ( ! isset( $input[ $name ] ) || ! is_string( $input[ $name ] ) || strlen( $input[ $name ] ) > $max ) {
				return self::error( __( 'A report field is missing or too long.', 'digixdata-service-hours' ) );
			}
			$input[ $name ] = sanitize_text_field( $input[ $name ] );
		}
		if ( '' === $input['organization'] || ! self::date( $input['from_date'] ) || ! self::date( $input['to_date'] ) || $input['from_date'] > $input['to_date'] || ! preg_match( '/^[a-f0-9-]{36}$/', $input['key'] ) ) {
			return self::error( __( 'Provide an organization, valid inclusive date interval and a fresh report request key.', 'digixdata-service-hours' ) );
		}
		return self::transaction(
			static function () use ( $input ) {
				global $wpdb;
				$key  = hash( 'sha256', $input['key'] );
				$hash = hash( 'sha256', wp_json_encode( $input ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				$existing = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE request_key=%s FOR UPDATE', self::table( 'reports' ), $key ), ARRAY_A );
				if ( $wpdb->last_error ) {
					return self::error( __( 'Reports could not be read.', 'digixdata-service-hours' ) );
				}
				if ( $existing ) {
					return hash_equals( $existing['request_hash'], $hash ) ? (int) $existing['id'] : self::error( __( 'This report request key belongs to different filters. Refresh the form.', 'digixdata-service-hours' ) );
				}
				$header = array(
					'request_key'  => $key,
					'request_hash' => $hash,
					'organization' => $input['organization'],
					'from_date'    => $input['from_date'],
					'to_date'      => $input['to_date'],
					'program'      => $input['program'],
					'award'        => $input['award'],
					'created_at'   => current_time( 'mysql', true ),
					'created_by'   => get_current_user_id(),
				);
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
				if ( false === $wpdb->insert( self::table( 'reports' ), $header ) ) {
					return self::error( __( 'The report was not saved. Check the report list, then retry the same request.', 'digixdata-service-hours' ) );
				}
				$id = (int) $wpdb->insert_id;
				// INSERT...SELECT captures one complete view; later corrections do not rewrite the snapshot.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				$ok = $wpdb->query( $wpdb->prepare( 'INSERT INTO %i (report_id,entry_id,source_id,volunteer,email,service_date,minutes,program,award,activity) SELECT %d,id,source_id,volunteer,email,service_date,minutes,program,award,activity FROM %i WHERE voided_at IS NULL AND service_date BETWEEN %s AND %s AND (%s = \'\' OR BINARY program=BINARY %s) AND (%s = \'\' OR BINARY award=BINARY %s) ORDER BY id', self::table( 'report_rows' ), $id, self::table(), $input['from_date'], $input['to_date'], $input['program'], $input['program'], $input['award'], $input['award'] ) );
				if ( false === $ok ) {
					return self::error( __( 'Snapshot capture failed. No partial report was published.', 'digixdata-service-hours' ) );
				}
				$totals = self::totals( $id );
				if ( is_wp_error( $totals ) ) {
					return $totals;
				}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				$ok = $wpdb->update(
					self::table( 'reports' ),
					array(
						'row_count'     => $totals['n'],
						'total_minutes' => $totals['minutes'],
					),
					array( 'id' => $id )
				);
				return false !== $ok ? $id : self::error( __( 'Report totals could not be saved. The snapshot was rolled back.', 'digixdata-service-hours' ) );
			}
		);
	}

	/** Read independently reconcilable snapshot totals. */
	public static function totals( $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT COUNT(*) AS n,COALESCE(SUM(minutes),0) AS minutes FROM %i WHERE report_id=%d', self::table( 'report_rows' ), $id ), ARRAY_A );
		return $wpdb->last_error || ! $row ? self::error( __( 'Report totals could not be read.', 'digixdata-service-hours' ) ) : $row;
	}

	/** Reject incomplete/corrupt snapshots rather than exporting false totals. */
	public static function report( $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d', self::table( 'reports' ), $id ), ARRAY_A );
		if ( $wpdb->last_error || ! $row ) {
			return self::error( __( 'The saved report is missing or unreadable. Privacy erasure can remove affected reports.', 'digixdata-service-hours' ) );
		}
		$totals = self::totals( $id );
		return is_wp_error( $totals ) || (int) $totals['n'] !== (int) $row['row_count'] || (int) $totals['minutes'] !== (int) $row['total_minutes'] ? self::error( __( 'Snapshot rows do not reconcile. No valid export is claimed.', 'digixdata-service-hours' ) ) : $row;
	}

	/** Neutralize spreadsheet formulas, including leading Unicode whitespace. */
	public static function cell( $value ) {
		$value = (string) $value;
		return preg_match( '/^[\p{Z}\s\x00-\x20\x{FEFF}]*[=+@-]/u', $value ) ? "'" . $value : $value;
	}

	/** Fully stage a consistent CSV before the HTTP layer sends headers. */
	public static function export( $id, $format, $stream ) {
		if ( ! in_array( $format, array( 'detail', 'summary' ), true ) || ! is_resource( $stream ) ) {
			return self::error( __( 'Unknown export format or unavailable output stream.', 'digixdata-service-hours' ) );
		}
		return self::transaction(
			static function () use ( $id, $format, $stream ) {
				global $wpdb;
				$header = self::report( $id );
				if ( is_wp_error( $header ) ) {
					return $header;
				}
				$columns = 'detail' === $format ? array( 'report_id', 'entry_id', 'source_id', 'volunteer', 'email', 'service_date', 'minutes', 'hours', 'program', 'award', 'activity' ) : array( 'report_id', 'program', 'award', 'entry_count', 'total_minutes', 'total_hours' );
				if ( false === fwrite( $stream, "\xEF\xBB\xBF" ) || false === fputcsv( $stream, $columns, ',', '"', '' ) ) {
					return self::error( __( 'CSV staging failed. No download was started.', 'digixdata-service-hours' ) );
				}
				$cursor = 0;
				$offset = 0;
				$count  = 0;
				$total  = 0;
				do {
					if ( 'detail' === $format ) {
						// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
						$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE report_id=%d AND id>%d ORDER BY id LIMIT 250', self::table( 'report_rows' ), $id, $cursor ), ARRAY_A );
					} else {
						// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
						$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT BINARY program AS program,BINARY award AS award,COUNT(*) AS n,SUM(minutes) AS minutes FROM %i WHERE report_id=%d GROUP BY BINARY program,BINARY award ORDER BY BINARY program,BINARY award LIMIT 250 OFFSET %d', self::table( 'report_rows' ), $id, $offset ), ARRAY_A );
					}
					if ( $wpdb->last_error ) {
						return self::error( __( 'CSV staging was interrupted by a read error. No incomplete download was started.', 'digixdata-service-hours' ) );
					}
					foreach ( $rows as $row ) {
						if ( 'detail' === $format ) {
							$values = array( 'DSH-' . $id, $row['entry_id'], $row['source_id'], $row['volunteer'], $row['email'], $row['service_date'], $row['minutes'], number_format( (int) $row['minutes'] / 60, 4, '.', '' ), $row['program'], $row['award'], $row['activity'] );
							$cursor = (int) $row['id'];
							++$count;
						} else {
							$values = array( 'DSH-' . $id, $row['program'], $row['award'], $row['n'], $row['minutes'], number_format( (int) $row['minutes'] / 60, 4, '.', '' ) );
							$count += (int) $row['n'];
						}
						$total += (int) $row['minutes'];
						if ( false === fputcsv( $stream, array_map( array( __CLASS__, 'cell' ), $values ), ',', '"', '' ) ) {
							return self::error( __( 'CSV staging failed. No incomplete download was started.', 'digixdata-service-hours' ) );
						}
					}
					$page_size = count( $rows );
					$offset   += $page_size;
				} while ( 250 === $page_size );
				return $count === (int) $header['row_count'] && $total === (int) $header['total_minutes'] ? $header : self::error( __( 'Export totals do not reconcile. No valid download was started.', 'digixdata-service-hours' ) );
			}
		);
	}

	/** Remove complete affected report copies, then the selected entry. */
	private static function erase_owned_entry( $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$reports = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT report_id FROM %i WHERE entry_id=%d', self::table( 'report_rows' ), $id ) );
		if ( $wpdb->last_error ) {
			return self::error( __( 'Affected reports could not be read for erasure.', 'digixdata-service-hours' ) );
		}
		foreach ( $reports as $report_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			if ( false === $wpdb->delete( self::table( 'report_rows' ), array( 'report_id' => $report_id ) ) ) {
				return self::error( __( 'Report copies could not be erased.', 'digixdata-service-hours' ) );
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			if ( false === $wpdb->delete( self::table( 'reports' ), array( 'id' => $report_id ) ) ) {
				return self::error( __( 'The affected report could not be erased.', 'digixdata-service-hours' ) );
			}
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return false !== $wpdb->delete( self::table(), array( 'id' => $id ) ) ? true : self::error( __( 'The entry could not be erased.', 'digixdata-service-hours' ) );
	}

	/** Protected explicit entry erasure also works for records with no email. */
	public static function erase_entry( $id ) {
		return self::transaction(
			static function () use ( $id ) {
				$row = self::entry( $id, true );
				return $row && ! is_wp_error( $row ) ? self::erase_owned_entry( $id ) : self::error( __( 'The entry is missing or unreadable.', 'digixdata-service-hours' ) );
			}
		);
	}

	/** Native privacy export includes snapshot copies and actor metadata. */
	public static function export_personal( $email, $page = 1 ) {
		if ( ! self::ready() ) {
			return self::error( __( 'Personal export is paused until compatible storage is available.', 'digixdata-service-hours' ) );
		}
		global $wpdb;
		$data = array();
		$done = true;
		foreach ( array( 'entries', 'report_rows' ) as $kind ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE email=%s ORDER BY id LIMIT 100 OFFSET %d', self::table( $kind ), $email, ( max( 1, (int) $page ) - 1 ) * 100 ), ARRAY_A );
			if ( $wpdb->last_error ) {
				return self::error( __( 'Personal records could not be read.', 'digixdata-service-hours' ) );
			}
			$done = $done && count( $rows ) < 100;
			foreach ( $rows as $row ) {
				$data[] = array(
					'group_id'    => 'digishr-records',
					'group_label' => __( 'Service hours and report copies', 'digixdata-service-hours' ),
					'item_id'     => 'digishr-' . $kind . '-' . $row['id'],
					'data'        => array(
						array(
							'name'  => __( 'Record', 'digixdata-service-hours' ),
							'value' => wp_json_encode( $row ),
						),
					),
				);
			}
		}
		$user = get_user_by( 'email', $email );
		if ( $user ) {
			// Only actor metadata is returned here, not other volunteers' personal fields.
			foreach ( array( 'entries', 'reports' ) as $kind ) {
				if ( 'entries' === $kind ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Owned actor metadata; prepared identifiers and values.
					$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id,created_at,created_by,voided_at,voided_by FROM %i WHERE created_by=%d OR voided_by=%d ORDER BY id LIMIT 100 OFFSET %d', self::table( 'entries' ), $user->ID, $user->ID, ( max( 1, (int) $page ) - 1 ) * 100 ), ARRAY_A );
				} else {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Owned report actor metadata only.
					$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id,created_at,created_by FROM %i WHERE created_by=%d ORDER BY id LIMIT 100 OFFSET %d', self::table( 'reports' ), $user->ID, ( max( 1, (int) $page ) - 1 ) * 100 ), ARRAY_A );
				}
				if ( $wpdb->last_error ) {
					return self::error( __( 'Coordinator metadata could not be read.', 'digixdata-service-hours' ) );
				}
				$done = $done && count( $rows ) < 100;
				foreach ( $rows as $row ) {
					$data[] = array(
						'group_id'    => 'digishr-activity',
						'group_label' => __( 'Service Hours coordinator activity', 'digixdata-service-hours' ),
						'item_id'     => 'digishr-actor-' . $kind . '-' . $row['id'],
						'data'        => array(
							array(
								'name'  => __( 'Activity', 'digixdata-service-hours' ),
								'value' => wp_json_encode( $row ),
							),
						),
					);
				}
			}
		}
		return array(
			'data' => $data,
			'done' => $done,
		);
	}

	/** Bounded email erasure never skips rows after deletion. */
	public static function erase_personal( $email, $page = 1 ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Core signature; always erase the first remaining batch.
		$result = self::transaction(
			static function () use ( $email ) {
				global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE email=%s ORDER BY id LIMIT 25 FOR UPDATE', self::table(), $email ) );
				if ( $wpdb->last_error ) {
					return self::error( __( 'Erasure could not read service records.', 'digixdata-service-hours' ) );
				}
				foreach ( $ids as $id ) {
					$erased = self::erase_owned_entry( $id );
					if ( is_wp_error( $erased ) ) {
						return $erased;
					}
				}
				// Also cover copies whose original was already removed outside normal plugin controls.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				$reports = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT report_id FROM %i WHERE email=%s LIMIT 25', self::table( 'report_rows' ), $email ) );
				if ( $wpdb->last_error ) {
					return self::error( __( 'Erasure could not read report copies.', 'digixdata-service-hours' ) );
				}
				foreach ( $reports as $id ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
					if ( false === $wpdb->delete( self::table( 'report_rows' ), array( 'report_id' => $id ) ) ) {
						return self::error( __( 'Report-copy erasure failed.', 'digixdata-service-hours' ) );
					}
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
					if ( false === $wpdb->delete( self::table( 'reports' ), array( 'id' => $id ) ) ) {
						return self::error( __( 'Report erasure failed.', 'digixdata-service-hours' ) );
					}
				}
				$changed = count( $ids ) + count( $reports );
				$done    = count( $ids ) < 25 && count( $reports ) < 25;
				$user    = get_user_by( 'email', $email );
				if ( $user ) {
					foreach ( array( array( 'entries', 'created_by' ), array( 'entries', 'voided_by' ), array( 'reports', 'created_by' ) ) as $actor ) {
						// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Whitelisted table and column identifiers; owner metadata only.
						$ok = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET %i=0 WHERE %i=%d LIMIT 25', self::table( $actor[0] ), $actor[1], $actor[1], $user->ID ) );
						if ( false === $ok ) {
							return self::error( __( 'Coordinator metadata could not be anonymized.', 'digixdata-service-hours' ) );
						}
						$changed += $ok;
						$done     = $done && $ok < 25;
					}
				}
				return array(
					'changed' => $changed,
					'done'    => $done,
				);
			}
		);
		return array(
			'items_removed'  => ! is_wp_error( $result ) && $result['changed'] > 0,
			'items_retained' => is_wp_error( $result ),
			'messages'       => is_wp_error( $result ) ? array( __( 'Service Hours erasure failed. Retry; no completed erasure is claimed.', 'digixdata-service-hours' ) ) : array(),
			'done'           => ! is_wp_error( $result ) && $result['done'],
		);
	}
}
