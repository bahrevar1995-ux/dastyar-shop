<?php
/**
 * نویسنده سبک XLSX (بدون وابستگی) — مخصوص گزارش‌های دستیار شاپ.
 * - چندبرگه، راست‌به‌چپ، فونت وزیر (Vazirmatn)، رنگ سازمانی #17a16d
 * - استایل‌های ثابت (عنوان، هدر جدول، ردیف‌های راه‌راه، واریز/کسر، جمع‌ها، KPI)
 * - فرمول (SUM) با مقدار کش‌شده، فریز سطر هدر، فیلتر خودکار، تنظیم چاپ A4 افقی
 * نیازمند ZipArchive (روی تقریباً همه هاست‌های وردپرس موجود است).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Dastyar_Xlsx {

	/* شناسه استایل‌ها (ایندکس cellXfs) */
	const S_DEF = 0, S_TITLE = 1, S_SUB = 2, S_HEAD = 3, S_TXT = 4, S_TXT_Z = 5, S_NUM = 6, S_NUM_Z = 7,
		S_CR = 8, S_CR_Z = 9, S_DB = 10, S_DB_Z = 11, S_TOT_L = 12, S_TOT_N = 13, S_KPI_L = 14, S_KPI_V = 15,
		S_KPI_CR = 16, S_KPI_DB = 17, S_CTR = 18, S_CTR_Z = 19, S_SECT = 20, S_TOT_CR = 21, S_TOT_DB = 22, S_PCT = 23, S_PCT_Z = 24;

	protected $sheets = array();

	public static function available() {
		return class_exists( 'ZipArchive' );
	}

	/**
	 * @param string $name  نام برگه (حداکثر ۳۱ کاراکتر)
	 * @param array  $rows  آرایه سطرها؛ هر سلول: مقدار ساده یا array('v'=>..,'s'=>S_*,'f'=>'SUM(..)')
	 * @param array  $opts  widths[], merges[] (مثل 'A1:G1')، freeze (مثل 'A5')، filter (مثل 'A4:G100')، heights[row=>pt]
	 */
	public function add_sheet( $name, array $rows, array $opts = array() ) {
		$name = preg_replace( '/[\\\\\/\?\*\[\]:]/u', ' ', $name );
		$this->sheets[] = array( 'name' => mb_substr( $name, 0, 31 ), 'rows' => $rows, 'opts' => $opts );
	}

	/** A..Z, AA.. */
	protected static function col( $i ) {
		$s = '';
		for ( $i = (int) $i + 1; $i > 0; $i = intdiv( $i - 1, 26 ) ) {
			$s = chr( 65 + ( $i - 1 ) % 26 ) . $s;
		}
		return $s;
	}

	protected static function esc( $v ) {
		$v = preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', (string) $v );
		return htmlspecialchars( $v, ENT_XML1 | ENT_QUOTES, 'UTF-8' );
	}

	protected function sheet_xml( $sh, $idx ) {
		$o    = $sh['opts'];
		$rows = $sh['rows'];
		$maxc = 0;
		$data = '';
		foreach ( $rows as $ri => $row ) {
			$r  = $ri + 1;
			$ht = isset( $o['heights'][ $r ] ) ? ' ht="' . (float) $o['heights'][ $r ] . '" customHeight="1"' : '';
			$data .= '<row r="' . $r . '"' . $ht . '>';
			foreach ( array_values( (array) $row ) as $ci => $cell ) {
				$maxc = max( $maxc, $ci + 1 );
				$ref  = self::col( $ci ) . $r;
				if ( ! is_array( $cell ) ) {
					$cell = array( 'v' => $cell );
				}
				$s = isset( $cell['s'] ) ? (int) $cell['s'] : 0;
				$v = $cell['v'] ?? '';
				if ( isset( $cell['f'] ) ) {
					$data .= '<c r="' . $ref . '" s="' . $s . '"><f>' . self::esc( $cell['f'] ) . '</f><v>' . ( is_numeric( $v ) ? $v + 0 : 0 ) . '</v></c>';
				} elseif ( is_int( $v ) || is_float( $v ) ) {
					$data .= '<c r="' . $ref . '" s="' . $s . '"><v>' . $v . '</v></c>';
				} elseif ( '' === $v || null === $v ) {
					$data .= '<c r="' . $ref . '" s="' . $s . '"/>';
				} else {
					$data .= '<c r="' . $ref . '" s="' . $s . '" t="inlineStr"><is><t xml:space="preserve">' . self::esc( $v ) . '</t></is></c>';
				}
			}
			$data .= '</row>';
		}

		$cols = '';
		foreach ( (array) ( $o['widths'] ?? array() ) as $i => $w ) {
			$cols .= '<col min="' . ( $i + 1 ) . '" max="' . ( $i + 1 ) . '" width="' . (float) $w . '" customWidth="1"/>';
		}
		$pane = '';
		if ( ! empty( $o['freeze'] ) && preg_match( '/^([A-Z]+)(\d+)$/', $o['freeze'], $m ) ) {
			$ySplit = (int) $m[2] - 1;
			$pane   = '<pane ySplit="' . $ySplit . '" topLeftCell="' . $o['freeze'] . '" activePane="bottomLeft" state="frozen"/><selection pane="bottomLeft"/>';
		}
		$x  = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
		$x .= '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">';
		$x .= '<sheetPr><tabColor rgb="FF17A16D"/><pageSetUpPr fitToPage="1"/></sheetPr>';
		$x .= '<sheetViews><sheetView rightToLeft="1" showGridLines="0" workbookViewId="0"' . ( 0 === $idx ? ' tabSelected="1"' : '' ) . '>' . $pane . '</sheetView></sheetViews>';
		$x .= '<sheetFormatPr defaultRowHeight="21"/>';
		if ( $cols ) {
			$x .= '<cols>' . $cols . '</cols>';
		}
		$x .= '<sheetData>' . $data . '</sheetData>';
		if ( ! empty( $o['filter'] ) ) {
			$x .= '<autoFilter ref="' . self::esc( $o['filter'] ) . '"/>';
		}
		if ( ! empty( $o['merges'] ) ) {
			$x .= '<mergeCells count="' . count( $o['merges'] ) . '">';
			foreach ( $o['merges'] as $mg ) {
				$x .= '<mergeCell ref="' . self::esc( $mg ) . '"/>';
			}
			$x .= '</mergeCells>';
		}
		$x .= '<pageMargins left="0.4" right="0.4" top="0.5" bottom="0.5" header="0.3" footer="0.3"/>';
		$x .= '<pageSetup paperSize="9" orientation="landscape" fitToWidth="1" fitToHeight="0"/>';
		$x .= '<headerFooter><oddFooter>&amp;L&amp;P / &amp;N&amp;Rdastyar.shop</oddFooter></headerFooter>';
		$x .= '</worksheet>';
		return $x;
	}

	protected function styles_xml() {
		$font = function ( $sz, $rgb, $bold = false ) {
			return '<font>' . ( $bold ? '<b/>' : '' ) . '<sz val="' . $sz . '"/><color rgb="FF' . $rgb . '"/><name val="Vazirmatn"/><family val="2"/><scheme val="none"/></font>';
		};
		$fonts = array(
			$font( 10, '2B2C3A' ),        // 0 عادی
			$font( 11, 'FFFFFF', true ),  // 1 هدر
			$font( 16, 'FFFFFF', true ),  // 2 عنوان
			$font( 9, '6B6E84' ),         // 3 خاکستری
			$font( 14, '12875C', true ),  // 4 KPI سبز
			$font( 14, 'A52828', true ),  // 5 KPI قرمز
			$font( 14, '242536', true ),  // 6 KPI سرمه‌ای
			$font( 10, '0F5132', true ),  // 7 واریز
			$font( 10, 'A52828', true ),  // 8 کسر
			$font( 12, '242536', true ),  // 9 تیتر بخش
			$font( 10, '242536', true ),  // 10 جمع
		);
		$fill = function ( $rgb ) {
			return '<fill><patternFill patternType="solid"><fgColor rgb="FF' . $rgb . '"/><bgColor indexed="64"/></patternFill></fill>';
		};
		$fills = '<fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
			. $fill( '17A16D' ) . $fill( '242536' ) . $fill( 'F3FAF6' ) . $fill( 'F6F7FA' ) . $fill( 'E3F4EB' );
		$b = function ( $rgb, $style = 'thin' ) {
			$e = '<color rgb="FF' . $rgb . '"/>';
			return '<border><left style="' . $style . '">' . $e . '</left><right style="' . $style . '">' . $e . '</right><top style="' . $style . '">' . $e . '</top><bottom style="' . $style . '">' . $e . '</bottom><diagonal/></border>';
		};
		$borders = '<border><left/><right/><top/><bottom/><diagonal/></border>'
			. $b( 'DDE1EA' )
			. '<border><left style="thin"><color rgb="FFDDE1EA"/></left><right style="thin"><color rgb="FFDDE1EA"/></right><top style="medium"><color rgb="FF17A16D"/></top><bottom style="thin"><color rgb="FFDDE1EA"/></bottom><diagonal/></border>'
			. '<border><left/><right/><top/><bottom style="medium"><color rgb="FF17A16D"/></bottom><diagonal/></border>';
		// [font, fill, border, numFmt, h, wrap]
		$xf = array(
			array( 0, 0, 0, 0, 'right', 0 ),   // 0 DEF
			array( 2, 2, 0, 0, 'center', 0 ),  // 1 TITLE
			array( 3, 0, 0, 0, 'right', 0 ),   // 2 SUB
			array( 1, 3, 1, 0, 'center', 1 ),  // 3 HEAD
			array( 0, 0, 1, 0, 'right', 1 ),   // 4 TXT
			array( 0, 4, 1, 0, 'right', 1 ),   // 5 TXT_Z
			array( 0, 0, 1, 164, 'center', 0 ), // 6 NUM
			array( 0, 4, 1, 164, 'center', 0 ), // 7 NUM_Z
			array( 7, 0, 1, 164, 'center', 0 ), // 8 CR
			array( 7, 4, 1, 164, 'center', 0 ), // 9 CR_Z
			array( 8, 0, 1, 164, 'center', 0 ), // 10 DB
			array( 8, 4, 1, 164, 'center', 0 ), // 11 DB_Z
			array( 10, 6, 2, 0, 'right', 0 ),   // 12 TOT_L
			array( 10, 6, 2, 164, 'center', 0 ), // 13 TOT_N
			array( 3, 5, 1, 0, 'center', 1 ),   // 14 KPI_L
			array( 6, 0, 1, 164, 'center', 0 ), // 15 KPI_V
			array( 4, 0, 1, 164, 'center', 0 ), // 16 KPI_CR
			array( 5, 0, 1, 164, 'center', 0 ), // 17 KPI_DB
			array( 0, 0, 1, 0, 'center', 0 ),   // 18 CTR
			array( 0, 4, 1, 0, 'center', 0 ),   // 19 CTR_Z
			array( 9, 0, 3, 0, 'right', 0 ),    // 20 SECT
			array( 7, 6, 2, 164, 'center', 0 ), // 21 TOT_CR
			array( 8, 6, 2, 164, 'center', 0 ), // 22 TOT_DB
			array( 0, 0, 1, 165, 'center', 0 ), // 23 PCT
			array( 0, 4, 1, 165, 'center', 0 ), // 24 PCT_Z
		);
		$xfs = '';
		foreach ( $xf as $d ) {
			$xfs .= '<xf numFmtId="' . $d[3] . '" fontId="' . $d[0] . '" fillId="' . $d[1] . '" borderId="' . $d[2] . '" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyNumberFormat="1" applyAlignment="1">'
				. '<alignment horizontal="' . $d[4] . '" vertical="center"' . ( $d[5] ? ' wrapText="1"' : '' ) . ' readingOrder="2"/></xf>';
		}
		$x  = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
		$x .= '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';
		$x .= '<numFmts count="2"><numFmt numFmtId="164" formatCode="#,##0"/><numFmt numFmtId="165" formatCode="0.0&quot;٪&quot;"/></numFmts>';
		$x .= '<fonts count="' . count( $fonts ) . '">' . implode( '', $fonts ) . '</fonts>';
		$x .= '<fills count="7">' . $fills . '</fills>';
		$x .= '<borders count="4">' . $borders . '</borders>';
		$x .= '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>';
		$x .= '<cellXfs count="' . count( $xf ) . '">' . $xfs . '</cellXfs>';
		$x .= '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>';
		$x .= '</styleSheet>';
		return $x;
	}

	/** محتوای باینری فایل xlsx یا false */
	public function build() {
		if ( ! self::available() || ! $this->sheets ) {
			return false;
		}
		$tmp = function_exists( 'wp_tempnam' ) ? wp_tempnam( 'dastyar-xlsx' ) : tempnam( sys_get_temp_dir(), 'dxl' );
		$zip = new ZipArchive();
		if ( true !== $zip->open( $tmp, ZipArchive::OVERWRITE | ZipArchive::CREATE ) ) {
			return false;
		}
		$ct  = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
		$wb  = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><bookViews><workbookView activeTab="0"/></bookViews><sheets>';
		$rel = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
		$dn  = '';
		foreach ( $this->sheets as $i => $sh ) {
			$n   = $i + 1;
			$ct .= '<Override PartName="/xl/worksheets/sheet' . $n . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
			$wb .= '<sheet name="' . self::esc( $sh['name'] ) . '" sheetId="' . $n . '" r:id="rId' . $n . '"/>';
			$rel .= '<Relationship Id="rId' . $n . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $n . '.xml"/>';
			if ( ! empty( $sh['opts']['filter'] ) && preg_match( '/^([A-Z]+)(\d+):([A-Z]+)(\d+)$/', $sh['opts']['filter'], $m ) ) {
				$dn .= '<definedName name="_xlnm._FilterDatabase" localSheetId="' . $i . '" hidden="1">\'' . self::esc( $sh['name'] ) . '\'!$' . $m[1] . '$' . $m[2] . ':$' . $m[3] . '$' . $m[4] . '</definedName>';
			}
			$zip->addFromString( 'xl/worksheets/sheet' . $n . '.xml', $this->sheet_xml( $sh, $i ) );
		}
		$n    = count( $this->sheets ) + 1;
		$rel .= '<Relationship Id="rId' . $n . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>';
		$wb  .= '</sheets>' . ( $dn ? '<definedNames>' . $dn . '</definedNames>' : '' ) . '</workbook>';
		$ct  .= '</Types>';
		$zip->addFromString( '[Content_Types].xml', $ct );
		$zip->addFromString( '_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>' );
		$zip->addFromString( 'xl/workbook.xml', $wb );
		$zip->addFromString( 'xl/_rels/workbook.xml.rels', $rel );
		$zip->addFromString( 'xl/styles.xml', $this->styles_xml() );
		$zip->close();
		$bin = file_get_contents( $tmp );
		@unlink( $tmp ); // phpcs:ignore
		return $bin;
	}
}
