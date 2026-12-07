<?php
/**
 * Plugin Name:       Dastyar Support Reports — گزارشات پشتیبانی
 * Description:       دفتر گزارشات پشتیبانی دستیار شاپ: ثبت دستی گزارش مشتری (نام، سایت/فروشگاه، تاریخ، پاسخ پشتیبان، دسته‌بندی) با جستجو و فیلتر تاریخ و دسته. به‌صورت تب جدید در کنسول پشتیبان دستیار.
 * Version:           1.1.0
 * Author:            Dastyar Shop
 * Requires PHP:      7.4
 * Text Domain:       dastyar-support-reports
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'DSR_VERSION', '1.1.0' );
define( 'DSR_SLUG', 'dastyar-support-reports' );

require_once __DIR__ . '/includes/class-dsr.php';

register_activation_hook( __FILE__, array( 'DSR', 'install' ) );
DSR::boot();
