<?php
/**
 * Private, server-rendered service ledger.
 *
 * @package DigixDataServiceHours
 */

// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- CSV transport only; never executable code.
// phpcs:disable Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition -- Stream cursor reads one row per iteration.

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
$digishr_correct  = $correct;
$digishr_entries  = $entries;
$digishr_reports  = $reports;
$digishr_page     = $page;
$digishr_rpage    = $rpage;
$digishr_post_url = admin_url( 'admin-post.php' );
$digishr_fields   = array(
	'volunteer'    => __( 'Volunteer name or identifier', 'digixdata-service-hours' ),
	'email'        => __( 'Volunteer email (optional)', 'digixdata-service-hours' ),
	'service_date' => __( 'Completed service date', 'digixdata-service-hours' ),
	'minutes'      => __( 'Whole minutes', 'digixdata-service-hours' ),
	'program'      => __( 'Program', 'digixdata-service-hours' ),
	'award'        => __( 'Award reference (optional)', 'digixdata-service-hours' ),
	'activity'     => __( 'Activity description', 'digixdata-service-hours' ),
);
$digishr_limits   = array(
	'volunteer'    => 160,
	'email'        => 254,
	'service_date' => 10,
	'minutes'      => 4,
	'program'      => 120,
	'award'        => 120,
	'activity'     => 2000,
);
?>
<div class="wrap digishr-wrap">
<h1><?php esc_html_e( 'DigixData Service Hours', 'digixdata-service-hours' ); ?></h1>
<p class="digishr-intro"><?php esc_html_e( 'Record completed service. Preserve explained corrections. Capture a program-period report you can review and export.', 'digixdata-service-hours' ); ?></p>
<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A read-only, generic confirmation; no private field is reflected.
if ( isset( $_GET['saved'] ) ) :
	?>
<div class="notice notice-success"><p><?php esc_html_e( 'The operation completed. Check the entries and saved reports below. Identical source IDs are skipped; conflicting details are rejected.', 'digixdata-service-hours' ); ?></p></div>
<?php endif; ?>
<nav class="digishr-nav" aria-label="<?php esc_attr_e( 'Service Hours sections', 'digixdata-service-hours' ); ?>"><a href="#digishr-entry"><?php esc_html_e( 'Record service', 'digixdata-service-hours' ); ?></a><a href="#digishr-import"><?php esc_html_e( 'Import CSV', 'digixdata-service-hours' ); ?></a><a href="#digishr-reports"><?php esc_html_e( 'Saved reports', 'digixdata-service-hours' ); ?></a><a href="#digishr-history"><?php esc_html_e( 'Entry history', 'digixdata-service-hours' ); ?></a><a href="#digishr-data"><?php esc_html_e( 'Data and removal', 'digixdata-service-hours' ); ?></a></nav>
<div class="digishr-grid">
<section class="digishr-card" id="digishr-entry">
<h2><?php echo $digishr_correct ? esc_html__( 'Correct an entry', 'digixdata-service-hours' ) : esc_html__( 'Record completed service', 'digixdata-service-hours' ); ?></h2>
<?php
if ( $digishr_correct ) :
	?>
	<p><?php esc_html_e( 'Saving replaces this active entry atomically. The original and your reason remain in history. Existing saved reports retain their original snapshot.', 'digixdata-service-hours' ); ?> <a href="<?php echo esc_url( admin_url( 'tools.php?page=digixdata-service-hours' ) ); ?>"><?php esc_html_e( 'Cancel correction', 'digixdata-service-hours' ); ?></a></p><?php endif; ?>
