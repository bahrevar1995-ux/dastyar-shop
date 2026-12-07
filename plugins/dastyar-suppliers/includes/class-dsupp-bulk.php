<?php
/**
 * DSupp_Bulk — ویرایش گروهی قیمت و موجودی محصولات تامین‌کننده (v3.10.0)
 *
 * قیمت: افزایش/کاهش درصدی، افزایش/کاهش مبلغ ثابت، یا تعیین قیمت ثابت؛ با گردکردن اختیاری به مضرب ۱۰ تا ۱۰۰ هزار تومان.
 * موجودی: تعیین عدد، افزودن، کسر، یا ناموجود کردن. روی محصول ساده و همهٔ تنوع‌های محصول متغیر اعمال می‌شود.
 * قیمت همان «قیمت فروش (تامین‌کننده)» است و برای محصولات منتشرشده، قیمت نهایی سایت با فرمول مرکز دوباره محاسبه می‌شود.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class DSupp_Bulk {

	const MAX = 300;

	protected static function fa( $s ) {
		return strtr( (string) $s, array( '0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹' ) );
	}

	public static function round_steps() {
		$o = array();
		for ( $i = 10; $i <= 100; $i += 10 ) { $o[ $i * 1000 ] = self::fa( (string) $i ) . ' هزار تومان'; }
		return $o;
	}

	/** نوار و فرم ویرایش گروهی (چک‌باکس‌ها با ویژگی form به همین فرم وصل‌اند) */
	public static function render_panel() {
		echo '<div class="dsp-bulkbar"><label class="dsp-ball"><input type="checkbox" id="dsp-selall"> انتخاب همه</label><span class="dsp-bsel" id="dsp-bsel">۰ محصول انتخاب شده</span>';
		echo '<button type="button" class="dsup-btn gray" id="dsp-bulk-open" disabled>ویرایش گروهی</button></div>';
		echo '<form method="post" id="dsp-bulk" class="dsp-bulkform" hidden>';
		wp_nonce_field( 'dsupp_panel' );
		echo '<input type="hidden" name="dsupp_tab" value="products"><input type="hidden" name="dsupp_action" value="prod_bulk">';
		echo '<h3>ویرایش گروهی <small id="dsp-bulk-n"></small></h3><div class="dsp-bgrid">';

		echo '<fieldset><legend>قیمت فروش</legend>';
		echo '<label>عملیات</label><select name="dsupp_pmode" id="dsp-pmode"><option value="">بدون تغییر</option><option value="pct_up">افزایش درصدی</option><option value="pct_down">کاهش درصدی</option><option value="add">افزایش مبلغ ثابت</option><option value="sub">کاهش مبلغ ثابت</option><option value="set">تعیین قیمت ثابت</option></select>';
		echo '<label id="dsp-pvl">مقدار</label><input type="text" inputmode="decimal" name="dsupp_pval" id="dsp-pval" placeholder="مثلاً 10 یا 50000" autocomplete="off">';
		echo '<label>گرد کردن قیمت نهایی</label><div class="dsp-brow"><select name="dsupp_pround"><option value="0">بدون گرد کردن</option>';
		foreach ( self::round_steps() as $v => $l ) { echo '<option value="' . (int) $v . '">مضرب ' . esc_html( $l ) . '</option>'; }
		echo '</select><select name="dsupp_pdir"><option value="near">نزدیک‌ترین</option><option value="up">به بالا</option><option value="down">به پایین</option></select></div>';
		echo '</fieldset>';

		echo '<fieldset><legend>موجودی</legend>';
		echo '<label>عملیات</label><select name="dsupp_smode" id="dsp-smode"><option value="">بدون تغییر</option><option value="set">تعیین تعداد</option><option value="add">افزودن به موجودی</option><option value="sub">کسر از موجودی</option><option value="out">ناموجود کردن</option></select>';
		echo '<label>تعداد</label><input type="text" inputmode="numeric" name="dsupp_sval" id="dsp-sval" placeholder="مثلاً 20" autocomplete="off">';
		echo '<small class="dsp-hint">برای محصول متغیر، روی همهٔ تنوع‌ها اعمال می‌شود.</small>';
		echo '</fieldset></div>';
		echo '<p class="dsp-bnote">فقط قیمت فروش شما تغییر می‌کند؛ قیمت نهایی سایت با فرمول مرکز محاسبه می‌شود. این عملیات برگشت‌پذیر نیست.</p>';
		echo '<div class="dsp-submit"><button type="submit" class="dsup-btn" id="dsp-bulk-go">اعمال روی محصولات انتخاب‌شده</button><button type="button" class="dsup-btn gray" id="dsp-bulk-x">انصراف</button></div></form>';
		echo '<script id="dsp-bulk-js">' . <<<'JS'
(function(){
var F=document.getElementById('dsp-bulk');if(!F)return;
var all=document.getElementById('dsp-selall'),cnt=document.getElementById('dsp-bsel'),open=document.getElementById('dsp-bulk-open'),bn=document.getElementById('dsp-bulk-n');
var DIG='۰۱۲۳۴۵۶۷۸۹';function fa(n){return String(n).replace(/\d/g,function(d){return DIG[d];});}
function boxes(){return Array.prototype.slice.call(document.querySelectorAll('input.dsp-pick'));}
function vis(b){var r=b.closest('tr');return !r||r.style.display!=='none';}
function upd(){var n=boxes().filter(function(b){return b.checked&&vis(b);}).length;cnt.textContent=fa(n)+' محصول انتخاب شده';open.disabled=!n;bn.textContent=n?'('+fa(n)+' محصول)':'';if(!n)F.hidden=true;}
all.addEventListener('change',function(){boxes().forEach(function(b){b.checked=all.checked&&vis(b);});upd();});
document.addEventListener('change',function(e){if(e.target.classList&&e.target.classList.contains('dsp-pick'))upd();});
['dsp-q','dsp-fc','dsp-fs'].forEach(function(id){var el=document.getElementById(id);if(el){el.addEventListener('input',function(){setTimeout(upd,0);});el.addEventListener('change',function(){setTimeout(upd,0);});}});
open.addEventListener('click',function(){F.hidden=false;F.scrollIntoView({behavior:'smooth',block:'nearest'});});
document.getElementById('dsp-bulk-x').addEventListener('click',function(){F.hidden=true;});
var pm=document.getElementById('dsp-pmode'),pl=document.getElementById('dsp-pvl'),pv=document.getElementById('dsp-pval');
pm.addEventListener('change',function(){var m=pm.value;pl.textContent=(m==='pct_up'||m==='pct_down')?'درصد':(m==='set'?'قیمت جدید (تومان)':'مبلغ (تومان)');pv.disabled=!m;});pv.disabled=true;
var sm=document.getElementById('dsp-smode'),sv=document.getElementById('dsp-sval');sm.addEventListener('change',function(){sv.disabled=(!sm.value||sm.value==='out');});sv.disabled=true;
F.addEventListener('submit',function(e){
 F.querySelectorAll('input.dsp-hid').forEach(function(x){x.remove();});
 var ids=boxes().filter(function(b){return b.checked&&vis(b);});
 if(!ids.length){e.preventDefault();return;}
 if(!pm.value&&!sm.value){e.preventDefault();alert('حداقل یکی از عملیات قیمت یا موجودی را انتخاب کنید.');return;}
 if(!confirm('تغییر روی '+fa(ids.length)+' محصول اعمال شود؟ این عملیات برگشت‌پذیر نیست.')){e.preventDefault();return;}
 ids.forEach(function(b){var h=document.createElement('input');h.type='hidden';h.name='dsupp_ids[]';h.value=b.value;h.className='dsp-hid';F.appendChild(h);});
});
})();
</script>
JS;
	}

	protected static function round_to( $v, $step, $dir ) {
		$step = (int) $step;
		if ( $step <= 0 ) { return $v; }
		if ( 'up' === $dir ) { return ceil( $v / $step ) * $step; }
		if ( 'down' === $dir ) { return floor( $v / $step ) * $step; }
		return round( $v / $step ) * $step;
	}

	protected static function new_price( $old, $mode, $val, $step, $dir ) {
		switch ( $mode ) {
			case 'pct_up':   $n = $old * ( 1 + $val / 100 ); break;
			case 'pct_down': $n = $old * ( 1 - $val / 100 ); break;
			case 'add':      $n = $old + $val; break;
			case 'sub':      $n = $old - $val; break;
			case 'set':      $n = $val; break;
			default:         return $old;
		}
		$n = self::round_to( $n, $step, $dir );
		return $n >= 1 ? (float) round( $n ) : 0.0;
	}

	protected static function new_stock( $old, $mode, $val ) {
		switch ( $mode ) {
			case 'set': return max( 0, (int) $val );
			case 'add': return max( 0, (int) $old + (int) $val );
			case 'sub': return max( 0, (int) $old - (int) $val );
			case 'out': return 0;
		}
		return $old;
	}

	protected static function set_stock( $p, $qty ) {
		$p->set_manage_stock( true );
		$p->set_stock_quantity( $qty );
		$p->set_stock_status( $qty > 0 ? 'instock' : 'outofstock' );
		$p->save();
	}

	/** اجرا؛ خروجی: کد پیام (bulk_ok | bulk_bad) و تعداد در ترنزینت برای نمایش */
	public static function run( $tid, array $in ) {
		$tid   = (int) $tid;
		$pmode = sanitize_key( (string) ( $in['dsupp_pmode'] ?? '' ) );
		$smode = sanitize_key( (string) ( $in['dsupp_smode'] ?? '' ) );
		$pmode = in_array( $pmode, array( 'pct_up', 'pct_down', 'add', 'sub', 'set' ), true ) ? $pmode : '';
		$smode = in_array( $smode, array( 'set', 'add', 'sub', 'out' ), true ) ? $smode : '';
		$pval  = (float) DSupp::norm_num( (string) ( $in['dsupp_pval'] ?? '' ) );
		$sval  = (int) DSupp::norm_num( (string) ( $in['dsupp_sval'] ?? '' ) );
		$step  = (int) ( $in['dsupp_pround'] ?? 0 );
		$step  = ( $step >= 10000 && $step <= 100000 && 0 === $step % 10000 ) ? $step : 0;
		$dir   = in_array( (string) ( $in['dsupp_pdir'] ?? '' ), array( 'up', 'down' ), true ) ? (string) $in['dsupp_pdir'] : 'near';
		if ( ( ! $pmode && ! $smode ) || ( $pmode && $pval <= 0 ) || ( in_array( $smode, array( 'set', 'add', 'sub' ), true ) && ( '' === trim( (string) ( $in['dsupp_sval'] ?? '' ) ) || $sval < 0 ) ) ) { return 'bulk_bad'; }
		if ( in_array( $pmode, array( 'pct_down' ), true ) && $pval >= 100 ) { return 'bulk_bad'; }

		$ids  = array_slice( array_unique( array_map( 'absint', (array) ( $in['dsupp_ids'] ?? array() ) ) ), 0, self::MAX );
		$done = 0;
		$skip = 0;
		foreach ( $ids as $pid ) {
			if ( ! $pid || DSupp::product_supplier_id( $pid ) !== $tid ) { $skip++; continue; }
			$p = wc_get_product( $pid );
			if ( ! $p ) { $skip++; continue; }
			$ok = true;
			if ( $p->is_type( 'variable' ) ) {
				$kids = $p->get_children();
				$min  = 0.0;
				foreach ( $kids as $vid ) {
					$v = wc_get_product( $vid );
					if ( ! $v ) { continue; }
					$cost = (float) DSupp::norm_num( (string) get_post_meta( (int) $vid, DSUPP_META_COST, true ) );
					if ( $pmode ) {
						$n = self::new_price( $cost, $pmode, $pval, $step, $dir );
						if ( $n <= 0 ) { $ok = false; break; }
						$cost = $n;
					}
					if ( $smode ) { self::set_stock( $v, self::new_stock( $v->get_manage_stock() ? (int) $v->get_stock_quantity() : 0, $smode, $sval ) ); }
					if ( $pmode ) { update_post_meta( (int) $vid, DSUPP_META_COST, (string) $cost ); }
					if ( $cost > 0 ) { $min = ( 0.0 === $min ) ? $cost : min( $min, $cost ); }
				}
				if ( ! $ok ) { $skip++; continue; }
				if ( $pmode && $min > 0 ) { update_post_meta( $pid, DSUPP_META_COST, (string) $min ); }
				if ( class_exists( 'WC_Product_Variable' ) && method_exists( 'WC_Product_Variable', 'sync' ) ) { WC_Product_Variable::sync( $pid ); }
			} else {
				if ( $pmode ) {
					$cost = (float) DSupp::norm_num( DSupp_Panel::product_price_cost( $pid ) );
					$n    = self::new_price( $cost, $pmode, $pval, $step, $dir );
					if ( $n <= 0 ) { $skip++; continue; }
					update_post_meta( $pid, DSUPP_META_COST, (string) $n );
				}
				if ( $smode ) { self::set_stock( $p, self::new_stock( $p->get_manage_stock() ? (int) $p->get_stock_quantity() : 0, $smode, $sval ) ); }
			}
			if ( 'published' === DSupp_Products::state( $pid ) ) {
				if ( $pmode ) { DSupp_Panel::apply_price( $pid, $tid ); }
				DSupp_Products::log( $pid, 'edited', 'ویرایش گروهی ' . ( $pmode ? 'قیمت' : '' ) . ( $pmode && $smode ? ' و ' : '' ) . ( $smode ? 'موجودی' : '' ) . ' توسط تامین‌کننده' );
			}
			$done++;
		}
		set_transient( 'dsupp_bulk_' . $tid, array( 'done' => $done, 'skip' => $skip ), 120 );
		return $done ? 'bulk_ok' : 'bulk_bad';
	}

	public static function result_text( $tid ) {
		$r = get_transient( 'dsupp_bulk_' . (int) $tid );
		if ( ! is_array( $r ) ) { return ''; }
		delete_transient( 'dsupp_bulk_' . (int) $tid );
		return ' (' . self::fa( (string) (int) $r['done'] ) . ' محصول به‌روز شد' . ( $r['skip'] ? '، ' . self::fa( (string) (int) $r['skip'] ) . ' محصول به‌دلیل قیمت نامعتبر رد شد' : '' ) . ')';
	}
}
