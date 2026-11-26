<?php
defined( 'ABSPATH' ) || exit;

/**
 * Zbieranie opinii (Z01–Z04): link i kod QR, karta A6 do druku, przycisk na stronę,
 * prośba o opinię po zamówieniu WooCommerce (kolejka ze stanami, wstrzymanie, bez lawiny zaległości).
 * Wszyscy klienci dostają tę samą prośbę – bez filtrowania niezadowolonych (zasady Google).
 */
class RMGR_Collect {

	const SLUG       = 'rmgr-zbieranie';
	const CRON_HOOK  = 'rmgr_send_review_request'; // Stare zdarzenia (0.5.x) – jedno na zamówienie.
	const BATCH_HOOK = 'rmgr_collect_batch';
	const BATCH_SIZE = 20;   // Najwyżej tyle wiadomości na godzinę.
	const MAX_TRIES  = 3;

	/** Stany prośby zapisywane w zamówieniu (_rmgr_review_state). */
	public static function states() {
		return array(
			'scheduled'  => __( 'Scheduled', 'rm-local-reviews-for-google' ),
			'sent'       => __( 'Sent', 'rm-local-reviews-for-google' ),
			'no_consent' => __( 'No customer consent – not sent', 'rm-local-reviews-for-google' ),
			'failed'     => __( 'Sending error – will retry', 'rm-local-reviews-for-google' ),
			'failed_final' => __( 'Sending error – not sent', 'rm-local-reviews-for-google' ),
			'expired'    => __( 'Expired – not sent', 'rm-local-reviews-for-google' ),
			'cancelled'  => __( 'Cancelled', 'rm-local-reviews-for-google' ),
		);
	}

	public static function init() {
		add_action( 'admin_post_rmgr_collect_save', array( __CLASS__, 'save' ) );
		add_action( 'admin_post_rmgr_print_card', array( __CLASS__, 'print_card' ) );
		add_action( 'admin_post_rmgr_collect_test', array( __CLASS__, 'send_test' ) );
		add_action( 'admin_post_rmgr_collect_pause', array( __CLASS__, 'handle_pause' ) );
		add_action( 'admin_post_rmgr_collect_cancel', array( __CLASS__, 'handle_cancel' ) );
		add_action( 'admin_post_rmgr_qr_ack', array( __CLASS__, 'handle_qr_ack' ) );
		add_action( 'wp_ajax_rmgr_qr_mark', array( __CLASS__, 'ajax_qr_mark' ) );
		add_shortcode( 'rm_review_button', array( __CLASS__, 'shortcode' ) );

		// WooCommerce.
		add_action( 'woocommerce_order_status_completed', array( __CLASS__, 'schedule' ) );
		add_action( self::CRON_HOOK, array( __CLASS__, 'legacy_event' ) );
		add_action( self::BATCH_HOOK, array( __CLASS__, 'process_batch' ) );
		add_action( 'init', array( __CLASS__, 'ensure_cron' ) );
		add_action( 'woocommerce_review_order_before_submit', array( __CLASS__, 'checkout_field' ) );
		add_action( 'woocommerce_checkout_create_order', array( __CLASS__, 'checkout_save' ), 10, 2 );
		// Kasa blokowa (WooCommerce 8.9+): pole zgody przez Additional Checkout Fields API.
		add_action( 'woocommerce_init', array( __CLASS__, 'block_field' ) );
		add_action( 'woocommerce_set_additional_field_value', array( __CLASS__, 'block_field_save' ), 10, 4 );
	}

