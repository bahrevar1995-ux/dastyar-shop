<?php
/**
 * موتور Push مرکز → سایت فروشنده
 *
 * رویدادها:
 *  - products.updated : تغییر محصولات (موجودی، تصویر، توضیحات، ویژگی…) — صف ۵ دقیقه‌ای
 *  - product.deleted  : حذف محصول
 *  - order.status     : تغییر وضعیت سفارش مرکزی
 *  - order.tracking   : ثبت کد رهگیری
 *  - order.refund     : انجام مرجوعی (WooCommerce Refund)
 *
 * امضا: X-Dastyar-Signature = HMAC-SHA256(body, API Key فروشنده)
 * نسخه ۲ (v1.12.0): X-Dastyar-Signature-V2 = HMAC-SHA256(ts.body) + هدر X-Dastyar-Timestamp
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Dastyar_Webhooks {

	const QUEUE = 'dastyar_push_queue';

	public function __construct() {
		add_action( 'woocommerce_new_product', array( $this, 'queue_product' ) );
		add_action( 'woocommerce_update_product', array( $this, 'queue_product' ) );
		add_action( 'woocommerce_product_set_stock', array( $this, 'queue_product_from_obj' ) );
		add_action( 'woocommerce_variation_set_stock', array( $this, 'queue_variation_parent' ) );
		// تغییر «وضعیت موجودی» (موجود/ناموجود) — پوشش تغییراتی که set_stock رخ نمی‌دهد
		add_action( 'woocommerce_product_set_stock_status', array( $this, 'queue_product_from_stock_status' ), 10, 3 );
		add_action( 'woocommerce_variation_set_stock_status', array( $this, 'queue_product_from_stock_status' ), 10, 3 );
		add_action( 'wp_trash_post', array( $this, 'queue_product_delete' ) );
		add_action( 'woocommerce_order_status_changed', array( $this, 'push_order_status' ), 20, 4 );
		add_action( 'woocommerce_order_refunded', array( $this, 'push_refund' ), 20, 2 );
	}

	/* ------------------------------------------------------------------
	 * صف تغییرات محصول
	 * ---------------------------------------------------------------- */

	public function queue_product( $product_id ) {
		$this->enqueue( (int) $product_id );
	}

	public function queue_product_from_obj( $product ) {
		if ( $product instanceof WC_Product ) {
			$this->enqueue( $product->get_parent_id() ? $product->get_parent_id() : $product->get_id() );
		}
	}

	public function queue_variation_parent( $variation ) {
		$this->queue_product_from_obj( $variation );
	}

	/** تغییر وضعیت موجودی (instock/outofstock) — محصول والد در صف قرار می‌گیرد */
	public function queue_product_from_stock_status( $product_id, $stock_status = '', $product = null ) {
		if ( $product instanceof WC_Product ) {
			$this->queue_product_from_obj( $product );
			if ( ! $product->get_parent_id() ) {
				$this->maybe_notify_outofstock( $product->get_id(), (string) $stock_status );
			}
			return;
		}
		$parent_id = (int) wp_get_post_parent_id( (int) $product_id );
		$this->enqueue( $parent_id ? $parent_id : (int) $product_id );
		if ( ! $parent_id ) {
			$this->maybe_notify_outofstock( (int) $product_id, (string) $stock_status );
		}
	}

	/**
	 * هشدار ایمیلی ناموجودی ناگهانی به مدیر مرکز (v1.5.0) —
	 * برای هر محصول حداکثر یک‌بار در ۲۴ ساعت (جلوگیری از اسپم).
	 */
	public function maybe_notify_outofstock( $product_id, $stock_status ) {
		if ( 'outofstock' !== (string) $stock_status ) {
			return;
		}
		if ( 'yes' !== get_option( 'dastyar_oos_notify', 'yes' ) ) {
			return;
		}
		$tkey = 'dastyar_oos_mail_' . (int) $product_id;
		if ( get_transient( $tkey ) ) {
			return;
		}
		set_transient( $tkey, 1, DAY_IN_SECONDS );
		$name = get_the_title( $product_id ) ?: ( '#' . (int) $product_id );
		wp_mail(
			get_option( 'admin_email' ),
			'⚠ ناموجود شدن کالا در انبار دستیار شاپ',
			sprintf(
				"کالای «%s» (شناسه %d) هم‌اکنون در سایت مرکزی ناموجود شد.\nفروشگاه‌های متصل با سینک خودکار جلو می‌روند و این کالا در آن‌ها هم ناموجود می‌شود.\nمشاهده محصول: %s",
				$name,
				(int) $product_id,
				admin_url( 'post.php?post=' . (int) $product_id . '&action=edit' )
			)
		);
	}

	public function queue_product_delete( $post_id ) {
		if ( 'product' === get_post_type( $post_id ) ) {
			$queue = get_option( self::QUEUE, array() );
			$queue['deleted'][ (int) $post_id ] = (int) $post_id;
			update_option( self::QUEUE, $queue, false );
		}
	}

	protected function enqueue( $product_id ) {
		if ( 'product' !== get_post_type( $product_id ) ) {
			return;
		}
		$queue = get_option( self::QUEUE, array() );
		$queue['updated'][ $product_id ] = $product_id;
		update_option( self::QUEUE, $queue, false );
	}

	/** پردازش صف توسط WP-Cron و ارسال دسته‌ای به تمام فروشنده‌های متصل */
	public function process_queue() {
		$queue = get_option( self::QUEUE, array() );
		if ( empty( $queue['updated'] ) && empty( $queue['deleted'] ) ) {
			return;
		}
		update_option( self::QUEUE, array(), false );

		$vendors = Dastyar::instance()->vendors->connected_vendors();
		foreach ( $vendors as $uid ) {
			if ( ! empty( $queue['updated'] ) ) {
				// رده‌بندی فروشندگان: پوش فقط محصولات مجاز رده (v1.5.0)
				$allowed_updates = Dastyar_Tiers::filter_ids( $uid, (array) $queue['updated'] );
				if ( $allowed_updates ) {
					$this->send( $uid, 'products.updated', array( 'product_ids' => array_values( $allowed_updates ) ), false );
				}
			}
			foreach ( (array) ( $queue['deleted'] ?? array() ) as $pid ) {
				$this->send( $uid, 'product.deleted', array( 'product_id' => $pid ), false );
			}
		}
	}

	/* ------------------------------------------------------------------
	 * رویدادهای سفارش
	 * ---------------------------------------------------------------- */

	public function push_order_status( $order_id, $from, $to, $order ) {
		if ( ! $order instanceof WC_Order ) {
			$order = wc_get_order( $order_id );
		}
		if ( ! $order || ! $order->get_meta( '_dastyar_remote_ref' ) ) {
			return;
		}
		// فقط وضعیت‌های معنادار برای فروشنده ارسال می‌شود (مثلاً pending دوباره ارسال نمی‌شود)
		// (v1.11.1) «تحویل پست شده» و «تعلیق شده» به فهرست وب‌هوک‌ها افزوده شد تا به محض تغییر، سایت فروشنده
		// مطلع شود (سفارش‌های ترکیبی به سینک دوره‌ای تکیه داشتند — سریع‌تر).
		$allowed = (array) apply_filters( 'dastyar_push_statuses', array( 'processing', 'posted', 'completed', 'on-hold', 'cancelled', 'refunded', Dastyar_Statuses::SUSPENDED, Dastyar_Statuses::CANCELREQ ) );
		if ( ! in_array( $to, $allowed, true ) ) {
			return;
		}
		$vendor_id = (int) $order->get_meta( '_dastyar_vendor_id' );
		$this->send( $vendor_id, 'order.status', array(
			'remote_order_id' => (int) $order->get_meta( '_dastyar_remote_order_id' ),
			'status'          => $to,
			'cancel'          => self::cancel_info( $order ), // v1.15.0 — دلیل/وضعیت درخواست لغو تامین‌کننده (برای نمایش به فروشنده)
		), true, $order );
	}

	/**
	 * (v1.15.0) اطلاعات عمومی «درخواست لغو» که فروشنده باید ببیند: وضعیت (pending/approved/rejected)، دلیل، دامنه (کل یا بخشی)
	 * و تصمیم مرکز. هیچ اطلاعاتی از تامین‌کننده (نام/قیمت تامین) در آن نیست — نام تامین‌کننده برای فروشنده فاش نمی‌شود.
	 */
	public static function cancel_info( $order ) {
		if ( ! $order instanceof WC_Order ) {
			return array();
		}
		$c = $order->get_meta( '_dastyar_cancel_public' );
		return is_array( $c ) ? $c : array();
	}

	/** (v1.15.0) ارسال فوری وضعیت+اطلاعات لغو بدون تغییر وضعیت کل سفارش (مثلاً لغو بخشی از سفارش چندتامین‌کننده‌ای) */
	public function push_cancel_info( $order ) {
		if ( ! $order instanceof WC_Order || ! $order->get_meta( '_dastyar_remote_ref' ) ) {
			return;
		}
		$this->send( (int) $order->get_meta( '_dastyar_vendor_id' ), 'order.status', array(
			'remote_order_id' => (int) $order->get_meta( '_dastyar_remote_order_id' ),
			'status'          => $order->get_status(),
			'cancel'          => self::cancel_info( $order ),
		), true, $order );
	}

	/** ثبت کد رهگیری و ارسال آن به سایت فروشنده (از متاباکس سفارش سایت مرکزی صدا زده می‌شود) */
	public function push_tracking( WC_Order $order ) {
		$vendor_id = (int) $order->get_meta( '_dastyar_vendor_id' );
		if ( ! $vendor_id ) {
			return;
		}
		$this->send( $vendor_id, 'order.tracking', array(
			'remote_order_id' => (int) $order->get_meta( '_dastyar_remote_order_id' ),
			'tracking_code'   => (string) $order->get_meta( '_dastyar_tracking_code' ),
			'carrier'         => (string) $order->get_meta( '_dastyar_tracking_carrier' ),
			'status'          => $order->get_status(),
		), true, $order );
	}

	/** ارسال قوانین عودت + آدرس انبار مرجوعی به همه فروشندگان متصل (بعد از ذخیره تنظیمات مرکز) */
	public function push_rma_rules() {
		$data = array(
			'rules'          => (string) get_option( 'dastyar_rma_rules', '' ),
			'return_address' => (string) get_option( 'dastyar_return_address', '' ),
			'window_days'    => (int) get_option( 'dastyar_rma_window_days', 7 ), // v1.12.3 — مهلت درخواست مرجوعی
		);
		foreach ( Dastyar::instance()->vendors->connected_vendors() as $uid ) {
			$this->send( $uid, 'rma.rules', $data, false );
		}
	}

	/** (v1.11.2) انتشار فوری مانیفست به‌روزرسانی کانکتور به همه فروشندگان متصل (بعد از ذخیره تنظیمات مرکز)
	 * تا سایت فروشنده بدون انتظار برای سینک دوره‌ای، همان لحظه اعلان را در نوار ابزار پیشخوانش نمایش دهد */
	public function push_connector_update() {
		if ( ! class_exists( 'Dastyar_Rest' ) ) {
			return;
		}
		$m = Dastyar_Rest::update_manifest();
		foreach ( Dastyar::instance()->vendors->connected_vendors() as $uid ) {
			$this->send( $uid, 'connector.update', (array) $m, false );
		}
	}

	public function push_refund( $order_id, $refund_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order || ! $order->get_meta( '_dastyar_remote_ref' ) ) {
			return;
		}
		$refund = wc_get_order( $refund_id );
		$this->send( (int) $order->get_meta( '_dastyar_vendor_id' ), 'order.refund', array(
			'remote_order_id' => (int) $order->get_meta( '_dastyar_remote_order_id' ),
			'amount'          => $refund ? abs( (float) $refund->get_total() ) : 0,
			'reason'          => $refund ? (string) $refund->get_reason() : '',
		), true, $order );
	}

	/* ------------------------------------------------------------------
	 * ارسال وب‌هوک
	 * ---------------------------------------------------------------- */

	/**
	 * @return bool|WP_Error
	 */
	public function send( $vendor_id, $event, array $data, $blocking = true, $order = null, $is_retry = false ) {
		$vendors = Dastyar::instance()->vendors;
		$site    = $vendors->site_url( $vendor_id );
		$key     = $vendors->raw_key( $vendor_id );
		if ( ! $site || ! $key ) {
			return false;
		}

		$url  = trailingslashit( $site ) . 'wp-json/dastyar-connect/v1/webhook';
		$ts   = (string) time();
		$body = wp_json_encode( array(
			'event' => $event,
			'data'  => $data,
			'at'    => current_time( 'c' ),
		) );

		$response = wp_remote_post( $url, array(
			'timeout'  => $blocking ? 15 : 2,
			'blocking' => $blocking,
			'headers'  => array(
				'Content-Type'           => 'application/json',
				'X-Dastyar-Signature'    => hash_hmac( 'sha256', $body, $key ),
				'X-Dastyar-Signature-V2' => hash_hmac( 'sha256', $ts . '.' . $body, $key ),
				'X-Dastyar-Timestamp'    => $ts,
				'X-Dastyar-Event'        => $event,
			),
			'body'     => $body,
		) );

		if ( ! $blocking ) {
			return true; // ارسال غیرمسدودکننده — جبران با سینک دوره‌ای (Pull) سمت فروشنده انجام می‌شود
		}

		$error = null;
		if ( is_wp_error( $response ) ) {
			$error = $response->get_error_message();
		} elseif ( (int) wp_remote_retrieve_response_code( $response ) >= 400 ) {
			$error = 'HTTP ' . wp_remote_retrieve_response_code( $response );
		}

		if ( $error ) {
			Dastyar::instance()->logger->log_event( sprintf( 'Webhook failed [%s] vendor %d: %s', $event, $vendor_id, $error ), 'error' );
			if ( $order instanceof WC_Order ) {
				$order->add_order_note( sprintf( 'ارسال وب‌هوک «%s» به فروشگاه فروشنده ناموفق بود: %s', $event, $error ) );
			}
			if ( ! $is_retry ) {
				self::queue_failed( $vendor_id, $event, $data, (string) $error );
			}
			return new WP_Error( 'dastyar_webhook_failed', $error );
		}

		Dastyar::instance()->logger->log_event( sprintf( 'Webhook sent [%s] vendor %d', $event, $vendor_id ) );
		return true;
	}

	/* ------------------------------------------------------------------
	 * لاگ تحویل + تلاش مجدد (v1.12.0) — جدول dastyar_webhook_log
	 * ---------------------------------------------------------------- */

	/** ثبت ارسال ناموفق (مسدودکننده) در صف تلاش مجدد */
	public static function queue_failed( $vendor_id, $event, array $data, $error ) {
		global $wpdb;
		$now = current_time( 'mysql' );
		$wpdb->insert(
			$wpdb->prefix . 'dastyar_webhook_log',
			array(
				'vendor_id'  => (int) $vendor_id,
				'event'      => substr( (string) $event, 0, 60 ),
				'payload'    => wp_json_encode( $data ),
				'code'       => substr( (string) $error, 0, 190 ),
				'attempts'   => 1,
				'status'     => 'queued',
				'next_try'   => gmdate( 'Y-m-d H:i:s', time() + self::backoff( 1 ) ),
				'created_at' => $now,
				'updated_at' => $now,
			),
			array( '%d', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s' )
		);
	}

	/** فاصله تلاش بعدی برحسب ثانیه: ۵ دقیقه، ۳۰ دقیقه، ۲ ساعت، ۱۲ ساعت */
	public static function backoff( $attempts ) {
		$steps = array( 300, 1800, 7200, 43200 );
		return $steps[ min( max( 0, (int) $attempts - 1 ), 3 ) ];
	}

	/** پردازش صف (کرون ۵ دقیقه‌ای) — حداکثر ۲۰ مورد در هر اجرا */
	public function process_retries() {
		global $wpdb;
		$table = $wpdb->prefix . 'dastyar_webhook_log';
		$rows  = $wpdb->get_results( $wpdb->prepare(
			"SELECT * FROM {$table} WHERE status = %s AND next_try <= %s ORDER BY next_try ASC LIMIT 20", // phpcs:ignore
			'queued', current_time( 'mysql' )
		) );
		foreach ( (array) $rows as $row ) {
			$res = $this->send( (int) $row->vendor_id, (string) $row->event, (array) json_decode( (string) $row->payload, true ), true, null, true );
			if ( is_wp_error( $res ) ) {
				$att = (int) $row->attempts + 1;
				if ( $att >= 5 ) {
					$wpdb->update( $table,
						array( 'attempts' => $att, 'status' => 'failed', 'code' => substr( $res->get_error_message(), 0, 190 ), 'updated_at' => current_time( 'mysql' ) ),
						array( 'id' => (int) $row->id ), array( '%d', '%s', '%s', '%s' ), array( '%d' ) );
				} else {
					$wpdb->update( $table,
						array( 'attempts' => $att, 'next_try' => gmdate( 'Y-m-d H:i:s', time() + self::backoff( $att ) ), 'code' => substr( $res->get_error_message(), 0, 190 ), 'updated_at' => current_time( 'mysql' ) ),
						array( 'id' => (int) $row->id ), array( '%d', '%s', '%s', '%s' ), array( '%d' ) );
				}
			} else {
				$wpdb->update( $table,
					array( 'status' => 'sent', 'code' => '', 'updated_at' => current_time( 'mysql' ) ),
					array( 'id' => (int) $row->id ), array( '%s', '%s', '%s' ), array( '%d' ) );
			}
		}
		// هرس خودکار: ارسال‌شده/ناموفق‌های قدیمی‌تر از ۳۰ روز
		$wpdb->query( $wpdb->prepare(
			"DELETE FROM {$table} WHERE status IN ('sent','failed') AND updated_at < %s", // phpcs:ignore
			gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS )
		) );
	}

	/** تلاش مجدد دستی از پیشخوان */
	public function retry_now( $id ) {
		global $wpdb;
		$table = $wpdb->prefix . 'dastyar_webhook_log';
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", (int) $id ) ); // phpcs:ignore
		if ( ! $row ) {
			return false;
		}
		$res = $this->send( (int) $row->vendor_id, (string) $row->event, (array) json_decode( (string) $row->payload, true ), true, null, true );
		if ( is_wp_error( $res ) ) {
			$wpdb->update( $table,
				array( 'attempts' => (int) $row->attempts + 1, 'status' => 'queued', 'next_try' => gmdate( 'Y-m-d H:i:s', time() + self::backoff( (int) $row->attempts + 1 ) ), 'code' => substr( $res->get_error_message(), 0, 190 ), 'updated_at' => current_time( 'mysql' ) ),
				array( 'id' => (int) $row->id ), array( '%d', '%s', '%s', '%s', '%s' ), array( '%d' ) );
			return false;
		}
		$wpdb->update( $table,
			array( 'status' => 'sent', 'code' => '', 'updated_at' => current_time( 'mysql' ) ),
			array( 'id' => (int) $row->id ), array( '%s', '%s', '%s' ), array( '%d' ) );
		return true;
	}

	/** خواندن لاگ برای پیشخوان */
	public static function get_log( $limit = 100, $status = '' ) {
		global $wpdb;
		$table = $wpdb->prefix . 'dastyar_webhook_log';
		$limit = max( 1, min( 500, (int) $limit ) );
		if ( in_array( $status, array( 'queued', 'sent', 'failed' ), true ) ) {
			return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE status = %s ORDER BY id DESC LIMIT {$limit}", $status ) ); // phpcs:ignore
		}
		return $wpdb->get_results( "SELECT * FROM {$table} ORDER BY id DESC LIMIT {$limit}" ); // phpcs:ignore
	}
}
