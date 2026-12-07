<?php
/**
 * قالب برگه «پنل فروشنده — تمام‌صفحه» (v1.13.8، طرح «ریل سبز جنگلی»)
 *
 * دقیقاً مثل قالب مستقل «پنل عملیات» (templates/staff-ops.php): عمداً
 * get_header()/get_footer() قالب فعال سایت صدا زده نمی‌شود تا منو/سایدبار/فوتر
 * قالب سایت وارد پنل فروشنده نشود — فقط wp_head/wp_footer برای سازگاری با
 * افزونه‌های دیگر (آنالیتیکس، پیکسل و غیره) حفظ شده است. تمام استایل/اسکریپت
 * پنل (شامل دارک‌مود زنده) از خودِ کدکوتاه [dastyar_vendor_panel] می‌آید.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php wp_head(); ?>
<style>html,body{margin:0;padding:0;background:var(--dvp-bg,#f6f7fa)}body{direction:rtl}.dvp-fullpage-pad{padding:22px 18px 40px;max-width:1280px;margin:0 auto}</style>
</head>
<body <?php body_class( 'dastyar-vendor-panel-page' ); ?>>
<?php
if ( class_exists( 'Dastyar_Panel_Front' ) ) {
	// v1.13.11 — سایدبار/محتوا تا لبه واقعی مرورگر کشیده می‌شود (بدون حداکثر-عرض/حاشیه جاسازی‌شده)
	Dastyar_Panel_Front::$is_fullpage = true;
	echo do_shortcode( '[dastyar_vendor_panel]' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- خروجی کنترل‌شده داخلی
} else {
	echo '<div class="dvp-fullpage-pad">';
	the_content();
	echo '</div>';
}
?>
<?php wp_footer(); ?>
</body>
</html>
