<?php
/**
 * Registrierung der Custom Post Types.
 *
 * @package flz_ibf_anmeldung
 */

defined( 'ABSPATH' ) || exit;

/**
 * CPTs flzibf_fortbildung (öffentlich) und flzibf_anmeldung (nur intern).
 */
final class Flzibf_Post_Types {

	/**
	 * Registriert beide Post Types.
	 */
	public static function register(): void {
		register_post_type(
			Flzibf_Store::CPT_FORTBILDUNG,
			array(
				'labels'              => array(
					'name'          => __( 'Fortbildungen', 'flz-ibf-anmeldung' ),
					'singular_name' => __( 'Fortbildung', 'flz-ibf-anmeldung' ),
					'add_new_item'  => __( 'Neue Fortbildung', 'flz-ibf-anmeldung' ),
					'edit_item'     => __( 'Fortbildung bearbeiten', 'flz-ibf-anmeldung' ),
				),
				'public'              => true,
				'show_ui'             => true,
				'show_in_menu'        => true,
				// show_in_rest: Block-Editor (Gutenberg) für Fortbildungen nutzbar.
				'show_in_rest'        => true,
				'menu_icon'           => 'dashicons-welcome-learn-more',
				'supports'            => array( 'title', 'editor' ),
				'has_archive'         => true,
				'rewrite'             => array( 'slug' => 'fortbildung' ),
				'capability_type'     => 'post',
				'map_meta_cap'        => true,
			)
		);

		register_post_type(
			Flzibf_Store::CPT_ANMELDUNG,
			array(
				'labels'              => array(
					'name'          => __( 'Anmeldungen', 'flz-ibf-anmeldung' ),
					'singular_name' => __( 'Anmeldung', 'flz-ibf-anmeldung' ),
				),
				'public'              => false,
				'publicly_queryable'  => false,
				'show_ui'             => false,
				'exclude_from_search' => true,
				'show_in_menu'        => false,
				'show_in_rest'        => false,
				'supports'            => array( 'title' ),
				'capability_type'     => 'post',
				'map_meta_cap'        => true,
			)
		);
	}
}
