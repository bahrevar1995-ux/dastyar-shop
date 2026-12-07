<?php
/**
 * Plugin Name:       تامین‌کننده‌ها
 * Plugin URI:        https://dastyar.shop
 * Description:       مدیریت تامین‌کننده‌ها در سایت مرکز: تعیین تامین‌کننده و قیمت تامین برای هر محصول، ستون و فیلتر در لیست محصولات (از جمله فیلتر «محصولات بدون تامین‌کننده»)، شماره تماس و آدرس هر تامین‌کننده، تعیین دسته‌جمعی، و خروجی اکسل ماهانه استعلام قیمت (قابل چاپ A4). بخش تامین‌کننده فقط برای کاربران دارای دسترسی مدیریت فروشگاه نمایش داده می‌شود و برای فروشندگان مخفی است. از v2.0.0: «پنل تامین‌کننده» با ورود مستقل (نام کاربری/گذرواژه)، ثبت محصول با تأیید مرکز، قیمت‌گذاری فرمولی، سفارش‌ها (قبول=تحویل به پست / کد رهگیری=تکمیل)، گزارش مرجوعی از مرکز، مالی (کارت/شبا + واریزی‌ها)، نمودار فروش، کد کوتاه [dastyar_supplier_panel]. از v3.0.0: سفارش بدون قبول/رد مستقیم اجرا می‌شود؛ زیرسفارش مستقل برای هر تامین‌کننده؛ لغو فقط با دلیل و تأیید مرکز (وضعیت «معلق (درخواست لغو)» + اطلاع به فروشنده)؛ میزان فروش از قیمت تامین مهرشده؛ سود همگانی/تامین‌کننده/محصول؛ مدیریت، تعلیق و قطع همکاری؛ مالی با فریز و مهلت مرجوعی.
 * Version:           3.19.1
 * Author:            Dastyar
 * Text Domain:       dastyar-suppliers
 * Requires at least: 5.8
 * Requires PHP:      7.2
 * Requires Plugins:  woocommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'DSUPP_VERSION', '3.19.1' );
define( 'DSUPP_TAX', 'dsupp_supplier' );            // تاکسونومی تامین‌کننده روی محصول
define( 'DSUPP_META_COST', '_dastyar_cost' );       // قیمت تامین‌کننده — مشترک با فیلد «قیمت تامین‌کننده (دستیار)» (چرخ دوباره اختراع نشد)
define( 'DSUPP_META_TID', '_dsupp_supplier_id' );   // شناسه ترم تامین‌کننده (دنورمال برای نمایش سریع)
define( 'DSUPP_META_TNAME', '_dsupp_supplier_name' ); // نام تامین‌کننده (دنورمال برای ستون محصولات)
define( 'DSUPP_META_TSLUG', '_dsupp_supplier_slug' ); // نامک تامین‌کننده (برای لینک فیلتر)
define( 'DSUPP_META_BIRTH', '_dsupp_birth' );     // تاریخ تولد (شمسی) — متای ترم
define( 'DSUPP_META_PHONE', '_dsupp_phone' );       // شماره تماس تامین‌کننده (متای ترم)
define( 'DSUPP_META_ADDR', '_dsupp_addr' );         // آدرس تامین‌کننده (متای ترم)
define( 'DSUPP_NONE', '__none__' );                 // مقدار ویژه فیلتر «فقط محصولات بدون تامین‌کننده»
// v2.0.0 — پنل تامین‌کننده
define( 'DSUPP_META_USER', '_dsupp_username' );     // نام کاربری ورود پنل (متای ترم)
define( 'DSUPP_META_HASH', '_dsupp_passhash' );     // هش گذرواژه پنل (متای ترم — هرگز متن ساده نه)
define( 'DSUPP_META_CARD', '_dsupp_card' );         // شماره کارت تسویه (متای ترم)
define( 'DSUPP_META_SHEBA', '_dsupp_sheba' );       // شماره شبا (متای ترم)
define( 'DSUPP_META_FORMULA', '_dsupp_formula' );   // فرمول قیمت‌گذاری هر تامین‌کننده: array(type,value) type in percent|fixed|multiplier
// v2.1.0 — پیوند به کاربر وردپرس با نقش «تامین‌کننده»
define( 'DSUPP_META_UID', '_dsupp_user_id' );       // شناسه کاربر وردپرس پیوندشده به تامین‌کننده (متای ترم) — یوزرنیم/پسورد همان کاربر = ورود پنل
// v2.1.1 — خودترمیمی: پیوند دوطرفه (سمت کاربر هم ثبت می‌شود تا گم نشود)
define( 'DSUPP_UMETA_TID', '_dsupp_tid' );          // شناسه تامین‌کننده پیوندشده (متای کاربر)
define( 'DSUPP_META_SUBMITTED', '_dsupp_submitted' ); // نشان «ثبت‌شده از پنل تامین‌کننده» روی محصول
// v3.0.0 — زیرسفارش، لغو با تأیید مرکز، قیمت‌گذاری درصدی (قانون همگانی/تامین‌کننده/محصول)، مدیریت و قطع همکاری
define( 'DSUPP_META_MARKUP', '_dsupp_markup' );      // متای محصول: سود اختصاصی این محصول array(type,value) — اولویت اول
require_once __DIR__ . '/includes/class-dsupp-orders.php';
require_once __DIR__ . '/includes/class-dsupp-admin.php';
require_once __DIR__ . '/includes/class-dsupp-report.php'; // v3.13.0
require_once __DIR__ . '/includes/class-dsupp-signup.php';
require_once __DIR__ . '/includes/class-dsupp-otp.php';
require_once __DIR__ . '/includes/class-dsupp-inbox.php';
require_once __DIR__ . '/includes/class-dsupp-tk.php';
require_once __DIR__ . '/includes/class-dsupp-sender.php'; // v3.8.0
require_once __DIR__ . '/includes/class-dsupp-bulk.php';   // v3.10.0   // v3.8.0 — تیکت تامین‌کننده روی سیستم تیکت مرکز
require_once __DIR__ . '/includes/class-dsupp-shell.php';
require_once __DIR__ . '/includes/class-dsupp-products.php';
require_once __DIR__ . '/includes/class-dsupp-texts.php';
require_once __DIR__ . '/includes/class-dsupp-authui.php';

/**
 * کلاس اصلی افزونه تامین‌کننده‌ها
 */
final class DSupp {

