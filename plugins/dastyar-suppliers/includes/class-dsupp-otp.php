<?php
/**
 * ورود تامین‌کننده با کد پیامکی (OTP) — v3.4.0
 * همان الگوی ورود فروشنده: سرویس و الگوی «کد ورود» از پیامک هسته (Dastyar_Sms) می‌آید.
 *
 * روش‌های ورود (گزینهٔ dsupp_login_mode):
 *  - password_only : فقط نام کاربری و گذرواژه
 *  - both          : هر دو روش (تب «گذرواژه» و تب «کد پیامکی») — پیش‌فرض
 *  - otp_only      : فقط کد پیامکی
 *  - password_otp  : گذرواژه + تأیید دومرحله‌ای با پیامک
 * اگر پیامک آماده نباشد (سرویس خاموش یا الگوی OTP تعریف‌نشده) همیشه فقط گذرواژه فعال است تا قفل نشوید.
 *
 * @package Dastyar_Suppliers
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class DSupp_OTP {

	const OPT_MODE = 'dsupp_login_mode';
	const CK       = 'dsupp_otpm';   // کوکی کوتاه‌عمر: موبایلی که کدش فرستاده شده (برای نمایش مرحلهٔ ۲)
	const TTL      = 120;            // اعتبار کد (ثانیه)
	const RESEND   = 60;             // فاصلهٔ ارسال مجدد
	const IP_MAX   = 12;             // حداکثر درخواست کد از یک IP در ساعت

	public static function modes() {
		return array(
			'both'          => 'هر دو: گذرواژه یا کد پیامکی (پیشنهادی)',
			'password_only' => 'فقط نام کاربری و گذرواژه',
			'otp_only'      => 'فقط کد پیامکی',
			'password_otp'  => 'گذرواژه + تأیید پیامکی (دومرحله‌ای)',
		);
	}

	public static function mode() {
		$m = (string) get_option( self::OPT_MODE, 'both' );
		return isset( self::modes()[ $m ] ) ? $m : 'both';
	}

	/** سرویس پیامک و الگوی «کد ورود» آماده است؟ */
	public static function available() {
		return class_exists( 'Dastyar_Sms' ) && Dastyar_Sms::ready() && '' !== trim( (string) Dastyar_Sms::get( 'pattern_otp', '' ) );
	}

	/** ورود با گذرواژه مجاز است؟ */
	public static function pw_on() {
		return ! ( 'otp_only' === self::mode() && self::available() );
	}

	/** ورود مستقل با کد پیامکی مجاز است؟ */
	public static function otp_on() {
		return in_array( self::mode(), array( 'both', 'otp_only' ), true ) && self::available();
	}

	/** بعد از گذرواژه، تأیید پیامکی لازم است؟ */
	public static function tfa_on() {
		return 'password_otp' === self::mode() && self::available();
	}

	/* ------------------------------------------------------------------
	 * یافتن حساب با موبایل
	 * ---------------------------------------------------------------- */

	public static function norm( $raw ) {
		return class_exists( 'Dastyar_Sms' ) ? Dastyar_Sms::normalize_local( (string) $raw ) : DSupp_Signup::norm_mobile( $raw );
	}

	public static function valid( $m ) {
		return 11 === strlen( $m ) && '09' === substr( $m, 0, 2 );
	}

	/**
	 * @return array [uid, tid] — تامین‌کنندهٔ فعال: tid>0 (uid ممکن است ۰ باشد)؛ متقاضی: uid>0 و tid=0؛ هیچ‌کدام: [0,0]
	 */
	public static function find( $mobile ) {
		$mobile = self::norm( $mobile );
		if ( ! self::valid( $mobile ) ) { return array( 0, 0 ); }

		// ۱) کاربرانی که در ثبت‌نام همین موبایل را داده‌اند (تأییدشده یا متقاضی)
		$ids = get_users( array( 'meta_key' => DSupp_Signup::UM_MOBILE, 'meta_value' => $mobile, 'fields' => 'ids', 'number' => 5 ) ); // phpcs:ignore
		foreach ( (array) $ids as $uid ) {
			$u = get_userdata( (int) $uid );
			if ( ! $u ) { continue; }
			if ( DSupp_Panel::user_is_supplier( $u ) || self::heal( $u ) ) {
				$tid = DSupp_Panel::tid_by_user_id( (int) $uid );
				if ( $tid ) { return array( (int) $uid, $tid ); }
			}
			if ( DSupp_Signup::user_is_applicant( $u ) ) { return array( (int) $uid, 0 ); }
		}
		// ۲) موبایل ثبت‌شده روی خود تامین‌کننده (افزودهٔ دستی مرکز)
		foreach ( DSupp::suppliers() as $t ) {
			$tid = isset( $t->term_id ) ? (int) $t->term_id : 0;
			if ( $tid && self::norm( DSupp::supplier_phone( $tid ) ) === $mobile ) {
				return array( DSupp_Panel::linked_uid( $tid ), $tid );
			}
		}
		return array( 0, 0 );
	}

	/** موبایل یک حساب (برای تأیید دومرحله‌ای) */
	public static function mobile_of( $uid, $tid ) {
		if ( $uid ) {
			$m = (string) get_user_meta( (int) $uid, DSupp_Signup::UM_MOBILE, true );
			if ( '' !== $m ) { return self::norm( $m ); }
		}
		return $tid ? self::norm( DSupp::supplier_phone( (int) $tid ) ) : '';
	}

	/**
	 * خودترمیمی: متقاضیِ تأییدشده که نقش/پیوندش (به هر دلیل) کامل اعمال نشده، درست می‌شود.
	 * @return bool آیا کاربر اکنون یک تامین‌کنندهٔ پیوندشده است
	 */
	public static function heal( $u ) {
		if ( ! $u ) { return false; }
		$app = DSupp_Signup::get_app( (int) $u->ID );
		if ( ! $app || 'approved' !== ( $app['status'] ?? '' ) || empty( $app['tid'] ) ) { return false; }
		$tid = (int) $app['tid'];
		if ( ! term_exists( $tid, DSUPP_TAX ) ) { return false; }
		if ( ! DSupp_Panel::user_is_supplier( $u ) ) { $u->set_role( DSupp_Panel::ROLE ); }
		if ( DSupp_Panel::tid_by_user_id( (int) $u->ID ) !== $tid ) { DSupp_Panel::write_link( (int) $u->ID, $tid ); }
		return true;
	}

	/* ------------------------------------------------------------------
	 * کد
	 * ---------------------------------------------------------------- */

	protected static function key( $mobile ) {
		return 'dsupp_otp_' . md5( $mobile );
	}

	protected static function ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : ''; // phpcs:ignore
		return preg_replace( '/[^0-9a-fA-F:.]/', '', $ip );
	}

	/** موبایلی که کدش ارسال شده و هنوز معتبر است ('' = هیچ) */
	public static function pending_mobile() {
		$m = isset( $_COOKIE[ self::CK ] ) ? self::norm( wp_unslash( $_COOKIE[ self::CK ] ) ) : ''; // phpcs:ignore
		if ( ! self::valid( $m ) ) { return ''; }
		return get_transient( self::key( $m ) ) ? $m : '';
	}

	/** ثانیه‌های باقی‌ماندهٔ اعتبار کدِ در انتظار (۰ = کدی نیست/منقضی شده) */
	public static function pending_left() {
		$m = self::pending_mobile();
		if ( '' === $m ) { return 0; }
		$d = get_transient( self::key( $m ) );
		$e = is_array( $d ) ? (int) ( $d['exp'] ?? 0 ) : 0;
		return $e ? max( 0, $e - time() ) : 0;
	}

	/** ثانیه‌شمار معکوس تا انقضای کد؛ $lead = متن قبل از عدد. اسکریپت فقط یک‌بار چاپ می‌شود */
	public static function countdown_html( $left, $class = '' ) {
		static $js = false;
		$left = (int) $left;
		if ( $left <= 0 ) { return ''; }
		$h = '<span class="dsup-cdw ' . esc_attr( $class ) . '" data-left="' . $left . '"><b class="dsup-cd" dir="ltr" style="display:inline-block;min-width:48px;text-align:center;margin:0 5px;padding:1px 10px;border-radius:999px;background:#146c4b;color:#fff;font-weight:800;font-variant-numeric:tabular-nums">--:--</b><em style="font-style:normal;font-size:12px;opacity:.85">تا انقضای کد</em></span>';
		if ( ! $js ) {
			$js = true;
			$h .= '<script>(function(){var fa=function(n){return String(n).replace(/\\d/g,function(d){return"۰۱۲۳۴۵۶۷۸۹"[d]})};function run(){document.querySelectorAll(".dsup-cdw").forEach(function(w){if(w.__cd)return;w.__cd=1;var end=Date.now()+(parseInt(w.getAttribute("data-left"),10)||0)*1000,t=w.querySelector(".dsup-cd");function tick(){var s=Math.max(0,Math.round((end-Date.now())/1000));t.textContent=fa(("0"+Math.floor(s/60)).slice(-2)+":"+("0"+s%60).slice(-2));if(s<=30)t.style.background="#c2410c";if(s<=0){clearInterval(iv);var g=w.closest(".dsup-msg")||w;g.textContent="کد منقضی شد؛ دکمهٔ «شمارهٔ دیگری دارم» را بزنید و دوباره کد بگیرید.";g.style.color="#a52828";g.style.fontWeight="700"}}tick();var iv=setInterval(tick,1000)})}if(document.readyState!=="loading")run();else document.addEventListener("DOMContentLoaded",run)})();</script>';
		}
		return $h;
	}

	/**
	 * ارسال کد.
	 * @return string ok | rate | fail
	 */
	public static function send( $mobile, $uid, $tid, $via ) {
		$k  = self::key( $mobile );
		$rk = $k . '_rate';
		if ( get_transient( $rk ) ) {
			return get_transient( $k ) ? 'ok' : 'rate'; // کد قبلی هنوز معتبر است
		}
		$ipk = 'dsupp_otpip_' . md5( self::ip() );
		$cnt = (int) get_transient( $ipk );
		if ( $cnt >= self::IP_MAX ) { return 'rate'; }
		set_transient( $ipk, $cnt + 1, HOUR_IN_SECONDS );

		$code = (string) wp_rand( 10000, 99999 );
		set_transient( $k, array(
			'hash'     => wp_hash( $code . '|' . (int) $uid . '|' . (int) $tid ),
			'uid'      => (int) $uid,
			'tid'      => (int) $tid,
			'via'      => $via,
			'attempts' => 0,
			'exp'      => time() + self::TTL, // v3.8.0 — برای ثانیه‌شمار
		), self::TTL );
		set_transient( $rk, 1, self::RESEND );

		$sent = Dastyar_Sms::send_pattern( $mobile, (string) Dastyar_Sms::get( 'pattern_otp', '' ), array( 'code' => $code ), (string) Dastyar_Sms::get( 'vars_otp', 'code=%code%' ) );
		if ( true !== $sent ) {
			delete_transient( $k );
			delete_transient( $rk );
			return 'fail';
		}
		DSupp_Panel::set_cookie( self::CK, $mobile, time() + self::TTL );
		return 'ok';
	}

	/** مرحلهٔ ۱ — درخواست کد (فرم ورود با پیامک) */
	public static function handle_send( array $in ) {
		$nonce = isset( $in['_wpnonce'] ) ? sanitize_key( $in['_wpnonce'] ) : '';
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, 'dsupp_otp' ) ) { DSupp_Panel::back_front( 'bad' ); }
		if ( ! empty( $in['su_hp'] ) ) { DSupp_Panel::back_front( 'bad' ); }
		if ( ! self::otp_on() ) { DSupp_Panel::back_front( 'otp_off' ); }
		$mobile = self::norm( $in['dsupp_mobile'] ?? '' );
		if ( ! self::valid( $mobile ) ) { DSupp_Panel::back_front( 'otp_badmobile' ); }
		list( $uid, $tid ) = self::find( $mobile );
		if ( ! $uid && ! $tid ) { DSupp_Panel::back_front( 'otp_nouser' ); }
		DSupp_Panel::set_cookie( self::CK, '', time() - 3600 );
		$r = self::send( $mobile, $uid, $tid, 'otp' );
		DSupp_Panel::back_front( 'ok' === $r ? 'otp_sent' : ( 'rate' === $r ? 'otp_rate' : 'otp_fail' ) );
	}

	/** بعد از گذرواژهٔ درست: اگر ۲ مرحله‌ای فعال است کد می‌فرستد وگرنه وارد می‌کند */
	public static function after_password( $uid, $tid ) {
		if ( self::tfa_on() ) {
			$mobile = self::mobile_of( $uid, $tid );
			if ( ! self::valid( $mobile ) ) { DSupp_Panel::back_front( 'otp_nomobile' ); }
			DSupp_Panel::set_cookie( self::CK, '', time() - 3600 );
			$r = self::send( $mobile, $uid, $tid, 'tfa' );
			DSupp_Panel::back_front( 'ok' === $r ? 'otp_sent' : ( 'rate' === $r ? 'otp_rate' : 'otp_fail' ) );
		}
		self::finish( $uid, $tid );
	}

	/** ورود نهایی بر اساس نوع حساب */
	public static function finish( $uid, $tid ) {
		DSupp_Panel::set_cookie( self::CK, '', time() - 3600 );
		if ( $tid ) {
			DSupp_Panel::start_session( (int) $tid );
			DSupp_Panel::back_front( 'welcome' );
		}
		$u = $uid ? get_userdata( (int) $uid ) : false;
		if ( $u && DSupp_Signup::user_is_applicant( $u ) ) {
			DSupp_Signup::start_session( (int) $uid );
			DSupp_Panel::back_front( 'welcome' );
		}
		DSupp_Panel::back_front( 'unlink' );
	}

	/** «شمارهٔ دیگری دارم»: کد در انتظار پاک می‌شود تا فرم شماره دوباره نمایش داده شود */
	public static function handle_reset( array $in ) {
		$nonce = isset( $in['_wpnonce'] ) ? sanitize_key( $in['_wpnonce'] ) : '';
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, 'dsupp_otp' ) ) { DSupp_Panel::back_front( 'bad' ); }
		$m = isset( $_COOKIE[ self::CK ] ) ? self::norm( wp_unslash( $_COOKIE[ self::CK ] ) ) : ''; // phpcs:ignore
		if ( $m ) { delete_transient( self::key( $m ) ); }
		DSupp_Panel::set_cookie( self::CK, '', time() - 3600 );
		DSupp_Panel::back_front( 'otp_reset' );
	}

	/** مرحلهٔ ۲ — بررسی کد */
	public static function handle_verify( array $in ) {
		$nonce = isset( $in['_wpnonce'] ) ? sanitize_key( $in['_wpnonce'] ) : '';
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, 'dsupp_otp' ) ) { DSupp_Panel::back_front( 'bad' ); }
		$mobile = self::norm( $in['dsupp_mobile'] ?? '' );
		$code   = preg_replace( '/\D+/', '', DSupp::norm_num( (string) ( $in['dsupp_code'] ?? '' ) ) );
		$k      = self::key( $mobile );
		$data   = get_transient( $k );
		if ( ! is_array( $data ) || empty( $data['hash'] ) ) { DSupp_Panel::back_front( 'otp_expired' ); }
		// کدی که برای «۲ مرحله‌ای» ساخته شده فقط وقتی معتبر است که هنوز همان حالت فعال باشد، و برعکس
		$ok_mode = ( 'tfa' === ( $data['via'] ?? '' ) ) ? self::tfa_on() : self::otp_on();
		if ( ! $ok_mode ) { delete_transient( $k ); DSupp_Panel::back_front( 'otp_expired' ); }

		$attempts = (int) ( $data['attempts'] ?? 0 );
		if ( $attempts >= 5 ) { delete_transient( $k ); DSupp_Panel::back_front( 'otp_tries' ); }
		$data['attempts'] = $attempts + 1;
		set_transient( $k, $data, self::TTL );

		if ( '' === $code || ! hash_equals( (string) $data['hash'], wp_hash( $code . '|' . (int) $data['uid'] . '|' . (int) $data['tid'] ) ) ) {
			DSupp_Panel::back_front( 'otp_bad' );
		}
		delete_transient( $k );
		delete_transient( $k . '_rate' );
		self::finish( (int) $data['uid'], (int) $data['tid'] );
	}
}
