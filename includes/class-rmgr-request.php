<?php
defined( 'ABSPATH' ) || exit;

/**
 * Ręczna prośba o opinię (zakładka Zbieranie opinii): e-mail z wtyczki albo gotowy SMS / WhatsApp
 * z linkiem do wystawienia opinii. Dla firm bez sklepu WooCommerce (usługi, gabinety, warsztaty).
 *
 * Zasady: ta sama prośba dla każdego klienta (bez pytania tylko zadowolonych), nic w zamian,
 * najwyżej jedna prośba i jedno przypomnienie na adres w ciągu 90 dni, nie częściej niż co 7 dni.
 */
class RMGR_Request {

	const OPT        = 'rmgr_requests';
	const KEEP_DAYS  = 90;  // Po tym czasie wpis znika z listy (RODO: tylko tyle, ile potrzeba).
	const GAP_DAYS   = 7;   // Przypomnienie najwcześniej po tylu dniach.
	const MAX_PER    = 2;   // Prośba + jedno przypomnienie.
	const DAILY_CAP  = 50;  // E-maili dziennie z tego formularza.
	const MAX_ROWS   = 300;

	public static function init() {
		add_action( 'admin_post_rmgr_request_send', array( __CLASS__, 'handle_send' ) );
		add_action( 'wp_ajax_rmgr_request_log', array( __CLASS__, 'ajax_log' ) );
		add_filter( 'rmgr_admin_messages', array( __CLASS__, 'messages' ) );
	}

	public static function messages( $list = array() ) {
		return array_merge(
			(array) $list,
			array(
				'req_sent'     => array( 'success', __( 'Review request sent by email.', 'rm-local-reviews-for-google' ) ),
				'req_reminder' => array( 'success', __( 'Reminder sent by email. The plugin will not send further requests to this person.', 'rm-local-reviews-for-google' ) ),
				'req_fail'     => array( 'error', __( 'The message could not be sent. Check WordPress email (e.g. an SMTP plugin) and try again.', 'rm-local-reviews-for-google' ) ),
				'req_email'    => array( 'error', __( 'Enter a valid customer email address.', 'rm-local-reviews-for-google' ) ),
				'req_consent'  => array( 'error', __( 'Confirm that this is your customer and you may contact them.', 'rm-local-reviews-for-google' ) ),
				'req_recent'   => array( 'error', __( 'This person received a request in the last 7 days. You can send a reminder later.', 'rm-local-reviews-for-google' ) ),
				'req_limit'    => array( 'error', __( 'This person has already received a request and a reminder. We do not send more so as not to put customers off.', 'rm-local-reviews-for-google' ) ),
				'req_daily'    => array( 'error', __( 'Today\'s limit of 50 emails from this form has been used. Try again tomorrow.', 'rm-local-reviews-for-google' ) ),
				'req_nolink'   => array( 'error', __( 'First connect your Google account and choose a business profile – without it there is no review link.', 'rm-local-reviews-for-google' ) ),
			)
		);
	}

	public static function defaults() {
		return array(
			/* translators: {sklep} – site name */
			'subject' => __( 'How would you rate {sklep}? A short review request', 'rm-local-reviews-for-google' ),
			'body'    => __( "Hello {imie},\n\nthank you for choosing {sklep}.\n\nWe would be very grateful if you could take a minute to review us on Google – it helps other customers and us:\n{link}\n\nThank you!\nThe {sklep} team", 'rm-local-reviews-for-google' ),
			'sms'     => __( 'Hello {imie}! Thank you for visiting {sklep}. We would love it if you reviewed us on Google: {link}', 'rm-local-reviews-for-google' ),
		);
	}

	/* ---------- dziennik ---------- */

	private static function log() {
		$l = get_option( self::OPT, array() );
		$l = is_array( $l ) ? $l : array();
		$min = time() - self::KEEP_DAYS * DAY_IN_SECONDS;
		return array_values(
			array_filter(
				$l,
				static function ( $r ) use ( $min ) {
					return is_array( $r ) && (int) ( $r['t'] ?? 0 ) >= $min;
				}
			)
		);
	}

