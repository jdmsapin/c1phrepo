<?php
/**
 * Online ticket with the attendee's QR code.
 *
 * URL: https://your-site/?c1ph_ticket=<registration code>
 * Shown only for onsite registrations marked Verified. The QR code holds the
 * registration code and is drawn in the browser by a bundled library, so the
 * code is never sent to an outside service.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class C1PH_Ticket {

	const QUERY_ARG = 'c1ph_ticket';

	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'maybe_render' ), 0 );
	}

	public static function url( $code ) {
		return add_query_arg( self::QUERY_ARG, rawurlencode( $code ), home_url( '/' ) );
	}

	public static function maybe_render() {
		if ( ! isset( $_GET[ self::QUERY_ARG ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}

		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow', true );
		header( 'Referrer-Policy: no-referrer', true );

		$code = sanitize_text_field( wp_unslash( $_GET[ self::QUERY_ARG ] ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$reg  = C1PH_DB::find_by_code( $code );
		$s    = C1PH_Settings::all();

		if ( ! $reg ) {
			status_header( 404 );
			self::page( __( 'Ticket not found', 'c1ph-registration' ), self::notice_html( $s, __( 'We could not find this ticket. Please use the exact link from your email.', 'c1ph-registration' ) ), $s );
		} elseif ( C1PH_DB::ATTENDANCE_ONSITE !== $reg['attendance'] ) {
			self::page( __( 'Virtual attendance', 'c1ph-registration' ), self::notice_html( $s, $s['ticket_virtual_message'] ), $s );
		} elseif ( C1PH_DB::STATUS_VERIFIED !== $reg['status'] ) {
			self::page( __( 'Ticket not yet available', 'c1ph-registration' ), self::notice_html( $s, $s['ticket_pending_message'] ), $s );
		} else {
			self::page( __( 'Your ticket', 'c1ph-registration' ), self::ticket_html( $reg, $s ), $s, $reg );
		}
		exit;
	}

	private static function notice_html( array $s, $message ) {
		ob_start();
		?>
		<div class="tkt-notice">
			<?php if ( $s['ticket_logo_url'] ) : ?>
				<img class="tkt-notice__logo" src="<?php echo esc_url( $s['ticket_logo_url'] ); ?>" alt="<?php echo esc_attr( $s['event_title'] . ' ' . $s['event_subtitle'] ); ?>">
			<?php endif; ?>
			<div class="tkt-notice__text"><?php echo wp_kses_post( wpautop( $message ) ); ?></div>
		</div>
		<?php
		return ob_get_clean();
	}

	private static function ticket_html( array $reg, array $s ) {
		$name = trim( $reg['first_name'] . ' ' . $reg['last_name'] );
		$ref  = strtoupper( substr( $reg['reg_code'], 0, 4 ) . '-' . substr( $reg['reg_code'], 4, 4 ) );
		ob_start();
		?>
		<div class="tkt-actions" data-html2canvas-ignore>
			<button type="button" class="tkt-btn" id="tkt-png"><?php esc_html_e( 'Download as PNG', 'c1ph-registration' ); ?></button>
			<button type="button" class="tkt-btn tkt-btn--solid" id="tkt-print"><?php esc_html_e( 'Print / Save as PDF', 'c1ph-registration' ); ?></button>
		</div>

		<div class="tkt" id="tkt">
			<div class="tkt__main">
				<?php if ( $s['ticket_logo_url'] ) : ?>
					<img class="tkt__logo" src="<?php echo esc_url( $s['ticket_logo_url'] ); ?>" alt="<?php echo esc_attr( $s['event_title'] . ' ' . $s['event_subtitle'] ); ?>" crossorigin="anonymous">
				<?php endif; ?>

				<div class="tkt__who">
					<div class="tkt__label"><?php esc_html_e( 'Admit one', 'c1ph-registration' ); ?> &middot; <?php esc_html_e( 'Onsite', 'c1ph-registration' ); ?></div>
					<div class="tkt__name"><?php echo esc_html( $name ); ?></div>
					<div class="tkt__meta">
						<span><?php esc_html_e( 'EID', 'c1ph-registration' ); ?> <strong><?php echo esc_html( $reg['eid'] ); ?></strong></span>
						<?php if ( $s['ticket_extra_line'] ) : ?>
							<span class="tkt__sep">|</span>
							<span><?php echo esc_html( $s['ticket_extra_line'] ); ?></span>
						<?php endif; ?>
					</div>
				</div>
			</div>

			<div class="tkt__stub">
				<div class="tkt__qr" id="tkt-qr" data-code="<?php echo esc_attr( $reg['reg_code'] ); ?>" role="img" aria-label="<?php esc_attr_e( 'QR code for onsite check-in', 'c1ph-registration' ); ?>"></div>
				<div class="tkt__ref"><?php echo esc_html( $ref ); ?></div>
				<div class="tkt__note"><?php echo esc_html( $s['ticket_note'] ); ?></div>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	private static function page( $title, $body, array $s, $reg = null ) {
		$bg = $s['ticket_bg_url'];
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php echo esc_html( $title . ' | ' . $s['event_title'] . ' ' . $s['event_subtitle'] ); ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Cinzel:wght@600;700&family=Montserrat:wght@400;500;600;700&display=swap">
<link rel="stylesheet" href="<?php echo esc_url( C1PH_REG_URL . 'assets/css/ticket.css?ver=' . C1PH_REG_VERSION ); ?>">
<?php if ( $bg ) : ?>
<style>.tkt, .tkt-notice { background-image: url("<?php echo esc_url( $bg ); ?>"); }</style>
<?php endif; ?>
</head>
<body class="tkt-body">
	<main class="tkt-wrap">
		<?php echo $body; // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts above. ?>
	</main>
<?php if ( $reg ) : ?>
	<script src="<?php echo esc_url( C1PH_REG_URL . 'assets/vendor/qrcode.js?ver=' . C1PH_REG_VERSION ); ?>"></script>
	<script src="<?php echo esc_url( C1PH_REG_URL . 'assets/vendor/html2canvas.min.js?ver=' . C1PH_REG_VERSION ); ?>" defer></script>
	<script>window.c1phTicketFile = <?php echo wp_json_encode( 'ticket-' . sanitize_file_name( $reg['eid'] ) . '.png' ); ?>;</script>
	<script src="<?php echo esc_url( C1PH_REG_URL . 'assets/js/ticket.js?ver=' . C1PH_REG_VERSION ); ?>" defer></script>
<?php endif; ?>
</body>
</html>
		<?php
	}
}
