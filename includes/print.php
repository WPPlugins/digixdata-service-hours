<?php
/**
 * Review sheet from a fully staged, reconciled detail export.
 *
 * @package DigixDataServiceHours
 */

// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- CSV transport only; never executable code.
// phpcs:disable Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition -- Stream cursor reads one row per iteration.

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
$digishr_report = $report;
$digishr_stream = $stream;
fgetcsv( $digishr_stream, 0, ',', '"', '' ); // Skip the CSV header; only validated snapshot rows follow.
?>
<!doctype html><html <?php language_attributes(); ?>><head><meta charset="<?php bloginfo( 'charset' ); ?>"><meta name="viewport" content="width=device-width, initial-scale=1"><title><?php esc_html_e( 'Service Hours review sheet', 'digixdata-service-hours' ); ?></title>
<?php
wp_enqueue_style( 'digishr-document', plugins_url( '../assets/admin.css', __FILE__ ), array(), DIGISHR_VERSION );
wp_print_styles( 'digishr-document' );
?>
</head><body><main class="digishr-print"><h1><?php esc_html_e( 'Service Hours review sheet', 'digixdata-service-hours' ); ?></h1><h2><?php echo esc_html( $digishr_report['organization'] ); ?></h2><p><?php echo esc_html( 'DSH-' . $digishr_report['id'] . ' · ' . $digishr_report['from_date'] . ' → ' . $digishr_report['to_date'] ); ?></p><p><?php echo esc_html( $digishr_report['row_count'] . ' records · ' . $digishr_report['total_minutes'] . ' minutes' ); ?> · <?php esc_html_e( 'Captured UTC:', 'digixdata-service-hours' ); ?> <?php echo esc_html( $digishr_report['created_at'] ); ?></p><p><?php esc_html_e( 'Administrator-reviewed service records. Later corrections are not included. Signature lines are blank; this sheet does not certify attendance, grant eligibility or monetary value. Follow the actual funder requirements and retain signed originals.', 'digixdata-service-hours' ); ?></p><p class="digishr-screen"><a href="<?php echo esc_url( admin_url( 'tools.php?page=digixdata-service-hours' ) ); ?>"><?php esc_html_e( 'Back to Service Hours', 'digixdata-service-hours' ); ?></a> · <?php esc_html_e( 'Use your browser Print / Save as PDF.', 'digixdata-service-hours' ); ?></p>
<div class="digishr-table"><table><thead><tr><th><?php esc_html_e( 'Entry', 'digixdata-service-hours' ); ?></th><th><?php esc_html_e( 'Volunteer', 'digixdata-service-hours' ); ?></th><th><?php esc_html_e( 'Date', 'digixdata-service-hours' ); ?></th><th><?php esc_html_e( 'Minutes', 'digixdata-service-hours' ); ?></th><th><?php esc_html_e( 'Program / award', 'digixdata-service-hours' ); ?></th><th><?php esc_html_e( 'Activity', 'digixdata-service-hours' ); ?></th><th><?php esc_html_e( 'Signature / date', 'digixdata-service-hours' ); ?></th></tr></thead><tbody>
<?php
while ( false !== ( $digishr_row = fgetcsv( $digishr_stream, 0, ',', '"', '' ) ) ) :
	?>
	<tr><td><?php echo esc_html( $digishr_row[1] ); ?></td><td><?php echo esc_html( $digishr_row[3] ); ?></td><td><?php echo esc_html( $digishr_row[5] ); ?></td><td><?php echo esc_html( $digishr_row[6] ); ?></td><td><?php echo esc_html( $digishr_row[8] . ' / ' . $digishr_row[9] ); ?></td><td><?php echo esc_html( $digishr_row[10] ); ?></td><td class="digishr-signature"></td></tr><?php endwhile; ?>
</tbody></table></div><p><?php esc_html_e( 'Organization reviewer signature / date:', 'digixdata-service-hours' ); ?> ________________________________________</p></main></body></html>
