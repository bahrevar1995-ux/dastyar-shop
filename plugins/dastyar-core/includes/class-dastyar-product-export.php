<?php
/**
 * تبدیل WC_Product سایت مرکزی به JSON استاندارد برای ارسال به سایت فروشنده.
 * نکته مهم: قیمت اصلی محصول ارسال نمی‌شود — فقط supplier_price.
 *
 * (v1.13.22) «فرمول قیمت‌گذاری»: قیمت محاسبه‌شده از «اتوماسیون قیمت» (بر مبنای
 * نرخ درهم) از این پس «قیمت خرید» (بهای تمام‌شده) در نظر گرفته می‌شود، نه قیمت
 * نهایی. قیمت تامین واقعی هر فروشنده = قیمت خرید + فرمول قیمت‌گذاری مؤثر همان
 * فروشنده (اختصاصی خودش ← گرید او ← فرمول سراسری). به همین دلیل supplier_price()
 * و format() حالا یک پارامتر اختیاری $vendor_id می‌گیرند؛ در نبود آن، فروشندهٔ
 * واردشدهٔ فعلی (get_current_user_id) در نظر گرفته می‌شود. نگاه کنید:
 * Dastyar_Pricing_Formulas::apply().
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Dastyar_Product_Export {

	/**
	 * (v1.33.0) محصول بدون قیمت (قیمت خرید صفر) هنوز آماده فروش نیست ← به فروشنده «ناموجود» نمایش/سینک می‌شود.
	 * محصول متغیر: اگر هیچ تنوعی قیمت نداشته باشد ناموجود؛ هر تنوع بی‌قیمت هم جداگانه ناموجود می‌شود.
	 */
	public static function ready_status( $product ) {
		$st = (string) $product->get_stock_status();
		return self::base_cost( $product ) > 0 ? $st : 'outofstock';
	}

	public static function format( $product, $vendor_id = null ) {
		if ( ! $product instanceof WC_Product ) {
			$product = wc_get_product( $product );
		}
		if ( ! $product ) {
			return array();
		}

		$data = array(
			'id'               => $product->get_id(),
			'name'             => $product->get_name(),
			'type'             => $product->get_type(),
			'status'           => $product->get_status(),
			'sku'              => $product->get_sku(),
			'description'      => $product->get_description(),
			'short_description'=> $product->get_short_description(),
			'supplier_price'   => self::supplier_price( $product, $vendor_id ),
			'manage_stock'     => $product->get_manage_stock(),
			'stock_quantity'   => $product->get_stock_quantity(),
			'stock_status'     => self::ready_status( $product ),
			'weight'           => $product->get_weight(),
			'length'           => $product->get_length(),
			'width'            => $product->get_width(),
			'height'           => $product->get_height(),
			'categories'       => self::terms( $product->get_id(), 'product_cat' ),
			'tags'             => self::terms( $product->get_id(), 'product_tag' ),
			'images'           => self::images( $product ),
			'trend_media'      => self::trend_media( $product ), // v1.12.1 — ویدیو/عکس ترند برای دانلود فروشنده
			'attributes'       => self::attributes( $product ),
			'variations'       => array(),
			'modified'         => get_post_modified_time( 'c', true, $product->get_id() ),
		);

		if ( $product->is_type( 'variable' ) ) {
			foreach ( $product->get_children() as $variation_id ) {
				$variation = wc_get_product( $variation_id );
				if ( $variation ) {
					$data['variations'][] = self::variation( $variation, $vendor_id );
				}
			}
		}

		// اثرانگشت محتوا — برای تشخیص تغییر در سمت فروشنده
		$data['hash'] = md5( wp_json_encode( $data ) );

		return apply_filters( 'dastyar_export_product', $data, $product );
	}

	/**
	 * خروجی سبک «فقط موجودی» — برای endpoint سینک سریع موجودی (بدون تصویر/توضیحات).
	 * شامل موجودی خود محصول + همه وارییشن‌ها (برای محصولات متغیر).
	 */
	public static function stock_payload( $product, $vendor_id = null ) {
		if ( ! $product instanceof WC_Product ) {
			$product = wc_get_product( $product );
		}
		if ( ! $product ) {
			return array();
		}
		$data = array(
			'id'             => $product->get_id(),
			'status'         => $product->get_status(),
			'manage_stock'   => $product->get_manage_stock(),
			'stock_quantity' => $product->get_stock_quantity(),
			'stock_status'   => self::ready_status( $product ),
			'variations'     => array(),
		);
		// v1.24.0 — «بررسی زنده» هنگام ثبت سفارش در سایت فروشنده: قیمت تامین روز (با فرمول همان فروشنده) هم ارسال می‌شود
		if ( null !== $vendor_id && ! $product->is_type( 'variable' ) ) {
			$data['supplier_price'] = (float) self::supplier_price( $product, (int) $vendor_id );
		}
		if ( $product->is_type( 'variable' ) ) {
			foreach ( $product->get_children() as $variation_id ) {
				$variation = wc_get_product( $variation_id );
				if ( $variation ) {
					$data['variations'][] = array(
						'id'             => $variation->get_id(),
						'manage_stock'   => $variation->get_manage_stock(),
						'stock_quantity' => $variation->get_stock_quantity(),
						'stock_status'   => self::ready_status( $variation ),
						'supplier_price' => null !== $vendor_id ? (float) self::supplier_price( $variation, (int) $vendor_id ) : null,
					);
				}
			}
		}
		return $data;
	}

	/**
	 * قیمت خرید/بهای تمام‌شدهٔ خام محصول (بدون اعمال فرمول قیمت‌گذاری فروشنده) —
	 * دقیقاً همان چیزی که قبل از v1.13.22 با نام «قیمت تامین‌کننده» شناخته می‌شد.
	 * منبع: «اتوماسیون قیمت» (زنده، بر مبنای نرخ درهم) یا در نبود آن متا/قیمت محصول.
	 */
	public static function base_cost( $product ) {
		// (v1.16.0) محصول تامین‌کننده: قیمت تمام‌شدهٔ مرکز = قیمت تامین‌کننده + سود مرکز (تومان) که افزونهٔ تامین‌کننده‌ها
		// تعیین می‌کند؛ «فرمول قیمت‌گذاری فروشنده» در supplier_price() روی همین عدد اعمال می‌شود.
		$ov = apply_filters( 'dastyar_base_cost_override', null, $product );
		if ( null !== $ov && (float) $ov > 0 ) {
			return (float) $ov;
		}
		// (v1.12.4) «اتوماسیون قیمت»: اگر فعال باشد، صرف‌نظر از اینکه بازمحاسبه دسته‌ای اجرا شده یا نه،
		// قیمت خرید همیشه به‌صورت زنده از روی «قیمت به درهم × نرخ روز» محاسبه می‌شود — تا لحظه ثبت
		// سفارش و کسر از کیف پول فروشنده همیشه با آخرین نرخ روز هم‌خوان باشد.
		if ( class_exists( 'Dastyar_Price_Automation' ) && ! Dastyar_Price_Automation::is_supplier_product( $product ) && 'yes' === $product->get_meta( '_dastyar_price_automation', true ) ) {
			$aed = $product->get_meta( '_dastyar_price_aed', true );
			if ( '' !== $aed && null !== $aed ) {
				$live = Dastyar_Price_Automation::compute_price( $aed );
				if ( $live > 0 ) {
					return (float) $live;
				}
			}
		}

		$meta = $product->get_meta( '_dastyar_supplier_price', true );
		if ( '' === $meta || null === $meta ) {
			$meta = $product->get_price();
			// محصول متغیر بدون متای تامین روی والد: کوچک‌ترین قیمت خریدِ وارییشن‌ها (v1.7.1)
			// — قبلاً get_price والد متغیر خالی/نادرست برمی‌گشت و لیست فروشنده قیمت‌های معیوب مثل «۱ تومان» نشان می‌داد
			if ( $product->is_type( 'variable' ) ) {
				$prices = array();
				foreach ( $product->get_children() as $vid ) {
					$variation = wc_get_product( $vid );
					if ( ! $variation ) {
						continue;
					}
					$vprice = self::base_cost( $variation );
					if ( $vprice > 0 ) {
						$prices[] = $vprice;
					}
				}
				if ( $prices ) {
					$meta = min( $prices );
				}
			}
		}
		return (float) $meta;
	}

	/**
	 * قیمت تامینِ مؤثر یک فروشندهٔ مشخص = قیمت خرید (base_cost) + فرمول قیمت‌گذاری
	 * مؤثر همان فروشنده (اختصاصی خودش ← گرید او ← فرمول سراسری). اگر $vendor_id
	 * داده نشود، فروشندهٔ واردشدهٔ فعلی در نظر گرفته می‌شود؛ اگر هیچ‌کدام موجود
	 * نباشد یا فرمولی تعریف نشده باشد، نتیجه دقیقاً همان قیمت خرید است (بدون تغییر
	 * نسبت به رفتار قبل از v1.13.22).
	 */
	public static function supplier_price( $product, $vendor_id = null ) {
		$cost = self::base_cost( $product );

		if ( null === $vendor_id ) {
			$vendor_id = get_current_user_id();
		}

		if ( class_exists( 'Dastyar_Pricing_Formulas' ) ) {
			return Dastyar_Pricing_Formulas::apply( $cost, $vendor_id );
		}

		return $cost;
	}

	/**
	 * گزینه‌های ویژگی به لیست تمیز (v1.7.1).
	 * برخی فروشگاه‌ها گزینه‌های ویژگی اختصاصی را با جداکننده «|» در یک رشته وارد می‌کنند
	 * («سفید | مشکی») — بدون این تجزیه، محصول متغیر در سایت فروشنده با یک گزینه واحدِ
	 * متشکل از چ متن چسبیده ساخته می‌شد و مطابقت وارییشن‌ها شکسته می‌شد.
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

	public static function terms( $product_id, $taxonomy ) {
		$out   = array();
		$terms = get_the_terms( $product_id, $taxonomy );
		if ( $terms && ! is_wp_error( $terms ) ) {
			foreach ( $terms as $t ) {
				$out[] = array( 'id' => $t->term_id, 'name' => $t->name, 'slug' => $t->slug );
			}
		}
		return $out;
	}

	public static function images( $product ) {
		$out = array();
		$ids = array_filter( array_merge( array( $product->get_image_id() ), $product->get_gallery_image_ids() ) );
		foreach ( $ids as $aid ) {
			$src = wp_get_attachment_image_src( $aid, 'full' );
			if ( ! $src ) {
				continue;
			}
			$out[] = array(
				'src'  => $src[0],
				'alt'  => (string) get_post_meta( $aid, '_wp_attachment_image_alt', true ),
				'name' => get_the_title( $aid ),
			);
		}
		return $out;
	}

	/**
	 * (v1.12.1) رسانه‌های ترند محصول (ویدیو/عکس اختصاصی) که مدیر مرکز از تب «رسانه‌های ترند»
	 * روی صفحه محصول آپلود کرده — فقط شناسه/نوع/عنوان می‌رود (نه لینک مستقیم فایل)؛
	 * دانلود واقعی از مسیر REST گیت‌شده «/media/{product_id}/{media_id}» انجام می‌شود.
	 */
	public static function trend_media( $product ) {
		$out         = array();
		$product_id  = $product->get_id();
		$collections = array(
			'video' => class_exists( 'Dastyar_Trend_Media' ) ? Dastyar_Trend_Media::get( $product_id, 'video' ) : array(),
			'photo' => class_exists( 'Dastyar_Trend_Media' ) ? Dastyar_Trend_Media::get( $product_id, 'photo' ) : array(),
		);
		foreach ( $collections as $type => $ids ) {
			foreach ( $ids as $aid ) {
				$out[] = array(
					'id'    => (int) $aid,
					'type'  => $type,
					'title' => get_the_title( $aid ) ?: ( 'video' === $type ? 'ویدیو ترند' : 'عکس اختصاصی' ),
				);
			}
		}
		return $out;
	}

	public static function attributes( $product ) {
		$out = array();
		foreach ( $product->get_attributes() as $attr ) {
			if ( ! $attr instanceof WC_Product_Attribute ) {
				continue;
			}
			$is_tax = (bool) $attr->is_taxonomy();
			$options = array();
			if ( $is_tax ) {
				$terms = wc_get_product_terms( $product->get_id(), $attr->get_name(), array( 'fields' => 'names' ) );
				$options = array_values( (array) $terms );
			} else {
				// ویژگی اختصاصی: رشته‌های جداشده با «|» هم تجزیه می‌شوند (v1.7.1)
				$options = self::split_options( (array) $attr->get_options() );
			}
			$out[] = array(
				'name'        => wc_attribute_label( $attr->get_name() ),
				'slug'        => $attr->get_name(),
				'is_taxonomy' => $is_tax,
				'options'     => $options,
				'variation'   => (bool) $attr->get_variation(),
				'visible'     => (bool) $attr->get_visible(),
			);
		}
		return $out;
	}

	public static function variation( WC_Product_Variation $variation, $vendor_id = null ) {
		$attrs = array();
		foreach ( $variation->get_attributes() as $key => $value ) {
			$tax = str_replace( 'attribute_', '', $key );
			if ( taxonomy_exists( $tax ) ) {
				$term    = get_term_by( 'slug', $value, $tax );
				$attrs[] = array(
					'taxonomy' => $tax,
					'name'     => wc_attribute_label( $tax ),
					'value'    => $term ? $term->name : $value,
					'slug'     => $value,
				);
			} else {
				$attrs[] = array(
					'taxonomy' => '',
					'name'     => $tax,
					'value'    => $value,
					'slug'     => '',
				);
			}
		}
		return array(
			'id'             => $variation->get_id(),
			'sku'            => $variation->get_sku(),
			'supplier_price' => self::supplier_price( $variation, $vendor_id ),
			'manage_stock'   => $variation->get_manage_stock(),
			'stock_quantity' => $variation->get_stock_quantity(),
			'stock_status'   => self::ready_status( $variation ),
			'weight'         => $variation->get_weight(),
			'length'         => $variation->get_length(),
			'width'          => $variation->get_width(),
			'height'         => $variation->get_height(),
			'image'          => ( $i = wp_get_attachment_image_src( $variation->get_image_id(), 'full' ) ) ? $i[0] : '',
			'attributes'     => $attrs,
		);
	}
}
