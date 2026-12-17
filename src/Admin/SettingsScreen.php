<?php
/**
 * Settings → Click-to-Load Embeds: the one admin screen (SPEC F6, F7, Decision 5).
 *
 * @package Performant\ClickToLoadEmbeds
 */

namespace Performant\ClickToLoadEmbeds\Admin;

use Performant\ClickToLoadEmbeds\Backfill;
use Performant\ClickToLoadEmbeds\Settings;
use Performant\ClickToLoadEmbeds\Thumbnails;

/**
 * The settings form (Settings API, options.php) and the "Fetch missing thumbnails" form (admin-post.php).
 * A page reload shows the backfill's progress, so the screen loads no script of its own.
 */
final class SettingsScreen {

	public const SLUG   = 'performant-click-to-load-embeds';
	public const ACTION = 'perfembed_backfill';

	// The guide behind every "Learn more" link on the screen; the website publishes it before release.
	public const GUIDE = 'https://performantweb.com/guides/click-to-load-embeds-thumbnails';

	private const CAPABILITY = 'manage_options';

	/**
	 * Adds the menu entry, the setting and the backfill action.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'add_page' ) );
		add_action( 'admin_init', array( Settings::class, 'register' ) );
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle_backfill' ) );
	}

	/**
	 * Adds Settings → Click-to-Load Embeds.
	 */
	public static function add_page(): void {
		add_options_page(
			__( 'Click-to-Load Embeds', 'performant-click-to-load-embeds' ),
			__( 'Click-to-Load Embeds', 'performant-click-to-load-embeds' ),
			self::CAPABILITY,
			self::SLUG,
			array( self::class, 'render' )
		);
	}

	/**
	 * The screen's URL.
	 */
	public static function url(): string {
		return admin_url( 'options-general.php?page=' . self::SLUG );
	}

	/**
	 * Starts or cancels the backfill, then goes back to the screen.
	 */
	public static function handle_backfill(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'performant-click-to-load-embeds' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );

