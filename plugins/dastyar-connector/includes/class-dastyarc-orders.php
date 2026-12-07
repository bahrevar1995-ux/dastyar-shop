<?php
/**
 * انتقال سفارش استاندارد WooCommerce فروشنده به سایت مرکزی
 * + وضعیت سفارش سفارشی «ارسال شده به دستیارشاپ» (wc-dastyar-sent)
 *
 * حالت انتقال (تنظیم dastyarc_order_mode):
 * - auto   → ارسال خودکار به‌محض رسیدن سفارش به وضعیت‌های انتخابی (رفتار پیش‌فرض قبلی، بدون تغییر)
 * - manual → ارسال فقط با دکمه/اقدام دستی فروشنده از لیست سفارش‌ها یا متاباکس سفارش
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class DastyarC_Orders {

	const SENT_STATUS      = 'dastyar-sent';      // نامک وضعیت (بدون wc-)
	const MIXED_STATUS     = 'dastyar-mixed';     // (v1.9.2) «سفارش ترکیبی» — بخشی از اقلام دستیار و بخشی فروشنده
	const CANCELREQ_STATUS = 'dastyar-cancelreq'; // (v1.16.0) «معلق (درخواست لغو)» — تامین‌کننده درخواست لغو داده و تصمیم با مرکز است
	const SUSPENDED_STATUS = 'dastyar-suspended'; // (v1.9.2) «تعلیق شده» توسط مرکز — اتصال قطع و مدیریت سفارش واگذار به فروشنده

	public function __construct() {
		// هوک‌های ارسال خودکار فقط در حالت «خودکار» ثبت می‌شوند؛ در حالت «دستی» هیچ ارسال خودکاری اتفاق نمی‌افتد
		if ( 'manual' !== get_option( 'dastyarc_order_mode', 'auto' ) ) {
			foreach ( (array) get_option( 'dastyarc_send_statuses', array( 'processing' ) ) as $status ) {
				add_action( 'woocommerce_order_status_' . sanitize_key( $status ), array( $this, 'maybe_send' ), 10, 1 );
			}
		}
		add_action( 'admin_post_dastyarc_send_order', array( $this, 'handle_manual_send' ) );

		// v1.7.12 — همگام‌سازی لغو: سفارش متصل به مرکز که لغو می‌شود ← در مرکز هم «لغو شده» شود
		// v1.8.0 — روی status_changed سوار شدیم تا «وضعیت قبلی» هم در دسترس باشد: اگر مرکز لغو را نپذیرفت
		// (مثلاً سفارش «تحویل پست شده») وضعیت محلی به‌صورت خودکار به حالت قبل برمی‌گردد.
		add_action( 'woocommerce_order_status_changed', array( $this, 'push_cancel_wc' ), 20, 4 );
		add_action( 'admin_notices', array( $this, 'cancel_denied_notice' ) );

		// وضعیت سفارش سفارشی «ارسال شده به دستیارشاپ»
		add_action( 'init', array( $this, 'register_status' ) );
		add_filter( 'wc_order_statuses', array( $this, 'add_status' ) );
		add_filter( 'woocommerce_order_is_paid_statuses', array( $this, 'paid_statuses' ) );

		// نشانه‌گذاری سفارش‌هایی که قلم دستیار دارند (برای ستاره سبز + فیلتر لیست سفارش‌ها)
		add_action( 'woocommerce_checkout_create_order', array( $this, 'mark_dastyar_order' ) );
	}

	/** پرچم _dastyarc_has_items هنگام ثبت سفارش از چک‌اوت (بدون save مجدد — در همان فلو ذخیره می‌شود) */
	public function mark_dastyar_order( $order ) {
		if ( $order instanceof WC_Order && self::has_remote_items( $order ) ) {
			$order->update_meta_data( '_dastyarc_has_items', 1 );
		}
	}

	/* ------------------------------------------------------------------
	 * وضعیت سفارش سفارشی
	 * ---------------------------------------------------------------- */

	public function register_status() {
		register_post_status( 'wc-' . self::SENT_STATUS, array(
			'label'                     => 'ارسال شده به دستیارشاپ',
			'public'                    => false,
			'exclude_from_search'       => false,
			'show_in_admin_all_list'    => true,
			'show_in_admin_status_list' => true,
			'label_count'               => _n_noop( 'ارسال شده به دستیارشاپ <span class="count">(%s)</span>', 'ارسال شده به دستیارشاپ <span class="count">(%s)</span>' ),
		) );
		// (v1.9.2) «سفارش ترکیبی» — قسمتی از اقلام به مرکز رفته و قسمتی با فروشنده مانده است
		register_post_status( 'wc-' . self::MIXED_STATUS, array(
			'label'                     => 'سفارش ترکیبی',
			'public'                    => false,
			'exclude_from_search'       => false,
			'show_in_admin_all_list'    => true,
			'show_in_admin_status_list' => true,
			'label_count'               => _n_noop( 'سفارش ترکیبی <span class="count">(%s)</span>', 'سفارش ترکیبی <span class="count">(%s)</span>' ),
		) );
		// (v1.16.0) «معلق (درخواست لغو)» — درخواست لغو تامین‌کننده در دست بررسی مرکز؛ اتصال سفارش حفظ می‌شود
		register_post_status( 'wc-' . self::CANCELREQ_STATUS, array(
			'label'                     => 'معلق (درخواست لغو)',
			'public'                    => false,
			'exclude_from_search'       => false,
			'show_in_admin_all_list'    => true,
			'show_in_admin_status_list' => true,
			'label_count'               => _n_noop( 'معلق (درخواست لغو) <span class="count">(%s)</span>', 'معلق (درخواست لغو) <span class="count">(%s)</span>' ),
		) );
		// (v1.9.2) «تعلیق شده» — مرکز سفارش را به تعلیق برده؛ اتصال با مرکز قطع و مدیریت کامل سفارش با فروشنده است
		register_post_status( 'wc-' . self::SUSPENDED_STATUS, array(
			'label'                     => 'تعلیق شده',
			'public'                    => false,
			'exclude_from_search'       => false,
			'show_in_admin_all_list'    => true,
			'show_in_admin_status_list' => true,
			'label_count'               => _n_noop( 'تعلیق شده <span class="count">(%s)</span>', 'تعلیق شده <span class="count">(%s)</span>' ),
		) );
	}

	public function add_status( $statuses ) {
		$new = array();
		foreach ( $statuses as $slug => $label ) {
			$new[ $slug ] = $label;
			if ( 'wc-processing' === $slug ) {
				$new[ 'wc-' . self::SENT_STATUS ]  = 'ارسال شده به دستیارشاپ';
				$new[ 'wc-' . self::MIXED_STATUS ] = 'سفارش ترکیبی';
			}
		}
		foreach ( array( self::SENT_STATUS => 'ارسال شده به دستیارشاپ', self::MIXED_STATUS => 'سفارش ترکیبی', self::SUSPENDED_STATUS => 'تعلیق شده', self::CANCELREQ_STATUS => 'معلق (درخواست لغو)' ) as $s => $l ) {
			if ( ! isset( $new[ 'wc-' . $s ] ) ) {
				$new[ 'wc-' . $s ] = $l;
			}
		}
		return $new;
	}

	/** این وضعیت‌ها به معنای «پرداخت‌شده»‌اند تا رفتار ووکامرس (ایمیل/گزارش/قابلیت‌ها) حفظ شود */
	public function paid_statuses( $statuses ) {
		$statuses[] = self::SENT_STATUS;
		$statuses[] = self::MIXED_STATUS;
		$statuses[] = self::CANCELREQ_STATUS; // وجه هنوز پرداخت‌شده است تا تصمیم مرکز
		return $statuses;
	}

	/* ------------------------------------------------------------------
	 * منطق ارسال (عملکرد قبلی حفظ شده)
	 * ---------------------------------------------------------------- */

	public static function has_remote_items( WC_Order $order ) {
		foreach ( $order->get_items() as $item ) {
			if ( self::item_is_remote( $item ) ) {
				return true;
			}
		}
		return false;
	}

	/** آیا این قلم متعلق به دستیار (مرکز) است؟ — همان قاعده نگاشت محصول/متغیر به مرکز + رعایت «خروج از دراپ‌شیپینگ» */
	public static function item_is_remote( $item ) {
		$var_id = (int) $item->get_variation_id();
		$pid    = (int) $item->get_product_id();
		if ( $var_id && get_post_meta( $var_id, '_dastyar_remote_var_id', true ) ) {
			// (v1.7.8) والدِ جداشده ← قلم جزو دستیار حساب نمی‌شود
			$parent = (int) wp_get_post_parent_id( $var_id );
			return ! ( $parent && get_post_meta( $parent, '_dastyarc_detached', true ) );
		}
		return (bool) ( $pid && get_post_meta( $pid, '_dastyar_remote_id', true ) && ! get_post_meta( $pid, '_dastyarc_detached', true ) );
	}

	/**
	 * مبلغ فروش قلم (واحد × تعداد) — بدون مالیات؛ برای تب «سفارشات دستیار» و «گزارش‌ها» (v1.13.0)
	 */
	public static function item_sale_total( $item ) {
		return (float) $item->get_total();
	}

	/**
	 * مبلغ تامین قلم: متای «_dastyar_supplier_price» محصول/واریانت × تعداد.
	 * تنها نشانهٔ محلیِ هزینه است (هیچ قیمت تامینِ تاریخی به‌تفکیک سفارش ذخیره نمی‌شود) — v1.13.0
	 */
	public static function item_cost_total( $item ) {
		$var_id = (int) $item->get_variation_id();
		$pid    = (int) $item->get_product_id();
		$id     = $var_id ?: $pid;
		if ( ! $id ) {
			return 0.0;
		}
		$unit = (float) get_post_meta( $id, '_dastyar_supplier_price', true );
		if ( ! $unit && $var_id && $pid ) {
			$unit = (float) get_post_meta( $pid, '_dastyar_supplier_price', true ); // بازگشت به قیمت محصول والد
		}
		$qty = max( 1, (int) $item->get_quantity() );
		return $unit * $qty;
	}

	/** جمع مبلغ فروش «فقط اقلام دستیار» یک سفارش — برای نمایش مبلغِ واقعیِ مربوط به دستیار در سفارش‌های ترکیبی (v1.13.0) */
	public static function remote_items_total( WC_Order $order ) {
		$sum = 0.0;
		foreach ( $order->get_items() as $item ) {
			if ( self::item_is_remote( $item ) ) {
				$sum += self::item_sale_total( $item ) + (float) $item->get_total_tax();
			}
		}
		return $sum;
	}

	/** تفکیک اقلام سفارش به «دستیار» و «فروشنده» — پایه منطق «سفارش ترکیبی» (v1.9.2) */
	public static function order_parts( WC_Order $order ) {
		$remote = 0;
		$local  = 0;
		foreach ( $order->get_items() as $item ) {
			if ( self::item_is_remote( $item ) ) {
				$remote++;
			} else {
				$local++;
			}
		}
		return array( 'remote' => $remote, 'local' => $local );
	}

	/** آیا مرکز سفارش را «تعلیق» کرده و اتصالش قطع شده است؟ (v1.9.2) */
	public static function is_link_broken( $order ) {
		return $order instanceof WC_Order && (bool) $order->get_meta( '_dastyarc_link_broken' );
	}

	/**
	 * آیا این سفارش «موفق» محسوب می‌شود؟ — برای آمار تب «گزارش‌ها» (v1.13.1).
	 * موفق = در جریان موفق دستیار (ارسال‌شده/ترکیبی/در حال پردازش/در انتظار پست) یا «تکمیل‌شده».
	 * ناموفق = لغو/مرجوع/ناموفق، سفارش «تعلیق‌شده» (اتصالش با مرکز قطع شده و دیگر جزو موفق‌های
	 * مرکز شمرده نمی‌شود — طبق یادداشت ثبت‌شده در DastyarC_Listener)، یا هنوز در انتظار (pending).
	 */
	public static function is_successful( WC_Order $order ) {
		if ( self::is_link_broken( $order ) ) {
			return false;
		}
		$bad = array( 'pending', 'cancelled', 'refunded', 'failed', self::SUSPENDED_STATUS, self::CANCELREQ_STATUS );
		return ! in_array( $order->get_status(), $bad, true );
	}

	/** برچسب فارسی وضعیت هر «بخش» از سفارش ترکیبی (v1.9.2) */
	public static function part_label( $part ) {
		$map = array(
			'pending'    => 'در انتظار اقدام',
			'processing' => 'در حال آماده‌سازی',
			'posted'     => 'تحویل پست شده',
			'completed'  => 'تکمیل شده',
			'cancelled'  => 'لغو شده',
		);
		return $map[ $part ] ?? (string) $part;
	}

	/**
	 * دروازه تکمیل سفارش ترکیبی (v1.9.2): وقتی «بخش دستیار» و «بخش فروشنده» هر دو به «تکمیل شده» رسیدند،
	 * سفارش به‌صورت خودکار wc-completed می‌شود؛ تا آن لحظه در حالت «سفارش ترکیبی» با وضعیت منفصل هر بخش می‌ماند.
	 */
	public static function maybe_complete_mixed( $order ) {
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		if ( ! $order->get_meta( '_dastyarc_mixed' ) || self::is_link_broken( $order ) ) {
			return;
		}
		if ( 'completed' !== $order->get_status()
			&& 'completed' === (string) $order->get_meta( '_dastyarc_part_center' )
			&& 'completed' === (string) $order->get_meta( '_dastyarc_part_vendor' ) ) {
			$order->update_status( 'completed', 'سفارش ترکیبی: هر دو بخش (دستیار و فروشنده) به اتمام رسید.' );
		}
	}

	public function maybe_send( $order_id ) {
		// دفاع دولایه: حتی اگر هوک به هر دلیلی فراخوانی شد، در حالت «دستی» هیچ ارسال خودکاری انجام نشود
		if ( 'manual' === get_option( 'dastyarc_order_mode', 'auto' ) ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( ! $order || $order->get_meta( '_dastyarc_sent' ) || ! self::has_remote_items( $order ) ) {
			return;
		}
		self::send( $order );
	}

	/**
	 * v1.8.0 — نسخه هوک همگام‌سازی لغو که «وضعیت قبلی» را هم می‌داند (برای بازگشت خودکار هنگام رد مرکز).
	 */
	public function push_cancel_wc( $order_id, $from, $to, $order ) {
		if ( 'cancelled' !== (string) $to ) {
			return;
		}
		$this->push_cancel( $order_id, (string) $from );
	}

	/**
	 * v1.7.12 — پس از لغو سفارشِ متصل به مرکز، لغو را به مرکز همگام می‌کنیم.
	 * v1.8.0 — اگر مرکز لغو را نپذیرفت (کد dastyar_locked؛ مثلاً «تحویل پست شده») وضعیت محلی
	 * به‌صورت خودکار به حالت قبلی برمی‌گردد و اعلان شفاف به فروشنده نشان داده می‌شود.
	 * سفارش‌هایی که هرگز به مرکز نرفته‌اند (بدون شناسه مرکزی) نادیده گرفته می‌شوند؛
	 * مستقل از حالت ارسال خودکار/دستی — سینک وضعیت با ارسال سفارش فرق دارد.
	 *
	 * @param int    $order_id شناسه سفارش محلی
	 * @param string $from     وضعیت قبلی (در صورت رد مرکز، به همین وضعیت برمی‌گردیم)
	 */
	public function push_cancel( $order_id, $from = '' ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		$remote = (int) $order->get_meta( '_dastyarc_remote_order_id' );
		if ( ! $remote ) {
			return; // سفارش در مرکز ثبت نشده — چیزی برای همگام‌سازی نیست
		}
		if ( self::is_link_broken( $order ) ) {
			return; // (v1.9.2) سفارش «تعلیق‌شده» است؛ اتصال با مرکز قطع شده و دیگر هیچ همگام‌سازی‌ای انجام نمی‌شود
		}
		$result = DastyarC_Client::update_order_status( $remote, 'cancelled' );
		if ( is_wp_error( $result ) ) {
			if ( 'dastyar_locked' === $result->get_error_code() ) {
				// مرکز لغو را نپذیرفت ← یادداشت شفاف + برگشت وضعیت محلی به حالت قبل + اعلان مدیریت
				$msg = $result->get_error_message();
				DastyarC::log( sprintf( 'Push cancel denied (order #%d → remote #%d): %s', $order_id, $remote, $msg ), 'error' );
				$order->add_order_note( 'مرکز لغو سفارش را نپذیرفت: ' . $msg );
				if ( '' !== (string) $from && 'cancelled' !== (string) $from ) {
					$order->set_status( $from, 'بازگشت خودکار به وضعیت قبلی پس از رد لغو توسط مرکز.' );
					$order->save();
				}
				set_transient( 'dastyarc_cancel_denied_' . get_current_user_id(), (string) $msg, 60 );
				return;
			}
			DastyarC::log( sprintf( 'Push cancel failed (order #%d → remote #%d): %s', $order_id, $remote, $result->get_error_message() ), 'error' );
			$order->add_order_note( 'همگام‌سازی لغو با مرکز ناموفق بود؛ لطفاً از پنل دستیار پیگیری کنید.' );
			return;
		}
		if ( ! empty( $result['ok'] ) && empty( $result['changed'] ) ) {
			return; // مرکز از قبل لغو بود — سکوت، بدون تکرار یادداشت
		}
		DastyarC::log( sprintf( 'Push cancel OK (order #%d → remote #%d)', $order_id, $remote ) );
		$order->add_order_note( 'لغو سفارش با سایت مرکزی همگام شد.' );
	}

	/** اعلان رد لغو توسط مرکز — در پیشخوان فروشنده (یک‌بارمصرف) */
	public function cancel_denied_notice() {
		$msg = get_transient( 'dastyarc_cancel_denied_' . get_current_user_id() );
		if ( ! $msg ) {
			return;
		}
		delete_transient( 'dastyarc_cancel_denied_' . get_current_user_id() );
		printf(
			'<div class="notice notice-error"><p><strong>لغو سفارش انجام نشد.</strong> %s وضعیت سفارش به حالت قبلی برگردانده شد.</p></div>',
			esc_html( (string) $msg ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- متن کنترل‌شده است
		);
	}

	/** برچسب فارسی وضعیت سفارش — یک‌جا برای پیام‌های لغو (v1.8.0) */
	public static function status_label( $slug ) {
		$slug = preg_replace( '/^wc-/', '', (string) $slug );
		$map  = array(
			'pending'             => 'در انتظار پرداخت',
			'processing'          => 'در حال انجام',
			'on-hold'             => 'در انتظار بررسی',
			'completed'            => 'تکمیل شده',
			'cancelled'            => 'لغو شده',
			'refunded'             => 'مرجوع شده',
			'failed'               => 'ناموفق',
			'posted'               => 'تحویل پست شده (ارسال شده به پست)',
			self::SENT_STATUS      => 'ارسال شده به دستیارشاپ',
			self::MIXED_STATUS     => 'سفارش ترکیبی',
			self::SUSPENDED_STATUS => 'تعلیق شده',
			self::CANCELREQ_STATUS => 'معلق (درخواست لغو در حال بررسی مرکز)',
		);
		if ( isset( $map[ $slug ] ) ) {
			return $map[ $slug ];
		}
		$label = function_exists( 'wc_get_order_status_name' ) ? wc_get_order_status_name( 'wc-' . $slug ) : '';
		return ( '' === (string) $label || $label === 'wc-' . $slug ) ? $slug : $label;
	}

	public function handle_manual_send() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'دسترسی غیرمجاز' );
		}
		$order_id = (int) ( $_GET['order_id'] ?? 0 );
		if ( ! wp_verify_nonce( sanitize_key( $_GET['_wpnonce'] ?? '' ), 'dastyarc_send_order_' . $order_id ) ) {
			wp_die( 'نشست نامعتبر' );
		}
		$order = wc_get_order( $order_id );
		if ( $order && ! $order->get_meta( '_dastyarc_sent' ) ) {
			self::send( $order );
		}
		wp_safe_redirect( wp_get_referer() ?: admin_url() );
		exit;
	}

	/**
	 * ساخت payload و ارسال به مرکز
	 * @return bool|WP_Error
	 */
	public static function send( WC_Order $order ) {
		$items = array();
		foreach ( $order->get_items() as $item ) {
			$var_id = (int) $item->get_variation_id();
			$pid    = (int) $item->get_product_id();

			$remote_var  = $var_id ? (int) get_post_meta( $var_id, '_dastyar_remote_var_id', true ) : 0;
			$remote_prod = 0;
			if ( $var_id ) {
				$remote_prod = (int) get_post_meta( $var_id, '_dastyar_remote_product_id', true );
			}
			if ( ! $remote_prod ) {
				$remote_prod = $pid ? (int) get_post_meta( $pid, '_dastyar_remote_id', true ) : 0;
			}
			if ( ! $remote_prod ) {
				continue;
			}

			// (v1.7.8) قلمِ متعلق به محصول «از دراپ‌شیپینگ خارج‌شده» ← فروشنده خودش ارسال می‌کند؛ به مرکز منتقل نمی‌شود
			if ( $var_id ) {
				$parent = (int) wp_get_post_parent_id( $var_id );
				if ( $parent && get_post_meta( $parent, '_dastyarc_detached', true ) ) {
					continue;
				}
			}
			if ( $pid && get_post_meta( $pid, '_dastyarc_detached', true ) ) {
				continue;
			}

			$qty     = max( 1, (int) $item->get_quantity() );
			$items[] = array(
				'product_id'   => $remote_prod,
				'variation_id' => $remote_var,
				'quantity'     => $qty,
				'price'        => round( (float) $item->get_total() / $qty, wc_get_price_decimals() ),
			);
		}

		if ( ! $items ) {
			return new WP_Error( 'dastyarc_no_items', 'هیچ قلم دستیاری در سفارش وجود ندارد.' );
		}

		// (v1.13.15) instance_id هایی که فروشنده صراحتاً «پس‌کرایه» علامت زده
		// (تنظیمات ← روش‌های ارسال پس‌کرایه) — مرکز بر اساس همین پرچم تصمیم
		// می‌گیرد، نه بر اساس صفر بودن هزینه (که می‌تواند یک کمپین ارسال رایگان
		// معمولی هم باشد).
		$cod_instances = class_exists( 'DastyarC_Admin' ) ? DastyarC_Admin::cod_shipping_instances() : array();
		$shipping      = array();
		foreach ( $order->get_shipping_methods() as $ship ) {
			$shipping[] = array(
				'method_title' => $ship->get_method_title(),
				'total'        => (float) $ship->get_total(),
				'is_cod'       => in_array( (int) $ship->get_instance_id(), $cod_instances, true ),
			);
		}

		$payload = array(
			'remote_order_id'     => $order->get_id(),
			'remote_order_number' => $order->get_order_number(),
			'remote_site'         => home_url(),
			'billing'             => $order->get_address( 'billing' ),
			'shipping'            => $order->get_address( 'shipping' ),
			'customer_note'       => $order->get_customer_note(),
			'order_date'          => $order->get_date_created() ? (int) $order->get_date_created()->getTimestamp() : time(), // v1.15.0 — برای تشخیص «سفارش پیش از توقف موقت»
			'currency'            => $order->get_currency(),
			'items'               => $items,
			'shipping_lines'      => $shipping,
		);

		$result = DastyarC_Client::create_order( apply_filters( 'dastyarc_order_payload', $payload, $order ) );

		if ( is_wp_error( $result ) && 'dastyar_paused' === $result->get_error_code() ) {
			// (v1.15.0) توقف موقت مرکز: سفارش نگه داشته می‌شود و پس از شروع مجدد خودکار ارسال می‌شود
			if ( ! $order->get_meta( '_dastyarc_paused_pending' ) ) {
				$order->add_order_note( 'ارسال به مرکز به‌دلیل توقف موقت دستیار انجام نشد؛ پس از شروع مجدد خودکار ارسال می‌شود. (' . $result->get_error_message() . ')' );
			}
			$order->update_meta_data( '_dastyarc_paused_pending', 1 );
			$order->save();
			return $result;
		}
		if ( is_wp_error( $result ) && 'dastyar_item_unavailable' === $result->get_error_code() ) {
			// (v1.22.0) مرکز اقلام ناموجود را نپذیرفت — فروشنده باید با مشتری هماهنگ یا سفارش را لغو/بازپرداخت کند
			$order->update_meta_data( '_dastyarc_unavailable', 1 );
			$order->save();
			$order->add_order_note( 'سفارش توسط مرکز پذیرفته نشد؛ اقلام ناموجودند: ' . $result->get_error_message() . ' — با مشتری هماهنگ کنید یا سفارش را لغو و وجه را بازگردانید.' );
			DastyarC::log( 'Order rejected (unavailable) #' . $order->get_id() . ': ' . $result->get_error_message(), 'error' );
			return $result;
		}
		if ( is_wp_error( $result ) ) {
			$order->add_order_note( 'ارسال سفارش به دستیار ناموفق بود: ' . $result->get_error_message() );
			DastyarC::log( 'Order send failed #' . $order->get_id() . ': ' . $result->get_error_message(), 'error' );
			return $result;
		}

		$parts = self::order_parts( $order );

		$order->update_meta_data( '_dastyarc_sent', 1 );
		$order->update_meta_data( '_dastyarc_has_items', 1 );
		$order->update_meta_data( '_dastyarc_remote_order_id', (int) $result['order_id'] );
		$order->update_meta_data( '_dastyarc_remote_order_number', (string) $result['number'] );

		if ( $parts['local'] > 0 ) {
			// (v1.9.2) «سفارش ترکیبی»: فقط اقلام دستیار به مرکز رفتند؛ بخش فروشنده همچنان با خود فروشنده است.
			// از اینجا به‌بعد وضعیت/کد رهگیری هر بخش جداگانه مدیریت می‌شود تا هر دو «تکمیل» شوند.
			$order->update_meta_data( '_dastyarc_mixed', 1 );
			$order->update_meta_data( '_dastyarc_part_center', 'processing' );
			$order->update_meta_data( '_dastyarc_part_vendor', 'pending' );
			$order->add_order_note( sprintf(
				'سفارش ترکیبی: %d قلم دستیار به مرکز ارسال شد (سفارش مرکزی #%s) و %d قلم این فروشگاه همچنان با شماست. تا تکمیل هر دو بخش، سفارش در وضعیت «سفارش ترکیبی» باقی می‌ماند.',
				(int) $parts['remote'],
				$result['number'],
				(int) $parts['local']
			) );
		} else {
			$order->add_order_note( sprintf(
				'سفارش به دستیار شاپ ارسال شد (سفارش مرکزی #%s — وضعیت: %s).',
				$result['number'],
				$result['status']
			) );
		}

		// تغییر وضعیت محلی به «ارسال شده به دستیارشاپ» یا «سفارش ترکیبی»
		if ( in_array( $order->get_status(), array( 'processing', 'on-hold' ), true ) ) {
			$order->set_status( $parts['local'] > 0 ? self::MIXED_STATUS : self::SENT_STATUS );
		}

		$order->save();

		do_action( 'dastyarc_order_sent', $order->get_id(), $result );
		return true;
	}

	/** ثبت درخواست مرجوعی در مرکز */
	public static function request_refund( $order_id, $amount, $reason ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return new WP_Error( 'dastyarc_no_order', 'سفارش یافت نشد.' );
		}
		$remote = (int) $order->get_meta( '_dastyarc_remote_order_id' );
		if ( ! $remote ) {
			return new WP_Error( 'dastyarc_not_sent', 'این سفارش هنوز به مرکز ارسال نشده است.' );
		}
		if ( $amount <= 0 ) {
			return new WP_Error( 'dastyarc_bad_amount', 'مبلغ معتبر نیست.' );
		}
		$result = DastyarC_Client::refund_request( $remote, $amount, $reason );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$order->add_order_note( sprintf( 'درخواست مرجوعی به مرکز ارسال شد — مبلغ: %s — دلیل: %s', wc_price( $amount ), $reason ) );
		return true;
	}
}