	private static function add_log( array $row ) {
		$l = self::log();
		array_unshift( $l, $row );
		update_option( self::OPT, array_slice( $l, 0, self::MAX_ROWS ), false );
	}

	/** Wcześniejsze prośby e-mail do tego adresu (w okresie KEEP_DAYS). */
	private static function history( $email ) {
		$email = strtolower( $email );
		return array_values(
			array_filter(
				self::log(),
				static function ( $r ) use ( $email ) {
					return 'email' === ( $r['ch'] ?? '' ) && ! empty( $r['ok'] ) && strtolower( (string) ( $r['email'] ?? '' ) ) === $email;
				}
			)
		);
	}

	private static function sent_today() {
		$from = strtotime( 'today', current_time( 'timestamp' ) ) - (int) ( get_option( 'gmt_offset' ) * HOUR_IN_SECONDS ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp
		return count(
			array_filter(
				self::log(),
				static function ( $r ) use ( $from ) {
					return 'email' === ( $r['ch'] ?? '' ) && (int) $r['t'] >= $from;
				}
			)
		);
	}

	/* ---------- treść ---------- */

	private static function safe_name( $name ) {
		$name = preg_replace( '/[^\p{L}\p{M}\s\'’\-]/u', '', (string) $name );
		$name = trim( preg_replace( '/\s+/u', ' ', (string) $name ) );
		return function_exists( 'mb_substr' ) ? mb_substr( $name, 0, 30 ) : substr( $name, 0, 30 );
	}

	private static function fill( $text, $name ) {
		$link = RMGR_Collect::review_url();
		$out  = strtr(
			(string) $text,
			array(
				'{imie}'  => self::safe_name( $name ),
				'{sklep}' => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
				'{link}'  => $link,
			)
		);
		$out = preg_replace( '/ +([,!.])/u', '$1', $out ); // „Dzień dobry !” gdy brak imienia.
		if ( $link && false === strpos( $out, $link ) ) {
			$out .= "\n\n" . $link; // Link musi być zawsze.
		}
		return $out;
	}

	/* ---------- panel ---------- */

	public static function render_card() {
		$url = RMGR_Collect::review_url();
		if ( ! $url ) {
			return;
		}
		$def  = self::defaults();
		$log  = self::log();
		usort(
			$log,
			static function ( $a, $b ) {
				return (int) $b['t'] <=> (int) $a['t'];
			}
		);
		$vars = array(
			'site' => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'link' => $url,
			'sms'  => $def['sms'],
		);
		?>
		<section class="rmgr-card" id="rmgr-z-send">
			<h2 class="rmgr-card__title"><?php esc_html_e( 'Ask a customer for a review', 'rm-local-reviews-for-google' ); ?></h2>
			<p class="rmgr-muted"><?php esc_html_e( 'Send a request by email straight from WordPress or prepare an SMS or WhatsApp message with the review link. Handy if you do not run a WooCommerce shop – e.g. after a visit, a service or a pickup.', 'rm-local-reviews-for-google' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="rmgr-req" id="rmgr-req-form" data-vars="<?php echo esc_attr( wp_json_encode( $vars ) ); ?>" data-log-nonce="<?php echo esc_attr( wp_create_nonce( 'rmgr_request_log' ) ); ?>">
				<input type="hidden" name="action" value="rmgr_request_send">
				<?php wp_nonce_field( 'rmgr_request_send' ); ?>
				<div class="rmgr-field-row">
					<p class="rmgr-field"><label for="rmgr-req-name"><?php esc_html_e( 'Customer first name (optional)', 'rm-local-reviews-for-google' ); ?></label>
						<input type="text" id="rmgr-req-name" name="name" maxlength="40" autocomplete="off"></p>
					<p class="rmgr-field"><label for="rmgr-req-email"><?php esc_html_e( 'Customer email', 'rm-local-reviews-for-google' ); ?></label>
						<input type="email" id="rmgr-req-email" name="email" maxlength="120" autocomplete="off"></p>
					<p class="rmgr-field"><label for="rmgr-req-phone"><?php esc_html_e( 'Phone (for SMS / WhatsApp)', 'rm-local-reviews-for-google' ); ?></label>
						<input type="tel" id="rmgr-req-phone" name="phone" maxlength="20" autocomplete="off" placeholder="+48 600 000 000"></p>
				</div>
				<p class="rmgr-field"><label for="rmgr-req-body"><?php esc_html_e( 'Email text', 'rm-local-reviews-for-google' ); ?></label>
					<textarea id="rmgr-req-body" name="body" rows="8" class="large-text" maxlength="2000"><?php echo esc_textarea( $def['body'] ); ?></textarea>
					<span class="description"><?php esc_html_e( 'Variables: {imie}, {sklep}, {link}. The review link is always added. Do not offer rewards or discounts and do not ask only for good ratings – Google\'s policies forbid it.', 'rm-local-reviews-for-google' ); ?></span></p>
				<p><label><input type="checkbox" name="consent" value="1" id="rmgr-req-consent"> <?php esc_html_e( 'This is my customer and I may contact them about a completed service or purchase.', 'rm-local-reviews-for-google' ); ?></label></p>
				<div class="rmgr-btnrow">
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Send email', 'rm-local-reviews-for-google' ); ?></button>
					<a class="button" id="rmgr-req-sms" href="#" aria-disabled="true"><?php esc_html_e( 'Send SMS', 'rm-local-reviews-for-google' ); ?></a>
					<a class="button" id="rmgr-req-wa" href="#" target="_blank" rel="noopener" aria-disabled="true"><?php esc_html_e( 'Send via WhatsApp', 'rm-local-reviews-for-google' ); ?></a>
					<button type="button" class="button" data-copy-text="#rmgr-req-smstext" data-done="<?php esc_attr_e( 'Copied', 'rm-local-reviews-for-google' ); ?>"><?php esc_html_e( 'Copy SMS text', 'rm-local-reviews-for-google' ); ?></button>
				</div>
				<p class="description" id="rmgr-req-hint"><?php esc_html_e( 'SMS and WhatsApp open a message with ready text on your phone or computer – you send it yourself from your number. Enter a phone number to enable these buttons.', 'rm-local-reviews-for-google' ); ?></p>
				<textarea id="rmgr-req-smstext" class="screen-reader-text" readonly tabindex="-1" aria-hidden="true"></textarea>
				<p class="description"><?php esc_html_e( 'One person gets at most a request and one reminder (not earlier than after 7 days). The sent list is kept for 90 days.', 'rm-local-reviews-for-google' ); ?></p>
			</form>

			<h3 class="rmgr-card__subtitle"><?php esc_html_e( 'Recently sent', 'rm-local-reviews-for-google' ); ?></h3>
			<?php if ( ! $log ) : ?>
				<p class="rmgr-muted"><?php esc_html_e( 'No requests have been sent from this form yet.', 'rm-local-reviews-for-google' ); ?></p>
			<?php else : ?>
				<table class="widefat striped rmgr-table rmgr-req-table">
					<thead><tr><th><?php esc_html_e( 'Date', 'rm-local-reviews-for-google' ); ?></th><th><?php esc_html_e( 'Customer', 'rm-local-reviews-for-google' ); ?></th><th><?php esc_html_e( 'Channel', 'rm-local-reviews-for-google' ); ?></th><th><?php esc_html_e( 'Status', 'rm-local-reviews-for-google' ); ?></th></tr></thead>
					<tbody>
					<?php
					$ch = array(
						'email' => __( 'Email', 'rm-local-reviews-for-google' ),
						'sms'   => __( 'SMS', 'rm-local-reviews-for-google' ),
						'wa'    => __( 'WhatsApp', 'rm-local-reviews-for-google' ),
					);
					foreach ( array_slice( $log, 0, 20 ) as $r ) :
						$who = trim( (string) ( $r['name'] ?? '' ) . ' ' . ( $r['email'] ?? ( $r['phone'] ?? '' ) ) );
						if ( 'email' !== $r['ch'] ) {
							$state = __( 'Message prepared', 'rm-local-reviews-for-google' );
						} elseif ( empty( $r['ok'] ) ) {
							$state = __( 'Sending failed', 'rm-local-reviews-for-google' );
						} else {
							$state = (int) ( $r['n'] ?? 1 ) > 1 ? __( 'Reminder sent', 'rm-local-reviews-for-google' ) : __( 'Sent', 'rm-local-reviews-for-google' );
						}
						?>
						<tr>
							<td data-label="<?php esc_attr_e( 'Date', 'rm-local-reviews-for-google' ); ?>"><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' H:i', (int) $r['t'] ) ); ?></td>
							<td data-label="<?php esc_attr_e( 'Customer', 'rm-local-reviews-for-google' ); ?>"><?php echo esc_html( $who ); ?></td>
							<td data-label="<?php esc_attr_e( 'Channel', 'rm-local-reviews-for-google' ); ?>"><?php echo esc_html( $ch[ $r['ch'] ] ?? $r['ch'] ); ?></td>
							<td data-label="<?php esc_attr_e( 'Status', 'rm-local-reviews-for-google' ); ?>"><?php echo esc_html( $state ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</section>
		<?php
	}

	/* ---------- wysyłka ---------- */

	private static function back( $msg ) {
		wp_safe_redirect( RMGR_App::url( 'collect', array( 'rmgr_msg' => $msg ), 'rmgr-z-send' ) );
		exit;
	}

	public static function handle_send() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission.', 'rm-local-reviews-for-google' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'rmgr_request_send' );
		if ( ! RMGR_Collect::review_url() ) {
			self::back( 'req_nolink' );
		}
		$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		$name  = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		$body  = isset( $_POST['body'] ) ? sanitize_textarea_field( wp_unslash( $_POST['body'] ) ) : '';
		if ( ! is_email( $email ) ) {
			self::back( 'req_email' );
		}
		if ( empty( $_POST['consent'] ) ) {
			self::back( 'req_consent' );
		}
		$hist = self::history( $email );
		if ( count( $hist ) >= self::MAX_PER ) {
			self::back( 'req_limit' );
		}
		if ( $hist && (int) $hist[0]['t'] > time() - self::GAP_DAYS * DAY_IN_SECONDS ) {
			self::back( 'req_recent' );
		}
		if ( self::sent_today() >= self::DAILY_CAP ) {
			self::back( 'req_daily' );
		}
		$def  = self::defaults();
		$body = '' !== trim( $body ) ? ( function_exists( 'mb_substr' ) ? mb_substr( $body, 0, 2000 ) : substr( $body, 0, 2000 ) ) : $def['body'];
		$subj = self::fill( $def['subject'], $name );
		$subj = trim( preg_replace( "/\n.*/s", '', $subj ) ); // Temat bez dopisanego linku.
		$ok   = wp_mail( $email, $subj, self::fill( $body, $name ) );
		$n    = count( $hist ) + 1;
		self::add_log(
			array(
				't'     => time(),
				'ch'    => 'email',
				'email' => $email,
				'name'  => self::safe_name( $name ),
				'ok'    => $ok ? 1 : 0,
				'n'     => $n,
			)
		);
		self::back( $ok ? ( $n > 1 ? 'req_reminder' : 'req_sent' ) : 'req_fail' );
	}

	/** SMS / WhatsApp otwiera się u użytkownika – zapisujemy tylko, że przygotowano wiadomość. */
	public static function ajax_log() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		check_ajax_referer( 'rmgr_request_log', 'nonce' );
		$ch    = isset( $_POST['ch'] ) && 'wa' === sanitize_text_field( wp_unslash( $_POST['ch'] ) ) ? 'wa' : 'sms';
		$phone = isset( $_POST['phone'] ) ? preg_replace( '/[^\d+]/', '', sanitize_text_field( wp_unslash( $_POST['phone'] ) ) ) : '';
		$name  = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		if ( strlen( preg_replace( '/\D/', '', $phone ) ) < 6 ) {
			wp_send_json_error( null, 400 );
		}
		self::add_log(
			array(
				't'     => time(),
				'ch'    => $ch,
				'phone' => substr( $phone, 0, 20 ),
				'name'  => self::safe_name( $name ),
				'ok'    => 1,
			)
		);
		wp_send_json_success();
	}
}
