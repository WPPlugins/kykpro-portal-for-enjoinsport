<?php
/**
 * Экспорт данных API в XLSX и PDF.
 *
 * @package EnJoinSport_API
 */

defined( 'ABSPATH' ) || exit;

/**
 * Класс KYKPRO_EJS_Export — выгрузка полных списков разделов в файлы.
 */
class KYKPRO_EJS_Export {

	/**
	 * Записей на страницу при постраничном обходе.
	 */
	const PER_PAGE = 100;

	/**
	 * Максимум записей в одном файле экспорта.
	 */
	const MAX_ROWS = 1000;

	/**
	 * Максимум колонок в PDF.
	 */
	const PDF_MAX_COLUMNS = 8;

	/**
	 * Конструктор: регистрирует обработчик admin-post.
	 */
	public function __construct() {
		add_action( 'admin_post_kykpro_ejs_export', array( $this, 'handle_export' ) );
	}

	/**
	 * Обработчик admin-post.php?action=kykpro_ejs_export.
	 */
	public function handle_export() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Недостаточно прав.', 'kykpro-portal-for-enjoinsport' ), 403 );
		}

		$tab    = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		$format = isset( $_GET['format'] ) ? sanitize_key( wp_unslash( $_GET['format'] ) ) : '';

		check_admin_referer( 'kykpro_ejs_export_' . $tab . '_' . $format, 'kykpro_ejs_nonce' );
		if ( ! extension_loaded( 'mbstring' ) || ! extension_loaded( 'zlib' ) ) {
			wp_die( esc_html__( 'Для экспорта включите расширения PHP mbstring и zlib.', 'kykpro-portal-for-enjoinsport' ) );
		}

		$tabs = KYKPRO_EJS_Admin::get_tabs();
		if ( ! isset( $tabs[ $tab ] ) ) {
			wp_die( esc_html__( 'Неизвестный раздел экспорта.', 'kykpro-portal-for-enjoinsport' ) );
		}

		if ( ! in_array( $format, array( 'xls', 'pdf' ), true ) ) {
			wp_die( esc_html__( 'Неизвестный формат экспорта.', 'kykpro-portal-for-enjoinsport' ) );
		}

		$rows = $this->fetch_all_rows( $tab );
		if ( is_wp_error( $rows ) ) {
			wp_die(
				sprintf(
					/* translators: %s — текст ошибки API. */
					esc_html__( 'Не удалось получить данные для экспорта: %s', 'kykpro-portal-for-enjoinsport' ),
					esc_html( $rows->get_error_message() )
				),
				esc_html__( 'Ошибка экспорта', 'kykpro-portal-for-enjoinsport' )
			);
		}

		if ( empty( $rows ) ) {
			wp_die( esc_html__( 'Нет данных для экспорта: раздел пуст.', 'kykpro-portal-for-enjoinsport' ) );
		}

		$filename = 'enjoinsport_' . $tab . '_' . date_i18n( 'Y-m-d_H-i' ) . ( 'xls' === $format ? '.xlsx' : '.pdf' );

		if ( 'xls' === $format ) {
			$this->export_xls( $tabs[ $tab ], $rows, $filename );
		} else {
			$this->export_pdf( $tabs[ $tab ], $rows, $filename );
		}

		exit;
	}

	/**
	 * Запрашивает одну страницу списка раздела.
	 *
	 * @param string $tab   Slug раздела.
	 * @param int    $page  Страница.
	 * @param int    $count Записей на страницу.
	 * @return array
	 */
	private function fetch_page( $tab, $page, $count ) {
		switch ( $tab ) {
			case 'applications':
				return KYKPRO_EJS_API::get_applications( $page, $count );
			case 'users':
				return KYKPRO_EJS_API::get_users(
					array(
						'page'  => $page,
						'count' => $count,
					)
				);
			case 'organizations':
				return KYKPRO_EJS_API::get_organizations( $page, $count );
			case 'documents':
				return KYKPRO_EJS_API::get_documents( $page, $count );
			case 'inventory':
				return KYKPRO_EJS_API::get_inventory( $page, $count );
			case 'payments':
				return KYKPRO_EJS_API::get_payments( $page, $count );
			case 'competitions':
			default:
				return KYKPRO_EJS_API::get_competitions( $page, $count );
		}
	}

	/**
	 * Собирает полный список раздела постранично (по 100, лимит 1000 записей).
	 *
	 * @param string $tab Slug раздела.
	 * @return array|WP_Error
	 */
	private function fetch_all_rows( $tab ) {
		$all  = array();
		$page = 1;

		while ( count( $all ) < self::MAX_ROWS ) {
			$result = $this->fetch_page( $tab, $page, self::PER_PAGE );

			if ( ! empty( $result['error'] ) ) {
				return new WP_Error( 'kykpro_ejs_export', $result['message'] );
			}

			$rows = KYKPRO_EJS_API::extract_rows( $result['data'] );
			if ( empty( $rows ) ) {
				break;
			}

			foreach ( $rows as $row ) {
				$all[] = $row;
				if ( count( $all ) >= self::MAX_ROWS ) {
					break;
				}
			}

			if ( count( $rows ) < self::PER_PAGE ) {
				break;
			}

			$page++;
		}

		return $all;
	}

	/**
	 * Собирает объединение ключей всех строк (порядок — по первому появлению).
	 *
	 * @param array $rows  Строки.
	 * @param int   $limit Максимум колонок (0 — без ограничения).
	 * @return array
	 */
	private function collect_columns( $rows, $limit = 0 ) {
		$columns = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			foreach ( $row as $key => $value ) {
				if ( ! isset( $columns[ $key ] ) ) {
					$columns[ $key ] = true;
				}
			}
		}

		$keys = array_keys( $columns );
		if ( $limit > 0 ) {
			$keys = array_slice( $keys, 0, $limit );
		}

		return $keys;
	}

	/**
	 * Приводит значение ячейки к строке.
	 *
	 * @param mixed $value Значение.
	 * @return string
	 */
	private function cell_text( $value ) {
		if ( is_null( $value ) || '' === $value ) {
			return '';
		}

		if ( is_bool( $value ) ) {
			return $value ? __( 'да', 'kykpro-portal-for-enjoinsport' ) : __( 'нет', 'kykpro-portal-for-enjoinsport' );
		}

		if ( is_scalar( $value ) ) {
			return (string) $value;
		}

		return (string) json_encode( $value, JSON_UNESCAPED_UNICODE );
	}

	/**
	 * Экспорт в XLSX.
	 *
	 * @param string $label    Название раздела.
	 * @param array  $rows     Строки данных.
	 * @param string $filename Имя файла.
	 */
	private function export_xls( $label, $rows, $filename ) {
		require_once KYKPRO_EJS_PLUGIN_DIR . 'vendor/autoload.php';

		$columns = $this->collect_columns( $rows );
		if ( empty( $columns ) ) {
			wp_die( esc_html__( 'Нет данных для экспорта: не удалось определить колонки.', 'kykpro-portal-for-enjoinsport' ) );
		}

		$data   = array();
		$header = array();
		foreach ( $columns as $col ) {
			$header[] = \Shuchkin\SimpleXLSXGen::raw( (string) KYKPRO_EJS_API::column_label( $col ) );
		}
		$data[] = $header;

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				$row = array( 'value' => $row );
			}
			$line = array();
			foreach ( $columns as $col ) {
				// Service values are plain text, including values that resemble spreadsheet markup.
				$line[] = \Shuchkin\SimpleXLSXGen::raw( $this->cell_text( isset( $row[ $col ] ) ? $row[ $col ] : null ) );
			}
			$data[] = $line;
		}

		\Shuchkin\SimpleXLSXGen::fromArray( $data, mb_substr( $label, 0, 31 ) )->downloadAs( $filename );
	}

	/**
	 * Экспорт в PDF (A4 landscape, DejaVu UTF-8, перенос длинных значений).
	 *
	 * @param string $label    Название раздела.
	 * @param array  $rows     Строки данных.
	 * @param string $filename Имя файла.
	 */
	private function export_pdf( $label, $rows, $filename ) {
		require_once KYKPRO_EJS_PLUGIN_DIR . 'vendor/autoload.php';

		$columns = $this->collect_columns( $rows, self::PDF_MAX_COLUMNS );
		if ( empty( $columns ) ) {
			wp_die( esc_html__( 'Нет данных для экспорта: не удалось определить колонки.', 'kykpro-portal-for-enjoinsport' ) );
		}

		$pdf = new tFPDF( 'L', 'mm', 'A4' );
		$pdf->SetMargins( 8, 10, 8 );
		$pdf->SetAutoPageBreak( true, 12 );
		$pdf->AddFont( 'DejaVu', '', 'DejaVuSansCondensed.ttf', true );
		$pdf->AddFont( 'DejaVu', 'B', 'DejaVuSansCondensed-Bold.ttf', true );
		$pdf->AddPage();

		// Заголовок отчёта.
		$pdf->SetFont( 'DejaVu', 'B', 13 );
		$pdf->Cell( 0, 8, $label . ' — EnJoinSport', 0, 1, 'L' );
		$pdf->SetFont( 'DejaVu', '', 9 );
		$pdf->Cell(
			0,
			6,
			sprintf(
				/* translators: %1$s — дата и время формирования, %2$d — количество записей. */
				__( 'Сформировано: %1$s. Записей: %2$d', 'kykpro-portal-for-enjoinsport' ),
				date_i18n( 'd.m.Y H:i' ),
				count( $rows )
			),
			0,
			1,
			'L'
		);
		$pdf->Ln( 2 );

		// Равные ширины колонок по ширине страницы.
		$page_width = $pdf->GetPageWidth() - 16; // Поля 8 + 8 мм.
		$widths     = array_fill( 0, count( $columns ), $page_width / count( $columns ) );

		// Шапка таблицы.
		$headers = array();
		foreach ( $columns as $col ) {
			$headers[] = KYKPRO_EJS_API::column_label( $col );
		}
		$pdf->SetFont( 'DejaVu', 'B', 9 );
		$pdf->SetFillColor( 230, 230, 230 );
		$this->pdf_row( $pdf, $widths, $headers, 5, true );

		// Данные.
		$pdf->SetFont( 'DejaVu', '', 8 );
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				$row = array( 'value' => $row );
			}
			$cells = array();
			foreach ( $columns as $col ) {
				$cells[] = $this->cell_text( isset( $row[ $col ] ) ? $row[ $col ] : null );
			}
			$this->pdf_row( $pdf, $widths, $cells, 4.5, false );
		}

		$pdf->Output( 'D', $filename );
	}

	/**
	 * Печатает строку таблицы с переносом длинных значений (MultiCell-подход).
	 *
	 * @param tFPDF $pdf     Экземпляр PDF.
	 * @param array $widths  Ширины колонок.
	 * @param array $cells   Тексты ячеек.
	 * @param float $line_h  Высота одной строки текста, мм.
	 * @param bool  $fill    Заливка фона (шапка).
	 */
	private function pdf_row( $pdf, $widths, $cells, $line_h, $fill ) {
		$nb = 1;
		foreach ( $cells as $i => $txt ) {
			$nb = max( $nb, $this->nb_lines( $pdf, $widths[ $i ], $txt ) );
		}
		$h = $line_h * $nb;

		// Перенос страницы, если строка не помещается.
		if ( $pdf->GetY() + $h > $pdf->GetPageHeight() - 12 ) {
			$pdf->AddPage();
		}

		$x = $pdf->GetX();
		$y = $pdf->GetY();

		foreach ( $cells as $i => $txt ) {
			$cell_w = $widths[ $i ];
			if ( $fill ) {
				$pdf->Rect( $x, $y, $cell_w, $h, 'DF' );
			} else {
				$pdf->Rect( $x, $y, $cell_w, $h );
			}
			$pdf->SetXY( $x, $y );
			$pdf->MultiCell( $cell_w, $line_h, $txt, 0, 'L', false );
			$x += $cell_w;
			$pdf->SetXY( $x, $y );
		}

		$pdf->SetY( $y + $h );
	}

	/**
	 * Оценивает количество строк текста в ячейке заданной ширины.
	 *
	 * @param tFPDF  $pdf Экземпляр PDF.
	 * @param float  $w   Ширина ячейки, мм.
	 * @param string $txt Текст.
	 * @return int
	 */
	private function nb_lines( $pdf, $w, $txt ) {
		$txt = (string) $txt;
		if ( '' === $txt ) {
			return 1;
		}

		$usable = max( 1, $w - 2 );
		$lines  = 0;
		foreach ( explode( "\n", $txt ) as $part ) {
			$lines += max( 1, (int) ceil( $pdf->GetStringWidth( $part ) / $usable ) );
		}

		return $lines;
	}
}
