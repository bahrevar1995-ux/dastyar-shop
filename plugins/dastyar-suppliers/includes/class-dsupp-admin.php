<?php
/**
 * DSupp_Mgmt — صفحات مدیریتی مرکز (v3.0.0)
 *  - درخواست‌های لغو تامین‌کننده‌ها (تأیید/رد با توضیح)
 *  - مدیریت تامین‌کننده‌ها: وضعیت، عملکرد، مالی، تعلیق، قطع همکاری، فعال‌سازی مجدد، دفتر ممیزی
 *  - تنظیمات (مهلت مرجوعی، تکمیل با کد رهگیری، حد هشدار لغو، قوانین همکاری) + قانون همگانی سود
 *  - متاباکس «زیرسفارش‌های تامین‌کننده» در صفحهٔ سفارش
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class DSupp_Mgmt {

	const CAP = 'manage_woocommerce';

	public static function boot() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 16 );
		add_action( 'admin_post_dsupp_cancel_decide', array( __CLASS__, 'handle_decide' ) );
		add_action( 'admin_post_dsupp_state_change', array( __CLASS__, 'handle_state' ) );
		add_action( 'admin_post_dsupp_settings_save', array( __CLASS__, 'handle_settings' ) );
		add_action( 'admin_post_dsupp_global_save', array( __CLASS__, 'handle_global' ) );
		add_action( 'admin_post_dsupp_global_recalc', array( __CLASS__, 'handle_global_recalc' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'order_box' ), 30 );
		add_action( 'admin_post_dsupp_ship_apply', array( __CLASS__, 'handle_ship_apply' ) );
		add_action( 'admin_post_dsupp_reassign', array( __CLASS__, 'handle_reassign' ) ); // v3.12.0
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
	}

	/* ---------------- منو ---------------- */

	public static function menu() {
		global $menu;
		$exists = false;
		foreach ( (array) $menu as $m ) {
			if ( isset( $m[2] ) && 'dastyar' === $m[2] ) { $exists = true; break; }
		}
		$parent = $exists ? 'dastyar' : 'edit.php?post_type=product';
		$pre    = $exists ? '🏭 ' : '';
		$n      = count( DSupp_Orders::pending_cancels() );
		$badge  = $n > 0 ? ' <span class="awaiting-mod">' . (int) $n . '</span>' : '';
		add_submenu_page( $parent, 'درخواست‌های لغو تامین‌کننده‌ها', $pre . 'درخواست‌های لغو' . $badge, self::CAP, 'dsupp-cancels', array( __CLASS__, 'page_cancels' ) );
		add_submenu_page( $parent, 'مدیریت تامین‌کننده‌ها', $pre . 'مدیریت تامین‌کننده‌ها', self::CAP, 'dsupp-manage', array( __CLASS__, 'page_manage' ) );
		add_submenu_page( $parent, 'تنظیمات تامین‌کننده‌ها', $pre . 'تنظیمات تامین', self::CAP, 'dsupp-settings', array( __CLASS__, 'page_settings' ) );
	}

	public static function notice() {
		if ( ! current_user_can( self::CAP ) ) { return; }
		$scr = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$id  = $scr && isset( $scr->id ) ? (string) $scr->id : '';
		if ( false === strpos( $id, 'dastyar' ) && false === strpos( $id, 'dsupp' ) && false === strpos( $id, 'wc-orders' ) && 'edit-shop_order' !== $id ) { return; }
		$n = count( DSupp_Orders::pending_cancels() );
		if ( $n > 0 ) {
			echo '<div class="notice notice-warning"><p><b>' . (int) $n . ' درخواست لغو</b> از تامین‌کننده‌ها منتظر تصمیم شماست (سفارش‌ها «معلق» هستند و وجهشان فریز است). <a href="' . esc_url( admin_url( 'admin.php?page=dsupp-cancels' ) ) . '">بررسی درخواست‌ها</a></p></div>';
		}
	}

	/* ---------------- ابزارهای مشترک ---------------- */

	protected static function css() {
		echo '<style>.dsupa .box{background:#fff;border:1px solid #dcdcde;border-radius:10px;padding:14px 18px;margin:14px 0;max-width:1100px}.dsupa .muted{color:#646970}.dsupa table.w{border-collapse:collapse;width:100%}.dsupa table.w th{background:#f6f7f7;text-align:right;padding:8px 10px;border-bottom:1px solid #dcdcde}.dsupa table.w td{padding:8px 10px;border-bottom:1px solid #f0f0f1;vertical-align:top}.dsupa .pill{display:inline-block;padding:2px 10px;border-radius:99px;font-size:11.5px;font-weight:600;background:#eef0fa;color:#4a4f7a}.dsupa .pill.ok{background:#e6f6f0;color:#0f7a52}.dsupa .pill.warn{background:#fff3d6;color:#8a6d00}.dsupa .pill.bad{background:#fdecec;color:#c0392b}.dsupa .pill.vio{background:#ece8ff;color:#4b3fb0}.dsupa textarea{width:100%}.dsupa .ltr{direction:ltr;text-align:left}.dsupa details{margin:4px 0}.dsupa details>summary{cursor:pointer;color:#2271b1}.dsupa .row{display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end}</style>';
	}

	protected static function guard( $action ) {
		if ( ! current_user_can( self::CAP ) ) { wp_die( 'دسترسی غیرمجاز' ); }
		check_admin_referer( $action );
	}

	protected static function back( $page, $msg, $extra = array() ) {
		wp_safe_redirect( add_query_arg( array_merge( array( 'page' => $page, 'dsupp_m' => $msg ), $extra ), admin_url( 'admin.php' ) ) );
		exit;
	}

	protected static function msg( array $map ) {
		$m = isset( $_GET['dsupp_m'] ) ? sanitize_key( wp_unslash( $_GET['dsupp_m'] ) ) : ''; // phpcs:ignore
		if ( $m && isset( $map[ $m ] ) ) {
			$ok = 0 !== strpos( $m, 'err' );
			echo '<div class="notice notice-' . ( $ok ? 'success' : 'error' ) . ' is-dismissible"><p>' . esc_html( $map[ $m ] ) . '</p></div>';
		}
	}

	protected static function order_link( $o ) {
		$id = (int) $o->get_id();
		$u  = method_exists( $o, 'get_edit_order_url' ) ? $o->get_edit_order_url() : admin_url( 'post.php?post=' . $id . '&action=edit' );
		return '<a href="' . esc_url( $u ) . '">#' . esc_html( (string) $o->get_order_number() ) . '</a>';
	}

	protected static function money( $n ) { return number_format( (float) $n ) . ' تومان'; }

	/* ---------------- فرم تصمیم لغو (مشترک صفحه و متاباکس) ---------------- */

	public static function decide_form( $oid, $tid ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-top:8px">';
		wp_nonce_field( 'dsupp_cancel_decide' );
		echo '<input type="hidden" name="action" value="dsupp_cancel_decide"><input type="hidden" name="dsupp_oid" value="' . (int) $oid . '"><input type="hidden" name="dsupp_tid" value="' . (int) $tid . '">';
		echo '<textarea name="dsupp_note" rows="2" placeholder="توضیح مرکز (برای رد: اجباری، حداقل ۵ نویسه — تامین‌کننده و فروشنده می‌بینند)"></textarea>';
		echo '<p style="margin:6px 0 0"><button name="dsupp_decision" value="approve" class="button button-primary" onclick="return confirm(\'لغو تأیید شود؟ سفارش/اقلام لغو و وجه به کیف پول فروشنده برمی‌گردد.\');">تأیید لغو</button> ';
		echo '<button name="dsupp_decision" value="reject" class="button" onclick="return confirm(\'درخواست رد شود؟ تامین‌کننده موظف به ارسال می‌شود.\');">رد درخواست</button></p></form>';
	}

	public static function handle_decide() {
		self::guard( 'dsupp_cancel_decide' );
		$oid = isset( $_POST['dsupp_oid'] ) ? absint( $_POST['dsupp_oid'] ) : 0;
		$tid = isset( $_POST['dsupp_tid'] ) ? absint( $_POST['dsupp_tid'] ) : 0;
		$ok  = isset( $_POST['dsupp_decision'] ) && 'approve' === sanitize_key( wp_unslash( $_POST['dsupp_decision'] ) );
		$res = DSupp_Orders::decide( $oid, $tid, $ok, isset( $_POST['dsupp_note'] ) ? wp_unslash( $_POST['dsupp_note'] ) : '' );
		$ref = wp_get_referer();
		if ( $ref && false === strpos( $ref, 'admin-post.php' ) ) {
			wp_safe_redirect( add_query_arg( 'dsupp_m', 'decide_noop' === $res ? 'err_state' : ( 'decided_ok' === $res || 'decided_no' === $res ? $res : 'err_' . $res ), $ref ) );
			exit;
		}
		self::back( 'dsupp-cancels', in_array( $res, array( 'decided_ok', 'decided_no' ), true ) ? $res : 'err_' . $res );
	}

	/* ---------------- صفحه: درخواست‌های لغو ---------------- */

	public static function page_cancels() {
		if ( ! current_user_can( self::CAP ) ) { wp_die( 'دسترسی غیرمجاز' ); }
		echo '<div class="wrap dsupa" dir="rtl">';
		self::css();
		echo '<h1>درخواست‌های لغو تامین‌کننده‌ها</h1>';
		self::msg( array(
			'decided_ok'    => 'لغو تأیید شد و وجه طبق قاعده به فروشنده برگشت.',
			'decided_no'    => 'درخواست رد شد؛ سفارش به روند عادی برگشت و به تامین‌کننده و فروشنده اطلاع داده شد.',
			'err_decide_note' => 'برای رد درخواست، توضیح (حداقل ۵ نویسه) لازم است.',
			'err_badstate'  => 'این درخواست دیگر در انتظار تصمیم نیست.',
			'err_noorder'   => 'سفارش پیدا نشد.',
		) );
		echo '<div class="box"><p class="muted" style="margin:0;line-height:2">روند: تامین‌کننده با ذکر دلیل درخواست لغو می‌دهد ← سفارش «معلق (درخواست لغو)» می‌شود و مبلغ فروش او فریز می‌ماند ← شما تأیید یا رد می‌کنید. با تأیید، سفارش (یا اقلام مربوط) لغو و وجه به کیف پول فروشنده برمی‌گردد؛ با رد، سفارش ادامه می‌یابد. دلیل و تصمیم شما در پنل فروشنده و پیشخوان سایت او نمایش داده می‌شود (بدون نام تامین‌کننده).</p></div>';

		$pending = DSupp_Orders::pending_cancels();
		echo '<div class="box"><h2>در انتظار تصمیم (' . count( $pending ) . ')</h2>';
		if ( ! $pending ) {
			echo '<p class="muted">درخواست بازی وجود ندارد.</p>';
		} else {
			echo '<table class="w"><tr><th>سفارش</th><th>تامین‌کننده</th><th>اقلام</th><th>دلیل و توضیح</th><th>تصمیم</th></tr>';
			foreach ( $pending as $r ) {
				$s = $r['sub'];
				$c = (array) $s['cancel'];
				$names = array();
				foreach ( (array) $s['items'] as $it ) { $names[] = $it['name'] . ' ×' . (int) $it['qty']; }
				$perf = DSupp_Orders::perf( $r['tid'] );
				echo '<tr><td>' . self::order_link( $r['order'] ) . '<br><span class="muted">' . esc_html( DSupp::jdate( 'Y/m/d H:i', (int) $c['at'] ) ) . '</span></td>';
				echo '<td>' . esc_html( DSupp::term_name( $r['tid'] ) ) . '<br><span class="muted">نرخ لغو: ' . esc_html( (string) $perf['rate'] ) . '٪ (' . (int) $perf['approved'] . ' از ' . (int) $perf['orders'] . ')</span></td>';
				echo '<td>' . esc_html( implode( '، ', $names ) ) . '<br><span class="muted">فروش فریزشده: ' . esc_html( self::money( $s['cost'] ) ) . ' — بازگشت وجه فروشنده: ' . esc_html( self::money( $s['sale'] ) ) . '</span></td>';
				echo '<td><b>' . esc_html( (string) $c['reason'] ) . '</b><br>' . esc_html( (string) $c['text'] ) . '</td><td style="min-width:300px">';
				self::decide_form( $r['order']->get_id(), $r['tid'] );
				echo '</td></tr>';
			}
			echo '</table>';
		}
		echo '</div>';

		$done = DSupp_Orders::decided_cancels();
		echo '<div class="box"><h2>تصمیم‌های اخیر</h2>';
		if ( ! $done ) { echo '<p class="muted">موردی نیست.</p>'; }
		else {
			echo '<table class="w"><tr><th>سفارش</th><th>تامین‌کننده</th><th>دلیل</th><th>نتیجه</th><th>توضیح مرکز</th></tr>';
			foreach ( $done as $r ) {
				$c = (array) $r['sub']['cancel'];
				echo '<tr><td>' . self::order_link( $r['order'] ) . '</td><td>' . esc_html( DSupp::term_name( $r['tid'] ) ) . '</td><td>' . esc_html( (string) $c['reason'] ) . '<br><span class="muted">' . esc_html( (string) $c['text'] ) . '</span></td>';
				echo '<td><span class="pill ' . ( 'approved' === $c['state'] ? 'ok' : 'bad' ) . '">' . ( 'approved' === $c['state'] ? 'لغو تأیید شد' : 'رد شد' ) . '</span><br><span class="muted">' . esc_html( ! empty( $c['decided_at'] ) ? DSupp::jdate( 'Y/m/d', (int) $c['decided_at'] ) : '' ) . '</span></td><td>' . esc_html( (string) ( $c['note'] ?? '' ) ) . '</td></tr>';
			}
			echo '</table>';
		}
		echo '</div></div>';
	}

	/* ---------------- متاباکس سفارش ---------------- */

	public static function order_box() {
		$screen = function_exists( 'wc_get_page_screen_id' ) ? wc_get_page_screen_id( 'shop-order' ) : 'shop_order';
		add_meta_box( 'dsupp_subs', 'زیرسفارش‌های تامین‌کننده', array( __CLASS__, 'order_box_html' ), $screen, 'normal', 'default' );
	}

	public static function order_box_html( $post_or_order ) {
		if ( ! current_user_can( self::CAP ) ) { return; }
		$o = $post_or_order instanceof WC_Order ? $post_or_order : wc_get_order( isset( $post_or_order->ID ) ? (int) $post_or_order->ID : 0 );
		if ( ! $o ) { return; }
		$subs = DSupp_Orders::get_subs( $o, false );
		echo '<div class="dsupa" dir="rtl">';
		self::css();
		$ra = isset( $_GET['dsupp_ra'] ) ? sanitize_key( wp_unslash( $_GET['dsupp_ra'] ) ) : ''; // phpcs:ignore
		if ( 'ok' === $ra ) { echo '<div class="notice notice-success inline"><p>تامین‌کننده سفارش تغییر کرد.</p></div>'; }
		elseif ( $ra ) { echo '<div class="notice notice-error inline"><p>' . esc_html( self::ra_msg( $ra ) ) . '</p></div>'; }
		if ( ! $subs ) {
			echo '<p class="muted">' . ( $o->get_meta( '_dsupp_locked' ) ? 'این سفارش به‌صورت دستی «بدون تامین‌کننده» است و در هیچ پنل تامین‌کننده‌ای نمی‌آید.' : 'این سفارش محصول تامین‌کننده‌دار ندارد (یا هنوز پرداخت/اجرا نشده).' ) . '</p>';
			self::reassign_ui( $o, array() );
			echo '</div>';
			return;
		}
		$labels = DSupp_Orders::sub_labels();
		echo '<table class="w"><tr><th>تامین‌کننده</th><th>وضعیت</th><th>اقلام</th><th>میزان فروش</th><th>رهگیری / لغو</th></tr>';
		foreach ( $subs as $tid => $s ) {
			$names = array();
			foreach ( (array) $s['items'] as $it ) { $names[] = $it['name'] . ' ×' . (int) $it['qty']; }
			$cls = 'cancel_pending' === $s['status'] ? 'vio' : ( 'completed' === $s['status'] ? 'ok' : ( 'cancelled' === $s['status'] ? 'bad' : '' ) );
			echo '<tr><td>' . esc_html( DSupp::term_name( $tid ) ) . '</td><td><span class="pill ' . esc_attr( $cls ) . '">' . esc_html( $labels[ $s['status'] ] ?? $s['status'] ) . '</span></td>';
			echo '<td>' . esc_html( implode( '، ', $names ) ) . '</td><td>' . esc_html( self::money( $s['cost'] ) ) . ( ! empty( $s['no_cost'] ) ? '<br><span class="pill warn">بدون قیمت تامین</span>' : '' ) . '</td><td>';
			if ( ! empty( $s['track'] ) ) { echo 'کد: <span class="ltr">' . esc_html( (string) $s['track'] ) . '</span><br>'; }
			if ( ! empty( $s['cancel'] ) ) {
				$c = $s['cancel'];
				echo '<b>' . esc_html( (string) $c['reason'] ) . '</b>: ' . esc_html( (string) $c['text'] );
				if ( 'pending' === $c['state'] ) { self::decide_form( $o->get_id(), $tid ); }
				else { echo '<br><span class="pill ' . ( 'approved' === $c['state'] ? 'ok' : 'bad' ) . '">' . ( 'approved' === $c['state'] ? 'تأیید شد' : 'رد شد' ) . '</span> ' . esc_html( (string) ( $c['note'] ?? '' ) ); }
			}
			echo '</td></tr>';
		}
		echo '</table>';
		self::reassign_ui( $o, $subs );
		echo '</div>';
	}


	protected static function ra_msg( $c ) {
		$m = array(
			'badstate' => 'فقط سفارش‌های «در حال انجام» قابل انتقال‌اند؛ پس از ثبت رهگیری، تکمیل یا درخواست لغو، انتقال ممکن نیست.',
			'badsup'   => 'تامین‌کنندهٔ مقصد معتبر یا فعال نیست.',
			'noorder'  => 'سفارش پیدا نشد.',
			'nochange' => 'تغییری انتخاب نشده بود.',
		);
		return $m[ $c ] ?? 'انجام نشد.';
	}

	/** (v3.12.0) واگذاری سفارش به تامین‌کنندهٔ دیگر / ارسال توسط مرکز (بدون تامین‌کننده) */
	protected static function reassign_ui( $o, array $subs ) {
		$sups = DSupp::suppliers();
		$oid  = (int) $o->get_id();
		echo '<div style="margin-top:14px;padding:12px 14px;border:1px dashed #c3c4c7;border-radius:10px"><b>واگذاری سفارش</b><p class="muted" style="margin:4px 0 10px">سفارش را به تامین‌کنندهٔ دیگری بدهید یا «ارسال توسط خودم» را بزنید تا از پنل تامین‌کننده خارج شود. فقط تا پیش از ثبت رهگیری/لغو ممکن است.</p>';
		echo '<div id="dsupp-ra-rows">';
		if ( $subs ) {
			foreach ( $subs as $tid => $s ) {
				$can = in_array( $s['status'], array( 'processing', 'on-hold' ), true );
				echo '<p style="margin:6px 0"><b>' . esc_html( DSupp::term_name( $tid ) ) . '</b> ← <select class="dsupp-ra-sel" data-from="' . (int) $tid . '"' . ( $can ? '' : ' disabled' ) . '><option value="">بدون تغییر</option><option value="0">ارسال توسط خودم (بدون تامین‌کننده)</option>';
				foreach ( $sups as $t ) { if ( (int) $t->term_id !== (int) $tid ) { echo '<option value="' . (int) $t->term_id . '">' . esc_html( $t->name ) . '</option>'; } }
				echo '</select>' . ( $can ? '' : ' <span class="muted">(در این وضعیت قابل انتقال نیست)</span>' ) . '</p>';
			}
		} else {
			echo '<p style="margin:6px 0">اختصاص به: <select class="dsupp-ra-sel" data-from="new"><option value="">بدون تغییر</option>';
			foreach ( $sups as $t ) { echo '<option value="' . (int) $t->term_id . '">' . esc_html( $t->name ) . '</option>'; }
			echo '</select></p>';
		}
		echo '</div><button type="button" class="button button-primary" id="dsupp-ra-go">اعمال</button></div>';
		echo '<script>(function(){var b=document.getElementById("dsupp-ra-go");if(!b)return;b.addEventListener("click",function(){var sel=document.querySelectorAll(".dsupp-ra-sel"),f=document.createElement("form");f.method="post";f.action=' . wp_json_encode( admin_url( 'admin-post.php' ) ) . ';var n=0;function add(k,v){var i=document.createElement("input");i.type="hidden";i.name=k;i.value=v;f.appendChild(i);}'
			. 'add("action","dsupp_reassign");add("oid",' . $oid . ');add("_wpnonce",' . wp_json_encode( wp_create_nonce( 'dsupp_reassign_' . $oid ) ) . ');'
			. 'Array.prototype.forEach.call(sel,function(s){if(s.value!==""&&!s.disabled){add("map["+s.getAttribute("data-from")+"]",s.value);n++;}});'
			. 'if(!n){alert("تغییری انتخاب نشده است.");return;}if(!confirm("سفارش به تامین‌کنندهٔ انتخاب‌شده منتقل شود؟")){return;}document.body.appendChild(f);f.submit();});})();</script>';
	}

	public static function handle_reassign() {
		$oid = isset( $_POST['oid'] ) ? absint( $_POST['oid'] ) : 0; // phpcs:ignore
		if ( ! current_user_can( self::CAP ) ) { wp_die( 'دسترسی غیرمجاز' ); }
		check_admin_referer( 'dsupp_reassign_' . $oid );
		$map = array();
		foreach ( (array) ( $_POST['map'] ?? array() ) as $k => $v ) { $map[ 'new' === $k ? 'new' : absint( $k ) ] = absint( $v ); } // phpcs:ignore
		$r = DSupp_Orders::reassign( $oid, $map );
		$o = $oid && function_exists( 'wc_get_order' ) ? wc_get_order( $oid ) : null;
		$u = $o ? $o->get_edit_order_url() : admin_url( 'admin.php?page=wc-orders' );
		wp_safe_redirect( add_query_arg( 'dsupp_ra', $r, $u ) );
		exit;
	}

	/* ---------------- صفحه: مدیریت تامین‌کننده‌ها ---------------- */

	public static function page_manage() {
		if ( ! current_user_can( self::CAP ) ) { wp_die( 'دسترسی غیرمجاز' ); }
		echo '<div class="wrap dsupa" dir="rtl">';
		self::css();
		echo '<h1>مدیریت تامین‌کننده‌ها</h1>';
		self::msg( array(
			'st_active'     => 'همکاری دوباره فعال شد.',
			'st_suspended'  => 'همکاری تعلیق شد؛ محصولات ناموجود و سفارش جدید پذیرفته نمی‌شود.',
			'st_terminated' => 'همکاری قطع شد و گزینه‌های انتخابی اعمال گردید.',
			'err_reason'    => 'برای تعلیق یا قطع همکاری، دلیل (حداقل ۱۰ نویسه) الزامی است — این دلیل در دفتر ممیزی ثبت و به تامین‌کننده نمایش داده می‌شود.',
		) );
		$terms = DSupp::suppliers();
		echo '<div class="box"><p class="muted" style="margin:0;line-height:2"><b>تعلیق</b> موقت و برگشت‌پذیر است: محصولات تامین‌کننده در همهٔ سایت‌ها ناموجود می‌شود و سفارش جدید نمی‌گیرد، سفارش‌های جاری ادامه دارد. <b>قطع همکاری</b> پایان رابطه است و گزینه‌های محصولات، سفارش‌های باز و تسویه را شما انتخاب می‌کنید. تسویهٔ مالی در هر دو حالت طبق قاعدهٔ «تکمیل + مهلت مرجوعی» ادامه دارد و تامین‌کننده صورت‌حساب خود را در پنل می‌بیند.</p></div>';
		if ( ! $terms ) {
			echo '<div class="box"><p class="muted">هنوز تامین‌کننده‌ای ندارید.</p></div></div>';
			return;
		}
		echo '<div class="box"><table class="w"><tr><th>تامین‌کننده</th><th>وضعیت</th><th>محصولات</th><th>سفارش در جریان</th><th>لغو معلق</th><th>نرخ لغو</th><th>مانده قابل پرداخت</th><th>عملیات</th></tr>';
		foreach ( $terms as $t ) {
			$tid  = (int) $t->term_id;
			$st   = DSupp_State::get( $tid );
			$perf = DSupp_Orders::perf( $tid );
			$fin  = DSupp_Orders::finance( $tid );
			$stats = DSupp_Orders::stats( $tid );
			$cls  = 'active' === $st['state'] ? 'ok' : ( 'suspended' === $st['state'] ? 'warn' : 'bad' );
			$warn = $perf['rate'] >= DSupp_Orders::warn_pct() && $perf['orders'] >= 5;
			echo '<tr><td><b>' . esc_html( $t->name ) . '</b></td>';
			echo '<td><span class="pill ' . $cls . '">' . esc_html( DSupp_State::label( $st['state'] ) ) . '</span>' . ( ! empty( $st['reason'] ) ? '<br><span class="muted">' . esc_html( (string) $st['reason'] ) . '</span>' : '' ) . '</td>';
			echo '<td>' . (int) ( $t->count ?? 0 ) . '</td><td>' . (int) $stats['active'] . '</td><td>' . (int) $stats['pending_cancel'] . '</td>';
			echo '<td>' . ( $warn ? '<span class="pill bad">' : '<span>' ) . esc_html( (string) $perf['rate'] ) . '٪</span><br><span class="muted">' . (int) $perf['approved'] . ' از ' . (int) $perf['orders'] . '</span></td>';
			echo '<td>' . esc_html( self::money( max( 0, $fin['balance'] ) ) ) . ( $fin['frozen'] > 0 ? '<br><span class="muted">فریز: ' . esc_html( self::money( $fin['frozen'] ) ) . '</span>' : '' ) . '</td><td>';
			self::state_forms( $tid, $st['state'] );
			echo '</td></tr>';
		}
		echo '</table></div>';

		$rows = array_reverse( (array) get_option( DSupp_State::AUDIT, array() ) );
		echo '<div class="box"><h2>دفتر ممیزی (۵۰ رویداد آخر)</h2>';
		if ( ! $rows ) { echo '<p class="muted">هنوز رویدادی ثبت نشده.</p>'; }
		else {
			echo '<table class="w"><tr><th>زمان</th><th>رویداد</th><th>تامین‌کننده</th><th>کاربر</th><th>جزئیات</th></tr>';
			foreach ( array_slice( $rows, 0, 50 ) as $r ) {
				echo '<tr><td>' . esc_html( DSupp::jdate( 'Y/m/d H:i', (int) $r['t'] ) ) . '</td><td>' . esc_html( (string) $r['a'] ) . '</td><td>' . esc_html( DSupp::term_name( (int) $r['tid'] ) ) . '</td><td>' . esc_html( (string) $r['u'] ) . '</td><td class="muted">' . esc_html( wp_json_encode( $r['d'], JSON_UNESCAPED_UNICODE ) ) . '</td></tr>';
			}
			echo '</table>';
		}
		echo '</div></div>';
	}

	protected static function state_forms( $tid, $state ) {
		$act = esc_url( admin_url( 'admin-post.php' ) );
		$hid = function ( $to ) use ( $tid ) {
			wp_nonce_field( 'dsupp_state_change' );
			echo '<input type="hidden" name="action" value="dsupp_state_change"><input type="hidden" name="dsupp_tid" value="' . (int) $tid . '"><input type="hidden" name="dsupp_to" value="' . esc_attr( $to ) . '">';
		};
		if ( 'active' !== $state ) {
			echo '<form method="post" action="' . $act . '" onsubmit="return confirm(\'همکاری دوباره فعال شود؟\');">';
			$hid( 'active' );
			echo '<button class="button">فعال‌سازی مجدد</button></form>';
		}
		if ( 'active' === $state ) {
			echo '<details><summary>تعلیق موقت</summary><form method="post" action="' . $act . '">';
			$hid( 'suspended' );
			echo '<textarea name="dsupp_reason" rows="2" placeholder="دلیل تعلیق (اجباری)"></textarea><button class="button" onclick="return confirm(\'محصولات این تامین‌کننده ناموجود و سفارش جدید متوقف شود؟\');">تعلیق</button></form></details>';
		}
		if ( 'terminated' !== $state ) {
			echo '<details><summary style="color:#b32d2e">قطع همکاری…</summary><form method="post" action="' . $act . '" style="max-width:340px">';
			$hid( 'terminated' );
			echo '<textarea name="dsupp_reason" rows="2" placeholder="دلیل قطع همکاری (اجباری)"></textarea>';
			echo '<p><b>محصولات:</b><br><label><input type="radio" name="dsupp_o_products" value="hide" checked> ناموجود بمانند (برگشت‌پذیر)</label><br><label><input type="radio" name="dsupp_o_products" value="draft"> پیش‌نویس شوند (از کاتالوگ خارج)</label><br><label><input type="radio" name="dsupp_o_products" value="unlink"> از تامین‌کننده جدا شوند (بی‌تامین‌کننده، برای تخصیص مجدد)</label></p>';
			echo '<p><b>سفارش‌های باز:</b><br><label><input type="radio" name="dsupp_o_orders" value="complete" checked> اجازهٔ تحویل تا پایان</label><br><label><input type="radio" name="dsupp_o_orders" value="cancel"> لغو همه و بازگشت وجه به فروشنده‌ها</label></p>';
			echo '<p><b>تسویه:</b><br><label><input type="radio" name="dsupp_o_balance" value="pay" checked> طبق برنامه (پس از تکمیل + مهلت مرجوعی)</label><br><label><input type="radio" name="dsupp_o_balance" value="hold"> نگه‌داشتن تا بررسی نهایی مرکز</label></p>';
			echo '<button class="button button-primary" style="background:#b32d2e;border-color:#b32d2e" onclick="return confirm(\'قطع همکاری انجام شود؟ این اقدام در دفتر ممیزی ثبت می‌شود.\');">قطع همکاری</button></form></details>';
		}
	}

	public static function handle_state() {
		self::guard( 'dsupp_state_change' );
		$tid = isset( $_POST['dsupp_tid'] ) ? absint( $_POST['dsupp_tid'] ) : 0;
		$to  = isset( $_POST['dsupp_to'] ) ? sanitize_key( wp_unslash( $_POST['dsupp_to'] ) ) : '';
		if ( ! $tid || ! in_array( $to, array( 'active', 'suspended', 'terminated' ), true ) ) { self::back( 'dsupp-manage', 'err_reason' ); }
		$reason = isset( $_POST['dsupp_reason'] ) ? sanitize_textarea_field( wp_unslash( $_POST['dsupp_reason'] ) ) : '';
		$len    = function_exists( 'mb_strlen' ) ? mb_strlen( $reason, 'UTF-8' ) : strlen( $reason );
		if ( 'active' !== $to && $len < 10 ) { self::back( 'dsupp-manage', 'err_reason' ); }
		$opts = array();
		if ( 'terminated' === $to ) {
			$pick = function ( $k, $allowed, $def ) {
				$v = isset( $_POST[ $k ] ) ? sanitize_key( wp_unslash( $_POST[ $k ] ) ) : $def; // phpcs:ignore
				return in_array( $v, $allowed, true ) ? $v : $def;
			};
			$opts = array(
				'products' => $pick( 'dsupp_o_products', array( 'hide', 'draft', 'unlink' ), 'hide' ),
				'orders'   => $pick( 'dsupp_o_orders', array( 'complete', 'cancel' ), 'complete' ),
				'balance'  => $pick( 'dsupp_o_balance', array( 'pay', 'hold' ), 'pay' ),
			);
		}
		DSupp_State::set( $tid, $to, $reason, $opts );
		if ( 'terminated' === $to ) { self::apply_termination( $tid, $opts ); }
		self::back( 'dsupp-manage', 'st_' . $to );
	}

	/** اجرای گزینه‌های قطع همکاری (محصولات/سفارش‌های باز) */
	protected static function apply_termination( $tid, array $opts ) {
		$ids = get_posts( array(
			'post_type' => 'product', 'post_status' => array( 'publish', 'pending', 'private', 'draft' ), 'posts_per_page' => -1, 'fields' => 'ids',
			'tax_query' => array( array( 'taxonomy' => DSUPP_TAX, 'field' => 'term_id', 'terms' => array( (int) $tid ) ) ),
		) );
		if ( 'draft' === $opts['products'] ) {
			foreach ( (array) $ids as $pid ) { wp_update_post( array( 'ID' => (int) $pid, 'post_status' => 'draft' ) ); }
		} elseif ( 'unlink' === $opts['products'] ) {
			foreach ( (array) $ids as $pid ) {
				wp_set_object_terms( (int) $pid, array(), DSUPP_TAX, false );
				delete_post_meta( (int) $pid, DSUPP_META_TID );
				delete_post_meta( (int) $pid, DSUPP_META_TNAME );
				delete_post_meta( (int) $pid, DSUPP_META_TSLUG );
				update_post_meta( (int) $pid, '_dsupp_unlinked_from', (int) $tid );
			}
		}
		if ( 'cancel' === $opts['orders'] ) {
			$n = 0;
			foreach ( DSupp_Orders::supplier_rows( $tid ) as $r ) {
				if ( 'processing' === $r['sub']['status'] ) {
					if ( 'decided_ok' === DSupp_Orders::system_cancel( $r['oid'], $tid, 'قطع همکاری با تامین‌کننده توسط مرکز' ) ) { $n++; }
				}
			}
			DSupp_State::audit( 'termination_orders_cancelled', $tid, array( 'count' => $n ) );
		}
		DSupp_State::requeue_products( $tid );
	}

	/* ---------------- صفحه: تنظیمات + قانون همگانی سود ---------------- */

	public static function global_box() {
		$g = DSupp_Panel::global_markup();
		echo '<div class="box"><h2>قانون همگانی سود مرکز</h2>';
		if ( empty( $g['configured'] ) ) {
			echo '<div class="notice notice-warning inline"><p>قانون همگانی هنوز تنظیم نشده است؛ تا آن زمان محصولاتی که سود اختصاصی یا قانون تامین‌کننده ندارند با سود ۰٪ (= قیمت تامین) قیمت‌گذاری می‌شوند. این را تنظیم کنید.</p></div>';
		}
		echo '<p class="muted" style="line-height:2;margin-top:0">قیمت فروش = قیمت تامین‌کننده + سود مرکز، گردشده به بالای ۱٬۰۰۰ تومان. اولویت: سود اختصاصی محصول (صفحهٔ ویرایش محصول) ← قانون هر تامین‌کننده (پایین) ← این قانون همگانی. تامین‌کننده فقط قیمت خودش را می‌بیند و فروشنده فقط قیمت نهایی را؛ هیچ‌کدام از سود مرکز مطلع نمی‌شوند.</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="row">';
		wp_nonce_field( 'dsupp_global_save' );
		echo '<input type="hidden" name="action" value="dsupp_global_save">';
		echo '<select name="dsupp_gtype"><option value="percent"' . selected( $g['type'], 'percent', false ) . '>درصد روی قیمت تامین (٪)</option><option value="fixed"' . selected( $g['type'], 'fixed', false ) . '>مبلغ ثابت (تومان)</option></select>';
		echo '<input type="text" class="ltr" name="dsupp_gvalue" value="' . esc_attr( (string) ( $g['value'] ?: '' ) ) . '" placeholder="مثلاً 15" style="width:120px"> ';
		echo '<span class="muted">نمونه: قیمت تامین ۱٬۰۰۰٬۰۰۰ ← فروش <b>' . esc_html( number_format( DSupp_Panel::price_final( 1000000, array( 'type' => $g['type'], 'value' => $g['value'] ) ) ) ) . '</b> تومان</span> ';
		echo '<button class="button button-primary">ذخیره قانون همگانی</button></form>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-top:10px">';
		wp_nonce_field( 'dsupp_global_recalc' );
		echo '<input type="hidden" name="action" value="dsupp_global_recalc"><button class="button" onclick="return confirm(\'قیمت همهٔ محصولات منتشرشدهٔ همهٔ تامین‌کننده‌ها دوباره محاسبه شود؟\');">بازمحاسبهٔ قیمت همهٔ محصولات تامین‌کننده‌ها</button></form></div>';
	}

	public static function handle_global() {
		self::guard( 'dsupp_global_save' );
		$t = isset( $_POST['dsupp_gtype'] ) ? sanitize_key( wp_unslash( $_POST['dsupp_gtype'] ) ) : 'percent';
		if ( ! in_array( $t, array( 'percent', 'fixed' ), true ) ) { $t = 'percent'; }
		$v = max( 0.0, (float) DSupp::norm_num( wp_unslash( $_POST['dsupp_gvalue'] ?? '' ) ) );
		update_option( DSupp_Panel::OPT_GLOBAL, array( 'type' => $t, 'value' => $v ), false );
		DSupp_State::audit( 'global_markup', 0, array( 'type' => $t, 'value' => $v ) );
		self::back( 'dsupp-pricing', 'g_saved' );
	}

	public static function handle_global_recalc() {
		self::guard( 'dsupp_global_recalc' );
		$n = 0;
		foreach ( DSupp::suppliers() as $t ) { $n += DSupp_Panel::recalc_supplier( (int) $t->term_id ); }
		DSupp_State::audit( 'global_recalc', 0, array( 'count' => $n ) );
		self::back( 'dsupp-pricing', 'g_recalc', array( 'n' => $n ) );
	}

	public static function page_settings() {
		if ( ! current_user_can( self::CAP ) ) { wp_die( 'دسترسی غیرمجاز' ); }
		echo '<div class="wrap dsupa" dir="rtl">';
		self::css();
		echo '<h1>تنظیمات تامین‌کننده‌ها</h1>';
		self::msg( array( 'saved' => 'تنظیمات ذخیره شد.' ) );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'dsupp_settings_save' );
		echo '<input type="hidden" name="action" value="dsupp_settings_save">';
		echo '<div class="box"><h2>مالی</h2>';
		echo '<p><label>مهلت مرجوعی پیش از آزادسازی وجه (روز): <input type="number" min="0" max="90" name="dsupp_days" value="' . (int) DSupp_Orders::return_days() . '" style="width:90px"></label><br><span class="muted">وجه هر سفارش پس از «تکمیل شده» و گذشت این مدت قابل تسویه می‌شود. این عدد را با مهلت درخواست مرجوعی مشتری هماهنگ نگه دارید.</span></p>';
		echo '<p><label>مبلغ ارسال متعلق به تامین‌کننده به‌ازای هر سفارش (تومان): <input type="number" min="0" step="1000" name="dsupp_ship" value="' . (int) DSupp_Orders::ship_amount() . '" style="width:150px"></label><br><span class="muted">این مبلغ هنگام ایجاد زیرسفارش، یک‌بار به فروشِ تامین‌کننده از آن سفارش افزوده می‌شود (مثلاً 200000). روی سفارش‌های قبلی خودکار اثر ندارد؛ برای آن‌ها دکمهٔ زیر را بزنید. صفر = غیرفعال.</span><br><button type="submit" class="button" formaction="' . esc_url( admin_url( 'admin-post.php?action=dsupp_ship_apply' ) ) . '" onclick="return confirm(\'مبلغ ارسال به همهٔ سفارش‌های موجود تامین‌کننده‌ها (غیر از لغوشده‌ها و آن‌هایی که قبلاً دارند) اضافه شود؟\');">ذخیره و اعمال روی سفارش‌های موجود</button></p>';
		echo '<p><label>پس از ثبت کد رهگیری توسط تامین‌کننده:<br><select name="dsupp_trk"><option value="yes"' . selected( DSupp_Orders::track_completes() ? 'yes' : 'no', 'yes', false ) . '>سفارش بلافاصله «تکمیل شده» شود (پیش‌فرض)</option><option value="no"' . selected( DSupp_Orders::track_completes() ? 'yes' : 'no', 'no', false ) . '>فقط «تحویل به پست» شود و مرکز بعداً تکمیل کند</option></select></label><br><span class="muted">با حالت دوم، آزادسازی وجه تامین‌کننده به تکمیل دستی توسط مرکز بستگی دارد (محتاط‌تر است).</span></p></div>';
		echo '<div class="box"><h2>عملکرد</h2><p><label>حد هشدار نرخ لغو (٪): <input type="number" min="1" max="100" name="dsupp_warn" value="' . (int) DSupp_Orders::warn_pct() . '" style="width:90px"></label><br><span class="muted">بالاتر از این نرخ، هشدار در پنل تامین‌کننده و علامت قرمز در مدیریت نمایش داده می‌شود. جریمهٔ مالی خودکار وجود ندارد؛ در صورت نیاز در قرارداد همکاری ذکر شود.</span></p></div>';
		echo '<div class="box"><h2>ثبت‌نام عمومی تامین‌کننده</h2><p><label>ثبت‌نام عمومی: <select name="dsupp_signup_open"><option value="yes"' . selected( DSupp_Signup::is_open() ? 'yes' : 'no', 'yes', false ) . '>باز (با تأیید مرکز)</option><option value="no"' . selected( DSupp_Signup::is_open() ? 'yes' : 'no', 'no', false ) . '>بسته</option></select></label><br><span class="muted">فرم ثبت‌نام: صفحهٔ پنل با <code>?dsupp_view=register</code> یا کد کوتاه <code>[dastyar_supplier_register]</code> (پیش‌فرض روی «ورود» باز می‌شود؛ برای باز شدن روی ثبت‌نام: <code>[dastyar_supplier_register start="register"]</code>). بررسی درخواست‌ها در «درخواست‌های ثبت‌نام».</span></p>';
		echo '<p><label>الگوی پیامک تأیید (اختیاری): <input type="text" class="ltr" name="dsupp_sms_ok" value="' . esc_attr( (string) get_option( DSupp_Signup::OPT_SMS_OK, '' ) ) . '" style="width:200px"></label> <span class="muted">متغیر: name</span></p>';
		echo '<p><label>الگوی پیامک رد (اختیاری): <input type="text" class="ltr" name="dsupp_sms_no" value="' . esc_attr( (string) get_option( DSupp_Signup::OPT_SMS_NO, '' ) ) . '" style="width:200px"></label> <span class="muted">متغیرها: name و reason (به‌ترتیب)</span></p></div>';
		echo '<div class="box"><h2>پیامک‌های تامین‌کننده</h2><p class="muted">کد الگوی هر رویداد را از سامانهٔ پیامک وارد کنید (خالی = ارسال نمی‌شود). نام متغیرهای الگو باید دقیقاً همان‌هایی باشد که کنار هر رویداد آمده.</p>';
		foreach ( DSupp_Inbox::sms_events() as $k => $ev ) {
			echo '<p><label>' . esc_html( $ev[1] ) . ': <input type="text" class="ltr" name="dsupp_sms_' . esc_attr( $k ) . '" value="' . esc_attr( (string) get_option( $ev[0], '' ) ) . '" style="width:200px"></label> <span class="muted">متغیرها: <code>' . esc_html( $ev[2] ) . '</code></span></p>';
		}
		echo '<p><label>ترتیب متغیرهای الگوی «ثبت سفارش جدید»: <input type="text" class="ltr" name="dsupp_sms_order_vars" value="' . esc_attr( implode( ', ', DSupp_Inbox::order_vars() ) ) . '" style="width:420px"></label><br><span class="muted">به همان ترتیبی که در متن الگوی ملی پیامک ({0}، {1}، …) آمده بنویسید. مقدارهای مجاز: <code>name, order, items, count, date, receiver, address, phone</code> (name نام تامین‌کننده، items اقلام «نام ×تعداد»، count تعداد کل اقلام، receiver/address/phone گیرنده و نشانی ارسال). مثال: <code>name, order, items, address</code>. پیش‌فرض: <code>name, order</code>.</span></p>';
		echo '</div>';
		$lm = DSupp_OTP::mode();
		echo '<div class="box"><h2>روش ورود تامین‌کنندگان</h2><p><label>روش ورود: <select name="dsupp_login_mode">';
		foreach ( DSupp_OTP::modes() as $k => $l ) { echo '<option value="' . esc_attr( $k ) . '"' . selected( $lm, $k, false ) . '>' . esc_html( $l ) . '</option>'; }
		echo '</select></label><br><span class="muted">کد پیامکی از همان الگوی «کد ورود» پیامک دستیار شاپ (مثل ورود فروشنده) ارسال می‌شود. ' . ( DSupp_OTP::available() ? '<b style="color:#047857">پیامک آماده است.</b>' : '<b style="color:#b91c1c">پیامک آماده نیست</b> (سرویس خاموش یا الگوی کد ورود تعریف نشده) — تا آماده شدن، فقط گذرواژه کار می‌کند.' ) . ' موبایل از مشخصات ثبت‌نام یا تلفن ثبت‌شدهٔ تامین‌کننده خوانده می‌شود.</span></p></div>';
		echo '<div class="box"><h2>قوانین و قرارداد همکاری</h2><p><label>نشانی صفحهٔ قوانین: <input type="url" class="ltr" name="dsupp_terms" value="' . esc_attr( (string) get_option( DSupp_Panel::OPT_TERMS_URL, '' ) ) . '" style="width:420px" placeholder="https://..."></label></p>';
		echo '<p><label>نسخهٔ قوانین: <input type="text" class="ltr" name="dsupp_terms_ver" value="' . esc_attr( (string) get_option( DSupp_Panel::OPT_TERMS_VER, '1' ) ) . '" style="width:90px"></label><br><span class="muted">اگر نشانی را پر کنید، هر تامین‌کننده پیش از استفاده باید قوانین را بپذیرد (با نسخه/زمان/IP ثبت می‌شود). با تغییر نسخه، همه دوباره می‌پذیرند. متن قرارداد را با مشاور حقوقی تنظیم کنید: قیمت‌گذاری، لغو، مرجوعی، تسویه، تعلیق و قطع همکاری.</span></p></div>';
		echo '<p><button class="button button-primary">ذخیره تنظیمات</button></p></form></div>';
	}

	public static function handle_ship_apply() {
		self::guard( 'dsupp_settings_save' );
		update_option( DSupp_Orders::OPT_SHIP, (float) DSupp::norm_num( (string) wp_unslash( $_POST['dsupp_ship'] ?? 0 ) ), false );
		$n = DSupp_Orders::apply_ship_existing();
		self::back( 'dsupp-settings', 'saved', array( 'dsupp_n' => $n ) );
	}

	public static function handle_settings() {
		self::guard( 'dsupp_settings_save' );
		update_option( DSupp_Orders::OPT_DAYS, max( 0, min( 90, absint( $_POST['dsupp_days'] ?? 7 ) ) ), false );
		update_option( DSupp_Orders::OPT_SHIP, (float) DSupp::norm_num( (string) wp_unslash( $_POST['dsupp_ship'] ?? 0 ) ), false );
		update_option( DSupp_Orders::OPT_TRACK_DONE, ( isset( $_POST['dsupp_trk'] ) && 'no' === sanitize_key( wp_unslash( $_POST['dsupp_trk'] ) ) ) ? 'no' : 'yes', false );
		update_option( DSupp_Orders::OPT_WARN, max( 1, min( 100, absint( $_POST['dsupp_warn'] ?? 10 ) ) ), false );
		update_option( DSupp_Panel::OPT_TERMS_URL, esc_url_raw( wp_unslash( $_POST['dsupp_terms'] ?? '' ) ), false );
		update_option( DSupp_Panel::OPT_TERMS_VER, sanitize_text_field( wp_unslash( $_POST['dsupp_terms_ver'] ?? '1' ) ), false );
		$lmode = isset( $_POST['dsupp_login_mode'] ) ? sanitize_key( wp_unslash( $_POST['dsupp_login_mode'] ) ) : 'both';
		update_option( DSupp_OTP::OPT_MODE, isset( DSupp_OTP::modes()[ $lmode ] ) ? $lmode : 'both', false );
		update_option( DSupp_Signup::OPT_OPEN, ( isset( $_POST['dsupp_signup_open'] ) && 'no' === sanitize_key( wp_unslash( $_POST['dsupp_signup_open'] ) ) ) ? 'no' : 'yes', false );
		update_option( DSupp_Signup::OPT_SMS_OK, sanitize_text_field( wp_unslash( $_POST['dsupp_sms_ok'] ?? '' ) ), false );
		update_option( DSupp_Signup::OPT_SMS_NO, sanitize_text_field( wp_unslash( $_POST['dsupp_sms_no'] ?? '' ) ), false );
		foreach ( DSupp_Inbox::sms_events() as $k => $ev ) {
			update_option( $ev[0], sanitize_text_field( wp_unslash( $_POST[ 'dsupp_sms_' . $k ] ?? '' ) ), false );
		}
		update_option( DSupp_Inbox::OPT_ORDER_VARS, sanitize_text_field( wp_unslash( $_POST['dsupp_sms_order_vars'] ?? 'name, order' ) ), false );
		DSupp_State::audit( 'settings_saved', 0, array() );
		self::back( 'dsupp-settings', 'saved' );
	}
}
