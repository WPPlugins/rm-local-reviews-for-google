<?php
defined( 'ABSPATH' ) || exit;

/**
 * Strona „Pomoc”: dokumentacja wtyczki w panelu WordPress.
 */
class RMGR_Help {

	const SLUG = 'rmgr-pomoc';

	public static function init() {
		add_filter( 'plugin_row_meta', array( __CLASS__, 'row_meta' ), 10, 2 );
	}

	public static function url( $anchor = '' ) {
		return RMGR_App::url( 'help', array(), $anchor );
	}

	/** Artykuł pomocy pasujący do zakładki (pomoc kontekstowa). */
	public static function topic_for( $tab ) {
		$map = array(
			'overview'   => 'jak-dziala',
			'reviews'    => 'ustawienia',
			'appearance' => 'wstawianie',
			'collect'    => 'zbieranie',
			'settings'   => 'konfiguracja',
			'wizard'     => 'konfiguracja',
		);
		return $map[ $tab ] ?? '';
	}

	public static function row_meta( $links, $file ) {
		if ( plugin_basename( RMGR_FILE ) === $file ) {
			$links[] = '<a href="' . esc_url( RMGR_Wizard::url() ) . '">' . esc_html__( 'Setup wizard', 'rm-local-reviews-for-google' ) . '</a>';
			$links[] = '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Help', 'rm-local-reviews-for-google' ) . '</a>';
		}
		return $links;
	}

	private static function a( $url, $text ) {
		return '<a href="' . esc_url( $url ) . '">' . esc_html( $text ) . '</a>';
	}

	public static function page() {
		$settings = RMGR_App::url( 'settings' );
		$collect  = RMGR_App::url( 'collect' );
		$allowed  = array(
			'a'      => array( 'href' => array(), 'target' => array(), 'rel' => array() ),
			'code'   => array(),
			'strong' => array(),
			'em'     => array(),
			'br'     => array(),
		);
		$toc = array(
			'jak-dziala'  => __( 'How the plugin works', 'rm-local-reviews-for-google' ),
			'konfiguracja' => __( 'First setup', 'rm-local-reviews-for-google' ),
			'wstawianie'  => __( 'Adding reviews to your site', 'rm-local-reviews-for-google' ),
			'ustawienia'  => __( 'Settings and managing reviews', 'rm-local-reviews-for-google' ),
			'wyglad'      => __( 'Default appearance and inheritance', 'rm-local-reviews-for-google' ),
			'zbieranie'   => __( 'Collecting new reviews', 'rm-local-reviews-for-google' ),
			'pro'         => __( 'Pro version: all reviews and replies', 'rm-local-reviews-for-google' ),
			'prywatnosc'  => __( 'Google connection and privacy', 'rm-local-reviews-for-google' ),
			'faq'         => __( 'Troubleshooting and FAQ', 'rm-local-reviews-for-google' ),
		);
		?>
		<div class="rmgr-help">
			<div class="rmgr-card rmgr-help__top">
				<div class="rmgr-help__search" role="search">
					<label for="rmgr-help-q"><strong><?php esc_html_e( 'Search help', 'rm-local-reviews-for-google' ); ?></strong></label>
					<input type="search" id="rmgr-help-q" class="regular-text" placeholder="<?php esc_attr_e( 'e.g. QR, cache, reply', 'rm-local-reviews-for-google' ); ?>" autocomplete="off" data-rmgr-help-search aria-describedby="rmgr-help-count">
					<p id="rmgr-help-count" class="rmgr-muted" aria-live="polite" data-none="<?php esc_attr_e( 'Nothing found. Try a different word or write to us: plugins@redmustang.pl', 'rm-local-reviews-for-google' ); ?>" data-some="<?php /* translators: %d: number of matching help topics. */ esc_attr_e( 'Topics found: %d', 'rm-local-reviews-for-google' ); ?>"></p>
				</div>
				<p class="rmgr-btnrow">
					<a class="button button-primary" href="<?php echo esc_url( RMGR_Wizard::url() ); ?>"><?php esc_html_e( 'Run the setup wizard', 'rm-local-reviews-for-google' ); ?></a>
					<a class="button" href="<?php echo esc_url( $settings ); ?>"><?php esc_html_e( 'Settings', 'rm-local-reviews-for-google' ); ?></a>
				</p>
			</div>
			<ol class="rmgr-help__toc">
				<?php foreach ( $toc as $id => $label ) : ?>
					<li><a href="#<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></a></li>
				<?php endforeach; ?>
			</ol>

			<section id="jak-dziala">
				<h2><?php echo esc_html( $toc['jak-dziala'] ); ?></h2>
				<p><?php esc_html_e( 'You connect the plugin to the Google account that manages your business profile. Every 2 weeks (and whenever you click “Fetch reviews now”) the plugin fetches reviews and keeps a copy in the WordPress database (at most 30 days). The site displays this copy, so it stays fast and does not query Google on every visit.', 'rm-local-reviews-for-google' ); ?></p>
				<table class="widefat striped">
					<thead><tr><th></th><th>Free</th><th>Pro</th></tr></thead>
					<tbody>
						<tr><td><?php esc_html_e( 'Data source', 'rm-local-reviews-for-google' ); ?></td><td colspan="2"><?php esc_html_e( 'Your Google Business Profile (Business Profile API) – sign in with Google, no API key', 'rm-local-reviews-for-google' ); ?></td></tr>
						<tr><td><?php esc_html_e( 'Number of reviews', 'rm-local-reviews-for-google' ); ?></td><td><?php esc_html_e( '10 newest', 'rm-local-reviews-for-google' ); ?></td><td><?php esc_html_e( 'all', 'rm-local-reviews-for-google' ); ?></td></tr>
						<tr><td><?php esc_html_e( 'Cost on Google\'s side', 'rm-local-reviews-for-google' ); ?></td><td colspan="2"><?php esc_html_e( 'none – you don\'t need a Google Cloud account or a card', 'rm-local-reviews-for-google' ); ?></td></tr>
						<tr><td><?php esc_html_e( 'Owner replies', 'rm-local-reviews-for-google' ); ?></td><td>–</td><td><?php esc_html_e( 'display and reply from the dashboard', 'rm-local-reviews-for-google' ); ?></td></tr>
						<tr><td><?php esc_html_e( 'Statistics', 'rm-local-reviews-for-google' ); ?></td><td><?php esc_html_e( 'from 10 reviews', 'rm-local-reviews-for-google' ); ?></td><td><?php esc_html_e( 'full', 'rm-local-reviews-for-google' ); ?></td></tr>
					</tbody>
				</table>
			</section>

			<section id="konfiguracja">
				<h2><?php echo esc_html( $toc['konfiguracja'] ); ?></h2>
				<p><?php echo wp_kses( sprintf( /* translators: %s: link */ __( 'Easiest: %s – it will guide you through everything in about 3 minutes. Manually:', 'rm-local-reviews-for-google' ), self::a( RMGR_Wizard::url(), __( 'setup wizard', 'rm-local-reviews-for-google' ) ) ), $allowed ); ?></p>
				<ol>
					<li><?php echo wp_kses( sprintf( /* translators: %s: link */ __( 'Open %s and click “Connect with Google”.', 'rm-local-reviews-for-google' ), self::a( $settings, __( 'Google Reviews → Settings', 'rm-local-reviews-for-google' ) ) ), $allowed ); ?></li>
					<li><?php esc_html_e( 'Sign in with the Google account that owns or manages the business profile and accept access to the Business Profile.', 'rm-local-reviews-for-google' ); ?></li>
					<li><?php esc_html_e( 'When you return, choose your business from the list of business profiles (there is a search box) and confirm. Reviews will be fetched straight away.', 'rm-local-reviews-for-google' ); ?></li>
				</ol>
				<p><?php esc_html_e( 'An agency manages the client\'s profile? The client can add the agency\'s account as a manager of the profile in Google Business Profile – then you connect the plugin with your own account.', 'rm-local-reviews-for-google' ); ?></p>
			</section>

			<section id="wstawianie">
				<h2><?php echo esc_html( $toc['wstawianie'] ); ?></h2>
				<p><strong>Elementor:</strong> <?php esc_html_e( 'the “Google Reviews” widget in the REDMUSTANG® category.', 'rm-local-reviews-for-google' ); ?><br>
				<strong><?php esc_html_e( 'Block editor:', 'rm-local-reviews-for-google' ); ?></strong> <?php esc_html_e( 'the “Google Reviews” block.', 'rm-local-reviews-for-google' ); ?><br>
				<strong>Shortcode:</strong> <code>[rm_google_reviews]</code> – <?php esc_html_e( 'works with any theme and page builder.', 'rm-local-reviews-for-google' ); ?></p>
				<table class="widefat striped">
					<thead><tr><th><?php esc_html_e( 'Parameter', 'rm-local-reviews-for-google' ); ?></th><th><?php esc_html_e( 'Values', 'rm-local-reviews-for-google' ); ?></th><th><?php esc_html_e( 'Example', 'rm-local-reviews-for-google' ); ?></th></tr></thead>
					<tbody>
						<tr><td><code>layout</code></td><td><?php esc_html_e( 'panel (rating + rotating reviews), carousel (card carousel), grid, masonry, list, quote (one large review), badge, floating (floating badge in the corner)', 'rm-local-reviews-for-google' ); ?></td><td><code>layout="grid"</code></td></tr>
						<tr><td><code>theme</code></td><td><?php esc_html_e( 'light (REDMUSTANG light), soft (light soft), minimal (light minimal), dark', 'rm-local-reviews-for-google' ); ?></td><td><code>theme="dark"</code></td></tr>
						<tr><td><code>limit</code></td><td><?php esc_html_e( 'number of reviews, 0 = recommended for the layout (panel 10, carousel 12, grid 6, masonry 9, list 5, quote 8)', 'rm-local-reviews-for-google' ); ?></td><td><code>limit="6"</code></td></tr>
						<tr><td><code>min_rating</code></td><td><?php esc_html_e( 'minimum rating 1–5', 'rm-local-reviews-for-google' ); ?></td><td><code>min_rating="4"</code></td></tr>
						<tr><td><code>text_only</code></td><td><?php esc_html_e( '1 = only reviews with text', 'rm-local-reviews-for-google' ); ?></td><td><code>text_only="1"</code></td></tr>
						<tr><td><code>replies</code></td><td><?php esc_html_e( 'owner replies: empty = as in settings, 1 = show, 0 = hide', 'rm-local-reviews-for-google' ); ?></td><td><code>replies="0"</code></td></tr>
						<tr><td><code>position</code></td><td><?php esc_html_e( 'floating badge: left (left corner) or right (right corner)', 'rm-local-reviews-for-google' ); ?></td><td><code>position="right"</code></td></tr>
						<tr><td><code>title</code></td><td><?php esc_html_e( 'heading above the rating', 'rm-local-reviews-for-google' ); ?></td><td><code>title="What our customers say"</code></td></tr>
						<tr><td><code>name</code></td><td><?php esc_html_e( 'your own business name instead of the name from Google', 'rm-local-reviews-for-google' ); ?></td><td><code>name="Rose Flower Shop"</code></td></tr>
					</tbody>
				</table>
			</section>

			<section id="ustawienia">
				<h2><?php echo esc_html( $toc['ustawienia'] ); ?></h2>
				<ul>
					<li><strong><?php esc_html_e( 'Filters:', 'rm-local-reviews-for-google' ); ?></strong> <?php esc_html_e( 'minimum rating and “only with text” apply to the whole site; you can change them for a single place in the widget and shortcode.', 'rm-local-reviews-for-google' ); ?></li>
					<li><strong><?php esc_html_e( 'Hiding:', 'rm-local-reviews-for-google' ); ?></strong> <?php esc_html_e( 'in the Reviews tab, select reviews and choose “Hide” (or open a review and change its visibility). The status next to a review tells you whether it is visible, hidden, skipped by a filter or beyond the widget limit. Nothing changes on Google.', 'rm-local-reviews-for-google' ); ?></li>
					<li><strong><?php esc_html_e( 'Reviews from other sources:', 'rm-local-reviews-for-google' ); ?></strong> <?php esc_html_e( 'Reviews tab → “Add review manually” – Facebook, e-mail, Booking, ZnanyLekarz and others. They are displayed with a source label and do not change the Google rating. Only add genuine reviews, with the author’s consent.', 'rm-local-reviews-for-google' ); ?></li>
					<li><strong><?php esc_html_e( 'Photos on the server:', 'rm-local-reviews-for-google' ); ?></strong> <?php esc_html_e( 'optionally saves author photos on your server (faster loading, no requests to Google on each visit).', 'rm-local-reviews-for-google' ); ?></li>
					<li><strong><?php esc_html_e( 'Notifications:', 'rm-local-reviews-for-google' ); ?></strong> <?php esc_html_e( 'an e-mail about every new review; for a rating of 3★ or lower with a note to reply the same day. The “Send test” button checks whether e-mail from the server is delivered.', 'rm-local-reviews-for-google' ); ?></li>
				</ul>
			</section>

			<section id="wyglad">
				<h2><?php echo esc_html( $toc['wyglad'] ); ?></h2>
				<p><?php esc_html_e( 'In the Appearance tab you set the default layout, theme, heading, number of reviews, filters and colours. The preview updates instantly (also in phone view), and you save with the “Save appearance” button.', 'rm-local-reviews-for-google' ); ?></p>
				<ul>
					<li><?php echo wp_kses( __( 'The shortcode <code>[rm_google_reviews]</code> without parameters uses the default appearance. Parameters (e.g. <code>layout="grid"</code>) change it only in that one place.', 'rm-local-reviews-for-google' ), $allowed ); ?></li>
					<li><?php esc_html_e( 'In the block and the Elementor widget, choose “Inherit from plugin settings” so that changes in the Appearance tab apply everywhere at once. Widgets with their own settings are not affected.', 'rm-local-reviews-for-google' ); ?></li>
					<li><?php esc_html_e( 'When no review matches the filters, visitors do not see an empty box, and the administrator sees an explanation in its place (e.g. “3 below the minimum rating”).', 'rm-local-reviews-for-google' ); ?></li>
					<li><?php esc_html_e( '“Reset appearance” restores the factory appearance settings – it does not delete reviews or the Google connection.', 'rm-local-reviews-for-google' ); ?></li>
				</ul>
			</section>

			<section id="zbieranie">
				<h2><?php echo esc_html( $toc['zbieranie'] ); ?></h2>
				<p><?php echo wp_kses( sprintf( /* translators: %s: link */ __( 'Everything on the %s page:', 'rm-local-reviews-for-google' ), self::a( $collect, __( 'Google Reviews → Collect reviews', 'rm-local-reviews-for-google' ) ) ), $allowed ); ?></p>
				<ul>
					<li><?php esc_html_e( 'a link that opens the Google review window directly, and a QR code (PNG for the web, SVG for print),', 'rm-local-reviews-for-google' ); ?></li>
					<li><?php esc_html_e( 'an A6 card to print – at the till, in the parcel, at reception,', 'rm-local-reviews-for-google' ); ?></li>
					<li><?php esc_html_e( 'a request sent to a specific customer – an email from the plugin or a ready SMS / WhatsApp message with the link (at most a request and one reminder per person),', 'rm-local-reviews-for-google' ); ?></li>
					<li><?php echo wp_kses( __( 'a button for your site: <code>[rm_review_button]</code>, with your own text <code>text="Rate us"</code>, with a QR code <code>qr="1"</code>,', 'rm-local-reviews-for-google' ), $allowed ); ?></li>
					<li><?php esc_html_e( 'WooCommerce: an automatic e-mail asking for a review a few days after the order is completed. By default only to customers who ticked consent at checkout.', 'rm-local-reviews-for-google' ); ?></li>
					<li><?php esc_html_e( 'The request queue shows the status of each message (scheduled, sent, no consent, error, expired, cancelled). Sending can be paused and resumed; pending requests go out gradually (at most 20 per hour), and very late ones are not sent.', 'rm-local-reviews-for-google' ); ?></li>
					<li><?php esc_html_e( 'After changing the Google business profile, print the QR codes and cards again – the old ones lead to the previous business profile. The plugin will remind you with a warning.', 'rm-local-reviews-for-google' ); ?></li>
				</ul>
				<p><strong><?php esc_html_e( 'Google rules:', 'rm-local-reviews-for-google' ); ?></strong> <?php esc_html_e( 'ask all customers for a review (not only the happy ones) and do not offer anything in return – Google may remove reviews or suspend the profile for this.', 'rm-local-reviews-for-google' ); ?></p>
			</section>

			<section id="pro">
				<h2><?php echo esc_html( $toc['pro'] ); ?></h2>
				<p><?php esc_html_e( 'The optional RM Local Reviews for Google Pro add-on uses the paid plan of the RM Local service: it fetches all reviews and owner replies and can refresh them as often as every hour. The Google connection stays the same – you do not configure anything again.', 'rm-local-reviews-for-google' ); ?></p>
				<p><?php esc_html_e( 'After opening a review in the Reviews tab, you can write a reply, save a draft or publish it on Google. If someone has changed the reply on Google in the meantime, the plugin will show both versions and ask whether to replace it. Statistics in the Overview additionally show the share of reviews with a reply and the response time.', 'rm-local-reviews-for-google' ); ?></p>
				<p><a class="button button-primary" href="https://plugins.redmustang.pl/rm-google-reviews/" target="_blank" rel="noopener"><?php esc_html_e( 'Get Pro', 'rm-local-reviews-for-google' ); ?> →</a></p>
			</section>

			<section id="prywatnosc">
				<h2><?php echo esc_html( $toc['prywatnosc'] ); ?></h2>
				<ul>
					<li><?php esc_html_e( 'You sign in on Google\'s page. The plugin never sees your password.', 'rm-local-reviews-for-google' ); ?></li>
					<li><?php esc_html_e( 'The connection is handled by the RM Local service by REDMUSTANG (plugins.redmustang.pl). It stores encrypted access to your business profile and your site address. It does not store reviews – it only passes them to your site.', 'rm-local-reviews-for-google' ); ?></li>
					<li><?php esc_html_e( 'The plugin uses this access only to fetch reviews and business profile information and, in the Pro version, to publish replies that you write and approve yourself.', 'rm-local-reviews-for-google' ); ?></li>
					<li><?php esc_html_e( 'The copy of reviews on your site is refreshed automatically every 2 weeks. If it cannot be refreshed for 30 days (e.g. after disconnecting the account), the plugin deletes it.', 'rm-local-reviews-for-google' ); ?></li>
					<li><?php echo wp_kses( __( 'You can revoke access with the “Disconnect” button in the settings, by deleting the plugin or in your <a href="https://myaccount.google.com/permissions" target="_blank" rel="noopener">Google account settings</a>.', 'rm-local-reviews-for-google' ), $allowed ); ?></li>
					<li><?php echo wp_kses( sprintf( /* translators: 1: privacy policy link, 2: terms link */ __( 'Details: %1$s and %2$s.', 'rm-local-reviews-for-google' ), '<a href="' . esc_url( RMGR_Connect::privacy_url() ) . '" target="_blank" rel="noopener">' . esc_html__( 'privacy policy', 'rm-local-reviews-for-google' ) . '</a>', '<a href="' . esc_url( RMGR_Connect::terms_url() ) . '" target="_blank" rel="noopener">' . esc_html__( 'terms', 'rm-local-reviews-for-google' ) . '</a>' ), $allowed ); ?></li>
				</ul>
			</section>

			<section id="faq">
				<h2><?php echo esc_html( $toc['faq'] ); ?></h2>
				<details><summary><?php esc_html_e( 'I only see 10 reviews but I have more', 'rm-local-reviews-for-google' ); ?></summary><p><?php esc_html_e( 'The free version shows the 10 newest reviews. The Pro version fetches all reviews. The rating and total number of reviews are always up to date.', 'rm-local-reviews-for-google' ); ?></p></details>
				<details><summary><?php esc_html_e( 'The list of business profiles is empty', 'rm-local-reviews-for-google' ); ?></summary><p><?php esc_html_e( 'You signed in with an account that does not manage the profile. Click “Disconnect”, then “Connect with Google” and choose the right account. Check in Google Business Profile (business.google.com) that this account is an owner or manager.', 'rm-local-reviews-for-google' ); ?></p></details>
				<details><summary><?php esc_html_e( 'How much does it cost in Google?', 'rm-local-reviews-for-google' ); ?></summary><p><?php esc_html_e( 'Nothing. You don\'t need a Google Cloud account, an API key or a payment card.', 'rm-local-reviews-for-google' ); ?></p></details>
				<details><summary><?php esc_html_e( 'A new review does not appear on the site', 'rm-local-reviews-for-google' ); ?></summary><p><?php esc_html_e( 'Reviews refresh automatically every 2 weeks; to refresh immediately, use the “Fetch reviews now” button at the top of the dashboard. If you use a cache plugin (LiteSpeed, WP Rocket, etc.) or a CDN, clear the page cache. Also check the filters (minimum rating, only reviews with text).', 'rm-local-reviews-for-google' ); ?></p></details>
				<details><summary><?php esc_html_e( 'Author photos are not shown', 'rm-local-reviews-for-google' ); ?></summary><p><?php esc_html_e( 'Some people have no photo in Google – then we show their initial. If all photos are missing, enable “Save photos on the server” or check whether a security plugin blocks images from Google servers.', 'rm-local-reviews-for-google' ); ?></p></details>
				<details><summary><?php esc_html_e( 'The design clashes with my theme', 'rm-local-reviews-for-google' ); ?></summary><p><?php esc_html_e( 'Choose the “Dark” theme on a dark background and change the button colour in the Appearance tab. The plugin overrides common theme styles (e.g. Hello Elementor) for buttons; if something still looks off, write to us with your site address.', 'rm-local-reviews-for-google' ); ?></p></details>
				<details><summary><?php esc_html_e( 'Notification e-mails do not arrive', 'rm-local-reviews-for-google' ); ?></summary><p><?php esc_html_e( 'In the Settings tab, click “Send test”. If it does not arrive (check spam too), the server is not sending mail correctly – install an SMTP plugin (e.g. WP Mail SMTP) and configure your business mailbox.', 'rm-local-reviews-for-google' ); ?></p></details>
				<details><summary><?php esc_html_e( 'Is this compliant with GDPR and Google rules?', 'rm-local-reviews-for-google' ); ?></summary><p><?php esc_html_e( 'Reviews are public on Google, and the plugin shows them with the source marked and a link to Google. Reviewer names and photos are personal data – mention displaying Google reviews in your privacy policy. Send review requests after a purchase only with the customer\'s consent. More in the “Google connection and privacy” section.', 'rm-local-reviews-for-google' ); ?></p></details>
				<details><summary><?php esc_html_e( 'What happens when I delete the plugin?', 'rm-local-reviews-for-google' ); ?></summary><p><?php esc_html_e( 'Deactivation stops refreshing. Deleting removes the settings, stored reviews and photos and revokes the Google connection. Reviews on Google stay unchanged.', 'rm-local-reviews-for-google' ); ?></p></details>
				<p><?php echo wp_kses( __( 'No answer here? Write to: <a href="mailto:plugins@redmustang.pl">plugins@redmustang.pl</a> – include your site address and a screenshot.', 'rm-local-reviews-for-google' ), $allowed ); ?></p>
			</section>
		</div>
		<?php
	}
}
