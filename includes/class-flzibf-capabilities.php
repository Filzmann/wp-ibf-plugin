<?php
/**
 * Rolle und Capability für die IBF-Verwaltung.
 *
 * @package flz_ibf_anmeldung
 */

defined( 'ABSPATH' ) || exit;

/**
 * Verwaltet die Capability `flzibf_verwaltung` und die Rolle `flzibf_verwalter`.
 */
final class Flzibf_Capabilities {

	const CAP          = 'flzibf_verwaltung';
	const ROLE         = 'flzibf_verwalter';
	const ROLE_LABEL   = 'IBF-Verwaltung';

	/**
	 * Aktivierung: Rolle anlegen, Administrator die Capability geben.
	 */
	public static function activate(): void {
		add_role(
			self::ROLE,
			self::ROLE_LABEL,
			array(
				'read'                   => true,
				self::CAP                => true,
				'edit_posts'             => true,
				'edit_others_posts'      => true,
				'edit_published_posts'   => true,
				'publish_posts'          => true,
				'delete_posts'           => true,
				'delete_others_posts'    => true,
				'delete_published_posts' => true,
			)
		);
		$admin = get_role( 'administrator' );
		if ( $admin ) {
			$admin->add_cap( self::CAP );
		}
	}

	/**
	 * Deaktivierung: Rolle und Capability entfernen (Inhalte bleiben erhalten).
	 */
	public static function deactivate(): void {
		remove_role( self::ROLE );
		$admin = get_role( 'administrator' );
		if ( $admin ) {
			$admin->remove_cap( self::CAP );
		}
	}

	/**
	 * map_meta_cap: Bearbeiten/Löschen der IBF-Posts erfordert flzibf_verwaltung.
	 *
	 * @param string[] $caps    Bisherige Caps.
	 * @param string   $cap     Angeforderte Cap.
	 * @param int      $user_id Nutzer-ID.
	 * @param array    $args    Kontext (u.a. Post-ID).
	 * @return string[]
	 */
	public static function map_meta_cap( array $caps, string $cap, int $user_id, array $args ): array {
		$edit_caps = array( 'edit_post', 'delete_post', 'edit_posts', 'delete_posts', 'edit_others_posts', 'delete_others_posts', 'publish_posts' );
		if ( ! in_array( $cap, $edit_caps, true ) ) {
			return $caps;
		}
		$post_id = isset( $args[0] ) ? (int) $args[0] : 0;
		if ( ! $post_id ) {
			return $caps;
		}
		$type = get_post_type( $post_id );
		if ( Flzibf_Store::CPT_FORTBILDUNG === $type || Flzibf_Store::CPT_ANMELDUNG === $type ) {
			$caps[] = self::CAP;
		}
		return $caps;
	}
}
