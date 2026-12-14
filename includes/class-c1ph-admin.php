<?php
/**
 * Admin screens: registrations list, CSV export and settings.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class C1PH_Admin {

	const CAP         = 'manage_options';
	const MENU_SLUG   = 'c1ph-registrations';
	const SETTINGS    = 'c1ph-registration-settings';
	const EXPORT_HOOK = 'c1ph_reg_export';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_post_' . self::EXPORT_HOOK, array( __CLASS__, 'export_csv' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( C1PH_REG_FILE ), array( __CLASS__, 'action_links' ) );
	}

	public static function menu() {
		add_menu_page(
			__( 'C1PH Registrations', 'c1ph-registration' ),
			__( 'C1PH Registrations', 'c1ph-registration' ),
			self::CAP,
			self::MENU_SLUG,
			array( __CLASS__, 'list_page' ),
			'dashicons-id-alt',
			26
		);
		add_submenu_page( self::MENU_SLUG, __( 'Registrations', 'c1ph-registration' ), __( 'Registrations', 'c1ph-registration' ), self::CAP, self::MENU_SLUG, array( __CLASS__, 'list_page' ) );
		add_submenu_page( self::MENU_SLUG, __( 'Registration Settings', 'c1ph-registration' ), __( 'Settings', 'c1ph-registration' ), self::CAP, self::SETTINGS, array( __CLASS__, 'settings_page' ) );
	}

	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=' . self::SETTINGS ) ) . '">' . esc_html__( 'Settings', 'c1ph-registration' ) . '</a>' );
		return $links;
	}

	/* --------------------------------------------------------------------- */
	/* Registrations list                                                     */
	/* --------------------------------------------------------------------- */

	public static function list_page() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}

		require_once C1PH_REG_DIR . 'includes/class-c1ph-list-table.php';

		$table   = new C1PH_List_Table();
		$message = $table->process_bulk_action();
		$table->prepare_items();

		$counts = C1PH_DB::counts();
		$open   = C1PH_Settings::is_open();

		$export_url = wp_nonce_url(
			add_query_arg(
				array(
					'action'     => self::EXPORT_HOOK,
					'attendance' => isset( $_GET['attendance'] ) ? sanitize_key( $_GET['attendance'] ) : '', // phpcs:ignore WordPress.Security.NonceVerification
					'status'     => isset( $_GET['status'] ) ? sanitize_key( $_GET['status'] ) : '', // phpcs:ignore WordPress.Security.NonceVerification
				),
				admin_url( 'admin-post.php' )
			),
			self::EXPORT_HOOK
		);
		?>
		<div class="wrap">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'C1PH Registrations', 'c1ph-registration' ); ?></h1>
			<a href="<?php echo esc_url( $export_url ); ?>" class="page-title-action"><?php esc_html_e( 'Export CSV', 'c1ph-registration' ); ?></a>
			<hr class="wp-header-end">

			<?php if ( $message ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php echo esc_html( $message ); ?></p></div>
			<?php endif; ?>

			<p>
				<?php
				printf(
					/* translators: 1: total, 2: onsite, 3: virtual */
					esc_html__( 'Total: %1$d  |  Onsite: %2$d  |  Virtual: %3$d', 'c1ph-registration' ),
					(int) $counts['total'],
					(int) $counts[ C1PH_DB::ATTENDANCE_ONSITE ],
					(int) $counts[ C1PH_DB::ATTENDANCE_VIRTUAL ]
				);
				?>
				&nbsp;&nbsp;
				<?php if ( $open ) : ?>
					<span style="color:#008a20;font-weight:600;"><?php esc_html_e( 'Registration is OPEN', 'c1ph-registration' ); ?></span>
				<?php else : ?>
					<span style="color:#b32d2e;font-weight:600;"><?php esc_html_e( 'Registration is CLOSED', 'c1ph-registration' ); ?></span>
				<?php endif; ?>
				(<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::SETTINGS ) ); ?>"><?php esc_html_e( 'change', 'c1ph-registration' ); ?></a>)
			</p>

			<form method="get">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::MENU_SLUG ); ?>">
				<?php
				$table->search_box( __( 'Search', 'c1ph-registration' ), 'c1ph-search' );
				$table->display();
				?>
			</form>
		</div>
		<?php
	}

	public static function export_csv() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to export registrations.', 'c1ph-registration' ), 403 );
		}
		check_admin_referer( self::EXPORT_HOOK );

		$result = C1PH_DB::query(
			array(
				'attendance' => isset( $_GET['attendance'] ) ? sanitize_key( $_GET['attendance'] ) : '',
				'status'     => isset( $_GET['status'] ) ? sanitize_key( $_GET['status'] ) : '',
				'orderby'    => 'created_at',
				'order'      => 'ASC',
				'per_page'   => 0,
			)
		);

		$attendance = C1PH_DB::attendance_labels();
		$status     = C1PH_DB::status_labels();

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="c1ph-registrations-' . gmdate( 'Y-m-d-His' ) . '.csv"' );

		$out = fopen( 'php://output', 'w' );
		fwrite( $out, "\xEF\xBB\xBF" ); // UTF-8 BOM so Excel shows names correctly.
		fputcsv( $out, array( 'ID', 'Registration Code', 'EID', 'Email', 'First Name', 'Last Name', 'Attendance', 'Status', 'Consent', 'Registered At', 'IP Address' ) );

		foreach ( $result['rows'] as $row ) {
			fputcsv(
				$out,
				array_map(
					array( __CLASS__, 'csv_safe' ),
					array(
						$row['id'],
						$row['reg_code'],
						$row['eid'],
						$row['email'],
						$row['first_name'],
						$row['last_name'],
						$attendance[ $row['attendance'] ] ?? $row['attendance'],
						$status[ $row['status'] ] ?? $row['status'],
						$row['consent'] ? 'Yes' : 'No',
						$row['created_at'],
						$row['ip_address'],
					)
				)
			);
		}
		fclose( $out );
		exit;
	}

	/**
	 * Stop spreadsheet apps from running cell values that start like a formula.
	 */
	public static function csv_safe( $value ) {
		$value = (string) $value;
		if ( '' !== $value && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
			$value = "'" . $value;
		}
		return $value;
	}

	/* --------------------------------------------------------------------- */
	/* Settings                                                               */
	/* --------------------------------------------------------------------- */

	public static function register_settings() {
		register_setting(
			'c1ph_reg_settings_group',
			C1PH_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'C1PH_Settings', 'sanitize' ),
				'default'           => C1PH_Settings::defaults(),
			)
		);
	}

	public static function settings_page() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$s = C1PH_Settings::all();
		$n = C1PH_Settings::OPTION;
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Registration Settings', 'c1ph-registration' ); ?></h1>
			<p>
				<?php
				printf(
					/* translators: %s: shortcode */
					esc_html__( 'Put the shortcode %s on the registration page. It shows the form, the thank-you message after registering, and the closing message when registration is closed.', 'c1ph-registration' ),
					'<code>[c1ph_registration]</code>'
				);
				?>
			</p>

			<form method="post" action="options.php">
				<?php settings_fields( 'c1ph_reg_settings_group' ); ?>

				<h2 class="title"><?php esc_html_e( 'Registration', 'c1ph-registration' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Registration open', 'c1ph-registration' ); ?></th>
						<td>
							<label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[registration_open]" value="1" <?php checked( $s['registration_open'] ); ?>> <?php esc_html_e( 'Accept new registrations', 'c1ph-registration' ); ?></label>
							<p class="description"><?php esc_html_e( 'Untick to close registration now and show the closing message.', 'c1ph-registration' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="c1ph_close_at"><?php esc_html_e( 'Close automatically at', 'c1ph-registration' ); ?></label></th>
						<td>
							<input type="datetime-local" id="c1ph_close_at" name="<?php echo esc_attr( $n ); ?>[close_at]" value="<?php echo esc_attr( $s['close_at'] ); ?>">
							<p class="description">
								<?php
								printf(
									/* translators: %s: timezone name */
									esc_html__( 'Optional. Site timezone: %s (Settings → General).', 'c1ph-registration' ),
									esc_html( wp_timezone_string() )
								);
								?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="c1ph_privacy_url"><?php esc_html_e( 'Data Privacy Statement link', 'c1ph-registration' ); ?></label></th>
						<td>
							<input type="url" class="regular-text" id="c1ph_privacy_url" name="<?php echo esc_attr( $n ); ?>[privacy_url]" value="<?php echo esc_attr( $s['privacy_url'] ); ?>" placeholder="https://">
							<p class="description"><?php esc_html_e( 'Optional. Links "Data Privacy Statement and Consent Form" in the consent checkbox.', 'c1ph-registration' ); ?></p>
						</td>
					</tr>
				</table>

				<h2 class="title"><?php esc_html_e( 'Event header', 'c1ph-registration' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php
					self::text_row( $n, 'event_title', __( 'Title', 'c1ph-registration' ), $s );
					self::text_row( $n, 'event_subtitle', __( 'Subtitle', 'c1ph-registration' ), $s );
					self::text_row( $n, 'event_details', __( 'Details line', 'c1ph-registration' ), $s );
					?>
				</table>

				<h2 class="title"><?php esc_html_e( 'Messages', 'c1ph-registration' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php
					self::textarea_row( $n, 'thankyou_message', __( 'Thank-you page', 'c1ph-registration' ), $s );
					self::textarea_row( $n, 'closed_message', __( 'Closing message', 'c1ph-registration' ), $s );
					?>
				</table>

				<h2 class="title"><?php esc_html_e( 'Confirmation email', 'c1ph-registration' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Send email', 'c1ph-registration' ); ?></th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[email_enabled]" value="1" <?php checked( $s['email_enabled'] ); ?>> <?php esc_html_e( 'Email registrants on successful registration', 'c1ph-registration' ); ?></label></td>
					</tr>
					<?php
					self::text_row( $n, 'email_header_image', __( 'Header image URL', 'c1ph-registration' ), $s, __( 'Shown at the top of every email on a dark band. Leave empty for no image.', 'c1ph-registration' ), 'url' );
					self::text_row( $n, 'email_subject', __( 'Subject', 'c1ph-registration' ), $s );
					self::textarea_row( $n, 'email_body', __( 'Body', 'c1ph-registration' ), $s, __( 'Placeholders: {first_name}, {last_name}, {full_name}, {eid}, {email}, {attendance}, {reg_code}, {ticket_url}', 'c1ph-registration' ) );
					self::textarea_row( $n, 'email_signature', __( 'Signature', 'c1ph-registration' ), $s, __( 'Added at the end of the confirmation and ticket emails. Leave empty for none.', 'c1ph-registration' ) );
					self::text_row( $n, 'from_name', __( 'From name', 'c1ph-registration' ), $s, __( 'Optional. Defaults to the site title.', 'c1ph-registration' ) );
					self::text_row( $n, 'from_email', __( 'From email', 'c1ph-registration' ), $s, __( 'Optional. Use an address on a domain your SMTP service is set up to send from.', 'c1ph-registration' ), 'email' );
					self::text_row( $n, 'admin_notify', __( 'Notify admins', 'c1ph-registration' ), $s, __( 'Optional. Comma-separated emails to notify of each new registration.', 'c1ph-registration' ) );
					?>
				</table>

				<h2 class="title"><?php esc_html_e( 'Online ticket', 'c1ph-registration' ); ?></h2>
				<p>
					<?php
					printf(
						/* translators: %s: example ticket URL */
						esc_html__( 'Each verified onsite attendee has a ticket page with their QR code at %s. Use {ticket_url} in an email to send it. Others see the messages below instead.', 'c1ph-registration' ),
						'<code>' . esc_html( home_url( '/?' . C1PH_Ticket::QUERY_ARG . '=' ) ) . '&lt;registration code&gt;</code>'
					);
					?>
				</p>
				<table class="form-table" role="presentation">
					<?php
					self::text_row( $n, 'ticket_bg_url', __( 'Background image URL', 'c1ph-registration' ), $s, '', 'url' );
					self::text_row( $n, 'ticket_logo_url', __( 'Logo image URL', 'c1ph-registration' ), $s, '', 'url' );
					self::text_row( $n, 'ticket_extra_line', __( 'Extra line under the name', 'c1ph-registration' ), $s, __( 'Optional, e.g. a call time.', 'c1ph-registration' ) );
					self::text_row( $n, 'ticket_note', __( 'Note under the QR code', 'c1ph-registration' ), $s );
					self::textarea_row( $n, 'ticket_pending_message', __( 'Not yet verified message', 'c1ph-registration' ), $s );
					self::textarea_row( $n, 'ticket_virtual_message', __( 'Virtual attendee message', 'c1ph-registration' ), $s );
					?>
				</table>

				<h2 class="title"><?php esc_html_e( 'Ticket email (verified onsite attendees)', 'c1ph-registration' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Send automatically', 'c1ph-registration' ); ?></th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[ticket_email_enabled]" value="1" <?php checked( $s['ticket_email_enabled'] ); ?>> <?php esc_html_e( 'Email the QR code and ticket link when an onsite registration is marked Verified', 'c1ph-registration' ); ?></label>
						<p class="description"><?php esc_html_e( 'Sent once per person. Use the "Send / resend ticket email" bulk action to send again.', 'c1ph-registration' ); ?></p></td>
					</tr>
					<?php
					self::text_row( $n, 'ticket_email_subject', __( 'Subject', 'c1ph-registration' ), $s );
					self::textarea_row( $n, 'ticket_email_body', __( 'Body', 'c1ph-registration' ), $s, __( 'Put {qr_code} where the QR code goes and {ticket_button} for the "View my ticket" button. Also: {first_name}, {last_name}, {full_name}, {eid}, {email}, {ticket_url}', 'c1ph-registration' ) );
					?>
				</table>

				<h2 class="title"><?php esc_html_e( 'Google reCAPTCHA v3', 'c1ph-registration' ); ?></h2>
				<p>
					<?php
					printf(
						/* translators: %s: link to Google reCAPTCHA admin */
						esc_html__( 'Optional spam protection. It runs invisibly, so people don\'t click anything. Get the keys at %s: choose reCAPTCHA v3 and add your site\'s domain. Leave both keys empty to turn it off.', 'c1ph-registration' ),
						'<a href="https://www.google.com/recaptcha/admin/create" target="_blank" rel="noopener">google.com/recaptcha/admin</a>'
					);
					?>
				</p>
				<table class="form-table" role="presentation">
					<?php
					self::text_row( $n, 'recaptcha_site_key', __( 'Site key', 'c1ph-registration' ), $s );
					self::text_row( $n, 'recaptcha_secret_key', __( 'Secret key', 'c1ph-registration' ), $s, __( 'Kept in the WordPress database, never in the code.', 'c1ph-registration' ), 'password' );
					self::text_row( $n, 'recaptcha_min_score', __( 'Minimum score', 'c1ph-registration' ), $s, __( 'From 0.0 (bot) to 1.0 (human). Submissions scoring below this are rejected. 0.5 is Google\'s suggested starting point.', 'c1ph-registration' ), 'number' );
					?>
				</table>
				<?php if ( C1PH_Recaptcha::enabled() ) : ?>
					<p><strong style="color:#008a20;"><?php esc_html_e( 'reCAPTCHA is ON.', 'c1ph-registration' ); ?></strong></p>
				<?php else : ?>
					<p><strong><?php esc_html_e( 'reCAPTCHA is OFF (no keys).', 'c1ph-registration' ); ?></strong></p>
				<?php endif; ?>

				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}

	private static function text_row( $n, $key, $label, array $s, $desc = '', $type = 'text' ) {
		$id = 'c1ph_' . $key;
		?>
		<tr>
			<th scope="row"><label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label></th>
			<td>
				<input type="<?php echo esc_attr( $type ); ?>" class="<?php echo 'number' === $type ? 'small-text' : 'large-text'; ?>" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $n . '[' . $key . ']' ); ?>" value="<?php echo esc_attr( $s[ $key ] ); ?>"<?php echo 'number' === $type ? ' step="0.1" min="0" max="1"' : ''; ?><?php echo 'password' === $type ? ' autocomplete="new-password"' : ''; ?>>
				<?php if ( $desc ) : ?>
					<p class="description"><?php echo esc_html( $desc ); ?></p>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}

	private static function textarea_row( $n, $key, $label, array $s, $desc = '' ) {
		$id = 'c1ph_' . $key;
		?>
		<tr>
			<th scope="row"><label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label></th>
			<td>
				<textarea class="large-text" rows="7" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $n . '[' . $key . ']' ); ?>"><?php echo esc_textarea( $s[ $key ] ); ?></textarea>
				<p class="description"><?php echo esc_html( $desc ? $desc : __( 'Blank lines start a new paragraph. Basic HTML is allowed.', 'c1ph-registration' ) ); ?></p>
			</td>
		</tr>
		<?php
	}
}
