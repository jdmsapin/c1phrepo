<?php
/**
 * Confirmation and admin notification emails.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class C1PH_Mailer {

	public static function send_confirmation( array $reg ) {
		$s = C1PH_Settings::all();
		if ( empty( $s['email_enabled'] ) ) {
			return true;
		}

		$subject = wp_strip_all_tags( C1PH_Settings::fill( $s['email_subject'], self::escape_values( $reg, false ) ) );
		$body    = wpautop( C1PH_Settings::fill( $s['email_body'], self::escape_values( $reg, true ) ) );

		return wp_mail( $reg['email'], $subject, self::wrap( $body ), self::headers() );
	}

	public static function send_admin_notice( array $reg ) {
		$to = C1PH_Settings::get( 'admin_notify' );
		if ( ! $to ) {
			return true;
		}

		$labels = C1PH_DB::attendance_labels();
		$rows   = array(
			__( 'EID', 'c1ph-registration' )        => $reg['eid'],
			__( 'Email', 'c1ph-registration' )      => $reg['email'],
			__( 'First name', 'c1ph-registration' ) => $reg['first_name'],
			__( 'Last name', 'c1ph-registration' )  => $reg['last_name'],
			__( 'Attendance', 'c1ph-registration' ) => $labels[ $reg['attendance'] ] ?? $reg['attendance'],
		);

		$body = '<p>' . esc_html__( 'A new registration was received:', 'c1ph-registration' ) . '</p><table cellpadding="4">';
		foreach ( $rows as $label => $value ) {
			$body .= '<tr><td><strong>' . esc_html( $label ) . '</strong></td><td>' . esc_html( $value ) . '</td></tr>';
		}
		$body .= '</table>';

		$subject = sprintf( '[%s] %s', C1PH_Settings::get( 'event_subtitle' ), __( 'New registration', 'c1ph-registration' ) );

		return wp_mail( array_map( 'trim', explode( ',', $to ) ), $subject, self::wrap( $body ), self::headers() );
	}

	private static function escape_values( array $reg, $html ) {
		if ( ! $html ) {
			return $reg;
		}
		return array_map( 'esc_html', $reg );
	}

	private static function headers() {
		$headers = array( 'Content-Type: text/html; charset=UTF-8' );

		$from_email = C1PH_Settings::get( 'from_email' );
		if ( $from_email && is_email( $from_email ) ) {
			$from_name = C1PH_Settings::get( 'from_name' );
			$from_name = $from_name ? $from_name : get_bloginfo( 'name' );
			$headers[] = sprintf( 'From: %s <%s>', str_replace( array( "\r", "\n", '<', '>' ), '', $from_name ), $from_email );
		}

		return $headers;
	}

	private static function wrap( $inner ) {
		return '<!DOCTYPE html><html><body style="font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.5;color:#222;">'
			. $inner
			. '</body></html>';
	}
}
