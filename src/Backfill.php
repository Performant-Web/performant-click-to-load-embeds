<?php
/**
 * The backfill: fetches missing and failed thumbnails for published posts, in batches (SPEC F6, §8).
 *
 * @package Performant\ClickToLoadEmbeds
 */

namespace Performant\ClickToLoadEmbeds;

/**
 * Goes through published posts of public post types in ID order, 20 posts or 20 seconds per batch,
 * one WP-Cron single event after another until done. The state is one option; a transient lock keeps
 * two batches from running at once (CORE C5: batches, time limit, progress, cancel, lock).
 */
final class Backfill {

	public const OPTION = 'perfembed_backfill';
	public const HOOK   = 'perfembed_backfill_batch';
	public const LOCK   = 'perfembed_backfill_lock';

	private const LOCK_TTL   = 60;
	private const BATCH_SIZE = 20;
	private const BATCH_TIME = 20;

	/**
	 * The time source, replaceable in tests; null means time().
	 *
	 * @var callable|null
	 */
	private static $clock = null;

	/**
	 * Adds the batch hook.
	 */
	public static function register(): void {
		add_action( self::HOOK, array( self::class, 'batch' ) );
	}

	/**
	 * Starts a run and schedules its first batch.
	 *
	 * @param bool $refresh Whether every video's thumbnail is fetched again, not only the missing ones (SPEC F10).
	 * @return bool False when a run is going or local thumbnails are off.
	 */
	public static function start( bool $refresh = false ): bool {
		if ( ! Settings::thumbnails() || 'running' === self::status()['status'] ) {
			return false;
		}
		$state                = self::idle();
		$state['status']      = 'running';
		$state['total']       = self::count();
		$state['started_at']  = self::now();
		$state['finished_at'] = null;
		$state['refresh']     = $refresh;
		self::save( $state );
		self::schedule();
		return true;
	}

	/**
	 * Stops the run: the next batch does nothing and the scheduled one is removed.
	 */
	public static function cancel(): void {
		$state = self::status();
		if ( 'running' === $state['status'] ) {
			$state['status']      = 'cancelled';
			$state['finished_at'] = self::now();
			self::save( $state );
		}
		wp_clear_scheduled_hook( self::HOOK );
	}

	/**
	 * The run's state, read fresh from the database.
	 *
	 * @phpstan-impure
	 * @return array{status: string, cursor: int, done: int, total: int, fetched: int, failed: int, causes: array<string, int>, started_at: int, finished_at: ?int, refresh: bool, videos: int, kept: int}
	 */
	public static function status(): array {
		wp_cache_delete( self::OPTION, 'options' ); // Another process (cron, CLI, the screen) may have changed it.
		$stored = get_option( self::OPTION, array() );
		return array_merge( self::idle(), is_array( $stored ) ? array_intersect_key( $stored, self::idle() ) : array() );
	}

	/**
	 * Runs one batch, then schedules the next one or marks the run done.
	 *
	 * @param bool $schedule_next Whether to schedule the next batch with WP-Cron (the CLI runs them itself).
	 */
	public static function batch( bool $schedule_next = true ): void {
		if ( 'running' !== self::status()['status'] || false !== get_transient( self::LOCK ) ) {
			return;
		}
		set_transient( self::LOCK, 1, self::LOCK_TTL );
		try {
			$state = self::run( self::status() );
			if ( 'running' !== self::status()['status'] ) {
				return; // Cancelled while this batch ran: keep the cancel.
			}
			self::save( $state );
			if ( 'running' !== $state['status'] ) {
				wp_clear_scheduled_hook( self::HOOK );
			} elseif ( $schedule_next ) {
				self::schedule();
			}
		} finally {
			delete_transient( self::LOCK );
		}
	}

	/**
	 * Replaces the time source (tests); null restores time().
	 *
	 * @param callable|null $clock Returns the current Unix time.
	 */
	public static function use_clock( ?callable $clock ): void {
		self::$clock = $clock;
	}

