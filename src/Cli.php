<?php
/**
 * WP-CLI: wp performant-embeds thumbnails (SPEC F6).
 *
 * @package Performant\ClickToLoadEmbeds
 */

namespace Performant\ClickToLoadEmbeds;

/**
 * Runs the backfill's batches in the CLI process, without WP-Cron, and reports what it did.
 */
final class Cli {

	/**
	 * Adds the command. Called only when WP-CLI is loaded.
	 */
	public static function register(): void {
		\WP_CLI::add_command( 'performant-embeds thumbnails', array( self::class, 'thumbnails' ) );
	}

	/**
	 * Fetches missing and failed video thumbnails for published posts.
	 *
	 * ## OPTIONS
	 *
	 * [--refresh]
	 * : Fetch every video's thumbnail again, at the current quality.
	 *
	 * [--format=<format>]
	 * : Print the final state as JSON instead of the summary.
	 * ---
	 * default: text
	 * options:
	 *   - text
	 *   - json
	 * ---
	 *
	 * @param array<int, string>    $args       Positional arguments (none).
	 * @param array<string, string> $assoc_args Flags.
	 */
	public static function thumbnails( array $args, array $assoc_args ): void {
		$result = self::run( $assoc_args['format'] ?? 'text', array( \WP_CLI::class, 'log' ), ! empty( $assoc_args['refresh'] ) );
		if ( 0 !== $result['code'] ) {
			\WP_CLI::error( $result['message'] );
		}
		if ( '' !== $result['message'] ) {
			\WP_CLI::success( $result['message'] );
		}
		foreach ( $result['lines'] as $line ) {
			\WP_CLI::log( $line );
		}
	}

	/**
	 * Runs the backfill to the end, printing progress after each batch.
	 *
	 * @param string                 $format 'text' or 'json'.
	 * @param callable(string): void $log    Prints one progress line.
	 * @param bool                   $refresh Whether to fetch every video again (--refresh).
	 * @return array{code: int, message: string, lines: list<string>} The exit code, the success or error message, and lines after it.
	 */
	public static function run( string $format, callable $log, bool $refresh = false ): array {
		if ( ! Settings::thumbnails() ) {
			return array(
				'code'    => 1,
				'message' => 'Local thumbnails are off. Turn them on in Settings → Click-to-Load Embeds.',
				'lines'   => array(),
			);
		}
		if ( $refresh && 'running' === Backfill::status()['status'] ) {
			return array(
				'code'    => 1,
				'message' => 'A thumbnail run is already going. Run --refresh again when it has finished.',
				'lines'   => array(),
			);
		}
		Backfill::start( $refresh ); // False when a run is already going: this process carries it on.
		wp_clear_scheduled_hook( Backfill::HOOK );
		$json  = 'json' === $format;
		$state = Backfill::status();
		while ( 'running' === $state['status'] ) {
			Backfill::batch( false );
			$after = Backfill::status();
			if ( $after['done'] === $state['done'] && 'running' === $after['status'] ) {
				sleep( 1 ); // A cron batch holds the lock; it lasts 60 seconds at most.
			} elseif ( ! $json ) {
				$log( sprintf( 'Checked %d of %d posts', $after['done'], $after['total'] ) );
			}
			$state = $after;
		}
		return self::summary( Backfill::status(), $json );
	}

	/**
	 * The final message: the counts and the failures by cause, or the state as JSON.
	 *
	 * @param array{status: string, cursor: int, done: int, total: int, fetched: int, failed: int, causes: array<string, int>, started_at: int, finished_at: ?int, refresh: bool, videos: int, kept: int} $state The run.
	 * @param bool                                                                                                                                                                                        $json  Whether to print JSON.
	 * @return array{code: int, message: string, lines: list<string>}
	 */
	private static function summary( array $state, bool $json ): array {
		if ( $json ) {
			return array(
				'code'    => 0,
				'message' => '',
				'lines'   => array( (string) wp_json_encode( $state ) ),
			);
		}
		if ( $state['refresh'] && 0 === $state['videos'] ) {
			return array(
				'code'    => 0,
				'message' => '0 videos.',
				'lines'   => array(),
			);
		}
		$lines = array();
		foreach ( $state['causes'] as $cause => $count ) {
			$lines[] = sprintf( '  %s: %d', $cause, $count );
		}
		$message = $state['refresh']
			? sprintf( 'Refreshed %d videos: %d fetched, %d kept their stored picture, %d failed.', $state['videos'], $state['fetched'], $state['kept'], $state['failed'] )
			: sprintf( 'Fetched %d thumbnails, %d failed.', $state['fetched'], $state['failed'] );
		return array(
			'code'    => 0,
			'message' => $message,
			'lines'   => $lines,
		);
	}
}
