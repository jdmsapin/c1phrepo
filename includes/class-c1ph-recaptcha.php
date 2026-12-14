<?php
/**
 * Google reCAPTCHA v3 (invisible, score based).
 *
 * Active only when both keys are set under C1PH Registrations > Settings.
 * Keys live in the database, never in this public repository.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class C1PH_Recaptcha {

	const ACTION     = 'c1ph_register';
	const FIELD      = 'c1ph_recaptcha_token';
	const VERIFY_URL = 'https://www.google.com/recaptcha/api/siteverify';

	public static function enabled() {
		return '' !== C1PH_Settings::get( 'recaptcha_site_key' ) && '' !== C1PH_Settings::get( 'recaptcha_secret_key' );
	}

	/**
	 * Load Google's script and hand the site key to form.js.
	 */
	public static function enqueue() {
		if ( ! self::enabled() ) {
			return;
		}
		$site_key = C1PH_Settings::get( 'recaptcha_site_key' );
		wp_enqueue_script( 'google-recaptcha', 'https://www.google.com/recaptcha/api.js?render=' . rawurlencode( $site_key ), array(), null, true ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
		wp_localize_script(
			'c1ph-registration',
			'c1phRecaptcha',
			array(
				'siteKey' => $site_key,
				'action'  => self::ACTION,
				'field'   => self::FIELD,
			)
		);
	}

	public static function hidden_field() {
		if ( self::enabled() ) {
			echo '<input type="hidden" name="' . esc_attr( self::FIELD ) . '" value="">';
		}
	}

	/**
	 * @param string $token Token posted by the form.
	 * @param string $ip    Visitor IP.
	 * @return bool True when the visitor passes (or reCAPTCHA is off).
	 */
	public static function verify( $token, $ip ) {
		if ( ! self::enabled() ) {
			return true;
		}
		if ( '' === $token ) {
			return false;
		}

		$response = wp_remote_post(
			self::VERIFY_URL,
			array(
				'timeout' => 10,
				'body'    => array(
					'secret'   => C1PH_Settings::get( 'recaptcha_secret_key' ),
					'response' => $token,
					'remoteip' => $ip,
				),
			)
		);

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			// Google unreachable from the server: let real people through rather
			// than block every registration. The other spam checks still apply.
			error_log( 'C1PH Registration: reCAPTCHA check could not reach Google: ' . ( is_wp_error( $response ) ? $response->get_error_message() : wp_remote_retrieve_response_code( $response ) ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
			return true;
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( empty( $body['success'] ) ) {
			return false;
		}
		if ( isset( $body['action'] ) && self::ACTION !== $body['action'] ) {
			return false;
		}
		$min = (float) C1PH_Settings::get( 'recaptcha_min_score' );
		if ( isset( $body['score'] ) && (float) $body['score'] < $min ) {
			return false;
		}
		return true;
	}
}
