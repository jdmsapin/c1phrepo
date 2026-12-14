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

		return wp_mail( $reg['email'], $subject, self::wrap( $body, true ), self::headers() );
	}

	/**
	 * Email a verified onsite attendee their QR code and ticket link.
	 * The QR is an HTML table of cells, which shows in email apps without
	 * images or scripts.
	 */
	public static function send_ticket( array $reg ) {
		if ( empty( $reg['reg_code'] ) ) {
			return false;
		}
		$s   = C1PH_Settings::all();
		$url = C1PH_Ticket::url( $reg['reg_code'] );

		$subject = wp_strip_all_tags( C1PH_Settings::fill( $s['ticket_email_subject'], $reg ) );
		$body    = wpautop( C1PH_Settings::fill( $s['ticket_email_body'], self::escape_values( $reg, true ) ) );

		$ref = strtoupper( substr( $reg['reg_code'], 0, 4 ) . '-' . substr( $reg['reg_code'], 4, 4 ) );
		$qr  = '<table role="presentation" cellpadding="0" cellspacing="0" border="0" align="center" style="margin:8px auto 16px;"><tr><td align="center" style="padding:16px;background:#ffffff;border:2px solid #c9962f;border-radius:12px;">'
			. C1PH_QR::html_table( $reg['reg_code'], 6 )
			. '<div style="margin-top:10px;font:bold 15px/1.2 Arial,Helvetica,sans-serif;letter-spacing:3px;color:#5a3d0a;">' . esc_html( $ref ) . '</div>'
			. '<div style="margin-top:4px;font:12px/1.4 Arial,Helvetica,sans-serif;color:#555555;">' . esc_html( trim( $reg['first_name'] . ' ' . $reg['last_name'] ) ) . ' &middot; EID ' . esc_html( $reg['eid'] ) . '</div>'
			. '</td></tr></table>';
		$button = '<table role="presentation" cellpadding="0" cellspacing="0" border="0" align="center" style="margin:4px auto;"><tr><td align="center" bgcolor="#c9962f" style="border-radius:6px;background:#c9962f;"><a href="' . esc_url( $url ) . '" target="_blank" style="display:inline-block;padding:12px 26px;font:bold 15px Arial,Helvetica,sans-serif;color:#1d1405;text-decoration:none;border-radius:6px;">' . esc_html__( 'View my ticket', 'c1ph-registration' ) . '</a></td></tr></table>'
			. '<p style="text-align:center;font-size:12px;color:#666666;word-break:break-all;">' . esc_html( $url ) . '</p>';

		// Block pieces replace whole paragraphs so they aren't wrapped in <p>.
		$body = strtr(
			$body,
			array(
				'<p>{qr_code}</p>'       => $qr,
				'{qr_code}'              => $qr,
				'<p>{ticket_button}</p>' => $button,
				'{ticket_button}'        => $button,
			)
		);

		return wp_mail( $reg['email'], $subject, self::wrap( $body, true ), self::headers() );
	}

	/**
	 * Send ticket emails to the verified onsite registrations among $ids.
	 *
	 * @param bool $only_unsent Skip people who already got one.
	 * @return int Emails sent.
	 */
	/**
	 * Send ticket emails and describe the outcome for an admin notice,
	 * including why anyone was skipped and any mail error.
	 */
	public static function send_tickets_notice( array $ids, $only_unsent ) {
		$errors = array();
		$catch  = function ( $error ) use ( &$errors ) {
			$errors[] = $error->get_error_message();
		};
		add_action( 'wp_mail_failed', $catch );
		$result = self::send_tickets_for( $ids, $only_unsent, true );
		remove_action( 'wp_mail_failed', $catch );

		$parts = array();
		/* translators: %d: count */
		$parts[] = sprintf( _n( '%d ticket email sent.', '%d ticket emails sent.', $result['sent'], 'c1ph-registration' ), $result['sent'] );
		if ( $result['not_eligible'] ) {
			/* translators: %d: count */
			$parts[] = sprintf( _n( '%d skipped (only Verified + Onsite registrations get a ticket).', '%d skipped (only Verified + Onsite registrations get a ticket).', $result['not_eligible'], 'c1ph-registration' ), $result['not_eligible'] );
		}
		if ( $result['already'] ) {
			/* translators: %d: count */
			$parts[] = sprintf( _n( '%d already had one.', '%d already had one.', $result['already'], 'c1ph-registration' ), $result['already'] );
		}
		if ( $result['failed'] ) {
			/* translators: 1: count, 2: error */
			$parts[] = sprintf( __( '%1$d could not be sent: %2$s', 'c1ph-registration' ), $result['failed'], $errors ? implode( '; ', array_unique( $errors ) ) : __( 'the mail server refused it (check WP Mail SMTP).', 'c1ph-registration' ) );
		}
		return implode( ' ', $parts );
	}

	public static function send_tickets_for( array $ids, $only_unsent, $detailed = false ) {
		$sent   = 0;
		$counts = array( 'sent' => 0, 'not_eligible' => 0, 'already' => 0, 'failed' => 0 );
		foreach ( C1PH_DB::get_by_ids( $ids ) as $reg ) {
			if ( C1PH_DB::STATUS_VERIFIED !== $reg['status'] || C1PH_DB::ATTENDANCE_ONSITE !== $reg['attendance'] ) {
				$counts['not_eligible']++;
				continue;
			}
			if ( $only_unsent && ! empty( $reg['ticket_sent_at'] ) ) {
				$counts['already']++;
				continue;
			}
			if ( self::send_ticket( $reg ) ) {
				C1PH_DB::mark_ticket_sent( $reg['id'] );
				$sent++;
			} else {
				$counts['failed']++;
			}
		}
		$counts['sent'] = $sent;
		return $detailed ? $counts : $sent;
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

	/**
	 * Email layout: a dark header band with the event image (its white date
	 * line needs a dark background), then the message on white.
	 * Emails to registrants are centred and end with the signature.
	 */
	private static function wrap( $inner, $to_registrant = false ) {
		$align = '';
		if ( $to_registrant ) {
			$align = 'text-align:center;';
			$sig   = trim( (string) C1PH_Settings::get( 'email_signature' ) );
			if ( '' !== $sig ) {
				$inner .= '<p style="margin:24px 0 0;font-weight:bold;color:#1b1236;">' . nl2br( wp_kses_post( $sig ) ) . '</p>';
			}
			// wpautop paragraphs have no style of their own: centre them.
			$inner = str_replace( '<p>', '<p style="text-align:center;">', $inner );
		}
		$img    = C1PH_Settings::get( 'email_header_image' );
		$header = '';
		if ( $img ) {
			$alt    = trim( C1PH_Settings::get( 'event_title' ) . ': ' . C1PH_Settings::get( 'event_subtitle' ) );
			$header = '<tr><td align="center" bgcolor="#1b1236" style="background:#1b1236;padding:24px 20px;border-radius:10px 10px 0 0;">'
				. '<img src="' . esc_url( $img ) . '" width="520" alt="' . esc_attr( $alt ) . '" style="display:block;width:100%;max-width:520px;height:auto;border:0;outline:none;text-decoration:none;color:#f3d98f;font:bold 22px Arial,sans-serif;">'
				. '</td></tr>';
		}
		return '<!DOCTYPE html><html><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head>'
			. '<body style="margin:0;padding:0;background:#f1eef7;">'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#f1eef7" style="background:#f1eef7;"><tr><td align="center" style="padding:24px 12px;">'
			. '<table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:600px;">'
			. $header
			. '<tr><td bgcolor="#ffffff" style="background:#ffffff;padding:28px 30px;' . ( $header ? 'border-radius:0 0 10px 10px;' : 'border-radius:10px;' ) . 'font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.55;color:#222222;' . $align . '"' . ( $to_registrant ? ' align="center"' : '' ) . '>'
			. $inner
			. '</td></tr></table>'
			. '</td></tr></table>'
			. '</body></html>';
	}
}
