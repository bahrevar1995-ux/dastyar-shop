<?php
/**
 * Dastyar_Rooms — «اتاق بسته» (v1.25.0)
 *
 * هر فروشنده‌ای که یک «بستهٔ پیشنهادی» را خریده، برای همان بسته یک اتاق اختصاصی دارد:
 *  - معرفی «مسئول مستقیم بسته» (نام/سمت/عکس/موبایل در تنظیمات هر بسته)
 *  - ثبت پیام به مسئول با سه نوع: سؤال / پیشنهاد (ایده) / مشکل — روی همان سیستم تیکت (CPT واحد)
 *  - «صندوق ایده‌ها» با وضعیت پیگیری ایده (دریافت شد ← در بررسی ← در برنامه ← اجرا شد / رد شد)
 * پیامک و ایمیل تیکت‌های اتاق به موبایل مسئول بسته می‌رود (اگر خالی باشد، به دپارتمان).
 * دسترسی: خریدار پرداخت‌شدهٔ بسته (اتاق‌های منقضی فقط‌خواندنی‌اند؛ ثبت پیام نیاز به بستهٔ فعال دارد).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Dastyar_Rooms {

	const M_PKG  = '_dtk_pkg';
	const M_KIND = '_dtk_kind';
	const M_IDEA = '_dtk_idea';

	public static function kinds() {
		return array(
			'question'   => array( 'سؤال', '#2f6fed' ),
			'suggestion' => array( 'پیشنهاد / ایده', '#d97706' ),
			'issue'      => array( 'مشکل', '#d93030' ),
		);
	}

	public static function ideas() {
		return array(
			'received' => array( 'دریافت شد', '#8a919e' ),
			'review'   => array( 'در حال بررسی', '#2f6fed' ),
			'planned'  => array( 'در برنامهٔ اجرا', '#6d5fd6' ),
			'done'     => array( 'اجرا شد', '#17a16d' ),
			'declined' => array( 'فعلاً امکان‌پذیر نیست', '#b45309' ),
		);
	}

	public static function pill( $label, $color ) {
		return sprintf( '<span class="dtk-pill" style="background:%s">%s</span>', esc_attr( $color ), esc_html( $label ) );
	}

	/* ------------------------------ دسترسی ------------------------------ */

	/** @return array{owned:bool,active:bool} */
	public static function access( $uid, $key ) {
		$out = array( 'owned' => false, 'active' => false );
		if ( ! class_exists( 'Dastyar_Services' ) ) {
			return $out;
		}
		foreach ( Dastyar_Services::vendor_orders( (int) $uid, 100 ) as $o ) {
			if ( $o->get_meta( '_dastyar_svc' ) !== $key || ! $o->get_meta( '_dastyar_svc_paid' ) || ! Dastyar_Services::order_live( $o ) ) {
				continue;
			}
			$out['owned'] = true;
			$model        = (string) $o->get_meta( '_dastyar_svc_model' );
			if ( 'subscription' === $model ) {
				if ( (int) $o->get_meta( '_dastyar_svc_expires' ) > time() ) {
					$out['active'] = true;
				}
			} elseif ( 'quantity' === $model ) {
				if ( (int) $o->get_meta( '_dastyar_svc_qty' ) - (int) $o->get_meta( '_dastyar_svc_used' ) > 0 ) {
					$out['active'] = true;
				}
			} else {
				$out['active'] = true;
			}
		}
		return $out;
	}

	public static function room_enabled( $svc ) {
		return is_array( $svc ) && 'no' !== ( $svc['room'] ?? 'yes' );
	}

	/** اتاق‌های فروشنده: key => [svc, access] */
	public static function rooms_of( $uid ) {
		$out = array();
		foreach ( Dastyar_Services::all() as $key => $svc ) {
			if ( ! self::room_enabled( $svc ) ) {
				continue;
			}
			$a = self::access( $uid, $key );
			if ( $a['owned'] ) {
				$out[ $key ] = array( 'svc' => $svc, 'access' => $a );
			}
		}
		return $out;
	}

	public static function owner( $svc ) {
		return array(
			'name'   => trim( (string) ( $svc['owner_name'] ?? '' ) ),
			'title'  => trim( (string) ( $svc['owner_title'] ?? '' ) ),
			'photo'  => trim( (string) ( $svc['owner_photo'] ?? '' ) ),
			'mobile' => trim( (string) ( $svc['owner_mobile'] ?? '' ) ),
		);
	}

	/** موبایل‌های مسئول بسته (برای پیامک تیکت) */
	public static function owner_mobiles( $key ) {
		$svc = Dastyar_Services::get( $key );
		$raw = $svc ? trim( (string) ( $svc['owner_mobile'] ?? '' ) ) : '';
		return array_values( array_filter( array_map( 'trim', (array) preg_split( '/[\s,،;]+/u', $raw ) ) ) );
	}

	/* ------------------------------ ثبت پیام ------------------------------ */

	/** @return int|WP_Error شناسهٔ تیکت */
	public static function create( $uid, $key, $kind, $subject, $message ) {
		$svc = Dastyar_Services::get( $key );
		if ( ! self::room_enabled( $svc ) ) {
			return new WP_Error( 'dastyar_room_none', 'اتاق این بسته فعال نیست.' );
		}
		$a = self::access( $uid, $key );
		if ( ! $a['owned'] ) {
			return new WP_Error( 'dastyar_room_denied', 'فقط خریداران این بسته به اتاق آن دسترسی دارند.' );
		}
		if ( ! $a['active'] ) {
			return new WP_Error( 'dastyar_room_expired', 'اشتراک این بسته پایان یافته است؛ برای ثبت پیام جدید آن را تمدید کنید.' );
		}
		$subject = trim( (string) $subject );
		$message = trim( (string) $message );
		if ( '' === $subject || '' === $message ) {
			return new WP_Error( 'dastyar_room_invalid', 'عنوان و متن پیام الزامی است.' );
		}
		$kind = isset( self::kinds()[ $kind ] ) ? $kind : 'question';
		$id   = Dastyar::instance()->tickets->create(
			(int) $uid,
			sprintf( '[%s] %s', $svc['label'], $subject ),
			$message,
			'',
			'normal',
			array( 'pkg' => $key, 'kind' => $kind )
		);
		return $id ? (int) $id : new WP_Error( 'dastyar_room_fail', 'ثبت پیام انجام نشد؛ دوباره تلاش کنید.' );
	}

	/** اکشن فرم پنل فروشنده: svc_room_post */
	public static function handle( $uid ) {
		$r = self::create(
			$uid,
			sanitize_key( wp_unslash( $_POST['pkg'] ?? '' ) ), // phpcs:ignore
			sanitize_key( wp_unslash( $_POST['kind'] ?? '' ) ), // phpcs:ignore
			sanitize_text_field( wp_unslash( $_POST['subject'] ?? '' ) ), // phpcs:ignore
			sanitize_textarea_field( wp_unslash( $_POST['message'] ?? '' ) ) // phpcs:ignore
		);
		if ( is_wp_error( $r ) ) {
			return array( 'ok' => false, 'msg' => $r->get_error_message() );
		}
		return array( 'ok' => true, 'msg' => 'پیام شما برای مسئول بسته ثبت شد؛ پاسخ در همین اتاق و با اعلان به شما می‌رسد.' );
	}

	/* ------------------------------ داده ------------------------------ */

	public static function tickets_of( $uid, $key ) {
		return get_posts( array(
			'post_type'      => Dastyar_Tickets::POST_TYPE,
			'author'         => (int) $uid,
			'posts_per_page' => 100,
			'orderby'        => 'date',
			'order'          => 'DESC',
			'meta_query'     => array( array( 'key' => self::M_PKG, 'value' => $key ) ), // phpcs:ignore
		) );
	}

	/** برای REST: فهرست اتاق‌ها */
	public static function api_rooms( $uid ) {
		$out = array();
		foreach ( self::rooms_of( $uid ) as $key => $r ) {
			$svc = $r['svc'];
			$o   = self::owner( $svc );
			$out[] = array(
				'key' => $key, 'label' => (string) $svc['label'], 'color' => (string) $svc['color'], 'image' => (string) ( $svc['image'] ?? '' ),
				'active' => (bool) $r['access']['active'],
				'owner' => array( 'name' => $o['name'], 'title' => $o['title'], 'photo' => $o['photo'] ),
			);
		}
		return array(
			'data'  => $out,
			'kinds' => array_map( function ( $k, $v ) { return array( 'id' => $k, 'label' => $v[0], 'color' => $v[1] ); }, array_keys( self::kinds() ), self::kinds() ),
			'ideas' => array_map( function ( $k, $v ) { return array( 'id' => $k, 'label' => $v[0], 'color' => $v[1] ); }, array_keys( self::ideas() ), self::ideas() ),
		);
	}

	/* ------------------------------ رابط پنل فروشنده ------------------------------ */

	public static function room_url( $key, array $args = array() ) {
		return Dastyar_Panel_Front::url( 'services', array_merge( array( 'dvp_room' => $key ), $args ) );
	}

	public static function render_room( $uid, $key ) {
		$svc = Dastyar_Services::get( $key );
		$a   = self::access( $uid, $key );
		if ( ! self::room_enabled( $svc ) || ! $a['owned'] ) {
			echo '<div class="dvp-card"><p class="dvp-empty">اتاق این بسته برای شما در دسترس نیست. ابتدا بسته را از بخش «بسته‌های پیشنهادی» تهیه کنید.</p><p><a class="dvp-btn" href="' . esc_url( Dastyar_Panel_Front::url( 'services' ) ) . '">← بازگشت به بسته‌ها</a></p></div>';
			return;
		}
		$o    = self::owner( $svc );
		$view = 'ideas' === sanitize_key( (string) ( $_GET['dvp_rt'] ?? '' ) ) ? 'ideas' : 'chat'; // phpcs:ignore
		$all  = self::tickets_of( $uid, $key );
		$ideas = array_values( array_filter( $all, function ( $t ) {
			return 'suggestion' === get_post_meta( $t->ID, Dastyar_Rooms::M_KIND, true );
		} ) );
		$col = esc_attr( $svc['color'] );
		self::assets();
		echo '<div class="dvp-rm" style="--c:' . $col . '">';
		printf( '<p style="margin:0 0 10px"><a class="dvp-btn dvp-btn-ghost" href="%s">→ بازگشت به بسته‌ها</a></p>', esc_url( Dastyar_Panel_Front::url( 'services' ) ) );
		echo '<div class="dvp-card dvp-rm-hero">';
		if ( '' !== $o['photo'] ) {
			printf( '<img class="dvp-rm-av" src="%s" alt="%s">', esc_url( $o['photo'] ), esc_attr( $o['name'] ) );
		} else {
			printf( '<span class="dvp-rm-av dvp-rm-ph">%s</span>', esc_html( function_exists( 'mb_substr' ) ? mb_substr( $o['name'] ?: $svc['label'], 0, 1 ) : '؟' ) );
		}
		echo '<div class="dvp-rm-info">';
		printf( '<small>اتاق بستهٔ «%s»</small>', esc_html( $svc['label'] ) );
		if ( '' !== $o['name'] ) {
			printf( '<h3>%s</h3><p>%s</p>', esc_html( $o['name'] ), esc_html( $o['title'] ?: 'مسئول مستقیم این بسته' ) );
		} else {
			echo '<h3>مسئول بسته</h3><p>پیام شما مستقیم به مسئول این بسته می‌رسد.</p>';
		}
		echo '<p class="dvp-rm-hint">سؤال، ایده یا پیشنهادتان را همین‌جا بنویسید؛ پاسخ را با اعلان و پیامک دریافت می‌کنید.</p></div>';
		echo '<div class="dvp-rm-act">';
		if ( $a['active'] ) {
			echo '<button type="button" class="dvp-btn" data-rm-open>+ ثبت پیام به مسئول</button>';
		} else {
			echo '<span class="dtk-pill" style="background:#b45309">بسته منقضی شده</span><small>برای ثبت پیام جدید، بسته را تمدید کنید.</small>';
		}
		echo '</div></div>';

		echo '<div class="dvp-rm-tabs">';
		printf( '<a class="%s" href="%s">گفتگوها <b>%s</b></a>', 'chat' === $view ? 'on' : '', esc_url( self::room_url( $key ) ), esc_html( number_format_i18n( count( $all ) ) ) );
		printf( '<a class="%s" href="%s">صندوق ایده‌ها <b>%s</b></a>', 'ideas' === $view ? 'on' : '', esc_url( self::room_url( $key, array( 'dvp_rt' => 'ideas' ) ) ), esc_html( number_format_i18n( count( $ideas ) ) ) );
		echo '</div>';

		$list = 'ideas' === $view ? $ideas : $all;
		echo '<div class="dvp-card">';
		if ( ! $list ) {
			self::empty_state( 'ideas' === $view );
		} else {
			echo '<div class="dvp-table-wrap"><table class="dvp-table"><thead><tr><th>عنوان</th><th>نوع</th><th>' . ( 'ideas' === $view ? 'وضعیت ایده' : 'وضعیت' ) . '</th><th>تاریخ</th><th></th></tr></thead><tbody>';
			$stn = array( 'open' => 'باز', 'answered' => 'پاسخ داده شده', 'closed' => 'بسته شده' );
			foreach ( $list as $t ) {
				$kind = (string) get_post_meta( $t->ID, self::M_KIND, true ) ?: 'question';
				$kd   = self::kinds()[ $kind ] ?? self::kinds()['question'];
				$idea = (string) get_post_meta( $t->ID, self::M_IDEA, true );
				$tax  = wp_get_object_terms( $t->ID, Dastyar_Tickets::TAX, array( 'fields' => 'slugs' ) );
				$st   = $tax ? $tax[0] : 'open';
				$sub  = preg_replace( '/^\[[^\]]*\]\s*/u', '', (string) $t->post_title );
				$stat = ( 'ideas' === $view && isset( self::ideas()[ $idea ] ) ) ? self::pill( self::ideas()[ $idea ][0], self::ideas()[ $idea ][1] ) : esc_html( $stn[ $st ] ?? $st );
				$new  = (int) get_post_meta( $t->ID, Dastyar_Tickets::M_UV, true ) ? ' <span class="dtk-pill" style="background:#d93030">پاسخ جدید</span>' : '';
				echo '<tr>';
				printf( '<td data-l="عنوان"><strong>%s</strong>%s</td>', esc_html( $sub ), $new ); // phpcs:ignore
				printf( '<td data-l="نوع">%s</td>', self::pill( $kd[0], $kd[1] ) ); // phpcs:ignore
				printf( '<td data-l="وضعیت">%s</td>', $stat ); // phpcs:ignore
				printf( '<td data-l="تاریخ">%s</td>', esc_html( Dastyar_Jalali::format( 'Y/m/d', (string) $t->post_date ) ) );
				printf( '<td><a class="dvp-btn dvp-btn-sm" href="%s">مشاهده ←</a></td>', esc_url( Dastyar_Panel_Front::url( 'tickets', array( 'dvp_ticket' => (int) $t->ID ) ) ) );
				echo '</tr>';
			}
			echo '</tbody></table></div>';
		}
		echo '</div>';

		if ( $a['active'] ) {
			echo '<dialog class="dtk-dlg" id="dvp-rm-dlg"><div class="dtk-dlg-h"><h3>پیام به مسئول بستهٔ «' . esc_html( $svc['label'] ) . '»</h3><button type="button" class="dtk-x" data-rm-close aria-label="بستن">&times;</button></div>';
			echo '<form method="post" class="dvp-ticket-form">';
			wp_nonce_field( 'dvp_svc_room_post' );
			printf( '<input type="hidden" name="dvp_action" value="svc_room_post"><input type="hidden" name="dvp_back" value="%s"><input type="hidden" name="pkg" value="%s">', esc_url( self::room_url( $key ) ), esc_attr( $key ) );
			echo '<div class="dvp-rm-kinds">';
			$first = true;
			foreach ( self::kinds() as $k => $kd ) {
				printf( '<label class="dvp-rm-k"><input type="radio" name="kind" value="%s"%s><span style="--k:%s">%s</span></label>', esc_attr( $k ), $first ? ' checked' : '', esc_attr( $kd[1] ), esc_html( $kd[0] ) );
				$first = false;
			}
			echo '</div>';
			echo '<p><input type="text" name="subject" placeholder="عنوان پیام" maxlength="150" required></p>';
			echo '<p><textarea name="message" rows="5" placeholder="شرح سؤال، ایده یا مشکل…" required></textarea></p>';
			echo '<div class="dtk-dlg-f"><button type="button" class="dvp-btn dvp-btn-ghost" data-rm-close>انصراف</button><button type="submit" class="dvp-btn">ارسال پیام ←</button></div></form></dialog>';
			echo '<script>(function(){var d=document.getElementById("dvp-rm-dlg");if(!d)return;document.querySelectorAll("[data-rm-open]").forEach(function(b){b.onclick=function(){d.showModal?d.showModal():d.setAttribute("open","")}});d.querySelectorAll("[data-rm-close]").forEach(function(b){b.onclick=function(){d.close?d.close():d.removeAttribute("open")}});d.addEventListener("click",function(e){if(e.target===d&&d.close)d.close()})})();</script>';
		}
		echo '</div>';
	}

	protected static function empty_state( $ideas ) {
		$svg = '<svg viewBox="0 0 200 150" width="170" height="128" aria-hidden="true"><ellipse cx="100" cy="134" rx="58" ry="7" fill="#e8edf5"/><path d="M100 22a38 38 0 0 0-20 70v14a6 6 0 0 0 6 6h28a6 6 0 0 0 6-6V92a38 38 0 0 0-20-70z" fill="#fff6dc" stroke="#f0c25c" stroke-width="3"/><path d="M88 112h24M90 120h20" stroke="#c9a24a" stroke-width="3" stroke-linecap="round"/><path d="M92 70l8-14 8 14" fill="none" stroke="#f0a92b" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"/><path d="M40 40l8 6m112-6l-8 6M30 80h10m120 0h10" stroke="#f0c25c" stroke-width="3" stroke-linecap="round"/></svg>';
		echo '<div class="dtk-empty">' . $svg . '<h4>' . ( $ideas ? 'هنوز ایده‌ای ثبت نکرده‌اید' : 'هنوز گفتگویی در این اتاق ندارید' ) . '</h4><p>' . ( $ideas ? 'هر پیشنهادی برای بهتر شدن این بسته دارید بنویسید؛ وضعیت پیگیری آن را همین‌جا می‌بینید.' : 'سؤال یا مشکلتان را برای مسئول بسته بنویسید تا در اسرع وقت پاسخ بگیرید.' ) . '</p></div>'; // phpcs:ignore
	}

	protected static function assets() {
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;
		echo '<style>
.dvp-rm-hero{display:flex;gap:16px;align-items:center;flex-wrap:wrap;border-top:4px solid var(--c)}
.dvp-rm-av{width:72px;height:72px;border-radius:50%;object-fit:cover;flex:none;border:3px solid var(--c)}
.dvp-rm-ph{display:flex;align-items:center;justify-content:center;background:var(--c);color:#fff;font-size:28px;font-weight:800}
.dvp-rm-info{flex:1;min-width:200px}.dvp-rm-info small{color:#5b6472;font-size:12px}.dvp-rm-info h3{margin:2px 0 2px;font-size:18px}.dvp-rm-info p{margin:0;font-size:13px;color:#374151}.dvp-rm-info .dvp-rm-hint{margin-top:6px;font-size:12px;color:#6b7280}
.dvp-rm-act{display:flex;flex-direction:column;gap:6px;align-items:flex-start}.dvp-rm-act small{color:#6b7280;font-size:11.5px}
.dvp-rm-tabs{display:flex;gap:6px;margin:14px 0 10px;border-bottom:1px solid #e5e7eb;overflow-x:auto}
.dvp-rm-tabs a{padding:9px 16px;text-decoration:none;color:#5b6472;font-weight:700;font-size:13px;border-bottom:3px solid transparent;white-space:nowrap}.dvp-rm-tabs a.on{color:var(--c);border-bottom-color:var(--c)}.dvp-rm-tabs b{background:#eef1f5;border-radius:99px;padding:1px 8px;font-size:11px;margin-inline-start:4px}
.dvp-rm-kinds{display:flex;gap:8px;flex-wrap:wrap;margin:0 0 12px}.dvp-rm-k input{position:absolute;opacity:0;pointer-events:none}.dvp-rm-k span{display:inline-block;padding:7px 14px;border:1.5px solid #d6dbe3;border-radius:99px;font-size:12.5px;font-weight:700;cursor:pointer;color:#374151}.dvp-rm-k input:checked+span{background:var(--k);border-color:var(--k);color:#fff}
@media(max-width:600px){.dvp-rm-hero{flex-direction:column;text-align:center}.dvp-rm-act{align-items:stretch;width:100%}.dvp-rm-act .dvp-btn{width:100%}}
</style>';
	}
}
