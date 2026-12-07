<?php
/**
 * DastyarC_Attach — پیوست عکس/ویدیو/ویس در فرم تیکت پیشخوان فروشنده (v1.23.0)
 * فایل‌ها به‌صورت base64 به مرکز فرستاده می‌شوند؛ اعتبارسنجی نهایی و ذخیره در مرکز انجام می‌شود.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class DastyarC_Attach {

	const MAX_CNT = 4;
	const MAX_TOT = 5242880; // مجموع حجم خام هر پیام

	public static function css() {
		static $done = false;
		if ( $done ) {
			return '';
		}
		$done = true;
		return '<style id="dat-css">'
			. '.dat-list{display:flex;flex-wrap:wrap;gap:8px;margin:8px 0 2px}.dat-i img{display:block;max-width:220px;max-height:180px;border-radius:10px;border:1px solid rgba(128,128,150,.25);object-fit:cover}.dat-v{display:block;max-width:100%;width:300px;max-height:220px;border-radius:10px;background:#000}.dat-a{display:block;width:260px;max-width:100%;height:40px}'
			. '.dat-box{display:flex;flex-wrap:wrap;align-items:center;gap:8px;margin:6px 0 10px}.dat-b{display:inline-flex;align-items:center;gap:6px;height:36px;padding:0 12px;border:1px solid #d5d9e4;border-radius:10px;background:#fff;color:#394057;font:inherit;font-size:12.5px;font-weight:700;cursor:pointer;white-space:nowrap}.dat-b:hover{border-color:#17a16d;color:#12875c}.dat-b.rec{background:#fdecec;border-color:#e5484d;color:#c0392b}.dat-b svg{width:16px;height:16px}'
			. '.dat-l{font-size:11.5px;color:#566074;display:flex;flex-wrap:wrap;gap:6px}.dat-l span{background:#eef0f4;border-radius:99px;padding:2px 10px}.dat-h{flex:1 0 100%;font-size:11px;color:#7a8092}'
			. 'html.dvp-dark-mode .dat-b{background:#232a35;border-color:#323b4b;color:#d5d9e4}html.dvp-dark-mode .dat-l span{background:#2b3240;color:#d5d9e4}html.dvp-dark-mode .dat-b.rec{background:#2a1b1d;border-color:#c0392b;color:#f5a3a3}html.dvp-dark-mode .dat-h{color:#aab1c4}'
			. '</style>';
	}

	public static function script() {
		static $done = false;
		if ( $done ) {
			return '';
		}
		$done = true;
		return <<<'JS'
<script id="dat-js">
(function(){
if(window.DAT)return;
var D=window.DAT={};
function pickMime(){var c=['audio/webm;codecs=opus','audio/webm','audio/mp4','audio/ogg;codecs=opus'];if(!window.MediaRecorder)return '';for(var i=0;i<c.length;i++){try{if(MediaRecorder.isTypeSupported(c[i]))return c[i]}catch(e){}}return ''}
D.canRec=function(){return !!(navigator.mediaDevices&&navigator.mediaDevices.getUserMedia&&window.MediaRecorder)};
D.rec=function(onFile,onState){
 var mt=pickMime(),chunks=[],mr=null,st=null,t0=0,tm=null;
 return {
  start:function(){return navigator.mediaDevices.getUserMedia({audio:true}).then(function(s){st=s;chunks=[];mr=mt?new MediaRecorder(s,{mimeType:mt}):new MediaRecorder(s);
   mr.ondataavailable=function(e){if(e.data&&e.data.size)chunks.push(e.data)};
   mr.onstop=function(){clearInterval(tm);st.getTracks().forEach(function(x){x.stop()});var ty=(mr.mimeType||mt||'audio/webm').split(';')[0],ex=ty.indexOf('mp4')>-1?'m4a':(ty.indexOf('ogg')>-1?'ogg':'webm'),b=new Blob(chunks,{type:ty}),f;
    try{f=new File([b],'voice-'+Date.now()+'.'+ex,{type:ty})}catch(e){f=b;f.name='voice-'+Date.now()+'.'+ex}
    onState&&onState(false,0);onFile(f)};
   mr.start();t0=Date.now();onState&&onState(true,0);tm=setInterval(function(){onState&&onState(true,Math.floor((Date.now()-t0)/1000));if(Date.now()-t0>180000)mr.state==='recording'&&mr.stop()},500)})},
  stop:function(){if(mr&&mr.state==='recording')mr.stop()},
  active:function(){return !!(mr&&mr.state==='recording')}
 }};
function fa(n){return String(n).replace(/\d/g,function(d){return '۰۱۲۳۴۵۶۷۸۹'[d]})}
D.mount=function(box){
 if(box.__dat)return;box.__dat=1;
 var fi=box.querySelector('input[type=file].dat-f'),vi=box.querySelector('input[type=file].dat-vf'),lb=box.querySelector('.dat-l'),pick=box.querySelector('.dat-pick'),mic=box.querySelector('.dat-mic');
 var voice=null;
 box.getFiles=function(){var a=[];if(fi&&fi.files)for(var i=0;i<fi.files.length;i++)a.push(fi.files[i]);if(voice)a.push(voice);return a};
 box.clearAll=function(){voice=null;if(fi)fi.value='';if(vi)vi.value='';list()};
 function list(){var h='';if(fi&&fi.files)for(var i=0;i<fi.files.length;i++)h+='<span>'+esc(fi.files[i].name)+'</span>';if(voice)h+='<span>ویس ضبط‌شده <a href="#" class="dat-x" style="color:#c0392b;text-decoration:none">&times;</a></span>';lb.innerHTML=h;var x=lb.querySelector('.dat-x');if(x)x.onclick=function(e){e.preventDefault();voice=null;if(vi)vi.value='';list()}}
 function esc(s){var d=document.createElement('div');d.textContent=s;return d.innerHTML}
 if(pick&&fi){pick.onclick=function(e){e.preventDefault();fi.click()};fi.onchange=list}
 if(mic){if(!D.canRec()){mic.style.display='none'}else{var r=D.rec(function(f){voice=f;try{var dt=new DataTransfer();dt.items.add(f);vi.files=dt.files}catch(e){}list()},function(on,s){mic.classList.toggle('rec',on);mic.querySelector('.t').textContent=on?'در حال ضبط… '+fa(('0'+Math.floor(s/60)).slice(-2)+':'+('0'+s%60).slice(-2))+' (برای پایان بزنید)':'ضبط ویس'});
  mic.onclick=function(e){e.preventDefault();if(r.active()){r.stop()}else{r.start().catch(function(){alert('دسترسی به میکروفن داده نشد.')})}}}}
};
function init(){document.querySelectorAll('.dat-box').forEach(D.mount)}
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init);else init();
})();
</script>
JS;
	}

	/** بخش انتخاب فایل/ضبط ویس داخل یک فرم POST (فرم باید enctype="multipart/form-data" داشته باشد) */
	public static function field( $named = true ) {
		$clip = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 11.5l-8.6 8.6a5 5 0 0 1-7-7l8.6-8.6a3.4 3.4 0 0 1 4.8 4.8L10 17.9a1.8 1.8 0 0 1-2.5-2.5L15 8"/></svg>';
		$mic  = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="3" width="6" height="11" rx="3"/><path d="M5 11a7 7 0 0 0 14 0M12 18v3"/></svg>';
		return self::css() . self::script()
			. '<div class="dat-box"><button type="button" class="dat-b dat-pick">' . $clip . ' عکس / ویدیو / فایل صوتی</button>'
			. '<button type="button" class="dat-b dat-mic">' . $mic . '<span class="t">ضبط ویس</span></button>'
			. '<input type="file" class="dat-f"' . ( $named ? ' name="dat_files[]"' : '' ) . ' multiple hidden accept="image/jpeg,image/png,image/gif,image/webp,video/mp4,video/webm,video/quicktime,audio/*">'
			. '<input type="file" class="dat-vf"' . ( $named ? ' name="dat_voice"' : '' ) . ' hidden accept="audio/*">'
			. '<div class="dat-l"></div><div class="dat-h">تا ' . self::MAX_CNT . ' پیوست؛ مجموع حجم حداکثر ۵ مگابایت (عکس‌های بزرگ خودکار کوچک می‌شوند).</div></div>';
	}

	/** پیوست‌های فرم → آرایهٔ base64 برای ارسال به مرکز */
	public static function from_request() {
		$out = array();
		$tot = 0;
		foreach ( array( 'dat_files', 'dat_voice' ) as $k ) {
			if ( empty( $_FILES[ $k ] ) || ! is_array( $_FILES[ $k ] ) ) { // phpcs:ignore
				continue;
			}
			$f = $_FILES[ $k ]; // phpcs:ignore
			foreach ( (array) $f['name'] as $i => $nm ) {
				$code = (int) ( is_array( $f['error'] ) ? $f['error'][ $i ] : $f['error'] );
				if ( UPLOAD_ERR_OK !== $code || '' === (string) $nm || count( $out ) >= self::MAX_CNT ) {
					continue;
				}
				$tmp  = is_array( $f['tmp_name'] ) ? $f['tmp_name'][ $i ] : $f['tmp_name'];
				$size = (int) @filesize( $tmp ); // phpcs:ignore
				if ( $size <= 0 || $tot + $size > self::MAX_TOT ) {
					continue;
				}
				$raw = @file_get_contents( $tmp ); // phpcs:ignore
				if ( false === $raw ) {
					continue;
				}
				$tot  += $size;
				$out[] = array( 'name' => sanitize_file_name( (string) $nm ), 'type' => sanitize_text_field( (string) ( is_array( $f['type'] ) ? $f['type'][ $i ] : $f['type'] ) ), 'data' => base64_encode( $raw ) );
			}
		}
		return $out;
	}

	/** HTML پیوست‌ها (آرایهٔ u/t/n از مرکز) */
	public static function render( $files ) {
		$h = '';
		foreach ( (array) $files as $f ) {
			if ( ! is_array( $f ) || empty( $f['u'] ) ) {
				continue;
			}
			$u = esc_url( (string) $f['u'] );
			$t = (string) ( $f['t'] ?? '' );
			if ( 'image' === $t ) {
				$h .= '<a class="dat-i" href="' . $u . '" target="_blank" rel="noopener"><img src="' . $u . '" alt="" loading="lazy"></a>';
			} elseif ( 'video' === $t ) {
				$h .= '<video class="dat-v" controls preload="metadata" playsinline src="' . $u . '"></video>';
			} elseif ( 'audio' === $t ) {
				$h .= '<audio class="dat-a" controls preload="none" src="' . $u . '"></audio>';
			}
		}
		return '' === $h ? '' : '<div class="dat-list">' . $h . '</div>';
	}
}
