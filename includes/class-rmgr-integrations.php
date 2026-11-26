<?php
defined( 'ABSPATH' ) || exit;

/**
 * Integracje z edytorami: widżet Elementora i blok Gutenberga.
 * Oba korzystają z tego samego renderowania co shortcode.
 */
class RMGR_Integrations {

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_block' ) );
		add_action( 'elementor/elements/categories_registered', array( __CLASS__, 'elementor_category' ) );
		add_action( 'elementor/widgets/register', array( __CLASS__, 'elementor_widget' ) );
		add_action( 'elementor/frontend/after_register_scripts', array( 'RMGR_Render', 'register_assets' ) );
		add_action( 'elementor/frontend/after_register_styles', array( 'RMGR_Render', 'register_assets' ) );
	}

	/** Opcja „dziedzicz” – pusta wartość = domyślny wygląd z zakładki „Wygląd”. */
	public static function inherit_label() {
		return __( 'Inherit from plugin settings', 'rm-local-reviews-for-google' );
	}

	/** Opcje z pozycją „Dziedzicz” na początku (blok, Elementor). */
	public static function with_inherit( array $opts ) {
		return array( '' => self::inherit_label() ) + $opts;
	}

	/** Opcje wspólne dla widżetu i bloku. */
	public static function layout_options() {
		return array(
			'panel'    => __( 'Panel: rating + scrolling reviews', 'rm-local-reviews-for-google' ),
			'carousel' => __( 'Card carousel (several reviews side by side)', 'rm-local-reviews-for-google' ),
			'grid'     => __( 'Card grid', 'rm-local-reviews-for-google' ),
			'masonry'  => __( 'Masonry (cards of different heights)', 'rm-local-reviews-for-google' ),
			'list'     => __( 'Review list', 'rm-local-reviews-for-google' ),
			'quote'    => __( 'Quote: one large review in the centre', 'rm-local-reviews-for-google' ),
			'badge'    => __( 'Rating badge', 'rm-local-reviews-for-google' ),
			'floating' => __( 'Floating badge in the page corner (with review list)', 'rm-local-reviews-for-google' ),
		);
	}

	public static function theme_options() {
		return array(
			'light'   => __( 'Light – REDMUSTANG (black borders)', 'rm-local-reviews-for-google' ),
			'soft'    => __( 'Light – soft (rounded cards, shadow)', 'rm-local-reviews-for-google' ),
			'minimal' => __( 'Light – minimal (no borders)', 'rm-local-reviews-for-google' ),
			'dark'    => __( 'Dark', 'rm-local-reviews-for-google' ),
		);
	}

	/* ---------- Gutenberg ---------- */

	public static function register_block() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		RMGR_Render::register_assets();
		wp_register_script(
			'rmgr-block',
			RMGR_URL . 'assets/rmgr-block.js',
			array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-server-side-render', 'wp-i18n' ),
			RMGR_VERSION,
			true
		);
		if ( function_exists( 'wp_set_script_translations' ) ) {
			wp_set_script_translations( 'rmgr-block', 'rm-local-reviews-for-google' );
		}
		wp_localize_script(
			'rmgr-block',
			'RMGR_BLOCK',
			array(
				'layouts' => self::with_inherit( self::layout_options() ),
				'themes'  => self::with_inherit( self::theme_options() ),
				'title'   => RMGR_Render::globals()['title'],
				'inherit' => self::inherit_label(),
			)
		);

		register_block_type(
			'redmustang/google-reviews',
			array(
				'api_version'     => 2,
				'editor_script'   => 'rmgr-block',
				'style'           => 'rmgr-front',
				'render_callback' => array( __CLASS__, 'render_block' ),
				'attributes'      => array(
					'layout'    => array( 'type' => 'string', 'default' => '' ),
					'theme'     => array( 'type' => 'string', 'default' => '' ),
					'limit'     => array( 'type' => 'number', 'default' => 0 ),
					'minRating' => array( 'type' => 'number', 'default' => 0 ),
					'textOnly'  => array( 'type' => 'boolean', 'default' => true ),
					'title'     => array( 'type' => 'string', 'default' => '' ),
					'name'      => array( 'type' => 'string', 'default' => '' ),
					'position'  => array( 'type' => 'string', 'default' => 'left' ),
					'replies'   => array( 'type' => 'string', 'default' => '' ),
				),
			)
		);
	}

	public static function render_block( $a ) {
		$atts = array(
			'layout'    => (string) ( $a['layout'] ?? '' ), // Puste = wygląd z zakładki Wygląd / kreatora.
			'theme'     => (string) ( $a['theme'] ?? '' ),
			'limit'     => (int) ( $a['limit'] ?? 0 ),
			'text_only' => ! empty( $a['textOnly'] ) ? 1 : 0,
			'name'      => (string) ( $a['name'] ?? '' ),
			'position'  => (string) ( $a['position'] ?? 'left' ),
			'replies'   => 'yes' === ( $a['replies'] ?? '' ) ? '1' : ( 'no' === ( $a['replies'] ?? '' ) ? '0' : '' ),
		);
		if ( ! empty( $a['minRating'] ) ) {
			$atts['min_rating'] = (int) $a['minRating'];
		}
		if ( '' !== (string) ( $a['title'] ?? '' ) ) {
			$atts['title'] = $a['title'];
		}
		$html = RMGR_Render::shortcode( $atts );
		if ( '' === $html && defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return RMGR_Render::admin_notice( empty( RMGR_Plugin::data()['place'] ) ? 'noplace' : 'filtered' );
		}
		return $html;
	}

	/* ---------- Elementor ---------- */

	public static function elementor_category( $manager ) {
		$manager->add_category(
			'redmustang',
			array(
				'title' => 'REDMUSTANG®',
				'icon'  => 'fa fa-star',
			)
		);
	}

	public static function elementor_widget( $widgets_manager ) {
		if ( ! class_exists( '\Elementor\Widget_Base' ) ) {
			return;
		}
		require_once RMGR_DIR . 'includes/class-rmgr-elementor-widget.php';
		$widgets_manager->register( new RMGR_Elementor_Widget() );
	}
}