	const CAP = 'manage_woocommerce'; // فقط مدیر فروشگاه — نه فروشندگان (مورد ۳)

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'init', array( $this, 'register_taxonomy' ) );
		add_action( 'admin_menu', array( $this, 'menu' ) );

		// مدیریت تامین‌کننده‌ها (افزودن/ویرایش/حذف) + خروجی + تعیین دسته‌جمعی
		add_action( 'admin_post_dsupp_add_supplier', array( $this, 'handle_add_supplier' ) );
		add_action( 'admin_post_dsupp_edit_supplier', array( $this, 'handle_edit_supplier' ) );
		add_action( 'admin_post_dsupp_del_supplier', array( $this, 'handle_del_supplier' ) );
		add_action( 'admin_post_dsupp_export', array( $this, 'handle_export' ) );
		add_action( 'admin_post_dsupp_assign_save', array( $this, 'handle_assign_save' ) );

		// ویرایش محصول (مورد ۲ و ۴) — نمایش فقط برای مدیر، داخل کالبک
		add_action( 'add_meta_boxes', array( $this, 'register_metabox' ) );
		add_action( 'save_post_product', array( $this, 'save_product' ), 10, 1 );

		// لیست محصولات: ستون (مورد ۵) + فیلتر (مورد ۶) + اقدام دسته‌جمعی (مورد ۹)
		add_filter( 'manage_product_posts_columns', array( $this, 'columns' ), 20 );
		add_action( 'manage_product_posts_custom_column', array( $this, 'column_echo' ), 10, 2 );
		add_action( 'restrict_manage_posts', array( $this, 'filter_select' ) );
		add_action( 'pre_get_posts', array( $this, 'apply_none_filter' ) ); // فیلتر «بدون تامین‌کننده»
		add_filter( 'bulk_actions-edit-product', array( $this, 'bulk_action_add' ) );
		add_filter( 'handle_bulk_actions-edit-product', array( $this, 'bulk_action_handle' ), 10, 3 );

		add_action( 'admin_notices', array( $this, 'notices' ) );
	}

	/* ------------------------------------------------------------------
	 * تاکسونومی تامین‌کننده (فقط مدیریتی — بدون صفحه پیش‌فرض، ما صفحه خودمان را داریم)
	 * ---------------------------------------------------------------- */

	public function register_taxonomy() {
		register_taxonomy( DSUPP_TAX, 'product', array(
			'label'              => 'تامین‌کننده‌ها',
			'labels'             => array(
				'name'          => 'تامین‌کننده‌ها',
				'singular_name' => 'تامین‌کننده',
			),
			'public'             => true,
			'rewrite'            => false,
			'query_var'          => true, // فیلتر لیست محصولات با ?dsupp_supplier=slug به‌صورت بومی کار می‌کند (مورد ۶)
			'hierarchical'       => false,
			'show_ui'            => false, // هیچ صفحه بومی — فقط صفحه «تامین‌کننده‌ها» خودمان
			'show_in_nav_menus'  => false,
			'show_in_quick_edit' => false,
			'show_admin_column'  => false,
			'meta_box_cb'        => false, // متاباکس بومی مخفی — متاباکس خودمان (با قیمت تامین) جایگزین است
			'capabilities'       => array(
				'manage_terms' => self::CAP,
				'edit_terms'   => self::CAP,
				'delete_terms' => self::CAP,
				'assign_terms' => self::CAP,
			),
		) );
	}

	/* ------------------------------------------------------------------
	 * ابزارهای کمکی
	 * ---------------------------------------------------------------- */

	/** لیست تامین‌کننده‌ها (حتی بدون محصول) */
	public static function suppliers() {
		$terms = get_terms( array( 'taxonomy' => DSUPP_TAX, 'hide_empty' => false ) );
		return is_array( $terms ) ? $terms : array();
	}

	/** نام ترم بر اساس شناسه (فالبک امن «») */
	public static function term_name( $term_id ) {
		$t = function_exists( 'get_term' ) ? get_term( (int) $term_id, DSUPP_TAX ) : null;
		return ( $t && ! is_wp_error( $t ) && isset( $t->name ) ) ? (string) $t->name : '';
	}

	/** تبدیل عدد فارسی/جداکننده‌دار به عدد ساده قابل ذخیره */
	public static function norm_num( $raw ) {
		$s = trim( (string) $raw );
		$s = strtr( $s, array( '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9', '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9' ) );
		$s = preg_replace( '/[^\d.]/', '', $s );
		return null === $s ? '' : $s;
	}

	/** نرمال‌سازی شماره تماس: ارقام فارسی ← لاتین + نگه‌داشتن + و - و فاصله */
	public static function norm_tel( $raw ) {
		$s = trim( (string) $raw );
		$s = strtr( $s, array( '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9', '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9' ) );
		$s = preg_replace( '/[^\d+\-\s]/', '', $s );
		$s = trim( (string) preg_replace( '/\s+/', ' ', (string) $s ) );
		return self::cut( $s, 40 );
	}

	/** کوتاه‌کردن متن‌های طولانی برای نمایش در جدول */
	public static function cut( $s, $n ) {
		$s = (string) $s;
		if ( function_exists( 'mb_strlen' ) && mb_strlen( $s, 'UTF-8' ) > $n ) {
			return mb_substr( $s, 0, $n, 'UTF-8' ) . '…';
		}
		return $s;
	}

	/** شماره تماس تامین‌کننده (متای ترم — فالبک امن «») */
	public static function supplier_phone( $term_id ) {
		return function_exists( 'get_term_meta' ) ? (string) get_term_meta( (int) $term_id, DSUPP_META_PHONE, true ) : '';
	}

	/** آدرس تامین‌کننده (متای ترم — فالبک امن «») */
	public static function supplier_addr( $term_id ) {
		return function_exists( 'get_term_meta' ) ? (string) get_term_meta( (int) $term_id, DSUPP_META_ADDR, true ) : '';
	}

	/** خواندن شناسه تامین‌کننده محصول (اول دنورمال، سپس خود تاکسونومی) */
	/** (v3.11.1) تاریخ شمسی (از کلاس هستهٔ دستیار؛ در نبودش date_i18n) */
	public static function jdate( $fmt, $ts ) {
		if ( class_exists( 'Dastyar_Jalali' ) ) { return Dastyar_Jalali::format( $fmt, (int) $ts ); }
		return date_i18n( $fmt, (int) $ts );
	}

	/** روز میلادی «Y-m-d» به وقت سایت — مستقل از فیلترهای شمسی‌ساز (پارسی‌دیت) */
	public static function gday( $ts ) {
		$d = new DateTime( '@' . (int) $ts );
		$d->setTimezone( function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' ) );
		return $d->format( 'Y-m-d' );
	}

	/** ظهر آن روز میلادی «Y-m-d» (تایم‌استمپ) */
	public static function gnoon( $key ) {
		$d = new DateTime( $key . ' 12:00:00', function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' ) );
		return $d->getTimestamp();
	}

	/** شمسی ← میلادی (الگوریتم jdf) — [gy, gm, gd] */
	public static function j2g( $jy, $jm, $jd ) {
		$jy = (int) $jy + 1595;
		$days = -355668 + ( 365 * $jy ) + ( (int) ( $jy / 33 ) * 8 ) + (int) ( ( ( $jy % 33 ) + 3 ) / 4 ) + (int) $jd + ( ( (int) $jm < 7 ) ? ( (int) $jm - 1 ) * 31 : ( ( (int) $jm - 7 ) * 30 ) + 186 );
		$gy = 400 * (int) ( $days / 146097 );
		$days %= 146097;
		if ( $days > 36524 ) {
			$gy += 100 * (int) ( --$days / 36524 );
			$days %= 36524;
			if ( $days >= 365 ) { $days++; }
		}
		$gy += 4 * (int) ( $days / 1461 );
		$days %= 1461;
		if ( $days > 365 ) { $gy += (int) ( ( $days - 1 ) / 365 ); $days = ( $days - 1 ) % 365; }
		$gd = $days + 1;
		$sal = array( 0, 31, ( ( $gy % 4 == 0 && $gy % 100 != 0 ) || ( $gy % 400 == 0 ) ) ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31 );
		for ( $gm = 0; $gm < 13 && $gd > $sal[ $gm ]; $gm++ ) { $gd -= $sal[ $gm ]; }
		return array( $gy, $gm, $gd );
	}

	/** رشتهٔ شمسی «1405/08/07» ← تایم‌استمپ ابتدای آن روز (۰ اگر نامعتبر) */
	public static function jstr_to_ts( $str ) {
		$str = strtr( (string) $str, array( '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9', '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9' ) );
		if ( ! preg_match_all( '/\d+/', $str, $m ) || count( $m[0] ) < 3 ) { return 0; }
		list( $y, $mo, $da ) = array( (int) $m[0][0], (int) $m[0][1], (int) $m[0][2] );
		if ( $y < 1300 || $y > 1600 || $mo < 1 || $mo > 12 || $da < 1 || $da > 31 ) { return 0; }
		$g = self::j2g( $y, $mo, $da );
		$d = new DateTime( sprintf( '%04d-%02d-%02d 00:00:00', $g[0], $g[1], $g[2] ), function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' ) );
		return $d->getTimestamp();
	}

	/** (v3.11.1) آغاز محاسبات این تامین‌کننده؛ سفارش‌های قبل از آن در پنل و مالی او نمی‌آید */
	public static function since( $tid ) {
		return (int) get_term_meta( (int) $tid, '_dsupp_since', true );
	}

	/** (v3.11.0) تامین‌کنندهٔ محصول در لحظهٔ $ts (انتقال محصول بین تامین‌کننده‌ها؛ سفارش‌های قبل از انتقال برای تامین‌کنندهٔ قبلی می‌ماند) */
	public static function supplier_at( $product_id, $ts = 0 ) {
		$hist = get_post_meta( $product_id, '_dsupp_sup_hist', true );
		if ( ! is_array( $hist ) || ! $hist || ! $ts ) { return self::product_supplier_id( $product_id ); }
		usort( $hist, function ( $x, $y ) { return (int) $x[0] <=> (int) $y[0]; } );
		$tid = 0; // قدیمی‌تر از اولین ثبت ← هنوز به تامین‌کننده‌ای اختصاص نیافته بود
		foreach ( $hist as $h ) {
			if ( (int) $h[0] <= (int) $ts ) { $tid = (int) $h[1]; } else { break; }
		}
		return $tid;
	}

	/** ثبت تاریخچهٔ تغییر تامین‌کنندهٔ محصول (پیش از ذخیره: مقدار قبلی هنوز خوانده می‌شود) */
	public static function hist_before( $meta_id, $pid, $key, $val ) {
		if ( DSUPP_META_TID !== $key ) { return; }
		$old = (int) get_post_meta( $pid, DSUPP_META_TID, true );
		$new = (int) $val;
		if ( $old === $new ) { return; }
		self::hist_push( $pid, $old, $new );
	}
	public static function hist_added( $meta_id, $pid, $key, $val ) {
		if ( DSUPP_META_TID !== $key ) { return; }
		self::hist_push( $pid, 0, (int) $val );
	}
	public static function hist_deleted( $ids, $pid, $key, $val ) {
		if ( DSUPP_META_TID !== $key ) { return; }
		self::hist_push( $pid, (int) get_post_meta( $pid, DSUPP_META_TID, true ), 0 );
	}
	protected static function hist_push( $pid, $old, $new ) {
		$h = get_post_meta( $pid, '_dsupp_sup_hist', true );
		if ( ! is_array( $h ) ) { $h = array(); }
		if ( ! $h && $old > 0 ) { $h[] = array( 0, $old ); }
		$h[] = array( time(), $new );
		update_post_meta( $pid, '_dsupp_sup_hist', array_slice( $h, -30 ) );
	}

	public static function product_supplier_id( $product_id ) {
		$tid = (int) get_post_meta( $product_id, DSUPP_META_TID, true );
		if ( $tid ) {
			return $tid;
		}
		$terms = get_the_terms( $product_id, DSUPP_TAX );
		if ( is_array( $terms ) && $terms ) {
			$t = reset( $terms );
			return isset( $t->term_id ) ? (int) $t->term_id : 0;
		}
		return 0;
	}

	/* ------------------------------------------------------------------
	 * صفحه مدیریت تامین‌کننده‌ها (زیرمنوی «محصولات») — مورد ۱
	 * ---------------------------------------------------------------- */

	public function menu() {
		add_submenu_page(
			'edit.php?post_type=product',
			'تامین‌کننده‌ها',
			'تامین‌کننده‌ها',
			self::CAP,
			'dsupp-suppliers',
			array( $this, 'page_suppliers' )
		);
		// صفحه مخفی «تعیین دسته‌جمعی تامین‌کننده» — فقط از اقدام دسته‌جمعی محصولات باز می‌شود (مورد ۹)
		add_submenu_page(
			null,
			'تعیین دسته‌جمعی تامین‌کننده',
			'تعیین دسته‌جمعی تامین‌کننده',
			self::CAP,
			'dsupp-assign',
			array( $this, 'page_assign' )
		);
	}

	public function page_suppliers() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'دسترسی غیرمجاز' );
		}
		$terms = self::suppliers();

		// حالت ویرایش: با لینک «ویرایش» هر ردیف، فرم به حالت به‌روزرسانی همان تامین‌کننده درمی‌آید
		$edit_id   = isset( $_GET['edit'] ) ? absint( $_GET['edit'] ) : 0;
		$edit_term = null;
		if ( $edit_id ) {
			foreach ( $terms as $t ) {
				if ( (int) $t->term_id === $edit_id ) {
					$edit_term = $t;
					break;
				}
			}
		}

		echo '<div class="wrap" dir="rtl">';
		echo '<style>
			.dsupp-grid{display:flex;gap:18px;align-items:flex-start;flex-wrap:wrap;max-width:1100px}
			.dsupp-box{background:#fff;border:1px solid #dcdcde;border-radius:10px;padding:16px 18px}
			.dsupp-box h2{margin:0 0 10px;font-size:15px}
			.dsupp-add{flex:0 0 300px}
			.dsupp-list{flex:1 1 560px}
			.dsupp-add input[type=text]{width:100%;margin-bottom:10px}
			.dsupp-add textarea{width:100%;margin-bottom:10px;resize:vertical}
			.dsupp-add label{display:block;margin-top:6px}
			.dsupp-hint{color:#646970;font-size:12px;line-height:2;margin:8px 0 0}
			.dsupp-count{color:#646970;font-size:12px}
			.dsupp-empty{color:#787c82;padding:14px 6px}
			.dsupp-actions a{margin-inline-end:10px}
			.dsupp-del{color:#b32d2e}
			.dsupp-ltr{direction:ltr;unicode-bidi:isolate;display:inline-block}
			.dsupp-dash{color:#a7aaad}
			.dsupp-note{background:#eafaf3;border:1px solid #bfe9d7;color:#14664a;border-radius:10px;padding:10px 14px;max-width:1100px;margin:14px 0 0;font-size:12.5px;line-height:2}
		</style>';
		echo '<h1>تامین‌کننده‌ها</h1>';

		// اعلان‌ها
		if ( isset( $_GET['dsupp_msg'] ) ) {
			$m = sanitize_key( wp_unslash( $_GET['dsupp_msg'] ) );
			if ( 'added' === $m ) {
				echo '<div class="notice notice-success is-dismissible"><p>تامین‌کننده جدید اضافه شد.</p></div>';
			} elseif ( 'edited' === $m ) {
				echo '<div class="notice notice-success is-dismissible"><p>تغییرات تامین‌کننده ذخیره شد.</p></div>';
			} elseif ( 'deleted' === $m ) {
				echo '<div class="notice notice-success is-dismissible"><p>تامین‌کننده حذف شد و اتصالش به محصولات هم پاک شد.</p></div>';
			} elseif ( 'dup' === $m ) {
				echo '<div class="notice notice-warning is-dismissible"><p>این تامین‌کننده از قبل وجود دارد.</p></div>';
			} elseif ( 'empty' === $m ) {
				echo '<div class="notice notice-error is-dismissible"><p>نام تامین‌کننده خالی است.</p></div>';
			} elseif ( 'ref_on' === $m ) {
				echo '<div class="notice notice-success is-dismissible"><p>ارجاع سفارش به تامین‌کننده <strong>فعال</strong> شد — تب «سفارش‌ها» در پنل تامین‌کننده دیده می‌شود.</p></div>';
			} elseif ( 'ref_off' === $m ) {
				echo '<div class="notice notice-warning is-dismissible"><p>ارجاع سفارش به تامین‌کننده <strong>غیرفعال</strong> شد — تب «سفارش‌ها» از پنل تامین‌کننده حذف شد و قبول/کد رهگیری انجام نمی‌شود.</p></div>';
			}
		}
		// v2.0.0 — اعتبار پنل تازه‌ساخته‌شده فقط همین یک‌بار نمایش داده می‌شود (برای تحویل به تامین‌کننده)
		$flash_key = 'dsupp_newcred_' . get_current_user_id();
		$flash     = function_exists( 'get_transient' ) ? get_transient( $flash_key ) : false;
		if ( is_array( $flash ) && ! empty( $flash['user'] ) ) {
			echo '<div class="notice notice-success"><p><strong>اطلاعات ورود پنل ساخته شد</strong> — فقط همین‌جا و همین یک‌بار نمایش داده می‌شود؛ یادداشت کنید و به تامین‌کننده بدهید:<br>';
			echo 'نام کاربری: <code class="dsupp-ltr">' . esc_html( $flash['user'] ) . '</code>';
			if ( ! empty( $flash['pass'] ) ) {
				echo ' — گذرواژه: <code class="dsupp-ltr">' . esc_html( $flash['pass'] ) . '</code>';
			}
			echo '</p></div>';
			if ( function_exists( 'delete_transient' ) ) {
				delete_transient( $flash_key );
			}
		}

		// v2.1.3 — کلید فعال/غیرفعال «ارجاع سفارش به تامین‌کننده»
		if ( class_exists( 'DSupp_Panel' ) ) {
			$ref_on = DSupp_Panel::referral_on();
			echo '<div class="dsupp-box" style="max-width:1100px;margin:0 0 14px;padding:12px 16px">' . '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;margin:0">';
			wp_nonce_field( 'dsupp_referral_toggle' );
			echo '<input type="hidden" name="action" value="dsupp_referral_toggle">';
			echo '<strong>ارجاع سفارش به تامین‌کننده:</strong> ';
			echo '<span class="dsupp-hint" style="margin:0">وضعیت فعلی: <b style="color:' . ( $ref_on ? '#17a16d' : '#b32d2e' ) . '">' . ( $ref_on ? 'فعال' : 'غیرفعال' ) . '</b></span>';
			echo '<label class="dsupp-hint" style="margin:0"><input type="checkbox" name="dsupp_referral" value="1"' . checked( $ref_on, true, false ) . '> تامین‌کننده بتواند سفارش‌های خودش را ببیند، قبول کند و کد رهگیری ثبت کند</label> ';
			echo '<button type="submit" class="button button-primary">ذخیره تنظیم</button>';
			echo '</form></div>';
		}

		echo '<div class="dsupp-grid">';

		// فرم افزودن / ویرایش (در حالت ویرایش با همان فیلدها پر می‌شود)
		if ( $edit_term ) {
			$eid = (int) $edit_term->term_id;
			echo '<div class="dsupp-box dsupp-add"><h2>ویرایش تامین‌کننده: ' . esc_html( $edit_term->name ) . '</h2>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( 'dsupp_edit_supplier_' . $eid );
			echo '<input type="hidden" name="action" value="dsupp_edit_supplier">';
			echo '<input type="hidden" name="dsupp_edit_id" value="' . $eid . '">';
			echo '<label for="dsupp_name"><strong>نام تامین‌کننده</strong></label>';
			echo '<input type="text" id="dsupp_name" name="dsupp_name" required value="' . esc_attr( $edit_term->name ) . '">';
			echo '<label for="dsupp_phone"><strong>شماره تماس</strong> (اختیاری)</label>';
			echo '<input type="text" id="dsupp_phone" name="dsupp_phone" class="dsupp-ltr" value="' . esc_attr( self::supplier_phone( $eid ) ) . '" placeholder="مثلاً 09123456789">';
			echo '<label for="dsupp_birth"><strong>تاریخ تولد</strong> (شمسی، اختیاری)</label>';
			echo '<input type="text" id="dsupp_birth" name="dsupp_birth" class="dsupp-ltr" value="' . esc_attr( (string) get_term_meta( $eid, DSUPP_META_BIRTH, true ) ) . '" placeholder="1370/05/21">';
			$sn = self::since( $eid );
			echo '<label for="dsupp_since"><strong>شروع سفارش‌ها و محاسبات مالی</strong> (تاریخ شمسی، اختیاری)</label>';
			echo '<input type="text" id="dsupp_since" name="dsupp_since" class="dsupp-ltr" value="' . esc_attr( $sn ? self::jdate( 'Y/m/d', $sn ) : '' ) . '" placeholder="مثلاً 1405/08/07">';
			echo '<p class="dsupp-hint">سفارش‌های ثبت‌شده پیش از این تاریخ در پنل و حساب این تامین‌کننده نمی‌آیند (مثلاً وقتی محصولی که خودتان می‌فروختید را به او منتقل می‌کنید). خالی = بدون محدودیت. برای محصولاتی که از این نسخه به بعد اختصاص می‌دهید این کار خودکار است.</p>';
			echo '<label for="dsupp_addr"><strong>آدرس</strong> (اختیاری)</label>';
			echo '<textarea id="dsupp_addr" name="dsupp_addr" rows="3" placeholder="آدرس دفتر یا انبار تامین‌کننده…">' . esc_textarea( self::supplier_addr( $eid ) ) . '</textarea>';
			// v2.0.0 — فیلدهای پنل تامین‌کننده
			echo '<hr style="border:none;border-top:1px dashed #dcdcde;margin:12px 0">';
			// v2.1.0 — پیوند کاربر وردپرس (نقش تامین‌کننده) ← یوزرنیم/پسورد همان کاربر = ورود پنل
			echo '<label for="dsupp_user_id"><strong>کاربر وردپرس (نقش تامین‌کننده)</strong> — اگر انتخاب شود، ورود پنل با نام کاربری/گذرواژه همین کاربر انجام می‌شود</label>';
			echo class_exists( 'DSupp_Panel' ) ? DSupp_Panel::user_select_html( DSupp_Panel::linked_uid( $eid ) ) : '';
			echo '<p class="dsupp-hint">کاربر جدید را از منوی «کاربران تامین‌کننده» (زیر محصولات) بسازید، بعد این‌جا پیوندش کنید.</p>';
			echo '<label for="dsupp_username"><strong>نام کاربری پنل</strong> (ورود تامین‌کننده به پنل خودش)</label>';
			echo '<input type="text" id="dsupp_username" name="dsupp_username" class="dsupp-ltr" value="' . esc_attr( class_exists( 'DSupp_Panel' ) ? DSupp_Panel::username( $eid ) : '' ) . '" placeholder="مثلاً rezaei-supply">';
			echo '<label for="dsupp_password"><strong>گذرواژه جدید پنل</strong> (خالی = بدون تغییر)</label>';
			echo '<input type="text" id="dsupp_password" name="dsupp_password" class="dsupp-ltr" value="" placeholder="فقط اگر می‌خواهید عوض شود بنویسید…">';
			echo '<label for="dsupp_card"><strong>شماره کارت تسویه</strong> (اختیاری)</label>';
			echo '<input type="text" id="dsupp_card" name="dsupp_card" class="dsupp-ltr" maxlength="19" value="' . esc_attr( class_exists( 'DSupp_Panel' ) ? DSupp_Panel::card_display( $eid ) : '' ) . '" placeholder="16 رقم">';
			echo '<label for="dsupp_sheba"><strong>شماره شبا</strong> (اختیاری)</label>';
			echo '<input type="text" id="dsupp_sheba" name="dsupp_sheba" class="dsupp-ltr" value="' . esc_attr( class_exists( 'DSupp_Panel' ) ? DSupp_Panel::sheba_display( $eid ) : '' ) . '" placeholder="IR + 24 رقم">';
			echo '<button type="submit" class="button button-primary">ذخیره تغییرات</button> ';
			echo '<a class="button" href="' . esc_url( $this->suppliers_url() ) . '">انصراف</a>';
			echo '</form></div>';
		} else {
			echo '<div class="dsupp-box dsupp-add"><h2>افزودن تامین‌کننده جدید</h2>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( 'dsupp_add_supplier' );
			echo '<input type="hidden" name="action" value="dsupp_add_supplier">';
			echo '<label for="dsupp_name"><strong>نام تامین‌کننده</strong> (مثلاً: تامین‌کننده آقای رضایی)</label>';
			echo '<input type="text" id="dsupp_name" name="dsupp_name" required placeholder="نام تامین‌کننده را بنویسید…">';
			echo '<label for="dsupp_phone"><strong>شماره تماس</strong> (اختیاری)</label>';
			echo '<input type="text" id="dsupp_phone" name="dsupp_phone" class="dsupp-ltr" placeholder="مثلاً 09123456789">';
			echo '<label for="dsupp_birth"><strong>تاریخ تولد</strong> (شمسی، اختیاری)</label>';
			echo '<input type="text" id="dsupp_birth" name="dsupp_birth" class="dsupp-ltr" placeholder="1370/05/21">';
			echo '<label for="dsupp_addr"><strong>آدرس</strong> (اختیاری)</label>';
			echo '<textarea id="dsupp_addr" name="dsupp_addr" rows="3" placeholder="آدرس دفتر یا انبار تامین‌کننده…"></textarea>';
			// v2.0.0 — فیلدهای پنل تامین‌کننده (خالی = خودکار ساخته می‌شود و یک‌بار نشان داده می‌شود)
			echo '<hr style="border:none;border-top:1px dashed #dcdcde;margin:12px 0">';
			// v2.1.0 — پیوند کاربر وردپرس (نقش تامین‌کننده) ← یوزرنیم/پسورد همان کاربر = ورود پنل
			echo '<label for="dsupp_user_id"><strong>کاربر وردپرس (نقش تامین‌کننده)</strong> — اگر انتخاب شود، ورود پنل با نام کاربری/گذرواژه همین کاربر انجام می‌شود</label>';
			echo class_exists( 'DSupp_Panel' ) ? DSupp_Panel::user_select_html( 0 ) : '';
			echo '<p class="dsupp-hint">کاربر جدید را از منوی «کاربران تامین‌کننده» (زیر محصولات) بسازید، بعد این‌جا پیوندش کنید.</p>';
			echo '<label for="dsupp_username"><strong>نام کاربری پنل</strong> (اختیاری — خالی = خودکار)</label>';
			echo '<input type="text" id="dsupp_username" name="dsupp_username" class="dsupp-ltr" placeholder="مثلاً rezaei-supply">';
			echo '<label for="dsupp_password"><strong>گذرواژه پنل</strong> (اختیاری — خالی = خودکار)</label>';
			echo '<input type="text" id="dsupp_password" name="dsupp_password" class="dsupp-ltr" placeholder="اگر ننویسید، سیستم می‌سازد">';
			echo '<label for="dsupp_card"><strong>شماره کارت تسویه</strong> (اختیاری)</label>';
			echo '<input type="text" id="dsupp_card" name="dsupp_card" class="dsupp-ltr" maxlength="19" placeholder="16 رقم">';
			echo '<label for="dsupp_sheba"><strong>شماره شبا</strong> (اختیاری)</label>';
			echo '<input type="text" id="dsupp_sheba" name="dsupp_sheba" class="dsupp-ltr" placeholder="IR + 24 رقم">';
			echo '<button type="submit" class="button button-primary">افزودن</button>';
			echo '<p class="dsupp-hint">بعد از افزودن، در صفحه ویرایش هر محصول می‌توانید آن را به محصول وصل کنید. برای تغییر بعدی نام/تماس/آدرس، دکمه «ویرایش» ردیف آن تامین‌کننده را بزنید.</p>';
			echo '</form></div>';
		}

		// لیست
		echo '<div class="dsupp-box dsupp-list"><h2>لیست تامین‌کننده‌ها <span class="dsupp-count">(' . count( $terms ) . ' مورد)</span></h2>';
		if ( ! $terms ) {
			echo '<p class="dsupp-empty">هنوز تامین‌کننده‌ای اضافه نشده است — از کادر سمت چپ اولین مورد را بسازید.</p>';
		} else {
			echo '<table class="widefat striped" style="margin-top:4px"><thead><tr>';
			echo '<th style="width:22%">نام تامین‌کننده</th><th style="width:15%">شماره تماس</th><th style="width:25%">آدرس</th><th>تعداد محصول</th><th style="width:27%">اقدامات</th>';
			echo '</tr></thead><tbody>';
			foreach ( $terms as $t ) {
				$tid   = (int) $t->term_id;
				$export = wp_nonce_url(
					admin_url( 'admin-post.php?action=dsupp_export&supplier=' . $tid ),
					'dsupp_export_' . $tid
				);
				$del = wp_nonce_url(
					admin_url( 'admin-post.php?action=dsupp_del_supplier&supplier=' . $tid ),
					'dsupp_del_supplier_' . $tid
				);
				$assign_url = admin_url( 'edit.php?post_type=product&dsupp_supplier=' . rawurlencode( (string) $t->slug ) );
				$edit_url   = add_query_arg( array( 'page' => 'dsupp-suppliers', 'edit' => $tid ), admin_url( 'admin.php' ) );
				$phone      = self::supplier_phone( $tid );
				$addr       = self::supplier_addr( $tid );
				echo '<tr>';
				echo '<td><strong>' . esc_html( $t->name ) . '</strong></td>';
				echo '<td>' . ( '' !== $phone ? '<span class="dsupp-ltr">' . esc_html( $phone ) . '</span>' : '<span class="dsupp-dash">—</span>' ) . '</td>';
				echo '<td>' . ( '' !== $addr ? esc_html( self::cut( $addr, 60 ) ) : '<span class="dsupp-dash">—</span>' ) . '</td>';
				echo '<td><a href="' . esc_url( $assign_url ) . '">' . (int) $t->count . ' محصول</a></td>';
				echo '<td class="dsupp-actions">';
				echo '<a class="button button-small" href="' . esc_url( $edit_url ) . '">ویرایش</a>';
				echo '<a class="button button-small" href="' . esc_url( $export ) . '">خروجی اکسل (استعلام قیمت)</a>';
				echo '<a class="dsupp-del" href="' . esc_url( $del ) . '" onclick="return confirm(\'تامین‌کننده حذف شود؟ اتصالش به همه محصولات هم پاک می‌شود.\');">حذف</a>';
				echo '</td></tr>';
			}
			echo '</tbody></table>';
		}
		echo '</div>';

		echo '</div>'; // grid

		echo '<div class="dsupp-note">';
		echo '<strong>راهنمای خروجی استعلام قیمت (ماهانه):</strong> دکمه «خروجی اکسل» کنار هر تامین‌کننده، فایل اکسلی می‌دهد با ستون‌های «نام محصول | قیمت قبل (ثبت‌شده فعلی) | قیمت جدید (خالی)» — قیمت‌های جدید استعلام‌شده را در ستون خالی بنویسید. فایل برای چاپ روی کاغذ A4 تنظیم شده است.<br>';
		echo '<strong>تعیین دسته‌جمعی:</strong> در «محصولات ← همه محصولات» چند محصول را تیک بزنید ← از اقدامات دسته‌جمعی «تعیین تامین‌کننده» ← اجرا.<br>';
		echo '<strong>فیلترها:</strong> در همان لیست محصولات، از دراپ‌داون «همه تامین‌کننده‌ها» می‌توانید محصولات هر تامین‌کننده یا «فقط محصولات بدون تامین‌کننده» را ببینید.';
		echo '</div>';

		echo '</div>'; // wrap
	}

	/* ------------------------------------------------------------------
	 * ویرایش محصول: بخش «تامین‌کننده» (موارد ۲ و ۴) — فقط مدیر (مورد ۳)
	 * ---------------------------------------------------------------- */

	public function register_metabox( $post_type ) {
		if ( 'product' !== $post_type || ! current_user_can( self::CAP ) ) {
			return; // مورد ۳: برای فروشندگان/کاربران غیرمدیر هیچ کادری ثبت نمی‌شود
		}
		add_meta_box(
			'dsupp_supplier_box',
			'تامین‌کننده',
			array( $this, 'metabox_html' ),
			'product',
			'side',
			'default'
		);
	}

	public function metabox_html( $post ) {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$terms    = self::suppliers();
		$cur      = self::product_supplier_id( (int) $post->ID );
		$cur_cost = (string) get_post_meta( (int) $post->ID, DSUPP_META_COST, true );

		wp_nonce_field( 'dsupp_product_meta', 'dsupp_product_nonce' );

		echo '<p style="margin:0 0 8px"><label for="dsupp_supplier"><strong>این محصول از چه تامین‌کننده‌ای تهیه می‌شود؟</strong></label></p>';
		echo '<select id="dsupp_supplier" name="dsupp_supplier" style="width:100%;margin-bottom:10px">';
		echo '<option value="">— بدون تامین‌کننده —</option>';
		foreach ( $terms as $t ) {
			echo '<option value="' . (int) $t->term_id . '"' . selected( $cur, (int) $t->term_id, false ) . '>' . esc_html( $t->name ) . '</option>';
		}
		echo '</select>';

		echo '<p style="margin:0 0 6px"><label for="dsupp_cost"><strong>قیمت تامین‌کننده (تومان)</strong></label></p>';
		echo '<input type="text" inputmode="decimal" id="dsupp_cost" name="dsupp_cost" value="' . esc_attr( $cur_cost ) . '" style="width:100%;direction:ltr;text-align:left" placeholder="مثلاً 450000">';
		echo '<p class="description" style="margin:8px 0 0">قیمت خرید شما از تامین‌کننده برای این محصول — در ستون لیست محصولات و خروجی استعلام دیده می‌شود.</p>';
		// v3.0.0 — سود اختصاصی این محصول (اولویت بر قانون تامین‌کننده و قانون همگانی)
		$mk = get_post_meta( (int) $post->ID, DSUPP_META_MARKUP, true );
		$mk = is_array( $mk ) ? $mk : array( 'type' => 'percent', 'value' => '' );
		echo '<hr style="margin:12px 0"><p style="margin:0 0 6px"><label><strong>سود اختصاصی این محصول (اختیاری)</strong></label></p>';
		echo '<select name="dsupp_mk_type" style="width:48%"><option value="percent"' . selected( $mk['type'] ?? 'percent', 'percent', false ) . '>درصد (٪)</option><option value="fixed"' . selected( $mk['type'] ?? '', 'fixed', false ) . '>مبلغ ثابت (تومان)</option></select> ';
		echo '<input type="text" name="dsupp_mk_value" value="' . esc_attr( (string) ( $mk['value'] ?? '' ) ) . '" style="width:48%;direction:ltr;text-align:left" placeholder="خالی = قانون عمومی">';
		$eff = DSupp_Panel::resolve_markup( (int) $post->ID, $cur );
		echo '<p class="description" style="margin:6px 0 0">اولویت: سود این محصول ← قانون تامین‌کننده ← قانون همگانی. اکنون اعمال‌شده: <b>' . esc_html( DSupp_Panel::markup_label( $eff ) ) . '</b> (' . esc_html( $eff['source_label'] ) . '). قیمت تامین‌کننده برای فروشنده و سود برای تامین‌کننده نمایش داده نمی‌شود.</p>';
		echo '<p style="margin:8px 0 0"><a href="' . esc_url( admin_url( 'admin.php?page=dsupp-suppliers' ) ) . '" target="_blank">مدیریت تامین‌کننده‌ها</a></p>';
	}

	/**
	 * (v3.18.0) با انتقال محصول به تامین‌کننده، قیمت فعلی سایت (محصول و تنوع‌ها) به‌عنوان «قیمت تامین‌کننده»
	 * ثبت می‌شود — فقط جایی که قیمت تامین هنوز خالی است. قیمت فروش سایت تغییر نمی‌کند.
	 */
	public static function adopt_prices( $pid ) {
		$pid = (int) $pid;
		if ( ! $pid ) { return 0; }
		$n  = 0;
		$set = function ( $id ) use ( &$n ) {
			if ( '' !== self::norm_num( (string) get_post_meta( (int) $id, DSUPP_META_COST, true ) ) ) { return ''; }
			$p = self::norm_num( (string) get_post_meta( (int) $id, '_regular_price', true ) );
			if ( '' === $p || (float) $p <= 0 ) { $p = self::norm_num( (string) get_post_meta( (int) $id, '_price', true ) ); }
			if ( '' === $p || (float) $p <= 0 ) { return ''; }
			update_post_meta( (int) $id, DSUPP_META_COST, $p );
			$n++;
			return $p;
		};
		$wp = function_exists( 'wc_get_product' ) ? wc_get_product( $pid ) : null;
		if ( $wp && method_exists( $wp, 'is_type' ) && $wp->is_type( 'variable' ) ) {
			$low = '';
			foreach ( $wp->get_children() as $vid ) {
				$v = $set( $vid );
				if ( '' === $v ) { $v = self::norm_num( (string) get_post_meta( (int) $vid, DSUPP_META_COST, true ) ); }
				if ( '' !== $v && ( '' === $low || (float) $v < (float) $low ) ) { $low = $v; }
			}
			if ( '' !== $low && '' === self::norm_num( (string) get_post_meta( $pid, DSUPP_META_COST, true ) ) ) { update_post_meta( $pid, DSUPP_META_COST, $low ); $n++; }
		} else {
			$set( $pid );
		}
		return $n;
	}

	public function save_product( $post_id ) {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) ) {
			return;
		}
		$nonce = isset( $_POST['dsupp_product_nonce'] ) ? sanitize_key( wp_unslash( $_POST['dsupp_product_nonce'] ) ) : '';
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, 'dsupp_product_meta' ) ) {
			return;
		}

		// تامین‌کننده (یک انتخاب — جایگزینی کامل)
		$tid = isset( $_POST['dsupp_supplier'] ) ? absint( wp_unslash( $_POST['dsupp_supplier'] ) ) : 0;
		if ( $tid ) {
			wp_set_object_terms( $post_id, array( $tid ), DSUPP_TAX, false );
			$t = function_exists( 'get_term' ) ? get_term( $tid, DSUPP_TAX ) : null;
			update_post_meta( $post_id, DSUPP_META_TID, $tid );
			update_post_meta( $post_id, DSUPP_META_TNAME, ( $t && ! is_wp_error( $t ) && isset( $t->name ) ) ? (string) $t->name : '' );
			update_post_meta( $post_id, DSUPP_META_TSLUG, ( $t && ! is_wp_error( $t ) && isset( $t->slug ) ) ? (string) $t->slug : '' );
		} else {
			wp_set_object_terms( $post_id, array(), DSUPP_TAX, false );
			delete_post_meta( $post_id, DSUPP_META_TID );
			delete_post_meta( $post_id, DSUPP_META_TNAME );
			delete_post_meta( $post_id, DSUPP_META_TSLUG );
		}

		// v3.0.0 — سود اختصاصی محصول
		$mkv = self::norm_num( isset( $_POST['dsupp_mk_value'] ) ? wp_unslash( $_POST['dsupp_mk_value'] ) : '' );
		$mkt = isset( $_POST['dsupp_mk_type'] ) ? sanitize_key( wp_unslash( $_POST['dsupp_mk_type'] ) ) : 'percent';
		if ( '' !== $mkv && (float) $mkv >= 0 && in_array( $mkt, array( 'percent', 'fixed' ), true ) ) {
			update_post_meta( $post_id, DSUPP_META_MARKUP, array( 'type' => $mkt, 'value' => (float) $mkv ) );
		} else {
			delete_post_meta( $post_id, DSUPP_META_MARKUP );
		}

		// قیمت تامین‌کننده (مورد ۴) — همان فیلد مشترک «قیمت تامین‌کننده (دستیار)»
		$cost = self::norm_num( isset( $_POST['dsupp_cost'] ) ? wp_unslash( $_POST['dsupp_cost'] ) : '' );
		if ( '' !== $cost ) {
			update_post_meta( $post_id, DSUPP_META_COST, $cost );
		} else {
			delete_post_meta( $post_id, DSUPP_META_COST );
		}
		if ( $tid ) { self::adopt_prices( $post_id ); }
	}

	/* ------------------------------------------------------------------
	 * لیست محصولات: ستون (مورد ۵) + فیلتر (مورد ۶)
	 * ---------------------------------------------------------------- */

	public function columns( $cols ) {
		if ( ! current_user_can( self::CAP ) ) {
			return $cols; // مورد ۳
		}
		// قبل از ستون «تاریخ» درج شود
		$new   = array();
		$added = false;
		foreach ( $cols as $k => $v ) {
			if ( 'date' === $k && ! $added ) {
				$new['dsupp_supplier'] = 'تامین‌کننده';
				$added = true;
			}
			$new[ $k ] = $v;
		}
		if ( ! $added ) {
			$new['dsupp_supplier'] = 'تامین‌کننده';
		}
		return $new;
	}

	public function column_echo( $column, $post_id ) {
		if ( 'dsupp_supplier' !== $column || ! current_user_can( self::CAP ) ) {
			return;
		}
		$tid   = (int) get_post_meta( $post_id, DSUPP_META_TID, true );
		$name  = (string) get_post_meta( $post_id, DSUPP_META_TNAME, true );
		$slug  = (string) get_post_meta( $post_id, DSUPP_META_TSLUG, true );
		$cost  = (string) get_post_meta( $post_id, DSUPP_META_COST, true );

		if ( ! $tid || '' === $name ) {
			echo '<span style="color:#a7aaad">—</span>';
			return;
		}
		$url = admin_url( 'edit.php?post_type=product&dsupp_supplier=' . rawurlencode( $slug ) );
		echo '<a href="' . esc_url( $url ) . '"><strong>' . esc_html( $name ) . '</strong></a>';
		if ( '' !== $cost ) {
			echo '<br><span style="color:#646970;font-size:11.5px">قیمت تامین: ' . wp_kses_post( wc_price( (float) $cost ) ) . '</span>';
		}
	}

	public function filter_select( $post_type ) {
		if ( 'product' !== $post_type || ! current_user_can( self::CAP ) ) {
			return; // مورد ۳
		}
		$terms = self::suppliers();
		if ( ! $terms ) {
			return;
		}
		$cur = isset( $_GET[ DSUPP_TAX ] ) ? sanitize_text_field( wp_unslash( $_GET[ DSUPP_TAX ] ) ) : '';
		echo '<select name="' . esc_attr( DSUPP_TAX ) . '" id="dsupp-filter">';
		echo '<option value="">همه تامین‌کننده‌ها</option>';
		echo '<option value="' . esc_attr( DSUPP_NONE ) . '"' . selected( $cur, DSUPP_NONE, false ) . '>— فقط محصولات بدون تامین‌کننده —</option>';
		foreach ( $terms as $t ) {
			echo '<option value="' . esc_attr( $t->slug ) . '"' . selected( $cur, $t->slug, false ) . '>' . esc_html( $t->name ) . '</option>';
		}
		echo '</select>';
		// وردپرس با query_var تاکسونومی، فیلتر را خودش اعمال می‌کند — بدون کوئری دستی
	}

	/**
	 * فیلتر «فقط محصولات بدون تامین‌کننده»: مقدار ویژه __none__ به‌جای نامک ترم می‌آید.
	 * وردپرس بعد از pre_get_posts کوئری تاکسونومی را از روی query varها دوباره پارس می‌کند؛
	 * پس مقدار ویژه را خالی می‌کنیم تا کوئری تاکسونومیِ بی‌نتیجه ساخته نشود و به‌جایش
	 * محصولاتی که متای تامین‌کننده ندارند را با meta_query می‌گیریم (هماهنگ با ستون «—»).
	 */
	public function apply_none_filter( $q ) {
		if ( ! function_exists( 'is_admin' ) || ! is_admin() ) {
			return;
		}
		if ( ! is_object( $q ) || ! method_exists( $q, 'get' ) || ! method_exists( $q, 'set' ) ) {
			return;
		}
		if ( method_exists( $q, 'is_main_query' ) && ! $q->is_main_query() ) {
			return;
		}
		if ( 'product' !== (string) $q->get( 'post_type' ) ) {
			return;
		}
		if ( DSUPP_NONE !== (string) $q->get( DSUPP_TAX ) ) {
			return;
		}
		$q->set( DSUPP_TAX, '' ); // مقدار ویژه قبل از پارس مجدد تاکسونومی خنثی می‌شود
		$meta = $q->get( 'meta_query' );
		$meta = is_array( $meta ) ? $meta : array();
		$meta[] = array(
			'key'     => DSUPP_META_TID,
			'compare' => 'NOT EXISTS',
		);
		$q->set( 'meta_query', $meta );
	}

	/* ------------------------------------------------------------------
	 * اقدام دسته‌جمعی «تعیین تامین‌کننده» (مورد ۹)
	 * ---------------------------------------------------------------- */

	public function bulk_action_add( $actions ) {
		if ( current_user_can( self::CAP ) ) {
			$actions['dsupp_assign'] = 'تعیین تامین‌کننده';
		}
		return $actions;
	}

	public function bulk_action_handle( $redirect_to, $action, $post_ids ) {
		if ( 'dsupp_assign' !== $action || ! current_user_can( self::CAP ) ) {
			return $redirect_to;
		}
		$ids = array_slice( array_map( 'intval', (array) $post_ids ), 0, 200 );
		if ( ! $ids ) {
			return $redirect_to;
		}
		// آدرس ریدایرکت را خام می‌سازیم (بدون انکود HTMLای wp_nonce_url در هدر Location) — تجربه باگ لیبل
		return add_query_arg(
			array(
				'page'     => 'dsupp-assign',
				'ids'      => implode( ',', $ids ),
				'_wpnonce' => wp_create_nonce( 'dsupp_assign_page' ),
			),
			admin_url( 'admin.php' )
		);
	}

	public function page_assign() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'دسترسی غیرمجاز' );
		}
		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_key( wp_unslash( $_GET['_wpnonce'] ) ) : '';
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, 'dsupp_assign_page' ) ) {
			wp_die( 'نشست نامعتبر است — دوباره از لیست محصولات شروع کنید.' );
		}
		$ids = array_filter( array_slice( array_map( 'intval', explode( ',', (string) ( $_GET['ids'] ?? '' ) ) ), 0, 200 ) );
		if ( ! $ids ) {
			wp_die( 'محصولی انتخاب نشده است.' );
		}
		$terms = self::suppliers();
		if ( ! $terms ) {
			wp_die( 'هنوز تامین‌کننده‌ای نساخته‌اید — ابتدا از صفحه «تامین‌کننده‌ها» یک مورد اضافه کنید.' );
		}

		echo '<div class="wrap" dir="rtl"><h1>تعیین تامین‌کننده برای ' . count( $ids ) . ' محصول</h1>';
		echo '<div style="background:#fff;border:1px solid #dcdcde;border-radius:10px;padding:18px;max-width:560px">';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'dsupp_assign_save' );
		echo '<input type="hidden" name="action" value="dsupp_assign_save">';
		echo '<input type="hidden" name="ids" value="' . esc_attr( implode( ',', $ids ) ) . '">';
		echo '<p><label for="dsupp_supplier"><strong>تامین‌کننده:</strong></label></p>';
		echo '<select id="dsupp_supplier" name="dsupp_supplier" style="width:100%;margin-bottom:14px">';
		foreach ( $terms as $t ) {
			echo '<option value="' . (int) $t->term_id . '">' . esc_html( $t->name ) . '</option>';
		}
		echo '<option value="0">— حذف تامین‌کننده از این محصولات —</option>';
		echo '</select>';
		echo '<button type="submit" class="button button-primary">اعمال تامین‌کننده</button> ';
		echo '<a class="button" href="' . esc_url( admin_url( 'edit.php?post_type=product' ) ) . '">انصراف</a>';
		echo '<p class="description" style="margin-top:12px">تامین‌کننده قبلی هر محصول با انتخاب جدید جایگزین می‌شود (هر محصول یک تامین‌کننده دارد).</p>';
		echo '</form></div></div>';
	}

	public function handle_assign_save() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'دسترسی غیرمجاز' );
		}
		$nonce = isset( $_POST['_wpnonce'] ) ? sanitize_key( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, 'dsupp_assign_save' ) ) {
			wp_die( 'نشست نامعتبر است.' );
		}
		$ids = array_filter( array_slice( array_map( 'intval', explode( ',', (string) ( $_POST['ids'] ?? '' ) ) ), 0, 200 ) );
		$tid = isset( $_POST['dsupp_supplier'] ) ? absint( wp_unslash( $_POST['dsupp_supplier'] ) ) : 0;
		if ( ! $ids ) {
			wp_die( 'محصولی انتخاب نشده است.' );
		}
		foreach ( $ids as $pid ) {
			if ( $tid ) {
				wp_set_object_terms( $pid, array( $tid ), DSUPP_TAX, false );
				$t = function_exists( 'get_term' ) ? get_term( $tid, DSUPP_TAX ) : null;
				update_post_meta( $pid, DSUPP_META_TID, $tid );
				update_post_meta( $pid, DSUPP_META_TNAME, ( $t && ! is_wp_error( $t ) && isset( $t->name ) ) ? (string) $t->name : '' );
				update_post_meta( $pid, DSUPP_META_TSLUG, ( $t && ! is_wp_error( $t ) && isset( $t->slug ) ) ? (string) $t->slug : '' );
				self::adopt_prices( $pid );
			} else {
				wp_set_object_terms( $pid, array(), DSUPP_TAX, false );
				delete_post_meta( $pid, DSUPP_META_TID );
				delete_post_meta( $pid, DSUPP_META_TNAME );
				delete_post_meta( $pid, DSUPP_META_TSLUG );
			}
		}
		wp_safe_redirect( add_query_arg( array( 'post_type' => 'product', 'dsupp_assigned' => count( $ids ) ), admin_url( 'edit.php' ) ) );
		exit;
	}

	public function notices() {
		if ( isset( $_GET['dsupp_assigned'] ) && current_user_can( self::CAP ) ) {
			$n = (int) $_GET['dsupp_assigned'];
			if ( $n > 0 ) {
				echo '<div class="notice notice-success is-dismissible"><p>تامین‌کننده برای ' . $n . ' محصول تعیین شد.</p></div>';
			}
		}
	}

	/* ------------------------------------------------------------------
	 * افزودن / حذف تامین‌کننده
	 * ---------------------------------------------------------------- */

	public function handle_add_supplier() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'دسترسی غیرمجاز' );
		}
		$nonce = isset( $_POST['_wpnonce'] ) ? sanitize_key( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, 'dsupp_add_supplier' ) ) {
			wp_die( 'نشست نامعتبر است.' );
		}
		$name = isset( $_POST['dsupp_name'] ) ? sanitize_text_field( wp_unslash( $_POST['dsupp_name'] ) ) : '';
		if ( '' === $name ) {
			wp_safe_redirect( $this->suppliers_url( 'empty' ) );
			exit;
		}
		if ( function_exists( 'term_exists' ) && term_exists( $name, DSUPP_TAX ) ) {
			wp_safe_redirect( $this->suppliers_url( 'dup' ) );
			exit;
		}
		$phone = self::norm_tel( sanitize_text_field( wp_unslash( $_POST['dsupp_phone'] ?? '' ) ) );
		$addr  = self::cut( sanitize_textarea_field( wp_unslash( $_POST['dsupp_addr'] ?? '' ) ), 300 );
		$r     = wp_insert_term( $name, DSUPP_TAX );
		$tid   = ( is_array( $r ) && isset( $r['term_id'] ) ) ? (int) $r['term_id'] : 0;
		if ( $tid && function_exists( 'update_term_meta' ) ) {
			$bd = DSupp_Signup::norm_birth( (string) wp_unslash( $_POST['dsupp_birth'] ?? '' ) );
			if ( '' !== $bd ) { update_term_meta( $tid, DSUPP_META_BIRTH, $bd ); }
			if ( '' !== $phone ) {
				update_term_meta( $tid, DSUPP_META_PHONE, $phone );
			}
			if ( '' !== $addr ) {
				update_term_meta( $tid, DSUPP_META_ADDR, $addr );
			}
		}
		// v2.0.0 — ساخت اعتبار پنل (خالی = خودکار + نمایش یک‌باره به مدیر)
		if ( $tid && class_exists( 'DSupp_Panel' ) ) {
			DSupp_Panel::save_admin_fields( $tid, 'add' );
		}
		wp_safe_redirect( $this->suppliers_url( 'added' ) );
		exit;
	}

	/** ویرایش تامین‌کننده موجود: نام + شماره تماس + آدرس (+ همگام‌سازی نام دنورمال روی محصولات) */
	public function handle_edit_supplier() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'دسترسی غیرمجاز' );
		}
		$tid   = isset( $_POST['dsupp_edit_id'] ) ? absint( wp_unslash( $_POST['dsupp_edit_id'] ) ) : 0;
		$nonce = isset( $_POST['_wpnonce'] ) ? sanitize_key( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		if ( ! $tid || '' === $nonce || ! wp_verify_nonce( $nonce, 'dsupp_edit_supplier_' . $tid ) ) {
			wp_die( 'نشست نامعتبر است.' );
		}
		$name = isset( $_POST['dsupp_name'] ) ? sanitize_text_field( wp_unslash( $_POST['dsupp_name'] ) ) : '';
		if ( '' === $name ) {
			wp_safe_redirect( $this->suppliers_url( 'empty' ) );
			exit;
		}
		// نام تکراری؟ (به‌جز خود همین تامین‌کننده)
		if ( function_exists( 'term_exists' ) ) {
			$ex = term_exists( $name, DSUPP_TAX );
			$ex = is_array( $ex ) ? (int) ( $ex['term_id'] ?? 0 ) : (int) $ex;
			if ( $ex && $ex !== $tid ) {
				wp_safe_redirect( $this->suppliers_url( 'dup' ) );
				exit;
			}
		}
		if ( function_exists( 'wp_update_term' ) ) {
			wp_update_term( $tid, DSUPP_TAX, array( 'name' => $name ) );
		}
		if ( function_exists( 'update_term_meta' ) ) {
			$phone = self::norm_tel( sanitize_text_field( wp_unslash( $_POST['dsupp_phone'] ?? '' ) ) );
			$addr  = self::cut( sanitize_textarea_field( wp_unslash( $_POST['dsupp_addr'] ?? '' ) ), 300 );
			$sin = self::jstr_to_ts( (string) wp_unslash( $_POST['dsupp_since'] ?? '' ) );
			$sraw = trim( (string) wp_unslash( $_POST['dsupp_since'] ?? '' ) );
			if ( $sin ) { update_term_meta( $tid, '_dsupp_since', $sin ); } elseif ( '' === $sraw ) { delete_term_meta( $tid, '_dsupp_since' ); } // نامعتبر: مقدار قبلی حفظ می‌شود
			$bd    = DSupp_Signup::norm_birth( (string) wp_unslash( $_POST['dsupp_birth'] ?? '' ) );
			if ( '' !== $bd ) { update_term_meta( $tid, DSUPP_META_BIRTH, $bd ); } elseif ( function_exists( 'delete_term_meta' ) ) { delete_term_meta( $tid, DSUPP_META_BIRTH ); }
			if ( '' !== $phone ) {
				update_term_meta( $tid, DSUPP_META_PHONE, $phone );
			} elseif ( function_exists( 'delete_term_meta' ) ) {
				delete_term_meta( $tid, DSUPP_META_PHONE );
			}
			if ( '' !== $addr ) {
				update_term_meta( $tid, DSUPP_META_ADDR, $addr );
			} elseif ( function_exists( 'delete_term_meta' ) ) {
				delete_term_meta( $tid, DSUPP_META_ADDR );
			}
		}
		// همگام‌سازی نام دنورمال روی محصولات متصل (ستون لیست محصولات از این متا می‌خواند)
		$ids = get_posts( array(
			'post_type'      => 'product',
			'post_status'    => 'any',
			'fields'         => 'ids',
			'posts_per_page' => 500,
			'meta_key'       => DSUPP_META_TID,
			'meta_value'     => $tid,
		) );
		foreach ( (array) $ids as $pid ) {
			update_post_meta( (int) $pid, DSUPP_META_TNAME, $name );
		}
		// v2.0.0 — فیلدهای پنل (نام کاربری/گذرواژه/کارت/شبا)
		if ( class_exists( 'DSupp_Panel' ) ) {
			DSupp_Panel::save_admin_fields( $tid, 'edit' );
		}
		wp_safe_redirect( $this->suppliers_url( 'edited' ) );
		exit;
	}

	public function handle_del_supplier() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'دسترسی غیرمجاز' );
		}
		$tid = isset( $_GET['supplier'] ) ? absint( $_GET['supplier'] ) : 0;
		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_key( wp_unslash( $_GET['_wpnonce'] ) ) : '';
		if ( ! $tid || '' === $nonce || ! wp_verify_nonce( $nonce, 'dsupp_del_supplier_' . $tid ) ) {
			wp_die( 'نشست نامعتبر است.' );
		}
		if ( function_exists( 'wp_delete_term' ) ) {
			wp_delete_term( $tid, DSUPP_TAX ); // اتصال به محصولات هم پاک می‌شود
		}
		self::clear_supplier_meta( $tid ); // پاک‌سازی متاهای دنورمال
		wp_safe_redirect( $this->suppliers_url( 'deleted' ) );
		exit;
	}

	/** حذف متاهای دنورمال یک تامین‌کننده، از روی همه محصولاتش */
	public static function clear_supplier_meta( $term_id ) {
		$ids = get_posts( array(
			'post_type'      => 'product',
			'post_status'    => 'any',
			'fields'         => 'ids',
			'posts_per_page' => 500,
			'meta_key'       => DSUPP_META_TID,
			'meta_value'     => (int) $term_id,
		) );
		foreach ( (array) $ids as $pid ) {
			delete_post_meta( $pid, DSUPP_META_TID );
			delete_post_meta( $pid, DSUPP_META_TNAME );
			delete_post_meta( $pid, DSUPP_META_TSLUG );
		}
	}

	private function suppliers_url( $msg = '' ) {
		$args = array( 'page' => 'dsupp-suppliers' );
		if ( $msg ) {
			$args['dsupp_msg'] = $msg;
		}
		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	/* ------------------------------------------------------------------
	 * خروجی اکسل استعلام قیمت (موارد ۷ و ۸)
	 * ---------------------------------------------------------------- */

	public function handle_export() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'دسترسی غیرمجاز' );
		}
		$tid = isset( $_GET['supplier'] ) ? absint( $_GET['supplier'] ) : 0;
		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_key( wp_unslash( $_GET['_wpnonce'] ) ) : '';
		if ( ! $tid || '' === $nonce || ! wp_verify_nonce( $nonce, 'dsupp_export_' . $tid ) ) {
			wp_die( 'نشست نامعتبر است.' );
		}
		$name = self::term_name( $tid );
		$rows = self::export_rows( $tid );
		if ( ! $rows ) {
			wp_die( 'محصولی به این تامین‌کننده متصل نیست — چیزی برای خروجی نیست.' );
		}
		$headers = array( 'نام محصول', 'قیمت قبل (ثبت‌شده فعلی)', 'قیمت جدید' ); // مورد ۷ — سومین ستون عمداً خالی می‌ماند
		$fname   = 'suppliers-' . ( sanitize_title( $name ) ? sanitize_title( $name ) : 'supplier' ) . '-' . gmdate( 'Y-m-d' ) . '.xlsx';
		DSupp_Xlsx::download( $fname, $headers, $rows, 'محصولات ' . ( $name ? $name : 'تامین‌کننده' ) );
	}

	/** سطرهای خروجی: [نام محصول, قیمت تامین فعلی(←فالبک قیمت محصول), ''] */
	public static function export_rows( $term_id ) {
		$q = new WP_Query( array(
			'post_type'      => 'product',
			'post_status'    => array( 'publish', 'private' ),
			'posts_per_page' => 2000,
			'no_found_rows'  => true,
			'tax_query'      => array(
				array(
					'taxonomy' => DSUPP_TAX,
					'field'    => 'term_id',
					'terms'    => array( (int) $term_id ),
				),
			),
		) );
		$rows = array();
		foreach ( (array) $q->posts as $p ) {
			$pid = isset( $p->ID ) ? (int) $p->ID : 0;
			if ( ! $pid ) {
				continue;
			}
			$title = isset( $p->post_title ) ? (string) $p->post_title : ( function_exists( 'get_the_title' ) ? (string) get_the_title( $pid ) : (string) $pid );
			$price = self::norm_num( get_post_meta( $pid, DSUPP_META_COST, true ) );
			if ( '' === $price ) {
				$price = self::norm_num( get_post_meta( $pid, '_regular_price', true ) );
			}
			if ( '' === $price ) {
				$price = self::norm_num( get_post_meta( $pid, '_price', true ) );
			}
			$rows[] = array( $title, $price, '' ); // ستون سوم خالی — محل نوشتن قیمت‌های استعلام جدید
		}
		return $rows;
	}
}