	/** Link do formularza opinii w Google. */
	public static function review_url() {
		$data = RMGR_Plugin::data();
		$url  = $data['place']['write_url'] ?? '';
		if ( ! $url ) {
			$pid = RMGR_Plugin::settings()['place_id'];
			$url = $pid ? 'https://search.google.com/local/writereview?placeid=' . rawurlencode( $pid ) : '';
		}
		$url = (string) apply_filters( 'rmgr_review_url', $url );
		// Tylko adres https – nic innego nie trafi do przycisku, kodu QR ani e-maila.
		return 'https' === strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) ) ? esc_url_raw( $url ) : '';
	}

	/** Identyfikator aktualnej wizytówki – do wykrycia nieaktualnych wydruków QR. */
	private static function listing_key() {
		$s = RMGR_Plugin::settings();
		return (string) ( $s['gbp_location'] ? $s['gbp_location'] : $s['place_id'] );
	}

	public static function defaults_text() {
		return array(
			/* translators: {sklep} is replaced with the shop name */
			'subject'     => __( 'How would you rate your purchase at {sklep}?', 'rm-local-reviews-for-google' ),
			'body'        => __( "Hello {imie},\n\nthank you for order no. {zamowienie}. We hope everything arrived and meets your expectations.\n\nWe would be very grateful if you could take a minute to review us on Google – it helps other customers and us:\n{link}\n\nThank you!\nThe {sklep} team", 'rm-local-reviews-for-google' ),
			'card_title'  => __( 'How did we do?', 'rm-local-reviews-for-google' ),
			'card_text'   => __( 'Your Google review helps others choose – and helps us do even better.', 'rm-local-reviews-for-google' ),
			'button_text' => __( 'Review us on Google', 'rm-local-reviews-for-google' ),
		);
	}

	/* ---------- panel ---------- */

	public static function messages() {
		return array(
			'test_ok'    => array( 'success', __( 'Sample request handed over for sending to your e-mail address.', 'rm-local-reviews-for-google' ) ),
			'test_fail'  => array( 'error', __( 'The message could not be sent. Check the server mail configuration (e.g. an SMTP plugin).', 'rm-local-reviews-for-google' ) ),
			'paused'     => array( 'warning', __( 'Sending requests paused. New orders still go into the queue.', 'rm-local-reviews-for-google' ) ),
			'resumed'    => array( 'success', __( 'Sending resumed. Pending requests go out gradually (at most 20 per hour); those older than the limit will not be sent.', 'rm-local-reviews-for-google' ) ),
			'cancelled'  => array( 'success', __( 'Request cancelled – the customer will not receive it.', 'rm-local-reviews-for-google' ) ),
			'qr_ack'     => array( 'success', __( 'Saved: printouts with the QR code are up to date.', 'rm-local-reviews-for-google' ) ),
		);
	}

	public static function enqueue() {
		wp_enqueue_script( 'rmgr-request', RMGR_URL . 'assets/rmgr-request.js', array(), RMGR_VERSION, true );
		wp_enqueue_script( 'rmgr-qrcode', RMGR_URL . 'assets/vendor/qrcode.js', array(), '1.4.4', true );
		wp_enqueue_script( 'rmgr-collect', RMGR_URL . 'assets/rmgr-collect.js', array( 'rmgr-qrcode' ), RMGR_VERSION, true );
		$def  = self::defaults_text();
		$user = wp_get_current_user();
		wp_localize_script(
			'rmgr-collect',
			'RMGR_COLLECT',
			array(
				'file'     => sanitize_title( get_bloginfo( 'name' ) ) . '-opinie-google',
				'ajax'     => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'rmgr_qr_mark' ),
				'defaults' => array(
					'subject' => $def['subject'],
					'body'    => $def['body'],
					'button'  => $def['button_text'],
				),
				'vars'     => array(
					'{imie}'       => $user->first_name ? $user->first_name : __( 'Anna', 'rm-local-reviews-for-google' ),
					'{zamowienie}' => '1234',
					'{sklep}'      => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
					'{link}'       => self::review_url(),
				),
			)
		);
	}

	/** Zapis jednej sekcji (card / button / woo) – pozostałe ustawienia bez zmian. */
	public static function save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission.', 'rm-local-reviews-for-google' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'rmgr_collect_save' );
		$in   = wp_unslash( $_POST );
		$s    = RMGR_Plugin::settings();
		$sect = sanitize_key( $in['section'] ?? 'woo' );

		if ( 'card' === $sect ) {
			$s['card_title'] = sanitize_text_field( $in['card_title'] ?? '' );
			$s['card_text']  = sanitize_textarea_field( $in['card_text'] ?? '' );
			$s['card_logo']  = empty( $in['card_logo'] ) ? 0 : 1;
		} elseif ( 'button' === $sect ) {
			$s['button_text']  = sanitize_text_field( $in['button_text'] ?? '' );
			$s['button_style'] = in_array( $in['button_style'] ?? '', array( 'accent', 'outline', 'dark' ), true ) ? $in['button_style'] : 'accent';
			$s['button_qr']    = empty( $in['button_qr'] ) ? 0 : 1;
		} else {
			$was                  = ! empty( $s['collect_wc'] );
			$s['collect_wc']      = empty( $in['collect_wc'] ) ? 0 : 1;
			$s['collect_delay']   = max( 0, min( 60, (int) ( $in['collect_delay'] ?? 7 ) ) );
			$s['collect_max_age'] = max( 1, min( 90, (int) ( $in['collect_max_age'] ?? 14 ) ) );
			$s['collect_consent'] = empty( $in['collect_consent'] ) ? 0 : 1;
			$s['collect_subject'] = sanitize_text_field( $in['collect_subject'] ?? '' );
			$s['collect_body']    = sanitize_textarea_field( $in['collect_body'] ?? '' );
			if ( ! $was && $s['collect_wc'] ) {
				// Włączenie nie obejmuje zamówień zrealizowanych wcześniej – brak lawiny zaległych wiadomości.
				$s['collect_since'] = time();
			}
		}

		remove_action( 'update_option_' . RMGR_OPT_SETTINGS, array( 'RMGR_Admin', 'after_save' ), 10 );
		remove_filter( 'sanitize_option_' . RMGR_OPT_SETTINGS, array( 'RMGR_Admin', 'sanitize' ) );
		update_option( RMGR_OPT_SETTINGS, $s, false );
		self::ensure_cron();
		wp_safe_redirect( RMGR_App::url( 'collect', array( 'rmgr_msg' => 'saved' ), 'rmgr-z-' . $sect ) );
		exit;
	}

	public static function handle_pause() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission.', 'rm-local-reviews-for-google' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'rmgr_collect_pause' );
		$s                    = RMGR_Plugin::settings();
		$pause                = ! empty( $_POST['pause'] ); // phpcs:ignore -- nonce wyżej.
		$s['collect_paused']  = $pause ? 1 : 0;
		remove_action( 'update_option_' . RMGR_OPT_SETTINGS, array( 'RMGR_Admin', 'after_save' ), 10 );
		remove_filter( 'sanitize_option_' . RMGR_OPT_SETTINGS, array( 'RMGR_Admin', 'sanitize' ) );
		update_option( RMGR_OPT_SETTINGS, $s, false );
		wp_safe_redirect( RMGR_App::url( 'collect', array( 'rmgr_msg' => $pause ? 'paused' : 'resumed' ), 'rmgr-z-queue' ) );
		exit;
	}

	public static function handle_cancel() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission.', 'rm-local-reviews-for-google' ), '', array( 'response' => 403 ) );
		}
		$id = isset( $_POST['order'] ) ? absint( $_POST['order'] ) : 0; // phpcs:ignore -- nonce niżej.
		check_admin_referer( 'rmgr_collect_cancel_' . $id );
		$order = function_exists( 'wc_get_order' ) ? wc_get_order( $id ) : null;
		if ( $order && in_array( $order->get_meta( '_rmgr_review_state' ), array( 'scheduled', 'failed' ), true ) ) {
			$order->update_meta_data( '_rmgr_review_state', 'cancelled' );
			$order->add_order_note( __( 'RM Local Reviews for Google: review request cancelled by the administrator.', 'rm-local-reviews-for-google' ) );
			$order->save();
		}
		wp_safe_redirect( RMGR_App::url( 'collect', array( 'rmgr_msg' => 'cancelled' ), 'rmgr-z-queue' ) );
		exit;
	}

	/** Pobranie lub wydruk kodu QR – zapamiętaj, dla której wizytówki. */
	private static function mark_qr() {
		$s = RMGR_Plugin::settings();
		$k = self::listing_key();
		if ( ( $s['collect_qr_for'] ?? '' ) === $k ) {
			return;
		}
		$s['collect_qr_for'] = $k;
		remove_action( 'update_option_' . RMGR_OPT_SETTINGS, array( 'RMGR_Admin', 'after_save' ), 10 );
		remove_filter( 'sanitize_option_' . RMGR_OPT_SETTINGS, array( 'RMGR_Admin', 'sanitize' ) );
		update_option( RMGR_OPT_SETTINGS, $s, false );
	}

	public static function ajax_qr_mark() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		check_ajax_referer( 'rmgr_qr_mark' );
		self::mark_qr();
		wp_send_json_success();
	}

	public static function handle_qr_ack() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission.', 'rm-local-reviews-for-google' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'rmgr_qr_ack' );
		self::mark_qr();
		wp_safe_redirect( RMGR_App::url( 'collect', array( 'rmgr_msg' => 'qr_ack' ) ) );
		exit;
	}

	/** Czy wydrukowane wcześniej kody QR prowadzą do innej wizytówki niż obecna. */
	public static function qr_outdated() {
		$s = RMGR_Plugin::settings();
		return ! empty( $s['collect_qr_for'] ) && $s['collect_qr_for'] !== self::listing_key();
	}

	private static function card_open( $id, $title, $lead = '' ) {
		echo '<section class="rmgr-card" id="' . esc_attr( $id ) . '"><h2 class="rmgr-card__title">' . esc_html( $title ) . '</h2>';
		if ( $lead ) {
			echo '<p class="rmgr-muted">' . esc_html( $lead ) . '</p>';
		}
	}

	private static function form_open( $sect ) {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-rmgr-track>
			<input type="hidden" name="action" value="rmgr_collect_save">
			<input type="hidden" name="section" value="<?php echo esc_attr( $sect ); ?>">
			<?php wp_nonce_field( 'rmgr_collect_save' ); ?>
		<?php
	}

	public static function render_tab() {
		$s   = RMGR_Plugin::settings();
		$url = self::review_url();
		$def = self::defaults_text();
		?>
		<div class="rmgr-collect-tab">
			<?php if ( ! $url ) : ?>
				<div class="rmgr-notice rmgr-notice--warning" role="status"><p><?php esc_html_e( 'First connect your Google account and choose a business profile – the review link will then appear.', 'rm-local-reviews-for-google' ); ?> <a href="<?php echo esc_url( RMGR_App::url( 'settings', array(), 'rmgr-polaczenie' ) ); ?>"><?php esc_html_e( 'Go to settings', 'rm-local-reviews-for-google' ); ?></a></p></div>
			<?php else : ?>
				<?php self::card_open( 'rmgr-z-link', __( 'Link and QR code', 'rm-local-reviews-for-google' ), __( 'After scanning the code or clicking the link, the customer goes straight to the Google review form.', 'rm-local-reviews-for-google' ) ); ?>
					<?php if ( self::qr_outdated() ) : ?>
						<div class="rmgr-alert rmgr-alert--error" role="alert">
							<p><strong><?php esc_html_e( 'Google business profile changed.', 'rm-local-reviews-for-google' ); ?></strong> <?php esc_html_e( 'QR codes and cards downloaded or printed earlier lead to the previous business profile. Download and print them again.', 'rm-local-reviews-for-google' ); ?></p>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="rmgr_qr_ack"><?php wp_nonce_field( 'rmgr_qr_ack' ); ?><button type="submit" class="button"><?php esc_html_e( 'I’ve printed new ones – hide this warning', 'rm-local-reviews-for-google' ); ?></button></form>
						</div>
					<?php endif; ?>
					<div class="rmgr-collect">
						<div class="rmgr-collect__qr" id="rmgr-qr" data-url="<?php echo esc_attr( $url ); ?>" role="img" aria-label="<?php esc_attr_e( 'QR code for writing a review', 'rm-local-reviews-for-google' ); ?>"></div>
						<div class="rmgr-collect__info">
							<label for="rmgr-review-url"><strong><?php esc_html_e( 'Review link', 'rm-local-reviews-for-google' ); ?></strong></label>
							<div class="rmgr-copy">
								<input type="text" id="rmgr-review-url" class="large-text code" value="<?php echo esc_attr( $url ); ?>" readonly>
								<button type="button" class="button" data-copy="#rmgr-review-url"><?php esc_html_e( 'Copy', 'rm-local-reviews-for-google' ); ?></button>
								<a class="button" href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Check link', 'rm-local-reviews-for-google' ); ?></a>
							</div>
							<p class="rmgr-collect__btns">
								<button type="button" class="button" id="rmgr-qr-png"><?php esc_html_e( 'Download QR (PNG)', 'rm-local-reviews-for-google' ); ?></button>
								<button type="button" class="button" id="rmgr-qr-svg"><?php esc_html_e( 'Download QR (SVG, for print)', 'rm-local-reviews-for-google' ); ?></button>
							</p>
							<p class="description"><?php esc_html_e( 'Ideas: a card at the till or in the parcel, a door sticker, a QR code on receipts and invoices, your e-mail signature.', 'rm-local-reviews-for-google' ); ?></p>
						</div>
					</div>
				</section>

				<?php RMGR_Request::render_card(); ?>

				<?php self::card_open( 'rmgr-z-card', __( 'Printable card (A6)', 'rm-local-reviews-for-google' ), __( 'A 105 × 148 mm card with a QR code – for the parcel, the counter or a table. 4 cards fit on an A4 sheet.', 'rm-local-reviews-for-google' ) ); ?>
					<?php self::form_open( 'card' ); ?>
						<p class="rmgr-field"><label for="rmgr-card-title"><?php esc_html_e( 'Heading', 'rm-local-reviews-for-google' ); ?></label>
							<input type="text" id="rmgr-card-title" class="regular-text" name="card_title" maxlength="40" value="<?php echo esc_attr( $s['card_title'] ); ?>" placeholder="<?php echo esc_attr( $def['card_title'] ); ?>"></p>
						<p class="rmgr-field"><label for="rmgr-card-text"><?php esc_html_e( 'Text', 'rm-local-reviews-for-google' ); ?></label>
							<textarea id="rmgr-card-text" class="large-text" rows="3" name="card_text" maxlength="200" placeholder="<?php echo esc_attr( $def['card_text'] ); ?>"><?php echo esc_textarea( $s['card_text'] ); ?></textarea>
							<span class="description"><?php esc_html_e( 'Do not promise rewards or discounts for reviews and do not ask only for good ratings – Google’s policies forbid this.', 'rm-local-reviews-for-google' ); ?></span></p>
						<p><label><input type="checkbox" name="card_logo" value="1" <?php checked( $s['card_logo'] ); ?> <?php disabled( ! has_custom_logo() ); ?>> <?php esc_html_e( 'Site logo on the card', 'rm-local-reviews-for-google' ); ?></label>
							<?php if ( ! has_custom_logo() ) : ?><span class="description"><?php esc_html_e( '(the theme has no logo set)', 'rm-local-reviews-for-google' ); ?></span><?php endif; ?></p>
						<div class="rmgr-savebar">
							<a class="button" target="_blank" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=rmgr_print_card' ), 'rmgr_print_card' ) ); ?>"><?php esc_html_e( 'Open printable card', 'rm-local-reviews-for-google' ); ?></a>
							<?php submit_button( __( 'Save card', 'rm-local-reviews-for-google' ), 'primary', 'submit', false ); ?>
						</div>
					</form>
				</section>

				<?php self::card_open( 'rmgr-z-button', __( 'Button on your site', 'rm-local-reviews-for-google' ), __( 'A “Write a review” button to place e.g. on your contact page or a “Thank you for your order” page.', 'rm-local-reviews-for-google' ) ); ?>
					<?php self::form_open( 'button' ); ?>
						<div class="rmgr-btn-editor">
							<div>
								<p class="rmgr-field"><label for="rmgr-btn-text"><?php esc_html_e( 'Button text', 'rm-local-reviews-for-google' ); ?></label>
									<input type="text" id="rmgr-btn-text" class="regular-text" name="button_text" maxlength="40" value="<?php echo esc_attr( $s['button_text'] ); ?>" placeholder="<?php echo esc_attr( $def['button_text'] ); ?>"></p>
								<fieldset class="rmgr-field"><legend><strong><?php esc_html_e( 'Style', 'rm-local-reviews-for-google' ); ?></strong></legend>
									<?php foreach ( array( 'accent' => __( 'Accent colour', 'rm-local-reviews-for-google' ), 'outline' => __( 'Outline', 'rm-local-reviews-for-google' ), 'dark' => __( 'Dark', 'rm-local-reviews-for-google' ) ) as $k => $l ) : ?>
										<label><input type="radio" name="button_style" value="<?php echo esc_attr( $k ); ?>" <?php checked( $s['button_style'], $k ); ?>> <?php echo esc_html( $l ); ?></label>
									<?php endforeach; ?>
								</fieldset>
								<p><label><input type="checkbox" name="button_qr" value="1" <?php checked( $s['button_qr'] ); ?>> <?php esc_html_e( 'Show a QR code next to it (handy on desktop – the customer scans it with their phone)', 'rm-local-reviews-for-google' ); ?></label></p>
							</div>
							<div class="rmgr-btn-editor__prev">
								<p class="rmgr-muted"><?php esc_html_e( 'Preview', 'rm-local-reviews-for-google' ); ?></p>
								<div id="rmgr-btn-prev"><?php echo wp_kses( self::shortcode( array() ), RMGR_Render::allowed_html() ); ?></div>
							</div>
						</div>
						<p class="rmgr-field"><label for="rmgr-btn-sc"><?php esc_html_e( 'Shortcode', 'rm-local-reviews-for-google' ); ?></label></p>
						<p class="rmgr-copy"><input type="text" readonly class="regular-text code" id="rmgr-btn-sc" value="[rm_review_button]"> <button type="button" class="button" data-copy="#rmgr-btn-sc"><?php esc_html_e( 'Copy', 'rm-local-reviews-for-google' ); ?></button></p>
						<p class="description"><?php esc_html_e( 'The shortcode without attributes uses the settings above. You can override them: text="…", style="accent|outline|dark", qr="1|0".', 'rm-local-reviews-for-google' ); ?></p>
						<div class="rmgr-savebar"><?php submit_button( __( 'Save button', 'rm-local-reviews-for-google' ), 'primary', 'submit', false ); ?></div>
					</form>
				</section>
			<?php endif; ?>

			<?php self::render_woo( $s, $def, $url ); ?>
		</div>
		<?php
	}

	private static function render_woo( array $s, array $def, $url ) {
		$wc   = class_exists( 'WooCommerce' );
		$user = wp_get_current_user();
		self::card_open( 'rmgr-z-woo', __( 'Review request after an order (WooCommerce)', 'rm-local-reviews-for-google' ) );
		if ( ! $wc ) :
			?>
			<p class="rmgr-muted"><?php esc_html_e( 'This feature works when WooCommerce is installed and active on your site.', 'rm-local-reviews-for-google' ); ?></p>
			<?php
		endif;
		self::form_open( 'woo' );
		?>
			<p><label><input type="checkbox" name="collect_wc" value="1" <?php checked( $s['collect_wc'] ); ?> <?php disabled( ! $wc ); ?>> <strong><?php esc_html_e( 'Send a review request e-mail after the order is completed', 'rm-local-reviews-for-google' ); ?></strong></label><br>
				<span class="description"><?php esc_html_e( 'Applies to orders completed from the moment it is enabled – older orders will not receive a message.', 'rm-local-reviews-for-google' ); ?></span></p>
			<div class="rmgr-field-row">
				<p class="rmgr-field"><label for="rmgr-delay"><?php esc_html_e( 'Days after completion', 'rm-local-reviews-for-google' ); ?></label>
					<input type="number" id="rmgr-delay" name="collect_delay" min="0" max="60" class="small-text" value="<?php echo (int) $s['collect_delay']; ?>">
					<span class="description"><?php esc_html_e( '5–10 days recommended – the customer has time to receive and use the product.', 'rm-local-reviews-for-google' ); ?></span></p>
				<p class="rmgr-field"><label for="rmgr-maxage"><?php esc_html_e( 'Do not send if delayed by more than (days)', 'rm-local-reviews-for-google' ); ?></label>
					<input type="number" id="rmgr-maxage" name="collect_max_age" min="1" max="90" class="small-text" value="<?php echo (int) $s['collect_max_age']; ?>">
					<span class="description"><?php esc_html_e( 'E.g. after sending was paused – old requests will not go out all at once.', 'rm-local-reviews-for-google' ); ?></span></p>
			</div>
			<p><label><input type="checkbox" name="collect_consent" value="1" <?php checked( $s['collect_consent'] ); ?>> <?php esc_html_e( 'Show an “I want to receive a review request” checkbox at checkout and send only to customers who ticked it (recommended – GDPR)', 'rm-local-reviews-for-google' ); ?></label><br>
				<span class="description"><?php esc_html_e( 'Works with both the classic and block checkout. Disable only after checking the legal basis (e.g. legitimate interest).', 'rm-local-reviews-for-google' ); ?></span></p>
			<div class="rmgr-mail-editor">
				<div>
					<p class="rmgr-field"><label for="rmgr-subj"><?php esc_html_e( 'Subject', 'rm-local-reviews-for-google' ); ?></label>
						<input type="text" id="rmgr-subj" name="collect_subject" class="large-text" value="<?php echo esc_attr( $s['collect_subject'] ); ?>" placeholder="<?php echo esc_attr( $def['subject'] ); ?>"></p>
					<p class="rmgr-field"><label for="rmgr-body"><?php esc_html_e( 'Text', 'rm-local-reviews-for-google' ); ?></label>
						<textarea id="rmgr-body" name="collect_body" rows="10" class="large-text" placeholder="<?php echo esc_attr( $def['body'] ); ?>"><?php echo esc_textarea( $s['collect_body'] ); ?></textarea>
						<span class="description"><?php esc_html_e( 'Variables: {imie} (first name), {zamowienie} (order), {sklep} (shop), {link}. Empty = default text. Do not make the request depend on the rating and do not offer rewards for reviews – Google\'s policies forbid it.', 'rm-local-reviews-for-google' ); ?></span></p>
					<p class="rmgr-warn" id="rmgr-nolink" hidden><?php esc_html_e( 'The {link} variable is missing from the message – the review link will be appended at the end of the message.', 'rm-local-reviews-for-google' ); ?></p>
				</div>
				<div class="rmgr-mail-prev" aria-live="polite">
					<p class="rmgr-muted"><?php esc_html_e( 'Message preview (sample data)', 'rm-local-reviews-for-google' ); ?></p>
					<div class="rmgr-mail-prev__box"><strong id="rmgr-mail-subj"></strong><pre id="rmgr-mail-body"></pre></div>
				</div>
			</div>
			<div class="rmgr-savebar">
				<button type="submit" form="rmgr-collect-test" class="button" <?php disabled( ! $url ); ?> data-rmgr-confirm-title="<?php esc_attr_e( 'Send a sample request?', 'rm-local-reviews-for-google' ); ?>" data-rmgr-confirm="<?php /* translators: %s: e-mail address */ echo esc_attr( sprintf( __( 'The message (saved version of the text) will go only to your address: %s. Customers will not receive it.', 'rm-local-reviews-for-google' ), $user->user_email ) ); ?>" data-rmgr-confirm-ok="<?php esc_attr_e( 'Send to me', 'rm-local-reviews-for-google' ); ?>"><?php esc_html_e( 'Send a sample request to me', 'rm-local-reviews-for-google' ); ?></button>
				<?php submit_button( __( 'Save', 'rm-local-reviews-for-google' ), 'primary', 'submit', false ); ?>
			</div>
		</form>
		<form id="rmgr-collect-test" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" hidden>
			<input type="hidden" name="action" value="rmgr_collect_test">
			<?php wp_nonce_field( 'rmgr_collect_test' ); ?>
		</form>
		</section>
		<?php
		if ( $wc && ( ! empty( $s['collect_wc'] ) || self::has_queue() ) ) {
			self::render_queue( $s );
		}
	}

	private static function has_queue() {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return false;
		}
		return (bool) wc_get_orders( array( 'limit' => 1, 'return' => 'ids', 'meta_key' => '_rmgr_review_state' ) ); // phpcs:ignore -- sam meta_key = pole istnieje (CPT i HPOS).
	}

	/** Liczba zamówień w danym stanie. */
	private static function count_state( $state ) {
		$r = wc_get_orders( array( 'limit' => 1, 'paginate' => true, 'return' => 'ids', 'meta_key' => '_rmgr_review_state', 'meta_value' => $state ) ); // phpcs:ignore
		return (int) ( is_object( $r ) ? $r->total : 0 );
	}

	private static function render_queue( array $s ) {
		$states = self::states();
		$paused = ! empty( $s['collect_paused'] );
		$orders = wc_get_orders( array( 'limit' => 20, 'meta_key' => '_rmgr_review_state', 'orderby' => 'date', 'order' => 'DESC' ) ); // phpcs:ignore
		$fmt    = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		self::card_open( 'rmgr-z-queue', __( 'Request queue', 'rm-local-reviews-for-google' ) );
		?>
			<div class="rmgr-queue__head">
				<ul class="rmgr-queue__counts">
					<?php foreach ( $states as $k => $l ) : ?>
						<li class="rmgr-qs rmgr-qs--<?php echo esc_attr( $k ); ?>"><strong><?php echo (int) self::count_state( $k ); ?></strong> <?php echo esc_html( $l ); ?></li>
					<?php endforeach; ?>
				</ul>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="rmgr_collect_pause">
					<input type="hidden" name="pause" value="<?php echo $paused ? '' : '1'; ?>">
					<?php wp_nonce_field( 'rmgr_collect_pause' ); ?>
					<?php if ( $paused ) : ?>
						<span class="rmgr-pill rmgr-pill--warn"><?php esc_html_e( 'Paused', 'rm-local-reviews-for-google' ); ?></span>
						<button type="submit" class="button button-primary" data-rmgr-confirm-title="<?php esc_attr_e( 'Resume sending?', 'rm-local-reviews-for-google' ); ?>" data-rmgr-confirm="<?php echo esc_attr( sprintf( /* translators: 1: per hour, 2: days */ __( 'Pending requests will go out gradually – at most %1$d per hour. Requests delayed by more than %2$d days will not be sent.', 'rm-local-reviews-for-google' ), self::BATCH_SIZE, (int) $s['collect_max_age'] ) ); ?>" data-rmgr-confirm-ok="<?php esc_attr_e( 'Resume', 'rm-local-reviews-for-google' ); ?>"><?php esc_html_e( 'Resume sending', 'rm-local-reviews-for-google' ); ?></button>
					<?php else : ?>
						<button type="submit" class="button" data-rmgr-confirm-title="<?php esc_attr_e( 'Pause sending?', 'rm-local-reviews-for-google' ); ?>" data-rmgr-confirm="<?php esc_attr_e( 'No request will go out until you resume. New orders still go into the queue.', 'rm-local-reviews-for-google' ); ?>" data-rmgr-confirm-ok="<?php esc_attr_e( 'Pause', 'rm-local-reviews-for-google' ); ?>"><?php esc_html_e( 'Pause sending', 'rm-local-reviews-for-google' ); ?></button>
					<?php endif; ?>
				</form>
			</div>
			<?php if ( empty( $orders ) ) : ?>
				<p class="rmgr-muted"><?php esc_html_e( 'The queue is empty. Requests will appear here once the first orders are completed.', 'rm-local-reviews-for-google' ); ?></p>
			<?php else : ?>
				<table class="widefat striped rmgr-queue">
					<thead><tr><th scope="col"><?php esc_html_e( 'Order', 'rm-local-reviews-for-google' ); ?></th><th scope="col"><?php esc_html_e( 'Status', 'rm-local-reviews-for-google' ); ?></th><th scope="col"><?php esc_html_e( 'Due / sent', 'rm-local-reviews-for-google' ); ?></th><th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'rm-local-reviews-for-google' ); ?></span></th></tr></thead>
					<tbody>
					<?php
					foreach ( $orders as $o ) :
						$st   = (string) $o->get_meta( '_rmgr_review_state' );
						$sent = (int) $o->get_meta( '_rmgr_review_sent' );
						$due  = (int) $o->get_meta( '_rmgr_review_due' );
						?>
						<tr>
							<td data-label="<?php esc_attr_e( 'Order', 'rm-local-reviews-for-google' ); ?>"><a href="<?php echo esc_url( $o->get_edit_order_url() ); ?>">#<?php echo esc_html( $o->get_order_number() ); ?></a> <span class="rmgr-muted"><?php echo esc_html( trim( $o->get_billing_first_name() . ' ' . ( function_exists( 'mb_substr' ) ? mb_substr( (string) $o->get_billing_last_name(), 0, 1 ) : substr( (string) $o->get_billing_last_name(), 0, 1 ) ) ) ); ?></span></td>
							<td data-label="<?php esc_attr_e( 'Status', 'rm-local-reviews-for-google' ); ?>"><span class="rmgr-qs rmgr-qs--<?php echo esc_attr( $st ); ?>"><?php echo esc_html( $states[ $st ] ?? $st ); ?></span><?php echo 'scheduled' === $st && $paused ? ' <span class="rmgr-muted">(' . esc_html__( 'paused', 'rm-local-reviews-for-google' ) . ')</span>' : ''; ?></td>
							<td data-label="<?php esc_attr_e( 'Due / sent', 'rm-local-reviews-for-google' ); ?>"><?php echo esc_html( $sent ? wp_date( $fmt, $sent ) : ( $due ? wp_date( $fmt, $due ) : '—' ) ); ?></td>
							<td>
								<?php if ( in_array( $st, array( 'scheduled', 'failed' ), true ) ) : ?>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
										<input type="hidden" name="action" value="rmgr_collect_cancel"><input type="hidden" name="order" value="<?php echo (int) $o->get_id(); ?>">
										<?php wp_nonce_field( 'rmgr_collect_cancel_' . $o->get_id() ); ?>
										<button type="submit" class="button-link rmgr-link-danger" data-rmgr-confirm-title="<?php esc_attr_e( 'Cancel the request?', 'rm-local-reviews-for-google' ); ?>" data-rmgr-confirm="<?php esc_attr_e( 'The customer will not receive a review request message for this order.', 'rm-local-reviews-for-google' ); ?>" data-rmgr-confirm-ok="<?php esc_attr_e( 'Cancel request', 'rm-local-reviews-for-google' ); ?>" data-rmgr-danger><?php esc_html_e( 'Cancel', 'rm-local-reviews-for-google' ); ?></button>
									</form>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<p class="description"><?php esc_html_e( 'Last 20 orders. Details and history are also in the order notes.', 'rm-local-reviews-for-google' ); ?></p>
			<?php endif; ?>
		</section>
		<?php
	}

	/** Strona do druku: karta A6 z kodem QR. */
	public static function print_card() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission.', 'rm-local-reviews-for-google' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'rmgr_print_card' );
		$s      = RMGR_Plugin::settings();
		$url    = self::review_url();
		$place  = RMGR_Plugin::data()['place'];
		$name   = '' !== trim( (string) $s['display_name'] ) ? $s['display_name'] : ( $place['name'] ?? get_bloginfo( 'name' ) );
		$def    = self::defaults_text();
		$logo   = ! empty( $s['card_logo'] ) && has_custom_logo() ? wp_get_attachment_image_url( get_theme_mod( 'custom_logo' ), 'medium' ) : '';
		$title  = '' !== trim( (string) $s['card_title'] ) ? $s['card_title'] : $def['card_title'];
		$text   = '' !== trim( (string) $s['card_text'] ) ? $s['card_text'] : $def['card_text'];
		if ( ! $url ) {
			wp_die( esc_html__( 'First connect your Google account and choose a business profile.', 'rm-local-reviews-for-google' ) );
		}
		self::mark_qr();
		$accent = $s['accent'];
		?><!doctype html>
