<?php
/**
 * Registrations list table for wp-admin.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

class C1PH_List_Table extends WP_List_Table {

	const PER_PAGE = 50;

	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'registration',
				'plural'   => 'registrations',
				'ajax'     => false,
			)
		);
	}

	public function get_columns() {
		return array(
			'cb'         => '<input type="checkbox" />',
			'eid'        => __( 'EID', 'c1ph-registration' ),
			'name'       => __( 'Name', 'c1ph-registration' ),
			'email'      => __( 'Email', 'c1ph-registration' ),
			'attendance' => __( 'Attendance', 'c1ph-registration' ),
			'status'     => __( 'Status', 'c1ph-registration' ),
			'reg_code'   => __( 'Registration code', 'c1ph-registration' ),
			'created_at' => __( 'Registered', 'c1ph-registration' ),
		);
	}

	protected function get_sortable_columns() {
		return array(
			'eid'        => array( 'eid', false ),
			'name'       => array( 'last_name', false ),
			'email'      => array( 'email', false ),
			'attendance' => array( 'attendance', false ),
			'status'     => array( 'status', false ),
			'created_at' => array( 'created_at', true ),
		);
	}

	protected function get_bulk_actions() {
		return array(
			'verify'  => __( 'Mark verified', 'c1ph-registration' ),
			'pending' => __( 'Mark pending', 'c1ph-registration' ),
			'reject'  => __( 'Mark rejected', 'c1ph-registration' ),
			'send_ticket' => __( 'Send / resend ticket email', 'c1ph-registration' ),
			'delete'  => __( 'Delete', 'c1ph-registration' ),
		);
	}

	/**
	 * @return string Notice text, or empty.
	 */
	public function process_bulk_action() {
		$action = $this->current_action();
		if ( ! $action || empty( $_GET['registration'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return '';
		}
		check_admin_referer( 'bulk-' . $this->_args['plural'] );

		$ids = array_map( 'absint', (array) wp_unslash( $_GET['registration'] ) );

		switch ( $action ) {
			case 'verify':
				$n   = C1PH_DB::set_status( $ids, C1PH_DB::STATUS_VERIFIED );
				/* translators: %d: count */
				$msg = sprintf( _n( '%d registration marked verified.', '%d registrations marked verified.', $n, 'c1ph-registration' ), $n );
				if ( C1PH_Settings::get( 'ticket_email_enabled' ) ) {
					$sent = C1PH_Mailer::send_tickets_for( $ids, true );
					/* translators: %d: count */
					$msg .= ' ' . sprintf( _n( '%d onsite ticket email sent.', '%d onsite ticket emails sent.', $sent, 'c1ph-registration' ), $sent );
				}
				return $msg;
			case 'send_ticket':
				$sent = C1PH_Mailer::send_tickets_for( $ids, false );
				/* translators: %d: count */
				return sprintf( _n( '%d ticket email sent (verified onsite only).', '%d ticket emails sent (verified onsite only).', $sent, 'c1ph-registration' ), $sent );
			case 'pending':
				$n = C1PH_DB::set_status( $ids, C1PH_DB::STATUS_PENDING );
				/* translators: %d: count */
				return sprintf( _n( '%d registration marked pending.', '%d registrations marked pending.', $n, 'c1ph-registration' ), $n );
			case 'reject':
				$n = C1PH_DB::set_status( $ids, C1PH_DB::STATUS_REJECTED );
				/* translators: %d: count */
				return sprintf( _n( '%d registration marked rejected.', '%d registrations marked rejected.', $n, 'c1ph-registration' ), $n );
			case 'delete':
				$n = C1PH_DB::delete( $ids );
				/* translators: %d: count */
				return sprintf( _n( '%d registration deleted.', '%d registrations deleted.', $n, 'c1ph-registration' ), $n );
		}
		return '';
	}

	protected function extra_tablenav( $which ) {
		if ( 'top' !== $which ) {
			return;
		}
		$attendance = isset( $_GET['attendance'] ) ? sanitize_key( $_GET['attendance'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$status     = isset( $_GET['status'] ) ? sanitize_key( $_GET['status'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		?>
		<div class="alignleft actions">
			<select name="attendance">
				<option value=""><?php esc_html_e( 'All attendance', 'c1ph-registration' ); ?></option>
				<?php foreach ( C1PH_DB::attendance_labels() as $key => $label ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $attendance, $key ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
			<select name="status">
				<option value=""><?php esc_html_e( 'All statuses', 'c1ph-registration' ); ?></option>
				<?php foreach ( C1PH_DB::status_labels() as $key => $label ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $status, $key ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
			<?php submit_button( __( 'Filter', 'c1ph-registration' ), '', 'filter_action', false ); ?>
		</div>
		<?php
	}

	public function prepare_items() {
		// phpcs:disable WordPress.Security.NonceVerification
		$result = C1PH_DB::query(
			array(
				'search'     => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '',
				'attendance' => isset( $_GET['attendance'] ) ? sanitize_key( $_GET['attendance'] ) : '',
				'status'     => isset( $_GET['status'] ) ? sanitize_key( $_GET['status'] ) : '',
				'orderby'    => isset( $_GET['orderby'] ) ? sanitize_key( $_GET['orderby'] ) : 'created_at',
				'order'      => isset( $_GET['order'] ) ? sanitize_key( $_GET['order'] ) : 'desc',
				'per_page'   => self::PER_PAGE,
				'page'       => $this->get_pagenum(),
			)
		);
		// phpcs:enable

		$this->items           = $result['rows'];
		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), 'eid' );
		$this->set_pagination_args(
			array(
				'total_items' => $result['total'],
				'per_page'    => self::PER_PAGE,
				'total_pages' => (int) ceil( $result['total'] / self::PER_PAGE ),
			)
		);
	}

	public function no_items() {
		esc_html_e( 'No registrations yet.', 'c1ph-registration' );
	}

	protected function column_cb( $item ) {
		return sprintf( '<input type="checkbox" name="registration[]" value="%d" />', (int) $item['id'] );
	}

	protected function column_name( $item ) {
		return esc_html( trim( $item['first_name'] . ' ' . $item['last_name'] ) );
	}

	protected function column_attendance( $item ) {
		$labels = C1PH_DB::attendance_labels();
		return esc_html( $labels[ $item['attendance'] ] ?? $item['attendance'] );
	}

	protected function column_status( $item ) {
		$labels = C1PH_DB::status_labels();
		$out    = esc_html( $labels[ $item['status'] ] ?? $item['status'] );
		if ( ! empty( $item['ticket_sent_at'] ) ) {
			$out .= '<br><small>' . esc_html__( 'Ticket emailed', 'c1ph-registration' ) . ' ' . esc_html( mysql2date( get_option( 'date_format' ), $item['ticket_sent_at'] ) ) . '</small>';
		}
		return $out;
	}

	protected function column_created_at( $item ) {
		return esc_html( mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $item['created_at'] ) );
	}

	protected function column_reg_code( $item ) {
		$out = '<code style="font-size:11px;">' . esc_html( $item['reg_code'] ) . '</code>';
		if ( $item['reg_code'] && C1PH_DB::ATTENDANCE_ONSITE === $item['attendance'] ) {
			$out .= '<br><a href="' . esc_url( C1PH_Ticket::url( $item['reg_code'] ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'View ticket', 'c1ph-registration' ) . '</a>';
		}
		return $out;
	}

	protected function column_default( $item, $column_name ) {
		return isset( $item[ $column_name ] ) ? esc_html( $item[ $column_name ] ) : '';
	}
}
