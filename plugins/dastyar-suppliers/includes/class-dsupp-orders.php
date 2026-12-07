<?php
/**
 * DSupp_State + DSupp_Orders — هسته «زیرسفارش تامین‌کننده» (v3.0.0)
 *
 * اصول (تصمیم‌های ثبت‌شده با مدیر دستیار شاپ):
 *  ۱) سفارش نیاز به «قبول/رد» تامین‌کننده ندارد؛ سفارشِ ثبت‌شده مستقیم وارد روند اجرا می‌شود.
 *  ۲) وضعیت‌ها مطابق مرکز: در حال انجام ← تحویل به پست ← تکمیل شده.
 *  ۳) هر تامین‌کننده یک «زیرسفارش» مستقل دارد (وضعیت، کد رهگیری، لغو و مالیِ خودش) تا سفارش چندتامین‌کننده‌ای درست کار کند.
 *  ۴) لغو توسط تامین‌کننده فقط «درخواست» است: دلیل اجباری ← سفارش «معلق (درخواست لغو)» ← تصمیم مرکز (تأیید/رد)
 *     و این روند + دلیل به فروشنده هم (پنل و پیشخوان) اطلاع داده می‌شود. وجه سفارش تا تصمیم مرکز در کیف تامین‌کننده «فریز» است.
 *  ۵) میزان فروش تامین‌کننده = «قیمت تامین × تعداد» که لحظهٔ ثبت سفارش در خود زیرسفارش مهر (snapshot) می‌شود؛
 *     قیمت فروش/سود مرکز هرگز به تامین‌کننده و قیمت تامین هرگز به فروشنده نمایش داده نمی‌شود.
 *  ۶) آزادسازی وجه: پس از «تکمیل شده» + مهلت مرجوعی (پیش‌فرض ۷ روز)؛ مرجوعی‌های ثبت‌شده کسر می‌شود.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ====================================================================
 * وضعیت همکاری تامین‌کننده: فعال / تعلیق / قطع همکاری  + دفتر ممیزی
 * ================================================================== */
final class DSupp_State {

	const META  = '_dsupp_state';   // متای ترم: آرایه state/reason/at/by/opts
	const AUDIT = 'dsupp_audit';    // گزینه: آخرین ۴۰۰ رویداد حساس
	const OPT_BLOCKED = 'dsupp_blocked_tids'; // گزینه: شناسه تامین‌کننده‌های تعلیق/قطع‌شده
	protected static $memo = array();

	public static function get( $tid ) {
		$s = function_exists( 'get_term_meta' ) ? get_term_meta( (int) $tid, self::META, true ) : '';
		$s = is_array( $s ) ? $s : array();
		$st = isset( $s['state'] ) ? (string) $s['state'] : 'active';
		if ( ! in_array( $st, array( 'active', 'suspended', 'terminated' ), true ) ) { $st = 'active'; }
		$s['state'] = $st;
		return $s;
	}

	public static function state( $tid ) {
		$s = self::get( $tid );
		return $s['state'];
	}

	public static function label( $st ) {
		$m = array( 'active' => 'فعال', 'suspended' => 'تعلیق‌شده', 'terminated' => 'قطع همکاری' );
		return isset( $m[ $st ] ) ? $m[ $st ] : (string) $st;
	}

	/** آیا این تامین‌کننده می‌تواند محصول جدید ثبت/ویرایش کند و سفارش جدید بگیرد؟ */
	public static function is_active( $tid ) {
		return 'active' === self::state( $tid );
	}

	public static function set( $tid, $state, $reason, array $opts = array() ) {
		$user = function_exists( 'wp_get_current_user' ) ? wp_get_current_user() : null;
		$data = array(
			'state'  => $state,
			'reason' => function_exists( 'sanitize_textarea_field' ) ? sanitize_textarea_field( (string) $reason ) : (string) $reason,
			'at'     => time(),
			'by'     => ( $user && ! empty( $user->ID ) ) ? (int) $user->ID : 0,
			'opts'   => $opts,
		);
		update_term_meta( (int) $tid, self::META, $data );
		// فهرست سریع تامین‌کننده‌های غیرفعال (برای فیلترهای موجودی بدون کوئری اضافه)
		$blocked = array_map( 'intval', (array) get_option( self::OPT_BLOCKED, array() ) );
		$blocked = array_diff( $blocked, array( (int) $tid ) );
		if ( 'active' !== $state ) { $blocked[] = (int) $tid; }
		update_option( self::OPT_BLOCKED, array_values( array_unique( $blocked ) ), false );
		self::$memo = array();
		self::audit( 'state_' . $state, $tid, array( 'reason' => $data['reason'], 'opts' => $opts ) );
		self::requeue_products( $tid );
	}

	/** محصولات تامین‌کننده را در صف Push مرکز می‌گذارد تا وضعیت موجودی (ناموجود/موجود) سریع به فروشنده‌ها برسد */
	public static function requeue_products( $tid ) {
		if ( ! function_exists( 'wc_get_products' ) ) { return 0; }
		$ids = get_posts( array(
			'post_type'      => 'product',
			'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'tax_query'      => array( array( 'taxonomy' => DSUPP_TAX, 'field' => 'term_id', 'terms' => array( (int) $tid ) ) ),
		) );
		$n = 0;
		foreach ( (array) $ids as $pid ) {
			if ( function_exists( 'clean_post_cache' ) ) { clean_post_cache( (int) $pid ); }
			if ( function_exists( 'wc_delete_product_transients' ) ) { wc_delete_product_transients( (int) $pid ); }
			do_action( 'woocommerce_update_product', (int) $pid );
			$n++;
		}
		return $n;
	}

	public static function audit( $action, $tid, array $details = array() ) {
		$rows   = (array) get_option( self::AUDIT, array() );
		$user   = function_exists( 'wp_get_current_user' ) ? wp_get_current_user() : null;
		$rows[] = array(
			't'   => time(),
			'a'   => (string) $action,
			'tid' => (int) $tid,
			'u'   => ( $user && ! empty( $user->user_login ) ) ? (string) $user->user_login : 'system',
			'd'   => $details,
		);
		update_option( self::AUDIT, array_slice( $rows, -400 ), false );
	}

	/* ---------- اثر وضعیت روی کاتالوگ/سفارش‌ها (خواندنی و برگشت‌پذیر؛ بدون تغییر دیتابیس) ---------- */

	public static function boot() {
		// محصولات تامین‌کنندهٔ تعلیق/قطع‌شده در سایت مرکز و (از طریق Push/REST) در سایت فروشنده‌ها «ناموجود» می‌شوند.
		add_filter( 'woocommerce_product_get_stock_status', array( __CLASS__, 'stock_status' ), 50, 2 );
		add_filter( 'woocommerce_product_variation_get_stock_status', array( __CLASS__, 'stock_status' ), 50, 2 );
		add_filter( 'woocommerce_is_purchasable', array( __CLASS__, 'purchasable' ), 50, 2 );
		// سفارش جدید برای این محصولات هنگام ثبت در مرکز پذیرفته نمی‌شود
		add_filter( 'dastyar_order_item_blocked', array( __CLASS__, 'order_blocked' ), 10, 2 );
	}

