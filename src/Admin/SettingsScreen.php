<?php
/**
 * Settings → Click-to-Load Embeds: the one admin screen (SPEC F6, F7, Decision 5).
 *
 * @package Performant\ClickToLoadEmbeds
 */

namespace Performant\ClickToLoadEmbeds\Admin;

use Performant\ClickToLoadEmbeds\Backfill;
use Performant\ClickToLoadEmbeds\Diagnostics;
use Performant\ClickToLoadEmbeds\Settings;
use Performant\ClickToLoadEmbeds\Sizing;
use Performant\ClickToLoadEmbeds\ThumbnailSummary;

/**
 * The settings form (Settings API, options.php) and the "Fetch missing thumbnails" form (admin-post.php).
 * A page reload shows the backfill's progress; the only script is the Copy diagnostics button's, on this screen alone.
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
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
	}

	/**
	 * Enqueues the Copy diagnostics script on this screen only (design-guidance 8).
	 *
	 * @param string $hook_suffix The admin screen's hook suffix.
	 */
	public static function enqueue( string $hook_suffix ): void {
		if ( 'settings_page_' . self::SLUG !== $hook_suffix ) {
			return;
		}
		wp_enqueue_script( 'perfembed-diagnostics', plugins_url( 'assets/js/diagnostics.js', PERFEMBED_FILE ), array(), PERFEMBED_VERSION, array( 'in_footer' => true ) );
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
		self::builders_row( $settings );
		self::thumbnails_row( $settings );
		self::thumb_quality_row( $settings );
		self::notice_row( $settings );
		self::player_size_row( $settings );
		self::keep_data_row( $settings );
		echo '</tbody></table>';
		submit_button();
		echo '</form>';
		self::status_section( $settings['thumbnails'] );
		self::backfill_section( $settings['thumbnails'] );
		self::support_section();
		echo '</div>';
	}

	/**
	 * The Providers fieldset.
	 *
	 * @param array{youtube: bool, vimeo: bool, maps: bool, thumbnails: bool, keep_data: bool, notice: string} $settings The settings.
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
	 * @param array{youtube: bool, vimeo: bool, maps: bool, thumbnails: bool, keep_data: bool, notice: string} $settings The settings.
	 */
	private static function thumbnails_row( array $settings ): void {
		$label = __( 'Local thumbnails', 'performant-click-to-load-embeds' );
		echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>';
		self::checkbox( 'thumbnails', $label, $settings['thumbnails'], 'perfembed-thumbnails-help' );
		echo '<p class="description" id="perfembed-thumbnails-help">' . esc_html__( "Saves each video's picture on your site when you save a post, so visitors' browsers don't contact YouTube or Vimeo before they click.", 'performant-click-to-load-embeds' ) . '</p>';
		echo '</td></tr>';
	}

	/**
	 * The Thumbnail quality radios: Standard or HD (SPEC F10). HD fetches from the same hosts as Standard.
	 *
	 * @param array{youtube: bool, vimeo: bool, maps: bool, thumbnails: bool, keep_data: bool, notice: string, max_width: int, fallback_ratio: string, thumb_quality: string, builders: bool} $settings The settings.
	 */
	private static function thumb_quality_row( array $settings ): void {
		$legend = __( 'Thumbnail quality', 'performant-click-to-load-embeds' );
		$help   = __( 'HD asks YouTube for its largest picture of each new video when a post is saved, from the same address as Standard, and uses the standard one when there is none. Pictures already stored are kept; to fetch them again, run wp performant-embeds thumbnails --refresh. Turning local thumbnails off stops these requests.', 'performant-click-to-load-embeds' );
		$radios = array(
			'standard' => __( 'Standard', 'performant-click-to-load-embeds' ),
			'hd'       => __( 'HD', 'performant-click-to-load-embeds' ),
		);
		echo '<tr><th scope="row">' . esc_html( $legend ) . '</th><td><fieldset><legend class="screen-reader-text">' . esc_html( $legend ) . '</legend>';
		foreach ( $radios as $value => $text ) {
			printf(
				'<label><input type="radio" name="%1$s[thumb_quality]" value="%2$s"%3$s aria-describedby="perfembed-thumb-quality-help"> %4$s</label><br>',
				esc_attr( Settings::OPTION ),
				esc_attr( $value ),
				checked( $settings['thumb_quality'], $value, false ),
				esc_html( $text )
			);
		}
		echo '<p class="description" id="perfembed-thumb-quality-help">' . esc_html( $help ) . '</p></fieldset></td></tr>';
	}

	/**
	 * The Page builders checkbox: whether Elementor's video widget is replaced too (SPEC F11).
	 *
	 * @param array{youtube: bool, vimeo: bool, maps: bool, thumbnails: bool, keep_data: bool, notice: string, max_width: int, fallback_ratio: string, thumb_quality: string, builders: bool} $settings The settings.
	 */
	private static function builders_row( array $settings ): void {
		$label = __( "Replace embeds in Elementor's video widget", 'performant-click-to-load-embeds' );
		echo '<tr><th scope="row">' . esc_html__( 'Page builders', 'performant-click-to-load-embeds' ) . '</th><td>';
		self::checkbox( 'builders', $label, $settings['builders'], 'perfembed-builders-help' );
		echo '<p class="description" id="perfembed-builders-help">' . esc_html__( "Elementor's editor still shows the original embed.", 'performant-click-to-load-embeds' ) . '</p>';
		echo '</td></tr>';
	}

	/**
	 * The Keep data checkbox (SPEC §10).
	 *
	 * @param array{youtube: bool, vimeo: bool, maps: bool, thumbnails: bool, keep_data: bool, notice: string} $settings The settings.
	 */
	private static function keep_data_row( array $settings ): void {
		$label = __( 'Keep data when the plugin is deleted', 'performant-click-to-load-embeds' );
		echo '<tr><th scope="row">' . esc_html__( 'Data', 'performant-click-to-load-embeds' ) . '</th><td>';
		self::checkbox( 'keep_data', $label, $settings['keep_data'], 'perfembed-keep-data-help' );
		echo '<p class="description" id="perfembed-keep-data-help">' . esc_html__( 'Keeps the settings and the stored thumbnails if you delete the plugin. Deactivating never removes anything.', 'performant-click-to-load-embeds' ) . '</p>';
		echo '</td></tr>';
	}

	/**
	 * The line of text input.
	 *
	 * @param array{youtube: bool, vimeo: bool, maps: bool, thumbnails: bool, keep_data: bool, notice: string} $settings The settings.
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
	 * The Player size row: the maximum width and the shape for embeds that give none (SPEC F9).
	 * The server refuses a bad width (Settings::sanitize()); the browser's min and max are only a convenience.
	 *
	 * @param array{youtube: bool, vimeo: bool, maps: bool, thumbnails: bool, keep_data: bool, notice: string, max_width: int, fallback_ratio: string, thumb_quality: string, builders: bool} $settings The settings.
	 */
	private static function player_size_row( array $settings ): void {
		echo '<tr><th scope="row">' . esc_html__( 'Player size', 'performant-click-to-load-embeds' ) . '</th><td>';
		printf(
			'<p><label for="perfembed-max-width">%1$s</label> <input type="number" id="perfembed-max-width" name="%2$s[max_width]" min="%3$d" max="%4$d" step="1" class="small-text" value="%5$s" aria-describedby="perfembed-max-width-help"> %6$s</p><p class="description" id="perfembed-max-width-help">%7$s</p>',
			esc_html__( 'Maximum width', 'performant-click-to-load-embeds' ),
			esc_attr( Settings::OPTION ),
			(int) Sizing::MIN_WIDTH,
			(int) Sizing::MAX_WIDTH,
			0 === $settings['max_width'] ? '' : esc_attr( (string) $settings['max_width'] ),
			esc_html__( 'pixels', 'performant-click-to-load-embeds' ),
			esc_html__( "Leave empty to use each embed's own width. Wider embeds are narrowed; narrower ones are left as they are.", 'performant-click-to-load-embeds' )
		);
		echo '<fieldset><legend>' . esc_html__( 'Shape when the embed gives none', 'performant-click-to-load-embeds' ) . '</legend>';
		$shapes = array(
			'16:9' => __( '16:9 (widescreen)', 'performant-click-to-load-embeds' ),
			'4:3'  => __( '4:3', 'performant-click-to-load-embeds' ),
		);
		foreach ( $shapes as $value => $label ) {
			printf(
				'<label><input type="radio" name="%1$s[fallback_ratio]" value="%2$s"%3$s> %4$s</label><br>',
				esc_attr( Settings::OPTION ),
				esc_attr( $value ),
				checked( $settings['fallback_ratio'], $value, false ),
				esc_html( $label )
			);
		}
		echo '</fieldset></td></tr>';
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
		$summary = ThumbnailSummary::summary();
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
		// Underlined: in a striped row the link's colour alone doesn't set it apart from the text (WCAG 1.4.1).
		foreach ( $summary['causes'] as $cause => $count ) {
			list( $why, $fix ) = Diagnostics::cause_words( (string) $cause );
			printf(
				'<tr><td>%1$s</td><td>%2$d</td><td>%3$s <a href="%4$s" aria-label="%5$s" style="text-decoration: underline">%6$s</a></td></tr>',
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
	 * The Support section: the diagnostics block to select, and a Copy button the script reveals (CORE C8).
	 */
	private static function support_section(): void {
		echo '<h2>' . esc_html__( 'Support', 'performant-click-to-load-embeds' ) . '</h2>';
		echo '<p>' . esc_html__( 'Copy this and paste it in your support request. It holds versions and settings, nothing personal.', 'performant-click-to-load-embeds' ) . '</p>';
		echo '<p><label for="perfembed-diagnostics">' . esc_html__( 'Diagnostics', 'performant-click-to-load-embeds' ) . '</label></p>';
		echo '<textarea id="perfembed-diagnostics" class="large-text code" rows="12" readonly>' . esc_textarea( Diagnostics::text() ) . '</textarea>';
		echo '<p aria-live="polite"><button type="button" class="button" id="perfembed-copy-diagnostics" data-copied="' . esc_attr__( 'Copied', 'performant-click-to-load-embeds' ) . '" hidden>' . esc_html__( 'Copy diagnostics', 'performant-click-to-load-embeds' ) . '</button></p>';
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
