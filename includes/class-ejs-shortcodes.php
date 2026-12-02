<?php
/**
 * Фронтенд-шорткоды плагина.
 *
 * @package EnJoinSport_API
 */

defined( 'ABSPATH' ) || exit;

/**
 * Класс KYKPRO_EJS_Shortcodes — таблицы данных API на фронтенде.
 */
class KYKPRO_EJS_Shortcodes {

	/**
	 * Конструктор: регистрирует шорткоды и стили.
	 */
	public function __construct() {
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );

		add_shortcode( 'enjoin_competitions', array( $this, 'competitions' ) );
		add_shortcode( 'enjoin_applications', array( $this, 'applications' ) );
		add_shortcode( 'enjoin_organizations', array( $this, 'organizations' ) );
		add_shortcode( 'enjoin_documents', array( $this, 'documents' ) );
		add_shortcode( 'enjoin_inventory', array( $this, 'inventory' ) );
		add_shortcode( 'enjoin_payments', array( $this, 'payments' ) );
		add_shortcode( 'enjoin_competitions_calendar', array( $this, 'competitions_calendar' ) );
	}

	/**
	 * Регистрирует стиль и скрипт фронтенда (подключаются только при наличии шорткода).
	 */
	public function register_assets() {
		wp_register_style( 'kykpro-ejs-frontend', KYKPRO_EJS_PLUGIN_URL . 'assets/frontend.css', array(), KYKPRO_EJS_VERSION );
		wp_register_script( 'kykpro-ejs-frontend', KYKPRO_EJS_PLUGIN_URL . 'assets/frontend.js', array( 'jquery' ), KYKPRO_EJS_VERSION, true );
	}

	/**
	 * Шорткод [enjoin_competitions count="10"].
	 *
	 * @param array $atts Атрибуты шорткода.
	 * @return string
	 */
	public function competitions( $atts ) {
		$atts = shortcode_atts( array( 'count' => 10 ), $atts, 'enjoin_competitions' );
		return $this->render( KYKPRO_EJS_API::get_competitions( 1, $this->normalize_count( $atts['count'] ) ) );
	}

	/**
	 * Шорткод [enjoin_applications count="10"].
	 *
	 * @param array $atts Атрибуты шорткода.
	 * @return string
	 */
	public function applications( $atts ) {
		if ( ! current_user_can( 'manage_options' ) ) { return '<p>Эти данные доступны в личном кабинете.</p>'; }
		$atts = shortcode_atts( array( 'count' => 10 ), $atts, 'enjoin_applications' );
		return $this->render( KYKPRO_EJS_API::get_applications( 1, $this->normalize_count( $atts['count'] ) ) );
	}

	/**
	 * Шорткод [enjoin_organizations count="10"].
	 *
	 * @param array $atts Атрибуты шорткода.
	 * @return string
	 */
	public function organizations( $atts ) {
		if ( ! current_user_can( 'manage_options' ) ) { return '<p>Эти данные доступны в личном кабинете.</p>'; }
		$atts = shortcode_atts( array( 'count' => 10 ), $atts, 'enjoin_organizations' );
		return $this->render( KYKPRO_EJS_API::get_organizations( 1, $this->normalize_count( $atts['count'] ) ) );
	}

	/**
	 * Шорткод [enjoin_documents count="10"].
	 *
	 * @param array $atts Атрибуты шорткода.
	 * @return string
	 */
	public function documents( $atts ) {
		if ( ! current_user_can( 'manage_options' ) ) { return '<p>Эти данные доступны в личном кабинете.</p>'; }
		$atts = shortcode_atts( array( 'count' => 10 ), $atts, 'enjoin_documents' );
		return $this->render( KYKPRO_EJS_API::get_documents( 1, $this->normalize_count( $atts['count'] ) ) );
	}

	/**
	 * Шорткод [enjoin_inventory count="10"].
	 *
	 * @param array $atts Атрибуты шорткода.
	 * @return string
	 */
	public function inventory( $atts ) {
		if ( ! current_user_can( 'manage_options' ) ) { return '<p>Эти данные доступны в личном кабинете.</p>'; }
		$atts = shortcode_atts( array( 'count' => 10 ), $atts, 'enjoin_inventory' );
		return $this->render( KYKPRO_EJS_API::get_inventory( 1, $this->normalize_count( $atts['count'] ) ) );
	}

	/**
	 * Шорткод [enjoin_payments count="10"].
	 *
	 * @param array $atts Атрибуты шорткода.
	 * @return string
	 */
	public function payments( $atts ) {
		if ( ! current_user_can( 'manage_options' ) ) { return '<p>Эти данные доступны в личном кабинете.</p>'; }
		$atts = shortcode_atts( array( 'count' => 10 ), $atts, 'enjoin_payments' );
		return $this->render( KYKPRO_EJS_API::get_payments( 1, $this->normalize_count( $atts['count'] ) ) );
	}

	/**
	 * Нормализует атрибут count.
	 *
	 * @param mixed $count Значение атрибута.
	 * @return int
	 */
	private function normalize_count( $count ) {
		$count = absint( $count );
		if ( $count < 1 ) {
			$count = 10;
		}
		if ( $count > 100 ) {
			$count = 100;
		}

		return $count;
	}

	/**
	 * Шорткод [enjoin_competitions_calendar count="50" filters=""].
	 *
	 * Таблица соревнований с формой фильтров и раскрывающимися подробностями.
	 *
	 * @param array $atts Атрибуты шорткода.
	 * @return string
	 */
	public function competitions_calendar( $atts ) {
		$atts = shortcode_atts(
			array(
				'count'   => 50,
				'filters' => '',
			),
			$atts,
			'enjoin_competitions_calendar'
		);

		wp_enqueue_style( 'kykpro-ejs-frontend' );
		wp_enqueue_script( 'kykpro-ejs-frontend' );

		$count = absint( $atts['count'] );
		if ( $count < 1 ) {
			$count = 50;
		}
		if ( $count > 100 ) {
			$count = 100;
		}

		$result = KYKPRO_EJS_API::get_competitions( 1, $count );

		ob_start();
		echo '<div class="ejs-wrapper ejs-calendar">';

		if ( ! is_array( $result ) || ! empty( $result['error'] ) ) {
			echo '<p class="ejs-error">' . esc_html__( 'Данные временно недоступны. Пожалуйста, попробуйте позже.', 'kykpro-portal-for-enjoinsport' ) . '</p>';

			if ( current_user_can( 'manage_options' ) && is_array( $result ) && ! empty( $result['message'] ) ) {
				echo '<p class="ejs-error ejs-error-detail"><small>' . esc_html( $result['message'] ) . '</small></p>';
			}

			echo '</div>';
			return ob_get_clean();
		}

		$rows = KYKPRO_EJS_API::extract_rows( $result['data'] );

		if ( empty( $rows ) ) {
			echo '<p class="ejs-empty-list">' . esc_html__( 'Данные отсутствуют.', 'kykpro-portal-for-enjoinsport' ) . '</p>';
			echo '</div>';
			return ob_get_clean();
		}

		// Колонки основной таблицы (объединение ключей, максимум 6 для читаемости).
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
		$column_keys = array_slice( array_keys( $columns ), 0, 6 );

		// Поля фильтров: из атрибута или авто (первые 3 текстовых поля записи).
		$filter_fields = array();
		if ( '' !== trim( (string) $atts['filters'] ) ) {
			foreach ( explode( ',', $atts['filters'] ) as $field ) {
				$field = trim( $field );
				if ( '' !== $field ) {
					$filter_fields[] = $field;
				}
			}
		} else {
			$first = reset( $rows );
			if ( is_array( $first ) ) {
				foreach ( $first as $key => $value ) {
					if ( is_scalar( $value ) && ! is_bool( $value ) ) {
						$filter_fields[] = $key;
					}
					if ( count( $filter_fields ) >= 3 ) {
						break;
					}
				}
			}
		}

		// Значения фильтров из GET.
		$filter_values  = array();
		foreach ( $filter_fields as $field ) {
			$filter_values[ $field ] = isset( $_GET['ejsf'][ $field ] ) && is_string( $_GET['ejsf'][ $field ] )
				? sanitize_text_field( wp_unslash( $_GET['ejsf'][ $field ] ) )
				: '';
		}

		// Серверная фильтрация по подстроке (для /competitions/ API своей фильтрации нет).
		$filtered = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$match = true;
			foreach ( $filter_values as $field => $needle ) {
				if ( '' === $needle ) {
					continue;
				}
				$cell = isset( $row[ $field ] ) ? $this->cell_text( $row[ $field ] ) : '';
				if ( ! preg_match( '/' . preg_quote( $needle, '/' ) . '/iu', $cell ) ) {
					$match = false;
					break;
				}
			}
			if ( $match ) {
				$filtered[] = $row;
			}
		}

		// Форма фильтров (GET к текущей странице, остальные параметры сохраняем скрытыми полями).
		global $wp;
		$form_action = trailingslashit( home_url( $wp->request ) );

		if ( ! empty( $filter_fields ) ) {
			echo '<form method="get" action="' . esc_url( $form_action ) . '" class="ejs-filters">';
			// Plain permalinks need a routing parameter even after a GET form submission.
			if ( ! get_option( 'permalink_structure' ) && is_singular() ) {
				$routing_key = is_page() ? 'page_id' : ( is_attachment() ? 'attachment_id' : 'p' );
				echo '<input type="hidden" name="' . esc_attr( $routing_key ) . '" value="' . esc_attr( (string) get_queried_object_id() ) . '" />';
				if ( 'p' === $routing_key && 'post' !== get_post_type() ) {
					echo '<input type="hidden" name="post_type" value="' . esc_attr( get_post_type() ) . '" />';
				}
			}
			foreach ( $filter_fields as $field ) {
				echo '<label class="ejs-filter">';
				echo '<span>' . esc_html( KYKPRO_EJS_API::column_label( $field ) ) . '</span>';
				echo '<input type="text" name="ejsf[' . esc_attr( $field ) . ']" value="' . esc_attr( $filter_values[ $field ] ) . '" />';
				echo '</label>';
			}
			echo '<button type="submit" class="ejs-button">' . esc_html__( 'Фильтровать', 'kykpro-portal-for-enjoinsport' ) . '</button>';
			echo ' <a class="ejs-reset" href="' . esc_url( remove_query_arg( 'ejsf' ) ) . '">' . esc_html__( 'Сбросить', 'kykpro-portal-for-enjoinsport' ) . '</a>';
			echo '</form>';
		}

		echo '<p class="ejs-found">';
		printf(
			/* translators: %d — количество найденных записей. */
			esc_html__( 'Найдено записей: %d', 'kykpro-portal-for-enjoinsport' ),
			count( $filtered )
		);
		echo '</p>';

		if ( empty( $filtered ) ) {
			echo '<p class="ejs-empty-list">' . esc_html__( 'По заданным фильтрам ничего не найдено.', 'kykpro-portal-for-enjoinsport' ) . '</p>';
			echo '</div>';
			return ob_get_clean();
		}

		// Таблица записей с кнопкой «Подробнее».
		echo '<table class="ejs-table ejs-calendar-table"><thead><tr>';
		foreach ( $column_keys as $col ) {
			echo '<th>' . esc_html( KYKPRO_EJS_API::column_label( $col ) ) . '</th>';
		}
		echo '<th></th>';
		echo '</tr></thead><tbody>';

		foreach ( $filtered as $row ) {
			$detail_id = wp_unique_id( 'ejs-details-' );

			echo '<tr>';
			foreach ( $column_keys as $col ) {
				echo '<td>' . KYKPRO_EJS_API::format_cell( isset( $row[ $col ] ) ? $row[ $col ] : null ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- экранируется внутри format_cell.
			}
			echo '<td><a href="#" class="ejs-button ejs-toggle-details" data-target="' . esc_attr( $detail_id ) . '">' . esc_html__( 'Подробнее', 'kykpro-portal-for-enjoinsport' ) . '</a></td>';
			echo '</tr>';

			echo '<tr class="ejs-details-row" id="' . esc_attr( $detail_id ) . '">';
			echo '<td colspan="' . ( count( $column_keys ) + 1 ) . '">';
			echo '<dl class="ejs-details">';
			foreach ( $row as $key => $value ) {
				echo '<dt>' . esc_html( KYKPRO_EJS_API::column_label( $key ) ) . '</dt>';
				echo '<dd>' . KYKPRO_EJS_API::format_cell( $value ) . '</dd>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- экранируется внутри format_cell.
			}
			echo '</dl>';
			echo '</td></tr>';
		}

		echo '</tbody></table>';
		echo '</div>';

		return ob_get_clean();
	}

	/**
	 * Приводит значение ячейки к строке (для фильтрации).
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
	 * Общий рендер таблицы по результату запроса к API.
	 *
	 * @param array $result Результат KYKPRO_EJS_API.
	 * @return string
	 */
	private function render( $result ) {
		wp_enqueue_style( 'kykpro-ejs-frontend' );

		ob_start();

		echo '<div class="ejs-wrapper">';

		if ( ! is_array( $result ) || ! empty( $result['error'] ) ) {
			echo '<p class="ejs-error">' . esc_html__( 'Данные временно недоступны. Пожалуйста, попробуйте позже.', 'kykpro-portal-for-enjoinsport' ) . '</p>';

			if ( current_user_can( 'manage_options' ) && is_array( $result ) && ! empty( $result['message'] ) ) {
				echo '<p class="ejs-error ejs-error-detail"><small>' . esc_html( $result['message'] ) . '</small></p>';
			}
		} else {
			$rows = KYKPRO_EJS_API::extract_rows( $result['data'] );

			if ( empty( $rows ) ) {
				echo '<p class="ejs-empty-list">' . esc_html__( 'Данные отсутствуют.', 'kykpro-portal-for-enjoinsport' ) . '</p>';
			} else {
				echo KYKPRO_EJS_API::build_table( $rows, 'ejs-table' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML собирается с экранированием внутри.
			}
		}

		echo '</div>';

		return ob_get_clean();
	}
}
