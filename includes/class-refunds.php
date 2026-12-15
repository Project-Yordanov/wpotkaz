<?php
/**
 * Refund tracking: 14-day refund deadline, processed state, store reminders and the
 * "Prepare refund" shortcut that pre-fills the WooCommerce refund form.
 *
 * @package PY\Otkaz
 */

namespace PY\Otkaz;

defined( 'ABSPATH' ) || exit;

/**
 * Refunds module.
 */
class Refunds {

	const REMINDER_LIMIT = 100;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'woocommerce_order_refunded', array( __CLASS__, 'on_refund' ), 10, 2 );
		add_action( 'py_otkaz_after_submission', array( __CLASS__, 'on_submission' ), 10, 2 );
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'on_status_changed' ), 20, 4 );
		add_action( Install::CRON_HOOK, array( __CLASS__, 'send_reminders' ) );

		if ( is_admin() ) {
			add_action( 'admin_post_otkazpro_processed', array( __CLASS__, 'handle_processed' ) );
			add_action( 'admin_post_otkazpro_withdrawn', array( __CLASS__, 'handle_withdrawn' ) );
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'order_screen_script' ) );
		}
	}

	/**
	 * Days the shop has to refund after receiving the statement.
	 *
	 * @return int
	 */
	public static function days() {
		return max( 1, (int) apply_filters( 'py_otkaz_refund_days', 14 ) );
	}

	/**
	 * Days before the refund deadline when the store is reminded.
	 *
	 * @return int
	 */
	public static function reminder_days() {
		return max( 0, (int) apply_filters( 'py_otkaz_refund_reminder_days', 3 ) );
	}

	/**
	 * Statements created before this GMT datetime are past the refund deadline.
	 *
	 * @return string
	 */
	public static function overdue_cutoff() {
		return gmdate( 'Y-m-d H:i:s', time() - self::days() * DAY_IN_SECONDS );
	}

	/**
	 * Open statements past the refund deadline (admin menu bubble).
	 *
	 * @return int
	 */
	public static function count_overdue() {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE processed_gmt IS NULL AND created_gmt < %s', Install::table(), self::overdue_cutoff() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * A refund was created in WooCommerce: open statements of the order count as processed.
	 *
	 * @param int $order_id  Order ID.
	 * @param int $refund_id Refund ID.
	 */
	public static function on_refund( $order_id, $refund_id ) {
		$order = Verifier::get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		foreach ( Submission::for_order( $order_id ) as $s ) {
			if ( $s->processed_gmt ) {
				continue;
			}
			$s->set_processed( 'refund' );
			/* translators: 1: statement number, 2: refund ID */
			$order->add_order_note( sprintf( __( 'Withdrawal %1$s marked as processed (refund #%2$d).', 'otkazpro' ), $s->number, (int) $refund_id ) );
		}
	}

	/**
	 * Has the shop received no payment for the order, so there is nothing to refund?
	 *
	 * WooCommerce sets the paid date when the payment is received: on payment for online
	 * gateways, when the order is completed for cash on delivery. An order with a zero total,
	 * or without a paid date that is not in a paid status (e.g. on hold, cancelled, trashed),
	 * or a cash on delivery order that is not completed yet, has no money to return. Orders in
	 * a paid status of other methods count as paid even without a paid date (e.g. a bank
	 * transfer for virtual products moved to processing by hand).
	 *
	 * @param \WC_Order $order Order.
	 * @return bool
	 */
	public static function nothing_to_refund( $order ) {
		if ( (float) $order->get_total() <= 0 ) {
			$nothing = true;
		} elseif ( $order->get_date_paid() ) {
			$nothing = false;
		} else {
			$nothing = 'cod' === $order->get_payment_method() || ! $order->has_status( wc_get_is_paid_statuses() );
		}
		return (bool) apply_filters( 'otkazpro_nothing_to_refund', $nothing, $order );
	}

	/**
	 * Keep the statements of an order in step with its payment: open statements of an unpaid
	 * order are marked as processed ("No payment to refund"); such statements are reopened
	 * when a payment is received later.
	 *
	 * @param \WC_Order $order Order.
	 */
	public static function sync_order( $order ) {
		if ( ! $order instanceof \WC_Order || $order instanceof \WC_Order_Refund ) {
			return;
		}
		$submissions = Submission::for_order( $order->get_id() );
		if ( ! $submissions ) {
			return;
		}
		$nothing = self::nothing_to_refund( $order );
		foreach ( $submissions as $s ) {
			if ( $nothing && ! $s->processed_gmt ) {
				$s->set_processed( 'unpaid' );
				/* translators: %s: statement number */
				$order->add_order_note( sprintf( __( 'Withdrawal %s marked as processed: no payment has been received for the order, so there is nothing to refund.', 'otkazpro' ), $s->number ) );
			} elseif ( ! $nothing && 'unpaid' === $s->processed_by ) {
				$s->set_processed( '' );
				$order->add_order_note(
					sprintf(
						/* translators: 1: statement number, 2: date */
						__( 'Withdrawal %1$s reopened: a payment has been received for the order. Refund due by %2$s.', 'otkazpro' ),
						$s->number,
						wp_date( get_option( 'date_format' ), $s->refund_due() )
					)
				);
			}
		}
	}

	/**
	 * A statement was submitted.
	 *
	 * @param Submission $submission Submission.
	 * @param \WC_Order  $order      Order.
	 */
	public static function on_submission( $submission, $order ) {
		self::sync_order( $order );
	}

	/**
	 * The order status changed (the paid date is set by then).
	 *
	 * @param int       $order_id Order ID.
	 * @param string    $from     Old status.
	 * @param string    $to       New status.
	 * @param \WC_Order $order    Order.
	 */
	public static function on_status_changed( $order_id, $from, $to, $order = null ) {
		self::sync_order( $order instanceof \WC_Order ? $order : Verifier::get_order( $order_id ) );
	}

	/**
	 * Upgrade to DB 1.2.0: open statements of unpaid orders count as "No payment to refund".
	 */
	public static function migrate_unpaid() {
		global $wpdb;
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT order_id FROM %i WHERE processed_gmt IS NULL', Install::table() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( (array) $ids as $order_id ) {
			$order = Verifier::get_order( $order_id );
			if ( $order ) {
				self::sync_order( $order );
			}
		}
	}

	/**
	 * Daily: one email to the store with open statements whose refund deadline is near or past.
	 * Every statement is included at most once. Statements of unpaid orders are left out.
	 */
	public static function send_reminders() {
		global $wpdb;
		// Refund due by the end of the day (site timezone) that is reminder_days() from today.
		$until  = ( new \DateTimeImmutable( 'now', wp_timezone() ) )->setTime( 23, 59, 59 )->modify( '+' . self::reminder_days() . ' days' );
		$cutoff = gmdate( 'Y-m-d H:i:s', $until->getTimestamp() - self::days() * DAY_IN_SECONDS );
		$rows   =$wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE processed_gmt IS NULL AND reminder_sent_gmt IS NULL AND created_gmt <= %s ORDER BY created_gmt ASC LIMIT %d', Install::table(), $cutoff, self::REMINDER_LIMIT ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( ! $rows ) {
			return;
		}
		$submissions = array();
		foreach ( $rows as $row ) {
			$s     = Submission::from_row( $row );
			$order = Verifier::get_order( $s->order_id );
			if ( $order && self::nothing_to_refund( $order ) ) {
				self::sync_order( $order );
				continue;
			}
			$submissions[] = $s;
		}
		if ( ! $submissions ) {
			return;
		}

		$emails = WC()->mailer()->get_emails();
		$email  = isset( $emails['PY_Otkaz_Admin_Refund_Reminder'] ) ? $emails['PY_Otkaz_Admin_Refund_Reminder'] : null;
		if ( ! $email || ! $email->is_enabled() || ! $email->get_recipient() ) {
			return;
		}
		if ( ! $email->trigger( $submissions ) ) {
			wc_get_logger()->error( 'Refund reminder could not be sent.', array( 'source' => 'otkazpro' ) );
			return;
		}
		$ids = array_map( 'intval', wp_list_pluck( $submissions, 'id' ) );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET reminder_sent_gmt = %s WHERE id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', array_merge( array( Install::table(), current_time( 'mysql', true ) ), $ids ) ) );
		// phpcs:enable
	}

	/**
	 * Upgrade from DB 1.0.0: statements of orders that were already refunded after the
	 * statement count as processed; no reminder for statements already past the deadline.
	 */
	public static function migrate_existing() {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE processed_gmt IS NULL', Install::table() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( (array) $rows as $row ) {
			$s     = Submission::from_row( $row );
			$order = Verifier::get_order( $s->order_id );
			if ( $order && self::refunded_since( $order, strtotime( $s->created_gmt . ' UTC' ) ) ) {
				$s->set_processed( 'refund' );
				continue;
			}
			if ( time() > $s->refund_due() ) {
				$wpdb->update( Install::table(), array( 'reminder_sent_gmt' => current_time( 'mysql', true ) ), array( 'id' => $s->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			}
		}
	}

	/**
	 * Does the order have a refund created at or after the timestamp?
	 *
	 * @param \WC_Order $order Order.
	 * @param int       $since Timestamp.
	 * @return bool
	 */
	private static function refunded_since( $order, $since ) {
		foreach ( $order->get_refunds() as $refund ) {
			$date = $refund->get_date_created();
			if ( $date && $date->getTimestamp() >= $since ) {
				return true;
			}
		}
		return false;
	}

	/* ---------------------------------------------------------------------
	 * Admin
	 * ------------------------------------------------------------------ */

	/**
	 * How a processed statement was closed: "Refunded", "No payment to refund",
	 * "Withdrawn by the customer" or "Processed" ('' while open).
	 *
	 * @param Submission $s Submission.
	 * @return string
	 */
	public static function processed_label( $s ) {
		if ( ! $s->processed_gmt ) {
			return '';
		}
		switch ( $s->processed_by ) {
			case 'refund':
				return __( 'Refunded', 'otkazpro' );
			case 'unpaid':
				return __( 'No payment to refund', 'otkazpro' );
			case 'withdrawn':
				return __( 'Withdrawn by the customer', 'otkazpro' );
			default:
				return __( 'Processed', 'otkazpro' );
		}
	}

	/**
	 * Refund state badge: "Refunded", "Processed", "N days left" or "Overdue by N days".
	 *
	 * @param Submission $s Submission.
	 * @return string
	 */
	public static function badge( $s ) {
		$state = $s->refund_state();
		if ( 'processed' === $state ) {
			$title = Util::format_gmt( $s->processed_gmt, 'datetime' ) . ( '' !== $s->processed_note ? ' – ' . $s->processed_note : '' );
			return '<mark class="otkazpro-badge otkazpro-badge--ok" title="' . esc_attr( $title ) . '">' . esc_html( self::processed_label( $s ) ) . '</mark>';
		}
		$days = $s->refund_days_left();
		$due  = wp_date( get_option( 'date_format' ), $s->refund_due() );
		if ( 'overdue' === $state ) {
			$days = max( 1, -$days );
			/* translators: %d: number of days */
			$label = sprintf( _n( 'Overdue by %d day', 'Overdue by %d days', $days, 'otkazpro' ), $days );
			$class = 'error';
		} else {
			$label = 0 === $days
				? __( 'Refund due today', 'otkazpro' )
				/* translators: %d: number of days */
				: sprintf( _n( '%d day left', '%d days left', $days, 'otkazpro' ), $days );
			$class = 'soon' === $state ? 'warn' : '';
		}
		/* translators: %s: date */
		$title = sprintf( __( 'Refund due by %s', 'otkazpro' ), $due );
		return '<mark class="otkazpro-badge' . ( $class ? ' otkazpro-badge--' . $class : '' ) . '" title="' . esc_attr( $title ) . '">' . esc_html( $label ) . '</mark>';
	}

	/**
	 * "Mark as processed" / "Reopen" button.
	 *
	 * @param Submission $s Submission.
	 * @return string
	 */
	public static function processed_button( $s ) {
		$url = wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'otkazpro_processed',
					'id'     => $s->id,
					'state'  => $s->processed_gmt ? 0 : 1,
				),
				admin_url( 'admin-post.php' )
			),
			'py_otkaz_processed_' . $s->id
		);
		$label = $s->processed_gmt ? __( 'Reopen', 'otkazpro' ) : __( 'Mark as processed', 'otkazpro' );
		return '<a class="button button-small" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
	}

	/**
	 * "Withdrawn by the customer…" button: opens the statement view with the form for the note.
	 *
	 * @param Submission $s Submission.
	 * @return string '' when the statement is processed.
	 */
	public static function withdrawn_button( $s ) {
		if ( $s->processed_gmt ) {
			return '';
		}
		$url = Admin::url( array( 'view' => $s->id ) ) . '#otkazpro-withdrawn';
		return '<a class="button button-small" href="' . esc_url( $url ) . '" title="' . esc_attr__( 'The customer says the withdrawal was a mistake and keeps the goods.', 'otkazpro' ) . '">' . esc_html__( 'Withdrawn by the customer…', 'otkazpro' ) . '</a>';
	}

	/**
	 * Form on the statement view: close the statement as withdrawn by the customer, with a note.
	 *
	 * @param Submission $s Submission.
	 */
	public static function withdrawn_form( $s ) {
		if ( $s->processed_gmt ) {
			return;
		}
		?>
		<div class="otkazpro-withdrawn" id="otkazpro-withdrawn" style="max-width:960px;margin:24px 0 0">
			<h2><?php esc_html_e( 'Withdrawn by the customer', 'otkazpro' ); ?></h2>
			<p><?php esc_html_e( 'Use this when the customer tells you that the withdrawal was a mistake and keeps the goods. The withdrawal is closed without a refund, no refund reminder is sent and the note is added to the order.', 'otkazpro' ); ?></p>
			<p><?php esc_html_e( 'The statement has already ended the contract, so ask the customer to confirm in writing (e.g. by email) that they keep the goods, and keep that confirmation.', 'otkazpro' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="otkazpro_withdrawn" />
				<input type="hidden" name="id" value="<?php echo (int) $s->id; ?>" />
				<?php wp_nonce_field( 'py_otkaz_withdrawn_' . $s->id ); ?>
				<p>
					<label for="otkazpro_note"><strong><?php esc_html_e( 'How did the customer confirm it?', 'otkazpro' ); ?></strong></label><br />
					<textarea id="otkazpro_note" name="otkazpro_note" rows="3" maxlength="1000" required style="width:100%;max-width:600px" placeholder="<?php esc_attr_e( 'e.g. Email from the customer on 15.12: the withdrawal was a mistake, keeps the goods.', 'otkazpro' ); ?>"></textarea>
				</p>
				<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Mark as withdrawn by the customer', 'otkazpro' ); ?></button></p>
			</form>
		</div>
		<?php
	}

	/**
	 * Handle "Mark as withdrawn by the customer".
	 */
	public static function handle_withdrawn() {
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		check_admin_referer( 'py_otkaz_withdrawn_' . $id );
		if ( ! current_user_can( Admin::cap() ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'otkazpro' ) );
		}
		$note = isset( $_POST['otkazpro_note'] ) ? trim( sanitize_textarea_field( wp_unslash( $_POST['otkazpro_note'] ) ) ) : '';
		$note = function_exists( 'mb_substr' ) ? mb_substr( $note, 0, 1000 ) : substr( $note, 0, 1000 );
		$s    = Submission::get( $id );
		$msg  = 'withdrawn_failed';
		if ( $s && '' !== $note && ! $s->processed_gmt ) {
			$s->set_processed( 'withdrawn', $note );
			$order = Verifier::get_order( $s->order_id );
			if ( $order ) {
				/* translators: 1: statement number, 2: note of the shop */
				$order->add_order_note( sprintf( __( 'Withdrawal %1$s marked as withdrawn by the customer, no refund. Note: %2$s', 'otkazpro' ), $s->number, $note ), false, true );
			}
			$msg = 'withdrawn';
		}
		wp_safe_redirect( add_query_arg( 'otkazpro_msg', $msg, Admin::url( array( 'view' => $id ) ) ) );
		exit;
	}

	/**
	 * "Prepare refund" button: opens the order with the WooCommerce refund form pre-filled
	 * with the products and quantities of the statement. The refund itself stays manual.
	 *
	 * @param Submission     $s     Submission.
	 * @param \WC_Order|null $order Order.
	 * @return string '' when the order cannot be refunded.
	 */
	public static function prepare_button( $s, $order = null ) {
		$order = $order ? $order : Verifier::get_order( $s->order_id );
		if ( ! $order || $order->get_remaining_refund_amount() <= 0 ) {
			return '';
		}
		$items = array();
		foreach ( $s->items as $item ) {
			if ( ! empty( $item['item_id'] ) && $order->get_item( (int) $item['item_id'] ) ) {
				$items[ (int) $item['item_id'] ] = (int) $item['qty'];
			}
		}
		if ( ! $items ) {
			return '';
		}
		$url = add_query_arg( 'otkazpro_refund', $s->id, $order->get_edit_order_url() ) . '#woocommerce-order-items';
		return sprintf(
			'<a class="button button-small otkazpro-prepare-refund" href="%1$s" data-otkazpro-refund="%2$d" data-items="%3$s" data-reason="%4$s">%5$s</a>',
			esc_url( $url ),
			(int) $s->id,
			esc_attr( (string) wp_json_encode( (object) $items ) ),
			/* translators: %s: statement number */
			esc_attr( sprintf( __( 'Withdrawal %s', 'otkazpro' ), $s->number ) ),
			esc_html__( 'Prepare refund', 'otkazpro' )
		);
	}

	/**
	 * Handle "Mark as processed" / "Reopen".
	 */
	public static function handle_processed() {
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		check_admin_referer( 'py_otkaz_processed_' . $id );
		if ( ! current_user_can( Admin::cap() ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'otkazpro' ) );
		}
		$s = Submission::get( $id );
		if ( $s ) {
			$done = ! empty( $_GET['state'] );
			$s->set_processed( $done ? 'manual' : '' );
			$order = Verifier::get_order( $s->order_id );
			if ( $order ) {
				$order->add_order_note(
					$done
						/* translators: %s: statement number */
						? sprintf( __( 'Withdrawal %s marked as processed.', 'otkazpro' ), $s->number )
						/* translators: %s: statement number */
						: sprintf( __( 'Withdrawal %s reopened.', 'otkazpro' ), $s->number ),
					false,
					true
				);
			}
		}
		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : Admin::url() );
		exit;
	}

	/**
	 * Script that pre-fills the refund form, on the order edit screen only.
	 */
	public static function order_screen_script() {
		$screen  = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$screens = array( 'shop_order' );
		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$screens[] = wc_get_page_screen_id( 'shop-order' );
		}
		if ( ! $screen || ! in_array( $screen->id, $screens, true ) ) {
			return;
		}
		wp_enqueue_script( 'otkazpro-admin-refund', PY_OTKAZ_URL . 'assets/js/admin-refund.js', array( 'jquery', 'wc-admin-order-meta-boxes' ), PY_OTKAZ_VERSION, true );
	}
}
