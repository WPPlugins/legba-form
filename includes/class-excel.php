<?php
/**
 * Excel export (.xlsx) of the entries, written with ZipArchive: no library needed.
 *
 * @package LegbaForm
 */

namespace LegbaForm;

defined( 'ABSPATH' ) || exit;

/**
 * Excel.
 */
class Excel {

	/**
	 * Hooks.
	 */
	public static function hooks() {
		add_action( 'legba_form_entries_toolbar', array( __CLASS__, 'button' ), 5 );
		add_action( 'admin_post_legba_form_xlsx', array( __CLASS__, 'handle' ) );
	}

	/**
	 * "Export Excel" button.
	 *
	 * @param array $f Filters.
	 */
	public static function button( $f ) {
		if ( ! class_exists( '\ZipArchive' ) ) {
			return;
		}
		$url = wp_nonce_url(
			add_query_arg(
				array_filter(
					array(
						'action' => 'legba_form_xlsx',
						'form'   => $f['form'],
						'status' => $f['status'],
						's'      => $f['search'],
						'from'   => $f['from'],
						'to'     => $f['to'],
					)
				),
				admin_url( 'admin-post.php' )
			),
			'legba_form_xlsx'
		);
		echo '<a class="button" href="' . esc_url( $url ) . '"><span class="dashicons dashicons-media-spreadsheet" aria-hidden="true"></span> ' . esc_html__( 'Export Excel', 'legba-form' ) . '</a>';
	}

	/**
	 * Column letters (0 → A, 26 → AA). Pure.
	 *
	 * @param int $n Index.
	 * @return string
	 */
	public static function col( $n ) {
		$s = '';
		for ( $n = (int) $n + 1; $n > 0; $n = (int) ( ( $n - 1 ) / 26 ) ) {
			$s = chr( 65 + ( $n - 1 ) % 26 ) . $s;
		}
		return $s;
	}

	/**
	 * XLSX bytes of rows (first row bold). Pure apart from ZipArchive.
	 *
	 * @param array  $rows  Rows.
	 * @param string $title Sheet title.
	 * @return string
	 */
	public static function xlsx( array $rows, $title ) {
		$x     = static fn( $s ) => htmlspecialchars( (string) $s, ENT_XML1 | ENT_QUOTES, 'UTF-8' );
		$sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><sheetData>';
		foreach ( array_values( $rows ) as $r => $row ) {
			$sheet .= '<row r="' . ( $r + 1 ) . '">';
			foreach ( array_values( $row ) as $c => $cell ) {
				$ref = self::col( $c ) . ( $r + 1 );
				$val = (string) $cell;
				// Text cells are never formulas in this file: the CSV protection quote is not needed.
				$val = preg_match( '/^\'[=+\-@]/', $val ) ? substr( $val, 1 ) : $val;
				$val = preg_replace( '/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}]/u', '', $val );
				if ( $r > 0 && is_numeric( $cell ) && ! preg_match( '/^0\d/', (string) $cell ) && strlen( (string) $cell ) < 15 ) {
					$sheet .= '<c r="' . $ref . '"><v>' . $x( $cell ) . '</v></c>';
				} else {
					$sheet .= '<c r="' . $ref . '" t="inlineStr"' . ( 0 === $r ? ' s="1"' : '' ) . '><is><t xml:space="preserve">' . $x( $val ) . '</t></is></c>';
				}
			}
			$sheet .= '</row>';
		}
		$sheet .= '</sheetData></worksheet>';
		$name   = $x( mb_substr( preg_replace( '/[\\\\\/?*\[\]:]/', ' ', (string) $title ), 0, 31 ) );
		$tmp    = wp_tempnam( 'legba-form-xlsx' );
		$zip    = new \ZipArchive();
		$zip->open( $tmp, \ZipArchive::OVERWRITE );
		$zip->addFromString( '[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>' );
		$zip->addFromString( '_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>' );
		$zip->addFromString( 'xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="' . ( '' !== $name ? $name : 'Entries' ) . '" sheetId="1" r:id="rId1"/></sheets></workbook>' );
		$zip->addFromString( 'xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>' );
		$zip->addFromString( 'xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf/></cellStyleXfs><cellXfs count="2"><xf fontId="0" xfId="0"/><xf fontId="1" xfId="0" applyFont="1"/></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>' );
		$zip->addFromString( 'xl/worksheets/sheet1.xml', $sheet );
		$zip->close();
		$bytes = (string) file_get_contents( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- temporary file.
		wp_delete_file( $tmp );
		return $bytes;
	}

	/**
	 * Excel download of the current entries view.
	 */
	public static function handle() {
		check_admin_referer( 'legba_form_xlsx' );
		if ( ! current_user_can( Settings::capability() ) || ! class_exists( '\ZipArchive' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'legba-form' ), 403 );
		}
		$f       = Entries_Admin::filters();
		$form    = $f['form'] ? Forms::get( $f['form'] ) : null;
		$entries = Entries::query(
			$f['form'],
			array(
				'status'   => $f['status'],
				'search'   => $f['search'],
				'from'     => $f['from'],
				'to'       => $f['to'],
				'per_page' => 5000,
				'order'    => 'asc',
			)
		);
		$bytes   = self::xlsx( Entries_Admin::csv_rows( $form, $entries ), $form ? $form['title'] : __( 'Entries', 'legba-form' ) );
		nocache_headers();
		header( 'Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( 'entries-' . ( $form ? sanitize_title( $form['title'] ) : 'all' ) . '-' . gmdate( 'Y-m-d' ) . '.xlsx' ) . '"' );
		header( 'Content-Length: ' . strlen( $bytes ) );
		echo $bytes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- binary file.
		exit;
	}
}
