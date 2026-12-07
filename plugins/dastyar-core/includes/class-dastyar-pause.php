<?php
/**
 * Dastyar_Pause — «حالت توقف موقت» مرکز (v1.14.0)
 *
 * سناریو: اگر روزی فعالیت دستیار شاپ موقتاً متوقف شود، سایت فروشنده‌ها نباید آسیب ببینند:
 *  ۱) اعلان زودهنگام: با ذخیره تنظیمات، همه کانکتورها (از طریق پینگ) تاریخ توقف + پیام را می‌گیرند و بنر نشان می‌دهند.
 *  ۲) توقف: از لحظه توقف، سفارش «جدید» پذیرفته نمی‌شود (سفارش‌هایی که پیش از لحظه توقف روی سایت فروشنده ثبت شده‌اند
 *     همچنان پذیرفته می‌شوند تا تحویل کامل ادامه یابد)؛ کانکتور محصولات دستیار را خودکار «ناموجود» می‌کند.
 *  ۳) بازگشت: با رسیدن زمان شروع مجدد (یا خاموش‌کردن توقف)، کانکتورها خودکار قیمت/موجودی را بازسازی می‌کنند.
 *
 * وضعیت‌ها: active (عادی) | notice (اعلان شده، هنوز زمان توقف نرسیده) | paused (متوقف)
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Dastyar_Pause {

	const OPT = 'dastyar_pause';

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'menu' ), 30 );
		add_action( 'admin_post_dastyar_save_pause', array( $this, 'save' ) );
		add_action( 'admin_notices', array( $this, 'notice' ) );
		// سفارش فروشنده‌ای که از پنل مرکز (تسویه مرکز) ثبت می‌شود هم در زمان توقف بسته است
		add_action( 'woocommerce_checkout_process', array( $this, 'block_checkout' ) );
	}

	/* ---------------------------------------------------------------- داده */

	public static function config() {
		$c = get_option( self::OPT, array() );
		return wp_parse_args( is_array( $c ) ? $c : array(), array(
			'enabled'   => 0,
			'pause_at'  => 0, // ts — ۰ = همین الان
			'resume_at' => 0, // ts — ۰ = تا خاموش‌کردن دستی
			'message'   => '',
		) );
	}

	/** active | notice | paused */
	public static function state( $now = null ) {
		$c   = self::config();
		$now = null === $now ? time() : (int) $now;
		if ( ! $c['enabled'] ) {
			return 'active';
		}
		if ( (int) $c['resume_at'] && $now >= (int) $c['resume_at'] ) {
			return 'active';
		}
		if ( (int) $c['pause_at'] && $now < (int) $c['pause_at'] ) {
			return 'notice';
		}
		return 'paused';
	}

	/** داده‌ای که همراه پینگ به کانکتورها می‌رود */
	public static function payload() {
		$c = self::config();
		$s = self::state();
		return array(
			'state'        => $s,
			'pause_at'     => 'active' === $s ? 0 : (int) $c['pause_at'],
			'resume_at'    => 'active' === $s ? 0 : (int) $c['resume_at'],
			'pause_label'  => ( 'active' !== $s && (int) $c['pause_at'] ) ? Dastyar_Jalali::dt( (int) $c['pause_at'] ) : '',
			'resume_label' => ( 'active' !== $s && (int) $c['resume_at'] ) ? Dastyar_Jalali::dt( (int) $c['resume_at'] ) : '',
			'message'      => 'active' === $s ? '' : (string) $c['message'],
			'now'          => time(),
		);
	}

	/**
	 * محافظ پذیرش سفارش: در حالت توقف، سفارشی که «پیش از لحظه توقف» روی سایت فروشنده ثبت شده بپذیر؛ بقیه رد.
	 * @return WP_Error|null
	 */
	public static function guard_order( array $data ) {
		if ( 'paused' !== self::state() ) {
			return null;
		}
		$c          = self::config();
		$order_date = (int) ( $data['order_date'] ?? 0 );
		$pause_at   = (int) $c['pause_at'];
		if ( $order_date && $pause_at && $order_date < $pause_at ) {
			return null; // سفارش قبل از توقف ثبت شده؛ تحویل ادامه دارد
		}
		$msg = 'فعالیت دستیار شاپ موقتاً متوقف است و سفارش جدید پذیرفته نمی‌شود.';
		if ( (int) $c['resume_at'] ) {
			$msg .= ' شروع مجدد: ' . Dastyar_Jalali::dt( (int) $c['resume_at'] );
		}
		return new WP_Error( 'dastyar_paused', $msg, array( 'status' => 503 ) );
	}

	public function block_checkout() {
		if ( 'paused' !== self::state() || ! is_user_logged_in() ) {
			return;
		}
		if ( Dastyar::instance()->vendors->is_vendor( get_current_user_id() ) ) {
			wc_add_notice( 'فعالیت دستیار شاپ موقتاً متوقف است و ثبت سفارش جدید ممکن نیست.', 'error' );
		}
	}

	/* ---------------------------------------------------------------- مدیریت */

	public function menu() {
		add_submenu_page( 'dastyar', 'توقف موقت', '⏸ توقف موقت', 'manage_woocommerce', 'dastyar-pause', array( $this, 'page' ) );
	}

	/** «۱۴۰۵/۰۸/۱۵» + «۱۴:۳۰» → ts؛ نامعتبر/خالی → 0 */
	protected static function parse( $date, $time ) {
		$date = trim( strtr( (string) $date, array(
			'۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
			'٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
		) ) );
		if ( ! preg_match( '#^(\d{4})[/\-.](\d{1,2})[/\-.](\d{1,2})$#', $date, $m ) ) {
			return 0;
		}
		list( $gy, $gm, $gd ) = self::j2g( (int) $m[1], (int) $m[2], (int) $m[3] );
		$hh = 0;
		$mm = 0;
		if ( preg_match( '#^(\d{1,2}):(\d{2})$#', trim( (string) $time ), $t ) ) {
			$hh = min( 23, (int) $t[1] );
			$mm = min( 59, (int) $t[2] );
		}
		$tz = wp_timezone();
		$dt = new DateTime( sprintf( '%04d-%02d-%02d %02d:%02d:00', $gy, $gm, $gd, $hh, $mm ), $tz );
		return (int) $dt->getTimestamp();
	}

	/** جلالی → میلادی (همان الگوریتم jdf) */
	public static function j2g( $jy, $jm, $jd ) {
		$jy  += 1595;
		$days = -355668 + ( 365 * $jy ) + ( (int) ( $jy / 33 ) * 8 ) + (int) ( ( ( $jy % 33 ) + 3 ) / 4 ) + $jd + ( $jm < 7 ? ( $jm - 1 ) * 31 : ( ( $jm - 7 ) * 30 ) + 186 );
		$gy   = 400 * (int) ( $days / 146097 );
		$days %= 146097;
		if ( $days > 36524 ) {
			$gy += 100 * (int) ( --$days / 36524 );
			$days %= 36524;
			if ( $days >= 365 ) {
				$days++;
			}
		}
		$gy += 4 * (int) ( $days / 1461 );
		$days %= 1461;
		if ( $days > 365 ) {
			$gy  += (int) ( ( $days - 1 ) / 365 );
			$days = ( $days - 1 ) % 365;
		}
		$gd    = $days + 1;
		$sal_a = array( 0, 31, ( ( $gy % 4 === 0 && $gy % 100 !== 0 ) || $gy % 400 === 0 ) ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31 );
		$gm    = 0;
		for ( $i = 1; $i <= 12 && $gd > $sal_a[ $i ]; $i++ ) {
			$gd -= $sal_a[ $i ];
			$gm  = $i;
		}
		return array( $gy, $gm + 1, (int) $gd );
	}

	public function save() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'دسترسی غیرمجاز' );
		}
		check_admin_referer( 'dastyar_save_pause' );
		$enabled  = ! empty( $_POST['enabled'] ) ? 1 : 0;
		$pause_at = self::parse( wp_unslash( $_POST['pause_date'] ?? '' ), wp_unslash( $_POST['pause_time'] ?? '' ) );
		$res_at   = self::parse( wp_unslash( $_POST['resume_date'] ?? '' ), wp_unslash( $_POST['resume_time'] ?? '' ) );
		$err      = '';
		if ( $enabled && $pause_at && $res_at && $res_at <= $pause_at ) {
			$err      = 'زمان شروع مجدد باید بعد از زمان توقف باشد؛ تنظیمات ذخیره نشد.';
			$enabled  = null;
		}
		if ( null !== $enabled ) {
			update_option( self::OPT, array(
				'enabled'   => $enabled,
				'pause_at'  => $pause_at,
				'resume_at' => $res_at,
				'message'   => sanitize_textarea_field( wp_unslash( $_POST['message'] ?? '' ) ),
			), false );
			if ( class_exists( 'Dastyar' ) ) {
				do_action( 'dastyar_pause_changed', self::payload() );
			}
		}
		wp_safe_redirect( add_query_arg( array( 'page' => 'dastyar-pause', $err ? 'dp_err' : 'dp_saved' => $err ? rawurlencode( $err ) : 1 ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public function page() {
		$c   = self::config();
		$st  = self::state();
		$lbl = array( 'active' => 'فعال (عادی)', 'notice' => 'اعلان‌شده — هنوز زمان توقف نرسیده', 'paused' => 'متوقف' );
		$fmt = function ( $ts, $f ) {
			if ( ! $ts ) {
				return '';
			}
			$tz = wp_timezone();
			$d  = new DateTime( '@' . (int) $ts );
			$d->setTimezone( $tz );
			if ( 'date' === $f ) {
				list( $jy, $jm, $jd ) = Dastyar_Jalali::g2j( (int) $d->format( 'Y' ), (int) $d->format( 'n' ), (int) $d->format( 'j' ) );
				return sprintf( '%04d/%02d/%02d', $jy, $jm, $jd );
			}
			return $d->format( 'H:i' );
		};
		echo '<div class="wrap" style="max-width:820px"><h1>⏸ توقف موقت دستیار شاپ</h1>';
		if ( ! empty( $_GET['dp_saved'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>✔ ذخیره شد؛ کانکتورها ظرف چند دقیقه (با پینگ بعدی) مطلع می‌شوند.</p></div>';
		}
		if ( ! empty( $_GET['dp_err'] ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html( rawurldecode( (string) $_GET['dp_err'] ) ) . '</p></div>';
		}
		echo '<p>اگر روزی لازم شد فعالیت دستیار شاپ موقتاً متوقف شود، از اینجا برنامه‌ریزی کنید تا سایت فروشنده‌ها آسیب نبینند:</p><ol style="line-height:2">';
		echo '<li><b>اعلان:</b> به‌محض ذخیره، بنر هشدار با تاریخ و پیام شما در پیشخوان همه فروشنده‌ها نمایش داده می‌شود (پیشنهاد: ۷ تا ۱۴ روز قبل از توقف).</li>';
		echo '<li><b>توقف:</b> از زمان توقف، سفارش جدید پذیرفته نمی‌شود (سفارش‌های ثبت‌شده پیش از آن تا تحویل ادامه دارند) و محصولات دستیار روی سایت فروشنده‌ها خودکار «ناموجود» می‌شوند — هیچ محصولی حذف نمی‌شود.</li>';
		echo '<li><b>بازگشت:</b> با رسیدن زمان شروع مجدد (یا خاموش‌کردن توقف)، قیمت و موجودی سایت فروشنده‌ها خودکار بازسازی می‌شود.</li></ol>';
		printf( '<p><b>وضعیت فعلی:</b> %s</p>', esc_html( $lbl[ $st ] ) );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'dastyar_save_pause' );
		echo '<input type="hidden" name="action" value="dastyar_save_pause"><table class="form-table">';
		printf( '<tr><th>فعال‌سازی برنامه توقف</th><td><label><input type="checkbox" name="enabled" value="1" %s> برنامه توقف موقت فعال باشد (برای لغو کامل، تیک را بردارید)</label></td></tr>', checked( ! empty( $c['enabled'] ), true, false ) );
		printf( '<tr><th>زمان توقف (شمسی)</th><td><input type="text" name="pause_date" value="%s" placeholder="۱۴۰۵/۰۸/۱۵" style="direction:ltr;width:130px"> <input type="time" name="pause_time" value="%s"> <span class="description">خالی = همین الان</span></td></tr>', esc_attr( $fmt( $c['pause_at'], 'date' ) ), esc_attr( $fmt( $c['pause_at'], 'time' ) ) );
		printf( '<tr><th>زمان شروع مجدد (شمسی)</th><td><input type="text" name="resume_date" value="%s" placeholder="۱۴۰۵/۰۹/۰۱" style="direction:ltr;width:130px"> <input type="time" name="resume_time" value="%s"> <span class="description">خالی = تا زمانی که توقف را دستی خاموش کنید</span></td></tr>', esc_attr( $fmt( $c['resume_at'], 'date' ) ), esc_attr( $fmt( $c['resume_at'], 'time' ) ) );
		printf( '<tr><th>پیام برای فروشنده‌ها</th><td><textarea name="message" rows="4" class="large-text" placeholder="مثلاً: به‌دلیل بازسازی انبار، فعالیت دستیار شاپ از تاریخ … تا … متوقف است. محصولات شما حذف نمی‌شوند و بعد از شروع مجدد خودکار به‌روز می‌شوند.">%s</textarea></td></tr>', esc_textarea( $c['message'] ) );
		echo '</table><p><button class="button button-primary">ذخیره و اطلاع‌رسانی به فروشنده‌ها</button></p></form></div>';
	}

	/** هشدار در پیشخوان مرکز تا مدیر فراموش نکند توقف فعال است */
	public function notice() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$st = self::state();
		if ( 'active' === $st ) {
			return;
		}
		printf(
			'<div class="notice notice-info"><p><b>⏸ %s</b> — <a href="%s">مدیریت توقف موقت</a></p></div>',
			'paused' === $st ? 'دستیار شاپ در حالت توقف موقت است؛ سفارش جدید پذیرفته نمی‌شود.' : 'توقف موقت برنامه‌ریزی شده است و فروشنده‌ها مطلع‌اند.',
			esc_url( admin_url( 'admin.php?page=dastyar-pause' ) )
		);
	}
}
