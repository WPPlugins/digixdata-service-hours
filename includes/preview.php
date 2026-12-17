<?php
/**
 * Stateless signed upload preview; all service rows stay unsaved until confirmation.
 *
 * @package DigixDataServiceHours
 */

// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- CSV transport only; never executable code.
// phpcs:disable Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition -- Stream cursor reads one row per iteration.

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
$digishr_rows    = $rows;
$digishr_csv     = $csv;
$digishr_preview = $preview;
$digishr_expires = $expires;
?>
<!doctype html><html <?php language_attributes(); ?>><head><meta charset="<?php bloginfo( 'charset' ); ?>"><meta name="viewport" content="width=device-width, initial-scale=1"><title><?php esc_html_e( 'Review Service Hours CSV', 'digixdata-service-hours' ); ?></title>
<?php
wp_enqueue_style( 'digishr-document', plugins_url( '../assets/admin.css', __FILE__ ), array(), DIGISHR_VERSION );
wp_print_styles( 'digishr-document' );
?>
</head><body><main class="digishr-print digishr-wrap"><h1><?php esc_html_e( 'Review Service Hours CSV', 'digixdata-service-hours' ); ?></h1><p><?php echo (int) $digishr_preview['new']; ?> <?php esc_html_e( 'new entries;', 'digixdata-service-hours' ); ?> <?php echo (int) $digishr_preview['skipped']; ?> <?php esc_html_e( 'identical source IDs skipped. Existing IDs are rechecked when you confirm; any changed-ID conflict rolls back the whole batch.', 'digixdata-service-hours' ); ?></p><p><?php esc_html_e( 'No entries have been imported. Review every row and the source records. This preview expires in 15 minutes and is bound to your administrator account.', 'digixdata-service-hours' ); ?></p>
<div class="digishr-table"><table><thead><tr>
<?php
foreach ( array_keys( $digishr_rows[0] ) as $digishr_key ) :
	?>
	<th scope="col"><?php echo esc_html( $digishr_key ); ?></th><?php endforeach; ?></tr></thead><tbody>
	<?php
	foreach ( $digishr_rows as $digishr_row ) :
		?>
	<tr>
		<?php
		foreach ( $digishr_row as $digishr_value ) :
			?>
	<td><?php echo esc_html( $digishr_value ); ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody></table></div>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="digishr_commit"><?php wp_nonce_field( DIGISHR_Admin::purpose( 'commit' ) ); ?><input type="hidden" name="csv" value="<?php echo esc_attr( base64_encode( $digishr_csv ) ); ?>"><input type="hidden" name="expires" value="<?php echo (int) $digishr_expires; ?>"><input type="hidden" name="signature" value="<?php echo esc_attr( DIGISHR_Admin::signature( $digishr_csv, $digishr_expires ) ); ?>"><p><label class="digishr-check"><input type="checkbox" name="reviewed" value="yes" required> <?php esc_html_e( 'I reviewed the completed-service records and source IDs.', 'digixdata-service-hours' ); ?></label></p><button type="submit"><?php esc_html_e( 'Import reviewed records', 'digixdata-service-hours' ); ?></button></form><p><a href="<?php echo esc_url( admin_url( 'tools.php?page=digixdata-service-hours' ) ); ?>"><?php esc_html_e( 'Cancel and return without importing', 'digixdata-service-hours' ); ?></a></p></main></body></html>