		if ( ! empty( $_POST['cancel'] ) ) {
			Backfill::cancel();
		} else {
			Backfill::start();
		}
		wp_safe_redirect( self::url() );
		exit;
	}

	/**
	 * The screen.
	 */
	public static function render(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}
		$settings = Settings::get();
		echo '<div class="wrap"><h1>' . esc_html__( 'Click-to-Load Embeds', 'performant-click-to-load-embeds' ) . '</h1>';
		echo '<form method="post" action="' . esc_url( admin_url( 'options.php' ) ) . '">';
		settings_fields( 'perfembed' );
		echo '<table class="form-table" role="presentation"><tbody>';
		self::providers_row( $settings );
		self::thumbnails_row( $settings );
		self::notice_row( $settings );
		echo '</tbody></table>';
		submit_button();
		echo '</form>';
		self::status_section( $settings['thumbnails'] );
		self::backfill_section( $settings['thumbnails'] );
		echo '</div>';
	}

	/**
	 * The Providers fieldset.
	 *
	 * @param array{youtube: bool, vimeo: bool, maps: bool, thumbnails: bool, notice: string} $settings The settings.
	 */
	private static function providers_row( array $settings ): void {
		$label = __( 'Providers', 'performant-click-to-load-embeds' );
		echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td><fieldset><legend class="screen-reader-text">' . esc_html( $label ) . '</legend>';
		$names = array(
			'youtube' => 'YouTube',
			'vimeo'   => 'Vimeo',
			'maps'    => 'Google Maps',
		);
		foreach ( $names as $key => $name ) {
			self::checkbox( $key, $name, $settings[ $key ] );
			echo '<br>';
		}
		echo '</fieldset></td></tr>';
	}

	/**
	 * The Local thumbnails checkbox.
	 *
	 * @param array{youtube: bool, vimeo: bool, maps: bool, thumbnails: bool, notice: string} $settings The settings.
	 */
	private static function thumbnails_row( array $settings ): void {
		$label = __( 'Local thumbnails', 'performant-click-to-load-embeds' );
		echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>';
		self::checkbox( 'thumbnails', $label, $settings['thumbnails'], 'perfembed-thumbnails-help' );
		echo '<p class="description" id="perfembed-thumbnails-help">' . esc_html__( "Saves each video's picture on your site when you save a post, so visitors' browsers don't contact YouTube or Vimeo before they click.", 'performant-click-to-load-embeds' ) . '</p>';
		echo '</td></tr>';
	}

	/**
	 * The line of text input.
	 *
	 * @param array{youtube: bool, vimeo: bool, maps: bool, thumbnails: bool, notice: string} $settings The settings.
	 */
	private static function notice_row( array $settings ): void {
		$id = 'perfembed-notice';
		// translators: %s stays as it is in this help text: it names the placeholder that is replaced by the provider's name.
		$help = __( '%s is replaced by YouTube, Vimeo or Google Maps.', 'performant-click-to-load-embeds' );
		// translators: %s stays as it is: it is replaced by the provider's name, e.g. YouTube.
		$default = __( 'Loads content from %s.', 'performant-click-to-load-embeds' );
		printf(
			'<tr><th scope="row"><label for="%1$s">%2$s</label></th><td><input type="text" class="regular-text" id="%1$s" name="%3$s[notice]" value="%4$s" placeholder="%5$s" maxlength="%6$d" aria-describedby="%1$s-help"><p class="description" id="%1$s-help">%7$s</p></td></tr>',
			esc_attr( $id ),
			esc_html__( 'Text under the placeholder', 'performant-click-to-load-embeds' ),
			esc_attr( Settings::OPTION ),
			esc_attr( $settings['notice'] ),
			esc_attr( $default ),
			(int) Settings::NOTICE_MAX_LENGTH,
			esc_html( $help )
		);
	}

	/**
	 * One checkbox in the settings option.
	 *
	 * @param string $key         The switch.
	 * @param string $label       Its label.
	 * @param bool   $checked     Whether it is on.
	 * @param string $describedby The id of its help text, if any.
	 */
	private static function checkbox( string $key, string $label, bool $checked, string $describedby = '' ): void {
		printf(
			'<label><input type="checkbox" name="%1$s[%2$s]" value="1"%3$s%4$s> %5$s</label>',
			esc_attr( Settings::OPTION ),
			esc_attr( $key ),
			checked( $checked, true, false ),
			'' === $describedby ? '' : ' aria-describedby="' . esc_attr( $describedby ) . '"',
			esc_html( $label )
		);
	}

	/**
	 * The Status section: thumbnails stored, and those that failed by cause, each with its fix (SPEC F8).
	 *
	 * @param bool $thumbnails Whether local thumbnails are on.
	 */
	private static function status_section( bool $thumbnails ): void {
		echo '<h2>' . esc_html__( 'Status', 'performant-click-to-load-embeds' ) . '</h2>';
		if ( ! $thumbnails ) {
			echo '<p>' . esc_html__( 'Local thumbnails are off.', 'performant-click-to-load-embeds' ) . '</p>';
			return;
		}
		$summary = Thumbnails::summary();
		if ( 0 === $summary['stored'] + $summary['failed'] ) {
			echo '<p>' . esc_html__( 'No thumbnails yet.', 'performant-click-to-load-embeds' ) . '</p>';
			return;
		}
		// translators: %d: the number of thumbnails stored on the site.
		echo '<p>' . esc_html( sprintf( __( 'Thumbnails stored: %d', 'performant-click-to-load-embeds' ), $summary['stored'] ) ) . '</p>';
		if ( 0 === $summary['failed'] ) {
			return;
		}
		// translators: %d: the number of thumbnails that could not be fetched.
		echo '<p>' . esc_html( sprintf( __( 'Thumbnails that could not be fetched: %d', 'performant-click-to-load-embeds' ), $summary['failed'] ) ) . '</p>';
		echo '<table class="widefat striped"><thead><tr>';
		echo '<th scope="col">' . esc_html__( 'Cause', 'performant-click-to-load-embeds' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Thumbnails', 'performant-click-to-load-embeds' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Fix', 'performant-click-to-load-embeds' ) . '</th>';
		echo '</tr></thead><tbody>';
		foreach ( $summary['causes'] as $cause => $count ) {
			list( $why, $fix ) = self::cause_words( (string) $cause );
			printf(
				'<tr><td>%1$s</td><td>%2$d</td><td>%3$s <a href="%4$s" aria-label="%5$s">%6$s</a></td></tr>',
				esc_html( $why ),
				(int) $count,
				esc_html( $fix ),
				esc_url( self::GUIDE ),
				esc_attr__( 'Learn more: thumbnails that could not be fetched', 'performant-click-to-load-embeds' ),
				esc_html__( 'Learn more', 'performant-click-to-load-embeds' )
			);
		}
		echo '</tbody></table>';
	}

	/**
	 * A failure cause in plain words, and its fix ('' when there is none).
	 *
	 * @param string $cause A cause recorded by Thumbnails.
	 * @return array{0: string, 1: string}
	 */
	private static function cause_words( string $cause ): array {
		$later   = __( 'Try Fetch missing thumbnails again later.', 'performant-click-to-load-embeds' );
		$nothing = __( 'Nothing to do: the placeholder shows the title without a picture.', 'performant-click-to-load-embeds' );
		$known   = array(
			'http_404'     => array( __( "The provider says the video doesn't exist or isn't public.", 'performant-click-to-load-embeds' ), __( 'Make the video public, then click Fetch missing thumbnails.', 'performant-click-to-load-embeds' ) ),
			'timeout'      => array( __( "The provider didn't answer within 5 seconds.", 'performant-click-to-load-embeds' ), $later ),
			'too_large'    => array( __( 'The picture was larger than 1 MB.', 'performant-click-to-load-embeds' ), $nothing ),
			'not_image'    => array( __( "The provider sent something that isn't a picture.", 'performant-click-to-load-embeds' ), $later ),
			'host_refused' => array( __( "The picture's address wasn't on the provider's image host, so it wasn't fetched.", 'performant-click-to-load-embeds' ), $nothing ),
			'write_failed' => array( __( "The picture couldn't be saved in wp-content/uploads/performant-embeds/.", 'performant-click-to-load-embeds' ), __( 'Make sure WordPress can write to the uploads folder, then click Fetch missing thumbnails.', 'performant-click-to-load-embeds' ) ),
		);
		if ( isset( $known[ $cause ] ) ) {
			return $known[ $cause ];
		}
		if ( preg_match( '/^http_(\d+)$/', $cause, $code ) ) {
			// translators: %s: an HTTP status code, e.g. 503.
			return array( sprintf( __( 'The provider answered with HTTP %s.', 'performant-click-to-load-embeds' ), $code[1] ), $later );
		}
		// translators: %s: the cause as recorded, e.g. http_error.
		return array( sprintf( __( 'Unknown cause: %s.', 'performant-click-to-load-embeds' ), $cause ), '' );
	}

	/**
	 * The Fetch missing thumbnails section: the job's state and its button.
	 *
	 * @param bool $thumbnails Whether local thumbnails are on.
	 */
	private static function backfill_section( bool $thumbnails ): void {
		$state   = Backfill::status();
		$running = 'running' === $state['status'];
		echo '<h2>' . esc_html__( 'Fetch missing thumbnails', 'performant-click-to-load-embeds' ) . '</h2>';
		echo '<p>' . esc_html__( 'Goes through your published posts and fetches the thumbnails that are missing or failed before.', 'performant-click-to-load-embeds' ) . '</p>';
		$line = self::status_line( $state );
		if ( '' !== $line ) {
			echo '<p id="perfembed-backfill-status">' . esc_html( $line ) . '</p>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">';
		wp_nonce_field( self::ACTION );
		if ( $running ) {
			echo '<input type="hidden" name="cancel" value="1">';
			submit_button( __( 'Cancel', 'performant-click-to-load-embeds' ), 'secondary', 'submit', false );
		} elseif ( $thumbnails ) {
			submit_button( __( 'Fetch missing thumbnails', 'performant-click-to-load-embeds' ), 'secondary', 'submit', false );
		} else {
			submit_button( __( 'Fetch missing thumbnails', 'performant-click-to-load-embeds' ), 'secondary', 'submit', false, array( 'disabled' => 'disabled' ) );
			echo '<p class="description">' . esc_html__( 'Turn on local thumbnails first.', 'performant-click-to-load-embeds' ) . '</p>';
		}
		echo '</form>';
	}

	/**
	 * The job's state in words, or '' before any run.
	 *
	 * @param array{status: string, cursor: int, done: int, total: int, fetched: int, failed: int, causes: array<string, int>, started_at: int, finished_at: ?int} $state The run.
	 */
	public static function status_line( array $state ): string {
		if ( 'running' === $state['status'] ) {
			// translators: 1: posts checked so far, 2: posts in all.
			return sprintf( __( 'Checking posts: %1$d of %2$d', 'performant-click-to-load-embeds' ), $state['done'], $state['total'] );
		}
		if ( null === $state['finished_at'] ) {
			return '';
		}
		$date = wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $state['finished_at'] );
		if ( 'cancelled' === $state['status'] ) {
			// translators: 1: posts checked, 2: posts in all, 3: the date.
			return sprintf( __( 'Cancelled: %1$d of %2$d posts checked, on %3$s', 'performant-click-to-load-embeds' ), $state['done'], $state['total'], (string) $date );
		}
		// translators: 1: thumbnails fetched, 2: thumbnails that failed, 3: the date.
		return sprintf( __( 'Done: %1$d fetched, %2$d failed, on %3$s', 'performant-click-to-load-embeds' ), $state['fetched'], $state['failed'], (string) $date );
	}
}
