<?php
/**
 * Dastyar_Menu — سازمان‌دهی منوی مدیریت در سه منوی اصلی (v1.16.0)
 *
 *   ۱) فروشندگان   — فروشندگان، مشتری‌ها، پنل فروشنده، قیمت‌گذاری، اشتراک، کیف پول، مرجوعی، پیشنهادها
 *   ۲) تامین‌کنندگان — تامین‌کننده‌ها، ثبت‌نام، مدیریت/قطع همکاری، محصول و قیمت، لغو، مرجوعی، واریزی، تنظیمات و متن‌ها
 *   ۳) دستیار       — کنسول مرکز + تنظیمات (وضعیت، پیامک، توقف، کاتالوگ، درهم) + لاگ‌ها و پشتیبان
 *
 * روش: همهٔ افزونه‌ها صفحه‌هایشان را مثل قبل ثبت می‌کنند (اسلاگ‌ها و آدرس‌ها دست‌نخورده)؛ این کلاس در پایان admin_menu
 * (اولویت ۹۹۹۹۹) زیرمنوها را به سه منوی جدید «منتقل» می‌کند: callback هر صفحه از هوک ثبت‌شده‌اش برداشته و زیر والد
 * جدید دوباره ثبت می‌شود (تا نام هوک و دسترسی صفحه درست بماند). هر منو با یک صفحهٔ «نمای کلی» (کارت‌های گروه‌بندی‌شده
 * با آیکن و شمارندهٔ کارهای منتظر) شروع می‌شود. صفحه‌هایی که در نقشه نیستند، در منوی «دستیار» می‌مانند.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Dastyar_Menu {

	const CAP = 'manage_woocommerce';

	/** تعریف منوها: id => [slug والد, عنوان، توضیح، آیکن، موقعیت] */
	protected static function menus() {
		return array(
			'vendors'   => array( 'slug' => 'dsh-vendors',   'title' => 'فروشندگان',     'desc' => 'مدیریت فروشندگان، مشتری‌ها، قیمت‌گذاری، اشتراک، کیف پول و پشتیبانی آن‌ها', 'icon' => 'm_store',   'pos' => '2.1' ),
			'suppliers' => array( 'slug' => 'dsh-suppliers', 'title' => 'تامین‌کنندگان', 'desc' => 'ثبت‌نام، همکاری، محصولات، قیمت، سفارش، لغو و تسویه با تامین‌کنندگان',        'icon' => 'm_factory', 'pos' => '2.2' ),
			'dastyar'   => array( 'slug' => 'dastyar',       'title' => 'دستیار',        'desc' => 'کنسول مرکز و تنظیمات دستیار شاپ: وضعیت، پیامک، کاتالوگ، لاگ‌ها و پشتیبان‌گیری',    'icon' => 'm_sliders', 'pos' => '3' ),
		);
	}

	/**
	 * نقشه صفحه‌ها: menu => [ [slug, برچسب تمیز، گروه، آیکن، توضیح], ... ] — ترتیب همین است.
	 * slug «dastyar» (مرجوعی) با نام جدید dastyar-rma منتقل می‌شود.
	 */
	protected static function map() {
		return array(
			'vendors' => array(
				array( 'dastyar-vendors',          'فروشندگان',                  'مدیریت فروشندگان', 'users',   'تأیید، تعلیق و مدیریت حساب فروشندگان و درخواست‌های ثبت‌نامشان' ),
				array( 'da-customers',             'مشتری‌ها',                   'مدیریت فروشندگان', 'book',    'دفترچه، رتبه‌بندی، برچسب‌گذاری و یادداشت داخلی' ),
				array( 'dvp_panel',                'پنل فروشنده',                'مدیریت فروشندگان', 'panel',   'تنظیمات پنل اختصاصی فروشنده‌ها و برگهٔ آن' ),
				array( 'dastyar-pricing-formulas', 'فرمول قیمت‌گذاری',            'قیمت و اشتراک',    'formula', 'قیمت تامین هر فروشنده: فرمول اختصاصی، گرید و سراسری' ),
				array( 'dastyar-subscriptions',    'بسته‌ها و اشتراک‌ها',         'قیمت و اشتراک',    'gift',    'بسته‌های فروش و اشتراک فروشندگان' ),
				array( 'dastyar-services',         'خدمات و بسته‌ها',             'قیمت و اشتراک',    'gift',    'خدمات پشتیبانی و فنی، قیمت‌گذاری و درخواست‌های آپشن فروشندگان' ),
				array( 'da-wallet',                'کیف پول',                    'مالی',             'wallet',  'مانده، شارژ دستی، سقف اعتبار و دفتر گردش حساب' ),
				array( 'dastyar-rma',              'عودت و مرجوعی',              'پشتیبانی',         'return',  'بررسی درخواست‌های مرجوعی و عودت کالا' ),
				array( 'dastyar-refunds-legacy',   'مرجوعی‌های قدیمی',           'پشتیبانی',         'archive', 'درخواست‌های مرجوعی روش قدیمی' ),
				array( 'dastyar-suggestions',      'پیشنهادهای محصول',           'پشتیبانی',         'bulb',    'پیشنهاد محصول جدید از طرف فروشندگان' ),
			),
			'suppliers' => array(
				array( 'dsupp-suppliers', 'تامین‌کننده‌ها',            'مدیریت تامین‌کنندگان', 'factory', 'فهرست تامین‌کننده‌ها، اطلاعات تماس و تعیین دسته‌جمعی' ),
				array( 'dsupp-apps',      'درخواست‌های ثبت‌نام',         'مدیریت تامین‌کنندگان', 'userplus', 'بررسی، تأیید یا رد متقاضیان ثبت‌نام عمومی' ),
				array( 'dsupp-manage',    'مدیریت و همکاری',            'مدیریت تامین‌کنندگان', 'shield',  'تعلیق، قطع همکاری، فعال‌سازی مجدد، عملکرد و دفتر ممیزی' ),
				array( 'dsupp-users',     'کاربران تامین‌کننده',         'مدیریت تامین‌کنندگان', 'users',   'حساب‌های ورود به پنل و پیوند آن‌ها به تامین‌کننده' ),
				array( 'dsupp-inbox',     'اعلان و تیکت',               'ارتباط با تامین‌کنندگان', 'sms', 'اعلان همگانی یا انتخابی، پیامک و پاسخ به تیکت‌های تامین‌کننده‌ها' ),
				array( 'dsupp-pending',   'محصولات در انتظار تأیید',      'محصول و قیمت',        'inbox',   'تأیید یا رد محصولات ثبت‌شده توسط تامین‌کننده‌ها' ),
				array( 'dsupp-pricing',   'قیمت‌گذاری و سود',            'محصول و قیمت',        'tag',     'قانون سود همگانی، سود هر تامین‌کننده و بازمحاسبه' ),
				array( 'dsupp-cancels',   'درخواست‌های لغو',             'سفارش و مالی',        'cancel',  'سفارش‌های «معلق (درخواست لغو)» منتظر تصمیم مرکز' ),
				array( 'dsupp-returns',   'مرجوعی به تامین‌کننده',       'سفارش و مالی',        'return',  'ثبت عودت و کسر از طلب تامین‌کننده' ),
				array( 'dsupp-report',    'گزارش مالی تامین‌کننده‌ها',   'سفارش و مالی',        'chart',   'فروش، سررسید و آلارم واریز هر تامین‌کننده، ثبت واریز با بارگذاری سند' ),
				array( 'dsupp-payments',  'واریزی‌ها',                   'سفارش و مالی',        'money',   'ثبت واریزی‌ها و مستندات تسویه' ),
				array( 'dsupp-settings',  'تنظیمات تامین',               'تنظیمات',             'settings', 'مهلت مرجوعی، ثبت‌نام عمومی، قوانین همکاری' ),
				array( 'dsupp-texts',     'متن‌های ورود و ثبت‌نام',      'تنظیمات',             'text',    'ویرایش همهٔ متن‌های صفحهٔ ورود و ثبت‌نام تامین‌کننده' ),
			),
			'dastyar' => array(
				array( 'da-dash',                 'داشبورد کنسول',   'کنسول مرکز', 'dash',     'نمای کلی فروش، سفارش و شاخص‌های روز' ),
				array( 'da-orders',               'عملیات سفارش',    'کنسول مرکز', 'receipt',  'ابزارهای عملیاتی روی سفارش‌ها' ),
				array( 'da-reports',              'گزارش‌ها',        'کنسول مرکز', 'chart',    'گزارش‌های فروش و عملکرد' ),
				array( 'da-finance',              'مالی و تسویه',    'کنسول مرکز', 'money',    'گزارش‌های مالی و تسویه' ),
				array( 'da-health',               'سلامت پلتفرم',    'کنسول مرکز', 'heart',    'پایش سلامت و هشدارهای سیستم' ),
				array( 'da-tools',                'ابزارها',         'کنسول مرکز', 'tools',    'ابزارهای نگهداری و عیب‌یابی' ),
				array( 'dastyar-status',          'وضعیت و تنظیمات', 'تنظیمات',    'settings', 'تنظیمات اصلی دستیار شاپ، نرخ درهم و رده‌بندی فروشندگان' ),
				array( 'da-settings',             'تنظیمات کنسول',   'تنظیمات',    'sliders',  'روشن/خاموش‌کردن ماژول‌های کنسول مرکز' ),
				array( 'dastyar-sms',             'پیامک',           'تنظیمات',    'sms',      'سرویس پیامک، الگوها و رویدادها' ),
				array( 'dastyar-pause',           'توقف موقت',       'تنظیمات',    'pause',    'توقف موقت ثبت سفارش فروشندگان' ),
				array( 'dct_catalog',             'کاتالوگ',         'تنظیمات',    'book',     'آرشیو و صفحه محصول برنددار' ),
				array( 'dastyar-aed-grid',        'قیمت درهمی سریع', 'تنظیمات',    'swap',     'ویرایش سریع قیمت و موجودی محصولات مستقل (درهمی)' ),
				array( 'dastyar-logs',            'لاگ API',         'پایش و پشتیبان', 'log',   'رخدادهای API و ارتباط با سایت فروشندگان' ),
				array( 'dastyar-webhooks',        'وب‌هوک‌ها',        'پایش و پشتیبان', 'link',  'ارسال‌های وب‌هوک و خطاهای آن‌ها' ),
				array( 'dastyar-backup',          'پشتیبان‌گیری',     'پایش و پشتیبان', 'backup', 'نسخهٔ پشتیبان و بازیابی تنظیمات' ),
			),
		);
	}

	/* ------------------------------------------------------------------
	 * آیکن‌ها — منوی اصلی (پرشده، base64) و کارت‌ها (خطی)
	 * ---------------------------------------------------------------- */

	protected static function menu_icon( $key ) {
		$p = array(
			'm_store'   => '<path d="M3 3h14l2 5a2.5 2.5 0 0 1-4.500 1.500A2.500 2.500 0 0 1 10 10a2.500 2.500 0 0 1-4.500-.5A2.500 2.500 0 0 1 1 8z"/><path d="M3 11.600a4 4 0 0 0 2.500-.8 4 4 0 0 0 4.500 0 4 4 0 0 0 4.500 0 4 4 0 0 0 2.500.8V17H3z"/>',
			'm_factory' => '<path d="M2 17V8.500l5 3V8.500l5 3V3h4v14z"/><rect x="4" y="13" width="2" height="2"/><rect x="9" y="13" width="2" height="2"/><rect x="14" y="13" width="2" height="2" fill="#000" opacity=".0"/>',
			'm_sliders' => '<path d="M3 5h7v2H3zM14 5h3v2h-3zM3 9h2v2H3zM9 9h8v2H9zM3 13h8v2H3zM15 13h2v2h-2z"/><circle cx="12" cy="6" r="2.300"/><circle cx="7" cy="10" r="2.300"/><circle cx="13" cy="14" r="2.300"/>',
		);
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="#a7aaad">' . ( $p[ $key ] ?? '' ) . '</svg>';
		return 'data:image/svg+xml;base64,' . base64_encode( $svg );
	}

	/** آیکن خطی کارت (۲۴×۲۴) */
	public static function svg( $key ) {
		$p = array(
			'users'    => '<circle cx="9" cy="8" r="3.200"/><path d="M3 19c0-3.300 2.700-6 6-6s6 2.700 6 6"/><circle cx="17" cy="9" r="2.400"/><path d="M16 14c2.800 0 5 2.200 5 5"/>',
			'book'     => '<path d="M5 4h10a3 3 0 0 1 3 3v13H8a3 3 0 0 1-3-3z"/><path d="M5 17a3 3 0 0 1 3-3h10"/>',
			'panel'    => '<rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="9" cy="11" r="2"/><path d="M6 16c.5-1.500 1.700-2 3-2s2.500.5 3 2M14 10h4M14 14h4"/>',
			'formula'  => '<rect x="5" y="3" width="14" height="18" rx="2"/><path d="M8 7h8M8 12h.01M12 12h.01M16 12h.01M8 16h.01M12 16h.01M16 16h.01"/>',
			'gift'     => '<rect x="3" y="8" width="18" height="4" rx="1"/><path d="M5 12v8h14v-8M12 8v12M12 8c-2-3.500-6-3-5 0 .6 1.700 3 0 5 0zm0 0c2-3.500 6-3 5 0-.6 1.700-3 0-5 0z"/>',
			'wallet'   => '<path d="M4 7a2 2 0 0 1 2-2h11v4"/><rect x="3" y="7" width="18" height="12" rx="2"/><circle cx="16.500" cy="13" r="1.200"/>',
			'return'   => '<path d="M4 8h11a5 5 0 0 1 0 10H8"/><path d="M8 4L4 8l4 4"/>',
			'archive'  => '<rect x="3" y="4" width="18" height="5" rx="1"/><path d="M5 9v10h14V9M10 13h4"/>',
			'bulb'     => '<path d="M9 18h6M10 21h4M12 3a6 6 0 0 0-3.500 10.900c.5.400.8 1 .8 1.600V16h5.400v-.5c0-.6.3-1.200.8-1.600A6 6 0 0 0 12 3z"/>',
			'factory'  => '<path d="M3 20V10l6 3V10l6 3V4h4v16z"/><path d="M7 17h.01M12 17h.01M17 17h.01"/>',
			'userplus' => '<circle cx="10" cy="8" r="3.500"/><path d="M3 20c0-3.900 3.100-7 7-7M17 11v6M14 14h6"/>',
			'shield'   => '<path d="M12 3l8 3v6c0 5-3.500 8-8 9-4.500-1-8-4-8-9V6z"/><path d="M9 12l2 2 4-4"/>',
			'inbox'    => '<path d="M3 13l3-8h12l3 8v6H3z"/><path d="M3 13h5l1 2h6l1-2h5"/>',
			'tag'      => '<path d="M3 12V4h8l10 10-8 8z"/><circle cx="7.500" cy="8.500" r="1.200"/>',
			'cancel'   => '<circle cx="12" cy="12" r="9"/><path d="M5.600 5.600l12.800 12.800"/>',
			'money'    => '<rect x="3" y="6" width="18" height="12" rx="2"/><circle cx="12" cy="12" r="2.500"/><path d="M6 12h.01M18 12h.01"/>',
			'settings' => '<path d="M4 7h10M18 7h2M4 17h2M10 17h10"/><circle cx="16" cy="7" r="2"/><circle cx="8" cy="17" r="2"/>',
			'text'     => '<path d="M4 20h4L19 9l-4-4L4 16z"/><path d="M13 7l4 4"/>',
			'dash'     => '<rect x="3" y="3" width="8" height="8" rx="1.500"/><rect x="13" y="3" width="8" height="5" rx="1.500"/><rect x="13" y="10" width="8" height="11" rx="1.500"/><rect x="3" y="13" width="8" height="8" rx="1.500"/>',
			'receipt'  => '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6"/>',
			'chart'    => '<path d="M4 20V4M4 20h16"/><path d="M8 16v-4M12 16V8M16 16v-6"/>',
			'heart'    => '<path d="M12 20s-7-4.500-7-10a4 4 0 0 1 7-2.500A4 4 0 0 1 19 10c0 5.500-7 10-7 10z"/>',
			'tools'    => '<path d="M14.500 6.500a4 4 0 0 0-5 5L4 17l3 3 5.500-5.500a4 4 0 0 0 5-5l-2.500 2.500-2.500-.5-.5-2.500z"/>',
			'sliders'  => '<path d="M4 6h8M16 6h4M4 12h3M11 12h9M4 18h9M17 18h3"/><circle cx="14" cy="6" r="2"/><circle cx="9" cy="12" r="2"/><circle cx="15" cy="18" r="2"/>',
			'sms'      => '<path d="M4 5h16v11H9l-5 4z"/><path d="M8 9h8M8 12h5"/>',
			'pause'    => '<circle cx="12" cy="12" r="9"/><path d="M10 9v6M14 9v6"/>',
			'swap'     => '<path d="M7 7h12l-3-3M17 17H5l3 3"/>',
			'log'      => '<path d="M6 3h9l4 4v14H6z"/><path d="M14 3v5h5M9 12h6M9 16h6"/>',
			'link'     => '<path d="M10 14a4 4 0 0 0 5.700 0l3-3a4 4 0 0 0-5.700-5.700l-1 1"/><path d="M14 10a4 4 0 0 0-5.700 0l-3 3A4 4 0 0 0 11 18.700l1-1"/>',
			'backup'   => '<ellipse cx="12" cy="6" rx="7" ry="3"/><path d="M5 6v6c0 1.700 3.100 3 7 3s7-1.300 7-3V6M5 12v6c0 1.700 3.100 3 7 3s7-1.300 7-3v-6"/>',
			'm_store'  => '<path d="M4 4h16l2 5a3 3 0 0 1-5 1.500A3 3 0 0 1 12 11a3 3 0 0 1-5-.5A3 3 0 0 1 2 9z"/><path d="M4 12v8h16v-8M10 20v-5h4v5"/>',
			'm_factory'=> '<path d="M3 20V10l6 3V10l6 3V4h4v16z"/><path d="M7 17h.01M12 17h.01M17 17h.01"/>',
			'm_sliders'=> '<path d="M4 6h8M16 6h4M4 12h3M11 12h9M4 18h9M17 18h3"/><circle cx="14" cy="6" r="2"/><circle cx="9" cy="12" r="2"/><circle cx="15" cy="18" r="2"/>',
		);
		$d = $p[ $key ] ?? '<circle cx="12" cy="12" r="8"/>';
		return '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $d . '</svg>';
	}

	/* ------------------------------------------------------------------
	 * راه‌اندازی
	 * ---------------------------------------------------------------- */

	public static function boot() {
		if ( ! is_admin() ) { return; }
		add_action( 'admin_menu', array( __CLASS__, 'organize' ), 99999 );
		add_action( 'admin_init', array( __CLASS__, 'legacy_redirect' ), 1 );
		add_action( 'admin_head', array( __CLASS__, 'menu_css' ) );
	}

	/** آدرس قدیمی admin.php?page=dastyar (مرجوعی‌ها) به آدرس جدید هدایت می‌شود (با همهٔ پارامترها) */
	public static function legacy_redirect() {
		if ( 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || wp_doing_ajax() ) { return; }
		if ( ! isset( $_GET['page'] ) || 'dastyar' !== sanitize_key( wp_unslash( $_GET['page'] ) ) ) { return; } // phpcs:ignore
		if ( ! current_user_can( self::CAP ) ) { return; }
		$args = array();
		foreach ( (array) $_GET as $k => $v ) { // phpcs:ignore
			if ( is_scalar( $v ) ) { $args[ sanitize_key( $k ) ] = sanitize_text_field( wp_unslash( (string) $v ) ); }
		}
		$args['page'] = 'dastyar-rma';
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function menu_css() {
		echo '<style>#adminmenu .wp-menu-image.svg{background-size:20px auto !important}#adminmenu li.toplevel_page_dsh-vendors .wp-menu-name,#adminmenu li.toplevel_page_dsh-suppliers .wp-menu-name,#adminmenu li.toplevel_page_dastyar .wp-menu-name{font-weight:600}</style>';
	}

	/* ------------------------------------------------------------------
	 * کمکی‌ها
	 * ---------------------------------------------------------------- */

	protected static function bubble_count( $html ) {
		return preg_match( '/awaiting-mod[^>]*>\s*(?:<span[^>]*>)?\s*(\d+)/u', (string) $html, $m ) ? (int) $m[1] : 0;
	}

	protected static function bubble( $n ) {
		return $n > 0 ? ' <span class="awaiting-mod count-' . (int) $n . '"><span class="pending-count">' . (int) $n . '</span></span>' : '';
	}

	/** برچسب تمیز: بدون شمارنده، نقطهٔ زنده و ایموجی ابتدایی */
	protected static function clean_label( $t ) {
		$t = preg_replace( '#\s*<span class="awaiting-mod[^"]*">(?:<span[^>]*>.*?</span>|[^<]*)</span>#us', '', (string) $t );
		$t = preg_replace( '#\s*<span class="dastyar-live-dot"[^>]*></span>#u', '', $t );
		$t = preg_replace( '/^[\x{1F000}-\x{1FFFF}\x{2190}-\x{2BFF}\x{FE0F}\x{200D}\s]+/u', '', wp_strip_all_tags( $t ) );
		return trim( $t );
	}

	protected static function callback_of( $hook ) {
		global $wp_filter;
		if ( empty( $wp_filter[ $hook ] ) || empty( $wp_filter[ $hook ]->callbacks ) ) { return null; }
		foreach ( $wp_filter[ $hook ]->callbacks as $fns ) {
			foreach ( $fns as $f ) { return $f['function']; }
		}
		return null;
	}

	/** آیتم اسلاگ را در همهٔ زیرمنوها پیدا می‌کند → [والد، ایندکس] یا null */
	protected static function find_item( $slug ) {
		global $submenu;
		foreach ( (array) $submenu as $parent => $items ) {
			foreach ( (array) $items as $k => $it ) {
				if ( isset( $it[2] ) && $it[2] === $slug && '' !== (string) $parent ) { return array( $parent, $k ); }
			}
		}
		return null;
	}

	/* ------------------------------------------------------------------
	 * سازمان‌دهی
	 * ---------------------------------------------------------------- */

	public static function organize() {
		global $menu, $submenu, $admin_page_hooks;
		if ( empty( $admin_page_hooks['dastyar'] ) ) { return; } // منوی مادر ثبت نشده (هسته غیرفعال)
		$menus = self::menus();
		$map   = self::map();

		// ۱) منوهای جدید + صفحهٔ «نمای کلی»
		foreach ( array( 'vendors', 'suppliers' ) as $id ) {
			$m = $menus[ $id ];
			add_menu_page( $m['title'], $m['title'], self::CAP, $m['slug'], array( __CLASS__, 'render_hub' ), self::menu_icon( $m['icon'] ), $m['pos'] );
			add_submenu_page( $m['slug'], $m['title'] . ' — نمای کلی', 'نمای کلی', self::CAP, $m['slug'], array( __CLASS__, 'render_hub' ) );
		}
		add_submenu_page( 'dastyar', 'دستیار — نمای کلی', 'نمای کلی', self::CAP, 'dsh-hub', array( __CLASS__, 'render_hub' ) );

		// ۲) اسلاگ مرجوعی قدیمی (dastyar) → نام جدید dastyar-rma (کالبک از هوک toplevel_page_dastyar)
		$cb_rma = self::callback_of( 'toplevel_page_dastyar' );
		$rma_it = self::find_item( 'dastyar' );
		if ( $rma_it && $cb_rma ) {
			add_submenu_page( 'dsh-vendors', 'عودت و مرجوعی', 'عودت و مرجوعی' . self::bubble( self::bubble_count( $submenu[ $rma_it[0] ][ $rma_it[1] ][0] ) ), $submenu[ $rma_it[0] ][ $rma_it[1] ][1], 'dastyar-rma', $cb_rma );
			unset( $submenu[ $rma_it[0] ][ $rma_it[1] ] );
		}

		// ۳) انتقال/چینش بقیه
		$sums = array( 'vendors' => 0, 'suppliers' => 0, 'dastyar' => 0 );
		foreach ( $map as $mid => $items ) {
			$parent = $menus[ $mid ]['slug'];
			foreach ( $items as $row ) {
				list( $slug, $label ) = $row;
				if ( 'dastyar-rma' === $slug ) {
					$sums[ $mid ] += self::bubble_count( self::item_title( 'dsh-vendors', 'dastyar-rma' ) );
					continue;
				}
				$f = self::find_item( $slug );
				if ( ! $f ) { continue; }
				list( $old, $k ) = $f;
				$it    = $submenu[ $old ][ $k ];
				$count = self::bubble_count( $it[0] );
				$sums[ $mid ] += $count;
				$title = $label . self::bubble( $count );
				if ( $old === $parent ) {
					$submenu[ $old ][ $k ][0] = $title; // همان والد: فقط برچسب تمیز
					continue;
				}
				$hook = get_plugin_page_hookname( $slug, $old );
				$cb   = isset( $admin_page_hooks[ $slug ] ) ? null : self::callback_of( $hook );
				if ( isset( $admin_page_hooks[ $slug ] ) ) {
					// اسلاگ منوی سطح‌بالا بوده (مثلاً dct_catalog/dvp_panel قدیمی): فقط جابه‌جایی آیتم
					unset( $submenu[ $old ][ $k ] );
					$submenu[ $parent ][] = array( $title, $it[1], $slug, $it[3] ?? $label );
					continue;
				}
				if ( ! $cb ) { continue; } // صفحهٔ بدون callback: دست نمی‌زنیم
				remove_all_actions( $hook );
				unset( $submenu[ $old ][ $k ] );
				add_submenu_page( $parent, $it[3] ?? $label, $title, $it[1], $slug, $cb );
			}
		}

		// ۴) ترتیب زیرمنوی «دستیار»: نمای کلی + نقشه + باقی‌مانده‌ها
		if ( isset( $submenu['dastyar'] ) ) {
			$by = array();
			foreach ( $submenu['dastyar'] as $it ) { $by[ $it[2] ] = $it; }
			$new = array();
			if ( isset( $by['dsh-hub'] ) ) { $new[] = $by['dsh-hub']; unset( $by['dsh-hub'] ); }
			foreach ( $map['dastyar'] as $row ) {
				if ( isset( $by[ $row[0] ] ) ) { $new[] = $by[ $row[0] ]; unset( $by[ $row[0] ] ); }
			}
			$submenu['dastyar'] = array_merge( $new, array_values( $by ) );
		}
		// ترتیب «فروشندگان»/«تامین‌کنندگان» طبق نقشه
		foreach ( array( 'vendors', 'suppliers' ) as $mid ) {
			$p = $menus[ $mid ]['slug'];
			if ( empty( $submenu[ $p ] ) ) { continue; }
			$by = array();
			foreach ( $submenu[ $p ] as $it ) { $by[ $it[2] ] = $it; }
			$new = array( $by[ $p ] );
			unset( $by[ $p ] );
			foreach ( $map[ $mid ] as $row ) {
				if ( isset( $by[ $row[0] ] ) ) { $new[] = $by[ $row[0] ]; unset( $by[ $row[0] ] ); }
			}
			$submenu[ $p ] = array_merge( $new, array_values( $by ) );
		}

		// ۵) منوی مادر «دستیار»: نام، آیکن و شمارندهٔ جمع
		foreach ( (array) $menu as $k => $m ) {
			if ( isset( $m[2] ) && 'dastyar' === $m[2] ) {
				$menu[ $k ][0] = 'دستیار' . self::bubble( $sums['dastyar'] ) . ' <span class="dastyar-live-dot" aria-hidden="true"></span>';
				$menu[ $k ][3] = 'دستیار';
				$menu[ $k ][6] = self::menu_icon( 'm_sliders' );
			}
			// شمارندهٔ منوهای جدید
			foreach ( array( 'vendors', 'suppliers' ) as $mid ) {
				if ( isset( $m[2] ) && $menus[ $mid ]['slug'] === $m[2] ) {
					$menu[ $k ][0] = $menus[ $mid ]['title'] . self::bubble( $sums[ $mid ] );
				}
			}
		}
	}

	protected static function item_title( $parent, $slug ) {
		global $submenu;
		foreach ( (array) ( $submenu[ $parent ] ?? array() ) as $it ) {
			if ( $it[2] === $slug ) { return $it[0]; }
		}
		return '';
	}

	/* ------------------------------------------------------------------
	 * صفحهٔ «نمای کلی» هر منو
	 * ---------------------------------------------------------------- */

	public static function render_hub() {
		if ( ! current_user_can( self::CAP ) ) { wp_die( 'دسترسی غیرمجاز' ); }
		global $submenu;
		$page  = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore
		$menus = self::menus();
		$map   = self::map();
		$mid   = 'dastyar';
		foreach ( $menus as $id => $m ) {
			if ( $m['slug'] === $page || ( 'dastyar' === $id && 'dsh-hub' === $page ) ) { $mid = $id; }
		}
		$parent = $menus[ $mid ]['slug'];
		$have   = array();
		foreach ( (array) ( $submenu[ $parent ] ?? array() ) as $it ) { $have[ $it[2] ] = $it; }

		// گروه‌بندی طبق نقشه
		$groups = array();
		foreach ( $map[ $mid ] as $row ) {
			list( $slug, $label, $group, $icon, $desc ) = $row;
			if ( ! isset( $have[ $slug ] ) ) { continue; }
			$groups[ $group ][] = array( $slug, $label, $icon, $desc, self::bubble_count( $have[ $slug ][0] ) );
			unset( $have[ $slug ] );
		}
		foreach ( $have as $slug => $it ) { // صفحه‌های خارج از نقشه
			if ( $slug === $parent || 'dsh-hub' === $slug ) { continue; }
			$groups['سایر'][] = array( $slug, self::clean_label( $it[0] ), 'dash', '', self::bubble_count( $it[0] ) );
		}
		$total = 0;
		foreach ( $groups as $g ) { foreach ( $g as $c ) { $total += $c[4]; } }

		echo '<div class="wrap dsh" dir="rtl"><style>' . self::hub_css() . '</style>';
		echo '<div class="dsh-hero"><span class="dsh-hero-ic">' . self::svg( $menus[ $mid ]['icon'] ) . '</span><div><h1>' . esc_html( $menus[ $mid ]['title'] ) . '</h1><p>' . esc_html( $menus[ $mid ]['desc'] ) . '</p></div>';
		if ( $total > 0 ) { echo '<span class="dsh-hero-badge">' . (int) $total . ' مورد منتظر اقدام</span>'; }
		echo '</div>';
		foreach ( $groups as $gname => $cards ) {
			echo '<h2 class="dsh-g">' . esc_html( $gname ) . '</h2><div class="dsh-grid">';
			foreach ( $cards as $c ) {
				echo '<a class="dsh-card" href="' . esc_url( admin_url( 'admin.php?page=' . $c[0] ) ) . '"><span class="dsh-ic">' . self::svg( $c[2] ) . '</span><span class="dsh-tx"><b>' . esc_html( $c[1] ) . '</b>' . ( $c[3] ? '<small>' . esc_html( $c[3] ) . '</small>' : '' ) . '</span>' . ( $c[4] > 0 ? '<i class="dsh-n">' . (int) $c[4] . '</i>' : '' ) . '</a>';
			}
			echo '</div>';
		}
		echo '</div>';
	}

	protected static function hub_css() {
		return '.dsh{max-width:1080px}.dsh *{box-sizing:border-box}'
			. '.dsh-hero{display:flex;align-items:center;gap:16px;background:linear-gradient(135deg,#242536,#1b1c2a 60%,#14352a 140%);color:#fff;border-radius:18px;padding:20px 24px;margin:18px 0 8px;position:relative;overflow:hidden}'
			. '.dsh-hero:after{content:"";position:absolute;inset-inline-start:-60px;top:-80px;width:220px;height:220px;border-radius:50%;background:#17a16d;filter:blur(60px);opacity:.35}'
			. '.dsh-hero-ic{display:grid;place-items:center;width:52px;height:52px;border-radius:15px;background:linear-gradient(135deg,#17a16d,#2fce96);color:#fff;flex:none;position:relative;z-index:1}'
			. '.dsh-hero-ic svg{width:28px;height:28px}'
			. '.dsh-hero h1{margin:0;color:#fff;font-size:22px;font-weight:900;line-height:1.5}.dsh-hero p{margin:2px 0 0;color:#b9bdd0;font-size:13px;max-width:640px}'
			. '.dsh-hero>div{position:relative;z-index:1}'
			. '.dsh-hero-badge{margin-inline-start:auto;background:rgba(255,196,0,.16);border:1px solid rgba(255,196,0,.4);color:#ffd866;border-radius:99px;padding:5px 14px;font-size:12px;font-weight:700;position:relative;z-index:1;flex:none}'
			. '.dsh-g{font-size:13px;font-weight:800;color:#50575e;margin:22px 4px 10px}'
			. '.dsh-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(250px,1fr));gap:12px}'
			. '.dsh-card{display:flex;align-items:center;gap:12px;background:#fff;border:1px solid #e3e6ee;border-radius:14px;padding:14px;text-decoration:none;color:#2b2c3a;position:relative;transition:border-color .15s,box-shadow .15s,transform .15s}'
			. '.dsh-card:hover{border-color:#17a16d;box-shadow:0 8px 22px rgba(23,161,109,.14);transform:translateY(-2px);color:#2b2c3a}'
			. '.dsh-ic{display:grid;place-items:center;width:42px;height:42px;border-radius:12px;background:#e8f7f0;color:#12875c;flex:none}'
			. '.dsh-tx{display:flex;flex-direction:column;min-width:0}.dsh-tx b{font-size:14px;font-weight:800;color:#242536}.dsh-tx small{color:#6b6e84;font-size:11.5px;line-height:1.7;margin-top:2px}'
			. '.dsh-n{position:absolute;top:10px;inset-inline-start:10px;min-width:22px;height:22px;padding:0 6px;border-radius:99px;background:#d63638;color:#fff;font-style:normal;font-size:11.5px;font-weight:700;display:grid;place-items:center}';
	}
}
