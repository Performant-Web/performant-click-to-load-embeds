<?php
/**
 * Local thumbnails: fetched once when a post is saved, stored in uploads, looked up on render (SPEC F4).
 *
 * @package Performant\ClickToLoadEmbeds
 */

namespace Performant\ClickToLoadEmbeds;

use WP_Post;

/**
 * Fetches a saved post's new video thumbnails on the server, stores them under
 * uploads/performant-embeds/<provider>/<id>.<ext>, and records each result in the post's meta.
 * A failure is recorded, never shown to the editor and never stops the save (SPEC §8).
 */
final class Thumbnails {

	public const META = '_perfembed_thumbs';
	public const DIR  = 'performant-embeds';

	private const TIMEOUT   = 5;
	private const MAX_BYTES = MB_IN_BYTES;

	// The only hosts the server asks, per provider (SPEC §10); anything else is refused without a request.
	private const HOSTS = array(
		'youtube' => array( 'i.ytimg.com' ),
		'vimeo'   => array( 'vimeo.com', 'i.vimeocdn.com' ),
	);

	private const TYPES = array(
		'image/jpeg' => 'jpg',
		'image/png'  => 'png',
		'image/webp' => 'webp',
	);

	/**
	 * Adds the save hook.
	 */
	public static function register(): void {
		add_action( 'wp_after_insert_post', array( self::class, 'saved' ), 10, 2 );
	}

	/**
	 * Fetches the thumbnails of the post's new videos. Nothing thrown here reaches the save.
	 *
	 * @param int   $post_id The post.
	 * @param mixed $post    The post as saved (a WP_Post; anything else is ignored).
	 */
	public static function saved( $post_id, $post ): void {
		if ( ! $post instanceof WP_Post || ! self::wanted( $post ) ) {
			return;
		}
		try {
			self::store_for( (int) $post_id, $post->post_content, false );
		} catch ( \Throwable $e ) {
			// A thumbnail is never worth a failed save; the backfill can try again.
			return;
		}
	}

	/**
	 * Fetches the post's missing thumbnails and retries its failed ones (the backfill, SPEC F6).
	 *
	 * With $refresh every video is fetched again, and a stored picture survives a failed fetch (SPEC F10).
	 *
	 * @param WP_Post $post    A published post.
	 * @param bool    $refresh Whether to fetch every video again.
	 * @param int     $since   The run's start: in a refresh, a file modified at or after it is reused.
	 * @return array<string, array{file: string, status: string, cause: string, at: int, kept?: bool}> The entries written, by provider:id; kept is set when a failed fetch left the stored picture.
	 */
	public static function backfill( WP_Post $post, bool $refresh = false, int $since = 0 ): array {
		return self::wanted( $post ) ? self::store_for( $post->ID, $post->post_content, true, $refresh ? max( 1, $since ) : null ) : array();
	}

	/**
	 * The local URL of a stored thumbnail, or null. Reads the post's meta, which the query has already loaded.
	 *
	 * @param int    $post_id  The post.
	 * @param string $provider Provider slug.
	 * @param string $id       Video id.
	 */
	public static function url( int $post_id, string $provider, string $id ): ?string {
		$meta  = get_post_meta( $post_id, self::META, true );
		$entry = is_array( $meta ) ? ( $meta[ $provider . ':' . $id ] ?? null ) : null;
		if ( ! is_array( $entry ) || 'ok' !== ( $entry['status'] ?? '' ) || ! is_string( $entry['file'] ?? null ) || '' === $entry['file'] ) {
			return null;
		}
		$upload = wp_upload_dir( null, false );
		if ( ! file_exists( $upload['basedir'] . '/' . self::DIR . '/' . $entry['file'] ) ) {
			return null;
		}
		return $upload['baseurl'] . '/' . self::DIR . '/' . $entry['file'];
	}

	/**
	 * Whether this save is one we fetch for: a viewable post type, not an autosave or revision, thumbnails on.
	 *
	 * @param WP_Post $post The post.
	 */
	private static function wanted( WP_Post $post ): bool {
		return Settings::thumbnails()
			&& is_post_type_viewable( $post->post_type )
			&& 'auto-draft' !== $post->post_status
			&& ! wp_is_post_revision( $post )
			&& ! wp_is_post_autosave( $post );
	}

