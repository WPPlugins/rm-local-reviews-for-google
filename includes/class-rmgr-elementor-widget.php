<?php
defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager;

/**
 * Widżet Elementora „Opinie Google” (REDMUSTANG®).
 */
class RMGR_Elementor_Widget extends \Elementor\Widget_Base {

	public function get_name() {
		return 'rm-google-reviews';
	}

	public function get_title() {
		return __( 'Google Reviews', 'rm-local-reviews-for-google' );
	}

	public function get_icon() {
		return 'eicon-rating';
	}

	public function get_categories() {
		return array( 'redmustang', 'general' );
	}

	public function get_keywords() {
		return array( 'opinie', 'google', 'reviews', 'recenze', 'bewertungen', 'redmustang' );
	}

	public function get_style_depends() {
		return array( 'rmgr-front' );
	}

	public function get_script_depends() {
		return array( 'rmgr-front' );
	}

	protected function register_controls() {
		$this->start_controls_section( 'rmgr_content', array( 'label' => __( 'Google Reviews', 'rm-local-reviews-for-google' ) ) );

		$this->add_control(
			'layout',
			array(
				'label'   => __( 'Layout', 'rm-local-reviews-for-google' ),
				'type'    => Controls_Manager::SELECT,
				'default' => '', // Nowy widżet = wygląd wybrany w kreatorze / zakładce Wygląd.
				'options' => RMGR_Integrations::with_inherit( RMGR_Integrations::layout_options() ),
			)
		);
		$this->add_control(
			'theme',
			array(
				'label'   => __( 'Theme', 'rm-local-reviews-for-google' ),
				'type'    => Controls_Manager::SELECT,
				'default' => '',
				'options' => RMGR_Integrations::with_inherit( RMGR_Integrations::theme_options() ),
			)
		);
		$this->add_control(
			'limit',
			array(
				'label'       => __( 'Number of reviews', 'rm-local-reviews-for-google' ),
				'type'        => Controls_Manager::NUMBER,
				'min'         => 0,
				'max'         => 50,
				'default'     => 0,
				'description' => __( '0 = recommended number for the layout (e.g. panel 10, grid 6)', 'rm-local-reviews-for-google' ),
				'condition'   => array( 'layout!' => 'badge' ),
			)
		);
		$this->add_control(
			'min_rating',
			array(
				'label'     => __( 'Minimum rating', 'rm-local-reviews-for-google' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => '',
				'options'   => array(
					''  => __( 'As in plugin settings', 'rm-local-reviews-for-google' ),
					'5' => '5★',
					'4' => __( '4★ and up', 'rm-local-reviews-for-google' ),
					'3' => __( '3★ and up', 'rm-local-reviews-for-google' ),
					'1' => __( 'All', 'rm-local-reviews-for-google' ),
				),
				'condition' => array( 'layout!' => 'badge' ),
			)
		);
		$this->add_control(
			'text_only',
			array(
				'label'        => __( 'Only reviews with text', 'rm-local-reviews-for-google' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'condition'    => array( 'layout!' => 'badge' ),
			)
		);
		$this->add_control(
			'replies',
			array(
				'label'     => __( 'Owner replies', 'rm-local-reviews-for-google' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => '',
				'options'   => array(
					''    => __( 'As in plugin settings', 'rm-local-reviews-for-google' ),
					'yes' => __( 'Show', 'rm-local-reviews-for-google' ),
					'no'  => __( 'Hide', 'rm-local-reviews-for-google' ),
				),
				'condition' => array( 'layout!' => 'badge' ),
			)
		);
		$this->add_control(
			'title',
			array(
				'label'       => __( 'Heading', 'rm-local-reviews-for-google' ),
				'type'        => Controls_Manager::TEXT,
				'placeholder' => RMGR_Render::globals()['title'],
				'condition'   => array( 'layout' => array( '', 'panel', 'quote', 'floating' ) ),
			)
		);
		$this->add_control(
			'position',
			array(
				'label'     => __( 'Badge position', 'rm-local-reviews-for-google' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'left',
				'options'   => array(
					''      => RMGR_Integrations::inherit_label(),
					'left'  => __( 'Bottom left corner', 'rm-local-reviews-for-google' ),
					'right' => __( 'Bottom right corner', 'rm-local-reviews-for-google' ),
				),
				'condition' => array( 'layout' => array( '', 'floating' ) ),
			)
		);
		$this->add_control(
			'name',
			array(
				'label'       => __( 'Name below the rating', 'rm-local-reviews-for-google' ),
				'type'        => Controls_Manager::TEXT,
				'placeholder' => __( 'As in plugin settings', 'rm-local-reviews-for-google' ),
			)
		);
		$this->add_control(
			'rmgr_settings_link',
			array(
				'type' => Controls_Manager::RAW_HTML,
				'raw'  => '<p>' . esc_html__( '“Inherit from plugin settings” = appearance from the Google Reviews → Appearance tab.', 'rm-local-reviews-for-google' ) . '</p><a href="' . esc_url( RMGR_App::url( 'appearance' ) ) . '" target="_blank">' . esc_html__( 'Default appearance, colours and filters →', 'rm-local-reviews-for-google' ) . '</a>',
			)
		);

		$this->end_controls_section();
	}

	protected function render() {
		$s    = $this->get_settings_for_display();
		$atts = array(
			'layout'    => (string) ( $s['layout'] ?? '' ),
			'theme'     => (string) ( $s['theme'] ?? '' ),
			'limit'     => (int) ( $s['limit'] ?? 0 ),
			'text_only' => ( 'yes' === ( $s['text_only'] ?? '' ) ) ? 1 : 0,
			'name'      => (string) ( $s['name'] ?? '' ),
			'position'  => (string) ( $s['position'] ?? 'left' ),
			'replies'   => 'yes' === ( $s['replies'] ?? '' ) ? '1' : ( 'no' === ( $s['replies'] ?? '' ) ? '0' : '' ),
		);
		if ( ! empty( $s['min_rating'] ) ) {
			$atts['min_rating'] = (int) $s['min_rating'];
		}
		if ( ! empty( $s['title'] ) ) {
			$atts['title'] = $s['title'];
		}
		$html = RMGR_Render::shortcode( $atts );
		if ( '' === $html && \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
			$html = RMGR_Render::admin_notice( empty( RMGR_Plugin::data()['place'] ) ? 'noplace' : 'filtered' );
		}
		echo wp_kses( $html, RMGR_Render::allowed_html() );
	}
}