<form method="post" action="<?php echo esc_url( $digishr_post_url ); ?>" id="digishr-save">
<input type="hidden" name="action" value="digishr_save"><input type="hidden" name="source_id" value="<?php echo esc_attr( wp_generate_uuid4() ); ?>"><input type="hidden" name="correct_id" value="<?php echo $digishr_correct ? (int) $digishr_correct['id'] : 0; ?>">
<?php wp_nonce_field( DIGISHR_Admin::purpose( 'save' ) ); ?>
<?php
foreach ( $digishr_fields as $digishr_name => $digishr_label ) :
	$digishr_value = $digishr_correct[ $digishr_name ] ?? ( 'service_date' === $digishr_name ? current_datetime()->format( 'Y-m-d' ) : '' );
	$digishr_type  = 'service_date' === $digishr_name ? 'date' : ( 'minutes' === $digishr_name ? 'number' : ( 'email' === $digishr_name ? 'email' : 'text' ) );
	?>
<label for="digishr-<?php echo esc_attr( $digishr_name ); ?>"><?php echo esc_html( $digishr_label ); ?></label>
	<?php
	if ( 'activity' === $digishr_name ) :
		?>
		<textarea id="digishr-activity" name="activity" required maxlength="2000" rows="3"><?php echo esc_textarea( $digishr_value ); ?></textarea>
		<?php
	else :
		?>
		<input id="digishr-<?php echo esc_attr( $digishr_name ); ?>" name="<?php echo esc_attr( $digishr_name ); ?>" type="<?php echo esc_attr( $digishr_type ); ?>" value="<?php echo esc_attr( $digishr_value ); ?>" maxlength="<?php echo (int) $digishr_limits[ $digishr_name ]; ?>" 
		<?php
		if ( ! in_array( $digishr_name, array( 'email', 'award' ), true ) ) {
				echo 'required'; }
		?>
		<?php
		if ( 'minutes' === $digishr_name ) {
				echo 'min="1" max="1440" step="1"'; }
		?>
><?php endif; ?>
<?php endforeach; ?>
<?php
if ( $digishr_correct ) :
	?>
	<label for="digishr-reason"><?php esc_html_e( 'Correction reason', 'digixdata-service-hours' ); ?></label><textarea id="digishr-reason" name="reason" required maxlength="1000" rows="2"></textarea><?php endif; ?>