/**
 * سازنده مینیمال فایل XLSX (بدون وابستگی خارجی — Zip/XML خام)
 * + تنظیمات چاپ A4 (کاغذ A4، عمودی، Fit-to-Width) و نمایش راست‌به‌چپ
 */
final class DSupp_Xlsx {

	private static function esc( $s ) {
		return htmlspecialchars( (string) $s, ENT_QUOTES | ENT_XML1, 'UTF-8' );
	}

	private static function col_letters() {
		return array( 'A', 'B', 'C' );
	}

	/** @return array<string,string> مسیر داخل زیپ ← محتوای XML */
	public static function build_parts( array $headers, array $rows, $sheet_name = 'Sheet1' ) {
		$letters = self::col_letters();

		// سطر هدر + سطرهای داده
		$sheet_rows = '';
		$r          = 1;
		$cells      = '';
		foreach ( $headers as $i => $h ) {
			$cells .= '<c r="' . $letters[ $i ] . $r . '" t="inlineStr" s="1"><is><t>' . self::esc( $h ) . '</t></is></c>';
		}
		$sheet_rows .= '<row r="' . $r . '" ht="24" customHeight="1">' . $cells . '</row>';
		foreach ( $rows as $row ) {
			$r++;
			$cells = '';
			// ستون ۱: نام (متن)
			$cells .= '<c r="A' . $r . '" t="inlineStr" s="2"><is><t>' . self::esc( (string) ( $row[0] ?? '' ) ) . '</t></is></c>';
			// ستون ۲: قیمت فعلی (عددی)
			$num = (string) ( $row[1] ?? '' );
			if ( '' !== $num && is_numeric( $num ) ) {
				$cells .= '<c r="B' . $r . '" s="2"><v>' . self::esc( $num ) . '</v></c>';
			} else {
				$cells .= '<c r="B' . $r . '" s="2"/>';
			}
			// ستون ۳: قیمت جدید — همیشه خالی (محل استعلام جدید)
			$cells .= '<c r="C' . $r . '" s="2"/>';
			$sheet_rows .= '<row r="' . $r . '">' . $cells . '</row>';
		}

		$sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' .
			'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">' .
			'<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>' .
			'<dimension ref="A1:C' . max( 1, $r ) . '"/>' .
			'<sheetViews><sheetView workbookViewId="0" rightToLeft="1"/></sheetViews>' .
			'<sheetFormatPr defaultRowHeight="16"/>' .
			'<cols><col min="1" max="1" width="44" customWidth="1"/><col min="2" max="3" width="22" customWidth="1"/></cols>' .
			'<sheetData>' . $sheet_rows . '</sheetData>' .
			'<printOptions horizontalCentered="1"/>' .
			'<pageMargins left="0.4" right="0.4" top="0.6" bottom="0.6" header="0.3" footer="0.3"/>' .
			'<pageSetup paperSize="9" orientation="portrait" fitToWidth="1" fitToHeight="0"/>' .
			'</worksheet>';

		$types = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' .
			'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">' .
			'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>' .
			'<Default Extension="xml" ContentType="application/xml"/>' .
			'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>' .
			'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>' .
			'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>' .
			'</Types>';

		$rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' .
			'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' .
			'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>' .
			'</Relationships>';

		$workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' .
			'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">' .
			'<sheets><sheet name="' . self::esc( mb_substr( (string) $sheet_name, 0, 31 ) ) . '" sheetId="1" r:id="rId1"/></sheets>' .
			'</workbook>';

		$wb_rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' .
			'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' .
			'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>' .
			'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>' .
			'</Relationships>';

		$styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' .
			'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">' .
			'<fonts count="2">' .
			'<font><sz val="11"/><name val="Tahoma"/></font>' .
			'<font><b/><sz val="11"/><name val="Tahoma"/></font>' .
			'</fonts>' .
			'<fills count="3">' .
			'<fill><patternFill patternType="none"/></fill>' .
			'<fill><patternFill patternType="gray125"/></fill>' .
			'<fill><patternFill patternType="solid"><fgColor rgb="FFE8F0E9"/><bgColor indexed="64"/></patternFill></fill>' .
			'</fills>' .
			'<borders count="2">' .
			'<border><left/><right/><top/><bottom/><diagonal/></border>' .
			'<border>' .
			'<left style="thin"><color rgb="FF444444"/></left>' .
			'<right style="thin"><color rgb="FF444444"/></right>' .
			'<top style="thin"><color rgb="FF444444"/></top>' .
			'<bottom style="thin"><color rgb="FF444444"/></bottom>' .
			'<diagonal/></border>' .
			'</borders>' .
			'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>' .
			'<cellXfs count="3">' .
			'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>' .
			'<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>' .
			'<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>' .
			'</cellXfs>' .
			'</styleSheet>';

		return array(
			'[Content_Types].xml'      => $types,
			'_rels/.rels'              => $rels,
			'xl/workbook.xml'          => $workbook,
			'xl/_rels/workbook.xml.rels' => $wb_rels,
			'xl/styles.xml'            => $styles,
			'xl/worksheets/sheet1.xml' => $sheet,
		);
	}

	/** ساخت فایل و ارسال برای دانلود */
	public static function download( $filename, array $headers, array $rows, $sheet_name = 'Sheet1' ) {
		$parts = self::build_parts( $headers, $rows, $sheet_name );

		if ( ! class_exists( 'PclZip' ) ) {
			$pclzip = ABSPATH . 'wp-admin/includes/class-pclzip.php';
			if ( file_exists( $pclzip ) ) {
				require_once $pclzip;
			}
		}
		if ( ! class_exists( 'PclZip' ) ) {
			wp_die( 'خطا در ساخت فایل اکسل: کتابخانه فشرده‌سازی وردپرس (PclZip) در دسترس نیست.' );
		}

		$tmp = function_exists( 'wp_tempnam' ) ? wp_tempnam( $filename ) : tempnam( sys_get_temp_dir(), 'dsupp' );
		if ( ! $tmp ) {
			wp_die( 'خطا در ساخت فایل موقت.' );
		}
		$zip   = new PclZip( $tmp );
		$files = array();
		foreach ( $parts as $path => $content ) {
			$files[] = array(
				PCLZIP_ATT_FILE_NAME    => $path,
				PCLZIP_ATT_FILE_CONTENT => $content,
			);
		}
		$list = $zip->create( $files );
		if ( ! $list ) {
			@unlink( $tmp );
			wp_die( 'خطا در ساخت فایل اکسل.' );
		}

		nocache_headers();
		header( 'Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' );
		header( 'Content-Disposition: attachment; filename="' . rawurlencode( $filename ) . '"' );
		header( 'Content-Length: ' . filesize( $tmp ) );
		readfile( $tmp );
		@unlink( $tmp );
		exit;
	}
}

/* ==================================================================
 * پنل تامین‌کننده (v2.0.0) — ۱۳ مورد درخواست کاربر:
 * ۱) ورود مستقل هر تامین‌کننده با نام کاربری/گذرواژه (نشست ترنزینت ۱۲ساعته، بدون کاربر وردپرس)
 * ۲) ثبت محصول + قیمت در پنل  ۳) انتشار فقط با تأیید مدیر مرکز  ۴) قیمت به متای مشترک «قیمت تامین‌کننده»
 * ۵) صفحه قیمت‌گذاری مرکز با فرمول per-supplier (درصد/مبلغ ثابت/ضریب) ← قیمت نهایی محصول
 * ۶) سفارش‌های تامین‌کننده در پنل: قبول=«تحویل پست شده» + کد رهگیری=«تکمیل شده» (متای مشترک رهگیری هسته)
 * ۷) گزارش عودت/مرجوعی از اپراتور مرکز به پنل تامین‌کننده
 * ۸/۹) حریم خصوصی دوطرفه: تامین‌کننده فقط داده خودش را می‌بیند؛ فروشنده هم هیچ داده تامین‌کننده‌ای نمی‌بیند
 * ۱۰) مالی: شماره کارت/شبا + لیست واریزی‌های مرکز + صفحه ثبت واریزی/مستندات در پیشخوان
 * ۱۱) کد کوتاه [dastyar_supplier_panel]  ۱۲) گرافیک هماهنگ قالب  ۱۳) نمودار و آمار فروش (SVG بدون کتابخانه)
 * ================================================================= */
final class DSupp_Panel {

	const SESS_TTL = 43200;               // ۱۲ ساعت
	const COOKIE   = 'dsupp_sess';        // نام کوکی نشست
	const OPT_PAY  = 'dsupp_payments';    // واریزی‌های مرکز به تامین‌کننده‌ها
	const OPT_RMA  = 'dsupp_rma_reports'; // گزارش‌های عودت/مرجوعی مرکز به تامین‌کننده‌ها
	const CAP      = 'manage_woocommerce';
	const ROLE     = 'dsupp_supplier';      // v2.1.0 — نقش کاربری وردپرس «تامین‌کننده»
	const OPT_REFERRAL = 'dsupp_order_referral'; // v2.1.3 — yes/no ارجاع سفارش به تامین‌کننده (پیش‌فرض yes = رفتار قبلی)

	protected static $booted = false;

