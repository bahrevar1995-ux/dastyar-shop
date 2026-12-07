<?php
/**
 * Dastyar_Support_Tickets — تب «تیکت‌ها» در کنسول تمام‌صفحهٔ «دستیار پشتیبان» (v1.26.0)
 *
 * نقش «دستیار پشتیبان» فقط به صفحهٔ چت دسترسی داشت؛ حالا همان صفحه دو تب دارد: «گفتگوهای زنده» و «تیکت‌ها».
 * تیکت‌ها بدون نیاز به دسترسی ویرایش نوشته‌ها (edit_others_posts) و از مسیر ajax اختصاصی خوانده/پاسخ داده می‌شوند؛
 * دسترسی: نقش دستیار پشتیبان یا مدیر فروشگاه.
 * ناشناس‌ماندن پشتیبان: فروشنده همه‌جا فقط عنوان «پشتیبان دستیار شاپ» را می‌بیند؛ نام کاربری فقط در همین کنسول داخلی دیده می‌شود.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Dastyar_Support_Tickets {

	const LABEL = 'پشتیبان دستیار شاپ';

	public static function boot() {
		add_action( 'wp_ajax_dastyar_stk', array( __CLASS__, 'ajax' ) );
	}

	public static function can() {
		return is_user_logged_in() && ( Dastyar_Support::has_role() || Dastyar_Support::is_admin_user() );
	}

	public static function tab() {
		return 'tickets' === sanitize_key( (string) ( $_GET['tab'] ?? '' ) ) && self::can() ? 'tickets' : 'chat'; // phpcs:ignore
	}

	/** دکمه‌های دو تب (داخل نوار بالای هر دو صفحه) */
	public static function tabs_html( $active ) {
		if ( ! self::can() ) {
			return '';
		}
		$n   = (int) Dastyar_Tickets::unread_staff();
		$u1  = admin_url( 'admin.php?page=' . Dastyar_Support::PAGE );
		$u2  = admin_url( 'admin.php?page=' . Dastyar_Support::PAGE . '&tab=tickets' );
		$out = '<nav class="dst-tabs"><a class="' . ( 'chat' === $active ? 'on' : '' ) . '" href="' . esc_url( $u1 ) . '">💬 گفتگوهای زنده</a>';
		$out .= '<a class="' . ( 'tickets' === $active ? 'on' : '' ) . '" href="' . esc_url( $u2 ) . '">🎫 تیکت‌ها <b class="dst-bd" id="dstBd"' . ( $n ? '' : ' style="display:none"' ) . '>' . (int) $n . '</b></a>';
		// v1.32.0 — تب‌های افزونه‌ای (مثلاً «گزارشات پشتیبانی»)
		foreach ( (array) apply_filters( 'dastyar_support_tabs', array() ) as $t ) {
			if ( empty( $t['id'] ) || empty( $t['url'] ) ) { continue; }
			$out .= '<a class="' . ( (string) $t['id'] === (string) $active ? 'on' : '' ) . '" href="' . esc_url( $t['url'] ) . '">' . esc_html( (string) ( $t['label'] ?? $t['id'] ) ) . '</a>';
		}
		$out .= '</nav>';
		return $out;
	}

	public static function tabs_css() {
		return '.dst-tabs{display:flex;gap:6px}.dst-tabs a{display:inline-flex;align-items:center;gap:6px;padding:9px 16px;border-radius:12px;border:1px solid #e6e8ef;background:#fff;color:#4b4e62;text-decoration:none;font-weight:800;font-size:13px}.dst-tabs a.on{background:#17a16d;border-color:#17a16d;color:#fff}.dst-bd{background:#e5484d;color:#fff;border-radius:99px;min-width:19px;height:19px;padding:0 6px;font-size:11px;display:inline-flex;align-items:center;justify-content:center}';
	}

	/* ------------------------------ ajax ------------------------------ */

	public static function ajax() {
		check_ajax_referer( 'dastyar_stk', 'n' );
		if ( ! self::can() ) {
			wp_send_json_error( 'forbidden', 403 );
		}
		$op = sanitize_key( wp_unslash( $_POST['op'] ?? '' ) );
		if ( 'list' === $op ) {
			wp_send_json_success( self::op_list() );
		}
		$id = (int) ( $_POST['id'] ?? 0 );
		$t  = $id ? get_post( $id ) : null;
		if ( ! $t || Dastyar_Tickets::POST_TYPE !== $t->post_type ) {
			wp_send_json_error( 'not_found', 404 );
		}
		if ( 'thread' === $op ) {
			Dastyar_Tickets::mark_read_staff( $id );
			wp_send_json_success( self::op_thread( $t ) );
		}
		if ( 'reply' === $op ) {
			$msg = sanitize_textarea_field( wp_unslash( $_POST['message'] ?? '' ) );
			$st  = sanitize_key( wp_unslash( $_POST['status'] ?? '' ) );
			list( $files, $ferr ) = Dastyar_Attach::from_request();
			if ( '' === trim( $msg ) && ! $files ) {
				wp_send_json_error( $ferr ?: 'متن پاسخ خالی است.' );
			}
			if ( '' === trim( $msg ) ) { $msg = '(پیوست)'; }
			Dastyar_Attach::$pending = $files;
			$okr = Dastyar::instance()->tickets->staff_reply( $id, get_current_user_id(), $msg, $st );
			Dastyar_Attach::$pending = array();
			if ( ! $okr ) {
				wp_send_json_error( 'ثبت پاسخ ناموفق بود.' );
			}
			wp_send_json_success( self::op_thread( $t ) );
		}
		wp_send_json_error( 'bad_op' );
	}

	protected static function vendor_label( $uid ) {
		$u    = get_userdata( (int) $uid );
		$shop = (string) get_user_meta( (int) $uid, '_dastyar_shop_name', true );
		return $shop ?: ( $u ? $u->display_name : '—' );
	}

	protected static function status_of( $id ) {
		$s = wp_get_object_terms( $id, Dastyar_Tickets::TAX, array( 'fields' => 'slugs' ) );
		return $s ? $s[0] : 'open';
	}

	protected static function op_list() {
		$meta = array();
		$flt  = sanitize_key( wp_unslash( $_POST['flt'] ?? '' ) );
		$args = array(
			'post_type'      => Dastyar_Tickets::POST_TYPE,
			'post_status'    => 'publish',
			'posts_per_page' => 80,
			'orderby'        => 'modified',
			'order'          => 'DESC',
		);
		if ( in_array( $flt, array( 'open', 'answered', 'closed' ), true ) ) {
			$args['tax_query'] = array( array( 'taxonomy' => Dastyar_Tickets::TAX, 'field' => 'slug', 'terms' => $flt ) ); // phpcs:ignore
		} elseif ( 'unread' === $flt ) {
			$args['meta_query'] = array( array( 'key' => Dastyar_Tickets::M_US, 'value' => '1' ) ); // phpcs:ignore
		}
		$q = trim( sanitize_text_field( wp_unslash( $_POST['q'] ?? '' ) ) );
		if ( '' !== $q ) {
			$args['s'] = $q;
		}
		$out = array();
		foreach ( get_posts( $args ) as $t ) {
			$pkg   = (string) get_post_meta( $t->ID, Dastyar_Rooms::M_PKG, true );
			$svc   = $pkg ? Dastyar_Services::get( $pkg ) : null;
			$prio  = (string) get_post_meta( $t->ID, Dastyar_Tickets::M_PRIO, true );
			$out[] = array(
				'id' => (int) $t->ID, 'subject' => $t->post_title, 'vendor' => self::vendor_label( $t->post_author ),
				'dept' => Dastyar_Tickets::dept_name( (string) get_post_meta( $t->ID, Dastyar_Tickets::M_DEPT, true ) ),
				'prio' => Dastyar_Tickets::prio_label( $prio ), 'prio_color' => Dastyar_Tickets::prio_color( $prio ),
				'status' => self::status_of( $t->ID ), 'unread' => (int) get_post_meta( $t->ID, Dastyar_Tickets::M_US, true ),
				'pkg' => $svc ? $svc['label'] : '', 'date' => Dastyar_Jalali::format( 'Y/m/d H:i', (string) $t->post_modified ),
			);
		}
		return array( 'items' => $out, 'unread' => (int) Dastyar_Tickets::unread_staff() );
	}

	protected static function op_thread( $t ) {
		$msgs = array();
		if ( 'staff' !== get_post_meta( $t->ID, '_dtk_origin', true ) ) {
			$msgs[] = array( 'who' => 'v', 'name' => self::vendor_label( $t->post_author ), 'text' => '(پیوست)' === trim( $t->post_content ) ? '' : $t->post_content, 'att' => Dastyar_Attach::of_ticket( $t->ID ), 'date' => Dastyar_Jalali::format( 'Y/m/d H:i', (string) $t->post_date ) );
		}
		foreach ( (array) get_comments( array( 'post_id' => $t->ID, 'status' => 'approve', 'order' => 'ASC' ) ) as $c ) {
			$staff  = (int) $c->user_id !== (int) $t->post_author;
			$msgs[] = array(
				'who' => $staff ? 'a' : 'v',
				'name' => $staff ? ( (string) $c->comment_author ?: 'پشتیبان' ) : self::vendor_label( $t->post_author ), // نام واقعی پشتیبان فقط داخل همین کنسول
				'text' => '(پیوست)' === trim( $c->comment_content ) ? '' : $c->comment_content, 'att' => Dastyar_Attach::of_comment( $c->comment_ID ), 'date' => Dastyar_Jalali::format( 'Y/m/d H:i', (string) $c->comment_date ),
			);
		}
		$pkg = (string) get_post_meta( $t->ID, Dastyar_Rooms::M_PKG, true );
		$svc = $pkg ? Dastyar_Services::get( $pkg ) : null;
		$kind = (string) get_post_meta( $t->ID, Dastyar_Rooms::M_KIND, true );
		return array(
			'id' => (int) $t->ID, 'subject' => $t->post_title, 'vendor' => self::vendor_label( $t->post_author ),
			'site' => (string) Dastyar::instance()->vendors->site_url( (int) $t->post_author ),
			'dept' => Dastyar_Tickets::dept_name( (string) get_post_meta( $t->ID, Dastyar_Tickets::M_DEPT, true ) ),
			'pkg' => $svc ? $svc['label'] : '', 'kind' => Dastyar_Rooms::kinds()[ $kind ][0] ?? '',
			'status' => self::status_of( $t->ID ), 'msgs' => $msgs,
		);
	}

	/* ------------------------------ صفحه ------------------------------ */

	public static function render() {
		if ( ! self::can() ) {
			wp_die( 'دسترسی غیرمجاز' );
		}
		$nonce  = wp_create_nonce( 'dastyar_stk' );
		$locked = Dastyar_Support::has_role() && ! Dastyar_Support::is_admin_user();
		$cu     = wp_get_current_user();
		echo Dastyar_Attach::css() . Dastyar_Attach::script(); // phpcs:ignore WordPress.Security.EscapeOutput
		?>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/gh/rastikerdar/vazirmatn@v33.003/Vazirmatn-font-face.css">
<style>
#dst{--g:#17a16d;--gd:#12875c;--l:#e6e8ef;--m:#8a8d9d;--n:#242536;font-family:Vazirmatn,Tahoma,sans-serif;direction:rtl;margin:14px 14px 0 0}
#dst *{box-sizing:border-box}
<?php echo self::tabs_css(); // phpcs:ignore ?>
#dst .bar{margin:0 0 10px;display:flex;align-items:center;gap:12px;flex-wrap:wrap}#dst .bar .me{margin-inline-start:auto;font-size:13px;color:#4b4e62;display:flex;align-items:center;gap:10px}
#dst .bar .me a{color:#a52828;text-decoration:none;font-weight:800;border:1px solid #f0b9b9;border-radius:9px;padding:6px 12px;background:#fff}
#dst .shell{display:grid;grid-template-columns:360px 1fr;background:#fff;border:1px solid var(--l);border-radius:16px;overflow:hidden;height:calc(100vh - 120px);min-height:520px}
#dst .side{border-inline-end:1px solid var(--l);display:flex;flex-direction:column;min-height:0;background:#fafbfc}
#dst .flt{display:flex;gap:6px;padding:12px}#dst .flt select,#dst .flt input{border:1px solid var(--l);border-radius:9px;padding:7px 9px;font-family:inherit;font-size:12.5px;min-width:0}#dst .flt input{flex:1}
#dst .list{overflow:auto;flex:1;padding:0 8px 10px}
#dst .it{display:block;width:100%;text-align:right;background:#fff;border:1px solid var(--l);border-radius:12px;padding:9px 11px;margin-bottom:6px;cursor:pointer;font-family:inherit}
#dst .it:hover{border-color:var(--g)}#dst .it.on{border-color:var(--g);box-shadow:0 0 0 2px rgba(23,161,109,.18)}#dst .it.un{background:#f1fbf6}
#dst .r1{display:flex;justify-content:space-between;gap:8px;font-size:13px;font-weight:800;color:var(--n)}
#dst .r2{font-size:11.5px;color:var(--g);margin-top:2px}#dst .r3{font-size:11.5px;color:var(--m);margin-top:3px;display:flex;gap:6px;flex-wrap:wrap;align-items:center}
#dst .pl{color:#fff;border-radius:99px;padding:0 8px;font-size:10.5px;font-weight:700}#dst .pk{background:#6d5fd6;color:#fff;border-radius:99px;padding:0 8px;font-size:10.5px}
#dst .main{display:flex;flex-direction:column;min-height:0}
#dst .empty{margin:auto;color:var(--m);text-align:center;font-size:14px;line-height:2;padding:20px}
#dst .top{padding:12px 18px;border-bottom:1px solid var(--l);font-size:12.5px;line-height:1.9;color:#4b4e62}#dst .top .who{font-size:15px;font-weight:800;color:var(--n)}
#dst .msgs{flex:1;overflow:auto;padding:18px;display:flex;flex-direction:column;gap:8px;background:#f6f7fa}
#dst .m{max-width:74%;padding:9px 13px;border-radius:14px;font-size:13.5px;line-height:1.9;white-space:pre-wrap;word-break:break-word}
#dst .m.v{align-self:flex-start;background:#fff;border:1px solid var(--l)}#dst .m.a{align-self:flex-end;background:var(--g);color:#fff}
#dst .m small{display:block;font-size:10.5px;opacity:.7;margin-top:2px}
#dst .box{display:flex;flex-direction:column;gap:8px;padding:12px 14px;border-top:1px solid var(--l);background:#fff}
#dst .box textarea{resize:vertical;min-height:64px;border:1px solid var(--l);border-radius:12px;padding:10px 12px;font-family:inherit;font-size:13.5px}
#dst .box .row{display:flex;gap:8px;align-items:center;flex-wrap:wrap}#dst .box select{border:1px solid var(--l);border-radius:9px;padding:7px 9px;font-family:inherit}
#dst .btn{background:var(--g);color:#fff;border:0;border-radius:12px;padding:10px 22px;font-family:inherit;font-weight:800;cursor:pointer;margin-inline-start:auto}#dst .btn:disabled{opacity:.6}
#dst .back{display:none;margin:8px 10px;background:#fff;border:1px solid var(--l);border-radius:9px;padding:6px 12px;font-family:inherit;cursor:pointer;align-self:flex-start}
@media(max-width:900px){#dst .shell{grid-template-columns:1fr;height:auto;min-height:0}#dst .list{max-height:60vh}#dst .main{display:none;min-height:75vh}#dst.thr .side{display:none}#dst.thr .main{display:flex}#dst .back{display:inline-block}#dst .m{max-width:90%}}
</style>
		<?php if ( $locked ) : ?>
<style>
html.wp-toolbar{padding-top:0!important}
body.dsc-locked #adminmenumain,body.dsc-locked #wpadminbar,body.dsc-locked #wpfooter,body.dsc-locked .update-nag,body.dsc-locked #screen-meta,body.dsc-locked .notice{display:none!important}
body.dsc-locked #wpcontent,body.dsc-locked #wpbody-content{margin:0!important;padding:0!important;float:none}
body.dsc-locked{background:#eef0f4}
#dst{max-width:1400px;margin:0 auto!important;padding:14px}#dst .shell{height:calc(100vh - 100px)}
</style>
		<?php endif; ?>
<div class="wrap" id="dst">
	<div class="bar"><?php echo self::tabs_html( 'tickets' ); // phpcs:ignore ?><?php if ( $locked ) : ?><span class="me">👤 <?php echo esc_html( $cu->display_name ); ?> <a href="<?php echo esc_url( wp_logout_url( home_url( '/' ) ) ); ?>">خروج</a></span><?php endif; ?></div>
	<div class="shell">
		<aside class="side">
			<div class="flt"><select id="dstF"><option value="">همهٔ تیکت‌ها</option><option value="unread">پاسخ‌نشده</option><option value="open">باز</option><option value="answered">پاسخ داده شده</option><option value="closed">بسته شده</option></select><input type="search" id="dstQ" placeholder="جستجوی عنوان…"></div>
			<div class="list" id="dstList"><p class="empty">در حال بارگذاری…</p></div>
		</aside>
		<section class="main" id="dstMain"><div class="empty">یک تیکت را از فهرست انتخاب کنید.<br>تیکت‌های جدید خودکار در فهرست ظاهر می‌شوند.</div></section>
	</div>
</div>
<script>
(function(){
var AJ=<?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>,N=<?php echo wp_json_encode( $nonce ); ?>;
var $=function(s){return document.querySelector(s)},root=$('#dst'),cur=0,items=[],t;
var DATF=<?php echo wp_json_encode( Dastyar_Attach::field( false ) ); ?>;
var ST={open:'باز',answered:'پاسخ داده شده',closed:'بسته شده'};
function esc(s){var d=document.createElement('div');d.textContent=s==null?'':s;return d.innerHTML}
function post(o){var f=new URLSearchParams();f.append('action','dastyar_stk');f.append('n',N);for(var k in o)f.append(k,o[k]);return fetch(AJ,{method:'POST',credentials:'same-origin',body:f}).then(function(r){return r.json()})}
function postF(f){f.append('action','dastyar_stk');f.append('n',N);return fetch(AJ,{method:'POST',credentials:'same-origin',body:f}).then(function(r){return r.json()})}
function att(a){var h='';(a||[]).forEach(function(f){var u=esc(f.u);if(f.t==='image')h+='<a class="dat-i" href="'+u+'" target="_blank" rel="noopener"><img src="'+u+'" loading="lazy"></a>';else if(f.t==='video')h+='<video class="dat-v" controls preload="metadata" playsinline src="'+u+'"></video>';else h+='<audio class="dat-a" controls preload="none" src="'+u+'"></audio>'});return h?'<div class="dat-list">'+h+'</div>':''}
function badge(n){var b=$('#dstBd');if(b){b.textContent=n;b.style.display=n>0?'':'none'}}
function load(){post({op:'list',flt:$('#dstF').value,q:$('#dstQ').value}).then(function(r){if(!r||!r.success)return;items=r.data.items;badge(r.data.unread);var h='';items.forEach(function(i){h+='<button type="button" class="it'+(i.id===cur?' on':'')+(i.unread?' un':'')+'" data-id="'+i.id+'"><div class="r1"><span>'+esc(i.subject)+'</span></div><div class="r2">'+esc(i.vendor)+'</div><div class="r3"><span class="pl" style="background:'+esc(i.prio_color||'#8a919e')+'">'+esc(i.prio)+'</span><span>'+esc(ST[i.status]||i.status)+'</span>'+(i.pkg?'<span class="pk">'+esc(i.pkg)+'</span>':'')+(i.unread?'<b style="color:#d93030">● پاسخ‌نشده</b>':'')+'<span style="margin-inline-start:auto">'+esc(i.date)+'</span></div></button>'});$('#dstList').innerHTML=h||'<p class="empty">تیکتی یافت نشد.</p>'})}
function open(id){cur=id;root.classList.add('thr');post({op:'thread',id:id}).then(function(r){if(r&&r.success)view(r.data)})}
function view(d){var h='<button type="button" class="back" id="dstBack">← فهرست</button><div class="top"><div class="who">'+esc(d.subject)+'</div><div>فروشنده: <b>'+esc(d.vendor)+'</b>'+(d.site?' — <span dir="ltr">'+esc(d.site)+'</span>':'')+' — '+esc(d.dept)+(d.pkg?' — اتاق بسته: '+esc(d.pkg)+(d.kind?' ('+esc(d.kind)+')':''):'')+'</div></div><div class="msgs" id="dstMsgs">';
d.msgs.forEach(function(m){h+='<div class="m '+m.who+'">'+esc(m.text)+att(m.att)+'<small>'+esc(m.who==='a'?m.name+' (فروشنده «پشتیبان دستیار شاپ» می‌بیند)':m.name)+' — '+esc(m.date)+'</small></div>'});
h+='</div><div class="box"><textarea id="dstText" placeholder="پاسخ به فروشنده…"></textarea>'+DATF+'<div class="row"><select id="dstSt"><option value="answered">ثبت به‌عنوان «پاسخ داده شده»</option><option value="open">باز بماند</option><option value="closed">پاسخ و بستن تیکت</option></select><span id="dstErr" style="color:#a52828;font-size:12px"></span><button type="button" class="btn" id="dstSend">ارسال پاسخ</button></div></div>';
$('#dstMain').innerHTML=h;var m=$('#dstMsgs');m.scrollTop=m.scrollHeight;$('#dstBack').onclick=function(){root.classList.remove('thr')};
var bx=$('#dstMain .dat-box');if(bx&&window.DAT)DAT.mount(bx);
$('#dstSend').onclick=function(){var b=this,tx=$('#dstText').value,fl=bx&&bx.getFiles?bx.getFiles():[];if(!tx.trim()&&!fl.length)return;b.disabled=true;var fd=new FormData();fd.append('op','reply');fd.append('id',d.id);fd.append('message',tx);fd.append('status',$('#dstSt').value);fl.forEach(function(x){fd.append('dat_files[]',x,x.name)});postF(fd).then(function(r){b.disabled=false;if(r&&r.success){view(r.data);load()}else{$('#dstErr').textContent=(r&&r.data)||'ارسال نشد'}}).catch(function(){b.disabled=false;$('#dstErr').textContent='خطای شبکه'})}}
$('#dstList').addEventListener('click',function(e){var b=e.target.closest('.it');if(b)open(parseInt(b.dataset.id,10))});
$('#dstF').onchange=load;$('#dstQ').oninput=function(){clearTimeout(t);t=setTimeout(load,300)};
load();setInterval(load,20000);
})();
</script>
		<?php
	}
}