	/**
	 * Goes through the next posts after the cursor until 20 are done or 20 seconds have passed.
	 *
	 * @param array{status: string, cursor: int, done: int, total: int, fetched: int, failed: int, causes: array<string, int>, started_at: int, finished_at: ?int, refresh: bool, videos: int, kept: int} $state The run.
	 * @return array{status: string, cursor: int, done: int, total: int, fetched: int, failed: int, causes: array<string, int>, started_at: int, finished_at: ?int, refresh: bool, videos: int, kept: int}
	 */
	private static function run( array $state ): array {
		$began = self::now();
		$ids   = self::next_ids( $state['cursor'] );
		$timed = false;
		foreach ( $ids as $id ) {
			$post = get_post( $id );
			if ( null !== $post ) {
				$state = self::tally( $state, Thumbnails::backfill( $post, $state['refresh'], $state['started_at'] ) );
			}
			$state['cursor'] = $id;
			++$state['done'];
			if ( self::now() - $began >= self::BATCH_TIME ) {
				$timed = end( $ids ) !== $id;
				break;
			}
		}
		if ( ! $timed && count( $ids ) < self::BATCH_SIZE ) {
			$state['status']      = 'done';
			$state['finished_at'] = self::now();
		}
		return $state;
	}

	/**
	 * Adds a post's results to the run's counts.
	 *
	 * @param array{status: string, cursor: int, done: int, total: int, fetched: int, failed: int, causes: array<string, int>, started_at: int, finished_at: ?int, refresh: bool, videos: int, kept: int} $state   The run.
	 * @param array<string, array{file: string, status: string, cause: string, at: int, kept?: bool}>                                                                                                     $entries The entries written.
	 * @return array{status: string, cursor: int, done: int, total: int, fetched: int, failed: int, causes: array<string, int>, started_at: int, finished_at: ?int, refresh: bool, videos: int, kept: int}
	 */
	private static function tally( array $state, array $entries ): array {
		foreach ( $entries as $entry ) {
			++$state['videos'];
			if ( ! empty( $entry['kept'] ) ) {
				++$state['kept'];
				continue;
			}
			if ( 'ok' === $entry['status'] ) {
				++$state['fetched'];
				continue;
			}
			++$state['failed'];
			$state['causes'][ $entry['cause'] ] = ( $state['causes'][ $entry['cause'] ] ?? 0 ) + 1;
		}
		return $state;
	}

	/**
	 * The next IDs of published posts of public post types after the cursor, ascending.
	 *
	 * @param int $cursor The last ID done.
	 * @return list<int>
	 */
	private static function next_ids( int $cursor ): array {
		global $wpdb;
		$types = self::types();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a keyset page (ID > cursor) WP_Query can't express; each run reads it once.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN (" . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ') AND ID > %d ORDER BY ID ASC LIMIT %d', // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the placeholders are built for the types.
				array_merge( $types, array( $cursor, self::BATCH_SIZE ) )
			)
		);
		return array_values( array_map( 'intval', $ids ) );
	}

	/**
	 * How many posts the run will go through, counted once at the start.
	 */
	private static function count(): int {
		global $wpdb;
		$types = self::types();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- counted once per run.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN (" . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ')', // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the placeholders are built for the types.
				$types
			)
		);
	}

	/**
	 * The public post types.
	 *
	 * @return list<string>
	 */
	private static function types(): array {
		$types = array_values( get_post_types( array( 'public' => true ) ) );
		return array() === $types ? array( 'post' ) : $types;
	}

	/**
	 * Schedules the next batch now, replacing any left over.
	 */
	private static function schedule(): void {
		wp_clear_scheduled_hook( self::HOOK );
		wp_schedule_single_event( time(), self::HOOK );
	}

	/**
	 * Stores the state (autoload off: only the screen, cron and the CLI read it).
	 *
	 * @param array<string, mixed> $state The run.
	 */
	private static function save( array $state ): void {
		update_option( self::OPTION, $state, false );
	}

	/**
	 * The state before any run.
	 *
	 * @return array{status: string, cursor: int, done: int, total: int, fetched: int, failed: int, causes: array<string, int>, started_at: int, finished_at: ?int, refresh: bool, videos: int, kept: int}
	 */
	private static function idle(): array {
		return array(
			'status'      => 'idle',
			'cursor'      => 0,
			'done'        => 0,
			'total'       => 0,
			'fetched'     => 0,
			'failed'      => 0,
			'causes'      => array(),
			'started_at'  => 0,
			'finished_at' => null,
			'refresh'     => false,
			'videos'      => 0,
			'kept'        => 0,
		);
	}

	/**
	 * The current time from the clock.
	 */
	private static function now(): int {
		return null === self::$clock ? time() : (int) ( self::$clock )();
	}
}
