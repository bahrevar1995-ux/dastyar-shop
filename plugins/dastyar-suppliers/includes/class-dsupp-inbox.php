<?php
/**
 * DSupp_Inbox — اعلان‌ها و تیکت‌های تامین‌کننده + پیامک رویدادها (v3.7.0)
 *
 * - اعلان (dsupp_notice): مرکز برای «همه» یا «تامین‌کننده‌های انتخابی» می‌فرستد؛ اختیاراً پیامک هم می‌رود.
 *   وضعیت خوانده‌شدن هر تامین‌کننده در متای ترم (_dsupp_nread) نگهداری می‌شود.
 * - تیکت (dsupp_ticket): تامین‌کننده تیکت می‌سازد، مرکز پاسخ می‌دهد (یا مرکز تیکت می‌گشاید).
 * - پیامک‌ها: سفارش جدید، مرجوعی، ثبت تیکت، پاسخ تیکت، اعلان همگانی (تأیید عضویت در DSupp_Signup).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class DSupp_Inbox {

	const PT_T = 'dsupp_ticket';
	const PT_N = 'dsupp_notice';
	const TM_READ = '_dsupp_nread';
	const CAP = 'manage_woocommerce';

	const OPT_SMS_ORDER  = 'dsupp_sms_order';
	const OPT_SMS_RMA    = 'dsupp_sms_rma';
	const OPT_SMS_TNEW   = 'dsupp_sms_tnew';
	const OPT_SMS_TREPLY = 'dsupp_sms_treply';
	const OPT_SMS_NOTICE = 'dsupp_sms_notice';
	const OPT_ORDER_VARS = 'dsupp_sms_order_vars'; // v3.19.0 — ترتیب متغیرهای الگوی «ثبت سفارش جدید»

	public static function boot() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'admin_post_dsupp_notice_send', array( __CLASS__, 'handle_notice_send' ) );
		add_action( 'admin_post_dsupp_notice_del', array( __CLASS__, 'handle_notice_del' ) );
		add_action( 'admin_post_dsupp_ticket_reply', array( __CLASS__, 'handle_admin_reply' ) );
		add_action( 'admin_post_dsupp_ticket_new', array( __CLASS__, 'handle_admin_new' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 30 );
	}

	public static function register() {
		$a = array( 'public' => false, 'show_ui' => false, 'show_in_menu' => false, 'supports' => array( 'title', 'editor' ), 'rewrite' => false, 'query_var' => false );
		register_post_type( self::PT_T, $a + array( 'label' => 'تیکت تامین‌کننده' ) );
		register_post_type( self::PT_N, $a + array( 'label' => 'اعلان تامین‌کننده' ) );
	}

	/* ------------------------------------------------------------------
	 * کمک‌ها
	 * ---------------------------------------------------------------- */

	public static function ticket_states() {
		return array( 'open' => 'در انتظار پاسخ', 'answered' => 'پاسخ داده شد', 'closed' => 'بسته شد' );
	}

	protected static function state_tip( $s ) {
		$t = array(
			'open'     => 'تیکت شما ثبت شده و در صف بررسی مرکز است.',
			'answered' => 'مرکز پاسخ داده است. می‌توانید ادامهٔ گفتگو را بنویسید.',
			'closed'   => 'این تیکت بسته شده است.',
		);
		return $t[ $s ] ?? '';
	}

	public static function state_badge( $s ) {
		$st  = self::ticket_states();
		$col = array( 'open' => '#b7791f', 'answered' => '#0f7a52', 'closed' => '#8a919e' );
		$tp  = self::state_tip( $s );
		return '<span class="dsup-badge dsp-tip-b" style="background:' . esc_attr( $col[ $s ] ?? '#8a919e' ) . ';color:#fff"' . ( $tp ? ' tabindex="0" data-tip="' . esc_attr( $tp ) . '"' : '' ) . '>' . esc_html( $st[ $s ] ?? $s ) . '</span>';
	}

	protected static function dt( $ts ) {
		if ( class_exists( 'Dastyar_Jalali' ) ) { return Dastyar_Jalali::dt( (int) $ts ); }
		return DSupp::jdate( 'Y/m/d H:i', (int) $ts );
	}

	protected static function msgs( $pid ) {
		$m = get_post_meta( (int) $pid, '_msgs', true );
		return is_array( $m ) ? $m : array();
	}

	protected static function ticket_tid( $pid ) {
		return (int) get_post_meta( (int) $pid, '_tid', true );
	}

	protected static function ticket_state( $pid ) {
		$s = (string) get_post_meta( (int) $pid, '_st', true );
		return isset( self::ticket_states()[ $s ] ) ? $s : 'open';
	}

	/** همهٔ تیکت‌های یک تامین‌کننده (یا همه) — جدیدترین فعالیت اول */
	public static function tickets( $tid = 0, $limit = 100 ) {
		$a = array( 'post_type' => self::PT_T, 'post_status' => 'publish', 'posts_per_page' => $limit, 'orderby' => 'meta_value_num', 'meta_key' => '_upd', 'order' => 'DESC', 'fields' => 'ids' );
		if ( $tid ) { $a['meta_query'] = array( array( 'key' => '_tid', 'value' => (int) $tid ) ); }
		return array_map( 'intval', (array) get_posts( $a ) );
	}

	protected static function add_msg( $pid, $by, $text ) {
		$m   = self::msgs( $pid );
		$m[] = array( 'by' => $by, 'text' => $text, 't' => time(), 'uid' => get_current_user_id() );
		update_post_meta( (int) $pid, '_msgs', array_slice( $m, -200 ) );
		update_post_meta( (int) $pid, '_upd', time() );
	}

	/** اعلان‌های قابل‌مشاهدهٔ تامین‌کننده */
	public static function notices_for( $tid ) {
		$tid = (int) $tid;
		$out = array();
		foreach ( (array) get_posts( array( 'post_type' => self::PT_N, 'post_status' => 'publish', 'posts_per_page' => 100, 'orderby' => 'date', 'order' => 'DESC' ) ) as $p ) {
			$aud = get_post_meta( $p->ID, '_aud', true );
			if ( 'all' === $aud || ( is_array( $aud ) && in_array( $tid, array_map( 'intval', $aud ), true ) ) ) { $out[] = $p; }
		}
		return $out;
	}

	protected static function read_ids( $tid ) {
		$r = get_term_meta( (int) $tid, self::TM_READ, true );
		return is_array( $r ) ? array_map( 'intval', $r ) : array();
	}

	public static function unread_notices( $tid ) {
		$read = self::read_ids( $tid );
		$n    = 0;
		foreach ( self::notices_for( $tid ) as $p ) { if ( ! in_array( (int) $p->ID, $read, true ) ) { $n++; } }
		return $n;
	}

	public static function unread_tickets( $tid ) {
		if ( DSupp_TK::available() ) { return DSupp_TK::unread( $tid ); }
		$n = 0;
		foreach ( self::tickets( $tid ) as $id ) { if ( get_post_meta( $id, '_unread_s', true ) ) { $n++; } }
		return $n;
	}

	protected static function mark_notices_read( $tid ) {
		$ids = array();
		foreach ( self::notices_for( $tid ) as $p ) { $ids[] = (int) $p->ID; }
		update_term_meta( (int) $tid, self::TM_READ, array_slice( $ids, 0, 200 ) );
	}

	/* ------------------------------------------------------------------
	 * پیامک
	 * ---------------------------------------------------------------- */

	/** رویدادهای پیامک: کلید ← [گزینه، عنوان، متغیرهای الگو] */
	public static function sms_events() {
		return array(
			'order'  => array( self::OPT_SMS_ORDER, 'ثبت سفارش جدید', 'name, order, items, count, date, receiver, address, phone' ),
			'rma'    => array( self::OPT_SMS_RMA, 'ثبت مرجوعی', 'name, order, amount' ),
			'tnew'   => array( self::OPT_SMS_TNEW, 'ثبت تیکت', 'name, ticket, title' ),
			'treply' => array( self::OPT_SMS_TREPLY, 'پاسخ تیکت', 'name, ticket, title' ),
			'notice' => array( self::OPT_SMS_NOTICE, 'اعلان مرکز', 'name, title' ),
		);
	}

	/** ارسال پیامک الگویی به تامین‌کننده؛ بدون الگو یا بدون سرویس پیامک = بی‌صدا رد می‌شود */
	/** (v3.19.0) متغیرهای فعال الگوی سفارش، به‌ترتیبی که در الگوی ملی پیامک ({0}، {1}، …) آمده؛ پیش‌فرض همان قبلی: name, order */
	public static function order_vars() {
		$all = array( 'name', 'order', 'items', 'count', 'date', 'receiver', 'address', 'phone' );
		$raw = (string) get_option( self::OPT_ORDER_VARS, 'name, order' );
		$out = array();
		foreach ( preg_split( '/[\s,،]+/u', $raw ) as $v ) {
			$v = trim( $v );
			if ( in_array( $v, $all, true ) ) { $out[] = $v; }
		}
		return $out ? $out : array( 'name', 'order' );
	}

	public static function sms( $tid, $event, array $ctx ) {
		$ev = self::sms_events();
		if ( ! isset( $ev[ $event ] ) || ! class_exists( 'Dastyar_Sms' ) ) { return false; }
		$pattern = trim( (string) get_option( $ev[ $event ][0], '' ) );
		$mobile  = (string) get_term_meta( (int) $tid, DSUPP_META_PHONE, true );
		if ( '' === $pattern || '' === $mobile || ! Dastyar_Sms::ready() ) { return false; }
		$ctx['name'] = DSupp::term_name( (int) $tid );
		$map = '';
		$vars = array_map( 'trim', explode( ',', $ev[ $event ][2] ) );
		if ( 'order' === $event ) { $vars = self::order_vars(); }
		foreach ( $vars as $v ) { $map .= $v . '=%' . $v . "%\n"; }
		$r = Dastyar_Sms::send_pattern( $mobile, $pattern, $ctx, $map );
		return ! is_wp_error( $r );
	}

	/** متن کوتاه‌شده برای پیامک (بدون «;» که جداکنندهٔ متغیرهای ملی پیامک است) */
	protected static function sms_txt( $t, $max = 0 ) {
		$t = trim( preg_replace( '/\s+/u', ' ', str_replace( ';', '،', wp_strip_all_tags( (string) $t ) ) ) );
		if ( $max > 0 && mb_strlen( $t ) > $max ) { $t = mb_substr( $t, 0, $max - 1 ) . '…'; }
		return $t;
	}

	/**
	 * (v3.19.0) پیامک سفارش جدید با جزئیات: شمارهٔ سفارش، اقلام همین تامین‌کننده (نام × تعداد)، تعداد اقلام،
	 * تاریخ، گیرنده، نشانی و تلفن. متغیرها: name, order, items, count, date, receiver, address, phone
	 */
	public static function on_order( $tid, $order ) {
		$num   = is_object( $order ) && method_exists( $order, 'get_order_number' ) ? $order->get_order_number() : '';
		$subs  = ( is_object( $order ) && method_exists( $order, 'get_meta' ) ) ? $order->get_meta( DSupp_Orders::META_SUBS ) : array();
		$sub   = ( is_array( $subs ) && isset( $subs[ (int) $tid ] ) ) ? $subs[ (int) $tid ] : array();
		$parts = array();
		$cnt   = 0;
		foreach ( (array) ( $sub['items'] ?? array() ) as $it ) {
			$q = max( 1, (int) ( $it['qty'] ?? 1 ) );
			$cnt += $q;
			$parts[] = self::sms_txt( (string) ( $it['name'] ?? '' ), 60 ) . ' ×' . $q;
		}
		$items = implode( ' | ', $parts );
		if ( mb_strlen( $items ) > 300 ) { $items = mb_substr( $items, 0, 299 ) . '…'; }
		$g = function ( $m ) use ( $order ) { return ( is_object( $order ) && method_exists( $order, $m ) ) ? trim( (string) call_user_func( array( $order, $m ) ) ) : ''; };
		$rc = trim( $g( 'get_shipping_first_name' ) . ' ' . $g( 'get_shipping_last_name' ) );
		if ( '' === $rc ) { $rc = trim( $g( 'get_billing_first_name' ) . ' ' . $g( 'get_billing_last_name' ) ); }
		$ad = trim( implode( ' ', array_filter( array(
			$g( 'get_shipping_state' ) . ' ' . $g( 'get_shipping_city' ),
			$g( 'get_shipping_address_1' ),
			$g( 'get_shipping_address_2' ),
			$g( 'get_shipping_postcode' ) ? 'کدپستی ' . $g( 'get_shipping_postcode' ) : '',
		) ) ) );
		$dt = ( is_object( $order ) && method_exists( $order, 'get_date_created' ) ) ? $order->get_date_created() : null;
		$ts = ( $dt instanceof DateTimeInterface ) ? $dt->getTimestamp() : time();
		self::sms( $tid, 'order', array(
			'order'    => (string) $num,
			'items'    => self::sms_txt( $items ),
			'count'    => (string) $cnt,
			'date'     => DSupp::jdate( 'Y/m/d H:i', $ts ),
			'receiver' => self::sms_txt( $rc, 60 ),
			'address'  => self::sms_txt( $ad, 200 ),
			'phone'    => self::sms_txt( $g( 'get_billing_phone' ), 20 ),
		) );
	}

	public static function on_rma( $tid, $order_id, $amount ) {
		self::sms( $tid, 'rma', array( 'order' => $order_id ? (string) $order_id : '-', 'amount' => number_format( (float) $amount ) ) );
	}

	/* ------------------------------------------------------------------
	 * سمت تامین‌کننده — اعلان‌ها
	 * ---------------------------------------------------------------- */

	public static function render_notices( $tid ) {
		$list = self::notices_for( $tid );
		$read = self::read_ids( $tid );
		echo '<div class="dsp-ph"><div><h2>اعلان‌ها</h2></div></div>';
		echo '<div class="dsup-card">';
		if ( ! $list ) {
			echo '<p class="dsup-muted" style="margin:0">اعلانی وجود ندارد.</p></div>';
			return;
		}
		foreach ( $list as $p ) {
			$new = ! in_array( (int) $p->ID, $read, true );
			echo '<div class="dsi-n' . ( $new ? ' new' : '' ) . '"><div class="dsi-nh"><b>' . esc_html( $p->post_title ) . '</b>' . ( $new ? '<i class="dsi-dot"></i>' : '' ) . '<span class="dsup-muted">' . esc_html( self::dt( strtotime( (string) $p->post_date_gmt ?: (string) $p->post_date ) ) ) . '</span></div>';
			echo '<div class="dsi-nb">' . wp_kses_post( wpautop( $p->post_content ) ) . '</div></div>';
		}
		echo '</div>';
		self::mark_notices_read( $tid );
	}

	/* ------------------------------------------------------------------
	 * سمت تامین‌کننده — تیکت‌ها
	 * ---------------------------------------------------------------- */

	protected static function turl( array $extra = array() ) {
		return esc_url( add_query_arg( array_merge( array( 'dsupp_tab' => 'tickets' ), $extra ), remove_query_arg( array( 'dsupp_msg', 'dsupp_view', 'dsupp_new' ) ) ) );
	}

	public static function render_tickets( $tid ) {
		if ( DSupp_TK::available() ) { DSupp_TK::render( $tid ); return; }
		$view = isset( $_GET['dsupp_view'] ) ? absint( $_GET['dsupp_view'] ) : 0; // phpcs:ignore
		if ( $view ) {
			$p = get_post( $view );
			if ( $p && self::PT_T === $p->post_type && self::ticket_tid( $view ) === (int) $tid ) {
				self::render_ticket_view( $tid, $p );
				return;
			}
			echo '<div class="dsup-msg err">تیکت پیدا نشد.</div>';
		}
		if ( isset( $_GET['dsupp_new'] ) ) { // phpcs:ignore
			self::render_ticket_form();
			return;
		}
		echo '<div class="dsp-ph"><div><h2>تیکت‌ها</h2></div><a class="dsup-btn" href="' . self::turl( array( 'dsupp_new' => 1 ) ) . '">+ تیکت جدید</a></div>'; // phpcs:ignore
		$ids = self::tickets( $tid );
		echo '<div class="dsup-card">';
		if ( ! $ids ) {
			echo '<p class="dsup-muted" style="margin:0">تیکتی ثبت نشده است.</p></div>';
			return;
		}
		echo '<div class="dsp-tw"><table class="dsup-table"><thead><tr><th>شماره</th><th>موضوع</th><th>وضعیت</th><th>آخرین فعالیت</th><th></th></tr></thead><tbody>';
		foreach ( $ids as $id ) {
			$p = get_post( $id );
			if ( ! $p ) { continue; }
			$un = (bool) get_post_meta( $id, '_unread_s', true );
			echo '<tr><td>#' . (int) $id . '</td><td><b>' . esc_html( $p->post_title ) . '</b>' . ( $un ? ' <i class="dsi-dot"></i>' : '' ) . '</td><td>' . self::state_badge( self::ticket_state( $id ) ) . '</td><td>' . esc_html( self::dt( (int) get_post_meta( $id, '_upd', true ) ) ) . '</td>'; // phpcs:ignore
			echo '<td><a class="dsup-btn gray" href="' . self::turl( array( 'dsupp_view' => $id ) ) . '">مشاهده</a></td></tr>'; // phpcs:ignore
		}
		echo '</tbody></table></div></div>';
	}

	protected static function render_ticket_form() {
		echo '<div class="dsp-ph"><div><h2>تیکت جدید</h2></div><a class="dsup-btn gray" href="' . self::turl() . '">← بازگشت</a></div>'; // phpcs:ignore
		echo '<div class="dsup-card"><form method="post">';
		wp_nonce_field( 'dsupp_panel' );
		echo '<input type="hidden" name="dsupp_tab" value="tickets"><input type="hidden" name="dsupp_action" value="ticket_new">';
		echo '<label>موضوع</label><input type="text" name="dsupp_subject" required maxlength="120">';
		echo '<label>متن پیام</label><textarea name="dsupp_text" rows="6" required minlength="3"></textarea>';
		echo '<button type="submit" class="dsup-btn" style="margin-top:12px">ثبت تیکت</button></form></div>';
	}

	protected static function render_ticket_view( $tid, $p ) {
		$id = (int) $p->ID;
		$st = self::ticket_state( $id );
		echo '<div class="dsp-ph"><div><h2>#' . $id . ' · ' . esc_html( $p->post_title ) . ' ' . self::state_badge( $st ) . '</h2></div><a class="dsup-btn gray" href="' . self::turl() . '">← بازگشت</a></div>'; // phpcs:ignore
		echo '<div class="dsup-card">';
		foreach ( self::msgs( $id ) as $m ) {
			$c = 'c' === ( $m['by'] ?? '' );
			echo '<div class="dsi-m' . ( $c ? ' c' : '' ) . '"><div class="dsi-mh"><b>' . ( $c ? 'پشتیبانی مرکز' : 'شما' ) . '</b><span class="dsup-muted">' . esc_html( self::dt( (int) ( $m['t'] ?? 0 ) ) ) . '</span></div>' . wp_kses_post( wpautop( (string) ( $m['text'] ?? '' ) ) ) . '</div>';
		}
		if ( 'closed' !== $st ) {
			echo '<form method="post" style="margin-top:14px">';
			wp_nonce_field( 'dsupp_panel' );
			echo '<input type="hidden" name="dsupp_tab" value="tickets"><input type="hidden" name="dsupp_view" value="' . $id . '"><input type="hidden" name="dsupp_action" value="ticket_reply"><input type="hidden" name="dsupp_tkt" value="' . $id . '">';
			echo '<textarea name="dsupp_text" rows="4" required placeholder="پاسخ شما…"></textarea>';
			echo '<button type="submit" class="dsup-btn" style="margin-top:10px">ارسال پاسخ</button></form>';
		}
		echo '</div>';
		if ( get_post_meta( $id, '_unread_s', true ) ) { update_post_meta( $id, '_unread_s', 0 ); }
	}

	/** ثبت تیکت از پنل تامین‌کننده → کد پیام */
	public static function create_from_supplier( $tid, $subject, $text ) {
		$subject = DSupp::cut( sanitize_text_field( (string) $subject ), 120 );
		$text    = DSupp::cut( sanitize_textarea_field( (string) $text ), 4000 );
		if ( mb_strlen( $subject ) < 3 || mb_strlen( $text ) < 3 ) { return 'tk_bad'; }
		$pid = wp_insert_post( array( 'post_type' => self::PT_T, 'post_status' => 'publish', 'post_title' => $subject, 'post_content' => '' ) );
		if ( ! $pid || is_wp_error( $pid ) ) { return 'tk_bad'; }
		update_post_meta( $pid, '_tid', (int) $tid );
		update_post_meta( $pid, '_st', 'open' );
		update_post_meta( $pid, '_unread_c', 1 );
		update_post_meta( $pid, '_unread_s', 0 );
		self::add_msg( $pid, 's', $text );
		self::sms( $tid, 'tnew', array( 'ticket' => (string) $pid, 'title' => $subject ) );
		self::mail_center( 'تیکت جدید تامین‌کننده #' . $pid, DSupp::term_name( $tid ) . ": {$subject}\n\n{$text}\n\n" . admin_url( 'admin.php?page=dsupp-inbox&tab=tickets&view=' . $pid ) );
		return 'tk_sent';
	}

	public static function reply_from_supplier( $tid, $pid, $text ) {
		$pid  = (int) $pid;
		$text = DSupp::cut( sanitize_textarea_field( (string) $text ), 4000 );
		$p    = get_post( $pid );
		if ( ! $p || self::PT_T !== $p->post_type || self::ticket_tid( $pid ) !== (int) $tid ) { return 'tk_bad'; }
		if ( 'closed' === self::ticket_state( $pid ) || mb_strlen( $text ) < 2 ) { return 'tk_bad'; }
		self::add_msg( $pid, 's', $text );
		update_post_meta( $pid, '_st', 'open' );
		update_post_meta( $pid, '_unread_c', 1 );
		self::mail_center( 'پاسخ تامین‌کننده در تیکت #' . $pid, DSupp::term_name( $tid ) . ": {$p->post_title}\n\n{$text}\n\n" . admin_url( 'admin.php?page=dsupp-inbox&tab=tickets&view=' . $pid ) );
		return 'tk_replied';
	}

	protected static function mail_center( $subj, $body ) {
		$to = (string) get_option( 'admin_email', '' );
		if ( $to ) { wp_mail( $to, $subj, $body ); }
	}

	/* ------------------------------------------------------------------
	 * سمت مرکز — منو و صفحه
	 * ---------------------------------------------------------------- */

	public static function menu() {
		global $menu;
		$exists = false;
		foreach ( (array) $menu as $m ) { if ( isset( $m[2] ) && 'dastyar' === $m[2] ) { $exists = true; break; } }
		$parent = $exists ? 'dastyar' : 'edit.php?post_type=product';
		$n      = 0;
		foreach ( self::tickets( 0, 200 ) as $id ) { if ( get_post_meta( $id, '_unread_c', true ) ) { $n++; } }
		add_submenu_page( $parent, 'اعلان‌ها و تیکت‌های تامین‌کننده', ( $exists ? '🏭 ' : '' ) . 'اعلان و تیکت' . ( $n > 0 ? ' <span class="awaiting-mod">' . (int) $n . '</span>' : '' ), self::CAP, 'dsupp-inbox', array( __CLASS__, 'page' ) );
	}

	protected static function aback( $tab, $msg, array $x = array() ) {
		wp_safe_redirect( add_query_arg( array_merge( array( 'page' => 'dsupp-inbox', 'tab' => $tab, 'm' => $msg ), $x ), admin_url( 'admin.php' ) ) );
		exit;
	}

	protected static function guard( $action ) {
		if ( ! current_user_can( self::CAP ) ) { wp_die( 'دسترسی غیرمجاز' ); }
		$nonce = isset( $_POST['_wpnonce'] ) ? sanitize_key( wp_unslash( $_POST['_wpnonce'] ) ) : ( isset( $_GET['_wpnonce'] ) ? sanitize_key( wp_unslash( $_GET['_wpnonce'] ) ) : '' ); // phpcs:ignore
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, $action ) ) { wp_die( 'نشست نامعتبر است.' ); }
	}

	/** همهٔ تامین‌کننده‌ها: tid ⇒ نام */
	protected static function all_suppliers() {
		$out = array();
		foreach ( (array) get_terms( array( 'taxonomy' => DSUPP_TAX, 'hide_empty' => false ) ) as $t ) {
			if ( is_object( $t ) ) { $out[ (int) $t->term_id ] = (string) $t->name; }
		}
		return $out;
	}

	public static function page() {
		if ( ! current_user_can( self::CAP ) ) { wp_die( 'دسترسی غیرمجاز' ); }
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'tickets'; // phpcs:ignore
		$tab = in_array( $tab, array( 'tickets', 'notices' ), true ) ? $tab : 'tickets';
		echo '<div class="wrap dsupa" dir="rtl">';
		if ( class_exists( 'DSupp_Mgmt' ) && is_callable( array( 'DSupp_Mgmt', 'css_public' ) ) ) { DSupp_Mgmt::css_public(); }
		echo '<style>.dsi-t a{display:inline-block;padding:7px 16px;border:1px solid #dcdcde;border-radius:8px;margin-left:6px;text-decoration:none;background:#fff}.dsi-t a.on{background:#2271b1;color:#fff;border-color:#2271b1}.dsi-box{background:#fff;border:1px solid #dcdcde;border-radius:10px;padding:16px 18px;margin:14px 0;max-width:900px}.dsi-m{border:1px solid #e5e5e5;border-radius:8px;padding:10px 12px;margin:8px 0}.dsi-m.c{background:#eef6ff}.dsi-m .h{color:#777;font-size:12px;margin-bottom:4px}.dsi-box textarea,.dsi-box input[type=text],.dsi-box select{width:100%}.dsi-sel{max-height:200px;overflow:auto;border:1px solid #dcdcde;border-radius:6px;padding:8px}.dsi-sel label{display:block;margin:2px 0}</style>';
		echo '<h1>اعلان و تیکت تامین‌کننده‌ها</h1>';
		$msg = isset( $_GET['m'] ) ? sanitize_key( wp_unslash( $_GET['m'] ) ) : ''; // phpcs:ignore
		$mm  = array( 'sent' => 'اعلان ارسال شد.', 'replied' => 'پاسخ ثبت شد.', 'closed' => 'تیکت بسته شد.', 'opened' => 'تیکت ثبت شد.', 'deleted' => 'حذف شد.', 'bad' => 'ورودی ناقص یا نامعتبر است.' );
		if ( isset( $mm[ $msg ] ) ) { echo '<div class="notice notice-' . ( 'bad' === $msg ? 'error' : 'success' ) . ' is-dismissible"><p>' . esc_html( $mm[ $msg ] ) . '</p></div>'; }
		echo '<p class="dsi-t"><a href="' . esc_url( admin_url( 'admin.php?page=dsupp-inbox&tab=tickets' ) ) . '"' . ( 'tickets' === $tab ? ' class="on"' : '' ) . '>تیکت‌ها</a><a href="' . esc_url( admin_url( 'admin.php?page=dsupp-inbox&tab=notices' ) ) . '"' . ( 'notices' === $tab ? ' class="on"' : '' ) . '>اعلان‌ها و ارسال دسته‌جمعی</a></p>';
		if ( 'notices' === $tab ) { self::admin_notices(); } else { self::admin_tickets(); }
		echo '</div>';
	}

	protected static function admin_tickets() {
		if ( DSupp_TK::available() ) { self::admin_tickets_core(); return; }
		$view = isset( $_GET['view'] ) ? absint( $_GET['view'] ) : 0; // phpcs:ignore
		$sup  = self::all_suppliers();
		if ( $view ) {
			$p = get_post( $view );
			if ( $p && self::PT_T === $p->post_type ) {
				$id = (int) $p->ID; $st = self::ticket_state( $id );
				echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=dsupp-inbox&tab=tickets' ) ) . '">← همهٔ تیکت‌ها</a></p>';
				echo '<div class="dsi-box"><h2 style="margin-top:0">#' . $id . ' · ' . esc_html( $p->post_title ) . ' — ' . esc_html( $sup[ self::ticket_tid( $id ) ] ?? '؟' ) . ' ' . self::state_badge( $st ) . '</h2>'; // phpcs:ignore
				foreach ( self::msgs( $id ) as $m ) {
					$c = 'c' === ( $m['by'] ?? '' );
					echo '<div class="dsi-m' . ( $c ? ' c' : '' ) . '"><div class="h"><b>' . ( $c ? 'مرکز' : 'تامین‌کننده' ) . '</b> · ' . esc_html( self::dt( (int) ( $m['t'] ?? 0 ) ) ) . '</div>' . wp_kses_post( wpautop( (string) ( $m['text'] ?? '' ) ) ) . '</div>';
				}
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-top:12px">';
				wp_nonce_field( 'dsupp_ticket_reply' );
				echo '<input type="hidden" name="action" value="dsupp_ticket_reply"><input type="hidden" name="pid" value="' . $id . '">';
				echo '<textarea name="text" rows="4" ' . ( 'closed' === $st ? '' : 'required' ) . ' placeholder="پاسخ مرکز…"></textarea><p>';
				echo '<button class="button button-primary" name="do" value="reply">ارسال پاسخ</button> <button class="button" name="do" value="close">بستن تیکت</button></p></form></div>';
				if ( get_post_meta( $id, '_unread_c', true ) ) { update_post_meta( $id, '_unread_c', 0 ); }
				return;
			}
		}
		echo '<div class="dsi-box"><h3 style="margin-top:0">گشودن تیکت برای یک تامین‌کننده</h3><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'dsupp_ticket_new' );
		echo '<input type="hidden" name="action" value="dsupp_ticket_new"><p><select name="tid" required><option value="">تامین‌کننده…</option>';
		foreach ( $sup as $t => $n ) { echo '<option value="' . (int) $t . '">' . esc_html( $n ) . '</option>'; }
		echo '</select></p><p><input type="text" name="subject" placeholder="موضوع" required></p><p><textarea name="text" rows="3" placeholder="متن پیام" required></textarea></p><button class="button">ثبت تیکت</button></form></div>';

		$ids = self::tickets( 0, 200 );
		echo '<div class="dsi-box"><h3 style="margin-top:0">تیکت‌ها (' . count( $ids ) . ')</h3>';
		if ( ! $ids ) { echo '<p>تیکتی وجود ندارد.</p></div>'; return; }
		echo '<table class="widefat striped"><thead><tr><th>#</th><th>موضوع</th><th>تامین‌کننده</th><th>وضعیت</th><th>آخرین فعالیت</th><th></th></tr></thead><tbody>';
		foreach ( $ids as $id ) {
			$p = get_post( $id );
			if ( ! $p ) { continue; }
			echo '<tr><td>' . (int) $id . '</td><td>' . esc_html( $p->post_title ) . ( get_post_meta( $id, '_unread_c', true ) ? ' <b style="color:#d63638">●</b>' : '' ) . '</td><td>' . esc_html( $sup[ self::ticket_tid( $id ) ] ?? '؟' ) . '</td><td>' . self::state_badge( self::ticket_state( $id ) ) . '</td><td>' . esc_html( self::dt( (int) get_post_meta( $id, '_upd', true ) ) ) . '</td><td><a class="button button-small" href="' . esc_url( admin_url( 'admin.php?page=dsupp-inbox&tab=tickets&view=' . $id ) ) . '">باز کردن</a></td></tr>'; // phpcs:ignore
		}
		echo '</tbody></table></div>';
	}

	protected static function admin_notices() {
		$sup = self::all_suppliers();
		echo '<div class="dsi-box"><h3 style="margin-top:0">ارسال اعلان</h3><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'dsupp_notice_send' );
		echo '<input type="hidden" name="action" value="dsupp_notice_send">';
		echo '<p><label>گیرندگان:<br><select name="aud" id="dsi-aud"><option value="all">همهٔ تامین‌کننده‌ها</option><option value="active">فقط تامین‌کننده‌های فعال</option><option value="pick">انتخاب دستی…</option></select></label></p>';
		echo '<div class="dsi-sel" id="dsi-pick" style="display:none">';
		foreach ( $sup as $t => $n ) { echo '<label><input type="checkbox" name="tids[]" value="' . (int) $t . '"> ' . esc_html( $n ) . '</label>'; }
		echo '</div><p><input type="text" name="title" placeholder="عنوان اعلان" required maxlength="120"></p><p><textarea name="text" rows="5" placeholder="متن اعلان" required></textarea></p>';
		$has = '' !== trim( (string) get_option( self::OPT_SMS_NOTICE, '' ) );
		echo '<p><label><input type="checkbox" name="sms" value="1"' . ( $has ? '' : ' disabled' ) . '> ارسال پیامک هم' . ( $has ? '' : ' (الگوی «اعلان مرکز» در تنظیمات تامین وارد نشده)' ) . '</label></p>';
		echo '<button class="button button-primary" onclick="return confirm(\'اعلان برای گیرندگان انتخاب‌شده ارسال شود؟\')">ارسال</button></form>';
		echo '<script>(function(){var s=document.getElementById("dsi-aud"),p=document.getElementById("dsi-pick");if(s)s.addEventListener("change",function(){p.style.display=s.value==="pick"?"block":"none";});})();</script></div>';

		$list = (array) get_posts( array( 'post_type' => self::PT_N, 'post_status' => 'publish', 'posts_per_page' => 50, 'orderby' => 'date', 'order' => 'DESC' ) );
		echo '<div class="dsi-box"><h3 style="margin-top:0">اعلان‌های ارسال‌شده</h3>';
		if ( ! $list ) { echo '<p>اعلانی ارسال نشده است.</p></div>'; return; }
		echo '<table class="widefat striped"><thead><tr><th>عنوان</th><th>گیرندگان</th><th>پیامک</th><th>زمان</th><th></th></tr></thead><tbody>';
		foreach ( $list as $p ) {
			$aud = get_post_meta( $p->ID, '_aud', true );
			$lab = 'all' === $aud ? 'همه' : ( is_array( $aud ) ? count( $aud ) . ' تامین‌کننده' : '—' );
			echo '<tr><td>' . esc_html( $p->post_title ) . '</td><td>' . esc_html( $lab ) . '</td><td>' . ( get_post_meta( $p->ID, '_sms', true ) ? 'بله' : 'خیر' ) . '</td><td>' . esc_html( self::dt( strtotime( (string) $p->post_date ) ) ) . '</td><td><a class="button button-small" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=dsupp_notice_del&id=' . (int) $p->ID ), 'dsupp_notice_del' ) ) . '" onclick="return confirm(\'حذف شود؟\')">حذف</a></td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/* ------------------------------------------------------------------
	 * پردازش فرم‌های مرکز
	 * ---------------------------------------------------------------- */

	public static function handle_notice_send() {
		self::guard( 'dsupp_notice_send' );
		$title = DSupp::cut( sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) ), 120 );
		$text  = DSupp::cut( sanitize_textarea_field( wp_unslash( $_POST['text'] ?? '' ) ), 4000 );
		$aud   = sanitize_key( wp_unslash( $_POST['aud'] ?? 'all' ) );
		if ( '' === $title || '' === $text ) { self::aback( 'notices', 'bad' ); }
		$targets = array();
		if ( 'pick' === $aud ) {
			$targets = array_values( array_unique( array_filter( array_map( 'absint', (array) ( $_POST['tids'] ?? array() ) ) ) ) ); // phpcs:ignore
			if ( ! $targets ) { self::aback( 'notices', 'bad' ); }
		} else {
			foreach ( array_keys( self::all_suppliers() ) as $t ) {
				if ( 'active' === $aud && class_exists( 'DSupp_State' ) && ! DSupp_State::is_active( $t ) ) { continue; }
				$targets[] = (int) $t;
			}
			if ( ! $targets ) { self::aback( 'notices', 'bad' ); }
		}
		$sms = ! empty( $_POST['sms'] );
		$pid = wp_insert_post( array( 'post_type' => self::PT_N, 'post_status' => 'publish', 'post_title' => $title, 'post_content' => $text ) );
		if ( ! $pid || is_wp_error( $pid ) ) { self::aback( 'notices', 'bad' ); }
		update_post_meta( $pid, '_aud', ( 'all' === $aud ) ? 'all' : $targets );
		update_post_meta( $pid, '_sms', $sms ? 1 : 0 );
		if ( $sms ) {
			foreach ( $targets as $t ) { self::sms( $t, 'notice', array( 'title' => $title ) ); }
		}
		DSupp_State::audit( 'notice_sent', 0, array( 'n' => count( $targets ), 'sms' => $sms ? 1 : 0 ) );
		self::aback( 'notices', 'sent' );
	}

	public static function handle_notice_del() {
		self::guard( 'dsupp_notice_del' );
		$id = absint( $_GET['id'] ?? 0 ); // phpcs:ignore
		$p  = $id ? get_post( $id ) : null;
		if ( $p && self::PT_N === $p->post_type ) { wp_delete_post( $id, true ); }
		self::aback( 'notices', 'deleted' );
	}

	public static function handle_admin_reply() {
		self::guard( 'dsupp_ticket_reply' );
		$pid = absint( $_POST['pid'] ?? 0 );
		$p   = $pid ? get_post( $pid ) : null;
		if ( ! $p || self::PT_T !== $p->post_type ) { self::aback( 'tickets', 'bad' ); }
		$do   = sanitize_key( wp_unslash( $_POST['do'] ?? 'reply' ) );
		$text = DSupp::cut( sanitize_textarea_field( wp_unslash( $_POST['text'] ?? '' ) ), 4000 );
		$tid  = self::ticket_tid( $pid );
		if ( '' !== $text ) {
			self::add_msg( $pid, 'c', $text );
			update_post_meta( $pid, '_unread_s', 1 );
			update_post_meta( $pid, '_st', 'close' === $do ? 'closed' : 'answered' );
			self::sms( $tid, 'treply', array( 'ticket' => (string) $pid, 'title' => $p->post_title ) );
		} elseif ( 'close' === $do ) {
			update_post_meta( $pid, '_st', 'closed' );
		} else {
			self::aback( 'tickets', 'bad', array( 'view' => $pid ) );
		}
		update_post_meta( $pid, '_unread_c', 0 );
		self::aback( 'tickets', 'close' === $do ? 'closed' : 'replied', array( 'view' => $pid ) );
	}

	public static function handle_admin_new() {
		self::guard( 'dsupp_ticket_new' );
		$tid     = absint( $_POST['tid'] ?? 0 );
		$subject = DSupp::cut( sanitize_text_field( wp_unslash( $_POST['subject'] ?? '' ) ), 120 );
		$text    = DSupp::cut( sanitize_textarea_field( wp_unslash( $_POST['text'] ?? '' ) ), 4000 );
		if ( ! $tid || '' === $subject || '' === $text ) { self::aback( 'tickets', 'bad' ); }
		if ( DSupp_TK::available() ) {
			$dp = sanitize_key( wp_unslash( $_POST['dept'] ?? '' ) );
			$pr = sanitize_key( wp_unslash( $_POST['prio'] ?? '' ) );
			$nid = DSupp_TK::staff_new( $tid, $subject, $text, $dp, $pr );
			if ( $nid ) { wp_safe_redirect( get_edit_post_link( $nid, 'raw' ) ); exit; }
			self::aback( 'tickets', 'bad' );
		}
		$pid = wp_insert_post( array( 'post_type' => self::PT_T, 'post_status' => 'publish', 'post_title' => $subject, 'post_content' => '' ) );
		if ( ! $pid || is_wp_error( $pid ) ) { self::aback( 'tickets', 'bad' ); }
		update_post_meta( $pid, '_tid', $tid );
		update_post_meta( $pid, '_st', 'answered' );
		update_post_meta( $pid, '_unread_s', 1 );
		update_post_meta( $pid, '_unread_c', 0 );
		self::add_msg( $pid, 'c', $text );
		self::sms( $tid, 'tnew', array( 'ticket' => (string) $pid, 'title' => $subject ) );
		self::aback( 'tickets', 'opened', array( 'view' => $pid ) );
	}

	/** صفحهٔ تیکت‌های تامین‌کننده در حالت اتصال به سیستم تیکت مرکز */
	protected static function admin_tickets_core() {
		$sup = self::all_suppliers();
		$n   = (int) DSupp_TK::staff_unread();
		echo '<p>تیکت‌های تامین‌کننده‌ها اکنون در همان سیستم تیکت حرفه‌ای مرکز (با دپارتمان، درجهٔ ضرورت، پاسخ سریع و کنسول پشتیبان) مدیریت می‌شود. '
			. '<a class="button button-primary" href="' . esc_url( DSupp_TK::admin_url_list() ) . '">فهرست تیکت‌های تامین‌کننده' . ( $n ? ' (' . $n . ' منتظر پاسخ)' : '' ) . '</a></p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="dsi-new" style="max-width:640px;background:#fff;border:1px solid #dcdcde;padding:14px;border-radius:8px">';
		wp_nonce_field( 'dsupp_ticket_new' );
		echo '<input type="hidden" name="action" value="dsupp_ticket_new"><h3>گشودن تیکت برای یک تامین‌کننده</h3><p><select name="tid" required><option value="">تامین‌کننده…</option>';
		foreach ( $sup as $id => $nm ) { echo '<option value="' . (int) $id . '">' . esc_html( $nm ) . '</option>'; }
		echo '</select> <select name="dept">';
		foreach ( Dastyar_Tickets::depts() as $id => $d ) { echo '<option value="' . esc_attr( $id ) . '">' . esc_html( $d['name'] ) . '</option>'; }
		echo '</select> <select name="prio">';
		foreach ( Dastyar_Tickets::prios() as $id => $pr ) { echo '<option value="' . esc_attr( $id ) . '">' . esc_html( $pr['label'] ?? $id ) . '</option>'; }
		echo '</select></p><p><input type="text" name="subject" class="regular-text" placeholder="موضوع" required style="width:100%"></p><p><textarea name="text" rows="5" style="width:100%" placeholder="متن پیام" required></textarea></p><p><button class="button button-primary">ارسال</button></p></form>';
	}
}
