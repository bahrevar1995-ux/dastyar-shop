<?php
/**
 * DSR — گزارشات پشتیبانی (v1.0.0)
 *
 * جدول: {prefix}dsr_reports  (customer, site, store, cat, report, reply, rdate, created_by, created_at, updated_at)
 * دسته‌بندی‌ها: گزینهٔ dsr_cats  [ id => [name, color] ]
 * دسترسی: مدیر فروشگاه (manage_woocommerce) و نقش «دستیار پشتیبان» هستهٔ دستیار.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class DSR {

	const DBV  = '2';
	const PER  = 25;
	const OPT  = 'dsr_cats';

	/* ------------------------------ راه‌اندازی ------------------------------ */

	public static function boot() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 40 );
		add_action( 'admin_init', array( __CLASS__, 'maybe_install' ) );
		add_filter( 'dastyar_support_tabs', array( __CLASS__, 'tab' ) );
		add_filter( 'dastyar_support_allowed_pages', array( __CLASS__, 'allow_page' ) );
		foreach ( array( 'save', 'delete', 'cat_save', 'export', 'status' ) as $a ) {
			add_action( 'admin_post_dsr_' . $a, array( __CLASS__, 'h_' . $a ) );
		}
	}

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'dsr_reports';
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$t  = self::table();
		$cs = $wpdb->get_charset_collate();
		dbDelta( "CREATE TABLE {$t} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			customer VARCHAR(190) NOT NULL DEFAULT '',
			site VARCHAR(255) NOT NULL DEFAULT '',
			store VARCHAR(190) NOT NULL DEFAULT '',
			cat VARCHAR(40) NOT NULL DEFAULT '',
			status VARCHAR(12) NOT NULL DEFAULT 'review',
			report LONGTEXT NOT NULL,
			reply LONGTEXT NOT NULL,
			rdate DATE NOT NULL,
			created_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY rdate (rdate),
			KEY cat (cat),
			KEY status (status)
		) {$cs};" );
		update_option( 'dsr_db_v', self::DBV, false );
		if ( false === get_option( self::OPT, false ) ) {
			update_option( self::OPT, self::default_cats(), false );
		}
	}

	public static function maybe_install() {
		if ( get_option( 'dsr_db_v' ) !== self::DBV ) {
			self::install();
		}
	}

	public static function can() {
		if ( ! is_user_logged_in() ) { return false; }
		if ( current_user_can( 'manage_woocommerce' ) ) { return true; }
		return class_exists( 'Dastyar_Support' ) && Dastyar_Support::has_role();
	}

	public static function page_url( array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => DSR_SLUG ), $args ), admin_url( 'admin.php' ) );
	}

	public static function menu() {
		if ( ! self::can() ) { return; }
		if ( class_exists( 'Dastyar_Support' ) ) {
			add_submenu_page( Dastyar_Support::PAGE, 'گزارشات پشتیبانی', 'گزارشات پشتیبانی', 'read', DSR_SLUG, array( __CLASS__, 'page' ) );
		} else {
			add_menu_page( 'گزارشات پشتیبانی', 'گزارشات پشتیبانی', 'read', DSR_SLUG, array( __CLASS__, 'page' ), 'dashicons-clipboard', 4 );
		}
	}

	/** تب جدید در نوار تب‌های کنسول پشتیبان (هستهٔ دستیار ۱.۳۲.۰ به بالا) */
	public static function tab( $tabs ) {
		if ( self::can() ) {
			$tabs[] = array( 'id' => 'reports', 'label' => '📋 گزارشات پشتیبانی', 'url' => self::page_url() );
		}
		return $tabs;
	}

	public static function allow_page( $pages ) {
		$pages[] = DSR_SLUG;
		return $pages;
	}

	/* ------------------------------ دسته‌بندی‌ها ------------------------------ */

	public static function default_cats() {
		return array(
			'return'   => array( 'name' => 'عودتی', 'color' => '#e5484d' ),
			'cancel'   => array( 'name' => 'لغو شده', 'color' => '#8a8d9d' ),
			'exchange' => array( 'name' => 'تعویضی', 'color' => '#d98b00' ),
			'ship'     => array( 'name' => 'مشکل ارسال', 'color' => '#2f6fed' ),
			'complain' => array( 'name' => 'شکایت', 'color' => '#c2185b' ),
			'question' => array( 'name' => 'سؤال / راهنمایی', 'color' => '#17a16d' ),
			'other'    => array( 'name' => 'سایر', 'color' => '#6d5fd6' ),
		);
	}

	/** وضعیت‌های گزارش (v1.1.0) */
	public static function statuses() {
		return array(
			'review' => array( 'name' => 'در حال بررسی', 'color' => '#d98a00' ),
			'done'   => array( 'name' => 'تکمیل شد', 'color' => '#17a16d' ),
		);
	}

	protected static function st_pill( $st ) {
		$all = self::statuses();
		$st  = isset( $all[ $st ] ) ? $st : 'review';
		return '<span class="dsr-pill" style="background:' . esc_attr( $all[ $st ]['color'] ) . '">' . esc_html( $all[ $st ]['name'] ) . '</span>';
	}

	public static function cats() {
		$c = get_option( self::OPT, array() );
		return is_array( $c ) && $c ? $c : self::default_cats();
	}

	protected static function cat_pill( $id ) {
		$c = self::cats();
		if ( ! isset( $c[ $id ] ) ) { return '<span class="dsr-pill" style="background:#9aa0b4">بدون دسته</span>'; }
		return '<span class="dsr-pill" style="background:' . esc_attr( $c[ $id ]['color'] ) . '">' . esc_html( $c[ $id ]['name'] ) . '</span>';
	}

	/* ------------------------------ تاریخ شمسی ------------------------------ */

	public static function fa( $s ) {
		return strtr( (string) $s, array( '0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹' ) );
	}

	public static function en( $s ) {
		return strtr( (string) $s, array( '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9', '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9' ) );
	}

	public static function g2j( $gy, $gm, $gd ) {
		$gdm  = array( 0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334 );
		$gy2  = ( $gm > 2 ) ? ( $gy + 1 ) : $gy;
		$days = 355666 + ( 365 * $gy ) + (int) ( ( $gy2 + 3 ) / 4 ) - (int) ( ( $gy2 + 99 ) / 100 ) + (int) ( ( $gy2 + 399 ) / 400 ) + $gd + $gdm[ $gm - 1 ];
		$jy   = -1595 + ( 33 * (int) ( $days / 12053 ) );
		$days %= 12053;
		$jy  += 4 * (int) ( $days / 1461 );
		$days %= 1461;
		if ( $days > 365 ) { $jy += (int) ( ( $days - 1 ) / 365 ); $days = ( $days - 1 ) % 365; }
		if ( $days < 186 ) { $jm = 1 + (int) ( $days / 31 ); $jd = 1 + ( $days % 31 ); } else { $jm = 7 + (int) ( ( $days - 186 ) / 30 ); $jd = 1 + ( ( $days - 186 ) % 30 ); }
		return array( $jy, $jm, $jd );
	}

	public static function j2g( $jy, $jm, $jd ) {
		$jy  += 1595;
		$days = -355668 + ( 365 * $jy ) + ( (int) ( $jy / 33 ) ) * 8 + (int) ( ( ( $jy % 33 ) + 3 ) / 4 ) + $jd + ( ( $jm < 7 ) ? ( $jm - 1 ) * 31 : ( ( $jm - 7 ) * 30 ) + 186 );
		$gy   = 400 * (int) ( $days / 146097 );
		$days %= 146097;
		if ( $days > 36524 ) {
			$gy  += 100 * (int) ( --$days / 36524 );
			$days %= 36524;
			if ( $days >= 365 ) { $days++; }
		}
		$gy  += 4 * (int) ( $days / 1461 );
		$days %= 1461;
		if ( $days > 365 ) { $gy += (int) ( ( $days - 1 ) / 365 ); $days = ( $days - 1 ) % 365; }
		$gd = $days + 1;
		$sa = array( 0, 31, ( ( $gy % 4 === 0 && $gy % 100 !== 0 ) || ( $gy % 400 === 0 ) ) ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31 );
		for ( $gm = 0; $gm < 13 && $gd > $sa[ $gm ]; $gm++ ) { $gd -= $sa[ $gm ]; }
		return array( $gy, $gm, $gd );
	}

	/** «۱۴۰۵/۰۲/۱۰» (یا میلادی ۲۰۲۶-۰۴-۳۰) → Y-m-d میلادی؛ نامعتبر = '' */
	public static function parse_date( $s ) {
		$s = self::en( trim( (string) $s ) );
		if ( ! preg_match( '#^(\d{4})[/\-.](\d{1,2})[/\-.](\d{1,2})$#', $s, $m ) ) { return ''; }
		$y = (int) $m[1]; $mo = (int) $m[2]; $d = (int) $m[3];
		if ( $mo < 1 || $mo > 12 || $d < 1 || $d > 31 ) { return ''; }
		if ( $y < 1700 ) {
			list( $gy, $gm, $gd ) = self::j2g( $y, $mo, $d );
		} else {
			list( $gy, $gm, $gd ) = array( $y, $mo, $d );
			if ( ! checkdate( $gm, $gd, $gy ) ) { return ''; }
		}
		return sprintf( '%04d-%02d-%02d', $gy, $gm, $gd );
	}

	public static function show_date( $ymd, $time = false ) {
		if ( ! $ymd || '0000-00-00' === substr( $ymd, 0, 10 ) ) { return '—'; }
		list( $y, $m, $d ) = array_map( 'intval', explode( '-', substr( $ymd, 0, 10 ) ) );
		list( $jy, $jm, $jd ) = self::g2j( $y, $m, $d );
		$out = sprintf( '%04d/%02d/%02d', $jy, $jm, $jd );
		if ( $time && strlen( $ymd ) > 10 ) { $out .= ' - ' . substr( $ymd, 11, 5 ); }
		return self::fa( $out );
	}

	public static function today_j() {
		$t = current_time( 'Y-m-d' );
		return self::show_date( $t );
	}

	/* ------------------------------ پرس‌وجو ------------------------------ */

	protected static function filters_from( array $src ) {
		return array(
			'q'    => sanitize_text_field( wp_unslash( (string) ( $src['q'] ?? '' ) ) ),
			'cat'  => sanitize_key( (string) ( $src['cat'] ?? '' ) ),
			'st'   => sanitize_key( (string) ( $src['st'] ?? '' ) ),
			'from' => sanitize_text_field( wp_unslash( (string) ( $src['from'] ?? '' ) ) ),
			'to'   => sanitize_text_field( wp_unslash( (string) ( $src['to'] ?? '' ) ) ),
		);
	}

	protected static function where( array $f, &$args ) {
		global $wpdb;
		$w    = array( '1=1' );
		$args = array();
		if ( '' !== $f['q'] ) {
			$like = '%' . $wpdb->esc_like( self::en( $f['q'] ) ) . '%';
			$like2 = '%' . $wpdb->esc_like( $f['q'] ) . '%';
			$w[]  = '(customer LIKE %s OR site LIKE %s OR store LIKE %s OR report LIKE %s OR reply LIKE %s OR customer LIKE %s OR report LIKE %s OR reply LIKE %s OR store LIKE %s)';
			array_push( $args, $like2, $like2, $like2, $like2, $like2, $like, $like, $like, $like );
		}
		if ( '' !== $f['cat'] ) {
			if ( 'none' === $f['cat'] ) { $w[] = "cat = ''"; } else { $w[] = 'cat = %s'; $args[] = $f['cat']; }
		}
		if ( '' !== $f['st'] && isset( self::statuses()[ $f['st'] ] ) ) { $w[] = 'status = %s'; $args[] = $f['st']; }
		$from = self::parse_date( $f['from'] );
		$to   = self::parse_date( $f['to'] );
		if ( $from ) { $w[] = 'rdate >= %s'; $args[] = $from; }
		if ( $to )   { $w[] = 'rdate <= %s'; $args[] = $to; }
		return implode( ' AND ', $w );
	}

	protected static function query( array $f, $page, $per ) {
		global $wpdb;
		$t   = self::table();
		$w   = self::where( $f, $args );
		$cnt = $args ? $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE {$w}", $args ) : "SELECT COUNT(*) FROM {$t} WHERE {$w}"; // phpcs:ignore
		$n   = (int) $wpdb->get_var( $cnt ); // phpcs:ignore
		$a2  = $args;
		$a2[] = (int) $per;
		$a2[] = (int) max( 0, ( $page - 1 ) * $per );
		$sql = $wpdb->prepare( "SELECT * FROM {$t} WHERE {$w} ORDER BY rdate DESC, id DESC LIMIT %d OFFSET %d", $a2 ); // phpcs:ignore
		return array( (array) $wpdb->get_results( $sql ), $n ); // phpcs:ignore
	}

	/* ------------------------------ صفحه ------------------------------ */

	protected static function css() {
		return <<<'CSS'
#dsr{width:auto;max-width:1400px;--g:#17a16d;--gd:#12875c;--l:#e6e8ef;--m:#8a8d9d;--n:#242536;font-family:Vazirmatn,Tahoma,sans-serif;direction:rtl;margin:14px 14px 0 0;color:var(--n)}
#dsr *{box-sizing:border-box}
#dsr .bar{margin:0 0 12px;display:flex;align-items:center;gap:12px;flex-wrap:wrap}#dsr .bar .me{margin-inline-start:auto;font-size:13px;color:#4b4e62;display:flex;align-items:center;gap:10px}
#dsr .bar .me a{color:#a52828;text-decoration:none;font-weight:800;border:1px solid #f0b9b9;border-radius:9px;padding:6px 12px;background:#fff}
.dst-tabs{display:flex;gap:6px}.dst-tabs a{display:inline-flex;align-items:center;gap:6px;padding:9px 16px;border-radius:12px;border:1px solid #e6e8ef;background:#fff;color:#4b4e62;text-decoration:none;font-weight:800;font-size:13px}.dst-tabs a.on{background:#17a16d;border-color:#17a16d;color:#fff}.dst-bd{background:#e5484d;color:#fff;border-radius:99px;min-width:19px;height:19px;padding:0 6px;font-size:11px;display:inline-flex;align-items:center;justify-content:center}
#dsr .dsr-card{background:#fff;border:1px solid var(--l);border-radius:16px;padding:16px 18px;margin-bottom:14px;max-width:none;min-width:0;width:100%}
#dsr h2{margin:0 0 12px;font-size:15px}
#dsr label{white-space:nowrap;display:block;font-size:12.5px;font-weight:700;margin:0 0 4px;color:#4b4e62}
#dsr input[type=text],#dsr select,#dsr textarea{width:100%;border:1px solid var(--l);border-radius:10px;padding:9px 12px;font-family:inherit;font-size:13px;background:#fff;color:var(--n);min-height:40px}
#dsr textarea{resize:vertical;min-height:90px}
#dsr .grid{display:grid;grid-template-columns:repeat(4,1fr);gap:12px}#dsr .g2{grid-column:span 2}#dsr .g4{grid-column:1/-1}
#dsr .flt{display:flex;gap:10px;align-items:flex-end;flex-wrap:wrap;margin:0}#dsr .flt>div{flex:0 0 auto}#dsr .flt>div.q{flex:1 1 240px;min-width:200px}#dsr .flt select{min-width:150px}#dsr .flt .d{width:130px}
#dsr .btn{background:var(--g);color:#fff;border:0;border-radius:10px;padding:0 20px;height:40px;font-family:inherit;font-weight:800;cursor:pointer;font-size:13px;text-decoration:none;display:inline-flex;align-items:center;white-space:nowrap}
#dsr .btn:hover{background:var(--gd);color:#fff}#dsr .btn.gray{background:#eef0f4;color:#242536;border:1px solid var(--l)}#dsr .btn.red{background:#fdecec;color:#c0392b;border:1px solid #f3c9c9}#dsr .btn.sm{height:32px;padding:0 12px;font-size:12px}
#dsr table{width:100%;border-collapse:collapse}#dsr th{font-size:12px;color:var(--m);text-align:right;padding:8px 10px;border-bottom:1px solid var(--l);white-space:nowrap}
#dsr td{padding:10px;border-bottom:1px solid #f0f1f5;font-size:13px;vertical-align:top;line-height:1.9}
#dsr .pillw{display:inline-block}.dsr-pill{color:#fff;border-radius:99px;padding:1px 10px;font-size:11.5px;font-weight:700;white-space:nowrap}
#dsr .txt{max-width:340px;white-space:pre-wrap;word-break:break-word}#dsr details summary{cursor:pointer;color:var(--g);font-size:12px}
#dsr .muted{color:var(--m);font-size:12px}#dsr .msg{padding:10px 14px;border-radius:10px;margin-bottom:12px;font-size:13px}#dsr .msg.ok{background:#e6f6f0;color:#0f7a52}#dsr .msg.err{background:#fdecec;color:#c0392b}
#dsr .pager{display:flex;gap:6px;align-items:center;margin-top:12px;flex-wrap:wrap}#dsr .pager a,#dsr .pager span{padding:6px 12px;border:1px solid var(--l);border-radius:9px;font-size:12.5px;text-decoration:none;color:#4b4e62;background:#fff}#dsr .pager .on{background:var(--g);border-color:var(--g);color:#fff}
#dsr .cats{display:flex;flex-direction:column;gap:8px}#dsr .catr{display:flex;gap:8px;align-items:center}#dsr .catr input[type=text]{flex:1}#dsr .catr input[type=color]{width:42px;height:40px;padding:2px;border:1px solid var(--l);border-radius:10px;background:#fff}
#dsr .stc{display:flex;gap:8px;flex-wrap:wrap;margin:0 0 12px}#dsr .stc a{display:inline-flex;align-items:center;gap:8px;padding:6px 8px 6px 14px;border:1px solid var(--l);border-radius:999px;background:#fff;color:#4b4e62;text-decoration:none;font-size:12.5px;font-weight:700}#dsr .stc a b{min-width:22px;height:22px;border-radius:99px;background:#eef0f4;color:#242536;display:inline-flex;align-items:center;justify-content:center;font-size:11.5px;padding:0 6px}#dsr .stc a.on{border-color:var(--g);background:#e9f8f1;color:#0f7a52}#dsr .stc a.on b{background:var(--g);color:#fff}
@media(max-width:900px){#dsr .stc{flex-wrap:nowrap;overflow-x:auto;scrollbar-width:none}#dsr .stc a{flex:0 0 auto;white-space:nowrap}#dsr .grid{grid-template-columns:1fr 1fr}#dsr .flt{flex-wrap:wrap}#dsr .flt .q{flex:1 1 100%}#dsr .tw{overflow-x:auto}}
CSS;
	}

	public static function page() {
		if ( ! self::can() ) { wp_die( 'دسترسی غیرمجاز' ); }
		self::maybe_install();
		$locked = class_exists( 'Dastyar_Support' ) && Dastyar_Support::has_role() && ! current_user_can( 'manage_woocommerce' );
		$f      = self::filters_from( $_GET ); // phpcs:ignore
		$pg     = max( 1, absint( $_GET['pg'] ?? 1 ) ); // phpcs:ignore
		list( $rows, $total ) = self::query( $f, $pg, self::PER );
		$cats   = self::cats();
		$edit   = null;
		if ( ! empty( $_GET['edit'] ) ) { // phpcs:ignore
			global $wpdb;
			$edit = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE id = %d', absint( $_GET['edit'] ) ) ); // phpcs:ignore
		}
		$m = sanitize_key( (string) ( $_GET['m'] ?? '' ) ); // phpcs:ignore
		$msgs = array( 'saved' => array( 'ok', 'گزارش ثبت شد.' ), 'deleted' => array( 'ok', 'گزارش حذف شد.' ), 'bad' => array( 'err', 'نام مشتری، تاریخ معتبر و متن گزارش الزامی است.' ), 'cat_ok' => array( 'ok', 'دسته‌بندی‌ها ذخیره شد.' ), 'cat_bad' => array( 'err', 'نام دسته را وارد کنید.' ), 'denied' => array( 'err', 'اجازهٔ این کار را ندارید.' ), 'st_ok' => array( 'ok', 'وضعیت گزارش به‌روز شد.' ) );
		$cu = wp_get_current_user();

		echo '<link rel="stylesheet" href="https://cdn.jsdelivr.net/gh/rastikerdar/vazirmatn@v33.003/Vazirmatn-font-face.css"><style>' . self::css(); // phpcs:ignore
		if ( $locked ) {
			echo 'html.wp-toolbar{padding-top:0!important}body.dsc-locked #adminmenumain,body.dsc-locked #wpadminbar,body.dsc-locked #wpfooter,body.dsc-locked .update-nag,body.dsc-locked #screen-meta,body.dsc-locked .notice{display:none!important}body.dsc-locked #wpcontent,body.dsc-locked #wpbody-content{margin:0!important;padding:0!important;float:none}body.dsc-locked{background:#eef0f4}#dsr{max-width:1400px;margin:0 auto!important;padding:14px}';
		}
		echo '</style><div class="wrap" id="dsr"><div class="bar">';
		echo class_exists( 'Dastyar_Support_Tickets' ) && method_exists( 'Dastyar_Support_Tickets', 'tabs_html' ) ? Dastyar_Support_Tickets::tabs_html( 'reports' ) : ''; // phpcs:ignore
		if ( $locked ) { echo '<span class="me">👤 ' . esc_html( $cu->display_name ) . ' <a href="' . esc_url( wp_logout_url( home_url( '/' ) ) ) . '">خروج</a></span>'; }
		echo '</div>';
		if ( $m && isset( $msgs[ $m ] ) ) { echo '<div class="msg ' . esc_attr( $msgs[ $m ][0] ) . '">' . esc_html( $msgs[ $m ][1] ) . '</div>'; }

		// فرم ثبت/ویرایش
		$open = $edit || isset( $_GET['new'] ) || 'bad' === $m; // phpcs:ignore
		echo '<div class="dsr-card"><details' . ( $open ? ' open' : '' ) . '><summary style="cursor:pointer;font-weight:800;font-size:14px">' . ( $edit ? '✏️ ویرایش گزارش #' . (int) $edit->id : '➕ ثبت گزارش جدید' ) . '</summary><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-top:14px">';
		wp_nonce_field( 'dsr_save' );
		echo '<input type="hidden" name="action" value="dsr_save"><input type="hidden" name="id" value="' . (int) ( $edit->id ?? 0 ) . '"><div class="grid">';
		echo '<div><label>نام مشتری <i style="color:#c0392b">*</i></label><input type="text" name="customer" required maxlength="190" value="' . esc_attr( $edit->customer ?? '' ) . '"></div>';
		echo '<div><label>نام فروشگاه</label><input type="text" name="store" maxlength="190" value="' . esc_attr( $edit->store ?? '' ) . '"></div>';
		echo '<div><label>سایت (آدرس یا دامنه)</label><input type="text" name="site" maxlength="255" dir="ltr" style="text-align:right" placeholder="example.com" value="' . esc_attr( $edit->site ?? '' ) . '"></div>';
		echo '<div><label>تاریخ گزارش (شمسی) <i style="color:#c0392b">*</i></label><input type="text" name="rdate" required dir="ltr" style="text-align:right" placeholder="1405/02/10" value="' . esc_attr( $edit ? self::show_date( $edit->rdate ) : self::today_j() ) . '"></div>';
		echo '<div><label>وضعیت</label><select name="status">';
		foreach ( self::statuses() as $sid => $sv ) { echo '<option value="' . esc_attr( $sid ) . '"' . selected( $edit->status ?? 'review', $sid, false ) . '>' . esc_html( $sv['name'] ) . '</option>'; }
		echo '</select></div>';
		echo '<div><label>دسته‌بندی</label><select name="cat"><option value="">بدون دسته</option>';
		foreach ( $cats as $id => $c ) { echo '<option value="' . esc_attr( $id ) . '"' . selected( $edit->cat ?? '', $id, false ) . '>' . esc_html( $c['name'] ) . '</option>'; }
		echo '</select></div><div class="g4"><label>گزارش مشتری <i style="color:#c0392b">*</i></label><textarea name="report" required rows="4">' . esc_textarea( $edit->report ?? '' ) . '</textarea></div>';
		echo '<div class="g4"><label>پاسخ پشتیبان</label><textarea name="reply" rows="4">' . esc_textarea( $edit->reply ?? '' ) . '</textarea></div></div>';
		echo '<p style="margin:14px 0 0;display:flex;gap:8px"><button class="btn" type="submit">' . ( $edit ? 'ذخیرهٔ تغییرات' : 'ثبت گزارش' ) . '</button>' . ( $edit ? '<a class="btn gray" href="' . esc_url( self::page_url() ) . '">انصراف</a>' : '' ) . '</p></form></details></div>';

		// فیلترها
		echo '<div class="dsr-card"><form method="get" class="flt"><input type="hidden" name="page" value="' . esc_attr( DSR_SLUG ) . '">';
		echo '<div class="q"><label>جستجو</label><input type="text" name="q" value="' . esc_attr( $f['q'] ) . '" placeholder="مشتری، فروشگاه، سایت، گزارش یا پاسخ…" autocomplete="off"></div>';
		echo '<div><label>دسته‌بندی</label><select name="cat"><option value="">همهٔ دسته‌ها</option><option value="none"' . selected( $f['cat'], 'none', false ) . '>بدون دسته</option>';
		foreach ( $cats as $id => $c ) { echo '<option value="' . esc_attr( $id ) . '"' . selected( $f['cat'], $id, false ) . '>' . esc_html( $c['name'] ) . '</option>'; }
		echo '</select></div><div><label>وضعیت</label><select name="st"><option value="">همهٔ وضعیت‌ها</option>';
		foreach ( self::statuses() as $sid => $sv ) { echo '<option value="' . esc_attr( $sid ) . '"' . selected( $f['st'], $sid, false ) . '>' . esc_html( $sv['name'] ) . '</option>'; }
		echo '</select></div><div><label>از تاریخ</label><input class="d" type="text" name="from" dir="ltr" style="text-align:right" placeholder="1405/01/01" value="' . esc_attr( $f['from'] ) . '"></div>';
		echo '<div><label>تا تاریخ</label><input class="d" type="text" name="to" dir="ltr" style="text-align:right" placeholder="1405/12/29" value="' . esc_attr( $f['to'] ) . '"></div>';
		echo '<div style="display:flex;gap:6px"><button class="btn" type="submit">اعمال</button><a class="btn gray" href="' . esc_url( self::page_url() ) . '">پاک‌کردن</a></div></form></div>';

		// شمارنده‌ی وضعیت‌ها (با رعایت سایر فیلترها)
		{
			global $wpdb;
			$f0 = $f; $f0['st'] = '';
			$w0 = self::where( $f0, $a0 );
			$t0 = self::table();
			$sq = "SELECT status, COUNT(*) c FROM {$t0} WHERE {$w0} GROUP BY status"; // phpcs:ignore
			$cr = (array) $wpdb->get_results( $a0 ? $wpdb->prepare( $sq, $a0 ) : $sq ); // phpcs:ignore
			$cn = array( 'review' => 0, 'done' => 0 );
			foreach ( $cr as $x ) { $k = isset( $cn[ $x->status ] ) ? $x->status : 'review'; $cn[ $k ] += (int) $x->c; }
			echo '<div class="stc"><a class="' . ( '' === $f['st'] ? 'on' : '' ) . '" href="' . esc_url( self::page_url( array_filter( $f0 ) ) ) . '">همه <b>' . esc_html( self::fa( array_sum( $cn ) ) ) . '</b></a>';
			foreach ( self::statuses() as $sid => $sv ) {
				echo '<a class="' . ( $f['st'] === $sid ? 'on' : '' ) . '" href="' . esc_url( self::page_url( array_merge( array_filter( $f0 ), array( 'st' => $sid ) ) ) ) . '">' . esc_html( $sv['name'] ) . ' <b>' . esc_html( self::fa( $cn[ $sid ] ) ) . '</b></a>';
			}
			echo '</div>';
		}
		// فهرست
		$exp = wp_nonce_url( add_query_arg( array_merge( array( 'action' => 'dsr_export' ), array_filter( $f ) ), admin_url( 'admin-post.php' ) ), 'dsr_export' );
		echo '<div class="dsr-card"><div style="display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:10px"><h2 style="margin:0">گزارش‌ها <span class="muted">(' . esc_html( self::fa( number_format_i18n( $total ) ) ) . ' مورد)</span></h2><a class="btn gray sm" href="' . esc_url( $exp ) . '">خروجی CSV</a></div>';
		if ( ! $rows ) {
			echo '<p class="muted" style="text-align:center;padding:24px 0">گزارشی با این فیلترها پیدا نشد.</p>';
		} else {
			echo '<div class="tw"><table><thead><tr><th>تاریخ</th><th>مشتری</th><th>فروشگاه / سایت</th><th>وضعیت</th><th>دسته</th><th>گزارش</th><th>پاسخ پشتیبان</th><th>ثبت‌کننده</th><th></th></tr></thead><tbody>';
			foreach ( $rows as $r ) {
				$u = get_userdata( (int) $r->created_by );
				echo '<tr><td style="white-space:nowrap">' . esc_html( self::show_date( $r->rdate ) ) . '<div class="muted">ثبت: ' . esc_html( self::show_date( $r->created_at, true ) ) . '</div></td>';
				echo '<td><b>' . esc_html( $r->customer ) . '</b></td><td>' . esc_html( $r->store ) . ( $r->site ? '<div class="muted" dir="ltr" style="text-align:right">' . esc_html( $r->site ) . '</div>' : '' ) . '</td>';
				echo '<td>' . self::st_pill( $r->status ?? 'review' ) . '</td><td>' . self::cat_pill( $r->cat ) . '</td><td class="txt">' . self::clip( $r->report ) . '</td><td class="txt">' . ( '' !== trim( (string) $r->reply ) ? self::clip( $r->reply ) : '<span class="muted">—</span>' ) . '</td>';
				echo '<td class="muted">' . esc_html( $u ? $u->display_name : '—' ) . '</td><td style="white-space:nowrap">' . ( 'done' === ( $r->status ?? 'review' ) ? '<a class="btn gray sm" href="' . esc_url( wp_nonce_url( add_query_arg( array( 'action' => 'dsr_status', 'id' => (int) $r->id, 'to' => 'review' ), admin_url( 'admin-post.php' ) ), 'dsr_status_' . (int) $r->id ) ) . '">بازگشایی</a> ' : '<a class="btn sm" href="' . esc_url( wp_nonce_url( add_query_arg( array( 'action' => 'dsr_status', 'id' => (int) $r->id, 'to' => 'done' ), admin_url( 'admin-post.php' ) ), 'dsr_status_' . (int) $r->id ) ) . '">تکمیل شد</a> ' ) . '<a class="btn gray sm" href="' . esc_url( self::page_url( array_merge( array_filter( $f ), array( 'edit' => (int) $r->id, 'pg' => $pg ) ) ) ) . '">ویرایش</a> ';
				if ( current_user_can( 'manage_woocommerce' ) || (int) $r->created_by === get_current_user_id() ) {
					echo '<a class="btn red sm" onclick="return confirm(\'این گزارش حذف شود؟\')" href="' . esc_url( wp_nonce_url( add_query_arg( array( 'action' => 'dsr_delete', 'id' => (int) $r->id ), admin_url( 'admin-post.php' ) ), 'dsr_delete_' . (int) $r->id ) ) . '">حذف</a>';
				}
				echo '</td></tr>';
			}
			echo '</tbody></table></div>';
			$pages = (int) ceil( $total / self::PER );
			if ( $pages > 1 ) {
				echo '<div class="pager">';
				for ( $i = 1; $i <= $pages; $i++ ) {
					if ( $i > 1 && $i < $pages && abs( $i - $pg ) > 2 ) { if ( abs( $i - $pg ) === 3 ) { echo '<span>…</span>'; } continue; }
					echo $i === $pg ? '<span class="on">' . esc_html( self::fa( $i ) ) . '</span>' : '<a href="' . esc_url( self::page_url( array_merge( array_filter( $f ), array( 'pg' => $i ) ) ) ) . '">' . esc_html( self::fa( $i ) ) . '</a>';
				}
				echo '</div>';
			}
		}
		echo '</div>';

		// مدیریت دسته‌ها
		echo '<div class="dsr-card"><details><summary style="cursor:pointer;font-weight:800;font-size:14px">🏷️ مدیریت دسته‌بندی‌ها</summary><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-top:14px">';
		wp_nonce_field( 'dsr_cat_save' );
		echo '<input type="hidden" name="action" value="dsr_cat_save"><div class="cats">';
		foreach ( $cats as $id => $c ) {
			echo '<div class="catr"><input type="text" name="cat[' . esc_attr( $id ) . '][name]" value="' . esc_attr( $c['name'] ) . '" maxlength="40"><input type="color" name="cat[' . esc_attr( $id ) . '][color]" value="' . esc_attr( $c['color'] ) . '"><label style="margin:0;font-weight:400"><input type="checkbox" name="cat[' . esc_attr( $id ) . '][del]" value="1"> حذف</label></div>';
		}
		echo '<div class="catr"><input type="text" name="newcat" maxlength="40" placeholder="دستهٔ جدید (مثلاً «کیفیت کالا»)"><input type="color" name="newcolor" value="#2f6fed"></div></div>';
		echo '<p class="muted">با حذف یک دسته، گزارش‌های آن «بدون دسته» می‌شوند.</p><p><button class="btn" type="submit">ذخیرهٔ دسته‌بندی‌ها</button></p></form></details></div></div>';
	}

	/** متن کوتاه‌شده با «بیشتر» */
	protected static function clip( $t ) {
		$t = (string) $t;
		if ( mb_strlen( $t ) <= 140 ) { return esc_html( $t ); }
		return esc_html( mb_substr( $t, 0, 140 ) ) . '… <details><summary>متن کامل</summary>' . esc_html( $t ) . '</details>';
	}

	/* ------------------------------ عملیات ------------------------------ */

	protected static function guard( $nonce_action ) {
		if ( ! self::can() ) { wp_die( 'دسترسی غیرمجاز' ); }
		$n = isset( $_REQUEST['_wpnonce'] ) ? sanitize_key( wp_unslash( $_REQUEST['_wpnonce'] ) ) : '';
		if ( '' === $n || ! wp_verify_nonce( $n, $nonce_action ) ) { wp_die( 'نشست نامعتبر است؛ صفحه را تازه کنید.' ); }
	}

	protected static function back( $m, array $x = array() ) {
		wp_safe_redirect( self::page_url( array_merge( array( 'm' => $m ), $x ) ) );
		exit;
	}

	public static function h_save() {
		self::guard( 'dsr_save' );
		global $wpdb;
		$id       = absint( $_POST['id'] ?? 0 );
		$customer = mb_substr( trim( sanitize_text_field( wp_unslash( (string) ( $_POST['customer'] ?? '' ) ) ) ), 0, 190 );
		$store    = mb_substr( trim( sanitize_text_field( wp_unslash( (string) ( $_POST['store'] ?? '' ) ) ) ), 0, 190 );
		$site     = mb_substr( trim( sanitize_text_field( wp_unslash( (string) ( $_POST['site'] ?? '' ) ) ) ), 0, 255 );
		$report   = trim( sanitize_textarea_field( wp_unslash( (string) ( $_POST['report'] ?? '' ) ) ) );
		$reply    = trim( sanitize_textarea_field( wp_unslash( (string) ( $_POST['reply'] ?? '' ) ) ) );
		$cat      = sanitize_key( (string) ( $_POST['cat'] ?? '' ) );
		$cat      = isset( self::cats()[ $cat ] ) ? $cat : '';
		$status   = sanitize_key( (string) ( $_POST['status'] ?? 'review' ) );
		$status   = isset( self::statuses()[ $status ] ) ? $status : 'review';
		$rdate    = self::parse_date( wp_unslash( (string) ( $_POST['rdate'] ?? '' ) ) );
		if ( '' === $customer || '' === $report || '' === $rdate ) { self::back( 'bad' ); }
		$now = current_time( 'mysql' );
		$row = array( 'customer' => $customer, 'site' => $site, 'store' => $store, 'cat' => $cat, 'status' => $status, 'report' => $report, 'reply' => $reply, 'rdate' => $rdate, 'updated_at' => $now );
		if ( $id ) {
			$wpdb->update( self::table(), $row, array( 'id' => $id ) ); // phpcs:ignore
		} else {
			$row['created_by'] = get_current_user_id();
			$row['created_at'] = $now;
			$wpdb->insert( self::table(), $row ); // phpcs:ignore
		}
		self::back( 'saved' );
	}

	public static function h_status() {
		$id = absint( $_GET['id'] ?? 0 );
		self::guard( 'dsr_status_' . $id );
		global $wpdb;
		$to = sanitize_key( (string) ( $_GET['to'] ?? '' ) );
		if ( $id && isset( self::statuses()[ $to ] ) ) {
			$wpdb->update( self::table(), array( 'status' => $to, 'updated_at' => current_time( 'mysql' ) ), array( 'id' => $id ) ); // phpcs:ignore
		}
		$ref = wp_get_referer();
		wp_safe_redirect( $ref ? remove_query_arg( 'm', $ref ) : self::page_url( array( 'm' => 'st_ok' ) ) );
		exit;
	}

	public static function h_delete() {
		$id = absint( $_GET['id'] ?? 0 );
		self::guard( 'dsr_delete_' . $id );
		global $wpdb;
		$r = $wpdb->get_row( $wpdb->prepare( 'SELECT created_by FROM ' . self::table() . ' WHERE id = %d', $id ) ); // phpcs:ignore
		if ( ! $r || ! ( current_user_can( 'manage_woocommerce' ) || (int) $r->created_by === get_current_user_id() ) ) { self::back( 'denied' ); }
		$wpdb->delete( self::table(), array( 'id' => $id ) ); // phpcs:ignore
		self::back( 'deleted' );
	}

	public static function h_cat_save() {
		self::guard( 'dsr_cat_save' );
		global $wpdb;
		$old  = self::cats();
		$new  = array();
		$gone = array();
		foreach ( (array) ( $_POST['cat'] ?? array() ) as $id => $c ) { // phpcs:ignore
			$id = sanitize_key( (string) $id );
			if ( ! isset( $old[ $id ] ) || ! is_array( $c ) ) { continue; }
			if ( ! empty( $c['del'] ) ) { $gone[] = $id; continue; }
			$name  = mb_substr( trim( sanitize_text_field( wp_unslash( (string) ( $c['name'] ?? '' ) ) ) ), 0, 40 );
			$color = sanitize_hex_color( wp_unslash( (string) ( $c['color'] ?? '' ) ) );
			$new[ $id ] = array( 'name' => '' !== $name ? $name : $old[ $id ]['name'], 'color' => $color ? $color : $old[ $id ]['color'] );
		}
		$nn = mb_substr( trim( sanitize_text_field( wp_unslash( (string) ( $_POST['newcat'] ?? '' ) ) ) ), 0, 40 ); // phpcs:ignore
		if ( '' !== $nn ) {
			$nid = 'c' . substr( md5( $nn . microtime( true ) ), 0, 8 );
			$col = sanitize_hex_color( wp_unslash( (string) ( $_POST['newcolor'] ?? '' ) ) ); // phpcs:ignore
			$new[ $nid ] = array( 'name' => $nn, 'color' => $col ? $col : '#2f6fed' );
		}
		if ( ! $new ) { self::back( 'cat_bad' ); }
		update_option( self::OPT, $new, false );
		foreach ( $gone as $g ) { $wpdb->update( self::table(), array( 'cat' => '' ), array( 'cat' => $g ) ); } // phpcs:ignore
		self::back( 'cat_ok' );
	}

	public static function h_export() {
		self::guard( 'dsr_export' );
		global $wpdb;
		$f    = self::filters_from( $_GET ); // phpcs:ignore
		$w    = self::where( $f, $args );
		$t    = self::table();
		$sql  = $args ? $wpdb->prepare( "SELECT * FROM {$t} WHERE {$w} ORDER BY rdate DESC, id DESC LIMIT 5000", $args ) : "SELECT * FROM {$t} WHERE {$w} ORDER BY rdate DESC, id DESC LIMIT 5000"; // phpcs:ignore
		$rows = (array) $wpdb->get_results( $sql ); // phpcs:ignore
		$cats = self::cats();
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="support-reports-' . gmdate( 'Ymd-His' ) . '.csv"' );
		echo "\xEF\xBB\xBF";
		$o = fopen( 'php://output', 'w' );
		fputcsv( $o, array( 'تاریخ', 'مشتری', 'فروشگاه', 'سایت', 'وضعیت', 'دسته', 'گزارش', 'پاسخ پشتیبان', 'ثبت‌کننده' ) );
		foreach ( $rows as $r ) {
			$u = get_userdata( (int) $r->created_by );
			fputcsv( $o, array( self::show_date( $r->rdate ), $r->customer, $r->store, $r->site, self::statuses()[ $r->status ?? 'review' ]['name'] ?? '', $cats[ $r->cat ]['name'] ?? '', $r->report, $r->reply, $u ? $u->display_name : '' ) );
		}
		fclose( $o ); // phpcs:ignore
		exit;
	}
}
