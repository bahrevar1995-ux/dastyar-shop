<?php
/**
 * Dastyar_Aed_Grid — «ویرایش سریع قیمت درهمی» (v1.13.19)
 *
 * جدول اکسل‌مانند برای وارد کردن سریع قیمت درهم + موجودی محصولات ساده،
 * با ذخیرهٔ آنی هر سلول (بدون دکمه ذخیره/رفرش صفحه) از طریق AJAX.
 * فقط محصولات «ساده» را پوشش می‌دهد؛ وارییشن‌های محصولات متغیر همچنان از
 * صفحهٔ ویرایش خودِ محصول ویرایش می‌شوند.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Dastyar_Aed_Grid {

	const PER_PAGE = 100;

	/** برچسب و رنگ نشان وضعیت موجودی — هماهنگ با پالت برند سایر بخش‌ها */
	protected static function stock_badge( $status ) {
		$map = array(
			'instock'     => array( 'موجود', '#17a16d' ),
			'outofstock'  => array( 'ناموجود', '#c0392b' ),
			'onbackorder' => array( 'پیش‌فروش', '#b7791f' ),
		);
		return $map[ $status ] ?? array( $status, '#6b7280' );
	}

	/** رندر صفحهٔ مدیریت */
	public static function page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'دسترسی غیرمجاز' );
		}

		$rate         = Dastyar_Price_Automation::rate();
		$search       = sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) );
		$paged        = max( 1, (int) ( $_GET['paged'] ?? 1 ) );
		$stock_filter = sanitize_key( wp_unslash( $_GET['stock'] ?? '' ) );
		$aed_filter   = sanitize_key( wp_unslash( $_GET['aed'] ?? '' ) );

		$allowed_stock = array( 'instock', 'outofstock', 'onbackorder' );
		if ( ! in_array( $stock_filter, $allowed_stock, true ) ) {
			$stock_filter = '';
		}
		$allowed_aed = array( 'aed', 'no_aed', 'auto_on', 'auto_off' );
		if ( ! in_array( $aed_filter, $allowed_aed, true ) ) {
			$aed_filter = '';
		}

		$args = array(
			'status'   => array( 'publish', 'draft', 'private' ),
			'type'     => array( 'simple' ),
			'limit'    => self::PER_PAGE,
			'page'     => $paged,
			'orderby'  => 'title',
			'order'    => 'ASC',
			'paginate' => true,
		);
		if ( '' !== $search ) {
			$args['s'] = $search;
		}
		if ( '' !== $stock_filter ) {
			$args['stock_status'] = array( $stock_filter );
		}

		$meta_query = array();
		if ( 'aed' === $aed_filter ) {
			$meta_query[] = array(
				'key'     => Dastyar_Price_Automation::META_AED,
				'value'   => 0,
				'compare' => '>',
				'type'    => 'DECIMAL',
			);
		} elseif ( 'no_aed' === $aed_filter ) {
			$meta_query[] = array(
				'relation' => 'OR',
				array( 'key' => Dastyar_Price_Automation::META_AED, 'compare' => 'NOT EXISTS' ),
				array( 'key' => Dastyar_Price_Automation::META_AED, 'value' => '', 'compare' => '=' ),
				array( 'key' => Dastyar_Price_Automation::META_AED, 'value' => 0, 'compare' => '<=', 'type' => 'DECIMAL' ),
			);
		} elseif ( 'auto_on' === $aed_filter ) {
			$meta_query[] = array( 'key' => Dastyar_Price_Automation::META_ENABLED, 'value' => 'yes', 'compare' => '=' );
		} elseif ( 'auto_off' === $aed_filter ) {
			$meta_query[] = array(
				'relation' => 'OR',
				array( 'key' => Dastyar_Price_Automation::META_ENABLED, 'compare' => 'NOT EXISTS' ),
				array( 'key' => Dastyar_Price_Automation::META_ENABLED, 'value' => 'yes', 'compare' => '!=' ),
			);
		}
		if ( $meta_query ) {
			$args['meta_query'] = $meta_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		}

		$result   = wc_get_products( $args );
		$products = $result->products;
		$pages    = (int) $result->max_num_pages;
		$total    = (int) $result->total;

		$base_url = admin_url( 'admin.php?page=dastyar-aed-grid' );

		echo '<div class="wrap dastyar-aed-wrap" dir="rtl">';

		// هدر برند — همان الگوی گرادیان سبز سایر بخش‌ها
		echo '<div class="dastyar-aed-hero">';
		echo '<h1>💱 ویرایش سریع قیمت درهمی</h1>';
		printf(
			'<p>فقط محصولات ساده اینجا فهرست می‌شوند؛ برای وارییشن‌های محصولات متغیر همچنان از صفحهٔ ویرایش خودِ محصول استفاده کنید. هر تغییر در جدول، مثل اکسل، بلافاصله ذخیره می‌شود. قیمتی که اینجا محاسبه می‌شود «قیمت خرید» است — قیمت تامینِ نهایی هر فروشنده از روی همین قیمت + <a href="%s" style="color:#fff;text-decoration:underline">فرمول قیمت‌گذاری</a> او تعیین می‌شود.</p>',
			esc_url( admin_url( 'admin.php?page=dastyar-pricing-formulas' ) )
		);
		if ( $rate <= 0 ) {
			printf(
				'<div class="dastyar-aed-notice warn">⚠️ نرخ روز درهم هنوز تنظیم نشده — ستون «قیمت خرید» صفر نمایش داده می‌شود تا وقتی از <a href="%s">وضعیت و تنظیمات ← اتوماسیون قیمت</a> نرخ روز را وارد کنید.</div>',
				esc_url( admin_url( 'admin.php?page=dastyar-status' ) )
			);
		} else {
			printf(
				'<div class="dastyar-aed-notice ok">نرخ روز درهم فعلی: <strong>%s تومان</strong> · <strong>%s</strong> محصول در این فهرست</div>',
				esc_html( number_format_i18n( $rate ) ),
				esc_html( number_format_i18n( $total ) )
			);
		}
		echo '</div>';

		// نوار فیلتر/جستجو
		echo '<form method="get" class="dastyar-aed-toolbar">';
		echo '<input type="hidden" name="page" value="dastyar-aed-grid">';
		printf( '<input type="search" name="s" value="%s" placeholder="🔍 جستجوی نام یا SKU…" class="dastyar-aed-search">', esc_attr( $search ) );

		echo '<select name="stock" class="dastyar-aed-select" onchange="this.form.submit()">';
		echo '<option value="">همهٔ وضعیت‌های موجودی</option>';
		foreach ( array( 'instock' => 'موجود', 'outofstock' => 'ناموجود', 'onbackorder' => 'پیش‌فروش' ) as $k => $label ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $k ), selected( $stock_filter, $k, false ), esc_html( $label ) );
		}
		echo '</select>';

		echo '<select name="aed" class="dastyar-aed-select" onchange="this.form.submit()">';
		$aed_opts = array(
			''         => 'همهٔ محصولات',
			'aed'      => '💱 درهمی (قیمت درهم دارند)',
			'no_aed'   => '🚫 غیردرهمی',
			'auto_on'  => '⚙️ اتوماسیون فعال',
			'auto_off' => '⏸ اتوماسیون غیرفعال',
		);
		foreach ( $aed_opts as $k => $label ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $k ), selected( $aed_filter, $k, false ), esc_html( $label ) );
		}
		echo '</select>';

		echo '<button class="button button-primary dastyar-aed-btn">اعمال فیلتر</button>';
		if ( '' !== $search || '' !== $stock_filter || '' !== $aed_filter ) {
			printf( '<a class="dastyar-aed-reset" href="%s">پاک‌کردن فیلترها</a>', esc_url( $base_url ) );
		}
		echo '</form>';

		echo '<div class="dastyar-aed-card">';
		echo '<table class="dastyar-aed-table" id="dastyar-aed-table"><thead><tr>'
			. '<th style="width:46px"></th>'
			. '<th>محصول</th>'
			. '<th style="width:100px">موجودی</th>'
			. '<th style="width:140px">وضعیت موجودی</th>'
			. '<th style="width:130px">قیمت حال حاضر</th>'
			. '<th style="width:110px">قیمت درهم</th>'
			. '<th style="width:84px">اتوماسیون</th>'
			. '<th style="width:150px">قیمت خرید (محاسبه‌شده)</th>'
			. '<th style="width:44px"></th>'
			. '</tr></thead><tbody>';

		if ( ! $products ) {
			echo '<tr><td colspan="9" class="dastyar-aed-empty">محصولی با این فیلترها یافت نشد.</td></tr>';
		}

		foreach ( $products as $product ) {
			$pid        = $product->get_id();
			$aed        = (string) $product->get_meta( Dastyar_Price_Automation::META_AED, true );
			$auto_on    = 'yes' === $product->get_meta( Dastyar_Price_Automation::META_ENABLED, true );
			$computed   = (float) $product->get_meta( '_dastyar_supplier_price', true );
			$qty        = $product->get_stock_quantity();
			$status     = $product->get_stock_status();
			$cur_price  = $product->get_price();
			$reg_price  = $product->get_regular_price();
			$on_sale    = $product->is_on_sale() && '' !== (string) $product->get_sale_price();
			list( $badge_label, $badge_color ) = self::stock_badge( $status );

			printf( '<tr data-pid="%d" class="%s">', (int) $pid, $auto_on ? 'dastyar-aed-row-auto' : '' );
			printf( '<td>%s</td>', wp_kses_post( $product->get_image( array( 32, 32 ) ) ) );
			printf(
				'<td><strong>%s</strong><br><span class="dastyar-aed-sku">%s</span></td>',
				esc_html( $product->get_name() ),
				esc_html( $product->get_sku() )
			);
			printf(
				'<td><input type="number" class="dag-field" data-field="stock_quantity" value="%s"></td>',
				esc_attr( null === $qty ? '' : (string) $qty )
			);
			echo '<td><select class="dag-field dastyar-aed-stock-select" data-field="stock_status" data-color="' . esc_attr( $badge_color ) . '" style="background:' . esc_attr( $badge_color ) . '">';
			foreach ( array( 'instock' => 'موجود', 'outofstock' => 'ناموجود', 'onbackorder' => 'پیش‌فروش' ) as $k => $label ) {
				printf( '<option value="%s"%s>%s</option>', esc_attr( $k ), selected( $status, $k, false ), esc_html( $label ) );
			}
			echo '</select></td>';
			printf(
				'<td class="dastyar-aed-current">%s%s</td>',
				wp_kses_post( wc_price( $cur_price ) ),
				( $on_sale && $reg_price ) ? '<br><s class="dastyar-aed-regular">' . wp_kses_post( wc_price( $reg_price ) ) . '</s>' : ''
			);
			if ( Dastyar_Price_Automation::is_supplier_product( $product ) ) {
				echo '<td colspan="2" style="text-align:center;color:#6b7280;font-size:12px">💵 تومانی (محصول تامین‌کننده)</td>';
			} else {
				printf(
					'<td><input type="number" step="0.01" min="0" class="dag-field" data-field="aed_price" value="%s" style="direction:ltr"></td>',
					esc_attr( $aed )
				);
				printf(
					'<td style="text-align:center"><label class="dastyar-aed-switch"><input type="checkbox" class="dag-field" data-field="automation" %s><span></span></label></td>',
					checked( $auto_on, true, false )
				);
			}
			printf( '<td class="dag-computed">%s</td>', $computed > 0 ? wp_kses_post( wc_price( $computed ) ) : '<span class="dastyar-aed-dash">—</span>' );
			echo '<td class="dag-status"></td>';
			echo '</tr>';
		}
		echo '</tbody></table>';
		echo '</div>';

		if ( $pages > 1 ) {
			echo '<div class="tablenav"><div class="tablenav-pages">';
			echo wp_kses_post( paginate_links( array(
				'base'      => add_query_arg( 'paged', '%#%' ),
				'format'    => '',
				'current'   => $paged,
				'total'     => $pages,
				'prev_text' => '«',
				'next_text' => '»',
			) ) );
			echo '</div></div>';
		}

		echo '</div>';

		self::inline_assets( $rate );
	}

	/** CSS/JS ذخیرهٔ آنی — بدون فایل جدا، فقط برای همین صفحه */
	protected static function inline_assets( $rate ) {
		$nonce = wp_create_nonce( 'dastyar_aed_grid' );
		?>
		<style>
			.dastyar-aed-wrap { max-width: 1280px; }
			.dastyar-aed-hero {
				background: linear-gradient(135deg,#17a16d,#0f7a52);
				color: #fff;
				border-radius: 16px;
				padding: 20px 24px;
				margin: 14px 0 16px;
				box-shadow: 0 5px 18px rgba(23,161,109,.18);
			}
			.dastyar-aed-hero h1 { color: #fff; margin: 0 0 6px; font-size: 21px; }
			.dastyar-aed-hero p { margin: 0; opacity: .92; font-size: 13px; max-width: 760px; }
			.dastyar-aed-notice { margin-top: 12px; border-radius: 10px; padding: 8px 14px; font-size: 12.5px; font-weight: 700; display: inline-block; }
			.dastyar-aed-notice.ok { background: rgba(255,255,255,.16); color: #fff; }
			.dastyar-aed-notice.warn { background: #fff6e0; color: #7a5b00; border: 1px solid #f0d488; }

			.dastyar-aed-toolbar { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin: 0 0 16px; }
			.dastyar-aed-search { min-width: 260px; border: 1.5px solid #cdeee0; border-radius: 10px; padding: 7px 12px; }
			.dastyar-aed-select { border: 1.5px solid #cdeee0; border-radius: 10px; padding: 7px 10px; background: #fff; }
			.dastyar-aed-btn.button-primary { background: #17a16d; border-color: #17a16d; border-radius: 10px; font-weight: 700; }
			.dastyar-aed-reset { color: #c0392b; font-size: 12.5px; text-decoration: none; margin-inline-start: 4px; }
			.dastyar-aed-reset:hover { text-decoration: underline; }

			.dastyar-aed-card {
				background: #fff;
				border: 1.5px solid #e3ebe7;
				border-radius: 16px;
				overflow: hidden;
				box-shadow: 0 5px 18px rgba(23,161,109,.08);
			}
			.dastyar-aed-table { width: 100%; border-collapse: separate; border-spacing: 0; font-size: 13px; }
			.dastyar-aed-table thead th {
				background: #f0f8f4;
				color: #0f5132;
				font-weight: 700;
				padding: 10px 8px;
				border-bottom: 1.5px solid #d9ece2;
			}
			.dastyar-aed-table td { vertical-align: middle; padding: 8px; border-bottom: 1px solid #eef3f0; }
			.dastyar-aed-table tbody tr:hover { background: #f8fcfa; }
			.dastyar-aed-table tbody tr.dastyar-aed-row-auto { background: #f4fbf8; }
			.dastyar-aed-table tbody tr.dastyar-aed-row-auto:hover { background: #eef8f2; }
			.dastyar-aed-empty { text-align: center; padding: 28px 0; color: #6b7280; }
			.dastyar-aed-sku { direction: ltr; display: inline-block; color: #6b7280; font-size: 11.5px; }
			.dastyar-aed-current { font-weight: 700; }
			.dastyar-aed-regular { color: #9aa5a1; font-weight: 400; font-size: 11.5px; }
			.dastyar-aed-dash { color: #b6c0bc; }

			.dastyar-aed-table input[type="number"] {
				width: 100%; border: 1.5px solid #cdeee0; border-radius: 8px; padding: 5px 8px;
			}
			.dastyar-aed-table input[type="number"]:focus { border-color: #17a16d; outline: none; box-shadow: 0 0 0 2px rgba(23,161,109,.15); }
			.dastyar-aed-stock-select {
				width: 100%; border: 0; border-radius: 20px; padding: 5px 10px; color: #fff; font-weight: 700; font-size: 11.5px;
				appearance: none; -webkit-appearance: none; text-align: center; cursor: pointer;
			}

			/* سوییچ اتوماسیون */
			.dastyar-aed-switch { position: relative; display: inline-block; width: 38px; height: 22px; }
			.dastyar-aed-switch input { opacity: 0; width: 0; height: 0; }
			.dastyar-aed-switch span {
				position: absolute; cursor: pointer; inset: 0; background: #d9ece2; border-radius: 22px; transition: .18s;
			}
			.dastyar-aed-switch span::before {
				content: ""; position: absolute; height: 16px; width: 16px; inset-inline-start: 3px; top: 3px;
				background: #fff; border-radius: 50%; transition: .18s; box-shadow: 0 1px 3px rgba(0,0,0,.25);
			}
			.dastyar-aed-switch input:checked + span { background: #17a16d; }
			.dastyar-aed-switch input:checked + span::before { transform: translateX(16px); }

			#dastyar-aed-table td { vertical-align: middle; }
			.dag-status { font-size: 12px; white-space: nowrap; }
			.dag-status.ok::after { content: "✔"; color: #12875c; font-weight: 800; }
			.dag-status.err { color: #c0392b; }
			.dag-field.dag-saving { opacity: .55; }
		</style>
		<script>
		(function(){
			var nonce      = <?php echo wp_json_encode( $nonce ); ?>;
			var rate       = <?php echo wp_json_encode( (float) $rate ); ?>;
			var ajaxUrl    = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
			var timers     = {};
			var stockColor = { instock: '#17a16d', outofstock: '#c0392b', onbackorder: '#b7791f' };

			function fmtToman(n){
				n = Math.round(n || 0);
				return n.toLocaleString('en-US') + ' تومان';
			}

			function save(row, field, value){
				var pid = row.getAttribute('data-pid');
				var statusEl = row.querySelector('.dag-status');
				statusEl.className = 'dag-status';
				statusEl.textContent = '…';

				var body = new URLSearchParams();
				body.set('action', 'dastyar_aed_grid_save');
				body.set('nonce', nonce);
				body.set('product_id', pid);
				body.set('field', field);
				body.set('value', value);

				fetch(ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
					.then(function(r){ return r.json(); })
					.then(function(res){
						if (res && res.success) {
							statusEl.className = 'dag-status ok';
							statusEl.textContent = '';
							var computedCell = row.querySelector('.dag-computed');
							if (computedCell && res.data) {
								computedCell.innerHTML = res.data.computed > 0 ? res.data.computed_html : '—';
							}
						} else {
							statusEl.className = 'dag-status err';
							statusEl.textContent = (res && res.data && res.data.message) ? res.data.message : 'خطا در ذخیره';
						}
					})
					.catch(function(){
						statusEl.className = 'dag-status err';
						statusEl.textContent = 'خطای شبکه';
					});
			}

			document.querySelectorAll('#dastyar-aed-table .dag-field').forEach(function(el){
				var row = el.closest('tr');

				// پیش‌نمایش آنی قیمت تومانی هنگام تایپ قیمت درهم — قبل از پاسخ سرور
				if (el.dataset.field === 'aed_price') {
					el.addEventListener('input', function(){
						var auto = row.querySelector('[data-field="automation"]');
						var cell = row.querySelector('.dag-computed');
						if (auto && auto.checked && rate > 0 && cell) {
							var val = parseFloat(el.value) || 0;
							cell.textContent = val > 0 ? fmtToman(val * rate) : '—';
						}
					});
				}

				// رنگ آنی نشان وضعیت موجودی هنگام تغییر انتخاب
				if (el.dataset.field === 'stock_status') {
					el.addEventListener('change', function(){
						el.style.background = stockColor[el.value] || '#6b7280';
					});
				}

				var evt = (el.type === 'checkbox' || el.tagName === 'SELECT') ? 'change' : 'input';
				el.addEventListener(evt, function(){
					var field = el.dataset.field;
					var value = el.type === 'checkbox' ? (el.checked ? 'yes' : 'no') : el.value;
					var key   = row.getAttribute('data-pid') + ':' + field;
					clearTimeout(timers[key]);
					var delay = (field === 'stock_status' || field === 'automation') ? 0 : 600;
					timers[key] = setTimeout(function(){ save(row, field, value); }, delay);
				});
			});
		})();
		</script>
		<?php
	}

	/** هندلر AJAX ذخیرهٔ آنی هر سلول */
	public static function ajax_save() {
		check_ajax_referer( 'dastyar_aed_grid', 'nonce' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => 'دسترسی غیرمجاز' ), 403 );
		}

		$product_id = (int) ( $_POST['product_id'] ?? 0 );
		$field      = sanitize_key( (string) ( $_POST['field'] ?? '' ) );
		$value      = wp_unslash( $_POST['value'] ?? '' );

		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			wp_send_json_error( array( 'message' => 'محصول یافت نشد.' ), 404 );
		}

		switch ( $field ) {
			case 'stock_quantity':
				$raw = trim( (string) $value );
				if ( '' === $raw ) {
					$product->set_manage_stock( false );
					$product->set_stock_quantity( null );
				} else {
					$product->set_manage_stock( true );
					$product->set_stock_quantity( (int) $raw );
				}
				break;

			case 'stock_status':
				$allowed = array( 'instock', 'outofstock', 'onbackorder' );
				if ( ! in_array( $value, $allowed, true ) ) {
					wp_send_json_error( array( 'message' => 'وضعیت موجودی نامعتبر است.' ), 400 );
				}
				$product->set_stock_status( $value );
				break;

			case 'aed_price':
			case 'automation':
				if ( Dastyar_Price_Automation::is_supplier_product( $product ) ) {
					wp_send_json_error( array( 'message' => 'قیمت محصول تامین‌کننده تومانی است و درهمی نمی‌شود.' ), 400 );
				}
				if ( 'automation' === $field ) {
					$product->update_meta_data( Dastyar_Price_Automation::META_ENABLED, 'yes' === $value ? 'yes' : 'no' );
					break;
				}
				$product->update_meta_data( Dastyar_Price_Automation::META_AED, wc_format_decimal( $value ) );
				break;

			default:
				wp_send_json_error( array( 'message' => 'فیلد نامعتبر است.' ), 400 );
		}

		$product->save();

		// اگر اتوماسیون فعال است، بلافاصله قیمت تومانی هم از روی فرمول بازمحاسبه شود
		$computed = (float) $product->get_meta( '_dastyar_supplier_price', true );
		if ( 'yes' === $product->get_meta( Dastyar_Price_Automation::META_ENABLED, true ) ) {
			Dastyar_Price_Automation::apply_to_product( $product );
			$product  = wc_get_product( $product_id );
			$computed = (float) $product->get_meta( '_dastyar_supplier_price', true );
		}

		wp_send_json_success( array(
			'saved'         => true,
			'computed'      => $computed,
			'computed_html' => wp_kses_post( wc_price( $computed ) ),
		) );
	}
}
