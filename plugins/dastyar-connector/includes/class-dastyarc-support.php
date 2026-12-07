<?php
/**
 * DastyarC_Support — حباب چت / تماس پشتیبانی روی سایت فروشنده (v1.17.0)
 *
 *  - چت آنلاین فعال  → حباب گفتگو؛ مشتری‌های سایت با پشتیبان مرکز چت می‌کنند.
 *  - تلفنی فعال      → حباب تماس؛ با کلیک، تماس با شماره‌ی تعیین‌شده در مرکز.
 *  - هر دو فعال      → حباب گفتگو، و داخل پنجره‌ی گفتگو آیکن تماس تلفنی هم هست.
 *  - با پایان بسته‌ی چت، حباب گفتگو حذف می‌شود (هم از زمان انقضا در مرورگر، هم از رد پیام توسط مرکز).
 *
 * مرورگر مستقیماً با مرکز حرف نمی‌زند: پیام‌ها از طریق دو مسیر REST همین سایت (dastyarc/v1/support/*)
 * عبور می‌کنند و با API Key فروشنده به مرکز می‌رسند؛ پس کلید هرگز در مرورگر مشتری نیست.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class DastyarC_Support {

	const OPT = 'dastyarc_support_cfg';
	const TTL = 60;

	public function __construct() {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
		add_action( 'wp_footer', array( $this, 'render' ), 99 );
	}

	/* ------------------------------------------------------------ پیکربندی */

	/** آخرین پیکربندی شناخته‌شده از مرکز (حداکثر هر ۳ دقیقه یک‌بار تازه می‌شود؛ خطا ← همان نسخه قبلی) */
	public static function config( $force = false ) {
		if ( ! DastyarC_Client::configured() ) {
			return null;
		}
		$c = get_option( self::OPT );
		if ( ! $force && is_array( $c ) && isset( $c['ts'], $c['data'] ) && ( time() - (int) $c['ts'] ) < self::TTL ) {
			return $c['data'];
		}
		// نسخه‌ی قدیمی فقط تا ۱۵ دقیقه معتبر است؛ بعد از آن (اگر مرکز در دسترس نبود) حباب‌ها نمایش داده نمی‌شوند
		$stale = ( is_array( $c ) && isset( $c['ts'], $c['data'] ) && ( time() - (int) $c['ts'] ) < 900 ) ? $c['data'] : null;
		if ( ! $force && get_transient( 'dastyarc_support_retry' ) ) {
			return $stale; // بعد از خطا یک دقیقه صبر کن
		}
		$res = DastyarC_Client::support_config();
		if ( is_wp_error( $res ) || ! is_array( $res ) || ! isset( $res['chat'] ) ) {
			set_transient( 'dastyarc_support_retry', 1, 60 );
			update_option( self::OPT . '_err', is_wp_error( $res ) ? $res->get_error_message() : 'پاسخ نامعتبر از مرکز', false );
			return $stale;
		}
		delete_option( self::OPT . '_err' );
		update_option( self::OPT, array( 'ts' => time(), 'data' => $res ), false );
		return $res;
	}

	/** وضعیت نهایی فعال بودن (با اعمال زمان انقضا روی ساعت همین سرور) */
	public static function state() {
		$cfg = self::config();
		if ( ! is_array( $cfg ) ) {
			return array( 'chat' => false, 'phone' => '', 'chat_until' => 0, 'phone_until' => 0, 'online' => false );
		}
		$now   = time();
		$chat  = ! empty( $cfg['chat']['active'] ) && ( empty( $cfg['chat']['until'] ) || (int) $cfg['chat']['until'] > $now );
		$phone = ! empty( $cfg['phone']['active'] ) && ! empty( $cfg['phone']['number'] ) && ( empty( $cfg['phone']['until'] ) || (int) $cfg['phone']['until'] > $now );
		return array(
			'chat'        => $chat,
			'phone'       => $phone ? (string) $cfg['phone']['number'] : '',
			'chat_until'  => $chat ? (int) ( $cfg['chat']['until'] ?? 0 ) : 0,
			'phone_until' => $phone ? (int) ( $cfg['phone']['until'] ?? 0 ) : 0,
			'online'      => ! empty( $cfg['online'] ),
		);
	}

	/* ----------------------------------------------------------------- REST */

	public function routes() {
		foreach ( array( 'send', 'poll', 'typing', 'status' ) as $w ) {
			register_rest_route( 'dastyarc/v1', '/support/' . $w, array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'proxy_' . $w ),
				'permission_callback' => '__return_true',
			) );
		}
	}

	protected function who() {
		if ( is_user_logged_in() ) {
			$u = wp_get_current_user();
			return array( current_user_can( 'manage_woocommerce' ) ? 'admin' : 'customer', (string) $u->display_name );
		}
		return array( 'guest', 'مهمان' );
	}

	protected function visitor( $v ) {
		$v = (string) $v;
		return preg_match( '/^[A-Za-z0-9]{12,40}$/', $v ) ? $v : '';
	}

	protected function limit( $key, $max ) {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '0';
		$k  = 'dcs_' . md5( $key . $ip );
		$n  = (int) get_transient( $k );
		if ( $n >= $max ) {
			return false;
		}
		set_transient( $k, $n + 1, 60 );
		return true;
	}

	protected function handle_error( $res ) {
		if ( 'dastyar_chat_inactive' === $res->get_error_code() ) {
			delete_option( self::OPT ); // مرکز می‌گوید چت فعال نیست ← پیکربندی بلافاصله بازخوانی شود
			return new WP_REST_Response( array( 'ok' => false, 'active' => false ), 200 );
		}
		if ( 'dastyar_chat_rate' === $res->get_error_code() ) {
			return new WP_REST_Response( array( 'ok' => false, 'msg' => 'پیام‌ها زیاد است؛ کمی صبر کنید.' ), 200 );
		}
		return new WP_REST_Response( array( 'ok' => false, 'msg' => 'ارتباط با پشتیبانی برقرار نشد؛ دوباره تلاش کنید.' ), 200 );
	}

	public function proxy_send( WP_REST_Request $req ) {
		$st = self::state();
		if ( ! $st['chat'] ) {
			return new WP_REST_Response( array( 'ok' => false, 'active' => false ), 200 );
		}
		$b = (array) $req->get_json_params();
		$v = $this->visitor( $b['visitor'] ?? '' );
		$m = trim( wp_strip_all_tags( (string) ( $b['message'] ?? '' ) ) );
		$att = array();
		foreach ( array_slice( (array) ( $b['att'] ?? array() ), 0, 3 ) as $a ) { // v1.23.0 — پیوست عکس/ویدیو/ویس (base64)؛ اعتبارسنجی اصلی در مرکز
			if ( is_array( $a ) && ! empty( $a['data'] ) && is_string( $a['data'] ) && strlen( $a['data'] ) < 9000000 ) {
				$att[] = array( 'name' => sanitize_file_name( (string) ( $a['name'] ?? 'file' ) ), 'type' => sanitize_text_field( (string) ( $a['type'] ?? '' ) ), 'data' => $a['data'] );
			}
		}
		if ( '' === $v || ( '' === $m && ! $att ) || ! $this->limit( 'send', 25 ) ) {
			return new WP_REST_Response( array( 'ok' => false, 'msg' => 'پیام ارسال نشد.' ), 200 );
		}
		list( $role, $name ) = $this->who();
		$res = DastyarC_Client::chat( 'send', array(
			'visitor'    => $v,
			'message'    => mb_substr( $m, 0, 1000 ),
			'att'        => $att,
			'name'       => $name,
			'role'       => $role,
			'page_url'   => esc_url_raw( (string) ( $b['page_url'] ?? '' ) ),
			'page_title' => sanitize_text_field( (string) ( $b['page_title'] ?? '' ) ),
			'after'      => (int) ( $b['after'] ?? 0 ),
		) );
		return is_wp_error( $res ) ? $this->handle_error( $res ) : new WP_REST_Response( $res, 200 );
	}

	/** وضعیت تازه‌ی بسته‌ها — ویجت هر دقیقه می‌پرسد تا با غیرفعال‌شدن بسته، حباب بی‌رفرش حذف شود */
	public function proxy_status( WP_REST_Request $req ) {
		if ( ! $this->limit( 'status', 20 ) ) {
			return new WP_REST_Response( array( 'ok' => true, 'skip' => true ), 200 );
		}
		$st = self::state();
		return new WP_REST_Response( array( 'ok' => true, 'chat' => (bool) $st['chat'], 'phone' => '' !== $st['phone'] ), 200 );
	}

	public function proxy_typing( WP_REST_Request $req ) {
		$st = self::state();
		if ( ! $st['chat'] ) {
			return new WP_REST_Response( array( 'ok' => false, 'active' => false ), 200 );
		}
		$b = (array) $req->get_json_params();
		$v = $this->visitor( $b['visitor'] ?? '' );
		if ( '' === $v || ! $this->limit( 'typing', 30 ) ) {
			return new WP_REST_Response( array( 'ok' => true ), 200 );
		}
		$res = DastyarC_Client::chat( 'typing', array( 'visitor' => $v ) );
		return is_wp_error( $res ) ? new WP_REST_Response( array( 'ok' => true ), 200 ) : new WP_REST_Response( $res, 200 );
	}

	public function proxy_poll( WP_REST_Request $req ) {
		$st = self::state();
		if ( ! $st['chat'] ) {
			return new WP_REST_Response( array( 'ok' => false, 'active' => false ), 200 );
		}
		$b = (array) $req->get_json_params();
		$v = $this->visitor( $b['visitor'] ?? '' );
		if ( '' === $v || ! $this->limit( 'poll', 40 ) ) {
			return new WP_REST_Response( array( 'ok' => true, 'messages' => array() ), 200 );
		}
		$res = DastyarC_Client::chat( 'poll', array(
			'visitor'    => $v,
			'after'      => (int) ( $b['after'] ?? 0 ),
			'page_url'   => esc_url_raw( (string) ( $b['page_url'] ?? '' ) ),
			'page_title' => sanitize_text_field( (string) ( $b['page_title'] ?? '' ) ),
		) );
		return is_wp_error( $res ) ? $this->handle_error( $res ) : new WP_REST_Response( $res, 200 );
	}

	/* --------------------------------------------------------------- ویجت */

	/** CSS جایگاه یک حباب (دسکتاپ + موبایل) */
	protected static function bubble_css( $id, array $v ) {
		$s = 'right' === $v['side'] ? 'right' : 'left';
		return sprintf(
			'#%1$s{%2$s:%3$dpx;bottom:%4$dpx;--dx:%3$dpx;--dy:%4$dpx;--c:%7$s}@media(max-width:600px){#%1$s{%2$s:%5$dpx;bottom:calc(%6$dpx + env(safe-area-inset-bottom,0px));--dx:%5$dpx;--dy:%6$dpx}}',
			$id, $s, (int) $v['dx'], (int) $v['dy'], (int) $v['mdx'], (int) $v['mdy'], esc_attr( $v['color'] )
		);
	}

	public function render() {
		if ( is_admin() || is_customize_preview() || wp_doing_ajax() ) {
			return;
		}
		$st = self::state();
		if ( ! $st['chat'] && '' === $st['phone'] ) {
			return;
		}
		if ( ! DastyarC_Support_UI::visible_here() ) {
			return;
		}
		$ui  = DastyarC_Support_UI::get();
		$raw = self::config();
		$cfg = array(
			'rest'       => esc_url_raw( rest_url( 'dastyarc/v1/support/' ) ),
			'nonce'      => wp_create_nonce( 'wp_rest' ),
			'chat'       => (bool) $st['chat'],
			'phone'      => $st['phone'],
			'chatUntil'  => (int) $st['chat_until'],
			'phoneUntil' => (int) $st['phone_until'],
			'online'     => (bool) $st['online'],
			'serverNow'  => time(),
			'title'      => 'پشتیبانی آنلاین',
			'side'       => array( 'chat' => $ui['chat']['side'], 'phone' => $ui['phone']['side'] ),
			'icon'       => array(
				'chat'  => $ui['chat']['img'] ? '<img src="' . esc_url( $ui['chat']['img'] ) . '" alt="">' : DastyarC_Support_UI::svg( $ui['chat']['icon'], 'chat' ),
				'phone' => $ui['phone']['img'] ? '<img src="' . esc_url( $ui['phone']['img'] ) . '" alt="">' : DastyarC_Support_UI::svg( $ui['phone']['icon'], 'phone' ),
			),
			'sched'      => is_array( $raw ) && ! empty( $raw['sched'] ) && is_array( $raw['sched'] ) ? array(
				'on'   => ! empty( $raw['sched']['on'] ),
				'hide' => ! empty( $raw['sched']['hide'] ),
				'days' => (array) ( $raw['sched']['days'] ?? array() ),
				'msg'  => (string) ( $raw['sched']['msg'] ?? '' ),
			) : array( 'on' => false, 'hide' => false, 'days' => array(), 'msg' => '' ),
		);
		?>
<div id="dcs-root" dir="rtl" hidden></div>
<style>
@import url('https://cdn.jsdelivr.net/gh/rastikerdar/vazirmatn@v33.003/Vazirmatn-font-face.css');
#dcs-root,#dcs-root *{box-sizing:border-box;font-family:Vazirmatn,Tahoma,sans-serif}
#dcs-root{position:relative;z-index:2147483647;direction:rtl;font-size:14px;line-height:1.7;font-weight:400}
#dcs-root[hidden]{display:none}
#dcs-root button,#dcs-root textarea{font-family:Vazirmatn,Tahoma,sans-serif;font-size:inherit;line-height:inherit;margin:0;letter-spacing:normal;text-transform:none}
.dcs-wrap{position:fixed;z-index:2147483647;width:60px;height:60px;--c:#17a16d}
.dcs-fab{width:60px;height:60px;border-radius:50%;border:0;padding:0;cursor:pointer;color:#fff;background:var(--c);background:linear-gradient(145deg,color-mix(in srgb,var(--c) 72%,#fff),var(--c));box-shadow:0 10px 26px rgba(0,0,0,.28),inset 0 1px 0 rgba(255,255,255,.4);box-shadow:0 10px 26px color-mix(in srgb,var(--c) 50%,transparent),inset 0 1px 0 rgba(255,255,255,.4);display:flex;align-items:center;justify-content:center;position:relative;transition:transform .2s;-webkit-tap-highlight-color:transparent}
.dcs-fab:hover{transform:scale(1.06)}
.dcs-fab svg{width:28px;height:28px}.dcs-fab img{width:58%;height:58%;object-fit:contain;display:block}
.dcs-fab:after{content:"";position:absolute;inset:-4px;border-radius:50%;border:2px solid var(--c);opacity:0;animation:dcsPulse 2.8s ease-out infinite;pointer-events:none}
@media(prefers-reduced-motion:reduce){.dcs-fab:after{animation:none}.dcs-ty i{animation:none!important}}
@keyframes dcsPulse{0%{transform:scale(.9);opacity:.5}100%{transform:scale(1.35);opacity:0}}
.dcs-bd{position:absolute;top:-4px;right:-4px;background:#e5484d;color:#fff;border-radius:99px;min-width:21px;height:21px;padding:0 5px;font-size:11.5px;font-weight:700;display:none;align-items:center;justify-content:center;border:2px solid #fff;line-height:1;animation:dcsPop .35s ease}
@keyframes dcsPop{0%{transform:scale(.4)}70%{transform:scale(1.2)}100%{transform:scale(1)}}
.dcs-panel{position:absolute;bottom:74px;width:360px;max-width:calc(100vw - var(--dx,12px) - 12px);height:500px;max-height:calc(100vh - var(--dy,20px) - 90px);background:#fff;border-radius:18px;box-shadow:0 18px 50px rgba(0,0,0,.25);display:none;flex-direction:column;overflow:hidden;border:1px solid #e6e8ef;color:#2b2c3a}
.dcs-s-left .dcs-panel,.dcs-s-left .dcs-pop{left:0}.dcs-s-right .dcs-panel,.dcs-s-right .dcs-pop{right:0}
.dcs-panel.open{display:flex}
.dcs-h{background:var(--c);background:linear-gradient(145deg,color-mix(in srgb,var(--c) 78%,#fff),var(--c));color:#fff;padding:13px 14px;display:flex;align-items:center;gap:10px;flex-shrink:0}
.dcs-h .t{flex:1;min-width:0}.dcs-h b{display:block;font-size:1.04em}.dcs-h small{font-size:.84em;opacity:.92}
.dcs-h .dot{display:inline-block;width:8px;height:8px;border-radius:50%;background:#9ef0c9;margin-inline-end:5px}
.dcs-wrap.rest .dcs-h .dot{background:#ffd27a}
.dcs-ib{width:34px;height:34px;border-radius:50%;border:0;background:rgba(255,255,255,.22);color:#fff;display:flex;align-items:center;justify-content:center;cursor:pointer;padding:0}
.dcs-ib:hover{background:rgba(255,255,255,.34)}.dcs-ib svg{width:18px;height:18px}
.dcs-msgs{flex:1;overflow:auto;overscroll-behavior:contain;padding:14px;background:#f6f7fa;display:flex;flex-direction:column;gap:8px;-webkit-overflow-scrolling:touch}
.dcs-m{max-width:84%;padding:8px 12px;border-radius:14px;font-size:.97em;white-space:pre-wrap;word-break:break-word}
.dcs-m.a{align-self:flex-start;background:#fff;border:1px solid #e6e8ef;border-end-start-radius:4px;color:#2b2c3a}
.dcs-m.v{align-self:flex-end;background:var(--c);color:#fff;border-end-end-radius:4px}
.dcs-rest{background:#fff8e6;border:1px solid #f3dfa5;color:#6b4e00;border-radius:12px;padding:10px 12px;font-size:.92em;line-height:1.9}
.dcs-ty{align-self:flex-start;background:#fff;border:1px solid #e6e8ef;border-end-start-radius:4px;border-radius:14px;padding:10px 14px;display:flex;gap:4px;align-items:center}
.dcs-ty i{width:7px;height:7px;border-radius:50%;background:#9aa0b4;display:block;animation:dcsDot 1.2s infinite ease-in-out}
.dcs-ty i:nth-child(2){animation-delay:.18s}.dcs-ty i:nth-child(3){animation-delay:.36s}
@keyframes dcsDot{0%,60%,100%{transform:translateY(0);opacity:.45}30%{transform:translateY(-4px);opacity:1}}
.dcs-tyl{align-self:flex-start;font-size:.8em;color:#8a8d9d;margin-top:-4px;padding:0 4px}
.dcs-wait{align-self:flex-end;font-size:.8em;color:#8a8d9d;padding:0 4px;display:flex;align-items:center;gap:6px}
.dcs-wait:before{content:"";width:11px;height:11px;border:2px solid #c9ccd6;border-top-color:var(--c);border-radius:50%;animation:dcsSpin .9s linear infinite;flex-shrink:0}
@keyframes dcsSpin{to{transform:rotate(360deg)}}
.dcs-box{display:flex;gap:8px;padding:10px;border-top:1px solid #e6e8ef;background:#fff;flex-shrink:0}
.dcs-box textarea::-webkit-resizer{display:none}
.dcs-box textarea::-webkit-scrollbar{width:0;height:0;display:none}
.dcs-msgs::-webkit-scrollbar{width:6px}.dcs-msgs::-webkit-scrollbar-thumb{background:#d4d7e0;border-radius:6px}
.dcs-box textarea{flex:1;min-width:0;resize:none!important;overflow-y:hidden;scrollbar-width:none;line-height:1.6;max-height:110px;background-image:none!important;box-shadow:none;-webkit-appearance:none;appearance:none;height:42px;border:1px solid #e6e8ef;border-radius:12px;padding:9px 11px;font-size:.97em;color:#222;background:#fff;outline:0}
.dcs-box textarea:focus{border-color:var(--c)}
.dcs-box textarea:disabled{background:#f3f4f7;color:#8a8d9d}
.dcs-box button{background:var(--c);color:#fff;border:0;border-radius:12px;padding:0 16px;font-weight:700;cursor:pointer}
.dcs-box button:disabled{opacity:.45;cursor:not-allowed}
.dcs-box .dcs-ab{background:#eef0f4;color:#394057;width:42px;height:42px;padding:0;display:flex;align-items:center;justify-content:center;flex:none;border-radius:12px}
.dcs-box .dcs-ab svg{width:19px;height:19px}.dcs-box .dcs-ab.rec{background:#fdecec;color:#c0392b;animation:dcsRec 1.1s infinite}
@keyframes dcsRec{50%{opacity:.55}}
.dcs-att{display:flex;gap:6px;flex-wrap:wrap;padding:8px 10px 0;background:#fff;border-top:1px solid #e6e8ef;flex-shrink:0}
.dcs-att span{background:#eef0f4;border-radius:99px;padding:2px 10px;font-size:.8em;color:#394057;display:inline-flex;align-items:center;gap:6px;max-width:100%}
.dcs-att span b{cursor:pointer;color:#c0392b;font-weight:700}
.dcs-m .dat-i img{display:block;max-width:100%;max-height:200px;border-radius:10px;margin-top:4px}
.dcs-m video{display:block;width:100%;max-height:220px;border-radius:10px;margin-top:4px;background:#000}
.dcs-m audio{display:block;width:100%;max-width:240px;height:38px;margin-top:4px}
.dcs-callbar{padding:0 10px 10px;background:#fff;flex-shrink:0}
.dcs-call{text-decoration:none;box-sizing:border-box;width:100%;display:flex;align-items:center;justify-content:center;gap:8px;background:#fff;color:#1f5fff;border:1.5px solid #1f5fff;border-radius:12px;padding:9px 12px;font-weight:700;cursor:pointer}
.dcs-call:hover{background:#eef3ff}.dcs-call svg{width:17px;height:17px}
.dcs-pop{position:absolute;bottom:74px;background:#fff;border:1px solid #e6e8ef;border-radius:16px;box-shadow:0 14px 40px rgba(0,0,0,.22);padding:16px;width:260px;max-width:calc(100vw - var(--dx,12px) - 12px);text-align:center;display:none;color:#2b2c3a}
.dcs-pop.open{display:block}
.dcs-pop b{display:block;margin-bottom:4px;color:#242536}.dcs-pop p{margin:0 0 12px;font-size:.9em;color:#6b6f82;line-height:1.9}
.dcs-pop .go{text-decoration:none;display:flex;align-items:center;justify-content:center;gap:8px;width:100%;background:var(--c);color:#fff;border:0;border-radius:12px;padding:10px;font-weight:700;cursor:pointer}
.dcs-pop .go svg{width:16px;height:16px}
.dcs-pop .rest{background:#fff8e6;border:1px solid #f3dfa5;color:#6b4e00;border-radius:12px;padding:10px 12px;font-size:.9em;line-height:1.9;margin:0;text-align:right}
@media(max-width:600px){
 .dcs-panel{position:fixed;left:0!important;right:0!important;top:0;bottom:0;width:100%;max-width:none;height:100vh;max-height:none;border-radius:0;border:0}
 .dcs-h{padding-top:calc(13px + env(safe-area-inset-top,0px))}
 .dcs-box{padding-bottom:calc(10px + env(safe-area-inset-bottom,0px))}
 .dcs-callbar{padding-bottom:calc(10px + env(safe-area-inset-bottom,0px))}
 .dcs-wrap.open .dcs-fab{visibility:hidden}
 .dcs-box textarea{font-size:16px}
 .dcs-m{max-width:90%}
}
@supports(height:100dvh){@media(max-width:600px){.dcs-panel{height:100dvh}}}
html.dcs-lock,html.dcs-lock body{overflow:hidden!important}
<?php
		echo self::bubble_css( 'dcs-chat', $ui['chat'] ); // phpcs:ignore
		echo self::bubble_css( 'dcs-phone', $ui['phone'] ); // phpcs:ignore
		?>
</style>
<script>
(function(){
var C=<?php echo wp_json_encode( $cfg ); ?>;
var root=document.getElementById('dcs-root');if(!root)return;
if(root.parentNode!==document.body)document.body.appendChild(root);
var S=C.sched||{on:false,days:[]};
var skew=C.serverNow-Math.floor(Date.now()/1000);
function now(){return Math.floor(Date.now()/1000)+skew}
var IC={phone:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1 1 .4 1.9.7 2.8a2 2 0 0 1-.5 2.1L8.1 9.9a16 16 0 0 0 6 6l1.3-1.2a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.8.7a2 2 0 0 1 1.7 2z"/></svg>',
x:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>'};
var chat=C.chat,phone=C.phone;
IC.clip='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 11.5l-8.6 8.6a5 5 0 0 1-7-7l8.6-8.6a3.4 3.4 0 0 1 4.8 4.8L10 17.9a1.8 1.8 0 0 1-2.5-2.5L15 8"/></svg>';
IC.mic='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="3" width="6" height="11" rx="3"/><path d="M5 11a7 7 0 0 0 14 0M12 18v3"/></svg>';
IC.stop='<svg viewBox="0 0 24 24" fill="currentColor"><rect x="6" y="6" width="12" height="12" rx="2"/></svg>';
var files=[],attEl,fileIn,micBtn,mr=null,mst=null,mchunks=[];
var LIM={image:4194304,audio:4194304,video:5242880},TOT=5242880;
function store(k,v){try{if(v===undefined)return localStorage.getItem(k);localStorage.setItem(k,v)}catch(e){return window['_dcs'+k]=v===undefined?window['_dcs'+k]:v}}
var vid=store('dcs_v');if(!vid){vid='';var ch='abcdefghijklmnopqrstuvwxyz0123456789';for(var i=0;i<24;i++)vid+=ch[Math.floor(Math.random()*ch.length)];store('dcs_v',vid)}
var has=store('dcs_has')==='1',after=0,unread=0,openP=false,wrap,fab,panel,pop,msgs,bd,ta,sendBtn,restEl,callBar,sub,tyEl,tylEl,waitEl;
var agentTyping=false,lastAct=0,seen={},pend=[],awaiting=false,agentSeen=false,lastTy=0,isOpen=true,pollT=null,busy=false,lastRead=parseInt(store('dcs_read')||'0',10)||0,firstPoll=true;
function h(t,c,html){var e=document.createElement(t);if(c)e.className=c;if(html!=null)e.innerHTML=html;return e}
function api(w,d){d.visitor=vid;d.page_url=location.href;d.page_title=document.title;return fetch(C.rest+w,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-WP-Nonce':C.nonce},body:JSON.stringify(d)}).then(function(r){return r.json()})}

/* ساعت کاری — وقت رسمی ایران (UTC+3:30، بدون ساعت تابستانی) */
function openNow(){if(!S.on)return true;var d=new Date((now()+12600)*1000),dow=(d.getUTCDay()+1)%7,m=d.getUTCHours()*60+d.getUTCMinutes(),iv=S.days[dow]||[];for(var i=0;i<iv.length;i++){if(m>=iv[i][0]&&m<iv[i][1])return true}return false}

/* صدای اعلان */
var AC=null;function unlock(){try{if(!AC){var A=window.AudioContext||window.webkitAudioContext;if(A)AC=new A()}if(AC&&AC.state==='suspended')AC.resume()}catch(e){}}
function ding(){try{unlock();if(!AC)return;var t=AC.currentTime;[[880,0],[1318,.13]].forEach(function(p){var o=AC.createOscillator(),g=AC.createGain();o.type='sine';o.frequency.value=p[0];g.gain.setValueAtTime(0,t+p[1]);g.gain.linearRampToValueAtTime(.12,t+p[1]+.02);g.gain.exponentialRampToValueAtTime(.0001,t+p[1]+.28);o.connect(g);g.connect(AC.destination);o.start(t+p[1]);o.stop(t+p[1]+.3)})}catch(e){}}

function kill(){root.hidden=true;root.innerHTML='';clearTimeout(pollT);clearInterval(tick);clearInterval(expT);clearInterval(stT)}
function restMsg(){return S.msg||'همکاران پشتیبانی ما در حال حاضر آنلاین نیستند. لطفاً در ساعت کاری پیام دهید.'}

function build(){
 clearTimeout(pollT);root.innerHTML='';openP=false;document.documentElement.classList.remove('dcs-lock');isOpen=openNow();
 if(S.on&&!isOpen&&S.hide){root.hidden=true;return}
 root.hidden=false;
 if(chat)buildChat();else if(phone)buildPhone();
}

function buildChat(){
 wrap=h('div','dcs-wrap dcs-s-'+C.side.chat+(isOpen?'':' rest'));wrap.id='dcs-chat';
 fab=h('button','dcs-fab',C.icon.chat+'<span class="dcs-bd"></span>');fab.type='button';fab.setAttribute('aria-label','گفتگو با پشتیبان');bd=fab.querySelector('.dcs-bd');
 panel=h('div','dcs-panel');panel.setAttribute('role','dialog');
 var hd=h('div','dcs-h','<div class="t"><b>'+C.title+'</b><small class="sub"></small></div>');sub=hd.querySelector('.sub');
 var cl=h('button','dcs-ib',IC.x);cl.type='button';cl.setAttribute('aria-label','بستن');cl.onclick=function(){toggle(false)};hd.appendChild(cl);
 msgs=h('div','dcs-msgs');
 var bx=h('div','dcs-box','<button type="button" class="dcs-ab dcs-ab-f" aria-label="پیوست عکس یا ویدیو">'+IC.clip+'</button><button type="button" class="dcs-ab dcs-ab-m" aria-label="ضبط ویس">'+IC.mic+'</button><textarea rows="1" maxlength="1000"></textarea><button type="button" class="dcs-send">ارسال</button><input type="file" hidden accept="image/jpeg,image/png,image/webp,image/gif,video/mp4,video/webm,video/quicktime,audio/*" multiple>');
 ta=bx.querySelector('textarea');sendBtn=bx.querySelector('.dcs-send');fileIn=bx.querySelector('input[type=file]');micBtn=bx.querySelector('.dcs-ab-m');var fBtn=bx.querySelector('.dcs-ab-f');
 attEl=h('div','dcs-att');attEl.hidden=true;files=[];
 fBtn.onclick=function(){if(isOpen)fileIn.click()};fileIn.onchange=function(){addFiles(fileIn.files);fileIn.value=''};
 if(!(navigator.mediaDevices&&navigator.mediaDevices.getUserMedia&&window.MediaRecorder))micBtn.style.display='none';else micBtn.onclick=toggleRec;
 panel.appendChild(hd);panel.appendChild(msgs);panel.appendChild(attEl);panel.appendChild(bx);
 if(phone){callBar=h('div','dcs-callbar','<a class="dcs-call" href="tel:'+encodeURI(phone)+'">'+IC.phone+'تماس تلفنی با پشتیبان</a>');panel.appendChild(callBar)}
 wrap.appendChild(panel);wrap.appendChild(fab);root.appendChild(wrap);
 seen={};after=0;
 add('a','سلام 👋 چطور می‌توانیم کمکتان کنیم؟');
 applyRest();
 sendBtn.onclick=function(){send()};
 ta.onkeydown=function(e){if(e.key==='Enter'&&!e.shiftKey){e.preventDefault();send()}};
 ta.oninput=function(){ta.style.height='42px';var sh=ta.scrollHeight;ta.style.height=Math.min(110,Math.max(42,sh))+'px';ta.style.overflowY=sh>110?'auto':'hidden';var n=Date.now();if(has&&ta.value.trim()&&n-lastTy>2500){lastTy=n;api('typing',{}).then(function(r){if(r&&typeof r.typing==='boolean')showTyping(r.typing)}).catch(function(){})}};
 fab.onclick=function(){unlock();toggle(!openP)};
 firstPoll=true;if(has)poll();loop();
}

function applyRest(){
 if(!wrap)return;
 wrap.classList.toggle('rest',!isOpen);
 if(sub)sub.innerHTML='<i class="dot"></i>'+(isOpen?(C.online?'پشتیبان آنلاین است':'در اولین فرصت پاسخ می‌دهیم'):'خارج از ساعت پاسخگویی');
 if(restEl){restEl.remove();restEl=null}
 if(!isOpen){restEl=h('div','dcs-rest');restEl.textContent=restMsg();msgs.insertBefore(restEl,msgs.firstChild)}
 if(ta){ta.disabled=!isOpen;ta.placeholder=isOpen?'پیام خود را بنویسید…':'پشتیبان فعلاً آنلاین نیست'}
 if(sendBtn)sendBtn.disabled=!isOpen;
 if(panel)panel.querySelectorAll('.dcs-ab').forEach(function(b){b.disabled=!isOpen});
 if(callBar)callBar.style.display=isOpen?'':'none';
}

function buildPhone(){
 wrap=h('div','dcs-wrap dcs-s-'+C.side.phone+(isOpen?'':' rest'));wrap.id='dcs-phone';
 fab=h('button','dcs-fab',C.icon.phone);fab.type='button';fab.setAttribute('aria-label','تماس با پشتیبان');
 pop=h('div','dcs-pop');wrap.appendChild(pop);wrap.appendChild(fab);root.appendChild(wrap);
 fab.onclick=function(){unlock();renderPop();toggle(!openP)};
}
function renderPop(){
 isOpen=openNow();
 if(!isOpen){pop.innerHTML='<b>تماس تلفنی با پشتیبان</b><div class="rest"></div>';pop.querySelector('.rest').textContent=restMsg();return}
 pop.innerHTML='<b>تماس تلفنی با پشتیبان</b><p>برای گفتگوی تلفنی با پشتیبان، روی دکمه‌ی زیر بزنید.</p><a class="go" href="tel:'+encodeURI(phone)+'">'+IC.phone+'تماس بگیرید</a>';
}

function nodeEnd(){ // نشانگرهای تایپ و انتظار همیشه انتهای گفتگو
 if(tyEl&&tyEl.parentNode)msgs.appendChild(tyEl);
}
function attNode(a){var u=a.u,t=a.t,n;if(t==='image'){n=h('a','dat-i');n.href=u;n.target='_blank';n.rel='noopener';var im=h('img');im.src=u;im.loading='lazy';n.appendChild(im)}else if(t==='video'){n=h('video');n.controls=true;n.preload='metadata';n.setAttribute('playsinline','');n.src=u}else{n=h('audio');n.controls=true;n.preload='none';n.src=u}return n}
function add(from,text,id,atts){if(id){if(seen[id])return;seen[id]=1}var m=h('div','dcs-m '+from);if(text){var sp=h('span');sp.textContent=text;m.appendChild(sp)}(atts||[]).forEach(function(a){if(a&&a.u)m.appendChild(attNode(a))});msgs.appendChild(m);nodeEnd();msgs.scrollTop=msgs.scrollHeight;return m}
function fmt(b){return b>1048576?(b/1048576).toFixed(1)+'MB':Math.ceil(b/1024)+'KB'}
function ftype(f){var t=(f.type||'').split('/')[0];if(t==='image'||t==='video'||t==='audio')return t;var x=(f.name||'').toLowerCase();if(/\.(jpe?g|png|gif|webp)$/.test(x))return 'image';if(/\.(mp4|mov|m4v|webm)$/.test(x))return 'video';if(/\.(mp3|m4a|aac|ogg|wav|weba)$/.test(x))return 'audio';return ''}
function shrink(f){return new Promise(function(res){if(ftype(f)!=='image'||f.type==='image/gif'||f.size<500000){res(f);return}var u=URL.createObjectURL(f),im=new Image();im.onload=function(){try{var m=1600,w=im.width,hh=im.height,k=Math.min(1,m/Math.max(w,hh)),c=document.createElement('canvas');c.width=Math.round(w*k);c.height=Math.round(hh*k);c.getContext('2d').drawImage(im,0,0,c.width,c.height);c.toBlob(function(b){URL.revokeObjectURL(u);if(!b){res(f);return}var nm=(f.name||'photo').replace(/\.[^.]+$/,'')+'.jpg';try{res(new File([b],nm,{type:'image/jpeg'}))}catch(e){b.name=nm;res(b)}},'image/jpeg',.82)}catch(e){res(f)}};im.onerror=function(){URL.revokeObjectURL(u);res(f)};im.src=u})}
function renderAtt(){if(!attEl)return;attEl.innerHTML='';attEl.hidden=!files.length;files.forEach(function(f,i){var s=h('span');s.appendChild(document.createTextNode((f.name||'فایل').slice(0,24)+' ('+fmt(f.size)+') '));var x=h('b');x.textContent='×';x.onclick=function(){files.splice(i,1);renderAtt()};s.appendChild(x);attEl.appendChild(s)})}
function addFiles(list){var arr=Array.prototype.slice.call(list||[]);arr.reduce(function(p,f){return p.then(function(){var t=ftype(f);if(!t){add('a','فقط عکس، ویدیو و ویس قابل ارسال است.');return}if(files.length>=3){add('a','حداکثر ۳ پیوست در هر پیام.');return}return shrink(f).then(function(g){if(g.size>LIM[t]){add('a','حجم '+(t==='image'?'عکس':t==='video'?'ویدیو':'ویس')+' زیاد است (حداکثر '+fmt(LIM[t])+').');return}var tot=g.size;files.forEach(function(x){tot+=x.size});if(tot>TOT){add('a','مجموع حجم پیوست‌ها حداکثر '+fmt(TOT)+' است.');return}files.push(g);renderAtt()})})},Promise.resolve())}
function toggleRec(){
 if(mr&&mr.state==='recording'){mr.stop();return}
 navigator.mediaDevices.getUserMedia({audio:true}).then(function(s){mst=s;mchunks=[];var ty='',c=['audio/webm;codecs=opus','audio/webm','audio/mp4','audio/ogg;codecs=opus'];for(var i=0;i<c.length;i++){try{if(MediaRecorder.isTypeSupported(c[i])){ty=c[i];break}}catch(e){}}
  mr=ty?new MediaRecorder(s,{mimeType:ty}):new MediaRecorder(s);var t0=Date.now(),tm;
  mr.ondataavailable=function(e){if(e.data&&e.data.size)mchunks.push(e.data)};
  mr.onstop=function(){clearInterval(tm);mst.getTracks().forEach(function(x){x.stop()});micBtn.classList.remove('rec');micBtn.innerHTML=IC.mic;var mt=(mr.mimeType||ty||'audio/webm').split(';')[0],ex=mt.indexOf('mp4')>-1?'m4a':(mt.indexOf('ogg')>-1?'ogg':'webm'),b=new Blob(mchunks,{type:mt}),f;try{f=new File([b],'voice-'+Date.now()+'.'+ex,{type:mt})}catch(e){f=b;f.name='voice-'+Date.now()+'.'+ex}addFiles([f])};
  mr.start();micBtn.classList.add('rec');micBtn.innerHTML=IC.stop;tm=setInterval(function(){if(Date.now()-t0>120000&&mr.state==='recording')mr.stop()},1000)
 }).catch(function(){add('a','دسترسی به میکروفن داده نشد.')})
}
function b64(f){return new Promise(function(res,rej){var r=new FileReader();r.onload=function(){res({name:f.name||'file',type:f.type||'',data:r.result})};r.onerror=rej;r.readAsDataURL(f)})}
function dots(on){
 if(!msgs)return;
 if(on&&!tyEl){tyEl=h('div','dcs-ty','<i></i><i></i><i></i>');tyEl.setAttribute('aria-label','در حال انتظار برای پاسخ');msgs.appendChild(tyEl);msgs.scrollTop=msgs.scrollHeight}
 else if(!on&&tyEl){tyEl.remove();tyEl=null}
}
function showTyping(on){agentTyping=on;dots(agentTyping||awaiting)}
function setWait(on){dots(on||agentTyping)}
function fit(){ // موبایل: با باز شدن کیبورد، پنجره از دید خارج نشود
 if(!panel||!window.visualViewport)return;
 if(window.innerWidth>600){panel.style.height='';panel.style.top='';panel.style.bottom='';return}
 var vv=window.visualViewport;panel.style.height=vv.height+'px';panel.style.top=vv.offsetTop+'px';panel.style.bottom='auto';
}
function toggle(o){
 openP=o;
 if(wrap)wrap.classList.toggle('open',o);
 if(chat){
  panel.classList.toggle('open',o);
  if(o){unread=0;bd.style.display='none';lastRead=Math.max(lastRead,after);store('dcs_read',String(lastRead));fit();msgs.scrollTop=msgs.scrollHeight;if(isOpen&&window.innerWidth>600)ta.focus();poll()}
  else{if(panel){panel.style.height='';panel.style.top='';panel.style.bottom=''}}
  document.documentElement.classList.toggle('dcs-lock',o&&window.innerWidth<=600);
 }else if(pop){pop.classList.toggle('open',o)}
 loop();
}
/* بستن با کلیک بیرون از پنجره یا Escape */
document.addEventListener('pointerdown',function(e){if(openP&&wrap&&!wrap.contains(e.target))toggle(false)},true);
document.addEventListener('keydown',function(e){if(e.key==='Escape'&&openP)toggle(false)});
if(window.visualViewport){visualViewport.addEventListener('resize',function(){if(openP)fit()});visualViewport.addEventListener('scroll',function(){if(openP)fit()})}
window.addEventListener('resize',function(){if(openP)fit()});

function apply(r,fresh){
 if(r&&r.active===false){chat=false;if(phone)build();else kill();return}
 if(!r)return;
 if(typeof r.seen==='boolean')agentSeen=r.seen;
 var gotAgent=false,newCount=0;
 (r.messages||[]).forEach(function(m){
  if(m.id>after)after=m.id;
  if(m.t&&m.t>lastAct)lastAct=m.t;
  if(seen[m.id])return;
  if(m.from==='v'&&pend.length){pend.shift();seen[m.id]=1;return}
  add(m.from==='v'?'v':'a',m.body,m.id,m.att);
  if(m.from==='a'){gotAgent=true;if(m.id>lastRead)newCount++}
 });
 if(gotAgent){awaiting=false;setWait(false);
  if(!openP){unread+=newCount;if(unread){bd.textContent=unread>9?'9+':unread;bd.style.display='flex'}}
  else{lastRead=Math.max(lastRead,after);store('dcs_read',String(lastRead))}
  if(!fresh&&newCount)ding();
 }
 if(typeof r.typing==='boolean')showTyping(r.typing);
 dots(awaiting||agentTyping);
}
function poll(){if(busy||!has||!chat)return;busy=true;var f=firstPoll;api('poll',{after:after}).then(function(r){busy=false;firstPoll=false;apply(r,f)}).catch(function(){busy=false})}
function loop(){clearTimeout(pollT);if(!chat)return;var d=openP?2000:(awaiting?4000:((now()-lastAct)<600?10000:30000));if(document.hidden)d=Math.max(d,8000);pollT=setTimeout(function(){poll();loop()},d)}
function send(){
 if(!ta||!isOpen)return;var v=ta.value.trim();if(!v&&!files.length)return;unlock();ta.value='';ta.style.height='42px';ta.style.overflowY='hidden';
 var fs=files.slice();files=[];renderAtt();
 var loc=fs.map(function(f){return {u:URL.createObjectURL(f),t:ftype(f)}});
 lastAct=now();var el=add('v',v,null,loc);pend.push(el);awaiting=true;agentSeen=false;setWait(true);loop();
 function fail(msg){awaiting=false;setWait(false);pend=pend.filter(function(x){return x!==el});el.remove();add('a',msg)}
 Promise.all(fs.map(b64)).then(function(att){return api('send',{message:v,after:after,att:att})}).then(function(r){
  if(r&&r.ok===false&&r.active!==false){fail(r.msg||'پیام ارسال نشد.')}
  else{has=true;store('dcs_has','1');apply(r,true);if(r&&r.att_err)add('a',r.att_err)}
 }).catch(function(){fail('ارسال نشد؛ دوباره تلاش کنید (احتمالاً حجم فایل زیاد است).')});
}
/* تغییر وضعیت ساعت کاری و انقضای بسته بدون نیاز به رفرش */
var tick=setInterval(function(){var o=openNow();if(o!==isOpen){if(S.hide&&!o){build()}else{isOpen=o;if(chat&&msgs)applyRest();else if(pop&&openP)renderPop();if(wrap)wrap.classList.toggle('rest',!o);if(root.hidden)build()}}else if(root.hidden&&(!S.hide||o))build()},30000);
var stT=setInterval(function(){if(!chat&&!phone)return;api('status',{}).then(function(r){if(!r||r.skip||r.ok===false)return;var c=false;if(chat&&!r.chat){chat=false;c=true}if(phone&&!r.phone){phone='';c=true}if(c){if(chat||phone)build();else kill()}}).catch(function(){})},60000);
var expT=setInterval(function(){var n=now(),c=false;
 if(chat&&C.chatUntil&&n>C.chatUntil){chat=false;c=true}
 if(phone&&C.phoneUntil&&n>C.phoneUntil){phone='';c=true}
 if(c){if(chat||phone)build();else kill()}},20000);
build();
})();
</script>
		<?php
	}
}
