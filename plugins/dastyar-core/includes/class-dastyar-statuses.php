<?php
/**
 * وضعیت سفارش سفارشی «تحویل پست شده» (v1.10.4 — درخواست کاربر)
 *
 * مرحله‌ای بین «در حال انجام» و «تکمیل شده»: وقتی بسته به پست تحویل داده شد ولی
 * هنوز به دست مشتری نهایی نرسیده، مدیر وضعیت را «تحویل پست شده» می‌کند.
 * - روی همان الگوی وضعیت سفارشی «ارسال شده به دستیارشاپ» سمت فروشنده (Connector) ساخته شد
 *   (چرخ دوباره اختراع نشد — اتولودر Dastyar_Statuses ← class-dastyar-statuses.php).
 * - در timeline پنل (Dastyar_Growth) به مرحله ۳ «تحویل به پست» نگاشت می‌شود.
 * - تلفیق با رفتار قبلی: کد رهگیری هم همچنان مرحله ۳ را روشن می‌کند.
 * - v1.10.5: اقدام دسته‌جمعی «تغییر وضعیت به تحویل پست شده» در لیست سفارش‌ها (هر دو لیست
 *   HPOS و کلاسیک — پردازش با هندلر بومی ووکامرس برای mark_<status> روی وضعیت‌های ثبت‌شده
 *   انجام می‌شود؛ ما فقط گزینه را به دراپ‌داون اضافه می‌کنیم — چرخ دوباره اختراع نشد) و
 *   نمایش زرد وضعیت در لیست سفارش‌های پیشخوان (قرص وضعیت با پس‌زمینه زرد و متن تیره).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Dastyar_Statuses {

	const POSTED        = 'posted';                 // ← wc-posted
	const LABEL         = 'تحویل پست شده';
	// (v1.11.1 — درخواست کاربر) «تعلیق شده»: سفارش از چرخه دستیار خارج می‌شود — نه موفق و نه لغوشده؛
	// مدیریت کامل سفارش به فروشنده (مالک محصول) واگذار می‌گردد و سفارش از اتصال با دستیار جدا می‌شود.
	const SUSPENDED     = 'dastyar-suspended';      // ← wc-dastyar-suspended
	const SUSPENDED_LBL = 'تعلیق شده';
	// (v1.15.0 — پنل تامین‌کننده) «معلق (درخواست لغو)»: تامین‌کننده برای سفارش درخواست لغو داده و تصمیم نهایی با مرکز است.
	// برخلاف «تعلیق شده» اتصال سفارش با سایت فروشنده قطع نمی‌شود؛ فروشنده دلیل و وضعیت را می‌بیند و با تأیید مرکز لغو می‌شود
	// یا با رد مرکز به وضعیت قبلی برمی‌گردد.
	const CANCELREQ     = 'dastyar-cancelreq';      // ← wc-dastyar-cancelreq
	const CANCELREQ_LBL = 'معلق (درخواست لغو)';

	public function __construct() {
		add_action( 'init', array( $this, 'register' ) );
		add_filter( 'wc_order_statuses', array( $this, 'add' ) );
		// هم معنای «پرداخت‌شده» می‌دهد (دسترسی دانلود/قابلیت‌ها حفظ شود) هم به گزارش‌های فروش اضافه می‌کند
		add_filter( 'woocommerce_order_is_paid_statuses', array( $this, 'paid' ) );
		add_filter( 'woocommerce_reports_order_statuses', array( $this, 'reports' ) );
		// (v1.15.0) لغوِ تأییدشده از وضعیت «معلق (درخواست لغو)» هم باید وجه را به کیف پول فروشنده برگرداند
		add_filter( 'dastyar_cancel_refund_from', array( $this, 'refund_from' ) );

		// v1.10.5 — اقدام دسته‌جمعی «تغییر وضعیت به تحویل پست شده» در لیست سفارش‌ها (HPOS + کلاسیک)
		add_filter( 'bulk_actions-woocommerce_page_wc-orders', array( $this, 'bulk_action' ), 20 );
		add_filter( 'bulk_actions-edit-shop_order', array( $this, 'bulk_action' ), 20 );

		// v1.10.5 — قرص زرد وضعیت در لیست سفارش‌های پیشخوان
		add_action( 'admin_head', array( $this, 'list_css' ) );

		// v1.38.0 — سفارش «در انتظار پرداخت» فروشنده پس از N ساعت (پیش‌فرض ۲۴) خودکار «تعلیق شده» می‌شود، نه «لغو شده»
		add_filter( 'woocommerce_cancel_unpaid_order', array( $this, 'no_auto_cancel' ), 20, 2 );
		add_action( 'init', array( $this, 'unpaid_schedule' ), 30 );
		add_action( 'dastyar_suspend_unpaid', array( $this, 'suspend_unpaid' ) );
	}

	/** ساعت انتظار تا تعلیق خودکار سفارش پرداخت‌نشده؛ ۰ = غیرفعال */
	public static function unpaid_hours() {
		$v = class_exists( 'Dastyar_Sms' ) ? Dastyar_Sms::get( 'pp_suspend', 24 ) : 24;
		return max( 0, (int) $v );
	}

	/** سفارش فروشنده است؟ (متای _dastyar_vendor_id — سفارش‌های دستی/اتصالِ سایت فروشنده) */
	protected static function is_vendor_order( $order ) {
		return is_object( $order ) && method_exists( $order, 'get_meta' ) && (int) $order->get_meta( '_dastyar_vendor_id' ) > 0;
	}

	/** ووکامرس سفارش‌های پرداخت‌نشدهٔ فروشنده را لغو نکند (تعلیق را خودمان انجام می‌دهیم) */
	public function no_auto_cancel( $cancel, $order = null ) {
		return self::is_vendor_order( $order ) ? false : $cancel;
	}

	public function unpaid_schedule() {
		if ( ! wp_next_scheduled( 'dastyar_suspend_unpaid' ) ) {
			wp_schedule_event( time() + 300, 'hourly', 'dastyar_suspend_unpaid' );
		}
	}

	/** تعلیق سفارش‌های فروشنده که بیش از N ساعت «در انتظار پرداخت» مانده‌اند */
	public function suspend_unpaid() {
		$h = self::unpaid_hours();
		if ( $h <= 0 || ! function_exists( 'wc_get_orders' ) ) {
			return;
		}
		$orders = wc_get_orders( array(
			'status'       => array( 'pending' ),
			'date_created' => '<' . ( time() - $h * HOUR_IN_SECONDS ),
			'meta_key'     => '_dastyar_vendor_id', // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_compare' => 'EXISTS',
			'limit'        => 100,
			'orderby'      => 'date',
			'order'        => 'ASC',
		) );
		foreach ( (array) $orders as $o ) {
			if ( ! self::is_vendor_order( $o ) || 'pending' !== $o->get_status() || $o->is_paid() ) {
				continue;
			}
			$o->update_status( self::SUSPENDED, sprintf( 'خودکار: سفارش بیش از %d ساعت در انتظار پرداخت ماند (کیف پول شارژ نشد/صورت‌حساب پرداخت نشد).', $h ) );
		}
	}

	/** کلید کامل وضعیت با پیشوند wc- */
	public static function slug() {
		return 'wc-' . self::POSTED;
	}

	/** کلید کامل وضعیت تعلیق‌شده با پیشوند wc- (v1.11.1) */
	public static function slug_suspended() {
		return 'wc-' . self::SUSPENDED;
	}

	/** کلید کامل وضعیت «معلق (درخواست لغو)» با پیشوند wc- (v1.15.0) */
	public static function slug_cancelreq() {
		return 'wc-' . self::CANCELREQ;
	}

	/** ثبت وضعیت (init) */
	public static function register() {
		register_post_status( self::slug_cancelreq(), array(
			'label'                     => self::CANCELREQ_LBL,
			'public'                    => false,
			'exclude_from_search'       => false,
			'show_in_admin_all_list'    => true,
			'show_in_admin_status_list' => true,
			/* translators: %s: شمارش سفارش‌ها */
			'label_count'               => _n_noop( self::CANCELREQ_LBL . ' <span class="count">(%s)</span>', self::CANCELREQ_LBL . ' <span class="count">(%s)</span>', 'dastyar-core' ),
		) );
		register_post_status( self::slug(), array(
			'label'                     => self::LABEL,
			'public'                    => false,
			'exclude_from_search'       => false,
			'show_in_admin_all_list'    => true,
			'show_in_admin_status_list' => true,
			/* translators: %s: شمارش سفارش‌ها */
			'label_count'               => _n_noop( self::LABEL . ' <span class="count">(%s)</span>', self::LABEL . ' <span class="count">(%s)</span>', 'dastyar-core' ),
		) );
		// (v1.11.1) «تعلیق شده» — خروج سفارش از چرخه دستیار بدون لغو؛ مدیریت بر عهده فروشنده
		register_post_status( self::slug_suspended(), array(
			'label'                     => self::SUSPENDED_LBL,
			'public'                    => false,
			'exclude_from_search'       => false,
			'show_in_admin_all_list'    => true,
			'show_in_admin_status_list' => true,
			/* translators: %s: شمارش سفارش‌ها */
			'label_count'               => _n_noop( self::SUSPENDED_LBL . ' <span class="count">(%s)</span>', self::SUSPENDED_LBL . ' <span class="count">(%s)</span>', 'dastyar-core' ),
		) );
	}

	/** درج در دراپ‌داون وضعیت‌ها، بلافاصله بعد از «در حال انجام» — «تعلیق شده» ابتدای بخش پایانی وضعیت‌ها */
	public static function add( $statuses ) {
		$new = array();
		foreach ( (array) $statuses as $slug => $label ) {
			$new[ $slug ] = $label;
			if ( 'wc-processing' === $slug ) {
				$new[ self::slug() ] = self::LABEL;
			}
		}
		if ( ! isset( $new[ self::slug() ] ) ) {
			$new[ self::slug() ] = self::LABEL; // فالبک: دیده نشد ← ته لیست
		}
		// (v1.11.1) «تعلیق شده» انتهای فهرست (نزدیک وضعیت‌های پایانی چون «لغو شده») قرار می‌گیرد
		if ( ! isset( $new[ self::slug_suspended() ] ) ) {
			$new[ self::slug_suspended() ] = self::SUSPENDED_LBL;
		}
		// (v1.15.0) «معلق (درخواست لغو)» درست بعد از «تحویل پست شده»
		if ( ! isset( $new[ self::slug_cancelreq() ] ) ) {
			$new[ self::slug_cancelreq() ] = self::CANCELREQ_LBL;
		}
		return $new;
	}

	/** (v1.15.0) وضعیت‌هایی که لغو از آن‌ها وجه برمی‌گرداند — «معلق (درخواست لغو)» اضافه شد */
	public static function refund_from( $from ) {
		$from   = (array) $from;
		$from[] = self::CANCELREQ;
		return array_values( array_unique( $from ) );
	}

	/** این وضعیت «پرداخت‌شده» محسوب می‌شود */
	public static function paid( $statuses ) {
		if ( ! in_array( self::POSTED, (array) $statuses, true ) ) {
			$statuses[] = self::POSTED;
		}
		// (v1.15.0) وجه سفارش در حالت «معلق (درخواست لغو)» همچنان دریافت‌شده است تا زمان تصمیم مرکز
		if ( ! in_array( self::CANCELREQ, (array) $statuses, true ) ) {
			$statuses[] = self::CANCELREQ;
		}
		return $statuses;
	}

	/** در گزارش‌های فروش ووکامرس هم لحاظ شود */
	public static function reports( $statuses ) {
		if ( ! in_array( self::POSTED, (array) $statuses, true ) ) {
			$statuses[] = self::POSTED;
		}
		return $statuses;
	}

	/* ------------------------------------------------------------------
	 * v1.10.5 — اقدام دسته‌جمعی + استایل زرد در لیست سفارش‌ها
	 * ---------------------------------------------------------------- */

	/**
	 * گزینه «تغییر وضعیت به تحویل پست شده» در دراپ‌داون اقدامات دسته‌جمعی لیست سفارش‌ها.
	 * پردازش را خود ووکامرس انجام می‌دهد: هر اکشن mark_<status> برای وضعیت ثبت‌شده
	 * (wc-posted از فیلتر wc_order_statuses خودمان می‌آید) در هر دو لیست HPOS و کلاسیک
	 * به update_status بومی می‌رسد — فقط گزینه دسته‌جمعی را اضافه می‌کنیم.
	 */
	public static function bulk_action( $actions ) {
		if ( ! current_user_can( 'edit_shop_orders' ) && ! current_user_can( 'manage_woocommerce' ) ) {
			return $actions;
		}
		$ours = array(
			'mark_' . self::POSTED    => sprintf( 'تغییر وضعیت به «%s»', self::LABEL ),
			'mark_' . self::SUSPENDED => sprintf( 'تغییر وضعیت به «%s»', self::SUSPENDED_LBL ), // (v1.11.1)
		);
		$new  = array();
		$done = false;
		foreach ( (array) $actions as $k => $v ) {
			if ( 'trash' === $k && ! $done ) {
				$new = array_merge( $new, $ours ); // قبل از «حذف»
				$done = true;
			}
			$new[ $k ] = $v;
		}
		if ( ! $done ) {
			$new = array_merge( $new, $ours );
		}
		return $new;
	}

	/** رنگ زرد «تحویل پست شده» + قرص قرمز یاسی «تعلیق شده» (v1.11.1) در لیست سفارش‌های پیشخوان */
	public function list_css() {
		$scr = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$id  = ( $scr && isset( $scr->id ) ) ? (string) $scr->id : '';
		if ( ! in_array( $id, array( 'woocommerce_page_wc-orders', 'edit-shop_order', 'shop_order' ), true ) ) {
			return; // فقط صفحات لیست سفارش‌ها
		}
		echo '<style>.order-status.status-posted,.column-order_status .status-posted{background:#ffe9a8 !important;color:#6b4e00 !important;border-bottom-color:#f0d060 !important}'
			. '.order-status.status-dastyar-cancelreq,.column-order_status .status-dastyar-cancelreq{background:#ece8ff !important;color:#4b3fb0 !important;border-bottom-color:#cfc7fb !important}'
			. '.order-status.status-dastyar-suspended,.column-order_status .status-dastyar-suspended{background:#f9d7db !important;color:#8f1b2c !important;border-bottom-color:#eeadb5 !important}</style>';
	}
}
