<?php
/**
 * Dastyar_Storefront — «فروشگاه اختصاصی فروشنده» (v1.13.0)
 *
 * فروشنده‌ای که سایت جداگانه ندارد، از محصولات مرکز انتخاب و سود دلخواهش را تعیین می‌کند و
 * یک لینک عمومی (dastyar.shop/store/{slug}) با لوگو و رنگ برند خودش می‌گیرد. صفحه کاملاً روی
 * سایت مرکز میزبانی می‌شود؛ سفارش‌ها مستقیماً در ووکامرس مرکز ثبت و به همان فروشنده تگ می‌شوند.
 * فعال‌سازی/تمدید از طریق موتور Dastyar_Subscriptions (type=storefront) انجام می‌شود.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Dastyar_Storefront {

	const QV        = 'dastyar_storefront';
	const CART_META = '_dastyar_sf';

	public function __construct() {
		add_action( 'init', array( $this, 'rewrite' ) );
		add_filter( 'query_vars', array( $this, 'query_vars' ) );
		add_action( 'template_redirect', array( $this, 'maybe_render' ) );

		// قیمت‌گذاری سبد خرید بر اساس سود فروشنده + تگ‌کردن سفارش
		add_filter( 'woocommerce_add_cart_item_data', array( $this, 'add_cart_item_data' ), 10, 3 );
		add_action( 'woocommerce_before_calculate_totals', array( $this, 'apply_cart_price' ), 30 );
		add_action( 'woocommerce_checkout_create_order_line_item', array( $this, 'copy_item_meta' ), 10, 4 );
		add_action( 'woocommerce_checkout_create_order', array( $this, 'tag_order' ), 10, 2 );
		add_action( 'woocommerce_order_status_completed', array( $this, 'settle_vendor_margin' ) );
	}

	public function rewrite() {
		// نکته: از «store/» استفاده می‌شود نه «shop/» — چون آدرس پایه فروشگاه ووکامرس معمولاً همان «shop» است
		// و تداخل رول بازنویسی می‌داد.
		add_rewrite_rule( '^store/([^/]+)/?$', 'index.php?' . self::QV . '=$matches[1]', 'top' );
	}

	public function query_vars( $vars ) {
		$vars[] = self::QV;
		return $vars;
	}

	/* ------------------------------------------------------------------
	 * مدیریت رکورد فروشگاه فروشنده
	 * ---------------------------------------------------------------- */

	public static function get_by_vendor( $vendor_id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}dastyar_storefronts WHERE user_id = %d", (int) $vendor_id ) );
	}

	public static function get_by_slug( $slug ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}dastyar_storefronts WHERE slug = %s", $slug ) );
	}

	public static function unique_slug( $base, $vendor_id ) {
		global $wpdb;
		$base = sanitize_title( $base ) ?: ( 'shop-' . $vendor_id );
		$slug = $base;
		$i    = 1;
		while ( true ) {
			$exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}dastyar_storefronts WHERE slug = %s AND user_id != %d", $slug, (int) $vendor_id ) );
			if ( ! $exists ) {
				return $slug;
			}
			$slug = $base . '-' . ( ++$i );
		}
	}

	/** ایجاد/به‌روزرسانی اطلاعات فروشگاه (نام، رنگ برند، اسلاگ) — بدون تغییر وضعیت اشتراک */
	public static function upsert( $vendor_id, array $data ) {
		global $wpdb;
		$existing = self::get_by_vendor( $vendor_id );
		$now      = current_time( 'mysql' );
		$row      = array(
			'shop_name'   => sanitize_text_field( $data['shop_name'] ?? ( $existing->shop_name ?? '' ) ),
			'brand_color' => preg_match( '/^#[0-9a-fA-F]{3,8}$/', (string) ( $data['brand_color'] ?? '' ) ) ? $data['brand_color'] : ( $existing->brand_color ?? '#17a16d' ),
			'updated_at'  => $now,
		);
		if ( ! $existing ) {
			$row['user_id']    = (int) $vendor_id;
			$row['slug']       = self::unique_slug( $data['shop_name'] ?? ( 'shop-' . $vendor_id ), $vendor_id );
			$row['status']     = 'inactive';
			$row['created_at'] = $now;
			$wpdb->insert( $wpdb->prefix . 'dastyar_storefronts', $row );
			return (int) $wpdb->insert_id;
		}
		$wpdb->update( $wpdb->prefix . 'dastyar_storefronts', $row, array( 'id' => (int) $existing->id ) );
		return (int) $existing->id;
	}

	public static function set_status( $vendor_id, $status ) {
		global $wpdb;
		$wpdb->update( $wpdb->prefix . 'dastyar_storefronts', array( 'status' => $status ), array( 'user_id' => (int) $vendor_id ) );
	}

	/**
	 * (v1.13.3) فعال‌سازی/تمدید فروشگاه با یک پلن اشتراک — بعد از پرداخت، فروشگاه بلافاصله
	 * لایو نمی‌شود؛ در وضعیت «در انتظار تأیید مدیریت» قرار می‌گیرد تا مدیر محتوای آن را
	 * بررسی و تأیید کند (approve). تمدید یک فروشگاه از قبل تأییدشده، وضعیت را تغییر نمی‌دهد.
	 */
	public static function activate( $vendor_id, $plan_key ) {
		$existing = self::get_by_vendor( $vendor_id );
		if ( ! $existing ) {
			self::upsert( $vendor_id, array( 'shop_name' => get_user_meta( $vendor_id, '_dastyar_shop_name', true ) ?: ( 'فروشگاه-' . $vendor_id ) ) );
		}
		$result = Dastyar_Subscriptions::activate( $vendor_id, 'storefront', $plan_key );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		// اگر قبلاً یک‌بار تأیید شده (active/paused)، همان وضعیت می‌ماند؛ در غیر این صورت وارد صف بررسی می‌شود
		if ( ! $existing || ! in_array( $existing->status, array( 'active', 'paused' ), true ) ) {
			self::set_status( $vendor_id, 'pending' );
			do_action( 'dastyar_storefront_submitted_for_review', $vendor_id );
		}
		return $result;
	}

	/** تأیید فروشگاه توسط مدیریت — از این لحظه لینک عمومی فعال می‌شود */
	public static function approve( $vendor_id ) {
		global $wpdb;
		$sf = self::get_by_vendor( $vendor_id );
		if ( ! $sf ) {
			return new WP_Error( 'dastyar_sf_notfound', 'فروشگاهی یافت نشد.' );
		}
		$wpdb->update(
			$wpdb->prefix . 'dastyar_storefronts',
			array( 'status' => 'active', 'reviewed_at' => current_time( 'mysql' ), 'admin_note' => '' ),
			array( 'user_id' => (int) $vendor_id )
		);
		do_action( 'dastyar_storefront_approved', $vendor_id );
		return true;
	}

	/** رد فروشگاه توسط مدیریت — با ذکر دلیل (اختیاری)، فروشنده می‌تواند اصلاح و دوباره ارسال کند */
	public static function reject( $vendor_id, $reason = '' ) {
		global $wpdb;
		$sf = self::get_by_vendor( $vendor_id );
		if ( ! $sf ) {
			return new WP_Error( 'dastyar_sf_notfound', 'فروشگاهی یافت نشد.' );
		}
		$wpdb->update(
			$wpdb->prefix . 'dastyar_storefronts',
			array( 'status' => 'rejected', 'reviewed_at' => current_time( 'mysql' ), 'admin_note' => sanitize_text_field( $reason ) ),
			array( 'user_id' => (int) $vendor_id )
		);
		do_action( 'dastyar_storefront_rejected', $vendor_id, $reason );
		return true;
	}

	/** فروشنده فروشگاهِ تأییدشده‌اش را موقتاً خاموش/روشن می‌کند — بدون نیاز به تأیید دوباره مدیر */
	public static function set_live( $vendor_id, $on ) {
		$sf = self::get_by_vendor( $vendor_id );
		if ( ! $sf || ! in_array( $sf->status, array( 'active', 'paused' ), true ) ) {
			return new WP_Error( 'dastyar_sf_notready', 'فروشگاه هنوز تأیید نشده است.' );
		}
		self::set_status( $vendor_id, $on ? 'active' : 'paused' );
		return true;
	}

	/** برچسب فارسی وضعیت */
	public static function status_label( $status ) {
		$labels = array(
			'inactive' => 'هنوز راه‌اندازی نشده',
			'pending'  => 'در انتظار تأیید مدیریت',
			'active'   => 'فعال و در دسترس',
			'paused'   => 'موقتاً خاموش (توسط شما)',
			'rejected' => 'رد شده',
		);
		return $labels[ $status ] ?? $status;
	}

	/* ------------------------------------------------------------------
	 * محصولات فروشگاه
	 * ---------------------------------------------------------------- */

	public static function products( $storefront_id ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}dastyar_storefront_products WHERE storefront_id = %d ORDER BY id DESC", (int) $storefront_id ) );
	}

	public static function set_product( $storefront_id, $product_id, $enabled, $margin_type, $margin_value ) {
		global $wpdb;
		$table = $wpdb->prefix . 'dastyar_storefront_products';
		$exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE storefront_id=%d AND product_id=%d", $storefront_id, $product_id ) );
		$row = array(
			'margin_type'  => 'fixed' === $margin_type ? 'fixed' : 'percent',
			'margin_value' => (float) $margin_value,
			'enabled'      => $enabled ? 1 : 0,
		);
		if ( $exists ) {
			$wpdb->update( $table, $row, array( 'id' => (int) $exists ) );
		} else {
			$row['storefront_id'] = (int) $storefront_id;
			$row['product_id']    = (int) $product_id;
			$wpdb->insert( $table, $row );
		}
	}

	public static function remove_product( $storefront_id, $product_id ) {
		global $wpdb;
		$wpdb->delete( $wpdb->prefix . 'dastyar_storefront_products', array( 'storefront_id' => (int) $storefront_id, 'product_id' => (int) $product_id ) );
	}

	/** قیمت نهایی فروشنده برای یک محصول (بر پایه قیمت تامین مرکز + سود) */
	public static function sale_price( $product, $margin_type, $margin_value, $vendor_id = 0 ) {
		$cost = Dastyar_Product_Export::supplier_price( $product, $vendor_id );
		if ( 'fixed' === $margin_type ) {
			return max( 0, $cost + (float) $margin_value );
		}
		return max( 0, $cost * ( 1 + ( (float) $margin_value / 100 ) ) );
	}

	/* ------------------------------------------------------------------
	 * رندر صفحه عمومی
	 * ---------------------------------------------------------------- */

	public function maybe_render() {
		$slug = get_query_var( self::QV );
		if ( ! $slug ) {
			return;
		}
		$sf = self::get_by_slug( sanitize_title( $slug ) );
		status_header( $sf && 'active' === $sf->status ? 200 : 404 );
		nocache_headers();

		get_header();

		if ( ! $sf || 'active' !== $sf->status ) {
			echo '<div class="dhm-home" style="max-width:640px;margin:60px auto;text-align:center;padding:0 20px">';
			echo '<h1 style="font-size:22px;font-weight:900;color:var(--dhm-navy,#242536)">این فروشگاه در دسترس نیست</h1>';
			echo '<p style="color:var(--dhm-muted,#6b6e84)">ممکن است غیرفعال یا منقضی‌شده باشد.</p>';
			echo '</div>';
			get_footer();
			return;
		}

		$this->render_storefront( $sf );
		get_footer();
	}

	protected function render_storefront( $sf ) {
		$rows    = self::products( $sf->id );
		$logo_id = (int) get_user_meta( $sf->user_id, '_dastyar_logo_id', true );
		$logo    = $logo_id ? wp_get_attachment_image_url( $logo_id, 'medium' ) : '';
		$color   = $sf->brand_color ?: '#17a16d';
		?>
		<div class="dhm-home dastyar-sf-wrap" style="--dsf-accent:<?php echo esc_attr( $color ); ?>">
			<div class="dastyar-sf-hero">
				<?php if ( $logo ) : ?>
					<img src="<?php echo esc_url( $logo ); ?>" alt="<?php echo esc_attr( $sf->shop_name ); ?>" class="dastyar-sf-logo">
				<?php else : ?>
					<div class="dastyar-sf-logo dastyar-sf-logo-ph"><?php echo esc_html( mb_substr( $sf->shop_name, 0, 1 ) ); ?></div>
				<?php endif; ?>
				<h1><?php echo esc_html( $sf->shop_name ); ?></h1>
			</div>
			<?php if ( ! $rows ) : ?>
				<p style="text-align:center;color:var(--dhm-muted)">فعلاً محصولی در این فروشگاه ثبت نشده است.</p>
			<?php else : ?>
				<div class="dastyar-sf-grid">
					<?php foreach ( $rows as $row ) :
						if ( ! $row->enabled ) { continue; }
						$product = wc_get_product( $row->product_id );
						if ( ! $product || 'publish' !== $product->get_status() ) { continue; }
						$price = self::sale_price( $product, $row->margin_type, $row->margin_value, (int) $sf->user_id );
						$img   = wp_get_attachment_image_url( $product->get_image_id(), 'medium' ) ?: wc_placeholder_img_src();
						?>
						<div class="dastyar-sf-card">
							<a href="<?php echo esc_url( $product->get_permalink() ); ?>" class="dastyar-sf-img"><img src="<?php echo esc_url( $img ); ?>" alt="<?php echo esc_attr( $product->get_name() ); ?>"></a>
							<h3><a href="<?php echo esc_url( $product->get_permalink() ); ?>"><?php echo esc_html( $product->get_name() ); ?></a></h3>
							<div class="dastyar-sf-price"><?php echo wp_kses_post( wc_price( $price ) ); ?></div>
							<form method="post" action="<?php echo esc_url( wc_get_cart_url() ); ?>">
								<input type="hidden" name="add-to-cart" value="<?php echo (int) $product->get_id(); ?>">
								<input type="hidden" name="dastyar_sf" value="<?php echo esc_attr( $sf->slug ); ?>">
								<button type="submit" class="dhm-btn dhm-btn-primary dastyar-sf-buy">افزودن به سبد خرید</button>
							</form>
						</div>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</div>
		<style>
			.dastyar-sf-wrap{max-width:1100px;margin:0 auto;padding:32px 16px;font-family:"Vazirmatn","IRANSans",Tahoma,sans-serif}
			.dastyar-sf-hero{text-align:center;margin-bottom:32px}
			.dastyar-sf-logo{width:84px;height:84px;border-radius:20px;object-fit:cover;margin:0 auto 14px;display:block;box-shadow:0 10px 26px rgba(0,0,0,.12)}
			.dastyar-sf-logo-ph{display:flex;align-items:center;justify-content:center;background:var(--dsf-accent);color:#fff;font-size:34px;font-weight:900}
			.dastyar-sf-hero h1{font-size:24px;font-weight:900;color:var(--dhm-navy,#242536);margin:0}
			.dastyar-sf-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:20px}
			.dastyar-sf-card{border:1px solid var(--dhm-line,#e8eaf2);border-radius:16px;padding:16px;background:#fff;text-align:center}
			.dastyar-sf-img{display:block;margin-bottom:10px;border-radius:10px;overflow:hidden;background:var(--dhm-bg,#f6f8fb)}
			.dastyar-sf-img img{width:100%;height:150px;object-fit:cover;display:block}
			.dastyar-sf-card h3{font-size:13.5px;font-weight:700;margin:0 0 8px;min-height:36px}
			.dastyar-sf-card h3 a{color:var(--dhm-navy,#242536);text-decoration:none}
			.dastyar-sf-price{font-weight:900;color:var(--dsf-accent);margin-bottom:12px}
			.dastyar-sf-buy{width:100%;justify-content:center;background:var(--dsf-accent)}
			html.dhm-dark .dastyar-sf-card{background:#1b1e3c;border-color:#2e3252}
		</style>
		<?php
	}

	/* ------------------------------------------------------------------
	 * سبد خرید / سفارش — قیمت‌گذاری بر پایه سود فروشنده + تگ‌کردن vendor
	 * ---------------------------------------------------------------- */

	public function add_cart_item_data( $cart_item_data, $product_id, $variation_id ) {
		$slug = isset( $_REQUEST['dastyar_sf'] ) ? sanitize_title( wp_unslash( $_REQUEST['dastyar_sf'] ) ) : '';
		if ( ! $slug ) {
			return $cart_item_data;
		}
		$sf = self::get_by_slug( $slug );
		if ( ! $sf || 'active' !== $sf->status ) {
			return $cart_item_data;
		}
		global $wpdb;
		$pid = $variation_id ?: $product_id;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}dastyar_storefront_products WHERE storefront_id=%d AND product_id=%d AND enabled=1", $sf->id, $pid ) );
		if ( ! $row ) {
			return $cart_item_data;
		}
		$product = wc_get_product( $pid );
		if ( ! $product ) {
			return $cart_item_data;
		}
		$cost  = Dastyar_Product_Export::supplier_price( $product, (int) $sf->user_id );
		$price = self::sale_price( $product, $row->margin_type, $row->margin_value, (int) $sf->user_id );
		$cart_item_data[ self::CART_META ] = array(
			'vendor_id' => (int) $sf->user_id,
			'price'     => $price,
			'margin'    => max( 0, $price - $cost ),
		);
		return $cart_item_data;
	}

	public function apply_cart_price( $cart ) {
		if ( is_admin() && ! defined( 'DOING_AJAX' ) ) {
			return;
		}
		foreach ( $cart->get_cart() as $item ) {
			if ( ! empty( $item[ self::CART_META ]['price'] ) ) {
				$item['data']->set_price( (float) $item[ self::CART_META ]['price'] );
			}
		}
	}

	public function copy_item_meta( $item, $cart_item_key, $values, $order ) {
		if ( ! empty( $values[ self::CART_META ] ) ) {
			$item->add_meta_data( '_dastyar_sf_vendor', (int) $values[ self::CART_META ]['vendor_id'], true );
			$item->add_meta_data( '_dastyar_sf_margin', (float) $values[ self::CART_META ]['margin'], true );
		}
	}

	public function tag_order( $order, $data ) {
		foreach ( $order->get_items() as $item ) {
			$vendor_id = (int) $item->get_meta( '_dastyar_sf_vendor' );
			if ( $vendor_id ) {
				$order->update_meta_data( '_dastyar_sf_vendor_id', $vendor_id );
				break;
			}
		}
	}

	/** پس از تکمیل سفارش، سود فروشنده (تفاوت قیمت فروش و قیمت تامین) به کیف پولش واریز می‌شود */
	public function settle_vendor_margin( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order || $order->get_meta( '_dastyar_sf_settled' ) ) {
			return;
		}
		$total_margin = 0.0;
		$vendor_id    = 0;
		foreach ( $order->get_items() as $item ) {
			$vid = (int) $item->get_meta( '_dastyar_sf_vendor' );
			if ( ! $vid ) {
				continue;
			}
			$vendor_id     = $vid;
			$total_margin += (float) $item->get_meta( '_dastyar_sf_margin' ) * $item->get_quantity();
		}
		if ( $vendor_id && $total_margin > 0 ) {
			Dastyar::instance()->wallet->credit( $vendor_id, $total_margin, $order_id, 'سود فروشگاه اختصاصی — سفارش #' . $order->get_order_number() );
		}
		$order->update_meta_data( '_dastyar_sf_settled', 1 );
		$order->save();
	}
}
