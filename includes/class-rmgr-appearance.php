<?php
defined( 'ABSPATH' ) || exit;

/**
 * Zakładka „Wygląd” (W01): edytor domyślnego wyglądu z podglądem na żywo.
 *
 * Ustawienia stąd są domyślne dla shortcode bez atrybutów oraz dla bloków i widżetów
 * z opcją „Dziedzicz z ustawień wtyczki”. Zapis idzie przez options.php (grupy display + look).
 */
class RMGR_Appearance {

	/** Klucze przywracane przyciskiem „Resetuj wygląd”. */
	const RESET_KEYS = array( 'wizard_layout', 'wizard_theme', 'default_limit', 'default_title', 'float_position', 'autoplay', 'accent', 'star', 'show_photos', 'text_only', 'min_rating', 'show_replies', 'display_name', 'show_unrated' );

	public static function init() {
		add_action( 'wp_ajax_rmgr_preview', array( __CLASS__, 'ajax_preview' ) );
		add_action( 'admin_post_rmgr_reset_look', array( __CLASS__, 'handle_reset' ) );
		add_filter( 'rmgr_admin_messages', array( __CLASS__, 'messages' ) );
	}

	public static function messages( $m ) {
		$m['look_reset'] = array( 'success', __( 'Default appearance restored. Widgets with their own settings have not changed.', 'rm-local-reviews-for-google' ) );
		return $m;
	}

