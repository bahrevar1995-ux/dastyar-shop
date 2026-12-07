<?php
/**
 * گردش مالی فروشنده — گزارش جامع کیف پول در بازه تاریخی دلخواه (شمسی) + خروجی اکسل.
 * منبع داده: جدول dastyar_wallet_txns (همان تراکنش‌های کیف پول).
 * بخش «گردش مالی» پنل فروشنده (sec_ledger) از این کلاس رندر می‌شود.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Dastyar_Ledger {

	const PER_PAGE = 40;
	const MAX_ROWS = 20000;

	public static function boot() {
		add_action( 'template_redirect', array( __CLASS__, 'maybe_export' ), 3 );
	}

	/* ------------------------------------------------------------------
	 * ابزار تاریخ
	 * ---------------------------------------------------------------- */

	public static function norm_digits( $s ) {
		return strtr( (string) $s, array(
			'۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
			'٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
			'-' => '/', '.' => '/', '٫' => '/', '،' => '/',
		) );
	}

	/** «۱۴۰۵/۰۲/۰۳» → [gy,gm,gd] یا null */
	public static function parse_j( $s ) {
		$s = trim( self::norm_digits( $s ) );
		if ( ! preg_match( '#^(\d{4})/(\d{1,2})/(\d{1,2})$#', $s, $m ) ) {
			return null;
		}
		list( $jy, $jm, $jd ) = array( (int) $m[1], (int) $m[2], (int) $m[3] );
		if ( $jy < 1300 || $jy > 1499 || $jm < 1 || $jm > 12 || $jd < 1 || $jd > ( $jm <= 6 ? 31 : 30 ) ) {
			return null;
		}
		return Dastyar_Pause::j2g( $jy, $jm, $jd );
	}

	public static function j_str( $ts ) {
		return Dastyar_Jalali::format( 'Y/m/d', $ts, false );
	}

	/** بازه‌های سریع (لینک‌ها) — [برچسب => [from_j, to_j]] */
	public static function presets() {
		$now = (int) current_time( 'timestamp' ); // phpcs:ignore
		list( $jy, $jm, $jd ) = Dastyar_Jalali::g2j( (int) gmdate( 'Y', $now ), (int) gmdate( 'n', $now ), (int) gmdate( 'j', $now ) );
		$fmt   = function ( $y, $m, $d ) {
			return sprintf( '%04d/%02d/%02d', $y, $m, $d );
		};
		$today = $fmt( $jy, $jm, $jd );
		$ago   = function ( $days ) use ( $now ) {
			return self::j_str( $now - $days * DAY_IN_SECONDS );
		};
		$pm = $jm - 1;
		$py = $jy;
		if ( $pm < 1 ) {
			$pm = 12;
			$py--;
		}
		$pm_len = $pm <= 6 ? 31 : ( 12 === $pm ? 29 : 30 );
		return array(
			'امروز'        => array( $today, $today ),
			'۷ روز اخیر'   => array( $ago( 6 ), $today ),
			'۳۰ روز اخیر'  => array( $ago( 29 ), $today ),
			'این ماه'      => array( $fmt( $jy, $jm, 1 ), $today ),
			'ماه گذشته'    => array( $fmt( $py, $pm, 1 ), $fmt( $py, $pm, $pm_len ) ),
			'امسال'        => array( $fmt( $jy, 1, 1 ), $today ),
		);
	}

	/** خواندن و اعتبارسنجی فیلترها از GET */
	public static function filters() {
		$g    = function ( $k ) {
			return isset( $_GET[ $k ] ) ? sanitize_text_field( wp_unslash( $_GET[ $k ] ) ) : ''; // phpcs:ignore
		};
		$pre  = self::presets();
		$from = self::parse_j( $g( 'lf' ) );
		$to   = self::parse_j( $g( 'lt' ) );
		$err  = '';
		if ( ( '' !== $g( 'lf' ) && ! $from ) || ( '' !== $g( 'lt' ) && ! $to ) ) {
			$err = 'تاریخ واردشده معتبر نیست. قالب درست: ۱۴۰۵/۰۲/۱۵';
		}
		if ( ! $from || ! $to ) {
			$d = $pre['۳۰ روز اخیر'];
			if ( ! $from ) {
				$from = self::parse_j( $d[0] );
			}
			if ( ! $to ) {
				$to = self::parse_j( $d[1] );
			}
		}
		$f_ts = gmmktime( 0, 0, 0, $from[1], $from[2], $from[0] );
		$t_ts = gmmktime( 0, 0, 0, $to[1], $to[2], $to[0] );
		if ( $f_ts > $t_ts ) {
			list( $from, $to ) = array( $to, $from );
			list( $f_ts, $t_ts ) = array( $t_ts, $f_ts );
		}
		if ( ( $t_ts - $f_ts ) > 800 * DAY_IN_SECONDS ) {
			$err  = $err ?: 'حداکثر بازه قابل گزارش ۲ سال است؛ بازه کوتاه‌تری انتخاب کنید.';
			$f_ts = $t_ts - 800 * DAY_IN_SECONDS;
			$from = array( (int) gmdate( 'Y', $f_ts ), (int) gmdate( 'n', $f_ts ), (int) gmdate( 'j', $f_ts ) );
		}
		$type = $g( 'ltype' );
		$cat  = sanitize_key( $g( 'lcat' ) );
		return array(
			'from'    => sprintf( '%04d-%02d-%02d 00:00:00', $from[0], $from[1], $from[2] ),
			'to'      => sprintf( '%04d-%02d-%02d 23:59:59', $to[0], $to[1], $to[2] ),
			'from_j'  => self::j_str( $f_ts ),
			'to_j'    => self::j_str( $t_ts ),
			'type'    => in_array( $type, array( 'credit', 'debit' ), true ) ? $type : '',
			'cat'     => isset( self::categories()[ $cat ] ) ? $cat : '',
			'paged'   => max( 1, (int) ( $_GET['lp'] ?? 1 ) ), // phpcs:ignore
			'error'   => $err,
		);
	}

	/* ------------------------------------------------------------------
	 * دسته‌بندی تراکنش‌ها («بابت چه موردی»)
	 * ---------------------------------------------------------------- */

	public static function categories() {
		return array(
			'charge'    => 'شارژ کیف پول',
			'refund'    => 'بازگشت وجه (لغو/مرجوعی)',
			'profit'    => 'سود فروشگاه اختصاصی',
			'bonus'     => 'پاداش و جایزه',
			'order'     => 'پرداخت سفارش/فاکتور',
			'sub'       => 'اشتراک و بسته‌ها',
			'warehouse' => 'خرید انبار مجازی',
			'adjust'    => 'تنظیم توسط مدیر',
			'other'     => 'سایر',
		);
	}

	public static function classify( $row ) {
		$d  = (string) ( $row->description ?? '' );
		$cr = 'credit' === ( $row->type ?? '' );
		$has = function ( $w ) use ( $d ) {
			return false !== mb_strpos( $d, $w );
		};
		if ( $has( 'تنظیم دستی' ) ) {
			return 'adjust';
		}
		if ( $cr ) {
			if ( $has( 'شارژ کیف پول' ) ) {
				return 'charge';
			}
			if ( $has( 'سود فروشگاه' ) ) {
				return 'profit';
			}
			if ( $has( 'پاداش' ) || $has( 'جایزه' ) ) {
				return 'bonus';
			}
			if ( $has( 'بازگشت' ) || $has( 'لغو' ) || $has( 'مرجوع' ) || $has( 'عودت' ) || (int) ( $row->ref_order_id ?? 0 ) > 0 ) {
				return 'refund';
			}
			return 'other';
		}
		if ( $has( 'انبار مجازی' ) ) {
			return 'warehouse';
		}
		if ( $has( 'اشتراک' ) || $has( 'بسته' ) ) {
			return 'sub';
		}
		if ( $has( 'سفارش' ) || $has( 'فاکتور' ) || (int) ( $row->ref_order_id ?? 0 ) > 0 ) {
			return 'order';
		}
		return 'other';
	}

	/* ------------------------------------------------------------------
	 * داده
	 * ---------------------------------------------------------------- */

	/** تراکنش‌های بازه (قدیمی‌ترین ← جدیدترین) با فیلتر نوع/دسته */
	public static function rows( $uid, $f ) {
		global $wpdb;
		$t    = $wpdb->prefix . 'dastyar_wallet_txns';
		$sql  = "SELECT * FROM {$t} WHERE user_id = %d AND created_at >= %s AND created_at <= %s";
		$args = array( (int) $uid, $f['from'], $f['to'] );
		if ( '' !== $f['type'] ) {
			$sql   .= ' AND type = %s';
			$args[] = $f['type'];
		}
		$sql   .= ' ORDER BY id ASC LIMIT %d';
		$args[] = self::MAX_ROWS;
		$rows   = (array) $wpdb->get_results( $wpdb->prepare( $sql, $args ) ); // phpcs:ignore
		foreach ( $rows as $r ) {
			$r->cat = self::classify( $r );
		}
		if ( '' !== $f['cat'] ) {
			$rows = array_values( array_filter( $rows, function ( $r ) use ( $f ) {
				return $r->cat === $f['cat'];
			} ) );
		}
		return $rows;
	}

	/** موجودی ابتدای بازه = موجودی پس از آخرین تراکنشِ قبل از بازه */
	public static function opening( $uid, $from ) {
		global $wpdb;
		$t = $wpdb->prefix . 'dastyar_wallet_txns';
		$v = $wpdb->get_var( $wpdb->prepare( "SELECT balance_after FROM {$t} WHERE user_id = %d AND created_at < %s ORDER BY id DESC LIMIT 1", (int) $uid, $from ) ); // phpcs:ignore
		return null === $v ? 0.0 : (float) $v;
	}

	/** موجودی پایان بازه (بدون توجه به فیلتر نوع/دسته) */
	public static function closing( $uid, $to, $opening ) {
		global $wpdb;
		$t = $wpdb->prefix . 'dastyar_wallet_txns';
		$v = $wpdb->get_var( $wpdb->prepare( "SELECT balance_after FROM {$t} WHERE user_id = %d AND created_at <= %s ORDER BY id DESC LIMIT 1", (int) $uid, $to ) ); // phpcs:ignore
		return null === $v ? $opening : (float) $v;
	}

	public static function summary( $uid, $f, $rows ) {
		$s = array(
			'credit' => 0.0, 'debit' => 0.0, 'count' => count( $rows ), 'n_credit' => 0, 'n_debit' => 0,
			'by_cat' => array( 'credit' => array(), 'debit' => array() ),
		);
		foreach ( $rows as $r ) {
			$a  = (float) $r->amount;
			$ty = 'credit' === $r->type ? 'credit' : 'debit';
			$s[ $ty ]         += $a;
			$s[ 'n_' . $ty ]++;
			if ( ! isset( $s['by_cat'][ $ty ][ $r->cat ] ) ) {
				$s['by_cat'][ $ty ][ $r->cat ] = array( 'n' => 0, 'sum' => 0.0 );
			}
			$s['by_cat'][ $ty ][ $r->cat ]['n']++;
			$s['by_cat'][ $ty ][ $r->cat ]['sum'] += $a;
		}
		foreach ( array( 'credit', 'debit' ) as $ty ) {
			uasort( $s['by_cat'][ $ty ], function ( $a, $b ) {
				return $b['sum'] <=> $a['sum'];
			} );
		}
		$s['net']     = $s['credit'] - $s['debit'];
		$s['opening'] = self::opening( $uid, $f['from'] );
		$s['closing'] = self::closing( $uid, $f['to'], $s['opening'] );
		return $s;
	}

	/* ------------------------------------------------------------------
	 * رندر بخش پنل
	 * ---------------------------------------------------------------- */

	protected static function money( $n ) {
		return wp_kses_post( wc_price( (float) $n ) );
	}

	protected static function export_url( $f ) {
		$args = array(
			'dvp_sec'    => 'ledger',
			'dvp_export' => 'xlsx',
			'lf'         => $f['from_j'],
			'lt'         => $f['to_j'],
			'ltype'      => $f['type'],
			'lcat'       => $f['cat'],
		);
		return wp_nonce_url( Dastyar_Panel_Front::url( 'ledger', $args ), 'dvp_ledger_xlsx' );
	}

	public static function render( $uid ) {
		$f    = self::filters();
		$rows = self::rows( $uid, $f );
		$sum  = self::summary( $uid, $f, $rows );
		$cats = self::categories();

		self::assets();
		echo '<div class="dvp-fl">';

		// ── فرم فیلتر ──
		echo '<div class="dvp-card dvp-fl-filter"><h3>گردش مالی کیف پول</h3>';
		echo '<p class="dvp-hint dvp-fl-lead">بازه تاریخی را انتخاب کنید تا همه واریزها، کسرها و جمع‌بندی همان بازه را ببینید و در صورت نیاز به‌صورت اکسل دریافت کنید.</p>';
		if ( $f['error'] ) {
			echo '<div class="dvp-fl-err">' . esc_html( $f['error'] ) . '</div>';
		}
		echo '<form method="get" class="dvp-fl-form" autocomplete="off">';
		echo '<input type="hidden" name="dvp_sec" value="ledger">';
		if ( ! empty( $_GET['page_id'] ) ) { // phpcs:ignore
			printf( '<input type="hidden" name="page_id" value="%d">', (int) $_GET['page_id'] ); // phpcs:ignore
		}
		printf( '<label class="dvp-fl-f"><span>از تاریخ</span><input type="text" name="lf" class="dvp-fl-date" value="%s" inputmode="numeric" placeholder="۱۴۰۵/۰۱/۰۱" dir="ltr"></label>', esc_attr( Dastyar_Jalali::fa( $f['from_j'] ) ) );
		printf( '<label class="dvp-fl-f"><span>تا تاریخ</span><input type="text" name="lt" class="dvp-fl-date" value="%s" inputmode="numeric" placeholder="۱۴۰۵/۰۱/۳۱" dir="ltr"></label>', esc_attr( Dastyar_Jalali::fa( $f['to_j'] ) ) );
		echo '<label class="dvp-fl-f"><span>نوع تراکنش</span><select name="ltype">';
		foreach ( array( '' => 'همه', 'credit' => 'فقط واریز / شارژ', 'debit' => 'فقط کسر' ) as $k => $l ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $k ), selected( $f['type'], $k, false ), esc_html( $l ) );
		}
		echo '</select></label>';
		echo '<label class="dvp-fl-f"><span>بابت</span><select name="lcat"><option value="">همه موارد</option>';
		foreach ( $cats as $k => $l ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $k ), selected( $f['cat'], $k, false ), esc_html( $l ) );
		}
		echo '</select></label>';
		echo '<div class="dvp-fl-act"><button type="submit" class="dvp-btn">نمایش گزارش</button>';
		printf( '<a class="dvp-btn dvp-btn-ghost" href="%s">پاک‌کردن</a></div>', esc_url( Dastyar_Panel_Front::url( 'ledger' ) ) );
		echo '</form>';

		echo '<div class="dvp-fl-chips"><span>بازه سریع:</span>';
		foreach ( self::presets() as $label => $p ) {
			$on = ( $p[0] === $f['from_j'] && $p[1] === $f['to_j'] ) ? ' on' : '';
			printf( '<a class="dvp-fl-chip%s" href="%s">%s</a>', $on, esc_url( Dastyar_Panel_Front::url( 'ledger', array( 'lf' => $p[0], 'lt' => $p[1] ) ) ), esc_html( $label ) );
		}
		echo '</div></div>';

		// ── کارت‌های خلاصه ──
		echo '<div class="dvp-fl-period">گزارش از <b>' . esc_html( Dastyar_Jalali::fa( $f['from_j'] ) ) . '</b> تا <b>' . esc_html( Dastyar_Jalali::fa( $f['to_j'] ) ) . '</b></div>';
		echo '<div class="dvp-fl-kpis">';
		$kpi = array(
			array( 'موجودی ابتدای بازه', self::money( $sum['opening'] ), '' ),
			array( 'جمع واریز و شارژ', self::money( $sum['credit'] ), 'cr', Dastyar_Jalali::num( $sum['n_credit'] ) . ' تراکنش' ),
			array( 'جمع کسر', self::money( $sum['debit'] ), 'db', Dastyar_Jalali::num( $sum['n_debit'] ) . ' تراکنش' ),
			array( 'خالص گردش', self::money( abs( $sum['net'] ) ), $sum['net'] >= 0 ? 'cr' : 'db', $sum['net'] >= 0 ? 'افزایش موجودی' : 'کاهش موجودی' ),
			array( 'موجودی پایان بازه', self::money( $sum['closing'] ), 'nv' ),
		);
		foreach ( $kpi as $k ) {
			printf(
				'<div class="dvp-fl-kpi %s"><span class="l">%s</span><strong>%s</strong>%s</div>',
				esc_attr( $k[2] ),
				esc_html( $k[0] ),
				$k[1], // phpcs:ignore — wc_price escaped
				! empty( $k[3] ) ? '<em>' . esc_html( $k[3] ) . '</em>' : ''
			);
		}
		echo '</div>';

		if ( ! $rows ) {
			echo '<div class="dvp-card"><p class="dvp-empty">در این بازه تراکنشی ثبت نشده است.</p></div></div>';
			return;
		}

		// ── تفکیک بر اساس مورد ──
		echo '<div class="dvp-fl-split">';
		foreach ( array( 'credit' => 'واریزها بر اساس مورد', 'debit' => 'کسرها بر اساس مورد' ) as $ty => $title ) {
			$tot = max( 0.0001, (float) $sum[ $ty ] );
			echo '<div class="dvp-card dvp-fl-cat ' . ( 'credit' === $ty ? 'cr' : 'db' ) . '"><h3>' . esc_html( $title ) . '</h3>';
			if ( ! $sum['by_cat'][ $ty ] ) {
				echo '<p class="dvp-hint">موردی نیست.</p>';
			}
			foreach ( $sum['by_cat'][ $ty ] as $ck => $v ) {
				$pc = min( 100, round( $v['sum'] / $tot * 100, 1 ) );
				printf(
					'<div class="dvp-fl-crow"><div class="top"><span class="n">%s <small>(%s)</small></span><span class="a">%s</span></div><div class="bar"><i style="width:%s%%"></i></div><div class="pc">%s٪ از جمع</div></div>',
					esc_html( $cats[ $ck ] ?? $ck ),
					esc_html( Dastyar_Jalali::num( $v['n'] ) . ' مورد' ),
					self::money( $v['sum'] ),
					esc_attr( $pc ),
					esc_html( Dastyar_Jalali::fa( $pc ) )
				);
			}
			echo '</div>';
		}
		echo '</div>';

		// ── جدول ریز تراکنش‌ها ──
		$total = count( $rows );
		$pages = max( 1, (int) ceil( $total / self::PER_PAGE ) );
		$paged = min( $f['paged'], $pages );
		// نمایش جدیدترین اول
		$view  = array_slice( array_reverse( $rows ), ( $paged - 1 ) * self::PER_PAGE, self::PER_PAGE );

		echo '<div class="dvp-card"><div class="dvp-fl-thead"><h3>ریز تراکنش‌ها <small>(' . esc_html( Dastyar_Jalali::num( $total ) ) . ' مورد)</small></h3>';
		if ( Dastyar_Xlsx::available() ) {
			printf( '<a class="dvp-btn dvp-fl-xl" href="%s">%s دریافت اکسل</a>', esc_url( self::export_url( $f ) ), '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12"/><path d="M7 11l5 5 5-5"/><path d="M5 21h14"/></svg>' );
		}
		echo '</div>';
		echo '<div class="dvp-table-wrap"><table class="dvp-table dvp-fl-table"><thead><tr><th>تاریخ</th><th>نوع</th><th>بابت</th><th>شرح</th><th>سفارش</th><th>مبلغ</th><th>مانده پس از تراکنش</th></tr></thead><tbody>';
		foreach ( $view as $t ) {
			$cr = 'credit' === $t->type;
			printf(
				'<tr><td data-l="تاریخ">%s</td><td data-l="نوع"><span class="dvp-tx %s">%s</span></td><td data-l="بابت"><span class="dvp-fl-tag">%s</span></td><td data-l="شرح" class="dsc">%s</td><td data-l="سفارش">%s</td><td data-l="مبلغ" class="am %s">%s%s</td><td data-l="مانده">%s</td></tr>',
				esc_html( Dastyar_Jalali::dt( (string) $t->created_at ) ),
				$cr ? 'plus' : 'minus',
				$cr ? 'واریز' : 'کسر',
				esc_html( $cats[ $t->cat ] ?? '' ),
				esc_html( (string) $t->description ),
				(int) $t->ref_order_id ? esc_html( '#' . Dastyar_Jalali::fa( (int) $t->ref_order_id ) ) : '—',
				$cr ? 'cr' : 'db',
				$cr ? '+' : '−',
				self::money( $t->amount ),
				self::money( $t->balance_after )
			);
		}
		echo '</tbody></table></div>';

		if ( $pages > 1 ) {
			echo '<div class="dvp-fl-pager">';
			$base = array( 'lf' => $f['from_j'], 'lt' => $f['to_j'], 'ltype' => $f['type'], 'lcat' => $f['cat'] );
			if ( $paged > 1 ) {
				printf( '<a class="dvp-btn dvp-btn-ghost" href="%s">→ قبلی</a>', esc_url( Dastyar_Panel_Front::url( 'ledger', $base + array( 'lp' => $paged - 1 ) ) ) );
			}
			printf( '<span>صفحه %s از %s</span>', esc_html( Dastyar_Jalali::num( $paged ) ), esc_html( Dastyar_Jalali::num( $pages ) ) );
			if ( $paged < $pages ) {
				printf( '<a class="dvp-btn dvp-btn-ghost" href="%s">بعدی ←</a>', esc_url( Dastyar_Panel_Front::url( 'ledger', $base + array( 'lp' => $paged + 1 ) ) ) );
			}
			echo '</div>';
		}
		echo '<p class="dvp-hint">فایل اکسل شامل همه ' . esc_html( Dastyar_Jalali::num( $total ) ) . ' تراکنش بازه (نه فقط این صفحه) به‌همراه برگه خلاصه و تفکیک است.</p>';
		echo '</div></div>';
	}

	/* ------------------------------------------------------------------
	 * خروجی اکسل
	 * ---------------------------------------------------------------- */

	public static function maybe_export() {
		if ( empty( $_GET['dvp_export'] ) || 'xlsx' !== $_GET['dvp_export'] || ( $_GET['dvp_sec'] ?? '' ) !== 'ledger' ) { // phpcs:ignore
			return;
		}
		if ( ! is_user_logged_in() || ! class_exists( 'Dastyar' ) ) {
			return;
		}
		$uid = (int) get_current_user_id();
		if ( ! Dastyar::instance()->vendors->is_vendor( $uid ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ?? '' ) ), 'dvp_ledger_xlsx' ) ) {
			wp_die( 'نشست نامعتبر است. صفحه گردش مالی را تازه‌سازی کنید.', '', array( 'response' => 403 ) );
		}
		$f    = self::filters();
		$rows = self::rows( $uid, $f );
		$sum  = self::summary( $uid, $f, $rows );
		$bin  = self::build_xlsx( $uid, $f, $rows, $sum );
		if ( false === $bin ) {
			wp_die( 'ساخت فایل اکسل روی این سرور ممکن نیست (افزونه ZipArchive فعال نیست).' );
		}
		$name = 'dastyar-ledger-' . str_replace( '/', '', $f['from_j'] ) . '-' . str_replace( '/', '', $f['to_j'] ) . '.xlsx';
		nocache_headers();
		header( 'Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' );
		header( 'Content-Disposition: attachment; filename="' . $name . '"' );
		header( 'Content-Length: ' . strlen( $bin ) );
		echo $bin; // phpcs:ignore
		exit;
	}

	/** ساخت فایل xlsx (عمومی برای تست) */
	public static function build_xlsx( $uid, $f, $rows, $sum ) {
		$cats = self::categories();
		$u    = get_userdata( $uid );
		$name = $u ? ( get_user_meta( $uid, '_dastyar_shop_name', true ) ?: $u->display_name ) : '';
		$cur  = function_exists( 'get_woocommerce_currency_symbol' ) ? html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ) : 'تومان';
		$fa   = array( 'Dastyar_Jalali', 'fa' );
		$gen  = Dastyar_Jalali::dt( current_time( 'mysql' ) );
		$X    = 'Dastyar_Xlsx';

		/* ── برگه ۱: خلاصه ── */
		$s1 = array();
		$s1[] = array( array( 'v' => 'دستیار شاپ — گزارش گردش مالی کیف پول', 's' => $X::S_TITLE ), '', '', '', '' );
		$s1[] = array( array( 'v' => 'فروشنده: ' . $name . '   |   بازه: ' . call_user_func( $fa, $f['from_j'] ) . ' تا ' . call_user_func( $fa, $f['to_j'] ) . '   |   تاریخ تهیه گزارش: ' . $gen . '   |   واحد مبلغ: ' . $cur, 's' => $X::S_SUB ), '', '', '', '' );
		$s1[] = array( '' );
		$s1[] = array( array( 'v' => 'خلاصه گردش', 's' => $X::S_SECT ), array( 'v' => '', 's' => $X::S_SECT ), array( 'v' => '', 's' => $X::S_SECT ), array( 'v' => '', 's' => $X::S_SECT ), array( 'v' => '', 's' => $X::S_SECT ) );
		$s1[] = array(
			array( 'v' => 'موجودی ابتدای بازه', 's' => $X::S_KPI_L ), array( 'v' => 'جمع واریز و شارژ', 's' => $X::S_KPI_L ), array( 'v' => 'جمع کسر', 's' => $X::S_KPI_L ),
			array( 'v' => 'خالص گردش', 's' => $X::S_KPI_L ), array( 'v' => 'موجودی پایان بازه', 's' => $X::S_KPI_L ),
		);
		$s1[] = array(
			array( 'v' => round( $sum['opening'] ), 's' => $X::S_KPI_V ),
			array( 'v' => round( $sum['credit'] ), 's' => $X::S_KPI_CR ),
			array( 'v' => round( $sum['debit'] ), 's' => $X::S_KPI_DB ),
			array( 'v' => round( $sum['net'] ), 's' => $sum['net'] >= 0 ? $X::S_KPI_CR : $X::S_KPI_DB ),
			array( 'v' => round( $sum['closing'] ), 's' => $X::S_KPI_V ),
		);
		$s1[] = array( '' );
		$heights = array( 1 => 34, 6 => 34 );
		foreach ( array( 'credit' => 'واریزها و شارژها بر اساس مورد', 'debit' => 'کسرها بر اساس مورد' ) as $ty => $title ) {
			$s1[] = array( array( 'v' => $title, 's' => $X::S_SECT ), array( 'v' => '', 's' => $X::S_SECT ), array( 'v' => '', 's' => $X::S_SECT ), array( 'v' => '', 's' => $X::S_SECT ), array( 'v' => '', 's' => $X::S_SECT ) );
			$s1[] = array( array( 'v' => 'بابت', 's' => $X::S_HEAD ), array( 'v' => 'تعداد', 's' => $X::S_HEAD ), array( 'v' => 'مبلغ', 's' => $X::S_HEAD ), array( 'v' => 'سهم از جمع', 's' => $X::S_HEAD ), '' );
			$first = count( $s1 ) + 1;
			$i     = 0;
			foreach ( $sum['by_cat'][ $ty ] as $ck => $v ) {
				$z    = ( $i++ % 2 ) === 1;
				$r    = count( $s1 ) + 1;
				$s1[] = array(
					array( 'v' => $cats[ $ck ] ?? $ck, 's' => $z ? $X::S_TXT_Z : $X::S_TXT ),
					array( 'v' => (int) $v['n'], 's' => $z ? $X::S_CTR_Z : $X::S_CTR ),
					array( 'v' => round( $v['sum'] ), 's' => $z ? $X::S_NUM_Z : $X::S_NUM ),
					array( 'v' => $sum[ $ty ] > 0 ? round( $v['sum'] / $sum[ $ty ] * 100, 1 ) : 0, 's' => $z ? $X::S_PCT_Z : $X::S_PCT ),
				);
			}
			$last = count( $s1 );
			if ( $last >= $first ) {
				$s1[] = array(
					array( 'v' => 'جمع', 's' => $X::S_TOT_L ),
					array( 'v' => (int) $sum[ 'n_' . $ty ], 's' => $X::S_TOT_N, 'f' => 'SUM(B' . $first . ':B' . $last . ')' ),
					array( 'v' => round( $sum[ $ty ] ), 's' => 'credit' === $ty ? $X::S_TOT_CR : $X::S_TOT_DB, 'f' => 'SUM(C' . $first . ':C' . $last . ')' ),
					array( 'v' => '', 's' => $X::S_TOT_N ),
				);
			}
			$s1[] = array( '' );
		}
		$this_note = 'توضیح: مبالغ بر اساس تراکنش‌های ثبت‌شده در کیف پول شما محاسبه شده‌اند. ریز کامل تراکنش‌ها در برگه «ریز تراکنش‌ها» است.';
		$s1[]      = array( array( 'v' => $this_note, 's' => $X::S_SUB ) );

		/* ── برگه ۲: ریز تراکنش‌ها ── */
		$hdr = array( 'ردیف', 'تاریخ', 'ساعت', 'نوع', 'بابت', 'شرح', 'شماره سفارش', 'واریز', 'کسر', 'مانده پس از تراکنش' );
		$s2  = array();
		$s2[] = array_merge( array( array( 'v' => 'ریز تراکنش‌های کیف پول — ' . call_user_func( $fa, $f['from_j'] ) . ' تا ' . call_user_func( $fa, $f['to_j'] ), 's' => $X::S_TITLE ) ), array_fill( 0, 9, '' ) );
		$s2[] = array( array( 'v' => 'فروشنده: ' . $name . ' | واحد مبلغ: ' . $cur . ' | تاریخ تهیه: ' . $gen, 's' => $X::S_SUB ) );
		$s2[] = array( '' );
		$s2[] = array_map( function ( $h ) use ( $X ) {
			return array( 'v' => $h, 's' => $X::S_HEAD );
		}, $hdr );
		$start = count( $s2 ) + 1; // اولین ردیف داده
		$i     = 0;
		foreach ( $rows as $t ) {
			$z   = ( $i % 2 ) === 1;
			$cr  = 'credit' === $t->type;
			$amt = round( (float) $t->amount );
			$ts  = strtotime( (string) $t->created_at . ' UTC' );
			$s2[] = array(
				array( 'v' => ++$i, 's' => $z ? $X::S_CTR_Z : $X::S_CTR ),
				array( 'v' => Dastyar_Jalali::format( 'Y/m/d', $ts ), 's' => $z ? $X::S_CTR_Z : $X::S_CTR ),
				array( 'v' => Dastyar_Jalali::format( 'H:i', $ts ), 's' => $z ? $X::S_CTR_Z : $X::S_CTR ),
				array( 'v' => $cr ? 'واریز' : 'کسر', 's' => $z ? $X::S_CTR_Z : $X::S_CTR ),
				array( 'v' => $cats[ $t->cat ] ?? '', 's' => $z ? $X::S_TXT_Z : $X::S_TXT ),
				array( 'v' => (string) $t->description, 's' => $z ? $X::S_TXT_Z : $X::S_TXT ),
				array( 'v' => (int) $t->ref_order_id ? '#' . (int) $t->ref_order_id : '—', 's' => $z ? $X::S_CTR_Z : $X::S_CTR ),
				array( 'v' => $cr ? $amt : '', 's' => $z ? $X::S_CR_Z : $X::S_CR ),
				array( 'v' => $cr ? '' : $amt, 's' => $z ? $X::S_DB_Z : $X::S_DB ),
				array( 'v' => round( (float) $t->balance_after ), 's' => $z ? $X::S_NUM_Z : $X::S_NUM ),
			);
		}
		$end = count( $s2 );
		$s2[] = array(
			array( 'v' => 'جمع کل', 's' => $X::S_TOT_L ), array( 'v' => '', 's' => $X::S_TOT_L ), array( 'v' => '', 's' => $X::S_TOT_L ), array( 'v' => '', 's' => $X::S_TOT_L ),
			array( 'v' => '', 's' => $X::S_TOT_L ), array( 'v' => '', 's' => $X::S_TOT_L ), array( 'v' => '', 's' => $X::S_TOT_L ),
			array( 'v' => round( $sum['credit'] ), 's' => $X::S_TOT_CR, 'f' => 'SUM(H' . $start . ':H' . $end . ')' ),
			array( 'v' => round( $sum['debit'] ), 's' => $X::S_TOT_DB, 'f' => 'SUM(I' . $start . ':I' . $end . ')' ),
			array( 'v' => round( $sum['closing'] ), 's' => $X::S_TOT_N ),
		);

		$x = new Dastyar_Xlsx();
		$x->add_sheet( 'خلاصه گزارش', $s1, array(
			'widths'  => array( 30, 20, 22, 20, 22 ),
			'merges'  => array( 'A1:E1', 'A2:E2', 'A4:E4' ),
			'heights' => $heights,
		) );
		$x->add_sheet( 'ریز تراکنش‌ها', $s2, array(
			'widths'  => array( 7, 13, 9, 10, 24, 58, 14, 17, 17, 20 ),
			'merges'  => array( 'A1:J1', 'A2:J2' ),
			'freeze'  => 'A5',
			'filter'  => 'A4:J' . max( 4, $end ),
			'heights' => array( 1 => 34, 4 => 26 ),
		) );
		return $x->build();
	}

	/* ------------------------------------------------------------------
	 * استایل و اسکریپت (یک‌بار) — هماهنگ با دارک/لایت و ریسپانسیو
	 * ---------------------------------------------------------------- */

	protected static function assets() {
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;
		?>
<style>
.dvp-fl{font-family:"Vazirmatn","IRANSans",Tahoma,sans-serif}
.dvp-fl h3{margin:0 0 6px;font-size:15px;font-weight:800;color:var(--dvp-navy)}
.dvp-fl h3 small{font-weight:600;color:var(--dvp-muted);font-size:12px}
.dvp-fl-lead{margin:0 0 14px!important}
.dvp-fl-err{background:#fdf0f0;border:1px solid #f3c9c9;color:#a52828;border-radius:9px;padding:9px 12px;font-size:12.5px;margin-bottom:12px}
.dvp-fl-form{display:grid;grid-template-columns:repeat(4,minmax(0,1fr)) auto;gap:10px;align-items:end}
.dvp-fl-f{display:flex;flex-direction:column;gap:4px;font-size:12px;color:var(--dvp-muted);font-weight:700;min-width:0}
.dvp-fl-f input,.dvp-fl-f select{width:100%;box-sizing:border-box;height:40px;border:1px solid var(--dvp-line);border-radius:9px;padding:0 11px;font-family:inherit;font-size:13px;background:#fff;color:var(--dvp-text)}
.dvp-fl-f input.dvp-fl-date{text-align:center;font-weight:700;letter-spacing:.5px;cursor:pointer}
.dvp-fl-f input:focus,.dvp-fl-f select:focus{outline:2px solid rgba(23,161,109,.35);border-color:var(--dvp-green)}
.dvp-fl-act{display:flex;gap:8px}
.dvp-fl-act .dvp-btn{height:40px;display:inline-flex;align-items:center;justify-content:center;white-space:nowrap}
.dvp-fl-chips{display:flex;flex-wrap:wrap;gap:7px;align-items:center;margin-top:13px;font-size:12px;color:var(--dvp-muted)}
.dvp-fl-chip{border:1px solid var(--dvp-line);background:var(--dvp-bg);color:var(--dvp-navy);border-radius:20px;padding:3px 12px;text-decoration:none;font-weight:700;font-size:12px;transition:.12s}
.dvp-fl-chip:hover,.dvp-fl-chip.on{background:var(--dvp-green);border-color:var(--dvp-green);color:#fff}
.dvp-fl-period{font-size:12.5px;color:var(--dvp-muted);margin:2px 2px 10px}
.dvp-fl-period b{color:var(--dvp-navy)}
.dvp-fl-kpis{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:10px;margin-bottom:16px}
.dvp-fl-kpi{background:#fff;border:1px solid var(--dvp-line);border-radius:12px;padding:13px 14px;display:flex;flex-direction:column;gap:3px;border-top:3px solid var(--dvp-line);min-width:0}
.dvp-fl-kpi .l{font-size:11.5px;color:var(--dvp-muted);font-weight:700}
.dvp-fl-kpi strong{font-size:15px;font-weight:800;color:var(--dvp-navy);overflow-wrap:anywhere}
.dvp-fl-kpi em{font-style:normal;font-size:11px;color:var(--dvp-muted)}
.dvp-fl-kpi.cr{border-top-color:#17a16d}.dvp-fl-kpi.cr strong{color:#12875c}
.dvp-fl-kpi.db{border-top-color:#d64545}.dvp-fl-kpi.db strong{color:#c0392b}
.dvp-fl-kpi.nv{border-top-color:var(--dvp-navy)}
.dvp-fl-kpi .woocommerce-Price-currencySymbol{font-size:.72em;font-weight:600;margin-inline-start:3px}
.dvp-fl-split{display:grid;grid-template-columns:1fr 1fr;gap:14px;margin-bottom:16px}
.dvp-fl-split .dvp-card{margin:0}
.dvp-fl-crow{margin-top:12px}
.dvp-fl-crow .top{display:flex;justify-content:space-between;gap:10px;font-size:13px;color:var(--dvp-text);font-weight:700}
.dvp-fl-crow .top small{color:var(--dvp-muted);font-weight:600}
.dvp-fl-crow .a{white-space:nowrap}
.dvp-fl-crow .bar{height:7px;border-radius:6px;background:var(--dvp-bg);margin:6px 0 3px;overflow:hidden}
.dvp-fl-crow .bar i{display:block;height:100%;border-radius:6px;background:#17a16d}
.dvp-fl-cat.db .bar i{background:#d64545}
.dvp-fl-crow .pc{font-size:11px;color:var(--dvp-muted)}
.dvp-fl-thead{display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:10px}
.dvp-fl-thead h3{margin:0}
.dvp-fl-xl{display:inline-flex!important;align-items:center;gap:7px}
.dvp-fl-table td.am{font-weight:800;white-space:nowrap}
.dvp-fl-table td.am.cr{color:#12875c}.dvp-fl-table td.am.db{color:#c0392b}
.dvp-fl-table td.dsc{min-width:240px;line-height:1.8;font-size:12.5px}
.dvp-fl-tag{display:inline-block;background:var(--dvp-bg);border:1px solid var(--dvp-line);border-radius:7px;padding:1px 9px;font-size:11.5px;font-weight:700;color:var(--dvp-navy);white-space:nowrap}
.dvp-fl-pager{display:flex;align-items:center;justify-content:center;gap:12px;margin:14px 0 4px;font-size:12.5px;color:var(--dvp-muted)}
.dvp-fl-dp{box-sizing:border-box;position:absolute;z-index:99999;background:#fff;border:1px solid var(--dvp-line,#e6e8ef);border-radius:12px;box-shadow:0 14px 36px rgba(20,24,40,.18);padding:10px;width:268px;font-family:"Vazirmatn","IRANSans",Tahoma,sans-serif;direction:rtl}
.dvp-fl-dp .h{display:flex;align-items:center;justify-content:space-between;gap:6px;margin-bottom:6px}
.dvp-fl-dp .h b{font-size:13px;color:#242536}
.dvp-fl-dp button{border:0;background:#f3f5f9;color:#242536;border-radius:8px;width:30px;height:28px;cursor:pointer;font-size:15px;font-family:inherit}
.dvp-fl-dp button:hover{background:#17a16d;color:#fff}
.dvp-fl-dp .g{display:grid;grid-template-columns:repeat(7,1fr);gap:2px;text-align:center}
.dvp-fl-dp .g span{font-size:10.5px;color:#8a8d9d;padding:3px 0}
.dvp-fl-dp .g button{width:100%;height:30px;font-size:12.5px;background:transparent}
.dvp-fl-dp .g button.t{outline:1px solid #17a16d}
.dvp-fl-dp .g button.s{background:#17a16d;color:#fff}
@media(max-width:1000px){.dvp-fl-kpis{grid-template-columns:repeat(3,minmax(0,1fr))}.dvp-fl-form{grid-template-columns:repeat(2,minmax(0,1fr))}.dvp-fl-act{grid-column:1/-1}.dvp-fl-act .dvp-btn{flex:1}}
@media(max-width:720px){
.dvp-fl-kpis{grid-template-columns:repeat(2,minmax(0,1fr))}.dvp-fl-kpi.nv{grid-column:1/-1}
.dvp-fl-split{grid-template-columns:1fr}
.dvp-fl-xl{width:100%;justify-content:center}
.dvp-fl-table{min-width:0!important}.dvp-fl-table thead{display:none}
.dvp-fl-table,.dvp-fl-table tbody,.dvp-fl-table tr,.dvp-fl-table td{display:block;width:100%;box-sizing:border-box}
.dvp-fl-table tr{border:1px solid var(--dvp-line);border-radius:12px;padding:6px 12px;margin-bottom:10px;background:#fff}
.dvp-fl-table td{border:0!important;display:flex;justify-content:space-between;gap:12px;padding:6px 0!important;font-size:12.5px;text-align:left}
.dvp-fl-table td:before{content:attr(data-l);color:var(--dvp-muted);font-weight:700;font-size:11.5px;flex-shrink:0}
.dvp-fl-table td.dsc{min-width:0;text-align:right;display:block}
.dvp-fl-table td.dsc:before{display:block;margin-bottom:2px}
}
@media(max-width:420px){.dvp-fl-form{grid-template-columns:1fr}.dvp-fl-kpis{grid-template-columns:1fr}}
/* دارک‌مود (هماهنگ با تم پنل) */
html.dvp-dark-mode .dvp-fl-kpi,html.dvp-dark-mode .dvp-fl-table tr{background:#1b212b;border-color:#262c38}
html.dvp-dark-mode .dvp-fl-kpi{border-top-color:#262c38}
html.dvp-dark-mode .dvp-fl-kpi.cr{border-top-color:#2fce96}html.dvp-dark-mode .dvp-fl-kpi.db{border-top-color:#ef6b6b}
html.dvp-dark-mode .dvp-fl-kpi.nv{border-top-color:#8d95a6}
html.dvp-dark-mode .dvp-fl-kpi strong,html.dvp-dark-mode .dvp-fl h3,html.dvp-dark-mode .dvp-fl-period b{color:#eef1f6}
html.dvp-dark-mode .dvp-fl-kpi.cr strong,html.dvp-dark-mode .dvp-fl-table td.am.cr{color:#2fce96}
html.dvp-dark-mode .dvp-fl-kpi.db strong,html.dvp-dark-mode .dvp-fl-table td.am.db{color:#ef6b6b}
html.dvp-dark-mode .dvp-fl-f input,html.dvp-dark-mode .dvp-fl-f select{background:#1b212b;border-color:#262c38;color:#e7e9ee}
html.dvp-dark-mode .dvp-fl-chip{background:#232a35;border-color:#262c38;color:#c7ccd8}
html.dvp-dark-mode .dvp-fl-chip:hover,html.dvp-dark-mode .dvp-fl-chip.on{background:#17a16d;color:#fff;border-color:#17a16d}
html.dvp-dark-mode .dvp-fl-crow .top,html.dvp-dark-mode .dvp-fl-table td{color:#e7e9ee}
html.dvp-dark-mode .dvp-fl-crow .bar{background:#232a35}
html.dvp-dark-mode .dvp-fl-cat.db .bar i{background:#ef6b6b}
html.dvp-dark-mode .dvp-fl-tag{background:#232a35;border-color:#262c38;color:#c7ccd8}
html.dvp-dark-mode .dvp-fl-err{background:#2a1a1c;border-color:#5a2a2e;color:#f0a5a5}
html.dvp-dark-mode .dvp-fl-dp{background:#1b212b;border-color:#262c38}
html.dvp-dark-mode .dvp-fl-dp .h b{color:#eef1f6}
html.dvp-dark-mode .dvp-fl-dp button{background:#232a35;color:#e7e9ee}
html.dvp-dark-mode .dvp-fl-dp .g button{background:transparent}
html.dvp-dark-mode .dvp-fl-dp .g button:hover{background:#17a16d}
html.dvp-dark-mode .dvp-fl-dp .g button.s{background:#17a16d}
html.dvp-dark-mode .dvp-fl .dvp-table th{background:#232a35;color:#c7ccd8;border-color:#262c38}
html.dvp-dark-mode .dvp-fl .dvp-table td{border-color:#262c38}
html.dvp-dark-mode .dvp-fl-kpi .woocommerce-Price-amount,html.dvp-dark-mode .dvp-fl-crow .woocommerce-Price-amount{color:inherit}
</style>
<script>
(function(){
var P=['۰','۱','۲','۳','۴','۵','۶','۷','۸','۹'],E={'۰':0,'۱':1,'۲':2,'۳':3,'۴':4,'۵':5,'۶':6,'۷':7,'۸':8,'۹':9,'٠':0,'١':1,'٢':2,'٣':3,'٤':4,'٥':5,'٦':6,'٧':7,'٨':8,'٩':9};
function fa(s){return String(s).replace(/\d/g,function(d){return P[d]})}
function en(s){return String(s).replace(/[۰-۹٠-٩]/g,function(d){return E[d]})}
function dv(a,b){return ~~(a/b)}
function g2j(gy,gm,gd){var m=[0,31,59,90,120,151,181,212,243,273,304,334],y2=gm>2?gy+1:gy,d=355666+365*gy+dv(y2+3,4)-dv(y2+99,100)+dv(y2+399,400)+gd+m[gm-1],jy=-1595+33*dv(d,12053);d%=12053;jy+=4*dv(d,1461);d%=1461;if(d>365){jy+=dv(d-1,365);d=(d-1)%365}var jm,jd;if(d<186){jm=1+dv(d,31);jd=1+d%31}else{jm=7+dv(d-186,30);jd=1+(d-186)%30}return[jy,jm,jd]}
function j2g(jy,jm,jd){jy+=1595;var d=-355668+365*jy+dv(jy,33)*8+dv((jy%33)+3,4)+jd+(jm<7?(jm-1)*31:((jm-7)*30)+186),gy=400*dv(d,146097);d%=146097;if(d>36524){gy+=100*dv(--d,36524);d%=36524;if(d>=365)d++}gy+=4*dv(d,1461);d%=1461;if(d>365){gy+=dv(d-1,365);d=(d-1)%365}var gd=d+1,s=[0,31,((gy%4==0&&gy%100!=0)||gy%400==0)?29:28,31,30,31,30,31,31,30,31,30,31],gm;for(gm=0;gm<13&&gd>s[gm];gm++)gd-=s[gm];return[gy,gm,gd]}
var MN=['فروردین','اردیبهشت','خرداد','تیر','مرداد','شهریور','مهر','آبان','آذر','دی','بهمن','اسفند'];
function mlen(y,m){if(m<=6)return 31;if(m<=11)return 30;var g=j2g(y,12,30),j=g2j(g[0],g[1],g[2]);return(j[0]==y&&j[1]==12&&j[2]==30)?30:29}
var dp=null;
function close(){if(dp){dp.remove();dp=null}}
function open(inp){
 close();
 var t=new Date(),td=g2j(t.getFullYear(),t.getMonth()+1,t.getDate()),m=/^(\d{4})\/(\d{1,2})\/(\d{1,2})$/.exec(en(inp.value).trim()),sel=m?[+m[1],+m[2],+m[3]]:null,cur=sel?[sel[0],sel[1]]:[td[0],td[1]];
 dp=document.createElement('div');dp.className='dvp-fl-dp';
 function draw(){
  var g=j2g(cur[0],cur[1],1),w=(new Date(g[0],g[1]-1,g[2]).getDay()+1)%7,n=mlen(cur[0],cur[1]),h='<div class="h"><button type="button" data-a="py">«</button><button type="button" data-a="pm">‹</button><b>'+MN[cur[1]-1]+' '+fa(cur[0])+'</b><button type="button" data-a="nm">›</button><button type="button" data-a="ny">»</button></div><div class="g">';
  ['ش','ی','د','س','چ','پ','ج'].forEach(function(x){h+='<span>'+x+'</span>'});
  for(var i=0;i<w;i++)h+='<span></span>';
  for(var d=1;d<=n;d++){var c='';if(td[0]==cur[0]&&td[1]==cur[1]&&td[2]==d)c+=' t';if(sel&&sel[0]==cur[0]&&sel[1]==cur[1]&&sel[2]==d)c+=' s';h+='<button type="button" class="'+c+'" data-d="'+d+'">'+fa(d)+'</button>'}
  dp.innerHTML=h+'</div>';
 }
 draw();
 dp.addEventListener('click',function(e){
  e.stopPropagation();var b=e.target.closest('button');if(!b)return;e.preventDefault();
  var a=b.getAttribute('data-a'),d=b.getAttribute('data-d');
  if(a=='pm'){cur[1]--;if(cur[1]<1){cur[1]=12;cur[0]--}draw()}
  else if(a=='nm'){cur[1]++;if(cur[1]>12){cur[1]=1;cur[0]++}draw()}
  else if(a=='py'){cur[0]--;draw()}else if(a=='ny'){cur[0]++;draw()}
  else if(d){inp.value=fa(cur[0]+'/'+('0'+cur[1]).slice(-2)+'/'+('0'+d).slice(-2));close()}
 });
 document.body.appendChild(dp);
 var r=inp.getBoundingClientRect(),x=r.left+window.pageXOffset,y=r.bottom+window.pageYOffset+6;
 if(x+268>document.documentElement.clientWidth)x=Math.max(8,document.documentElement.clientWidth-276);
 dp.style.left=x+'px';dp.style.top=y+'px';
}
document.addEventListener('focusin',function(e){if(e.target.classList&&e.target.classList.contains('dvp-fl-date'))open(e.target)});
document.addEventListener('click',function(e){if(dp&&!dp.contains(e.target)&&!(e.target.classList&&e.target.classList.contains('dvp-fl-date')))close()});
document.addEventListener('keydown',function(e){if(e.key=='Escape')close()});
document.addEventListener('input',function(e){var t=e.target;if(t.classList&&t.classList.contains('dvp-fl-date')){var v=en(t.value).replace(/[^0-9\/]/g,'');if(/^\d{4}$/.test(v)||/^\d{4}\/\d{2}$/.test(v))v+='/';t.value=fa(v)}});
})();
</script>
		<?php
	}
}
