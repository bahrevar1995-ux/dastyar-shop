<?php
/**
 * Dastyar_Attach — پیوست عکس، ویدیو و ویس برای تیکت‌ها و چت زنده (v1.37.0)
 *
 * فایل‌ها در uploads/dastyar-attach/سال/ماه با نام تصادفی ذخیره می‌شوند (اجرای PHP در آن پوشه بسته است).
 * هر پیوست: array( u=>آدرس، t=>image|video|audio، n=>نام اصلی، s=>حجم بایت، m=>mime )
 * پیوست تیکت: متای کامنت/نوشته «_dtk_files». پیوست چت: ستون att (JSON) در جدول پیام‌ها.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Dastyar_Attach {

	const META    = '_dtk_files';
	const MAX_CNT = 4;

	/** پیوست‌های در انتظار برای کامنت بعدی (تیکت) */
	public static $pending = array();

	public static function boot() {
		add_action( 'wp_insert_comment', array( __CLASS__, 'on_comment' ), 10, 2 );
	}

	/** حداکثر حجم (بایت) به‌تفکیک نوع — قابل تغییر با فیلتر dastyar_attach_max */
	public static function max_bytes( $type ) {
		$m = array( 'image' => 8 * MB_IN_BYTES, 'audio' => 10 * MB_IN_BYTES, 'video' => 40 * MB_IN_BYTES );
		$m = (array) apply_filters( 'dastyar_attach_max', $m );
		return (int) ( $m[ $type ] ?? 0 );
	}

	protected static function exts() {
		return array(
			'jpg' => 'image', 'jpeg' => 'image', 'png' => 'image', 'gif' => 'image', 'webp' => 'image',
			'mp4' => 'video', 'm4v' => 'video', 'mov' => 'video', 'webm' => 'video',
			'mp3' => 'audio', 'm4a' => 'audio', 'aac' => 'audio', 'ogg' => 'audio', 'oga' => 'audio', 'wav' => 'audio', 'weba' => 'audio',
		);
	}

	/** آیا mime واقعیِ فایل با گروه ادعاشده سازگار است؟ */
	protected static function mime_ok( $mime, $type ) {
		$mime = strtolower( (string) $mime );
		if ( 'image' === $type ) {
			return in_array( $mime, array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp' ), true );
		}
		if ( 'video' === $type ) {
			return 0 === strpos( $mime, 'video/' ) || 'application/mp4' === $mime;
		}
		// صوت: مرورگرها/finfo گاهی صوت‌ِ mp4/webm/ogg را video/* یا application/ogg گزارش می‌دهند
		return 0 === strpos( $mime, 'audio/' ) || in_array( $mime, array( 'video/mp4', 'video/webm', 'video/ogg', 'application/ogg', 'application/octet-stream' ), true );
	}

	protected static function dir() {
		$u    = wp_upload_dir( null, false );
		$base = trailingslashit( $u['basedir'] ) . 'dastyar-attach';
		$sub  = gmdate( 'Y' ) . '/' . gmdate( 'm' );
		$path = $base . '/' . $sub;
		if ( ! is_dir( $path ) ) {
			wp_mkdir_p( $path );
		}
		if ( ! file_exists( $base . '/index.html' ) ) {
			@file_put_contents( $base . '/index.html', '' ); // phpcs:ignore
			@file_put_contents( $base . '/.htaccess', "Options -Indexes\n<FilesMatch \"\\.(php|phtml|php[0-9]|phar|pl|py|cgi)$\">\nRequire all denied\n</FilesMatch>\n" ); // phpcs:ignore
		}
		return array( $path, trailingslashit( $u['baseurl'] ) . 'dastyar-attach/' . $sub );
	}

	/**
	 * ذخیرهٔ یک فایل از مسیر موقت.
	 *
	 * @param string $tmp   مسیر فایل
	 * @param string $name  نام اصلی
	 * @param string $hint  نوع ادعاشده (mime مرورگر) — فقط برای تشخیص صوت/تصویر webm
	 * @return array|WP_Error
	 */
	protected static function store( $tmp, $name, $hint = '' ) {
		$name = sanitize_file_name( wp_basename( (string) $name ) );
		$ext  = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
		$map  = self::exts();
		if ( ! isset( $map[ $ext ] ) ) {
			return new WP_Error( 'dat_type', 'نوع فایل مجاز نیست (فقط عکس، ویدیو و فایل صوتی).' );
		}
		$type = $map[ $ext ];
		if ( 'webm' === $ext && 0 === strpos( strtolower( (string) $hint ), 'audio/' ) ) {
			$type = 'audio'; // ویس ضبط‌شدهٔ مرورگر
		}
		if ( 'mp4' === $ext && 0 === strpos( strtolower( (string) $hint ), 'audio/' ) ) {
			$type = 'audio';
		}
		$size = (int) @filesize( $tmp ); // phpcs:ignore
		if ( $size <= 0 ) {
			return new WP_Error( 'dat_empty', 'فایل خالی است.' );
		}
		if ( $size > self::max_bytes( $type ) ) {
			return new WP_Error( 'dat_big', 'حجم فایل بیش از حد مجاز است (حداکثر ' . ( self::max_bytes( $type ) / MB_IN_BYTES ) . ' مگابایت برای ' . ( 'image' === $type ? 'عکس' : ( 'video' === $type ? 'ویدیو' : 'صوت' ) ) . ').' );
		}
		$mime = '';
		if ( function_exists( 'finfo_open' ) ) {
			$fi = finfo_open( FILEINFO_MIME_TYPE );
			if ( $fi ) {
				$mime = (string) finfo_file( $fi, $tmp );
				finfo_close( $fi );
			}
		}
		if ( '' === $mime ) {
			$ft   = wp_check_filetype( $name );
			$mime = (string) $ft['type'];
		}
		if ( ! self::mime_ok( $mime, $type ) ) {
			return new WP_Error( 'dat_mime', 'محتوای فایل با نوع آن همخوانی ندارد.' );
		}
		if ( 'image' === $type && ! @getimagesize( $tmp ) ) { // phpcs:ignore
			return new WP_Error( 'dat_img', 'تصویر معتبر نیست.' );
		}
		list( $dir, $url ) = self::dir();
		$fn = strtolower( wp_generate_password( 22, false, false ) ) . '.' . $ext;
		$to = $dir . '/' . $fn;
		if ( is_uploaded_file( $tmp ) ) {
			$ok = @move_uploaded_file( $tmp, $to ); // phpcs:ignore
		} else {
			$ok = @copy( $tmp, $to ); // phpcs:ignore
		}
		if ( ! $ok ) {
			return new WP_Error( 'dat_save', 'ذخیرهٔ فایل ناموفق بود.' );
		}
		@chmod( $to, 0644 ); // phpcs:ignore
		return array( 'u' => $url . '/' . $fn, 't' => $type, 'n' => mb_substr( $name, 0, 80 ), 's' => $size, 'm' => $mime );
	}

	/** پیوست‌های فرم (multipart) با کلید(های) مشخص؛ خروجی: array( files, error ) */
	public static function from_request( array $keys = array( 'dat_files', 'dat_voice' ) ) {
		$out = array();
		$err = '';
		foreach ( $keys as $k ) {
			if ( empty( $_FILES[ $k ] ) || ! is_array( $_FILES[ $k ] ) ) { // phpcs:ignore
				continue;
			}
			$f = $_FILES[ $k ]; // phpcs:ignore
			$names = (array) $f['name'];
			foreach ( $names as $i => $nm ) {
				$code = (int) ( is_array( $f['error'] ) ? $f['error'][ $i ] : $f['error'] );
				if ( UPLOAD_ERR_NO_FILE === $code || '' === (string) $nm ) {
					continue;
				}
				if ( count( $out ) >= self::MAX_CNT ) {
					$err = 'حداکثر ' . self::MAX_CNT . ' پیوست در هر پیام مجاز است.';
					break 2;
				}
				if ( UPLOAD_ERR_OK !== $code ) {
					$err = ( UPLOAD_ERR_INI_SIZE === $code || UPLOAD_ERR_FORM_SIZE === $code ) ? 'حجم فایل از سقف سرور بیشتر است.' : 'آپلود فایل ناموفق بود.';
					continue;
				}
				$tmp  = is_array( $f['tmp_name'] ) ? $f['tmp_name'][ $i ] : $f['tmp_name'];
				$hint = is_array( $f['type'] ) ? $f['type'][ $i ] : $f['type'];
				$r    = self::store( $tmp, $nm, $hint );
				if ( is_wp_error( $r ) ) {
					$err = $r->get_error_message();
					continue;
				}
				$out[] = $r;
			}
		}
		return array( $out, $err );
	}

	/** پیوست‌های ارسالی به‌صورت base64 (REST/ویجت): آرایه‌ای از array( name, type, data ) */
	public static function from_base64( $list ) {
		$out = array();
		$err = '';
		foreach ( array_slice( (array) $list, 0, self::MAX_CNT ) as $a ) {
			if ( ! is_array( $a ) || empty( $a['data'] ) ) {
				continue;
			}
			$raw = base64_decode( preg_replace( '/^data:[^,]*,/', '', (string) $a['data'] ), true );
			if ( false === $raw || '' === $raw ) {
				$err = 'فایل نامعتبر است.';
				continue;
			}
			$tmp = wp_tempnam( 'dat' );
			file_put_contents( $tmp, $raw ); // phpcs:ignore
			$r = self::store( $tmp, (string) ( $a['name'] ?? 'file' ), (string) ( $a['type'] ?? '' ) );
			@unlink( $tmp ); // phpcs:ignore
			if ( is_wp_error( $r ) ) {
				$err = $r->get_error_message();
				continue;
			}
			$out[] = $r;
		}
		return array( $out, $err );
	}

	/** پاک‌سازی/اعتبارسنجی رکوردهای ذخیره‌شده (برای خروجی) */
	public static function clean( $files ) {
		$o = array();
		foreach ( (array) $files as $f ) {
			if ( ! is_array( $f ) || empty( $f['u'] ) || ! in_array( $f['t'] ?? '', array( 'image', 'video', 'audio' ), true ) ) {
				continue;
			}
			$o[] = array( 'u' => esc_url_raw( (string) $f['u'] ), 't' => (string) $f['t'], 'n' => sanitize_text_field( (string) ( $f['n'] ?? '' ) ), 's' => (int) ( $f['s'] ?? 0 ), 'm' => sanitize_text_field( (string) ( $f['m'] ?? '' ) ) );
		}
		return $o;
	}

	/** HTML پیوست‌ها */
	public static function render( $files ) {
		$files = self::clean( $files );
		if ( ! $files ) {
			return '';
		}
		$h = '<div class="dat-list">';
		foreach ( $files as $f ) {
			$u = esc_url( $f['u'] );
			if ( 'image' === $f['t'] ) {
				$h .= '<a class="dat-i" href="' . $u . '" target="_blank" rel="noopener"><img src="' . $u . '" alt="' . esc_attr( $f['n'] ) . '" loading="lazy"></a>';
			} elseif ( 'video' === $f['t'] ) {
				$h .= '<video class="dat-v" controls preload="metadata" playsinline src="' . $u . '"></video>';
			} else {
				$h .= '<audio class="dat-a" controls preload="none" src="' . $u . '"></audio>';
			}
		}
		return $h . '</div>';
	}

	/** استایل مشترک نمایش و فرم (یک‌بار) */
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

	/**
	 * کتابخانهٔ جاوااسکریپت (یک‌بار): window.DAT
	 *   DAT.mount(box)  ← فرم‌های POST معمولی (input فایل + ضبط ویس)
	 *   DAT.rec(onFile,onState) ← ضبط مستقیم (برای کنسول‌های چت)
	 */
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
			. '<div class="dat-l"></div><div class="dat-h">تا ' . self::MAX_CNT . ' پیوست؛ عکس تا ' . ( self::max_bytes( 'image' ) / MB_IN_BYTES ) . '، ویس تا ' . ( self::max_bytes( 'audio' ) / MB_IN_BYTES ) . ' و ویدیو تا ' . ( self::max_bytes( 'video' ) / MB_IN_BYTES ) . ' مگابایت.</div></div>';
	}

	/* ---------------- ذخیره روی کامنت تیکت ---------------- */

	public static function on_comment( $comment_id, $comment ) {
		if ( ! self::$pending || ! $comment || Dastyar_Tickets::POST_TYPE !== get_post_type( (int) $comment->comment_post_ID ) ) {
			return;
		}
		add_comment_meta( (int) $comment_id, self::META, self::clean( self::$pending ), true );
		self::$pending = array();
	}

	/** ثبت تیکت جدید از فرم (با پیوست‌های multipart) — خروجی: شناسه یا 0 */
	public static function ticket_new( $uid, $subject, $message, $dept, $prio ) {
		list( $files ) = self::from_request();
		if ( '' === trim( $message ) && $files ) { $message = '(پیوست)'; }
		$id = Dastyar::instance()->tickets->create( $uid, $subject, $message, $dept, $prio );
		if ( $id && $files ) { update_post_meta( $id, self::META, $files ); }
		return $id;
	}

	/** پاسخ فروشنده از فرم (با پیوست‌های multipart) */
	public static function ticket_reply( $ticket_id, $uid, $message ) {
		list( $files ) = self::from_request();
		if ( '' === trim( $message ) && $files ) { $message = '(پیوست)'; }
		self::$pending = $files;
		$ok = Dastyar::instance()->tickets->reply( (int) $ticket_id, (int) $uid, $message );
		self::$pending = array();
		return $ok;
	}

	/** پیوست‌های یک کامنت */
	public static function of_comment( $comment_id ) {
		return self::clean( get_comment_meta( (int) $comment_id, self::META, true ) );
	}

	/** پیوست‌های متن اولِ تیکت */
	public static function of_ticket( $ticket_id ) {
		return self::clean( get_post_meta( (int) $ticket_id, self::META, true ) );
	}
}