	public static function boot() {
		if ( self::$booted ) { return; }
		self::$booted = true;

		// v2.1.0 — نقش «تامین‌کننده» + محدودیت‌های امنیتی حساب تامین‌کننده
		add_action( 'update_post_meta', array( 'DSupp', 'hist_before' ), 10, 4 );
		add_action( 'added_post_meta', array( 'DSupp', 'hist_added' ), 10, 4 );
		add_action( 'deleted_post_meta', array( 'DSupp', 'hist_deleted' ), 10, 4 );
		add_action( 'init', array( __CLASS__, 'register_role' ), 1 );
		add_action( 'admin_init', array( __CLASS__, 'maybe_block_admin' ) );
		add_filter( 'show_admin_bar', array( __CLASS__, 'maybe_hide_admin_bar' ) );

		// پنل فرانت (کد کوتاه) + پردازش فرم‌های فرانت روی init
		// (v2.1.2 — حیاتی:) اولویت ۲۰، یعنی حتماً «بعد از» ثبت تاکسونومی dsupp_supplier در init اولویت ۱۰؛
		// در غیر این صورت get_terms روی فرانت WP_Error می‌دهد ← لیست تامین‌کننده‌ها خالی ← ورود همیشه «پیوند نشده»/«اشتباه» می‌شد
		add_action( 'init', array( __CLASS__, 'front_posts' ), 20 );
		add_shortcode( 'dastyar_supplier_panel', array( __CLASS__, 'shortcode' ) );
		// v3.1.0 — قیمت تمام‌شدهٔ مرکز برای محصول تامین‌کننده (تومان) = هزینهٔ تامین‌کننده + سود مرکز؛ فرمول قیمت فروشنده روی همین اعمال می‌شود
		add_filter( 'dastyar_base_cost_override', array( __CLASS__, 'cost_override' ), 10, 2 );

		// صفحات پیشخوان مرکز — (v2.2.0) اولویت ۱۵: بلافاصله بعد از ثبت منوی مادر «dastyar» (اولویت ۱۰)
		// و آیتم‌های خود هسته، تا خوشهٔ «تامین‌کننده» درست کنار «فروشندگان» بنشیند.
		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ), 15 );
		add_action( 'admin_post_dsupp_user_add', array( __CLASS__, 'handle_user_add' ) );
		add_action( 'admin_post_dsupp_user_link', array( __CLASS__, 'handle_user_link' ) ); // v2.1.1 — پیوند دستی (ترمیمی)
		add_action( 'admin_post_dsupp_referral_toggle', array( __CLASS__, 'handle_referral_toggle' ) ); // v2.1.3 — فعال/غیرفعال ارجاع سفارش
		add_action( 'admin_post_dsupp_pricing_save', array( __CLASS__, 'handle_pricing_save' ) );
		add_action( 'admin_post_dsupp_recalc', array( __CLASS__, 'handle_recalc' ) );
		add_action( 'admin_post_dsupp_approve', array( 'DSupp_Products', 'handle_approve' ) );
		add_action( 'admin_post_dsupp_reject', array( 'DSupp_Products', 'handle_reject' ) );
		add_action( 'admin_post_dsupp_changes', array( 'DSupp_Products', 'handle_changes' ) ); // v3.6.0 — درخواست اصلاح
		add_action( 'transition_post_status', array( 'DSupp_Products', 'on_transition' ), 10, 3 ); // انتشار از ویرایشگر ووکامرس هم قیمت را اعمال کند
		add_action( 'admin_notices', array( 'DSupp_Products', 'admin_notice' ) );
		add_action( 'admin_post_dsupp_rma_add', array( __CLASS__, 'handle_rma_add' ) );
		add_action( 'admin_post_dsupp_rma_del', array( __CLASS__, 'handle_rma_del' ) );
		add_action( 'admin_post_dsupp_pay_add', array( __CLASS__, 'handle_pay_add' ) );
		add_action( 'admin_post_dsupp_pay_del', array( __CLASS__, 'handle_pay_del' ) );
	}

	/** (v2.1.3) آیا ارجاع سفارش به تامین‌کننده فعال است؟ (پیش‌فرض فعال = رفتار قبلی — تغییری در رفتار موجود نمی‌دهد) */
	public static function referral_on() {
		return 'no' !== (string) get_option( self::OPT_REFERRAL, 'yes' );
	}

	/* ------------------------------------------------------------------
	 * v2.1.0 — نقش کاربری «تامین‌کننده» و پیوند کاربر ↔ تامین‌کننده
	 * ---------------------------------------------------------------- */

	/** ثبت یک‌باره نقش (فقط read — بدون هیچ دسترسی پیشخوان) */
	public static function register_role() {
		if ( ! get_role( self::ROLE ) ) {
			add_role( self::ROLE, 'تامین‌کننده', array( 'read' => true ) );
		}
	}

	/** کاربر با نقش تامین‌کننده اجازه ورود به پیشخوان وردپرس ندارد (پنل خودش را دارد) */
	public static function maybe_block_admin() {
		if ( ( defined( 'DOING_AJAX' ) && DOING_AJAX ) || ( defined( 'DOING_CRON' ) && DOING_CRON ) ) { return; }
		if ( ! function_exists( 'is_user_logged_in' ) || ! is_user_logged_in() ) { return; }
		$u = function_exists( 'wp_get_current_user' ) ? wp_get_current_user() : null;
		if ( $u && self::user_is_supplier( $u ) && ! current_user_can( 'manage_options' ) ) {
			wp_safe_redirect( home_url( '/' ) );
			exit;
		}
	}

	/** نوار مدیریت برای حساب تامین‌کننده پنهان است */
	public static function maybe_hide_admin_bar( $show ) {
		if ( function_exists( 'is_user_logged_in' ) && is_user_logged_in() ) {
			$u = function_exists( 'wp_get_current_user' ) ? wp_get_current_user() : null;
			if ( $u && self::user_is_supplier( $u ) ) { return false; }
		}
		return $show;
	}

	/** آیا کاربر (WP_User) نقش تامین‌کننده دارد؟ */
	public static function user_is_supplier( $u ) {
		return $u && in_array( self::ROLE, (array) ( $u->roles ?? array() ), true );
	}

	/** شناسه کاربر وردپرس پیوندشده به یک تامین‌کننده (۰ = بدون پیوند) */
	public static function linked_uid( $tid ) {
		return function_exists( 'get_term_meta' ) ? (int) get_term_meta( (int) $tid, DSUPP_META_UID, true ) : 0;
	}

	/** (v2.1.1) نوشتن پیوند در هر دو سمت + پاکسازی پیوندهای قبلی ناسازگار */
	public static function write_link( $uid, $tid ) {
		$uid = (int) $uid;
		$tid = (int) $tid;
		if ( ! $uid || ! $tid ) { return; }
		$prev_uid = self::linked_uid( $tid );
		if ( $prev_uid && $prev_uid !== $uid && function_exists( 'delete_user_meta' ) ) {
			delete_user_meta( $prev_uid, DSUPP_UMETA_TID ); // این تامین‌کننده قبلاً به کاربر دیگری وصل بود
		}
		$prev_tid = function_exists( 'get_user_meta' ) ? (int) get_user_meta( $uid, DSUPP_UMETA_TID, true ) : 0;
		if ( $prev_tid && $prev_tid !== $tid && function_exists( 'delete_term_meta' ) ) {
			delete_term_meta( $prev_tid, DSUPP_META_UID ); // این کاربر قبلاً به تامین‌کننده دیگری وصل بود
		}
		update_term_meta( $tid, DSUPP_META_UID, $uid );
		if ( function_exists( 'update_user_meta' ) ) { update_user_meta( $uid, DSUPP_UMETA_TID, $tid ); }
	}

	/** تامین‌کننده‌ای که این کاربر وردپرس به آن پیوند شده (۰ = هیچ‌کدام) — v2.1.1 دو طرفه می‌خواند و خودترمیم می‌کند */
	public static function tid_by_user_id( $uid ) {
		$uid = (int) $uid;
		if ( ! $uid ) { return 0; }
		// مسیر سریع: متای کاربر (اگر سمت ترم گم شده باشد، بازسازی می‌شود)
		if ( function_exists( 'get_user_meta' ) ) {
			$tid = (int) get_user_meta( $uid, DSUPP_UMETA_TID, true );
			if ( $tid ) {
				foreach ( DSupp::suppliers() as $t ) {
					if ( (int) ( $t->term_id ?? 0 ) === $tid ) {
						if ( self::linked_uid( $tid ) !== $uid ) {
							update_term_meta( $tid, DSUPP_META_UID, $uid ); // خودترمیمی سمت ترم
						}
						return $tid;
					}
				}
			}
		}
		// مسیر اسکن ترم‌ها (اگر سمت کاربر گم شده باشد، بازسازی می‌شود)
		foreach ( DSupp::suppliers() as $t ) {
			$id = isset( $t->term_id ) ? (int) $t->term_id : 0;
			if ( $id && self::linked_uid( $id ) === $uid ) {
				if ( function_exists( 'update_user_meta' ) && (int) get_user_meta( $uid, DSUPP_UMETA_TID, true ) !== $id ) {
					update_user_meta( $uid, DSUPP_UMETA_TID, $id ); // خودترمیمی سمت کاربر
				}
				return $id;
			}
		}
		return 0;
	}

	/** دراپ‌داون کاربران با نقش تامین‌کننده برای فرم افزودن/ویرایش تامین‌کننده */
	public static function user_select_html( $current = 0 ) {
		$current = (int) $current;
		$out     = '<select id="dsupp_user_id" name="dsupp_user_id">';
		$out    .= '<option value="0"' . selected( $current, 0, false ) . '>— بدون پیوند —</option>';
		$users   = function_exists( 'get_users' ) ? get_users( array( 'role' => self::ROLE ) ) : array();
		foreach ( (array) $users as $u ) {
			$uid  = (int) $u->ID;
			$lbl  = (string) ( $u->user_login ?? '' );
			$lbl .= $u->display_name ? ' — ' . (string) $u->display_name : '';
			$out .= '<option value="' . $uid . '"' . selected( $current, $uid, false ) . '>' . esc_html( $lbl ) . '</option>';
		}
		$out .= '</select>';
		return $out;
	}

	/* ------------------------------------------------------------------
	 * خواندن متاهای ترم (فالبک امن)
	 * ---------------------------------------------------------------- */

	public static function username( $tid ) {
		return function_exists( 'get_term_meta' ) ? (string) get_term_meta( (int) $tid, DSUPP_META_USER, true ) : '';
	}

	public static function pass_hash( $tid ) {
		return function_exists( 'get_term_meta' ) ? (string) get_term_meta( (int) $tid, DSUPP_META_HASH, true ) : '';
	}

	public static function card( $tid ) {
		return function_exists( 'get_term_meta' ) ? (string) get_term_meta( (int) $tid, DSUPP_META_CARD, true ) : '';
	}

	public static function sheba( $tid ) {
		return function_exists( 'get_term_meta' ) ? (string) get_term_meta( (int) $tid, DSUPP_META_SHEBA, true ) : '';
	}

	public static function formula( $tid ) {
		$f = function_exists( 'get_term_meta' ) ? get_term_meta( (int) $tid, DSUPP_META_FORMULA, true ) : '';
		$f = is_array( $f ) ? $f : array();
		$t = isset( $f['type'] ) ? (string) $f['type'] : 'percent';
		if ( ! in_array( $t, array( 'percent', 'fixed', 'multiplier' ), true ) ) { $t = 'percent'; }
		return array( 'type' => $t, 'value' => (float) ( $f['value'] ?? 0 ) );
	}

	/* ------------------------------------------------------------------
	 * نرمال‌سازی ورودی‌ها
	 * ---------------------------------------------------------------- */

	/** شماره کارت: فقط رقم (ارقام فارسی هم قبول) */
	public static function norm_card( $raw ) {
		$s = DSupp::norm_num( $raw );
		return (string) preg_replace( '/\D/', '', str_replace( '.', '', (string) $s ) );
	}

	/** شماره شبا: حروف بزرگ + ارقام لاتین؛ اگر ۲۴ رقم خالی بود IR اضافه می‌شود */
	public static function norm_sheba( $raw ) {
		$s = strtoupper( trim( (string) $raw ) );
		$s = strtr( $s, array( '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9', '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9' ) );
		$s = (string) preg_replace( '/[^A-Z0-9]/', '', $s );
		if ( preg_match( '/^\d{24}$/', $s ) ) { $s = 'IR' . $s; }
		return $s;
	}

	public static function is_valid_sheba( $s ) {
		return 1 === preg_match( '/^IR\d{24}$/', (string) $s );
	}

	/** نمایش گروه‌بندی‌شده (خوانا) */
	public static function card_chunked( $card ) {
		$c = self::norm_card( $card );
		return 16 === strlen( $c ) ? implode( '-', str_split( $c, 4 ) ) : $c;
	}

	public static function card_display( $tid ) {
		return self::card_chunked( self::card( $tid ) );
	}

	/** نمایش ماسک‌شده (در پنل، روی مقدار ذخیره‌شده) */
	public static function card_masked( $tid ) {
		$c = self::norm_card( self::card( $tid ) );
		return 16 === strlen( $c ) ? '****-****-****-' . substr( $c, -4 ) : '';
	}

	public static function sheba_display( $tid ) {
		$s = self::sheba( $tid );
		return $s ? wordwrap( $s, 4, ' ', true ) : '';
	}

	/* ------------------------------------------------------------------
	 * ذخیره فیلدهای پنل از فرم پیشخوان (افزودن/ویرایش تامین‌کننده)
	 * ---------------------------------------------------------------- */

	public static function save_admin_fields( $tid, $mode = 'edit' ) {
		$tid = (int) $tid;
		if ( ! $tid || ! function_exists( 'update_term_meta' ) ) { return; }
		$in = wp_unslash( $_POST ); // phpcs:ignore -- دسترسی و نانس در هندلر اصلی بررسی شد

		// نام کاربری
		$u = isset( $in['dsupp_username'] ) ? sanitize_user( (string) $in['dsupp_username'], true ) : '';
		if ( 'add' === $mode ) {
			if ( '' === $u ) { $u = 'sup' . $tid; }
			while ( self::tid_by_username( $u ) ) { $u .= 'x'; } // یکتا شود
			update_term_meta( $tid, DSUPP_META_USER, $u );
		} elseif ( '' !== $u ) {
			$other = self::tid_by_username( $u );
			if ( ! $other || $other === $tid ) {
				update_term_meta( $tid, DSUPP_META_USER, $u );
			}
			// نام کاربری تکراری ← بی‌تغییر می‌ماند (سیاست امن، بدون غافلگیری)
		}
		$final_user = self::username( $tid );

		// گذرواژه
		$p    = isset( $in['dsupp_password'] ) ? trim( (string) $in['dsupp_password'] ) : '';
		$made = '';
		if ( 'add' === $mode && '' === $p ) {
			$p    = wp_generate_password( 10, false, false );
			$made = $p;
		}
		if ( '' !== $p && strlen( $p ) >= 4 && function_exists( 'wp_hash_password' ) ) {
			update_term_meta( $tid, DSUPP_META_HASH, wp_hash_password( $p ) );
		}
		if ( 'add' === $mode && $final_user ) {
			set_transient( 'dsupp_newcred_' . get_current_user_id(), array( 'user' => $final_user, 'pass' => $made ), 120 );
		}

		// v2.1.0 — پیوند کاربر وردپرس (نقش تامین‌کننده): یوزرنیم/پسورد همان کاربر = ورود پنل
		// v2.1.1 — پیوند دوطرفه: سمت کاربر هم ثبت می‌شود + پیوند قبلی پاکسازی می‌شود
		if ( isset( $in['dsupp_user_id'] ) ) {
			$uid  = absint( $in['dsupp_user_id'] );
			$prev = self::linked_uid( $tid );
			if ( $uid ) {
				$wu = function_exists( 'get_userdata' ) ? get_userdata( $uid ) : false;
				if ( $wu && self::user_is_supplier( $wu ) ) {
					self::write_link( $uid, $tid );
				}
				// کاربر بدون نقش تامین‌کننده ← بی‌تغییر (سیاست امن)
			} else {
				delete_term_meta( $tid, DSUPP_META_UID ); // «بدون پیوند» انتخاب شد
				if ( $prev && function_exists( 'delete_user_meta' ) ) { delete_user_meta( $prev, DSUPP_UMETA_TID ); }
			}
		}

		// کارت (خالی = پاکسازی؛ غیر ۱۶ رقم = بی‌تغییر)
		if ( isset( $in['dsupp_card'] ) ) {
			$c = self::norm_card( $in['dsupp_card'] );
			if ( '' === $c ) { delete_term_meta( $tid, DSUPP_META_CARD ); }
			elseif ( 16 === strlen( $c ) ) { update_term_meta( $tid, DSUPP_META_CARD, $c ); }
		}
		// شبا (خالی = پاکسازی؛ نامعتبر = بی‌تغییر)
		if ( isset( $in['dsupp_sheba'] ) ) {
			$s = self::norm_sheba( $in['dsupp_sheba'] );
			if ( '' === $s ) { delete_term_meta( $tid, DSUPP_META_SHEBA ); }
			elseif ( self::is_valid_sheba( $s ) ) { update_term_meta( $tid, DSUPP_META_SHEBA, $s ); }
		}
	}

	/* ------------------------------------------------------------------
	 * نشست ورود پنل (مستقل از کاربران وردپرس)
	 * ---------------------------------------------------------------- */

	public static function tid_by_username( $u ) {
		$u = (string) $u;
		if ( '' === $u ) { return 0; }
		foreach ( DSupp::suppliers() as $t ) {
			$id = isset( $t->term_id ) ? (int) $t->term_id : 0;
			if ( $id && self::username( $id ) === $u ) { return $id; }
		}
		return 0;
	}

	public static function set_cookie( $name, $val, $exp ) {
		if ( defined( 'DSUPP_PANEL_TESTING' ) ) {
			$GLOBALS['__dsupp_cookies'][ $name ] = $val;
			return;
		}
		if ( ! headers_sent() ) {
			@setcookie( $name, $val, $exp, defined( 'COOKIEPATH' ) && COOKIEPATH ? COOKIEPATH : '/', defined( 'COOKIE_DOMAIN' ) ? COOKIE_DOMAIN : '', function_exists( 'is_ssl' ) && is_ssl(), true );
		}
	}

	public static function start_session( $tid ) {
		$token = wp_generate_password( 40, false, false );
		set_transient( 'dsupp_sess_' . $token, (int) $tid, self::SESS_TTL );
		self::set_cookie( self::COOKIE, $token, time() + self::SESS_TTL );
	}

	public static function kill_session() {
		$tid   = 0;
		$token = self::sess_token();
		if ( $token ) {
			delete_transient( 'dsupp_sess_' . $token );
			delete_transient( DSupp_Signup::SESS . $token );
		}
		self::set_cookie( self::COOKIE, '', time() - 3600 );
		return $tid;
	}

	public static function sess_token() {
		$t = isset( $_COOKIE[ self::COOKIE ] ) ? (string) $_COOKIE[ self::COOKIE ] : '';
		return (string) preg_replace( '/[^A-Za-z0-9]/', '', $t );
	}

	public static function current_tid() {
		$token = self::sess_token();
		if ( '' === $token ) { return 0; }
		$tid = get_transient( 'dsupp_sess_' . $token );
		return (int) $tid;
	}

	/* ------------------------------------------------------------------
	 * قیمت‌گذاری (مورد ۵) — موتور فرمول + اعمال روی محصول
	 * ---------------------------------------------------------------- */

	/** قیمت نهایی از روی هزینه تامین‌کننده و فرمول — خروجی گردِ رو به بالای ۱۰۰۰ تومان */
	public static function price_final( $cost, $formula ) {
		$c = (float) DSupp::norm_num( $cost );
		if ( $c <= 0 ) { return 0.0; }
		$t = is_array( $formula ) && isset( $formula['type'] ) ? (string) $formula['type'] : 'percent';
		$v = is_array( $formula ) ? (float) ( $formula['value'] ?? 0 ) : 0.0;
		if ( 'fixed' === $t ) {
			$raw = $c + $v;
		} elseif ( 'multiplier' === $t ) {
			$raw = $c * max( 0.0, $v );
		} else {
			$raw = $c * ( 1 + $v / 100 );
		}
		$raw = round( $raw, 4 ); // v3.6.0 — خطای اعشار شناور (۹۰۰٬۰۰۰×۱٫۱ = ۹۹۰٬۰۰۰٫۰۰۰۰۰۰۱) نباید یک پله به بالا گرد شود
		if ( $raw >= 1000 ) {
			$raw = ceil( round( $raw / 1000, 6 ) ) * 1000;
		} else {
			$raw = ceil( $raw );
		}
		return (float) $raw;
	}

	const OPT_GLOBAL = 'dsupp_global_markup'; // v3.0.0 — قانون همگانی سود: array(type,value)

	/**
	 * (v3.1.0) فیلتر هستهٔ دستیار: بهای تمام‌شدهٔ مرکز برای محصول تامین‌کننده.
	 * زنجیره: هزینهٔ تامین‌کننده (تومان) ← سود مرکز (محصول ← تامین‌کننده ← همگانی) ← گرد ۱۰۰۰ ← «فرمول قیمت‌گذاری فروشنده» (اختصاصی ← گرید ← سراسری).
	 */
	public static function cost_override( $ov, $product ) {
		if ( ! is_object( $product ) || ! method_exists( $product, 'get_id' ) ) { return $ov; }
		$id  = (int) $product->get_id();
		$own = 0.0; // v3.6.0 — قیمت اختصاصی هر تنوع
		if ( method_exists( $product, 'is_type' ) && $product->is_type( 'variation' ) && method_exists( $product, 'get_parent_id' ) ) {
			$own = (float) DSupp::norm_num( (string) get_post_meta( $id, DSUPP_META_COST, true ) );
			$id  = (int) $product->get_parent_id();
		}
		$tid = $id ? DSupp::product_supplier_id( $id ) : 0;
		if ( ! $tid ) { return $ov; }
		$cost = $own > 0 ? $own : (float) DSupp::norm_num( (string) get_post_meta( $id, DSUPP_META_COST, true ) );
		if ( $cost <= 0 ) { return $ov; }
		$m     = self::resolve_markup( $id, $tid );
		$final = self::price_final( $cost, array( 'type' => $m['type'], 'value' => $m['value'] ) );
		return $final > 0 ? $final : $ov;
	}

	/** قانون همگانی سود (تنظیم‌نشده = ۰٪ و در پیشخوان هشدار داده می‌شود) */
	public static function global_markup() {
		$g = get_option( self::OPT_GLOBAL, null );
		$set = is_array( $g );
		$g = $set ? $g : array();
		$t = isset( $g['type'] ) && in_array( $g['type'], array( 'percent', 'fixed' ), true ) ? (string) $g['type'] : 'percent';
		return array( 'type' => $t, 'value' => (float) ( $g['value'] ?? 0 ), 'configured' => $set );
	}

	/**
	 * سود اعمال‌شده برای یک محصول با اولویت: ۱) سود اختصاصی محصول ۲) قانون تامین‌کننده (اگر >۰) ۳) قانون همگانی.
	 * @return array{type:string,value:float,source:string,source_label:string}
	 */
	public static function resolve_markup( $pid, $tid = 0 ) {
		$m = get_post_meta( (int) $pid, DSUPP_META_MARKUP, true );
		if ( is_array( $m ) && isset( $m['value'] ) && '' !== (string) $m['value'] && in_array( $m['type'] ?? '', array( 'percent', 'fixed' ), true ) ) {
			return array( 'type' => $m['type'], 'value' => (float) $m['value'], 'source' => 'product', 'source_label' => 'سود اختصاصی محصول' );
		}
		if ( $tid ) {
			$f = self::formula( $tid );
			if ( (float) $f['value'] > 0 ) {
				return array( 'type' => $f['type'], 'value' => (float) $f['value'], 'source' => 'supplier', 'source_label' => 'قانون تامین‌کننده' );
			}
		}
		$g = self::global_markup();
		return array( 'type' => $g['type'], 'value' => $g['value'], 'source' => 'global', 'source_label' => 'قانون همگانی' );
	}

	public static function markup_label( $m ) {
		if ( 'fixed' === $m['type'] ) { return number_format( (float) $m['value'] ) . ' تومان ثابت'; }
		if ( 'multiplier' === $m['type'] ) { return '×' . (float) $m['value']; }
		return rtrim( rtrim( number_format( (float) $m['value'], 2 ), '0' ), '.' ) . '٪';
	}

	/** اعمال قیمت نهایی روی محصول (متاهای استاندارد ووکامرس) */
	public static function apply_price( $pid, $tid ) {
		$pid  = (int) $pid;
		$cost = (float) DSupp::norm_num( (string) get_post_meta( $pid, DSUPP_META_COST, true ) );
		if ( ! $pid || $cost <= 0 ) { return false; }
		// v3.6.0 — محصول متغیر: قیمت هر تنوع از قیمت تامین‌کنندهٔ خودش
		$wp = function_exists( 'wc_get_product' ) ? wc_get_product( $pid ) : null;
		if ( $wp && method_exists( $wp, 'is_type' ) && $wp->is_type( 'variable' ) ) {
			$mv  = self::resolve_markup( $pid, $tid );
			$low = 0.0;
			foreach ( $wp->get_children() as $vid ) {
				$vc = (float) DSupp::norm_num( (string) get_post_meta( (int) $vid, DSUPP_META_COST, true ) );
				if ( $vc <= 0 ) { continue; }
				$vf = self::price_final( $vc, array( 'type' => $mv['type'], 'value' => $mv['value'] ) );
				if ( $vf <= 0 ) { continue; }
				update_post_meta( (int) $vid, '_regular_price', (string) $vf );
				update_post_meta( (int) $vid, '_price', (string) $vf );
				update_post_meta( (int) $vid, '_dastyar_supplier_price', (string) $vf );
				$low = ( 0.0 === $low ) ? $vf : min( $low, $vf );
			}
			if ( $low <= 0 ) { return false; }
			if ( class_exists( 'WC_Product_Variable' ) && method_exists( 'WC_Product_Variable', 'sync' ) ) { WC_Product_Variable::sync( $pid ); }
			update_post_meta( $pid, '_dastyar_supplier_price', (string) $low );
			return $low;
		}
		$m     = self::resolve_markup( $pid, $tid );
		$final = self::price_final( $cost, array( 'type' => $m['type'], 'value' => $m['value'] ) );
		if ( $final <= 0 ) { return false; }
		update_post_meta( $pid, '_regular_price', (string) $final );
		update_post_meta( $pid, '_price', (string) $final );
		update_post_meta( $pid, '_dastyar_supplier_price', (string) $final ); // v3.1.0 — هم‌گام با زنجیرهٔ قیمت فروشنده (مثل ستون‌های مرکز)
		return $final;
	}

	/** بازمحاسبه همه محصولات منتشرشده یک تامین‌کننده ← خروجی: تعداد به‌روزشده */
	public static function recalc_supplier( $tid ) {
		$tid = (int) $tid;
		if ( ! $tid || ! function_exists( 'wc_get_products' ) ) { return 0; }
		$products = wc_get_products( array( 'limit' => -1, 'status' => 'publish', 'return' => 'objects' ) );
		$n        = 0;
		foreach ( (array) $products as $p ) {
			$pid = ( is_object( $p ) && method_exists( $p, 'get_id' ) ) ? (int) $p->get_id() : ( is_numeric( $p ) ? (int) $p : 0 );
			if ( ! $pid || DSupp::product_supplier_id( $pid ) !== $tid ) { continue; }
			// گارد دفاعی: حتی اگر کوئری وضعیت را رعایت نکرد، فقط منتشرشده‌ها
			if ( is_object( $p ) && method_exists( $p, 'get_status' ) && 'publish' !== $p->get_status() ) { continue; }
			if ( self::apply_price( $pid, $tid ) ) { $n++; }
		}
		return $n;
	}

	/* ------------------------------------------------------------------
	 * محصولات تامین‌کننده (پنل)
	 * ---------------------------------------------------------------- */

	public static function product_price_cost( $pid ) {
		return (string) get_post_meta( (int) $pid, DSUPP_META_COST, true );
	}

	public static function product_final_price( $pid ) {
		$p = (string) get_post_meta( (int) $pid, '_regular_price', true );
		return $p;
	}

	public static function supplier_products( $tid ) {
		$tid  = (int) $tid;
		$list = function_exists( 'wc_get_products' ) ? wc_get_products( array( 'limit' => -1, 'status' => array( 'publish', 'pending' ), 'return' => 'objects' ) ) : array();
		$out  = array();
		foreach ( (array) $list as $p ) {
			$pid = ( is_object( $p ) && method_exists( $p, 'get_id' ) ) ? (int) $p->get_id() : 0;
			if ( ! $pid || DSupp::product_supplier_id( $pid ) !== $tid ) { continue; }
			$out[] = array(
				'id'     => $pid,
				'name'   => method_exists( $p, 'get_name' ) ? (string) $p->get_name() : '',
				'status' => method_exists( $p, 'get_status' ) ? (string) $p->get_status() : '',
				'cost'   => self::product_price_cost( $pid ),
			);
		}
		return $out;
	}

	/** ثبت محصول جدید از پنل ← وضعیت «در انتظار بررسی» تا تأیید مرکز (مورد ۲ و ۳) */
	public static function submit_product( $tid, $in ) {
		$title = isset( $in['dsupp_title'] ) ? DSupp::cut( sanitize_text_field( $in['dsupp_title'] ), 120 ) : '';
		$price = DSupp::norm_num( $in['dsupp_price'] ?? '' );
		$desc  = isset( $in['dsupp_desc'] ) ? DSupp::cut( sanitize_textarea_field( $in['dsupp_desc'] ), 2000 ) : '';
		if ( '' === $title || '' === (string) $price || (float) $price <= 0 ) {
			return 'bad';
		}
		$pid = (int) wp_insert_post( array(
			'post_type'    => 'product',
			'post_status'  => 'pending',
			'post_title'   => $title,
			'post_content' => $desc,
		), true );
		if ( ! $pid ) { return 'bad'; }
		update_post_meta( $pid, DSUPP_META_COST, (string) $price ); // مورد ۴: همان فیلد «قیمت تامین‌کننده»
		update_post_meta( $pid, DSUPP_META_TID, (int) $tid );
		update_post_meta( $pid, DSUPP_META_TNAME, DSupp::term_name( $tid ) );
		update_post_meta( $pid, DSUPP_META_SUBMITTED, 1 );
		if ( function_exists( 'wp_set_object_terms' ) ) {
			wp_set_object_terms( $pid, array( (int) $tid ), DSUPP_TAX, false );
		}
		return 'prod_pending';
	}

	/** ویرایش محصول خودش (نام/توضیح/قیمت) — اگر منتشر شده، قیمت نهایی دوباره محاسبه می‌شود */
	public static function edit_own_product( $tid, $in ) {
		$pid = isset( $in['dsupp_pid'] ) ? absint( $in['dsupp_pid'] ) : 0;
		if ( ! $pid || DSupp::product_supplier_id( $pid ) !== (int) $tid ) { return 'noorder'; }
		$title = isset( $in['dsupp_title'] ) ? DSupp::cut( sanitize_text_field( $in['dsupp_title'] ), 120 ) : '';
		$price = DSupp::norm_num( $in['dsupp_price'] ?? '' );
		$desc  = isset( $in['dsupp_desc'] ) ? DSupp::cut( sanitize_textarea_field( $in['dsupp_desc'] ), 2000 ) : '';
		if ( '' === $title || '' === (string) $price || (float) $price <= 0 ) { return 'bad'; }
		wp_update_post( array( 'ID' => $pid, 'post_title' => $title, 'post_content' => $desc ) );
		update_post_meta( $pid, DSUPP_META_COST, (string) $price );
		if ( 'publish' === self::product_status( $pid ) ) {
			self::apply_price( $pid, $tid );
		}
		return 'prod_saved';
	}

	/** وضعیت محصول با فالبک (ووکامرس ← هسته) */
	protected static function product_status( $pid ) {
		if ( function_exists( 'wc_get_product' ) ) {
			$p = wc_get_product( (int) $pid );
			if ( $p && method_exists( $p, 'get_status' ) ) { return (string) $p->get_status(); }
		}
		if ( function_exists( 'get_post_status' ) ) {
			$s = get_post_status( (int) $pid );
			if ( $s ) { return (string) $s; }
		}
		return '';
	}

	/** حذف فقط برای «در انتظار تأیید» (محصول منتشرشده را مرکز مدیریت می‌کند) */
	public static function delete_own_product( $tid, $pid ) {
		$pid = (int) $pid;
		if ( ! $pid || DSupp::product_supplier_id( $pid ) !== (int) $tid ) { return 'noorder'; }
		$st = self::product_status( $pid );
		if ( '' !== $st && 'pending' !== $st ) { return 'cant'; }
		wp_trash_post( $pid );
		return 'prod_deleted';
	}

	/* ------------------------------------------------------------------
	 * سفارش‌های تامین‌کننده (مورد ۶)
	 * ---------------------------------------------------------------- */

	/** آیتم‌های سفارش که محصولشان متعلق به این تامین‌کننده است + جمع سهم او */
	public static function order_own_rows( $order, $tid ) {
		$items = is_object( $order ) && method_exists( $order, 'get_items' ) ? $order->get_items() : array();
		$mine  = array();
		$sum   = 0.0;
		foreach ( (array) $items as $it ) {
			$pid = ( is_object( $it ) && method_exists( $it, 'get_product_id' ) ) ? (int) $it->get_product_id() : 0;
			if ( ! $pid || DSupp::product_supplier_id( $pid ) !== (int) $tid ) { continue; }
			$mine[] = $it;
			$sum   += (float) ( ( is_object( $it ) && method_exists( $it, 'get_total' ) ) ? $it->get_total() : 0 );
		}
		return array( $mine, $sum );
	}

	/** (v3.0.0) سفارش‌های این تامین‌کننده — بر پایهٔ زیرسفارش؛ هر ردیف: order, oid, sub, total(میزان فروشِ مهرشده) */
	public static function supplier_orders( $tid ) {
		return DSupp_Orders::supplier_rows( $tid );
	}

	/** (v3.0.0) قبول سفارش حذف شد: سفارش ثبت‌شده مستقیم اجرا می‌شود. نام برای سازگاری باقی مانده. */
	public static function accept_order( $tid, $oid ) {
		return 'badstate';
	}

	/** کد رهگیری ← زیرسفارش (مطابق تنظیم مرکز: تکمیل شده یا تحویل به پست) */
	public static function track_order( $tid, $oid, $code, $carrier = '' ) {
		return DSupp_Orders::track( $tid, $oid, $code, $carrier );
	}

	public static function norm_tracking( $raw ) {
		$s = trim( (string) $raw );
		$s = strtr( $s, array( '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9', '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9' ) );
		$s = (string) preg_replace( '/[^A-Za-z0-9\-]/', '', strtoupper( $s ) ); // فقط حروف/رقم/خط‌تیره
		return DSupp::cut( $s, 40 );
	}

	/* ------------------------------------------------------------------
	 * مرجوعی (مورد ۷) + واریزی‌ها (مورد ۱۰) — ذخیره‌سازی مشترک مرکز/پنل
	 * ---------------------------------------------------------------- */

	public static function rma_rows( $tid = 0 ) {
		$rows = (array) get_option( self::OPT_RMA, array() );
		$rows = array_values( array_filter( $rows, 'is_array' ) );
		if ( $tid ) {
			$tid  = (int) $tid;
			$rows = array_values( array_filter( $rows, function( $r ) use ( $tid ) { return (int) ( $r['tid'] ?? 0 ) === $tid; } ) );
		}
		return $rows;
	}

	public static function add_rma( $tid, $order_id, $reason, $amount, $note ) {
		$rows   = self::rma_rows();
		$rows[] = array(
			'id'      => time() . rand( 100, 999 ),
			'tid'     => (int) $tid,
			'order'   => (int) $order_id,
			'reason'  => DSupp::cut( (string) $reason, 200 ),
			'amount'  => (float) DSupp::norm_num( $amount ),
			'note'    => DSupp::cut( (string) $note, 300 ),
			'time'    => time(),
		);
		$rows = array_slice( $rows, -300 );
		update_option( self::OPT_RMA, $rows, false );
		DSupp_Inbox::on_rma( $tid, $order_id, (float) DSupp::norm_num( $amount ) ); // v3.7.0 — پیامک ثبت مرجوعی
	}

	public static function del_rma( $id ) {
		$id   = (string) $id;
		$rows = array_values( array_filter( self::rma_rows(), function( $r ) use ( $id ) { return (string) ( $r['id'] ?? '' ) !== $id; } ) );
		update_option( self::OPT_RMA, $rows, false );
	}

	public static function pay_rows( $tid = 0 ) {
		$rows = (array) get_option( self::OPT_PAY, array() );
		$rows = array_values( array_filter( $rows, 'is_array' ) );
		if ( $tid ) {
			$tid  = (int) $tid;
			$rows = array_values( array_filter( $rows, function( $r ) use ( $tid ) { return (int) ( $r['tid'] ?? 0 ) === $tid; } ) );
		}
		return $rows;
	}

	public static function add_payment( $tid, $amount, $ref, $note, $doc = 0, $time = 0 ) {
		$rows   = self::pay_rows();
		$rows[] = array(
			'id'   => time() . rand( 100, 999 ),
			'tid'  => (int) $tid,
			'amt'  => (float) DSupp::norm_num( $amount ),
			'ref'  => DSupp::cut( (string) $ref, 60 ),
			'note' => DSupp::cut( (string) $note, 200 ),
			'time' => $time ? (int) $time : time(),
			'doc'  => (int) $doc,
		);
		$rows = array_slice( $rows, -300 );
		update_option( self::OPT_PAY, $rows, false );
	}

	public static function del_payment( $id ) {
		$id   = (string) $id;
		$rows = array_values( array_filter( self::pay_rows(), function( $r ) use ( $id ) { return (string) ( $r['id'] ?? '' ) !== $id; } ) );
		update_option( self::OPT_PAY, $rows, false );
	}

	public static function payments_sum( $tid ) {
		$s = 0.0;
		foreach ( self::pay_rows( $tid ) as $r ) { $s += (float) ( $r['amt'] ?? 0 ); }
		return $s;
	}

	/* ------------------------------------------------------------------
	 * آمار و نمودار (مورد ۱۳)
	 * ---------------------------------------------------------------- */

	public static function sales_stats( $tid ) {
		return DSupp_Orders::stats( $tid );
	}

	/** نمودار میله‌ای SVG درون‌خطی (بدون کتابخانه خارجی — سازگار با حریم خصوصی و سرعت) */
	public static function chart_svg( $months ) {
		$vals  = array_values( (array) $months );
		$keys  = array_keys( (array) $months );
		$max   = max( 1, max( array_map( 'floatval', $vals ?: array( 0 ) ) ) );
		$w     = 560; $h = 200; $base = 160; $top = 26;
		$n     = max( 1, count( $vals ) );
		$slot  = ( $w - 40 ) / $n;
		$bw    = min( 54, $slot - 18 );
		$svg   = '<svg viewBox="0 0 ' . $w . ' ' . $h . '" width="100%" height="auto" role="img" aria-label="نمودار فروش شش ماه اخیر" style="display:block">';
		$svg  .= '<line x1="20" y1="' . $base . '" x2="' . ( $w - 10 ) . '" y2="' . $base . '" stroke="#dfe3ec" stroke-width="1"/>';
		foreach ( $vals as $i => $v ) {
			$v   = (float) $v;
			$bh  = $v > 0 ? max( 3, ( $v / $max ) * ( $base - $top ) ) : 3;
			$x   = 20 + $i * $slot + ( $slot - $bw ) / 2;
			$y   = $base - $bh;
			$lab = DSupp::jdate( 'Y/m', strtotime( $keys[ $i ] . '-01' ) );
			$svg .= '<g>';
			$svg .= '<rect x="' . round( $x, 1 ) . '" y="' . round( $y, 1 ) . '" width="' . round( $bw, 1 ) . '" height="' . round( $bh, 1 ) . '" rx="6" fill="' . ( $v > 0 ? '#17a16d' : '#e8ebf1' ) . '"><title>' . esc_html( self::money( $v ) ) . '</title></rect>';
			if ( $v > 0 ) {
				$svg .= '<text x="' . round( $x + $bw / 2, 1 ) . '" y="' . round( $y - 6, 1 ) . '" text-anchor="middle" font-size="10" fill="#242536">' . esc_html( self::money_short( $v ) ) . '</text>';
			}
			$svg .= '<text x="' . round( $x + $bw / 2, 1 ) . '" y="' . ( $base + 18 ) . '" text-anchor="middle" fill="#8a8fa3">' . esc_html( $lab ) . '</text>';
			$svg .= '</g>';
		}
		$svg .= '</svg>';
		return $svg;
	}

	/** قالب‌بندی مبلغ برای نمایش */
	public static function money( $n ) {
		return number_format( (float) $n ) . ' تومان';
	}

	/** نمایش فشرده مبلغ روی نمودار: ۱۲٫۵م (میلیون) / ۸۰۰هـ (هزار) */
	public static function money_short( $n ) {
		$n = (float) $n;
		if ( $n >= 1000000000 ) { return rtrim( rtrim( number_format( $n / 1000000000, 1 ), '0' ), '.' ) . ' میلیارد'; }
		if ( $n >= 1000000 ) { return rtrim( rtrim( number_format( $n / 1000000, 1 ), '0' ), '.' ) . 'م'; }
		if ( $n >= 1000 ) { return number_format( (float) round( $n / 1000 ), 0 ) . 'هـ'; }
		return number_format( $n );
	}

	/* ------------------------------------------------------------------
	 * پردازش فرم‌های فرانت پنل (روی init — صفحه عادی با کد کوتاه)
	 * ---------------------------------------------------------------- */

	public static function front_posts() {
		if ( empty( $_POST['dsupp_action'] ) ) { return; } // phpcs:ignore
		$act = sanitize_key( wp_unslash( $_POST['dsupp_action'] ) );
		$in  = wp_unslash( $_POST ); // phpcs:ignore

		// v3.1.0 — ثبت‌نام عمومی تامین‌کننده و اصلاح درخواست ردشده (بدون نیاز به نشست تامین‌کننده)
		if ( 'signup' === $act ) { DSupp_Signup::handle_signup( $in ); return; }
		if ( 'app_resubmit' === $act ) { DSupp_Signup::handle_resubmit( $in ); return; }
		// v3.6.0 — ورود با کد پیامکی (OTP)
		if ( 'otp_send' === $act ) { DSupp_OTP::handle_send( $in ); return; }
		if ( 'otp_verify' === $act ) { DSupp_OTP::handle_verify( $in ); return; }
		if ( 'otp_reset' === $act ) { DSupp_OTP::handle_reset( $in ); return; }

		if ( 'login' === $act ) {
			$nonce = isset( $in['_wpnonce'] ) ? sanitize_key( $in['_wpnonce'] ) : '';
			if ( '' === $nonce || ! wp_verify_nonce( $nonce, 'dsupp_login' ) ) {
				self::back_front( 'bad' );
			}
			// v3.6.0 — اگر مرکز «فقط کد پیامکی» را انتخاب کرده (و پیامک آماده است)، گذرواژه پذیرفته نمی‌شود
			if ( ! DSupp_OTP::pw_on() ) { self::back_front( 'otp_only' ); }
			$u  = isset( $in['dsupp_user'] ) ? sanitize_user( (string) $in['dsupp_user'], true ) : '';
			// (v2.0.1) فاصله‌های ابتدا/انتهای کپی-پیست تحمل می‌شوند (در ذخیره هم گذرواژه trim می‌شود)
			$pw = isset( $in['dsupp_pass'] ) ? trim( (string) $in['dsupp_pass'] ) : '';
			// v2.1.0 — اول با حساب کاربری وردپرس (نقش «تامین‌کننده») احراز می‌شود: یوزرنیم/پسورد همان کاربر = ورود پنل
			$wp_user = $u && function_exists( 'get_user_by' ) ? get_user_by( 'login', $u ) : false;
			// v3.6.0 — ورود با ایمیل یا موبایل ثبت‌نام هم پذیرفته می‌شود
			if ( ! $wp_user && '' !== trim( (string) ( $in['dsupp_user'] ?? '' ) ) ) {
				$raw = trim( (string) $in['dsupp_user'] );
				if ( is_email( $raw ) ) {
					$wp_user = get_user_by( 'email', $raw );
				} else {
					$mm = DSupp_OTP::norm( $raw );
					if ( DSupp_OTP::valid( $mm ) ) {
						$ids = get_users( array( 'meta_key' => DSupp_Signup::UM_MOBILE, 'meta_value' => $mm, 'fields' => 'ids', 'number' => 1 ) ); // phpcs:ignore
						$wp_user = $ids ? get_userdata( (int) $ids[0] ) : false;
					}
				}
			}
			$pw_ok = $wp_user && '' !== $pw && function_exists( 'wp_check_password' ) && wp_check_password( $pw, (string) $wp_user->user_pass, (int) $wp_user->ID );
			// v3.6.0 — متقاضیِ تأییدشده‌ای که نقش/پیوندش کامل اعمال نشده، همین‌جا ترمیم می‌شود
			if ( $pw_ok ) { DSupp_OTP::heal( $wp_user ); $wp_user = get_userdata( (int) $wp_user->ID ); }
			// v3.1.0 — متقاضیِ در انتظار/ردشده: ورود فقط برای دیدن وضعیت درخواست
			if ( $pw_ok && DSupp_Signup::user_is_applicant( $wp_user ) ) {
				DSupp_OTP::after_password( (int) $wp_user->ID, 0 );
			}
			if ( $pw_ok && self::user_is_supplier( $wp_user ) ) {
				$linked = self::tid_by_user_id( (int) $wp_user->ID );
				if ( $linked ) {
					DSupp_OTP::after_password( (int) $wp_user->ID, $linked );
				}
				self::back_front( 'unlink' ); // حساب ساخته شده ولی به هیچ تامین‌کننده‌ای پیوند نشده
			}
			// مسیر قبلی (سازگار): نام کاربری/گذرواژه مستقل پنل روی متای ترم — بدون تغییر رفتار
			$t  = $u ? self::tid_by_username( $u ) : 0;
			if ( $t && '' !== $pw && function_exists( 'wp_check_password' ) && wp_check_password( $pw, (string) self::pass_hash( $t ) ) ) {
				DSupp_OTP::after_password( 0, $t );
			}
			self::back_front( 'bad' );
		}

		if ( 'logout' === $act ) {
			self::kill_session();
			self::back_front( 'bye' );
		}

		$tid   = self::current_tid();
		$nonce = isset( $in['_wpnonce'] ) ? sanitize_key( $in['_wpnonce'] ) : '';
		if ( ! $tid || '' === $nonce || ! wp_verify_nonce( $nonce, 'dsupp_panel' ) ) {
			self::back_front( 'bad' );
		}

		// v3.0.0 — پذیرش قوانین همکاری (در صورت تعریف نسخهٔ جدید) و گارد وضعیت همکاری
		if ( 'terms_accept' === $act ) {
			self::back_front( self::accept_terms( $tid ) );
		}
		if ( ! self::terms_ok( $tid ) ) {
			self::back_front( 'terms_need' );
		}
		// v3.8.1 — تکمیل «اطلاعات آدرس» پیش از هر کار اجباری است
		if ( ! DSupp_Sender::complete( $tid ) && ! in_array( $act, array( 'sender_save', 'logout' ), true ) ) {
			self::back_front( 'sender_need' );
		}
		$active = DSupp_State::is_active( $tid );

		switch ( $act ) {
			case 'prod_add':
			case 'prod_edit':
				if ( ! $active ) { self::back_front( 'inactive' ); }
				$res = DSupp_Products::save( $tid, $in, $_FILES ); // phpcs:ignore
				if ( $res[0] ) { self::back_front( $res[1] ); } // موفق ← بازگشت به فهرست؛ خطا ← همان صفحه با پیام و ورودی‌ها
				break;
			case 'prod_del':
				self::back_front( DSupp_Products::delete_own( $tid, isset( $in['dsupp_pid'] ) ? absint( $in['dsupp_pid'] ) : 0 ) );
				break;
			case 'order_track':
				self::back_front( self::track_order( $tid, isset( $in['dsupp_oid'] ) ? absint( $in['dsupp_oid'] ) : 0, isset( $in['dsupp_code'] ) ? $in['dsupp_code'] : '', isset( $in['dsupp_carrier'] ) ? $in['dsupp_carrier'] : '' ) );
				break;
			case 'order_post':
				$ids = isset( $in['dsupp_ids'] ) ? (array) $in['dsupp_ids'] : array();
				if ( isset( $in['dsupp_oid'] ) ) { $ids[] = $in['dsupp_oid']; }
				self::back_front( DSupp_Orders::mark_posted( $tid, $ids ) > 0 ? 'posted_ok' : 'posted_none' );
				break;
			case 'order_cancel':
				self::back_front( DSupp_Orders::request_cancel( $tid, isset( $in['dsupp_oid'] ) ? absint( $in['dsupp_oid'] ) : 0, isset( $in['dsupp_reason'] ) ? $in['dsupp_reason'] : '', isset( $in['dsupp_text'] ) ? $in['dsupp_text'] : '' ) );
				break;
			case 'ticket_new':
				if ( DSupp_TK::available() ) { self::back_front( DSupp_TK::submit( $tid, 'ticket_new', $in ) ); break; }
				self::back_front( DSupp_Inbox::create_from_supplier( $tid, $in['dsupp_subject'] ?? '', $in['dsupp_text'] ?? '' ) );
				break;
			case 'ticket_reply':
				if ( DSupp_TK::available() ) { self::back_front( DSupp_TK::submit( $tid, 'ticket_reply', $in ) ); break; }
				self::back_front( DSupp_Inbox::reply_from_supplier( $tid, absint( $in['dsupp_tkt'] ?? 0 ), $in['dsupp_text'] ?? '' ) );
				break;
			case 'prod_bulk':
				if ( ! $active ) { self::back_front( 'inactive' ); }
				self::back_front( DSupp_Bulk::run( $tid, $in ) );
				break;
			case 'sender_save':
				self::back_front( DSupp_Sender::save( $tid, $in ) );
				break;
			case 'finance_save':
				self::back_front( self::save_finance( $tid, $in ) );
				break;
		}
	}

	/* ---------- v3.0.0 — قوانین همکاری (پذیرش مستند) ---------- */

	const OPT_TERMS_URL = 'dsupp_terms_url';
	const OPT_TERMS_VER = 'dsupp_terms_ver';
	const TM_TERMS      = '_dsupp_terms_ok';

	public static function terms_required() {
		return '' !== trim( (string) get_option( self::OPT_TERMS_URL, '' ) );
	}

	public static function terms_ok( $tid ) {
		if ( ! self::terms_required() ) { return true; }
		$a = get_term_meta( (int) $tid, self::TM_TERMS, true );
		return is_array( $a ) && (string) ( $a['ver'] ?? '' ) === (string) get_option( self::OPT_TERMS_VER, '1' );
	}

	/** ثبت پذیرش با نسخه، زمان و IP — مستند حقوقی */
	public static function accept_terms( $tid ) {
		if ( empty( $_POST['dsupp_agree'] ) ) { return 'terms_need'; } // phpcs:ignore
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		update_term_meta( (int) $tid, self::TM_TERMS, array( 'ver' => (string) get_option( self::OPT_TERMS_VER, '1' ), 'at' => time(), 'ip' => $ip ) );
		DSupp_State::audit( 'terms_accepted', $tid, array( 'ver' => (string) get_option( self::OPT_TERMS_VER, '1' ), 'ip' => $ip ) );
		return 'terms_ok';
	}

	/** ذخیره کارت/شبا از پنل تامین‌کننده (مورد ۱۰) — نامعتبر = بدون تغییر */
	public static function save_finance( $tid, $in ) {
		$cset = isset( $in['dsupp_card'] );
		$sset = isset( $in['dsupp_sheba'] );
		$bad  = false;
		if ( $cset ) {
			$c = self::norm_card( $in['dsupp_card'] );
			if ( '' === $c ) { delete_term_meta( (int) $tid, DSUPP_META_CARD ); }
			elseif ( 16 === strlen( $c ) ) { update_term_meta( (int) $tid, DSUPP_META_CARD, $c ); }
			else { $bad = true; }
		}
		if ( $sset ) {
			$s = self::norm_sheba( $in['dsupp_sheba'] );
			if ( '' === $s ) { delete_term_meta( (int) $tid, DSUPP_META_SHEBA ); }
			elseif ( self::is_valid_sheba( $s ) ) { update_term_meta( (int) $tid, DSUPP_META_SHEBA, $s ); }
			else { $bad = true; }
		}
		return $bad ? 'fin_bad' : 'fin_saved';
	}

	/** برگشت به همان صفحه پنل با پیام */
	public static function back_front( $msg ) {
		$base = self::panel_base_url(); // (v2.0.1) اولویت با _wp_http_referer استاندارد وردپرس
		$url  = $base ? $base : home_url( '/' );
		$url  = function_exists( 'remove_query_arg' ) ? remove_query_arg( array( 'dsupp_msg', 'dsupp_view', 'dsupp_new', 'dsupp_edit' ), $url ) : $url;
		$tab = isset( $_POST['dsupp_tab'] ) ? sanitize_key( wp_unslash( $_POST['dsupp_tab'] ) ) : ''; // phpcs:ignore
		if ( $tab && function_exists( 'add_query_arg' ) ) {
			$url = add_query_arg( 'dsupp_tab', $tab, $url );
		}
		$vw = isset( $_POST['dsupp_view'] ) ? absint( $_POST['dsupp_view'] ) : 0; // phpcs:ignore
		if ( $vw && function_exists( 'add_query_arg' ) ) { $url = add_query_arg( 'dsupp_view', $vw, $url ); }
		wp_safe_redirect( function_exists( 'add_query_arg' ) ? add_query_arg( 'dsupp_msg', $msg, $url ) : $url );
		exit;
	}

	/**
	 * (v2.0.1) آدرس صفحه پنل برای بازگشت:
	 * ۱) فیلد استاندارد _wp_http_referer (خودکار توسط wp_nonce_field در فرم‌ها خروجی داده می‌شود)
	 * ۲) wp_get_referer  ۳) خالی ← برگشت به خانه — فقط میزبانِ خودِ سایت پذیرفته می‌شود.
	 */
	protected static function panel_base_url() {
		$host = function_exists( 'wp_parse_url' ) ? (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) : '';
		$cand = array();
		if ( isset( $_POST['_wp_http_referer'] ) ) { $cand[] = (string) wp_unslash( $_POST['_wp_http_referer'] ); } // phpcs:ignore
		$ref = wp_get_referer();
		if ( $ref ) { $cand[] = (string) $ref; }
		foreach ( $cand as $c ) {
			$c = trim( $c );
			if ( '' === $c ) { continue; }
			if ( 0 === strpos( $c, '/' ) && ( ! isset( $c[1] ) || '/' !== $c[1] ) ) { $c = home_url( $c ); }
			$h = function_exists( 'wp_parse_url' ) ? (string) wp_parse_url( $c, PHP_URL_HOST ) : '';
			if ( '' !== $host && $h === $host ) { return $c; }
		}
		return '';
	}

	/* ------------------------------------------------------------------
	 * رندر پنل فرانت (کد کوتاه — مورد ۱۱ و ۱۲)
	 * ---------------------------------------------------------------- */

	public static function shortcode( $atts = array() ) {
		// (v2.0.1) صفحه پنل هرگز در کش صفحه (LiteSpeed و امثال آن) نشود — گرنه پس از ورود باز صفحه ورود دیده می‌شود
		if ( ! defined( 'DSUPP_PANEL_TESTING' ) && ! headers_sent() ) {
			nocache_headers();
			header( 'X-LiteSpeed-Cache-Control: no-cache' );
		}
		ob_start();
		self::render();
		return (string) ob_get_clean();
	}

	protected static function styles() {
		echo '<style>
		.dsup{font-family:Vazirmatn,Tahoma,sans-serif;direction:rtl;max-width:1000px;margin:0 auto;color:#242536}
		.dsup *{box-sizing:border-box}
		.dsup-card{background:#fff;border-radius:14px;box-shadow:0 2px 10px rgba(36,37,54,.07);padding:18px 20px;margin-bottom:16px;border:1px solid #eceef4}
		.dsup-card h2{margin:0 0 12px;font-size:16px;color:#242536}
		.dsup-head{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px}
		.dsup-brand{font-weight:bold;font-size:15px;color:#242536}
		.dsup-brand span{color:#17a16d}
		.dsup-tabs{display:flex;gap:8px;flex-wrap:wrap;margin:14px 0}
		.dsup-tabs a{padding:8px 18px;border-radius:999px;text-decoration:none;font-size:13px;background:#fff;color:#242536;border:1px solid #e3e6ee}
		.dsup-tabs a.on{background:#17a16d;color:#fff;border-color:#17a16d}
		.dsup-msg{border-radius:10px;padding:10px 14px;margin-bottom:14px;font-size:13px}
		.dsup-msg.ok{background:#e7f6f0;border:1px solid #bfe8d8;color:#0f7a52}
		.dsup-msg.err{background:#fdecec;border:1px solid #f3c9c9;color:#c0392b}
		.dsup-grid{display:flex;gap:12px;flex-wrap:wrap}
		.dsup-stat{flex:1;min-width:150px;background:#f7f9fb;border:1px solid #eceef3;border-radius:12px;padding:12px 14px}
		.dsup-stat .t{font-size:12px;color:#566074}
		.dsup-stat .v{font-size:17px;font-weight:bold;color:#242536;margin-top:4px}
		.dsup-heros{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:12px;margin-bottom:12px}
		.dsup-hero{position:relative;overflow:hidden;color:#fff;border-radius:16px;padding:16px 18px;min-height:104px}
		.dsup-hero .bg{position:absolute;left:-8px;bottom:-12px;width:96px;height:96px;opacity:.18}
		.dsup-hero .l{font-size:12.5px;opacity:.9}.dsup-hero .v{font-size:21px;font-weight:bold;margin:6px 0 2px}.dsup-hero .s{font-size:11.5px;opacity:.85}
		.dsup-ch{position:relative}.dsup-rng{display:flex;gap:6px;margin-bottom:8px}
		.dsup-rng button{border:1px solid #dfe3ec;background:#fff;border-radius:999px;padding:5px 16px;font:inherit;font-size:12.5px;cursor:pointer;color:#475569}
		.dsup-rng button.on{background:#17a16d;border-color:#17a16d;color:#fff}
		.dsup-ch svg{max-height:280px}.dsup-ch svg text{font-size:8px}
		@media(max-width:640px){.dsup-ch svg text{font-size:13px}}
		.dsup-pt{cursor:pointer}.dsup-pt:hover{fill:#17a16d}
		.dsup-tt{position:absolute;z-index:5;background:#242536;color:#fff;font-size:12px;padding:6px 10px;border-radius:8px;white-space:nowrap;pointer-events:none}
		.dsup-th{display:inline-block;width:42px;height:42px;border-radius:8px;object-fit:cover;background:#f1f2f5;vertical-align:middle}
		.dsup-cnts{display:flex;gap:8px;flex-wrap:wrap;margin-top:8px}
		.dsup-cnts a{display:inline-flex;flex-direction:row;align-items:center;gap:8px;flex:0 0 auto;padding:6px 8px 6px 13px;border:1px solid #e3e6ee;background:#fff;border-radius:999px;text-decoration:none;color:#475569;font-size:12.5px;font-weight:700;white-space:nowrap}
		.dsup-cnts a span{font-size:12.5px}
		.dsup-cnts a b{font-size:11.5px;min-width:22px;height:22px;padding:0 7px;box-sizing:border-box;border-radius:999px;background:#eef0f4;color:#242536;display:inline-flex;align-items:center;justify-content:center;font-weight:800}
		.dsup-cnts a.on{border-color:#17a16d;background:#e9f8f1;color:#0f7a52}.dsup-cnts a.on b{background:#17a16d;color:#fff}
		@media(max-width:760px){.dsup-cnts{flex-wrap:nowrap;overflow-x:auto;-webkit-overflow-scrolling:touch;scroll-snap-type:x proximity;scrollbar-width:none;margin-inline:-4px;padding:2px 4px 6px}.dsup-cnts::-webkit-scrollbar{display:none}.dsup-cnts a{scroll-snap-align:start}}
		.dsup-empty{text-align:center;padding:26px 12px 20px;color:#5b6475}.dsup-empty svg{color:#242536}.dsup-empty h4{margin:8px 0 6px;font-size:15.5px;color:#242536}.dsup-empty p{margin:0 auto;max-width:360px;font-size:13px;line-height:2}
		.dsup-ot td,.dsup-ot th{vertical-align:middle;white-space:nowrap}
		.dsup-dots{border:1px solid #dfe3ec;background:#fff;border-radius:10px;padding:5px 8px;cursor:pointer;color:#475569}
		.dsup-ov{position:fixed;inset:0;background:rgba(20,22,40,.5);z-index:99999;display:flex;align-items:flex-start;justify-content:center;overflow:auto;padding:30px 12px}
		.dsup-ov[hidden]{display:none}
		.dsup-md{position:relative;background:#fff;border-radius:16px;max-width:720px;width:100%;padding:20px 22px}
		.dsup-x{position:absolute;left:12px;top:8px;border:0;background:none;font-size:26px;cursor:pointer;color:#566074}
		.dsup table{width:100%;border-collapse:collapse;font-size:13px}
		.dsup th{background:#242536;color:#fff;padding:8px 10px;text-align:right;font-weight:normal}
		.dsup td{padding:9px 10px;border-bottom:1px solid #eef0f4;vertical-align:middle}
		.dsup tr:nth-child(even) td{background:#fafbfc}
		.dsup input[type=text],.dsup input[type=password],.dsup input[type=number],.dsup textarea{width:100%;padding:9px 12px;border:1px solid #dfe3ec;border-radius:10px;font-family:inherit;font-size:13px;margin-bottom:10px}
		.dsup label{display:block;font-size:12.5px;margin-bottom:4px;color:#242536;font-weight:bold}
		.dsup-btn{display:inline-block;background:#17a16d;color:#fff;border:none;border-radius:10px;padding:9px 22px;font-size:13px;cursor:pointer;font-family:inherit;text-decoration:none}
		.dsup-btn:hover{background:#12855a}
		.dsup-btn.gray{background:#eef0f4;color:#242536;border:1px solid #dfe2ea;padding:6px 14px;font-size:12px}
		.dsup-btn.red{background:#fdecec;color:#c0392b;border:1px solid #f3c9c9;padding:6px 14px;font-size:12px}
		.dsup-badge{display:inline-block;padding:3px 12px;border-radius:999px;font-size:11.5px;font-weight:bold}
		.dsup-badge.pending{background:#fff3d6;color:#6f5600}
		.dsup-badge.publish{background:#e6f6f0;color:#0f7a52}
		.dsup-badge.posted{background:#ffe9a8;color:#6b4e00}
		.dsup-badge.completed{background:#e6f6f0;color:#0f7a52}
		.dsup-badge.processing,.dsup-badge.on-hold{background:#eef0fa;color:#4a4f7a}
		.dsup-badge.cancel_pending{background:#ece8ff;color:#4b3fb0}
		.dsup-badge.cancelled{background:#eceef2;color:#4b5563}
		.dsup details>summary{cursor:pointer;list-style:none}
		.dsup details>summary::-webkit-details-marker{display:none}
		.dsup-login{max-width:380px;margin:40px auto;text-align:center}
		.dsup-muted{color:#566074;font-size:12px}
		.dsp-tip{display:inline-flex;align-items:center;justify-content:center;width:17px;height:17px;border-radius:50%;background:#e3e7f2;color:#464c66;font-size:11px;font-weight:700;cursor:help;position:relative;vertical-align:middle;margin-inline-start:4px;outline:0}
		.dsp-tip:hover::after,.dsp-tip:focus::after{content:attr(data-tip);position:absolute;z-index:99999;bottom:calc(100% + 8px);right:50%;transform:translateX(50%);width:max-content;max-width:260px;background:#242536;color:#fff;font-size:12px;font-weight:400;line-height:1.9;padding:8px 12px;border-radius:10px;text-align:right;white-space:normal;box-shadow:0 6px 20px rgba(0,0,0,.2)}
		.dsup-ltr{direction:ltr;unicode-bidi:isolate;display:inline-block}
		.dsup-addr{background:#f7f9fb;border:1px dashed #dfe3ec;border-radius:10px;padding:10px 14px;font-size:12.5px;margin:10px 0}
		.dsup-row{display:flex;gap:10px;flex-wrap:wrap;align-items:center}
		.dsup-row > div{flex:1;min-width:180px}
		@media(max-width:760px){
		.dsup-rail{display:flex!important;flex-wrap:nowrap!important;gap:10px!important;overflow-x:auto;-webkit-overflow-scrolling:touch;scroll-snap-type:x mandatory;scrollbar-width:none;margin-inline:-14px!important;padding:2px 14px 8px;scroll-padding-inline:14px}
		.dsup-rail::-webkit-scrollbar{display:none}
		.dsup-rail>*{flex:0 0 150px!important;min-width:0!important;scroll-snap-align:start}
		.dsup-rail .dsup-hero{min-height:88px;padding:11px 13px;border-radius:14px}.dsup-rail .dsup-hero .l{font-size:11.5px}.dsup-rail .dsup-hero .v{font-size:16px;margin:4px 0 2px}.dsup-rail .dsup-hero .s{font-size:10.5px}.dsup-rail .dsup-hero .bg{width:64px;height:64px}
		.dvp-content .dsup-rail .dsup-stat{padding:10px 12px}.dvp-content .dsup-rail .dsup-stat .v{font-size:14px}.dvp-content .dsup-rail .dsup-stat .t{font-size:10.5px}.dvp-content .dsup-rail .dsup-stat .dvp-stat-ic{width:26px;height:26px}
		}
		.dsup-trk{align-items:flex-end;flex-wrap:wrap}
		.dsup-trk>div{min-width:170px;margin:0}
		.dsup-trk-c{flex:0 0 200px!important}.dsup-trk-b{flex:0 0 auto!important;min-width:0!important}
		.dsup-trk label{display:block;margin:0 0 5px;line-height:1.5}
		.dsup-trk input[type=text],.dsup-trk select{width:100%;height:42px;margin:0!important;padding:0 12px!important;box-sizing:border-box;border:1px solid #cfd4e0;border-radius:10px;font-family:inherit;font-size:13px;line-height:40px;background:#fff;color:#242536}
		.dsup-trk .dsup-btn{height:42px;margin:0;padding:0 20px;box-sizing:border-box}
		.dsup-muted,.dsup-stat .t{font-weight:600}
		html.dvp-dark-mode .dsup,html.dvp-dark-mode .dsup-md{color:#e7e9ee}
		html.dvp-dark-mode .dsup-muted,html.dvp-dark-mode .dsup-stat .t{color:#aab1c4}
		html.dvp-dark-mode .dsup label,html.dvp-dark-mode .dsup h2,html.dvp-dark-mode .dsup h3,html.dvp-dark-mode .dsup-stat .v,html.dvp-dark-mode .dsup-empty h4,html.dvp-dark-mode .dsup-empty svg{color:#f1f3f8}
		html.dvp-dark-mode .dsup-empty{color:#aab1c4}
		html.dvp-dark-mode .dsup-cnts a b{background:#2b3240;color:#e7e9ee}
		html.dvp-dark-mode .dsup-cnts a.on{color:#8ef0c4}html.dvp-dark-mode .dsup-cnts a.on b{background:#17a16d;color:#fff}
		html.dvp-dark-mode .dsup-md{background:#1b212b;border:1px solid #2b3240;box-shadow:0 20px 60px rgba(0,0,0,.6)}
		html.dvp-dark-mode .dsup-ov{background:rgba(5,7,12,.72)}
		html.dvp-dark-mode .dsup-x{color:#aab1c4}
		html.dvp-dark-mode .dsup-stat,html.dvp-dark-mode .dsup-addr{background:#161a22;border-color:#2b3240}
		html.dvp-dark-mode .dsup-cnts a{background:#1b212b;border-color:#2b3240;color:#b4bacb}
		html.dvp-dark-mode .dsup-cnts a.on{background:rgba(23,161,109,.18);border-color:#17a16d}
		html.dvp-dark-mode .dsup-dots,html.dvp-dark-mode .dsup-rng button,html.dvp-dark-mode .dsup-tabs a{background:#232a35;border-color:#2f3846;color:#d5d9e4}
		html.dvp-dark-mode .dsup-rng button.on,html.dvp-dark-mode .dsup-tabs a.on{background:#17a16d;border-color:#17a16d;color:#fff}
		html.dvp-dark-mode .dsup th{background:#232a35;color:#d5d9e4}
		html.dvp-dark-mode .dsup td{color:#e7e9ee;border-color:#2b3240}
		html.dvp-dark-mode .dsup tr:nth-child(even) td{background:rgba(255,255,255,.025)}
		html.dvp-dark-mode .dsup-th{background:#232a35}
		html.dvp-dark-mode .dsup input[type=text],html.dvp-dark-mode .dsup input[type=password],html.dvp-dark-mode .dsup input[type=number],html.dvp-dark-mode .dsup input[type=tel],html.dvp-dark-mode .dsup select,html.dvp-dark-mode .dsup textarea{background:#12161d;border-color:#323b4b;color:#f1f3f8}
		html.dvp-dark-mode .dsup ::placeholder{color:#7f8799}
		html.dvp-dark-mode .dsup-trk input[type=text],html.dvp-dark-mode .dsup-trk select{background:#12161d;border-color:#323b4b;color:#f1f3f8}
		html.dvp-dark-mode .dsup-tip,html.dvp-dark-mode .dsp-tip{background:#2b3240;color:#d5d9e4}
		html.dvp-dark-mode .dsup-badge.pending{background:#3a2f12;color:#f3d57a}
		html.dvp-dark-mode .dsup-badge.publish,html.dvp-dark-mode .dsup-badge.completed{background:#14301f;color:#8ef0c4}
		html.dvp-dark-mode .dsup-badge.posted{background:#3d3210;color:#ffd96b}
		html.dvp-dark-mode .dsup-badge.processing,html.dvp-dark-mode .dsup-badge.on-hold{background:#232a4a;color:#b9c0f0}
		html.dvp-dark-mode .dsup-badge.cancel_pending{background:#2a2250;color:#cfc6ff}
		html.dvp-dark-mode .dsup-badge.cancelled{background:#2b3240;color:#c3c9d6}
		html.dvp-dark-mode .dsup [style*="background:#fbfbfe"],html.dvp-dark-mode .dsup [style*="background:#f3f0ff"]{background:#1f1b33!important;border-color:#3a3162!important;color:#d4ccff!important}
		html.dvp-dark-mode .dsup [style*="background:#fffdf5"],html.dvp-dark-mode .dsup [style*="background:#fffafa"]{background:#2a2414!important;border-color:#5a4a1e!important;color:#f3dfa0!important}
		html.dvp-dark-mode .dsup [style*="background:#eefbf5"],html.dvp-dark-mode .dsup [style*="background:#e9f8f1"]{background:#14301f!important;border-color:#1f4733!important;color:#8ef0c4!important}
		html.dvp-dark-mode .dsup [style*="background:#eef6ff"]{background:#14263d!important;border-color:#26466f!important;color:#a9cdf7!important}
		html.dvp-dark-mode .dsup [style*="color:#242536"],html.dvp-dark-mode .dsup [style*="color:#475569"],html.dvp-dark-mode .dsup [style*="color:#334155"]{color:#e7e9ee!important}
		html.dvp-dark-mode .dsup [style*="color:#c0392b"],html.dvp-dark-mode .dsup [style*="color:#b91c1c"],html.dvp-dark-mode .dsup [style*="color:#b32d2e"],html.dvp-dark-mode .dsup [style*="color:#d63638"]{color:#f5a3a3!important}
		html.dvp-dark-mode .dsup [style*="color:#8a919e"],html.dvp-dark-mode .dsup [style*="color:#646970"]{color:#aab1c4!important}
		html.dvp-dark-mode .dsup-msg.ok{background:#15281f;border-color:#1f4733;color:#8ef0c4}
		html.dvp-dark-mode .dsup-msg.err{background:#2a1b1d;border-color:#4a2a2d;color:#f5a3a3}
		</style>';
	}

	public static function render() {
		$tid = self::current_tid();
		self::styles();
		// v3.2.0 — پیام‌ها گرفته می‌شوند تا داخل صفحهٔ تمام‌صفحهٔ ورود/ثبت‌نام (یا پوستهٔ پنل) نمایش داده شوند
		ob_start();
		self::render_msgs(); // (v2.0.1) پیام‌ها — از جمله خطای ورود — روی صفحه ورود هم نمایش داده شوند
		$msgs = (string) ob_get_clean();
		if ( ! $tid ) {
			DSupp_AuthUI::render( $msgs );
			return;
		}
		$tab  = isset( $_GET['dsupp_tab'] ) ? sanitize_key( wp_unslash( $_GET['dsupp_tab'] ) ) : 'dash';
		$tabs = array( 'dash' => 'پیشخوان', 'products' => 'محصولات', 'orders' => 'سفارش‌ها', 'rma' => 'مرجوعی‌ها', 'finance' => 'مالی', 'sender' => 'اطلاعات آدرس', 'notices' => 'اعلان‌ها', 'tickets' => 'تیکت‌ها' );
		if ( ! isset( $tabs[ $tab ] ) ) { $tab = 'dash'; }
		// v3.8.1 — تا تکمیل «اطلاعات آدرس» فقط همان صفحه در دسترس است
		$addr_need = self::terms_ok( $tid ) && ! DSupp_Sender::complete( $tid );
		if ( $addr_need ) {
			$tab = 'sender';
			if ( empty( $_GET['dsupp_msg'] ) ) { $msgs .= '<div class="dsup-msg err">برای شروع کار، ابتدا «اطلاعات آدرس» را کامل کنید؛ تا آن زمان سایر بخش‌ها در دسترس نیست.</div>'; } // phpcs:ignore
		}

		// v3.6.0 — پوستهٔ تمام‌صفحه به سبک پنل فروشنده
		if ( DSupp_Shell::available() ) {
			ob_start();
			if ( ! self::terms_ok( $tid ) ) { self::render_terms(); } else { self::render_tab( $tid, $tab ); }
			DSupp_Shell::render( $tid, $tab, $tabs, $msgs, (string) ob_get_clean() );
			return;
		}

		// نمای قدیمی (اگر هستهٔ دستیار در دسترس نباشد)
		echo '<div class="dsup">';
		echo $msgs; // phpcs:ignore WordPress.Security.EscapedOutput
		echo '<div class="dsup-card dsup-head">';
		echo '<div class="dsup-brand">پنل تامین‌کننده <span>|</span> ' . esc_html( DSupp::term_name( $tid ) ) . '</div>';
		echo '<form method="post" style="margin:0"><input type="hidden" name="dsupp_action" value="logout"><button type="submit" class="dsup-btn gray">خروج از پنل</button></form>';
		echo '</div>';
		if ( ! self::terms_ok( $tid ) ) {
			self::render_terms();
			echo '</div>';
			return;
		}
		echo '<div class="dsup-tabs">';
		foreach ( $tabs as $k => $label ) {
			$u = add_query_arg( 'dsupp_tab', $k );
			echo '<a href="' . esc_url( $u ) . '"' . ( $k === $tab ? ' class="on"' : '' ) . '>' . esc_html( $label ) . '</a>';
		}
		echo '</div>';
		self::render_tab( $tid, $tab );
		echo '</div>';
	}

	/** (v3.7.0) راهنمای هاور: آیکن کوچک «؟» که با هاور/لمس توضیح کامل را نشان می‌دهد */
	public static function tip( $text ) {
		return '<span class="dsp-tip" tabindex="0" data-tip="' . esc_attr( $text ) . '" aria-label="' . esc_attr( $text ) . '">؟</span>';
	}

	protected static function render_terms() {
		$url = esc_url( (string) get_option( self::OPT_TERMS_URL, '' ) );
		echo '<div class="dsup-card"><h2>قوانین و قرارداد همکاری</h2>';
		echo '<p style="line-height:2">برای ادامه، <a href="' . $url . '" target="_blank" rel="noopener">قوانین و قرارداد همکاری</a> (شامل نحوهٔ محاسبهٔ قیمت و سود، مهلت مرجوعی، تسویه، لغو و قطع همکاری) را مطالعه کنید و بپذیرید. پذیرش شما با تاریخ، نسخه و نشانی شبکه ثبت می‌شود.</p>';
		echo '<form method="post">';
		wp_nonce_field( 'dsupp_panel' );
		echo '<input type="hidden" name="dsupp_action" value="terms_accept">';
		echo '<label style="display:flex;gap:8px;align-items:flex-start;font-weight:normal"><input type="checkbox" name="dsupp_agree" value="1" required style="width:auto;margin:4px 0 0"> قوانین و قرارداد همکاری را خوانده‌ام و می‌پذیرم.</label>';
		echo '<button type="submit" class="dsup-btn" style="margin-top:12px">می‌پذیرم و ادامه</button></form></div>';
	}

	protected static function render_tab( $tid, $tab ) {
		if ( 'products' === $tab ) { DSupp_Products::render( $tid ); }
		elseif ( 'orders' === $tab ) { self::render_orders( $tid ); }
		elseif ( 'rma' === $tab ) { self::render_rma( $tid ); }
		elseif ( 'finance' === $tab ) { self::render_finance( $tid ); }
		elseif ( 'sender' === $tab ) { DSupp_Sender::render( $tid ); }
		elseif ( 'notices' === $tab ) { DSupp_Inbox::render_notices( $tid ); }
		elseif ( 'tickets' === $tab ) { DSupp_Inbox::render_tickets( $tid ); }
		else { self::render_dash( $tid ); }
	}

	protected static function tab_field() {
		$tab = isset( $_GET['dsupp_tab'] ) ? sanitize_key( wp_unslash( $_GET['dsupp_tab'] ) ) : '';
		echo $tab ? '<input type="hidden" name="dsupp_tab" value="' . esc_attr( $tab ) . '">' : '';
	}

	protected static function render_msgs() {
		$m = isset( $_GET['dsupp_msg'] ) ? sanitize_key( wp_unslash( $_GET['dsupp_msg'] ) ) : '';
		$map = array(
			'welcome'      => array( 'ok', 'خوش آمدید — ورود موفق بود.' ),
			'bye'          => array( 'ok', 'از پنل خارج شدید.' ),
			'bad'          => array( 'err', 'نام کاربری یا گذرواژه اشتباه است — یا نشست شما منقضی شده؛ دوباره وارد شوید.' ),
			'otp_sent'     => array( 'ok', 'پیامک کد تأیید ارسال شد.' ),
			'otp_reset'    => array( 'ok', 'شمارهٔ موبایل را دوباره وارد کنید.' ),
			'otp_bad'      => array( 'err', 'کد واردشده درست نیست.' ),
			'otp_expired'  => array( 'err', 'کد منقضی شده است؛ دوباره «دریافت کد» را بزنید.' ),
			'otp_rate'     => array( 'err', 'کمی صبر کنید و سپس دوباره کد بگیرید.' ),
			'otp_tries'    => array( 'err', 'تلاش‌های ناموفق زیاد بود؛ دوباره کد بگیرید.' ),
			'otp_nouser'   => array( 'err', 'حسابی با این شماره پیدا نشد؛ شمارهٔ ثبت‌نام را وارد کنید یا ثبت‌نام کنید.' ),
			'otp_badmobile' => array( 'err', 'شمارهٔ موبایل معتبر نیست (مثلاً 09123456789).' ),
			'otp_fail'     => array( 'err', 'ارسال پیامک ناموفق بود؛ چند لحظه دیگر دوباره تلاش کنید.' ),
			'otp_off'      => array( 'err', 'ورود با کد پیامکی فعلاً فعال نیست.' ),
			'otp_only'     => array( 'err', 'ورود فقط با کد پیامکی ممکن است؛ از تب «کد پیامکی» وارد شوید.' ),
			'otp_nomobile' => array( 'err', 'برای حساب شما موبایل ثبت نشده؛ با مرکز تماس بگیرید.' ),
			'unlink'       => array( 'err', 'حساب شما فعال است ولی هنوز به هیچ تامین‌کننده‌ای پیوند نشده — با مرکز تماس بگیرید.' ),
			'off'          => array( 'err', 'ارجاع سفارش به تامین‌کننده توسط مرکز غیرفعال شده است — با مرکز تماس بگیرید.' ),
			'prod_pending' => array( 'ok', 'محصول ثبت شد.' ),
			'prod_saved'   => array( 'ok', 'تغییرات محصول ذخیره شد.' ),
			'prod_deleted' => array( 'ok', 'محصول حذف شد.' ),
			'cant'         => array( 'err', 'این محصول منتشر شده و فقط مرکز می‌تواند آن را حذف کند.' ),
			'noorder'      => array( 'err', 'سفارش/محصول متعلق به شما پیدا نشد.' ),
			'badstate'     => array( 'err', 'با وضعیت فعلی، این اقدام قابل انجام نیست.' ),
			'tracked'      => array( 'ok', 'کد رهگیری ثبت شد.' ),
			'tracked_posted' => array( 'ok', 'کد رهگیری ثبت شد.' ),
			'posted_ok'    => array( 'ok', 'وضعیت سفارش‌های انتخاب‌شده به «تحویل پست شده» تغییر کرد. پس از ثبت کد رهگیری، سفارش خودکار «تکمیل شده» می‌شود.' ),
			'posted_none'  => array( 'err', 'سفارشی برای تغییر وضعیت انتخاب نشد؛ فقط سفارش‌های «در حال انجام» قابل تغییرند.' ),
			'bad_track'    => array( 'err', 'کد رهگیری معتبر نیست (حداقل ۵ نویسه از حروف/ارقام).' ),
			'cancel_sent'  => array( 'ok', 'درخواست لغو ثبت شد.' ),
			'cancel_short' => array( 'err', 'توضیح لغو باید حداقل ۱۰ نویسه و قانع‌کننده باشد.' ),
			'cancel_noreason' => array( 'err', 'دلیل لغو را از فهرست انتخاب کنید.' ),
			'inactive'     => array( 'err', 'همکاری شما فعال نیست؛ ثبت یا ویرایش محصول در حال حاضر ممکن نیست.' ),
			'terms_need'   => array( 'err', 'برای ادامه باید قوانین همکاری را مطالعه و بپذیرید.' ),
			'terms_ok'     => array( 'ok', 'قوانین پذیرفته شد.' ),
			'su_ok'        => array( 'ok', 'درخواست ثبت‌نام شما ثبت شد.' ),
			'su_resent'    => array( 'ok', 'درخواست دوباره ارسال شد.' ),
			'tk_sent'      => array( 'ok', 'تیکت ثبت شد.' ),
			'tk_replied'   => array( 'ok', 'پاسخ ثبت شد.' ),
			'tk_bad'       => array( 'err', 'موضوع و متن پیام را کامل وارد کنید.' ),
			'sender_saved' => array( 'ok', 'اطلاعات آدرس ذخیره شد؛ اکنون می‌توانید از پنل استفاده کنید.' ),
			'sender_bad'   => array( 'err', 'نام، تلفن و آدرس فرستنده را کامل وارد کنید (کدپستی اگر وارد شود ۱۰ رقم باشد).' ),
			'sender_need'  => array( 'err', 'ابتدا «اطلاعات آدرس» را کامل کنید؛ تا آن زمان سایر بخش‌ها در دسترس نیست.' ),
			'bulk_ok'      => array( 'ok', 'ویرایش گروهی انجام شد' . DSupp_Bulk::result_text( self::current_tid() ) . '.' ),
			'bulk_bad'     => array( 'err', 'ویرایش گروهی انجام نشد؛ محصول و عملیات را انتخاب و مقدار معتبر وارد کنید (قیمت نهایی باید مثبت بماند).' ),
			'tk_rate'      => array( 'err', 'تعداد تیکت‌های اخیر زیاد است؛ چند دقیقه بعد دوباره تلاش کنید.' ),
			'fin_saved'    => array( 'ok', 'اطلاعات مالی ذخیره شد.' ),
			'fin_bad'      => array( 'err', 'شماره کارت باید ۱۶ رقم و شبا باید IR به‌همراه ۲۴ رقم باشد — بدون تغییر ماند.' ),
		);
		// v3.3.0 — متن‌های قابل‌ویرایش صفحهٔ ورود (کلید m_*)
		if ( $m && '' !== DSupp_Texts::t( 'm_' . $m ) && isset( $map[ $m ] ) ) { $map[ $m ][1] = DSupp_Texts::t( 'm_' . $m ); }
		// v3.8.0 — متن قدیمی «ظرف ۲ دقیقه» (پیش‌فرض یا ذخیره‌شده در متن‌ها) با ثانیه‌شمار زندهٔ انقضا جایگزین می‌شود
		if ( 'otp_sent' === $m && isset( $map[ $m ] ) && false !== mb_strpos( (string) $map[ $m ][1], 'ظرف' ) ) { $map[ $m ][1] = 'پیامک کد تأیید ارسال شد.'; }
		if ( $m && isset( $map[ $m ] ) ) {
			$cd = ( 'otp_sent' === $m ) ? DSupp_OTP::countdown_html( DSupp_OTP::pending_left() ) : '';
			echo '<div class="dsup-msg ' . esc_attr( $map[ $m ][0] ) . '">' . esc_html( $map[ $m ][1] ) . ( '' !== $cd ? ' ' . $cd : '' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
	}

	/** بنر وضعیت همکاری (تعلیق/قطع) برای تامین‌کننده */
	protected static function render_state_banner( $tid ) {
		$st = DSupp_State::get( $tid );
		if ( 'active' === $st['state'] ) { return; }
		$txt = 'suspended' === $st['state']
			? 'همکاری شما موقتاً «تعلیق» شده است: محصولات شما در سایت‌ها ناموجود نمایش داده می‌شود و سفارش جدید نمی‌گیرید. سفارش‌های جاری را تحویل دهید؛ تسویه مالی طبق قرارداد ادامه دارد.'
			: 'همکاری با شما «قطع» شده است. ثبت محصول/سفارش جدید غیرفعال است؛ سفارش‌های باز (اگر مرکز اجازه داده) را تحویل دهید و صورت‌حساب مالی خود را در تب «مالی» ببینید.';
		echo '<div class="dsup-msg err" style="background:#f3f0ff;border-color:#d9d2fb;color:#3b2f9e"><b>' . esc_html( DSupp_State::label( $st['state'] ) ) . ':</b> ' . esc_html( $txt );
		if ( ! empty( $st['reason'] ) ) { echo '<br><b>دلیل مرکز:</b> ' . esc_html( (string) $st['reason'] ); }
		echo '</div>';
	}

	/** نام مشتری نهایی سفارش (نه فروشنده): ابتدا نام گیرنده، بعد صورتحساب */
	public static function customer_name( $o ) {
		$g  = function( $m ) use ( $o ) { return method_exists( $o, $m ) ? trim( (string) call_user_func( array( $o, $m ) ) ) : ''; };
		$fn = trim( $g( 'get_shipping_first_name' ) . ' ' . $g( 'get_shipping_last_name' ) );
		if ( '' === $fn ) { $fn = trim( $g( 'get_billing_first_name' ) . ' ' . $g( 'get_billing_last_name' ) ); }
		return '' !== $fn ? $fn : '—';
	}

	/** تصویر کوچک اولین قلم زیرسفارش */
	public static function sub_thumb( $sub ) {
		$pid = 0;
		foreach ( (array) ( $sub['items'] ?? array() ) as $it ) { $pid = (int) ( $it['pid'] ?? 0 ); if ( $pid ) { break; } }
		$url = $pid ? get_the_post_thumbnail_url( $pid, 'thumbnail' ) : '';
		if ( ! $url && function_exists( 'wc_placeholder_img_src' ) ) { $url = wc_placeholder_img_src( 'thumbnail' ); }
		return $url ? '<img class="dsup-th" src="' . esc_url( $url ) . '" alt="" loading="lazy">' : '<span class="dsup-th"></span>';
	}

	protected static function vendor_count() {
		$n = get_transient( 'dsupp_vendor_cnt' );
		if ( false === $n ) {
			$c = function_exists( 'count_users' ) ? count_users() : array();
			$n = (int) ( $c['avail_roles']['dastyar_vendor'] ?? 0 );
			set_transient( 'dsupp_vendor_cnt', $n, 600 );
		}
		return (int) $n;
	}

	/** نمودار خطی با سایهٔ رنگی و راهنمای شناور؛ سه بازه با دکمهٔ انتخاب */
	public static function chart_line( array $series ) {
		static $uid = 0;
		$uid++;
		$ranges = array( 'week' => 'هفته', 'month' => 'ماه', 'year' => 'سال' );
		$out  = '<div class="dsup-ch" id="dsup-ch' . $uid . '"><div class="dsup-rng">';
		foreach ( $ranges as $k => $lab ) { $out .= '<button type="button" data-r="' . $k . '"' . ( 'week' === $k ? ' class="on"' : '' ) . '>' . esc_html( $lab ) . '</button>'; }
		$out .= '</div>';
		$W = 640; $H = 230; $L = 46; $R = 14; $T = 18; $B = 30;
		foreach ( $ranges as $k => $lab ) {
			$pts = array_values( (array) ( $series[ $k ] ?? array() ) );
			$n   = count( $pts );
			$max = 1.0;
			foreach ( $pts as $p ) { $max = max( $max, (float) $p[1] ); }
			$step = $n > 1 ? ( $W - $L - $R ) / ( $n - 1 ) : 0;
			$xy = array();
			foreach ( $pts as $i => $p ) {
				$xy[] = array( $L + $i * $step, $T + ( $H - $T - $B ) * ( 1 - (float) $p[1] / $max ) );
			}
			$d = ''; $area = '';
			foreach ( $xy as $i => $c ) {
				if ( 0 === $i ) { $d = 'M' . round( $c[0], 1 ) . ' ' . round( $c[1], 1 ); continue; }
				$pv = $xy[ $i - 1 ]; $mx = ( $pv[0] + $c[0] ) / 2;
				$d .= ' C' . round( $mx, 1 ) . ' ' . round( $pv[1], 1 ) . ' ' . round( $mx, 1 ) . ' ' . round( $c[1], 1 ) . ' ' . round( $c[0], 1 ) . ' ' . round( $c[1], 1 );
			}
			if ( $xy ) { $area = $d . ' L' . round( end( $xy )[0], 1 ) . ' ' . ( $H - $B ) . ' L' . round( $xy[0][0], 1 ) . ' ' . ( $H - $B ) . ' Z'; }
			$out .= '<div class="dsup-pane" data-r="' . $k . '"' . ( 'week' === $k ? '' : ' hidden' ) . '>';
			$out .= '<svg viewBox="0 0 ' . $W . ' ' . $H . '" width="100%" role="img" aria-label="نمودار فروش" style="display:block;direction:ltr">';
			$out .= '<defs><linearGradient id="dsg' . $uid . $k . '" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#17a16d" stop-opacity=".38"/><stop offset="1" stop-color="#17a16d" stop-opacity=".02"/></linearGradient></defs>';
			for ( $g = 0; $g <= 3; $g++ ) {
				$gy = $T + ( $H - $T - $B ) * ( $g / 3 );
				$out .= '<line x1="' . $L . '" y1="' . round( $gy, 1 ) . '" x2="' . ( $W - $R ) . '" y2="' . round( $gy, 1 ) . '" stroke="#e8ebf1" stroke-width="1"/>';
				$out .= '<text x="' . ( $L - 6 ) . '" y="' . round( $gy + 3, 1 ) . '" text-anchor="end" fill="#8a8fa3">' . esc_html( self::money_short( $max * ( 1 - $g / 3 ) ) ) . '</text>';
			}
			if ( $area ) {
				$out .= '<path d="' . $area . '" fill="url(#dsg' . $uid . $k . ')"/>';
				$out .= '<path d="' . $d . '" fill="none" stroke="#17a16d" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/>';
			}
			$every = $n > 14 ? 5 : 1;
			foreach ( $pts as $i => $p ) {
				$tip = $p[0] . ' — فروش: ' . self::money( $p[1] ) . ' (' . (int) $p[2] . ' سفارش)';
				$out .= '<circle class="dsup-pt" cx="' . round( $xy[ $i ][0], 1 ) . '" cy="' . round( $xy[ $i ][1], 1 ) . '" r="' . ( $n > 14 ? 4 : 5 ) . '" fill="#fff" stroke="#17a16d" stroke-width="2" data-t="' . esc_attr( $tip ) . '"/>';
				if ( 0 === $i % $every || $i === $n - 1 ) {
					$out .= '<text x="' . round( $xy[ $i ][0], 1 ) . '" y="' . ( $H - 10 ) . '" text-anchor="middle" fill="#8a8fa3">' . esc_html( $p[0] ) . '</text>';
				}
			}
			$out .= '</svg></div>';
		}
		$out .= '<div class="dsup-tt" hidden></div></div>';
		$out .= '<script>(function(){var w=document.getElementById("dsup-ch' . $uid . '");if(!w)return;var tt=w.querySelector(".dsup-tt");'
			. 'w.querySelectorAll(".dsup-rng button").forEach(function(b){b.addEventListener("click",function(){w.querySelectorAll(".dsup-rng button").forEach(function(x){x.classList.toggle("on",x===b)});w.querySelectorAll(".dsup-pane").forEach(function(p){p.hidden=p.getAttribute("data-r")!==b.getAttribute("data-r")});tt.hidden=true;});});'
			. 'function show(c){var r=c.getBoundingClientRect(),q=w.getBoundingClientRect();tt.textContent=c.getAttribute("data-t");tt.hidden=false;var x=r.left-q.left+r.width/2-tt.offsetWidth/2;x=Math.max(0,Math.min(x,q.width-tt.offsetWidth));tt.style.left=x+"px";tt.style.top=(r.top-q.top-tt.offsetHeight-8)+"px";}'
			. 'w.addEventListener("mouseover",function(e){var c=e.target.closest&&e.target.closest("circle[data-t]");if(c)show(c);});'
			. 'w.addEventListener("click",function(e){var c=e.target.closest&&e.target.closest("circle[data-t]");if(c)show(c);});'
			. 'w.addEventListener("mouseleave",function(){tt.hidden=true;});})();</script>';
		return $out;
	}

	protected static function hero_tile( $label, $value, $sub, $c1, $c2, $path ) {
		return '<div class="dsup-hero" style="background:linear-gradient(135deg,' . esc_attr( $c1 ) . ',' . esc_attr( $c2 ) . ')">'
			. '<svg class="bg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round">' . $path . '</svg>'
			. '<div class="l">' . esc_html( $label ) . '</div><div class="v">' . esc_html( $value ) . '</div><div class="s">' . esc_html( $sub ) . '</div></div>';
	}

	protected static function render_dash( $tid ) {
		$stats = self::sales_stats( $tid );
		$fin   = DSupp_Orders::finance( $tid );
		$perf  = DSupp_Orders::perf( $tid );
		$ser   = DSupp_Orders::series( $tid );
		self::render_state_banner( $tid );
		if ( $stats['pending_cancel'] > 0 ) {
			echo '<div class="dsup-msg" style="background:#f3f0ff;border:1px solid #d9d2fb;color:#3b2f9e">' . (int) $stats['pending_cancel'] . ' درخواست لغوی که ثبت کرده‌اید در حال بررسی است. به‌محض اعلام نتیجه، به شما خبر می‌دهیم.</div>';
		}
		if ( $stats['active'] > 0 ) {
			echo '<div class="dsup-msg ok">' . (int) $stats['active'] . ' سفارش در انتظار ارسال شماست — پس از تحویل به پست، کد رهگیری را در تب «سفارش‌ها» ثبت کنید.</div>';
		}

		// آمار گرافیکی
		$vc = self::vendor_count();
		$pc = count( self::supplier_products( $tid ) );
		echo '<div class="dsup-heros dsup-rail">';
		echo self::hero_tile( 'فروشندگان دستیار شاپ', number_format( $vc ) . ' فروشنده', 'شما ' . number_format( $vc ) . ' فروشنده دارید', '#17a16d', '#0f7a52', '<circle cx="9" cy="8" r="3.2"/><path d="M3 20c0-3.3 2.7-6 6-6s6 2.7 6 6"/><circle cx="17" cy="9" r="2.4"/><path d="M16 14.2c2.9.1 5 2.4 5 5.3"/>' ); // phpcs:ignore
		echo self::hero_tile( 'محصولات شما', number_format( $pc ) . ' محصول', 'در حال عرضه از طرف شما', '#6366f1', '#4338ca', '<path d="M3.5 7.5L12 3l8.5 4.5v9L12 21l-8.5-4.5z"/><path d="M3.5 7.5L12 12l8.5-4.5M12 12v9"/>' ); // phpcs:ignore
		echo self::hero_tile( 'کل سفارش‌ها', number_format( (int) $stats['orders'] ) . ' سفارش', 'بدون احتساب لغوشده‌ها', '#f59e0b', '#b45309', '<rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4a3 3 0 0 1 6 0M9.5 11h5M9.5 15h3.5"/>' ); // phpcs:ignore
		echo self::hero_tile( 'مجموع میزان فروش', self::money( $stats['sales'] ), 'از ابتدای همکاری', '#0ea5e9', '#0369a1', '<path d="M3 17l5-6 4 4 8-9"/><path d="M15 6h5v5"/>' ); // phpcs:ignore
		echo '</div>';

		echo '<div class="dsup-grid dsup-rail">';
		$ic = DSupp_Shell::available();
		foreach ( array(
			array( 'در حال انجام', number_format( $stats['active'] ) . ' سفارش', 'package', '#17a16d', 'orders' ),
			array( 'معلق (درخواست لغو)', number_format( $stats['pending_cancel'] ) . ' سفارش', 'pause-circle', '#7c3aed', 'orders' ),
			array( 'در مهلت مرجوعی', number_format( (int) $fin['in_window_n'] ) . ' سفارش', 'clock', '#b45309', 'finance' ),
			array( 'قابل پرداخت به شما', self::money( $fin['unsettled'] ), 'wallet', '#475569', 'finance' ),
		) as $c ) {
			$href = esc_url( add_query_arg( 'dsupp_tab', $c[4], remove_query_arg( array( 'dsupp_msg' ) ) ) );
			echo '<a class="dsup-stat" href="' . $href . '" style="--dvp-accent:' . esc_attr( $c[3] ) . '">'; // phpcs:ignore
			if ( $ic ) { echo '<span class="dvp-stat-ic" style="background:' . esc_attr( $c[3] ) . '1a;color:' . esc_attr( $c[3] ) . '">' . Dastyar_Panel_Front::icon( $c[2] ) . '</span>'; } // phpcs:ignore
			echo '<span class="t">' . esc_html( $c[0] ) . '</span><span class="v">' . esc_html( $c[1] ) . '</span></a>';
		}
		echo '</div>';

		echo '<div class="dsup-card" style="margin-top:16px"><h2>روند فروش</h2>';
		echo self::chart_line( $ser ); // phpcs:ignore -- HTML درونی ساخته‌شده
		echo '</div>';

		// آمار فروش — ۷ روز اخیر
		echo '<div class="dsup-card"><h2>آمار فروش ' . self::tip( 'فروش و تعداد سفارش هر روز در ۷ روز گذشته' ) . '</h2>';
		echo '<table><tr><th>روز</th><th>تعداد سفارش</th><th>میزان فروش</th></tr>';
		$tsum = 0.0; $tn = 0;
		foreach ( array_reverse( (array) $ser['week'] ) as $p ) {
			$tsum += (float) $p[1]; $tn += (int) $p[2];
			echo '<tr><td>' . esc_html( DSupp::jdate( 'l j F', (int) $p[4] ) ) . '</td><td>' . (int) $p[2] . '</td><td>' . esc_html( self::money( $p[1] ) ) . '</td></tr>';
		}
		echo '<tr><td><b>جمع ۷ روز</b></td><td><b>' . $tn . '</b></td><td><b>' . esc_html( self::money( $tsum ) ) . '</b></td></tr></table>';
		if ( $perf['orders'] > 0 ) {
			$warn = $perf['rate'] >= DSupp_Orders::warn_pct();
			echo '<div class="dsup-muted" style="font-size:13px;margin-top:8px">نرخ لغو ' . self::tip( 'از ' . (int) $perf['orders'] . ' سفارش، ' . (int) $perf['approved'] . ' مورد با تأیید مرکز لغو شده است. لغوهای مکرر می‌تواند به تعلیق همکاری منجر شود.' ) . ': <b' . ( $warn ? ' style="color:#c0392b"' : '' ) . '>' . esc_html( (string) $perf['rate'] ) . '٪</b></div>';
		}
		echo '</div>';

		$recent = array_slice( self::supplier_orders( $tid ), 0, 5 );
		echo '<div class="dsup-card"><h2>آخرین سفارش‌های شما</h2>';
		if ( ! $recent ) {
			echo '<p class="dsup-muted">هنوز سفارشی برای محصولات شما ثبت نشده است.</p>';
		} else {
			echo '<table><tr><th>سفارش</th><th>محصول</th><th>مشتری</th><th>وضعیت</th><th>فروش</th></tr>';
			foreach ( $recent as $r ) {
				echo '<tr><td>#' . (int) $r['oid'] . '</td>'
					. '<td>' . self::sub_thumb( $r['sub'] ) . '</td>' // phpcs:ignore
					. '<td>' . esc_html( self::customer_name( $r['order'] ) ) . '</td>'
					. '<td>' . self::status_badge( $r['sub']['status'] ) . '</td>'
					. '<td>' . esc_html( self::money( $r['total'] ) ) . '</td></tr>';
			}
			echo '</table>';
		}
		echo '</div>';
	}

	protected static function status_badge( $status ) {
		$names = array( 'pending' => 'در انتظار تأیید', 'publish' => 'منتشرشده', 'processing' => 'در حال انجام', 'on-hold' => 'در انتظار بررسی', 'posted' => 'تحویل پست شده', 'completed' => 'تکمیل شده', 'cancel_pending' => 'معلق (درخواست لغو)', 'cancelled' => 'لغو شده' );
		$label = isset( $names[ $status ] ) ? $names[ $status ] : $status;
		return '<span class="dsup-badge ' . esc_attr( $status ) . '">' . esc_html( $label ) . '</span>';
	}

	protected static function render_products( $tid ) {
		// حالت ویرایش
		$edit_pid = isset( $_GET['dsupp_edit'] ) ? absint( $_GET['dsupp_edit'] ) : 0;
		$own_ids  = array_map( function( $r ) { return $r['id']; }, self::supplier_products( $tid ) );

		echo '<div class="dsup-card"><h2>' . ( $edit_pid ? 'ویرایش محصول' : 'ثبت محصول جدید' ) . '</h2>';
		if ( ! DSupp_State::is_active( $tid ) ) {
			echo '<div class="dsup-msg err">همکاری شما فعال نیست؛ ثبت و ویرایش محصول غیرفعال است.</div></div>';
			self::render_products_list( $tid );
			return;
		}
		$vals = array( 'title' => '', 'price' => '', 'desc' => '' );
		if ( $edit_pid && in_array( $edit_pid, $own_ids, true ) ) {
			$p = function_exists( 'wc_get_product' ) ? wc_get_product( $edit_pid ) : null;
			$vals['title'] = ( $p && method_exists( $p, 'get_name' ) ) ? (string) $p->get_name() : '';
			$vals['price'] = self::product_price_cost( $edit_pid );
			$vals['desc']  = ( $p && method_exists( $p, 'get_description' ) ) ? (string) $p->get_description() : '';
		}
		echo '<form method="post">';
		wp_nonce_field( 'dsupp_panel' );
		self::tab_field();
		echo '<input type="hidden" name="dsupp_action" value="' . ( $edit_pid ? 'prod_edit' : 'prod_add' ) . '">';
		if ( $edit_pid ) { echo '<input type="hidden" name="dsupp_pid" value="' . (int) $edit_pid . '">'; }
		echo '<div class="dsup-row"><div><label>نام محصول</label><input type="text" name="dsupp_title" required value="' . esc_attr( $vals['title'] ) . '"></div>';
		echo '<div><label>قیمت تامین شما (تومان)</label><input type="text" inputmode="numeric" name="dsupp_price" required value="' . esc_attr( $vals['price'] ) . '" placeholder="مثلاً 850000"></div></div>';
		echo '<label>توضیح کوتاه (اختیاری)</label><textarea name="dsupp_desc" rows="3" placeholder="اندازه، رنگ، جنس، گارانتی...">' . esc_textarea( $vals['desc'] ) . '</textarea>';
		echo '<button type="submit" class="dsup-btn">' . ( $edit_pid ? 'ذخیره تغییرات' : 'ثبت محصول' ) . '</button>';
		if ( $edit_pid ) { echo ' <a class="dsup-btn gray" href="' . esc_url( add_query_arg( 'dsupp_tab', 'products' ) ) . '">انصراف</a>'; }
		echo '</form></div>';
		self::render_products_list( $tid );
	}

	protected static function render_products_list( $tid ) {
		$rows = self::supplier_products( $tid );
		echo '<div class="dsup-card"><h2>محصولات شما (' . count( $rows ) . ')</h2>';
		if ( ! $rows ) {
			echo '<p class="dsup-muted">هنوز محصولی ثبت نکرده‌اید — از فرم بالا اولین محصولتان را بسازید.</p>';
		} else {
			echo '<table><tr><th>محصول</th><th>قیمت تامین شما</th><th>وضعیت</th><th>عملیات</th></tr>';
			foreach ( $rows as $r ) {
				$edit_u = add_query_arg( array( 'dsupp_tab' => 'products', 'dsupp_edit' => $r['id'] ) );
				echo '<tr><td><b>' . esc_html( $r['name'] ) . '</b></td>'
					. '<td>' . esc_html( self::money( (float) DSupp::norm_num( $r['cost'] ) ) ) . '</td>'
					. '<td>' . self::status_badge( $r['status'] ) . '</td>'
					. '<td><a class="dsup-btn gray" href="' . esc_url( $edit_u ) . '">ویرایش</a>';
				if ( 'pending' === $r['status'] ) {
					echo ' <form method="post" style="display:inline" onsubmit="return confirm(\'این محصول حذف شود؟\');">'
						. wp_nonce_field( 'dsupp_panel', '_wpnonce', true, false )
						. '<input type="hidden" name="dsupp_action" value="prod_del"><input type="hidden" name="dsupp_pid" value="' . (int) $r['id'] . '">'
						. self::tab_field_str()
						. '<button type="submit" class="dsup-btn red">حذف</button></form>';
				}
				echo '</td></tr>';
			}
			echo '</table>';
		}
		echo '</div>';
	}

	/** نسخه رشته‌ای فیلد تب (برای داخل فرم‌های این‌لاین) */
	protected static function tab_field_str() {
		$tab = isset( $_GET['dsupp_tab'] ) ? sanitize_key( wp_unslash( $_GET['dsupp_tab'] ) ) : '';
		return $tab ? '<input type="hidden" name="dsupp_tab" value="' . esc_attr( $tab ) . '">' : '';
	}

	protected static function render_orders( $tid ) {
		self::render_state_banner( $tid );
		$all = self::supplier_orders( $tid );
		$map = array(
			'all'            => array( 'همه', null ),
			'processing'     => array( 'در حال انجام', array( 'processing' ) ),
			'posted'         => array( 'تحویل پست شده', array( 'posted' ) ),
			'completed'      => array( 'تکمیل شده', array( 'completed' ) ),
			'cancel_pending' => array( 'معلق', array( 'cancel_pending' ) ),
			'cancelled'      => array( 'لغو شده', array( 'cancelled' ) ),
		);
		$flt = isset( $_GET['dsupp_f'] ) ? sanitize_key( wp_unslash( $_GET['dsupp_f'] ) ) : 'all';
		if ( 'cancel' === $flt ) { $flt = 'cancel_pending'; }
		if ( ! isset( $map[ $flt ] ) ) { $flt = 'all'; }
		$cnt = array_fill_keys( array_keys( $map ), 0 );
		$cnt['all'] = count( $all );
		foreach ( $all as $r ) { $k = (string) $r['sub']['status']; if ( isset( $cnt[ $k ] ) ) { $cnt[ $k ]++; } }
		$rows = array_values( array_filter( $all, function ( $r ) use ( $map, $flt ) {
			return null === $map[ $flt ][1] || in_array( $r['sub']['status'], $map[ $flt ][1], true );
		} ) );

		echo '<div class="dsup-card"><h2>سفارش‌های شما ' . self::tip( 'سفارش‌ها پس از ثبت مستقیم وارد روند می‌شوند و نیازی به قبول ندارند: بسته را آماده و به پست تحویل دهید و کد رهگیری را از منوی عملیات هر سفارش ثبت کنید.' ) . '</h2>';
		echo '<div class="dsup-cnts">';
		foreach ( $map as $k => $m ) {
			echo '<a href="' . esc_url( add_query_arg( array( 'dsupp_tab' => 'orders', 'dsupp_f' => $k, 'dsupp_pg' => false ) ) ) . '" class="' . ( $k === $flt ? 'on' : '' ) . '"><span>' . esc_html( $m[0] ) . '</span><b>' . number_format( $cnt[ $k ] ) . '</b></a>';
		}
		echo '</div></div>';
		if ( ! $rows ) {
			$soft = array(
				'all'            => array( 'هنوز سفارشی نرسیده', 'وقتی مشتری‌ها محصولات شما را بخرند، سفارش‌ها همین‌جا می‌نشینند.' ),
				'processing'     => array( 'همه‌چیز آماده است', 'فعلاً سفارشی برای آماده‌سازی ندارید؛ می‌توانید نفسی تازه کنید.' ),
				'posted'         => array( 'بستهٔ در راهی نیست', 'سفارش‌هایی که تحویل پست بدهید، تا ثبت کد رهگیری همین‌جا دیده می‌شوند.' ),
				'completed'      => array( 'هنوز سفارشی تکمیل نشده', 'سفارش‌ها پس از ثبت کد رهگیری، خودکار به این بخش می‌آیند.' ),
				'cancel_pending' => array( 'مورد معلقی ندارید', 'اگر درخواست لغویی در انتظار تصمیم مرکز باشد، اینجا دیده می‌شود.' ),
				'cancelled'      => array( 'سفارش لغوشده‌ای نیست', 'خبر خوب؛ تا اینجا هیچ سفارشی لغو نشده است.' ),
			);
			$sm = isset( $soft[ $flt ] ) ? $soft[ $flt ] : $soft['all'];
			echo '<div class="dsup-card"><div class="dsup-empty"><svg viewBox="0 0 120 96" width="132" height="106" aria-hidden="true"><ellipse cx="60" cy="86" rx="38" ry="5" fill="currentColor" opacity=".08"/><path d="M22 38l38-20 38 20v32l-38 18-38-18z" fill="#17a16d" opacity=".12" stroke="#17a16d" stroke-width="2" stroke-linejoin="round"/><path d="M22 38l38 20 38-20M60 58v30" fill="none" stroke="#17a16d" stroke-width="2" stroke-linejoin="round"/><path d="M41 28l38 20" stroke="#17a16d" stroke-width="2" opacity=".6"/><circle cx="96" cy="22" r="3" fill="#f5b84b"/><circle cx="20" cy="22" r="2.5" fill="#9db7e8"/><path d="M100 60l5 5m0-5l-5 5" stroke="#9db7e8" stroke-width="1.6" stroke-linecap="round"/></svg><h4>' . esc_html( $sm[0] ) . '</h4><p>' . esc_html( $sm[1] ) . '</p></div></div>';
			return;
		}
		$per   = 30;
		$pages = max( 1, (int) ceil( count( $rows ) / $per ) );
		$pg    = isset( $_GET['dsupp_pg'] ) ? max( 1, min( $pages, absint( $_GET['dsupp_pg'] ) ) ) : 1; // phpcs:ignore
		$show  = array_slice( $rows, ( $pg - 1 ) * $per, $per );

		echo '<div class="dsup-card">';
		echo '<form id="dsup-bulkf" method="get" target="_blank" style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin-bottom:10px">';
		echo '<input type="hidden" name="dsupp_labels_go" value="1"><input type="hidden" name="_dl" value="' . esc_attr( wp_create_nonce( 'dsupp_labels_bulk' ) ) . '">';
		echo '<button type="submit" class="dsup-btn" id="dsup-bulk-btn" disabled>چاپ لیبل انتخاب‌شده‌ها <span id="dsup-bulk-n"></span></button>';
		echo '<button type="button" class="dsup-btn gray" id="dsup-post-btn" disabled>تحویل پست شد (انتخاب‌شده‌ها)</button>';
		echo '<span class="dsup-muted" style="font-size:12px">سفارش‌ها را با تیک انتخاب کنید و لیبل آدرس همه را یکجا چاپ کنید.</span></form>';
		echo '<div style="overflow-x:auto"><table class="dsup-ot"><tr><th style="width:30px"><input type="checkbox" id="dsup-all" aria-label="انتخاب همه"></th><th>سفارش</th><th>محصول</th><th>مشتری</th><th>تاریخ</th><th>فروش</th><th>وضعیت</th><th>عملیات</th></tr>';
		foreach ( $show as $r ) {
			$o  = $r['order'];
			$id = (int) $r['oid'];
			$st = (string) $r['sub']['status'];
			$dt = method_exists( $o, 'get_date_created' ) ? $o->get_date_created() : null;
			echo '<tr><td>' . ( 'cancelled' !== $st ? '<input type="checkbox" class="dsup-sel" form="dsup-bulkf" name="dsupp_ids[]" value="' . $id . '">' : '' ) . '</td>'
				. '<td><b>#' . $id . '</b></td>'
				. '<td>' . self::sub_thumb( $r['sub'] ) . '</td>' // phpcs:ignore
				. '<td>' . esc_html( self::customer_name( $o ) ) . '</td>'
				. '<td>' . ( $dt ? esc_html( DSupp::jdate( 'Y/m/d', $dt->getTimestamp() ) ) : '' ) . '</td>'
				. '<td>' . esc_html( self::money( $r['total'] ) ) . '</td>'
				. '<td>' . self::status_badge( $st ) . '</td>'
				. '<td><button type="button" class="dsup-dots" data-pop="' . $id . '" aria-label="عملیات سفارش ' . $id . '"><svg viewBox="0 0 24 24" width="20" height="20" fill="currentColor"><circle cx="5" cy="12" r="1.9"/><circle cx="12" cy="12" r="1.9"/><circle cx="19" cy="12" r="1.9"/></svg></button></td></tr>';
		}
		echo '</table></div>';
		if ( $pages > 1 ) {
			echo '<div class="dsup-pager" style="margin-top:12px;display:flex;gap:6px;flex-wrap:wrap">';
			for ( $i = 1; $i <= $pages; $i++ ) {
				echo '<a class="dsup-btn ' . ( $i === $pg ? '' : 'gray' ) . '" href="' . esc_url( add_query_arg( array( 'dsupp_tab' => 'orders', 'dsupp_f' => $flt, 'dsupp_pg' => $i ) ) ) . '">' . $i . '</a>';
			}
			echo '</div>';
		}
		echo '</div>';

		echo '<form method="post" id="dsup-postf" style="display:none">';
		wp_nonce_field( 'dsupp_panel' );
		self::tab_field();
		echo '<input type="hidden" name="dsupp_action" value="order_post"></form>';
		// پنجره‌های عملیات هر سفارش
		$carriers = array( 'پست پیشتاز', 'پست سفارشی', 'چاپار', 'ماهکس', 'پیک موتوری', 'سایر' );
		foreach ( $show as $r ) {
			$o   = $r['order'];
			$sub = $r['sub'];
			$st  = (string) $sub['status'];
			$id  = (int) $r['oid'];
			$dt  = method_exists( $o, 'get_date_created' ) ? $o->get_date_created() : null;
			echo '<div class="dsup-ov" id="dsup-pop-' . $id . '" hidden><div class="dsup-md"><button type="button" class="dsup-x" aria-label="بستن">&times;</button>';
			echo '<div class="dsup-head"><h2 style="margin:0">سفارش #' . $id . ' <span class="dsup-muted">' . ( $dt ? esc_html( DSupp::jdate( 'Y/m/d H:i', $dt->getTimestamp() ) ) : '' ) . '</span></h2>' . self::status_badge( $st ) . '</div>';
			echo '<p style="margin:8px 0"><b>مشتری:</b> ' . esc_html( self::customer_name( $o ) ) . '</p>';
			echo '<table><tr><th>محصول</th><th>تعداد</th><th>قیمت شما</th><th>جمع</th></tr>';
			foreach ( (array) $sub['items'] as $it ) {
				echo '<tr><td>' . esc_html( (string) $it['name'] ) . '</td><td>× ' . (int) $it['qty'] . '</td><td>' . esc_html( self::money( $it['unit_cost'] ) ) . '</td><td>' . esc_html( self::money( $it['unit_cost'] * $it['qty'] ) ) . '</td></tr>';
			}
			if ( ! empty( $sub['ship'] ) ) {
				echo '<tr><td colspan="3">مبلغ ارسال</td><td>' . esc_html( self::money( $sub['ship'] ) ) . '</td></tr>';
			}
			echo '<tr><td colspan="3" style="border-bottom:none"><b>میزان فروش شما از این سفارش</b></td><td style="border-bottom:none"><b>' . esc_html( self::money( $r['total'] ) ) . '</b></td></tr></table>';
			if ( ! empty( $sub['no_cost'] ) ) {
				echo '<p class="dsup-muted" style="color:#c0392b">قیمت تامین برخی اقلام ثبت نشده ' . self::tip( 'مرکز مبلغ را اصلاح و به شما اطلاع می‌دهد.' ) . '</p>';
			}
			$addr = self::order_shipping_text( $o );
			if ( $addr && 'cancelled' !== $st ) { echo '<div class="dsup-addr"><b>نشانی ارسال:</b> ' . esc_html( $addr ) . '</div>'; }

			if ( 'cancel_pending' === $st ) {
				$c = (array) ( $sub['cancel'] ?? array() );
				echo '<div class="dsup-msg" style="background:#f3f0ff;border:1px solid #d9d2fb;color:#3b2f9e;line-height:2"><b>درخواست لغو شما در حال بررسی توسط مرکز است.</b><br>دلیل: ' . esc_html( (string) ( $c['reason'] ?? '' ) ) . '</div>';
			}
			if ( ! empty( $sub['cancel'] ) && in_array( $sub['cancel']['state'] ?? '', array( 'approved', 'rejected' ), true ) ) {
				$ok = 'approved' === $sub['cancel']['state'];
				echo '<div class="dsup-msg ' . ( $ok ? 'ok' : 'err' ) . '" style="line-height:2"><b>' . ( $ok ? 'لغو این سفارش توسط مرکز تأیید شد.' : 'درخواست لغو پذیرفته نشد؛ لطفاً سفارش را آماده و ارسال کنید.' ) . '</b></div>';
			}
			if ( 'cancelled' !== $st ) { echo '<p style="margin:10px 0 0">' . DSupp_Sender::button( $id ) . '</p>'; }
			if ( 'processing' === $st ) {
				echo '<form method="post" style="margin-top:10px">';
				wp_nonce_field( 'dsupp_panel' );
				self::tab_field();
				echo '<input type="hidden" name="dsupp_action" value="order_post"><input type="hidden" name="dsupp_oid" value="' . $id . '">';
				echo '<button type="submit" class="dsup-btn" onclick="return confirm(\'سفارش آماده و تحویل پست شد؟\');">تحویل پست شد</button> <span class="dsup-muted" style="font-size:12px">بعد از آن کد رهگیری را وارد کنید تا سفارش تکمیل شود.</span></form>';
			}
			if ( 'posted' === $st ) { echo '<p class="dsup-muted" style="margin:10px 0 0">این سفارش تحویل پست شده است؛ با ثبت کد رهگیری، خودکار «تکمیل شده» می‌شود.</p>'; }
			if ( in_array( $st, array( 'processing', 'posted' ), true ) ) {
				echo '<form method="post" class="dsup-row dsup-trk" style="margin-top:8px">';
				wp_nonce_field( 'dsupp_panel' );
				self::tab_field();
				echo '<input type="hidden" name="dsupp_action" value="order_track"><input type="hidden" name="dsupp_oid" value="' . $id . '">';
				echo '<div><label>کد رهگیری پستی</label><input type="text" name="dsupp_code" class="dsup-ltr" placeholder="مثلاً 24 رقم پست" required></div>';
				echo '<div class="dsup-trk-c"><label>روش ارسال</label><select name="dsupp_carrier">';
				foreach ( $carriers as $c ) { echo '<option>' . esc_html( $c ) . '</option>'; }
				echo '</select></div>';
				echo '<div class="dsup-trk-b"><button type="submit" class="dsup-btn" onclick="return confirm(\'بسته تحویل پست/حامل شده و کد رهگیری درست است؟\');">ثبت کد رهگیری</button></div></form>';
			}
			if ( 'processing' === $st ) {
				echo '<details style="margin-top:12px"><summary class="dsup-btn red" style="display:inline-block">درخواست لغو این سفارش</summary>';
				echo '<form method="post" style="margin-top:10px;background:#fbfbfe;border:1px dashed #d9d2fb;border-radius:12px;padding:12px 14px">';
				wp_nonce_field( 'dsupp_panel' );
				self::tab_field();
				echo '<input type="hidden" name="dsupp_action" value="order_cancel"><input type="hidden" name="dsupp_oid" value="' . $id . '">';
				echo '<label>دلیل لغو</label><select name="dsupp_reason" required style="width:100%;padding:9px;border:1px solid #dfe3ec;border-radius:10px;margin-bottom:10px"><option value="">انتخاب کنید…</option>';
				foreach ( DSupp_Orders::reasons() as $k => $lab ) { echo '<option value="' . esc_attr( $k ) . '">' . esc_html( $lab ) . '</option>'; }
				echo '</select>';
				echo '<label>توضیح ' . self::tip( 'حداقل ۱۰ نویسه. با ثبت درخواست، مرکز آن را بررسی می‌کند و نتیجه را به شما اعلام می‌کند. لطفاً دلیل را کامل بنویسید.' ) . '</label><textarea name="dsupp_text" rows="3" required minlength="10" maxlength="500"></textarea>';
				echo '<button type="submit" class="dsup-btn red" onclick="return confirm(\'درخواست لغو ثبت شود؟ مرکز آن را بررسی می‌کند.\');">ثبت درخواست لغو</button></form></details>';
			}
			if ( ! empty( $sub['track'] ) ) {
				echo '<p class="dsup-muted" style="margin-top:10px">کد رهگیری: <span class="dsup-ltr">' . esc_html( (string) $sub['track'] ) . '</span>' . ( ! empty( $sub['carrier'] ) ? ' — ' . esc_html( (string) $sub['carrier'] ) : '' ) . '</p>';
			}
			echo '</div></div>';
		}
		echo '<script>(function(){var d=document;function q(s,r){return Array.prototype.slice.call((r||d).querySelectorAll(s));}'
			. 'q(".dsup-dots").forEach(function(b){b.addEventListener("click",function(){var e=d.getElementById("dsup-pop-"+b.getAttribute("data-pop"));if(e)e.hidden=false;});});'
			. 'q(".dsup-ov").forEach(function(o){o.addEventListener("click",function(e){if(e.target===o||(e.target.classList&&e.target.classList.contains("dsup-x")))o.hidden=true;});});'
			. 'd.addEventListener("keydown",function(e){if(e.key==="Escape")q(".dsup-ov").forEach(function(o){o.hidden=true;});});'
			. 'var all=d.getElementById("dsup-all"),btn=d.getElementById("dsup-bulk-btn"),nn=d.getElementById("dsup-bulk-n");'
			. 'var pb=d.getElementById("dsup-post-btn"),pf=d.getElementById("dsup-postf");'
			. 'if(pb)pb.addEventListener("click",function(){var ch=q(".dsup-sel:checked");if(!ch.length||!confirm("وضعیت "+ch.length+" سفارش به «تحویل پست شده» تغییر کند؟"))return;ch.forEach(function(x){var i=d.createElement("input");i.type="hidden";i.name="dsupp_ids[]";i.value=x.value;pf.appendChild(i);});pf.submit();});'
			. 'function upd(){var c=q(".dsup-sel:checked").length;btn.disabled=!c;if(pb)pb.disabled=!c;nn.textContent=c?"("+c+")":"";}'
			. 'if(all)all.addEventListener("change",function(){q(".dsup-sel").forEach(function(x){x.checked=all.checked;});upd();});'
			. 'q(".dsup-sel").forEach(function(x){x.addEventListener("change",upd);});})();</script>';
	}

	/** متن نشانی ارسال سفارش (با فالبک‌ها و گارد متدها) */
	protected static function order_shipping_text( $o ) {
		$g = function( $m ) use ( $o ) { return method_exists( $o, $m ) ? trim( (string) call_user_func( array( $o, $m ) ) ) : ''; };
		$fn = $g( 'get_shipping_first_name' ) . ' ' . $g( 'get_shipping_last_name' );
		if ( trim( $fn ) === '' ) { $fn = $g( 'get_billing_first_name' ) . ' ' . $g( 'get_billing_last_name' ); }
		$parts = array_filter( array(
			trim( $fn ),
			trim( $g( 'get_shipping_state' ) . ' ' . $g( 'get_shipping_city' ) ),
			$g( 'get_shipping_address_1' ),
			$g( 'get_shipping_address_2' ),
			$g( 'get_shipping_postcode' ) ? 'کدپستی: ' . $g( 'get_shipping_postcode' ) : '',
			$g( 'get_billing_phone' ) ? 'تلفن: ' . $g( 'get_billing_phone' ) : '',
		) );
		return implode( ' — ', array_filter( $parts ) );
	}

	protected static function render_rma( $tid ) {
		$rows = array_reverse( self::rma_rows( $tid ) );
		echo '<div class="dsup-card"><h2>گزارش‌های عودت و مرجوعی از مرکز (' . count( $rows ) . ')</h2>';
		if ( ! $rows ) {
			echo '<p class="dsup-muted">گزارش مرجوعی‌ای برای شما ثبت نشده است.</p>';
		} else {
			echo '<table><tr><th>تاریخ</th><th>سفارش</th><th>دلیل</th><th>مبلغ</th><th>توضیح مرکز</th></tr>';
			foreach ( $rows as $r ) {
				echo '<tr><td>' . esc_html( DSupp::jdate( 'Y/m/d', (int) $r['time'] ) ) . '</td>'
					. '<td>' . ( ! empty( $r['order'] ) ? '#' . (int) $r['order'] : '<span class="dsup-muted">—</span>' ) . '</td>'
					. '<td>' . esc_html( (string) $r['reason'] ) . '</td>'
					. '<td>' . ( (float) ( $r['amount'] ?? 0 ) > 0 ? esc_html( self::money( $r['amount'] ) ) : '<span class="dsup-muted">—</span>' ) . '</td>'
					. '<td>' . esc_html( (string) ( $r['note'] ?? '' ) ) . '</td></tr>';
			}
			echo '</table>';
		}
		echo '</div>';
	}

	protected static function render_finance( $tid ) {
		self::render_state_banner( $tid );
		$f    = DSupp_Orders::finance( $tid );
		$days = DSupp_Orders::return_days();
		echo '<div class="dsup-card"><h2>وضعیت مالی شما</h2>';
		echo '<div class="dsup-grid">';
		foreach ( array(
			array( 'سفارش‌های در جریان', $f['in_progress'] ),
			array( 'در حال بررسی', $f['frozen'] ),
			array( 'در مهلت مرجوعی (' . $days . ' روز)', $f['in_window'] ),
			array( 'آماده واریز', $f['available'] ),
			array( 'مرجوعی‌ها', $f['deductions'] ),
			array( 'واریز شده به شما', $f['paid'] ),
		) as $c ) {
			echo '<div class="dsup-stat"><div class="t">' . esc_html( $c[0] ) . '</div><div class="v">' . esc_html( self::money( $c[1] ) ) . '</div></div>';
		}
		echo '</div>';
		echo '<div class="dsup-stat" style="margin-top:12px;background:#e9f8f1;border-color:#bfe8d8"><div class="t">مانده حساب شما ' . self::tip( 'پس از اینکه سفارش به مشتری تحویل داده شد و مهلت مرجوعی (' . (int) $days . ' روز) تمام شد، مبلغ آن به مانده حساب شما اضافه می‌شود و در نوبت واریز قرار می‌گیرد. مبلغ سفارش‌هایی که درخواست لغو دارند تا اعلام نتیجه نگه داشته می‌شود؛ اگر لغو تأیید شود به حساب شما اضافه نخواهد شد و اگر رد شود، مثل بقیه سفارش‌ها ادامه پیدا می‌کند.' ) . '</div><div class="v" style="color:#0e7a52">' . esc_html( self::money( max( 0, $f['balance'] ) ) ) . '</div>'
			. ( $f['balance'] < 0 ? '<div class="dsup-muted">مبلغ ' . self::tip( 'این مبلغ بیشتر از موجودی آماده واریز بوده و از واریزهای بعدی شما کم می‌شود.' ) . ' (' . esc_html( self::money( -$f['balance'] ) ) . ')</div>' : '' )
			. ( $f['next_release'] ? '<div class="dsup-muted">نزدیک‌ترین زمان واریز: ' . esc_html( DSupp::jdate( 'Y/m/d', $f['next_release'] ) ) . '</div>' : '' ) . '</div>';
		echo '</div>';

		// صورت‌حساب سفارش به سفارش
		$rows = array_slice( DSupp_Orders::supplier_rows( $tid ), 0, 100 );
		if ( $rows ) {
			echo '<div class="dsup-card"><h2>سفارش‌ها و مبلغ آن‌ها</h2><div style="overflow-x:auto"><table><tr><th>سفارش</th><th>وضعیت</th><th>مبلغ</th><th>زمان واریز</th></tr>';
			foreach ( $rows as $r ) {
				$s = $r['sub'];
				$rel = '—';
				if ( 'completed' === $s['status'] ) { $rel = DSupp::jdate( 'Y/m/d', (int) ( $s['completed_at'] ?? time() ) + $days * 86400 ); }
				elseif ( 'cancelled' === $s['status'] ) { $rel = 'لغو شده'; }
				elseif ( 'cancel_pending' === $s['status'] ) { $rel = 'در حال بررسی'; }
				echo '<tr><td>#' . (int) $r['oid'] . '</td><td>' . self::status_badge( $s['status'] ) . '</td><td>' . esc_html( self::money( $r['total'] ) ) . '</td><td>' . esc_html( $rel ) . '</td></tr>';
			}
			echo '</table></div></div>';
		}

		// ذخیره کارت/شبا
		echo '<div class="dsup-card"><h2>اطلاعات حساب برای واریز</h2>';
		echo '<form method="post">';
		wp_nonce_field( 'dsupp_panel' );
		self::tab_field();
		echo '<input type="hidden" name="dsupp_action" value="finance_save">';
		echo '<div class="dsup-row"><div><label>شماره کارت (۱۶ رقم)</label><input type="text" name="dsupp_card" class="dsup-ltr" maxlength="19" value="' . esc_attr( self::card_display( $tid ) ) . '" placeholder="6037-****-****-****"></div>';
		echo '<div><label>شماره شبا (IR + ۲۴ رقم)</label><input type="text" name="dsupp_sheba" class="dsup-ltr" value="' . esc_attr( self::sheba_display( $tid ) ) . '" placeholder="IR062960000000100324200001"></div></div>';
		echo '<button type="submit" class="dsup-btn">ذخیره اطلاعات بانکی</button></form>';
		$mask = self::card_masked( $tid );
		if ( $mask ) { echo '<p class="dsup-muted" style="margin:8px 0 0">کارت ثبت‌شده فعلی: <span class="dsup-ltr">' . esc_html( $mask ) . '</span></p>'; }
		echo '</div>';

		$pays = array_reverse( self::pay_rows( $tid ) );
		$sum  = self::payments_sum( $tid );
		echo '<div class="dsup-card"><h2>واریزی‌های مرکز به شما (' . count( $pays ) . ')</h2>';
		echo '<div class="dsup-grid" style="margin-bottom:12px"><div class="dsup-stat"><div class="t">مجموع واریزی‌ها</div><div class="v">' . esc_html( self::money( $sum ) ) . '</div></div></div>';
		if ( ! $pays ) {
			echo '<p class="dsup-muted">هنوز واریزی ثبت نشده است. پس از هر واریز، رسید آن همین‌جا برایتان نمایش داده می‌شود.</p>';
		} else {
			echo '<table><tr><th>تاریخ</th><th>مبلغ</th><th>شماره سند/پیگیری</th><th>توضیح</th><th>رسید</th></tr>';
			foreach ( $pays as $r ) {
				echo '<tr><td>' . esc_html( DSupp::jdate( 'Y/m/d', (int) $r['time'] ) ) . '</td>'
					. '<td><b>' . esc_html( self::money( $r['amt'] ?? 0 ) ) . '</b></td>'
					. '<td><span class="dsup-ltr">' . esc_html( (string) ( $r['ref'] ?? '' ) ) . '</span></td>'
					. '<td>' . esc_html( (string) ( $r['note'] ?? '' ) ) . '</td>'
					. '<td>' . ( ! empty( $r['doc'] ) && wp_get_attachment_url( (int) $r['doc'] ) ? '<a target="_blank" rel="noopener" href="' . esc_url( wp_get_attachment_url( (int) $r['doc'] ) ) . '">مشاهده</a>' : '—' ) . '</td></tr>';
			}
			echo '</table>';
		}
		echo '</div>';
	}

	/* ------------------------------------------------------------------
	 * صفحات پیشخوان مرکز (قیمت‌گذاری / در انتظار تأیید / مرجوعی / واریزی‌ها)
	 * ---------------------------------------------------------------- */

	public static function admin_menu() {
		// (v2.2.0) این صفحات با برند «دستیار شاپ» زیرمجموعه منوی واحد دستیار می‌شوند
		// نه منوی «محصولات» ووکامرس — تا مدیر یک‌جا همه بخش‌های دستیار را پیدا کند.
		// اگر به هر دلیل منوی مادر «دستیار» ثبت نشده باشد (مثلاً هسته غیرفعال است)، به همان محل قبلی برمی‌گردیم.
		global $menu;
		$dastyar_exists = false;
		foreach ( (array) $menu as $m ) {
			if ( isset( $m[2] ) && 'dastyar' === $m[2] ) {
				$dastyar_exists = true;
				break;
			}
		}
		$parent = $dastyar_exists ? 'dastyar' : 'edit.php?post_type=product';
		$pre    = $dastyar_exists ? '🏭 ' : ''; // فقط داخل منوی واحد دستیار پیشوند گروه می‌گیرد
		add_submenu_page( $parent, 'قیمت‌گذاری تامین‌کننده‌ها', $pre . 'قیمت‌گذاری تامین‌کننده', self::CAP, 'dsupp-pricing', array( __CLASS__, 'page_pricing' ) );
		$pn = DSupp_Products::pending_count();
		add_submenu_page( $parent, 'محصولات تامین‌کننده‌ها — بررسی و انتشار', $pre . 'در انتظار تأیید (تامین)' . ( $pn > 0 ? ' <span class="awaiting-mod">' . (int) $pn . '</span>' : '' ), self::CAP, 'dsupp-pending', array( 'DSupp_Products', 'page_review' ) );
		add_submenu_page( $parent, 'گزارش مرجوعی به تامین‌کننده‌ها', $pre . 'مرجوعی به تامین‌کننده', self::CAP, 'dsupp-returns', array( __CLASS__, 'page_returns' ) );
		add_submenu_page( $parent, 'واریزی‌ها و مستندات تامین‌کننده‌ها', $pre . 'واریزی‌ها (تامین)', self::CAP, 'dsupp-payments', array( __CLASS__, 'page_payments' ) );
		// v2.1.0 — منوی جدید «کاربران تامین‌کننده»: ساخت کاربر با نقش تامین‌کننده + پیوند به تامین‌کننده
		add_submenu_page( $parent, 'کاربران تامین‌کننده‌ها', $pre . 'کاربران تامین‌کننده', self::CAP, 'dsupp-users', array( __CLASS__, 'page_users' ) );
	}

	/** بازگشت به صفحه «کاربران تامین‌کننده» با پیام */
	protected static function back_users( $msg ) {
		$url = add_query_arg( array( 'page' => 'dsupp-users', 'dsupp_msg' => $msg ), admin_url( 'admin.php' ) );
		wp_safe_redirect( $url );
		exit;
	}

	/** صفحه پیشخوان مرکز: «کاربران تامین‌کننده» — ساخت کاربر با نقش تامین‌کننده + مشاهده پیوندها (v2.1.0) */
	public static function page_users() {
		if ( ! current_user_can( self::CAP ) ) { wp_die( 'دسترسی غیرمجاز' ); }
		echo '<div class="wrap dsupa" dir="rtl">';
		self::admin_css();
		echo '<h1>کاربران تامین‌کننده (نقش: تامین‌کننده)</h1>';
		self::admin_msg( array(
			'u_added'  => 'کاربر ساخته شد — نام کاربری و گذرواژه همین کاربر، ورود پنل تامین‌کننده است.',
			'u_empty'  => 'نام کاربری الزامی است.',
			'u_dup'    => 'این نام کاربری قبلاً گرفته شده — یک نام دیگر انتخاب کنید.',
			'u_short'  => 'گذرواژه باید دست‌کم ۴ نویسه باشد.',
			'u_fail'   => 'انجام نشد — دوباره تلاش کنید.',
			'u_linked' => 'پیوند ثبت شد — حالا تامین‌کننده با همان نام کاربری/گذرواژه وارد پنل می‌شود.',
		) );

		// اعتبار تازه — فقط یک‌بار به مدیر نشان داده می‌شود (برای تحویل به تامین‌کننده)
		$fkey  = 'dsupp_newusr_' . get_current_user_id();
		$flash = get_transient( $fkey );
		if ( is_array( $flash ) && ! empty( $flash['user'] ) ) {
			echo '<div class="box" style="background:#eefbf5;border:1px solid #17a16d"><h2>اعتبار تازه ساخته‌شده — همین حالا کپی و تحویل دهید (فقط همین یک‌بار دیده می‌شود)</h2>';
			echo '<p>نام کاربری: <code class="ltr">' . esc_html( (string) $flash['user'] ) . '</code>';
			if ( ! empty( $flash['pass'] ) ) {
				echo ' — گذرواژه: <code class="ltr">' . esc_html( (string) $flash['pass'] ) . '</code>';
			} else {
				echo ' — (گذرواژه همان بود که خودتان نوشتید)';
			}
			echo '</p></div>';
			delete_transient( $fkey );
		}

		// فرم ساخت کاربر جدید
		$terms = DSupp::suppliers();
		echo '<div class="box"><h2>ساخت کاربر جدید با نقش «تامین‌کننده»</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'dsupp_user_add' );
		echo '<input type="hidden" name="action" value="dsupp_user_add">';
		echo '<p><label>نام نمایشی: <input type="text" name="dsupp_display" style="width:200px" placeholder="مثلاً: تامین‌کننده رضایی"></label> ';
		echo '<label>نام کاربری (ورود پنل): <input type="text" name="dsupp_new_user" class="ltr" style="width:180px" required placeholder="rezaei-supply"></label></p>';
		echo '<p><label>گذرواژه (خالی = خودکار): <input type="text" name="dsupp_new_pass" class="ltr" style="width:180px" placeholder="اگر ننویسید، سیستم می‌سازد"></label> ';
		echo '<label>ایمیل (اختیاری): <input type="email" name="dsupp_email" class="ltr" style="width:220px"></label></p>';
		if ( $terms ) {
			echo '<p><label>پیوند به تامین‌کننده: <select name="dsupp_tid"><option value="0">— بدون پیوند (بعداً از صفحه تامین‌کننده‌ها) —</option>';
			foreach ( $terms as $t ) { echo '<option value="' . (int) $t->term_id . '">' . esc_html( $t->name ) . '</option>'; }
			echo '</select></label></p>';
		}
		echo '<button type="submit" class="button button-primary">ساخت کاربر</button></form>';
		echo '<p class="muted">نقش «تامین‌کننده» فقط اجازه مشاهده دارد و اصلاً وارد پیشخوان وردپرس نمی‌شود — ورود فقط از صفحه پنل تامین‌کننده با همین نام کاربری/گذرواژه انجام می‌شود.</p>';
		echo '</div>';

		// v2.1.1 — پیوند دستی (ترمیمی): اگر ورود «پیوند نشده» گفت، از این‌جا یک‌بار تنظیم کنید
		$users_link = function_exists( 'get_users' ) ? get_users( array( 'role' => self::ROLE ) ) : array();
		if ( $users_link && $terms ) {
			echo '<div class="box" style="background:#fffdf5;border:1px dashed #e0c275"><h2>پیوند دستی کاربر به تامین‌کننده (ترمیمی)</h2>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( 'dsupp_user_link' );
			echo '<input type="hidden" name="action" value="dsupp_user_link">';
			echo '<p><label>کاربر: <select name="dsupp_link_uid">';
			foreach ( $users_link as $u ) {
				$lbl = (string) ( $u->user_login ?? '' ) . ( $u->display_name ? ' — ' . (string) $u->display_name : '' );
				echo '<option value="' . (int) $u->ID . '">' . esc_html( $lbl ) . '</option>';
			}
			echo '</select></label> ';
			echo '<label>تامین‌کننده: <select name="dsupp_link_tid">';
			foreach ( $terms as $t ) { echo '<option value="' . (int) $t->term_id . '">' . esc_html( $t->name ) . '</option>'; }
			echo '</select></label> ';
			echo '<button type="submit" class="button button-primary">ثبت پیوند</button></p></form>';
			echo '<p class="muted">اگر هنگام ورود به پنل پیام «حساب شما فعال است ولی هنوز به هیچ تامین‌کننده‌ای پیوند نشده» را دیدید، کاربر و تامین‌کننده را این‌جا انتخاب و «ثبت پیوند» را بزنید — پیوند در هر دو سمت ذخیره و ترمیم می‌شود. معمولاً پیوند خودکار هنگام ساخت/ویرایش هم ثبت می‌شود؛ این کادر برای اطمینان است.</p>';
			echo '</div>';
		}

		// فهرست کاربران + وضعیت پیوند
		$users = function_exists( 'get_users' ) ? get_users( array( 'role' => self::ROLE ) ) : array();
		echo '<div class="box"><h2>فهرست کاربران با نقش تامین‌کننده (' . count( (array) $users ) . ')</h2>';
		if ( ! $users ) { echo '<p class="muted">هنوز کاربری با نقش تامین‌کننده نساخته‌اید.</p>'; }
		else {
			echo '<table><tr><th>نام کاربری</th><th>نام نمایشی</th><th>ایمیل</th><th>پیوند به تامین‌کننده</th><th>وضعیت پیوند</th><th></th></tr>';
			foreach ( $users as $u ) {
				$uid  = (int) $u->ID;
				$tid  = self::tid_by_user_id( $uid );
				$link = $tid ? DSupp::term_name( $tid ) : '—';
				// (v2.1.1) وضعیت دو سمت پیوند برای تشخیص سریع
				$side_t = $tid ? ( self::linked_uid( $tid ) === $uid ) : false;
				$side_u = $tid ? ( function_exists( 'get_user_meta' ) && (int) get_user_meta( $uid, DSUPP_UMETA_TID, true ) === $tid ) : false;
				$stat   = $tid ? ( ( $side_t && $side_u ) ? 'سالم (دو سمت)' : 'نیمه — با ورود بعدی خودترمیم می‌شود' ) : '—';
				echo '<tr><td><code class="ltr">' . esc_html( (string) ( $u->user_login ?? '' ) ) . '</code> <span class="muted">#' . $uid . '</span></td>';
				echo '<td>' . esc_html( (string) ( $u->display_name ?? '' ) ) . '</td>';
				echo '<td class="ltr">' . esc_html( (string) ( $u->user_email ?? '' ) ) . '</td>';
				echo '<td><strong>' . esc_html( $link ) . '</strong></td>';
				echo '<td>' . esc_html( $stat ) . '</td>';
				echo '<td><a class="button" href="' . esc_url( admin_url( 'admin.php?page=dsupp-suppliers' . ( $tid ? '&edit=' . $tid : '' ) ) ) . '">' . ( $tid ? 'ویرایش پیوند' : 'پیوند دادن' ) . '</a></td></tr>';
			}
			echo '</table>';
		}
		echo '</div>';
		echo '</div>'; // .wrap
	}

	/** ساخت کاربر جدید با نقش تامین‌کننده (+ پیوند اختیاری به تامین‌کننده) */
	public static function handle_user_add() {
		if ( ! current_user_can( self::CAP ) ) { wp_die( 'دسترسی غیرمجاز' ); }
		check_admin_referer( 'dsupp_user_add' );
		$in  = wp_unslash( $_POST ); // phpcs:ignore
		$name = isset( $in['dsupp_display'] ) ? sanitize_text_field( (string) $in['dsupp_display'] ) : '';
		$user = isset( $in['dsupp_new_user'] ) ? sanitize_user( (string) $in['dsupp_new_user'], true ) : '';
		$pass = isset( $in['dsupp_new_pass'] ) ? trim( (string) $in['dsupp_new_pass'] ) : '';
		$mail = isset( $in['dsupp_email'] ) ? sanitize_email( (string) $in['dsupp_email'] ) : '';
		$tid  = isset( $in['dsupp_tid'] ) ? absint( $in['dsupp_tid'] ) : 0;
		if ( '' === $user ) { self::back_users( 'u_empty' ); }
		if ( function_exists( 'username_exists' ) && username_exists( $user ) ) { self::back_users( 'u_dup' ); }
		$made = '';
		if ( '' === $pass ) {
			$pass = wp_generate_password( 10, false, false );
			$made = $pass;
		}
		if ( strlen( $pass ) < 4 ) { self::back_users( 'u_short' ); }
		$uid = function_exists( 'wp_insert_user' ) ? wp_insert_user( array(
			'user_login'   => $user,
			'user_pass'    => $pass,
			'user_email'   => ( is_email( $mail ) ? $mail : '' ),
			'display_name' => $name ? $name : $user,
			'role'         => self::ROLE,
		) ) : 0;
		if ( ! is_numeric( $uid ) || (int) $uid <= 0 ) { self::back_users( 'u_fail' ); }
		$uid = (int) $uid;
		if ( $tid ) { self::write_link( $uid, $tid ); } // پیوند دوطرفه کاربر ↔ تامین‌کننده
		set_transient( 'dsupp_newusr_' . get_current_user_id(), array( 'user' => $user, 'pass' => $made ), 120 );
		self::back_users( 'u_added' );
	}

	/** (v2.1.3) فعال/غیرفعال کردن ارجاع سفارش به تامین‌کننده (از صفحه تامین‌کننده‌ها) */
	public static function handle_referral_toggle() {
		if ( ! current_user_can( self::CAP ) ) { wp_die( 'دسترسی غیرمجاز' ); }
		check_admin_referer( 'dsupp_referral_toggle' );
		$on = isset( $_POST['dsupp_referral'] ) && '1' === sanitize_key( wp_unslash( $_POST['dsupp_referral'] ) );
		update_option( self::OPT_REFERRAL, $on ? 'yes' : 'no' );
		$url = add_query_arg( array( 'page' => 'dsupp-suppliers', 'dsupp_msg' => $on ? 'ref_on' : 'ref_off' ), admin_url( 'admin.php' ) );
		wp_safe_redirect( $url );
		exit;
	}

	/** پیوند دستی (ترمیمی) کاربر ↔ تامین‌کننده — برای وقتی ورود «پیوند نشده» می‌دهد (v2.1.1) */
	public static function handle_user_link() {
		if ( ! current_user_can( self::CAP ) ) { wp_die( 'دسترسی غیرمجاز' ); }
		check_admin_referer( 'dsupp_user_link' );
		$in  = wp_unslash( $_POST ); // phpcs:ignore
		$uid = isset( $in['dsupp_link_uid'] ) ? absint( $in['dsupp_link_uid'] ) : 0;
		$tid = isset( $in['dsupp_link_tid'] ) ? absint( $in['dsupp_link_tid'] ) : 0;
		if ( ! $uid || ! $tid ) { self::back_users( 'u_fail' ); }
		$wu = function_exists( 'get_userdata' ) ? get_userdata( $uid ) : false;
		if ( ! $wu || ! self::user_is_supplier( $wu ) ) { self::back_users( 'u_fail' ); }
		self::write_link( $uid, $tid );
		self::back_users( 'u_linked' );
	}

	protected static function admin_guard( $nonce_action ) {
		if ( ! current_user_can( self::CAP ) ) { wp_die( 'دسترسی غیرمجاز' ); }
		check_admin_referer( $nonce_action );
	}

	protected static function admin_back( $page, $msg, $extra = array() ) {
		$args = array_merge( array( 'page' => $page, 'dsupp_msg' => $msg ), $extra );
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function admin_css_pub() { self::admin_css(); }
	public static function admin_msg_pub( $map ) { self::admin_msg( $map ); }

	protected static function admin_css() {
		echo '<style>
		.dsupa{max-width:980px}
		.dsupa .box{background:#fff;border:1px solid #e0e3ea;border-radius:12px;padding:16px 18px;margin-bottom:16px}
		.dsupa h2{margin:0 0 12px;font-size:15px}
		.dsupa table{width:100%;border-collapse:collapse;font-size:13px}
		.dsupa th{background:#242536;color:#fff;padding:8px 10px;text-align:right;font-weight:normal}
		.dsupa td{padding:9px 10px;border-bottom:1px solid #eef0f4;vertical-align:middle}
		.dsupa tr:nth-child(even) td{background:#fafbfc}
		.dsupa .muted{color:#8a8fa3;font-size:12px}
		.dsupa .ltr{direction:ltr;unicode-bidi:isolate;display:inline-block}
		.dsupa input[type=text],.dsupa input[type=number]{padding:6px 10px;border:1px solid #dfe3ec;border-radius:8px}
		.dsupa select{padding:6px 8px;border:1px solid #dfe3ec;border-radius:8px}
		.dsupa .notice{margin:0 0 14px}
		.dsupa .badge{display:inline-block;background:#fff3d6;color:#8a6d00;border-radius:999px;padding:3px 12px;font-size:11.5px;font-weight:bold}
		</style>';
	}

	protected static function admin_msg( $map ) {
		$m = isset( $_GET['dsupp_msg'] ) ? sanitize_key( wp_unslash( $_GET['dsupp_msg'] ) ) : '';
		if ( $m && isset( $map[ $m ] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( is_callable( $map[ $m ] ) ? call_user_func( $map[ $m ] ) : $map[ $m ] ) . '</p></div>';
		} elseif ( 'bad' === $m ) {
			echo '<div class="notice notice-error is-dismissible"><p>ورودی نامعتبر بود — بدون تغییر ماند.</p></div>';
		}
	}

	/* ---------- صفحه قیمت‌گذاری (مورد ۵) ---------- */

	public static function page_pricing() {
		if ( ! current_user_can( self::CAP ) ) { wp_die( 'دسترسی غیرمجاز' ); }
		echo '<div class="wrap dsupa" dir="rtl">';
		self::admin_css();
		echo '<h1>قیمت‌گذاری تامین‌کننده‌ها</h1>';
		self::admin_msg( array(
			'saved'  => 'فرمول قیمت‌گذاری ذخیره شد.',
			'recalc' => function() { $n = isset( $_GET['n'] ) ? absint( $_GET['n'] ) : 0; return 'قیمت ' . $n . ' محصول منتشرشده با فرمول جدید بازمحاسبه شد.'; },
			'g_saved' => 'قانون همگانی سود ذخیره شد. برای اعمال روی محصولات موجود «بازمحاسبه» را بزنید.',
			'g_recalc' => function() { $n = isset( $_GET['n'] ) ? absint( $_GET['n'] ) : 0; return 'قیمت ' . $n . ' محصول بازمحاسبه شد.'; },
		) );
		DSupp_Mgmt::global_box();
		echo '<div class="box"><h2>قانون اختصاصی هر تامین‌کننده</h2><p class="muted" style="line-height:2;margin:0">اگر برای تامین‌کننده‌ای مقدار بیشتر از صفر بگذارید، بر قانون همگانی اولویت دارد (مقدار ۰ = استفاده از قانون همگانی)؛ سود اختصاصی هر محصول هم از صفحهٔ ویرایش همان محصول روی هر دو اولویت دارد. قیمت نهایی فروش سایت = فرمول روی «قیمت تامین‌کننده». «درصد روی هزینه» مثلاً ۱۵ یعنی ۱۵٪ سود؛ «مبلغ ثابت» یعنی مثلاً ۲۰٬۰۰۰ تومان اضافه؛ «ضریب» مثلاً ۱٫۲ یعنی قیمت ×۱٫۲. قیمت نهایی همیشه به نزدیک‌ترین ۱٬۰۰۰ تومانِ بالا گرد می‌شود و هنگام تأیید محصول یا تغییر قیمت، خودکار اعمال می‌شود. برای محصولات موجود بعد از تغییر فرمول، «بازمحاسبه» را بزنید.</p></div>';

		$terms = DSupp::suppliers();
		if ( ! $terms ) {
			echo '<div class="box"><p class="muted">هنوز تامین‌کننده‌ای ندارید — اول از صفحه «تامین‌کننده‌ها» بسازید.</p></div></div>';
			return;
		}
		foreach ( $terms as $t ) {
			$tid = (int) $t->term_id;
			$f   = self::formula( $tid );
			echo '<div class="box"><h2>' . esc_html( $t->name ) . ' <span class="muted">(' . (int) ( $t->count ?? 0 ) . ' محصول)</span></h2>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:flex;gap:10px;flex-wrap:wrap;align-items:center">';
			wp_nonce_field( 'dsupp_pricing_save_' . $tid );
			echo '<input type="hidden" name="action" value="dsupp_pricing_save"><input type="hidden" name="dsupp_tid" value="' . $tid . '">';
			echo '<select name="dsupp_ftype">'
				. '<option value="percent"' . selected( $f['type'], 'percent', false ) . '>درصد روی هزینه (٪)</option>'
				. '<option value="fixed"' . selected( $f['type'], 'fixed', false ) . '>مبلغ ثابت (تومان)</option>'
				. '<option value="multiplier"' . selected( $f['type'], 'multiplier', false ) . '>ضریب (×)</option>'
				. '</select>';
			echo '<input type="text" name="dsupp_fvalue" class="ltr" value="' . esc_attr( (string) ( $f['value'] ?: '' ) ) . '" placeholder="مثلاً 15" style="width:110px">';
			echo '<span class="muted">نمونه: هزینه ۱٬۰۰۰٬۰۰۰ → فروش <b>' . esc_html( self::money( self::price_final( 1000000, $f ) ) ) . '</b></span>';
			echo '<button type="submit" class="button button-primary">ذخیره فرمول</button>';
			echo '</form>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-top:10px">';
			wp_nonce_field( 'dsupp_recalc_' . $tid );
			echo '<input type="hidden" name="action" value="dsupp_recalc"><input type="hidden" name="dsupp_tid" value="' . $tid . '">';
			echo '<button type="submit" class="button" onclick="return confirm(\'قیمت همه محصولات منتشرشده این تامین‌کننده با فرمول بازمحاسبه شود؟\');">بازمحاسبه قیمت همه محصولات این تامین‌کننده</button>';
			echo '</form></div>';
		}
		echo '</div>';
	}

	public static function handle_pricing_save() {
		$tid = isset( $_POST['dsupp_tid'] ) ? absint( $_POST['dsupp_tid'] ) : 0;
		self::admin_guard( 'dsupp_pricing_save_' . $tid );
		$t = isset( $_POST['dsupp_ftype'] ) ? sanitize_key( wp_unslash( $_POST['dsupp_ftype'] ) ) : 'percent';
		if ( ! in_array( $t, array( 'percent', 'fixed', 'multiplier' ), true ) ) { $t = 'percent'; }
		$v = (float) DSupp::norm_num( wp_unslash( $_POST['dsupp_fvalue'] ?? '' ) );
		update_term_meta( $tid, DSUPP_META_FORMULA, array( 'type' => $t, 'value' => $v ) );
		self::admin_back( 'dsupp-pricing', 'saved' );
	}

	public static function handle_recalc() {
		$tid = isset( $_POST['dsupp_tid'] ) ? absint( $_POST['dsupp_tid'] ) : 0;
		self::admin_guard( 'dsupp_recalc_' . $tid );
		$n = self::recalc_supplier( $tid );
		self::admin_back( 'dsupp-pricing', 'recalc', array( 'n' => $n ) );
	}

	/* ---------- صفحه در انتظار تأیید (مورد ۳) ---------- */

	/** محصولات در انتظار بررسیِ متعلق به تامین‌کننده‌ها */
	public static function pending_products() {
		$list = function_exists( 'wc_get_products' ) ? wc_get_products( array( 'limit' => -1, 'status' => 'pending', 'return' => 'objects' ) ) : array();
		$out  = array();
		foreach ( (array) $list as $p ) {
			$pid = ( is_object( $p ) && method_exists( $p, 'get_id' ) ) ? (int) $p->get_id() : 0;
			$tid = $pid ? DSupp::product_supplier_id( $pid ) : 0;
			if ( ! $pid || ! $tid ) { continue; }
			$out[] = array( 'id' => $pid, 'tid' => $tid, 'name' => method_exists( $p, 'get_name' ) ? (string) $p->get_name() : '' );
		}
		return $out;
	}

	public static function page_pending() {
		if ( ! current_user_can( self::CAP ) ) { wp_die( 'دسترسی غیرمجاز' ); }
		echo '<div class="wrap dsupa" dir="rtl">';
		self::admin_css();
		echo '<h1>محصولات در انتظار تأیید تامین‌کننده‌ها</h1>';
		self::admin_msg( array( 'approved' => 'محصول تأیید و منتشر شد؛ قیمت نهایی هم اعمال گردید.', 'rejected' => 'محصول رد و به زباله‌دان منتقل شد.' ) );
		$rows = self::pending_products();
		echo '<div class="box">';
		if ( ! $rows ) {
			echo '<p class="muted">محصول در انتظاری از هیچ تامین‌کننده‌ای نیست.</p>';
		} else {
			echo '<table><tr><th>محصول</th><th>تامین‌کننده</th><th>قیمت تامین</th><th>قیمت نهایی (طبق فرمول)</th><th>عملیات</th></tr>';
			foreach ( $rows as $r ) {
				$cost  = (float) DSupp::norm_num( self::product_price_cost( $r['id'] ) );
				$final = self::price_final( $cost, self::formula( $r['tid'] ) );
				echo '<tr><td><b>' . esc_html( $r['name'] ) . '</b> <span class="muted">#' . (int) $r['id'] . '</span></td>'
					. '<td>' . esc_html( DSupp::term_name( $r['tid'] ) ) . '</td>'
					. '<td>' . esc_html( self::money( $cost ) ) . '</td>'
					. '<td><b>' . esc_html( self::money( $final ) ) . '</b></td>'
					. '<td>'
					. '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline">'
					. wp_nonce_field( 'dsupp_approve_' . $r['id'], '_wpnonce', true, false )
					. '<input type="hidden" name="action" value="dsupp_approve"><input type="hidden" name="dsupp_pid" value="' . (int) $r['id'] . '">'
					. '<button type="submit" class="button button-primary button-small">تأیید و انتشار</button></form> '
					. '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline">'
					. wp_nonce_field( 'dsupp_reject_' . $r['id'], '_wpnonce', true, false )
					. '<input type="hidden" name="action" value="dsupp_reject"><input type="hidden" name="dsupp_pid" value="' . (int) $r['id'] . '">'
					. '<button type="submit" class="button button-small" onclick="return confirm(\'این محصول رد و به زباله‌دان برود؟\');">رد</button></form>'
					. '</td></tr>';
			}
			echo '</table>';
		}
		echo '</div></div>';
	}

	public static function handle_approve() {
		$pid = isset( $_POST['dsupp_pid'] ) ? absint( $_POST['dsupp_pid'] ) : 0;
		self::admin_guard( 'dsupp_approve_' . $pid );
		$tid = DSupp::product_supplier_id( $pid );
		if ( $pid && $tid ) {
			wp_update_post( array( 'ID' => $pid, 'post_status' => 'publish' ) );
			self::apply_price( $pid, $tid );
		}
		self::admin_back( 'dsupp-pending', 'approved' );
	}

	public static function handle_reject() {
		$pid = isset( $_POST['dsupp_pid'] ) ? absint( $_POST['dsupp_pid'] ) : 0;
		self::admin_guard( 'dsupp_reject_' . $pid );
		if ( $pid ) { wp_trash_post( $pid ); }
		self::admin_back( 'dsupp-pending', 'rejected' );
	}

	/* ---------- صفحه مرجوعی (مورد ۷) ---------- */

	public static function page_returns() {
		if ( ! current_user_can( self::CAP ) ) { wp_die( 'دسترسی غیرمجاز' ); }
		echo '<div class="wrap dsupa" dir="rtl">';
		self::admin_css();
		echo '<h1>گزارش عودت/مرجوعی به تامین‌کننده‌ها</h1>';
		self::admin_msg( array( 'rma_added' => 'گزارش برای پنل تامین‌کننده ارسال شد.', 'rma_deleted' => 'گزارش حذف شد.' ) );
		$terms = DSupp::suppliers();

		echo '<div class="box"><h2>ارسال گزارش جدید</h2>';
		if ( ! $terms ) {
			echo '<p class="muted">اول تامین‌کننده بسازید.</p>';
		} else {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( 'dsupp_rma_add' );
			echo '<input type="hidden" name="action" value="dsupp_rma_add">';
			echo '<p><label>تامین‌کننده: <select name="dsupp_tid">';
			foreach ( $terms as $t ) { echo '<option value="' . (int) $t->term_id . '">' . esc_html( $t->name ) . '</option>'; }
			echo '</select></label> ';
			echo '<label>شماره سفارش (اختیاری): <input type="number" name="dsupp_order" class="ltr" style="width:110px"></label> ';
			echo '<label>مبلغ کسر (تومان، اختیاری): <input type="text" name="dsupp_amount" class="ltr" style="width:130px"></label></p>';
			echo '<p><label>دلیل عودت: <input type="text" name="dsupp_reason" style="width:340px" required placeholder="مثلاً: کالا معیوب از انبار مشتری برگشت"></label></p>';
			echo '<p><label>توضیح برای تامین‌کننده: <input type="text" name="dsupp_note" style="width:340px" placeholder="جزئیات، زمان تحویل به انبار مرکز، ..."></label></p>';
			echo '<button type="submit" class="button button-primary">ارسال به پنل تامین‌کننده</button></form>';
		}
		echo '</div>';

		$rows = array_reverse( self::rma_rows() );
		echo '<div class="box"><h2>گزارش‌های ارسال‌شده (' . count( $rows ) . ')</h2>';
		if ( ! $rows ) { echo '<p class="muted">گزارشی ثبت نشده است.</p>'; }
		else {
			echo '<table><tr><th>تاریخ</th><th>تامین‌کننده</th><th>سفارش</th><th>دلیل</th><th>مبلغ کسر</th><th>توضیح</th><th></th></tr>';
			foreach ( $rows as $r ) {
				echo '<tr><td>' . esc_html( DSupp::jdate( 'Y/m/d', (int) $r['time'] ) ) . '</td>'
					. '<td>' . esc_html( DSupp::term_name( (int) $r['tid'] ) ) . '</td>'
					. '<td>' . ( ! empty( $r['order'] ) ? '#' . (int) $r['order'] : '—' ) . '</td>'
					. '<td>' . esc_html( (string) $r['reason'] ) . '</td>'
					. '<td>' . ( (float) ( $r['amount'] ?? 0 ) > 0 ? esc_html( self::money( $r['amount'] ) ) : '—' ) . '</td>'
					. '<td>' . esc_html( (string) ( $r['note'] ?? '' ) ) . '</td>'
					. '<td><a class="button button-small" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=dsupp_rma_del&id=' . rawurlencode( (string) $r['id'] ) ), 'dsupp_rma_del' ) ) . '" onclick="return confirm(\'حذف شود؟\');">حذف</a></td></tr>';
			}
			echo '</table>';
		}
		echo '</div></div>';
	}

	public static function handle_rma_add() {
		self::admin_guard( 'dsupp_rma_add' );
		$tid    = isset( $_POST['dsupp_tid'] ) ? absint( $_POST['dsupp_tid'] ) : 0;
		$reason = isset( $_POST['dsupp_reason'] ) ? sanitize_text_field( wp_unslash( $_POST['dsupp_reason'] ) ) : '';
		if ( ! $tid || '' === $reason ) { self::admin_back( 'dsupp-returns', 'bad' ); }
		self::add_rma(
			$tid,
			isset( $_POST['dsupp_order'] ) ? absint( $_POST['dsupp_order'] ) : 0,
			$reason,
			wp_unslash( $_POST['dsupp_amount'] ?? '' ),
			isset( $_POST['dsupp_note'] ) ? sanitize_text_field( wp_unslash( $_POST['dsupp_note'] ) ) : ''
		);
		self::admin_back( 'dsupp-returns', 'rma_added' );
	}

	public static function handle_rma_del() {
		self::admin_guard( 'dsupp_rma_del' );
		self::del_rma( isset( $_GET['id'] ) ? sanitize_text_field( wp_unslash( $_GET['id'] ) ) : '' );
		self::admin_back( 'dsupp-returns', 'rma_deleted' );
	}

	/* ---------- صفحه واریزی‌ها (مورد ۱۰) ---------- */

	public static function page_payments() {
		if ( ! current_user_can( self::CAP ) ) { wp_die( 'دسترسی غیرمجاز' ); }
		echo '<div class="wrap dsupa" dir="rtl">';
		self::admin_css();
		echo '<h1>واریزی‌ها و مستندات تامین‌کننده‌ها</h1>';
		self::admin_msg( array( 'pay_added' => 'واریز ثبت شد و در پنل تامین‌کننده قابل مشاهده است.', 'pay_deleted' => 'واریز حذف شد.' ) );
		$terms = DSupp::suppliers();

		echo '<div class="box"><h2>ثبت واریز جدید</h2>';
		if ( ! $terms ) {
			echo '<p class="muted">اول تامین‌کننده بسازید.</p>';
		} else {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( 'dsupp_pay_add' );
			echo '<input type="hidden" name="action" value="dsupp_pay_add">';
			echo '<p><label>تامین‌کننده: <select name="dsupp_tid">';
			foreach ( $terms as $t ) {
				$extra = array();
				if ( self::card( $t->term_id ) ) { $extra[] = 'کارت ' . self::card_masked( $t->term_id ); }
				if ( self::sheba( $t->term_id ) ) { $extra[] = 'شبا دارد'; }
				echo '<option value="' . (int) $t->term_id . '">' . esc_html( $t->name ) . ( $extra ? ' — ' . esc_html( implode( '، ', $extra ) ) : '' ) . '</option>';
			}
			echo '</select></label> ';
			echo '<label>مبلغ (تومان): <input type="text" name="dsupp_amount" class="ltr" style="width:140px" required></label> ';
			echo '<label>شماره سند/پیگیری بانکی: <input type="text" name="dsupp_ref" class="ltr" style="width:170px"></label></p>';
			echo '<p><label>توضیح: <input type="text" name="dsupp_note" style="width:420px" placeholder="مثلاً: تسویه سفارش‌های تیرماه"></label></p>';
			echo '<button type="submit" class="button button-primary">ثبت واریز</button></form>';
			echo '<p class="muted">مقصد واریز (کارت/شبای هر تامین‌کننده) از صفحه «تامین‌کننده‌ها ← ویرایش» یا از خود پنلِ تامین‌کننده ثبت می‌شود و همین‌جا جلوی نام او دیده می‌شود.</p>';
		}
		echo '</div>';

		$rows = array_reverse( self::pay_rows() );
		echo '<div class="box"><h2>واریزی‌های ثبت‌شده (' . count( $rows ) . ')</h2>';
		if ( ! $rows ) { echo '<p class="muted">واریزی ثبت نشده است.</p>'; }
		else {
			echo '<table><tr><th>تاریخ</th><th>تامین‌کننده</th><th>مبلغ</th><th>سند/پیگیری</th><th>توضیح</th><th></th></tr>';
			foreach ( $rows as $r ) {
				echo '<tr><td>' . esc_html( DSupp::jdate( 'Y/m/d', (int) $r['time'] ) ) . '</td>'
					. '<td>' . esc_html( DSupp::term_name( (int) $r['tid'] ) ) . '</td>'
					. '<td><b>' . esc_html( self::money( $r['amt'] ?? 0 ) ) . '</b></td>'
					. '<td><span class="ltr">' . esc_html( (string) ( $r['ref'] ?? '' ) ) . '</span></td>'
					. '<td>' . esc_html( (string) ( $r['note'] ?? '' ) ) . '</td>'
					. '<td><a class="button button-small" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=dsupp_pay_del&id=' . rawurlencode( (string) $r['id'] ) ), 'dsupp_pay_del' ) ) . '" onclick="return confirm(\'حذف شود؟\');">حذف</a></td></tr>';
			}
			echo '</table>';
		}
		echo '</div></div>';
	}

	public static function handle_pay_add() {
		self::admin_guard( 'dsupp_pay_add' );
		$tid = isset( $_POST['dsupp_tid'] ) ? absint( $_POST['dsupp_tid'] ) : 0;
		$amt = (float) DSupp::norm_num( wp_unslash( $_POST['dsupp_amount'] ?? '' ) );
		if ( ! $tid || $amt <= 0 ) { self::admin_back( 'dsupp-payments', 'bad' ); }
		self::add_payment(
			$tid,
			$amt,
			isset( $_POST['dsupp_ref'] ) ? sanitize_text_field( wp_unslash( $_POST['dsupp_ref'] ) ) : '',
			isset( $_POST['dsupp_note'] ) ? sanitize_text_field( wp_unslash( $_POST['dsupp_note'] ) ) : ''
		);
		self::admin_back( 'dsupp-payments', 'pay_added' );
	}

	public static function handle_pay_del() {
		self::admin_guard( 'dsupp_pay_del' );
		self::del_payment( isset( $_GET['id'] ) ? sanitize_text_field( wp_unslash( $_GET['id'] ) ) : '' );
		if ( ! empty( $_GET['back'] ) ) { delete_transient( 'dsupp_alarm_cnt' ); wp_safe_redirect( add_query_arg( 'dsr', 'del', add_query_arg( array( 'page' => 'dsupp-report', 'tid' => absint( $_GET['back'] ) ), admin_url( 'admin.php' ) ) ) ); exit; }
		self::admin_back( 'dsupp-payments', 'pay_deleted' );
	}
}

// راه‌اندازی
DSupp::instance();
DSupp_Panel::boot();
DSupp_Orders::boot(); // v3.0.0
DSupp_Mgmt::boot();
DSupp_Report::boot(); // v3.13.0
DSupp_Signup::boot();
DSupp_Inbox::boot();   // v3.7.0 — اعلان/تیکت/پیامک
DSupp_TK::boot();      // v3.8.0
DSupp_Sender::boot();  // v3.8.0
DSupp_Texts::boot();   // v3.0.0
