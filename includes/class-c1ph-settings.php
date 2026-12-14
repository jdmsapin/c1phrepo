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
			'privacy_url'       => '',

			'event_title'       => 'LEVEL XIV',
			'event_subtitle'    => 'C1PH 2027 Year Starter',
			'event_details'     => 'February 20, 2027 | Registration starts at 5PM MNL | Marriott Grand Ballroom',

			'thankyou_message'  => "Thank you for your registration to LEVEL XIV: C1PH 2027 Year Starter!\n\nKindly check your registered email address for future confirmations.",

			'closed_message'    => "Thank you for your interest in LEVEL XIV: C1PH 2027 Year Starter! Registration is now CLOSED.\n\nFor successful registrants, please wait for final event confirmations and reminders in your registered email address weeks by February 2027.\n\nThank you very much!",

			'email_enabled'     => 1,
			'email_header_image' => 'https://c1phys2027.teamasia.com/wp-content/uploads/2026/12/LEVEL-XIV-LOGO-w-Details-1-1.png',
			'email_subject'     => 'LEVEL XIV: C1PH 2027 Year Starter - Registration',
			'email_body'        => "Hi {first_name},\n\nThis is to confirm your registration for LEVEL XIV: C1PH 2027 Year Starter. Once all your information has been verified, you will receive another email containing event reminders and unique QR code for the onsite attendees and the unique Zoom link for the virtual attendees. Kindly check your registered email address a week before the event for the confirmation.",
			'email_signature'   => 'C1PH YS 2027 Team',
			'from_name'         => '',
			'from_email'        => '',
			'admin_notify'      => '',

			'recaptcha_site_key'   => '',
			'recaptcha_secret_key' => '',
			'recaptcha_min_score'  => '0.5',

			'ticket_email_enabled'   => 1,
			'ticket_email_subject'   => 'LEVEL XIV: C1PH 2027 Year Starter - Your Onsite Ticket',
			'ticket_email_body'      => "Hi {first_name},\n\nGreat news! Your registration for LEVEL XIV: C1PH 2027 Year Starter has been verified. Below is your unique QR code. Please present it at the registration desk on February 20, 2027 at the Marriott Grand Ballroom. Registration starts at 5PM.\n\n{qr_code}\n\nYou can also open, download or print your ticket here:\n\n{ticket_button}\n\nThis QR code is unique to you. Please don't share it.\n\nSee you there!",

			'ticket_bg_url'          => 'https://c1phys2027.teamasia.com/wp-content/uploads/2026/12/TICKET-BG.png',
			'ticket_logo_url'        => 'https://c1phys2027.teamasia.com/wp-content/uploads/2026/12/LEVEL-XIV-LOGO-w-Details-1-1.png',
			'ticket_extra_line'      => 'Registration starts at 5PM',
			'ticket_note'            => 'Present this QR code at the registration desk.',
			'ticket_pending_message' => "Your ticket is not available yet.\n\nOnce your registration has been verified, you will receive an email with your ticket and QR code.",
			'ticket_virtual_message' => "You registered to attend virtually via Zoom, so no onsite ticket is needed.\n\nYour unique Zoom link will be sent to your registered email address before the event.",
		);
	}

	/**
	 * Move saved settings that still hold an old default to the new default.
	 */
	public static function migrate() {
		$saved = get_option( self::OPTION );
		$old_logos = array(
			'https://c1phys2027.teamasia.com/wp-content/uploads/2026/12/LEVEL-XIV-LOGO-w-Details-1.png',
			'https://c1phys2027.teamasia.com/wp-content/uploads/2026/12/LEVEL-XIV-LOGO-w-Details-2.png',
		);
		if ( is_array( $saved ) && isset( $saved['ticket_logo_url'] ) && in_array( $saved['ticket_logo_url'], $old_logos, true ) ) {
			$saved['ticket_logo_url'] = self::defaults()['ticket_logo_url'];
			update_option( self::OPTION, $saved );
		}
		if ( is_array( $saved ) && isset( $saved['email_signature'] ) && 'C1PH Ys 2027 Team' === $saved['email_signature'] ) {
			$saved['email_signature'] = 'C1PH YS 2027 Team';
			update_option( self::OPTION, $saved );
		}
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
		$out['ticket_email_enabled'] = empty( $in['ticket_email_enabled'] ) ? 0 : 1;

		$close_at = isset( $in['close_at'] ) ? sanitize_text_field( $in['close_at'] ) : '';
		$out['close_at'] = preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $close_at ) ? $close_at : '';

		$out['privacy_url'] = isset( $in['privacy_url'] ) ? esc_url_raw( $in['privacy_url'] ) : '';

		foreach ( array( 'event_title', 'event_subtitle', 'event_details', 'email_subject', 'from_name', 'ticket_email_subject' ) as $key ) {
			$out[ $key ] = isset( $in[ $key ] ) ? sanitize_text_field( $in[ $key ] ) : $d[ $key ];
		}

		foreach ( array( 'ticket_bg_url', 'ticket_logo_url', 'email_header_image' ) as $key ) {
			$out[ $key ] = isset( $in[ $key ] ) ? esc_url_raw( trim( $in[ $key ] ) ) : $d[ $key ];
		}
		foreach ( array( 'ticket_extra_line', 'ticket_note' ) as $key ) {
			$out[ $key ] = isset( $in[ $key ] ) ? sanitize_text_field( $in[ $key ] ) : $d[ $key ];
		}

		foreach ( array( 'thankyou_message', 'closed_message', 'email_body', 'ticket_pending_message', 'ticket_virtual_message', 'ticket_email_body', 'email_signature' ) as $key ) {
			$out[ $key ] = isset( $in[ $key ] ) ? wp_kses_post( $in[ $key ] ) : $d[ $key ];
		}

		$out['from_email'] = isset( $in['from_email'] ) ? sanitize_email( $in['from_email'] ) : '';

		$notify = isset( $in['admin_notify'] ) ? explode( ',', $in['admin_notify'] ) : array();
		$notify = array_filter( array_map( 'sanitize_email', array_map( 'trim', $notify ) ) );
		$out['admin_notify'] = implode( ', ', $notify );

		foreach ( array( 'recaptcha_site_key', 'recaptcha_secret_key' ) as $key ) {
			$out[ $key ] = isset( $in[ $key ] ) ? preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $in[ $key ] ) : '';
		}
		$score = isset( $in['recaptcha_min_score'] ) ? (float) $in['recaptcha_min_score'] : 0.5;
		$out['recaptcha_min_score'] = (string) min( 1, max( 0, $score ) );

		return $out;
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
			'{reg_code}'   => $reg['reg_code'] ?? '',
			'{ticket_url}' => ! empty( $reg['reg_code'] ) ? C1PH_Ticket::url( $reg['reg_code'] ) : '',
			'{email}'      => $reg['email'] ?? '',
			'{attendance}' => isset( $reg['attendance'], $labels[ $reg['attendance'] ] ) ? $labels[ $reg['attendance'] ] : '',
		);
		return strtr( $text, $map );
	}
}
