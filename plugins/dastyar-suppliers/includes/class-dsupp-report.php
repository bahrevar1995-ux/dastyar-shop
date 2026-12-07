<?php
/**
 * (v3.13.0) گزارش مالی تامین‌کننده‌ها — پیشخوان مرکز
 *  ۱) خلاصهٔ همه در یک صفحه: فروش، آمادهٔ واریز، سررسید، واریز شده، مانده
 *  ۲) گزارش کامل هر تامین‌کننده: ماهانه، سفارش‌به‌سفارش، مرجوعی‌ها، واریزی‌ها + اسناد
 *  ۳) ثبت واریز همراه با بارگذاری سند (رسید)
 *  ۴) آلارم سررسید واریز: حباب منو، اعلان پیشخوان، ایمیل روزانهٔ اختیاری
 *
 * سررسید: وجه هر سفارش پس از «تکمیل شده» + مهلت مرجوعی آزاد می‌شود؛ واریزی‌ها و کسرها به‌ترتیب (قدیمی‌ترین اول)
 * روی سفارش‌های آزادشده می‌نشینند؛ تاریخ آزادسازی اولین سفارشِ پوشش‌داده‌نشده = «سررسید».
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class DSupp_Report {

	const CAP       = 'manage_woocommerce';
	const PAGE      = 'dsupp-report';
	const OPT_DAYS  = 'dsupp_alarm_days';
	const OPT_MAIL  = 'dsupp_alarm_mail';
	const TR        = 'dsupp_alarm_cnt';

	public static function boot() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 17 );
		add_action( 'admin_post_dsupp_rep_pay', array( __CLASS__, 'handle_pay' ) );
		add_action( 'admin_post_dsupp_rep_set', array( __CLASS__, 'handle_set' ) );
		add_action( 'admin_post_dsupp_rep_csv', array( __CLASS__, 'handle_csv' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		add_action( 'dsupp_pay_alarm_daily', array( __CLASS__, 'cron_mail' ) );
		add_action( 'init', function () {
			if ( ! wp_next_scheduled( 'dsupp_pay_alarm_daily' ) ) { wp_schedule_event( time() + 3600, 'daily', 'dsupp_pay_alarm_daily' ); }
		} );
	}

	public static function alarm_days() { return max( 0, min( 30, (int) get_option( self::OPT_DAYS, 3 ) ) ); }

	/* ---------------- محاسبات ---------------- */

	/** اطلاعات سررسید و وضعیت واریز یک تامین‌کننده */
	public static function due_info( $tid ) {
		$tid  = (int) $tid;
		$fin  = DSupp_Orders::finance( $tid );
		$now  = time();
		$span = DSupp_Orders::return_days() * 86400;
		$rel  = array(); // آزادشده‌ها
		$up   = 0.0; $up_ts = 0; // در آستانهٔ آزادسازی
		$win  = $now + self::alarm_days() * 86400;
		foreach ( DSupp_Orders::supplier_rows( $tid ) as $r ) {
			$s = $r['sub'];
			if ( 'completed' !== $s['status'] ) { continue; }
			$ts = (int) ( $s['completed_at'] ?? $now ) + $span;
			if ( $ts <= $now ) { $rel[] = array( $ts, (float) $s['cost'] ); }
			elseif ( $ts <= $win ) { $up += (float) $s['cost']; if ( ! $up_ts || $ts < $up_ts ) { $up_ts = $ts; } }
		}
		usort( $rel, function ( $a, $b ) { return $a[0] <=> $b[0]; } );
		$covered = (float) $fin['paid'] + (float) $fin['deductions'];
		$cum = 0.0; $due_ts = 0;
		foreach ( $rel as $x ) {
			$cum += $x[1];
			if ( $cum > $covered + 0.5 ) { $due_ts = $x[0]; break; }
		}
		$bal  = (float) $fin['balance'];
		$days = ( $bal > 0 && $due_ts ) ? (int) floor( ( $now - $due_ts ) / 86400 ) : 0;
		$level = 'ok';
		if ( $bal > 0 && $due_ts ) { $level = $days >= 1 ? 'late' : 'today'; }
		elseif ( $up > 0 ) { $level = 'soon'; }
		return array( 'fin' => $fin, 'balance' => $bal, 'due_ts' => $due_ts, 'late_days' => $days, 'level' => $level, 'soon_amt' => $up, 'soon_ts' => $up_ts );
	}

	public static function level_label( $lv ) {
		$m = array( 'late' => array( 'سررسید گذشته', '#d93025', '#fde8e6' ), 'today' => array( 'امروز سررسید است', '#b45309', '#fff3d6' ), 'soon' => array( 'نزدیک سررسید', '#1d4ed8', '#e5eefe' ), 'ok' => array( 'تسویه', '#0f7a52', '#e6f6f0' ) );
		return $m[ $lv ] ?? $m['ok'];
	}

	protected static function pill( $lv, $extra = '' ) {
		$l = self::level_label( $lv );
		return '<span class="dsr-pill" style="color:' . $l[1] . ';background:' . $l[2] . '">' . esc_html( $l[0] . $extra ) . '</span>';
	}

	/** تعداد تامین‌کننده‌های دارای آلارم فعال (کش ۳۰ دقیقه‌ای) */
	public static function alarm_count( $force = false ) {
		$n = $force ? false : get_transient( self::TR );
		if ( false === $n ) {
			$n = 0;
			foreach ( DSupp::suppliers() as $t ) {
				$lv = self::due_info( (int) $t->term_id )['level'];
				if ( 'late' === $lv || 'today' === $lv ) { $n++; }
			}
			set_transient( self::TR, $n, 1800 );
		}
		return (int) $n;
	}

	/* ---------------- منو و اعلان ---------------- */

	public static function menu() {
		global $menu;
		$exists = false;
		foreach ( (array) $menu as $m ) { if ( isset( $m[2] ) && 'dastyar' === $m[2] ) { $exists = true; break; } }
		$parent = $exists ? 'dastyar' : 'edit.php?post_type=product';
		$pre    = $exists ? '🏭 ' : '';
		$n      = self::alarm_count();
		add_submenu_page( $parent, 'گزارش مالی تامین‌کننده‌ها', $pre . 'گزارش مالی تامین‌کننده‌ها' . ( $n > 0 ? ' <span class="awaiting-mod">' . (int) $n . '</span>' : '' ), self::CAP, self::PAGE, array( __CLASS__, 'page' ) );
	}

	public static function notice() {
		if ( ! current_user_can( self::CAP ) ) { return; }
		$scr = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$id  = $scr && isset( $scr->id ) ? (string) $scr->id : '';
		if ( false !== strpos( $id, self::PAGE ) ) { return; }
		if ( false === strpos( $id, 'dastyar' ) && false === strpos( $id, 'dsupp' ) && 'dashboard' !== $id ) { return; }
		$n = self::alarm_count();
		if ( $n > 0 ) {
			echo '<div class="notice notice-error"><p><b>' . (int) $n . ' تامین‌کننده</b> سررسید واریز دارند. <a href="' . esc_url( admin_url( 'admin.php?page=' . self::PAGE ) ) . '">مشاهدهٔ گزارش مالی و ثبت واریز</a></p></div>';
		}
	}

	public static function cron_mail() {
		if ( 'yes' !== get_option( self::OPT_MAIL, 'no' ) ) { return; }
		$lines = array();
		foreach ( DSupp::suppliers() as $t ) {
			$d = self::due_info( (int) $t->term_id );
			if ( 'late' === $d['level'] || 'today' === $d['level'] ) {
				$lines[] = $t->name . ': ' . number_format( $d['balance'] ) . ' تومان' . ( $d['late_days'] ? ' (' . $d['late_days'] . ' روز تأخیر)' : ' (امروز)' );
			}
		}
		if ( $lines ) {
			wp_mail( get_option( 'admin_email' ), 'یادآوری واریز به تامین‌کننده‌ها', "سررسید واریز:\n\n" . implode( "\n", $lines ) . "\n\n" . admin_url( 'admin.php?page=' . self::PAGE ) );
		}
	}

	/* ---------------- ابزار نمایش ---------------- */

	protected static function m( $n ) { return DSupp_Panel::money( $n ); }

	protected static function css() {
		DSupp_Panel::admin_css_pub();
		echo '<style>
		.dsupa{max-width:1180px}
		.dsr-k{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px;margin:0 0 16px}
		.dsr-k div{background:#fff;border:1px solid #e0e3ea;border-radius:12px;padding:12px 14px;border-inline-start:4px solid #17a16d}
		.dsr-k small{display:block;color:#8a8fa3;font-size:11.5px}.dsr-k b{font-size:16px}
		.dsr-pill{display:inline-block;padding:2px 11px;border-radius:999px;font-size:11.5px;font-weight:700}
		.dsupa td,.dsupa th{text-align:center!important}.dsupa td.l,.dsupa th.l{text-align:right!important}
		@media print{#adminmenumain,#wpadminbar,.dsr-np,#wpfooter{display:none!important}#wpcontent{margin:0!important}}
		</style>';
	}

	protected static function url( $args = array() ) { return add_query_arg( array_merge( array( 'page' => self::PAGE ), $args ), admin_url( 'admin.php' ) ); }

	protected static function jym( $ts ) {
		return class_exists( 'Dastyar_Jalali' ) ? Dastyar_Jalali::format( 'Y-m', $ts, false ) : gmdate( 'Y-m', $ts );
	}

	protected static function mlabel( $key ) {
		$p = explode( '-', $key );
		$names = class_exists( 'Dastyar_Jalali' ) ? Dastyar_Jalali::months() : array();
		return ( $names[ (int) ( $p[1] ?? 0 ) ] ?? ( $p[1] ?? '' ) ) . ' ' . ( $p[0] ?? '' );
	}

	/* ---------------- صفحه ---------------- */

	public static function page() {
		if ( ! current_user_can( self::CAP ) ) { wp_die( 'دسترسی غیرمجاز' ); }
		$tid = isset( $_GET['tid'] ) ? absint( $_GET['tid'] ) : 0; // phpcs:ignore
		echo '<div class="wrap dsupa" dir="rtl">';
		self::css();
		self::flash();
		if ( $tid && DSupp::term_name( $tid ) ) { self::detail( $tid ); } else { self::summary(); }
		echo '</div>';
	}

	protected static function flash() {
		$m = isset( $_GET['dsr'] ) ? sanitize_key( wp_unslash( $_GET['dsr'] ) ) : ''; // phpcs:ignore
		$ok = array( 'paid' => 'واریز ثبت شد و در پنل تامین‌کننده نمایش داده می‌شود.', 'set' => 'تنظیمات هشدار ذخیره شد.', 'del' => 'واریز حذف شد.' );
		$er = array( 'bad' => 'مبلغ یا تامین‌کننده نامعتبر بود.', 'file' => 'سند بارگذاری نشد؛ فقط JPG/PNG/WEBP/PDF تا ۵ مگابایت مجاز است. واریز ثبت نشد.' );
		if ( isset( $ok[ $m ] ) ) { echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $ok[ $m ] ) . '</p></div>'; }
		elseif ( isset( $er[ $m ] ) ) { echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( $er[ $m ] ) . '</p></div>'; }
	}

	protected static function summary() {
		$terms = DSupp::suppliers();
		echo '<h1>گزارش مالی تامین‌کننده‌ها</h1>';
		if ( ! $terms ) { echo '<div class="box"><p class="muted">هنوز تامین‌کننده‌ای ندارید.</p></div>'; return; }
		$rows = array(); $tot = array( 'sales' => 0, 'ready' => 0, 'paid' => 0, 'win' => 0, 'prog' => 0, 'late' => 0 );
		$ord  = array( 'late' => 0, 'today' => 1, 'soon' => 2, 'ok' => 3 );
		foreach ( $terms as $t ) {
			$tid = (int) $t->term_id;
			$d   = self::due_info( $tid );
			$st  = DSupp_Orders::stats( $tid );
			$rows[] = array( 't' => $t, 'd' => $d, 'sales' => (float) $st['sales'], 'orders' => (int) $st['orders'] );
			$f = $d['fin'];
			$tot['sales'] += (float) $st['sales']; $tot['ready'] += max( 0, $d['balance'] ); $tot['paid'] += (float) $f['paid'];
			$tot['win'] += (float) $f['in_window']; $tot['prog'] += (float) $f['in_progress'];
			if ( in_array( $d['level'], array( 'late', 'today' ), true ) ) { $tot['late']++; }
		}
		set_transient( self::TR, $tot['late'], 1800 );
		usort( $rows, function ( $a, $b ) use ( $ord ) { return ( $ord[ $a['d']['level'] ] <=> $ord[ $b['d']['level'] ] ) ?: ( $b['d']['balance'] <=> $a['d']['balance'] ); } );

		echo '<div class="dsr-k">';
		foreach ( array( array( 'کل فروش تامین‌کننده‌ها', self::m( $tot['sales'] ) ), array( 'آمادهٔ واریز (کل)', self::m( $tot['ready'] ) ), array( 'در مهلت مرجوعی', self::m( $tot['win'] ) ), array( 'سفارش‌های در جریان', self::m( $tot['prog'] ) ), array( 'واریز شده تاکنون', self::m( $tot['paid'] ) ), array( 'تامین‌کنندهٔ دارای سررسید', number_format( $tot['late'] ) ) ) as $k ) {
			echo '<div><small>' . esc_html( $k[0] ) . '</small><b>' . esc_html( $k[1] ) . '</b></div>';
		}
		echo '</div>';

		$alarms = array_filter( $rows, function ( $r ) { return in_array( $r['d']['level'], array( 'late', 'today', 'soon' ), true ); } );
		if ( $alarms ) {
			echo '<div class="box" style="border-color:#f3c5c0;background:#fffafa"><h2>آلارم‌های واریز</h2><ul style="margin:0;line-height:2.1">';
			foreach ( $alarms as $r ) {
				$d = $r['d']; $n = $r['t']->name; $u = esc_url( self::url( array( 'tid' => (int) $r['t']->term_id ) ) );
				if ( 'late' === $d['level'] ) { echo '<li>' . self::pill( 'late' ) . ' <a href="' . $u . '"><b>' . esc_html( $n ) . '</b></a>: ' . esc_html( self::m( $d['balance'] ) ) . ' — ' . (int) $d['late_days'] . ' روز از سررسید (' . esc_html( DSupp::jdate( 'Y/m/d', $d['due_ts'] ) ) . ') گذشته است.</li>'; }
				elseif ( 'today' === $d['level'] ) { echo '<li>' . self::pill( 'today' ) . ' <a href="' . $u . '"><b>' . esc_html( $n ) . '</b></a>: ' . esc_html( self::m( $d['balance'] ) ) . ' امروز باید واریز شود.</li>'; }
				else { echo '<li>' . self::pill( 'soon' ) . ' <a href="' . $u . '"><b>' . esc_html( $n ) . '</b></a>: ' . esc_html( self::m( $d['soon_amt'] ) ) . ' تا ' . esc_html( DSupp::jdate( 'Y/m/d', $d['soon_ts'] ) ) . ' آزاد می‌شود.</li>'; }
			}
			echo '</ul></div>';
		}

		echo '<div class="box"><h2>خلاصهٔ هر تامین‌کننده</h2><div style="overflow-x:auto"><table><tr><th class="l">تامین‌کننده</th><th>سفارش</th><th>کل فروش</th><th>در جریان</th><th>مهلت مرجوعی</th><th>آمادهٔ واریز</th><th>سررسید</th><th>واریز شده</th><th>وضعیت</th><th class="dsr-np"></th></tr>';
		foreach ( $rows as $r ) {
			$d = $r['d']; $f = $d['fin']; $tid = (int) $r['t']->term_id;
			$due = $d['due_ts'] ? DSupp::jdate( 'Y/m/d', $d['due_ts'] ) : ( $f['next_release'] ? DSupp::jdate( 'Y/m/d', $f['next_release'] ) . ' <small class="muted">(بعدی)</small>' : '—' );
			echo '<tr><td class="l"><b>' . esc_html( $r['t']->name ) . '</b></td><td>' . (int) $r['orders'] . '</td><td>' . esc_html( self::m( $r['sales'] ) ) . '</td><td>' . esc_html( self::m( $f['in_progress'] ) ) . '</td><td>' . esc_html( self::m( $f['in_window'] ) ) . '</td>'
				. '<td><b>' . esc_html( self::m( max( 0, $d['balance'] ) ) ) . '</b></td><td>' . $due . '</td><td>' . esc_html( self::m( $f['paid'] ) ) . '</td><td>' . self::pill( $d['level'], 'late' === $d['level'] ? ' (' . $d['late_days'] . ' روز)' : '' ) . '</td>' // phpcs:ignore
				. '<td class="dsr-np"><a class="button button-small" href="' . esc_url( self::url( array( 'tid' => $tid ) ) ) . '">گزارش کامل</a> <a class="button button-small button-primary" href="' . esc_url( self::url( array( 'tid' => $tid ) ) . '#dsr-pay' ) . '">ثبت واریز</a></td></tr>';
		}
		echo '</table></div></div>';

		echo '<div class="box dsr-np"><h2>تنظیم آلارم</h2><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'dsupp_rep_set' );
		echo '<input type="hidden" name="action" value="dsupp_rep_set">';
		echo '<p><label>هشدار «نزدیک سررسید» پیش از آزادسازی وجه (روز): <input type="number" min="0" max="30" name="dsupp_alarm_days" value="' . (int) self::alarm_days() . '" style="width:80px"></label></p>';
		echo '<p><label><input type="checkbox" name="dsupp_alarm_mail" value="1"' . checked( 'yes', get_option( self::OPT_MAIL, 'no' ), false ) . '> ارسال ایمیل روزانه به مدیر (' . esc_html( get_option( 'admin_email' ) ) . ') در صورت وجود سررسید</label></p>';
		echo '<button class="button button-primary">ذخیره</button> <span class="muted">سررسید هر تامین‌کننده از تاریخ آزادسازی قدیمی‌ترین سفارشِ پرداخت‌نشده محاسبه می‌شود (تکمیل‌شدن سفارش + مهلت مرجوعی ' . (int) DSupp_Orders::return_days() . ' روز).</span></form></div>';
	}

	protected static function detail( $tid ) {
		$name = DSupp::term_name( $tid );
		$d    = self::due_info( $tid );
		$f    = $d['fin'];
		$st   = DSupp_Orders::stats( $tid );
		$rows = DSupp_Orders::supplier_rows( $tid );
		$span = DSupp_Orders::return_days() * 86400;
		echo '<p class="dsr-np"><a href="' . esc_url( self::url() ) . '">&rarr; بازگشت به خلاصه</a></p>';
		echo '<h1>گزارش مالی: ' . esc_html( $name ) . ' ' . self::pill( $d['level'], 'late' === $d['level'] ? ' (' . $d['late_days'] . ' روز)' : '' ) . ' <span class="dsr-np"><button class="button" onclick="window.print()">چاپ</button> <a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=dsupp_rep_csv&tid=' . $tid ), 'dsupp_rep_csv' ) ) . '">خروجی CSV</a></span></h1>'; // phpcs:ignore
		$info = array();
		$ph = (string) get_term_meta( $tid, DSUPP_META_PHONE, true ); if ( $ph ) { $info[] = 'تلفن: ' . $ph; }
		if ( DSupp_Panel::card( $tid ) ) { $info[] = 'کارت: ' . DSupp_Panel::card_display( $tid ); }
		if ( DSupp_Panel::sheba( $tid ) ) { $info[] = 'شبا: ' . DSupp_Panel::sheba_display( $tid ); }
		echo '<p class="muted" style="direction:rtl">' . esc_html( $info ? implode( ' — ', $info ) : 'اطلاعات بانکی ثبت نشده است.' ) . '</p>';

		echo '<div class="dsr-k">';
		foreach ( array(
			array( 'کل فروش', self::m( $st['sales'] ) ), array( 'تعداد سفارش', number_format( (int) $st['orders'] ) ),
			array( 'در جریان', self::m( $f['in_progress'] ) ), array( 'در حال بررسی لغو', self::m( $f['frozen'] ) ),
			array( 'در مهلت مرجوعی', self::m( $f['in_window'] ) ), array( 'آزادشده', self::m( $f['available'] ) ),
			array( 'مرجوعی‌ها', self::m( $f['deductions'] ) ), array( 'واریز شده', self::m( $f['paid'] ) ),
			array( 'مانده قابل واریز', self::m( max( 0, $d['balance'] ) ) ), array( 'سررسید', $d['due_ts'] ? DSupp::jdate( 'Y/m/d', $d['due_ts'] ) : ( $f['next_release'] ? DSupp::jdate( 'Y/m/d', $f['next_release'] ) . ' (بعدی)' : '—' ) ),
		) as $k ) { echo '<div><small>' . esc_html( $k[0] ) . '</small><b>' . esc_html( $k[1] ) . '</b></div>'; }
		echo '</div>';

		// ثبت واریز + سند
		echo '<div class="box dsr-np" id="dsr-pay"><h2>ثبت واریز و بارگذاری سند</h2>';
		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'dsupp_rep_pay' );
		echo '<input type="hidden" name="action" value="dsupp_rep_pay"><input type="hidden" name="dsupp_tid" value="' . (int) $tid . '">';
		echo '<p><label>مبلغ (تومان): <input type="text" name="dsupp_amount" class="ltr" style="width:140px" required value="' . ( $d['balance'] > 0 ? (int) $d['balance'] : '' ) . '"></label> ';
		echo '<label>تاریخ واریز (شمسی): <input type="text" name="dsupp_date" class="ltr" style="width:110px" placeholder="' . esc_attr( DSupp::jdate( 'Y/m/d', time() ) ) . '"></label> ';
		echo '<label>شمارهٔ پیگیری: <input type="text" name="dsupp_ref" class="ltr" style="width:160px"></label></p>';
		echo '<p><label>توضیح: <input type="text" name="dsupp_note" style="width:360px"></label> <label>سند (تصویر یا PDF): <input type="file" name="dsupp_doc" accept="image/*,.pdf"></label></p>';
		echo '<button class="button button-primary">ثبت واریز</button> <span class="muted">سند و واریز در پنل تامین‌کننده نمایش داده می‌شود.</span></form></div>';

		// ماهانه
		$mon = array();
		foreach ( $rows as $r ) {
			$k = self::jym( DSupp_Orders::order_ts( $r['order'] ) );
			if ( ! isset( $mon[ $k ] ) ) { $mon[ $k ] = array( 0, 0.0, 0 ); }
			if ( 'cancelled' === $r['sub']['status'] ) { $mon[ $k ][2]++; continue; }
			$mon[ $k ][0]++; $mon[ $k ][1] += (float) $r['sub']['cost'];
		}
		krsort( $mon );
		echo '<div class="box"><h2>فروش ماهانه</h2><table><tr><th>ماه</th><th>تعداد سفارش</th><th>فروش</th><th>لغوشده</th></tr>';
		foreach ( array_slice( $mon, 0, 12, true ) as $k => $v ) { echo '<tr><td>' . esc_html( self::mlabel( $k ) ) . '</td><td>' . (int) $v[0] . '</td><td>' . esc_html( self::m( $v[1] ) ) . '</td><td>' . (int) $v[2] . '</td></tr>'; }
		if ( ! $mon ) { echo '<tr><td colspan="4" class="muted">سفارشی نیست.</td></tr>'; }
		echo '</table></div>';

		// سفارش‌ها
		$labels = DSupp_Orders::sub_labels();
		echo '<div class="box"><h2>سفارش‌ها (' . count( $rows ) . ')</h2><div style="overflow-x:auto"><table><tr><th>سفارش</th><th>تاریخ</th><th>وضعیت</th><th>مبلغ</th><th>زمان آزادسازی</th></tr>';
		foreach ( array_slice( $rows, 0, 300 ) as $r ) {
			$s = $r['sub']; $rel = '—';
			if ( 'completed' === $s['status'] ) { $ts = (int) ( $s['completed_at'] ?? time() ) + $span; $rel = DSupp::jdate( 'Y/m/d', $ts ) . ( $ts <= time() ? ' ✓' : '' ); }
			elseif ( 'cancelled' === $s['status'] ) { $rel = 'لغو شده'; }
			elseif ( 'cancel_pending' === $s['status'] ) { $rel = 'در حال بررسی'; }
			echo '<tr><td><a href="' . esc_url( $r['order']->get_edit_order_url() ) . '">#' . (int) $r['oid'] . '</a></td><td>' . esc_html( DSupp::jdate( 'Y/m/d', DSupp_Orders::order_ts( $r['order'] ) ) ) . '</td><td>' . esc_html( $labels[ $s['status'] ] ?? $s['status'] ) . '</td><td>' . esc_html( self::m( $r['total'] ) ) . '</td><td>' . esc_html( $rel ) . '</td></tr>';
		}
		echo '</table></div></div>';

		// مرجوعی‌ها
		$rma = array_reverse( DSupp_Panel::rma_rows( $tid ) );
		if ( $rma ) {
			echo '<div class="box"><h2>مرجوعی‌ها و کسرها</h2><table><tr><th>تاریخ</th><th>سفارش</th><th>دلیل</th><th>مبلغ</th></tr>';
			foreach ( $rma as $x ) { echo '<tr><td>' . esc_html( DSupp::jdate( 'Y/m/d', (int) $x['time'] ) ) . '</td><td>' . ( ! empty( $x['order'] ) ? '#' . (int) $x['order'] : '—' ) . '</td><td>' . esc_html( (string) $x['reason'] ) . '</td><td>' . esc_html( self::m( $x['amount'] ?? 0 ) ) . '</td></tr>'; }
			echo '</table></div>';
		}

		// واریزی‌ها
		$pays = array_reverse( DSupp_Panel::pay_rows( $tid ) );
		echo '<div class="box"><h2>واریزی‌ها و اسناد (' . count( $pays ) . ')</h2>';
		if ( ! $pays ) { echo '<p class="muted">واریزی ثبت نشده است.</p>'; }
		else {
			echo '<table><tr><th>تاریخ</th><th>مبلغ</th><th>پیگیری</th><th>توضیح</th><th>سند</th><th class="dsr-np"></th></tr>';
			foreach ( $pays as $p ) {
				$doc = ! empty( $p['doc'] ) ? wp_get_attachment_url( (int) $p['doc'] ) : '';
				echo '<tr><td>' . esc_html( DSupp::jdate( 'Y/m/d', (int) $p['time'] ) ) . '</td><td><b>' . esc_html( self::m( $p['amt'] ?? 0 ) ) . '</b></td><td><span class="ltr">' . esc_html( (string) ( $p['ref'] ?? '' ) ) . '</span></td><td>' . esc_html( (string) ( $p['note'] ?? '' ) ) . '</td><td>' . ( $doc ? '<a target="_blank" rel="noopener" href="' . esc_url( $doc ) . '">مشاهده</a>' : '—' ) . '</td>'
					. '<td class="dsr-np"><a class="button button-small" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=dsupp_pay_del&back=' . $tid . '&id=' . rawurlencode( (string) $p['id'] ) ), 'dsupp_pay_del' ) ) . '" onclick="return confirm(\'حذف شود؟\');">حذف</a></td></tr>';
			}
			echo '</table>';
		}
		echo '</div>';
	}

	/* ---------------- اقدامات ---------------- */

	public static function handle_set() {
		if ( ! current_user_can( self::CAP ) ) { wp_die( 'دسترسی غیرمجاز' ); }
		check_admin_referer( 'dsupp_rep_set' );
		update_option( self::OPT_DAYS, max( 0, min( 30, absint( $_POST['dsupp_alarm_days'] ?? 3 ) ) ), false );
		update_option( self::OPT_MAIL, empty( $_POST['dsupp_alarm_mail'] ) ? 'no' : 'yes', false );
		delete_transient( self::TR );
		wp_safe_redirect( add_query_arg( 'dsr', 'set', self::url() ) );
		exit;
	}

	public static function handle_pay() {
		if ( ! current_user_can( self::CAP ) ) { wp_die( 'دسترسی غیرمجاز' ); }
		check_admin_referer( 'dsupp_rep_pay' );
		$tid = absint( $_POST['dsupp_tid'] ?? 0 );
		$amt = (float) DSupp::norm_num( (string) wp_unslash( $_POST['dsupp_amount'] ?? '' ) );
		$back = function ( $c ) use ( $tid ) { wp_safe_redirect( add_query_arg( 'dsr', $c, self::url( array( 'tid' => $tid ) ) ) ); exit; };
		if ( ! $tid || ! DSupp::term_name( $tid ) || $amt <= 0 ) { $back( 'bad' ); }
		$doc = 0;
		if ( ! empty( $_FILES['dsupp_doc']['name'] ) && ! empty( $_FILES['dsupp_doc']['size'] ) ) {
			if ( $_FILES['dsupp_doc']['size'] > 5 * 1024 * 1024 ) { $back( 'file' ); }
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
			require_once ABSPATH . 'wp-admin/includes/media.php';
			$chk = wp_check_filetype_and_ext( $_FILES['dsupp_doc']['tmp_name'], $_FILES['dsupp_doc']['name'], array( 'jpg|jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'pdf' => 'application/pdf' ) );
			if ( empty( $chk['ext'] ) || empty( $chk['type'] ) ) { $back( 'file' ); }
			$id = media_handle_upload( 'dsupp_doc', 0 );
			if ( is_wp_error( $id ) ) { $back( 'file' ); }
			$doc = (int) $id;
		}
		$ts = DSupp::jstr_to_ts( (string) wp_unslash( $_POST['dsupp_date'] ?? '' ) );
		DSupp_Panel::add_payment( $tid, $amt, sanitize_text_field( wp_unslash( $_POST['dsupp_ref'] ?? '' ) ), sanitize_text_field( wp_unslash( $_POST['dsupp_note'] ?? '' ) ), $doc, $ts ? $ts + 43200 : 0 );
		delete_transient( self::TR );
		$back( 'paid' );
	}

	public static function handle_csv() {
		if ( ! current_user_can( self::CAP ) ) { wp_die( 'دسترسی غیرمجاز' ); }
		check_admin_referer( 'dsupp_rep_csv' );
		$tid = absint( $_GET['tid'] ?? 0 );
		if ( ! $tid ) { wp_die( 'نامعتبر' ); }
		$span = DSupp_Orders::return_days() * 86400; $labels = DSupp_Orders::sub_labels();
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="supplier-' . $tid . '-report.csv"' );
		echo "\xEF\xBB\xBF";
		$o = fopen( 'php://output', 'w' );
		fputcsv( $o, array( 'سفارش', 'تاریخ', 'وضعیت', 'مبلغ', 'زمان آزادسازی' ) );
		foreach ( DSupp_Orders::supplier_rows( $tid ) as $r ) {
			$s = $r['sub'];
			$rel = 'completed' === $s['status'] ? DSupp::jdate( 'Y/m/d', (int) ( $s['completed_at'] ?? time() ) + $span ) : '';
			fputcsv( $o, array( $r['oid'], DSupp::jdate( 'Y/m/d', DSupp_Orders::order_ts( $r['order'] ) ), $labels[ $s['status'] ] ?? $s['status'], (int) $r['total'], $rel ) );
		}
		fclose( $o );
		exit;
	}
}