	protected static function tid_of_product( $product ) {
		if ( ! is_object( $product ) || ! method_exists( $product, 'get_id' ) ) { return 0; }
		$pid = (int) ( method_exists( $product, 'get_parent_id' ) && $product->get_parent_id() ? $product->get_parent_id() : $product->get_id() );
		return $pid ? (int) DSupp::product_supplier_id( $pid ) : 0;
	}

	public static function blocked_product( $product ) {
		$blocked = (array) get_option( self::OPT_BLOCKED, array() );
		if ( ! $blocked ) { return false; } // مسیر سریع: هیچ تامین‌کنندهٔ غیرفعالی وجود ندارد
		if ( ! is_object( $product ) || ! method_exists( $product, 'get_id' ) ) { return false; }
		$key = (int) $product->get_id();
		if ( isset( self::$memo[ $key ] ) ) { return self::$memo[ $key ]; }
		$tid = self::tid_of_product( $product );
		return self::$memo[ $key ] = ( $tid && in_array( $tid, array_map( 'intval', $blocked ), true ) );
	}

	public static function stock_status( $status, $product ) {
		if ( function_exists( 'is_admin' ) && is_admin() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return $status; // در پیشخوان مدیر، مقدار واقعی دیده/ذخیره شود (حالت برگشت‌پذیر)
		}
		return self::blocked_product( $product ) ? 'outofstock' : $status;
	}

	public static function purchasable( $ok, $product ) {
		return ( $ok && self::blocked_product( $product ) ) ? false : $ok;
	}

	public static function order_blocked( $blocked, $product ) {
		return $blocked || self::blocked_product( $product );
	}
}

/* ====================================================================
 * زیرسفارش‌ها، لغو با تأیید مرکز، و محاسبات مالی
 * ================================================================== */
final class DSupp_Orders {

	const META_SUBS       = '_dsupp_subs';
	const META_PURE       = '_dsupp_pure';          // سفارش فقط یک تامین‌کننده دارد و همهٔ اقلام از اوست
	const META_PREV       = '_dsupp_prev_status';   // وضعیت سفارش پیش از «معلق (درخواست لغو)»
	const META_PUBLIC     = '_dastyar_cancel_public'; // اطلاعات قابل‌نمایش به فروشنده (دلیل/وضعیت) — بدون نام تامین‌کننده
	const ST_CANCELREQ    = 'dastyar-cancelreq';
	const OPT_DAYS        = 'dsupp_return_days';
	const OPT_TRACK_DONE  = 'dsupp_track_completes';
	const OPT_WARN        = 'dsupp_cancel_warn';
	const TM_CNT          = '_dsupp_cnt';           // متای ترم: شمارنده‌های عملکرد

	protected static $busy = false;
	protected static $cache = array();

	/* ---------------- راه‌اندازی ---------------- */

