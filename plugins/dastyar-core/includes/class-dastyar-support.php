<?php
/**
 * Dastyar_Support — چت زنده و تماس پشتیبانی برای سایت‌های فروشنده (v1.18.0)
 *
 *  - API (namespace dastyar/v1، احراز با X-Dastyar-Key): بسته‌ها/خرید/درخواست آپشن + پیکربندی و پیام‌های چت
 *  - ذخیره گفتگوها در دو جدول اختصاصی (dastyar_chat_conv / dastyar_chat_msg)
 *  - کنسول زنده پشتیبان (پیشخوان ← چت زنده پشتیبانی): گفتگوها به‌تفکیک نقش کاربر، با سایت و صفحه‌ای که کاربر در آن است
 *
 * فعال‌بودن چت فقط از وضعیت بسته‌ی فروشنده (Dastyar_Services::feature_state) خوانده می‌شود؛
 * یعنی با پایان اشتراک، مرکز پیام‌های جدید را رد می‌کند حتی اگر سایت فروشنده هنوز حباب را نشان دهد.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Dastyar_Support {

	const DB_VER = '3';
	const CFG    = 'dastyar_chat_cfg';
	const SET    = 'dastyar-support-settings';
	const ROLE   = 'dastyar_support_agent';
	const PAGE   = 'dastyar-support';

	public static function boot() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ), 30 );
		add_action( 'wp_ajax_dastyar_support', array( __CLASS__, 'ajax' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_install' ) );
		add_action( 'admin_post_dastyar_support_save', array( __CLASS__, 'save_settings' ) );
		add_action( 'dastyar_chat_purge', array( __CLASS__, 'purge' ) );
		add_action( 'init', array( __CLASS__, 'schedule_purge' ) );
		add_action( 'wp_ajax_dastyar_vchats', array( __CLASS__, 'vendor_ajax' ) );
		// نقش «دستیار پشتیبان»: ورود مستقیم به صفحه‌ی گفتگو، بدون هیچ منوی دیگر
		add_action( 'init', array( __CLASS__, 'ensure_role' ) );
		add_filter( 'login_redirect', array( __CLASS__, 'login_redirect' ), 99, 3 );
		add_action( 'admin_init', array( __CLASS__, 'lock_admin' ), 1 );
		add_action( 'admin_menu', array( __CLASS__, 'strip_menu' ), 99999 );
		add_filter( 'show_admin_bar', array( __CLASS__, 'admin_bar' ), 99 );
		add_filter( 'woocommerce_prevent_admin_access', array( __CLASS__, 'wc_allow' ), 99 );
		add_filter( 'admin_body_class', array( __CLASS__, 'body_class' ) );
	}

	/* ------------------------------------------------------------------
	 * پایگاه‌داده
	 * ---------------------------------------------------------------- */

	public static function t_conv() {
		global $wpdb;
		return $wpdb->prefix . 'dastyar_chat_conv';
	}

	public static function t_msg() {
		global $wpdb;
		return $wpdb->prefix . 'dastyar_chat_msg';
	}

	public static function maybe_install() {
		if ( get_option( 'dastyar_chat_db' ) === self::DB_VER ) {
			return;
		}
		self::install();
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c = $wpdb->get_charset_collate();
		dbDelta( 'CREATE TABLE ' . self::t_conv() . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			vendor_id bigint(20) unsigned NOT NULL DEFAULT 0,
			visitor varchar(40) NOT NULL DEFAULT '',
			name varchar(120) NOT NULL DEFAULT '',
			role varchar(20) NOT NULL DEFAULT 'guest',
			site varchar(255) NOT NULL DEFAULT '',
			page_url varchar(500) NOT NULL DEFAULT '',
			page_title varchar(200) NOT NULL DEFAULT '',
			status varchar(10) NOT NULL DEFAULT 'open',
			unread_agent int(11) NOT NULL DEFAULT 0,
			agent_id bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			last_at datetime NOT NULL,
			visitor_seen int(11) unsigned NOT NULL DEFAULT 0,
			visitor_typing int(11) unsigned NOT NULL DEFAULT 0,
			agent_typing int(11) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY vendor_visitor (vendor_id,visitor),
			KEY last_at (last_at)
		) $c;" );
		dbDelta( 'CREATE TABLE ' . self::t_msg() . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			conv_id bigint(20) unsigned NOT NULL DEFAULT 0,
			sender char(1) NOT NULL DEFAULT 'v',
			agent_id bigint(20) unsigned NOT NULL DEFAULT 0,
			body text NOT NULL,
			att text NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY conv_id (conv_id)
		) $c;" );
		update_option( 'dastyar_chat_db', self::DB_VER, false );
	}

	public static function roles() {
		return array(
			'admin'    => 'مدیر فروشگاه',
			'customer' => 'مشتری (واردشده)',
			'guest'    => 'مهمان',
		);
	}

	/* ------------------------------------------------------------------
	 * تنظیمات: ساعت کاری (به وقت رسمی ایران)، نگهداری گفتگوها، پیام استراحت
	 * ---------------------------------------------------------------- */

	/** روزها به ترتیب هفته‌ی ایرانی: ۰=شنبه … ۶=جمعه */
	public static function day_names() {
		return array( 'شنبه', 'یکشنبه', 'دوشنبه', 'سه‌شنبه', 'چهارشنبه', 'پنجشنبه', 'جمعه' );
	}

	public static function default_msg() {
		return 'سلام و وقت بخیر 🌿 همکاران پشتیبانی ما در حال حاضر آنلاین نیستند. ساعت پاسخگویی: {hours} (به وقت تهران). در اولین فرصت در خدمتتان خواهیم بود؛ ممنون از شکیبایی شما.';
	}

	public static function settings() {
		$d   = array( 'sched_on' => 0, 'hide_off' => 0, 'retention' => 7, 'msg' => '', 'days' => array() );
		$def = array( 'on' => 1, 'a1' => '09:00', 'b1' => '17:00', 'a2' => '', 'b2' => '' );
		for ( $i = 0; $i < 7; $i++ ) {
			$d['days'][ $i ] = $def;
		}
		$d['days'][5]['b1'] = '13:00';
		$d['days'][6]['on'] = 0;
		$o = get_option( self::CFG, array() );
		$o = is_array( $o ) ? $o : array();
		$r = array_merge( $d, $o );
		for ( $i = 0; $i < 7; $i++ ) {
			$r['days'][ $i ] = array_merge( $def, (array) ( $o['days'][ $i ] ?? $d['days'][ $i ] ) );
		}
		if ( '' === trim( (string) $r['msg'] ) ) {
			$r['msg'] = self::default_msg();
		}
		return $r;
	}

	protected static function clean_hm( $v ) {
		$v = strtr( trim( (string) $v ), array( '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9', '٫' => ':' ) );
		return preg_match( '/^([01]?\d|2[0-3]):([0-5]\d)$/', $v, $m ) ? sprintf( '%02d:%02d', $m[1], $m[2] ) : '';
	}

	protected static function hm_min( $v ) {
		return preg_match( '/^(\d\d):(\d\d)$/', (string) $v, $m ) ? (int) $m[1] * 60 + (int) $m[2] : -1;
	}

	/** بازه‌های هر روز به دقیقه: [[from,to],...] */
	public static function day_intervals( array $day ) {
		$out = array();
		if ( empty( $day['on'] ) ) {
			return $out;
		}
		foreach ( array( array( 'a1', 'b1' ), array( 'a2', 'b2' ) ) as $p ) {
			$a = self::hm_min( $day[ $p[0] ] ?? '' );
			$b = self::hm_min( $day[ $p[1] ] ?? '' );
			if ( $a >= 0 && $b > $a ) {
				$out[] = array( $a, $b );
			}
		}
		return $out;
	}

	/** روز هفته‌ی ایرانی (۰=شنبه) و دقیقه‌ی روز در وقت تهران */
	public static function tehran_parts( $ts = 0 ) {
		$ts = $ts ?: time();
		try {
			$dt = new DateTime( '@' . (int) $ts );
			$dt->setTimezone( new DateTimeZone( 'Asia/Tehran' ) );
			return array( ( (int) $dt->format( 'w' ) + 1 ) % 7, (int) $dt->format( 'G' ) * 60 + (int) $dt->format( 'i' ) );
		} catch ( Exception $e ) {
			$t = (int) $ts + 12600;
			return array( ( (int) gmdate( 'w', $t ) + 1 ) % 7, (int) gmdate( 'G', $t ) * 60 + (int) gmdate( 'i', $t ) );
		}
	}

	public static function is_open( $ts = 0 ) {
		$c = self::settings();
		if ( empty( $c['sched_on'] ) ) {
			return true;
		}
		list( $d, $m ) = self::tehran_parts( $ts );
		foreach ( self::day_intervals( (array) $c['days'][ $d ] ) as $iv ) {
			if ( $m >= $iv[0] && $m < $iv[1] ) {
				return true;
			}
		}
		return false;
	}

	protected static function fa_digits( $s ) {
		return strtr( (string) $s, array( '0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹' ) );
	}

	/** متن خوانا از ساعات کاری؛ روزهای پیاپی با برنامه‌ی یکسان ادغام می‌شوند */
	public static function hours_text() {
		$c     = self::settings();
		$names = self::day_names();
		$sig   = array();
		for ( $i = 0; $i < 7; $i++ ) {
			$parts = array();
			foreach ( self::day_intervals( (array) $c['days'][ $i ] ) as $iv ) {
				$parts[] = sprintf( '%02d:%02d تا %02d:%02d', intdiv( $iv[0], 60 ), $iv[0] % 60, intdiv( $iv[1], 60 ), $iv[1] % 60 );
			}
			$sig[ $i ] = implode( ' و ', $parts );
		}
		$out = array();
		$i   = 0;
		while ( $i < 7 ) {
			if ( '' === $sig[ $i ] ) {
				$i++;
				continue;
			}
			$j = $i;
			while ( $j + 1 < 7 && $sig[ $j + 1 ] === $sig[ $i ] ) {
				$j++;
			}
			$out[] = ( $j > $i ? $names[ $i ] . ' تا ' . $names[ $j ] : $names[ $i ] ) . ' ' . self::fa_digits( $sig[ $i ] );
			$i     = $j + 1;
		}
		return $out ? implode( '، ', $out ) : 'اعلام‌شده در سایت';
	}

	public static function schedule_for_widget() {
		$c    = self::settings();
		$days = array();
		for ( $i = 0; $i < 7; $i++ ) {
			$days[] = self::day_intervals( (array) $c['days'][ $i ] );
		}
		return array(
			'on'    => ! empty( $c['sched_on'] ),
			'open'  => self::is_open(),
			'hide'  => ! empty( $c['hide_off'] ),
			'days'  => $days,
			'msg'   => str_replace( '{hours}', self::hours_text(), (string) $c['msg'] ),
			'hours' => self::hours_text(),
		);
	}

	public static function retention_days() {
		$c = self::settings();
		return max( 0, (int) $c['retention'] );
	}

	/** بازه‌ی نمایش گفتگوها (روز) — با «نگهداری = بی‌نهایت» سقف ۳۶۵ روز */
	protected static function window_days() {
		$r = self::retention_days();
		return $r > 0 ? $r : 365;
	}

	public static function schedule_purge() {
		if ( ! wp_next_scheduled( 'dastyar_chat_purge' ) ) {
			wp_schedule_event( time() + 600, 'daily', 'dastyar_chat_purge' );
		}
	}

	public static function purge() {
		global $wpdb;
		$days = self::retention_days();
		if ( $days < 1 || get_option( 'dastyar_chat_db' ) !== self::DB_VER ) {
			return 0;
		}
		$cut = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . self::t_conv() . ' WHERE last_at < %s LIMIT 2000', $cut ) ); // phpcs:ignore
		if ( ! $ids ) {
			return 0;
		}
		$in = implode( ',', array_map( 'intval', $ids ) );
		$wpdb->query( 'DELETE FROM ' . self::t_msg() . " WHERE conv_id IN ($in)" ); // phpcs:ignore
		$wpdb->query( 'DELETE FROM ' . self::t_conv() . " WHERE id IN ($in)" ); // phpcs:ignore
		delete_transient( 'dastyar_chat_unread' );
		return count( $ids );
	}

	public static function save_settings() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'دسترسی غیرمجاز' );
		}
		check_admin_referer( 'dastyar_support_save' );
		$days = array();
		for ( $i = 0; $i < 7; $i++ ) {
			$d = (array) ( $_POST['d'][ $i ] ?? array() );
			$days[ $i ] = array(
				'on' => ! empty( $d['on'] ) ? 1 : 0,
				'a1' => self::clean_hm( $d['a1'] ?? '' ), 'b1' => self::clean_hm( $d['b1'] ?? '' ),
				'a2' => self::clean_hm( $d['a2'] ?? '' ), 'b2' => self::clean_hm( $d['b2'] ?? '' ),
			);
		}
		update_option( self::CFG, array(
			'sched_on'  => ! empty( $_POST['sched_on'] ) ? 1 : 0,
			'hide_off'  => ! empty( $_POST['hide_off'] ) ? 1 : 0,
			'retention' => max( 0, min( 365, (int) ( $_POST['retention'] ?? 7 ) ) ),
			'msg'       => sanitize_textarea_field( wp_unslash( $_POST['msg'] ?? '' ) ),
			'days'      => $days,
		), false );
		wp_safe_redirect( add_query_arg( array( 'page' => self::SET, 'saved' => 1 ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function settings_page() {
		if ( ! self::is_admin_user() ) {
			wp_die( 'دسترسی غیرمجاز' );
		}
		$c     = self::settings();
		$names = self::day_names();
		echo '<div class="wrap" style="direction:rtl;max-width:980px"><h1>⚙️ تنظیمات چت زنده و ساعت پاسخگویی</h1>';
		if ( ! empty( $_GET['saved'] ) ) { // phpcs:ignore
			echo '<div class="notice notice-success is-dismissible"><p>تنظیمات ذخیره شد. تغییرات تا حدود ۳ دقیقه در سایت فروشندگان اعمال می‌شود.</p></div>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'dastyar_support_save' );
		echo '<input type="hidden" name="action" value="dastyar_support_save">';
		echo '<div style="background:#fff;border:1px solid #dcdcde;border-radius:10px;padding:16px;margin-top:14px"><h2 style="margin-top:0">ساعت پاسخگویی (وقت رسمی ایران — Asia/Tehran)</h2>';
		printf( '<p><label><input type="checkbox" name="sched_on" value="1"%s> <strong>ساعت کاری فعال باشد</strong> <span class="description">(خاموش = پشتیبانی همیشه در دسترس نمایش داده می‌شود)</span></label></p>', checked( $c['sched_on'], 1, false ) );
		echo '<table class="widefat striped" style="max-width:760px"><thead><tr><th>روز</th><th>کاری؟</th><th>بازه‌ی اول (از — تا)</th><th>بازه‌ی دوم (اختیاری)</th></tr></thead><tbody>';
		for ( $i = 0; $i < 7; $i++ ) {
			$d = $c['days'][ $i ];
			printf( '<tr><td><strong>%s</strong></td><td><input type="checkbox" name="d[%d][on]" value="1"%s></td>', esc_html( $names[ $i ] ), $i, checked( $d['on'], 1, false ) );
			printf( '<td><input type="time" name="d[%1$d][a1]" value="%2$s"> — <input type="time" name="d[%1$d][b1]" value="%3$s"></td>', $i, esc_attr( $d['a1'] ), esc_attr( $d['b1'] ) );
			printf( '<td><input type="time" name="d[%1$d][a2]" value="%2$s"> — <input type="time" name="d[%1$d][b2]" value="%3$s"></td></tr>', $i, esc_attr( $d['a2'] ), esc_attr( $d['b2'] ) );
		}
		echo '</tbody></table><p class="description">ساعت‌هایی که در بازه‌ها نیستند «استراحت» حساب می‌شوند. زمان فعلی تهران: <strong>' . esc_html( self::fa_digits( ( new DateTime( 'now', new DateTimeZone( 'Asia/Tehran' ) ) )->format( 'H:i' ) ) ) . '</strong> — اکنون: <strong>' . ( self::is_open() ? 'در ساعت پاسخگویی' : 'استراحت' ) . '</strong></p>';
		printf( '<p><label><input type="checkbox" name="hide_off" value="1"%s> <strong>در زمان استراحت، حباب‌های پشتیبانی (چت و تماس) روی سایت فروشندگان نمایش داده نشوند</strong></label></p>', checked( $c['hide_off'], 1, false ) );
		echo '<p><label><strong>پیام زمان استراحت</strong> (داخل حباب چت و تماس نمایش داده می‌شود؛ <code>{hours}</code> با ساعات کاری جایگزین می‌شود)<br>';
		printf( '<textarea name="msg" rows="3" class="large-text">%s</textarea></label></p></div>', esc_textarea( $c['msg'] ) );
		echo '<div style="background:#fff;border:1px solid #dcdcde;border-radius:10px;padding:16px;margin-top:14px"><h2 style="margin-top:0">نگهداری گفتگوها</h2>';
		printf( '<p>گفتگوهایی که آخرین پیامشان قدیمی‌تر از <input type="number" name="retention" min="0" max="365" value="%d" style="width:80px;direction:ltr"> روز باشد، به‌صورت خودکار حذف می‌شوند (۰ = حذف نشوند؛ نمایش حداکثر ۳۶۵ روز). این مدت برای فهرست گفتگوهای فروشنده در افزونه فروشنده و پنل فروشنده هم اعمال می‌شود.</p></div>', (int) $c['retention'] );
		submit_button( 'ذخیره تنظیمات' );
		echo '</form></div>';
	}

	/* ------------------------------------------------------------------
	 * REST
	 * ---------------------------------------------------------------- */

	public static function routes() {
		$auth = array( 'Dastyar_Rest', 'auth' );
		$r    = function ( $path, $method, $cb ) use ( $auth ) {
			register_rest_route( Dastyar_Rest::NS, $path, array(
				'methods'             => $method,
				'callback'            => $cb,
				'permission_callback' => $auth,
			) );
		};
		// بسته‌های پیشنهادی (برای صفحه «بسته‌ها» در افزونه فروشنده)
		$r( '/services', 'GET', array( __CLASS__, 'rest_services' ) );
		$r( '/services/buy', 'POST', array( __CLASS__, 'rest_buy' ) );
		$r( '/services/option', 'POST', array( __CLASS__, 'rest_opt_new' ) );
		$r( '/services/option/cancel', 'POST', array( __CLASS__, 'rest_opt_cancel' ) );
		$r( '/services/option/pay', 'POST', array( __CLASS__, 'rest_opt_pay' ) );
		// پشتیبانی روی سایت فروشنده
		$r( '/support/config', 'GET', array( __CLASS__, 'rest_config' ) );
		$r( '/support/chat/send', 'POST', array( __CLASS__, 'rest_send' ) );
		$r( '/support/chat/poll', 'POST', array( __CLASS__, 'rest_poll' ) );
		$r( '/support/chat/typing', 'POST', array( __CLASS__, 'rest_typing' ) );
		// مشاهده‌ی فقط‌خواندنی گفتگوها توسط خود فروشنده
		$r( '/support/convs', 'GET', array( __CLASS__, 'rest_convs' ) );
		$r( '/support/conv', 'POST', array( __CLASS__, 'rest_conv' ) );
		// v1.27.0 — سایت‌های مجهز به افزونهٔ «مدیر»: آدرس جستجوی سفارش را اعلام می‌کنند تا پشتیبان بتواند سفارش‌های همان سایت را هم جستجو کند
		$r( '/support/orders-hook', 'POST', array( __CLASS__, 'rest_orders_hook' ) );
	}

	protected static function body( WP_REST_Request $req ) {
		$j = $req->get_json_params();
		return is_array( $j ) ? $j : (array) $req->get_params();
	}

	protected static function out( $res ) {
		if ( is_array( $res ) && isset( $res['ok'] ) && ! $res['ok'] ) {
			return new WP_Error( 'dastyar_svc', (string) ( $res['msg'] ?? 'خطا' ), array( 'status' => 400 ) );
		}
		return rest_ensure_response( $res );
	}

	public static function rest_services( WP_REST_Request $req ) {
		return rest_ensure_response( Dastyar_Services::api_payload( Dastyar_Rest::$vendor_id ) );
	}

	/** v1.28.0 — چند سایت با یک کلید: آدرس جستجو به‌ازای هر دامنه نگهداری می‌شود؛ اتصال از افزونهٔ «مدیر» چت/تلفن را بدون خرید و بدون انقضا فعال می‌کند */
	public static function hooks_of( $uid ) {
		$h = get_user_meta( (int) $uid, '_dastyar_orders_hooks', true );
		$h = is_array( $h ) ? $h : array();
		$old = (string) get_user_meta( (int) $uid, '_dastyar_orders_hook', true );
		if ( $old ) {
			$k = strtolower( preg_replace( '/^www\./', '', (string) wp_parse_url( $old, PHP_URL_HOST ) ) );
			if ( $k && empty( $h[ $k ] ) ) {
				$h[ $k ] = array( 'url' => $old, 'modir' => 0 );
			}
		}
		return $h;
	}

	/** آیا این فروشنده سایتِ متصل از «مدیر» دارد (و قابلیت خودکار روشن است)؟ */
	public static function has_modir_site( $uid ) {
		if ( 'no' === get_option( 'dastyar_modir_autogrant', 'yes' ) ) {
			return false;
		}
		foreach ( self::hooks_of( $uid ) as $h ) {
			if ( ! empty( $h['modir'] ) ) {
				return true;
			}
		}
		return false;
	}

	public static function rest_orders_hook( WP_REST_Request $req ) {
		$b    = self::body( $req );
		$uid  = Dastyar_Rest::$vendor_id;
		$url  = esc_url_raw( (string) ( $b['url'] ?? '' ) );
		$norm = function ( $h ) {
			return strtolower( preg_replace( '/^www\./', '', (string) $h ) );
		};
		$hooks = self::hooks_of( $uid );
		delete_user_meta( $uid, '_dastyar_orders_hook' );
		$site = $norm( wp_parse_url( (string) ( $b['site'] ?? $req->get_header( 'x_dastyar_site' ) ), PHP_URL_HOST ) );
		if ( '' === $url ) {
			if ( $site ) {
				unset( $hooks[ $site ] );
			} else {
				$hooks = array();
			}
			update_user_meta( $uid, '_dastyar_orders_hooks', $hooks );
			return rest_ensure_response( array( 'ok' => true, 'cleared' => true ) );
		}
		$h = $norm( wp_parse_url( $url, PHP_URL_HOST ) );
		if ( '' === $h || ( '' !== $site && $h !== $site ) ) {
			return new WP_Error( 'dastyar_hook_host', 'آدرس جستجوی سفارش باید روی دامنهٔ همین سایت باشد.', array( 'status' => 400 ) );
		}
		if ( count( $hooks ) >= 30 && empty( $hooks[ $h ] ) ) {
			return new WP_Error( 'dastyar_hook_max', 'تعداد سایت‌های متصل به این حساب به سقف رسیده است.', array( 'status' => 400 ) );
		}
		$hooks[ $h ] = array(
			'url'   => $url,
			'name'  => sanitize_text_field( (string) ( $b['name'] ?? '' ) ),
			'modir' => ( 'modir' === ( $b['source'] ?? '' ) ) ? 1 : 0,
			'at'    => time(),
		);
		update_user_meta( $uid, '_dastyar_orders_hooks', $hooks );
		return rest_ensure_response( array( 'ok' => true, 'auto' => self::has_modir_site( $uid ), 'sites' => count( $hooks ) ) );
	}

	/** جستجوی سفارش روی همهٔ سایت‌های متصل فروشنده (افزونهٔ «مدیر») با امضای HMAC؛ سایتِ همین گفتگو اول؛ خطا ← فقط خالی */
	protected static function remote_orders( $vendor_id, $q, $conv_site = '' ) {
		$hooks = self::hooks_of( $vendor_id );
		$key   = $hooks ? (string) Dastyar::instance()->vendors->raw_key( (int) $vendor_id ) : '';
		if ( ! $hooks || '' === $key ) {
			return array();
		}
		$first = strtolower( preg_replace( '/^www\./', '', (string) wp_parse_url( (string) $conv_site, PHP_URL_HOST ) ) );
		if ( $first && isset( $hooks[ $first ] ) ) {
			$hooks = array( $first => $hooks[ $first ] ) + $hooks;
		}
		$out = array();
		foreach ( array_slice( $hooks, 0, 8, true ) as $host => $hk ) {
			$out = array_merge( $out, self::remote_orders_one( $vendor_id, $q, (string) $hk['url'], $key, $host, (string) ( $hk['name'] ?? '' ) ) );
			if ( count( $out ) >= 12 ) {
				break;
			}
		}
		return $out;
	}

	public static $remote_notes = array();

	protected static function remote_orders_one( $vendor_id, $q, $url, $key, $host, $name ) {
		$ts  = time();
		$res = wp_safe_remote_get( add_query_arg( 'q', rawurlencode( $q ), $url ), array(
			'timeout' => 15,
			'headers' => array( 'X-Dastyar-Ts' => (string) $ts, 'X-Dastyar-Sig' => hash_hmac( 'sha256', $ts . '|' . $q, $key ) ),
		) );
		if ( is_wp_error( $res ) ) {
			self::$remote_notes[] = $host . ': ' . $res->get_error_message();
			return array();
		}
		if ( 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			$why = (int) wp_remote_retrieve_response_code( $res );
			$why .= 403 === $why ? ' (امضا/کلید نامعتبر است یا فایروال سایت درخواست را بسته؛ در سایت، «اتصال به دستیار» را دوباره ذخیره کنید)' : ( 404 === $why ? ' (مسیر پیدا نشد؛ مدیر ۵.۶.۱ یا بالاتر روی آن سایت فعال نیست یا لایسنس قفل است)' : '' );
			self::$remote_notes[] = $host . ': HTTP ' . $why;
			return array();
		}
		$j    = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( ! is_array( $j ) ) {
			self::$remote_notes[] = $host . ': پاسخ نامعتبر (احتمالاً کش یا افزونهٔ امنیتی)';
			return array();
		}
		$shop = $name ?: $host;
		$out  = array();
		foreach ( array_slice( (array) ( $j['orders'] ?? array() ), 0, 8 ) as $o ) {
			if ( ! is_array( $o ) ) {
				continue;
			}
			$out[] = array(
				'id' => 0, 'remote' => true,
				'number' => sanitize_text_field( (string) ( $o['number'] ?? '' ) ), 'status' => sanitize_text_field( (string) ( $o['status'] ?? '' ) ),
				'sk' => '', 'date' => sanitize_text_field( (string) ( $o['date'] ?? '' ) ), 'name' => sanitize_text_field( (string) ( $o['name'] ?? '' ) ),
				'phone' => sanitize_text_field( (string) ( $o['phone'] ?? '' ) ), 'total' => sanitize_text_field( (string) ( $o['total'] ?? '' ) ),
				'items' => array_slice( array_map( 'sanitize_text_field', (array) ( $o['items'] ?? array() ) ), 0, 5 ), 'more' => (int) ( $o['more'] ?? 0 ),
				'vorder' => '', 'vendor' => $shop,
				'track' => sanitize_text_field( (string) ( $o['track'] ?? '' ) ), 'carrier' => sanitize_text_field( (string) ( $o['carrier'] ?? '' ) ), 'edit' => '',
			);
		}
		return $out;
	}

	public static function rest_buy( WP_REST_Request $req ) {
		$b = self::body( $req );
		return self::out( Dastyar_Services::buy( Dastyar_Rest::$vendor_id, (string) ( $b['svc'] ?? '' ), (string) ( $b['site'] ?? '' ), (int) ( $b['qty'] ?? 1 ), (string) ( $b['note'] ?? '' ) ) );
	}

	public static function rest_opt_new( WP_REST_Request $req ) {
		$b = self::body( $req );
		return self::out( Dastyar_Services::opt_new( Dastyar_Rest::$vendor_id, (string) ( $b['title'] ?? '' ), (string) ( $b['desc'] ?? '' ), (string) ( $b['site'] ?? '' ) ) );
	}

	public static function rest_opt_cancel( WP_REST_Request $req ) {
		$b = self::body( $req );
		return self::out( Dastyar_Services::opt_cancel( Dastyar_Rest::$vendor_id, (int) ( $b['rid'] ?? 0 ) ) );
	}

	public static function rest_opt_pay( WP_REST_Request $req ) {
		$b = self::body( $req );
		return self::out( Dastyar_Services::opt_pay( Dastyar_Rest::$vendor_id, (int) ( $b['rid'] ?? 0 ) ) );
	}

	/** پیکربندی ویجت سایت فروشنده: کدام حباب‌ها فعال‌اند و تا چه زمانی */
	public static function config_for( $uid ) {
		$chat  = Dastyar_Services::feature_state( $uid, 'chat' );
		$phone = Dastyar_Services::feature_state( $uid, 'phone' );
		return array(
			'chat'   => array( 'active' => (bool) $chat['active'], 'until' => (int) $chat['until'] ),
			'phone'  => array( 'active' => (bool) ( $phone['active'] && '' !== $phone['phone'] ), 'number' => (string) $phone['phone'], 'until' => (int) $phone['until'] ),
			'online' => self::agents_online(),
			'sched'  => self::schedule_for_widget(),
			'now'    => time(),
		);
	}

	/** پاسخ‌هایی که نباید هیچ‌جا کش شوند (کش صفحه/CDN روی مرکز نباید وضعیت قدیمی بدهد) */
	protected static function nocache( $res ) {
		$res = rest_ensure_response( $res );
		if ( method_exists( $res, 'header' ) ) {
			$res->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0' );
			$res->header( 'X-LiteSpeed-Cache-Control', 'no-cache' );
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		return $res;
	}

	public static function rest_config( WP_REST_Request $req ) {
		return self::nocache( self::config_for( Dastyar_Rest::$vendor_id ) );
	}

	public static function agents_online() {
		return ( time() - (int) get_transient( 'dastyar_agents_seen' ) ) < 30;
	}

	/* ------------------------------------------------------------------
	 * منطق چت (سمت بازدیدکننده)
	 * ---------------------------------------------------------------- */

	protected static function chat_guard( $uid ) {
		self::maybe_install();
		$st = Dastyar_Services::feature_state( $uid, 'chat' );
		if ( ! $st['active'] ) {
			return new WP_Error( 'dastyar_chat_inactive', 'چت پشتیبانی برای این فروشگاه فعال نیست.', array( 'status' => 403 ) );
		}
		return $st;
	}

	protected static function find_conv( $uid, $visitor ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t_conv() . ' WHERE vendor_id=%d AND visitor=%s LIMIT 1', (int) $uid, $visitor ) ); // phpcs:ignore
	}

	protected static function clean_visitor( $v ) {
		$v = (string) $v;
		return preg_match( '/^[A-Za-z0-9]{12,40}$/', $v ) ? $v : '';
	}

	protected static function touch_page( $conv, $page_url, $page_title ) {
		global $wpdb;
		$upd = array( 'visitor_seen' => time() );
		if ( '' !== $page_url && $page_url !== $conv->page_url ) {
			$upd['page_url'] = $page_url;
		}
		if ( '' !== $page_title && $page_title !== $conv->page_title ) {
			$upd['page_title'] = $page_title;
		}
		$wpdb->update( self::t_conv(), $upd, array( 'id' => (int) $conv->id ) );
	}

	public static function messages_after( $conv_id, $after, $names = false ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id,sender,agent_id,body,att,created_at FROM ' . self::t_msg() . ' WHERE conv_id=%d AND id>%d ORDER BY id ASC LIMIT 200', (int) $conv_id, (int) $after ) ); // phpcs:ignore
		$out  = array();
		foreach ( (array) $rows as $m ) {
			$row = array( 'id' => (int) $m->id, 'from' => 'a' === $m->sender ? 'a' : 'v', 'body' => (string) $m->body, 'att' => Dastyar_Attach::clean( json_decode( (string) $m->att, true ) ), 't' => strtotime( $m->created_at . ' UTC' ) ?: time() );
			if ( $names && 'a' === $m->sender ) {
				$au           = (int) $m->agent_id ? get_userdata( (int) $m->agent_id ) : null;
				$row['agent'] = $au ? $au->display_name : 'پشتیبان';
			}
			$out[] = $row;
		}
		return $out;
	}

	public static function rest_send( WP_REST_Request $req ) {
		global $wpdb;
		$uid = Dastyar_Rest::$vendor_id;
		$g   = self::chat_guard( $uid );
		if ( is_wp_error( $g ) ) {
			return $g;
		}
		$b       = self::body( $req );
		$visitor = self::clean_visitor( $b['visitor'] ?? '' );
		$msg     = trim( wp_strip_all_tags( (string) ( $b['message'] ?? '' ) ) );
		list( $files, $ferr ) = ! empty( $b['att'] ) ? Dastyar_Attach::from_base64( $b['att'] ) : array( array(), '' );
		if ( '' === $visitor || ( '' === $msg && ! $files ) ) {
			return new WP_Error( 'dastyar_chat_bad', $ferr ?: 'پیام یا شناسه بازدیدکننده نامعتبر است.', array( 'status' => 400 ) );
		}
		$msg = mb_substr( $msg, 0, 1000 );
		$rl  = 'dsc_rl_' . $uid . '_' . $visitor;
		$n   = (int) get_transient( $rl );
		if ( $n >= 15 ) {
			return new WP_Error( 'dastyar_chat_rate', 'تعداد پیام‌ها زیاد است؛ کمی صبر کنید.', array( 'status' => 429 ) );
		}
		set_transient( $rl, $n + 1, 60 );

		$role  = in_array( ( $b['role'] ?? '' ), array_keys( self::roles() ), true ) ? (string) $b['role'] : 'guest';
		$name  = mb_substr( sanitize_text_field( (string) ( $b['name'] ?? '' ) ), 0, 60 );
		$page  = mb_substr( esc_url_raw( (string) ( $b['page_url'] ?? '' ) ), 0, 500 );
		$title = mb_substr( sanitize_text_field( (string) ( $b['page_title'] ?? '' ) ), 0, 190 );
		$site  = (string) Dastyar::instance()->vendors->site_url( $uid );
		$now   = gmdate( 'Y-m-d H:i:s' );

		$conv = self::find_conv( $uid, $visitor );
		if ( ! $conv ) {
			$wpdb->insert( self::t_conv(), array(
				'vendor_id' => $uid, 'visitor' => $visitor, 'name' => $name ?: 'مهمان', 'role' => $role, 'site' => mb_substr( $site, 0, 250 ),
				'page_url' => $page, 'page_title' => $title, 'status' => 'open', 'unread_agent' => 1, 'created_at' => $now, 'last_at' => $now, 'visitor_seen' => time(),
			) );
			$cid = (int) $wpdb->insert_id;
		} else {
			$cid = (int) $conv->id;
			$wpdb->update( self::t_conv(), array(
				'name' => $name ?: $conv->name, 'role' => $role, 'site' => mb_substr( $site, 0, 250 ), 'page_url' => $page ?: $conv->page_url, 'page_title' => $title ?: $conv->page_title,
				'status' => 'open', 'unread_agent' => (int) $conv->unread_agent + 1, 'last_at' => $now, 'visitor_seen' => time(),
			), array( 'id' => $cid ) );
		}
		$wpdb->insert( self::t_msg(), array( 'conv_id' => $cid, 'sender' => 'v', 'agent_id' => 0, 'body' => $msg, 'att' => $files ? wp_json_encode( $files ) : null, 'created_at' => $now ) );
		delete_transient( 'dastyar_chat_unread' );
		return rest_ensure_response( array(
			'ok'       => true,
			'messages' => self::messages_after( $cid, (int) ( $b['after'] ?? 0 ) ),
			'online'   => self::agents_online(),
			'att_err'  => $ferr,
		) );
	}

	public static function rest_poll( WP_REST_Request $req ) {
		$uid = Dastyar_Rest::$vendor_id;
		$g   = self::chat_guard( $uid );
		if ( is_wp_error( $g ) ) {
			return $g;
		}
		$b       = self::body( $req );
		$visitor = self::clean_visitor( $b['visitor'] ?? '' );
		$conv    = $visitor ? self::find_conv( $uid, $visitor ) : null;
		if ( ! $conv ) {
			return rest_ensure_response( array( 'ok' => true, 'messages' => array(), 'online' => self::agents_online(), 'closed' => false ) );
		}
		self::touch_page( $conv, mb_substr( esc_url_raw( (string) ( $b['page_url'] ?? '' ) ), 0, 500 ), mb_substr( sanitize_text_field( (string) ( $b['page_title'] ?? '' ) ), 0, 190 ) );
		return rest_ensure_response( array(
			'ok'       => true,
			'messages' => self::messages_after( (int) $conv->id, (int) ( $b['after'] ?? 0 ) ),
			'online'   => self::agents_online(),
			'closed'   => 'closed' === $conv->status,
			'typing'   => ( time() - (int) $conv->agent_typing ) < 6,
			'seen'     => 0 === (int) $conv->unread_agent,
		) );
	}

	public static function rest_typing( WP_REST_Request $req ) {
		global $wpdb;
		$uid = Dastyar_Rest::$vendor_id;
		$g   = self::chat_guard( $uid );
		if ( is_wp_error( $g ) ) {
			return $g;
		}
		$b       = self::body( $req );
		$visitor = self::clean_visitor( $b['visitor'] ?? '' );
		$conv    = $visitor ? self::find_conv( $uid, $visitor ) : null;
		if ( $conv ) {
			$wpdb->update( self::t_conv(), array( 'visitor_typing' => time(), 'visitor_seen' => time() ), array( 'id' => (int) $conv->id ) );
		}
		return rest_ensure_response( array( 'ok' => true, 'typing' => $conv ? ( time() - (int) $conv->agent_typing ) < 6 : false ) );
	}

	/* ------------------------------------------------------------------
	 * مشاهده‌ی گفتگوها توسط فروشنده (فقط خواندنی)
	 * ---------------------------------------------------------------- */

	public static function vendor_list( $uid ) {
		global $wpdb;
		self::maybe_install();
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT c.*, (SELECT body FROM ' . self::t_msg() . ' m WHERE m.conv_id=c.id ORDER BY m.id DESC LIMIT 1) AS last_body, (SELECT COUNT(*) FROM ' . self::t_msg() . ' m2 WHERE m2.conv_id=c.id) AS cnt FROM ' . self::t_conv() . ' c WHERE c.vendor_id=%d AND c.last_at > %s ORDER BY c.last_at DESC LIMIT 300', (int) $uid, gmdate( 'Y-m-d H:i:s', time() - self::window_days() * DAY_IN_SECONDS ) ) ); // phpcs:ignore
		$out  = array();
		foreach ( (array) $rows as $c ) {
			$out[] = array(
				'id' => (int) $c->id, 'role' => (string) $c->role, 'name' => (string) $c->name, 'site' => (string) $c->site,
				'host' => (string) wp_parse_url( $c->site, PHP_URL_HOST ), 'page_title' => (string) $c->page_title, 'page_url' => (string) $c->page_url,
				'last' => '' !== trim( (string) $c->last_body ) ? mb_substr( (string) $c->last_body, 0, 70 ) : 'پیوست (عکس/ویدیو/ویس)', 'count' => (int) $c->cnt, 'status' => (string) $c->status,
				't' => strtotime( $c->last_at . ' UTC' ), 'live' => ( time() - (int) $c->visitor_seen ) < 25,
			);
		}
		return array( 'convs' => $out, 'roles' => self::roles(), 'retention' => self::retention_days() );
	}

	public static function vendor_thread( $uid, $cid, $after = 0 ) {
		global $wpdb;
		self::maybe_install();
		$conv = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t_conv() . ' WHERE id=%d AND vendor_id=%d', (int) $cid, (int) $uid ) ); // phpcs:ignore
		if ( ! $conv ) {
			return null;
		}
		return array(
			'conv'     => array(
				'id' => (int) $conv->id, 'name' => (string) $conv->name, 'role' => (string) $conv->role, 'site' => (string) $conv->site,
				'host' => (string) wp_parse_url( $conv->site, PHP_URL_HOST ), 'page_title' => (string) $conv->page_title, 'page_url' => (string) $conv->page_url,
				'status' => (string) $conv->status, 'live' => ( time() - (int) $conv->visitor_seen ) < 25,
			),
			'messages' => self::messages_after( (int) $conv->id, (int) $after, true ),
			'roles'    => self::roles(),
		);
	}

	public static function rest_convs( WP_REST_Request $req ) {
		return rest_ensure_response( array_merge( array( 'ok' => true ), self::vendor_list( Dastyar_Rest::$vendor_id ) ) );
	}

	public static function rest_conv( WP_REST_Request $req ) {
		$b = self::body( $req );
		$r = self::vendor_thread( Dastyar_Rest::$vendor_id, (int) ( $b['id'] ?? 0 ), (int) ( $b['after'] ?? 0 ) );
		if ( ! $r ) {
			return new WP_Error( 'dastyar_chat_nf', 'گفتگو پیدا نشد.', array( 'status' => 404 ) );
		}
		return rest_ensure_response( array_merge( array( 'ok' => true ), $r ) );
	}

	/** ajax پنل فروشنده در سایت مرکز (فقط‌خواندنی) */
	public static function vendor_ajax() {
		check_ajax_referer( 'dastyar_vchats', 'n' );
		$uid = get_current_user_id();
		if ( ! $uid || ! Dastyar::instance()->vendors->is_vendor( $uid ) ) {
			wp_send_json_error( 'forbidden', 403 );
		}
		$op = sanitize_key( wp_unslash( $_POST['op'] ?? '' ) );
		if ( 'thread' === $op ) {
			$r = self::vendor_thread( $uid, (int) ( $_POST['conv'] ?? 0 ), (int) ( $_POST['after'] ?? 0 ) );
			if ( ! $r ) {
				wp_send_json_error( 'not_found', 404 );
			}
			wp_send_json_success( $r );
		}
		wp_send_json_success( self::vendor_list( $uid ) );
	}

	/* ------------------------------------------------------------------
	 * دسترسی پشتیبان‌ها
	 * ---------------------------------------------------------------- */

	public static function is_admin_user( $uid = 0 ) {
		$uid = $uid ?: get_current_user_id();
		return $uid && user_can( $uid, 'manage_woocommerce' );
	}

	/* ------------------------------------------------------------------
	 * نقش «دستیار پشتیبان»
	 * ---------------------------------------------------------------- */

	public static function ensure_role() {
		if ( get_option( 'dastyar_support_role_v' ) === '1' && get_role( self::ROLE ) ) {
			return;
		}
		add_role( self::ROLE, 'دستیار پشتیبان', array( 'read' => true ) );
		update_option( 'dastyar_support_role_v', '1', false );
	}

	public static function has_role( $uid = 0 ) {
		$uid = $uid ?: get_current_user_id();
		$u   = $uid ? get_userdata( $uid ) : null;
		return $u && in_array( self::ROLE, (array) $u->roles, true );
	}

	/** نقش پشتیبان که مدیر فروشگاه نیست (محدودشده در پیشخوان) */
	protected static function is_locked() {
		return self::has_role() && ! self::is_admin_user();
	}

	public static function support_url() {
		return admin_url( 'admin.php?page=' . self::PAGE );
	}

	public static function login_redirect( $to, $requested, $user ) {
		if ( $user instanceof WP_User && in_array( self::ROLE, (array) $user->roles, true ) && ! user_can( $user, 'manage_woocommerce' ) ) {
			return self::support_url();
		}
		return $to;
	}

	public static function lock_admin() {
		if ( ! self::is_locked() || ( defined( 'DOING_AJAX' ) && DOING_AJAX ) ) {
			return;
		}
		global $pagenow;
		if ( in_array( $pagenow, array( 'admin-ajax.php', 'admin-post.php' ), true ) ) {
			return;
		}
		if ( 'admin.php' === $pagenow && in_array( sanitize_key( (string) ( $_GET['page'] ?? '' ) ), (array) apply_filters( 'dastyar_support_allowed_pages', array( self::PAGE ) ), true ) ) { // phpcs:ignore
			return;
		}
		wp_safe_redirect( self::support_url() );
		exit;
	}

	public static function strip_menu() {
		if ( ! self::is_locked() ) {
			return;
		}
		global $menu, $submenu;
		foreach ( (array) $menu as $k => $m ) {
			if ( ( $m[2] ?? '' ) !== self::PAGE ) {
				unset( $menu[ $k ] );
			}
		}
		$keep = isset( $submenu[ self::PAGE ] ) ? $submenu[ self::PAGE ] : array();
		$submenu = array();
		if ( $keep ) {
			$submenu[ self::PAGE ] = $keep;
		}
	}

	public static function admin_bar( $show ) {
		return self::is_locked() ? false : $show;
	}

	public static function wc_allow( $prevent ) {
		return self::has_role() ? false : $prevent;
	}

	public static function body_class( $c ) {
		return self::is_locked() ? $c . ' dsc-locked' : $c;
	}

	/** آیا کاربر در لیست پشتیبان‌های حداقل یک بسته چت تعریف شده است؟ */
	public static function is_agent( $uid = 0 ) {
		$uid = $uid ?: get_current_user_id();
		if ( ! $uid ) {
			return false;
		}
		if ( self::is_admin_user( $uid ) || self::has_role( $uid ) ) {
			return true;
		}
		foreach ( Dastyar_Services::all() as $svc ) {
			if ( 'chat' === ( $svc['feature'] ?? '' ) && in_array( (int) $uid, array_map( 'intval', (array) $svc['agents'] ), true ) ) {
				return true;
			}
		}
		return false;
	}

	/** آیا این پشتیبان اجازه دیدن گفتگوی این فروشنده را دارد؟ */
	protected static function can_see( $vendor_id, $uid = 0 ) {
		static $cache = array();
		$uid = $uid ?: get_current_user_id();
		if ( self::is_admin_user( $uid ) || self::has_role( $uid ) ) {
			return true;
		}
		$k = $vendor_id . ':' . $uid;
		if ( ! isset( $cache[ $k ] ) ) {
			$st          = Dastyar_Services::feature_state( $vendor_id, 'chat' );
			$cache[ $k ] = in_array( (int) $uid, array_map( 'intval', (array) $st['agents'] ), true );
		}
		return $cache[ $k ];
	}

	/* ------------------------------------------------------------------
	 * منو و کنسول
	 * ---------------------------------------------------------------- */

	public static function unread_count() {
		global $wpdb;
		$c = get_transient( 'dastyar_chat_unread' );
		if ( false === $c ) {
			$c = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::t_conv() . " WHERE unread_agent>0 AND status='open'" ); // phpcs:ignore
			set_transient( 'dastyar_chat_unread', $c, 20 );
		}
		return (int) $c;
	}

	/** سنجاق‌های شخصیِ پشتیبانِ واردشده (شناسهٔ گفتگوها) */
	public static function pins() {
		$p = get_user_meta( get_current_user_id(), '_dastyar_pinned_convs', true );
		return is_array( $p ) ? array_values( array_unique( array_map( 'intval', $p ) ) ) : array();
	}

	public static function admin_menu() {
		if ( ! self::is_agent() ) {
			return;
		}
		self::maybe_install();
		$n   = self::unread_count();
		$lbl = 'چت زنده' . ( $n ? ' <span class="awaiting-mod count-' . $n . '"><span class="pending-count">' . $n . '</span></span>' : '' );
		add_menu_page( 'چت زنده پشتیبانی', $lbl, 'read', self::PAGE, array( __CLASS__, 'page' ), 'dashicons-format-chat', 3 );
		add_submenu_page( self::PAGE, 'گفتگوها', 'گفتگوها', 'read', self::PAGE, array( __CLASS__, 'page' ) );
		if ( self::is_admin_user() ) {
			add_submenu_page( self::PAGE, 'تنظیمات چت و ساعت پاسخگویی', 'تنظیمات و ساعت کاری', 'manage_woocommerce', self::SET, array( __CLASS__, 'settings_page' ) );
		}
	}

	public static function ajax() {
		check_ajax_referer( 'dastyar_support', 'n' );
		if ( ! self::is_agent() ) {
			wp_send_json_error( 'forbidden', 403 );
		}
		self::maybe_install();
		global $wpdb;
		set_transient( 'dastyar_agents_seen', time(), 120 );
		$op = sanitize_key( wp_unslash( $_POST['op'] ?? '' ) );

		if ( 'list' === $op ) {
			$rows = $wpdb->get_results( 'SELECT c.*, (SELECT body FROM ' . self::t_msg() . ' m WHERE m.conv_id=c.id ORDER BY m.id DESC LIMIT 1) AS last_body FROM ' . self::t_conv() . " c WHERE c.last_at > (UTC_TIMESTAMP() - INTERVAL " . (int) self::window_days() . " DAY) ORDER BY c.last_at DESC LIMIT 300" ); // phpcs:ignore
			$out  = array();
			$pins = self::pins();
			$have = array_map( 'intval', wp_list_pluck( (array) $rows, 'id' ) );
			if ( $pins && array_diff( $pins, $have ) ) { // v1.29.0 — گفتگوی سنجاق‌شده حتی خارج از بازهٔ نمایش هم بماند
				$extra = $wpdb->get_results( 'SELECT c.*, (SELECT body FROM ' . self::t_msg() . ' m WHERE m.conv_id=c.id ORDER BY m.id DESC LIMIT 1) AS last_body FROM ' . self::t_conv() . ' c WHERE c.id IN (' . implode( ',', array_map( 'intval', array_diff( $pins, $have ) ) ) . ')' ); // phpcs:ignore
				$rows  = array_merge( (array) $rows, (array) $extra );
			}
			foreach ( (array) $rows as $c ) {
				if ( ! self::can_see( (int) $c->vendor_id ) ) {
					continue;
				}
				$out[] = array(
					'pin' => in_array( (int) $c->id, $pins, true ),
					'id' => (int) $c->id, 'role' => (string) $c->role, 'name' => (string) $c->name, 'site' => (string) $c->site,
					'host' => (string) wp_parse_url( $c->site, PHP_URL_HOST ), 'page_title' => (string) $c->page_title, 'page_url' => (string) $c->page_url,
					'last' => mb_substr( (string) $c->last_body, 0, 70 ), 'unread' => (int) $c->unread_agent, 'status' => (string) $c->status,
					't' => strtotime( $c->last_at . ' UTC' ), 'live' => ( time() - (int) $c->visitor_seen ) < 25, 'typing' => ( time() - (int) $c->visitor_typing ) < 6,
				);
			}
			wp_send_json_success( array( 'convs' => $out, 'roles' => self::roles() ) );
		}

		if ( 'osearch' === $op ) {
			$q      = (string) wp_unslash( $_POST['q'] ?? '' );
			$orders = self::order_search( $q );
			$cid0   = (int) ( $_POST['conv'] ?? 0 ); // v1.27.0 — گفتگوی بازِ پشتیبان ← فروشندهٔ آن ← سفارش‌های سایت خودش
			$c0     = $cid0 ? $wpdb->get_row( $wpdb->prepare( 'SELECT vendor_id, site FROM ' . self::t_conv() . ' WHERE id=%d', $cid0 ) ) : null; // phpcs:ignore
			$q2 = trim( strtr( $q, array( '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9' ) ) );
			if ( mb_strlen( ltrim( $q2, '#' ) ) >= 2 ) {
				if ( $c0 && self::can_see( (int) $c0->vendor_id ) ) {
					$orders = array_merge( self::remote_orders( (int) $c0->vendor_id, ltrim( $q2, '#' ), (string) $c0->site ), $orders );
				} else {
					// v1.28.1 — بدون گفتگوی باز: همهٔ حساب‌هایی که سایتِ متصل از «مدیر» دارند
					foreach ( get_users( array( 'meta_key' => '_dastyar_orders_hooks', 'fields' => 'ID', 'number' => 5 ) ) as $vid ) { // phpcs:ignore
						if ( self::can_see( (int) $vid ) && self::has_modir_site( (int) $vid ) ) {
							$orders = array_merge( self::remote_orders( (int) $vid, ltrim( $q2, '#' ) ), $orders );
						}
					}
				}
			}
			wp_send_json_success( array( 'orders' => $orders, 'notes' => array_slice( self::$remote_notes, 0, 8 ) ) );
		}

		$cid  = (int) ( $_POST['conv'] ?? 0 );
		$conv = $cid ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t_conv() . ' WHERE id=%d', $cid ) ) : null; // phpcs:ignore
		if ( ! $conv || ! self::can_see( (int) $conv->vendor_id ) ) {
			wp_send_json_error( 'not_found', 404 );
		}

		if ( 'pin' === $op ) {
			$pins = array_values( array_diff( self::pins(), array( $cid ) ) );
			if ( ! empty( $_POST['on'] ) ) {
				array_unshift( $pins, $cid );
			}
			update_user_meta( get_current_user_id(), '_dastyar_pinned_convs', array_slice( $pins, 0, 30 ) );
			wp_send_json_success( array( 'pin' => ! empty( $_POST['on'] ) ) );
		}

		if ( 'typing' === $op ) {
			$wpdb->update( self::t_conv(), array( 'agent_typing' => time() ), array( 'id' => $cid ) );
			wp_send_json_success( array( 'typing' => ( time() - (int) $conv->visitor_typing ) < 6 ) );
		}

		if ( 'send' === $op ) {
			$body = mb_substr( trim( wp_strip_all_tags( (string) wp_unslash( $_POST['body'] ?? '' ) ) ), 0, 1000 );
			list( $files, $ferr ) = Dastyar_Attach::from_request();
			if ( '' !== $body || $files ) {
				$wpdb->insert( self::t_msg(), array( 'conv_id' => $cid, 'sender' => 'a', 'agent_id' => get_current_user_id(), 'body' => $body, 'att' => $files ? wp_json_encode( $files ) : null, 'created_at' => gmdate( 'Y-m-d H:i:s' ) ) );
				$wpdb->update( self::t_conv(), array( 'last_at' => gmdate( 'Y-m-d H:i:s' ), 'unread_agent' => 0, 'agent_typing' => 0, 'status' => 'open', 'agent_id' => $conv->agent_id ?: get_current_user_id() ), array( 'id' => $cid ) );
				delete_transient( 'dastyar_chat_unread' );
			}
		} elseif ( 'close' === $op ) {
			$wpdb->update( self::t_conv(), array( 'status' => 'closed', 'unread_agent' => 0 ), array( 'id' => $cid ) );
			delete_transient( 'dastyar_chat_unread' );
		}

		// thread (و پاسخ send/close هم thread را برمی‌گرداند)
		$after = (int) ( $_POST['after'] ?? 0 );
		if ( 'send' === $op ) {
			$after = (int) ( $_POST['after'] ?? 0 );
		}
		$conv = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t_conv() . ' WHERE id=%d', $cid ) ); // phpcs:ignore
		if ( (int) $conv->unread_agent > 0 ) {
			$wpdb->update( self::t_conv(), array( 'unread_agent' => 0 ), array( 'id' => $cid ) );
			delete_transient( 'dastyar_chat_unread' );
		}
		$u    = get_userdata( (int) $conv->vendor_id );
		$shop = (string) get_user_meta( (int) $conv->vendor_id, '_dastyar_shop_name', true );
		wp_send_json_success( array(
			'conv'     => array(
				'id' => $cid, 'name' => (string) $conv->name, 'role' => (string) $conv->role, 'site' => (string) $conv->site,
				'host' => (string) wp_parse_url( $conv->site, PHP_URL_HOST ), 'page_title' => (string) $conv->page_title, 'page_url' => (string) $conv->page_url,
				'status' => (string) $conv->status, 'live' => ( time() - (int) $conv->visitor_seen ) < 25,
				'typing' => ( time() - (int) $conv->visitor_typing ) < 6,
				'vendor' => $shop ?: ( $u ? $u->display_name : '' ),
			),
			'messages' => self::messages_after( $cid, $after ),
			'roles'    => self::roles(),
			'att_err'  => isset( $ferr ) ? (string) $ferr : '',
		) );
	}

	/** جستجوی زنده‌ی سفارش برای پشتیبان: شماره سفارش، موبایل/تلفن، نام مشتری یا کد رهگیری */
	public static function order_search( $q ) {
		$q = trim( strtr( $q, array( '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9', '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9' ) ) );
		$q = preg_replace( '/\s+/', ' ', ltrim( $q, '#' ) );
		if ( mb_strlen( $q ) < 2 || ! function_exists( 'wc_get_order' ) ) {
			return array();
		}
		$ids = array();
		if ( ctype_digit( $q ) && (int) $q > 0 ) {
			$ids[] = (int) $q;
		}
		if ( function_exists( 'wc_order_search' ) ) {
			$ids = array_merge( $ids, array_map( 'intval', (array) wc_order_search( $q ) ) );
		}
		if ( function_exists( 'wc_get_orders' ) ) {
			foreach ( (array) wc_get_orders( array( 'limit' => 5, 'return' => 'ids', 'meta_query' => array( 'relation' => 'OR', array( 'key' => '_dastyar_tracking_code', 'value' => $q, 'compare' => 'LIKE' ), array( 'key' => '_dastyar_remote_order_number', 'value' => $q, 'compare' => 'LIKE' ), array( 'key' => '_dastyar_remote_order_id', 'value' => $q, 'compare' => 'LIKE' ) ) ) ) as $oid ) { // phpcs:ignore
				$ids[] = (int) $oid;
			}
		}
		$out  = array();
		$show = self::is_admin_user();
		foreach ( array_slice( array_values( array_unique( $ids ) ), 0, 30 ) as $id ) {
			$o = wc_get_order( $id );
			if ( ! $o instanceof WC_Order || 'shop_order' !== $o->get_type() || 'service' === (string) $o->get_meta( '_dastyar_svc_kind' ) ) {
				continue;
			}
			$items = array();
			foreach ( $o->get_items() as $it ) {
				$items[] = $it->get_name() . ' × ' . $it->get_quantity();
			}
			$d     = $o->get_date_created();
			$out[] = array(
				'id'      => (int) $o->get_id(),
				'number'  => (string) $o->get_order_number(),
				'status'  => wc_get_order_status_name( $o->get_status() ),
				'sk'      => (string) $o->get_status(),
				'date'    => $d ? Dastyar_Jalali::dt( $d->getTimestamp(), 'Y/m/d H:i' ) : '',
				'name'    => trim( $o->get_billing_first_name() . ' ' . $o->get_billing_last_name() ) ?: trim( $o->get_shipping_first_name() . ' ' . $o->get_shipping_last_name() ),
				'phone'   => (string) $o->get_billing_phone(),
				'total'   => Dastyar_Jalali::num( (float) $o->get_total() ) . ' تومان',
				'items'   => array_slice( $items, 0, 5 ),
				'more'    => max( 0, count( $items ) - 5 ),
				'vorder'  => (string) ( $o->get_meta( '_dastyar_remote_order_number' ) ?: $o->get_meta( '_dastyar_remote_order_id' ) ),
				'vendor'  => (string) get_user_meta( (int) $o->get_customer_id(), '_dastyar_shop_name', true ),
				'track'   => (string) $o->get_meta( '_dastyar_tracking_code' ),
				'carrier' => (string) $o->get_meta( '_dastyar_tracking_carrier' ),
				'edit'    => $show ? (string) get_edit_post_link( $o->get_id(), 'raw' ) : '',
			);
			if ( count( $out ) >= 8 ) {
				break;
			}
		}
		return $out;
	}

	public static function page() {
		if ( ! self::is_agent() ) {
			wp_die( 'دسترسی غیرمجاز' );
		}
		if ( 'tickets' === Dastyar_Support_Tickets::tab() ) { // v1.26.0 — تب دوم کنسول: تیکت‌ها
			Dastyar_Support_Tickets::render();
			return;
		}
		self::maybe_install();
		$nonce = wp_create_nonce( 'dastyar_support' );
		$ajax  = admin_url( 'admin-ajax.php' );
		?>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/gh/rastikerdar/vazirmatn@v33.003/Vazirmatn-font-face.css">
<style>
#dsc{--g:#17a16d;--gd:#12875c;--l:#e6e8ef;--m:#8a8d9d;--n:#242536;font-family:Vazirmatn,Tahoma,sans-serif;direction:rtl;margin:14px 14px 0 0}
#dsc *{box-sizing:border-box}
#dsc .shell{display:grid;grid-template-columns:340px 1fr;gap:0;background:#fff;border:1px solid var(--l);border-radius:16px;overflow:hidden;height:calc(100vh - 120px);min-height:520px}
#dsc .side{border-inline-end:1px solid var(--l);display:flex;flex-direction:column;min-height:0;background:#fafbfc}
#dsc .side h2{margin:0;padding:14px 16px 8px;font-size:15px;color:var(--n);display:flex;align-items:center;gap:8px}
#dsc .side .flt{padding:0 12px 10px}.side select{width:100%;padding:7px 9px;border:1px solid var(--l);border-radius:9px;font-family:inherit}
#dsc .list{overflow:auto;flex:1;padding:0 8px 10px}
#dsc .grp{font-size:11.5px;font-weight:800;color:var(--m);margin:12px 6px 6px;display:flex;align-items:center;gap:8px}
#dsc .grp:after{content:"";flex:1;height:1px;background:var(--l)}
#dsc .grp b{background:var(--g);color:#fff;border-radius:99px;padding:1px 8px;font-size:11px}
#dsc .it{display:block;width:100%;text-align:right;background:#fff;border:1px solid var(--l);border-radius:12px;padding:9px 11px;margin-bottom:6px;cursor:pointer;font-family:inherit;position:relative}
#dsc .it .pinb{position:absolute;left:8px;bottom:8px;width:22px;height:22px;display:flex;align-items:center;justify-content:center;border-radius:6px;color:var(--m);opacity:0;transition:.15s}#dsc .it:hover .pinb,#dsc .it.pn .pinb{opacity:1}#dsc .it.pn .pinb{color:var(--g)}#dsc .it .pinb:hover{background:#eef6f2}#dsc .it.pn{background:#f4fbf8}@media(hover:none){#dsc .it .pinb{opacity:1}}
#dsc .it:hover{border-color:var(--g)}#dsc .it.on{border-color:var(--g);box-shadow:0 0 0 2px rgba(23,161,109,.18)}
#dsc .it .r1{display:flex;justify-content:space-between;gap:8px;align-items:center;font-size:13px;font-weight:800;color:var(--n)}
#dsc .it .r2{font-size:11.5px;color:var(--g);margin-top:2px;direction:ltr;text-align:right;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
#dsc .it .r3{font-size:12px;color:var(--m);margin-top:3px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
#dsc .dot{width:8px;height:8px;border-radius:50%;background:#c9ccd6;display:inline-block;margin-inline-end:6px}#dsc .dot.live{background:#22c55e;box-shadow:0 0 0 3px rgba(34,197,94,.2)}
#dsc .bd{background:#e5484d;color:#fff;border-radius:99px;min-width:19px;height:19px;padding:0 6px;font-size:11px;display:inline-flex;align-items:center;justify-content:center}
#dsc .main{display:flex;flex-direction:column;min-height:0}
#dsc .empty{margin:auto;color:var(--m);text-align:center;font-size:14px;line-height:2}
#dsc .top{padding:12px 18px;border-bottom:1px solid var(--l);background:#fff;display:flex;gap:14px;align-items:center;flex-wrap:wrap}
#dsc .top .who{font-size:15px;font-weight:800;color:var(--n)}
#dsc .chip{display:inline-block;background:#e8f7f0;color:#0f5132;border-radius:99px;padding:2px 10px;font-size:11.5px;font-weight:800;margin-inline-start:6px}
#dsc .top .where{font-size:12.5px;color:#4b4e62;line-height:1.9;flex:1;min-width:240px}
#dsc .top .where a{color:var(--gd);text-decoration:none;direction:ltr;unicode-bidi:plaintext}
#dsc .top .where b{color:var(--n)}
#dsc .msgs{flex:1;overflow:auto;padding:18px;display:flex;flex-direction:column;gap:8px;background:#f6f7fa}
#dsc .m{max-width:72%;padding:9px 13px;border-radius:14px;font-size:13.5px;line-height:1.9;white-space:pre-wrap;word-break:break-word}
#dsc .m.v{align-self:flex-start;background:#fff;border:1px solid var(--l);border-start-start-radius:4px}
#dsc .m.a{align-self:flex-end;background:var(--g);color:#fff;border-end-end-radius:4px}
#dsc .m small{display:block;font-size:10.5px;opacity:.65;margin-top:2px}
#dsc .datrow{padding:6px 14px 0;border-top:1px solid var(--l);background:#fff}#dsc .datrow .dat-box{margin:0 0 4px}#dsc .datrow .dat-h{display:none}
#dsc .box{display:flex;gap:8px;padding:12px 14px;border-top:1px solid var(--l);background:#fff}
#dsc .box textarea{flex:1;resize:none;height:46px;border:1px solid var(--l);border-radius:12px;padding:10px 12px;font-family:inherit;font-size:13.5px}
#dsc .btn{background:var(--g);color:#fff;border:0;border-radius:12px;padding:0 20px;font-family:inherit;font-weight:800;cursor:pointer}
#dsc .btn.gh{background:#fff;color:#a52828;border:1px solid #f0b9b9;padding:0 14px;height:34px;font-size:12px}
#dsc .closed{padding:8px 18px;background:#fff4d6;color:#7a5600;font-size:12.5px;text-align:center}
#dsc .bar{margin:0 0 10px;display:flex}#dsc .btn.sb{height:38px;padding:0 18px}
#dsc .osm{position:fixed;inset:0;z-index:100000;background:rgba(15,20,30,.55);display:flex;align-items:flex-start;justify-content:center;padding:8vh 14px 14px}#dsc .osm[hidden]{display:none}
#dsc .osd{background:#fff;border-radius:16px;padding:18px;width:100%;max-width:680px;max-height:84vh;display:flex;flex-direction:column;position:relative}
#dsc .osd h3{margin:0 0 10px;color:var(--n);font-size:16px}#dsc .osx{position:absolute;top:8px;left:12px;border:0;background:none;font-size:26px;cursor:pointer;color:var(--m)}
#dsc .osd input{width:100%;border:1px solid var(--l);border-radius:12px;padding:11px 13px;font-family:inherit;font-size:14px;margin-bottom:10px}
#dsc .osr{overflow:auto;flex:1;display:flex;flex-direction:column;gap:8px}
#dsc .oc{border:1px solid var(--l);border-radius:12px;padding:11px 13px;font-size:13px;line-height:1.9}
#dsc .oc .h{display:flex;justify-content:space-between;gap:8px;align-items:center;font-weight:800;color:var(--n)}
#dsc .oc .st{background:#e8f7f0;color:#0f5132;border-radius:99px;padding:1px 10px;font-size:11.5px}
#dsc .oc .tr{margin-top:4px;background:#f6f7fa;border-radius:8px;padding:5px 9px;direction:ltr;text-align:right;font-weight:700}
#dsc .oc ul{margin:4px 0 0;padding:0 18px;color:#4b4e62}
<?php echo Dastyar_Support_Tickets::tabs_css(); // phpcs:ignore ?>
@media(max-width:900px){#dsc .shell{grid-template-columns:1fr;height:auto}#dsc .side{max-height:300px}#dsc .main{min-height:480px}}
</style>
<?php if ( self::is_locked() ) : $cu = wp_get_current_user(); ?>
<style>
html.wp-toolbar{padding-top:0!important}
body.dsc-locked #adminmenumain,body.dsc-locked #wpadminbar,body.dsc-locked #wpfooter,body.dsc-locked .update-nag,body.dsc-locked #screen-meta,body.dsc-locked .notice{display:none!important}
body.dsc-locked #wpcontent,body.dsc-locked #wpbody-content{margin:0!important;padding:0!important;float:none}
body.dsc-locked{background:#eef0f4}
#dsc{max-width:1400px;margin:0 auto!important;padding:14px}
#dsc .shell{height:calc(100vh - 100px)}
#dsc .bar{align-items:center;gap:12px}#dsc .bar .me{margin-inline-start:auto;font-size:13px;color:#4b4e62;display:flex;align-items:center;gap:10px}
#dsc .bar .me a{color:#a52828;text-decoration:none;font-weight:800;border:1px solid #f0b9b9;border-radius:9px;padding:6px 12px;background:#fff}
</style>
<?php endif; ?>
<div class="wrap" id="dsc">
	<div class="bar"><?php echo Dastyar_Support_Tickets::tabs_html( 'chat' ); // phpcs:ignore ?><button type="button" class="btn sb" id="dscOs">🔎 جستجوی سفارش</button><?php if ( self::is_locked() ) : ?><span class="me">👤 <?php echo esc_html( $cu->display_name ); ?> <a href="<?php echo esc_url( wp_logout_url( home_url( '/' ) ) ); ?>">خروج</a></span><?php endif; ?></div>
	<div class="osm" id="dscOsm" hidden><div class="osd"><button type="button" class="osx" id="dscOsx" aria-label="بستن">&times;</button><h3>جستجوی سفارش</h3><input type="search" id="dscOsq" placeholder="شماره سفارش (مرکز یا سایت فروشنده)، شماره تماس، نام مشتری یا کد رهگیری…" autocomplete="off"><div class="osr" id="dscOsr"><p class="empty">حداقل ۲ کاراکتر بنویسید.</p></div></div></div>
	<div class="shell">
		<aside class="side">
			<h2>💬 گفتگوهای زنده <span class="bd" id="dscTotal" style="display:none"></span></h2>
			<div class="flt"><select id="dscSite"><option value="">همه سایت‌ها</option></select></div>
			<div class="list" id="dscList"><p class="empty">در حال بارگذاری…</p></div>
		</aside>
		<section class="main" id="dscMain"><div class="empty">یک گفتگو را از فهرست انتخاب کنید.<br>گفتگوهای جدید به‌صورت زنده در فهرست ظاهر می‌شوند.</div></section>
	</div>
</div>
<?php echo Dastyar_Attach::css() . Dastyar_Attach::script(); // phpcs:ignore WordPress.Security.EscapeOutput ?>
<script>
(function(){
var AJ=<?php echo wp_json_encode( $ajax ); ?>,N=<?php echo wp_json_encode( $nonce ); ?>,DATF=<?php echo wp_json_encode( Dastyar_Attach::field( false ) ); ?>;
var $=function(s){return document.querySelector(s)};
var convs=[],roles={},cur=0,last=0,lastUnread=-1,filter='';
function postF(f){f.append('action','dastyar_support');f.append('n',N);return fetch(AJ,{method:'POST',credentials:'same-origin',body:f}).then(function(r){return r.json()})}
function att(a){var h='';(a||[]).forEach(function(f){var u=esc(f.u);if(f.t==='image')h+='<a class="dat-i" href="'+u+'" target="_blank" rel="noopener"><img src="'+u+'" loading="lazy"></a>';else if(f.t==='video')h+='<video class="dat-v" controls preload="metadata" playsinline src="'+u+'"></video>';else h+='<audio class="dat-a" controls preload="none" src="'+u+'"></audio>'});return h?'<div class="dat-list">'+h+'</div>':''}
function post(d){var f=new URLSearchParams();f.append('action','dastyar_support');f.append('n',N);for(var k in d)f.append(k,d[k]);return fetch(AJ,{method:'POST',credentials:'same-origin',body:f}).then(function(r){return r.json()})}
function esc(s){var d=document.createElement('div');d.textContent=s==null?'':s;return d.innerHTML}
function fa(n){return String(n).replace(/\d/g,function(d){return '۰۱۲۳۴۵۶۷۸۹'[d]})}
function tm(t){var d=new Date(t*1000),dt='';try{dt=fa(d.toLocaleDateString('fa-IR-u-nu-latn'))}catch(e){dt=''}return (dt?dt+' ':'')+fa(('0'+d.getHours()).slice(-2)+':'+('0'+d.getMinutes()).slice(-2))}
function beep(){try{var c=new (window.AudioContext||window.webkitAudioContext)(),o=c.createOscillator(),g=c.createGain();o.connect(g);g.connect(c.destination);o.frequency.value=880;g.gain.value=.05;o.start();setTimeout(function(){o.stop();c.close()},140)}catch(e){}}
function ITEM(c){return '<div class="r1"><span><i class="dot'+(c.live?' live':'')+'"></i>'+esc(c.name)+'</span>'+(c.unread?'<span class="bd">'+fa(c.unread)+'</span>':'<small style="color:#8a8d9d;font-weight:500">'+tm(c.t)+'</small>')+'</div><div class="r2">'+esc(c.host)+'</div><div class="r3">'+(c.typing?'<b style="color:#17a16d">در حال تایپ…</b>':(c.page_title?esc(c.page_title)+' — ':'')+esc(c.last))+'</div>'}
function renderList(){
 var sites={},by={admin:[],customer:[],guest:[]},unread=0;
 convs.forEach(function(c){sites[c.host]=1;unread+=c.unread;if(filter&&c.host!==filter)return;(by[c.role]||by.guest).push(c)});
 var sel=$('#dscSite'),keep=sel.value;if(sel.options.length-1!==Object.keys(sites).length){sel.innerHTML='<option value="">همه سایت‌ها</option>'+Object.keys(sites).map(function(h){return '<option value="'+esc(h)+'">'+esc(h)+'</option>'}).join('');sel.value=keep}
 var html='';
 function item(c){return '<button type="button" class="it'+(c.id===cur?' on':'')+(c.pin?' pn':'')+'" data-id="'+c.id+'"><span class="pinb" data-pin="'+c.id+'" role="button" title="'+(c.pin?'برداشتن سنجاق':'سنجاق کردن به بالای فهرست')+'"><svg viewBox="0 0 24 24" width="14" height="14" fill="'+(c.pin?'currentColor':'none')+'" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 17v5M9 3h6l-1 6 3 3v2H7v-2l3-3z"/></svg></span>'+ITEM(c)+'</button>'}
 var pins=[];['admin','customer','guest'].forEach(function(r){by[r]=by[r].filter(function(c){if(c.pin){pins.push(c);return false}return true})});
 pins.sort(function(a,b){return b.t-a.t});
 if(pins.length){html+='<div class="grp">سنجاق‌شده <b>'+fa(pins.length)+'</b></div>';pins.forEach(function(c){html+=item(c)})}
 ['admin','customer','guest'].forEach(function(r){var a=by[r];if(!a.length)return;
  html+='<div class="grp">'+esc(roles[r]||r)+' <b>'+fa(a.length)+'</b></div>';
  a.forEach(function(c){html+=item(c)})
 });
 $('#dscList').innerHTML=html||'<p class="empty">گفتگوی فعالی وجود ندارد.</p>';
 var tt=$('#dscTotal');tt.style.display=unread?'inline-flex':'none';tt.textContent=fa(unread);
 if(lastUnread>=0&&unread>lastUnread)beep();lastUnread=unread;
}
function loadList(){post({op:'list'}).then(function(r){if(!r.success)return;convs=r.data.convs;roles=r.data.roles;renderList()}).catch(function(){})}
function bubble(m){return '<div class="m '+m.from+'">'+esc(m.body)+att(m.att)+'<small>'+tm(m.t)+'</small></div>'}
function open(id){cur=id;last=0;renderList();
 $('#dscMain').innerHTML='<div class="top" id="dscTop"></div><div id="dscClosed"></div><div class="msgs" id="dscMsgs"></div><div class="datrow">'+DATF+'</div><div class="box"><textarea id="dscTxt" placeholder="پاسخ خود را بنویسید… (Enter برای ارسال)"></textarea><button class="btn" id="dscSend" type="button">ارسال</button></div>';
 var bx=$('#dscMain .dat-box');if(bx&&window.DAT)DAT.mount(bx);
 $('#dscSend').onclick=send;$('#dscTxt').oninput=typing;$('#dscTxt').onkeydown=function(e){if(e.key==='Enter'&&!e.shiftKey){e.preventDefault();send()}};
 thread(true);
}
function head(c){
 var rl=(roles[c.role]||c.role);
 $('#dscTop').innerHTML='<div class="who"><i class="dot'+(c.live?' live':'')+'"></i>'+esc(c.name)+'<span class="chip">'+esc(rl)+'</span>'+(c.typing?'<span class="chip" style="background:#fff4d6;color:#7a5600">در حال تایپ…</span>':'')+'</div>'+
 '<div class="where">از سایت <b>'+esc(c.vendor?c.vendor+' — ':'')+'</b><a href="'+esc(c.site)+'" target="_blank" rel="noopener">'+esc(c.host||c.site)+'</a><br>در صفحه: <b>'+esc(c.page_title||'—')+'</b> '+(c.page_url?'<a href="'+esc(c.page_url)+'" target="_blank" rel="noopener">'+esc(c.page_url)+'</a>':'')+'</div>'+
 (c.status==='closed'?'':'<button class="btn gh" id="dscClose" type="button">بستن گفتگو</button>');
 $('#dscClosed').innerHTML=c.status==='closed'?'<div class="closed">این گفتگو بسته شده است؛ با پیام جدید کاربر دوباره باز می‌شود.</div>':'';
 var b=$('#dscClose');if(b)b.onclick=function(){post({op:'close',conv:cur,after:last}).then(function(){loadList();thread(false)})};
}
function thread(first){if(!cur)return;var id=cur;post({op:'thread',conv:id,after:last}).then(function(r){if(!r.success||id!==cur)return;roles=r.data.roles;head(r.data.conv);var box=$('#dscMsgs');if(!box)return;var near=box.scrollHeight-box.scrollTop-box.clientHeight<80;r.data.messages.forEach(function(m){if(m.id>last){last=m.id;box.insertAdjacentHTML('beforeend',bubble(m))}});if(first||near)box.scrollTop=box.scrollHeight}).catch(function(){})}
var lastTy=0;function typing(){var n=Date.now();if(!cur||n-lastTy<2500)return;lastTy=n;post({op:'typing',conv:cur})}
function send(){var t=$('#dscTxt'),v=t.value.trim(),bx=$('#dscMain .dat-box'),fl=bx&&bx.getFiles?bx.getFiles():[];if((!v&&!fl.length)||!cur)return;t.value='';var fd=new FormData();fd.append('op','send');fd.append('conv',cur);fd.append('body',v);fd.append('after',last);fl.forEach(function(x){fd.append('dat_files[]',x,x.name)});if(bx&&bx.clearAll)bx.clearAll();var sb=$('#dscSend');if(sb)sb.disabled=true;postF(fd).then(function(r){if(sb)sb.disabled=false;if(!r.success)return;var box=$('#dscMsgs');r.data.messages.forEach(function(m){if(m.id>last){last=m.id;box.insertAdjacentHTML('beforeend',bubble(m))}});box.scrollTop=box.scrollHeight;head(r.data.conv);loadList();if(r.data.att_err)alert(r.data.att_err)}).catch(function(){if(sb)sb.disabled=false;alert('ارسال انجام نشد (حجم فایل یا شبکه).')})}
document.addEventListener('click',function(e){var p=e.target.closest('#dscList [data-pin]');if(p){e.stopPropagation();var id=parseInt(p.getAttribute('data-pin'),10),c=convs.filter(function(x){return x.id===id})[0],on=c&&c.pin?0:1;if(c)c.pin=!!on;renderList();post({op:'pin',conv:id,on:on}).then(function(){loadList()});return}var b=e.target.closest('#dscList .it');if(b)open(parseInt(b.getAttribute('data-id'),10))});
$('#dscSite').onchange=function(){filter=this.value;renderList()};
var osT=0,osSeq=0;
function osShow(v){$('#dscOsm').hidden=!v;if(v){$('#dscOsq').focus()}}
function osRender(a,q,nt){var h='';var nh=(nt&&nt.length)?'<p class="empty" style="color:#b45309;direction:rtl">'+nt.map(esc).join('<br>')+'</p>':'';if(!a.length){$('#dscOsr').innerHTML='<p class="empty">'+(q.length<2?'حداقل ۲ کاراکتر بنویسید.':'سفارشی پیدا نشد.')+'</p>'+nh;return}
 a.forEach(function(o){h+='<div class="oc"><div class="h"><span>سفارش #'+esc(o.number)+(o.edit?' <a href="'+esc(o.edit)+'" target="_blank" rel="noopener" style="font-weight:500;font-size:12px">باز کردن</a>':'')+'</span><span class="st">'+esc(o.status)+'</span></div><div>'+esc(o.name||'—')+' · <span dir="ltr">'+esc(o.phone||'—')+'</span></div><div style="color:#8a8d9d;font-size:12px">'+esc(o.date)+' · '+esc(o.total)+'</div>'+(o.vorder||o.vendor?'<div style="font-size:12px;color:#12875c">'+(o.vendor?'فروشگاه: '+esc(o.vendor):'')+(o.vorder?' · شماره سفارش فروشگاه: <b dir="ltr">#'+esc(o.vorder)+'</b>':'')+'</div>':'')+(o.items.length?'<ul>'+o.items.map(function(i){return '<li>'+esc(i)+'</li>'}).join('')+(o.more?'<li>و '+fa(o.more)+' قلم دیگر…</li>':'')+'</ul>':'')+'<div class="tr">'+(o.track?esc((o.carrier?o.carrier+' — ':'')+o.track):'کد رهگیری ثبت نشده')+'</div></div>'});
 $('#dscOsr').innerHTML=h+nh}
function osGo(){var q=$('#dscOsq').value.trim();clearTimeout(osT);if(q.length<2){osRender([],q);return}
 osT=setTimeout(function(){var my=++osSeq;$('#dscOsr').style.opacity='.55';post({op:'osearch',q:q,conv:cur}).then(function(r){if(my!==osSeq)return;$('#dscOsr').style.opacity='';osRender(r.success?r.data.orders:[],q,r.success?r.data.notes:[])}).catch(function(){$('#dscOsr').style.opacity=''})},250)}
$('#dscOs').onclick=function(){osShow(true)};$('#dscOsx').onclick=function(){osShow(false)};
$('#dscOsm').addEventListener('click',function(e){if(e.target===this)osShow(false)});
$('#dscOsq').addEventListener('input',osGo);
document.addEventListener('keydown',function(e){if(e.key==='Escape')osShow(false)});
loadList();setInterval(loadList,4000);setInterval(function(){if(cur)thread(false)},2500);
})();
</script>
		<?php
	}

	/* ------------------------------------------------------------------
	 * پنل فروشنده در سایت مرکز: نظارت فقط‌خواندنی بر گفتگوها
	 * ---------------------------------------------------------------- */

	public static function render_vendor( $uid ) {
		self::maybe_install();
		$ret = self::retention_days();
		$st  = Dastyar_Services::feature_state( $uid, 'chat' );
		?>
<style>
#dvc{--g:#17a16d;--gd:#12875c;--l:#e6e8ef;--m:#8a8d9d;--n:#242536;direction:rtl}
#dvc *{box-sizing:border-box}
#dvc .hd h2{margin:0 0 4px;font-size:20px;color:var(--n)}#dvc .hd p{margin:0 0 14px;color:var(--m);font-size:13px;line-height:1.9}
#dvc .shell{display:grid;grid-template-columns:320px 1fr;background:#fff;border:1px solid var(--l);border-radius:16px;overflow:hidden;height:calc(100vh - 220px);min-height:480px}
#dvc .side{border-inline-end:1px solid var(--l);display:flex;flex-direction:column;min-height:0;background:#fafbfc}
#dvc .side h3{margin:0;padding:12px 14px 6px;font-size:14px;color:var(--n)}
#dvc .list{overflow:auto;flex:1;padding:0 8px 10px}
#dvc .grp{font-size:11.5px;font-weight:800;color:var(--m);margin:12px 6px 6px;display:flex;align-items:center;gap:8px}
#dvc .grp:after{content:"";flex:1;height:1px;background:var(--l)}#dvc .grp b{background:var(--g);color:#fff;border-radius:99px;padding:1px 8px;font-size:11px}
#dvc .it{display:block;width:100%;text-align:right;background:#fff;border:1px solid var(--l);border-radius:12px;padding:9px 11px;margin-bottom:6px;cursor:pointer;font-family:inherit}
#dvc .it:hover{border-color:var(--g)}#dvc .it.on{border-color:var(--g);box-shadow:0 0 0 2px rgba(23,161,109,.18)}
#dvc .r1{display:flex;justify-content:space-between;gap:8px;font-size:13px;font-weight:800;color:var(--n)}
#dvc .r2{font-size:11.5px;color:var(--g);margin-top:2px;direction:ltr;text-align:right;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
#dvc .r3{font-size:12px;color:var(--m);margin-top:3px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
#dvc .dot{width:8px;height:8px;border-radius:50%;background:#c9ccd6;display:inline-block;margin-inline-end:6px}#dvc .dot.live{background:#22c55e}
#dvc .main{display:flex;flex-direction:column;min-height:0}
#dvc .empty{margin:auto;color:var(--m);text-align:center;font-size:14px;line-height:2;padding:20px}
#dvc .top{padding:12px 16px;border-bottom:1px solid var(--l);background:#fff;font-size:12.5px;line-height:1.9;color:#4b4e62}
#dvc .top .who{font-size:15px;font-weight:800;color:var(--n)}
#dvc .chip{display:inline-block;background:#e8f7f0;color:#0f5132;border-radius:99px;padding:2px 10px;font-size:11.5px;font-weight:800;margin-inline-start:6px}
#dvc .top a{color:var(--gd);text-decoration:none;direction:ltr;unicode-bidi:plaintext;word-break:break-all}
#dvc .msgs{flex:1;overflow:auto;padding:16px;display:flex;flex-direction:column;gap:8px;background:#f6f7fa}
#dvc .m{max-width:78%;padding:9px 13px;border-radius:14px;font-size:13.5px;line-height:1.9;white-space:pre-wrap;word-break:break-word}
#dvc .m.v{align-self:flex-start;background:#fff;border:1px solid var(--l);border-start-start-radius:4px}
#dvc .m.a{align-self:flex-end;background:var(--g);color:#fff;border-end-end-radius:4px}
#dvc .m small{display:block;font-size:10.5px;opacity:.7;margin-top:2px}
#dvc .ro{padding:9px 14px;background:#fff4d6;color:#7a5600;font-size:12.5px;text-align:center}
#dvc .back{display:none;margin:8px 10px;background:#fff;border:1px solid var(--l);border-radius:9px;padding:6px 12px;font-family:inherit;cursor:pointer}
@media(max-width:820px){#dvc .shell{grid-template-columns:1fr;height:auto;min-height:0}#dvc .side{max-height:none}#dvc .list{max-height:60vh}#dvc .main{display:none;min-height:70vh}#dvc.thr .side{display:none}#dvc.thr .main{display:flex}#dvc .back{display:inline-block;align-self:flex-start}}
</style>
<?php echo Dastyar_Attach::css(); // phpcs:ignore WordPress.Security.EscapeOutput ?>
<div id="dvc">
	<div class="hd"><h2>گفتگوهای پشتیبانی</h2><p>
		<?php
		echo 'اینجا گفتگوهای کاربران سایت شما با پشتیبان را می‌بینید (فقط مشاهده — امکان پاسخ‌دادن ندارید). ' . ( $ret ? 'گفتگوها ' . esc_html( Dastyar_Jalali::num( $ret ) ) . ' روز پس از آخرین پیام به‌صورت خودکار حذف می‌شوند.' : '' );
		if ( ! $st['active'] ) {
			echo ' <b>بسته‌ی چت آنلاین شما فعال نیست؛ گفتگوهای قبلی همچنان دیده می‌شوند.</b>';
		}
		?>
	</p></div>
	<div class="shell">
		<aside class="side"><h3>💬 گفتگوها</h3><div class="list" id="dvcList"><p class="empty">در حال بارگذاری…</p></div></aside>
		<section class="main" id="dvcMain"><div class="empty">یک گفتگو را از فهرست انتخاب کنید.</div></section>
	</div>
</div>
<script>
(function(){
var AJ=<?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>,N=<?php echo wp_json_encode( wp_create_nonce( 'dastyar_vchats' ) ); ?>;
var $=function(s){return document.querySelector(s)},root=$('#dvc'),convs=[],roles={},cur=0,last=0;
function att(a){var h='';(a||[]).forEach(function(f){var u=esc(f.u);if(f.t==='image')h+='<a class="dat-i" href="'+u+'" target="_blank" rel="noopener"><img src="'+u+'" loading="lazy"></a>';else if(f.t==='video')h+='<video class="dat-v" controls preload="metadata" playsinline src="'+u+'"></video>';else h+='<audio class="dat-a" controls preload="none" src="'+u+'"></audio>'});return h?'<div class="dat-list">'+h+'</div>':''}
function post(d){var f=new URLSearchParams();f.append('action','dastyar_vchats');f.append('n',N);for(var k in d)f.append(k,d[k]);return fetch(AJ,{method:'POST',credentials:'same-origin',body:f}).then(function(r){return r.json()})}
function esc(s){var d=document.createElement('div');d.textContent=s==null?'':s;return d.innerHTML}
function fa(n){return String(n).replace(/\d/g,function(d){return '۰۱۲۳۴۵۶۷۸۹'[d]})}
function tm(t){var d=new Date(t*1000);return fa(d.toLocaleDateString('fa-IR'))+' '+fa(('0'+d.getHours()).slice(-2)+':'+('0'+d.getMinutes()).slice(-2))}
function renderList(){var by={admin:[],customer:[],guest:[]};convs.forEach(function(c){(by[c.role]||by.guest).push(c)});var h='';
 ['admin','customer','guest'].forEach(function(r){var a=by[r];if(!a.length)return;h+='<div class="grp">'+esc(roles[r]||r)+' <b>'+fa(a.length)+'</b></div>';
  a.forEach(function(c){h+='<button type="button" class="it'+(c.id===cur?' on':'')+'" data-id="'+c.id+'"><div class="r1"><span><i class="dot'+(c.live?' live':'')+'"></i>'+esc(c.name)+'</span><small style="color:#8a8d9d;font-weight:500">'+tm(c.t)+'</small></div><div class="r2">'+esc(c.host)+'</div><div class="r3">'+(c.page_title?esc(c.page_title)+' — ':'')+esc(c.last)+'</div></button>'})});
 $('#dvcList').innerHTML=h||'<p class="empty">هنوز گفتگویی ثبت نشده است.</p>'}
function loadList(){post({op:'list'}).then(function(r){if(!r.success)return;convs=r.data.convs;roles=r.data.roles;renderList()}).catch(function(){})}
function open(id){cur=id;last=0;root.classList.add('thr');renderList();$('#dvcMain').innerHTML='<button class="back" type="button" id="dvcBack">→ بازگشت به فهرست</button><div class="top" id="dvcTop"></div><div class="msgs" id="dvcMsgs"></div><div class="ro">حالت نظارت — فقط‌خواندنی</div>';$('#dvcBack').onclick=function(){root.classList.remove('thr');cur=0;renderList()};thread()}
function thread(){if(!cur)return;var id=cur;post({op:'thread',conv:id,after:last}).then(function(r){if(!r.success||id!==cur)return;var c=r.data.conv;$('#dvcTop').innerHTML='<div class="who"><i class="dot'+(c.live?' live':'')+'"></i>'+esc(c.name)+'<span class="chip">'+esc(roles[c.role]||c.role)+'</span></div>از سایت <a href="'+esc(c.site)+'" target="_blank" rel="noopener">'+esc(c.host||c.site)+'</a><br>در صفحه: <b>'+esc(c.page_title||'—')+'</b> '+(c.page_url?'<a href="'+esc(c.page_url)+'" target="_blank" rel="noopener">'+esc(c.page_url)+'</a>':'');var box=$('#dvcMsgs');if(!box)return;var near=box.scrollHeight-box.scrollTop-box.clientHeight<80,first=last===0;r.data.messages.forEach(function(m){if(m.id>last){last=m.id;box.insertAdjacentHTML('beforeend','<div class="m '+m.from+'">'+(m.from==='a'&&m.agent?'<small style="margin:0 0 3px">'+esc(m.agent)+'</small>':'')+esc(m.body)+att(m.att)+'<small>'+tm(m.t)+'</small></div>')}});if(first||near)box.scrollTop=box.scrollHeight})}
document.addEventListener('click',function(e){var b=e.target.closest('#dvcList .it');if(b)open(parseInt(b.getAttribute('data-id'),10))});
loadList();setInterval(loadList,8000);setInterval(thread,4000);
})();
</script>
		<?php
	}
}
