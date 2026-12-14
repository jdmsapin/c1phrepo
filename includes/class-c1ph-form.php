<?php
/**
 * Front-end shortcode: registration form, thank-you page and closed message.
 *
 * Usage: [c1ph_registration]  or  [c1ph_registration header="yes"] to show the event header
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class C1PH_Form {

	const SHORTCODE    = 'c1ph_registration';
	const NONCE_ACTION = 'c1ph_reg_submit';
	const NONCE_FIELD  = 'c1ph_reg_nonce';
	const DONE_ARG     = 'c1ph_registered';

	// EID: exactly 3 capital letters followed by 3 digits, e.g. ABC123.
	const EID_REGEX    = '/^[A-Z]{3}[0-9]{3}$/';
	const EID_HTML     = '[A-Z]{3}[0-9]{3}';

	// Failed attempts allowed per IP in the window. Only failures count, because
	// many employees may register from one office IP.
	const RATE_LIMIT  = 30;
	const RATE_WINDOW = 600; // Seconds.

	/** @var array Field errors for the current request. */
	private static $errors = array();

	/** @var array Submitted values to re-fill the form after an error. */
	private static $values = array();

	public static function init() {
		add_shortcode( self::SHORTCODE, array( __CLASS__, 'render' ) );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_disable_cache' ), 1 );
		add_action( 'template_redirect', array( __CLASS__, 'handle_submit' ), 5 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );
	}

	public static function register_assets() {
		wp_register_style( 'c1ph-registration', C1PH_REG_URL . 'assets/css/form.css', array(), C1PH_REG_VERSION );
		wp_register_script( 'c1ph-registration', C1PH_REG_URL . 'assets/js/form.js', array(), C1PH_REG_VERSION, true );
	}

	/**
	 * Pages holding the form must not be served from a page cache
	 * (Breeze/Varnish on Cloudways), or the nonce and open/closed state go stale.
	 */
	public static function maybe_disable_cache() {
		if ( ! self::is_form_page() ) {
			return;
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		nocache_headers();
	}

	private static function is_form_page() {
		if ( ! is_singular() ) {
			return false;
		}
		$post = get_queried_object();
		return $post instanceof WP_Post && has_shortcode( $post->post_content, self::SHORTCODE );
	}

	public static function handle_submit() {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || empty( $_POST['c1ph_reg_action'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}

		if ( ! C1PH_Settings::is_open() ) {
			return; // The shortcode will show the closed message.
		}

		$raw = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification

		self::$values = array(
			'eid'        => isset( $raw['c1ph_eid'] ) ? strtoupper( trim( sanitize_text_field( $raw['c1ph_eid'] ) ) ) : '',
			'email'      => isset( $raw['c1ph_email'] ) ? strtolower( trim( sanitize_email( $raw['c1ph_email'] ) ) ) : '',
			'first_name' => isset( $raw['c1ph_first_name'] ) ? trim( sanitize_text_field( $raw['c1ph_first_name'] ) ) : '',
			'last_name'  => isset( $raw['c1ph_last_name'] ) ? trim( sanitize_text_field( $raw['c1ph_last_name'] ) ) : '',
			'attendance' => isset( $raw['c1ph_attendance'] ) ? sanitize_key( $raw['c1ph_attendance'] ) : '',
			'consent'    => ! empty( $raw['c1ph_consent'] ),
		);

		if ( ! isset( $raw[ self::NONCE_FIELD ] ) || ! wp_verify_nonce( $raw[ self::NONCE_FIELD ], self::NONCE_ACTION ) ) {
			self::$errors['form'] = __( 'Your session expired. Please check your details and click REGISTER again.', 'c1ph-registration' );
			return;
		}

		// Honeypot: real people leave this hidden field empty.
		if ( ! empty( $raw['c1ph_website'] ) ) {
			self::redirect_done();
		}

		$ip = self::client_ip();
		if ( self::rate_limited( $ip ) ) {
			self::$errors['form'] = __( 'Too many attempts. Please wait a few minutes and try again.', 'c1ph-registration' );
			return;
		}

		$token = isset( $raw[ C1PH_Recaptcha::FIELD ] ) ? sanitize_text_field( $raw[ C1PH_Recaptcha::FIELD ] ) : '';
		if ( ! C1PH_Recaptcha::verify( $token, $ip ) ) {
			self::$errors['form'] = __( 'We could not confirm you are not a robot. Please click REGISTER again.', 'c1ph-registration' );
			self::record_failure( $ip );
			return;
		}

		self::validate();
		if ( self::$errors ) {
			self::record_failure( $ip );
			return;
		}

		$data               = self::$values;
		$data['ip_address'] = $ip;

		// The code is unique in the table; on the (practically impossible)
		// chance of a clash, try again with a fresh one.
		$id = false;
		for ( $try = 0; $try < 3 && ! $id; $try++ ) {
			$data['reg_code'] = C1PH_DB::new_code();
			$id               = C1PH_DB::insert( $data );
			if ( ! $id && ( C1PH_DB::eid_exists( $data['eid'] ) || C1PH_DB::email_exists( $data['email'] ) ) ) {
				break;
			}
		}
		if ( ! $id ) {
			// Most likely a duplicate that slipped past the checks at the same moment.
			self::$errors['form'] = __( 'We could not save your registration. If you already registered, please check your email; otherwise try again.', 'c1ph-registration' );
			return;
		}

		C1PH_Mailer::send_confirmation( $data );
		C1PH_Mailer::send_admin_notice( $data );

		/**
		 * Fires after a registration is saved and the confirmation email is sent.
		 *
		 * @param int   $id   Registration id.
		 * @param array $data Registration values.
		 */
		do_action( 'c1ph_registration_created', $id, $data );

		self::redirect_done();
	}

	private static function validate() {
		$v = self::$values;

		if ( '' === $v['eid'] ) {
			self::$errors['eid'] = __( 'Please enter your EID.', 'c1ph-registration' );
		} else {
			if ( ! preg_match( self::EID_REGEX, $v['eid'] ) ) {
				self::$errors['eid'] = __( 'EID must be exactly 3 capital letters followed by 3 numbers. Example: ABC123', 'c1ph-registration' );
			} elseif ( C1PH_DB::eid_exists( $v['eid'] ) ) {
				self::$errors['eid'] = __( 'This EID is already registered.', 'c1ph-registration' );
			}
		}

		if ( '' === $v['email'] || ! is_email( $v['email'] ) ) {
			self::$errors['email'] = __( 'Please enter a valid email address.', 'c1ph-registration' );
		} elseif ( C1PH_DB::email_exists( $v['email'] ) ) {
			self::$errors['email'] = __( 'This email address is already registered.', 'c1ph-registration' );
		}

		if ( '' === $v['first_name'] ) {
			self::$errors['first_name'] = __( 'Please enter your first name.', 'c1ph-registration' );
		} elseif ( mb_strlen( $v['first_name'] ) > 100 ) {
			self::$errors['first_name'] = __( 'First name is too long.', 'c1ph-registration' );
		}

		if ( '' === $v['last_name'] ) {
			self::$errors['last_name'] = __( 'Please enter your last name.', 'c1ph-registration' );
		} elseif ( mb_strlen( $v['last_name'] ) > 100 ) {
			self::$errors['last_name'] = __( 'Last name is too long.', 'c1ph-registration' );
		}

		if ( ! array_key_exists( $v['attendance'], C1PH_DB::attendance_labels() ) ) {
			self::$errors['attendance'] = __( 'Please choose how you will attend.', 'c1ph-registration' );
		}

		if ( ! $v['consent'] ) {
			self::$errors['consent'] = __( 'Please agree to the Data Privacy Statement and Consent Form to register.', 'c1ph-registration' );
		}
	}

	private static function redirect_done() {
		$object_id = get_queried_object_id();
		$base      = $object_id ? get_permalink( $object_id ) : home_url( '/' );
		wp_safe_redirect( add_query_arg( self::DONE_ARG, '1', $base ), 303 );
		exit;
	}

	private static function client_ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}

	private static function rate_limited( $ip ) {
		if ( '' === $ip ) {
			return false;
		}
		return (int) get_transient( 'c1ph_reg_rl_' . md5( $ip ) ) >= self::RATE_LIMIT;
	}

	private static function record_failure( $ip ) {
		if ( '' === $ip ) {
			return;
		}
		$key = 'c1ph_reg_rl_' . md5( $ip );
		set_transient( $key, (int) get_transient( $key ) + 1, self::RATE_WINDOW );
	}

	/* --------------------------------------------------------------------- */
	/* Rendering                                                              */
	/* --------------------------------------------------------------------- */

	public static function render( $atts ) {
		// The page design already shows the event banner, so the plugin's own header is off by default.
		$atts        = shortcode_atts( array( 'header' => 'no' ), $atts, self::SHORTCODE );
		$show_header = in_array( strtolower( (string) $atts['header'] ), array( 'yes', '1', 'true' ), true );

		// Block themes render content before wp_enqueue_scripts fires.
		if ( ! wp_script_is( 'c1ph-registration', 'registered' ) ) {
			self::register_assets();
		}
		wp_enqueue_style( 'c1ph-registration' );
		wp_enqueue_script( 'c1ph-registration' );
		C1PH_Recaptcha::enqueue();

		$s = C1PH_Settings::all();

		ob_start();
		echo '<div class="c1ph-reg">';

		if ( $show_header ) {
			self::render_header( $s );
		}

		if ( isset( $_GET[ self::DONE_ARG ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			echo '<div class="c1ph-reg__message c1ph-reg__message--thanks">' . wp_kses_post( wpautop( $s['thankyou_message'] ) ) . '</div>';
		} elseif ( ! C1PH_Settings::is_open() ) {
			echo '<div class="c1ph-reg__message c1ph-reg__message--closed">' . wp_kses_post( wpautop( $s['closed_message'] ) ) . '</div>';
		} else {
			self::render_form( $s );
		}

		echo '</div>';
		return ob_get_clean();
	}

	private static function render_header( array $s ) {
		if ( '' === $s['event_title'] && '' === $s['event_subtitle'] && '' === $s['event_details'] ) {
			return;
		}
		echo '<div class="c1ph-reg__header">';
		if ( '' !== $s['event_title'] ) {
			echo '<div class="c1ph-reg__title">' . esc_html( $s['event_title'] ) . '</div>';
		}
		if ( '' !== $s['event_subtitle'] ) {
			echo '<div class="c1ph-reg__subtitle">' . esc_html( $s['event_subtitle'] ) . '</div>';
		}
		if ( '' !== $s['event_details'] ) {
			echo '<div class="c1ph-reg__details">' . esc_html( $s['event_details'] ) . '</div>';
		}
		echo '</div>';
	}

	private static function render_form( array $s ) {
		$v = wp_parse_args(
			self::$values,
			array(
				'eid'        => '',
				'email'      => '',
				'first_name' => '',
				'last_name'  => '',
				'attendance' => '',
				'consent'    => false,
			)
		);
		$e = self::$errors;

		if ( isset( $e['form'] ) ) {
			echo '<div class="c1ph-reg__alert" role="alert">' . esc_html( $e['form'] ) . '</div>';
		} elseif ( $e ) {
			echo '<div class="c1ph-reg__alert" role="alert">' . esc_html__( 'Please correct the fields marked below.', 'c1ph-registration' ) . '</div>';
		}
		?>
		<form class="c1ph-reg__form" method="post" action="" novalidate>
			<?php wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD ); ?>
			<input type="hidden" name="c1ph_reg_action" value="register">
			<?php C1PH_Recaptcha::hidden_field(); ?>

			<div class="c1ph-reg__hp" aria-hidden="true">
				<label>Website <input type="text" name="c1ph_website" value="" tabindex="-1" autocomplete="off"></label>
			</div>

			<?php
			self::text_field( 'eid', __( 'EID', 'c1ph-registration' ), $v['eid'], $e, 'text', __( 'Please enter your exact EID. Example: ABC123', 'c1ph-registration' ), 'off' );
			self::text_field( 'email', __( 'Personal Email Address', 'c1ph-registration' ), $v['email'], $e, 'email', __( 'Please enter a valid and active personal email address. Event reminders, unique QR code, and Zoom link will be sent via email.', 'c1ph-registration' ), 'email' );
			self::text_field( 'first_name', __( 'First Name', 'c1ph-registration' ), $v['first_name'], $e, 'text', '', 'given-name' );
			self::text_field( 'last_name', __( 'Last Name', 'c1ph-registration' ), $v['last_name'], $e, 'text', '', 'family-name' );
			?>

			<fieldset class="c1ph-reg__field<?php echo isset( $e['attendance'] ) ? ' has-error' : ''; ?>">
				<legend class="c1ph-reg__label"><?php esc_html_e( 'Attendance', 'c1ph-registration' ); ?> <span class="c1ph-reg__req">*</span></legend>
				<?php foreach ( C1PH_DB::attendance_labels() as $key => $label ) : ?>
					<label class="c1ph-reg__choice">
						<input type="radio" name="c1ph_attendance" value="<?php echo esc_attr( $key ); ?>" <?php checked( $v['attendance'], $key ); ?> required>
						<?php echo esc_html( $label ); ?>
					</label>
				<?php endforeach; ?>
				<?php self::error( 'attendance', $e ); ?>
			</fieldset>

			<fieldset class="c1ph-reg__field<?php echo isset( $e['consent'] ) ? ' has-error' : ''; ?>">
				<legend class="c1ph-reg__label"><?php esc_html_e( 'Privacy Policy', 'c1ph-registration' ); ?> <span class="c1ph-reg__req">*</span></legend>
				<label class="c1ph-reg__choice c1ph-reg__choice--consent">
					<input type="checkbox" name="c1ph_consent" value="1" <?php checked( $v['consent'] ); ?> required>
					<span><?php echo wp_kses_post( self::consent_text( $s ) ); ?></span>
				</label>
				<?php self::error( 'consent', $e ); ?>
			</fieldset>

			<div class="c1ph-reg__actions">
				<button type="submit" class="c1ph-reg__submit"><?php esc_html_e( 'REGISTER', 'c1ph-registration' ); ?></button>
			</div>
		</form>
		<?php
	}

	private static function consent_text( array $s ) {
		$doc = esc_html__( 'Data Privacy Statement and Consent Form', 'c1ph-registration' );
		if ( ! empty( $s['privacy_url'] ) ) {
			$doc = '<a href="' . esc_url( $s['privacy_url'] ) . '" target="_blank" rel="noopener">' . $doc . '</a>';
		}
		/* translators: %s: link to the Data Privacy Statement and Consent Form. */
		return sprintf( esc_html__( 'I have read and understood the %s regarding my rights as a data subject. By clicking the REGISTER button, I hereby consent to process my personal information by TeamAsia for this event only.', 'c1ph-registration' ), $doc );
	}

	private static function text_field( $name, $label, $value, array $errors, $type, $help, $autocomplete ) {
		$id      = 'c1ph_' . $name;
		$help_id = $id . '_help';
		$err_id  = $id . '_error';
		$describedby = trim( ( $help ? $help_id : '' ) . ( isset( $errors[ $name ] ) ? ' ' . $err_id : '' ) );
		?>
		<div class="c1ph-reg__field<?php echo isset( $errors[ $name ] ) ? ' has-error' : ''; ?>">
			<label class="c1ph-reg__label" for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?> <span class="c1ph-reg__req">*</span></label>
			<?php if ( $help ) : ?>
				<p class="c1ph-reg__help" id="<?php echo esc_attr( $help_id ); ?>"><?php echo esc_html( $help ); ?></p>
			<?php endif; ?>
			<input
				type="<?php echo esc_attr( $type ); ?>"
				<?php echo 'eid' === $name ? 'maxlength="6" pattern="' . esc_attr( self::EID_HTML ) . '" spellcheck="false" autocapitalize="characters" style="text-transform:uppercase"' : ''; ?>
				id="<?php echo esc_attr( $id ); ?>"
				name="<?php echo esc_attr( $id ); ?>"
				value="<?php echo esc_attr( $value ); ?>"
				autocomplete="<?php echo esc_attr( $autocomplete ); ?>"
				<?php echo $describedby ? 'aria-describedby="' . esc_attr( $describedby ) . '"' : ''; ?>
				<?php echo isset( $errors[ $name ] ) ? 'aria-invalid="true"' : ''; ?>
				required>
			<?php self::error( $name, $errors ); ?>
		</div>
		<?php
	}

	private static function error( $name, array $errors ) {
		if ( isset( $errors[ $name ] ) ) {
			echo '<p class="c1ph-reg__error" id="c1ph_' . esc_attr( $name ) . '_error">' . esc_html( $errors[ $name ] ) . '</p>';
		}
	}
}
