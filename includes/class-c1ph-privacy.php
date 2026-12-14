<?php
/**
 * Styling for the site's Privacy Policy page.
 *
 * Adds the body class "c1ph-privacy" and loads assets/css/privacy.css on
 * that page only. The page is the one chosen under Settings > Privacy, or
 * any page with the slug "privacy-policy".
 *
 * @package C1PH_Registration
 */

defined( 'ABSPATH' ) || exit;

class C1PH_Privacy {

	public static function init() {
		add_filter( 'body_class', array( __CLASS__, 'body_class' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ), 20 );
	}

	public static function is_privacy_page() {
		if ( is_admin() ) {
			return false;
		}
		$is = ( function_exists( 'is_privacy_policy' ) && is_privacy_policy() ) || is_page( 'privacy-policy' );
		return (bool) apply_filters( 'c1ph_is_privacy_page', $is );
	}

	public static function body_class( $classes ) {
		if ( self::is_privacy_page() ) {
			$classes[] = 'c1ph-privacy';
		}
		return $classes;
	}

	public static function enqueue() {
		if ( self::is_privacy_page() ) {
			wp_enqueue_style( 'c1ph-privacy', C1PH_REG_URL . 'assets/css/privacy.css', array(), C1PH_REG_VERSION );
		}
	}
}
