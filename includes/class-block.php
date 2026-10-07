<?php
/**
 * "Legba Form" block for the block editor (rendered on the server).
 *
 * @package LegbaForm
 */

namespace LegbaForm;

defined( 'ABSPATH' ) || exit;

/**
 * Block.
 */
class Block {

	/**
	 * Hooks.
	 */
	public static function hooks() {
		add_action( 'init', array( __CLASS__, 'register' ) );
	}

	/**
	 * Registers the block and its editor script.
	 */
	public static function register() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		wp_register_script( 'lgf-block', LEGBA_FORM_URL . 'assets/js/block.js', array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-server-side-render', 'wp-i18n' ), LEGBA_FORM_VERSION, true );
		register_block_type(
			'legba-form/form',
			array(
				'api_version'     => 2,
				'title'           => 'Legba Form',
				'category'        => 'widgets',
				'icon'            => 'feedback',
				'editor_script'   => 'lgf-block',
				'render_callback' => array( __CLASS__, 'render' ),
				'attributes'      => array(
					'id'    => array(
						'type'    => 'number',
						'default' => 0,
					),
					'title' => array(
						'type'    => 'string',
						'default' => '',
					),
				),
			)
		);
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'editor_data' ) );
	}

	/**
	 * List of forms and texts for the block.
	 */
	public static function editor_data() {
		$forms = array();
		foreach ( Forms::all() as $p ) {
			$forms[] = array(
				'value' => (int) $p->ID,
				'label' => $p->post_title . ( 'publish' === $p->post_status ? '' : ' (' . __( 'draft', 'legba-form' ) . ')' ),
			);
		}
		Assets::register();
		wp_enqueue_style( 'lgf-front' );
		wp_localize_script(
			'lgf-block',
			'lgfBlock',
			array(
				'forms'   => $forms,
				'newUrl'  => esc_url_raw( admin_url( 'admin.php?page=lgf-new' ) ),
				'editUrl' => esc_url_raw( admin_url( 'admin.php?page=' . Builder::PAGE . '&form=' ) ),
				'i18n'    => array(
					'title'     => __( 'Legba Form', 'legba-form' ),
					'choose'    => __( 'Choose a form', 'legba-form' ),
					'none'      => __( 'You have no form yet.', 'legba-form' ),
					'create'    => __( 'Create a form', 'legba-form' ),
					'edit'      => __( 'Edit this form', 'legba-form' ),
					'showTitle' => __( 'Form title', 'legba-form' ),
					'default'   => __( 'As set in the form', 'legba-form' ),
					'yes'       => __( 'Show', 'legba-form' ),
					'no'        => __( 'Hide', 'legba-form' ),
					'settings'  => __( 'Form', 'legba-form' ),
				),
			)
		);
	}

	/**
	 * Server rendering.
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function render( $atts ) {
		$id = isset( $atts['id'] ) ? absint( $atts['id'] ) : 0;
		if ( ! $id ) {
			return '';
		}
		$title = isset( $atts['title'] ) && in_array( $atts['title'], array( 'yes', 'no' ), true ) ? $atts['title'] : '';
		return Renderer::render( $id, array( 'title' => $title ) );
	}
}
