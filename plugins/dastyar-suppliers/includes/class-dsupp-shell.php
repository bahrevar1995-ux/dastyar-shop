<?php
/**
 * DSupp_Shell — پوستهٔ تمام‌صفحهٔ پنل تامین‌کننده (v3.5.0)
 *
 * دقیقاً همان زبان بصری و ساختار پنل فروشنده («ریل سبز جنگلی»): سربرگ با دکمهٔ دارک‌مود و کارت کاربر،
 * سایدبار گروه‌بندی‌شده با نشانگر فعال گرادیانی، نوار پایین اپلیکیشنی در موبایل و «منو کامل» به‌صورت شیت.
 * استایل و آیکن‌ها مستقیماً از پنل فروشنده (Dastyar_Panel_Front) گرفته می‌شوند تا یک‌دست بمانند؛
 * محتوای درونی (کارت‌ها، جدول‌ها، فرم‌ها) با یک لایهٔ سازگاری به همان توکن‌ها و دارک‌مود وصل است.
 * اگر هستهٔ دستیار (پنل فروشنده) در دسترس نباشد، پنل به نمای قدیمی برمی‌گردد.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class DSupp_Shell {

	public static function available() {
		return class_exists( 'Dastyar_Panel' ) && class_exists( 'Dastyar_Panel_Front' ) && method_exists( 'Dastyar_Panel_Front', 'icon' );
	}

	protected static function icon( $n ) {
		return Dastyar_Panel_Front::icon( $n );
	}

	protected static function front() {
		return Dastyar_Panel::instance()->front;
	}

	/** آیکن هر تب */
	protected static function tab_icon( $k ) {
		$m = array( 'dash' => 'dash', 'products' => 'package', 'orders' => 'orders', 'rma' => 'rma', 'finance' => 'wallet', 'sender' => 'package', 'notices' => 'suggest', 'tickets' => 'tickets' );
		return isset( $m[ $k ] ) ? $m[ $k ] : 'dash';
	}

	/** شمارندهٔ خوانده‌نشدهٔ اعلان/تیکت برای نشان کنار منو */
	protected static function badge_n( $k, $tid ) {
		if ( 'notices' === $k ) { return DSupp_Inbox::unread_notices( $tid ); }
		if ( 'tickets' === $k ) { return DSupp_Inbox::unread_tickets( $tid ); }
		if ( 'orders' === $k ) { $st = DSupp_Orders::stats( $tid ); return (int) $st['active']; } // v3.11.4 — سفارش‌های در حال انجام
		return 0;
	}

	/** گروه‌بندی منو: گروه ← کلیدهای تب */
	protected static function groups() {
		return array(
			DSupp_Texts::t( 'nav_g1' ) => array( 'dash', 'notices', 'tickets' ),
			DSupp_Texts::t( 'nav_g2' ) => array( 'products', 'orders', 'rma' ),
			DSupp_Texts::t( 'nav_g3' ) => array( 'finance' ),
		);
	}

	protected static function tab_url( $k ) {
		return esc_url( add_query_arg( 'dsupp_tab', $k, remove_query_arg( array( 'dsupp_msg', 'dsupp_edit', 'dsupp_view' ) ) ) );
	}

	/**
	 * @param int    $tid     تامین‌کننده
	 * @param string $tab     تب جاری
	 * @param array  $tabs    کلید ⇒ برچسب (تب‌های مجاز)
	 * @param string $msgs    HTML پیام‌ها (render_msgs)
	 * @param string $content HTML محتوای تب
	 */
	public static function render( $tid, $tab, array $tabs, $msgs, $content ) {
		$front = self::front();
		$name  = DSupp::term_name( $tid );

		// دارک‌مود پیش از رنگ‌آمیزی (همان کلید پنل فروشنده تا ترجیح کاربر مشترک باشد)
		echo '<script>(function(){try{if("dark"===localStorage.getItem("dastyar-vp-theme")){document.documentElement.classList.add("dvp-dark-mode");}}catch(e){}try{var h=document.documentElement,m=document.createElement("meta");m.name="color-scheme";document.head.appendChild(m);var f=function(){m.content=h.classList.contains("dvp-dark-mode")?"dark":"only light"};f();new MutationObserver(f).observe(h,{attributes:true,attributeFilter:["class"]});}catch(e){}})();</script>';
		echo '<div class="dsp-app" dir="rtl"><div class="dvp-wrap dvp-rail dvp-fullbleed" dir="rtl">';

		// سربرگ
		echo '<div class="dvp-head"><div class="dvp-head-t">';
		echo '<h1>' . esc_html( DSupp_Texts::t( 'panel_title' ) ) . '</h1>' . ( '' !== DSupp_Texts::t( 'panel_sub' ) ? '<p>' . esc_html( DSupp_Texts::t( 'panel_sub' ) ) . '</p>' : '' );
		echo '</div><div class="dvp-head-tools">';
		printf( '<button type="button" class="dvp-ubtn" onclick="dvpToggleUser(event)" aria-label="حساب کاربری" aria-haspopup="true">%s</button>', self::icon( 'user' ) );
		echo '<div class="dvp-tools-in">';
		$now = time();
		$off = (int) ( function_exists( 'wp_timezone' ) ? wp_timezone()->getOffset( new DateTime( '@' . $now ) ) : 0 );
		echo '<div class="dsp-clk" id="dsp-clk" data-t="' . (int) $now . '" data-o="' . $off . '" title="تاریخ و ساعت دقیق (به وقت ایران)"><span class="dsp-clk-ic">' . self::icon( 'clock' ) . '</span><span class="dsp-clk-b"><b class="dsp-clk-t">' . esc_html( DSupp::jdate( 'H:i', $now ) ) . '</b><small class="dsp-clk-d">' . esc_html( DSupp::jdate( 'l j F Y', $now ) ) . '</small></span></div>';
		echo '<script>(function(){var c=document.getElementById("dsp-clk");if(!c)return;var t0=parseInt(c.dataset.t,10)*1000,o=parseInt(c.dataset.o,10)*1000,p=Date.now(),T=c.querySelector(".dsp-clk-t"),D=c.querySelector(".dsp-clk-d");var ft,fd;try{ft=new Intl.DateTimeFormat("fa-IR-u-nu-arabext",{timeZone:"UTC",hour:"2-digit",minute:"2-digit",second:"2-digit",hour12:false});fd=new Intl.DateTimeFormat("fa-IR-u-ca-persian-nu-arabext",{timeZone:"UTC",weekday:"long",day:"numeric",month:"long",year:"numeric"});}catch(e){return}function k(){var n=new Date(t0+o+(Date.now()-p));T.textContent=ft.format(n);D.textContent=fd.format(n)}k();setInterval(k,1000)})();</script>';
		printf(
			'<button type="button" class="dvp-darkbtn" onclick="dvpToggleDark()" title="حالت تاریک / روشن" aria-label="حالت تاریک / روشن"><span class="dvp-dark-ic-l">%s</span><span class="dvp-dark-ic-d">%s</span><span class="dvp-dark-lbl">حالت تاریک / روشن</span></button>',
			self::icon( 'moon' ),
			self::icon( 'sun' )
		);
		echo '<div class="dvp-userbox"><span class="dvp-avatar dvp-avatar-ph">' . self::icon( 'shop' ) . '</span>';
		echo '<details class="dsp-um"><summary class="dvp-uname">سلام <strong>' . esc_html( $name ) . '</strong> <span aria-hidden="true">▾</span></summary><div class="dsp-um-m"><a href="' . self::tab_url( 'sender' ) . '">اطلاعات آدرس</a></div></details></div>';
		echo '</div></div></div>';

		echo '<div class="dvp-shell">';

		// ناوبری
		echo '<div class="dvp-nav-scrim" id="dvp-nav-scrim" onclick="dvpToggleMenu(false)"></div>';
		echo '<nav class="dvp-nav" id="dvp-nav">';
		printf( '<button type="button" class="dvp-nav-sheet-close" onclick="dvpToggleMenu(false)" aria-label="بستن منو">%s</button>', self::icon( 'x-circle' ) );
		echo '<div class="dvp-brand"><span class="dvp-brand-ic">' . self::icon( 'package' ) . '</span><span class="dvp-brand-t">' . esc_html( DSupp_Texts::t( 'nav_brand' ) ) . '</span></div>';
		foreach ( self::groups() as $g => $keys ) {
			$keys = array_values( array_filter( $keys, function ( $k ) use ( $tabs ) { return isset( $tabs[ $k ] ); } ) );
			if ( ! $keys ) { continue; }
			printf( '<p class="dvp-navgroup">%s</p>', esc_html( $g ) );
			foreach ( $keys as $k ) {
				$bn = self::badge_n( $k, $tid );
				printf( '<a class="dvp-nav-link%s" href="%s"><span class="dvp-nic">%s</span>%s%s</a>', $k === $tab ? ' dvp-on' : '', self::tab_url( $k ), self::icon( self::tab_icon( $k ) ), esc_html( $tabs[ $k ] ), $bn ? '<em class="dsp-nb">' . (int) $bn . '</em>' : '' ); // phpcs:ignore
			}
		}
		printf( '<a class="dvp-nav-link dvp-home" href="%s"><span class="dvp-nic">%s</span>%s</a>', esc_url( home_url( '/' ) ), self::icon( 'home' ), esc_html( DSupp_Texts::t( 'nav_home' ) ) );
		echo '<form method="post" class="dsp-logout"><input type="hidden" name="dsupp_action" value="logout"><button type="submit" class="dvp-nav-link dvp-logout"><span class="dvp-nic">' . self::icon( 'logout' ) . '</span>' . esc_html( DSupp_Texts::t( 'nav_logout' ) ) . '</button></form>';
		echo '<div class="dvp-navfoot">پنل تامین‌کننده · نسخه ' . esc_html( DSUPP_VERSION ) . '</div>';
		echo '</nav>';

		// نوار پایین موبایل: ۳ تب اصلی + منو کامل
		echo '<nav class="dvp-mnav">';
		$n = 0;
		foreach ( array( 'dash', 'products', 'orders', 'rma', 'finance' ) as $k ) {
			if ( ! isset( $tabs[ $k ] ) || $n >= 3 ) { continue; }
			$n++;
			$mb = self::badge_n( $k, $tid );
			printf( '<a class="dvp-mnav-link%s" href="%s"><span class="dvp-nic">%s</span><span>%s%s</span></a>', $k === $tab ? ' dvp-on' : '', self::tab_url( $k ), self::icon( self::tab_icon( $k ) ), esc_html( $tabs[ $k ] ), $mb ? ' <em class="dsp-nb">' . (int) $mb . '</em>' : '' ); // phpcs:ignore
		}
		printf( '<button type="button" class="dvp-mnav-link" onclick="dvpToggleMenu()" aria-haspopup="true"><span class="dvp-nic">%s</span><span>منو کامل</span></button>', self::icon( 'more' ) );
		echo '</nav>';

		// محتوا
		echo '<main class="dvp-content"><div class="dsup">';
		echo $msgs; // phpcs:ignore WordPress.Security.EscapeOutput -- خروجی render_msgs (از قبل escape شده)
		echo $content; // phpcs:ignore WordPress.Security.EscapeOutput -- خروجی رندرهای داخلی پنل
		echo '</div></main>';

		echo '</div></div></div>';

		$front->js_once();
		echo $front->css_html(); // phpcs:ignore WordPress.Security.EscapeOutput -- CSS ثابت پنل فروشنده
		echo self::css(); // phpcs:ignore WordPress.Security.EscapeOutput
	}

	/** پوشش تمام‌صفحه + لایهٔ سازگاری محتوای قدیمی پنل تامین‌کننده با توکن‌ها و دارک‌مود پنل فروشنده */
	protected static function css() {
		return <<<'CSS'
<style id="dsp-css">
.dsp-um{position:relative}.dsp-um summary{cursor:pointer;list-style:none}.dsp-um summary::-webkit-details-marker{display:none}
.dsp-um-m{position:absolute;top:100%;inset-inline-start:0;z-index:20;min-width:160px;margin-top:6px;background:var(--dvp-card,#fff);border:1px solid rgba(128,128,150,.25);border-radius:10px;box-shadow:0 6px 20px rgba(0,0,0,.12);padding:6px}
.dsp-um-m a{display:block;padding:8px 12px;border-radius:8px;color:inherit;text-decoration:none;font-size:13px}.dsp-um-m a:hover{background:rgba(128,128,150,.12)}
.dsp-app{position:fixed;inset:0;z-index:2147483000;overflow-y:auto;overflow-x:hidden;background:var(--dvp-bg,#f6f7fa);-webkit-overflow-scrolling:touch}
html.dvp-dark-mode .dsp-app{background:#0f1218}
/* جلوگیری از «تاریک‌سازی خودکار» مرورگر/گوشی (که پس‌زمینه سفید و متن کمرنگ می‌سازد) */
html:has(.dsp-app){color-scheme:only light}
.dsp-app,.dsp-app *{color-scheme:only light}
.dsp-app{color:#2b2c3a}
html.dvp-dark-mode:has(.dsp-app){color-scheme:dark}
html.dvp-dark-mode .dsp-app,html.dvp-dark-mode .dsp-app *{color-scheme:dark}
html.dvp-dark-mode .dsp-app{color:#e7e9ee}
body:has(.dsp-app){overflow:hidden}
.dsp-clk{display:inline-flex;align-items:center;gap:8px;height:38px;padding:0 4px;color:var(--dvp-navy);white-space:nowrap;cursor:default}
.dsp-clk-ic{display:inline-flex;width:18px;height:18px;color:var(--dvp-muted)}.dsp-clk-ic svg{width:18px;height:18px}
.dsp-clk-b{display:flex;flex-direction:column;line-height:1.3;align-items:flex-start}
.dsp-clk-t{font-size:14px;font-weight:800;font-variant-numeric:tabular-nums;color:var(--dvp-navy)}
.dsp-clk-d{font-size:10.5px;font-weight:600;color:var(--dvp-muted)}
@media(max-width:700px){.dsp-clk{height:34px;gap:5px}.dsp-clk-d,.dsp-clk-ic{display:none}.dsp-clk-t{font-size:13px}}
.dsp-app .dvp-wrap{min-height:100%;--dvp-muted:#5a6175}
html.dvp-dark-mode .dsp-app .dvp-wrap{--dvp-muted:#aab1c4;--dvp-text:#e7e9ee;--dvp-navy:#f1f3f8;--dvp-line:#2b3240;--dvp-bg:#0f1218}
.dsp-app .dvp-nav-link{color:#394057}
html.dvp-dark-mode .dsp-app .dvp-nav,html.dvp-dark-mode .dsp-app .dvp-userbox,html.dvp-dark-mode .dsp-app .dvp-card{background:#1b212b;border-color:#2b3240}
html.dvp-dark-mode .dsp-app .dvp-nav-link{color:#c9cedb}html.dvp-dark-mode .dsp-app .dvp-nav-link:hover,html.dvp-dark-mode .dsp-app .dvp-nav-link.on,html.dvp-dark-mode .dsp-app .dvp-nav-link.active{background:#232a35;color:#fff}
html.dvp-dark-mode .dsp-app .dvp-head-t h1,html.dvp-dark-mode .dsp-app .dvp-uname,html.dvp-dark-mode .dsp-app .dvp-card h3,html.dvp-dark-mode .dsp-app .dvp-card h4{color:#f1f3f8}
html.dvp-dark-mode .dsp-app .dvp-empty{background:#161a22;border-color:#2b3240}
html.dvp-dark-mode .dsp-app .dvp-btn-ghost{background:#232a35;border-color:#2f3846;color:#e7e9ee}
/* تیکت (پورتال هسته) */
.dtk-top{margin:0 0 14px;text-align:left;direction:ltr}.dtk-top .dvp-btn{direction:rtl}
.dtk-empty{text-align:center;padding:26px 12px 18px}.dtk-empty h4{margin:8px 0 6px;font-size:16px}.dtk-empty p{margin:0 auto 16px;max-width:420px;color:var(--dvp-muted);font-size:13px;line-height:1.9}
.dtk-dlg{border:0;border-radius:14px;padding:0;width:min(560px,calc(100vw - 24px));max-height:calc(100vh - 24px);overflow:auto;box-shadow:0 20px 60px rgba(0,0,0,.3);direction:rtl;background:#fff;color:var(--dvp-text)}
.dtk-dlg::backdrop{background:rgba(15,23,42,.55)}
.dtk-dlg form{padding:6px 18px 18px}
.dtk-dlg-h{display:flex;align-items:center;justify-content:space-between;padding:14px 18px;border-bottom:1px solid var(--dvp-line);margin-bottom:12px}.dtk-dlg-h h3{margin:0;font-size:16px;color:var(--dvp-navy)}
.dtk-x{background:none;border:0;font-size:26px;line-height:1;cursor:pointer;color:var(--dvp-muted);padding:0 4px}
.dtk-dlg input[type=text],.dtk-dlg textarea,.dtk-dlg select{width:100%;box-sizing:border-box;border:1px solid var(--dvp-line);border-radius:10px;padding:9px 12px;font:inherit;background:#fff;color:var(--dvp-text)}
.dtk-dlg p{margin:0 0 12px}
.dtk-dlg-f{display:flex;gap:10px;justify-content:flex-end}
.dtk-sel{display:flex;gap:12px;flex-wrap:wrap;margin:0 0 12px}.dtk-sel label{flex:1;min-width:150px;font-size:12px;font-weight:700;display:block}.dtk-sel select{margin-top:5px}
html.dvp-dark-mode .dtk-dlg{background:#1b212b;color:#e7e9ee}
html.dvp-dark-mode .dtk-dlg input[type=text],html.dvp-dark-mode .dtk-dlg textarea,html.dvp-dark-mode .dtk-dlg select{background:#12161d;border-color:#323b4b;color:#f1f3f8}
@media(max-width:700px){.dsp-tkw{display:flex;flex-wrap:wrap;align-items:center;gap:0 10px}.dsp-tkw>.dtp{display:contents}.dsp-tkw>*,.dsp-tkw>.dtp>*{flex:0 0 100%;min-width:0}.dsp-tkw>.dsp-ph{flex:1 1 0;margin:0 0 12px}.dsp-tkw>.dsp-ph h2{font-size:16px;white-space:nowrap}.dsp-tkw .dtk-top{flex:0 0 auto;margin:0 0 12px}.dsp-tkw .dtk-top .dvp-btn{width:auto!important;white-space:nowrap;padding:8px 14px;font-size:12.5px}}
@media(max-width:600px){.dtk-top .dvp-btn{width:100%}.dtk-dlg{width:calc(100vw - 16px)}.dtk-dlg-f{flex-direction:column-reverse}.dtk-dlg-f .dvp-btn{width:100%}}
.dsp-logout{margin:2px 0 0;display:block}
.dsp-logout button.dvp-nav-link{width:100%;background:transparent;border:0;cursor:pointer;font-family:inherit;text-align:start}
.dvp-content .dsup{max-width:none;margin:0;color:var(--dvp-text);font-family:inherit}
/* کارت‌ها */
.dvp-content .dsup-card{background:#fff;border:1px solid var(--dvp-line);border-radius:16px;box-shadow:0 8px 24px -12px rgba(31,34,51,.14);padding:18px 20px;margin:0 0 16px}
.dvp-content .dsup-card h2{margin:0 0 14px;color:var(--dvp-navy);font-size:15.5px;font-weight:800}
.dvp-content .dsup-muted{color:var(--dvp-muted)}
.dsp-nb{font-style:normal;margin-inline-start:auto;background:#e5484d;color:#fff;border-radius:999px;font-size:10.5px;font-weight:700;min-width:18px;height:18px;display:inline-flex;align-items:center;justify-content:center;padding:0 5px}
.dsi-n{border:1px solid var(--dvp-border,#eceef4);border-radius:12px;padding:12px 14px;margin:0 0 10px}.dsi-n.new{border-color:#17a16d}
.dsi-nh,.dsi-mh{display:flex;align-items:center;gap:8px;justify-content:space-between;margin-bottom:6px}.dsi-nh b{flex:1}
.dsi-dot{width:8px;height:8px;border-radius:50%;background:#e5484d;display:inline-block}
.dsi-m{border:1px solid var(--dvp-border,#eceef4);border-radius:12px;padding:10px 14px;margin:0 0 10px}.dsi-m.c{background:rgba(23,161,109,.08)}
.dsi-m p,.dsi-nb p{margin:4px 0}
.dvp-content .dsup textarea,.dvp-content .dsup input[type=text]{width:100%}
/* آمار — مثل کارت‌های KPI پنل فروشنده */
.dvp-content .dsup-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin-bottom:16px}
.dvp-content .dsup-stat{background:#fff;border:1px solid var(--dvp-line);border-radius:16px;box-shadow:0 8px 24px -12px rgba(31,34,51,.14);padding:15px 16px;position:relative;overflow:hidden;min-width:0;display:flex;flex-direction:column;gap:3px;text-decoration:none}
.dvp-content .dsup-stat::after{content:'';position:absolute;inset-inline-end:0;top:0;width:4px;height:100%;background:var(--dvp-accent,#17a16d)}
.dvp-content .dsup-stat .dvp-stat-ic{width:32px;height:32px;border-radius:9px;display:inline-flex;align-items:center;justify-content:center;margin-bottom:2px}
.dvp-content .dsup-stat .t{font-size:11.5px;color:var(--dvp-muted);font-weight:700}
.dvp-content .dsup-stat .v{font-size:19px;font-weight:800;color:var(--dvp-navy);margin-top:0}
/* جدول */
.dvp-content .dsup table{width:100%;border-collapse:collapse;font-size:12.5px;color:var(--dvp-text)}
.dvp-content .dsup th{background:#fafcfc;color:var(--dvp-muted);font-size:11px;font-weight:800;padding:9px 10px;text-align:right}
.dvp-content .dsup td{padding:10px;border-bottom:1px solid #f0f1f5}
.dvp-content .dsup tr:nth-child(even) td{background:transparent}
/* فرم */
.dvp-content .dsup input[type=text],.dvp-content .dsup input[type=password],.dvp-content .dsup input[type=number],.dvp-content .dsup input[type=tel],.dvp-content .dsup select,.dvp-content .dsup textarea{width:100%;padding:10px 13px;border:1px solid var(--dvp-line);border-radius:10px;background:#fff;color:var(--dvp-text);font-family:inherit;font-size:13px;margin-bottom:10px}
.dvp-content .dsup input:focus,.dvp-content .dsup textarea:focus,.dvp-content .dsup select:focus{border-color:var(--dvp-green);outline:0;box-shadow:0 0 0 3px rgba(23,161,109,.12)}
.dvp-content .dsup label{color:var(--dvp-navy);font-weight:700;font-size:12.5px}
/* دکمه‌ها */
.dvp-content .dsup-btn{background:linear-gradient(135deg,var(--dvp-g1,#17a16d),var(--dvp-g2,#2fce96));color:#fff!important;border:0;border-radius:11px;font-weight:800;padding:9px 20px;text-decoration:none;display:inline-block}
.dvp-content .dsup-btn:hover{background:linear-gradient(135deg,var(--dvp-green-dark,#12875c),var(--dvp-g1,#17a16d))}
.dvp-content .dsup-btn.gray{background:var(--dvp-bg);color:var(--dvp-navy)!important;border:1px solid var(--dvp-line);padding:6px 14px}
.dvp-content .dsup-btn.red{background:#fdecec;color:#c0392b!important;border:1px solid #f3c9c9;padding:6px 14px}
.dvp-content .dsup-badge{border-radius:99px;font-weight:800}
.dvp-content .dsup-addr{background:var(--dvp-bg);border-color:var(--dvp-line)}
/* پیام‌ها مثل اعلان‌های پنل فروشنده */
.dvp-content .dsup-msg{border-radius:10px;padding:11px 15px;margin:0 0 14px;font-size:13px;font-weight:700;border:1px solid}
.dvp-content .dsup-msg.ok{background:#ecf9f2;border-color:#c6e9d8;color:#0f5132}
.dvp-content .dsup-msg.err{background:#fdf0f0;border-color:#f0c8c8;color:#a52828}
/* نمودار */
.dvp-content .dsup-card>svg{display:block;width:100%;height:auto;max-height:240px}
/* هدر کارت‌ها */
.dvp-content .dsup-card h2 .more{float:left;font-size:12px;font-weight:800}

/* تراز فرم رهگیری */
.dvp-content .dsup .dsup-trk input[type=text],.dvp-content .dsup .dsup-trk select{height:42px;margin:0;padding:0 12px;box-sizing:border-box;line-height:40px}
.dvp-content .dsup .dsup-trk .dsup-btn{height:42px;padding:0 20px;box-sizing:border-box;line-height:42px}
.dvp-content .dsup .dsup-muted,.dvp-content .dsup-stat .t{color:#566074}
html.dvp-dark-mode .dvp-content .dsup .dsup-muted,html.dvp-dark-mode .dvp-content .dsup-stat .t{color:#aab1c4}
html.dvp-dark-mode .dvp-content .dsup label,html.dvp-dark-mode .dvp-content .dsup-card h2,html.dvp-dark-mode .dvp-content .dsup-stat .v{color:#f1f3f8}
html.dvp-dark-mode .dvp-content .dsup .dsup-trk input[type=text],html.dvp-dark-mode .dvp-content .dsup .dsup-trk select{background:#12161d;border-color:#323b4b;color:#f1f3f8}
/* دارک‌مود */
html.dvp-dark-mode .dvp-content .dsup-card,html.dvp-dark-mode .dvp-content .dsup-stat{background:#1b212b;border-color:#262c38;box-shadow:none}
html.dvp-dark-mode .dvp-content .dsup th{background:#181e28}
html.dvp-dark-mode .dvp-content .dsup td{border-color:#262c38}
html.dvp-dark-mode .dvp-content .dsup input[type=text],html.dvp-dark-mode .dvp-content .dsup input[type=password],html.dvp-dark-mode .dvp-content .dsup input[type=number],html.dvp-dark-mode .dvp-content .dsup input[type=tel],html.dvp-dark-mode .dvp-content .dsup select,html.dvp-dark-mode .dvp-content .dsup textarea{background:#161a22;border-color:#262c38;color:#e7e9ee}
html.dvp-dark-mode .dvp-content .dsup-btn.gray{background:#232a35;border-color:#2f3846;color:#e7e9ee!important}
html.dvp-dark-mode .dvp-content .dsup-btn.red{background:#2a1b1d;border-color:#4a2a2d;color:#f5a3a3!important}
html.dvp-dark-mode .dvp-content .dsup-msg.ok{background:#15281f;border-color:#1f4733;color:#8ef0c4}
html.dvp-dark-mode .dvp-content .dsup-msg.err{background:#2a1b1d;border-color:#4a2a2d;color:#f5a3a3}
html.dvp-dark-mode .dvp-content .dsup-addr{background:#161a22;border-color:#262c38}
html.dvp-dark-mode .dvp-content .dsup [style*="background:#f3f0ff"]{background:#1f1b33!important;border-color:#3a3162!important;color:#c9c0ff!important}
html.dvp-dark-mode .dvp-content .dsup .dsup-badge{filter:brightness(.92)}
@media(max-width:960px){
 .dsp-app .dvp-rail.dvp-fullbleed .dvp-content,.dsp-app .dvp-wrap .dvp-content{padding:4px 14px 28px!important;box-sizing:border-box;max-width:100%;min-width:0}
 .dsp-app .dvp-wrap .dvp-head{padding-inline:14px}
 .dsp-app .dvp-content .dsup-card{padding:14px 14px;border-radius:14px}
 .dsp-app .dvp-content .dsup-heros{gap:10px}
 .dvp-content .dsup-grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:8px}
 .dvp-content .dsup-stat{padding:11px 12px}.dvp-content .dsup-stat .v{font-size:14px}
 .dvp-content .dsup-row>div{min-width:100%}
 .dvp-content .dsup table{display:block;overflow-x:auto;white-space:nowrap}
 .dsp-app .dvp-wrap{padding-bottom:92px}
}
/* ===== v3.19.0 — تثبیت رنگ و خوانایی روی همهٔ نمایشگرها (مانیتور خانگی، موبایل، لپ‌تاپ) ===== */
/* لایت: متن‌های کم‌رنگ پررنگ‌تر (کنتراست ≥ ۴٫۵)، حاشیه‌ها دیده‌شدنی‌تر، وزن فونت کمی بیشتر برای صفحه‌های کم‌تراکم */
.dsp-app{font-weight:500;-webkit-font-smoothing:antialiased;-moz-osx-font-smoothing:grayscale;text-rendering:optimizeLegibility;-webkit-text-size-adjust:100%;text-size-adjust:100%;-webkit-print-color-adjust:exact;print-color-adjust:exact}
.dsp-app .dvp-wrap{--dvp-muted:#4b5266;--dvp-line:#d2d7e2}
.dvp-content .dsup .dsup-muted,.dvp-content .dsup-stat .t,.dvp-content .dsup-empty,.dvp-content .dsup .muted,.dsp-pn small{color:#4b5266}
.dvp-content .dsup input::placeholder,.dvp-content .dsup textarea::placeholder{color:#6b7285;opacity:1}
.dvp-content .dsup th{color:#2b2c3a}
/* نمودارهای SVG (قبلاً رنگ ثابت و کم‌رنگ داشتند و در دارک‌مود دیده نمی‌شدند) */
.dsup svg text{fill:#4b5266}
.dsup svg text[fill="#242536"]{fill:#242536}
.dsup svg line[stroke="#e8ebf1"]{stroke:#d2d7e2}
/* دارک: کارت‌ها/وضعیت‌های بدون استایل تاریک + نمودار */
html.dvp-dark-mode .dsp-app{font-weight:500}
html.dvp-dark-mode .dsp-app .dvp-wrap{--dvp-muted:#b4bbcd}
html.dvp-dark-mode .dvp-content .dsup .dsup-muted,html.dvp-dark-mode .dvp-content .dsup-stat .t,html.dvp-dark-mode .dvp-content .dsup-empty,html.dvp-dark-mode .dvp-content .dsup .muted,html.dvp-dark-mode .dsp-pn small{color:#b4bbcd}
html.dvp-dark-mode .dvp-content .dsup th{color:#d5d9e4}
html.dvp-dark-mode .dsup input::placeholder,html.dvp-dark-mode .dsup textarea::placeholder{color:#8f97ab}
html.dvp-dark-mode .dsup svg text{fill:#b4bbcd}
html.dvp-dark-mode .dsup svg text[fill="#242536"]{fill:#e7e9ee}
html.dvp-dark-mode .dsup svg line[stroke="#e8ebf1"]{stroke:#2b3240}
html.dvp-dark-mode .dsup svg rect[fill="#e8ebf1"]{fill:#2b3240}
html.dvp-dark-mode .dsup svg circle.dsup-pt{fill:#1b212b}
html.dvp-dark-mode .dsup-badge.rv-submitted,html.dvp-dark-mode .dsp-note{background:#3a2f12;color:#f3d57a}
html.dvp-dark-mode .dsup-badge.rv-changes{background:#3b2a14;color:#ffc58a}
html.dvp-dark-mode .dsup-badge.rv-published,html.dvp-dark-mode .dsp-st.in,html.dvp-dark-mode .dsp-lbl{background:#14301f;color:#8ef0c4}
html.dvp-dark-mode .dsup-badge.rv-rejected,html.dvp-dark-mode .dsp-note.rv-rejected,html.dvp-dark-mode .dsp-st.out{background:#2a1b1d;color:#f5a3a3}
html.dvp-dark-mode .dvp-content .dsup-msg.ok{background:#15281f;border-color:#1f4733;color:#8ef0c4}
html.dvp-dark-mode .dvp-content .dsup-msg.err{background:#2a1b1d;border-color:#4a2a2d;color:#f5a3a3}
html.dvp-dark-mode .dsi-m,html.dvp-dark-mode .dsi-n{border-color:#2b3240}
/* ویندوز «تم کنتراست بالا»/forced-colors: رنگ‌ها را مرورگر تعیین می‌کند؛ حاشیهٔ کارت‌ها حفظ شود */
@media(forced-colors:active){.dsup-card,.dsup-stat,.dsup-badge{border:1px solid CanvasText}}
</style>
CSS;
	}
}
