<?php
/**
 * ساخت/به‌روزرسانی محصول WooCommerce واقعی از JSON مرکز.
 *
 * - نوع محصول حفظ می‌شود: simple ↔ WC_Product_Simple / variable ↔ WC_Product_Variable + WC_Product_Variation
 * - وضعیت محصول جدید به انتخاب فروشنده: «پیش‌نویس» (پیش‌فرض) یا «منتشر شده» — در فراخوانی‌های داخلی (سینک/وب‌هوک) همیشه پيش‌نویس می‌ماند
 * - قیمت طبق فرمول قیمت‌گذاری فروشنده محاسبه می‌شود (هرگز قیمت مرکز کپی نمی‌شود)
 * - موجودی فقط اگر «همگام‌سازی خودکار موجودی» روشن باشد به‌روزرسانی می‌شود
 * - در به‌روزرسانی، وضعیت انتشار فعلی محصول حفظ می‌شود
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class DastyarC_Importer {

	/** @var bool (v1.14.2) سینک دستی: ویژگی‌ها هم بدون توجه به hash دوباره همگام شوند (عنوان/توضیحات/دسته/تنوع‌ها همیشه همگام‌اند) */
	public static $force_full = false;

	/** @var string آخرین مرحله ایمپورت (لاگ تشخیصی v1.11.0) */
	protected static $last_step = '';

	/** @var array کش درون‌ریکوئستی نگاشت شناسه مرکزی → محصول محلی (رفع N+1 در سینک — v1.12.0) */
	protected static $local_map_cache = array();

	/** شناسه محصول محلی متناظر با محصول مرکزی (0 = وجود ندارد) */
	public static function local_id( $remote_id ) {
		$remote_id = (int) $remote_id;
		if ( array_key_exists( $remote_id, self::$local_map_cache ) ) {
			return self::$local_map_cache[ $remote_id ];
		}
		$ids = get_posts( array(
			'post_type'      => 'product',
			'post_status'    => 'any',
			'fields'         => 'ids',
			'posts_per_page' => 1,
			'meta_key'       => '_dastyar_remote_id',
			'meta_value'     => $remote_id,
		) );
		$found = $ids ? (int) $ids[0] : 0;
		self::$local_map_cache[ $remote_id ] = $found;
		return $found;
	}

	/**
	 * نگاشت دسته‌جمعی شناسه‌های مرکزی → محصول محلی با یک کوئری (v1.12.0)
	 * @return array [remote_id => local_id]
	 */
	public static function local_map( array $remote_ids ) {
		$remote_ids = array_values( array_filter( array_unique( array_map( 'intval', $remote_ids ) ) ) );
		if ( ! $remote_ids ) {
			return array();
		}
		$found = get_posts( array(
			'post_type'      => 'product',
			'post_status'    => 'any',
			'fields'         => 'ids',
			'posts_per_page' => -1,
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				array( 'key' => '_dastyar_remote_id', 'value' => $remote_ids, 'compare' => 'IN' ),
			),
		) );
		$map = array();
		foreach ( (array) $found as $pid ) {
			$rid = (int) get_post_meta( $pid, '_dastyar_remote_id', true );
			if ( $rid ) {
				$map[ $rid ] = (int) $pid;
				self::$local_map_cache[ $rid ] = (int) $pid;
			}
		}
		foreach ( $remote_ids as $rid ) {
			if ( ! array_key_exists( $rid, self::$local_map_cache ) ) {
				self::$local_map_cache[ $rid ] = 0;
			}
		}
		return $map;
	}

	/* ------------------------------------------------------------------
	 * (v1.7.8 — بازخورد کاربر) خروج موقت یک محصول از حالت دراپ‌شیپینگ:
	 * با متا _dastyarc_detached محصول «از دستیار جدا» می‌شود → فروشنده از انبار خودش ارسال می‌کند؛
	 * در این حالت هیچ سینک قیمت/موجودی/محتوای مرکزی روی آن نوشته نمی‌شود و سفارش‌هایش هم به مرکز نمی‌رود.
	 * با «اتصال مجدد» متا برداشته می‌شود تا همان محصول دوباره به پلتفرم متصل شود.
	 * ---------------------------------------------------------------- */

	/** آیا محصول محلی از دراپ‌شیپینگ خارج (به انبار خود فروشنده) شده است؟ */
	public static function is_detached( $local_id ) {
		return (bool) get_post_meta( (int) $local_id, '_dastyarc_detached', true );
	}

	/** خروج از دراپ‌شیپینگ (نگه‌داشتن نگاشت مرکزی برای اتصال مجدد) */
	public static function detach( $local_id ) {
		update_post_meta( (int) $local_id, '_dastyarc_detached', 1 );
	}

	/** اتصال مجدد به پلتفرم (حذف پرچم خروج) */
	public static function reattach( $local_id ) {
		delete_post_meta( (int) $local_id, '_dastyarc_detached' );
	}

	/** خطای استاندارد وضعیت جداشده — برای نمایش شفاف به فروشنده */
	public static function detached_error() {
		return new WP_Error( 'dastyarc_detached', 'این محصول از حالت دراپ‌شیپینگ خارج شده و فعلاً از انبار خود شما مدیریت می‌شود. برای همگام‌سازی با مرکز، ابتدا «اتصال مجدد» را بزنید.' );
	}

	/**
	 * واکشی محصول از مرکز و ذخیره
	 * @param int    $remote_id  شناسه محصول در مرکز
	 * @param string $new_status وضعیت محصولِ تازه‌ساخته‌شده: draft (پیش‌فرض) یا publish — فقط هنگام «ایجاد» اعمال می‌شود
	 */
	public static function import_remote( $remote_id, $new_status = 'draft' ) {
		// (v1.11.0) همه مسیرهای ایمپورت (تکی/دسته‌جمعی/وب‌هوک/کرون): سقف زمانی و حافظه بالاتر
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 );
		}
		if ( function_exists( 'wp_raise_memory_limit' ) ) {
			wp_raise_memory_limit( 'admin' );
		}
		// (v1.11.1) همه مسیرهای ایمپورت (تکی/دسته‌جمعی/وب‌هوک/کرون): خرابی مرحله دریافت هم خطای تمیز می‌دهد
		try {
			$data = DastyarC_Client::product( $remote_id );
		} catch ( \Throwable $e ) {
			DastyarC::log( sprintf( 'Import fetch crashed (remote #%d): %s', $remote_id, $e->getMessage() ), 'error' );
			return new WP_Error( 'dastyarc_fetch_failed', 'دریافت اطلاعات محصول از مرکز ناموفق بود؛ اتصال و لاگ خطا بررسی شود.' );
		}
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		return self::save( $data, $new_status );
	}

	/**
	 * ذخیره محصول (ایجاد یا به‌روزرسانی)
	 * @param string $new_status وضعیت محصولِ تازه‌ساخته‌شده (فقط هنگام ایجاد) — رفتار قبلی: draft
	 * @return int|WP_Error شناسه محصول محلی
	 */
	public static function save( array $data, $new_status = 'draft' ) {
		// (v1.11.0) هیچ خطایی از ایمپورت نباید به «خطای مهم» وردپرس برسد: هر استثنای
		// غیرمنتظره (TypeError در PHP8، هوک افزونه ثالث روی ذخیره، …) این‌جا گرفته و به
		// WP_Error تمیز + لاگ تشخیصی (مرحله/نسخه‌ها/حافظه) تبدیل می‌شود.
		self::$last_step = 'start';
		try {
			return self::save_unsafe( $data, $new_status );
		} catch ( \Throwable $e ) {
			DastyarC::log( sprintf(
				'Import crashed (remote #%d, step=%s): %s in %s:%d | PHP %s / WC %s / mem %s',
				(int) ( $data['id'] ?? 0 ),
				self::$last_step,
				$e->getMessage(),
				basename( (string) $e->getFile() ),
				(int) $e->getLine(),
				PHP_VERSION,
				defined( 'WC_VERSION' ) ? WC_VERSION : '?',
				ini_get( 'memory_limit' )
			), 'error' );
			return new WP_Error( 'dastyarc_import_failed', 'افزودن محصول ناموفق بود؛ اتصال و لاگ خطا بررسی شود.' );
		}
	}

	/**
	 * منطق اصلی ذخیره — فقط از save() صدا زده می‌شود (پوشش try/catch + ردیابی مرحله)
	 * @return int|WP_Error شناسه محصول محلی
	 */
	protected static function save_unsafe( array $data, $new_status = 'draft' ) {
		$remote_id = (int) ( $data['id'] ?? 0 );
		if ( ! $remote_id ) {
			return new WP_Error( 'dastyarc_bad_data', 'داده محصول نامعتبر است.' );
		}

		$local_id = self::local_id( $remote_id );
		self::$last_step = 'resolve';
		$is_new   = ! $local_id;

		// (v1.7.8) محصول «از دراپ‌شیپینگ خارج» شده ← هیچ سینکی (قیمت/موجودی/محتوا) روی آن اعمال نمی‌شود
		if ( ! $is_new && self::is_detached( $local_id ) ) {
			return self::detached_error();
		}

		// اگر محتوا تغییر نکرده، فقط قیمت/موجودی طبق فرمول بازمحاسبه شود
		$hash        = (string) ( $data['hash'] ?? '' );
		$stored_hash = $local_id ? (string) get_post_meta( $local_id, '_dastyar_hash', true ) : '';
		// خودترمیمی نسخه (v1.7.3): محصولی که با نسخه قدیمی‌تر کانکتور وارد شده (مثلاً نوع/ویژگی خراب)
		// با نخستین سینک پس از به‌روزرسانی، «یک بار» بازسازی کامل می‌شود حتی اگر hash مرکز ثابت مانده باشد —
		// یعنی ویژگی‌های جداشده با «|»، نوع محصول و تنوع‌ها با منطق جدید دوباره اعمال می‌شوند.
		$imported_by   = $local_id ? (string) get_post_meta( $local_id, '_dastyar_imported_by', true ) : '';
		$needs_rebuild = ! $is_new && ( defined( 'DASTYARC_VERSION' ) ? DASTYARC_VERSION : '' ) !== $imported_by;
		$unchanged     = ! $is_new && ! $needs_rebuild && $hash && $hash === $stored_hash;

		$type    = ( $data['type'] ?? 'simple' ) === 'variable' ? 'variable' : 'simple';
		$product = $is_new
			? ( 'variable' === $type ? new WC_Product_Variable() : new WC_Product_Simple() )
			: wc_get_product( $local_id );

		if ( ! $product ) {
			return new WP_Error( 'dastyarc_no_product', 'محصول محلی یافت نشد.' );
		}

		// اصلاح نوع محصول محلی (v1.7.2): اگر نوع مرکز با نوع فعلی فروشگاه یکی نیست
		// (مثلاً محصول مرکز بعداً متغیر شده یا محصولِ قدیماً به‌اشتباه «ساده» وارد شده)،
		// شی با کلاس صحیح بازسازی می‌شود تا هنگام save همان ذخیره‌ساز ووکامرس
		// تاکسونومی product_type را هم به‌روز کند ← دیگر «متغیرِ مرکز = سادهِ محلی با قیمت خالی و ناموجود» نمی‌شود.
		if ( ! $is_new && (string) $product->get_type() !== $type ) {
			$product = 'variable' === $type ? new WC_Product_Variable( $local_id ) : new WC_Product_Simple( $local_id );
			if ( 'variable' === $type ) {
				// (v1.7.3) پاکسازی متاهای قیمتِ به‌ارث‌رسیده از حالت «ساده» — میراث وارداتِ خرابِ نسخه‌های قدیمی؛
				// والد متغیر قیمت ندارد و WC_Product_Variable::sync بعداً _price را از روی تنوع‌ها بازسازی می‌کند.
				foreach ( array( '_regular_price', '_sale_price', '_price' ) as $stale ) {
					delete_post_meta( $local_id, $stale );
				}
			}
		}

		// (v1.12.0) قفل محتوا: نام/توضیحات دستی فروشنده بازنویسی نمی‌شود
		if ( $is_new || ! get_post_meta( (int) $local_id, '_dastyarc_lock_content', true ) ) {
			$product->set_name( sanitize_text_field( (string) ( $data['name'] ?? '' ) ) );
			$product->set_description( wp_kses_post( (string) ( $data['description'] ?? '' ) ) );
			$product->set_short_description( wp_kses_post( (string) ( $data['short_description'] ?? '' ) ) );
		}

		if ( $is_new ) {
			// وضعیت به انتخاب فروشنده (از صفحه محصولات دستیار) — پیش‌فرض امن: پیش‌نویس
			$product->set_status( 'publish' === $new_status ? 'publish' : 'draft' );
		} elseif ( isset( $data['status'] ) && 'publish' !== $data['status'] && 'yes' === get_option( 'dastyarc_unpublish_when_hidden', 'yes' ) ) {
			// محصول در مرکز غیرفعال شده → پیش‌نویس شود
			$product->set_status( 'draft' );
		}

		$sku = self::unique_sku( (string) ( $data['sku'] ?? '' ), $product->get_id() );
		if ( $sku ) {
			$product->set_sku( $sku );
		}

		// دسته‌بندی و برچسب — با نام (در صورت نبود، ساخته می‌شود)
		// (v1.7.8) انتقال دسته‌بندی‌های مرکز به انتخاب فروشنده در «تنظیمات دستیار» کنترل می‌شود (پیش‌فرض: فعال)
		if ( 'yes' === get_option( 'dastyarc_import_cats', 'yes' ) ) {
			self::$last_step = 'terms';
			self::set_terms( $product, (array) ( $data['categories'] ?? array() ), 'product_cat' );
		}
		self::set_terms( $product, (array) ( $data['tags'] ?? array() ), 'product_tag' );

		// ویژگی‌ها
		if ( ! $unchanged || $is_new || self::$force_full ) {
			self::$last_step = 'attributes';
			$product->set_attributes( self::build_attributes( (array) ( $data['attributes'] ?? array() ) ) );
		}

		self::$last_step = 'save';
		$product_id = $product->save();
		if ( ! $product_id ) {
			return new WP_Error( 'dastyarc_save_failed', 'ذخیره محصول ناموفق بود.' );
		}

		// تصاویر (فقط هنگام تغییر محتوا برای جلوگیری از دانلود تکراری)
		// (v1.11.1) اگر ایمپورت قبلی در مرحله تصاویر سوخته باشد (پرچم images_ok نیست)، دوباره تلاش می‌شود
		if ( ! $unchanged || $is_new || 'yes' !== get_post_meta( $product_id, '_dastyarc_images_ok', true ) ) {
			self::$last_step = 'images';
			// (v1.11.1) خرابی مرحله تصاویر (مثلاً cURL ناقص هاست یا هوک افزونه ثالث روی آپلود)
			// نباید کل ایمپورت را بسوزاند: محصول ذخیره می‌شود، تصاویر رد می‌شوند و در ایمپورت
			// بعدی خودکار دوباره تلاش می‌شود.
			try {
				self::set_images( $product_id, (array) ( $data['images'] ?? array() ) );
				update_post_meta( $product_id, '_dastyarc_images_ok', 'yes' );
			} catch ( \Throwable $e ) {
				delete_post_meta( $product_id, '_dastyarc_images_ok' );
				$hint = function_exists( 'curl_multi_init' ) ? '' : ' — cURL این هاست ناقص است؛ از هاست بخواهید cURL را کامل فعال کند';
				DastyarC::log( sprintf( 'Import #%d: images skipped (%s)%s', $product_id, $e->getMessage(), $hint ), 'warning' );
			}
		}

		if ( 'variable' === $type ) {
			self::$last_step = 'variations';
			self::save_variations( $product_id, $data, $is_new );
			WC_Product_Variable::sync( $product_id );
		} else {
			$product = wc_get_product( $product_id );
			if ( ! $product ) {
				return new WP_Error( 'dastyarc_no_product', 'محصول محلی یافت نشد.' );
			}
			self::$last_step = 'pricing';
			self::apply_price_and_stock( $product, (float) ( $data['supplier_price'] ?? 0 ), $data, $is_new );
			$product->save();
		}

		self::$last_step = 'meta';
		update_post_meta( $product_id, '_dastyar_remote_id', $remote_id );
		update_post_meta( $product_id, '_dastyar_hash', $hash );
		update_post_meta( $product_id, '_dastyar_supplier_price', (float) ( $data['supplier_price'] ?? 0 ) );
		update_post_meta( $product_id, '_dastyar_synced_at', current_time( 'mysql' ) );
		// (v1.7.3) مهر نسخه کانکتوری که با آن وارد شده — برای بازسازی یک‌باره محصولاتِ واردشده با نسخه‌های قدیمی
		update_post_meta( $product_id, '_dastyar_imported_by', defined( 'DASTYARC_VERSION' ) ? DASTYARC_VERSION : '' );

		return $product_id;
	}

	/* ------------------------------------------------------------------
	 * قیمت و موجودی
	 * ---------------------------------------------------------------- */

	protected static function apply_price_and_stock( $product, $supplier_price, array $remote, $is_new = true ) {
		if ( ! $product instanceof WC_Product ) {
			return;
		}
		// حالت اعمال قیمت (v1.6.0 — مورد ۱۱):
		//   'auto'   = فرمول بلافاصله با هر تغییر قیمت مرکز اعمال می‌شود (رفتار قبلی)
		//   'manual' = فقط متای تامین تازه نگه‌داشته می‌شود؛ فروشنده با دکمه «اعمال به‌روزرسانی قیمت‌ها» اعمال می‌کند
		$manual_mode = 'manual' === get_option( 'dastyarc_price_apply_mode', 'auto' );
		// (v1.12.0) قفل قیمت/موجودی محصول (برای تنوع: قفل والد هم لحاظ می‌شود)
		$lock_pid   = (int) $product->get_id();
		$lock_ppid  = ( method_exists( $product, 'get_parent_id' ) ) ? (int) $product->get_parent_id() : 0;
		$lock_price = (bool) get_post_meta( $lock_pid, '_dastyarc_lock_price', true ) || ( $lock_ppid && get_post_meta( $lock_ppid, '_dastyarc_lock_price', true ) );
		$lock_stock = (bool) get_post_meta( $lock_pid, '_dastyarc_lock_stock', true ) || ( $lock_ppid && get_post_meta( $lock_ppid, '_dastyarc_lock_stock', true ) );

		if ( ( ! $manual_mode || $is_new ) && ! $lock_price ) {
			$price = DastyarC_Price::calculate( $supplier_price, $product->get_id() );
			$product->set_regular_price( $price );
			$product->set_price( $price );
		} else {
			// حالت دستی: فقط در صورت تغییر قیمت تامین، محصول در صف «اعمال» علامت می‌خورد
			$old_supplier = (float) get_post_meta( $product->get_id(), '_dastyar_supplier_price', true );
			if ( $old_supplier !== (float) $supplier_price ) {
				update_post_meta( $product->get_id(), '_dastyar_price_pending', 1 );
			}
		}

		// همگام‌سازی خودکار موجودی (طبق تنظیم فروشنده)
		if ( 'yes' === get_option( 'dastyarc_stock_sync', 'yes' ) && ! $lock_stock ) {
			$manage = ! empty( $remote['manage_stock'] );
			$product->set_manage_stock( $manage );
			if ( $manage ) {
				$product->set_stock_quantity( (int) ( $remote['stock_quantity'] ?? 0 ) );
			}
			$product->set_stock_status( (string) ( $remote['stock_status'] ?? 'instock' ) );
		}

		foreach ( array( 'weight', 'length', 'width', 'height' ) as $dim ) {
			if ( isset( $remote[ $dim ] ) && '' !== $remote[ $dim ] ) {
				$product->{"set_$dim"}( $remote[ $dim ] );
			}
		}
	}

	/**
	 * سینک سبک «فقط موجودی» — بدون بازنویسی کل محصول (v1.4.0).
	 * داده ورودی از endpoint /stock مرکز است؛ فقط وقتی چیزی تغییر کرده save می‌شود.
	 *
	 * @param int   $local_id شناسه محصول محلی فروشگاه
	 * @param array $remote   خروجی stock_payload مرکز (id, status, manage_stock, stock_quantity, stock_status, variations[])
	 * @return bool آیا چیزی تغییر کرد؟
	 */
	public static function apply_stock_only( $local_id, array $remote ) {
		// (v1.7.8) محصول جداشده ← سینک قیمت و موجودی هم اعمال نمی‌شود (انبار دست فروشنده است)
		if ( self::is_detached( (int) $local_id ) ) {
			return false;
		}
		// (v1.12.0) قفل موجودی محصول
		if ( get_post_meta( (int) $local_id, '_dastyarc_lock_stock', true ) ) {
			return false;
		}
		$product = wc_get_product( (int) $local_id );
		if ( ! $product ) {
			return false;
		}
		$changed = false;

		// غیرمنتشر شدن در مرکز → پیش‌نویس (هم‌راستا با رفتار واردات اصلی)
		if ( isset( $remote['status'] ) && 'publish' !== (string) $remote['status']
			&& 'yes' === get_option( 'dastyarc_unpublish_when_hidden', 'yes' )
			&& 'draft' !== $product->get_status() ) {
			$product->set_status( 'draft' );
			$changed = true;
		}

		if ( 'yes' === get_option( 'dastyarc_stock_sync', 'yes' ) ) {
			if ( isset( $remote['stock_status'] ) && (string) $remote['stock_status'] !== (string) $product->get_stock_status() ) {
				$product->set_stock_status( (string) $remote['stock_status'] );
				$changed = true;
			}
			if ( isset( $remote['manage_stock'] ) && (bool) $remote['manage_stock'] !== (bool) $product->get_manage_stock() ) {
				$product->set_manage_stock( (bool) $remote['manage_stock'] );
				$changed = true;
			}
			if ( $product->get_manage_stock() && isset( $remote['stock_quantity'] )
				&& null !== $remote['stock_quantity'] && (int) $remote['stock_quantity'] !== (int) $product->get_stock_quantity() ) {
				$product->set_stock_quantity( (int) $remote['stock_quantity'] );
				$changed = true;
			}
		}

		if ( $changed ) {
			$product->save();
		}

		// وارییشن‌ها (محصول متغیر) — نگاشت بر اساس شناسه وارییشن مرکزی
		if ( ! empty( $remote['variations'] ) && is_array( $remote['variations'] ) ) {
			$map = array();
			foreach ( (array) get_posts( array(
				'post_type'      => 'product_variation',
				'post_parent'    => $product->get_id(),
				'post_status'    => 'any',
				'fields'         => 'ids',
				'posts_per_page' => -1,
				'meta_key'       => '_dastyar_remote_var_id',
			) ) as $vid ) {
				$map[ (int) get_post_meta( $vid, '_dastyar_remote_var_id', true ) ] = (int) $vid;
			}
			foreach ( $remote['variations'] as $v ) {
				$rvid = (int) ( $v['id'] ?? 0 );
				if ( ! $rvid || empty( $map[ $rvid ] ) ) {
					continue;
				}
				$variation = wc_get_product( $map[ $rvid ] );
				if ( ! $variation ) {
					continue;
				}
				$vchanged = false;
				if ( 'yes' === get_option( 'dastyarc_stock_sync', 'yes' ) ) {
					if ( isset( $v['stock_status'] ) && (string) $v['stock_status'] !== (string) $variation->get_stock_status() ) {
						$variation->set_stock_status( (string) $v['stock_status'] );
						$vchanged = true;
					}
					if ( isset( $v['manage_stock'] ) && (bool) $v['manage_stock'] !== (bool) $variation->get_manage_stock() ) {
						$variation->set_manage_stock( (bool) $v['manage_stock'] );
						$vchanged = true;
					}
					if ( $variation->get_manage_stock() && isset( $v['stock_quantity'] )
						&& null !== $v['stock_quantity'] && (int) $v['stock_quantity'] !== (int) $variation->get_stock_quantity() ) {
						$variation->set_stock_quantity( (int) $v['stock_quantity'] );
						$vchanged = true;
					}
				}
				if ( $vchanged ) {
					$variation->save();
					$changed = true;
				}
			}
		}

		if ( $changed ) {
			update_post_meta( $product->get_id(), '_dastyar_synced_at', current_time( 'mysql' ) );
		}
		return $changed;
	}

	/**
	 * اعمال فرمول قیمت‌گذاری روی همه محصولات همگام‌شده (v1.6.0 — مورد ۱۱)
	 * در حالت «دستی» با دکمه «اعمال به‌روزرسانی قیمت‌ها» صدا زده می‌شود.
	 * محصولات ساده: بر اساس متای _dastyar_supplier_price — وارییشن‌ها: بر اساس متای خودشان.
	 * @return int تعداد محصولاتی که قیمتشان تغییر کرد
	 */
	public static function apply_pending_prices() {
		$ids = get_posts( array(
			'post_type'      => 'product',
			'post_status'    => array( 'publish', 'draft' ),
			'fields'         => 'ids',
			'posts_per_page' => -1,
			'meta_key'       => '_dastyar_remote_id',
		) );
		$done = 0;
		foreach ( (array) $ids as $pid ) {
			$done += self::apply_price_now( (int) $pid ) ? 1 : 0;
		}
		return $done;
	}

	/** اعمال فرمول روی یک محصول محلی همگام‌شده (والد + وارییشن‌ها) */
	public static function apply_price_now( $local_id ) {
		$local_id = (int) $local_id;
		if ( ! get_post_meta( $local_id, '_dastyar_remote_id', true ) ) {
			return false;
		}
		// (v1.7.8) محصول جداشده ← اعمال دستی قیمت هم انجام نمی‌شود
		if ( self::is_detached( $local_id ) ) {
			return false;
		}
		// (v1.12.0) قفل قیمت محصول (شامل اعمال دستی صف قیمت)
		if ( get_post_meta( $local_id, '_dastyarc_lock_price', true ) ) {
			return false;
		}
		$product  = wc_get_product( $local_id );
		if ( ! $product ) {
			return false;
		}
		$changed  = false;
		$supplier = (float) get_post_meta( $local_id, '_dastyar_supplier_price', true );

		if ( $product->is_type( 'variable' ) ) {
			foreach ( (array) $product->get_children() as $vid ) {
				$v = wc_get_product( $vid );
				if ( ! $v ) {
					continue;
				}
				$v_supplier = (float) get_post_meta( $vid, '_dastyar_supplier_price', true );
				if ( $v_supplier <= 0 ) {
					$v_supplier = $supplier;
				}
				$price = DastyarC_Price::calculate( $v_supplier, $local_id );
				if ( (string) $price !== (string) $v->get_regular_price() ) {
					$v->set_regular_price( $price );
					$v->set_price( $price );
					$v->save();
					$changed = true;
				}
			}
			WC_Product_Variable::sync( $local_id );
		} else {
			$price = DastyarC_Price::calculate( $supplier, $local_id );
			if ( (string) $price !== (string) $product->get_regular_price() ) {
				$product->set_regular_price( $price );
				$product->set_price( $price );
				$product->save();
				$changed = true;
			}
		}

		delete_post_meta( $local_id, '_dastyar_price_pending' );
		return $changed;
	}

	/* ------------------------------------------------------------------
	 * دسته‌بندی / برچسب
	 * ---------------------------------------------------------------- */

	protected static function set_terms( $product, array $terms, $taxonomy ) {
		$ids = array();
		foreach ( $terms as $t ) {
			// (v1.11.0) تحمل شکل غیراستاندارد: رشته ساده هم به‌عنوان نام پذیرفته می‌شود
			$name = sanitize_text_field( (string) ( is_array( $t ) ? ( $t['name'] ?? '' ) : $t ) );
			if ( '' === $name ) {
				continue;
			}
			$exists = term_exists( $name, $taxonomy );
			if ( ! $exists ) {
				$exists = wp_insert_term( $name, $taxonomy );
			}
			if ( ! is_wp_error( $exists ) && ! empty( $exists['term_id'] ) ) {
				$ids[] = (int) $exists['term_id'];
			}
		}
		if ( 'product_cat' === $taxonomy ) {
			$product->set_category_ids( $ids );
		} else {
			$product->set_tag_ids( $ids );
		}
	}

	/* ------------------------------------------------------------------
	 * ویژگی‌ها (Attributes) — ترجیح: سراسری (pa_*) در صورت وجود، در غیر این صورت اختصاصی
	 * ---------------------------------------------------------------- */

		protected static function build_attributes( array $attrs ) {
		$out = array();
		$i   = 0;
		foreach ( $attrs as $a ) {
			if ( ! is_array( $a ) ) {
				continue;
			}
			$name    = (string) ( $a['name'] ?? '' );
			$options = array_values( array_filter( array_map( 'strval', (array) ( $a['options'] ?? array() ) ) ) );
			if ( '' === $name || ! $options ) {
				continue;
			}
			// سازگاری (v1.7.2): اگر گزینه‌ها با جداکننده «|» در یک رشته رسیدند (نسخه‌های قدیمی مرکز یا
			// ورود رشته‌ای مدیر)، این‌جا هم به لیست تجزیه می‌شوند تا وارییشن‌ها صحیح مطابقت پیدا کنند
			$options = self::split_options( $options );

			// (v1.13.5) ویژگی‌ها همیشه به‌صورت «اختصاصی» (سفارشی، بدون تاکسونومی pa_*) ساخته می‌شوند.
			// علت: نام/اسلاگ/URL تاکسونومی ویژگی‌ها (مثل pa_color یا pa_رنگ) در هر سایت متفاوت است و
			// ناهم‌خوانی آن‌ها باعث می‌شد تنوع‌های محصول متغیر به محصول وصل نشوند. ویژگی اختصاصی فقط به
			// «نام» و «گزینه‌ها» وابسته است و روی هر سایتی یکسان کار می‌کند.
			$attr = new WC_Product_Attribute();
			$attr->set_id( 0 );
			$attr->set_name( $name );
			$attr->set_options( $options );

			$attr->set_position( $i++ );
			$attr->set_visible( ! empty( $a['visible'] ) );
			$attr->set_variation( ! empty( $a['variation'] ) );
			$out[] = $attr;
		}
		return $out;
	}

	/* ------------------------------------------------------------------
	 * وارییشن‌ها
	 * ---------------------------------------------------------------- */

	protected static function save_variations( $product_id, array $data, $is_new = true ) {
		$supplier_default = (float) ( $data['supplier_price'] ?? 0 );
		$manual_mode      = 'manual' === get_option( 'dastyarc_price_apply_mode', 'auto' ); // v1.6.0
		$seen             = array();

		// نقشه وارییشن‌های محلی موجود بر اساس شناسه مرکزی
		$map = array();
		foreach ( (array) get_posts( array(
			'post_type'      => 'product_variation',
			'post_parent'    => $product_id,
			'post_status'    => 'any',
			'fields'         => 'ids',
			'posts_per_page' => -1,
			'meta_key'       => '_dastyar_remote_var_id',
		) ) as $vid ) {
			$map[ (int) get_post_meta( $vid, '_dastyar_remote_var_id', true ) ] = (int) $vid;
		}

		// نقشه ویژگی‌های تنوع‌دارِ محصول: sanitize_title(name) => [options]
		$var_attr_opts = array();
		$parent_obj    = wc_get_product( $product_id );
		if ( $parent_obj ) {
			foreach ( $parent_obj->get_attributes() as $pa ) {
				if ( $pa instanceof WC_Product_Attribute && $pa->get_variation() && ! $pa->is_taxonomy() ) {
					$var_attr_opts[ sanitize_title( $pa->get_name() ) ] = array_map( 'strval', (array) $pa->get_options() );
				}
			}
		}

		$vars_total = is_array( $data['variations'] ?? null ) ? count( (array) $data['variations'] ) : 0;
		$vars_saved = 0;
		foreach ( (array) ( $data['variations'] ?? array() ) as $v ) {
			if ( ! is_array( $v ) ) {
				continue;
			}
			$rvid    = (int) ( $v['id'] ?? 0 );
			$seen[]  = $rvid;
			$local_v = isset( $map[ $rvid ] ) ? new WC_Product_Variation( $map[ $rvid ] ) : new WC_Product_Variation();
			$local_v->set_parent_id( $product_id );
			$local_v->set_status( 'publish' );

			// ویژگی‌های وارییشن (v1.13.5): کلید = sanitize_title(نام ویژگی) دقیقاً مثل کلیدی که ووکامرس برای
			// ویژگی اختصاصی محصول می‌سازد؛ مقدار = متن گزینه. اگر نام ناهم‌خوان بود، با پیدا کردن
			// ویژگیِ تنوع‌دارِ محصول که این مقدار را در گزینه‌هایش دارد، کلید صحیح تعیین می‌شود.
			$attrs = array();
			foreach ( (array) ( $v['attributes'] ?? array() ) as $at ) {
				if ( ! is_array( $at ) ) {
					continue;
				}
				$at_name  = (string) ( $at['name'] ?? '' );
				$at_value = trim( (string) ( $at['value'] ?? '' ) );
				if ( '' === $at_value ) {
					continue; // «هر مقدار»
				}
				$key = '' !== $at_name ? sanitize_title( $at_name ) : '';
				if ( '' === $key || ! isset( $var_attr_opts[ $key ] ) ) {
					$key = '';
					foreach ( $var_attr_opts as $k => $opts ) {
						if ( in_array( mb_strtolower( $at_value ), array_map( 'mb_strtolower', $opts ), true ) ) {
							$key = $k;
							break;
						}
					}
				}
				if ( '' === $key ) {
					continue;
				}
				// مقدار را با دقیقاً همان املای گزینهٔ محصول هم‌تراز کن (حروف بزرگ/کوچک)
				foreach ( $var_attr_opts[ $key ] as $opt ) {
					if ( mb_strtolower( $opt ) === mb_strtolower( $at_value ) ) {
						$at_value = $opt;
						break;
					}
				}
				$attrs[ $key ] = $at_value;
			}
			$local_v->set_attributes( $attrs );

			$sku = self::unique_sku( (string) ( $v['sku'] ?? '' ), $local_v->get_id() );
			if ( $sku ) {
				$local_v->set_sku( $sku );
			}

			$supplier = isset( $v['supplier_price'] ) && (float) $v['supplier_price'] > 0 ? (float) $v['supplier_price'] : $supplier_default;

			$lock_pv = (bool) get_post_meta( (int) $product_id, '_dastyarc_lock_price', true );
			$lock_sv = (bool) get_post_meta( (int) $product_id, '_dastyarc_lock_stock', true );

			if ( ( ! $manual_mode || $is_new || ! $local_v->get_id() ) && ! $lock_pv ) {
				$price = DastyarC_Price::calculate( $supplier, $product_id );
				$local_v->set_regular_price( $price );
				$local_v->set_price( $price );
			} else {
				// حالت دستی: قیمت دست نمی‌خورد؛ در صورت تغییر تامین → در صف اعمال
				$old_v_supplier = (float) get_post_meta( (int) $local_v->get_id(), '_dastyar_supplier_price', true );
				if ( $old_v_supplier !== (float) $supplier ) {
					update_post_meta( $product_id, '_dastyar_price_pending', 1 );
				}
			}

			if ( 'yes' === get_option( 'dastyarc_stock_sync', 'yes' ) && ! $lock_sv ) {
				$manage = ! empty( $v['manage_stock'] );
				$local_v->set_manage_stock( $manage );
				if ( $manage ) {
					$local_v->set_stock_quantity( (int) ( $v['stock_quantity'] ?? 0 ) );
				}
				$local_v->set_stock_status( (string) ( $v['stock_status'] ?? 'instock' ) );
			}

			try {
				$new_vid = $local_v->save();
			} catch ( \Throwable $e ) {
				DastyarC::log( sprintf( 'Import #%d: variation (remote #%d) save failed: %s', $product_id, $rvid, $e->getMessage() ), 'warning' );
				continue;
			}
			if ( ! $new_vid ) {
				continue;
			}
			$vars_saved++;
			update_post_meta( $new_vid, '_dastyar_remote_var_id', $rvid );
			update_post_meta( $new_vid, '_dastyar_remote_product_id', (int) $data['id'] );
			update_post_meta( $new_vid, '_dastyar_supplier_price', $supplier ); // v1.6.0 — برای اعمال دستی فرمول
		}

		if ( 0 === $vars_total ) {
			DastyarC::log( sprintf( 'Import #%d: center sent a variable product with 0 variations — create variations on the center product.', $product_id ), 'warning' );
		}
		if ( $vars_total > 0 && ! $vars_saved ) {
			DastyarC::log( sprintf( 'Import #%d: product saved but none of %d variations could be saved.', $product_id, $vars_total ), 'warning' );
		}

		// وارییشن‌هایی که در مرکز حذف شده‌اند → ناموجود (حذف نمی‌کنیم تا سوابق سفارش خراب نشود)
		foreach ( $map as $rvid => $local_vid ) {
			if ( ! in_array( $rvid, $seen, true ) ) {
				$v = new WC_Product_Variation( $local_vid );
				$v->set_stock_status( 'outofstock' );
				$v->save();
			}
		}
	}

	/**
	 * تجزیه گزینه‌های ویژگی به لیست تمیز — «a | b | c» هم به سه گزینه تبدیل می‌شود (v1.7.2).
	 * (ورود با جداکننده | در محصولات متغیر روش رایج مدیران ووکامرس است)
	 */
	public static function split_options( array $options ) {
		$flat = array();
		foreach ( $options as $opt ) {
			foreach ( explode( '|', (string) $opt ) as $part ) {
				$part = trim( $part );
				if ( '' !== $part ) {
					$flat[] = $part;
				}
			}
		}
		return array_values( array_unique( $flat ) );
	}

	/* ------------------------------------------------------------------
	 * تصاویر
	 * ---------------------------------------------------------------- */

	protected static function set_images( $product_id, array $images ) {
		$attachment_ids = array();
		foreach ( $images as $img ) {
			// (v1.11.0) تحمل شکل غیراستاندارد: رشته ساده هم به‌عنوان نشانی تصویر پذیرفته می‌شود
			$src = esc_url_raw( (string) ( is_array( $img ) ? ( $img['src'] ?? '' ) : $img ) );
			if ( ! $src ) {
				continue;
			}
			$aid = self::sideload( $src, $product_id, is_array( $img ) ? (string) ( $img['alt'] ?? '' ) : '' );
			if ( $aid ) {
				$attachment_ids[] = $aid;
			}
		}
		if ( ! $attachment_ids ) {
			return;
		}
		set_post_thumbnail( $product_id, $attachment_ids[0] );
		if ( count( $attachment_ids ) > 1 ) {
			update_post_meta( $product_id, '_product_image_gallery', implode( ',', array_slice( $attachment_ids, 1 ) ) );
		}
	}

	/** دانلود تصویر از مرکز و الصاق به رسانه — با جلوگیری از دانلود تکراری */
	protected static function sideload( $url, $product_id, $alt = '' ) {
		// (v1.11.0) ساخت بندانگشتی تصویر حافظه‌بر است؛ سقف را بالا ببر تا در هاست ضعیف «خطای مهم» ندهد
		if ( function_exists( 'wp_raise_memory_limit' ) ) {
			wp_raise_memory_limit( 'image' );
		}
		// آیا همین تصویر قبلاً برای همین محصول دانلود شده؟
		$existing = get_posts( array(
			'post_type'      => 'attachment',
			'post_parent'    => $product_id,
			'fields'         => 'ids',
			'posts_per_page' => 1,
			'meta_key'       => '_dastyar_remote_src',
			'meta_value'     => $url,
		) );
		if ( $existing ) {
			return (int) $existing[0];
		}

		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$tmp = download_url( $url, 30 );
		if ( is_wp_error( $tmp ) ) {
			DastyarC::log( 'Image download failed: ' . $url . ' — ' . $tmp->get_error_message(), 'warning' );
			return 0;
		}

		$name = basename( (string) parse_url( $url, PHP_URL_PATH ) );
		if ( ! preg_match( '/\.(jpe?g|png|gif|webp)$/i', $name ) ) {
			$mime = wp_get_image_mime( $tmp );
			$ext  = $mime ? str_replace( 'image/', '', $mime ) : 'jpg';
			$name = sanitize_file_name( 'dastyar-' . md5( $url ) . '.' . ( 'jpeg' === $ext ? 'jpg' : $ext ) );
		}

		$id = media_handle_sideload(
			array( 'name' => $name, 'tmp_name' => $tmp ),
			$product_id,
			$alt ? $alt : null
		);
		if ( is_wp_error( $id ) ) {
			@unlink( $tmp );
			DastyarC::log( 'Image sideload failed: ' . $url . ' — ' . $id->get_error_message(), 'warning' );
			return 0;
		}

		if ( $alt ) {
			update_post_meta( $id, '_wp_attachment_image_alt', $alt );
		}
		update_post_meta( $id, '_dastyar_remote_src', $url );
		return $id;
	}

	/* ------------------------------------------------------------------
	 * ابزارها
	 * ---------------------------------------------------------------- */

	/** SKU یکتا — در صورت تکرار، پسوند اضافه می‌شود */
	protected static function unique_sku( $sku, $exclude_id = 0 ) {
		$sku = trim( $sku );
		if ( '' === $sku ) {
			return '';
		}
		$base = $sku;
		$i    = 1;
		while ( ( $found = wc_get_product_id_by_sku( $sku ) ) && (int) $found !== (int) $exclude_id ) {
			$sku = $base . '-' . $i++;
		}
		return $sku;
	}

	/** حذف/غیرفعال شدن محصول در مرکز → پیش‌نویس در فروشگاه */
	public static function apply_deleted( $remote_id ) {
		$local_id = self::local_id( $remote_id );
		if ( ! $local_id ) {
			return;
		}
		// (v1.7.8) محصول جداشده ← حذف مرکز دیگر این محصول را پیش‌نویس نمی‌کند (مالکیت با فروشنده است)
		if ( self::is_detached( $local_id ) ) {
			return;
		}
		$product = wc_get_product( $local_id );
		if ( $product && 'draft' !== $product->get_status() ) {
			$product->set_status( 'draft' );
			$product->save();
		}
		update_post_meta( $local_id, '_dastyar_remote_deleted', current_time( 'mysql' ) );
		wp_mail(
			get_option( 'admin_email' ),
			'محصول دستیار در مرکز حذف شد',
			sprintf( 'محصول «%s» (شناسه مرکزی %d) در دستیار شاپ حذف یا غیرفعال شده و در فروشگاه شما پیش‌نویس شد.', get_the_title( $local_id ), $remote_id )
		);
	}
}