<html lang="<?php echo esc_attr( get_bloginfo( 'language' ) ); ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php esc_html_e( 'Card – Google review', 'rm-local-reviews-for-google' ); ?></title>
<?php
		wp_register_style( 'rmgr-card', RMGR_URL . 'assets/rmgr-card.css', array(), RMGR_VERSION );
		wp_print_styles( 'rmgr-card' );
		?>
</head>
<body style="--rmgr-accent: <?php echo esc_attr( sanitize_hex_color( $accent ) ? $accent : '#e10600' ); ?>;">
<div class="bar"><button type="button" id="rmgr-card-print"><?php esc_html_e( 'Print', 'rm-local-reviews-for-google' ); ?></button> <span><?php esc_html_e( 'A6 format (105 × 148 mm). 4 cards fit on A4 – choose “4 pages per sheet” in the print dialog.', 'rm-local-reviews-for-google' ); ?></span></div>
<div class="card">
	<?php if ( $logo ) : ?><img class="logo" src="<?php echo esc_url( $logo ); ?>" alt=""><?php endif; ?>
	<div class="name"><?php echo esc_html( $name ); ?></div>
	<h1><?php echo esc_html( $title ); ?></h1>
	<div class="stars" aria-hidden="true">★★★★★</div>
	<p><?php echo nl2br( esc_html( $text ) ); ?></p>
	<div id="qr" data-url="<?php echo esc_attr( $url ); ?>"></div>
	<p class="how"><?php esc_html_e( 'Scan the code with your phone camera and leave a review. It takes a minute.', 'rm-local-reviews-for-google' ); ?></p>
