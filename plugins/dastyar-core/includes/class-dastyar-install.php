<?php
/**
 * نصب، جداول اختصاصی، نقش فروشنده، محصول شارژ کیف پول
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Dastyar_Install {

	/**
	 * بر اساس قانون پروژه: قبل از ساخت جدول بررسی شد که WP/WC معادل ندارند.
	 * جدول ۱: لاگ درخواست‌های API (هسته وردپرس جدول لاگ ندارد)
	 * جدول ۲: تراکنش‌های کیف پول (ووکامرس کیف پول داخلی ندارد)
	 */
	public static function tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$wpdb->prefix}dastyar_api_logs (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			vendor_id bigint(20) unsigned NOT NULL DEFAULT 0,
			route varchar(190) NOT NULL DEFAULT '',
			method varchar(10) NOT NULL DEFAULT '',
			ip varchar(45) NOT NULL DEFAULT '',
			status smallint(5) NOT NULL DEFAULT 0,
			message text NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY vendor_id (vendor_id),
			KEY created_at (created_at)
		) $charset;

		CREATE TABLE {$wpdb->prefix}dastyar_wallet_txns (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL,
			type varchar(10) NOT NULL DEFAULT 'credit',
			amount decimal(19,4) NOT NULL DEFAULT 0,
			balance_after decimal(19,4) NOT NULL DEFAULT 0,
			ref_order_id bigint(20) unsigned NOT NULL DEFAULT 0,
			description varchar(500) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY user_id (user_id),
			KEY created_at (created_at)
		) $charset;

		CREATE TABLE {$wpdb->prefix}dastyar_webhook_log (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			vendor_id bigint(20) unsigned NOT NULL DEFAULT 0,
			event varchar(60) NOT NULL DEFAULT '',
			payload text NULL,
			code varchar(190) NOT NULL DEFAULT '',
			attempts smallint(5) NOT NULL DEFAULT 0,
			status varchar(10) NOT NULL DEFAULT 'queued',
			next_try datetime NOT NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY vendor_id (vendor_id),
			KEY status (status),
			KEY next_try (next_try)
		) $charset;

		CREATE TABLE {$wpdb->prefix}dastyar_subscriptions (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL,
			type varchar(30) NOT NULL DEFAULT '',
			plan_key varchar(40) NOT NULL DEFAULT '',
			price decimal(19,4) NOT NULL DEFAULT 0,
			started_at datetime NOT NULL,
			expires_at datetime NOT NULL,
			status varchar(12) NOT NULL DEFAULT 'active',
			reminded_at datetime NULL DEFAULT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY user_id (user_id),
			KEY type (type),
			KEY status (status),
			KEY expires_at (expires_at)
		) $charset;

		CREATE TABLE {$wpdb->prefix}dastyar_storefronts (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL,
			slug varchar(80) NOT NULL DEFAULT '',
			shop_name varchar(190) NOT NULL DEFAULT '',
			brand_color varchar(9) NOT NULL DEFAULT '#17a16d',
			status varchar(10) NOT NULL DEFAULT 'inactive',
			reviewed_at datetime NULL DEFAULT NULL,
			admin_note varchar(255) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY user_id (user_id),
			UNIQUE KEY slug (slug)
		) $charset;

		CREATE TABLE {$wpdb->prefix}dastyar_storefront_products (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			storefront_id bigint(20) unsigned NOT NULL,
			product_id bigint(20) unsigned NOT NULL,
			margin_type varchar(10) NOT NULL DEFAULT 'percent',
			margin_value decimal(19,4) NOT NULL DEFAULT 0,
			enabled tinyint(1) NOT NULL DEFAULT 1,
			PRIMARY KEY  (id),
			UNIQUE KEY sf_product (storefront_id,product_id),
			KEY product_id (product_id)
		) $charset;

		CREATE TABLE {$wpdb->prefix}dastyar_vendor_stock (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			vendor_id bigint(20) unsigned NOT NULL,
			product_id bigint(20) unsigned NOT NULL,
			qty_total int(10) unsigned NOT NULL DEFAULT 0,
			qty_remaining int(10) unsigned NOT NULL DEFAULT 0,
			unit_price decimal(19,4) NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY vendor_product (vendor_id,product_id),
			KEY qty_remaining (qty_remaining)
		) $charset;

		CREATE TABLE {$wpdb->prefix}dastyar_service_assignments (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			subscription_id bigint(20) unsigned NOT NULL,
			vendor_id bigint(20) unsigned NOT NULL,
			staff_user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			note varchar(500) NOT NULL DEFAULT '',
			assigned_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY subscription_id (subscription_id),
			KEY vendor_id (vendor_id)
		) $charset;";

		dbDelta( $sql );
	}

	/** نقش کاربری فروشنده — User جدید نمی‌سازیم، فقط Role اضافه می‌کنیم */
	public static function role() {
		add_role(
			'dastyar_vendor',
			'فروشنده دستیار',
			array( 'read' => true )
		);
	}

	/**
	 * محصول مخفی «شارژ کیف پول» — برای استفاده از درگاه‌های استاندارد WooCommerce جهت شارژ کیف پول.
	 */
	public static function charge_product() {
		if ( (int) get_option( 'dastyar_charge_product_id' ) ) {
			return;
		}
		if ( ! class_exists( 'WC_Product_Simple' ) ) {
			return;
		}
		$p = new WC_Product_Simple();
		$p->set_name( 'شارژ کیف پول دستیار' );
		$p->set_status( 'private' );
		$p->set_catalog_visibility( 'hidden' );
		$p->set_virtual( true );
		$p->set_regular_price( 1000 );
		$p->set_price( 1000 );
		$p->save();
		update_option( 'dastyar_charge_product_id', $p->get_id() );
	}

	/** زمان‌بندی کرون اختصاصی ۵ دقیقه‌ای */
	public static function schedules( $schedules ) {
		if ( ! isset( $schedules['dastyar_five_minutes'] ) ) {
			$schedules['dastyar_five_minutes'] = array(
				'interval' => 300,
				'display'  => 'هر ۵ دقیقه (دستیار)',
			);
		}
		return $schedules;
	}

	public static function install() {
		self::tables();
		self::role();
		self::charge_product();
		// پیش‌فرض متن قوانین عودت (فقط اگر هنوز چیزی ذخیره نشده) — قابل ویرایش در وضعیت و تنظیمات
		if ( false === get_option( 'dastyar_rma_rules', false ) ) {
			add_option( 'dastyar_rma_rules', 'کالا تا ۴۸ ساعت پس از تحویل، در صورت سالم بودن و نداشتن خسارت، قابل عودت است. پس از ثبت گزارش توسط فروشنده، تیم دستیار شاپ درخواست را بررسی می‌کند. در صورت تایید عودت، کالا باید به آدرس انبار اعلام‌شده ارسال شود. هزینه ارسال عودتی طبق قوانین و بر اساس مقصر تعیین می‌شود.' );
		}
		Dastyar_MyAccount::add_endpoints();
		Dastyar_Suggestions::register_cpt(); // ثبت CPT قبل از flush
		Dastyar_Rma::register_cpt(); // ثبت CPT مرجوعی‌ها قبل از flush
		if ( ! wp_next_scheduled( 'dastyar_push_process' ) ) {
			wp_schedule_event( time() + 300, 'dastyar_five_minutes', 'dastyar_push_process' );
		}
		if ( ! wp_next_scheduled( 'dastyar_webhook_retry' ) ) {
			wp_schedule_event( time() + 300, 'dastyar_five_minutes', 'dastyar_webhook_retry' );
		}
		flush_rewrite_rules();
		update_option( 'dastyar_core_version', DASTYAR_CORE_VERSION );
	}

	/**
	 * ارتقای نصب‌های موجود (v1.12.0): جدول‌ها + زمان‌بندی‌های جاافتاده — یک مقایسه ارزان در هر ریکوئست
	 */
	public static function maybe_upgrade() {
		if ( (string) get_option( 'dastyar_core_version', '' ) === (string) DASTYAR_CORE_VERSION ) {
			return;
		}
		self::tables();
		if ( ! wp_next_scheduled( 'dastyar_webhook_retry' ) ) {
			wp_schedule_event( time() + 300, 'dastyar_five_minutes', 'dastyar_webhook_retry' );
		}
		// v1.13.0 — endpoint های جدید My Account («فروشگاه اختصاصی»/«بسته‌های پیشنهادی»/«انبار مجازی»)
		// و رول بازنویسی /shop/{slug} تازه اضافه شده‌اند؛ بدون فلاش، ۴۰۴ می‌دهند تا اولین فلاش دستی.
		add_action( 'wp_loaded', 'flush_rewrite_rules' );

		// v1.13.8 — نصب‌های موجود: برگه پنل فروشنده که از قبل ساخته شده، اگر قالب سفارشی
		// نداشته باشد (یعنی هنوز داخل کروم قالب سایت است)، به قالب تمام‌صفحه ارتقا می‌یابد
		// تا طرح «ریل سبز جنگلی» به‌صورت مستقل و بدون هدر/فوتر قالب نمایش داده شود.
		if ( class_exists( 'Dastyar_Panel_Settings' ) && class_exists( 'Dastyar_Panel_Front' ) ) {
			$panel_page_id = (int) Dastyar_Panel_Settings::get( 'panel_page', 0 );
			if ( $panel_page_id && 'publish' === get_post_status( $panel_page_id ) ) {
				$cur_tpl = get_post_meta( $panel_page_id, '_wp_page_template', true );
				if ( '' === (string) $cur_tpl || 'default' === $cur_tpl ) {
					update_post_meta( $panel_page_id, '_wp_page_template', Dastyar_Panel_Front::TPL_SLUG );
				}
			}
		}

		update_option( 'dastyar_core_version', DASTYAR_CORE_VERSION );
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( 'dastyar_push_process' );
		wp_clear_scheduled_hook( 'dastyar_webhook_retry' );
		flush_rewrite_rules();
	}
}
