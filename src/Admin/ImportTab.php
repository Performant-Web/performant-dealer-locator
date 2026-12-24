<?php
/**
 * The Import and export tab: the markup and the data the script starts from (SPEC F2, F3).
 *
 * @package Performant\DealerLocator
 */

namespace Performant\DealerLocator\Admin;

use Performant\DealerLocator\Core\Jobs;
use Performant\DealerLocator\Export;
use Performant\DealerLocator\Import\Mapper;
use Performant\DealerLocator\Import\Runner;

/**
 * The server renders the upload and export controls; assets/admin.js drives the steps through the routes.
 */
final class ImportTab {

	/**
	 * Print the tab.
	 */
	public static function render(): void {
		$template = plugins_url( 'assets/dealers-template.csv', PERFDEALER_FILE );
		echo '<div id="perfdealer-import"><h2>' . esc_html__( 'Import', 'performant-dealer-locator' ) . '</h2>';
		echo '<form id="perfdealer-upload" method="post" action="" novalidate><p><label for="perfdealer-file">' . esc_html__( 'CSV file', 'performant-dealer-locator' ) . '</label><br>';
		echo '<input type="file" id="perfdealer-file" name="file" accept=".csv,text/csv"></p>';
		echo '<p class="description">' . esc_html__( 'UTF-8, comma or semicolon separated, 5 MB at most. Only the name column is required.', 'performant-dealer-locator' ) . ' <a href="' . esc_url( $template ) . '" download>' . esc_html__( 'Download the template CSV', 'performant-dealer-locator' ) . '</a></p>';
		echo '<p><button type="submit" class="button button-primary" data-perfdealer-start="1">' . esc_html__( 'Upload', 'performant-dealer-locator' ) . '</button></p></form>';
		echo '<div id="perfdealer-steps"></div><div id="perfdealer-import-notice" role="status"></div></div>';

		echo '<div id="perfdealer-export"><h2>' . esc_html__( 'Export', 'performant-dealer-locator' ) . '</h2>';
		echo '<p>' . esc_html__( 'Every dealer, drafts and private fields included. Only administrators can download it; the file is deleted after 24 hours.', 'performant-dealer-locator' ) . '</p>';
		echo '<p><button type="button" class="button" id="perfdealer-export-start" data-perfdealer-start="1">' . esc_html__( 'Export CSV', 'performant-dealer-locator' ) . '</button></p>';
		echo '<div id="perfdealer-export-notice" role="status"></div></div>';
		echo '<script type="application/json" id="perfdealer-import-data">' . wp_json_encode( self::data(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . '</script>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON with the tag characters escaped.
	}

	/**
	 * What the script starts from: the jobs, the last report and the last export (the same as GET /status).
	 *
	 * @return array<string,mixed>
	 */
	public static function data(): array {
		$jobs = array();
		foreach ( array( 'import', 'export' ) as $name ) {
			$jobs[ $name ] = array_diff_key( Jobs::status( $name ), array( 'result' => 1 ) );
		}
		$report = Runner::report();
		if ( is_array( $report ) ) {
			unset( $report['path'], $report['md5'] );
		}
		$finished = (int) $jobs['import']['finished'];
		if ( ! $jobs['import']['running'] && ( $finished <= 0 || time() - $finished > DAY_IN_SECONDS ) ) {
			$report = null;
		}
		$last = Export::last();
		return array(
			'jobs'   => $jobs,
			'mode'   => Runner::mode(),
			'report' => $report,
			'busy'   => $jobs['import']['running'] || $jobs['export']['running'],
			'fields' => Mapper::FIELDS,
			'export' => array(
				'ready' => null !== Export::downloadable(),
				'name'  => $last ? 'dealers-' . wp_date( 'Y-m-d', (int) $last['created'] ) . '.csv' : null,
			),
		);
	}

	/**
	 * The words the import script prints.
	 *
	 * @return array<string,string>
	 */
	public static function strings(): array {
		return array(
			'network'     => __( 'Could not reach the site. Check your connection and try again.', 'performant-dealer-locator' ),
			'busy'        => __( 'Another import, export or lookup is running. Wait for it to finish, or cancel it.', 'performant-dealer-locator' ),
			'cancel'      => __( 'Cancel', 'performant-dealer-locator' ),
			'dont'        => __( 'Don\'t import', 'performant-dealer-locator' ),
			/* translators: %s: column number. */
			'moved'       => __( 'Moved from column %1$s.', 'performant-dealer-locator' ),
			'check'       => __( 'Check the file', 'performant-dealer-locator' ),
			'column'      => __( 'Column in the file', 'performant-dealer-locator' ),
			'field'       => __( 'Import as', 'performant-dealer-locator' ),
			/* translators: 1: rows checked, 2: rows in the file. */
			'checking'    => __( 'Checking rows… %1$s of %2$s', 'performant-dealer-locator' ),
			/* translators: 1: rows done, 2: rows in the file. */
			'importing'   => __( 'Importing… %1$s of %2$s rows', 'performant-dealer-locator' ),
			/* translators: 1: rows done, 2: rows in the file. */
			'exporting'   => __( 'Exporting… %1$s of %2$s', 'performant-dealer-locator' ),
			/* translators: 1: to add, 2: to update, 3: unchanged, 4: skipped. */
			'dry'         => __( '%1$s to add, %2$s to update, %3$s unchanged, %4$s skipped', 'performant-dealer-locator' ),
			/* translators: %s: number of warnings. */
			'warnings'    => __( '%1$s warnings', 'performant-dealer-locator' ),
			/* translators: %s: line number. */
			'duplicate'   => __( 'Line %1$s was replaced by a later row for the same dealer.', 'performant-dealer-locator' ),
			'line'        => __( 'Line', 'performant-dealer-locator' ),
			'reason'      => __( 'Reason', 'performant-dealer-locator' ),
			'message'     => __( 'Message', 'performant-dealer-locator' ),
			'skipped_h'   => __( 'Skipped rows', 'performant-dealer-locator' ),
			'warnings_h'  => __( 'Warnings', 'performant-dealer-locator' ),
			'remove'      => __( 'Remove dealers that are not in this file', 'performant-dealer-locator' ),
			/* translators: %s: number of dealers. */
			'not_in'      => __( '%1$s dealers with a key are not in this file. Ticked, they are moved to the trash; dealers without a key are never touched.', 'performant-dealer-locator' ),
			'import'      => __( 'Import', 'performant-dealer-locator' ),
			'another'     => __( 'Choose another file', 'performant-dealer-locator' ),
			'nothing'     => __( 'Nothing to import: every row is unchanged or skipped.', 'performant-dealer-locator' ),
			/* translators: 1: added, 2: updated, 3: unchanged, 4: skipped, 5: trashed. */
			'finished'    => __( 'Import finished: %1$s added, %2$s updated, %3$s unchanged, %4$s skipped, %5$s moved to the trash', 'performant-dealer-locator' ),
			/* translators: %s: number of dealers. */
			'unlocated'   => __( '%1$s dealers have no location and won\'t appear on the map or in distance results.', 'performant-dealer-locator' ),
			/* translators: 1: rows done, 2: rows in the file. */
			'cancelled'   => __( 'Import cancelled after %1$s of %2$s rows. The rows already imported are kept.', 'performant-dealer-locator' ),
			'export_stop' => __( 'Export cancelled.', 'performant-dealer-locator' ),
			/* translators: %s: file name. */
			'download'    => __( 'Download %1$s', 'performant-dealer-locator' ),
		);
	}
}
