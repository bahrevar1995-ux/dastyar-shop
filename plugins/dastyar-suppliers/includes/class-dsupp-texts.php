<?php
/**
 * DSupp_Texts — متن‌های قابل‌ویرایش صفحهٔ ورود/ثبت‌نام تامین‌کننده (v3.3.0)
 *
 * همهٔ متن‌های صفحه (پنل برند، تب‌ها، فرم‌ها، مراحل، دکمه‌ها، پیام‌های خطا و اعتبارسنجی، وضعیت درخواست)
 * از «تامین‌کننده‌ها ← متن‌های ورود و ثبت‌نام» قابل تغییرند. فیلد خالی = متن پیش‌فرض.
 * ذخیره: آپشن dsupp_auth_texts (فقط کلیدهایی که با پیش‌فرض فرق دارند). خروجی همیشه escape می‌شود (HTML مجاز نیست).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class DSupp_Texts {

	const OPT = 'dsupp_auth_texts';
	const CAP = 'manage_woocommerce';

	protected static $saved = null;

	/** گروه‌ها: id => عنوان */
	public static function groups() {
		return array(
			'brand'  => 'پنل برند (سمت چپ صفحه)',
			'login'  => 'ورود',
			'panel'  => 'پنل تامین‌کننده (بعد از ورود)',
			'otp'    => 'ورود با کد پیامکی',
			'reg'    => 'ثبت‌نام — عنوان‌ها و تب‌ها',
			'steps'  => 'ثبت‌نام — مراحل و دکمه‌ها',
			'f1'     => 'مرحلهٔ ۱ (هویت)',
			'f2'     => 'مرحلهٔ ۲ و ۳ (تماس، نشانی، فعالیت)',
			'f4'     => 'مرحلهٔ ۴ (حساب کاربری)',
			'status' => 'صفحهٔ وضعیت درخواست',
			'js'     => 'پیام‌های اعتبارسنجی هنگام تایپ (در {n} عدد می‌نشیند)',
			'err'    => 'پیام‌های خطای ثبت‌نام (سرور)',
			'msg'    => 'پیام‌های بالای فرم ورود',
		);
	}

	/**
	 * تعریف همهٔ متن‌ها: key => [group, label, default, type] — type: line | text | lines
	 * («lines» یعنی هر خط یک مورد)
	 */
	public static function defs() {
		static $d = null;
		if ( null !== $d ) { return $d; }
		$d = array(
			// برند
			'brand_chip'   => array( 'brand', 'برچسب بالای عنوان', 'پنل تامین‌کنندگان', 'line' ),
			'brand_title'  => array( 'brand', 'عنوان بزرگ', 'کالایت را به شبکهٔ فروشندگان دستیار برسان', 'line' ),
			'brand_desc'   => array( 'brand', 'توضیح زیر عنوان', 'تو قیمتت را می‌دهی، مرکز قیمت فروش را تنظیم می‌کند و سفارش‌ها مستقیم به پنلت می‌رسد. بدون دردسر تایید و رد سفارش.', 'text' ),
			'brand_points' => array( 'brand', 'مزیت‌ها (هر خط یک مورد؛ خالی‌کردن همه = پیش‌فرض)', "سفارش ثبت‌شده مستقیم اجرا می‌شود؛ فقط ارسال و کد رهگیری\nقیمت تو به تومان؛ سود و قیمت نهایی را مرکز مدیریت می‌کند\nتسویهٔ شفاف با مهلت مرجوعی مشخص و گزارش مالی کامل\nثبت محصول، پیگیری سفارش و مالی در یک پنل", 'lines' ),
			'mock1_t'      => array( 'brand', 'کارت نمونه ۱ — عنوان', 'سفارش جدید', 'line' ),
			'mock1_s'      => array( 'brand', 'کارت نمونه ۱ — برچسب', 'در حال انجام', 'line' ),
			'mock2_t'      => array( 'brand', 'کارت نمونه ۲ — عنوان', 'کد رهگیری ثبت شد', 'line' ),
			'mock2_s'      => array( 'brand', 'کارت نمونه ۲ — برچسب', 'تحویل به پست', 'line' ),
			'mock3_t'      => array( 'brand', 'کارت نمونه ۳ — عنوان', 'تحویل نهایی', 'line' ),
			'mock3_s'      => array( 'brand', 'کارت نمونه ۳ — برچسب', 'تکمیل شده', 'line' ),
			'back_link'    => array( 'brand', 'پیوند بازگشت به سایت (بالای فرم)', 'بازگشت به سایت ←', 'line' ),
			// ورود
			'login_title'  => array( 'login', 'عنوان ورود', 'ورود به پنل تامین‌کننده', 'line' ),
			'login_sub'    => array( 'login', 'زیرعنوان ورود', 'با نام کاربری و گذرواژه‌ای که دارید وارد شوید.', 'text' ),
			'lbl_user'     => array( 'login', 'برچسب نام کاربری', 'نام کاربری', 'line' ),
			'lbl_pass'     => array( 'login', 'برچسب گذرواژه', 'گذرواژه', 'line' ),
			'login_btn'    => array( 'login', 'دکمهٔ ورود', 'ورود به پنل', 'line' ),
			'login_note'   => array( 'login', 'یادداشت زیر فرم (فراموشی گذرواژه)', 'گذرواژه را فراموش کرده‌اید؟ با پشتیبانی دستیار شاپ تماس بگیرید تا گذرواژهٔ جدید ساخته شود.', 'text' ),
			'login_alt'    => array( 'login', 'متن پایین ورود (قبل از پیوند)', 'هنوز تامین‌کننده نیستید؟', 'line' ),
			'login_alt_l'  => array( 'login', 'پیوند پایین ورود', 'ثبت‌نام کنید', 'line' ),
			// ثبت‌نام — عنوان‌ها
			'tab_login'    => array( 'reg', 'تب «ورود»', 'ورود', 'line' ),
			'tab_register' => array( 'reg', 'تب «ثبت‌نام»', 'ثبت‌نام', 'line' ),
			'reg_title'    => array( 'reg', 'عنوان ثبت‌نام', 'ثبت‌نام تامین‌کننده', 'line' ),
			'reg_sub'      => array( 'reg', 'زیرعنوان ثبت‌نام', 'در چهار مرحلهٔ کوتاه درخواستت را بفرست؛ مرکز بررسی می‌کند و نتیجه را اعلام می‌کند.', 'text' ),
			'reg_alt'      => array( 'reg', 'متن پایین ثبت‌نام (قبل از پیوند)', 'حساب دارید؟', 'line' ),
			'reg_alt_l'    => array( 'reg', 'پیوند پایین ثبت‌نام', 'وارد شوید', 'line' ),
			'reg_closed'   => array( 'reg', 'پیام وقتی ثبت‌نام بسته است', 'ثبت‌نام تامین‌کننده فعلاً بسته است.', 'text' ),
			// مراحل و دکمه‌ها
			'step1'        => array( 'steps', 'نام مرحلهٔ ۱', 'هویت', 'line' ),
			'step2'        => array( 'steps', 'نام مرحلهٔ ۲', 'تماس و نشانی', 'line' ),
			'step3'        => array( 'steps', 'نام مرحلهٔ ۳', 'فعالیت', 'line' ),
			'step4'        => array( 'steps', 'نام مرحلهٔ ۴', 'حساب کاربری', 'line' ),
			'btn_next'     => array( 'steps', 'دکمهٔ ادامه', 'ادامه', 'line' ),
			'btn_back'     => array( 'steps', 'دکمهٔ مرحلهٔ قبل', 'مرحلهٔ قبل', 'line' ),
			'btn_submit'   => array( 'steps', 'دکمهٔ ارسال درخواست', 'ارسال درخواست ثبت‌نام', 'line' ),
			'btn_resubmit' => array( 'steps', 'دکمهٔ ارسال مجدد (پس از رد)', 'اصلاح و ارسال مجدد', 'line' ),
			'btn_sending'  => array( 'steps', 'متن دکمه هنگام ارسال', 'در حال ارسال…', 'line' ),
			// مرحله ۱
			'lbl_type'     => array( 'f1', 'برچسب نوع همکاری', 'نوع همکاری', 'line' ),
			'type_real'    => array( 'f1', 'گزینهٔ حقیقی', 'شخص حقیقی', 'line' ),
			'type_real_s'  => array( 'f1', 'توضیح گزینهٔ حقیقی', 'با کد ملی', 'line' ),
			'type_legal'   => array( 'f1', 'گزینهٔ حقوقی', 'شخص حقوقی', 'line' ),
			'type_legal_s' => array( 'f1', 'توضیح گزینهٔ حقوقی', 'شرکت، با شناسهٔ ملی', 'line' ),
			'lbl_name'     => array( 'f1', 'برچسب نام فروشگاه/شرکت', 'نام فروشگاه / شرکت', 'line' ),
			'lbl_contact'  => array( 'f1', 'برچسب فرد پاسخگو', 'نام و نام‌خانوادگی فرد پاسخگو', 'line' ),
			'lbl_birth'    => array( 'f1', 'برچسب تاریخ تولد', 'تاریخ تولد (شمسی)', 'line' ),
			'lbl_nid_real' => array( 'f1', 'برچسب کد ملی (حقیقی)', 'کد ملی', 'line' ),
			'lbl_nid_legal'=> array( 'f1', 'برچسب شناسهٔ ملی (حقوقی)', 'شناسهٔ ملی شرکت', 'line' ),
			'hint_nid'     => array( 'f1', 'راهنمای کد/شناسهٔ ملی', 'برای احراز هویت و قرارداد؛ نزد مرکز محفوظ می‌ماند.', 'text' ),
			// مرحله ۲ و ۳
			'lbl_mobile'   => array( 'f2', 'برچسب موبایل', 'شماره موبایل', 'line' ),
			'hint_mobile'  => array( 'f2', 'راهنمای موبایل', 'نتیجهٔ بررسی به این شماره پیامک می‌شود.', 'text' ),
			'lbl_city'     => array( 'f2', 'برچسب شهر', 'شهر', 'line' ),
			'lbl_addr'     => array( 'f2', 'برچسب نشانی', 'نشانی کامل (محل انبار / کسب‌وکار)', 'line' ),
			'lbl_about'    => array( 'f2', 'برچسب فعالیت', 'چه کالاهایی تامین می‌کنید؟', 'line' ),
			'hint_about'   => array( 'f2', 'راهنمای فعالیت', 'دسته‌ها، برندها، حجم موجودی و تجربهٔ فروش را کوتاه بنویسید.', 'text' ),
			'lbl_link'     => array( 'f2', 'برچسب وب‌سایت', 'وب‌سایت یا صفحهٔ اینستاگرام', 'line' ),
			'opt_tag'      => array( 'f2', 'برچسب «اختیاری»', '(اختیاری)', 'line' ),
			// مرحله ۴
			'lbl_user_new' => array( 'f4', 'برچسب نام کاربری', 'نام کاربری (لاتین)', 'line' ),
			'hint_user'    => array( 'f4', 'راهنمای نام کاربری', '۴ تا ۳۰ نویسه: حروف لاتین، رقم و _ . -', 'text' ),
			'lbl_email'    => array( 'f4', 'برچسب ایمیل', 'ایمیل', 'line' ),
			'lbl_pass_new' => array( 'f4', 'برچسب گذرواژه', 'گذرواژه', 'line' ),
			'lbl_pass2'    => array( 'f4', 'برچسب تکرار گذرواژه', 'تکرار گذرواژه', 'line' ),
			'terms_link'   => array( 'f4', 'متن پیوند قوانین', 'قوانین و قرارداد همکاری', 'line' ),
			'terms_rest'   => array( 'f4', 'متن پذیرش قوانین (بعد از پیوند)', 'را خوانده‌ام و می‌پذیرم. پذیرش با تاریخ، نسخه و نشانی شبکه ثبت می‌شود.', 'text' ),
			// وضعیت
			'st_pend_t'    => array( 'status', 'عنوان «در صف بررسی»', 'درخواست شما در صف بررسی است', 'line' ),
			'st_pend_x'    => array( 'status', 'متن «در صف بررسی»', 'نتیجه با ایمیل (و در صورت فعال‌بودن پیامک) اعلام می‌شود. می‌توانید بعداً با همین نام کاربری دوباره وارد شوید؛ تا زمان تأیید، امکان ثبت محصول و دریافت سفارش ندارید.', 'text' ),
			'st_rej_t'     => array( 'status', 'عنوان «تأیید نشد»', 'درخواست تأیید نشد', 'line' ),
			'st_reason'    => array( 'status', 'برچسب دلیل مرکز', 'دلیل مرکز', 'line' ),
			'st_resub'     => array( 'status', 'متن بالای فرم اصلاح', 'مشخصات را اصلاح کن و دوباره بفرست.', 'text' ),
			'tl1'          => array( 'status', 'مرحلهٔ ۱ خط زمانی', 'ثبت درخواست', 'line' ),
			'tl2'          => array( 'status', 'مرحلهٔ ۲ خط زمانی', 'بررسی مرکز', 'line' ),
			'tl2_wait'     => array( 'status', 'زیرنویس مرحلهٔ ۲ (در حال بررسی)', 'در حال بررسی', 'line' ),
			'tl2_bad'      => array( 'status', 'زیرنویس مرحلهٔ ۲ (رد شده)', 'نیاز به اصلاح', 'line' ),
			'tl3'          => array( 'status', 'مرحلهٔ ۳ خط زمانی', 'فعال‌سازی پنل', 'line' ),
			'tl3_sub'      => array( 'status', 'زیرنویس مرحلهٔ ۳', 'پس از تأیید', 'line' ),
			'sum_name'     => array( 'status', 'برچسب خلاصه: نام', 'فروشگاه / شرکت', 'line' ),
			'sum_mobile'   => array( 'status', 'برچسب خلاصه: موبایل', 'موبایل', 'line' ),
			'btn_logout'   => array( 'status', 'دکمهٔ خروج', 'خروج از حساب', 'line' ),
			// اعتبارسنجی مرورگر
			'js_req'       => array( 'js', 'فیلد الزامی', 'این فیلد الزامی است.', 'line' ),
			'js_chk'       => array( 'js', 'پذیرش قوانین الزامی', 'برای ادامه باید قوانین را بپذیرید.', 'line' ),
			'js_min'       => array( 'js', 'حداقل نویسه', 'حداقل {n} نویسه وارد کنید.', 'line' ),
			'js_mobile'    => array( 'js', 'موبایل نامعتبر', 'شماره موبایل معتبر نیست (مثال: 09123456789).', 'line' ),
			'js_nid_real'  => array( 'js', 'کد ملی نامعتبر', 'کد ملی معتبر نیست.', 'line' ),
			'js_nid_legal' => array( 'js', 'شناسهٔ ملی نامعتبر', 'شناسهٔ ملی باید ۱۱ رقم باشد.', 'line' ),
			'js_birth'     => array( 'js', 'تاریخ تولد نامعتبر', 'تاریخ تولد معتبر نیست (مثال: 1370/05/21).', 'line' ),
			'js_email'     => array( 'js', 'ایمیل نامعتبر', 'ایمیل معتبر نیست.', 'line' ),
			'js_user'      => array( 'js', 'نام کاربری نامعتبر', 'نام کاربری ۴ تا ۳۰ نویسه از حروف لاتین، رقم و _ . - باشد.', 'line' ),
			'js_pass'      => array( 'js', 'گذرواژه کوتاه', 'گذرواژه حداقل ۸ نویسه باشد.', 'line' ),
			'js_match'     => array( 'js', 'تکرار گذرواژه', 'تکرار گذرواژه یکسان نیست.', 'line' ),
			'js_url'       => array( 'js', 'نشانی وب نامعتبر', 'نشانی باید با http یا https شروع شود.', 'line' ),
			// خطاهای سرور
			'e_su_nonce'      => array( 'err', 'نشست منقضی', 'نشست فرم منقضی شده؛ صفحه را تازه کنید و دوباره بفرستید.', 'text' ),
			'e_su_spam'       => array( 'err', 'رد شدن (ربات)', 'درخواست شما پذیرفته نشد.', 'text' ),
			'e_su_closed'     => array( 'err', 'ثبت‌نام بسته', 'ثبت‌نام تامین‌کننده فعلاً بسته است.', 'text' ),
			'e_su_rate'       => array( 'err', 'تلاش زیاد', 'تعداد تلاش‌ها زیاد بود؛ یک ساعت دیگر دوباره امتحان کنید.', 'text' ),
			'e_su_name'       => array( 'err', 'نام فروشگاه', 'نام فروشگاه/شرکت را وارد کنید.', 'text' ),
			'e_su_contact'    => array( 'err', 'فرد پاسخگو', 'نام و نام‌خانوادگی فرد پاسخگو را وارد کنید.', 'text' ),
			'e_su_mobile'     => array( 'err', 'موبایل نامعتبر', 'شماره موبایل معتبر نیست (مثال: 09123456789).', 'text' ),
			'e_su_mobile_dup' => array( 'err', 'موبایل تکراری', 'این شماره موبایل قبلاً ثبت شده است.', 'text' ),
			'e_su_nid'        => array( 'err', 'کد/شناسهٔ ملی', 'کد ملی (۱۰ رقم معتبر) یا شناسهٔ ملی شرکت (۱۱ رقم) درست نیست.', 'text' ),
			'e_su_birth'      => array( 'err', 'تاریخ تولد', 'تاریخ تولد معتبر نیست (مثال: 1370/05/21).', 'text' ),
			'e_su_city'       => array( 'err', 'شهر و نشانی', 'شهر و نشانی کامل را وارد کنید.', 'text' ),
			'e_su_about'      => array( 'err', 'فعالیت', 'توضیح کوتاهی دربارهٔ کالاهایی که تامین می‌کنید بنویسید (حداقل ۱۰ نویسه).', 'text' ),
			'e_su_user'       => array( 'err', 'نام کاربری نامعتبر', 'نام کاربری ۴ تا ۳۰ نویسه از حروف لاتین، رقم و _ . - باشد.', 'text' ),
			'e_su_user_dup'   => array( 'err', 'نام کاربری تکراری', 'این نام کاربری قبلاً گرفته شده است.', 'text' ),
			'e_su_email'      => array( 'err', 'ایمیل نامعتبر', 'ایمیل معتبر نیست.', 'text' ),
			'e_su_email_dup'  => array( 'err', 'ایمیل تکراری', 'این ایمیل قبلاً ثبت شده است.', 'text' ),
			'e_su_pass'       => array( 'err', 'گذرواژه کوتاه', 'گذرواژه حداقل ۸ نویسه باشد.', 'text' ),
			'e_su_pass2'      => array( 'err', 'تکرار گذرواژه', 'تکرار گذرواژه یکسان نیست.', 'text' ),
			'e_su_terms'      => array( 'err', 'پذیرش قوانین', 'برای ثبت‌نام باید قوانین همکاری را بپذیرید.', 'text' ),
			'e_su_fail'       => array( 'err', 'خطای عمومی', 'ثبت‌نام انجام نشد؛ دوباره تلاش کنید.', 'text' ),
			'st_none_t'    => array( 'status', 'عنوان «درخواستی پیدا نشد»', 'درخواستی پیدا نشد', 'line' ),
			'st_none_x'    => array( 'status', 'متن «درخواستی پیدا نشد»', 'برای این حساب درخواستی ثبت نشده؛ با پشتیبانی تماس بگیرید.', 'text' ),
			'str_1'        => array( 'f4', 'قدرت گذرواژه: ضعیف', 'ضعیف', 'line' ),
			'str_2'        => array( 'f4', 'قدرت گذرواژه: متوسط', 'متوسط', 'line' ),
			'str_3'        => array( 'f4', 'قدرت گذرواژه: خوب', 'خوب', 'line' ),
			'str_4'        => array( 'f4', 'قدرت گذرواژه: قوی', 'قوی', 'line' ),
			'ph_nid_real'  => array( 'f1', 'نمونهٔ داخل فیلد کد ملی', '۱۰ رقم', 'line' ),
			'ph_nid_legal' => array( 'f1', 'نمونهٔ داخل فیلد شناسهٔ ملی', '۱۱ رقم', 'line' ),
			// پنل بعد از ورود
			'panel_title'  => array( 'panel', 'عنوان سربرگ پنل', 'پنل تامین‌کننده', 'line' ),
			'panel_sub'    => array( 'panel', 'زیرعنوان سربرگ (اختیاری)', '', 'line' ),
			'nav_brand'    => array( 'panel', 'نام کنار آیکن منو', 'دستیار شاپ', 'line' ),
			'nav_g1'       => array( 'panel', 'گروه منو ۱', 'نمای کلی', 'line' ),
			'nav_g2'       => array( 'panel', 'گروه منو ۲', 'کار روزانه', 'line' ),
			'nav_g3'       => array( 'panel', 'گروه منو ۳', 'مالی', 'line' ),
			'nav_home'     => array( 'panel', 'پیوند بازگشت به سایت', 'بازگشت به سایت', 'line' ),
			'nav_logout'   => array( 'panel', 'پیوند خروج', 'خروج از حساب', 'line' ),
			// ورود با کد پیامکی
			'lm_pw'        => array( 'otp', 'تب «گذرواژه»', 'با گذرواژه', 'line' ),
			'lm_otp'       => array( 'otp', 'تب «کد پیامکی»', 'با کد پیامکی', 'line' ),
			'otp_sub'      => array( 'otp', 'توضیح فرم کد پیامکی', 'شمارهٔ موبایل ثبت‌نام‌شده را وارد کنید تا کد ورود برایتان پیامک شود.', 'text' ),
			'lbl_mobile'   => array( 'otp', 'برچسب موبایل', 'شمارهٔ موبایل', 'line' ),
			'otp_send'     => array( 'otp', 'دکمهٔ دریافت کد', 'دریافت کد ورود', 'line' ),
			'otp_sent_x'   => array( 'otp', 'توضیح مرحلهٔ وارد کردن کد ({m} = شماره)', 'کد ۵ رقمی به {m} پیامک شد. آن را اینجا وارد کنید.', 'text' ),
			'lbl_code'     => array( 'otp', 'برچسب کد', 'کد تأیید', 'line' ),
			'otp_verify'   => array( 'otp', 'دکمهٔ تأیید کد', 'تأیید و ورود', 'line' ),
			'otp_change'   => array( 'otp', 'پیوند تغییر شماره', 'شمارهٔ دیگری دارم / کد نرسید', 'line' ),
			// پیام‌های بالای ورود
			'm_welcome'    => array( 'msg', 'ورود موفق', 'خوش آمدید — ورود موفق بود.', 'text' ),
			'm_bad'        => array( 'msg', 'ورود ناموفق', 'نام کاربری یا گذرواژه اشتباه است — یا نشست شما منقضی شده؛ دوباره وارد شوید.', 'text' ),
			'm_otp_sent'   => array( 'msg', 'کد پیامک شد', 'پیامک کد تأیید ارسال شد.', 'text' ),
			'm_otp_bad'    => array( 'msg', 'کد نادرست', 'کد واردشده درست نیست.', 'text' ),
			'm_otp_expired' => array( 'msg', 'کد منقضی', 'کد منقضی شده است؛ دوباره «دریافت کد» را بزنید.', 'text' ),
			'm_otp_nouser' => array( 'msg', 'شماره پیدا نشد', 'حسابی با این شماره پیدا نشد؛ شمارهٔ ثبت‌نام را وارد کنید یا ثبت‌نام کنید.', 'text' ),
			'm_bye'        => array( 'msg', 'خروج', 'از پنل خارج شدید.', 'text' ),
			'm_unlink'     => array( 'msg', 'حساب بدون تامین‌کننده', 'حساب شما فعال است ولی هنوز به هیچ تامین‌کننده‌ای پیوند نشده — با مرکز تماس بگیرید.', 'text' ),
			'm_su_ok'      => array( 'msg', 'ثبت درخواست موفق', 'درخواست ثبت‌نام شما ثبت شد و در صف بررسی مرکز است. نتیجه به ایمیل (و در صورت فعال‌بودن پیامک) شما اعلام می‌شود.', 'text' ),
			'm_su_resent'  => array( 'msg', 'ارسال مجدد', 'درخواست اصلاح‌شده دوباره برای مرکز ارسال شد.', 'text' ),
		);
		return $d;
	}

	protected static function saved() {
		if ( null === self::$saved ) {
			$s = get_option( self::OPT, array() );
			self::$saved = is_array( $s ) ? $s : array();
		}
		return self::$saved;
	}

	/** متن مؤثر یک کلید (ذخیره‌شده یا پیش‌فرض) */
	public static function t( $key ) {
		$defs = self::defs();
		if ( ! isset( $defs[ $key ] ) ) { return ''; }
		$s = self::saved();
		if ( isset( $s[ $key ] ) && '' !== trim( (string) $s[ $key ] ) ) { return (string) $s[ $key ]; }
		return (string) $defs[ $key ][2];
	}

	/** برای کلیدهای نوع lines: آرایهٔ خط‌ها */
	public static function lines( $key ) {
		$out = array();
		foreach ( preg_split( '/\r?\n/', self::t( $key ) ) as $l ) {
			$l = trim( $l );
			if ( '' !== $l ) { $out[] = $l; }
		}
		return $out;
	}

	/** پیام‌های اعتبارسنجی مرورگر → آرایه برای JS */
	public static function js_map() {
		$m = array();
		foreach ( self::defs() as $k => $d ) {
			if ( 'js' === $d[0] ) { $m[ substr( $k, 3 ) ] = self::t( $k ); }
		}
		return $m;
	}

	/* ------------------------------------------------------------------
	 * صفحهٔ مدیریت
	 * ---------------------------------------------------------------- */

	public static function boot() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 18 );
		add_action( 'admin_post_dsupp_texts_save', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_dsupp_texts_reset', array( __CLASS__, 'handle_reset' ) );
	}

	public static function menu() {
		global $menu;
		$exists = false;
		foreach ( (array) $menu as $m ) {
			if ( isset( $m[2] ) && 'dastyar' === $m[2] ) { $exists = true; break; }
		}
		add_submenu_page( $exists ? 'dastyar' : 'edit.php?post_type=product', 'متن‌های ورود و ثبت‌نام تامین‌کننده', ( $exists ? '🏭 ' : '' ) . 'متن‌های ورود/ثبت‌نام', self::CAP, 'dsupp-texts', array( __CLASS__, 'page' ) );
	}

	public static function page() {
		if ( ! current_user_can( self::CAP ) ) { wp_die( 'دسترسی غیرمجاز' ); }
		$saved = self::saved();
		$m     = isset( $_GET['dsupp_m'] ) ? sanitize_key( wp_unslash( $_GET['dsupp_m'] ) ) : ''; // phpcs:ignore
		echo '<div class="wrap" dir="rtl"><style>.dst .box{background:#fff;border:1px solid #dcdcde;border-radius:10px;padding:6px 18px 14px;margin:14px 0;max-width:980px}.dst .box h2{font-size:15px;margin:12px 0}.dst .r{display:grid;grid-template-columns:230px 1fr;gap:6px 14px;align-items:start;padding:8px 0;border-top:1px solid #f0f0f1}.dst .r:first-of-type{border-top:0}.dst label{font-weight:600;padding-top:6px}.dst input[type=text],.dst textarea{width:100%}.dst .dflt{color:#8c8f94;font-size:11.5px;margin-top:3px}@media(max-width:782px){.dst .r{grid-template-columns:1fr}}</style><div class="dst">';
		echo '<h1>متن‌های صفحهٔ ورود و ثبت‌نام تامین‌کننده</h1>';
		if ( 'saved' === $m ) { echo '<div class="notice notice-success is-dismissible"><p>متن‌ها ذخیره شد.</p></div>'; }
		if ( 'reset' === $m ) { echo '<div class="notice notice-success is-dismissible"><p>همهٔ متن‌ها به پیش‌فرض برگشت.</p></div>'; }
		echo '<p class="description" style="max-width:900px">هر فیلد را که خالی بگذارید، متن پیش‌فرض نمایش داده می‌شود (زیر هر فیلد دیده می‌شود). HTML پذیرفته نمی‌شود. در بخش اعتبارسنجی، <code>{n}</code> جای عدد می‌نشیند.</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'dsupp_texts_save' );
		echo '<input type="hidden" name="action" value="dsupp_texts_save">';
		foreach ( self::groups() as $gid => $gl ) {
			echo '<div class="box"><h2>' . esc_html( $gl ) . '</h2>';
			foreach ( self::defs() as $k => $d ) {
				if ( $d[0] !== $gid ) { continue; }
				$val = isset( $saved[ $k ] ) ? (string) $saved[ $k ] : '';
				echo '<div class="r"><label for="t_' . esc_attr( $k ) . '">' . esc_html( $d[1] ) . '</label><div>';
				if ( 'line' === $d[3] ) {
					echo '<input type="text" id="t_' . esc_attr( $k ) . '" name="dt[' . esc_attr( $k ) . ']" value="' . esc_attr( $val ) . '" placeholder="' . esc_attr( $d[2] ) . '">';
				} else {
					echo '<textarea id="t_' . esc_attr( $k ) . '" name="dt[' . esc_attr( $k ) . ']" rows="' . ( 'lines' === $d[3] ? 5 : 2 ) . '" placeholder="' . esc_attr( $d[2] ) . '">' . esc_textarea( $val ) . '</textarea>';
				}
				echo '<div class="dflt">پیش‌فرض: ' . esc_html( str_replace( "\n", ' ⏎ ', $d[2] ) ) . '</div></div></div>';
			}
			echo '</div>';
		}
		echo '<p><button class="button button-primary button-hero">ذخیرهٔ متن‌ها</button></p></form>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" onsubmit="return confirm(\'همهٔ متن‌ها به پیش‌فرض برگردد؟\')">';
		wp_nonce_field( 'dsupp_texts_reset' );
		echo '<input type="hidden" name="action" value="dsupp_texts_reset"><button class="button">بازنشانی همهٔ متن‌ها به پیش‌فرض</button></form>';
		echo '</div></div>';
	}

	public static function handle_save() {
		if ( ! current_user_can( self::CAP ) ) { wp_die( 'دسترسی غیرمجاز' ); }
		check_admin_referer( 'dsupp_texts_save' );
		$in  = isset( $_POST['dt'] ) && is_array( $_POST['dt'] ) ? wp_unslash( $_POST['dt'] ) : array(); // phpcs:ignore
		$out = array();
		foreach ( self::defs() as $k => $d ) {
			if ( ! isset( $in[ $k ] ) ) { continue; }
			$v = 'line' === $d[3] ? sanitize_text_field( (string) $in[ $k ] ) : sanitize_textarea_field( (string) $in[ $k ] );
			$v = trim( $v );
			if ( '' === $v || $v === trim( (string) $d[2] ) ) { continue; } // فقط تفاوت‌ها ذخیره می‌شود
			$out[ $k ] = mb_substr( $v, 0, 1200 );
		}
		update_option( self::OPT, $out, false );
		wp_safe_redirect( add_query_arg( array( 'page' => 'dsupp-texts', 'dsupp_m' => 'saved' ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function handle_reset() {
		if ( ! current_user_can( self::CAP ) ) { wp_die( 'دسترسی غیرمجاز' ); }
		check_admin_referer( 'dsupp_texts_reset' );
		delete_option( self::OPT );
		wp_safe_redirect( add_query_arg( array( 'page' => 'dsupp-texts', 'dsupp_m' => 'reset' ), admin_url( 'admin.php' ) ) );
		exit;
	}
}
