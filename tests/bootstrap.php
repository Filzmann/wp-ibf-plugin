<?php
/**
 * PHPUnit-Bootstrap: lädt die reinen Fachlogik-Klassen ohne WordPress.
 *
 * @package flz_ibf_anmeldung
 */

error_reporting( E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED );

// Deterministische Datumslogik (normalize_date rechnet lokal und per gmdate zurück).
date_default_timezone_set( 'UTC' );

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', '/tmp/' );
}

if ( ! function_exists( 'get_option' ) ) {
	function get_option( $name, $default = false ) {
		return $GLOBALS['test_options'][ $name ] ?? $default;
	}
}
if ( ! function_exists( 'wp_date' ) ) {
	function wp_date( $format, $timestamp = null ) {
		return gmdate( $format, $timestamp ?? time() );
	}
}
if ( ! function_exists( 'wp_strip_all_tags' ) ) {
	function wp_strip_all_tags( $text ) {
		return strip_tags( (string) $text );
	}
}

require_once dirname( __DIR__ ) . '/includes/class-flzibf-logic.php';
require_once dirname( __DIR__ ) . '/includes/class-flzibf-sync-signing.php';