	/**
	 * Fetches and records each new video in the content.
	 *
	 * @param int    $post_id The post.
	 * @param string $content Its stored content.
	 * @param bool   $retry   Whether failed entries are fetched again (the backfill only, not every save).
	 * @param ?int   $since   Null normally; in a refresh the run's start, and every video is fetched again.
	 * @return array<string, array{file: string, status: string, cause: string, at: int, kept?: bool}> The entries written.
	 */
	private static function store_for( int $post_id, string $content, bool $retry, ?int $since = null ): array {
		$meta    = get_post_meta( $post_id, self::META, true );
		$meta    = is_array( $meta ) ? $meta : array();
		$written = array();
		foreach ( self::videos( $content ) as $key => $match ) {
			$status = is_array( $meta[ $key ] ?? null ) ? ( $meta[ $key ]['status'] ?? '' ) : null;
			if ( null === $since && null !== $status && ! ( $retry && 'failed' === $status ) ) {
				continue;
			}
			$written[ $key ] = null === $since ? self::store( $match ) : self::refresh( $match, $since );
		}
		if ( array() !== $written ) {
			$stored = array_map(
				static function ( array $entry ): array {
					unset( $entry['kept'] );
					return $entry;
				},
				$written
			);
			update_post_meta( $post_id, self::META, array_merge( $meta, $stored ) );
		}
		return $written;
	}

	/**
	 * The videos with a thumbnail source in stored content, keyed provider:id. Reads the content without rendering it:
	 * iframes, lines holding only a URL (WordPress auto-embeds those) and each embed block's url.
	 *
	 * @param string $content Post content.
	 * @return array<string, array{provider: string, kind: string, id: string, start: int, list: ?string, hash: ?string, src: string}>
	 */
	private static function videos( string $content ): array {
		$matches = array_column( Detector::find( $content ), 'match' );
		preg_match_all( '|^\s*(https?://[^\s<>"]+)\s*$|im', $content, $lines );
		foreach ( array_merge( $lines[1], self::block_urls( parse_blocks( $content ) ) ) as $url ) {
			$matches[] = Providers::match( trim( $url ) );
		}

		$providers = Providers::all();
		$videos    = array();
		foreach ( array_filter( $matches ) as $match ) {
			$provider = $providers[ $match['provider'] ] ?? null;
			$id       = self::safe_id( $match['id'] );
			if ( null !== $provider && '' !== $id && null !== $provider->thumbnail_source( $match ) ) {
				$videos[ $match['provider'] . ':' . $id ] = $match;
			}
		}
		return $videos;
	}