<p class="digishr-help"><?php esc_html_e( '60 minutes = 1 hour. Dates are completed service in the site time zone. Field limits are UTF-8 bytes: name 160, email 254, program/award 120, activity 2000. Keep sensitive details out of activity text.', 'digixdata-service-hours' ); ?></p>
<p><label class="digishr-check"><input type="checkbox" name="reviewed" value="yes" required> <?php esc_html_e( 'I reviewed these completed-service details.', 'digixdata-service-hours' ); ?></label></p>
<button class="button button-primary" type="submit"><?php echo $digishr_correct ? esc_html__( 'Save explained correction', 'digixdata-service-hours' ) : esc_html__( 'Save service entry', 'digixdata-service-hours' ); ?></button>
</form></section>
<div>
<section class="digishr-card" id="digishr-import"><h2><?php esc_html_e( 'Preview a CSV import', 'digixdata-service-hours' ); ?></h2>
<p><?php esc_html_e( 'Use UTF-8 comma-separated CSV, at most 500 rows / 1 MiB per batch. Larger files can be split. No uploaded file is retained. Preview does not write service records.', 'digixdata-service-hours' ); ?></p>
<p><?php esc_html_e( 'Required header and order:', 'digixdata-service-hours' ); ?></p><code class="digishr-code">source_id,volunteer,email,service_date,minutes,program,award,activity</code>
<p><?php esc_html_e( 'Use a stable unique source_id (up to 64 letters/digits or . _ : -). Identical IDs/details are skipped even on retry; changed details under an existing ID reject the whole batch. Different IDs can still describe duplicate real service: review your source records.', 'digixdata-service-hours' ); ?></p>
<form action="<?php echo esc_url( $digishr_post_url ); ?>" method="post" enctype="multipart/form-data"><input type="hidden" name="action" value="digishr_preview"><?php wp_nonce_field( DIGISHR_Admin::purpose( 'preview' ) ); ?><label for="digishr-file"><?php esc_html_e( 'Service CSV file', 'digixdata-service-hours' ); ?></label><input id="digishr-file" type="file" name="service_csv" accept=".csv,text/csv" required><p><button class="button" type="submit"><?php esc_html_e( 'Preview CSV', 'digixdata-service-hours' ); ?></button></p></form>
</section>
<section class="digishr-card"><h2><?php esc_html_e( 'Capture a saved report', 'digixdata-service-hours' ); ?></h2><p><?php esc_html_e( 'Capture current active entries in an inclusive date interval. Blank program/award includes all. Filters match the exact stored text. Later corrections do not rewrite this report; privacy erasure removes affected reports entirely.', 'digixdata-service-hours' ); ?></p>
<form action="<?php echo esc_url( $digishr_post_url ); ?>" method="post" id="digishr-report"><input type="hidden" name="action" value="digishr_report"><input type="hidden" name="key" value="<?php echo esc_attr( wp_generate_uuid4() ); ?>"><?php wp_nonce_field( DIGISHR_Admin::purpose( 'report' ) ); ?>
<label for="digishr-organization"><?php esc_html_e( 'Organization', 'digixdata-service-hours' ); ?></label><input id="digishr-organization" name="organization" required maxlength="200" value="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>">
<label for="digishr-from"><?php esc_html_e( 'From date', 'digixdata-service-hours' ); ?></label><input id="digishr-from" name="from_date" type="date" required value="<?php echo esc_attr( current_datetime()->format( 'Y-01-01' ) ); ?>">
<label for="digishr-to"><?php esc_html_e( 'Through date', 'digixdata-service-hours' ); ?></label><input id="digishr-to" name="to_date" type="date" required value="<?php echo esc_attr( current_datetime()->format( 'Y-m-d' ) ); ?>">
<label for="digishr-program-filter"><?php esc_html_e( 'Exact program (optional)', 'digixdata-service-hours' ); ?></label><input id="digishr-program-filter" name="program" maxlength="120">
<label for="digishr-award-filter"><?php esc_html_e( 'Exact award reference (optional)', 'digixdata-service-hours' ); ?></label><input id="digishr-award-filter" name="award" maxlength="120">
<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Capture report snapshot', 'digixdata-service-hours' ); ?></button></p>
</form></section></div></div>
<section id="digishr-reports"><h2><?php esc_html_e( 'Saved reports', 'digixdata-service-hours' ); ?></h2>
<?php
if ( ! $digishr_reports ) :
	?>
	<p><?php esc_html_e( 'No saved reports yet. Capture your first report after recording service.', 'digixdata-service-hours' ); ?></p><?php endif; ?>
<?php
foreach ( $digishr_reports as $digishr_report ) :
	?>
	<article class="digishr-card digishr-report" data-report-id="<?php echo (int) $digishr_report['id']; ?>"><h3><?php echo esc_html( 'DSH-' . $digishr_report['id'] . ' · ' . $digishr_report['organization'] ); ?></h3><p><?php echo esc_html( $digishr_report['from_date'] . ' → ' . $digishr_report['to_date'] . ' · ' . $digishr_report['row_count'] . ' records · ' . $digishr_report['total_minutes'] . ' minutes' ); ?></p><p><?php esc_html_e( 'Captured UTC:', 'digixdata-service-hours' ); ?> <?php echo esc_html( $digishr_report['created_at'] ); ?> · <?php echo esc_html( $digishr_report['program'] . ' / ' . $digishr_report['award'] ); ?></p><p class="digishr-links"><a class="button" href="<?php echo esc_url( DIGISHR_Admin::url( 'csv', (int) $digishr_report['id'], array( 'format' => 'detail' ) ) ); ?>"><?php esc_html_e( 'Download detail CSV', 'digixdata-service-hours' ); ?></a><a class="button" href="<?php echo esc_url( DIGISHR_Admin::url( 'csv', (int) $digishr_report['id'], array( 'format' => 'summary' ) ) ); ?>"><?php esc_html_e( 'Download summary CSV', 'digixdata-service-hours' ); ?></a><a class="button" href="<?php echo esc_url( DIGISHR_Admin::url( 'print', (int) $digishr_report['id'] ) ); ?>"><?php esc_html_e( 'Open printable review sheet', 'digixdata-service-hours' ); ?></a></p></article><?php endforeach; ?>
