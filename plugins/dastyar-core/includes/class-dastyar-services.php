<?php
/**
 * بسته‌های پیشنهادی (خدمات) — v1.17.0
 *
 * جایگزین «بسته‌های پیشنهادی» قبلی (ادمین اختصاصی/پشتیبان محصول). فقط یک لایه نازک روی ووکامرس:
 *  - کاتالوگ خدمات (گزینه dastyar_services): دو دسته «پشتیبانی» و «فنی»، هر خدمت با مدل پرداخت
 *    اشتراکی (مدت اعتبار) / یک‌باره / بر اساس تعداد، قابل‌ویرایش از پیشخوان.
 *  - خرید = یک سفارش ووکامرس (created_via=dastyar-service) که فروشنده با درگاه‌های موجود می‌پردازد؛
 *    وضعیت پرداخت = وضعیت سفارش، وضعیت اجرا = متای _dastyar_svc_exec. هیچ جدول/سیستم مالی جدیدی نیست.
 *  - «درخواست آپشن جدید»: CPT خصوصی dastyar_svc_req؛ فروشنده شرح می‌دهد ← مرکز قیمت می‌دهد ←
 *    فروشنده می‌پردازد (سفارش ووکامرس) ← مرکز توسعه و تحویل می‌دهد (افزونه/لینک/کد اختصاصی) — فقط برای همان سایت.
 *  - تمدید اشتراک دستی است (فروشنده دوباره می‌خرد؛ انقضا از انتهای اشتراک فعلی ادامه پیدا می‌کند).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Dastyar_Services {

	const OPT = 'dastyar_services';
	const CPT = 'dastyar_svc_req';

	public static function boot() {
		add_action( 'init', array( __CLASS__, 'register_cpt' ) );
		add_action( 'init', array( __CLASS__, 'migrate_old' ), 20 );
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'on_status_changed' ), 12, 4 );
		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ), 30 );
		add_action( 'admin_post_dastyar_svc_save', array( __CLASS__, 'a_save' ) );
		add_action( 'admin_post_dastyar_svc_delete', array( __CLASS__, 'a_delete' ) );
		add_action( 'admin_post_dastyar_svc_order', array( __CLASS__, 'a_order' ) );
		add_action( 'admin_post_dastyar_svc_req', array( __CLASS__, 'a_req' ) );
		add_action( 'admin_post_dastyar_svc_grant', array( __CLASS__, 'a_grant' ) );
		add_action( 'wp_ajax_dastyar_svc_vsearch', array( __CLASS__, 'a_vsearch' ) );
	}

	public static function register_cpt() {
		register_post_type( self::CPT, array(
			'label'    => 'درخواست آپشن',
			'public'   => false,
			'show_ui'  => false,
			'supports' => array( 'title', 'editor' ),
		) );
	}

	/* ------------------------------------------------------------------
	 * کاتالوگ خدمات
	 * ---------------------------------------------------------------- */

	public static function groups() {
		return array(
			'support' => 'بسته‌های پشتیبانی',
			'tech'    => 'بسته‌های فنی',
		);
	}

	public static function models() {
		return array(
			'subscription' => 'اشتراکی (با مدت اعتبار مشخص)',
			'once'         => 'پرداخت یک‌باره',
			'quantity'     => 'پرداخت بر اساس تعداد',
		);
	}

	public static function icons() {
		return array( 'shield', 'zap', 'user', 'tag', 'star', 'gift', 'truck', 'shop' );
	}

	/** خدمات پیش‌فرض — قیمت صفر = «توسط مدیر تعیین می‌شود» (تا قیمت‌گذاری نشود قابل خرید نیست) */
	public static function defaults() {
		return array(
			'torob'      => array( 'group' => 'support', 'label' => 'بسته ترب', 'icon' => 'tag', 'color' => '#17a16d', 'model' => 'subscription', 'price' => 0, 'days' => 30, 'unit' => '', 'needs_site' => 'no', 'features' => array(), 'desc' => '', 'enabled' => 'yes', 'sort' => 10 ),
			'live_chat'  => array( 'feature' => 'chat', 'group' => 'support', 'label' => 'بسته چت زنده', 'icon' => 'user', 'color' => '#2f6fed', 'model' => 'subscription', 'price' => 0, 'days' => 30, 'unit' => '', 'needs_site' => 'no', 'features' => array(), 'desc' => '', 'enabled' => 'yes', 'sort' => 20 ),
			'phone'      => array( 'feature' => 'phone', 'group' => 'support', 'label' => 'بسته مشاوره تلفنی', 'icon' => 'zap', 'color' => '#d97706', 'model' => 'quantity', 'price' => 0, 'days' => 0, 'unit' => 'جلسه', 'needs_site' => 'no', 'features' => array(), 'desc' => '', 'enabled' => 'yes', 'sort' => 30 ),
			'monitoring' => array( 'group' => 'tech', 'label' => 'مانیتورینگ فنی و پایش سلامت سایت', 'icon' => 'shield', 'color' => '#17a16d', 'model' => 'subscription', 'price' => 0, 'days' => 30, 'unit' => '', 'needs_site' => 'yes', 'features' => array(), 'desc' => '', 'enabled' => 'yes', 'sort' => 40 ),
			'install'    => array( 'group' => 'tech', 'label' => 'نصب و راه‌اندازی افزونه دستیار', 'icon' => 'gift', 'color' => '#6d5fd6', 'model' => 'once', 'price' => 0, 'days' => 0, 'unit' => '', 'needs_site' => 'yes', 'features' => array(), 'desc' => '', 'enabled' => 'yes', 'sort' => 50 ),
		);
	}

	public static function all() {
		$stored = get_option( self::OPT, null );
		if ( ! is_array( $stored ) ) {
			return self::defaults();
		}
		$out = array();
		foreach ( $stored as $k => $s ) {
			if ( is_array( $s ) ) {
				$out[ $k ] = array_merge( array( 'feature' => '', 'rules' => '', 'support_phone' => '', 'agents' => array(), 'group' => 'support', 'label' => $k, 'icon' => 'star', 'image' => '', 'color' => '#17a16d', 'model' => 'once', 'price' => 0, 'days' => 30, 'unit' => '', 'needs_site' => 'no', 'features' => array(), 'desc' => '', 'enabled' => 'yes', 'sort' => 100, 'room' => 'yes', 'owner_name' => '', 'owner_title' => '', 'owner_mobile' => '', 'owner_photo' => '' ), $s );
			}
		}
		foreach ( array( 'live_chat' => 'chat', 'phone' => 'phone' ) as $fk => $fv ) {
			if ( isset( $out[ $fk ] ) && ! isset( $stored[ $fk ]['feature'] ) ) {
				$out[ $fk ]['feature'] = $fv;
			}
		}
		uasort( $out, function ( $a, $b ) {
			return (int) $a['sort'] <=> (int) $b['sort'];
		} );
		return $out;
	}

	public static function get( $key ) {
		$all = self::all();
		return $all[ $key ] ?? null;
	}

	public static function purchasable( $svc ) {
		return $svc && 'yes' === $svc['enabled'];
	}

	/** هزینه صفر = رایگان؛ بدون پرداخت و بلافاصله فعال می‌شود */
	public static function is_free( $svc ) {
		return $svc && (float) $svc['price'] <= 0;
	}

	/** تعداد موارد باز یک فروشنده (حباب منوی پنل): در انتظار پرداخت، درخواست‌های در جریان، خدمات در صف/در حال اجرا */
	public static function vendor_badge( $uid ) {
		$n = 0;
		foreach ( self::vendor_orders( $uid, 100 ) as $o ) {
			$st = $o->get_status();
			if ( in_array( $st, array( 'pending', 'on-hold' ), true ) && ! $o->get_meta( '_dastyar_svc_paid' ) ) {
				$n++;
			} elseif ( $o->get_meta( '_dastyar_svc_paid' ) && in_array( (string) $o->get_meta( '_dastyar_svc_exec' ), array( 'queued', 'in_progress' ), true ) ) {
				$n++;
			}
		}
		foreach ( self::requests_of( $uid ) as $r ) {
			if ( in_array( (string) get_post_meta( $r->ID, '_st', true ), array( 'submitted', 'quoted', 'paid' ), true ) ) {
				$n++;
			}
		}
		return $n;
	}

	/** موارد منتظر اقدام مرکز: درخواست‌های آپشن جدید/پرداخت‌شده + سفارش‌های خدمت در صف یا در حال اجرا */
	public static function admin_badge() {
		$c = get_transient( 'dastyar_svc_admin_badge' );
		if ( false !== $c ) {
			return (int) $c;
		}
		$n = 0;
		foreach ( array( 'submitted', 'paid' ) as $st ) {
			$n += count( get_posts( array( 'post_type' => self::CPT, 'post_status' => 'any', 'numberposts' => 200, 'fields' => 'ids', 'meta_key' => '_st', 'meta_value' => $st ) ) ); // phpcs:ignore
		}
		if ( function_exists( 'wc_get_orders' ) ) {
			$n += count( wc_get_orders( array( 'limit' => 200, 'return' => 'ids', 'meta_query' => array( 'relation' => 'AND', array( 'key' => '_dastyar_svc_kind', 'value' => 'service' ), array( 'key' => '_dastyar_svc_exec', 'value' => array( 'queued', 'in_progress' ), 'compare' => 'IN' ) ) ) ) ); // phpcs:ignore
		}
		set_transient( 'dastyar_svc_admin_badge', $n, 60 );
		return $n;
	}

	/** نام‌کاربری/ایمیل‌های جداشده با ویرگول ← شناسه کاربران وردپرس */
	public static function parse_agents( $raw ) {
		$ids = array();
		foreach ( preg_split( '/[\s,،;]+/u', trim( $raw ) ) as $t ) {
			if ( '' === $t ) {
				continue;
			}
			$u = is_email( $t ) ? get_user_by( 'email', $t ) : get_user_by( 'login', $t );
			if ( $u ) {
				$ids[] = (int) $u->ID;
			}
		}
		return array_values( array_unique( $ids ) );
	}

	/**
	 * وضعیت یک قابلیت ویژه (chat|phone) برای فروشنده: آیا بسته فعال دارد؟
	 * @return array{active:bool,until:int,remaining:int,phone:string,agents:int[],svc:string}
	 */
	public static function feature_state( $uid, $feature ) {
		$out   = array( 'active' => false, 'until' => 0, 'remaining' => 0, 'phone' => '', 'agents' => array(), 'svc' => '' );
		$site0 = (string) Dastyar::instance()->vendors->site_url( $uid );
		foreach ( self::all() as $key => $svc ) {
			if ( ( $svc['feature'] ?? '' ) !== $feature || 'yes' !== $svc['enabled'] ) {
				continue;
			}
			$site   = null; // v1.26.2 — حباب‌های چت/تلفن به «فروشنده» وصل‌اند، نه به رشتهٔ آدرسِ ثبت‌شده هنگام خرید (اختلاف جزئی آدرس نباید قابلیت را قطع کند)
			$active = false;
			$until  = 0;
			$left   = 0;
			if ( 'subscription' === $svc['model'] ) {
				$exp = self::current_expiry( $uid, $key, $site );
				if ( $exp > time() ) {
					$active = true;
					$until  = $exp;
				}
			} elseif ( 'quantity' === $svc['model'] ) {
				foreach ( self::vendor_orders( $uid, 100 ) as $o ) {
					if ( $o->get_meta( '_dastyar_svc' ) === $key && $o->get_meta( '_dastyar_svc_paid' ) && self::order_live( $o ) && ( null === $site || self::norm_site( (string) $o->get_meta( '_dastyar_svc_site' ) ) === self::norm_site( $site ) ) ) {
						$left += max( 0, (int) $o->get_meta( '_dastyar_svc_qty' ) - (int) $o->get_meta( '_dastyar_svc_used' ) );
					}
				}
				$active = $left > 0;
			} else {
				$active = self::has_paid( $uid, $key, $site );
			}
			if ( ! $active ) {
				continue;
			}
			$out['active']    = true;
			$out['until']     = max( $out['until'], $until );
			$out['remaining'] += $left;
			$out['svc']       = $out['svc'] ?: $key;
			if ( '' === $out['phone'] && '' !== (string) $svc['support_phone'] ) {
				$out['phone'] = (string) $svc['support_phone'];
			}
			$out['agents'] = array_values( array_unique( array_merge( $out['agents'], array_map( 'intval', (array) $svc['agents'] ) ) ) );
		}
		// v1.28.0 — سایت‌های شخصیِ متصل از افزونهٔ «مدیر»: چت و تلفن بدون خرید و بدون انقضا
		if ( ! $out['active'] && class_exists( 'Dastyar_Support' ) && Dastyar_Support::has_modir_site( $uid ) ) {
			foreach ( self::all() as $key => $svc ) {
				if ( ( $svc['feature'] ?? '' ) !== $feature || 'yes' !== $svc['enabled'] ) {
					continue;
				}
				$out['active'] = true;
				$out['svc']    = $key;
				$out['phone']  = '' !== (string) $svc['support_phone'] ? (string) $svc['support_phone'] : $out['phone'];
				$out['agents'] = array_values( array_unique( array_merge( $out['agents'], array_map( 'intval', (array) $svc['agents'] ) ) ) );
			}
			if ( ! $out['active'] ) {
				$out['active'] = true; // حتی اگر بسته‌ای تعریف نشده باشد
				$out['svc']    = 'modir';
			}
			if ( 'phone' === $feature && '' === $out['phone'] ) {
				$out['phone'] = (string) get_option( 'dastyar_modir_phone', '' );
			}
		}
		return $out;
	}

	/**
	 * (v1.26.1) چرا قابلیت chat/phone برای این فروشنده فعال نیست؟ پیام فارسیِ قابل‌اقدام برای مدیر/فروشنده.
	 * @return string خالی = فعال است یا علت پیدا نشد
	 */
	public static function feature_diagnose( $uid, $feature ) {
		$names = array( 'chat' => 'چت آنلاین', 'phone' => 'تماس تلفنی' );
		$name  = $names[ $feature ] ?? $feature;
		$with  = array();
		foreach ( self::all() as $k => $s ) {
			if ( ( $s['feature'] ?? '' ) === $feature ) {
				$with[ $k ] = $s;
			}
		}
		$mine = array(); // بسته‌های پرداخت‌شدهٔ معتبر این فروشنده
		foreach ( self::vendor_orders( (int) $uid, 100 ) as $o ) {
			if ( $o->get_meta( '_dastyar_svc_paid' ) && self::order_live( $o ) ) {
				$mine[ (string) $o->get_meta( '_dastyar_svc' ) ] = (string) $o->get_meta( '_dastyar_svc_label' );
			}
		}
		if ( ! $with ) {
			$hint = $mine ? ' بسته‌های پرداخت‌شدهٔ این فروشنده: «' . implode( '»، «', array_values( $mine ) ) . '».' : '';
			return 'در مرکز هیچ بسته‌ای با «قابلیت ویژه = ' . $name . '» تعریف نشده است؛ در ویرایش بستهٔ مربوط (پیشخوان مرکز ← بسته‌ها و خدمات) قابلیت ویژه را روی «' . $name . '» بگذارید.' . $hint;
		}
		foreach ( $with as $k => $s ) {
			if ( 'yes' !== $s['enabled'] ) {
				continue;
			}
			if ( ! isset( $mine[ $k ] ) ) {
				continue;
			}
			$st = self::feature_state( $uid, $feature );
			if ( ! $st['active'] ) {
				return 'بستهٔ «' . $s['label'] . '» خریداری شده ولی اعتبار آن پایان یافته یا جلسهٔ باقی‌مانده ندارد' . ( 'yes' === $s['needs_site'] ? ' (یا آدرس سایت ثبت‌شده هنگام خرید با سایت فعلی یکی نیست)' : '' ) . '.';
			}
			if ( 'phone' === $feature && '' === $st['phone'] ) {
				return 'بستهٔ «' . $s['label'] . '» فعال است ولی «شمارهٔ پشتیبان تلفنی» در تنظیمات همین بسته (پیشخوان مرکز) خالی است.';
			}
			return '';
		}
		$labels = array_map( function ( $s ) {
			return '«' . $s['label'] . '»';
		}, $with );
		return 'این فروشنده بسته‌ای با قابلیت ' . $name . ' (' . implode( '، ', $labels ) . ') پرداخت‌شده ندارد.' . ( $mine ? ' بسته‌هایی که خریده: «' . implode( '»، «', array_values( $mine ) ) . '» — اگر یکی از این‌ها همان بستهٔ ' . $name . ' است، قابلیت ویژه‌اش در مرکز تنظیم نشده یا بستهٔ دیگری جز آن خریداری شده.' : '' );
	}

	protected static function has_paid( $uid, $key, $site ) {
		foreach ( self::vendor_orders( $uid, 100 ) as $o ) {
			if ( $o->get_meta( '_dastyar_svc' ) === $key && $o->get_meta( '_dastyar_svc_paid' ) && self::order_live( $o ) && ( null === $site || self::norm_site( (string) $o->get_meta( '_dastyar_svc_site' ) ) === self::norm_site( $site ) ) ) {
				return true;
			}
		}
		return false;
	}

	/** یک‌بار: بسته‌های قدیمی (ادمین اختصاصی/پشتیبان محصول و بسته‌های سفارشی) پاک می‌شوند؛ فروشگاه اختصاصی دست‌نخورده می‌ماند */
	public static function migrate_old() {
		if ( get_option( 'dastyar_svc_migrated' ) ) {
			return;
		}
		$plans = get_option( 'dastyar_sub_plans', null );
		if ( is_array( $plans ) ) {
			$keep = isset( $plans['storefront'] ) ? array( 'storefront' => $plans['storefront'] ) : array();
			update_option( 'dastyar_sub_plans', $keep );
		}
		if ( false === get_option( self::OPT, false ) ) {
			add_option( self::OPT, self::defaults() );
		}
		update_option( 'dastyar_svc_migrated', 1, false );
	}

	protected static function save_all( array $all ) {
		update_option( self::OPT, $all, false );
	}

	/* ------------------------------------------------------------------
	 * وضعیت‌ها و برچسب‌ها
	 * ---------------------------------------------------------------- */

	public static function exec_labels() {
		return array(
			'awaiting_payment' => 'در انتظار پرداخت',
			'queued'           => 'در صف اجرا',
			'in_progress'      => 'در حال اجرا',
			'active'           => 'فعال',
			'done'             => 'انجام شد',
			'cancelled'        => 'لغو شد',
		);
	}

	public static function req_labels() {
		return array(
			'submitted' => array( 'در انتظار بررسی مرکز', 'y' ),
			'quoted'    => array( 'قیمت‌گذاری شد — منتظر تأیید و پرداخت شما', 'b' ),
			'paid'      => array( 'پرداخت شد — در حال توسعه', 'g' ),
			'delivered' => array( 'تحویل داده شد', 'g' ),
			'rejected'  => array( 'رد شد', 'r' ),
			'cancelled' => array( 'لغو شد', 'x' ),
		);
	}

	public static function is_svc_order( $order ) {
		return $order instanceof WC_Order && (bool) $order->get_meta( '_dastyar_svc_kind' );
	}

	/** وضعیت نمایشی یک سفارش خدمت: [متن، رنگ، انقضا(timestamp|0)] */
	public static function order_state( WC_Order $o ) {
		$paid = (bool) $o->get_meta( '_dastyar_svc_paid' );
		$exec = (string) $o->get_meta( '_dastyar_svc_exec' );
		$exp  = (int) $o->get_meta( '_dastyar_svc_expires' );
		if ( in_array( $o->get_status(), array( 'cancelled', 'failed', 'refunded' ), true ) ) {
			return array( 'لغو/ناموفق', 'r', 0 );
		}
		if ( ! $paid ) {
			return array( 'در انتظار پرداخت', 'y', 0 );
		}
		$model = (string) $o->get_meta( '_dastyar_svc_model' );
		if ( 'subscription' === $model && $exp ) {
			if ( $exp < time() ) {
				return array( 'منقضی شده', 'r', $exp );
			}
			if ( in_array( $exec, array( 'queued', 'in_progress' ), true ) ) {
				return array( self::exec_labels()[ $exec ], 'b', $exp );
			}
			return array( 'فعال', 'g', $exp );
		}
		if ( 'quantity' === $model ) {
			$left = max( 0, (int) $o->get_meta( '_dastyar_svc_qty' ) - (int) $o->get_meta( '_dastyar_svc_used' ) );
			return array( $left > 0 ? 'فعال — ' . Dastyar_Jalali::num( $left ) . ' باقی‌مانده' : 'مصرف شد', $left > 0 ? 'g' : 'x', 0 );
		}
		$lbl = self::exec_labels()[ $exec ] ?? 'پرداخت‌شده';
		return array( $lbl, in_array( $exec, array( 'done', 'active' ), true ) ? 'g' : 'b', 0 );
	}

	/** سفارش‌های خدمت یک فروشنده (جدیدترین اول) */
	public static function vendor_orders( $uid, $limit = 60 ) {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return array();
		}
		return wc_get_orders( array(
			'customer_id' => (int) $uid,
			'limit'       => $limit,
			'orderby'     => 'date',
			'order'       => 'DESC',
			'meta_query'  => array( array( 'key' => '_dastyar_svc_kind', 'value' => 'service' ) ), // phpcs:ignore
		) );
	}

	/** آیا این سفارش خدمت هنوز معتبر است؟ (لغو/استرداد/ناموفق یا «پایان‌یافته» توسط مرکز ← نامعتبر) */
	public static function order_live( $o ) {
		return $o instanceof WC_Order
			&& ! in_array( $o->get_status(), array( 'cancelled', 'refunded', 'failed', 'trash' ), true )
			&& 'cancelled' !== (string) $o->get_meta( '_dastyar_svc_exec' );
	}

	/** آخرین انقضای پرداخت‌شده برای (فروشنده، خدمت، سایت) */
	public static function current_expiry( $uid, $key, $site, $exclude_id = 0 ) {
		$max = 0;
		foreach ( self::vendor_orders( $uid, 100 ) as $o ) {
			if ( (int) $o->get_id() === (int) $exclude_id || $o->get_meta( '_dastyar_svc' ) !== $key || ! $o->get_meta( '_dastyar_svc_paid' ) || ! self::order_live( $o ) ) {
				continue;
			}
			if ( null !== $site && self::norm_site( (string) $o->get_meta( '_dastyar_svc_site' ) ) !== self::norm_site( $site ) ) {
				continue;
			}
			$max = max( $max, (int) $o->get_meta( '_dastyar_svc_expires' ) );
		}
		return $max;
	}

	public static function norm_site( $u ) {
		$u = strtolower( trim( (string) $u ) );
		$u = preg_replace( '#^https?://(www\.)?#', '', $u );
		return rtrim( $u, '/' );
	}

	/* ------------------------------------------------------------------
	 * ساخت سفارش (ووکامرس) و فعال‌سازی پس از پرداخت
	 * ---------------------------------------------------------------- */

	/** @return WC_Order|WP_Error */
	protected static function create_order( $uid, $name, $unit_price, $qty, array $meta ) {
		if ( ! function_exists( 'wc_create_order' ) ) {
			return new WP_Error( 'x', 'ووکامرس فعال نیست.' );
		}
		$order = wc_create_order( array( 'customer_id' => (int) $uid, 'created_via' => 'dastyar-service' ) );
		if ( is_wp_error( $order ) ) {
			return $order;
		}
		$item = new WC_Order_Item_Product();
		$item->set_name( $name );
		$item->set_quantity( max( 1, (int) $qty ) );
		$item->set_subtotal( (float) $unit_price * max( 1, (int) $qty ) );
		$item->set_total( (float) $unit_price * max( 1, (int) $qty ) );
		$order->add_item( $item );
		foreach ( $meta as $k => $v ) {
			$order->update_meta_data( $k, $v );
		}
		Dastyar_Payments::fill_billing_from_user( $order, $uid );
		$order->calculate_totals();
		$order->set_status( 'pending', 'سفارش خدمت دستیار ساخته شد.' );
		$order->save();
		return $order;
	}

	public static function on_status_changed( $order_id, $from, $to, $order ) {
		delete_transient( 'dastyar_svc_admin_badge' );
		if ( ! $order instanceof WC_Order ) {
			$order = wc_get_order( $order_id );
		}
		if ( ! self::is_svc_order( $order ) || $order->get_meta( '_dastyar_svc_paid' ) ) {
			return;
		}
		if ( ! in_array( $to, array( 'processing', 'completed' ), true ) ) {
			return;
		}
		$order->update_meta_data( '_dastyar_svc_paid', time() );
		$kind = (string) $order->get_meta( '_dastyar_svc_kind' );

		if ( 'option' === $kind ) {
			$rid = (int) $order->get_meta( '_dastyar_svc_req' );
			if ( $rid ) {
				update_post_meta( $rid, '_st', 'paid' );
				self::log( $rid, 'هزینه پرداخت شد؛ توسعه آپشن آغاز می‌شود.' );
			}
			$order->update_meta_data( '_dastyar_svc_exec', 'in_progress' );
			$order->save();
			self::mail_admin( 'آپشن سفارشی پرداخت شد', sprintf( "فروشنده %s هزینه آپشن «%s» را پرداخت کرد.\nسایت: %s\nمدیریت: %s", self::vendor_name( (int) $order->get_customer_id() ), $order->get_meta( '_dastyar_svc_title' ), $order->get_meta( '_dastyar_svc_site' ), admin_url( 'admin.php?page=dastyar-services&tab=requests&req=' . $rid ) ) );
			return;
		}

		$svc   = self::get( (string) $order->get_meta( '_dastyar_svc' ) );
		$model = (string) $order->get_meta( '_dastyar_svc_model' );
		$group = $svc['group'] ?? 'support';
		if ( 'subscription' === $model ) {
			$days = max( 1, (int) $order->get_meta( '_dastyar_svc_days' ) );
			$base = max( time(), self::current_expiry( (int) $order->get_customer_id(), (string) $order->get_meta( '_dastyar_svc' ), (string) $order->get_meta( '_dastyar_svc_site' ), $order->get_id() ) );
			$order->update_meta_data( '_dastyar_svc_expires', $base + $days * DAY_IN_SECONDS );
		}
		$exec = 'tech' === $group ? 'queued' : 'active';
		$order->update_meta_data( '_dastyar_svc_exec', $exec );
		$order->save();
		self::mail_admin( 'خدمت جدید پرداخت شد', sprintf( "فروشنده %s خدمت «%s» را خرید.\nسایت: %s\nسفارش: #%s\nمدیریت: %s", self::vendor_name( (int) $order->get_customer_id() ), $order->get_meta( '_dastyar_svc_label' ), $order->get_meta( '_dastyar_svc_site' ) ?: '—', $order->get_order_number(), admin_url( 'admin.php?page=dastyar-services&tab=orders' ) ) );
		if ( 'active' === $exec && 'completed' !== $to ) {
			$order->update_status( 'completed', 'خدمت فعال شد.' );
		}
	}

	protected static function vendor_name( $uid ) {
		$u    = get_userdata( $uid );
		$shop = (string) get_user_meta( $uid, '_dastyar_shop_name', true );
		return $shop ?: ( $u ? $u->display_name : '#' . $uid );
	}

	protected static function mail_admin( $subject, $body ) {
		wp_mail( get_option( 'admin_email' ), '[دستیار شاپ] ' . $subject, $body );
	}

	protected static function mail_vendor( $uid, $subject, $body ) {
		$u = get_userdata( $uid );
		if ( $u && $u->user_email ) {
			wp_mail( $u->user_email, '[دستیار شاپ] ' . $subject, $body );
		}
	}

	/* ------------------------------------------------------------------
	 * درخواست آپشن (CPT)
	 * ---------------------------------------------------------------- */

	public static function log( $rid, $text ) {
		$log   = (array) get_post_meta( $rid, '_log', true );
		$log[] = array( time(), (string) $text );
		update_post_meta( $rid, '_log', $log );
	}

	public static function requests_of( $uid ) {
		return get_posts( array( 'post_type' => self::CPT, 'post_status' => 'any', 'numberposts' => 100, 'meta_key' => '_vendor', 'meta_value' => (int) $uid, 'orderby' => 'date', 'order' => 'DESC' ) ); // phpcs:ignore
	}

	protected static function own_request( $rid, $uid ) {
		$p = get_post( (int) $rid );
		return ( $p && self::CPT === $p->post_type && (int) get_post_meta( $p->ID, '_vendor', true ) === (int) $uid ) ? $p : null;
	}

	/* ------------------------------------------------------------------
	 * هندلرهای فروشنده (از Dastyar_Panel_Front::handle_posts صدا زده می‌شود)
	 * ---------------------------------------------------------------- */

	protected static function clean_site( $raw ) {
		$u = esc_url_raw( trim( (string) $raw ) );
		if ( '' === $u && '' !== trim( (string) $raw ) ) {
			$u = esc_url_raw( 'https://' . trim( (string) $raw ) );
		}
		return $u;
	}

	/* ------------------------------------------------------------------
	 * منطق مشترک خرید/درخواست (پنل مرکز + API افزونه فروشنده)
	 * هر متد آرایه برمی‌گرداند: ok, msg, url (لینک پرداخت)، free (فعال‌سازی رایگان)
	 * ---------------------------------------------------------------- */

	public static function buy( $uid, $key, $site_raw, $qty_raw = 1, $note = '' ) {
		$svc = self::get( sanitize_key( $key ) );
		if ( ! self::purchasable( $svc ) ) {
			return array( 'ok' => false, 'msg' => 'این خدمت فعلاً قابل خرید نیست.' );
		}
		$key  = sanitize_key( $key );
		$site = self::clean_site( $site_raw );
		if ( 'yes' === $svc['needs_site'] && '' === $site ) {
			return array( 'ok' => false, 'msg' => 'آدرس سایت فروشگاه را وارد کنید؛ این خدمت فقط برای همان سایت ارائه می‌شود.' );
		}
		if ( self::is_free( $svc ) && 'once' === $svc['model'] && self::has_paid( $uid, $key, $site ) ) {
			return array( 'ok' => false, 'msg' => 'این بسته قبلاً برای شما فعال شده است.' );
		}
		$qty   = 'quantity' === $svc['model'] ? max( 1, min( 999, (int) $qty_raw ) ) : 1;
		$label = $svc['label'];
		if ( 'subscription' === $svc['model'] ) {
			$label .= ' — اشتراک ' . Dastyar_Jalali::num( (int) $svc['days'] ) . ' روزه';
		} elseif ( 'quantity' === $svc['model'] ) {
			$label .= ' — ' . Dastyar_Jalali::num( $qty ) . ' ' . ( $svc['unit'] ?: 'عدد' );
		}
		$order = self::create_order( $uid, $label, (float) $svc['price'], $qty, array(
			'_dastyar_svc_kind'  => 'service',
			'_dastyar_svc'       => $key,
			'_dastyar_svc_label' => $svc['label'],
			'_dastyar_svc_model' => $svc['model'],
			'_dastyar_svc_days'  => (int) $svc['days'],
			'_dastyar_svc_qty'   => $qty,
			'_dastyar_svc_site'  => $site,
			'_dastyar_svc_note'  => sanitize_textarea_field( $note ),
			'_dastyar_svc_exec'  => 'awaiting_payment',
		) );
		if ( is_wp_error( $order ) ) {
			return array( 'ok' => false, 'msg' => $order->get_error_message() );
		}
		if ( self::is_free( $svc ) ) {
			$order->update_status( 'processing', 'فعال‌سازی رایگان خدمت.' );
			return array( 'ok' => true, 'free' => true, 'msg' => 'این بسته رایگان است و بلافاصله برای شما فعال شد.' . ( 'tech' === ( $svc['group'] ?? '' ) ? ' درخواست شما در صف اجرای مرکز قرار گرفت.' : '' ) );
		}
		return array( 'ok' => true, 'url' => (string) $order->get_checkout_payment_url(), 'msg' => '' );
	}

	public static function opt_new( $uid, $title, $desc, $site_raw ) {
		$title = sanitize_text_field( $title );
		$desc  = sanitize_textarea_field( $desc );
		$site  = self::clean_site( $site_raw );
		if ( '' === $title || mb_strlen( $desc ) < 15 || '' === $site ) {
			return array( 'ok' => false, 'msg' => 'عنوان، توضیح نیاز (حداقل چند جمله) و آدرس سایت الزامی است.' );
		}
		$rid = wp_insert_post( array( 'post_type' => self::CPT, 'post_status' => 'publish', 'post_title' => $title, 'post_content' => $desc ) );
		if ( ! $rid || is_wp_error( $rid ) ) {
			return array( 'ok' => false, 'msg' => 'ثبت درخواست ناموفق بود.' );
		}
		update_post_meta( $rid, '_vendor', (int) $uid );
		update_post_meta( $rid, '_site', $site );
		update_post_meta( $rid, '_st', 'submitted' );
		self::log( $rid, 'درخواست ثبت شد.' );
		delete_transient( 'dastyar_svc_admin_badge' );
		self::mail_admin( 'درخواست آپشن جدید', sprintf( "فروشنده: %s\nعنوان: %s\nسایت: %s\n\n%s\n\nبررسی: %s", self::vendor_name( $uid ), $title, $site, $desc, admin_url( 'admin.php?page=dastyar-services&tab=requests&req=' . $rid ) ) );
		return array( 'ok' => true, 'msg' => 'درخواست شما ثبت شد؛ پس از بررسی، قیمت برایتان ارسال می‌شود.' );
	}

	public static function opt_cancel( $uid, $rid ) {
		$r = self::own_request( (int) $rid, $uid );
		if ( $r && in_array( get_post_meta( $r->ID, '_st', true ), array( 'submitted', 'quoted' ), true ) ) {
			update_post_meta( $r->ID, '_st', 'cancelled' );
			self::log( $r->ID, 'توسط فروشنده لغو شد.' );
			return array( 'ok' => true, 'msg' => 'درخواست لغو شد.' );
		}
		return array( 'ok' => false, 'msg' => 'این درخواست قابل لغو نیست.' );
	}

	public static function opt_pay( $uid, $rid ) {
		$r = self::own_request( (int) $rid, $uid );
		if ( ! $r || 'quoted' !== get_post_meta( $r->ID, '_st', true ) || (float) get_post_meta( $r->ID, '_price', true ) <= 0 ) {
			return array( 'ok' => false, 'msg' => 'این درخواست در وضعیت پرداخت نیست.' );
		}
		$price = (float) get_post_meta( $r->ID, '_price', true );
		$oid   = (int) get_post_meta( $r->ID, '_order', true );
		$order = $oid ? wc_get_order( $oid ) : null;
		// سفارش پرداخت‌نشده قبلی اگر مبلغش با قیمت فعلی یکی است دوباره استفاده می‌شود
		if ( ! $order || $order->is_paid() || abs( (float) $order->get_total() - $price ) > 0.5 || 'pending' !== $order->get_status() ) {
			$order = self::create_order( $uid, 'آپشن سفارشی: ' . $r->post_title, $price, 1, array(
				'_dastyar_svc_kind'  => 'option',
				'_dastyar_svc_req'   => $r->ID,
				'_dastyar_svc_title' => $r->post_title,
				'_dastyar_svc_label' => 'آپشن سفارشی: ' . $r->post_title,
				'_dastyar_svc_model' => 'once',
				'_dastyar_svc_site'  => (string) get_post_meta( $r->ID, '_site', true ),
				'_dastyar_svc_exec'  => 'awaiting_payment',
			) );
			if ( is_wp_error( $order ) ) {
				return array( 'ok' => false, 'msg' => $order->get_error_message() );
			}
			update_post_meta( $r->ID, '_order', $order->get_id() );
		}
		return array( 'ok' => true, 'url' => (string) $order->get_checkout_payment_url(), 'msg' => '' );
	}

	/** خروجی کامل برای افزونه فروشنده (GET /services): کاتالوگ + وضعیت هر بسته + درخواست‌ها + خریدها */
	public static function api_payload( $uid ) {
		$site0   = (string) Dastyar::instance()->vendors->site_url( $uid );
		$out_svc = array();
		foreach ( self::all() as $key => $svc ) {
			if ( 'yes' !== $svc['enabled'] ) {
				continue;
			}
			$site = ( 'yes' === $svc['needs_site'] && empty( $svc['feature'] ) ) ? $site0 : ( empty( $svc['feature'] ) ? '' : null );
			$st   = array( 'active' => false, 'expires' => 0, 'expires_fa' => '', 'remaining' => 0 );
			if ( 'subscription' === $svc['model'] ) {
				$exp = self::current_expiry( $uid, $key, $site );
				if ( $exp ) {
					$st = array( 'active' => $exp > time(), 'expires' => $exp, 'expires_fa' => Dastyar_Jalali::dt( $exp, 'Y/m/d' ), 'remaining' => 0 );
				}
			} elseif ( ! empty( $svc['feature'] ) ) {
				$fs = self::feature_state( $uid, $svc['feature'] );
				$st['active']    = $fs['active'] && $fs['svc'] === $key;
				$st['remaining'] = (int) $fs['remaining'];
			}
			$free = self::is_free( $svc );
			$out_svc[] = array(
				'key' => $key, 'group' => $svc['group'], 'label' => $svc['label'], 'icon' => $svc['icon'], 'image' => (string) ( $svc['image'] ?? '' ),
				'color' => $svc['color'], 'model' => $svc['model'], 'price' => (float) $svc['price'], 'free' => $free, 'days' => (int) $svc['days'],
				'unit' => (string) $svc['unit'], 'needs_site' => $svc['needs_site'], 'features' => array_values( (array) $svc['features'] ),
				'desc' => (string) $svc['desc'], 'rules' => (string) ( $svc['rules'] ?? '' ), 'feature' => (string) ( $svc['feature'] ?? '' ), 'state' => $st,
			);
		}
		$reqs = array();
		$labs = self::req_labels();
		foreach ( self::requests_of( $uid ) as $r ) {
			$st  = (string) get_post_meta( $r->ID, '_st', true ) ?: 'submitted';
			$lab = $labs[ $st ] ?? array( $st, 'x' );
			$reqs[] = array(
				'id' => (int) $r->ID, 'title' => $r->post_title, 'desc' => $r->post_content, 'site' => (string) get_post_meta( $r->ID, '_site', true ),
				'status' => $st, 'label' => $lab[0], 'tone' => $lab[1], 'date' => Dastyar_Jalali::dt( $r->post_date, 'Y/m/d' ),
				'price' => (float) get_post_meta( $r->ID, '_price', true ), 'qnote' => (string) get_post_meta( $r->ID, '_qnote', true ),
				'dnote' => (string) get_post_meta( $r->ID, '_dnote', true ), 'durl' => (string) get_post_meta( $r->ID, '_durl', true ), 'dcode' => (string) get_post_meta( $r->ID, '_dcode', true ),
			);
		}
		$orders = array();
		foreach ( self::vendor_orders( $uid ) as $o ) {
			list( $stl, $tone, $exp ) = self::order_state( $o );
			$paid = (bool) $o->get_meta( '_dastyar_svc_paid' );
			$orders[] = array(
				'id' => (int) $o->get_id(), 'label' => (string) $o->get_meta( '_dastyar_svc_label' ), 'svc' => (string) $o->get_meta( '_dastyar_svc' ),
				'site' => (string) $o->get_meta( '_dastyar_svc_site' ), 'total' => (float) $o->get_total(), 'paid' => $paid,
				'state' => $stl, 'tone' => $tone, 'expires_fa' => $exp ? Dastyar_Jalali::dt( $exp, 'Y/m/d' ) : '',
				'note' => (string) $o->get_meta( '_dastyar_svc_admin_note' ), 'date' => Dastyar_Jalali::dt( $o->get_date_created(), 'Y/m/d' ),
				'pay_url' => ( ! $paid && in_array( $o->get_status(), array( 'pending', 'on-hold' ), true ) ) ? (string) $o->get_checkout_payment_url() : '',
			);
		}
		return array( 'ok' => true, 'site' => $site0, 'groups' => self::groups(), 'services' => $out_svc, 'requests' => $reqs, 'orders' => $orders );
	}

	public static function handle_vendor( $action, $uid ) {
		$p = function ( $k ) {
			return isset( $_POST[ $k ] ) ? wp_unslash( $_POST[ $k ] ) : ''; // phpcs:ignore
		};
		$res = null;
		switch ( $action ) {
			case 'svc_buy':
				$res = self::buy( $uid, $p( 'svc' ), $p( 'site' ), $p( 'qty' ), $p( 'note' ) );
				break;
			case 'svc_opt_new':
				$res = self::opt_new( $uid, $p( 'title' ), $p( 'desc' ), $p( 'site' ) );
				break;
			case 'svc_opt_cancel':
				$res = self::opt_cancel( $uid, (int) $p( 'rid' ) );
				break;
			case 'svc_opt_pay':
				$res = self::opt_pay( $uid, (int) $p( 'rid' ) );
				break;
			case 'svc_room_post': // v1.25.0 — پیام/ایده به مسئول بسته
				$res = Dastyar_Rooms::handle( $uid );
				break;
		}
		if ( ! $res ) {
			return;
		}
		if ( ! empty( $res['url'] ) ) {
			wp_safe_redirect( $res['url'] );
			exit;
		}
		if ( ! empty( $res['msg'] ) ) {
			Dastyar_Panel_Front::notify( $uid, $res['ok'] ? 'ok' : 'err', $res['msg'] );
		}
	}

	/* ------------------------------------------------------------------
	 * رابط فروشنده
	 * ---------------------------------------------------------------- */

	protected static function head( $action, $tab ) {
		wp_nonce_field( 'dvp_' . $action );
		printf( '<input type="hidden" name="dvp_action" value="%s">', esc_attr( $action ) );
		printf( '<input type="hidden" name="dvp_back" value="%s">', esc_url( Dastyar_Panel_Front::url( 'services' ) ) );
	}

	protected static function fa( $n ) {
		return Dastyar_Jalali::num( $n );
	}

	protected static function price_line( $svc ) {
		$p = wp_kses_post( wc_price( (float) $svc['price'] ) );
		switch ( $svc['model'] ) {
			case 'subscription':
				return $p . ' <small>/ هر ' . esc_html( self::fa( (int) $svc['days'] ) ) . ' روز</small>';
			case 'quantity':
				return $p . ' <small>/ هر ' . esc_html( $svc['unit'] ?: 'عدد' ) . '</small>';
		}
		return $p . ' <small>یک‌باره</small>';
	}

	public static function render_vendor( $uid ) {
		self::assets();
		$room = sanitize_key( (string) ( $_GET['dvp_room'] ?? '' ) ); // phpcs:ignore
		if ( '' !== $room ) { // v1.25.0 — اتاق اختصاصی بسته
			Dastyar_Rooms::render_room( $uid, $room );
			return;
		}
		echo '<div class="dvp-sv">';
		echo '<div class="dvp-sv-top"><div><h2>بسته‌های پیشنهادی</h2><p class="dvp-hint">خدمات پشتیبانی و فنی دستیار را انتخاب و از همین‌جا پرداخت کنید.</p></div>';
		echo '<button type="button" class="dvp-btn dvp-sv-open" data-sv-open="svOptModal">+ درخواست آپشن جدید</button></div>';
		$any = false;
		foreach ( self::groups() as $g => $gl ) {
			$any = self::render_group( $uid, $g ) || $any;
		}
		if ( ! $any ) {
			echo '<div class="dvp-card"><p class="dvp-empty">فعلاً بسته‌ای فعال نیست.</p></div>';
		}
		self::render_requests( $uid );
		self::render_mine( $uid );
		self::render_modal( $uid );
		foreach ( self::$rule_modals as $rm ) {
			printf( '<div class="dvp-sv-modal" id="svR_%s" hidden><div class="dvp-sv-dlg" role="dialog" aria-modal="true"><button type="button" class="dvp-sv-x" data-sv-close aria-label="بستن">&times;</button><h3>قوانین و آموزش — %s</h3><p class="dvp-hint">لطفاً پیش از خرید این موارد را کامل بخوانید.</p><div class="dvp-sv-rules">%s</div><p style="margin:12px 0 0"><button type="button" class="dvp-btn" data-sv-close>متوجه شدم</button></p></div></div>', esc_attr( $rm[0] ), esc_html( $rm[1] ), nl2br( esc_html( $rm[2] ) ) ); // phpcs:ignore
		}
		self::$rule_modals = array();
		echo '</div>';
	}

	protected static $rule_modals = array();

	protected static function render_group( $uid, $group ) {
		$site0 = (string) Dastyar::instance()->vendors->site_url( $uid );
		$items = array_filter( self::all(), function ( $s ) use ( $group ) {
			return $s['group'] === $group && 'yes' === $s['enabled'];
		} );
		if ( ! $items ) {
			return false;
		}
		printf( '<section class="dvp-sv-sec"><h3 class="dvp-sv-gh">%s</h3><div class="dvp-sv-row">', esc_html( self::groups()[ $group ] ) );
		foreach ( $items as $key => $svc ) {
			echo '<div class="dvp-sv-card" style="--c:' . esc_attr( $svc['color'] ) . '"><i class="dvp-fx dvp-fx-glow"></i><i class="dvp-fx dvp-fx-ring"></i><i class="dvp-fx dvp-fx-dots"></i>';
			if ( ! empty( $svc['image'] ) ) {
				printf( '<div class="dvp-sv-img"><img src="%s" alt="%s" loading="lazy"></div>', esc_url( $svc['image'] ), esc_attr( $svc['label'] ) );
			} else {
				printf( '<div class="dvp-sv-img dvp-sv-img-ph"><span class="dvp-sv-ic">%s</span></div>', Dastyar_Subscriptions::icon_html( $svc['icon'] ) );
			}
			echo '<div class="dvp-sv-body">';
			echo '<div class="dvp-sv-hd">';
			printf( '<h4>%s</h4>', esc_html( $svc['label'] ) );
			if ( '' !== trim( (string) ( $svc['rules'] ?? '' ) ) ) {
				printf( '<button type="button" class="dvp-sv-rb" data-sv-open="svR_%s" title="قوانین و آموزش این بسته">ⓘ قوانین</button>', esc_attr( $key ) );
				self::$rule_modals[] = array( $key, $svc['label'], trim( (string) $svc['rules'] ) );
			}
			echo '</div>';
			if ( '' !== trim( (string) $svc['desc'] ) ) {
				printf( '<p class="dvp-sv-desc">%s</p>', esc_html( $svc['desc'] ) );
			}
			if ( $svc['features'] ) {
				echo '<ul class="dvp-sv-feats">';
				foreach ( (array) $svc['features'] as $f ) {
					printf( '<li>%s <span>%s</span></li>', Dastyar_Panel_Front::icon( 'check' ), esc_html( $f ) );
				}
				echo '</ul>';
			}
			$free = self::is_free( $svc );
			printf( '<div class="dvp-sv-price">%s</div>', $free ? 'رایگان' . ( 'subscription' === $svc['model'] ? ' <small>/ هر ' . esc_html( self::fa( (int) $svc['days'] ) ) . ' روز</small>' : '' ) : self::price_line( $svc ) ); // phpcs:ignore
			$exp_site = 'yes' === $svc['needs_site'] ? $site0 : '';
			if ( Dastyar_Rooms::room_enabled( $svc ) && Dastyar_Rooms::access( $uid, $key )['owned'] ) {
				printf( '<a class="dvp-sv-btn" style="display:block;text-align:center;text-decoration:none;margin:0 0 8px;background:#fff;color:%1$s;border:1.5px solid %1$s" href="%2$s">ورود به اتاق این بسته</a>', esc_attr( $svc['color'] ), esc_url( Dastyar_Rooms::room_url( $key ) ) );
			}
			if ( 'subscription' === $svc['model'] ) {
				$exp = self::current_expiry( $uid, $key, $exp_site );
				if ( $exp ) {
					$live = $exp > time();
					printf( '<p class="dvp-sv-st">%s تا <strong>%s</strong></p>', $live ? '✔ اشتراک فعال' : 'اشتراک منقضی شده', esc_html( Dastyar_Jalali::dt( $exp, 'Y/m/d' ) ) );
				}
			}
			echo '<form method="post" class="dvp-sv-buy">';
			self::head( 'svc_buy', $group );
			printf( '<input type="hidden" name="svc" value="%s">', esc_attr( $key ) );
			if ( 'yes' === $svc['needs_site'] ) {
				printf( '<label class="dvp-sv-f"><span>آدرس سایت شما *</span><input type="text" name="site" value="%s" placeholder="https://example.com" dir="ltr" required></label>', esc_attr( $site0 ) );
			}
			if ( 'quantity' === $svc['model'] ) {
				printf( '<label class="dvp-sv-f"><span>تعداد %s</span><input type="number" name="qty" min="1" max="999" value="1" required></label>', esc_html( $svc['unit'] ?: '' ) );
			}
			$renew = 'subscription' === $svc['model'] && self::current_expiry( $uid, $key, $exp_site );
			printf( '<button type="submit" class="dvp-sv-btn">%s</button>', $free ? ( $renew ? 'تمدید رایگان' : 'فعال‌سازی رایگان' ) : ( $renew ? 'تمدید اشتراک و پرداخت' : 'خرید و پرداخت' ) );
			if ( 'subscription' === $svc['model'] ) {
				echo '<p class="dvp-sv-note">تمدید دستی است؛ مدت جدید به انتهای اشتراک فعلی اضافه می‌شود.</p>';
			}
			echo '</form></div></div>';
		}
		echo '</div></section>';
		return true;
	}

	protected static function pill( $tone, $text ) {
		return '<span class="dvp-sv-pill ' . esc_attr( $tone ) . '">' . esc_html( $text ) . '</span>';
	}

	protected static function render_mine( $uid ) {
		$orders = self::vendor_orders( $uid );
		echo '<div class="dvp-card"><h3>خریدهای من</h3>';
		if ( ! $orders ) {
			echo '<p class="dvp-empty">هنوز خدمتی نخریده‌اید.</p></div>';
			return;
		}
		echo '<div class="dvp-table-wrap"><table class="dvp-table dvp-sv-table"><thead><tr><th>خدمت</th><th>سایت</th><th>مبلغ</th><th>پرداخت</th><th>وضعیت اجرا</th><th>انقضا</th><th></th></tr></thead><tbody>';
		foreach ( $orders as $o ) {
			list( $st, $tone, $exp ) = self::order_state( $o );
			$paid = (bool) $o->get_meta( '_dastyar_svc_paid' );
			$svc  = self::get( (string) $o->get_meta( '_dastyar_svc' ) );
			echo '<tr>';
			printf( '<td data-l="خدمت"><strong>%s</strong><br><small>%s</small></td>', esc_html( (string) $o->get_meta( '_dastyar_svc_label' ) ), esc_html( Dastyar_Jalali::dt( $o->get_date_created(), 'Y/m/d' ) ) );
			printf( '<td data-l="سایت" dir="ltr" class="ltr">%s</td>', esc_html( (string) $o->get_meta( '_dastyar_svc_site' ) ?: '—' ) );
			printf( '<td data-l="مبلغ">%s</td>', wp_kses_post( wc_price( (float) $o->get_total() ) ) );
			printf( '<td data-l="پرداخت">%s</td>', self::pill( $paid ? 'g' : 'y', $paid ? 'پرداخت‌شده' : 'در انتظار پرداخت' ) );
			printf( '<td data-l="وضعیت اجرا">%s%s</td>', self::pill( $tone, $st ), '' !== (string) $o->get_meta( '_dastyar_svc_admin_note' ) ? '<br><small>' . esc_html( (string) $o->get_meta( '_dastyar_svc_admin_note' ) ) . '</small>' : '' );
			printf( '<td data-l="انقضا">%s</td>', $exp ? esc_html( Dastyar_Jalali::dt( $exp, 'Y/m/d' ) ) : '—' );
			$items = '';
			if ( ! $paid && in_array( $o->get_status(), array( 'pending', 'on-hold' ), true ) ) {
				$items .= sprintf( '<a class="dvp-sv-mi" role="menuitem" href="%s">پرداخت</a>', esc_url( $o->get_checkout_payment_url() ) );
			} elseif ( $svc && 'subscription' === $o->get_meta( '_dastyar_svc_model' ) && self::purchasable( $svc ) ) {
				ob_start();
				echo '<form method="post" class="dvp-sv-mf">';
				self::head( 'svc_buy', 'mine' );
				printf( '<input type="hidden" name="svc" value="%s"><input type="hidden" name="site" value="%s"><button class="dvp-sv-mi" role="menuitem" type="submit">تمدید اشتراک</button></form>', esc_attr( (string) $o->get_meta( '_dastyar_svc' ) ), esc_attr( (string) $o->get_meta( '_dastyar_svc_site' ) ) );
				$items .= ob_get_clean();
			}
			if ( $svc && 'chat' === ( $svc['feature'] ?? '' ) && $paid && self::order_live( $o ) && class_exists( 'Dastyar_Support' ) && class_exists( 'Dastyar_Panel_Settings' ) && Dastyar_Panel_Settings::yes( 'sec_chats' ) ) {
				$items .= sprintf( '<a class="dvp-sv-mi" role="menuitem" href="%s">مشاهده گفتگوها</a>', esc_url( Dastyar_Panel_Front::url( 'chats' ) ) );
			}
			echo '<td data-l="اقدام">';
			if ( '' !== $items ) {
				echo '<div class="dvp-sv-more"><button type="button" class="dvp-sv-kebab" aria-haspopup="true" aria-expanded="false" aria-label="عملیات" title="عملیات"><svg viewBox="0 0 24 24" width="18" height="18" fill="currentColor"><circle cx="12" cy="5" r="1.9"/><circle cx="12" cy="12" r="1.9"/><circle cx="12" cy="19" r="1.9"/></svg></button><div class="dvp-sv-menu" role="menu" hidden>' . $items . '</div></div>'; // phpcs:ignore
			}
			echo '</td></tr>';
		}
		echo '</tbody></table></div></div>';
	}

	protected static function render_modal( $uid ) {
		$site0 = (string) Dastyar::instance()->vendors->site_url( $uid );
		echo '<div class="dvp-sv-modal" id="svOptModal" hidden><div class="dvp-sv-dlg" role="dialog" aria-modal="true"><button type="button" class="dvp-sv-x" data-sv-close aria-label="بستن">&times;</button>';
		echo '<h3>درخواست آپشن جدید</h3>';
		echo '<p class="dvp-hint">نیاز خود را توضیح دهید. تیم دستیار بررسی و قیمت‌گذاری می‌کند؛ پس از تأیید قیمت و پرداخت، آپشن برای سایت شما توسعه داده و به‌صورت افزونه مستقل یا کد اختصاصی تحویل می‌شود. هر آپشن فقط برای سایتی که مشخص می‌کنید ارائه می‌شود.</p>';
		echo '<form method="post" class="dvp-sv-form">';
		self::head( 'svc_opt_new', 'option' );
		echo '<label class="dvp-sv-f"><span>عنوان آپشن *</span><input type="text" name="title" maxlength="120" required placeholder="مثلاً: نمایش موجودی انبار کنار قیمت"></label>';
		printf( '<label class="dvp-sv-f"><span>آدرس سایت شما *</span><input type="text" name="site" value="%s" dir="ltr" required placeholder="https://example.com"></label>', esc_attr( $site0 ) );
		echo '<label class="dvp-sv-f dvp-sv-wide"><span>توضیح نیاز *</span><textarea name="desc" rows="5" required placeholder="دقیق توضیح دهید چه چیزی می‌خواهید، کجا و چگونه نمایش داده شود…"></textarea></label>';
		echo '<div class="dvp-sv-wide"><button type="submit" class="dvp-btn">ثبت درخواست</button></div></form></div></div>';
		?>
<script>
(function(){var r=document.querySelector('.dvp-sv');if(!r)return;
function m(id){return document.getElementById(id)}
r.addEventListener('click',function(e){
var o=e.target.closest('[data-sv-open]');if(o){var b=m(o.getAttribute('data-sv-open'));if(b){b.hidden=false;document.documentElement.classList.add('dvp-sv-lock')}return}
if(e.target.closest('[data-sv-close]')||e.target.classList.contains('dvp-sv-modal')){var d=e.target.closest('.dvp-sv-modal')||e.target;d.hidden=true;document.documentElement.classList.remove('dvp-sv-lock')}});
(function(){function cl(){document.querySelectorAll('.dvp-sv-menu').forEach(function(m){m.hidden=true});document.querySelectorAll('.dvp-sv-kebab').forEach(function(b){b.setAttribute('aria-expanded','false')})}
document.addEventListener('click',function(e){var k=e.target.closest('.dvp-sv-kebab');if(!k){if(!e.target.closest('.dvp-sv-menu'))cl();return}
var m=k.parentNode.querySelector('.dvp-sv-menu'),was=!m.hidden;cl();if(was)return;m.hidden=false;k.setAttribute('aria-expanded','true');
var r=k.getBoundingClientRect(),w=m.offsetWidth,h=m.offsetHeight,l=Math.min(Math.max(8,r.left),window.innerWidth-w-8),t=r.bottom+6;if(t+h>window.innerHeight-8)t=Math.max(8,r.top-h-6);m.style.left=l+'px';m.style.top=t+'px'});
window.addEventListener('scroll',cl,true);window.addEventListener('resize',cl)})();
document.addEventListener('keydown',function(e){if(e.key==='Escape'){r.querySelectorAll('.dvp-sv-modal').forEach(function(x){x.hidden=true});document.documentElement.classList.remove('dvp-sv-lock')}});
})();
</script>
		<?php
	}

	protected static function render_requests( $uid ) {
		$reqs = self::requests_of( $uid );
		if ( ! $reqs ) {
			return;
		}
		echo '<div class="dvp-card dvp-sv-sec"><h3>درخواست‌های آپشن من</h3>';
		$labels = self::req_labels();
		foreach ( $reqs as $r ) {
			$st   = (string) get_post_meta( $r->ID, '_st', true ) ?: 'submitted';
			$lab  = $labels[ $st ] ?? array( $st, 'x' );
			$site = (string) get_post_meta( $r->ID, '_site', true );
			echo '<div class="dvp-sv-req">';
			printf( '<div class="dvp-sv-req-h"><strong>%s</strong>%s</div>', esc_html( $r->post_title ), self::pill( $lab[1], $lab[0] ) );
			printf( '<div class="dvp-sv-req-m">سایت: <span dir="ltr" class="ltr">%s</span> · ثبت: %s</div>', esc_html( $site ), esc_html( Dastyar_Jalali::dt( $r->post_date, 'Y/m/d' ) ) );
			printf( '<p class="dvp-sv-req-d">%s</p>', nl2br( esc_html( $r->post_content ) ) );
			$price = (float) get_post_meta( $r->ID, '_price', true );
			if ( in_array( $st, array( 'quoted', 'paid', 'delivered' ), true ) && $price > 0 ) {
				echo '<div class="dvp-sv-quote">';
				printf( '<div>قیمت پیشنهادی مرکز: <strong>%s</strong></div>', wp_kses_post( wc_price( $price ) ) );
				$qn = (string) get_post_meta( $r->ID, '_qnote', true );
				if ( '' !== $qn ) {
					printf( '<div class="dvp-hint">%s</div>', nl2br( esc_html( $qn ) ) );
				}
				echo '</div>';
			}
			if ( 'rejected' === $st ) {
				printf( '<div class="dvp-sv-quote rej">دلیل: %s</div>', esc_html( (string) get_post_meta( $r->ID, '_qnote', true ) ?: '—' ) );
			}
			if ( 'delivered' === $st ) {
				echo '<div class="dvp-sv-deliv"><strong>تحویل آپشن</strong>';
				$dn = (string) get_post_meta( $r->ID, '_dnote', true );
				$du = (string) get_post_meta( $r->ID, '_durl', true );
				$dc = (string) get_post_meta( $r->ID, '_dcode', true );
				if ( '' !== $dn ) {
					printf( '<p>%s</p>', nl2br( esc_html( $dn ) ) );
				}
				if ( '' !== $du ) {
					printf( '<p><a class="dvp-btn dvp-btn-sm" href="%s" target="_blank" rel="noopener">دانلود / مشاهده تحویلی</a></p>', esc_url( $du ) );
				}
				if ( '' !== $dc ) {
					printf( '<pre class="dvp-sv-code" dir="ltr">%s</pre>', esc_html( $dc ) );
				}
				echo '</div>';
			}
			echo '<div class="dvp-sv-act">';
			if ( 'quoted' === $st ) {
				echo '<form method="post" style="margin:0">';
				self::head( 'svc_opt_pay', 'option' );
				printf( '<input type="hidden" name="rid" value="%d"><button class="dvp-btn" type="submit">تأیید قیمت و پرداخت</button></form>', (int) $r->ID );
			}
			if ( in_array( $st, array( 'submitted', 'quoted' ), true ) ) {
				echo '<form method="post" style="margin:0" onsubmit="return confirm(\'درخواست لغو شود؟\')">';
				self::head( 'svc_opt_cancel', 'option' );
				printf( '<input type="hidden" name="rid" value="%d"><button class="dvp-btn dvp-btn-ghost" type="submit">لغو درخواست</button></form>', (int) $r->ID );
			}
			echo '</div></div>';
		}
		echo '</div>';
	}

	protected static function assets() {
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;
		?>
<style>
.dvp-sv-top{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin:0 0 18px}
.dvp-sv-top h2{margin:0 0 4px;font-size:20px;color:var(--dvp-navy)}.dvp-sv-top .dvp-hint{margin:0}
.dvp-sv-open{white-space:nowrap}
.dvp-sv-hd{display:flex;align-items:flex-start;justify-content:space-between;gap:8px}
.dvp-sv-rb{flex-shrink:0;background:rgba(255,255,255,.2);border:1px solid rgba(255,255,255,.4);color:#fff;border-radius:99px;padding:1px 10px;font-family:inherit;font-size:11px;font-weight:800;cursor:pointer;line-height:1.8;white-space:nowrap}
.dvp-sv-rb:hover{background:rgba(255,255,255,.34)}
.dvp-sv-rules{white-space:pre-wrap;font-size:13px;line-height:2;color:#2b2c3a;background:#f6f7fa;border-radius:10px;padding:12px 14px;max-height:55vh;overflow:auto}
.dvp-sv-sec{margin:0 0 26px}
.dvp-sv-gh{font-size:15px;font-weight:800;color:var(--dvp-navy);margin:0 0 12px;display:flex;align-items:center;gap:10px}
.dvp-sv-gh:after{content:"";flex:1;height:1px;background:var(--dvp-line)}
.dvp-sv-row{display:flex;gap:16px;overflow-x:auto;padding:6px 8px 36px;margin:0 -8px -20px;-webkit-overflow-scrolling:touch;scroll-snap-type:x proximity}
.dvp-sv-card{--c:#17a16d;--c-hi:color-mix(in srgb,var(--c) 70%,#fff);--c-lo:color-mix(in srgb,var(--c) 62%,#000);flex:1 0 270px;max-width:340px;min-width:250px;scroll-snap-align:start;background:linear-gradient(150deg,var(--c-hi) 0%,var(--c) 42%,var(--c-lo) 100%);color:#fff;border-radius:20px;overflow:hidden;display:flex;flex-direction:column;position:relative;isolation:isolate;box-shadow:inset 0 1px 0 rgba(255,255,255,.4),inset 0 0 0 1px rgba(255,255,255,.08),0 14px 34px -10px color-mix(in srgb,var(--c) 70%,transparent),0 3px 8px rgba(0,0,0,.08);transition:transform .25s ease,box-shadow .25s ease}
.dvp-sv-card:hover{transform:translateY(-4px);box-shadow:inset 0 1px 0 rgba(255,255,255,.45),inset 0 0 0 1px rgba(255,255,255,.1),0 22px 44px -10px color-mix(in srgb,var(--c) 80%,transparent),0 4px 10px rgba(0,0,0,.1)}
.dvp-sv-card>*{position:relative;z-index:1}
.dvp-sv-card>i.dvp-fx{position:absolute;z-index:0;pointer-events:none;display:block}
.dvp-sv-more{position:relative;display:inline-block}
.dvp-sv-kebab{display:inline-flex;align-items:center;justify-content:center;width:34px;height:34px;border-radius:50%;border:1px solid var(--dvp-line,#e6e8ef);background:#fff;color:#3a3c4e;cursor:pointer;padding:0}
.dvp-sv-kebab:hover,.dvp-sv-kebab[aria-expanded=true]{background:#f1f3f8}
.dvp-sv-menu{position:fixed;z-index:100000;min-width:170px;background:#fff;border:1px solid #e6e8ef;border-radius:12px;padding:6px;box-shadow:0 16px 40px -12px rgba(15,16,24,.3);display:flex;flex-direction:column;gap:2px}
.dvp-sv-menu[hidden]{display:none}
.dvp-sv-menu .dvp-sv-mf{margin:0}
.dvp-sv-mi{display:block;width:100%;box-sizing:border-box;text-align:start;padding:9px 12px;border:0;border-radius:8px;background:transparent;color:#2b2c3a;font:inherit;font-size:13px;font-weight:700;text-decoration:none;cursor:pointer}
.dvp-sv-mi:hover{background:#f1f3f8;color:#17a16d}
html.dvp-dark-mode .dvp-sv-kebab,html.dvp-dark-mode .dvp-sv-menu{background:#1b212b;border-color:#262c38;color:#e7e9ee}
html.dvp-dark-mode .dvp-sv-mi{color:#e7e9ee}
html.dvp-dark-mode .dvp-sv-mi:hover{background:#232a35}
.dvp-fx-glow{width:260px;height:260px;top:-110px;inset-inline-end:-80px;border-radius:50%;background:radial-gradient(circle,rgba(255,255,255,.24) 0%,rgba(255,255,255,.07) 40%,transparent 68%);filter:blur(6px)}
.dvp-fx-ring{width:300px;height:300px;bottom:-170px;inset-inline-start:-110px;border-radius:50%;border:1.5px solid rgba(255,255,255,.09);box-shadow:0 0 0 34px rgba(255,255,255,.02),0 0 0 35px rgba(255,255,255,.05),0 0 0 72px rgba(255,255,255,.015)}
.dvp-fx-dots{width:120px;height:90px;top:14px;inset-inline-start:12px;opacity:.22;background-image:radial-gradient(rgba(255,255,255,.75) 1.3px,transparent 1.5px);background-size:14px 14px;-webkit-mask-image:linear-gradient(135deg,#000,transparent 75%);mask-image:linear-gradient(135deg,#000,transparent 75%)}
@media(prefers-reduced-motion:reduce){.dvp-sv-card{transition:none}.dvp-sv-card:hover{transform:none}}
.dvp-sv-img{padding:20px 16px 0;display:flex;align-items:center;justify-content:flex-start}
.dvp-sv-img{position:relative}
.dvp-sv-img img{position:relative;width:auto;height:76px;max-width:70%;object-fit:contain;display:block;filter:drop-shadow(0 5px 8px rgba(0,0,0,.2))}
.dvp-sv-img-ph .dvp-sv-ic{position:relative;width:64px;height:64px;border-radius:20px;background:linear-gradient(145deg,rgba(255,255,255,.34),rgba(255,255,255,.1));border:1px solid rgba(255,255,255,.35);box-shadow:0 8px 20px rgba(0,0,0,.18),inset 0 1px 0 rgba(255,255,255,.4);display:flex;align-items:center;justify-content:center}
.dvp-sv-img-ph svg{width:32px;height:32px;color:#fff}
.dvp-sv-img-ph svg *{stroke:#fff}
.dvp-sv-body{padding:12px 16px 18px;display:flex;flex-direction:column;gap:8px;flex:1}
.dvp-sv-body h4{margin:0;font-size:16px;font-weight:800;color:#fff;line-height:1.6}
.dvp-sv-desc{margin:0;font-size:12.5px;line-height:1.9;color:rgba(255,255,255,.92)}
.dvp-sv-feats{list-style:none;margin:0;padding:0;display:flex;flex-direction:column;gap:5px}
.dvp-sv-feats li{display:flex;gap:7px;align-items:flex-start;font-size:12.5px;line-height:1.7;color:#fff}
.dvp-sv-feats svg{width:16px;height:16px;flex-shrink:0;margin-top:2px;stroke:#fff;background:rgba(255,255,255,.22);border-radius:50%;padding:3px;box-sizing:border-box}
.dvp-sv-price{font-size:18px;font-weight:800;color:#fff;margin-top:auto;padding:9px 12px;background:rgba(255,255,255,.14);border:1px solid rgba(255,255,255,.28);border-radius:13px;-webkit-backdrop-filter:blur(6px);backdrop-filter:blur(6px);text-shadow:0 1px 2px rgba(0,0,0,.15)}
.dvp-sv-price small{font-size:11.5px;color:rgba(255,255,255,.85);font-weight:600}
.dvp-sv-price .woocommerce-Price-amount,.dvp-sv-price bdi{color:#fff}
.dvp-sv-soon{margin:auto 0 0;font-size:12.5px;background:rgba(255,255,255,.16);border-radius:9px;padding:8px 10px;text-align:center}
.dvp-sv-st{font-size:12.5px;margin:0;color:#fff;background:rgba(255,255,255,.16);border-radius:8px;padding:5px 9px}
.dvp-sv-buy{display:flex;flex-direction:column;gap:9px;margin:0}
.dvp-sv-card .dvp-sv-f{color:rgba(255,255,255,.92)}
.dvp-sv-card .dvp-sv-f input{background:rgba(255,255,255,.95);color:#222;border-color:transparent}
.dvp-sv-btn{background:#fff;color:var(--c-lo);box-shadow:0 6px 14px rgba(0,0,0,.16);border:0;border-radius:10px;padding:10px 14px;font-family:inherit;font-weight:800;font-size:13.5px;cursor:pointer;transition:transform .15s}
.dvp-sv-btn:hover{transform:translateY(-1px)}
.dvp-sv-note{margin:0;font-size:11px;color:rgba(255,255,255,.85);line-height:1.7}
.dvp-sv-modal{position:fixed;inset:0;z-index:99999;background:rgba(15,20,30,.55);display:flex;align-items:center;justify-content:center;padding:16px}
.dvp-sv-modal[hidden]{display:none}
.dvp-sv-dlg{background:#fff;border-radius:16px;padding:22px;width:100%;max-width:560px;max-height:90vh;overflow:auto;position:relative}
.dvp-sv-dlg h3{margin:0 0 6px}
.dvp-sv-x{position:absolute;top:10px;left:12px;border:0;background:transparent;font-size:26px;line-height:1;cursor:pointer;color:var(--dvp-muted)}
html.dvp-sv-lock{overflow:hidden}
.dvp-sv-f{display:flex;flex-direction:column;gap:4px;font-size:12px;color:var(--dvp-muted);font-weight:700;min-width:0}
.dvp-sv-f input,.dvp-sv-f textarea{width:100%;box-sizing:border-box;border:1px solid var(--dvp-line);border-radius:9px;padding:9px 11px;font-family:inherit;font-size:13px;background:#fff;color:var(--dvp-text)}
.dvp-sv-f input:focus,.dvp-sv-f textarea:focus{outline:2px solid rgba(23,161,109,.35);border-color:var(--dvp-green)}
.dvp-sv-form{display:grid;grid-template-columns:1fr 1fr;gap:12px}.dvp-sv-wide{grid-column:1/-1}
.dvp-sv-pill{display:inline-block;border-radius:20px;padding:2px 11px;font-size:11.5px;font-weight:800;white-space:nowrap}
.dvp-sv-pill.g{background:#e6f6ee;color:#0f5132}.dvp-sv-pill.y{background:#fff4d6;color:#7a5600}.dvp-sv-pill.b{background:#e8efff;color:#1f4fb8}.dvp-sv-pill.r{background:#fdecec;color:#a52828}.dvp-sv-pill.x{background:#eceef3;color:#555a6e}
.dvp-sv-req{border:1px solid var(--dvp-line);border-radius:12px;padding:14px;margin-top:12px}
.dvp-sv-req-h{display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap}
.dvp-sv-req-m{font-size:12px;color:var(--dvp-muted);margin:4px 0}
.dvp-sv-req-d{font-size:13px;line-height:1.9;margin:6px 0}
.dvp-sv-quote{background:var(--dvp-bg);border:1px dashed var(--dvp-line);border-radius:10px;padding:10px 12px;margin:8px 0;font-size:13px}
.dvp-sv-quote.rej{border-color:#f0b9b9;color:#a52828}
.dvp-sv-deliv{background:#f0faf5;border:1px solid #bfe6d2;border-radius:10px;padding:12px;margin:8px 0;font-size:13px}
.dvp-sv-code{background:#1b212b;color:#e7e9ee;border-radius:9px;padding:12px;font-size:12px;overflow:auto;white-space:pre-wrap;word-break:break-all;margin:8px 0 0;text-align:left}
.dvp-sv-act{display:flex;gap:8px;flex-wrap:wrap;margin-top:10px}
.dvp-sv .ltr{unicode-bidi:plaintext}
@media(max-width:720px){
.dvp-sv-form{grid-template-columns:1fr}
.dvp-sv{padding-inline:14px;box-sizing:border-box}
.dvp-sv-top{flex-wrap:nowrap;align-items:flex-start;margin-bottom:12px}
.dvp-sv-top .dvp-hint{font-size:11.5px;line-height:1.7}
.dvp-sv-open{width:auto;flex-shrink:0;padding:6px 12px!important;font-size:12px!important;border-radius:9px!important;line-height:1.6;white-space:nowrap}
.dvp-sv-top h2{font-size:17px}
.dvp-sv-row{display:flex;gap:10px;overflow-x:auto;padding:4px 14px 16px;margin:0 -14px -8px;scroll-snap-type:x mandatory;scroll-padding-inline:14px}
.dvp-sv-card{flex:0 0 196px;max-width:196px;min-width:0;width:196px;border-radius:14px;scroll-snap-align:start}
.dvp-sv-card:hover{transform:none}
.dvp-sv-card>i.dvp-fx-ring,.dvp-sv-card>i.dvp-fx-dots{display:none}
.dvp-sv-img{padding:10px 12px 0}
.dvp-sv-img img{height:34px}
.dvp-sv-img-ph .dvp-sv-ic{width:36px;height:36px;border-radius:11px}
.dvp-sv-img-ph svg{width:19px;height:19px}
.dvp-sv-body{padding:6px 12px 12px;gap:6px}
.dvp-sv-body h4{font-size:13px;line-height:1.5}
.dvp-sv-desc{font-size:11px;line-height:1.6}
.dvp-sv-feats{gap:2px}.dvp-sv-feats li{font-size:11px;line-height:1.5;gap:5px}.dvp-sv-feats svg{width:13px;height:13px;padding:2px;margin-top:2px}
.dvp-sv-price{font-size:13.5px;padding:5px 9px;border-radius:10px}.dvp-sv-price small{font-size:10px}
.dvp-sv-btn{padding:7px 10px;font-size:12px;border-radius:9px}
.dvp-sv-note,.dvp-sv-st{font-size:10.5px}
.dvp-sv-rb{font-size:10px;padding:0 8px}
.dvp-sv-card .dvp-sv-f input{padding:8px 10px;font-size:13px}
.dvp-sv-gh{font-size:14px;margin-bottom:8px}.dvp-sv-sec{margin-bottom:16px}
.dvp-sv-dlg{padding:16px;border-radius:14px}
.dvp-sv-rules{font-size:12.5px;line-height:1.9;max-height:60vh}
.dvp-sv-table{min-width:0!important}.dvp-sv-table thead{display:none}
.dvp-sv-table,.dvp-sv-table tbody,.dvp-sv-table tr,.dvp-sv-table td{display:block;width:100%;box-sizing:border-box}
.dvp-sv-table tr{border:1px solid var(--dvp-line);border-radius:12px;padding:6px 12px;margin-bottom:10px;background:#fff}
.dvp-sv-table td{border:0!important;display:flex;justify-content:space-between;align-items:center;gap:12px;padding:5px 0!important;font-size:12.5px;text-align:left}
.dvp-sv-table td:last-child{justify-content:flex-start}
.dvp-sv-table td:last-child:before{margin-inline-end:auto}
.dvp-sv-table td small{font-size:11px}
.dvp-sv-table td:before{content:attr(data-l);color:var(--dvp-muted);font-weight:700;font-size:11.5px;flex-shrink:0}
}
html.dvp-dark-mode .dvp-sv-table tr,html.dvp-dark-mode .dvp-sv-dlg{background:#1b212b;border-color:#262c38}
html.dvp-dark-mode .dvp-sv-top h2,html.dvp-dark-mode .dvp-sv-gh,html.dvp-dark-mode .dvp-sv-dlg h3,html.dvp-dark-mode .dvp-sv-req-h strong{color:#eef1f6}
html.dvp-dark-mode .dvp-sv-f input,html.dvp-dark-mode .dvp-sv-f textarea{background:#161a22;border-color:#262c38;color:#e7e9ee}
html.dvp-dark-mode .dvp-sv-card .dvp-sv-f input{background:rgba(255,255,255,.95);color:#222;border-color:transparent}
html.dvp-dark-mode .dvp-sv-req{border-color:#262c38}
html.dvp-dark-mode .dvp-sv-quote{background:#161a22;border-color:#262c38}
html.dvp-dark-mode .dvp-sv-deliv{background:rgba(47,206,150,.1);border-color:rgba(47,206,150,.3)}
html.dvp-dark-mode .dvp-sv-pill.g{background:rgba(47,206,150,.15);color:#8ef0c4}
html.dvp-dark-mode .dvp-sv-pill.y{background:rgba(224,168,0,.16);color:#f3cf6b}
html.dvp-dark-mode .dvp-sv-pill.b{background:rgba(80,130,255,.18);color:#a9c2ff}
html.dvp-dark-mode .dvp-sv-pill.r{background:rgba(239,107,107,.16);color:#f0a5a5}
html.dvp-dark-mode .dvp-sv-pill.x{background:#232a35;color:#aab1c2}
html.dvp-dark-mode .dvp-sv-table td,html.dvp-dark-mode .dvp-sv-req-d{color:#e7e9ee}
</style>
		<?php
	}

	/* ------------------------------------------------------------------
	 * پنل مدیریت
	 * ---------------------------------------------------------------- */

	public static function admin_menu() {
		$pending = self::admin_badge();
		add_submenu_page( 'dastyar', 'خدمات و بسته‌های پیشنهادی', '🎁 خدمات و بسته‌ها' . ( $pending ? ' <span class="awaiting-mod">' . $pending . '</span>' : '' ), 'manage_woocommerce', 'dastyar-services', array( __CLASS__, 'admin_page' ) );
	}

	protected static function aurl( $args = array() ) {
		return admin_url( 'admin.php?' . http_build_query( array_merge( array( 'page' => 'dastyar-services' ), $args ) ) );
	}

	protected static function back( $args ) {
		wp_safe_redirect( self::aurl( $args ) );
		exit;
	}

	protected static function guard( $nonce ) {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'دسترسی غیرمجاز' );
		}
		check_admin_referer( $nonce );
	}

	public static function a_save() {
		self::guard( 'dastyar_svc_save' );
		$all  = self::all();
		$orig = sanitize_key( wp_unslash( $_POST['orig_key'] ?? '' ) );
		$key  = $orig ?: sanitize_key( wp_unslash( $_POST['key'] ?? '' ) );
		$label = sanitize_text_field( wp_unslash( $_POST['label'] ?? '' ) );
		if ( '' === $key ) {
			$key = sanitize_title( $label ) ?: 'svc' . wp_rand( 100, 999 );
		}
		if ( '' === $label ) {
			self::back( array( 'tab' => 'services', 'err' => 'نام خدمت الزامی است.' ) );
		}
		$model = sanitize_key( wp_unslash( $_POST['model'] ?? 'once' ) );
		$feat  = array_values( array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', (string) wp_unslash( $_POST['features'] ?? '' ) ) ) ) );
		$all[ $key ] = array(
			'group'      => isset( self::groups()[ $_POST['group'] ?? '' ] ) ? sanitize_key( $_POST['group'] ) : 'support',
			'label'      => $label,
			'icon'       => in_array( $_POST['icon'] ?? '', self::icons(), true ) ? sanitize_key( $_POST['icon'] ) : 'star',
			'image'      => esc_url_raw( wp_unslash( $_POST['image'] ?? '' ) ),
			'feature'    => in_array( ( $_POST['feature'] ?? '' ), array( 'chat', 'phone' ), true ) ? sanitize_key( $_POST['feature'] ) : '',
			'support_phone' => preg_replace( '/[^0-9+]/', '', strtr( (string) wp_unslash( $_POST['support_phone'] ?? '' ), array( '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9' ) ) ),
			'agents'     => self::parse_agents( (string) wp_unslash( $_POST['agents'] ?? '' ) ),
			'color'      => preg_match( '/^#[0-9a-fA-F]{6}$/', (string) ( $_POST['color'] ?? '' ) ) ? $_POST['color'] : '#17a16d',
			'model'      => isset( self::models()[ $model ] ) ? $model : 'once',
			'price'      => max( 0, (float) ( $_POST['price'] ?? 0 ) ),
			'days'       => max( 1, (int) ( $_POST['days'] ?? 30 ) ),
			'unit'       => sanitize_text_field( wp_unslash( $_POST['unit'] ?? '' ) ),
			'needs_site' => ! empty( $_POST['needs_site'] ) ? 'yes' : 'no',
			'features'   => array_map( 'sanitize_text_field', $feat ),
			'desc'       => sanitize_textarea_field( wp_unslash( $_POST['desc'] ?? '' ) ),
			'rules'      => sanitize_textarea_field( wp_unslash( $_POST['rules'] ?? '' ) ),
			'enabled'    => ! empty( $_POST['enabled'] ) ? 'yes' : 'no',
			'sort'       => (int) ( $_POST['sort'] ?? 100 ),
			'room'         => ! empty( $_POST['room'] ) ? 'yes' : 'no',
			'owner_name'   => sanitize_text_field( wp_unslash( $_POST['owner_name'] ?? '' ) ),
			'owner_title'  => sanitize_text_field( wp_unslash( $_POST['owner_title'] ?? '' ) ),
			'owner_photo'  => esc_url_raw( wp_unslash( $_POST['owner_photo'] ?? '' ) ),
			'owner_mobile' => preg_replace( '/[^0-9+,،; ]/u', '', strtr( (string) wp_unslash( $_POST['owner_mobile'] ?? '' ), array( '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9' ) ) ),
		);
		self::save_all( $all );
		self::back( array( 'tab' => 'services', 'ok' => 'خدمت ذخیره شد.' ) );
	}

	public static function a_delete() {
		self::guard( 'dastyar_svc_delete' );
		$all = self::all();
		unset( $all[ sanitize_key( wp_unslash( $_GET['key'] ?? '' ) ) ] );
		self::save_all( $all );
		self::back( array( 'tab' => 'services', 'ok' => 'خدمت حذف شد (سفارش‌های قبلی حفظ می‌شوند).' ) );
	}

	/** اعطای دستی بسته به فروشنده توسط مرکز (بدون پرداخت): سفارش صفر تومانی ساخته و فوراً فعال می‌شود */
	public static function a_vsearch() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( 'forbidden', 403 );
		}
		check_ajax_referer( 'dastyar_svc_vsearch', 'n' );
		$q   = trim( sanitize_text_field( wp_unslash( $_POST['q'] ?? '' ) ) );
		$ids = array();
		$base = array( 'role' => 'dastyar_vendor', 'number' => 15, 'fields' => 'ids', 'orderby' => 'display_name' );
		if ( '' === $q ) {
			$ids = get_users( $base );
		} else {
			$ids = get_users( array_merge( $base, array( 'search' => '*' . $q . '*', 'search_columns' => array( 'user_login', 'user_email', 'display_name', 'user_nicename' ) ) ) );
			$by_meta = get_users( array_merge( $base, array( 'meta_query' => array( array( 'key' => '_dastyar_shop_name', 'value' => $q, 'compare' => 'LIKE' ) ) ) ) );
			$ids = array_slice( array_values( array_unique( array_merge( $ids, $by_meta ) ) ), 0, 15 );
		}
		$out = array();
		foreach ( $ids as $id ) {
			$u = get_userdata( (int) $id );
			if ( $u ) {
				$out[] = array( 'id' => (int) $id, 'name' => self::vendor_name( (int) $id ), 'sub' => $u->user_login . ' — ' . $u->user_email );
			}
		}
		wp_send_json_success( $out );
	}

	public static function a_grant() {
		self::guard( 'dastyar_svc_grant' );
		$u = get_userdata( (int) ( $_POST['vendor_id'] ?? 0 ) );
		if ( ! $u ) {
			self::back( array( 'tab' => 'grant', 'err' => 'ابتدا فروشنده را از فهرست جستجو انتخاب کنید.' ) );
		}
		$keys = array_keys( (array) ( $_POST['svc'] ?? array() ) );
		$keys = array_values( array_filter( array_map( 'sanitize_key', $keys ), function ( $k ) {
			return (bool) self::get( $k );
		} ) );
		if ( ! $keys ) {
			self::back( array( 'tab' => 'grant', 'err' => 'حداقل یک بسته را تیک بزنید.' ) );
		}
		$note  = sanitize_textarea_field( wp_unslash( $_POST['note'] ?? '' ) );
		$site0 = self::clean_site( (string) wp_unslash( $_POST['site'] ?? '' ) );
		$done  = array();
		$errs  = array();
		foreach ( $keys as $key ) {
			$svc  = self::get( $key );
			$site = $site0;
			if ( '' === $site && 'yes' === $svc['needs_site'] ) {
				$site = (string) Dastyar::instance()->vendors->site_url( $u->ID );
			}
			if ( '' === $site && 'yes' === $svc['needs_site'] ) {
				$errs[] = $svc['label'] . ' (سایت فروشنده مشخص نیست)';
				continue;
			}
			$days  = max( 1, min( 3650, (int) ( $_POST['days'][ $key ] ?? $svc['days'] ) ) );
			$qty   = 'quantity' === $svc['model'] ? max( 1, min( 9999, (int) ( $_POST['qty'][ $key ] ?? 1 ) ) ) : 1;
			$label = $svc['label'];
			if ( 'subscription' === $svc['model'] ) {
				$label .= ' — اشتراک ' . Dastyar_Jalali::num( $days ) . ' روزه';
			} elseif ( 'quantity' === $svc['model'] ) {
				$label .= ' — ' . Dastyar_Jalali::num( $qty ) . ' ' . ( $svc['unit'] ?: 'عدد' );
			}
			$order = self::create_order( $u->ID, $label . ' (اعطای دستی)', 0, $qty, array(
				'_dastyar_svc_kind'    => 'service',
				'_dastyar_svc'         => $key,
				'_dastyar_svc_label'   => $svc['label'],
				'_dastyar_svc_model'   => $svc['model'],
				'_dastyar_svc_days'    => $days,
				'_dastyar_svc_qty'     => $qty,
				'_dastyar_svc_site'    => $site,
				'_dastyar_svc_granted' => get_current_user_id(),
				'_dastyar_svc_note'    => $note,
				'_dastyar_svc_exec'    => 'awaiting_payment',
			) );
			if ( is_wp_error( $order ) ) {
				$errs[] = $svc['label'] . ' (' . $order->get_error_message() . ')';
				continue;
			}
			$order->update_status( 'processing', 'اعطای دستی توسط مدیر مرکز.' );
			$exp    = (int) $order->get_meta( '_dastyar_svc_expires' );
			$done[] = $label . ( $exp ? ' (تا ' . Dastyar_Jalali::dt( $exp, 'Y/m/d' ) . ')' : '' );
		}
		if ( $done ) {
			self::mail_vendor( $u->ID, 'بسته‌ای برای شما فعال شد', "بسته‌های زیر توسط تیم دستیار شاپ برای شما فعال شد:\n- " . implode( "\n- ", $done ) . ( '' !== $note ? "\n\n" . $note : '' ) );
		}
		$args = array( 'tab' => 'grant' );
		if ( $done ) {
			$args['ok'] = 'برای «' . self::vendor_name( $u->ID ) . '» فعال شد: ' . implode( '، ', $done ) . '.';
		}
		if ( $errs ) {
			$args['err'] = 'انجام نشد: ' . implode( '، ', $errs );
		}
		self::back( $args );
	}

	public static function a_order() {
		delete_transient( 'dastyar_svc_admin_badge' );
		self::guard( 'dastyar_svc_order' );
		$o = wc_get_order( (int) ( $_POST['order_id'] ?? 0 ) );
		if ( self::is_svc_order( $o ) ) {
			$exec = sanitize_key( wp_unslash( $_POST['exec'] ?? '' ) );
			if ( isset( self::exec_labels()[ $exec ] ) && $o->get_meta( '_dastyar_svc_paid' ) ) {
				$o->update_meta_data( '_dastyar_svc_exec', $exec );
			}
			$o->update_meta_data( '_dastyar_svc_admin_note', sanitize_textarea_field( wp_unslash( $_POST['note'] ?? '' ) ) );
			$adj = (int) ( $_POST['adj_days'] ?? 0 );
			if ( 0 !== $adj && 'subscription' === $o->get_meta( '_dastyar_svc_model' ) && $o->get_meta( '_dastyar_svc_paid' ) ) {
				$base = (int) $o->get_meta( '_dastyar_svc_expires' ) ?: time();
				$o->update_meta_data( '_dastyar_svc_expires', $base + $adj * DAY_IN_SECONDS );
			}
			if ( ( ! empty( $_POST['revoke'] ) || 'cancelled' === $exec ) && $o->get_meta( '_dastyar_svc_paid' ) ) {
				if ( 'subscription' === $o->get_meta( '_dastyar_svc_model' ) ) {
					$o->update_meta_data( '_dastyar_svc_expires', time() - 1 );
				} elseif ( 'quantity' === $o->get_meta( '_dastyar_svc_model' ) ) {
					$o->update_meta_data( '_dastyar_svc_used', (int) $o->get_meta( '_dastyar_svc_qty' ) );
				}
				$o->update_meta_data( '_dastyar_svc_exec', 'cancelled' );
				$exec = 'cancelled';
			}
			if ( isset( $_POST['used'] ) ) {
				$o->update_meta_data( '_dastyar_svc_used', max( 0, (int) $_POST['used'] ) );
			}
			$o->save();
			if ( 'done' === ( $exec ?? '' ) && 'completed' !== $o->get_status() && $o->get_meta( '_dastyar_svc_paid' ) ) {
				$o->update_status( 'completed', 'خدمت توسط مرکز تکمیل شد.' );
			}
		}
		self::back( array( 'tab' => 'orders', 'ok' => 'ذخیره شد.' ) );
	}

	public static function a_req() {
		delete_transient( 'dastyar_svc_admin_badge' );
		self::guard( 'dastyar_svc_req' );
		$rid = (int) ( $_POST['rid'] ?? 0 );
		$p   = get_post( $rid );
		if ( ! $p || self::CPT !== $p->post_type ) {
			self::back( array( 'tab' => 'requests' ) );
		}
		$act = sanitize_key( wp_unslash( $_POST['act'] ?? '' ) );
		$uid = (int) get_post_meta( $rid, '_vendor', true );
		$st  = (string) get_post_meta( $rid, '_st', true );
		$ok  = '';
		if ( 'quote' === $act && in_array( $st, array( 'submitted', 'quoted' ), true ) ) {
			$price = (float) ( $_POST['price'] ?? 0 );
			if ( $price <= 0 ) {
				self::back( array( 'tab' => 'requests', 'req' => $rid, 'err' => 'قیمت معتبر وارد کنید.' ) );
			}
			update_post_meta( $rid, '_price', $price );
			update_post_meta( $rid, '_qnote', sanitize_textarea_field( wp_unslash( $_POST['note'] ?? '' ) ) );
			update_post_meta( $rid, '_st', 'quoted' );
			self::log( $rid, 'قیمت‌گذاری و برای فروشنده ارسال شد.' );
			self::mail_vendor( $uid, 'قیمت درخواست آپشن شما آماده است', sprintf( "درخواست «%s» بررسی و قیمت‌گذاری شد. برای تأیید و پرداخت وارد پنل فروشنده ← بسته‌های پیشنهادی ← درخواست آپشن جدید شوید.", $p->post_title ) );
			$ok = 'قیمت برای فروشنده ارسال شد.';
		} elseif ( 'reject' === $act && in_array( $st, array( 'submitted', 'quoted' ), true ) ) {
			update_post_meta( $rid, '_qnote', sanitize_textarea_field( wp_unslash( $_POST['note'] ?? '' ) ) );
			update_post_meta( $rid, '_st', 'rejected' );
			self::log( $rid, 'رد شد.' );
			self::mail_vendor( $uid, 'درخواست آپشن شما رد شد', sprintf( "درخواست «%s» در این مرحله امکان‌پذیر نبود. دلیل: %s", $p->post_title, (string) get_post_meta( $rid, '_qnote', true ) ) );
			$ok = 'درخواست رد شد.';
		} elseif ( 'deliver' === $act && in_array( $st, array( 'paid', 'delivered' ), true ) ) {
			update_post_meta( $rid, '_dnote', sanitize_textarea_field( wp_unslash( $_POST['dnote'] ?? '' ) ) );
			update_post_meta( $rid, '_durl', esc_url_raw( wp_unslash( $_POST['durl'] ?? '' ) ) );
			update_post_meta( $rid, '_dcode', (string) wp_unslash( $_POST['dcode'] ?? '' ) );
			update_post_meta( $rid, '_st', 'delivered' );
			self::log( $rid, 'آپشن تحویل داده شد.' );
			$oid = (int) get_post_meta( $rid, '_order', true );
			if ( $oid && ( $o = wc_get_order( $oid ) ) ) {
				$o->update_meta_data( '_dastyar_svc_exec', 'done' );
				$o->save();
				if ( 'completed' !== $o->get_status() ) {
					$o->update_status( 'completed', 'آپشن سفارشی تحویل داده شد.' );
				}
			}
			self::mail_vendor( $uid, 'آپشن شما تحویل داده شد', sprintf( "آپشن «%s» آماده است. جزئیات و فایل در پنل فروشنده ← بسته‌های پیشنهادی ← درخواست آپشن جدید.", $p->post_title ) );
			$ok = 'تحویل ثبت شد و فروشنده مطلع شد.';
		}
		self::back( array( 'tab' => 'requests', 'req' => $rid, 'ok' => $ok ) );
	}

	public static function admin_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'دسترسی غیرمجاز' );
		}
		$tab = sanitize_key( wp_unslash( $_GET['tab'] ?? 'services' ) ); // phpcs:ignore
		wp_enqueue_media();
		echo '<div class="wrap" dir="rtl"><h1>🎁 خدمات و بسته‌های پیشنهادی</h1>';
		if ( ! empty( $_GET['ok'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( wp_unslash( $_GET['ok'] ) ) . '</p></div>'; // phpcs:ignore
		}
		if ( ! empty( $_GET['err'] ) ) {
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( wp_unslash( $_GET['err'] ) ) . '</p></div>'; // phpcs:ignore
		}
		echo '<h2 class="nav-tab-wrapper">';
		foreach ( array( 'services' => 'خدمات و قیمت‌ها', 'orders' => 'سفارش‌های خدمات', 'grant' => 'اعطای دستی بسته', 'requests' => 'درخواست‌های آپشن' ) as $k => $l ) {
			printf( '<a class="nav-tab%s" href="%s">%s</a>', $k === $tab ? ' nav-tab-active' : '', esc_url( self::aurl( array( 'tab' => $k ) ) ), esc_html( $l ) );
		}
		echo '</h2>';
		if ( 'grant' === $tab ) {
			self::admin_grant();
		} elseif ( 'orders' === $tab ) {
			self::admin_orders();
		} elseif ( 'requests' === $tab ) {
			self::admin_requests();
		} else {
			self::admin_services();
		}
		echo '</div>';
	}

	protected static function admin_services() {
		$all  = self::all();
		$edit = sanitize_key( wp_unslash( $_GET['edit'] ?? '' ) ); // phpcs:ignore
		$cur  = $edit && isset( $all[ $edit ] ) ? $all[ $edit ] : null;
		foreach ( $all as $wk => $ws ) { // v1.26.1 — هشدار پیکربندی ناقص حباب‌های پشتیبانی
			$lab = (string) $ws['label'];
			if ( '' === (string) ( $ws['feature'] ?? '' ) && ( false !== mb_strpos( $lab, 'تلفن' ) || false !== mb_strpos( $lab, 'چت' ) ) ) {
				printf( '<div class="notice notice-warning inline"><p>بستهٔ «%s» «قابلیت ویژه» ندارد؛ بدون آن حباب %s روی سایت فروشنده‌هایی که آن را خریده‌اند نمایش داده نمی‌شود. <a href="%s">ویرایش</a></p></div>', esc_html( $lab ), false !== mb_strpos( $lab, 'تلفن' ) ? 'تماس تلفنی' : 'چت', esc_url( self::aurl( array( 'tab' => 'services', 'edit' => $wk ) ) ) );
			} elseif ( 'phone' === ( $ws['feature'] ?? '' ) && '' === trim( (string) ( $ws['support_phone'] ?? '' ) ) ) {
				printf( '<div class="notice notice-warning inline"><p>بستهٔ «%s» «شمارهٔ پشتیبان تلفنی» ندارد؛ تا وارد نشود حباب تماس نمایش داده نمی‌شود. <a href="%s">ویرایش</a></p></div>', esc_html( $lab ), esc_url( self::aurl( array( 'tab' => 'services', 'edit' => $wk ) ) ) );
			}
		}
		echo '<p class="description">قیمت صفر یعنی «رایگان»؛ فروشنده بدون پرداخت و بلافاصله آن را فعال می‌کند. تمدید اشتراک‌ها دستی و توسط فروشنده است.</p>';
		echo '<table class="widefat striped" style="max-width:1100px"><thead><tr><th>خدمت</th><th>بخش</th><th>مدل پرداخت</th><th>قیمت</th><th>وضعیت</th><th></th></tr></thead><tbody>';
		foreach ( $all as $k => $s ) {
			$m = self::models()[ $s['model'] ] ?? $s['model'];
			if ( 'subscription' === $s['model'] ) {
				$m .= ' — ' . (int) $s['days'] . ' روز';
			} elseif ( 'quantity' === $s['model'] ) {
				$m .= ' — واحد: ' . ( $s['unit'] ?: 'عدد' );
			}
			printf(
				'<tr><td><strong>%s</strong></td><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td><a class="button button-small" href="%s">ویرایش</a> <a class="button button-small" style="color:#b91c1c" onclick="return confirm(\'حذف شود؟\')" href="%s">حذف</a></td></tr>',
				esc_html( $s['label'] ), esc_html( self::groups()[ $s['group'] ] ?? '' ), esc_html( $m ),
				(float) $s['price'] > 0 ? wp_kses_post( wc_price( (float) $s['price'] ) ) : '<strong style="color:#12875c">رایگان</strong>',
				'yes' === $s['enabled'] ? '✔ فعال' : '⏸ غیرفعال',
				esc_url( self::aurl( array( 'tab' => 'services', 'edit' => $k ) ) ),
				esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=dastyar_svc_delete&key=' . rawurlencode( $k ) ), 'dastyar_svc_delete' ) )
			);
		}
		echo '</tbody></table>';

		$d = $cur ?: array( 'group' => 'support', 'label' => '', 'icon' => 'star', 'image' => '', 'color' => '#17a16d', 'model' => 'subscription', 'price' => 0, 'days' => 30, 'unit' => '', 'needs_site' => 'no', 'features' => array(), 'desc' => '', 'enabled' => 'yes', 'sort' => 100 );
		echo '<div style="background:#fff;border:1px solid #dcdcde;border-radius:10px;padding:16px;max-width:1100px;margin-top:18px"><h2 style="margin-top:0">' . ( $cur ? 'ویرایش: ' . esc_html( $cur['label'] ) : '➕ افزودن خدمت جدید' ) . '</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'dastyar_svc_save' );
		echo '<input type="hidden" name="action" value="dastyar_svc_save"><input type="hidden" name="orig_key" value="' . esc_attr( $cur ? $edit : '' ) . '">';
		echo '<table class="form-table"><tbody>';
		printf( '<tr><th>نام خدمت</th><td><input type="text" name="label" class="regular-text" value="%s" required></td></tr>', esc_attr( $d['label'] ) );
		echo '<tr><th>بخش</th><td><select name="group">';
		foreach ( self::groups() as $g => $gl ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $g ), selected( $d['group'], $g, false ), esc_html( $gl ) );
		}
		echo '</select></td></tr><tr><th>مدل پرداخت</th><td><select name="model">';
		foreach ( self::models() as $m => $ml ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $m ), selected( $d['model'], $m, false ), esc_html( $ml ) );
		}
		echo '</select></td></tr>';
		printf( '<tr><th>قیمت (تومان)</th><td><input type="number" min="0" step="1" name="price" value="%s" style="width:160px;direction:ltr"> <span class="description">اشتراکی: قیمت هر دوره · بر اساس تعداد: قیمت هر واحد · یک‌باره: قیمت کل</span></td></tr>', esc_attr( $d['price'] ) );
		printf( '<tr><th>مدت اشتراک (روز)</th><td><input type="number" min="1" name="days" value="%d" style="width:100px;direction:ltr"> <span class="description">فقط مدل اشتراکی (چت زنده: ۳۰ روز)</span></td></tr>', (int) $d['days'] );
		printf( '<tr><th>واحد شمارش</th><td><input type="text" name="unit" value="%s" placeholder="جلسه / ساعت" style="width:140px"> <span class="description">فقط مدل «بر اساس تعداد»</span></td></tr>', esc_attr( $d['unit'] ) );
		printf( '<tr><th>نیاز به آدرس سایت</th><td><label><input type="checkbox" name="needs_site" value="1"%s> فروشنده هنگام خرید سایتش را وارد کند (خدمت فقط برای همان سایت)</label></td></tr>', checked( $d['needs_site'], 'yes', false ) );
		printf( '<tr><th>توضیح کوتاه</th><td><textarea name="desc" rows="2" class="large-text">%s</textarea></td></tr>', esc_textarea( $d['desc'] ) );
		printf( '<tr><th>موارد ارائه‌شده در بسته</th><td><textarea name="features" rows="5" class="large-text" placeholder="هر خط یک مورد…">%s</textarea><p class="description">دستی وارد کنید؛ هر خط یک مورد و به‌صورت تیک‌دار روی کارت نمایش داده می‌شود.</p></td></tr>', esc_textarea( implode( "\n", (array) $d['features'] ) ) );
		printf( '<tr><th>قوانین و آموزش بسته</th><td><textarea name="rules" rows="7" class="large-text" placeholder="قوانین استفاده، محدودیت‌ها، نحوه تمدید و لغو، آموزش‌های لازم… (هر خط یک بند)">%s</textarea><p class="description">کنار کارت بسته (در پنل فروشنده مرکز و افزونه فروشنده) آیکن «قوانین» نمایش داده می‌شود و این متن در پاپ‌آپ باز می‌شود. خالی = آیکن نمایش داده نمی‌شود.</p></td></tr>', esc_textarea( $d['rules'] ?? '' ) );
		$agent_logins = array();
		foreach ( (array) ( $d['agents'] ?? array() ) as $aid ) {
			$au = get_userdata( (int) $aid );
			if ( $au ) {
				$agent_logins[] = $au->user_login;
			}
		}
		echo '<tr><th>قابلیت ویژه (حباب روی سایت فروشنده)</th><td><select name="feature">';
		foreach ( array( '' => 'بدون قابلیت ویژه', 'chat' => 'چت آنلاین (حباب گفتگو روی سایت فروشنده)', 'phone' => 'تماس تلفنی (حباب تماس روی سایت فروشنده)' ) as $fv => $fl ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $fv ), selected( $d['feature'] ?? '', $fv, false ), esc_html( $fl ) );
		}
		echo '</select><p class="description">با فعال بودن این بسته، حباب در سایت فروشنده نمایش داده می‌شود و با پایان اعتبار خودکار حذف می‌شود. اگر هر دو بسته (چت و تلفن) فعال باشند، یک حباب چت با آیکن تماس نمایش داده می‌شود.</p></td></tr>';
		printf( '<tr><th>شماره پشتیبان تلفنی</th><td><input type="text" name="support_phone" value="%s" dir="ltr" class="regular-text" placeholder="02112345678 یا 09123456789"> <span class="description">فقط برای قابلیت «تماس تلفنی»؛ همین شماره روی سایت فروشنده نمایش داده می‌شود.</span></td></tr>', esc_attr( $d['support_phone'] ?? '' ) );
		printf( '<tr><th>اکانت‌های پشتیبان چت</th><td><input type="text" name="agents" value="%s" dir="ltr" class="large-text" placeholder="نام‌کاربری یا ایمیل، با ویرگول جدا کنید"> <p class="description">کاربران وردپرسی که می‌توانند گفتگوهای این بسته را در «💬 چت زنده پشتیبانی» ببینند و پاسخ دهند. مدیران فروشگاه همیشه دسترسی دارند.</p></td></tr>', esc_attr( implode( ', ', $agent_logins ) ) );
		printf( '<tr><th>آیکن PNG بسته</th><td><input type="url" name="image" id="svImg" value="%s" class="regular-text" dir="ltr" placeholder="https://…"> <button type="button" class="button" id="svImgPick">انتخاب PNG از کتابخانه</button><p class="description">یک آیکن PNG (ترجیحاً با پس‌زمینه شفاف، حدود ۲۵۶×۲۵۶) بالای کارت نمایش داده می‌شود و کش نمی‌آید یا بریده نمی‌شود. خالی = آیکن پیش‌فرض.</p></td></tr>', esc_attr( $d['image'] ?? '' ) );
		echo '<tr><th>رنگ کارت و آیکن</th><td><select name="icon">';
		foreach ( self::icons() as $ic ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $ic ), selected( $d['icon'], $ic, false ), esc_html( $ic ) );
		}
		printf( '</select> <input type="color" name="color" value="%s"> &nbsp; ترتیب: <input type="number" name="sort" value="%d" style="width:80px"></td></tr>', esc_attr( $d['color'] ), (int) $d['sort'] );
		printf( '<tr><th>وضعیت</th><td><label><input type="checkbox" name="enabled" value="1"%s> فعال (به فروشنده‌ها نمایش داده شود)</label></td></tr>', checked( $d['enabled'], 'yes', false ) );
		echo '<tr><th colspan="2"><h3 style="margin:14px 0 0">اتاق بسته و مسئول مستقیم</h3></th></tr>';
		printf( '<tr><th>اتاق بسته</th><td><label><input type="checkbox" name="room" value="1"%s> برای خریداران این بسته «اتاق بسته» (پیام به مسئول + صندوق ایده‌ها) فعال باشد</label></td></tr>', checked( $d['room'] ?? 'yes', 'yes', false ) );
		printf( '<tr><th>نام مسئول بسته</th><td><input type="text" name="owner_name" class="regular-text" value="%s"> <input type="text" name="owner_title" value="%s" placeholder="سمت؛ مثلاً مدیر محصول" class="regular-text"></td></tr>', esc_attr( $d['owner_name'] ?? '' ), esc_attr( $d['owner_title'] ?? '' ) );
		printf( '<tr><th>موبایل مسئول</th><td><input type="text" name="owner_mobile" dir="ltr" class="regular-text" value="%s" placeholder="09123456789"> <span class="description">پیامک پیام‌های جدید اتاق این بسته به این شماره می‌رود (چند شماره با ویرگول). خالی = شمارهٔ دپارتمان تیکت.</span></td></tr>', esc_attr( $d['owner_mobile'] ?? '' ) );
		printf( '<tr><th>عکس مسئول</th><td><input type="url" name="owner_photo" id="svOwnerImg" value="%s" class="regular-text" dir="ltr" placeholder="https://…"> <button type="button" class="button" id="svOwnerPick">انتخاب از کتابخانه</button></td></tr>', esc_attr( $d['owner_photo'] ?? '' ) );
		echo '</tbody></table>';
		submit_button( $cur ? 'ذخیره تغییرات' : 'افزودن خدمت' );
		echo '<script>jQuery(function($){$("#svOwnerPick").on("click",function(e){e.preventDefault();var f=wp.media({title:"عکس مسئول بسته",library:{type:"image"},multiple:false});f.on("select",function(){$("#svOwnerImg").val(f.state().get("selection").first().toJSON().url)});f.open()})});</script>';
		echo '<script>jQuery(function($){$("#svImgPick").on("click",function(e){e.preventDefault();var f=wp.media({title:"آیکن PNG بسته",library:{type:"image"},multiple:false});f.on("select",function(){$("#svImg").val(f.state().get("selection").first().toJSON().url)});f.open()})});</script>';
		echo '</form></div>';
	}

	protected static function admin_grant() {
		$all   = self::all();
		$nonce = wp_create_nonce( 'dastyar_svc_vsearch' );
		echo '<p class="description" style="max-width:900px">فعال‌کردن دستی یک یا چند بسته برای فروشنده، بدون پرداخت (مثلاً هدیه، جبران، یا تمدید به‌درخواست). یک سفارش صفرتومانی برای هر بسته ثبت می‌شود تا در «سفارش‌های خدمات» و «خریدهای من» فروشنده دیده شود. اگر فروشنده همان بسته را فعال دارد، مدت جدید به انتهای اعتبار فعلی اضافه می‌شود.</p>';
		echo '<style>.dg-res{background:#fff;border:1px solid #dcdcde;border-radius:8px;max-height:220px;overflow:auto;margin-top:4px;max-width:420px}.dg-res button{display:block;width:100%;text-align:right;background:none;border:0;border-bottom:1px solid #f0f0f1;padding:8px 12px;cursor:pointer;font:inherit}.dg-res button:hover{background:#f0f6fc}.dg-res small{display:block;color:#787c82;direction:ltr;text-align:right}.dg-chip{display:inline-flex;align-items:center;gap:8px;background:#e6f6ee;color:#0f5132;border-radius:99px;padding:4px 12px;font-weight:700;margin-top:6px}.dg-chip a{text-decoration:none;color:#a52828;cursor:pointer}.dg-svcs{display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:10px}.dg-s{border:1px solid #dcdcde;border-radius:10px;padding:10px 12px;background:#fff}.dg-s.on{border-color:#17a16d;background:#f0faf5}.dg-s label.t{display:flex;gap:8px;align-items:center;font-weight:700}.dg-s .x{margin-top:8px;display:none;gap:8px;align-items:center;font-size:12.5px}.dg-s.on .x{display:flex}.dg-s .x input{width:90px;direction:ltr}</style>';
		echo '<div style="background:#fff;border:1px solid #dcdcde;border-radius:10px;padding:16px;max-width:980px;margin-top:12px"><form method="post" id="dgForm" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'dastyar_svc_grant' );
		echo '<input type="hidden" name="action" value="dastyar_svc_grant"><input type="hidden" name="vendor_id" id="dgVid" value="">';
		echo '<table class="form-table"><tbody>';
		echo '<tr><th>فروشنده</th><td><input type="search" id="dgQ" class="regular-text" autocomplete="off" placeholder="نام فروشگاه، نام، ایمیل یا نام‌کاربری را بنویسید…"><div id="dgRes" class="dg-res" hidden></div><div id="dgChip"></div></td></tr>';
		echo '<tr><th>بسته‌ها</th><td><div class="dg-svcs">';
		foreach ( $all as $k => $s ) {
			printf( '<div class="dg-s" data-k="%1$s"><label class="t"><input type="checkbox" name="svc[%1$s]" value="1"> %2$s <span class="description">(%3$s)</span></label>', esc_attr( $k ), esc_html( $s['label'] ), esc_html( self::models()[ $s['model'] ] ?? $s['model'] ) );
			if ( 'subscription' === $s['model'] ) {
				printf( '<div class="x">مدت (روز): <input type="number" min="1" max="3650" name="days[%s]" value="%d"></div>', esc_attr( $k ), (int) $s['days'] );
			} elseif ( 'quantity' === $s['model'] ) {
				printf( '<div class="x">تعداد %s: <input type="number" min="1" max="9999" name="qty[%s]" value="1"></div>', esc_html( $s['unit'] ), esc_attr( $k ) );
			}
			echo '</div>';
		}
		echo '</div></td></tr>';
		echo '<tr><th>آدرس سایت</th><td><input type="text" name="site" class="regular-text" dir="ltr" placeholder="خالی = سایت ثبت‌شده فروشنده"> <span class="description">فقط برای خدماتی که مخصوص یک سایت‌اند</span></td></tr>';
		echo '<tr><th>یادداشت</th><td><textarea name="note" rows="2" class="large-text" placeholder="اختیاری — در ایمیل فروشنده هم نوشته می‌شود"></textarea></td></tr>';
		echo '</tbody></table>';
		submit_button( 'فعال‌سازی برای فروشنده' );
		echo '</form></div>';
		?>
<script>
(function(){
var AJ=<?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>,N=<?php echo wp_json_encode( $nonce ); ?>;
var q=document.getElementById('dgQ'),res=document.getElementById('dgRes'),vid=document.getElementById('dgVid'),chip=document.getElementById('dgChip'),t;
function esc(s){var d=document.createElement('div');d.textContent=s==null?'':s;return d.innerHTML}
function search(){var f=new URLSearchParams();f.append('action','dastyar_svc_vsearch');f.append('n',N);f.append('q',q.value);
 fetch(AJ,{method:'POST',credentials:'same-origin',body:f}).then(function(r){return r.json()}).then(function(r){
  var a=(r&&r.data)||[];res.hidden=false;
  res.innerHTML=a.length?a.map(function(v){return '<button type="button" data-id="'+v.id+'" data-n="'+esc(v.name)+'">'+esc(v.name)+'<small>'+esc(v.sub)+'</small></button>'}).join(''):'<div style="padding:10px;color:#787c82">فروشنده‌ای پیدا نشد.</div>'})}
q.addEventListener('input',function(){clearTimeout(t);t=setTimeout(search,250)});
q.addEventListener('focus',search);
res.addEventListener('click',function(e){var b=e.target.closest('button[data-id]');if(!b)return;vid.value=b.getAttribute('data-id');chip.innerHTML='<span class="dg-chip">'+b.getAttribute('data-n')+' <a id="dgClr" title="حذف">×</a></span>';res.hidden=true;q.value='';q.style.display='none';
 document.getElementById('dgClr').onclick=function(){vid.value='';chip.innerHTML='';q.style.display=''}});
document.addEventListener('click',function(e){if(!e.target.closest('#dgRes')&&e.target!==q)res.hidden=true});
document.getElementById('dgForm').addEventListener('change',function(e){var c=e.target.closest('.dg-s input[type=checkbox]');if(c)c.closest('.dg-s').classList.toggle('on',c.checked)});
document.getElementById('dgForm').addEventListener('submit',function(e){if(!vid.value){e.preventDefault();alert('ابتدا فروشنده را از فهرست جستجو انتخاب کنید.')}else if(!document.querySelector('.dg-s input[type=checkbox]:checked')){e.preventDefault();alert('حداقل یک بسته را تیک بزنید.')}});
})();
</script>
		<?php
	}

	protected static function admin_orders() {
		$orders = wc_get_orders( array( 'limit' => 100, 'orderby' => 'date', 'order' => 'DESC', 'meta_query' => array( array( 'key' => '_dastyar_svc_kind', 'compare' => 'EXISTS' ) ) ) ); // phpcs:ignore
		if ( ! $orders ) {
			echo '<p>سفارشی ثبت نشده است.</p>';
			return;
		}
		echo '<table class="widefat striped" style="margin-top:12px"><thead><tr><th>سفارش</th><th>فروشنده</th><th>خدمت</th><th>سایت</th><th>مبلغ / پرداخت</th><th>اجرا / یادداشت برای فروشنده</th></tr></thead><tbody>';
		foreach ( $orders as $o ) {
			list( $st, , $exp ) = self::order_state( $o );
			$paid = (bool) $o->get_meta( '_dastyar_svc_paid' );
			$qty  = 'quantity' === $o->get_meta( '_dastyar_svc_model' );
			printf( '<tr><td><a href="%s">#%s</a><br><small>%s</small></td><td>%s</td><td>%s</td><td dir="ltr" style="text-align:left">%s</td><td>%s<br>%s</td><td>', esc_url( $o->get_edit_order_url() ), esc_html( $o->get_order_number() ), esc_html( Dastyar_Jalali::dt( $o->get_date_created(), 'Y/m/d' ) ), esc_html( self::vendor_name( (int) $o->get_customer_id() ) ), esc_html( (string) $o->get_meta( '_dastyar_svc_label' ) ), esc_html( (string) $o->get_meta( '_dastyar_svc_site' ) ?: '—' ), wp_kses_post( wc_price( (float) $o->get_total() ) ) . ( $o->get_meta( '_dastyar_svc_granted' ) ? ' <em style="color:#6d5fd6">(اعطای دستی)</em>' : '' ), $paid ? '✔ پرداخت‌شده' : '⏳ ' . esc_html( wc_get_order_status_name( $o->get_status() ) ) );
			if ( $paid ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:flex;gap:6px;flex-wrap:wrap;align-items:center">';
				wp_nonce_field( 'dastyar_svc_order' );
				printf( '<input type="hidden" name="action" value="dastyar_svc_order"><input type="hidden" name="order_id" value="%d"><select name="exec">', (int) $o->get_id() );
				$cur = (string) $o->get_meta( '_dastyar_svc_exec' );
				foreach ( self::exec_labels() as $k => $l ) {
					printf( '<option value="%s"%s>%s</option>', esc_attr( $k ), selected( $cur, $k, false ), esc_html( $l ) );
				}
				echo '</select>';
				if ( $qty ) {
					printf( ' مصرف‌شده: <input type="number" min="0" name="used" value="%d" style="width:70px"> از %d', (int) $o->get_meta( '_dastyar_svc_used' ), (int) $o->get_meta( '_dastyar_svc_qty' ) );
				}
				if ( 'subscription' === $o->get_meta( '_dastyar_svc_model' ) ) {
					echo ' افزودن/کسر روز: <input type="number" name="adj_days" value="0" style="width:70px;direction:ltr" title="عدد منفی = کسر">';
				}
				printf( '<input type="text" name="note" value="%s" placeholder="یادداشت برای فروشنده" style="min-width:200px"><button class="button button-small">ذخیره</button> <button class="button button-small" name="revoke" value="1" style="color:#b91c1c" onclick="return confirm(\'خدمت پایان یابد؟\')">پایان‌دادن</button></form>', esc_attr( (string) $o->get_meta( '_dastyar_svc_admin_note' ) ) );
				if ( $exp ) {
					echo '<small>انقضا: ' . esc_html( Dastyar_Jalali::dt( $exp, 'Y/m/d' ) ) . ' — ' . esc_html( $st ) . '</small>';
				}
			} else {
				echo '—';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	}

	protected static function admin_requests() {
		$rid = (int) ( $_GET['req'] ?? 0 ); // phpcs:ignore
		$labels = self::req_labels();
		if ( $rid && ( $p = get_post( $rid ) ) && self::CPT === $p->post_type ) {
			$uid = (int) get_post_meta( $rid, '_vendor', true );
			$st  = (string) get_post_meta( $rid, '_st', true );
			echo '<p><a href="' . esc_url( self::aurl( array( 'tab' => 'requests' ) ) ) . '">→ بازگشت به فهرست</a></p>';
			echo '<div style="background:#fff;border:1px solid #dcdcde;border-radius:10px;padding:16px;max-width:900px">';
			printf( '<h2 style="margin-top:0">%s <small style="color:#6b6e84">— %s</small></h2>', esc_html( $p->post_title ), esc_html( $labels[ $st ][0] ?? $st ) );
			printf( '<p>فروشنده: <strong>%s</strong> · سایت: <span dir="ltr">%s</span> · ثبت: %s</p>', esc_html( self::vendor_name( $uid ) ), esc_html( (string) get_post_meta( $rid, '_site', true ) ), esc_html( Dastyar_Jalali::dt( $p->post_date, 'Y/m/d' ) ) );
			printf( '<div style="background:#f6f7fa;border-radius:8px;padding:12px;line-height:1.9">%s</div>', nl2br( esc_html( $p->post_content ) ) );
			$f = function ( $act, $body ) use ( $rid ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-top:14px;padding-top:12px;border-top:1px solid #eee">';
				wp_nonce_field( 'dastyar_svc_req' );
				printf( '<input type="hidden" name="action" value="dastyar_svc_req"><input type="hidden" name="rid" value="%d"><input type="hidden" name="act" value="%s">', $rid, esc_attr( $act ) );
				echo $body; // phpcs:ignore
				echo '</form>';
			};
			if ( in_array( $st, array( 'submitted', 'quoted' ), true ) ) {
				$f( 'quote', '<h3>قیمت‌گذاری و ارسال برای فروشنده</h3><p><input type="number" min="1" name="price" required placeholder="قیمت (تومان)" value="' . esc_attr( (float) get_post_meta( $rid, '_price', true ) ?: '' ) . '" style="width:200px;direction:ltr"></p><p><textarea name="note" rows="3" class="large-text" placeholder="توضیح قیمت، زمان تحویل، دامنه کار…">' . esc_textarea( (string) get_post_meta( $rid, '_qnote', true ) ) . '</textarea></p><button class="button button-primary">ارسال قیمت</button>' );
				$f( 'reject', '<h3>رد درخواست</h3><p><textarea name="note" rows="2" class="large-text" placeholder="دلیل رد برای فروشنده"></textarea></p><button class="button" style="color:#b91c1c">رد درخواست</button>' );
			}
			if ( in_array( $st, array( 'paid', 'delivered' ), true ) ) {
				$f( 'deliver', '<h3>تحویل آپشن</h3><p><label>توضیح تحویل / راهنمای نصب<br><textarea name="dnote" rows="3" class="large-text">' . esc_textarea( (string) get_post_meta( $rid, '_dnote', true ) ) . '</textarea></label></p><p><label>لینک افزونه مستقل (zip) یا فایل<br><input type="url" name="durl" class="large-text" dir="ltr" value="' . esc_attr( (string) get_post_meta( $rid, '_durl', true ) ) . '"></label></p><p><label>کد اختصاصی (در صورت نیاز)<br><textarea name="dcode" rows="6" class="large-text" dir="ltr" style="font-family:monospace">' . esc_textarea( (string) get_post_meta( $rid, '_dcode', true ) ) . '</textarea></label></p><button class="button button-primary">ثبت تحویل و اطلاع به فروشنده</button>' );
			}
			echo '<h3 style="margin-top:20px">تاریخچه</h3><ul>';
			foreach ( array_reverse( (array) get_post_meta( $rid, '_log', true ) ) as $l ) {
				if ( is_array( $l ) ) {
					printf( '<li>%s — %s</li>', esc_html( Dastyar_Jalali::dt( (int) $l[0] ) ), esc_html( (string) $l[1] ) );
				}
			}
			echo '</ul></div>';
			return;
		}
		$reqs = get_posts( array( 'post_type' => self::CPT, 'post_status' => 'any', 'numberposts' => 100, 'orderby' => 'date', 'order' => 'DESC' ) );
		if ( ! $reqs ) {
			echo '<p>درخواستی ثبت نشده است.</p>';
			return;
		}
		echo '<table class="widefat striped" style="margin-top:12px;max-width:1100px"><thead><tr><th>عنوان</th><th>فروشنده</th><th>سایت</th><th>قیمت</th><th>وضعیت</th><th>تاریخ</th><th></th></tr></thead><tbody>';
		foreach ( $reqs as $r ) {
			$st = (string) get_post_meta( $r->ID, '_st', true );
			$pr = (float) get_post_meta( $r->ID, '_price', true );
			printf( '<tr><td><strong>%s</strong></td><td>%s</td><td dir="ltr" style="text-align:left">%s</td><td>%s</td><td>%s</td><td>%s</td><td><a class="button button-small" href="%s">بررسی</a></td></tr>', esc_html( $r->post_title ), esc_html( self::vendor_name( (int) get_post_meta( $r->ID, '_vendor', true ) ) ), esc_html( (string) get_post_meta( $r->ID, '_site', true ) ), $pr > 0 ? wp_kses_post( wc_price( $pr ) ) : '—', esc_html( $labels[ $st ][0] ?? $st ), esc_html( Dastyar_Jalali::dt( $r->post_date, 'Y/m/d' ) ), esc_url( self::aurl( array( 'tab' => 'requests', 'req' => $r->ID ) ) ) );
		}
		echo '</tbody></table>';
	}
}