	/**
	 * The url attribute of every core/embed block, inner blocks too.
	 *
	 * @param array<mixed> $blocks Parsed blocks.
	 * @return list<string>
	 */
	private static function block_urls( array $blocks ): array {
		$urls = array();
		foreach ( $blocks as $block ) {
			if ( ! is_array( $block ) ) {
				continue;
			}
			if ( 'core/embed' === ( $block['blockName'] ?? '' ) && is_string( $block['attrs']['url'] ?? null ) ) {
				$urls[] = $block['attrs']['url'];
			}
			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				$urls = array_merge( $urls, self::block_urls( $block['innerBlocks'] ) );
			}
		}
		return $urls;
	}

	/**
	 * Reuses a stored file or fetches one, and returns the meta entry.
	 *
	 * @param array{provider: string, kind: string, id: string, start: int, list: ?string, hash: ?string, src: string} $video A video.
	 * @param bool                                                                                                     $force Fetch even when a file is stored (a refresh).
	 * @return array{file: string, status: string, cause: string, at: int}
	 */
	private static function store( array $video, bool $force = false ): array {
		$slug   = $video['provider'];
		$id     = self::safe_id( $video['id'] );
		$stored = self::stored_file( $slug, $id );
		if ( null !== $stored && ! $force ) {
			return self::entry( $stored, '' );
		}

		$deadline = microtime( true ) + self::TIMEOUT;
		$source   = (string) Providers::all()[ $slug ]->thumbnail_source( $video );
		if ( 'vimeo' === $slug ) {
			$source = self::vimeo_image( $source, $deadline );
			if ( ! str_starts_with( $source, 'https://' ) ) {
				return self::entry( '', $source );
			}
		}
		$entry = self::entry( '', 'http_error' );
		// With HD the largest picture comes first; any failure falls back to the standard one (SPEC F10).
		foreach ( ThumbnailQuality::sources( $slug, $source ) as $address ) {
			$body  = self::get( $slug, $address, $deadline );
			$entry = is_array( $body ) ? self::entry( '', $body['cause'] ) : self::write( $slug, $id, $body );
			if ( 'ok' === $entry['status'] ) {
				break;
			}
		}
		return $entry;
	}

	/**
	 * Fetches a video again at the current quality. A file stored during this run is reused (one fetch per
	 * video per run); a failed fetch keeps the stored picture, and one with none stays failed (SPEC F10).
	 *
	 * @param array{provider: string, kind: string, id: string, start: int, list: ?string, hash: ?string, src: string} $video A video.
	 * @param int                                                                                                      $since The run's start.
	 * @return array{file: string, status: string, cause: string, at: int, kept?: bool}
	 */
	private static function refresh( array $video, int $since ): array {
		$slug   = $video['provider'];
		$id     = self::safe_id( $video['id'] );
		$stored = self::stored_file( $slug, $id );
		if ( null !== $stored ) {
			clearstatcache( true, self::dir() . '/' . $stored ); // A file written by an earlier post of this run.
		}
		if ( null !== $stored && (int) filemtime( self::dir() . '/' . $stored ) >= $since ) {
			return self::entry( $stored, '' );
		}
		$fetched = self::store( $video, true );
		$entry   = ThumbnailQuality::keep( $stored, $fetched );
		if ( 'ok' !== $fetched['status'] && 'ok' === $entry['status'] ) {
			$entry['kept'] = true;
		}
		if ( 'ok' === $fetched['status'] && null !== $stored && $stored !== $fetched['file'] ) {
			wp_delete_file( self::dir() . '/' . $stored ); // The picture's type changed: one file per video remains.
		}
		return $entry;
	}

	/**
	 * The stored file for a video, as provider/id.ext, or null.
	 *
	 * @param string $slug Provider slug.
	 * @param string $id   Safe video id.
	 */
	private static function stored_file( string $slug, string $id ): ?string {
		foreach ( self::TYPES as $ext ) {
			if ( file_exists( self::dir() . "/{$slug}/{$id}.{$ext}" ) ) {
				return "{$slug}/{$id}.{$ext}";
			}
		}
		return null;
	}

	/**
	 * The thumbnail address from Vimeo's oEmbed answer, or a failure cause.
	 *
	 * @param string $oembed   The oEmbed address.
	 * @param float  $deadline When the shared 5 seconds run out.
	 */
	private static function vimeo_image( string $oembed, float $deadline ): string {
		$body = self::get( 'vimeo', $oembed, $deadline );
		if ( is_array( $body ) ) {
			return $body['cause'];
		}
		$data = json_decode( $body, true );
		$url  = is_array( $data ) && is_string( $data['thumbnail_url'] ?? null ) ? $data['thumbnail_url'] : '';
		return self::allowed( 'vimeo', $url ) ? $url : 'host_refused';
	}

	/**
	 * The body of a GET to an allowed host, or the failure cause.
	 *
	 * @param string $slug     Provider slug.
	 * @param string $url      Address.
	 * @param float  $deadline When the time runs out.
	 * @return string|array{cause: string}
	 */
	private static function get( string $slug, string $url, float $deadline ) {
		if ( ! self::allowed( $slug, $url ) ) {
			return array( 'cause' => 'host_refused' );
		}
		$timeout = $deadline - microtime( true );
		if ( $timeout <= 0 ) {
			return array( 'cause' => 'timeout' );
		}
		$response = wp_safe_remote_get(
			$url,
			array(
				'timeout'             => $timeout,
				'redirection'         => 2,
				// One byte over the cap, so a body that was cut off can be told from one that fits.
				'limit_response_size' => self::MAX_BYTES + 1,
			)
		);
		if ( is_wp_error( $response ) ) {
			$timed_out = false !== stripos( $response->get_error_message(), 'timed out' );
			return array( 'cause' => $timed_out ? 'timeout' : 'http_error' );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code ) {
			return array( 'cause' => 'http_' . $code );
		}
		$body = wp_remote_retrieve_body( $response );
		return strlen( $body ) > self::MAX_BYTES ? array( 'cause' => 'too_large' ) : $body;
	}

	/**
	 * Whether a URL is https on one of the provider's hosts.
	 *
	 * @param string $slug Provider slug.
	 * @param string $url  Address.
	 */
	private static function allowed( string $slug, string $url ): bool {
		$parts = wp_parse_url( $url );
		return is_array( $parts ) && 'https' === ( $parts['scheme'] ?? '' )
			&& in_array( strtolower( $parts['host'] ?? '' ), self::HOSTS[ $slug ] ?? array(), true );
	}

	/**
	 * Checks the body is a JPEG, PNG or WebP and stores it under a name we choose.
	 *
	 * @param string $slug Provider slug.
	 * @param string $id   Safe video id.
	 * @param string $body The image bytes.
	 * @return array{file: string, status: string, cause: string, at: int}
	 */
	private static function write( string $slug, string $id, string $body ): array {
		$temp = wp_tempnam( $slug . '-' . $id );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- a temp file in our own request; WP_Filesystem may need credentials on save.
		if ( '' === $temp || false === file_put_contents( $temp, $body ) ) {
			return self::entry( '', 'write_failed' );
		}
		$ext = self::TYPES[ (string) wp_get_image_mime( $temp ) ] ?? null;
		if ( null === $ext ) {
			wp_delete_file( $temp );
			return self::entry( '', 'not_image' );
		}
		$dir = self::dir() . '/' . $slug;
		self::make_dir( $dir );
		// Moving our own temp file into uploads; a failed move is recorded as write_failed, never shown.
		if ( ! is_dir( $dir ) || ! @rename( $temp, "{$dir}/{$id}.{$ext}" ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename, WordPress.PHP.NoSilencedErrors.Discouraged
			wp_delete_file( $temp );
			return self::entry( '', 'write_failed' );
		}
		return self::entry( "{$slug}/{$id}.{$ext}", '' );
	}

	/**
	 * Creates a directory, and an empty index.php in it and in our top directory.
	 *
	 * @param string $dir The provider's directory.
	 */
	private static function make_dir( string $dir ): void {
		wp_mkdir_p( $dir );
		foreach ( array( self::dir(), $dir ) as $path ) {
			if ( is_dir( $path ) && ! file_exists( $path . '/index.php' ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- an empty index.php, as core puts in uploads.
				file_put_contents( $path . '/index.php', "<?php\n// Silence is golden.\n" );
			}
		}
	}

	/**
	 * A meta entry: ok with a file, or failed with a cause.
	 *
	 * @param string $file  The file under our directory, or ''.
	 * @param string $cause The failure cause, or '' when it worked.
	 * @return array{file: string, status: string, cause: string, at: int}
	 */
	private static function entry( string $file, string $cause ): array {
		return array(
			'file'   => $file,
			'status' => '' === $cause ? 'ok' : 'failed',
			'cause'  => $cause,
			'at'     => time(),
		);
	}

	/**
	 * The id with anything but letters, digits, _ and - removed, for a file name.
	 *
	 * @param string $id A provider's id.
	 */
	private static function safe_id( string $id ): string {
		return (string) preg_replace( '/[^A-Za-z0-9_-]/', '', $id );
	}

	/**
	 * Our directory in uploads.
	 */
	private static function dir(): string {
		return wp_upload_dir( null, false )['basedir'] . '/' . self::DIR;
	}
}