	public static function boot() {
		add_action( 'init', array( __CLASS__, 'register_status_fallback' ), 20 );
		add_filter( 'wc_order_statuses', array( __CLASS__, 'status_fallback_list' ), 30 );
		add_filter( 'dastyar_cancel_refund_from', array( __CLASS__, 'refund_from' ) );
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'on_status_changed' ), 6, 4 );
		DSupp_State::boot();
	}

	/** اگر هستهٔ قدیمی‌تر بود، وضعیت «معلق (درخواست لغو)» را خودمان ثبت می‌کنیم (هسته ≥ ۱.۱۵.۰ خودش دارد) */
	public static function register_status_fallback() {
		if ( function_exists( 'get_post_status_object' ) && get_post_status_object( 'wc-' . self::ST_CANCELREQ ) ) { return; }
		register_post_status( 'wc-' . self::ST_CANCELREQ, array(
			'label'                     => 'معلق (درخواست لغو)',
			'public'                    => false,
			'exclude_from_search'       => false,
			'show_in_admin_all_list'    => true,
			'show_in_admin_status_list' => true,
			'label_count'               => _n_noop( 'معلق (درخواست لغو) <span class="count">(%s)</span>', 'معلق (درخواست لغو) <span class="count">(%s)</span>', 'dastyar-suppliers' ),
		) );
	}

	public static function status_fallback_list( $s ) {
		if ( ! isset( $s[ 'wc-' . self::ST_CANCELREQ ] ) ) { $s[ 'wc-' . self::ST_CANCELREQ ] = 'معلق (درخواست لغو)'; }
		return $s;
	}

	public static function refund_from( $from ) {
		$from   = (array) $from;
		$from[] = self::ST_CANCELREQ;
		return array_values( array_unique( $from ) );
	}

	/* ---------------- تنظیمات ---------------- */

	const OPT_SHIP = 'dsupp_ship_amount';
	/** (v3.11.0) مبلغ ارسال متعلق به تامین‌کننده به‌ازای هر سفارش (تومان) */
	public static function ship_amount() { return max( 0.0, (float) get_option( self::OPT_SHIP, 0 ) ); }
	public static function return_days() { return max( 0, (int) get_option( self::OPT_DAYS, 7 ) ); }
	public static function track_completes() { return 'no' !== (string) get_option( self::OPT_TRACK_DONE, 'yes' ); }
	public static function warn_pct() { return max( 1, (int) get_option( self::OPT_WARN, 10 ) ); }

	public static function reasons() {
		return array(
			'out_of_stock'  => 'اتمام موجودی کالا',
			'defective'     => 'معیوب یا آسیب‌دیده بودن کالا',
			'discontinued'  => 'توقف تولید یا عرضهٔ کالا',
			'price_error'   => 'اشتباه در قیمت ثبت‌شده',
			'cant_ship'     => 'عدم امکان ارسال به مقصد',
			'force_majeure' => 'شرایط خارج از کنترل (حادثه، قطع ارتباط، بلایا و ...)',
			'other'         => 'سایر موارد',
		);
	}

	/** برچسب‌های وضعیت زیرسفارش (مطابق مرکز) */
	public static function sub_labels() {
		return array(
			'processing'     => 'در حال انجام',
			'posted'         => 'تحویل پست شده',
			'completed'      => 'تکمیل شده',
			'cancel_pending' => 'معلق (درخواست لغو)',
			'cancelled'      => 'لغو شده',
		);
	}

	/* ---------------- ساخت و خواندن زیرسفارش‌ها ---------------- */

	protected static function map_parent( $st ) {
		$m = array( 'posted' => 'posted', 'completed' => 'completed', 'cancelled' => 'cancelled' );
		return isset( $m[ $st ] ) ? $m[ $st ] : 'processing';
	}

	protected static function item_pid( $it ) {
		return ( is_object( $it ) && method_exists( $it, 'get_product_id' ) ) ? (int) $it->get_product_id() : 0;
	}

	/** قیمت تامین (تکی) یک قلم — اگر تنوع قیمت اختصاصی دارد همان، وگرنه قیمت محصول والد */
	protected static function unit_cost( $it ) {
		$vid  = ( is_object( $it ) && method_exists( $it, 'get_variation_id' ) ) ? (int) $it->get_variation_id() : 0;
		$cost = 0.0;
		if ( $vid ) { $cost = (float) DSupp::norm_num( (string) get_post_meta( $vid, DSUPP_META_COST, true ) ); }
		if ( $cost <= 0 ) { $cost = (float) DSupp::norm_num( (string) get_post_meta( self::item_pid( $it ), DSUPP_META_COST, true ) ); }
		return max( 0.0, $cost );
	}

	protected static function creatable_status( $st ) {
		return in_array( $st, array( 'processing', 'on-hold', 'posted', 'completed', self::ST_CANCELREQ ), true );
	}

	/**
	 * زیرسفارش‌ها را برمی‌گرداند؛ اگر هنوز ساخته نشده و سفارش «پرداخت‌شده/جاری» است همان لحظه می‌سازد و قیمت تامین را مهر می‌کند.
	 * @return array tid => sub
	 */
	public static function get_subs( $order, $create = true ) {
		if ( ! is_object( $order ) || ! method_exists( $order, 'get_meta' ) ) { return array(); }
		$subs = $order->get_meta( self::META_SUBS );
		if ( is_array( $subs ) && $subs ) { return $subs; }
		if ( $order->get_meta( '_dsupp_locked' ) ) { return array(); } // v3.12.0 — واگذاری دستی: ساخت خودکار زیرسفارش ممنوع
		if ( ! $create || ! self::creatable_status( (string) $order->get_status() ) ) { return array(); }

		$subs = array();
		$all  = 0;
		$own  = 0;
		$odt  = method_exists( $order, 'get_date_created' ) ? $order->get_date_created() : null;
		$ots  = ( $odt instanceof DateTimeInterface ) ? $odt->getTimestamp() : time();
		foreach ( (array) $order->get_items() as $iid => $it ) {
			$all++;
			$pid = self::item_pid( $it );
			$tid = $pid ? (int) DSupp::supplier_at( $pid, $ots ) : 0; // v3.11.0 — تامین‌کنندهٔ لحظهٔ ثبت سفارش
			if ( ! $tid ) { continue; }
			$own++;
			$qty = max( 1, (int) $it->get_quantity() );
			$uc  = self::unit_cost( $it );
			if ( ! isset( $subs[ $tid ] ) ) {
				$subs[ $tid ] = array(
					'status'  => self::map_parent( (string) $order->get_status() ),
					'cost'    => 0.0,   // میزان فروش تامین‌کننده (مهرشده)
					'sale'    => 0.0,   // مبلغ پرداختی فروشنده بابت این اقلام (برای بازگشت وجه در لغو بخشی) — به تامین‌کننده نشان داده نمی‌شود
					'items'   => array(),
					'created' => time(),
					'no_cost' => 0,
				);
			}
			$subs[ $tid ]['items'][ (int) $iid ] = array(
				'name'      => (string) $it->get_name(),
				'qty'       => $qty,
				'unit_cost' => $uc,
				'sale'      => (float) $it->get_total(),
				'pid'       => $pid,
			);
			$subs[ $tid ]['cost'] += $uc * $qty;
			$subs[ $tid ]['sale'] += (float) $it->get_total();
			if ( $uc <= 0 ) { $subs[ $tid ]['no_cost']++; }
		}
		if ( ! $subs ) { return array(); }
		$ship = self::ship_amount();
		foreach ( $subs as $tid => &$s ) {
			if ( $ship > 0 ) { $s['ship'] = $ship; $s['cost'] += $ship; } // v3.11.0 — مبلغ ارسال به‌ازای هر سفارش (مهرشده)
			if ( 'completed' === $s['status'] ) {
				$dt = method_exists( $order, 'get_date_completed' ) ? $order->get_date_completed() : null;
				$s['completed_at'] = ( $dt instanceof DateTimeInterface ) ? $dt->getTimestamp() : time();
			}
			$tc = function_exists( 'get_term_meta' ) ? (array) get_term_meta( $tid, self::TM_CNT, true ) : array();
			$tc['orders'] = (int) ( $tc['orders'] ?? 0 ) + 1;
			update_term_meta( $tid, self::TM_CNT, $tc );
		}
		unset( $s );
		$order->update_meta_data( self::META_PURE, ( $own === $all && 1 === count( $subs ) ) ? 1 : 0 );
		self::save_subs( $order, $subs );
		foreach ( array_keys( $subs ) as $t ) { DSupp_Inbox::on_order( (int) $t, $order ); } // v3.7.0 — پیامک سفارش جدید
		return $subs;
	}

	/**
	 * (v3.12.0) واگذاری دستی سفارش: map = [ from_tid => to_tid (۰ = ارسال توسط مرکز) ] یا ['new' => tid] برای سفارش بدون زیرسفارش.
	 * @return string ok | کد خطا
	 */
	public static function reassign( $oid, array $map ) {
		$o = function_exists( 'wc_get_order' ) ? wc_get_order( (int) $oid ) : null;
		if ( ! $o ) { return 'noorder'; }
		$subs = $o->get_meta( self::META_SUBS );
		$subs = is_array( $subs ) ? $subs : array();
		$notify = array();
		$valid  = function ( $t ) { return $t > 0 && DSupp::term_name( $t ) && DSupp_State::is_active( $t ); };
		$names = array();
		if ( ! $subs && ! empty( $map['new'] ) ) {
			$to = (int) $map['new'];
			if ( ! $valid( $to ) ) { return 'badsup'; }
			$sub = array( 'status' => self::map_parent( (string) $o->get_status() ), 'cost' => 0.0, 'sale' => 0.0, 'items' => array(), 'created' => time(), 'no_cost' => 0 );
			foreach ( (array) $o->get_items() as $iid => $it ) {
				$pid = self::item_pid( $it );
				if ( ! $pid ) { continue; }
				$qty = max( 1, (int) $it->get_quantity() );
				$uc  = self::unit_cost( $it );
				$sub['items'][ (int) $iid ] = array( 'name' => (string) $it->get_name(), 'qty' => $qty, 'unit_cost' => $uc, 'sale' => (float) $it->get_total(), 'pid' => $pid );
				$sub['cost'] += $uc * $qty;
				$sub['sale'] += (float) $it->get_total();
				if ( $uc <= 0 ) { $sub['no_cost']++; }
			}
			if ( ! $sub['items'] ) { return 'nochange'; }
			$ship = self::ship_amount();
			if ( $ship > 0 ) { $sub['ship'] = $ship; $sub['cost'] += $ship; }
			if ( ! in_array( $sub['status'], array( 'processing', 'on-hold' ), true ) ) { return 'badstate'; }
			$subs[ $to ] = $sub; $notify[] = $to; $names[] = 'مرکز ← ' . DSupp::term_name( $to );
		} else {
			foreach ( $map as $from => $to ) {
				$from = (int) $from; $to = (int) $to;
				if ( 'new' === $from || ! isset( $subs[ $from ] ) || $from === $to ) { continue; }
				if ( $to > 0 && ! $valid( $to ) ) { return 'badsup'; }
				if ( ! in_array( $subs[ $from ]['status'], array( 'processing', 'on-hold' ), true ) ) { return 'badstate'; }
				$sub = $subs[ $from ];
				unset( $subs[ $from ] );
				if ( $to > 0 ) {
					if ( isset( $subs[ $to ] ) ) {
						$subs[ $to ]['items'] = $subs[ $to ]['items'] + $sub['items'];
						$subs[ $to ]['cost'] += (float) $sub['cost'];
						$subs[ $to ]['sale'] += (float) $sub['sale'];
						$subs[ $to ]['no_cost'] = (int) ( $subs[ $to ]['no_cost'] ?? 0 ) + (int) ( $sub['no_cost'] ?? 0 );
					} else { $subs[ $to ] = $sub; }
					$notify[] = $to;
				}
				$names[] = DSupp::term_name( $from ) . ' ← ' . ( $to > 0 ? DSupp::term_name( $to ) : 'ارسال توسط مرکز' );
			}
		}
		if ( ! $names ) { return 'nochange'; }
		$all = count( (array) $o->get_items() ); $own = 0;
		foreach ( $subs as $s ) { $own += count( (array) $s['items'] ); }
		$o->update_meta_data( self::META_PURE, ( $subs && $own === $all && 1 === count( $subs ) ) ? 1 : 0 );
		$o->update_meta_data( '_dsupp_locked', 1 );
		$o->add_order_note( 'واگذاری سفارش: ' . implode( '، ', $names ) );
		self::save_subs( $o, $subs );
		foreach ( array_unique( $notify ) as $t ) { DSupp_Inbox::on_order( (int) $t, $o ); }
		return 'ok';
	}

	/** (v3.12.1) افزودن مبلغ ارسال به زیرسفارش‌های موجود که هنوز ندارند (غیر از لغوشده؛ با رعایت «شروع محاسبات» هر تامین‌کننده) */
	public static function apply_ship_existing() {
		$ship = self::ship_amount();
		if ( $ship <= 0 || ! function_exists( 'wc_get_orders' ) ) { return 0; }
		$n = 0;
		$orders = wc_get_orders( array( 'limit' => -1, 'status' => array( 'processing', 'on-hold', 'posted', 'completed', self::ST_CANCELREQ ), 'meta_key' => self::META_SUBS, 'meta_compare' => 'EXISTS' ) );
		foreach ( (array) $orders as $o ) {
			$subs = $o->get_meta( self::META_SUBS );
			if ( ! is_array( $subs ) || ! $subs ) { continue; }
			$ch = false;
			foreach ( $subs as $tid => &$s ) {
				if ( isset( $s['ship'] ) || 'cancelled' === ( $s['status'] ?? '' ) ) { continue; }
				$since = (int) DSupp::since( (int) $tid );
				if ( $since && self::order_ts( $o ) < $since ) { continue; }
				$s['ship'] = $ship; $s['cost'] = (float) $s['cost'] + $ship; $ch = true; $n++;
			}
			unset( $s );
			if ( $ch ) { self::save_subs( $o, $subs ); }
		}
		return $n;
	}

	public static function save_subs( $order, array $subs ) {
		$order->update_meta_data( self::META_SUBS, $subs );
		$order->save();
		unset( self::$cache['rows'] );
	}

	public static function is_pure( $order ) {
		return (bool) $order->get_meta( self::META_PURE );
	}

	/** سفارش‌هایی که حداقل یک قلم از این تامین‌کننده دارند — [{order, sub, tid, oid, total(میزان فروش), items}] */
	public static function supplier_rows( $tid ) {
		$tid = (int) $tid;
		if ( ! function_exists( 'wc_get_orders' ) ) { return array(); }
		if ( ! isset( self::$cache['rows'] ) ) {
			$orders = wc_get_orders( array(
				'limit'  => -1,
				'status' => array( 'processing', 'on-hold', 'posted', 'completed', self::ST_CANCELREQ, 'cancelled' ),
				'orderby' => 'date',
				'order'   => 'DESC',
			) );
			self::$cache['rows'] = (array) $orders;
		}
		$out = array();
		$since = (int) DSupp::since( $tid );
		foreach ( self::$cache['rows'] as $o ) {
			if ( $since && self::order_ts( $o ) < $since ) { continue; } // v3.11.1
			$subs = self::get_subs( $o, true );
			if ( isset( $subs[ $tid ] ) ) {
				$out[] = array(
					'order' => $o,
					'oid'   => (int) $o->get_id(),
					'tid'   => $tid,
					'sub'   => $subs[ $tid ],
					'total' => (float) $subs[ $tid ]['cost'],
				);
			}
		}
		return $out;
	}

	public static function order_ts( $o ) {
		$dt = method_exists( $o, 'get_date_created' ) ? $o->get_date_created() : null;
		return ( $dt instanceof DateTimeInterface ) ? $dt->getTimestamp() : time();
	}

	public static function order_for( $tid, $oid ) {
		if ( ! function_exists( 'wc_get_order' ) ) { return array( null, null ); }
		$o = wc_get_order( (int) $oid );
		if ( ! $o ) { return array( null, null ); }
		$since = (int) DSupp::since( $tid );
		if ( $since && self::order_ts( $o ) < $since ) { return array( null, null ); }
		$subs = self::get_subs( $o, true );
		return isset( $subs[ (int) $tid ] ) ? array( $o, $subs ) : array( null, null );
	}

	/* ---------------- همگام‌سازی وضعیت سفارش مرکز ← زیرسفارش‌ها ---------------- */

	public static function on_status_changed( $order_id, $from, $to, $order ) {
		if ( self::$busy || ! $order instanceof WC_Order ) { return; }
		$subs = self::get_subs( $order, true );
		if ( ! $subs ) { return; }
		$pure    = self::is_pure( $order );
		$changed = false;
		$now     = time();
		foreach ( $subs as $tid => &$s ) {
			$cur = (string) $s['status'];
			if ( 'cancelled' === $to ) {
				if ( 'cancel_pending' === $cur ) {
					$s['status'] = 'cancelled';
					$s['cancel']['state'] = 'approved';
					$s['cancel']['decided_at'] = $now;
					$s['cancel']['note'] = 'با لغو سفارش توسط مرکز بسته شد.';
					self::bump( $tid, 'approved' );
					$changed = true;
				} elseif ( 'completed' !== $cur && 'cancelled' !== $cur ) {
					$s['status'] = 'cancelled';
					$changed = true;
				}
			} elseif ( self::ST_CANCELREQ === $to ) {
				// ورود به وضعیت معلق از مسیر خودِ ما انجام می‌شود (busy)؛ تغییر دستی مدیر نباید زیرسفارش را دست بزند.
				continue;
			} elseif ( 'cancel_pending' === $cur && self::ST_CANCELREQ === $from && ! in_array( $to, array( 'cancelled' ), true ) ) {
				// مدیر سفارش را دستی از «معلق» بیرون آورد = رد درخواست لغو
				$s['status'] = isset( $s['prev'] ) ? $s['prev'] : 'processing';
				$s['cancel']['state'] = 'rejected';
				$s['cancel']['decided_at'] = $now;
				$s['cancel']['note'] = 'درخواست لغو توسط مرکز رد شد.';
				self::bump( $tid, 'rejected' );
				$changed = true;
			} elseif ( in_array( $to, array( 'posted', 'completed' ), true ) && in_array( $cur, array( 'processing', 'posted' ), true ) ) {
				if ( 'posted' === $to && 'posted' === $cur ) { continue; }
				$s['status'] = $to;
				if ( 'completed' === $to ) { $s['completed_at'] = $now; }
				$changed = true;
			} elseif ( $pure && in_array( $to, array( 'processing', 'on-hold' ), true ) && in_array( $cur, array( 'posted', 'completed' ), true ) ) {
				$s['status'] = 'processing';
				unset( $s['completed_at'] );
				$changed = true;
			}
		}
		unset( $s );
		if ( $changed ) {
			self::save_subs( $order, $subs );
			self::refresh_public_from_subs( $order, $subs );
		}
	}

	protected static function bump( $tid, $key ) {
		$tc = function_exists( 'get_term_meta' ) ? (array) get_term_meta( (int) $tid, self::TM_CNT, true ) : array();
		$tc[ $key ] = (int) ( $tc[ $key ] ?? 0 ) + 1;
		update_term_meta( (int) $tid, self::TM_CNT, $tc );
	}

	/** آمار عملکرد: تعداد زیرسفارش، لغو تأییدشده، رد‌شده، درصد لغو */
	public static function perf( $tid ) {
		$tc = (array) get_term_meta( (int) $tid, self::TM_CNT, true );
		$o  = (int) ( $tc['orders'] ?? 0 );
		$a  = (int) ( $tc['approved'] ?? 0 );
		$r  = (int) ( $tc['rejected'] ?? 0 );
		$q  = (int) ( $tc['requested'] ?? 0 );
		return array(
			'orders' => $o, 'requested' => $q, 'approved' => $a, 'rejected' => $r,
			'rate'   => $o > 0 ? round( ( $a / $o ) * 100, 1 ) : 0.0,
		);
	}

	/* ---------------- کد رهگیری ---------------- */

	/**
	 * ثبت کد رهگیری توسط تامین‌کننده.
	 * مطابق تصمیم مدیر: به‌صورت پیش‌فرض بلافاصله «تکمیل شده» می‌شود (قابل تغییر در تنظیمات تا فقط «تحویل به پست» شود).
	 */
	/**
	 * (v3.14.0) تامین‌کننده سفارش(های) آماده‌شده را «تحویل پست شده» می‌کند (تکی/گروهی) — بدون نیاز به کد رهگیری.
	 * پس از آن با ثبت کد رهگیری سفارش خودکار «تکمیل شده» می‌شود.
	 * @return int تعداد سفارش‌هایی که تغییر کرد
	 */
	public static function mark_posted( $tid, array $oids ) {
		$n = 0;
		foreach ( array_slice( array_unique( array_map( 'absint', $oids ) ), 0, 100 ) as $oid ) {
			if ( ! $oid ) { continue; }
			list( $o, $subs ) = self::order_for( $tid, $oid );
			if ( ! $o ) { continue; }
			$s = $subs[ (int) $tid ];
			if ( 'processing' !== $s['status'] ) { continue; }
			$s['status']    = 'posted';
			$s['posted_at'] = time();
			$subs[ (int) $tid ] = $s;
			self::save_subs( $o, $subs );
			$o->add_order_note( 'تامین‌کننده «' . DSupp::term_name( $tid ) . '» سفارش را تحویل پست داد.' );
			self::sync_parent( $o, $subs );
			$n++;
		}
		return $n;
	}

	public static function track( $tid, $oid, $code, $carrier = '' ) {
		list( $o, $subs ) = self::order_for( $tid, $oid );
		if ( ! $o ) { return 'noorder'; }
		$code = DSupp_Panel::norm_tracking( $code );
		if ( '' === $code || strlen( $code ) < 5 ) { return 'bad_track'; }
		$s = $subs[ $tid ];
		if ( ! in_array( $s['status'], array( 'processing', 'posted' ), true ) ) { return 'badstate'; }

		$done   = ( 'posted' === $s['status'] ) ? true : self::track_completes(); // v3.14.0 — پس از «تحویل پست شده»، ثبت رهگیری سفارش را خودکار «تکمیل شده» می‌کند
		$s['track']      = $code;
		$s['carrier']    = DSupp::cut( sanitize_text_field( (string) $carrier ), 40 );
		$s['track_at']   = time();
		$s['status']     = $done ? 'completed' : 'posted';
		if ( $done ) { $s['completed_at'] = time(); }
		$subs[ $tid ] = $s;
		self::save_subs( $o, $subs );

		// کد رهگیریِ سفارش مرکز: برای سفارش تک‌تامین‌کننده همان کد؛ برای چندتامین‌کننده، جمع کدها
		$codes = array();
		foreach ( $subs as $x ) { if ( ! empty( $x['track'] ) ) { $codes[] = $x['track']; } }
		$all_code = implode( ' | ', array_unique( $codes ) );
		$name     = DSupp::term_name( $tid );
		if ( class_exists( 'Dastyar' ) && ! empty( Dastyar::instance()->admin ) && method_exists( Dastyar::instance()->admin, 'store_tracking' ) ) {
			// مسیر استاندارد هسته: ذخیره + اطلاع به سایت فروشنده + هوک پیامک مشتری
			Dastyar::instance()->admin->store_tracking( $o, $all_code, (string) $s['carrier'] );
		} else {
			$o->update_meta_data( '_dastyar_tracking_code', $all_code );
			$o->update_meta_data( '_dastyar_tracking_carrier', (string) $s['carrier'] );
			$o->save();
		}
		$o->add_order_note( 'تامین‌کننده «' . $name . '» کد رهگیری را ثبت کرد: ' . $code . ( $s['carrier'] ? ' (' . $s['carrier'] . ')' : '' ) );
		self::sync_parent( $o, $subs );
		return $done ? 'tracked' : 'tracked_posted';
	}

	/** وضعیت سفارش مرکز را از مجموع زیرسفارش‌های فعال جلو می‌برد (فقط به جلو؛ فقط وقتی همهٔ اقلام تامین‌کننده‌اند) */
	public static function sync_parent( $order, array $subs ) {
		$cur = (string) $order->get_status();
		if ( ! in_array( $cur, array( 'processing', 'on-hold', 'posted' ), true ) ) { return; }
		$active = array_filter( $subs, function ( $s ) { return 'cancelled' !== $s['status']; } );
		if ( ! $active ) { return; }
		// اقلام غیرتامین‌کننده (مثلاً محصول خود مرکز) را هیچ‌وقت خودکار «تکمیل» نمی‌کنیم
		$own = 0; $all = count( (array) $order->get_items() );
		foreach ( $subs as $s ) { $own += count( $s['items'] ); }
		if ( $own < $all ) { return; }
		$sts = array_map( function ( $s ) { return $s['status']; }, $active );
		$target = '';
		if ( ! array_diff( $sts, array( 'completed' ) ) ) { $target = 'completed'; }
		elseif ( ! array_diff( $sts, array( 'completed', 'posted' ) ) ) { $target = 'posted'; }
		if ( '' === $target || $target === $cur || ( 'posted' === $target && 'posted' === $cur ) ) { return; }
		self::$busy = true;
		$order->update_status( $target, 'همهٔ زیرسفارش‌های تامین‌کننده‌ها به این مرحله رسید.' );
		self::$busy = false;
	}

	/* ---------------- درخواست لغو (تامین‌کننده) ← تصمیم مرکز ---------------- */

	public static function request_cancel( $tid, $oid, $code, $text ) {
		list( $o, $subs ) = self::order_for( $tid, $oid );
		if ( ! $o ) { return 'noorder'; }
		$reasons = self::reasons();
		$code    = sanitize_key( (string) $code );
		$text    = trim( DSupp::cut( sanitize_textarea_field( (string) $text ), 400 ) );
		if ( ! isset( $reasons[ $code ] ) ) { return 'cancel_noreason'; }
		$len = function_exists( 'mb_strlen' ) ? mb_strlen( $text, 'UTF-8' ) : strlen( $text );
		if ( $len < 10 ) { return 'cancel_short'; }
		$s = $subs[ $tid ];
		if ( 'processing' !== $s['status'] ) { return 'badstate'; } // پس از «تحویل به پست» دیگر قابل لغو نیست

		$s['prev']   = $s['status'];
		$s['status'] = 'cancel_pending';
		$s['cancel'] = array(
			'id'     => substr( md5( $oid . ':' . $tid . ':' . microtime( true ) ), 0, 12 ),
			'code'   => $code,
			'reason' => $reasons[ $code ],
			'text'   => $text,
			'at'     => time(),
			'state'  => 'pending',
		);
		$s['cancel_log'][] = $s['cancel'];
		$subs[ $tid ] = $s;
		self::save_subs( $o, $subs );
		self::bump( $tid, 'requested' );

		$name = DSupp::term_name( $tid );
		$o->add_order_note( sprintf( 'تامین‌کننده «%s» درخواست لغو ثبت کرد — دلیل: %s — توضیح: %s', $name, $reasons[ $code ], $text ) );
		self::refresh_public_from_subs( $o, $subs, $tid );

		if ( self::is_pure( $o ) ) {
			$o->update_meta_data( self::META_PREV, (string) $o->get_status() );
			$o->save();
			self::$busy = true;
			$o->update_status( self::ST_CANCELREQ, 'سفارش به‌دلیل درخواست لغو تامین‌کننده «معلق» شد؛ منتظر تصمیم مرکز.' );
			self::$busy = false;
		} else {
			self::push_info( $o );
		}
		DSupp_State::audit( 'cancel_requested', $tid, array( 'order' => (int) $oid, 'reason' => $code ) );
		wp_mail(
			get_option( 'admin_email' ),
			'درخواست لغو سفارش از تامین‌کننده — دستیار شاپ',
			sprintf( "تامین‌کننده: %s\nسفارش: #%s\nدلیل: %s\nتوضیح: %s\n\nبررسی: %s", $name, $o->get_order_number(), $reasons[ $code ], $text, admin_url( 'admin.php?page=dsupp-cancels' ) )
		);
		do_action( 'dsupp_cancel_requested', $oid, $tid, $code, $text );
		return 'cancel_sent';
	}

	/**
	 * تصمیم مرکز دربارهٔ درخواست لغو.
	 * تأیید: زیرسفارش لغو می‌شود و وجه اقلام به کیف پول فروشنده برمی‌گردد (کل سفارش: لغو ووکامرس؛ بخشی: بازگشت وجه همان اقلام).
	 * رد: زیرسفارش به «در حال انجام» برمی‌گردد و تامین‌کننده باید ارسال کند.
	 */
	public static function decide( $oid, $tid, $approve, $note, $system = false ) {
		$o = function_exists( 'wc_get_order' ) ? wc_get_order( (int) $oid ) : null;
		if ( ! $o ) { return 'noorder'; }
		$subs = self::get_subs( $o, true );
		$tid  = (int) $tid;
		if ( ! isset( $subs[ $tid ] ) || 'cancel_pending' !== $subs[ $tid ]['status'] ) { return 'badstate'; }
		$note = trim( DSupp::cut( sanitize_textarea_field( (string) $note ), 400 ) );
		$len  = function_exists( 'mb_strlen' ) ? mb_strlen( $note, 'UTF-8' ) : strlen( $note );
		if ( ! $approve && $len < 5 ) { return 'decide_note'; } // رد باید توضیح داشته باشد (تامین‌کننده می‌خواند)
		$s    = $subs[ $tid ];
		$name = DSupp::term_name( $tid );
		$now  = time();
		$pure = self::is_pure( $o );

		if ( $approve ) {
			$s['status']                = 'cancelled';
			$s['cancel']['state']       = 'approved';
			$s['cancel']['decided_at']  = $now;
			$s['cancel']['note']        = $note;
			$subs[ $tid ] = $s;
			self::save_subs( $o, $subs );
			if ( ! $system ) { self::bump( $tid, 'approved' ); }
			self::refresh_public_from_subs( $o, $subs, $tid );
			$o->add_order_note( sprintf( 'مرکز لغو زیرسفارش «%s» را تأیید کرد. %s', $name, $note ) );
			if ( $pure ) {
				self::$busy = true;
				$o->update_status( 'cancelled', 'لغو تأیید شد (درخواست تامین‌کننده). وجه طبق دفتر کیف پول به فروشنده برمی‌گردد.' );
				self::$busy = false;
			} else {
				self::partial_refund( $o, $s );
				$active = array_filter( $subs, function ( $x ) { return 'cancelled' !== $x['status']; } );
				$own = 0; foreach ( $subs as $x ) { $own += count( $x['items'] ); }
				if ( ! $active && $own >= count( (array) $o->get_items() ) ) {
					self::$busy = true;
					$o->update_status( 'cancelled', 'همهٔ زیرسفارش‌ها لغو شد.' );
					self::$busy = false;
				} else {
					self::push_info( $o );
					self::sync_parent( $o, $subs );
				}
			}
		} else {
			$s['status']                = isset( $s['prev'] ) && $s['prev'] ? $s['prev'] : 'processing';
			$s['cancel']['state']       = 'rejected';
			$s['cancel']['decided_at']  = $now;
			$s['cancel']['note']        = $note;
			$subs[ $tid ] = $s;
			self::save_subs( $o, $subs );
			self::bump( $tid, 'rejected' );
			self::refresh_public_from_subs( $o, $subs, $tid );
			$o->add_order_note( sprintf( 'مرکز درخواست لغو «%s» را رد کرد. %s', $name, $note ) );
			if ( self::ST_CANCELREQ === (string) $o->get_status() ) {
				$prev = (string) $o->get_meta( self::META_PREV );
				if ( '' === $prev || self::ST_CANCELREQ === $prev ) { $prev = 'processing'; }
				self::$busy = true;
				$o->update_status( $prev, 'درخواست لغو رد شد؛ سفارش به روند عادی بازگشت.' );
				self::$busy = false;
			} else {
				self::push_info( $o );
			}
		}
		DSupp_State::audit( $approve ? ( $system ? 'cancel_system' : 'cancel_approved' ) : 'cancel_rejected', $tid, array( 'order' => (int) $oid, 'note' => $note ) );
		do_action( 'dsupp_cancel_decided', $oid, $tid, (bool) $approve, $note );
		return $approve ? 'decided_ok' : 'decided_no';
	}

	/**
	 * لغو سیستمی توسط مرکز (مثلاً هنگام قطع همکاری): بدون ثبت در نرخ لغو تامین‌کننده — دلیل به فروشنده نمایش داده می‌شود.
	 */
	public static function system_cancel( $oid, $tid, $reason_text ) {
		$o = function_exists( 'wc_get_order' ) ? wc_get_order( (int) $oid ) : null;
		if ( ! $o ) { return 'noorder'; }
		$subs = self::get_subs( $o, true );
		$tid  = (int) $tid;
		if ( ! isset( $subs[ $tid ] ) || 'processing' !== $subs[ $tid ]['status'] ) { return 'badstate'; }
		$s = $subs[ $tid ];
		$s['prev']   = 'processing';
		$s['status'] = 'cancel_pending';
		$s['cancel'] = array(
			'id'     => substr( md5( $oid . ':' . $tid . ':sys:' . microtime( true ) ), 0, 12 ),
			'code'   => 'other',
			'reason' => 'لغو توسط مرکز',
			'text'   => (string) $reason_text,
			'at'     => time(),
			'state'  => 'pending',
			'system' => 1,
		);
		$subs[ $tid ] = $s;
		self::save_subs( $o, $subs );
		if ( self::is_pure( $o ) ) { $o->update_meta_data( self::META_PREV, (string) $o->get_status() ); $o->save(); }
		return self::decide( $oid, $tid, true, (string) $reason_text, true );
	}

	/** بازگشت وجه لغو بخشی به کیف پول فروشنده (فقط اگر سفارش از کیف پول پرداخت شده؛ وگرنه یادداشت دستی) */
	protected static function partial_refund( $o, array $sub ) {
		$amount = (float) ( $sub['sale'] ?? 0 );
		if ( $amount <= 0 || ! empty( $sub['refunded'] ) ) { return; }
		$vendor = (int) $o->get_meta( '_dastyar_vendor_id' );
		$wallet = ( class_exists( 'Dastyar' ) && ! empty( Dastyar::instance()->wallet ) ) ? Dastyar::instance()->wallet : null;
		if ( ! $vendor || ! $wallet || 'dastyar-wallet' !== (string) $o->get_payment_method() ) {
			$o->add_order_note( sprintf( 'لغو بخشی تأیید شد؛ بازگشت وجه %s به‌صورت دستی توسط مالی مرکز انجام شود (پرداخت از کیف پول نبوده).', number_format( $amount ) ) );
			return;
		}
		$r = $wallet->credit( $vendor, $amount, $o->get_id(), sprintf( 'بازگشت وجه لغو بخشی از سفارش #%s', $o->get_order_number() ) );
		if ( false === $r ) {
			$o->add_order_note( 'بازگشت وجه لغو بخشی ناموفق بود؛ دستی بررسی شود.' );
			return;
		}
		$o->add_order_note( sprintf( 'مبلغ %s بابت لغو بخشی از سفارش به کیف پول فروشنده برگشت.', number_format( $amount ) ) );
		// علامت «برگشت‌خورده» روی زیرسفارش
		$subs = (array) $o->get_meta( self::META_SUBS );
		foreach ( $subs as $t => &$x ) {
			if ( isset( $x['status'], $x['cancel']['id'], $sub['cancel']['id'] ) && $x['cancel']['id'] === $sub['cancel']['id'] ) { $x['refunded'] = $amount; }
		}
		unset( $x );
		$o->update_meta_data( self::META_SUBS, $subs );
		$o->save();
		if ( class_exists( 'Dastyar_Panel_Front' ) ) {
			Dastyar_Panel_Front::notify( $vendor, 'ok', sprintf( 'بخشی از سفارش #%s لغو شد و مبلغ %s به کیف پول شما برگشت.', $o->get_order_number(), number_format( $amount ) ) );
		}
	}

	/** اطلاعات لغو قابل‌نمایش به فروشنده (بدون نام تامین‌کننده/قیمت تامین) روی سفارش ذخیره می‌شود */
	protected static function refresh_public_from_subs( $o, array $subs, $focus_tid = 0 ) {
		$pick = null;
		if ( $focus_tid && isset( $subs[ $focus_tid ]['cancel'] ) ) {
			$pick = array( $focus_tid, $subs[ $focus_tid ] );
		} else {
			foreach ( $subs as $t => $s ) {
				if ( ! empty( $s['cancel'] ) ) { $pick = array( $t, $s ); }
			}
		}
		if ( ! $pick ) { return; }
		$s     = $pick[1];
		$part  = ! self::is_pure( $o );
		$names = array();
		if ( $part ) { foreach ( (array) $s['items'] as $it ) { $names[] = (string) $it['name']; } }
		$o->update_meta_data( self::META_PUBLIC, array(
			'state'         => (string) $s['cancel']['state'],
			'reason'        => (string) $s['cancel']['reason'],
			'text'          => (string) $s['cancel']['text'],
			'scope'         => $part ? 'part' : 'all',
			'items'         => $names,
			'at'            => (int) $s['cancel']['at'],
			'decision_note' => (string) ( $s['cancel']['note'] ?? '' ),
		) );
		$o->save();
	}

	protected static function push_info( $o ) {
		if ( class_exists( 'Dastyar' ) && ! empty( Dastyar::instance()->webhooks ) && method_exists( Dastyar::instance()->webhooks, 'push_cancel_info' ) ) {
			Dastyar::instance()->webhooks->push_cancel_info( $o );
		}
	}

	/* ---------------- مالی ---------------- */

	/**
	 * خلاصهٔ مالی تامین‌کننده — همه از روی «قیمت تامین مهرشده» (نه قیمت فروش):
	 *  - in_progress: سفارش‌های در حال انجام/تحویل پست
	 *  - frozen:      سفارش‌های «معلق (درخواست لغو)» — فریز تا تصمیم مرکز
	 *  - in_window:   تکمیل‌شده‌ها که هنوز در مهلت مرجوعی‌اند
	 *  - available:   تکمیل‌شده‌ها که مهلت مرجوعی‌شان گذشته
	 *  - deductions:  کسرهای مرجوعی ثبت‌شده توسط مرکز
	 *  - paid:        واریزی‌های مرکز
	 *  - balance:     قابل‌پرداخت = available − deductions − paid (می‌تواند منفی = بدهکاری باشد)
	 */
	public static function finance( $tid ) {
		$days = self::return_days() * 86400;
		$now  = time();
		$f    = array( 'in_progress' => 0.0, 'frozen' => 0.0, 'in_window' => 0.0, 'available' => 0.0, 'cancelled' => 0.0, 'next_release' => 0, 'orders' => 0, 'no_cost' => 0, 'in_window_n' => 0 );
		foreach ( self::supplier_rows( $tid ) as $r ) {
			$s = $r['sub'];
			$c = (float) $s['cost'];
			$f['orders']++;
			if ( ! empty( $s['no_cost'] ) ) { $f['no_cost']++; }
			switch ( $s['status'] ) {
				case 'processing':
				case 'posted':
					$f['in_progress'] += $c; break;
				case 'cancel_pending':
					$f['frozen'] += $c; break;
				case 'cancelled':
					$f['cancelled'] += $c; break;
				case 'completed':
					$at = (int) ( $s['completed_at'] ?? $now );
					if ( $at + $days <= $now ) { $f['available'] += $c; }
					else {
						$f['in_window'] += $c;
						$f['in_window_n']++;
						$rel = $at + $days;
						if ( ! $f['next_release'] || $rel < $f['next_release'] ) { $f['next_release'] = $rel; }
					}
					break;
			}
		}
		$ded = 0.0;
		foreach ( DSupp_Panel::rma_rows( $tid ) as $x ) { $ded += (float) ( $x['amount'] ?? 0 ); }
		$f['deductions'] = $ded;
		$f['paid']       = DSupp_Panel::payments_sum( $tid );
		$f['balance']    = $f['available'] - $ded - $f['paid'];
		// (v3.11.0) کل فروش تسویه‌نشده — فقط نمایشی، بدون انتظار برای تأیید/ارسال/مهلت
		$f['unsettled']  = max( 0.0, $f['in_progress'] + $f['frozen'] + $f['in_window'] + $f['available'] - $ded - $f['paid'] );
		return $f;
	}

	/**
	 * (v3.11.0) سری فروش برای نمودار: week(۷ روز) / month(۳۰ روز) / year(۱۲ ماه). هر نقطه: [برچسب, مبلغ, تعداد سفارش]
	 */
	/** کلید ماه شمسی «YYYY-MM» با ارقام لاتین */
	protected static function jym( $ts ) {
		if ( class_exists( 'Dastyar_Jalali' ) ) { return Dastyar_Jalali::format( 'Y-m', $ts, false ); }
		return gmdate( 'Y-m', $ts );
	}

	public static function series( $tid ) {
		$now = time();
		$out = array( 'week' => array(), 'month' => array(), 'year' => array() );
		$day = array();
		$mon = array();
		for ( $i = 29; $i >= 0; $i-- ) { $day[ DSupp::gday( $now - $i * 86400 ) ] = array( 0.0, 0 ); }
		$jm_names = class_exists( 'Dastyar_Jalali' ) ? Dastyar_Jalali::months() : array();
		$jk = explode( '-', self::jym( $now ) ); $cy = (int) $jk[0]; $cm = (int) ( $jk[1] ?? 1 );
		$mon_lab = array();
		for ( $i = 0; $i < 12; $i++ ) {
			$k = sprintf( '%04d-%02d', $cy, $cm );
			$mon = array( $k => array( 0.0, 0 ) ) + $mon;
			$mon_lab[ $k ] = ( $jm_names[ $cm ] ?? $cm ) . ' ' . substr( (string) $cy, 2 );
			$cm--; if ( $cm < 1 ) { $cm = 12; $cy--; }
		}
		foreach ( self::supplier_rows( $tid ) as $r ) {
			$s = $r['sub'];
			if ( 'cancelled' === $s['status'] ) { continue; }
			$dt = method_exists( $r['order'], 'get_date_created' ) ? $r['order']->get_date_created() : null;
			$ts = ( $dt instanceof DateTimeInterface ) ? $dt->getTimestamp() : $now;
			$dk = DSupp::gday( $ts );
			if ( isset( $day[ $dk ] ) ) { $day[ $dk ][0] += (float) $s['cost']; $day[ $dk ][1]++; }
			$mk = self::jym( $ts );
			if ( isset( $mon[ $mk ] ) ) { $mon[ $mk ][0] += (float) $s['cost']; $mon[ $mk ][1]++; }
		}
		foreach ( $day as $k => $v ) { $out['month'][] = array( DSupp::jdate( 'm/d', DSupp::gnoon( $k ) ), $v[0], $v[1], $k, DSupp::gnoon( $k ) ); }
		$out['week'] = array_slice( $out['month'], -7 );
		foreach ( $mon as $k => $v ) { $out['year'][] = array( $mon_lab[ $k ], $v[0], $v[1], $k, 0 ); }
		return $out;
	}

	/** آمار فروش (بر پایهٔ میزان فروش) و نمودار ۶ ماه اخیر */
	public static function stats( $tid ) {
		$st = array( 'sales' => 0.0, 'active' => 0, 'orders' => 0, 'pending_cancel' => 0, 'months' => array() );
		$mk = array();
		for ( $i = 5; $i >= 0; $i-- ) { $mk[ gmdate( 'Y-m', strtotime( 'first day of -' . $i . ' months' ) ) ] = 0.0; }
		foreach ( self::supplier_rows( $tid ) as $r ) {
			$s = $r['sub'];
			if ( 'cancelled' === $s['status'] ) { continue; }
			$st['orders']++;
			$st['sales'] += (float) $s['cost'];
			if ( in_array( $s['status'], array( 'processing', 'posted' ), true ) ) { $st['active']++; }
			if ( 'cancel_pending' === $s['status'] ) { $st['pending_cancel']++; }
			$dt = method_exists( $r['order'], 'get_date_created' ) ? $r['order']->get_date_created() : null;
			$ts = ( $dt instanceof DateTimeInterface ) ? $dt->getTimestamp() : time();
			$k  = gmdate( 'Y-m', $ts );
			if ( array_key_exists( $k, $mk ) ) { $mk[ $k ] += (float) $s['cost']; }
		}
		$st['months'] = $mk;
		return $st;
	}

	/** درخواست‌های لغو در انتظار تصمیم (همهٔ تامین‌کننده‌ها) — برای صفحهٔ مرکز */
	public static function pending_cancels() {
		$out = array();
		if ( ! function_exists( 'wc_get_orders' ) ) { return $out; }
		$orders = wc_get_orders( array( 'limit' => -1, 'status' => array( 'processing', 'on-hold', 'posted', self::ST_CANCELREQ ) ) );
		foreach ( (array) $orders as $o ) {
			foreach ( self::get_subs( $o, false ) as $tid => $s ) {
				if ( 'cancel_pending' === $s['status'] ) { $out[] = array( 'order' => $o, 'tid' => (int) $tid, 'sub' => $s ); }
			}
		}
		return $out;
	}

	/** تاریخچهٔ تصمیم‌گرفته‌شده (۶۰ مورد آخر) */
	public static function decided_cancels() {
		$out = array();
		if ( ! function_exists( 'wc_get_orders' ) ) { return $out; }
		$orders = wc_get_orders( array( 'limit' => 200, 'orderby' => 'modified', 'order' => 'DESC', 'meta_key' => self::META_SUBS, 'meta_compare' => 'EXISTS' ) );
		foreach ( (array) $orders as $o ) {
			foreach ( self::get_subs( $o, false ) as $tid => $s ) {
				if ( ! empty( $s['cancel'] ) && 'pending' !== $s['cancel']['state'] ) { $out[] = array( 'order' => $o, 'tid' => (int) $tid, 'sub' => $s ); }
			}
			if ( count( $out ) >= 60 ) { break; }
		}
		return $out;
	}
}
