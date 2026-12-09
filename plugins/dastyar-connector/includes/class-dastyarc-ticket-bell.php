<?php
/**
 * DastyarC_Ticket_Bell (v1.21.0) — نشانگر «نامه + حباب اعلان» تیکت‌ها در نوار بالای سایت فروشنده،
 * کنار «دستیار فعال»؛ همراه با اعلان صوتی هنگام پاسخ جدید مرکز و صدای تأیید پس از ثبت تیکت.
 * شمارش از مرکز گرفته می‌شود (کش کوتاه) و فقط با پولینگ سبک admin-ajax به‌روز می‌شود تا بارگذاری صفحه کند نشود.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class DastyarC_Ticket_Bell {

	const CACHE = 'dastyarc_tk_unread_cache';
	const BEEP  = 'dastyarc_tk_beep';

	public function __construct() {
		add_action( 'admin_bar_menu', array( $this, 'admin_bar' ), 89 );
		add_action( 'wp_ajax_dastyarc_tk_poll', array( $this, 'ajax_poll' ) );
		add_action( 'admin_head', array( $this, 'css' ) );
		add_action( 'wp_head', array( $this, 'css' ) );
		add_action( 'admin_footer', array( $this, 'js' ), 99 );
		add_action( 'wp_footer', array( $this, 'js' ), 99 );
	}

	protected static function can() {
		return current_user_can( 'manage_woocommerce' ) && DastyarC_Client::configured();
	}

	/** آخرین شمارش کش‌شده (بدون تماس با مرکز) */
	public static function cached_count() {
		$c = get_transient( self::CACHE );
		return is_array( $c ) ? (int) ( $c['count'] ?? 0 ) : 0;
	}

	/** پس از ثبت تیکت موفق، صدای تأیید در اولین poll پخش می‌شود */
	public static function flag_beep() {
		set_transient( self::BEEP . '_' . get_current_user_id(), 1, 300 );
		delete_transient( self::CACHE );
	}

	public function admin_bar( $bar ) {
		if ( ! is_object( $bar ) || ! method_exists( $bar, 'add_node' ) || ! self::can() ) {
			return;
		}
		$n = self::cached_count();
		$bar->add_node( array(
			'id'     => 'dastyarc-tk',
			'parent' => 'top-secondary',
			'title'  => '<span class="dtkc-env" aria-hidden="true"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M19.7055 6.29452C18.2618 4.99044 15.8298 4.5 12 4.5C8.1702 4.5 5.73816 4.99044 4.29452 6.29452M19.7055 6.29452C21.0003 7.46413 21.5 9.28823 21.5 12C21.5 17.7353 19.2647 19.5 12 19.5C4.73529 19.5 2.5 17.7353 2.5 12C2.5 9.28823 2.99972 7.46413 4.29452 6.29452M19.7055 6.29452L13.4142 12.5858C12.6331 13.3668 11.3668 13.3668 10.5858 12.5858L4.29452 6.29452" stroke="#2cce98" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg><span class="dtkc-bub" data-dtk-badge' . ( $n ? '' : ' style="display:none"' ) . '>' . (int) $n . '</span></span><span class="screen-reader-text">تیکت‌های پشتیبانی</span>',
			'href'   => DastyarC_Admin::hub_url( 'ticket' ),
			'meta'   => array( 'title' => 'تیکت و پشتیبانی دستیار' ),
		) );
	}

	public function ajax_poll() {
		if ( ! self::can() ) {
			wp_send_json_error();
		}
		$cache = get_transient( self::CACHE );
		if ( ! is_array( $cache ) ) {
			$res = DastyarC_Client::tickets_unread();
			if ( is_wp_error( $res ) ) {
				wp_send_json_success( array( 'count' => self::cached_count(), 'beep' => false, 'sound' => false, 'last' => null ) );
			}
			$cache = array(
				'count' => (int) ( $res['count'] ?? 0 ),
				'last'  => isset( $res['last'] ) ? $res['last'] : null,
				'sound' => ! empty( $res['sound'] ),
			);
			set_transient( self::CACHE, $cache, 20 );
		}
		$beep = false;
		$key  = self::BEEP . '_' . get_current_user_id();
		if ( get_transient( $key ) ) {
			delete_transient( $key );
			$beep = true;
		}
		wp_send_json_success( array(
			'count' => (int) $cache['count'],
			'last'  => $cache['last'],
			'sound' => ! empty( $cache['sound'] ),
			'beep'  => $beep,
			'url'   => DastyarC_Admin::hub_url( 'ticket' ),
		) );
	}

	public function css() {
		if ( ! self::can() ) {
			return;
		}
		echo '<style>'
			. '#wpadminbar .dtkc-env{position:relative;display:inline-flex;align-items:center;height:32px;padding:0 4px}'
			. '#wpadminbar #wp-admin-bar-dastyarc-tk>.ab-item{display:inline-flex !important;align-items:center;padding:0 10px !important}#wpadminbar .dtkc-env svg{display:block;width:22px;height:22px;fill:none}'
			. '#wpadminbar #wp-admin-bar-dastyarc-tk:hover .dtkc-env svg{opacity:.8}'
			. '#wpadminbar .dtkc-bub{position:absolute;top:2px;inset-inline-end:-4px;min-width:16px;height:16px;border-radius:99px;background:#d93030;color:#fff;font-size:10px;line-height:16px;text-align:center;font-weight:700;padding:0 4px;box-sizing:border-box}'
			. '#wpadminbar .dtkc-bub.dtkc-ring{animation:dtkcRing .9s ease-out 3}'
			. '@keyframes dtkcRing{0%,100%{transform:scale(1)}30%{transform:scale(1.35)}60%{transform:scale(.95)}}'
			. '.dcx2-nav .b[data-dtk-badge]{background:#d93030;color:#fff}'
			. '.dtkc-toast{position:fixed;z-index:999999;bottom:22px;inset-inline-start:22px;max-width:340px;background:#242536;color:#fff;border-radius:12px;padding:12px 16px;box-shadow:0 12px 32px rgba(0,0,0,.28);font:13px/1.8 Vazirmatn,Tahoma,sans-serif;direction:rtl;border-inline-start:4px solid #2fce96}'
			. '.dtkc-toast a{color:#8fe8c4;font-weight:700;margin-inline-start:6px}'
			. '.dtkc-pill{display:inline-block;color:#fff;border-radius:99px;padding:1px 9px;font-size:10.5px;font-weight:700;line-height:1.7}'
			. '</style>';
	}

	public function js() {
		static $done = false;
		if ( $done || ! self::can() || ! is_admin_bar_showing() ) {
			return;
		}
		$done = true;
		?>
<script>
(function(){
	var last=null,ac=null,busy=false,AJ=<?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
	function beep(){try{ac=ac||new (window.AudioContext||window.webkitAudioContext)();if(ac.state==='suspended'){ac.resume()}
		[[880,0],[1175,.16]].forEach(function(n){var o=ac.createOscillator(),g=ac.createGain();o.type='sine';o.frequency.value=n[0];o.connect(g);g.connect(ac.destination);
		var t=ac.currentTime+n[1];g.gain.setValueAtTime(.0001,t);g.gain.exponentialRampToValueAtTime(.12,t+.02);g.gain.exponentialRampToValueAtTime(.0001,t+.28);o.start(t);o.stop(t+.3)})}catch(e){}}
	document.addEventListener('click',function(){try{ac=ac||new (window.AudioContext||window.webkitAudioContext)()}catch(e){}},{once:true});
	function fa(n){return String(n).replace(/\d/g,function(d){return '۰۱۲۳۴۵۶۷۸۹'[d]})}
	function toast(msg,url){var t=document.createElement('div');t.className='dtkc-toast';var s=document.createElement('span');s.textContent=msg;t.appendChild(s);
		if(url){var a=document.createElement('a');a.href=url;a.textContent='مشاهده';t.appendChild(a)}document.body.appendChild(t);setTimeout(function(){t.remove()},9000)}
	function poll(){
		if(busy||document.hidden){return}busy=true;
		var f=new URLSearchParams();f.append('action','dastyarc_tk_poll');
		fetch(AJ,{method:'POST',credentials:'same-origin',body:f}).then(function(r){return r.json()}).then(function(r){
			busy=false;if(!r||!r.success){return}var d=r.data,n=parseInt(d.count,10)||0;
			document.querySelectorAll('[data-dtk-badge]').forEach(function(el){el.textContent=fa(n);el.style.display=n>0?'':'none'});
			var up=(last!==null&&n>last);
			if((up||d.beep)&&d.sound){beep()}
			if(up){toast('پاسخ جدید پشتیبانی دستیار'+(d.last&&d.last.subject?': '+d.last.subject:''),d.url);var b=document.querySelector('#wpadminbar .dtkc-bub');if(b){b.classList.remove('dtkc-ring');void b.offsetWidth;b.classList.add('dtkc-ring')}}
			last=n;
		}).catch(function(){busy=false});
	}
	poll();setInterval(poll,30000);
})();
</script>
		<?php
	}
}
