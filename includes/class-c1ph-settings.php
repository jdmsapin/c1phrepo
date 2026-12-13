<?php
/**
 * Plugin settings with defaults taken from the event spec.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class C1PH_Settings {

	const OPTION = 'c1ph_reg_settings';

	public static function defaults() {
		return array(
			'registration_open' => 1,
			'close_at'          => '',
			'eid_pattern'       => '^[A-Za-z0-9]+$',
			'privacy_url'       => '',

			'event_title'       => 'LEVEL XIV',
			'event_subtitle'    => 'C1PH 2027 Year Starter',
			'event_details'     => 'February 20, 2027 | Registration starts at 5PM MNL | Marriott Grand Ballroom',

			'thankyou_message'  => "Thank you for your registration to LEVEL XIV: C1PH 2027 Year Starter!\n\nKindly check your registered email address for future confirmations.",

			'closed_message'    => "Thank you for your interest in LEVEL XIV: C1PH 2027 Year Starter! Registration is now CLOSED.\n\nFor successful registrants, please wait for final event confirmations and reminders in your registered email address weeks by February 2027.\n\nThank you very much!",

			'email_enabled'     => 1,
			'email_subject'     => 'LEVEL XIV: C1PH 2027 Year Starter - Registration',
			'email_body'        => "Hi {first_name},\n\nThis is to confirm your registration for LEVEL XIV: C1PH 2027 Year Starter. Once all your information has been verified, you will receive another email containing event reminders and unique QR code for the onsite attendees and the unique Zoom link for the virtual attendees. Kindly check your registered email address a week before the event for the confirmation.",
			'from_name'         => '',
			'from_email'        => '',
			'admin_notify'      => '',
		);
	}

	public static function all() {
		$saved = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
	}

	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Registration is open when the switch is on and the optional close time
	 * (site timezone) has not passed.
	 */
	public static function is_open() {
		$s = self::all();
		if ( empty( $s['registration_open'] ) ) {
			return false;
		}
		if ( ! empty( $s['close_at'] ) ) {
			try {
				$close = new DateTimeImmutable( $s['close_at'], wp_timezone() );
				if ( time() >= $close->getTimestamp() ) {
					return false;
				}
			} catch ( Exception $e ) {
				return true;
			}
		}
		return true;
	}

	/**
	 * Settings API callback. options.php has already unslashed the values.
	 */
	public static function sanitize( $input ) {
		$d   = self::defaults();
		$out = array();
		$in  = is_array( $input ) ? $input : array();

		$out['registration_open'] = empty( $in['registration_open'] ) ? 0 : 1;
		$out['email_enabled']     = empty( $in['email_enabled'] ) ? 0 : 1;

		$close_at = isset( $in['close_at'] ) ? sanitize_text_field( $in['close_at'] ) : '';
		$out['close_at'] = preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $close_at ) ? $close_at : '';

		$pattern = isset( $in['eid_pattern'] ) ? trim( (string) $in['eid_pattern'] ) : '';
		if ( '' !== $pattern && false === @preg_match( self::to_regex( $pattern ), '' ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
			add_settings_error( self::OPTION, 'eid_pattern', __( 'The EID pattern is not a valid regular expression, so the previous value was kept.', 'c1ph-registration' ) );
			$pattern = self::get( 'eid_pattern' );
		}
		$out['eid_pattern'] = $pattern;

		$out['privacy_url'] = isset( $in['privacy_url'] ) ? esc_url_raw( $in['privacy_url'] ) : '';

		foreach ( array( 'event_title', 'event_subtitle', 'event_details', 'email_subject', 'from_name' ) as $key ) {
			$out[ $key ] = isset( $in[ $key ] ) ? sanitize_text_field( $in[ $key ] ) : $d[ $key ];
		}

		foreach ( array( 'thankyou_message', 'closed_message', 'email_body' ) as $key ) {
			$out[ $key ] = isset( $in[ $key ] ) ? wp_kses_post( $in[ $key ] ) : $d[ $key ];
		}

		$out['from_email'] = isset( $in['from_email'] ) ? sanitize_email( $in['from_email'] ) : '';

		$notify = isset( $in['admin_notify'] ) ? explode( ',', $in['admin_notify'] ) : array();
		$notify = array_filter( array_map( 'sanitize_email', array_map( 'trim', $notify ) ) );
		$out['admin_notify'] = implode( ', ', $notify );

		return $out;
	}

	/**
	 * Turn the admin-entered EID pattern into a full PCRE (case-insensitive).
	 */
	public static function to_regex( $pattern ) {
		return '~' . str_replace( '~', '\\~', $pattern ) . '~iu';
	}

	/**
	 * Replace {placeholders} with registrant values.
	 */
	public static function fill( $text, array $reg ) {
		$labels = C1PH_DB::attendance_labels();
		$map    = array(
			'{first_name}' => $reg['first_name'] ?? '',
			'{last_name}'  => $reg['last_name'] ?? '',
			'{full_name}'  => trim( ( $reg['first_name'] ?? '' ) . ' ' . ( $reg['last_name'] ?? '' ) ),
			'{eid}'        => $reg['eid'] ?? '',
			'{email}'      => $reg['email'] ?? '',
			'{attendance}' => isset( $reg['attendance'], $labels[ $reg['attendance'] ] ) ? $labels[ $reg['attendance'] ] : '',
		);
		return strtr( $text, $map );
	}
}
