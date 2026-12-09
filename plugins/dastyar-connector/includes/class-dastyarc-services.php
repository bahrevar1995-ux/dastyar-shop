<?php
/**
 * DastyarC_Services — صفحه «بسته‌های پیشنهادی» در سایت فروشنده (v1.17.0)
 *
 * فروشنده بدون رفتن به سایت مرکز، بسته‌ها را می‌بیند، می‌خرد، تمدید می‌کند، وضعیت‌شان را می‌بیند
 * و «درخواست آپشن جدید» ثبت می‌کند. همه‌چیز از طریق REST مرکز (Dastyar_Support::routes) انجام می‌شود؛
 * پرداخت روی صفحه پرداخت مرکز (ووکامرس) است و بعد از آن بسته در مرکز فعال می‌شود.
 *
 * یک رندر مشترک برای دو جا: تب «بسته‌های پیشنهادی» در پنل کانکتور و اندپوینت «حساب من» ووکامرس.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class DastyarC_Services {

	const SNAP = 'dastyarc_svc_snap';

	public function __construct() {
		foreach ( array( 'buy', 'opt_new', 'opt_cancel', 'opt_pay', 'refresh' ) as $a ) {
			add_action( 'admin_post_dastyarc_svc_' . $a, array( $this, 'handle_' . $a ) );
		}
	}

	/* ------------------------------------------------------------------ داده */

	public static function snapshot( $force = false ) {
		if ( ! DastyarC_Client::configured() ) {
			return new WP_Error( 'dastyarc_not_configured', 'ابتدا اتصال به سایت مرکزی را تکمیل کنید.' );
		}
		if ( ! $force ) {
			$c = get_transient( self::SNAP );
			if ( is_array( $c ) ) {
				return $c;
			}
		}
		$res = DastyarC_Client::services();
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		set_transient( self::SNAP, $res, 60 );
		return $res;
	}

	protected static function bust() {
		delete_transient( self::SNAP );
		delete_transient( 'dastyarc_vendor_status' );
		delete_option( DastyarC_Support::OPT ); // پیکربندی حباب پشتیبانی هم فوراً تازه می‌شود
	}

	/* --------------------------------------------------------------- هندلرها */

	protected function guard( $nonce ) {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! wp_verify_nonce( sanitize_key( $_POST['_wpnonce'] ?? '' ), $nonce ) ) {
			wp_die( 'دسترسی غیرمجاز' );
		}
	}

	protected function back() {
		$b = isset( $_POST['dcsv_back'] ) ? esc_url_raw( wp_unslash( $_POST['dcsv_back'] ) ) : '';
		return $b ?: admin_url( 'admin.php?page=dastyarc-hub&tab=services' );
	}

	protected function flash( $type, $msg ) {
		set_transient( 'dastyarc_svc_flash_' . get_current_user_id(), array( $type, $msg ), 120 );
	}

	/** نتیجه API: ریدایرکت به پرداخت (دامنه مرکز) یا برگشت با پیام */
	protected function finish( $res, $ok_msg = '' ) {
		self::bust();
		if ( is_wp_error( $res ) ) {
			$this->flash( 'err', $res->get_error_message() );
		} elseif ( ! empty( $res['url'] ) ) {
			wp_redirect( esc_url_raw( $res['url'] ) ); // phpcs:ignore WordPress.Security.SafeRedirect
			exit;
		} else {
			$this->flash( 'ok', (string) ( $res['msg'] ?? '' ) ?: $ok_msg );
		}
		wp_safe_redirect( $this->back() );
		exit;
	}

	public function handle_buy() {
		$this->guard( 'dastyarc_svc_buy' );
		$this->finish( DastyarC_Client::svc_post( 'buy', array(
			'svc'  => sanitize_key( wp_unslash( $_POST['svc'] ?? '' ) ),
			'site' => (string) ( ! empty( $_POST['site'] ) ? esc_url_raw( wp_unslash( $_POST['site'] ) ) : home_url() ),
			'qty'  => (int) ( $_POST['qty'] ?? 1 ),
		) ) );
	}

	public function handle_opt_new() {
		$this->guard( 'dastyarc_svc_opt_new' );
		$this->finish( DastyarC_Client::svc_post( 'option', array(
			'title' => sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) ),
			'site'  => esc_url_raw( wp_unslash( $_POST['site'] ?? '' ) ),
			'desc'  => sanitize_textarea_field( wp_unslash( $_POST['desc'] ?? '' ) ),
		) ) );
	}

	public function handle_opt_cancel() {
		$this->guard( 'dastyarc_svc_opt_cancel' );
		$this->finish( DastyarC_Client::svc_post( 'option/cancel', array( 'rid' => (int) ( $_POST['rid'] ?? 0 ) ) ) );
	}

	public function handle_opt_pay() {
		$this->guard( 'dastyarc_svc_opt_pay' );
		$this->finish( DastyarC_Client::svc_post( 'option/pay', array( 'rid' => (int) ( $_POST['rid'] ?? 0 ) ) ) );
	}

	public function handle_refresh() {
		$this->guard( 'dastyarc_svc_refresh' );
		self::bust();
		$this->flash( 'ok', 'وضعیت بسته‌ها به‌روز شد.' );
		wp_safe_redirect( $this->back() );
		exit;
	}

	/* ----------------------------------------------------------------- رندر */

	protected static function fa( $n ) {
		return DastyarC_Jalali::num( (string) $n );
	}

	protected static function money( $n ) {
		return DastyarC_Jalali::num( (float) $n ) . ' تومان';
	}

	protected static function svg( $key ) {
		$p = array(
			'shield' => '<path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6l8-3z"/><path d="M9 12l2 2 4-4"/>',
			'zap'    => '<path d="M13 2L4 14h6l-1 8 9-12h-6z"/>',
			'user'   => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-6 8-6s8 2 8 6"/>',
			'tag'    => '<path d="M20 12l-8 8-9-9V3h8l9 9z"/><circle cx="7.5" cy="7.5" r="1.5"/>',
			'star'   => '<path d="M12 3l2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1-4.4-4.3 6.1-.9L12 3z"/>',
			'gift'   => '<rect x="3" y="8" width="18" height="4" rx="1"/><path d="M12 8v13M19 12v7a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2v-7"/><path d="M7.5 8a2.5 2.5 0 0 1 0-5C11 3 12 8 12 8s1-5 4.5-5a2.5 2.5 0 0 1 0 5"/>',
			'truck'  => '<path d="M3 6h11v10H3zM14 9h4l3 3v4h-7"/><circle cx="7" cy="18" r="2"/><circle cx="17" cy="18" r="2"/>',
			'shop'   => '<path d="M4 9l1-5h14l1 5M4 9v11h16V9M4 9a3 3 0 0 0 6 0 3 3 0 0 0 6 0 3 3 0 0 0 4 0"/>',
			'check'  => '<path d="M5 12.5l4.5 4.5L19 7.5"/>',
		);
		return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ( $p[ $key ] ?? $p['star'] ) . '</svg>';
	}

	protected static function pill( $tone, $text ) {
		return '<span class="dcsv-pill ' . esc_attr( $tone ) . '">' . esc_html( $text ) . '</span>';
	}

	protected static function price_html( $s ) {
		if ( ! empty( $s['free'] ) ) {
			$p = 'رایگان';
		} else {
			$p = esc_html( self::money( $s['price'] ) );
		}
		if ( 'subscription' === $s['model'] ) {
			return $p . ' <small>/ هر ' . esc_html( self::fa( (int) $s['days'] ) ) . ' روز</small>';
		}
		if ( 'quantity' === $s['model'] && empty( $s['free'] ) ) {
			return $p . ' <small>/ هر ' . esc_html( $s['unit'] ?: 'عدد' ) . '</small>';
		}
		return $p . ( empty( $s['free'] ) ? ' <small>یک‌باره</small>' : '' );
	}

	/** @param string $back آدرس برگشت بعد از هر اقدام */
	public static function render( $back = '' ) {
		$back = $back ?: admin_url( 'admin.php?page=dastyarc-hub&tab=services' );
		self::css();
		echo '<div class="dcsv" dir="rtl">';

		$fl = get_transient( 'dastyarc_svc_flash_' . get_current_user_id() );
		if ( is_array( $fl ) ) {
			delete_transient( 'dastyarc_svc_flash_' . get_current_user_id() );
			printf( '<div class="dcsv-flash %s">%s</div>', 'ok' === $fl[0] ? 'ok' : 'err', esc_html( $fl[1] ) );
		}

		$d = self::snapshot( ! empty( $_GET['dcsv_refresh'] ) ); // phpcs:ignore
		if ( is_wp_error( $d ) ) {
			printf( '<div class="dcsv-flash err">دریافت اطلاعات بسته‌ها از مرکز ممکن نشد: %s</div></div>', esc_html( $d->get_error_message() ) );
			return;
		}
		$services = (array) ( $d['services'] ?? array() );
		$site0    = (string) ( $d['site'] ?? '' ) ?: home_url();

		// سرتیتر + دکمه‌ها
		echo '<div class="dcsv-top"><div><h2>بسته‌های پیشنهادی</h2><p>خدمات پشتیبانی و فنی دستیار را از همین‌جا ببینید، بخرید یا تمدید کنید.</p></div><div class="dcsv-topbtns">';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin:0">';
		wp_nonce_field( 'dastyarc_svc_refresh' );
		echo '<input type="hidden" name="action" value="dastyarc_svc_refresh"><input type="hidden" name="dcsv_back" value="' . esc_url( $back ) . '"><button class="dcsv-btn gh" type="submit">↻ به‌روزرسانی</button></form>';
		echo '<button type="button" class="dcsv-btn" data-dcsv-open="dcsvModal">+ درخواست آپشن جدید</button></div></div>';

		$any = false;
		foreach ( (array) ( $d['groups'] ?? array() ) as $g => $gl ) {
			$items = array_values( array_filter( $services, function ( $s ) use ( $g ) {
				return ( $s['group'] ?? '' ) === $g;
			} ) );
			if ( ! $items ) {
				continue;
			}
			$any = true;
			printf( '<section class="dcsv-sec"><h3 class="dcsv-gh">%s</h3><div class="dcsv-row">', esc_html( $gl ) );
			foreach ( $items as $s ) {
				self::card( $s, $site0, $back );
			}
			echo '</div></section>';
		}
		if ( ! $any ) {
			echo '<div class="dcsv-box"><p class="dcsv-empty">فعلاً بسته‌ای از مرکز فعال نشده است.</p></div>';
		}

		self::requests( (array) ( $d['requests'] ?? array() ), $back );
		self::orders( (array) ( $d['orders'] ?? array() ), $back );
		self::modal( $site0, $back );
		foreach ( self::$rule_modals as $rm ) {
			printf( '<div class="dcsv-modal" id="dcsvR_%s" hidden><div class="dcsv-dlg" role="dialog" aria-modal="true"><button type="button" class="dcsv-x" data-dcsv-close aria-label="بستن">&times;</button><h3>قوانین و آموزش — %s</h3><p class="dcsv-hint">لطفاً پیش از خرید این موارد را کامل بخوانید.</p><div class="dcsv-rules">%s</div><p style="margin:12px 0 0"><button type="button" class="dcsv-btn" data-dcsv-close>متوجه شدم</button></p></div></div>', esc_attr( $rm[0] ), esc_html( $rm[1] ), nl2br( esc_html( $rm[2] ) ) ); // phpcs:ignore
		}
		self::$rule_modals = array();
		echo '</div>';
		self::js();
	}

	protected static function form_head( $action, $back ) {
		wp_nonce_field( 'dastyarc_svc_' . $action );
		printf( '<input type="hidden" name="action" value="dastyarc_svc_%s"><input type="hidden" name="dcsv_back" value="%s">', esc_attr( $action ), esc_url( $back ) );
	}

	protected static $rule_modals = array();

	protected static function card( $s, $site0, $back ) {
		$st   = (array) ( $s['state'] ?? array() );
		$free = ! empty( $s['free'] );
		echo '<div class="dcsv-card" style="--c:' . esc_attr( $s['color'] ?? '#17a16d' ) . '"><i class="fx g"></i><i class="fx r"></i><i class="fx d"></i><i class="fx s"></i>';
		if ( ! empty( $s['image'] ) ) {
			printf( '<div class="dcsv-img"><img src="%s" alt="%s" loading="lazy"></div>', esc_url( $s['image'] ), esc_attr( $s['label'] ) );
		} else {
			printf( '<div class="dcsv-img ph"><span class="ic">%s</span></div>', self::svg( $s['icon'] ?? 'star' ) ); // phpcs:ignore
		}
		echo '<div class="dcsv-body">';
		$rules = trim( (string) ( $s['rules'] ?? '' ) );
		echo '<div class="dcsv-hd">';
		printf( '<h4>%s</h4>', esc_html( $s['label'] ) );
		if ( '' !== $rules ) {
			printf( '<button type="button" class="dcsv-rb" data-dcsv-open="dcsvR_%s" title="قوانین و آموزش این بسته">ⓘ قوانین</button>', esc_attr( $s['key'] ) );
			self::$rule_modals[] = array( $s['key'], $s['label'], $rules );
		}
		echo '</div>';
		if ( '' !== trim( (string) ( $s['desc'] ?? '' ) ) ) {
			printf( '<p class="dcsv-desc">%s</p>', esc_html( $s['desc'] ) );
		}
		if ( ! empty( $s['features'] ) ) {
			echo '<ul class="dcsv-feats">';
			foreach ( (array) $s['features'] as $f ) {
				printf( '<li>%s<span>%s</span></li>', self::svg( 'check' ), esc_html( $f ) ); // phpcs:ignore
			}
			echo '</ul>';
		}
		printf( '<div class="dcsv-price">%s</div>', self::price_html( $s ) ); // phpcs:ignore
		if ( 'subscription' === $s['model'] && ! empty( $st['expires'] ) ) {
			printf( '<p class="dcsv-st">%s تا <strong>%s</strong></p>', ! empty( $st['active'] ) ? '✔ اشتراک فعال' : 'اشتراک منقضی شده', esc_html( (string) $st['expires_fa'] ) );
		} elseif ( 'quantity' === $s['model'] && ! empty( $st['active'] ) ) {
			printf( '<p class="dcsv-st">✔ فعال — <strong>%s</strong> %s باقی‌مانده</p>', esc_html( self::fa( (int) $st['remaining'] ) ), esc_html( $s['unit'] ?: 'عدد' ) );
		} elseif ( ! empty( $st['active'] ) ) {
			echo '<p class="dcsv-st">✔ فعال</p>';
		}
		echo '<form method="post" class="dcsv-buy" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		self::form_head( 'buy', $back );
		printf( '<input type="hidden" name="svc" value="%s">', esc_attr( $s['key'] ) );
		if ( 'yes' === ( $s['needs_site'] ?? 'no' ) ) {
			printf( '<label class="dcsv-f"><span>آدرس سایت شما *</span><input type="text" name="site" value="%s" dir="ltr" required></label>', esc_attr( $site0 ) );
		}
		if ( 'quantity' === $s['model'] ) {
			printf( '<label class="dcsv-f"><span>تعداد %s</span><input type="number" name="qty" min="1" max="999" value="1" required></label>', esc_html( $s['unit'] ?? '' ) );
		}
		$renew = 'subscription' === $s['model'] && ! empty( $st['expires'] );
		printf( '<button type="submit" class="dcsv-sbtn">%s</button>', esc_html( $free ? ( $renew ? 'تمدید رایگان' : 'فعال‌سازی رایگان' ) : ( $renew ? 'تمدید اشتراک و پرداخت' : 'خرید و پرداخت' ) ) );
		if ( 'subscription' === $s['model'] ) {
			echo '<p class="dcsv-note">تمدید دستی است؛ مدت جدید به انتهای اشتراک فعلی اضافه می‌شود.</p>';
		}
		echo '</form></div></div>';
	}

	protected static function requests( array $reqs, $back ) {
		if ( ! $reqs ) {
			return;
		}
		echo '<div class="dcsv-box"><h3>درخواست‌های آپشن من</h3>';
		foreach ( $reqs as $r ) {
			echo '<div class="dcsv-req">';
			printf( '<div class="dcsv-req-h"><strong>%s</strong>%s</div>', esc_html( $r['title'] ), self::pill( $r['tone'], $r['label'] ) ); // phpcs:ignore
			printf( '<div class="dcsv-req-m">سایت: <span dir="ltr">%s</span> · ثبت: %s</div>', esc_html( $r['site'] ), esc_html( $r['date'] ) );
			printf( '<p class="dcsv-req-d">%s</p>', nl2br( esc_html( $r['desc'] ) ) );
			if ( in_array( $r['status'], array( 'quoted', 'paid', 'delivered' ), true ) && (float) $r['price'] > 0 ) {
				printf( '<div class="dcsv-quote">قیمت پیشنهادی مرکز: <strong>%s</strong>%s</div>', esc_html( self::money( $r['price'] ) ), '' !== $r['qnote'] ? '<div class="dcsv-note2">' . nl2br( esc_html( $r['qnote'] ) ) . '</div>' : '' ); // phpcs:ignore
			}
			if ( 'rejected' === $r['status'] ) {
				printf( '<div class="dcsv-quote rej">دلیل: %s</div>', esc_html( $r['qnote'] ?: '—' ) );
			}
			if ( 'delivered' === $r['status'] ) {
				echo '<div class="dcsv-deliv"><strong>تحویل آپشن</strong>';
				if ( '' !== $r['dnote'] ) {
					printf( '<p>%s</p>', nl2br( esc_html( $r['dnote'] ) ) );
				}
				if ( '' !== $r['durl'] ) {
					printf( '<p><a class="dcsv-btn sm" href="%s" target="_blank" rel="noopener">دانلود / مشاهده تحویلی</a></p>', esc_url( $r['durl'] ) );
				}
				if ( '' !== $r['dcode'] ) {
					printf( '<pre class="dcsv-code" dir="ltr">%s</pre>', esc_html( $r['dcode'] ) );
				}
				echo '</div>';
			}
			echo '<div class="dcsv-act">';
			if ( 'quoted' === $r['status'] ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin:0">';
				self::form_head( 'opt_pay', $back );
				printf( '<input type="hidden" name="rid" value="%d"><button class="dcsv-btn" type="submit">تأیید قیمت و پرداخت</button></form>', (int) $r['id'] );
			}
			if ( in_array( $r['status'], array( 'submitted', 'quoted' ), true ) ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin:0" onsubmit="return confirm(\'درخواست لغو شود؟\')">';
				self::form_head( 'opt_cancel', $back );
				printf( '<input type="hidden" name="rid" value="%d"><button class="dcsv-btn gh" type="submit">لغو درخواست</button></form>', (int) $r['id'] );
			}
			echo '</div></div>';
		}
		echo '</div>';
	}

	protected static function orders( array $orders, $back ) {
		echo '<div class="dcsv-box"><h3>خریدهای من و وضعیت بسته‌ها</h3>';
		if ( ! $orders ) {
			echo '<p class="dcsv-empty">هنوز خدمتی نخریده‌اید.</p></div>';
			return;
		}
		echo '<div class="dcsv-tw"><table class="dcsv-table"><thead><tr><th>خدمت</th><th>سایت</th><th>مبلغ</th><th>پرداخت</th><th>وضعیت</th><th>انقضا</th><th></th></tr></thead><tbody>';
		foreach ( $orders as $o ) {
			echo '<tr>';
			printf( '<td data-l="خدمت"><strong>%s</strong><br><small>%s</small></td>', esc_html( $o['label'] ), esc_html( $o['date'] ) );
			printf( '<td data-l="سایت" dir="ltr">%s</td>', esc_html( $o['site'] ?: '—' ) );
			printf( '<td data-l="مبلغ">%s</td>', esc_html( (float) $o['total'] > 0 ? self::money( $o['total'] ) : 'رایگان' ) );
			printf( '<td data-l="پرداخت">%s</td>', self::pill( $o['paid'] ? 'g' : 'y', $o['paid'] ? ( (float) $o['total'] > 0 ? 'پرداخت‌شده' : 'فعال‌شده' ) : 'در انتظار پرداخت' ) ); // phpcs:ignore
			printf( '<td data-l="وضعیت">%s%s</td>', self::pill( $o['tone'], $o['state'] ), '' !== $o['note'] ? '<br><small>' . esc_html( $o['note'] ) . '</small>' : '' ); // phpcs:ignore
			printf( '<td data-l="انقضا">%s</td>', esc_html( $o['expires_fa'] ?: '—' ) );
			echo '<td data-l="اقدام">';
			if ( '' !== $o['pay_url'] ) {
				printf( '<a class="dcsv-btn sm" href="%s">پرداخت</a>', esc_url( $o['pay_url'] ) );
			}
			echo '</td></tr>';
		}
		echo '</tbody></table></div></div>';
	}

	protected static function modal( $site0, $back ) {
		echo '<div class="dcsv-modal" id="dcsvModal" hidden><div class="dcsv-dlg" role="dialog" aria-modal="true"><button type="button" class="dcsv-x" data-dcsv-close aria-label="بستن">&times;</button><h3>درخواست آپشن جدید</h3>';
		echo '<p class="dcsv-hint">نیاز خود را توضیح دهید. تیم دستیار بررسی و قیمت‌گذاری می‌کند؛ پس از تأیید قیمت و پرداخت، آپشن برای سایت شما توسعه داده و به‌صورت افزونه مستقل یا کد اختصاصی تحویل می‌شود. هر آپشن فقط برای سایتی که مشخص می‌کنید ارائه می‌شود.</p>';
		echo '<form method="post" class="dcsv-form" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		self::form_head( 'opt_new', $back );
		echo '<label class="dcsv-f"><span>عنوان آپشن *</span><input type="text" name="title" maxlength="120" required placeholder="مثلاً: نمایش موجودی انبار کنار قیمت"></label>';
		printf( '<label class="dcsv-f"><span>آدرس سایت شما *</span><input type="text" name="site" value="%s" dir="ltr" required></label>', esc_attr( $site0 ) );
		echo '<label class="dcsv-f wide"><span>توضیح نیاز *</span><textarea name="desc" rows="5" required placeholder="دقیق توضیح دهید چه چیزی می‌خواهید، کجا و چگونه نمایش داده شود…"></textarea></label>';
		echo '<div class="wide"><button class="dcsv-btn" type="submit">ثبت درخواست</button></div></form></div></div>';
	}

	protected static function js() {
		?>
<script>
(function(){var r=document.querySelector('.dcsv');if(!r)return;
r.addEventListener('click',function(e){var o=e.target.closest('[data-dcsv-open]');if(o){var b=document.getElementById(o.getAttribute('data-dcsv-open'));if(b)b.hidden=false;return}
if(e.target.closest('[data-dcsv-close]')||e.target.classList.contains('dcsv-modal')){(e.target.closest('.dcsv-modal')||e.target).hidden=true}});
document.addEventListener('keydown',function(e){if(e.key==='Escape')r.querySelectorAll('.dcsv-modal').forEach(function(x){x.hidden=true})});
})();
</script>
		<?php
	}

	protected static function css() {
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;
		?>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/gh/rastikerdar/vazirmatn@v33.003/Vazirmatn-font-face.css">
<style>
.dcsv{--g:#17a16d;--gd:#12875c;--l:#e6e8ef;--m:#8a8d9d;--n:#242536;font-family:Vazirmatn,Tahoma,sans-serif;color:#2b2c3a;max-width:1100px;margin:0 auto;padding:6px 0 30px;line-height:1.8}
.dcsv *{box-sizing:border-box}
.dcsv h2,.dcsv h3,.dcsv h4{font-family:inherit}
.dcsv-top{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin:0 0 18px}
.dcsv-top h2{margin:0 0 4px;font-size:20px;color:var(--n)}.dcsv-top p{margin:0;color:var(--m);font-size:13px}
.dcsv-topbtns{display:flex;gap:8px;flex-wrap:wrap}
.dcsv-btn{display:inline-block;background:var(--g);color:#fff;border:1px solid var(--g);border-radius:10px;padding:9px 16px;font-family:inherit;font-weight:800;font-size:13px;cursor:pointer;text-decoration:none;line-height:1.5}
.dcsv-btn:hover{background:var(--gd);color:#fff}.dcsv-btn.gh{background:#fff;color:var(--n);border-color:var(--l)}.dcsv-btn.gh:hover{background:#f6f7fa;color:var(--n)}.dcsv-btn.sm{padding:5px 12px;font-size:12px}
.dcsv-flash{border-radius:12px;padding:11px 14px;margin:0 0 14px;font-size:13.5px;font-weight:700}
.dcsv-flash.ok{background:#e6f6ee;color:#0f5132;border:1px solid #bfe6d2}.dcsv-flash.err{background:#fdecec;color:#a52828;border:1px solid #f0b9b9}
.dcsv-sec{margin:0 0 26px}
.dcsv-gh{font-size:15px;font-weight:800;color:var(--n);margin:0 0 12px;display:flex;align-items:center;gap:10px}
.dcsv-gh:after{content:"";flex:1;height:1px;background:var(--l)}
.dcsv-row{display:flex;gap:12px;overflow-x:auto;padding:6px 8px 36px;margin:0 -8px -20px;-webkit-overflow-scrolling:touch;scroll-snap-type:x proximity}
.dcsv-card{--c:#17a16d;--c-hi:color-mix(in srgb,var(--c) 70%,#fff);--c-lo:color-mix(in srgb,var(--c) 62%,#000);flex:0 0 218px;width:218px;scroll-snap-align:start;background:linear-gradient(150deg,var(--c-hi) 0%,var(--c) 42%,var(--c-lo) 100%);color:#fff;border-radius:16px;overflow:hidden;display:flex;flex-direction:column;position:relative;isolation:isolate;box-shadow:inset 0 1px 0 rgba(255,255,255,.4),inset 0 0 0 1px rgba(255,255,255,.08),0 14px 34px -10px color-mix(in srgb,var(--c) 70%,transparent),0 3px 8px rgba(0,0,0,.08);transition:transform .25s ease,box-shadow .25s ease}
.dcsv-card:hover{transform:translateY(-4px)}
.dcsv-card>*{position:relative;z-index:1}
.dcsv-card>i.fx{position:absolute;z-index:0;pointer-events:none;display:block}
.fx.g{width:260px;height:260px;top:-110px;inset-inline-end:-80px;border-radius:50%;background:radial-gradient(circle,rgba(255,255,255,.24) 0%,rgba(255,255,255,.07) 40%,transparent 68%);filter:blur(6px)}
.fx.r{width:300px;height:300px;bottom:-170px;inset-inline-start:-110px;border-radius:50%;border:1.5px solid rgba(255,255,255,.09);box-shadow:0 0 0 34px rgba(255,255,255,.02),0 0 0 35px rgba(255,255,255,.05),0 0 0 72px rgba(255,255,255,.015)}
.fx.d{width:120px;height:90px;top:14px;inset-inline-start:12px;opacity:.22;background-image:radial-gradient(rgba(255,255,255,.75) 1.3px,transparent 1.5px);background-size:14px 14px;-webkit-mask-image:linear-gradient(135deg,#000,transparent 75%);mask-image:linear-gradient(135deg,#000,transparent 75%)}
.fx.s{inset:0;background:linear-gradient(115deg,transparent 35%,rgba(255,255,255,.28) 50%,transparent 65%);transform:translateX(-120%);transition:transform .8s ease}
.dcsv-card:hover .fx.s{transform:translateX(120%)}
@media(prefers-reduced-motion:reduce){.dcsv-card,.fx.s{transition:none}.dcsv-card:hover{transform:none}}
.dcsv-img{padding:14px 13px 0;display:flex;align-items:center;justify-content:flex-start;position:relative}
.dcsv-img img{width:auto;height:52px;max-width:70%;object-fit:contain;display:block;filter:drop-shadow(0 5px 8px rgba(0,0,0,.2))}
.dcsv-img .ic{width:46px;height:46px;border-radius:14px;background:linear-gradient(145deg,rgba(255,255,255,.34),rgba(255,255,255,.1));border:1px solid rgba(255,255,255,.35);box-shadow:0 8px 20px rgba(0,0,0,.18),inset 0 1px 0 rgba(255,255,255,.4);display:flex;align-items:center;justify-content:center}
.dcsv-img .ic svg{width:23px;height:23px;color:#fff}
.dcsv-body{padding:9px 13px 13px;display:flex;flex-direction:column;gap:6px;flex:1}
.dcsv-body h4{margin:0;font-size:14px;font-weight:800;color:#fff;line-height:1.6}
.dcsv-desc{margin:0;font-size:11.5px;line-height:1.7;color:rgba(255,255,255,.92)}
.dcsv-feats{list-style:none;margin:0;padding:0;display:flex;flex-direction:column;gap:3px}
.dcsv-feats li{display:flex;gap:6px;align-items:flex-start;font-size:11.5px;line-height:1.6;color:#fff;margin:0}
.dcsv-feats svg{width:14px;height:14px;flex-shrink:0;margin-top:2px;stroke:#fff;background:rgba(255,255,255,.22);border-radius:50%;padding:3px}
.dcsv-price{font-size:15px;font-weight:800;color:#fff;margin-top:auto;padding:6px 10px;background:rgba(255,255,255,.14);border:1px solid rgba(255,255,255,.28);border-radius:11px;-webkit-backdrop-filter:blur(6px);backdrop-filter:blur(6px)}
.dcsv-price small{font-size:10.5px;color:rgba(255,255,255,.85);font-weight:600}
.dcsv-st{font-size:11.5px;margin:0;color:#fff;background:rgba(255,255,255,.16);border-radius:8px;padding:5px 9px}
.dcsv-buy{display:flex;flex-direction:column;gap:7px;margin:0}
.dcsv-f{display:flex;flex-direction:column;gap:4px;font-size:12px;font-weight:700;min-width:0;color:var(--m)}
.dcsv-card .dcsv-f{color:rgba(255,255,255,.92)}
.dcsv-f input,.dcsv-f textarea{width:100%;border:1px solid var(--l);border-radius:9px;padding:9px 11px;font-family:inherit;font-size:13px;background:#fff;color:#222;margin:0}
.dcsv-sbtn{background:#fff;color:var(--c-lo);box-shadow:0 4px 10px rgba(0,0,0,.16);border:0;border-radius:9px;padding:8px 10px;font-family:inherit;font-weight:800;font-size:12.5px;cursor:pointer}
.dcsv-note{margin:0;font-size:10.5px;color:rgba(255,255,255,.85);line-height:1.7}
.dcsv-hd{display:flex;align-items:flex-start;justify-content:space-between;gap:6px}
.dcsv-rb{flex-shrink:0;background:rgba(255,255,255,.2);border:1px solid rgba(255,255,255,.4);color:#fff;border-radius:99px;padding:1px 9px;font-family:inherit;font-size:10.5px;font-weight:800;cursor:pointer;line-height:1.8;white-space:nowrap}
.dcsv-rb:hover{background:rgba(255,255,255,.34)}
.dcsv-rules{white-space:pre-wrap;font-size:13px;line-height:2;color:#2b2c3a;background:#f6f7fa;border-radius:10px;padding:12px 14px;max-height:55vh;overflow:auto}
.dcsv-box{background:#fff;border:1px solid var(--l);border-radius:16px;padding:18px;margin:26px 0 0}
.dcsv-box h3{margin:0 0 14px;color:var(--n);font-size:15.5px}
.dcsv-empty{color:var(--m);text-align:center;margin:8px 0}
.dcsv-pill{display:inline-block;border-radius:20px;padding:2px 11px;font-size:11.5px;font-weight:800;white-space:nowrap}
.dcsv-pill.g{background:#e6f6ee;color:#0f5132}.dcsv-pill.y{background:#fff4d6;color:#7a5600}.dcsv-pill.b{background:#e8efff;color:#1f4fb8}.dcsv-pill.r{background:#fdecec;color:#a52828}.dcsv-pill.x{background:#eceef3;color:#555a6e}
.dcsv-req{border:1px solid var(--l);border-radius:12px;padding:14px;margin-top:12px}
.dcsv-req-h{display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap}
.dcsv-req-m{font-size:12px;color:var(--m);margin:4px 0}.dcsv-req-d{font-size:13px;line-height:1.9;margin:6px 0}
.dcsv-quote{background:#f6f7fa;border:1px dashed var(--l);border-radius:10px;padding:10px 12px;margin:8px 0;font-size:13px}.dcsv-quote.rej{border-color:#f0b9b9;color:#a52828}
.dcsv-note2{font-size:12px;color:var(--m)}
.dcsv-deliv{background:#f0faf5;border:1px solid #bfe6d2;border-radius:10px;padding:12px;margin:8px 0;font-size:13px}
.dcsv-code{background:#1b212b;color:#e7e9ee;border-radius:9px;padding:12px;font-size:12px;overflow:auto;white-space:pre-wrap;word-break:break-all;margin:8px 0 0;text-align:left}
.dcsv-act{display:flex;gap:8px;flex-wrap:wrap;margin-top:10px}
.dcsv-tw{overflow-x:auto}
.dcsv-table{width:100%;border-collapse:collapse;font-size:13px}
.dcsv-table th{background:#f6f7fa;color:#555a6e;text-align:right;padding:9px 10px;font-weight:800;font-size:12px}
.dcsv-table td{padding:10px;border-top:1px solid var(--l);vertical-align:middle;text-align:right}
.dcsv-modal{position:fixed;inset:0;z-index:100000;background:rgba(15,20,30,.55);display:flex;align-items:center;justify-content:center;padding:16px}
.dcsv-modal[hidden]{display:none}
.dcsv-dlg{background:#fff;border-radius:16px;padding:22px;width:100%;max-width:560px;max-height:90vh;overflow:auto;position:relative}
.dcsv-dlg h3{margin:0 0 6px;color:var(--n)}.dcsv-hint{color:var(--m);font-size:12.5px;margin:0 0 12px}
.dcsv-x{position:absolute;top:10px;left:12px;border:0;background:transparent;font-size:26px;line-height:1;cursor:pointer;color:var(--m)}
.dcsv-form{display:grid;grid-template-columns:1fr 1fr;gap:12px}.dcsv-form .wide{grid-column:1/-1}
.dcsv-row{display:grid;grid-template-columns:repeat(auto-fill,minmax(340px,1fr));gap:14px;overflow:visible;padding:6px 0 14px;margin:0}
.dcsv-card{flex:none;width:auto;min-width:0;display:grid;grid-template-columns:78px 1fr;align-items:stretch}
.dcsv-img{padding:16px 0 0;align-items:flex-start;justify-content:center}.dcsv-img img{max-width:58px;max-height:58px;height:auto}
.dcsv-body{padding:14px 14px 14px 16px}
@media(max-width:720px){
.dcsv-form{grid-template-columns:1fr}.dcsv-card{grid-template-columns:64px 1fr}.dcsv-row{display:grid;grid-template-columns:1fr;gap:12px;overflow:visible;padding:4px 0 8px;margin:0}.dcsv-card{flex:none;width:100%;min-width:0}.dcsv-card:hover{transform:none}.dcsv-top h2{font-size:17px}.dcsv-sec{margin-bottom:16px}.dcsv-dlg{padding:16px;border-radius:14px}.dcsv-topbtns{width:100%}.dcsv-topbtns>*,.dcsv-topbtns .dcsv-btn{width:100%}
.dcsv-table thead{display:none}.dcsv-table,.dcsv-table tbody,.dcsv-table tr,.dcsv-table td{display:block;width:100%}
.dcsv-table tr{border:1px solid var(--l);border-radius:12px;padding:6px 12px;margin-bottom:10px}
.dcsv-table td{border:0;display:flex;justify-content:space-between;gap:12px;padding:6px 0;text-align:left}
.dcsv-table td:before{content:attr(data-l);color:var(--m);font-weight:700;font-size:11.5px;flex-shrink:0}}
</style>
		<?php
	}
}