	/** Podgląd: ustawienia z formularza (niezapisane) → HTML widżetu. Nic nie jest zapisywane. */
	public static function ajax_preview() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		check_ajax_referer( 'rmgr_preview' );
		$in = isset( $_POST[ RMGR_OPT_SETTINGS ] ) && is_array( $_POST[ RMGR_OPT_SETTINGS ] ) ? wp_unslash( $_POST[ RMGR_OPT_SETTINGS ] ) : array(); // phpcs:ignore -- sanityzowane niżej.
		// sanitize() oczekuje danych „jak z formularza” (sam robi wp_unslash przy tekstach) – dodaj ukośniki z powrotem.
		$preview = RMGR_Admin::sanitize( wp_slash( $in ) );
		$filter  = static function () use ( $preview ) {
			return $preview;
		};
		add_filter( 'option_' . RMGR_OPT_SETTINGS, $filter, 99 );
		$html = RMGR_Render::shortcode( array() );
		remove_filter( 'option_' . RMGR_OPT_SETTINGS, $filter, 99 );
		wp_send_json_success(
			array(
				'html'  => $html,
				'theme' => $preview['wizard_theme'],
			)
		);
	}

	public static function handle_reset() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission.', 'rm-local-reviews-for-google' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'rmgr_reset_look' );
		$s   = RMGR_Plugin::settings();
		$def = RMGR_Plugin::defaults();
		foreach ( self::RESET_KEYS as $k ) {
			$s[ $k ] = $def[ $k ];
		}
		remove_filter( 'sanitize_option_' . RMGR_OPT_SETTINGS, array( 'RMGR_Admin', 'sanitize' ) );
		update_option( RMGR_OPT_SETTINGS, $s );
		wp_safe_redirect( RMGR_App::url( 'appearance', array( 'rmgr_msg' => 'look_reset' ) ) );
		exit;
	}

	private static function radio_cards( $field, array $opts, $current, $legend, $icons = false ) {
		$name = RMGR_OPT_SETTINGS . '[' . $field . ']';
		?>
		<fieldset class="rmgr-layouts<?php echo $icons ? '' : ' rmgr-layouts--themes'; ?>">
			<legend class="screen-reader-text"><?php echo esc_html( $legend ); ?></legend>
			<?php foreach ( $opts as $k => $label ) : ?>
				<label class="rmgr-layout-card<?php echo $icons ? '' : ' rmgr-theme-card rmgr-theme-card--' . esc_attr( $k ); ?>">
					<input type="radio" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $k ); ?>" <?php checked( $current, $k ); ?>>
					<?php if ( $icons ) : ?>
						<span class="rmgr-ico rmgr-ico--<?php echo esc_attr( $k ); ?>" aria-hidden="true"><i></i><i></i><i></i></span>
					<?php else : ?>
						<span class="rmgr-swatch" aria-hidden="true"><i></i><i></i></span>
					<?php endif; ?>
					<span class="rmgr-layout-card__label"><?php echo esc_html( $label ); ?></span>
				</label>
			<?php endforeach; ?>
		</fieldset>
		<?php
	}

	private static function section( $id, $title, $open = true ) {
		printf( '<details class="rmgr-sect" id="rmgr-w-%1$s"%3$s><summary><h3>%2$s</h3></summary><div class="rmgr-sect__body">', esc_attr( $id ), esc_html( $title ), $open ? ' open' : '' );
	}

	public static function render() {
		$s     = RMGR_Plugin::settings();
		$n     = RMGR_OPT_SETTINGS;
		$place = RMGR_Plugin::data()['place'];
		$g     = RMGR_Render::globals();
		?>
		<div class="rmgr-look">
			<form method="post" action="options.php" class="rmgr-card rmgr-look__form" id="rmgr-look-form" data-rmgr-track data-preview-nonce="<?php echo esc_attr( wp_create_nonce( 'rmgr_preview' ) ); ?>">
				<?php settings_fields( 'rmgr' ); ?>
				<input type="hidden" name="<?php echo esc_attr( $n ); ?>[_group]" value="display,look">
				<input type="hidden" name="_wp_http_referer" value="<?php echo esc_attr( wp_unslash( RMGR_App::url( 'appearance' ) ) ); ?>">
				<p class="rmgr-muted rmgr-look__intro"><?php esc_html_e( 'This is the default review appearance. It is used by the shortcode without attributes and by every block and widget set to “Inherit from plugin settings”. Widgets with their own settings keep their values.', 'rm-local-reviews-for-google' ); ?></p>

				<?php self::section( 'uklad', __( 'Layout', 'rm-local-reviews-for-google' ) ); ?>
					<?php self::radio_cards( 'wizard_layout', RMGR_Integrations::layout_options(), $g['layout'], __( 'Layout', 'rm-local-reviews-for-google' ), true ); ?>
				</div></details>

				<?php self::section( 'motyw', __( 'Theme', 'rm-local-reviews-for-google' ) ); ?>
					<?php self::radio_cards( 'wizard_theme', RMGR_Integrations::theme_options(), $g['theme'], __( 'Theme', 'rm-local-reviews-for-google' ) ); ?>
				</div></details>

				<?php self::section( 'tresc', __( 'Content and filters', 'rm-local-reviews-for-google' ) ); ?>
					<p class="rmgr-field">
						<label for="rmgr-title"><?php esc_html_e( 'Heading', 'rm-local-reviews-for-google' ); ?></label>
						<input type="text" id="rmgr-title" class="regular-text" name="<?php echo esc_attr( $n ); ?>[default_title]" value="<?php echo esc_attr( $s['default_title'] ); ?>" placeholder="<?php esc_attr_e( 'Reviews on Google', 'rm-local-reviews-for-google' ); ?>" maxlength="80">
						<span class="description"><?php esc_html_e( 'Shown in the panel, quote and floating badge window.', 'rm-local-reviews-for-google' ); ?></span>
					</p>
					<p class="rmgr-field">
						<label for="rmgr-name"><?php esc_html_e( 'Name below the rating', 'rm-local-reviews-for-google' ); ?></label>
						<input type="text" id="rmgr-name" class="regular-text" name="<?php echo esc_attr( $n ); ?>[display_name]" value="<?php echo esc_attr( $s['display_name'] ); ?>" placeholder="<?php echo esc_attr( $place['name'] ?? '' ); ?>" maxlength="80">
						<span class="description"><?php esc_html_e( 'E.g. “REDMUSTANG®, Opole”. Empty = name from the Google business profile.', 'rm-local-reviews-for-google' ); ?></span>
					</p>
					<div class="rmgr-field-row">
						<p class="rmgr-field">
							<label for="rmgr-min"><?php esc_html_e( 'Minimum rating', 'rm-local-reviews-for-google' ); ?></label>
							<select id="rmgr-min" name="<?php echo esc_attr( $n ); ?>[min_rating]">
								<?php for ( $i = 5; $i >= 1; $i-- ) : ?>
									<option value="<?php echo (int) $i; ?>" <?php selected( (int) $s['min_rating'], $i ); ?>><?php echo esc_html( 1 === $i ? __( 'All', 'rm-local-reviews-for-google' ) : sprintf( /* translators: %d: minimum stars */ __( '%d★ and up', 'rm-local-reviews-for-google' ), $i ) ); ?></option>
								<?php endfor; ?>
							</select>
						</p>
						<p class="rmgr-field">
							<label for="rmgr-limit"><?php esc_html_e( 'Number of reviews', 'rm-local-reviews-for-google' ); ?></label>
							<input type="number" id="rmgr-limit" class="small-text" min="0" max="<?php echo (int) RMGR_Render::MAX_LIMIT; ?>" name="<?php echo esc_attr( $n ); ?>[default_limit]" value="<?php echo (int) $s['default_limit']; ?>">
							<span class="description"><?php esc_html_e( '0 = recommended for the layout.', 'rm-local-reviews-for-google' ); ?></span>
						</p>
					</div>
					<div class="rmgr-checks">
						<label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[text_only]" value="1" <?php checked( $s['text_only'] ); ?>> <?php esc_html_e( 'Only reviews with text', 'rm-local-reviews-for-google' ); ?></label>
						<label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[show_photos]" value="1" <?php checked( $s['show_photos'] ); ?>> <?php esc_html_e( 'Reviewer photos', 'rm-local-reviews-for-google' ); ?></label>
						<label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[show_manual]" value="1" <?php checked( $s['show_manual'] ); ?>> <?php esc_html_e( 'Manually added reviews', 'rm-local-reviews-for-google' ); ?></label>
						<label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[show_unrated]" value="1" <?php checked( $s['show_unrated'] ); ?>> <?php esc_html_e( 'Manual reviews without a rating', 'rm-local-reviews-for-google' ); ?></label>
						<label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[show_replies]" value="1" <?php checked( $s['show_replies'] ); ?>> <?php esc_html_e( 'Owner replies', 'rm-local-reviews-for-google' ); ?></label>
					</div>
				</div></details>

				<?php self::section( 'kolory', __( 'Colours', 'rm-local-reviews-for-google' ) ); ?>
					<div class="rmgr-checks">
						<label><input type="color" name="<?php echo esc_attr( $n ); ?>[accent]" value="<?php echo esc_attr( $s['accent'] ); ?>"> <?php esc_html_e( 'Accent (buttons)', 'rm-local-reviews-for-google' ); ?></label>
						<label><input type="color" name="<?php echo esc_attr( $n ); ?>[star]" value="<?php echo esc_attr( $s['star'] ); ?>"> <?php esc_html_e( 'Stars', 'rm-local-reviews-for-google' ); ?></label>
					</div>
					<p class="description" id="rmgr-contrast" aria-live="polite"></p>
				</div></details>

				<?php self::section( 'zachowanie', __( 'Behaviour', 'rm-local-reviews-for-google' ), false ); ?>
					<div class="rmgr-checks">
						<label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[autoplay]" value="1" <?php checked( $g['autoplay'] ); ?>> <?php esc_html_e( 'Auto-scroll reviews (panel, quote)', 'rm-local-reviews-for-google' ); ?></label>
					</div>
					<p class="description"><?php esc_html_e( 'Scrolling pauses on mouse hover or focus and is disabled when the visitor has turned off animations in their system.', 'rm-local-reviews-for-google' ); ?></p>
					<p class="rmgr-field">
						<label for="rmgr-pos"><?php esc_html_e( 'Floating badge', 'rm-local-reviews-for-google' ); ?></label>
						<select id="rmgr-pos" name="<?php echo esc_attr( $n ); ?>[float_position]">
							<option value="left" <?php selected( $g['position'], 'left' ); ?>><?php esc_html_e( 'Bottom left corner', 'rm-local-reviews-for-google' ); ?></option>
							<option value="right" <?php selected( $g['position'], 'right' ); ?>><?php esc_html_e( 'Bottom right corner', 'rm-local-reviews-for-google' ); ?></option>
						</select>
					</p>
					<div class="rmgr-checks">
						<label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[local_photos]" value="1" <?php checked( $s['local_photos'] ); ?>> <?php esc_html_e( 'Store reviewer photos on this server (faster loading, no requests to Google)', 'rm-local-reviews-for-google' ); ?></label>
					</div>
					<p class="description"><?php esc_html_e( 'Photos are deleted when a review disappears from Google or when the plugin cannot refresh reviews for 30 days (Google policy).', 'rm-local-reviews-for-google' ); ?></p>
				</div></details>

				<div class="rmgr-savebar">
					<?php submit_button( __( 'Save appearance', 'rm-local-reviews-for-google' ), 'primary', 'submit', false ); ?>
					<button type="submit" form="rmgr-look-reset" class="button-link rmgr-link-danger" data-rmgr-confirm-title="<?php esc_attr_e( 'Restore the default appearance?', 'rm-local-reviews-for-google' ); ?>" data-rmgr-confirm="<?php esc_attr_e( 'Layout, theme, colours and filters will return to factory settings. Reviews, the Google connection and widgets with their own settings will not change.', 'rm-local-reviews-for-google' ); ?>" data-rmgr-confirm-ok="<?php esc_attr_e( 'Reset appearance', 'rm-local-reviews-for-google' ); ?>" data-rmgr-danger><?php esc_html_e( 'Reset appearance', 'rm-local-reviews-for-google' ); ?></button>
				</div>
			</form>

			<section class="rmgr-card rmgr-look__preview" aria-labelledby="rmgr-prev-h">
				<div class="rmgr-prevhead">
					<h2 class="rmgr-card__title" id="rmgr-prev-h"><?php esc_html_e( 'Preview', 'rm-local-reviews-for-google' ); ?> <span class="rmgr-pill" id="rmgr-prev-state" hidden><?php esc_html_e( 'unsaved changes', 'rm-local-reviews-for-google' ); ?></span></h2>
					<div class="rmgr-seg" role="group" aria-label="<?php esc_attr_e( 'Preview width', 'rm-local-reviews-for-google' ); ?>">
						<button type="button" class="button is-active" aria-pressed="true" data-prev-w=""><?php esc_html_e( 'Desktop', 'rm-local-reviews-for-google' ); ?></button>
						<button type="button" class="button" aria-pressed="false" data-prev-w="390"><?php esc_html_e( 'Phone', 'rm-local-reviews-for-google' ); ?></button>
					</div>
				</div>
				<div class="rmgr-browser">
					<div class="rmgr-browser__bar" aria-hidden="true"><i></i><i></i><i></i><span><?php echo esc_html( wp_parse_url( home_url(), PHP_URL_HOST ) ); ?></span></div>
					<div class="rmgr-look__stage<?php echo 'dark' === $g['theme'] ? ' is-dark' : ''; ?>" id="rmgr-look-stage" aria-live="polite" aria-busy="false">
						<?php echo wp_kses( RMGR_Render::shortcode( array() ), RMGR_Render::allowed_html() ); ?>
					</div>
				</div>
				<p class="description"><?php esc_html_e( 'The preview shows real reviews from your business profile. The floating badge stays in place here – on your site it will sit in the corner of the screen.', 'rm-local-reviews-for-google' ); ?></p>
			</section>
		</div>
		<form id="rmgr-look-reset" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" hidden>
			<input type="hidden" name="action" value="rmgr_reset_look">
			<?php wp_nonce_field( 'rmgr_reset_look' ); ?>
		</form>
		<?php
	}
}