<p class="digishr-links">
<?php
if ( $digishr_rpage > 1 ) :
	?>
	<a href="<?php echo esc_url( add_query_arg( array( 'report_page' => $digishr_rpage - 1 ), admin_url( 'tools.php?page=digixdata-service-hours' ) ) . '#digishr-reports' ); ?>"><?php esc_html_e( 'Newer reports', 'digixdata-service-hours' ); ?></a><?php endif; ?>
	<?php
	if ( 20 === count( $digishr_reports ) ) :
		?>
	<a href="<?php echo esc_url( add_query_arg( array( 'report_page' => $digishr_rpage + 1 ), admin_url( 'tools.php?page=digixdata-service-hours' ) ) . '#digishr-reports' ); ?>"><?php esc_html_e( 'Older reports', 'digixdata-service-hours' ); ?></a><?php endif; ?></p>
</section>
<section id="digishr-history"><h2><?php esc_html_e( 'Entry history', 'digixdata-service-hours' ); ?></h2>
<?php
if ( ! $digishr_entries ) :
	?>
	<p><?php esc_html_e( 'No service records yet.', 'digixdata-service-hours' ); ?></p><?php endif; ?>
<?php
foreach ( $digishr_entries as $digishr_entry ) :
	?>
	<article class="digishr-card digishr-entry" data-entry-id="<?php echo (int) $digishr_entry['id']; ?>"><h3><?php echo esc_html( 'DSH-E-' . $digishr_entry['id'] . ' · ' . $digishr_entry['volunteer'] ); ?></h3><p><?php echo esc_html( $digishr_entry['service_date'] . ' · ' . $digishr_entry['minutes'] . ' minutes · ' . $digishr_entry['program'] . ' / ' . $digishr_entry['award'] ); ?></p><p><?php echo esc_html( $digishr_entry['activity'] ); ?></p><p class="digishr-help"><?php esc_html_e( 'Source ID:', 'digixdata-service-hours' ); ?> <?php echo esc_html( $digishr_entry['source_id'] ); ?> · <?php echo esc_html( $digishr_entry['email'] ); ?> · <?php esc_html_e( 'Created UTC:', 'digixdata-service-hours' ); ?> <?php echo esc_html( $digishr_entry['created_at'] ); ?></p>
	<?php
	if ( null !== $digishr_entry['voided_at'] ) :
		?>
		<p class="digishr-void"><?php esc_html_e( 'Voided/corrected:', 'digixdata-service-hours' ); ?> <?php echo esc_html( $digishr_entry['void_reason'] ); ?>
		<?php
		if ( $digishr_entry['replacement_id'] ) :
			?>
		· <?php esc_html_e( 'Replacement entry:', 'digixdata-service-hours' ); ?> <?php echo (int) $digishr_entry['replacement_id']; ?><?php endif; ?></p>
		<?php
	else :
		?>
		<p><a class="button" href="<?php echo esc_url( add_query_arg( 'correct', (int) $digishr_entry['id'], admin_url( 'tools.php?page=digixdata-service-hours' ) ) . '#digishr-entry' ); ?>"><?php esc_html_e( 'Correct this entry', 'digixdata-service-hours' ); ?></a></p><details><summary><?php esc_html_e( 'Void without a replacement', 'digixdata-service-hours' ); ?></summary><form method="post" action="<?php echo esc_url( $digishr_post_url ); ?>"><input type="hidden" name="action" value="digishr_void"><input type="hidden" name="id" value="<?php echo (int) $digishr_entry['id']; ?>"><?php wp_nonce_field( DIGISHR_Admin::purpose( 'void', (int) $digishr_entry['id'] ) ); ?><label for="digishr-void-<?php echo (int) $digishr_entry['id']; ?>"><?php esc_html_e( 'Void reason', 'digixdata-service-hours' ); ?></label><textarea id="digishr-void-<?php echo (int) $digishr_entry['id']; ?>" name="reason" required maxlength="1000" rows="2"></textarea><p><button class="button" type="submit"><?php esc_html_e( 'Void this entry', 'digixdata-service-hours' ); ?></button></p></form></details><?php endif; ?>
