<?php
/**
 * پورتال تیکت قابل‌استفاده در پنل‌های بیرون از پنل فروشنده (v1.30.0) — مثلاً پنل تامین‌کننده.
 *
 * همان سیستم تیکت مرکز است (CPT، دپارتمان، درجهٔ ضرورت، وضعیت، اعلان‌ها و پیامک)، فقط ظاهر/فرم را
 * افزونهٔ میزبان با دو تابع کمکی می‌دهد: ساخت آدرس تیکت و ساخت فیلدهای مخفی فرم (نانس/اکشن).
 * کاربر فقط تیکت‌های خودش را می‌بیند و فقط با «مرکز» گفتگو می‌کند.
 *
 * @package Dastyar_Core
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Dastyar_Ticket_Portal {

	const M_PARTY = '_dtk_party';

	/** ثبت تیکت جدید یا پاسخ؛ خروجی: array( ok, code, id ) */
	public static function submit( $uid, $action, array $in, $party = 'supplier' ) {
		$uid = (int) $uid;
		if ( ! $uid ) {
			return array( 'ok' => false, 'code' => 'tk_err', 'id' => 0 );
		}
		$tk = Dastyar::instance()->tickets;
		if ( 'tk_new' === $action ) {
			$rk = 'dtp_rate_' . $uid;
			if ( (int) get_transient( $rk ) >= 5 ) {
				return array( 'ok' => false, 'code' => 'tk_rate', 'id' => 0 );
			}
			$subject = mb_substr( trim( sanitize_text_field( (string) ( $in['subject'] ?? '' ) ) ), 0, 150 );
			$message = mb_substr( trim( sanitize_textarea_field( (string) ( $in['message'] ?? '' ) ) ), 0, 5000 );
			list( $files, $ferr ) = Dastyar_Attach::from_request();
			if ( '' === $message && $files ) { $message = '(پیوست)'; }
			if ( $ferr && ! $files && '' === $message ) { return array( 'ok' => false, 'code' => 'tk_file', 'id' => 0, 'msg' => $ferr ); }
			$id      = $tk->create( $uid, $subject, $message, sanitize_key( (string) ( $in['dept'] ?? '' ) ), sanitize_key( (string) ( $in['prio'] ?? '' ) ) );
			if ( ! $id ) {
				return array( 'ok' => false, 'code' => 'tk_err', 'id' => 0 );
			}
			update_post_meta( $id, self::M_PARTY, sanitize_key( $party ) );
			if ( $files ) { update_post_meta( $id, Dastyar_Attach::META, $files ); }
			set_transient( $rk, (int) get_transient( $rk ) + 1, 600 );
			return array( 'ok' => true, 'code' => 'tk_ok', 'id' => (int) $id );
		}
		if ( 'tk_reply' === $action ) {
			$id  = (int) ( $in['ticket_id'] ?? 0 );
			$msg = mb_substr( trim( sanitize_textarea_field( (string) ( $in['message'] ?? '' ) ) ), 0, 5000 );
			list( $files, $ferr ) = Dastyar_Attach::from_request();
			if ( '' === $msg && $files ) { $msg = '(پیوست)'; }
			Dastyar_Attach::$pending = $files;
			$ok  = $id && '' !== $msg && $tk->reply( $id, $uid, $msg );
			Dastyar_Attach::$pending = array();
			return array( 'ok' => (bool) $ok, 'code' => $ok ? 'tk_replied' : 'tk_err', 'id' => $id );
		}
		return array( 'ok' => false, 'code' => 'tk_err', 'id' => 0 );
	}

	public static function unread( $uid ) {
		return Dastyar_Tickets::unread_vendor( (int) $uid );
	}

	protected static function status_pill( $ticket_id ) {
		$slugs = wp_get_object_terms( $ticket_id, Dastyar_Tickets::TAX, array( 'fields' => 'slugs' ) );
		$slug  = $slugs ? $slugs[0] : 'open';
		$map   = array(
			'open'     => array( 'در انتظار پاسخ', '#b45309', '#fff4e0' ),
			'answered' => array( 'پاسخ داده شد', '#146c4b', '#e6f6ee' ),
			'closed'   => array( 'بسته شده', '#5b6472', '#eef0f4' ),
		);
		$m = $map[ $slug ] ?? $map['open'];
		return sprintf( '<span class="dtp-st" style="display:inline-block;padding:1px 10px;border-radius:999px;font-size:11.5px;font-weight:800;color:%s;background:%s">%s</span>', esc_attr( $m[1] ), esc_attr( $m[2] ), esc_html( $m[0] ) );
	}

	/** نقشهٔ کلاس‌ها: skin=dvp ← دقیقاً همان کلاس‌های پنل فروشنده (وقتی پوستهٔ پنل بارگذاری شده)، skin=plain ← CSS مستقل */
	protected static function k( $skin ) {
		if ( 'dvp' === $skin ) {
			return array(
				'p' => 'dtk', 'card' => 'dvp-card', 'btn' => 'dvp-btn', 'ghost' => 'dvp-btn dvp-btn-ghost', 'sm' => 'dvp-btn dvp-btn-sm',
				'form' => 'dvp-ticket-form', 'body' => 'dvp-ticket-body', 'reply' => 'dvp-ticket-reply', 'staff' => ' is-admin', 'dvp' => true,
			);
		}
		return array(
			'p' => 'dtp', 'card' => 'dtp-card', 'btn' => 'dtp-btn', 'ghost' => 'dtp-btn dtp-ghost', 'sm' => 'dtp-btn',
			'form' => 'dtp-form', 'body' => 'dtp-msg me', 'reply' => 'dtp-msg', 'staff' => ' staff', 'dvp' => false,
		);
	}

	/**
	 * @param array $a party, skin (dvp|plain)، url(callable id=0), form_head(callable action), ticket
	 */
	public static function render( $uid, array $a ) {
		$uid  = (int) $uid;
		$url  = $a['url'];
		$head = $a['form_head'];
		$skin = ( isset( $a['skin'] ) && 'dvp' === $a['skin'] ) ? 'dvp' : 'plain';
		$k    = self::k( $skin );
		$p    = $k['p'];
		if ( 'plain' === $skin ) {
			echo self::css(); // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '<div class="dtp">';

		$tid = (int) ( $a['ticket'] ?? 0 );
		if ( $tid ) {
			$ticket = get_post( $tid );
			if ( $ticket && Dastyar_Tickets::POST_TYPE === $ticket->post_type && (int) $ticket->post_author === $uid ) {
				self::thread( $ticket, $uid, $url, $head, $k );
				echo '</div>';
				return;
			}
			echo '<div class="' . esc_attr( $k['card'] ) . '"><p class="dtp-muted">تیکت یافت نشد.</p><p><a class="' . esc_attr( $k['ghost'] ) . '" href="' . esc_url( call_user_func( $url, 0 ) ) . '">→ بازگشت</a></p></div></div>';
			return;
		}

		// دکمهٔ ثبت تیکت (سمت چپ) + پاپ‌آپ
		echo '<div class="' . $p . '-top"><button type="button" class="' . esc_attr( $k['btn'] ) . '" data-' . $p . '-open>+ ثبت تیکت جدید</button></div>';
		echo '<dialog class="' . $p . '-dlg" id="' . $p . '-dlg"><div class="' . $p . '-dlg-h"><h3>ثبت تیکت جدید</h3><button type="button" class="' . $p . '-x" data-' . $p . '-close aria-label="بستن">&times;</button></div>';
		echo Dastyar_Attach::css() . Dastyar_Attach::script(); // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<form method="post" enctype="multipart/form-data" class="' . esc_attr( $k['form'] ) . '">';
		echo call_user_func( $head, 'tk_new' ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<p><input type="text" name="subject" maxlength="150" placeholder="عنوان تیکت" required></p>';
		echo '<div class="' . $p . '-sel"><label>دپارتمان<select name="dept">';
		foreach ( Dastyar_Tickets::depts( true ) as $d_id => $d ) {
			printf( '<option value="%s">%s</option>', esc_attr( $d_id ), esc_html( $d['name'] ) );
		}
		echo '</select></label><label>درجه ضرورت<select name="prio">';
		foreach ( Dastyar_Tickets::prios() as $p_id => $pr ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $p_id ), selected( 'normal', $p_id, false ), esc_html( $pr['label'] ) );
		}
		echo '</select></label></div>';
		echo '<p><textarea name="message" rows="5" maxlength="5000" placeholder="شرح مشکل یا سوال…" required></textarea></p>';
		echo Dastyar_Attach::field(); // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<div class="' . $p . '-dlg-f"><button type="button" class="' . esc_attr( $k['ghost'] ) . '" data-' . $p . '-close>انصراف</button><button type="submit" class="' . esc_attr( $k['btn'] ) . '">ارسال تیکت ←</button></div></form></dialog>';
		echo '<script>(function(){var d=document.getElementById("' . $p . '-dlg");if(!d)return;document.addEventListener("click",function(e){var t=e.target;if(!t||!t.closest)return;if(t.closest("[data-' . $p . '-open]")){e.preventDefault();if(d.showModal){try{d.showModal()}catch(x){d.setAttribute("open","")}}else{d.setAttribute("open","")}return}if(t.closest("[data-' . $p . '-close]")){d.close?d.close():d.removeAttribute("open");return}if(t===d&&d.close)d.close()})})();</script>';

		$list = get_posts( array(
			'post_type'      => Dastyar_Tickets::POST_TYPE,
			'author'         => $uid,
			'posts_per_page' => 50,
			'orderby'        => 'date',
			'order'          => 'DESC',
		) );
		echo '<div class="' . esc_attr( $k['card'] ) . '"><h3>تیکت‌های شما</h3>';
		if ( ! $list ) {
			echo '<div class="' . $p . '-empty"><svg viewBox="0 0 200 150" width="190" height="143" aria-hidden="true"><ellipse cx="100" cy="132" rx="62" ry="8" fill="#e8edf5"/><rect x="38" y="34" width="124" height="82" rx="12" fill="#eef3fb" stroke="#c7d4ea" stroke-width="2"/><path d="M44 44l56 42 56-42" fill="none" stroke="#7a95c4" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/><circle cx="154" cy="40" r="20" fill="#2563eb"/><path d="M146 40l6 6 11-12" fill="none" stroke="#fff" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/><circle cx="34" cy="62" r="5" fill="#f5b84b"/><circle cx="172" cy="96" r="4" fill="#9db7e8"/><path d="M26 98l8 8m0-8l-8 8" stroke="#c7d4ea" stroke-width="3" stroke-linecap="round"/></svg><h4>هنوز تیکتی ثبت نکرده‌اید</h4><p>هر سؤال یا مشکلی در مورد محصولات، سفارش‌ها یا تسویه دارید، همین‌جا با تیم دستیار در میان بگذارید. پاسخ را همین‌جا و با پیامک دریافت می‌کنید.</p><button type="button" class="' . esc_attr( $k['btn'] ) . '" data-' . $p . '-open>+ ثبت اولین تیکت</button></div></div></div>';
			return;
		}
		if ( $k['dvp'] ) {
			echo '<div class="dvp-table-wrap"><table class="dvp-table"><thead><tr><th>عنوان</th><th>دپارتمان</th><th>ضرورت</th><th>وضعیت</th><th>تاریخ</th><th></th></tr></thead><tbody>';
			foreach ( $list as $t ) {
				$un = (int) get_post_meta( $t->ID, Dastyar_Tickets::M_UV, true );
				echo '<tr><td><strong>' . esc_html( $t->post_title ) . '</strong>' . ( $un ? ' <span class="dtk-pill" style="background:#d93030">پاسخ جدید</span>' : '' ) . '</td>';
				echo '<td>' . esc_html( Dastyar_Tickets::dept_name( (string) get_post_meta( $t->ID, Dastyar_Tickets::M_DEPT, true ) ) ?: '—' ) . '</td>';
				echo '<td>' . Dastyar_Tickets::prio_pill( (string) get_post_meta( $t->ID, Dastyar_Tickets::M_PRIO, true ) ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput
				echo '<td>' . self::status_pill( $t->ID ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput
				echo '<td>' . esc_html( Dastyar_Jalali::day( $t->post_date ) ) . '</td>';
				printf( '<td><a class="dvp-btn dvp-btn-sm" href="%s">مشاهده ←</a></td></tr>', esc_url( call_user_func( $url, $t->ID ) ) );
			}
			echo '</tbody></table></div></div></div>';
			return;
		}
		foreach ( $list as $t ) {
			$unread = (int) get_post_meta( $t->ID, Dastyar_Tickets::M_UV, true );
			echo '<a class="dtp-row' . ( $unread ? ' dtp-unread' : '' ) . '" href="' . esc_url( call_user_func( $url, $t->ID ) ) . '">';
			echo '<span class="dtp-r1"><strong>' . esc_html( $t->post_title ) . '</strong>' . ( $unread ? '<span class="dtk-pill" style="background:#d93030">پاسخ جدید</span>' : '' ) . '</span>';
			echo '<span class="dtp-r2">' . self::status_pill( $t->ID ); // phpcs:ignore WordPress.Security.EscapeOutput
			echo '<span class="dtp-dept" style="background:#eef3fb;color:#32507f;border-radius:6px;padding:1px 8px;font-size:11.5px">' . esc_html( Dastyar_Tickets::dept_name( (string) get_post_meta( $t->ID, Dastyar_Tickets::M_DEPT, true ) ) ?: '—' ) . '</span>';
			echo Dastyar_Tickets::prio_pill( (string) get_post_meta( $t->ID, Dastyar_Tickets::M_PRIO, true ) ); // phpcs:ignore WordPress.Security.EscapeOutput
			echo '<small>' . esc_html( Dastyar_Jalali::day( $t->post_date ) ) . '</small></span></a>';
		}
		echo '</div></div>';
	}

	protected static function thread( $ticket, $uid, $url, $head, array $k ) {
		Dastyar_Tickets::mark_read_vendor( $ticket->ID );
		$slugs  = wp_get_object_terms( $ticket->ID, Dastyar_Tickets::TAX, array( 'fields' => 'slugs' ) );
		$closed = $slugs && 'closed' === $slugs[0];
		echo '<div class="' . esc_attr( $k['card'] ) . '">';
		printf( '<p style="margin:0 0 10px"><a class="%s" href="%s">→ بازگشت به تیکت‌ها</a></p>', esc_attr( $k['ghost'] ), esc_url( call_user_func( $url, 0 ) ) );
		printf( '<h3 style="margin:0 0 6px">%s</h3>', esc_html( $ticket->post_title ) );
		printf(
			'<p class="%s-meta">%s<span class="dtp-dept" style="background:#eef3fb;color:#32507f;border-radius:6px;padding:1px 8px;font-size:11.5px">%s</span>%s<small>%s</small></p>',
			esc_attr( $k['p'] ),
			self::status_pill( $ticket->ID ), // phpcs:ignore WordPress.Security.EscapeOutput
			esc_html( Dastyar_Tickets::dept_name( (string) get_post_meta( $ticket->ID, Dastyar_Tickets::M_DEPT, true ) ) ),
			Dastyar_Tickets::prio_pill( (string) get_post_meta( $ticket->ID, Dastyar_Tickets::M_PRIO, true ) ), // phpcs:ignore WordPress.Security.EscapeOutput
			esc_html( Dastyar_Jalali::dt( (string) $ticket->post_date ) )
		);
		$staff_origin = 'staff' === get_post_meta( $ticket->ID, '_dtk_origin', true );
		echo '<div class="' . esc_attr( $k['body'] ) . '"><strong>' . ( $staff_origin ? 'آغازگر:' : 'شما:' ) . '</strong> <small style="opacity:.65">' . esc_html( Dastyar_Jalali::dt( (string) $ticket->post_date ) ) . '</small> ' . wp_kses_post( wpautop( '(پیوست)' === trim( $ticket->post_content ) ? '' : $ticket->post_content ) ) . Dastyar_Attach::render( Dastyar_Attach::of_ticket( $ticket->ID ) ) . '</div>';
		foreach ( (array) get_comments( array( 'post_id' => $ticket->ID, 'status' => 'approve', 'order' => 'ASC' ) ) as $c ) {
			$staff = (int) $c->user_id !== (int) $ticket->post_author; // نام کاربری پشتیبان هرگز نمایش داده نمی‌شود
			printf(
				'<div class="%s%s"><strong>%s</strong> <small>%s</small><br>%s%s</div>',
				esc_attr( $k['reply'] ),
				$staff ? esc_attr( $k['staff'] ) : '',
				esc_html( $staff ? 'پشتیبان دستیار شاپ' : 'شما' ),
				esc_html( Dastyar_Jalali::dt( (string) $c->comment_date ) ),
				wp_kses_post( wpautop( '(پیوست)' === trim( $c->comment_content ) ? '' : $c->comment_content ) ),
				Dastyar_Attach::render( Dastyar_Attach::of_comment( $c->comment_ID ) ) // phpcs:ignore WordPress.Security.EscapeOutput
			);
		}
		if ( $closed ) {
			echo '<p class="dtp-muted" style="color:#8a8fa3;font-size:12.5px">این تیکت بسته شده است؛ با ارسال پاسخ دوباره باز می‌شود.</p>';
		}
		echo Dastyar_Attach::css() . Dastyar_Attach::script(); // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<form method="post" enctype="multipart/form-data" class="' . esc_attr( $k['form'] ) . '">';
		echo call_user_func( $head, 'tk_reply' ); // phpcs:ignore WordPress.Security.EscapeOutput
		printf( '<input type="hidden" name="ticket_id" value="%d">', (int) $ticket->ID );
		echo '<p><textarea name="message" rows="4" maxlength="5000" placeholder="پاسخ شما…"></textarea></p>';
		echo Dastyar_Attach::field(); // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<button type="submit" class="' . esc_attr( $k['btn'] ) . '">ارسال پاسخ ←</button></form></div>';
	}

	public static function css() {
		static $done = false;
		if ( $done ) {
			return '';
		}
		$done = true;
		return '<style>
.dtp{--g:#17a16d;--l:#e5e7eb;--m:#5b6472;font-family:inherit;direction:rtl}
.dtp *{box-sizing:border-box}
.dtp-card{background:#fff;border:1px solid var(--l);border-radius:14px;padding:16px 18px;margin:0 0 14px}
.dtp-card h3{margin:0 0 12px;font-size:16px}
.dtp-btn{display:inline-block;background:var(--g);color:#fff!important;border:0;border-radius:10px;padding:9px 18px;font:inherit;font-weight:700;font-size:13px;cursor:pointer;text-decoration:none;line-height:1.6}
.dtp-btn:hover{filter:brightness(.95)}
.dtp-ghost{background:#fff;color:#242536!important;border:1px solid var(--l)}
.dtp-top{margin:0 0 14px;text-align:left;direction:ltr}.dtp-top .dtp-btn{direction:rtl}
.dtp-row{display:block;border:1px solid var(--l);border-radius:12px;padding:11px 14px;margin:0 0 8px;text-decoration:none;color:inherit;transition:.15s}
.dtp-row:hover{border-color:var(--g);box-shadow:0 2px 10px rgba(23,161,109,.12)}
.dtp-row.dtp-unread{background:#f4fbf8;border-color:#bfe8d6}
.dtp-r1{display:flex;align-items:center;gap:8px;justify-content:space-between;font-size:14px;color:#242536}
.dtp-r2{display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-top:7px;font-size:12px;color:var(--m)}.dtp-r2 small{margin-right:auto}
.dtp-st{display:inline-block;padding:1px 10px;border-radius:999px;font-size:11.5px;font-weight:800}
.dtp-dept{background:#eef3fb;color:#32507f;border-radius:6px;padding:1px 8px;font-size:11.5px}
.dtk-pill{display:inline-block;color:#fff;border-radius:999px;padding:1px 9px;font-size:11px;font-weight:700}
.dtp-meta{display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin:0 0 12px;font-size:12px;color:var(--m)}
.dtp-msg{border:1px solid var(--l);border-radius:10px;padding:9px 13px;margin:8px 0;line-height:1.9;font-size:13px;background:#f8f9fb}
.dtp-msg.staff{background:#f0f9f4;border-color:#c6e9d8}.dtp-msg p{margin:4px 0}.dtp-msg small{color:var(--m)}
.dtp-muted{color:var(--m);font-size:12.5px}
.dtp-form input[type=text],.dtp-form textarea{width:100%;border:1px solid var(--l);border-radius:10px;padding:9px 13px;font:inherit;background:#fff}
.dtp-form input:focus,.dtp-form textarea:focus,.dtp-sel select:focus{border-color:var(--g);outline:none}
.dtp-empty{text-align:center;padding:26px 12px 18px}.dtp-empty h4{margin:8px 0 6px;font-size:16px}.dtp-empty p{margin:0 auto 16px;max-width:420px;color:var(--m);font-size:13px;line-height:1.9}
.dtp-dlg{border:0;border-radius:14px;padding:0;width:min(560px,calc(100vw - 24px));max-height:calc(100vh - 24px);overflow:auto;box-shadow:0 20px 60px rgba(0,0,0,.3);direction:rtl}
.dtp-dlg::backdrop{background:rgba(15,23,42,.55)}
.dtp-dlg form{padding:6px 18px 18px}
.dtp-dlg-h{display:flex;align-items:center;justify-content:space-between;padding:14px 18px;border-bottom:1px solid var(--l);margin-bottom:12px}.dtp-dlg-h h3{margin:0;font-size:16px}
.dtp-x{background:none;border:0;font-size:26px;line-height:1;cursor:pointer;color:var(--m);padding:0 4px}
.dtp-dlg-f{display:flex;gap:10px;justify-content:flex-end}
.dtp-sel{display:flex;gap:12px;flex-wrap:wrap;margin:0 0 12px}.dtp-sel label{flex:1;min-width:150px;font-size:12px;font-weight:700;display:block}
.dtp-sel select{display:block;width:100%;margin-top:5px;border:1px solid var(--l);border-radius:8px;padding:8px 10px;font:inherit;background:#fff}
@media(max-width:600px){.dtp-top .dtp-btn{width:100%}.dtp-dlg{width:calc(100vw - 16px)}.dtp-dlg-f{flex-direction:column-reverse}.dtp-dlg-f .dtp-btn{width:100%}}
</style>';
	}
}
