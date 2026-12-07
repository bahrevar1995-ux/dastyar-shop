<?php
/**
 * DSupp_Signup — ثبت‌نام عمومی تامین‌کننده با تأیید مرکز (v3.1.0)
 *
 * روند:
 *  ۱) متقاضی فرم عمومی را پر می‌کند (کد کوتاه [dastyar_supplier_panel] با ?dsupp_view=register یا [dastyar_supplier_register]).
 *  ۲) یک کاربر وردپرس با نقش «متقاضی تامین‌کننده» (بدون هیچ دسترسی) + درخواست در متای کاربر ساخته می‌شود؛
 *     هنوز «تامین‌کننده» (ترم) وجود ندارد، محصول نمی‌تواند ثبت کند و سفارشی نمی‌گیرد.
 *  ۳) مرکز در «درخواست‌های ثبت‌نام» بررسی می‌کند: تأیید ← ساخت تامین‌کننده + نقش تامین‌کننده + پیوند؛ یا رد با دلیل.
 *  ۴) متقاضی با همان نام کاربری/گذرواژه وارد می‌شود و وضعیت (در انتظار / ردشده + دلیل) را می‌بیند؛ ردشده می‌تواند اصلاح و دوباره ارسال کند.
 *
 * حقوقی: مشخصات هویتی (حقیقی/حقوقی، کد ملی/شناسه ملی)، پذیرش قوانین با نسخه/زمان/IP و تصمیم مرکز با دلیل و ثبت‌کننده نگه‌داری می‌شود.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class DSupp_Signup {

	const ROLE       = 'dsupp_applicant';
	const UM         = '_dsupp_app';          // متای کاربر: آرایهٔ درخواست
	const UM_MOBILE  = '_dsupp_app_mobile';   // متای کاربر: موبایل نرمال (برای یکتایی)
	const OPT_OPEN   = 'dsupp_signup_open';   // yes|no — پیش‌فرض yes (ثبت‌نام عمومی باز)
	const OPT_SMS_OK = 'dsupp_sms_app_ok';    // الگوی پیامک تأیید
	const OPT_SMS_NO = 'dsupp_sms_app_no';    // الگوی پیامک رد
	const TM_LEGAL   = '_dsupp_legal';        // متای ترم: مشخصات هویتی تأییدشده
	const SESS       = 'dsupp_asess_';
	const CAP        = 'manage_woocommerce';
	const RATE_MAX   = 5;                     // حداکثر تلاش ثبت‌نام از یک IP در ساعت

	public static $force_form = false;
	public static $err        = '';
	public static $old        = array();

	public static function boot() {
		add_action( 'init', array( __CLASS__, 'register_role' ), 1 );
		add_action( 'admin_init', array( __CLASS__, 'maybe_block_admin' ) );
		add_filter( 'show_admin_bar', array( __CLASS__, 'maybe_hide_admin_bar' ) );
		add_shortcode( 'dastyar_supplier_register', array( __CLASS__, 'shortcode' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 17 );
		add_action( 'admin_post_dsupp_app_decide', array( __CLASS__, 'handle_decide' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
	}

	/* ------------------------------------------------------------------
	 * نقش و دسترسی
	 * ---------------------------------------------------------------- */

	public static function register_role() {
		if ( ! get_role( self::ROLE ) ) {
			add_role( self::ROLE, 'متقاضی تامین‌کننده', array() );
		}
	}

	public static function user_is_applicant( $u ) {
		return $u && in_array( self::ROLE, (array) ( $u->roles ?? array() ), true );
	}

	public static function maybe_block_admin() {
		if ( ( defined( 'DOING_AJAX' ) && DOING_AJAX ) || ( defined( 'DOING_CRON' ) && DOING_CRON ) ) { return; }
		if ( ! is_user_logged_in() ) { return; }
		$u = wp_get_current_user();
		if ( self::user_is_applicant( $u ) && ! current_user_can( 'manage_options' ) ) {
			wp_safe_redirect( home_url( '/' ) );
			exit;
		}
	}

	public static function maybe_hide_admin_bar( $show ) {
		if ( is_user_logged_in() && self::user_is_applicant( wp_get_current_user() ) ) { return false; }
		return $show;
	}

	public static function is_open() {
		return 'no' !== (string) get_option( self::OPT_OPEN, 'yes' );
	}

	/* ------------------------------------------------------------------
	 * نشست متقاضی (مستقل از ورود وردپرس، مثل نشست تامین‌کننده)
	 * ---------------------------------------------------------------- */

	public static function start_session( $uid ) {
		$token = wp_generate_password( 40, false, false );
		set_transient( self::SESS . $token, (int) $uid, DSupp_Panel::SESS_TTL );
		DSupp_Panel::set_cookie( DSupp_Panel::COOKIE, $token, time() + DSupp_Panel::SESS_TTL );
	}

	public static function kill_session() {
		$token = DSupp_Panel::sess_token();
		if ( $token ) { delete_transient( self::SESS . $token ); }
	}

	/** شناسهٔ کاربر متقاضی واردشده (۰ = هیچ) — فقط اگر هنوز نقش «متقاضی» دارد */
	public static function current_uid() {
		$token = DSupp_Panel::sess_token();
		if ( '' === $token ) { return 0; }
		$uid = (int) get_transient( self::SESS . $token );
		if ( ! $uid ) { return 0; }
		$u = get_userdata( $uid );
		return ( $u && self::user_is_applicant( $u ) ) ? $uid : 0;
	}

	public static function wants_register() {
		return self::$force_form || ( isset( $_GET['dsupp_view'] ) && 'register' === sanitize_key( wp_unslash( $_GET['dsupp_view'] ) ) ); // phpcs:ignore
	}

	public static function shortcode( $atts = array() ) {
		// پیش‌فرض همیشه «ورود» است؛ فقط با start="register" صریحاً روی ثبت‌نام باز می‌شود
		self::$force_form = is_array( $atts ) && isset( $atts['start'] ) && 'register' === sanitize_key( (string) $atts['start'] );
		return DSupp_Panel::shortcode();
	}

	/* ------------------------------------------------------------------
	 * اعتبارسنجی
	 * ---------------------------------------------------------------- */

	public static function norm_mobile( $raw ) {
		$s = (string) DSupp::norm_num( (string) $raw );
		$s = preg_replace( '/\D/', '', $s );
		if ( 0 === strpos( $s, '0098' ) ) { $s = '0' . substr( $s, 4 ); }
		elseif ( 0 === strpos( $s, '98' ) && 12 === strlen( $s ) ) { $s = '0' . substr( $s, 2 ); }
		elseif ( 10 === strlen( $s ) && 0 === strpos( $s, '9' ) ) { $s = '0' . $s; }
		return $s;
	}

	public static function valid_mobile( $m ) {
		return 1 === preg_match( '/^09\d{9}$/', (string) $m );
	}

	/** کد ملی ۱۰ رقمی با رقم کنترل */
	public static function valid_national_code( $c ) {
		if ( ! preg_match( '/^\d{10}$/', $c ) || preg_match( '/^(\d)\1{9}$/', $c ) ) { return false; }
		$sum = 0;
		for ( $i = 0; $i < 9; $i++ ) { $sum += (int) $c[ $i ] * ( 10 - $i ); }
		$r = $sum % 11;
		$check = (int) $c[9];
		return ( $r < 2 && $check === $r ) || ( $r >= 2 && $check === 11 - $r );
	}

	public static function mobile_taken( $m, $except_uid = 0 ) {
		$ids = get_users( array( 'meta_key' => self::UM_MOBILE, 'meta_value' => $m, 'fields' => 'ids', 'number' => 3 ) ); // phpcs:ignore
		foreach ( (array) $ids as $id ) { if ( (int) $id !== (int) $except_uid ) { return true; } }
		foreach ( DSupp::suppliers() as $t ) {
			$ph = self::norm_mobile( (string) get_term_meta( (int) $t->term_id, DSUPP_META_PHONE, true ) );
			if ( '' !== $ph && $ph === $m ) { return true; }
		}
		return false;
	}

	/**
	 * مشخصات هویتی/تماس را از ورودی می‌خواند و اعتبار می‌سنجد.
	 * @return array{0:string,1:array} [کد خطا یا '', داده]
	 */
	protected static function read_profile( array $in, $except_uid = 0 ) {
		$d = array(
			'type'    => ( isset( $in['su_type'] ) && 'legal' === sanitize_key( $in['su_type'] ) ) ? 'legal' : 'real',
			'name'    => DSupp::cut( sanitize_text_field( (string) ( $in['su_name'] ?? '' ) ), 80 ),
			'contact' => DSupp::cut( sanitize_text_field( (string) ( $in['su_contact'] ?? '' ) ), 60 ),
			'mobile'  => self::norm_mobile( $in['su_mobile'] ?? '' ),
			'nid'     => preg_replace( '/\D/', '', (string) DSupp::norm_num( (string) ( $in['su_nid'] ?? '' ) ) ),
			'birth'   => self::norm_birth( (string) ( $in['su_birth'] ?? '' ) ),
			'city'    => DSupp::cut( sanitize_text_field( (string) ( $in['su_city'] ?? '' ) ), 60 ),
			'address' => DSupp::cut( sanitize_textarea_field( (string) ( $in['su_addr'] ?? '' ) ), 400 ),
			'about'   => DSupp::cut( sanitize_textarea_field( (string) ( $in['su_about'] ?? '' ) ), 1000 ),
			'link'    => esc_url_raw( (string) ( $in['su_link'] ?? '' ) ),
		);
		if ( mb_strlen( $d['name'] ) < 2 ) { return array( 'su_name', $d ); }
		if ( mb_strlen( $d['contact'] ) < 3 ) { return array( 'su_contact', $d ); }
		if ( ! self::valid_mobile( $d['mobile'] ) ) { return array( 'su_mobile', $d ); }
		if ( self::mobile_taken( $d['mobile'], $except_uid ) ) { return array( 'su_mobile_dup', $d ); }
		if ( 'legal' === $d['type'] ? ! preg_match( '/^\d{11}$/', $d['nid'] ) : ! self::valid_national_code( $d['nid'] ) ) { return array( 'su_nid', $d ); }
		if ( '' === $d['birth'] ) { return array( 'su_birth', $d ); }
		if ( mb_strlen( $d['city'] ) < 2 || mb_strlen( $d['address'] ) < 8 ) { return array( 'su_city', $d ); }
		if ( mb_strlen( $d['about'] ) < 10 ) { return array( 'su_about', $d ); }
		return array( '', $d );
	}

	/** تاریخ تولد شمسی (۱۳۰۰ تا ۱۴۹۹) ← «YYYY/MM/DD» یا رشتهٔ خالی */
	public static function norm_birth( $v ) {
		$v = strtr( trim( (string) $v ), array( '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9', '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '٫' => '/', '-' => '/', '.' => '/' ) );
		if ( ! preg_match( '#^(\d{4})[/\-.](\d{1,2})[/\-.](\d{1,2})$#', $v, $m ) ) { return ''; }
		$y = (int) $m[1]; $mo = (int) $m[2]; $d = (int) $m[3];
		if ( $y < 1300 || $y > 1499 || $mo < 1 || $mo > 12 || $d < 1 || $d > ( $mo <= 6 ? 31 : ( $mo <= 11 ? 30 : 30 ) ) ) { return ''; }
		return sprintf( '%04d/%02d/%02d', $y, $mo, $d );
	}

	protected static function client_ip() {
		return isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	}

	/* ------------------------------------------------------------------
	 * پردازش فرم ثبت‌نام (روی init، بدون ریدایرکت در خطا تا ورودی‌ها حفظ شود)
	 * ---------------------------------------------------------------- */

	public static function handle_signup( array $in ) {
		self::$old = $in;
		$nonce = isset( $in['_wpnonce'] ) ? sanitize_key( $in['_wpnonce'] ) : '';
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, 'dsupp_signup' ) ) { self::$err = 'su_nonce'; return; }
		if ( ! empty( $in['su_hp'] ) ) { self::$err = 'su_spam'; return; } // تله ربات
		if ( ! self::is_open() ) { self::$err = 'su_closed'; return; }

		$ip   = self::client_ip();
		$rkey = 'dsupp_su_' . md5( $ip );
		$cnt  = (int) get_transient( $rkey );
		if ( $cnt >= self::RATE_MAX ) { self::$err = 'su_rate'; return; }
		set_transient( $rkey, $cnt + 1, HOUR_IN_SECONDS );

		list( $err, $d ) = self::read_profile( $in );
		if ( $err ) { self::$err = $err; return; }

		$user = sanitize_user( (string) ( $in['su_user'] ?? '' ), true );
		if ( ! preg_match( '/^[A-Za-z0-9_.\-]{4,30}$/', $user ) ) { self::$err = 'su_user'; return; }
		if ( username_exists( $user ) || DSupp_Panel::tid_by_username( $user ) ) { self::$err = 'su_user_dup'; return; }
		$mail = sanitize_email( (string) ( $in['su_email'] ?? '' ) );
		if ( ! is_email( $mail ) ) { self::$err = 'su_email'; return; }
		if ( email_exists( $mail ) ) { self::$err = 'su_email_dup'; return; }
		$pass = (string) ( $in['su_pass'] ?? '' );
		if ( strlen( $pass ) < 8 ) { self::$err = 'su_pass'; return; }
		if ( $pass !== (string) ( $in['su_pass2'] ?? '' ) ) { self::$err = 'su_pass2'; return; }

		$terms = null;
		if ( DSupp_Panel::terms_required() ) {
			if ( empty( $in['su_agree'] ) ) { self::$err = 'su_terms'; return; }
			$terms = array( 'ver' => (string) get_option( DSupp_Panel::OPT_TERMS_VER, '1' ), 'at' => time(), 'ip' => $ip );
		}

		$uid = wp_insert_user( array(
			'user_login'   => $user,
			'user_pass'    => $pass,
			'user_email'   => $mail,
			'display_name' => $d['contact'],
			'role'         => self::ROLE,
		) );
		if ( is_wp_error( $uid ) || (int) $uid <= 0 ) { self::$err = 'su_fail'; return; }
		$uid = (int) $uid;

		$app = array_merge( $d, array(
			'status'    => 'pending',
			'submitted' => time(),
			'ip'        => $ip,
			'terms'     => $terms,
			'history'   => array(),
		) );
		update_user_meta( $uid, self::UM, $app );
		update_user_meta( $uid, self::UM_MOBILE, $d['mobile'] );
		DSupp_State::audit( 'application_submitted', 0, array( 'uid' => $uid, 'name' => $d['name'] ) );
		self::notify_admin( $uid, $app );

		self::start_session( $uid );
		self::$err = '';
		DSupp_Panel::back_front( 'su_ok' );
	}

	/** ارسال مجدد پس از رد (اصلاح مشخصات) */
	public static function handle_resubmit( array $in ) {
		$uid   = self::current_uid();
		$nonce = isset( $in['_wpnonce'] ) ? sanitize_key( $in['_wpnonce'] ) : '';
		if ( ! $uid || '' === $nonce || ! wp_verify_nonce( $nonce, 'dsupp_panel' ) ) { DSupp_Panel::back_front( 'bad' ); }
		$app = self::get_app( $uid );
		if ( ! $app || 'rejected' !== $app['status'] ) { DSupp_Panel::back_front( 'badstate' ); }
		self::$old = $in;
		list( $err, $d ) = self::read_profile( $in, $uid );
		if ( $err ) { self::$err = $err; return; }
		$hist = (array) ( $app['history'] ?? array() );
		$hist[] = array( 'status' => 'rejected', 'note' => (string) ( $app['note'] ?? '' ), 'at' => (int) ( $app['decided_at'] ?? 0 ) );
		$app = array_merge( $app, $d, array( 'status' => 'pending', 'submitted' => time(), 'note' => '', 'decided_at' => 0, 'decided_by' => 0, 'history' => $hist ) );
		update_user_meta( $uid, self::UM, $app );
		update_user_meta( $uid, self::UM_MOBILE, $d['mobile'] );
		DSupp_State::audit( 'application_resubmitted', 0, array( 'uid' => $uid ) );
		self::notify_admin( $uid, $app );
		DSupp_Panel::back_front( 'su_resent' );
	}

	public static function get_app( $uid ) {
		$a = get_user_meta( (int) $uid, self::UM, true );
		if ( ! is_array( $a ) ) { return null; }
		$a['status'] = in_array( $a['status'] ?? '', array( 'pending', 'approved', 'rejected' ), true ) ? $a['status'] : 'pending';
		return $a;
	}

	public static function applicants( $status ) {
		$out = array();
		foreach ( get_users( array( 'meta_key' => self::UM, 'fields' => 'ids', 'number' => 500, 'orderby' => 'ID', 'order' => 'DESC' ) ) as $uid ) { // phpcs:ignore
			$a = self::get_app( $uid );
			if ( $a && $a['status'] === $status ) { $out[ (int) $uid ] = $a; }
		}
		return $out;
	}

	public static function pending_count() {
		return count( self::applicants( 'pending' ) );
	}

	/* ------------------------------------------------------------------
	 * اطلاع‌رسانی
	 * ---------------------------------------------------------------- */

	protected static function notify_admin( $uid, array $app ) {
		$to = (string) get_option( 'admin_email', '' );
		if ( ! $to ) { return; }
		wp_mail( $to, 'درخواست ثبت‌نام تامین‌کنندهٔ جدید: ' . $app['name'], "یک درخواست ثبت‌نام تامین‌کننده منتظر بررسی شماست.\n\nنام: {$app['name']}\nموبایل: {$app['mobile']}\n\nبررسی: " . admin_url( 'admin.php?page=dsupp-apps' ) );
	}

	protected static function notify_applicant( $uid, $ok, array $app, $reason = '' ) {
		$u = get_userdata( (int) $uid );
		if ( $u && $u->user_email ) {
			$subj = $ok ? 'ثبت‌نام شما به‌عنوان تامین‌کننده تأیید شد' : 'درخواست ثبت‌نام تامین‌کنندگی شما تأیید نشد';
			$body = $ok
				? "سلام {$app['contact']}\n\nدرخواست شما تأیید شد و اکنون می‌توانید با همان نام کاربری و گذرواژه وارد پنل تامین‌کننده شوید."
				: "سلام {$app['contact']}\n\nدرخواست شما در حال حاضر تأیید نشد.\nدلیل: {$reason}\n\nمی‌توانید با ورود به پنل، مشخصات را اصلاح و دوباره ارسال کنید.";
			wp_mail( $u->user_email, $subj, $body );
		}
		$pattern = trim( (string) get_option( $ok ? self::OPT_SMS_OK : self::OPT_SMS_NO, '' ) );
		if ( $pattern && class_exists( 'Dastyar_Sms' ) && Dastyar_Sms::ready() ) {
			Dastyar_Sms::send_pattern( $app['mobile'], $pattern, array( 'name' => $app['contact'], 'reason' => $reason ), $ok ? "name=%name%" : "name=%name%\nreason=%reason%" );
		}
	}

	/* ------------------------------------------------------------------
	 * تأیید / رد (مرکز)
	 * ---------------------------------------------------------------- */

	/** @return string کد نتیجه: ok | err_state | err_term */
	public static function approve( $uid, $markup_pct = 0.0 ) {
		$uid = (int) $uid;
		$app = self::get_app( $uid );
		$u   = get_userdata( $uid );
		if ( ! $app || ! $u || 'pending' !== $app['status'] || ! self::user_is_applicant( $u ) ) { return 'err_state'; }

		$r = wp_insert_term( $app['name'], DSUPP_TAX );
		if ( is_wp_error( $r ) ) {
			$r = wp_insert_term( $app['name'] . ' (' . substr( $app['mobile'], -4 ) . ')', DSUPP_TAX );
		}
		if ( is_wp_error( $r ) || empty( $r['term_id'] ) ) { return 'err_term'; }
		$tid = (int) $r['term_id'];

		update_term_meta( $tid, DSUPP_META_PHONE, $app['mobile'] );
		if ( ! empty( $app['birth'] ) ) { update_term_meta( $tid, DSUPP_META_BIRTH, (string) $app['birth'] ); }
		update_term_meta( $tid, DSUPP_META_ADDR, trim( $app['city'] . '، ' . $app['address'] ) );
		update_term_meta( $tid, self::TM_LEGAL, array(
			'type' => $app['type'], 'nid' => $app['nid'], 'contact' => $app['contact'], 'link' => $app['link'], 'birth' => (string) ( $app['birth'] ?? '' ),
			'approved_at' => time(), 'approved_by' => get_current_user_id(), 'uid' => $uid,
		) );
		if ( (float) $markup_pct > 0 ) {
			update_term_meta( $tid, DSUPP_META_FORMULA, array( 'type' => 'percent', 'value' => (float) $markup_pct ) );
		}
		if ( ! empty( $app['terms'] ) && is_array( $app['terms'] ) ) {
			update_term_meta( $tid, DSupp_Panel::TM_TERMS, $app['terms'] ); // پذیرش هنگام ثبت‌نام، سند حقوقی است
		}
		$u->set_role( DSupp_Panel::ROLE );
		DSupp_Panel::write_link( $uid, $tid );

		$app['status']     = 'approved';
		$app['tid']        = $tid;
		$app['decided_at'] = time();
		$app['decided_by'] = get_current_user_id();
		update_user_meta( $uid, self::UM, $app );
		DSupp_State::audit( 'application_approved', $tid, array( 'uid' => $uid, 'markup' => (float) $markup_pct ) );
		self::notify_applicant( $uid, true, $app );
		return 'ok';
	}

	public static function reject( $uid, $reason ) {
		$uid = (int) $uid;
		$app = self::get_app( $uid );
		if ( ! $app || 'pending' !== $app['status'] ) { return 'err_state'; }
		$reason = DSupp::cut( sanitize_textarea_field( (string) $reason ), 500 );
		if ( mb_strlen( $reason ) < 5 ) { return 'err_reason'; }
		$app['status']     = 'rejected';
		$app['note']       = $reason;
		$app['decided_at'] = time();
		$app['decided_by'] = get_current_user_id();
		update_user_meta( $uid, self::UM, $app );
		DSupp_State::audit( 'application_rejected', 0, array( 'uid' => $uid, 'reason' => $reason ) );
		self::notify_applicant( $uid, false, $app, $reason );
		return 'ok';
	}

	public static function handle_decide() {
		if ( ! current_user_can( self::CAP ) ) { wp_die( 'دسترسی غیرمجاز' ); }
		check_admin_referer( 'dsupp_app_decide' );
		$uid = isset( $_POST['uid'] ) ? absint( $_POST['uid'] ) : 0;
		$do  = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		if ( 'approve' === $do ) {
			$m = isset( $_POST['markup'] ) ? (float) DSupp::norm_num( wp_unslash( $_POST['markup'] ) ) : 0.0;
			$res = self::approve( $uid, max( 0, min( 500, $m ) ) );
		} elseif ( 'reject' === $do ) {
			$res = self::reject( $uid, wp_unslash( $_POST['reason'] ?? '' ) );
		} else {
			$res = 'err_state';
		}
		$key = ( 'ok' === $res ) ? ( 'approve' === $do ? 'approved' : 'rejected' ) : $res;
		wp_safe_redirect( add_query_arg( array( 'page' => 'dsupp-apps', 'dsupp_m' => $key ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/* ------------------------------------------------------------------
	 * صفحهٔ مرکز
	 * ---------------------------------------------------------------- */

	public static function menu() {
		global $menu;
		$exists = false;
		foreach ( (array) $menu as $m ) {
			if ( isset( $m[2] ) && 'dastyar' === $m[2] ) { $exists = true; break; }
		}
		$parent = $exists ? 'dastyar' : 'edit.php?post_type=product';
		$n      = self::pending_count();
		$badge  = $n > 0 ? ' <span class="awaiting-mod">' . (int) $n . '</span>' : '';
		add_submenu_page( $parent, 'درخواست‌های ثبت‌نام تامین‌کننده', ( $exists ? '🏭 ' : '' ) . 'درخواست‌های ثبت‌نام' . $badge, self::CAP, 'dsupp-apps', array( __CLASS__, 'page_apps' ) );
	}

	public static function notice() {
		if ( ! current_user_can( self::CAP ) ) { return; }
		$scr = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$id  = $scr && isset( $scr->id ) ? (string) $scr->id : '';
		if ( false === strpos( $id, 'dastyar' ) && false === strpos( $id, 'dsupp' ) ) { return; }
		$n = self::pending_count();
		if ( $n > 0 ) {
			echo '<div class="notice notice-info"><p><b>' . (int) $n . ' درخواست ثبت‌نام تامین‌کننده</b> منتظر بررسی است. <a href="' . esc_url( admin_url( 'admin.php?page=dsupp-apps' ) ) . '">بررسی درخواست‌ها</a></p></div>';
		}
	}

	protected static function status_pill( $s ) {
		$m = array( 'pending' => array( 'warn', 'در انتظار بررسی' ), 'approved' => array( 'ok', 'تأیید‌شده' ), 'rejected' => array( 'bad', 'ردشده' ) );
		return '<span class="pill ' . esc_attr( $m[ $s ][0] ) . '">' . esc_html( $m[ $s ][1] ) . '</span>';
	}

	public static function page_apps() {
		if ( ! current_user_can( self::CAP ) ) { wp_die( 'دسترسی غیرمجاز' ); }
		$tab = isset( $_GET['st'] ) ? sanitize_key( wp_unslash( $_GET['st'] ) ) : 'pending'; // phpcs:ignore
		if ( ! in_array( $tab, array( 'pending', 'approved', 'rejected' ), true ) ) { $tab = 'pending'; }
		echo '<div class="wrap dsupa" dir="rtl"><style>.dsupa .box{background:#fff;border:1px solid #dcdcde;border-radius:10px;padding:14px 18px;margin:14px 0;max-width:1100px}.dsupa .muted{color:#646970}.dsupa .pill{display:inline-block;padding:2px 10px;border-radius:99px;font-size:11.5px;font-weight:600;background:#eef0fa;color:#4a4f7a}.dsupa .pill.ok{background:#e6f6f0;color:#0f7a52}.dsupa .pill.warn{background:#fff3d6;color:#8a6d00}.dsupa .pill.bad{background:#fdecec;color:#c0392b}.dsupa .kv{display:grid;grid-template-columns:150px 1fr;gap:4px 12px;margin:8px 0}.dsupa .kv b{color:#50575e}.dsupa textarea{width:100%}.dsupa .row{display:flex;gap:18px;flex-wrap:wrap;align-items:flex-start}.dsupa .row>form{flex:1;min-width:280px}</style>';
		echo '<h1>درخواست‌های ثبت‌نام تامین‌کننده</h1>';
		$msgs = array(
			'approved'   => 'درخواست تأیید شد: تامین‌کننده ساخته و به متقاضی اطلاع داده شد.',
			'rejected'   => 'درخواست رد شد و دلیل برای متقاضی ثبت و ارسال شد.',
			'err_state'  => 'این درخواست دیگر در انتظار بررسی نیست.',
			'err_term'   => 'ساخت تامین‌کننده ممکن نشد (نام تکراری؟). نام را بررسی کنید.',
			'err_reason' => 'برای رد کردن، دلیل (حداقل ۵ نویسه) لازم است.',
		);
		$m = isset( $_GET['dsupp_m'] ) ? sanitize_key( wp_unslash( $_GET['dsupp_m'] ) ) : ''; // phpcs:ignore
		if ( $m && isset( $msgs[ $m ] ) ) {
			echo '<div class="notice notice-' . ( 0 === strpos( $m, 'err' ) ? 'error' : 'success' ) . ' is-dismissible"><p>' . esc_html( $msgs[ $m ] ) . '</p></div>';
		}
		if ( ! self::is_open() ) {
			echo '<div class="notice notice-warning"><p>ثبت‌نام عمومی در «تنظیمات تامین» بسته است.</p></div>';
		}
		echo '<h2 class="nav-tab-wrapper">';
		foreach ( array( 'pending' => 'در انتظار', 'approved' => 'تأییدشده', 'rejected' => 'ردشده' ) as $k => $l ) {
			echo '<a class="nav-tab' . ( $k === $tab ? ' nav-tab-active' : '' ) . '" href="' . esc_url( admin_url( 'admin.php?page=dsupp-apps&st=' . $k ) ) . '">' . esc_html( $l ) . ' (' . (int) count( self::applicants( $k ) ) . ')</a>';
		}
		echo '</h2>';

		$list = self::applicants( $tab );
		if ( ! $list ) { echo '<div class="box muted">موردی نیست.</div>'; }
		foreach ( $list as $uid => $a ) {
			$u = get_userdata( $uid );
			echo '<div class="box">';
			echo '<h3 style="margin-top:0">' . esc_html( $a['name'] ) . ' ' . self::status_pill( $a['status'] ) . ' <span class="muted" style="font-weight:400;font-size:12px">' . esc_html( DSupp::jdate( 'Y/m/d H:i', (int) $a['submitted'] ) ) . '</span></h3>';
			echo '<div class="kv">';
			$rows = array(
				'نوع' => 'legal' === $a['type'] ? 'حقوقی (شناسهٔ ملی)' : 'حقیقی (کد ملی)',
				'کد/شناسهٔ ملی' => $a['nid'],
				'نام رابط' => $a['contact'],
				'تاریخ تولد' => ! empty( $a['birth'] ) ? $a['birth'] : '—',
				'موبایل' => $a['mobile'],
				'ایمیل' => $u ? $u->user_email : '—',
				'نام کاربری' => $u ? $u->user_login : '—',
				'شهر' => $a['city'],
				'نشانی' => $a['address'],
				'فعالیت' => $a['about'],
				'وب‌سایت/شبکه' => $a['link'] ?: '—',
				'پذیرش قوانین' => ! empty( $a['terms'] ) ? ( 'نسخه ' . $a['terms']['ver'] . ' — ' . DSupp::jdate( 'Y/m/d H:i', (int) $a['terms']['at'] ) . ' — IP ' . $a['terms']['ip'] ) : 'قوانین هنوز تعریف نشده بود',
				'IP ثبت‌نام' => $a['ip'],
			);
			foreach ( $rows as $k => $v ) { echo '<b>' . esc_html( $k ) . '</b><span>' . nl2br( esc_html( (string) $v ) ) . '</span>'; }
			if ( 'rejected' === $a['status'] ) { echo '<b>دلیل رد</b><span>' . esc_html( (string) ( $a['note'] ?? '' ) ) . '</span>'; }
			if ( 'approved' === $a['status'] && ! empty( $a['tid'] ) ) { echo '<b>تامین‌کننده</b><span><a href="' . esc_url( admin_url( 'admin.php?page=dsupp-manage' ) ) . '">' . esc_html( DSupp::term_name( (int) $a['tid'] ) ) . '</a></span>'; }
			if ( ! empty( $a['history'] ) ) { echo '<b>سابقه</b><span>' . (int) count( $a['history'] ) . ' بار رد و اصلاح قبلی</span>'; }
			echo '</div>';
			if ( 'pending' === $a['status'] ) {
				echo '<div class="row">';
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
				wp_nonce_field( 'dsupp_app_decide' );
				echo '<input type="hidden" name="action" value="dsupp_app_decide"><input type="hidden" name="uid" value="' . (int) $uid . '"><input type="hidden" name="do" value="approve">';
				echo '<p><label>سود اختصاصی این تامین‌کننده (٪ روی قیمت او) — اختیاری:<br><input type="number" step="0.1" min="0" max="500" name="markup" style="width:110px" placeholder="خالی = قانون همگانی"></label></p>';
				echo '<p class="muted">با تأیید: تامین‌کننده ساخته می‌شود، حساب او به پنل وصل می‌شود و به او اطلاع داده می‌شود. محصولات او همچنان پیش از انتشار نیاز به تأیید شما دارند.</p>';
				echo '<button class="button button-primary" onclick="return confirm(\'تأیید این تامین‌کننده؟\')">✔ تأیید و ساخت تامین‌کننده</button></form>';
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
				wp_nonce_field( 'dsupp_app_decide' );
				echo '<input type="hidden" name="action" value="dsupp_app_decide"><input type="hidden" name="uid" value="' . (int) $uid . '"><input type="hidden" name="do" value="reject">';
				echo '<p><label>دلیل رد (برای متقاضی نمایش داده می‌شود):<br><textarea name="reason" rows="3" required minlength="5" placeholder="مثلاً: کد ملی با نام مطابقت ندارد"></textarea></label></p>';
				echo '<button class="button">✖ رد درخواست</button></form>';
				echo '</div>';
			}
			echo '</div>';
		}
		echo '</div>';
	}

	/* ------------------------------------------------------------------
	 * رندر فرانت
	 * ---------------------------------------------------------------- */

	public static function errors_map() {
		$d = array(
			'su_nonce'      => 'نشست فرم منقضی شده؛ صفحه را تازه کنید و دوباره بفرستید.',
			'su_spam'       => 'درخواست شما پذیرفته نشد.',
			'su_closed'     => 'ثبت‌نام تامین‌کننده فعلاً بسته است.',
			'su_rate'       => 'تعداد تلاش‌ها زیاد بود؛ یک ساعت دیگر دوباره امتحان کنید.',
			'su_name'       => 'نام فروشگاه/شرکت را وارد کنید.',
			'su_contact'    => 'نام و نام‌خانوادگی فرد پاسخگو را وارد کنید.',
			'su_mobile'     => 'شماره موبایل معتبر نیست (مثال: 09123456789).',
			'su_mobile_dup' => 'این شماره موبایل قبلاً ثبت شده است.',
			'su_nid'        => 'کد ملی (۱۰ رقم معتبر) یا شناسهٔ ملی شرکت (۱۱ رقم) درست نیست.',
			'su_birth'      => 'تاریخ تولد معتبر نیست (مثال: 1370/05/21).',
			'su_city'       => 'شهر و نشانی کامل را وارد کنید.',
			'su_about'      => 'توضیح کوتاهی دربارهٔ کالاهایی که تامین می‌کنید بنویسید (حداقل ۱۰ نویسه).',
			'su_user'       => 'نام کاربری ۴ تا ۳۰ نویسه از حروف لاتین، رقم و _ . - باشد.',
			'su_user_dup'   => 'این نام کاربری قبلاً گرفته شده است.',
			'su_email'      => 'ایمیل معتبر نیست.',
			'su_email_dup'  => 'این ایمیل قبلاً ثبت شده است.',
			'su_pass'       => 'گذرواژه حداقل ۸ نویسه باشد.',
			'su_pass2'      => 'تکرار گذرواژه یکسان نیست.',
			'su_terms'      => 'برای ثبت‌نام باید قوانین همکاری را بپذیرید.',
			'su_fail'       => 'ثبت‌نام انجام نشد؛ دوباره تلاش کنید.',
		);
		foreach ( $d as $k => $v ) {
			$o = DSupp_Texts::t( 'e_' . $k ); // قابل‌ویرایش از «متن‌های ورود/ثبت‌نام»
			if ( '' !== $o ) { $d[ $k ] = $o; }
		}
		return $d;
	}

	public static function old( $k, $d = '' ) {
		return isset( self::$old[ $k ] ) && ! in_array( $k, array( 'su_pass', 'su_pass2' ), true ) ? (string) self::$old[ $k ] : $d;
	}
}