<details><summary><?php esc_html_e( 'Privacy erasure', 'digixdata-service-hours' ); ?></summary><form method="post" action="<?php echo esc_url( $digishr_post_url ); ?>"><input type="hidden" name="action" value="digishr_erase"><input type="hidden" name="id" value="<?php echo (int) $digishr_entry['id']; ?>"><?php wp_nonce_field( DIGISHR_Admin::purpose( 'erase', (int) $digishr_entry['id'] ) ); ?><p><label class="digishr-check"><input type="checkbox" name="erase_confirm" value="yes" required> <?php esc_html_e( 'Erase this entry and every saved report containing it. Downloaded/printed copies and backups can remain.', 'digixdata-service-hours' ); ?></label></p><button class="button" type="submit"><?php esc_html_e( 'Erase entry and affected reports', 'digixdata-service-hours' ); ?></button></form></details>
</article><?php endforeach; ?>
<p class="digishr-links">
<?php
if ( $digishr_page > 1 ) :
	?>
	<a href="<?php echo esc_url( add_query_arg( 'entry_page', $digishr_page - 1, admin_url( 'tools.php?page=digixdata-service-hours' ) ) . '#digishr-history' ); ?>"><?php esc_html_e( 'Newer entries', 'digixdata-service-hours' ); ?></a><?php endif; ?>
	<?php
	if ( 50 === count( $digishr_entries ) ) :
		?>
	<a href="<?php echo esc_url( add_query_arg( 'entry_page', $digishr_page + 1, admin_url( 'tools.php?page=digixdata-service-hours' ) ) . '#digishr-history' ); ?>"><?php esc_html_e( 'Older entries', 'digixdata-service-hours' ); ?></a><?php endif; ?></p>
</section>
<section class="digishr-card" id="digishr-data"><h2><?php esc_html_e( 'Data, limits and removal', 'digixdata-service-hours' ); ?></h2><p><?php esc_html_e( 'Administrator-reviewed records do not independently verify attendance, certify a grant claim or provide a tamper-proof audit. Printed signature lines remain blank; keep signed originals through your own process. No monetary value or grant eligibility is assigned. Integer minutes are authoritative; decimal-hour exports are rounded to four places.', 'digixdata-service-hours' ); ?></p><p><?php esc_html_e( 'WordPress email-based privacy tools include report copies and coordinator metadata. Erasure removes matching entries and whole affected saved reports, and anonymizes matching coordinator user IDs. Use per-entry erasure for records without email; review free text for other personal details. The plugin sends no email or external requests and creates no scheduled jobs.', 'digixdata-service-hours' ); ?></p><p><?php esc_html_e( 'Deactivation and default uninstall retain records. Back up/export what you need before opting into deletion. Exports, prints and host backups are outside plugin erasure.', 'digixdata-service-hours' ); ?></p><form action="<?php echo esc_url( $digishr_post_url ); ?>" method="post"><input type="hidden" name="action" value="digishr_settings"><?php wp_nonce_field( DIGISHR_Admin::purpose( 'settings' ) ); ?><p><label class="digishr-check"><input type="checkbox" name="delete_data" value="yes" <?php checked( (bool) get_option( 'digishr_delete_data' ) ); ?>> <?php esc_html_e( 'Delete all Service Hours tables/settings when I delete the plugin.', 'digixdata-service-hours' ); ?></label></p><button class="button" type="submit"><?php esc_html_e( 'Save removal preference', 'digixdata-service-hours' ); ?></button></form></section>
</div>
