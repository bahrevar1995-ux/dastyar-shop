<?php
/**
 * DastyarC_Rooms — تب «اتاق بسته‌ها» در منوی افزونه فروشنده (v1.22.1)
 *
 * هر بستهٔ پیشنهادی که فروشنده خریده یک اتاق دارد: معرفی مسئول مستقیم بسته، ثبت پیام (سؤال/ایده/مشکل)
 * در قالب پاپ‌آپ، گفتگوها و «صندوق ایده‌ها» با وضعیت پیگیری. زیرمجموعهٔ این تب «رصد گفتگوها»
 * (گفتگوهای مشتریان سایت با پشتیبان — فقط‌خواندنی) است.
 * داده‌ها از مرکز می‌آید (/rooms و /tickets)؛ پاسخ‌دادن از همان فرم پاسخ تیکت انجام می‌شود.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class DastyarC_Rooms {

	public function __construct() {
		add_action( 'admin_post_dastyarc_room_post', array( $this, 'handle_post' ) );
	}

	protected static function hub( $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => 'dastyarc-hub', 'tab' => 'rooms' ), $args ), admin_url( 'admin.php' ) );
	}

	protected static function flash( $msg, $type = 'success' ) {
		set_transient( 'dastyarc_notice_' . get_current_user_id(), array( $msg, $type ), 60 );
	}

	public function handle_post() {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! wp_verify_nonce( sanitize_key( $_POST['_wpnonce'] ?? '' ), 'dastyarc_room_post' ) ) {
			wp_die( 'دسترسی غیرمجاز' );
		}
		$pkg = sanitize_key( wp_unslash( (string) ( $_POST['pkg'] ?? '' ) ) );
		$res = DastyarC_Client::request( 'POST', 'tickets', array(
			'subject' => sanitize_text_field( wp_unslash( (string) ( $_POST['subject'] ?? '' ) ) ),
			'message' => sanitize_textarea_field( wp_unslash( (string) ( $_POST['message'] ?? '' ) ) ),
			'pkg'     => $pkg,
			'kind'    => sanitize_key( wp_unslash( (string) ( $_POST['kind'] ?? '' ) ) ),
		) );
		if ( is_wp_error( $res ) ) {
			self::flash( 'ثبت پیام ناموفق بود: ' . $res->get_error_message(), 'error' );
		} else {
			delete_transient( 'dastyarc_tickets' );
			if ( class_exists( 'DastyarC_Ticket_Bell' ) ) {
				DastyarC_Ticket_Bell::flag_beep();
			}
			self::flash( 'پیام شما برای مسئول بسته ثبت شد؛ پاسخ در همین اتاق اعلام می‌شود.' );
		}
		wp_safe_redirect( self::hub( array( 'pkg' => $pkg ) ) );
		exit;
	}

	/** @return array [rooms[], kinds[], ideas[], tickets[], error] */
	protected static function load() {
		$rooms = get_transient( 'dastyarc_rooms' );
		$err   = '';
		if ( ! is_array( $rooms ) ) {
			$res = DastyarC_Client::configured() ? DastyarC_Client::request( 'GET', 'rooms' ) : new WP_Error( 'x', 'ابتدا اتصال را در «تنظیمات دستیار» کامل کنید.' );
			if ( is_wp_error( $res ) ) {
				$err   = $res->get_error_message();
				$rooms = array( 'data' => array(), 'kinds' => array(), 'ideas' => array() );
			} else {
				$rooms = array( 'data' => (array) ( $res['data'] ?? array() ), 'kinds' => (array) ( $res['kinds'] ?? array() ), 'ideas' => (array) ( $res['ideas'] ?? array() ) );
				set_transient( 'dastyarc_rooms', $rooms, 120 );
			}
		}
		$cache = get_transient( 'dastyarc_tickets' );
		if ( ! is_array( $cache ) || ! isset( $cache['items'] ) ) {
			$res = DastyarC_Client::configured() ? DastyarC_Client::tickets() : new WP_Error( 'x', '' );
			if ( is_wp_error( $res ) ) {
				$cache = array( 'items' => array(), 'meta' => array() );
				$err   = $err ?: $res->get_error_message();
			} else {
				$cache = array( 'items' => (array) ( $res['data'] ?? array() ), 'meta' => (array) ( $res['meta'] ?? array() ) );
				set_transient( 'dastyarc_tickets', $cache, 60 );
			}
		}
		return array( $rooms['data'], $rooms['kinds'], $rooms['ideas'], $cache['items'], $err );
	}

	protected static function map( array $list ) {
		$m = array();
		foreach ( $list as $x ) {
			if ( isset( $x['id'] ) ) {
				$m[ $x['id'] ] = $x;
			}
		}
		return $m;
	}

	public static function render() {
		$view = 'chats' === sanitize_key( (string) ( $_GET['view'] ?? '' ) ) ? 'chats' : 'rooms'; // phpcs:ignore
		self::css();
		echo '<div class="dcrm-sub">';
		printf( '<a class="%s" href="%s">%s اتاق بسته‌ها</a>', 'rooms' === $view ? 'on' : '', esc_url( self::hub() ), DastyarC_Ui::icon( 'box', 14 ) ); // phpcs:ignore
		printf( '<a class="%s" href="%s">%s رصد گفتگوها <small>(مشتریان سایت شما و پشتیبان)</small></a>', 'chats' === $view ? 'on' : '', esc_url( self::hub( array( 'view' => 'chats' ) ) ), DastyarC_Ui::icon( 'ticket', 14 ) ); // phpcs:ignore
		printf( '<button type="button" class="dcrm-bset" id="dcsuOpen">%s تنظیمات حباب‌ها</button>', DastyarC_Ui::icon( 'gear', 14 ) ); // phpcs:ignore
		echo '</div>';
		DastyarC_Support_UI::render_dialog();
		self::bubble_js();
		if ( 'chats' === $view ) {
			DastyarC_Support_UI::render_chats();
			return;
		}
		self::render_rooms();
	}

	protected static function render_rooms() {
		list( $rooms, $kinds, $ideas, $tickets, $err ) = self::load();
		$kmap = self::map( $kinds );
		$imap = self::map( $ideas );
		if ( $err ) {
			echo '<div class="dcx2-notice x-bad">خطا در دریافت اطلاعات اتاق‌ها: ' . esc_html( $err ) . '</div>';
		}
		if ( ! $rooms ) {
			echo '<section class="dcx2-card"><div class="in"><div class="dcrm-empty">';
			echo '<svg viewBox="0 0 200 150" width="180" height="135" aria-hidden="true"><ellipse cx="100" cy="134" rx="62" ry="7" fill="#e8edf5"/><rect x="40" y="46" width="120" height="76" rx="12" fill="#eef3fb" stroke="#c7d4ea" stroke-width="2"/><path d="M40 62h120" stroke="#c7d4ea" stroke-width="2"/><circle cx="100" cy="36" r="16" fill="#17a16d"/><path d="M92 36l6 6 11-12" fill="none" stroke="#fff" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/><rect x="58" y="78" width="46" height="8" rx="4" fill="#c7d4ea"/><rect x="58" y="94" width="72" height="8" rx="4" fill="#dbe4f3"/></svg>';
			echo '<h4>هنوز اتاقی ندارید</h4><p>با خرید هر «بستهٔ پیشنهادی»، یک اتاق اختصاصی برای همان بسته باز می‌شود تا مستقیم با مسئول بسته گفتگو کنید و ایده‌هایتان را ثبت کنید.</p>';
			printf( '<a class="dcx2-btn prime" href="%s">مشاهدهٔ بسته‌های پیشنهادی ←</a>', esc_url( DastyarC_Admin::hub_url( 'services' ) ) );
			echo '</div></div></section>';
			return;
		}
		$keys = array_column( $rooms, 'key' );
		$cur  = sanitize_key( (string) ( $_GET['pkg'] ?? '' ) ); // phpcs:ignore
		if ( ! in_array( $cur, $keys, true ) ) {
			$cur = $keys[0];
		}
		$room = $rooms[ array_search( $cur, $keys, true ) ];
		$o    = (array) ( $room['owner'] ?? array() );
		$col  = preg_match( '/^#[0-9a-fA-F]{6}$/', (string) ( $room['color'] ?? '' ) ) ? $room['color'] : '#17a16d';

		if ( count( $rooms ) > 1 ) {
			echo '<div class="dcrm-pk">';
			foreach ( $rooms as $r ) {
				printf( '<a class="%s" href="%s">%s</a>', $r['key'] === $cur ? 'on' : '', esc_url( self::hub( array( 'pkg' => $r['key'] ) ) ), esc_html( (string) $r['label'] ) );
			}
			echo '</div>';
		}

		// تیکت‌های این بسته؛ پاسخ‌های جدید «خوانده» می‌شوند
		$mine = array_values( array_filter( $tickets, function ( $t ) use ( $cur ) {
			return (string) ( $t['pkg'] ?? '' ) === $cur;
		} ) );
		$unread_ids = array();
		foreach ( $mine as $t ) {
			if ( ! empty( $t['unread'] ) ) {
				$unread_ids[] = (int) $t['id'];
			}
		}
		$sugg = array_values( array_filter( $mine, function ( $t ) {
			return 'suggestion' === (string) ( $t['kind'] ?? '' );
		} ) );

		echo '<section class="dcx2-card dcrm-hero" style="--c:' . esc_attr( $col ) . '"><div class="in">';
		if ( ! empty( $o['photo'] ) ) {
			printf( '<img class="dcrm-av" src="%s" alt="">', esc_url( (string) $o['photo'] ) );
		} else {
			printf( '<span class="dcrm-av ph">%s</span>', esc_html( function_exists( 'mb_substr' ) ? mb_substr( (string) ( $o['name'] ?: $room['label'] ), 0, 1 ) : '؟' ) );
		}
		echo '<div class="dcrm-info"><small>اتاق بستهٔ «' . esc_html( (string) $room['label'] ) . '»</small>';
		if ( ! empty( $o['name'] ) ) {
			echo '<h3>' . esc_html( (string) $o['name'] ) . '</h3><p>' . esc_html( (string) ( $o['title'] ?: 'مسئول مستقیم این بسته' ) ) . '</p>';
		} else {
			echo '<h3>مسئول بسته</h3><p>پیام شما مستقیم به مسئول این بسته می‌رسد.</p>';
		}
		echo '</div><div class="dcrm-act">';
		if ( ! empty( $room['active'] ) ) {
			echo '<button type="button" class="dcx2-btn prime" id="dcrmOpen">+ ثبت پیام به مسئول</button>';
		} else {
			echo '<span class="dtkc-pill" style="background:#b45309">بسته منقضی شده</span><small>برای ثبت پیام جدید، بسته را تمدید کنید.</small>';
		}
		echo '</div></div></section>';

		echo '<div class="dcx2-grid2" style="grid-template-columns:1.4fr 1fr;align-items:start">';
		// گفتگوها
		echo '<section class="dcx2-card"><header>' . DastyarC_Ui::icon( 'ticket', 15 ) . ' گفتگوها با مسئول بسته</header><div class="in" style="padding-top:10px">'; // phpcs:ignore
		if ( ! $mine ) {
			DastyarC_Ui::empty_state( 'هنوز پیامی در این اتاق ثبت نشده است.' );
		}
		foreach ( $mine as $t ) {
			self::thread( $t, $kmap, $imap );
		}
		echo '</div></section>';
		// صندوق ایده‌ها
		echo '<section class="dcx2-card"><header>💡 صندوق ایده‌ها</header><div class="in" style="padding-top:10px">';
		if ( ! $sugg ) {
			echo '<p class="dcrm-mut">هر پیشنهادی برای بهتر شدن این بسته دارید با نوع «پیشنهاد / ایده» ثبت کنید؛ وضعیت پیگیری آن را اینجا می‌بینید.</p>';
		}
		foreach ( $sugg as $t ) {
			$iid = (string) ( $t['idea'] ?? 'received' );
			$im  = $imap[ $iid ] ?? array( 'label' => $iid, 'color' => '#8a919e' );
			printf( '<div class="dcrm-idea"><b>%s</b><span class="dtkc-pill" style="background:%s">%s</span></div>', esc_html( self::strip( (string) $t['subject'] ) ), esc_attr( (string) $im['color'] ), esc_html( (string) $im['label'] ) );
		}
		echo '</div></section></div>';

		if ( ! empty( $room['active'] ) ) {
			echo '<dialog class="dcrm-dlg" id="dcrmDlg"><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( 'dastyarc_room_post' );
			printf( '<input type="hidden" name="action" value="dastyarc_room_post"><input type="hidden" name="pkg" value="%s">', esc_attr( $cur ) );
			echo '<div class="h"><b>پیام به مسئول بستهٔ «' . esc_html( (string) $room['label'] ) . '»</b><button type="button" class="x" data-c aria-label="بستن">&times;</button></div>';
			echo '<div class="kinds">';
			$first = true;
			foreach ( $kinds as $k ) {
				printf( '<label><input type="radio" name="kind" value="%s"%s><span style="--k:%s">%s</span></label>', esc_attr( (string) $k['id'] ), $first ? ' checked' : '', esc_attr( (string) $k['color'] ), esc_html( (string) $k['label'] ) );
				$first = false;
			}
			echo '</div><p><input type="text" name="subject" required maxlength="150" placeholder="عنوان پیام" style="width:100%"></p>';
			echo '<p><textarea name="message" rows="5" required placeholder="شرح سؤال، ایده یا مشکل…" style="width:100%"></textarea></p>';
			echo '<div class="f"><button type="button" class="dcx2-btn" data-c>انصراف</button><button type="submit" class="dcx2-btn prime">ارسال پیام ←</button></div></form></dialog>';
			echo '<script>(function(){var d=document.getElementById("dcrmDlg"),b=document.getElementById("dcrmOpen");if(!d||!b)return;b.onclick=function(){d.showModal?d.showModal():d.setAttribute("open","")};d.querySelectorAll("[data-c]").forEach(function(x){x.onclick=function(){d.close?d.close():d.removeAttribute("open")}});d.addEventListener("click",function(e){if(e.target===d&&d.close)d.close()})})();</script>';
		}

		// علامت خوانده‌شدن (بعد از رندر شدن برچسب «جدید»)
		if ( $unread_ids && ! $err ) {
			foreach ( $unread_ids as $tid ) {
				DastyarC_Client::ticket_read( $tid );
			}
			delete_transient( 'dastyarc_tickets' );
			if ( class_exists( 'DastyarC_Ticket_Bell' ) ) {
				delete_transient( DastyarC_Ticket_Bell::CACHE );
			}
		}
	}

	protected static function bubble_js() {
		$open = ! empty( $_GET['bubbles'] ) || ! empty( $_GET['bsaved'] ); // phpcs:ignore
		echo '<script>(function(){var d=document.getElementById("dcsuDlg"),b=document.getElementById("dcsuOpen");if(!d||!b)return;function o(){d.showModal?d.showModal():d.setAttribute("open","")}b.onclick=o;d.querySelectorAll("[data-dcsu-close]").forEach(function(x){x.onclick=function(){d.close?d.close():d.removeAttribute("open")}});d.addEventListener("click",function(e){if(e.target===d&&d.close)d.close()});' . ( $open ? 'o();' : '' ) . '})();</script>';
	}

	protected static function strip( $s ) {
		return preg_replace( '/^\[[^\]]*\]\s*/u', '', $s );
	}

	protected static function thread( array $t, array $kmap, array $imap ) {
		$st   = (string) ( $t['status'] ?? 'open' );
		$tone = 'open' === $st ? 'y' : ( 'answered' === $st ? 'g' : 'x' );
		$km   = $kmap[ (string) ( $t['kind'] ?? '' ) ] ?? null;
		echo '<details class="dcrm-t"' . ( ! empty( $t['unread'] ) ? ' open' : '' ) . '><summary>';
		echo '<b>' . esc_html( self::strip( (string) ( $t['subject'] ?? '' ) ) ) . '</b>';
		if ( ! empty( $t['unread'] ) ) {
			echo '<span class="dtkc-pill" style="background:#d93030">پاسخ جدید</span>';
		}
		if ( $km ) {
			printf( '<span class="dtkc-pill" style="background:%s">%s</span>', esc_attr( (string) $km['color'] ), esc_html( (string) $km['label'] ) );
		}
		echo DastyarC_Ui::pill( (string) ( $t['status_label'] ?? $st ), $tone ); // phpcs:ignore
		echo '</summary><div class="bd">';
		echo '<div class="msg">' . nl2br( esc_html( (string) ( $t['body'] ?? '' ) ) ) . DastyarC_Attach::render( $t['files'] ?? array() ) . '</div>';
		foreach ( (array) ( $t['replies'] ?? array() ) as $r ) {
			$me = 'شما' === (string) ( $r['author'] ?? '' );
			printf( '<div class="rp %s"><strong>%s — %s</strong>%s</div>', $me ? 'me' : 'st', esc_html( $me ? 'شما' : 'پشتیبان دستیار شاپ' ), esc_html( (string) ( $r['date_fa'] ?? '' ) ), nl2br( esc_html( (string) ( $r['body'] ?? '' ) ) ) . DastyarC_Attach::render( $r['files'] ?? array() ) ); // phpcs:ignore
		}
		if ( 'closed' !== $st ) {
			echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-top:8px">';
			wp_nonce_field( 'dastyarc_ticket_reply' );
			printf( '<input type="hidden" name="action" value="dastyarc_ticket_reply"><input type="hidden" name="ticket_id" value="%d"><input type="hidden" name="back" value="rooms:%s">', (int) $t['id'], esc_attr( (string) $t['pkg'] ) );
			echo '<textarea name="message" rows="2" placeholder="پاسخ شما…" style="width:100%"></textarea>';
			echo DastyarC_Attach::field(); // phpcs:ignore
			echo '<button class="dcx2-btn" type="submit" style="margin-top:6px">ارسال پاسخ</button></form>';
		}
		echo '</div></details>';
	}

	protected static function css() {
		echo '<style>
.dcrm-sub{display:flex;gap:6px;margin:0 0 14px;flex-wrap:wrap}.dcrm-sub a{display:inline-flex;align-items:center;gap:6px;padding:8px 14px;border-radius:10px;border:1px solid var(--line,#e5e7eb);background:#fff;color:inherit;text-decoration:none;font-weight:700;font-size:12.5px}.dcrm-sub a.on{background:var(--prime,#17a16d);border-color:var(--prime,#17a16d);color:#fff}.dcrm-sub small{opacity:.75;font-weight:400}.dcrm-bset{margin-inline-start:auto;display:inline-flex;align-items:center;gap:6px;padding:8px 14px;border-radius:10px;border:1px solid var(--line,#e5e7eb);background:#fff;font-weight:700;font-size:12.5px;cursor:pointer;font-family:inherit}.dcrm-bset:hover{border-color:#17a16d;color:#17a16d}
.dcsu-dlg{border:0;border-radius:14px;padding:0;width:min(940px,calc(100vw - 16px));max-height:calc(100vh - 24px);box-shadow:0 20px 60px rgba(0,0,0,.3)}.dcsu-dlg::backdrop{background:rgba(15,23,42,.55)}.dcsu-h{display:flex;justify-content:space-between;align-items:center;padding:14px 18px;border-bottom:1px solid #e5e7eb;position:sticky;top:0;background:#fff;z-index:2}.dcsu-x{background:none;border:0;font-size:26px;cursor:pointer;color:#5b6472}.dcsu-b{padding:14px 18px 18px}
.dcrm-pk{display:flex;gap:6px;margin:0 0 12px;flex-wrap:wrap}.dcrm-pk a{padding:6px 14px;border-radius:99px;border:1px solid var(--line,#e5e7eb);text-decoration:none;color:inherit;font-size:12.5px;font-weight:700;background:#fff}.dcrm-pk a.on{border-color:#17a16d;color:#17a16d;box-shadow:0 0 0 2px rgba(23,161,109,.15)}
.dcrm-hero{border-top:4px solid var(--c);margin-bottom:14px}.dcrm-hero .in{display:flex;gap:16px;align-items:center;flex-wrap:wrap}
.dcrm-av{width:68px;height:68px;border-radius:50%;object-fit:cover;border:3px solid var(--c);flex:none}.dcrm-av.ph{display:flex;align-items:center;justify-content:center;background:var(--c);color:#fff;font-size:26px;font-weight:800}
.dcrm-info{flex:1;min-width:180px}.dcrm-info small{color:#6b7280;font-size:11.5px}.dcrm-info h3{margin:2px 0;font-size:17px}.dcrm-info p{margin:0;font-size:12.5px;color:#4b5563}.dcrm-act{display:flex;flex-direction:column;gap:6px;align-items:flex-start}.dcrm-act small{font-size:11px;color:#6b7280}
.dcrm-empty{text-align:center;padding:28px 12px}.dcrm-empty h4{margin:8px 0 6px;font-size:16px}.dcrm-empty p{max-width:440px;margin:0 auto 16px;color:#5b6472;font-size:13px;line-height:1.9}
.dcrm-mut{color:#6b7280;font-size:12.5px;line-height:1.9;margin:0}
.dcrm-idea{display:flex;justify-content:space-between;gap:8px;align-items:center;border:1px solid var(--line,#e5e7eb);border-radius:10px;padding:9px 12px;margin-bottom:8px;font-size:12.5px}
.dcrm-t{border:1px solid var(--line,#e5e7eb);border-radius:12px;margin-bottom:10px;background:#fff}.dcrm-t summary{display:flex;gap:8px;align-items:center;flex-wrap:wrap;padding:11px 14px;cursor:pointer;font-size:12.5px}.dcrm-t summary b{flex:1;min-width:140px}.dcrm-t .bd{padding:0 14px 13px}
.dcrm-t .msg{font-size:12.5px;line-height:2;margin-bottom:8px}.dcrm-t .rp{border-right:3px solid #dcdce4;background:#f9fafb;border-radius:8px;padding:8px 12px;margin:6px 0;font-size:12px;line-height:1.9}.dcrm-t .rp.st{border-right-color:#cdeedd;background:#f6fbf8;color:#166b47}.dcrm-t .rp strong{display:block;font-size:10.5px;margin-bottom:2px}
.dcrm-dlg{border:0;border-radius:14px;padding:0;width:min(540px,calc(100vw - 16px));box-shadow:0 20px 60px rgba(0,0,0,.3)}.dcrm-dlg::backdrop{background:rgba(15,23,42,.55)}.dcrm-dlg form{padding:0 18px 18px}
.dcrm-dlg .h{display:flex;justify-content:space-between;align-items:center;padding:14px 0;border-bottom:1px solid #e5e7eb;margin-bottom:12px}.dcrm-dlg .x{background:none;border:0;font-size:26px;cursor:pointer;color:#5b6472}.dcrm-dlg .f{display:flex;gap:10px;justify-content:flex-end}
.dcrm-dlg .kinds{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:12px}.dcrm-dlg .kinds input{position:absolute;opacity:0;pointer-events:none}.dcrm-dlg .kinds span{display:inline-block;padding:7px 14px;border:1.5px solid #d6dbe3;border-radius:99px;font-size:12.5px;font-weight:700;cursor:pointer}.dcrm-dlg .kinds input:checked+span{background:var(--k);border-color:var(--k);color:#fff}
@media(max-width:782px){.dcrm-hero .in{flex-direction:column;text-align:center}.dcrm-act{width:100%;align-items:stretch}.dcrm-dlg .f{flex-direction:column-reverse}.dcrm-dlg .f .dcx2-btn{width:100%}.dcx2-grid2{grid-template-columns:1fr!important}}
</style>';
	}
}