</div>
<?php
		wp_register_script( 'rmgr-qrcode', RMGR_URL . 'assets/vendor/qrcode.js', array(), '1.4.4', true );
		wp_register_script( 'rmgr-card', RMGR_URL . 'assets/rmgr-card.js', array( 'rmgr-qrcode' ), RMGR_VERSION, true );
		wp_print_scripts( 'rmgr-card' );
		?>
</body>
</html>
		<?php
		exit;
	}

	/* ---------- przycisk na stronie ---------- */

	public static function shortcode( $atts ) {
		$s    = RMGR_Plugin::settings();
		$def  = self::defaults_text();
		$atts = shortcode_atts(
			array(
				'text'  => '' !== trim( (string) $s['button_text'] ) ? $s['button_text'] : $def['button_text'],
				'qr'    => $s['button_qr'] ? '1' : '0',
				'style' => $s['button_style'],
			),
			$atts,
			'rm_review_button'
		);
		$url = self::review_url();
		if ( ! $url ) {
			return current_user_can( 'manage_options' ) ? RMGR_Render::admin_notice( 'noplace' ) : '';
		}
		RMGR_Render::register_assets();
		wp_enqueue_style( 'rmgr-front' );
		$style = in_array( $atts['style'], array( 'accent', 'outline', 'dark' ), true ) ? $atts['style'] : 'accent';
		$out   = sprintf(
			'<div class="rmgr rmgr-cta rmgr-cta--%4$s" style="--rmgr-accent:%1$s;"><a class="rmgr-btn rmgr-btn--accent" href="%2$s" target="_blank" rel="noopener">%3$s</a>',
			esc_attr( $s['accent'] ),
			esc_url( $url ),
			esc_html( $atts['text'] ),
			esc_attr( $style )
		);
		if ( in_array( strtolower( (string) $atts['qr'] ), array( '1', 'yes', 'tak', 'true' ), true ) ) {
			wp_enqueue_script( 'rmgr-qrcode', RMGR_URL . 'assets/vendor/qrcode.js', array(), '1.4.4', true );
			wp_add_inline_script( 'rmgr-qrcode', 'document.querySelectorAll(".rmgr-cta__qr[data-url]").forEach(function(e){if(e.firstChild)return;var q=qrcode(0,"M");q.addData(e.getAttribute("data-url"));q.make();e.innerHTML=q.createSvgTag({cellSize:4,margin:0,scalable:true});});' );
			$out .= sprintf( '<div class="rmgr-cta__qr" data-url="%1$s" role="img" aria-label="%2$s"></div>', esc_url( $url ), esc_attr__( 'QR code for writing a review', 'rm-local-reviews-for-google' ) );
		}
		return $out . '</div>';
	}

	/* ---------- WooCommerce: pole zgody ---------- */

	public static function checkout_field() {
		$s = RMGR_Plugin::settings();
		if ( empty( $s['collect_wc'] ) || empty( $s['collect_consent'] ) ) {
			return;
		}
		echo '<p class="form-row rmgr-consent"><label class="woocommerce-form__label woocommerce-form__label-for-checkbox checkbox"><input type="checkbox" class="woocommerce-form__input woocommerce-form__input-checkbox input-checkbox" name="rmgr_review_consent" value="1"> <span>' . esc_html__( 'I\'d like to receive an e-mail asking me to review my purchase', 'rm-local-reviews-for-google' ) . '</span></label></p>';
	}

	const BLOCK_FIELD = 'redmustang/review-consent';

	public static function block_field() {
		$s = RMGR_Plugin::settings();
		if ( empty( $s['collect_wc'] ) || empty( $s['collect_consent'] ) || ! function_exists( 'woocommerce_register_additional_checkout_field' ) ) {
			return;
		}
		woocommerce_register_additional_checkout_field(
			array(
				'id'            => self::BLOCK_FIELD,
				'label'         => __( 'I\'d like to receive an e-mail asking me to review my purchase', 'rm-local-reviews-for-google' ),
				'optionalLabel' => __( 'I\'d like to receive an e-mail asking me to review my purchase', 'rm-local-reviews-for-google' ),
				'location'      => 'order',
				'type'          => 'checkbox',
			)
		);
	}

	public static function block_field_save( $key, $value, $group, $wc_object ) {
		if ( self::BLOCK_FIELD === $key && $value && is_object( $wc_object ) && method_exists( $wc_object, 'update_meta_data' ) ) {
			$wc_object->update_meta_data( '_rmgr_review_consent', 'yes' );
		}
	}

	public static function checkout_save( $order, $data ) {
		if ( ! empty( $_POST['rmgr_review_consent'] ) ) { // phpcs:ignore -- nonce sprawdza WooCommerce.
			$order->update_meta_data( '_rmgr_review_consent', 'yes' );
		}
	}

	/* ---------- WooCommerce: kolejka ---------- */

	/** Godzinne przetwarzanie kolejki – tylko gdy wysyłka jest włączona. */
	public static function ensure_cron() {
		$on   = ! empty( RMGR_Plugin::settings()['collect_wc'] );
		$next = wp_next_scheduled( self::BATCH_HOOK );
		if ( $on && ! $next ) {
			wp_schedule_event( time() + 300, 'hourly', self::BATCH_HOOK );
		} elseif ( ! $on && $next ) {
			wp_clear_scheduled_hook( self::BATCH_HOOK );
		}
	}

	/** Zamówienie zrealizowane → wpis w kolejce (albo „bez zgody”). Nigdy nie wysyła od razu. */
	public static function schedule( $order_id ) {
		$s = RMGR_Plugin::settings();
		if ( empty( $s['collect_wc'] ) || ! function_exists( 'wc_get_order' ) ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( ! $order || $order->get_meta( '_rmgr_review_state' ) || $order->get_meta( '_rmgr_review_sent' ) ) {
			return; // Jedna prośba na zamówienie – także po ponownym oznaczeniu jako zrealizowane.
		}
		$created = $order->get_date_created();
		if ( ! empty( $s['collect_since'] ) && $created && $created->getTimestamp() < (int) $s['collect_since'] - DAY_IN_SECONDS * 60 ) {
			return; // Bardzo stare zamówienia zrealizowane dopiero teraz – pomijamy.
		}
		if ( ! empty( $s['collect_consent'] ) && 'yes' !== $order->get_meta( '_rmgr_review_consent' ) ) {
			$order->update_meta_data( '_rmgr_review_state', 'no_consent' );
			$order->save();
			return;
		}
		$order->update_meta_data( '_rmgr_review_state', 'scheduled' );
		$order->update_meta_data( '_rmgr_review_due', time() + (int) $s['collect_delay'] * DAY_IN_SECONDS );
		$order->save();
	}

	/** Zdarzenia zaplanowane przez wersję 0.5.x – przenieś do kolejki zamiast wysyłać od razu. */
	public static function legacy_event( $order_id ) {
		if ( ! function_exists( 'wc_get_order' ) ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( ! $order || $order->get_meta( '_rmgr_review_state' ) || $order->get_meta( '_rmgr_review_sent' ) ) {
			return;
		}
		$due = (int) $order->get_meta( '_rmgr_review_scheduled' );
		$order->update_meta_data( '_rmgr_review_state', 'scheduled' );
		$order->update_meta_data( '_rmgr_review_due', $due ? $due : time() );
		$order->save();
	}

	/** Wysyła najwyżej BATCH_SIZE zaległych próśb; spóźnione ponad limit oznacza jako przeterminowane. */
	public static function process_batch() {
		$s = RMGR_Plugin::settings();
		if ( empty( $s['collect_wc'] ) || ! empty( $s['collect_paused'] ) || ! function_exists( 'wc_get_orders' ) ) {
			return 0;
		}
		// meta_query nie działa w magazynie CPT – pobierz po stanie (meta_key/meta_value działa wszędzie), termin sprawdź w PHP.
		$orders = array();
		foreach ( array( 'scheduled', 'failed' ) as $st ) {
			$orders = array_merge(
				$orders,
				wc_get_orders( array( 'limit' => 200, 'meta_key' => '_rmgr_review_state', 'meta_value' => $st, 'orderby' => 'date', 'order' => 'ASC' ) ) // phpcs:ignore
			);
		}
		$sent    = 0;
		$max_age = max( 1, (int) $s['collect_max_age'] ) * DAY_IN_SECONDS;
		foreach ( $orders as $order ) {
			if ( $sent >= self::BATCH_SIZE ) {
				break; // Reszta w kolejnych godzinach – bez lawiny wiadomości.
			}
			$due = (int) $order->get_meta( '_rmgr_review_due' );
			if ( ! $due || $due > time() ) {
				continue;
			}
			if ( time() - $due > $max_age ) {
				$order->update_meta_data( '_rmgr_review_state', 'expired' );
				$order->add_order_note( __( 'RM Local Reviews for Google: the review request was not sent – the deadline has passed.', 'rm-local-reviews-for-google' ) );
				$order->save();
				continue;
			}
			if ( 'completed' !== $order->get_status() ) {
				$order->update_meta_data( '_rmgr_review_state', 'cancelled' );
				$order->save();
				continue;
			}
			if ( self::send_order( $order ) ) {
				$sent++;
			}
		}
		return $sent;
	}

	/** @deprecated 0.6.0 Zgodność wsteczna – wysyłka idzie przez kolejkę. */
	public static function send( $order_id ) {
		$order = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : null;
		return $order ? self::send_order( $order ) : false;
	}

	private static function send_order( $order ) {
		$s = RMGR_Plugin::settings();
		if ( $order->get_meta( '_rmgr_review_sent' ) || ! self::review_url() ) {
			return false;
		}
		if ( ! empty( $s['collect_consent'] ) && 'yes' !== $order->get_meta( '_rmgr_review_consent' ) ) {
			$order->update_meta_data( '_rmgr_review_state', 'no_consent' );
			$order->save();
			return false;
		}
		$to = $order->get_billing_email();
		if ( ! is_email( $to ) ) {
			$order->update_meta_data( '_rmgr_review_state', 'failed_final' );
			$order->update_meta_data( '_rmgr_review_tries', self::MAX_TRIES );
			$order->save();
			return false;
		}
		list( $subject, $body ) = self::message( $order->get_billing_first_name(), $order->get_order_number() );
		$ok = wp_mail( $to, $subject, $body );
		if ( $ok ) {
			$order->update_meta_data( '_rmgr_review_state', 'sent' );
			$order->update_meta_data( '_rmgr_review_sent', time() );
			$order->add_order_note( __( 'RM Local Reviews for Google: Google review request sent.', 'rm-local-reviews-for-google' ) );
		} else {
			$tries = (int) $order->get_meta( '_rmgr_review_tries' ) + 1;
			$order->update_meta_data( '_rmgr_review_tries', $tries );
			$order->update_meta_data( '_rmgr_review_state', 'failed' );
			if ( $tries < self::MAX_TRIES ) {
				$order->update_meta_data( '_rmgr_review_due', time() + HOUR_IN_SECONDS * 3 ); // Ponów za 3 godziny (najwyżej 3 próby).
			} else {
				// Ostateczny błąd – osobny stan, żeby nie blokował kolejki ponawianych wysyłek.
				$order->update_meta_data( '_rmgr_review_state', 'failed_final' );
				$order->delete_meta_data( '_rmgr_review_due' );
				$order->add_order_note( __( 'RM Local Reviews for Google: could not send the review request (3 attempts). Check your mail configuration.', 'rm-local-reviews-for-google' ) );
			}
		}
		$order->save();
		return $ok;
	}

	/**
	 * Imię z zamówienia trafia do wiadomości wysyłanej z serwera sklepu – klient je wpisuje sam,
	 * więc bez linków i znaków specjalnych (ochrona przed użyciem sklepu do wysyłki podejrzanych treści).
	 */
	private static function safe_name( $name ) {
		$name = preg_replace( '/[^\p{L}\p{M}\s\'’\-]/u', '', (string) $name );
		$name = trim( preg_replace( '/\s+/u', ' ', (string) $name ) );
		return function_exists( 'mb_substr' ) ? mb_substr( $name, 0, 30 ) : substr( $name, 0, 30 );
	}

	private static function message( $name, $order_no ) {
		$s    = RMGR_Plugin::settings();
		$def  = self::defaults_text();
		$subj = '' !== trim( (string) $s['collect_subject'] ) ? $s['collect_subject'] : $def['subject'];
		$body = '' !== trim( (string) $s['collect_body'] ) ? $s['collect_body'] : $def['body'];
		$vars = array(
			'{imie}'       => self::safe_name( $name ),
			'{zamowienie}' => $order_no,
			'{sklep}'      => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'{link}'       => self::review_url(),
		);
		$body = strtr( $body, $vars );
		if ( false === strpos( $body, self::review_url() ) ) {
			$body .= "\n\n" . self::review_url(); // Link musi być zawsze.
		}
		return array( strtr( $subj, $vars ), $body );
	}

	/** Test: wyłącznie na adres zalogowanego administratora. */
	public static function send_test() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission.', 'rm-local-reviews-for-google' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'rmgr_collect_test' );
		$user = wp_get_current_user();
		list( $subject, $body ) = self::message( $user->first_name ? $user->first_name : $user->display_name, '1234' );
		$ok = wp_mail( $user->user_email, '[TEST] ' . $subject, $body );
		wp_safe_redirect( RMGR_App::url( 'collect', array( 'rmgr_msg' => $ok ? 'test_ok' : 'test_fail' ), 'rmgr-z-woo' ) );
		exit;
	}
}
