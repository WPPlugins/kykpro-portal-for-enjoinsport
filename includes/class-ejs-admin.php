<?php
/**
 * Административный интерфейс плагина.
 *
 * @package EnJoinSport_API
 */

defined( 'ABSPATH' ) || exit;

/**
 * Класс KYKPRO_EJS_Admin — меню, настройки, просмотр и редактирование данных API, лог, документация.
 */
class KYKPRO_EJS_Admin {

	/**
	 * Записей на страницу в таблицах данных API.
	 */
	const PER_PAGE = 20;

	/**
	 * Конструктор: регистрирует хуки.
	 */
	public function __construct() {
		add_action( 'admin_init', array( $this, 'redirect_legacy_menu' ) );
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'wp_ajax_kykpro_ejs_test_connection', array( $this, 'ajax_test_connection' ) );
		add_action( 'wp_ajax_kykpro_ejs_get_token', array( $this, 'ajax_get_token' ) );
		add_action( 'admin_post_kykpro_ejs_save', array( $this, 'handle_save' ) );
		add_action( 'admin_post_kykpro_ejs_delete', array( $this, 'handle_delete' ) );
	}

	/**
	 * Регистрирует меню и подстраницы.
	 */
	public function redirect_legacy_menu() {
		global $pagenow;
		if ( 'admin.php' !== $pagenow || 'GET' !== sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$page = isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( in_array( $page, array( 'ejs-settings', 'ejs-data', 'ejs-log', 'ejs-performance', 'ejs-docs', 'ejs-portal' ), true ) ) {
			$args = array( 'page' => 'kykpro-' . $page );
			foreach ( array( 'tab', 'action', 'id', 'paged' ) as $key ) {
				if ( isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ) {
					$args[ $key ] = sanitize_text_field( wp_unslash( $_GET[ $key ] ) );
				}
			}
			wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
			exit;
		}
	}

	public function register_menu() {
		add_menu_page(
			__( 'EnJoinSport', 'kykpro-portal-for-enjoinsport' ),
			__( 'EnJoinSport', 'kykpro-portal-for-enjoinsport' ),
			'manage_options',
			'kykpro-ejs-settings',
			array( $this, 'render_settings_page' ),
			KYKPRO_EJS_PLUGIN_URL . 'assets/orc-menu.png',
			58
		);

		add_submenu_page(
			'kykpro-ejs-settings',
			__( 'Настройки — EnJoinSport', 'kykpro-portal-for-enjoinsport' ),
			__( 'Настройки', 'kykpro-portal-for-enjoinsport' ),
			'manage_options',
			'kykpro-ejs-settings',
			array( $this, 'render_settings_page' )
		);

		add_submenu_page(
			'kykpro-ejs-settings',
			__( 'Данные API — EnJoinSport', 'kykpro-portal-for-enjoinsport' ),
			__( 'Данные API', 'kykpro-portal-for-enjoinsport' ),
			'manage_options',
			'kykpro-ejs-data',
			array( $this, 'render_data_page' )
		);

		add_submenu_page(
			'kykpro-ejs-settings',
			__( 'Загрузка форм — EnJoinSport', 'kykpro-portal-for-enjoinsport' ),
			__( 'Загрузка форм', 'kykpro-portal-for-enjoinsport' ),
			'manage_options',
			'kykpro-ejs-performance',
			array( $this, 'render_performance_page' )
		);

		add_submenu_page(
			'kykpro-ejs-settings',
			__( 'Лог — EnJoinSport', 'kykpro-portal-for-enjoinsport' ),
			__( 'Лог', 'kykpro-portal-for-enjoinsport' ),
			'manage_options',
			'kykpro-ejs-log',
			array( $this, 'render_log_page' )
		);

		add_submenu_page(
			'kykpro-ejs-settings',
			__( 'Инструкция по интеграции — EnJoinSport', 'kykpro-portal-for-enjoinsport' ),
			__( 'Инструкция', 'kykpro-portal-for-enjoinsport' ),
			'manage_options',
			'kykpro-ejs-docs',
			array( $this, 'render_docs_page' )
		);
	}

	/**
	 * Регистрирует настройки через Settings API.
	 */
	public function register_settings() {
		register_setting( 'kykpro_ejs_settings_group', 'kykpro_ejs_settings', array( $this, 'sanitize_settings' ) );
		register_setting( 'kykpro_ejs_settings_group', 'kykpro_ejs_sdk_public_key', array( $this, 'sanitize_sdk_public_key' ) );

		add_settings_section(
			'kykpro_ejs_section_connection',
			__( 'Подключение к API', 'kykpro-portal-for-enjoinsport' ),
			array( $this, 'render_section_connection' ),
			'kykpro-ejs-settings'
		);

		add_settings_field(
			'sdk_public_key',
			__( 'Публичный ключ SDK', 'kykpro-portal-for-enjoinsport' ),
			array( $this, 'render_field_sdk_public_key' ),
			'kykpro-ejs-settings',
			'kykpro_ejs_section_connection'
		);

		add_settings_field(
			'api_url',
			__( 'API URL', 'kykpro-portal-for-enjoinsport' ),
			array( $this, 'render_field_api_url' ),
			'kykpro-ejs-settings',
			'kykpro_ejs_section_connection'
		);

		add_settings_field(
			'token',
			__( 'Ключ API (токен)', 'kykpro-portal-for-enjoinsport' ),
			array( $this, 'render_field_token' ),
			'kykpro-ejs-settings',
			'kykpro_ejs_section_connection'
		);

		add_settings_field(
			'email',
			__( 'Email', 'kykpro-portal-for-enjoinsport' ),
			array( $this, 'render_field_email' ),
			'kykpro-ejs-settings',
			'kykpro_ejs_section_connection'
		);

		add_settings_field(
			'password',
			__( 'Пароль', 'kykpro-portal-for-enjoinsport' ),
			array( $this, 'render_field_password' ),
			'kykpro-ejs-settings',
			'kykpro_ejs_section_connection'
		);

		add_settings_field(
			'cache_ttl',
			__( 'TTL кэша (сек)', 'kykpro-portal-for-enjoinsport' ),
			array( $this, 'render_field_cache_ttl' ),
			'kykpro-ejs-settings',
			'kykpro_ejs_section_connection'
		);
	}

	/** Публичный ключ сайта-партнёра, используемый виджетами EnJoinSport. */
	public function sanitize_sdk_public_key( $value ) {
		$value = is_scalar( $value ) ? trim( (string) $value ) : '';
		if ( '' !== $value && ! preg_match( '/^pk_(live|test)_[A-Za-z0-9_-]+$/', $value ) ) {
			add_settings_error( 'kykpro_ejs_sdk_public_key', 'kykpro_ejs_invalid_public_key', __( 'Проверьте публичный ключ SDK: он должен начинаться с pk_live_ или pk_test_.', 'kykpro-portal-for-enjoinsport' ) );
			return get_option( 'kykpro_ejs_sdk_public_key', '' );
		}
		return $value;
	}

	public function render_field_sdk_public_key() {
		printf( '<input type="text" id="kykpro_ejs_sdk_public_key" name="kykpro_ejs_sdk_public_key" value="%s" class="regular-text" placeholder="pk_live_…" autocomplete="off" />', esc_attr( get_option( 'kykpro_ejs_sdk_public_key', '' ) ) );
		echo '<p class="description">' . esc_html__( 'Публичный ключ партнёра для форм входа, регистрации и профиля. Выдаётся EnJoinSport для этого сайта.', 'kykpro-portal-for-enjoinsport' ) . '</p>';
	}

	/**
	 * Санитизация настроек.
	 *
	 * @param array $input Входные данные.
	 * @return array
	 */
	public function sanitize_settings( $input ) {
		if ( ! is_array( $input ) ) {
			$input = array();
		}

		$output = array();

		$api_url = isset( $input['api_url'] ) && is_string( $input['api_url'] ) ? esc_url_raw( trim( $input['api_url'] ) ) : '';
		if ( empty( $api_url ) ) {
			$api_url = 'https://api.enjoinsport.ru/';
		}
		if ( ! KYKPRO_EJS_API::secure_api_url( $api_url ) ) {
			add_settings_error( 'kykpro_ejs_settings', 'kykpro_api_url', __( 'Введите публичный HTTPS-адрес API, выданный платформой.', 'kykpro-portal-for-enjoinsport' ) );
			return KYKPRO_EJS_API::get_settings();
		}
		$output['api_url'] = trailingslashit( $api_url );

		$output['token'] = isset( $input['token'] ) ? sanitize_text_field( $input['token'] ) : '';
		$output['email'] = isset( $input['email'] ) ? sanitize_email( $input['email'] ) : '';

		// Passwords are opaque strings; preserve spaces and punctuation required by the provider.
		$output['password'] = isset( $input['password'] ) && is_string( $input['password'] ) ? $input['password'] : '';

		$output['cache_ttl'] = isset( $input['cache_ttl'] ) ? absint( $input['cache_ttl'] ) : 300;

		return $output;
	}

	/**
	 * Описание секции настроек.
	 */
	public function render_section_connection() {
		echo '<p>' . wp_kses_post( __( 'Для подключения обратитесь в EnJoinSport: <a href="mailto:info@enjoinsport.ru">info@enjoinsport.ru</a>. Ключи выдаются после согласования и необходимых процедур проверки компании и сайта. Условия и состав доступа подтверждает платформа.', 'kykpro-portal-for-enjoinsport' ) ) . '</p>';
		echo '<p>' . esc_html__( 'Публичный ключ SDK и секретный токен API — разные данные. Email и пароль организации нужны только для получения токена через /login/.', 'kykpro-portal-for-enjoinsport' ) . '</p>';
	}

	/**
	 * Поле: API URL.
	 */
	public function render_field_api_url() {
		$settings = KYKPRO_EJS_API::get_settings();
		printf(
			'<input type="url" id="kykpro_ejs_api_url" name="kykpro_ejs_settings[api_url]" value="%s" class="regular-text" placeholder="https://api.enjoinsport.ru/" />',
			esc_attr( $settings['api_url'] )
		);
	}

	/**
	 * Поле: токен.
	 */
	public function render_field_token() {
		$settings = KYKPRO_EJS_API::get_settings();
		printf(
			'<input type="password" id="kykpro_ejs_token" name="kykpro_ejs_settings[token]" value="%s" class="regular-text" autocomplete="new-password" />',
			esc_attr( $settings['token'] )
		);
		echo '<p class="description">' . esc_html__( 'Используется в заголовке Authorization: Token.', 'kykpro-portal-for-enjoinsport' ) . '</p>';
	}

	/**
	 * Поле: email.
	 */
	public function render_field_email() {
		$settings = KYKPRO_EJS_API::get_settings();
		printf(
			'<input type="email" id="kykpro_ejs_email" name="kykpro_ejs_settings[email]" value="%s" class="regular-text" autocomplete="off" />',
			esc_attr( $settings['email'] )
		);
	}

	/**
	 * Поле: пароль.
	 */
	public function render_field_password() {
		$settings = KYKPRO_EJS_API::get_settings();
		printf(
			'<input type="password" id="kykpro_ejs_password" name="kykpro_ejs_settings[password]" value="%s" class="regular-text" autocomplete="new-password" />',
			esc_attr( $settings['password'] )
		);
	}

	/**
	 * Поле: TTL кэша.
	 */
	public function render_field_cache_ttl() {
		$settings = KYKPRO_EJS_API::get_settings();
		printf(
			'<input type="number" id="kykpro_ejs_cache_ttl" name="kykpro_ejs_settings[cache_ttl]" value="%d" class="small-text" min="0" step="1" />',
			absint( $settings['cache_ttl'] )
		);
		echo '<p class="description">' . esc_html__( 'Время кэширования GET-списков в секундах. 0 — отключить кэш.', 'kykpro-portal-for-enjoinsport' ) . '</p>';
	}

	/**
	 * Подключает CSS/JS на страницах плагина.
	 *
	 * @param string $hook Текущая страница админки.
	 */
	public function enqueue_assets( $hook ) {
		if ( false === strpos( (string) $hook, 'kykpro-ejs-' ) ) {
			return;
		}

		wp_enqueue_style( 'kykpro-ejs-admin', KYKPRO_EJS_PLUGIN_URL . 'assets/admin.css', array(), filemtime( KYKPRO_EJS_PLUGIN_DIR . 'assets/admin.css' ) );
		wp_enqueue_script( 'kykpro-ejs-admin', KYKPRO_EJS_PLUGIN_URL . 'assets/admin.js', array( 'jquery' ), KYKPRO_EJS_VERSION, true );
		wp_localize_script(
			'kykpro-ejs-admin',
			'kykproEjsAdmin',
			array(
				'ajaxurl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'kykpro_ejs_admin_nonce' ),
				'i18n'    => array(
					'testing'    => __( 'Проверяем подключение…', 'kykpro-portal-for-enjoinsport' ),
					'requesting' => __( 'Запрашиваем токен…', 'kykpro-portal-for-enjoinsport' ),
					'error'      => __( 'Ошибка запроса. Попробуйте ещё раз.', 'kykpro-portal-for-enjoinsport' ),
				),
			)
		);
	}

	/**
	 * Страница «Настройки».
	 */
	public function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wrap ejs-wrap ejs-settings-page">
			<header class="ejs-page-header">
				<p class="ejs-kicker">EnJoinSport</p>
				<h1><?php esc_html_e( 'Настройки подключения', 'kykpro-portal-for-enjoinsport' ); ?></h1>
				<p class="ejs-page-description"><?php esc_html_e( 'Управляйте подключением к EnJoinSport и проверяйте доступ к сервису.', 'kykpro-portal-for-enjoinsport' ); ?></p>
			</header>
			<div class="ejs-settings-grid">
			<section class="ejs-panel ejs-settings-panel">
			<form method="post" action="options.php">
				<?php
				settings_fields( 'kykpro_ejs_settings_group' );
				do_settings_sections( 'kykpro-ejs-settings' );
				submit_button( __( 'Сохранить настройки', 'kykpro-portal-for-enjoinsport' ) );
				?>
			</form>
			</section>
			<section class="ejs-panel ejs-check-panel">
				<span class="ejs-section-label"><?php esc_html_e( 'СОСТОЯНИЕ', 'kykpro-portal-for-enjoinsport' ); ?></span>
			<h2><?php esc_html_e( 'Проверка подключения', 'kykpro-portal-for-enjoinsport' ); ?></h2>
			<p class="ejs-panel-description"><?php esc_html_e( 'Проверьте доступ к API или получите токен организации.', 'kykpro-portal-for-enjoinsport' ); ?></p>
			<p class="ejs-check-actions">
				<button type="button" class="button button-secondary" id="ejs-test-connection">
					<?php esc_html_e( 'Проверить подключение', 'kykpro-portal-for-enjoinsport' ); ?>
				</button>
				<button type="button" class="button button-secondary" id="ejs-get-token">
					<?php esc_html_e( 'Получить токен', 'kykpro-portal-for-enjoinsport' ); ?>
				</button>
			</p>
			<div id="ejs-ajax-result" class="ejs-ajax-result" aria-live="polite"></div>
			</section>
			</div>

			<?php $this->render_footer(); ?>
		</div>
		<?php
	}

	/**
	 * Вкладки страницы «Данные API».
	 *
	 * @return array slug => название.
	 */
	public static function get_tabs() {
		return array(
			'competitions'  => __( 'Соревнования', 'kykpro-portal-for-enjoinsport' ),
			'applications'  => __( 'Заявки', 'kykpro-portal-for-enjoinsport' ),
			'users'         => __( 'Пользователи', 'kykpro-portal-for-enjoinsport' ),
			'organizations' => __( 'Организации', 'kykpro-portal-for-enjoinsport' ),
			'documents'     => __( 'Документы', 'kykpro-portal-for-enjoinsport' ),
			'inventory'     => __( 'Инвентарь', 'kykpro-portal-for-enjoinsport' ),
			'payments'      => __( 'Платежи', 'kykpro-portal-for-enjoinsport' ),
		);
	}

	/**
	 * Запрашивает данные активной вкладки.
	 *
	 * @param string $tab   Slug вкладки.
	 * @param int    $page  Страница.
	 * @param int    $count Записей на страницу.
	 * @return array
	 */
	private function fetch_tab( $tab, $page, $count ) {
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
	 * Поддерживает ли раздел редактирование и удаление (у платежей API даёт только создание).
	 *
	 * @param string $tab Slug вкладки.
	 * @return bool
	 */
	private function can_modify( $tab ) {
		return 'payments' !== $tab;
	}

	/**
	 * Выводит уведомления после редиректов (успех/ошибка сохранения, удаления).
	 */
	private function render_notices() {
		if ( empty( $_GET['kykpro_ejs_notice'] ) ) {
			return;
		}

		$type    = isset( $_GET['kykpro_ejs_notice'] ) && 'success' === $_GET['kykpro_ejs_notice'] ? 'success' : 'error';
		$message = isset( $_GET['kykpro_ejs_message'] ) ? sanitize_text_field( wp_unslash( $_GET['kykpro_ejs_message'] ) ) : '';

		if ( '' === $message ) {
			return;
		}

		echo '<div class="notice notice-' . esc_attr( $type ) . ' is-dismissible"><p>' . esc_html( $message ) . '</p></div>';
	}

	/**
	 * Страница «Данные API».
	 */
	public function render_data_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings   = KYKPRO_EJS_API::get_settings();
		$tabs       = self::get_tabs();
		$current    = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'competitions';
		$kykpro_ejs_action = isset( $_GET['kykpro_ejs_action'] ) ? sanitize_key( wp_unslash( $_GET['kykpro_ejs_action'] ) ) : '';
		if ( ! isset( $tabs[ $current ] ) ) {
			$current = 'competitions';
		}
		?>
		<div class="wrap ejs-wrap">
			<header class="ejs-page-header"><p class="ejs-kicker">EnJoinSport</p>
			<h1><?php esc_html_e( 'Данные API EnJoinSport', 'kykpro-portal-for-enjoinsport' ); ?></h1>
			<p class="ejs-page-description"><?php esc_html_e( 'Просматривайте и управляйте данными в разделах ниже.', 'kykpro-portal-for-enjoinsport' ); ?></p></header>

			<h2 class="nav-tab-wrapper">
				<?php foreach ( $tabs as $slug => $label ) : ?>
					<?php
					$url   = admin_url( 'admin.php?page=kykpro-ejs-data&tab=' . $slug );
					$class = 'nav-tab' . ( $current === $slug ? ' nav-tab-active' : '' );
					?>
					<a href="<?php echo esc_url( $url ); ?>" class="<?php echo esc_attr( $class ); ?>" <?php echo $current === $slug ? 'aria-current="page"' : ''; ?>>
						<?php echo esc_html( $label ); ?>
					</a>
				<?php endforeach; ?>
			</h2>

			<?php $this->render_notices(); ?>

			<?php if ( empty( $settings['token'] ) ) : ?>
				<div class="notice notice-warning inline">
					<p>
						<?php
						printf(
							/* translators: %s — ссылка на страницу настроек. */
							wp_kses_post( __( 'Не задан ключ API. Укажите его на странице <a href="%s">Настройки</a>.', 'kykpro-portal-for-enjoinsport' ) ),
							esc_url( admin_url( 'admin.php?page=kykpro-ejs-settings' ) )
						);
						?>
					</p>
				</div>
			<?php elseif ( 'add' === $kykpro_ejs_action || 'edit' === $kykpro_ejs_action ) : ?>
				<?php $this->render_form_screen( $current, $kykpro_ejs_action ); ?>
			<?php else : ?>
				<?php $this->render_tab_content( $current ); ?>
			<?php endif; ?>

			<?php $this->render_footer(); ?>
		</div>
		<?php
	}

	/**
	 * Таблица данных активной вкладки с пагинацией, экспортом и действиями.
	 *
	 * @param string $tab Slug вкладки.
	 */
	private function render_tab_content( $tab ) {
		$page   = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		$result = $this->fetch_tab( $tab, $page, self::PER_PAGE );

		// Панель инструментов: добавление и экспорт.
		$base_url = admin_url( 'admin.php?page=kykpro-ejs-data&tab=' . $tab );
		$add_url  = add_query_arg( 'kykpro_ejs_action', 'add', $base_url );
		$xls_url  = wp_nonce_url(
			admin_url( 'admin-post.php?action=kykpro_ejs_export&tab=' . $tab . '&format=xls' ),
			'kykpro_ejs_export_' . $tab . '_xls',
			'kykpro_ejs_nonce'
		);
		$pdf_url  = wp_nonce_url(
			admin_url( 'admin-post.php?action=kykpro_ejs_export&tab=' . $tab . '&format=pdf' ),
			'kykpro_ejs_export_' . $tab . '_pdf',
			'kykpro_ejs_nonce'
		);

		echo '<div class="ejs-toolbar">';
		echo '<a class="button button-primary" href="' . esc_url( $add_url ) . '">' . esc_html__( 'Добавить запись', 'kykpro-portal-for-enjoinsport' ) . '</a> ';
		echo '<a class="button" href="' . esc_url( $xls_url ) . '">' . esc_html__( 'Скачать XLS', 'kykpro-portal-for-enjoinsport' ) . '</a> ';
		echo '<a class="button" href="' . esc_url( $pdf_url ) . '">' . esc_html__( 'Скачать PDF', 'kykpro-portal-for-enjoinsport' ) . '</a>';
		echo '</div>';

		if ( ! empty( $result['error'] ) ) {
			echo '<div class="notice notice-error inline"><p>';
			printf(
				/* translators: %s — текст ошибки API. */
				esc_html__( 'Не удалось загрузить данные: %s', 'kykpro-portal-for-enjoinsport' ),
				esc_html( $result['message'] )
			);
			echo '</p></div>';
			return;
		}

		$rows = KYKPRO_EJS_API::extract_rows( $result['data'] );

		if ( empty( $rows ) ) {
			echo '<p>' . esc_html__( 'Данные отсутствуют.', 'kykpro-portal-for-enjoinsport' ) . '</p>';
		} else {
			$this->render_rows_table( $rows, $tab );
		}

		// Пагинация: «назад» всегда доступна со 2-й страницы, «вперёд» — если страница заполнена.
		$has_next = count( $rows ) >= self::PER_PAGE;
		if ( $page > 1 || $has_next ) {
			echo '<div class="tablenav bottom"><div class="tablenav-pages ejs-pagination">';
			echo '<span class="displaying-num">';
			printf(
				/* translators: %d — номер страницы. */
				esc_html__( 'Страница %d', 'kykpro-portal-for-enjoinsport' ),
				absint( $page )
			);
			echo '</span> ';

			if ( $page > 1 ) {
				$prev_url = add_query_arg(
					array(
						'page'  => 'kykpro-ejs-data',
						'tab'   => $tab,
						'paged' => $page - 1,
					),
					admin_url( 'admin.php' )
				);
				echo '<a class="button" href="' . esc_url( $prev_url ) . '">&larr; ' . esc_html__( 'Предыдущая', 'kykpro-portal-for-enjoinsport' ) . '</a> ';
			}

			if ( $has_next ) {
				$next_url = add_query_arg(
					array(
						'page'  => 'kykpro-ejs-data',
						'tab'   => $tab,
						'paged' => $page + 1,
					),
					admin_url( 'admin.php' )
				);
				echo '<a class="button" href="' . esc_url( $next_url ) . '">' . esc_html__( 'Следующая', 'kykpro-portal-for-enjoinsport' ) . ' &rarr;</a>';
			}

			echo '</div></div>';
		}
	}

	/**
	 * Таблица записей с колонкой действий (Изменить / Удалить).
	 *
	 * @param array  $rows Строки данных.
	 * @param string $tab  Slug вкладки.
	 */
	private function render_rows_table( $rows, $tab ) {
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

		if ( empty( $columns ) ) {
			echo '<p>' . esc_html__( 'Данные отсутствуют.', 'kykpro-portal-for-enjoinsport' ) . '</p>';
			return;
		}

		$column_keys = array_keys( $columns );
		$can_modify  = $this->can_modify( $tab );

		echo '<div class="ejs-table-scroll" role="region" aria-label="' . esc_attr__( 'Таблица данных', 'kykpro-portal-for-enjoinsport' ) . '" tabindex="0"><table class="widefat striped ejs-table"><thead><tr>';
		foreach ( $column_keys as $col ) {
			echo '<th>' . esc_html( KYKPRO_EJS_API::column_label( $col ) ) . '</th>';
		}
		echo '<th>' . esc_html__( 'Действия', 'kykpro-portal-for-enjoinsport' ) . '</th>';
		echo '</tr></thead><tbody>';

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				$row = array( 'value' => $row );
			}
			echo '<tr>';
			foreach ( $column_keys as $col ) {
				echo '<td>' . KYKPRO_EJS_API::format_cell( isset( $row[ $col ] ) ? $row[ $col ] : null ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- экранируется внутри format_cell.
			}

			echo '<td class="ejs-row-actions">';
			$id = $this->get_row_id( $tab, $row );
			if ( '' !== $id && $can_modify ) {
				$edit_url = add_query_arg(
					array(
						'page'       => 'kykpro-ejs-data',
						'tab'        => $tab,
						'kykpro_ejs_action' => 'edit',
						'id'         => rawurlencode( $id ),
					),
					admin_url( 'admin.php' )
				);
				echo '<a href="' . esc_url( $edit_url ) . '">' . esc_html__( 'Изменить', 'kykpro-portal-for-enjoinsport' ) . '</a> | ';

				$delete_url = wp_nonce_url(
					admin_url( 'admin-post.php?action=kykpro_ejs_delete&tab=' . $tab . '&id=' . rawurlencode( $id ) ),
					'kykpro_ejs_delete_' . $tab . '_' . $id,
					'kykpro_ejs_nonce'
				);
				echo '<a href="' . esc_url( $delete_url ) . '" class="ejs-delete" onclick="return confirm(\'' . esc_js( __( 'Удалить запись? Действие необратимо.', 'kykpro-portal-for-enjoinsport' ) ) . '\');">' . esc_html__( 'Удалить', 'kykpro-portal-for-enjoinsport' ) . '</a>';
			} else {
				echo '<span class="ejs-empty">&mdash;</span>';
			}
			echo '</td>';
			echo '</tr>';
		}

		echo '</tbody></table></div>';
	}

	/**
	 * Определяет ID записи по правилам раздела.
	 *
	 * @param string $tab Slug вкладки.
	 * @param array  $row Запись.
	 * @return string
	 */
	private function get_row_id( $tab, $row ) {
		if ( ! is_array( $row ) ) {
			return '';
		}

		switch ( $tab ) {
			case 'competitions':
				$keys = array( 'competitionID' );
				break;
			case 'applications':
				$keys = array( 'applicationID' );
				break;
			case 'users':
				$keys = array( 'userID' );
				break;
			default:
				$keys = array( 'id', 'pk' );
		}

		foreach ( $keys as $key ) {
			if ( isset( $row[ $key ] ) && ! is_array( $row[ $key ] ) && '' !== (string) $row[ $key ] ) {
				return (string) $row[ $key ];
			}
		}

		return '';
	}

	/**
	 * Схемы полей форм добавления/редактирования по разделам.
	 *
	 * @param string $tab Slug вкладки.
	 * @return array key => array('label' => ..., 'type' => text|number|date, 'default' => ..., 'required' => bool, 'create_only' => bool).
	 */
	private function get_fields( $tab ) {
		$schemas = array(
			'competitions'  => array(
				'title'         => array(
					'label'    => __( 'Название', 'kykpro-portal-for-enjoinsport' ),
					'type'     => 'text',
					'required' => true,
				),
				'competitionID' => array(
					'label' => __( '№ в вашей системе', 'kykpro-portal-for-enjoinsport' ),
					'type'  => 'number',
				),
				'organization'  => array(
					'label' => __( 'ID организации', 'kykpro-portal-for-enjoinsport' ),
					'type'  => 'number',
				),
			),
			'applications'  => array(
				'applicationID' => array(
					'label' => __( 'ID заявки', 'kykpro-portal-for-enjoinsport' ),
					'type'  => 'number',
				),
				'competitionID' => array(
					'label' => __( 'ID соревнования', 'kykpro-portal-for-enjoinsport' ),
					'type'  => 'number',
				),
				'userID'        => array(
					'label' => __( 'ID пользователя', 'kykpro-portal-for-enjoinsport' ),
					'type'  => 'number',
				),
				'status'        => array(
					'label'   => __( 'Статус', 'kykpro-portal-for-enjoinsport' ),
					'type'    => 'text',
					'default' => 'inProcces',
				),
				'type'          => array(
					'label'   => __( 'Тип', 'kykpro-portal-for-enjoinsport' ),
					'type'    => 'text',
					'default' => 'single',
				),
			),
			'users'         => array(
				'userID'         => array(
					'label' => __( 'ID пользователя (0 — авто)', 'kykpro-portal-for-enjoinsport' ),
					'type'  => 'number',
				),
				'fnameRU'        => array(
					'label' => __( 'Имя', 'kykpro-portal-for-enjoinsport' ),
					'type'  => 'text',
				),
				'lnameRU'        => array(
					'label' => __( 'Фамилия', 'kykpro-portal-for-enjoinsport' ),
					'type'  => 'text',
				),
				'mnameRU'        => array(
					'label' => __( 'Отчество', 'kykpro-portal-for-enjoinsport' ),
					'type'  => 'text',
				),
				'fnameENG'       => array(
					'label' => __( 'Имя (латиницей)', 'kykpro-portal-for-enjoinsport' ),
					'type'  => 'text',
				),
				'lnameENG'       => array(
					'label' => __( 'Фамилия (латиницей)', 'kykpro-portal-for-enjoinsport' ),
					'type'  => 'text',
				),
				'mnameENG'       => array(
					'label' => __( 'Отчество (латиницей)', 'kykpro-portal-for-enjoinsport' ),
					'type'  => 'text',
				),
				'email'          => array(
					'label' => 'Email',
					'type'  => 'text',
				),
				'phone'          => array(
					'label' => __( 'Телефон', 'kykpro-portal-for-enjoinsport' ),
					'type'  => 'text',
				),
				'bday'           => array(
					'label' => __( 'Дата рождения', 'kykpro-portal-for-enjoinsport' ),
					'type'  => 'date',
				),
				'gender'         => array(
					'label' => __( 'Пол', 'kykpro-portal-for-enjoinsport' ),
					'type'  => 'text',
				),
				'passportID'     => array(
					'label' => __( 'Паспорт (серия и номер)', 'kykpro-portal-for-enjoinsport' ),
					'type'  => 'text',
				),
				'passportIssued' => array(
					'label' => __( 'Дата выдачи паспорта', 'kykpro-portal-for-enjoinsport' ),
					'type'  => 'date',
				),
				'departCode'     => array(
					'label' => __( 'Код подразделения', 'kykpro-portal-for-enjoinsport' ),
					'type'  => 'text',
				),
				'whoIssued'      => array(
					'label' => __( 'Кем выдан', 'kykpro-portal-for-enjoinsport' ),
					'type'  => 'text',
				),
				'oms'            => array(
					'label' => __( 'Полис ОМС', 'kykpro-portal-for-enjoinsport' ),
					'type'  => 'text',
				),
				'snils'          => array(
					'label' => __( 'СНИЛС', 'kykpro-portal-for-enjoinsport' ),
					'type'  => 'text',
				),
				'citizenship'    => array(
					'label' => __( 'Гражданство', 'kykpro-portal-for-enjoinsport' ),
					'type'  => 'text',
				),
				'federalDist'    => array(
					'label' => __( 'Федеральный округ', 'kykpro-portal-for-enjoinsport' ),
					'type'  => 'text',
				),
				'subject'        => array(
					'label' => __( 'Субъект РФ', 'kykpro-portal-for-enjoinsport' ),
					'type'  => 'text',
				),
				'city'           => array(
					'label' => __( 'Город', 'kykpro-portal-for-enjoinsport' ),
					'type'  => 'text',
				),
				'regAddress'     => array(
					'label' => __( 'Адрес регистрации', 'kykpro-portal-for-enjoinsport' ),
					'type'  => 'text',
				),
				'resAddress'     => array(
					'label' => __( 'Адрес проживания', 'kykpro-portal-for-enjoinsport' ),
					'type'  => 'text',
				),
			),
			'organizations' => array(
				'name'         => array(
					'label' => __( 'Полное наименование', 'kykpro-portal-for-enjoinsport' ),
					'type'  => 'text',
				),
				'shortName'    => array(
					'label' => __( 'Краткое наименование', 'kykpro-portal-for-enjoinsport' ),
					'type'  => 'text',
				),
				'inn'          => array(
					'label' => __( 'ИНН', 'kykpro-portal-for-enjoinsport' ),
					'type'  => 'text',
				),
				'kpp'          => array(
					'label' => __( 'КПП', 'kykpro-portal-for-enjoinsport' ),
					'type'  => 'text',
				),
				'ogrn'         => array(
					'label' => __( 'ОГРН', 'kykpro-portal-for-enjoinsport' ),
					'type'  => 'text',
				),
				'nat_email'    => array(
					'label' => 'Email',
					'type'  => 'text',
				),
				'site_url'     => array(
					'label' => __( 'Сайт', 'kykpro-portal-for-enjoinsport' ),
					'type'  => 'text',
				),
				'name_bank'    => array(
					'label' => __( 'Банк', 'kykpro-portal-for-enjoinsport' ),
					'type'  => 'text',
				),
				'account_bank' => array(
					'label' => __( 'Расчётный счёт', 'kykpro-portal-for-enjoinsport' ),
					'type'  => 'text',
				),
				'bik_bank'     => array(
					'label' => __( 'БИК банка', 'kykpro-portal-for-enjoinsport' ),
					'type'  => 'text',
				),
			),
			'documents'     => array(
				'userID'    => array(
					'label'       => __( 'ID пользователя', 'kykpro-portal-for-enjoinsport' ),
					'type'        => 'number',
					'required'    => true,
					'create_only' => true,
				),
				'title'     => array(
					'label' => __( 'Название', 'kykpro-portal-for-enjoinsport' ),
					'type'  => 'text',
				),
				'issue'     => array(
					'label' => __( 'Дата выдачи', 'kykpro-portal-for-enjoinsport' ),
					'type'  => 'date',
				),
				'whoIssue'  => array(
					'label' => __( 'Кто выдал', 'kykpro-portal-for-enjoinsport' ),
					'type'  => 'text',
				),
			),
			'inventory'     => array(
                'userID' => array( 'label' => 'ID пользователя', 'type' => 'number', 'required' => true, 'create_only' => true ),
				'itemClass'    => array(
					'label' => __( 'Класс', 'kykpro-portal-for-enjoinsport' ),
					'type'  => 'text',
				),
				'itemType'     => array(
					'label' => __( 'Тип предмета', 'kykpro-portal-for-enjoinsport' ),
					'type'  => 'text',
				),
				'title'        => array(
					'label' => __( 'Название', 'kykpro-portal-for-enjoinsport' ),
					'type'  => 'text',
				),
				'nationalCode' => array(
					'label' => __( 'Национальный код', 'kykpro-portal-for-enjoinsport' ),
					'type'  => 'text',
				),
				'number'       => array(
					'label' => __( 'Номер', 'kykpro-portal-for-enjoinsport' ),
					'type'  => 'text',
				),
				'length'       => array(
					'label' => __( 'Длина', 'kykpro-portal-for-enjoinsport' ),
					'type'  => 'text',
				),
				'height'       => array(
					'label' => __( 'Высота', 'kykpro-portal-for-enjoinsport' ),
					'type'  => 'text',
				),
				'width'        => array(
					'label' => __( 'Ширина', 'kykpro-portal-for-enjoinsport' ),
					'type'  => 'text',
				),
				'weight'       => array(
					'label' => __( 'Вес', 'kykpro-portal-for-enjoinsport' ),
					'type'  => 'text',
				),
				'release'      => array(
					'label' => __( 'Год выпуска', 'kykpro-portal-for-enjoinsport' ),
					'type'  => 'text',
				),
				'serialNumber' => array(
					'label' => __( 'Серийный номер', 'kykpro-portal-for-enjoinsport' ),
					'type'  => 'text',
				),
				'owner'        => array(
					'label' => __( 'Владелец', 'kykpro-portal-for-enjoinsport' ),
					'type'  => 'text',
				),
			),
			'payments'      => array(
				'orderID' => array(
					'label' => __( 'ID заказа', 'kykpro-portal-for-enjoinsport' ),
					'type'  => 'number',
				),
				'userID'  => array(
					'label' => __( 'ID пользователя', 'kykpro-portal-for-enjoinsport' ),
					'type'  => 'number',
				),
				'dateEnd' => array(
					'label' => __( 'Действует до', 'kykpro-portal-for-enjoinsport' ),
					'type'  => 'date',
				),
				'price'   => array(
					'label' => __( 'Цена (в копейках)', 'kykpro-portal-for-enjoinsport' ),
					'type'  => 'number',
				),
				'type'    => array(
					'label' => __( 'Тип', 'kykpro-portal-for-enjoinsport' ),
					'type'  => 'text',
				),
			),
		);

		return isset( $schemas[ $tab ] ) ? $schemas[ $tab ] : array();
	}

	/**
	 * Получает запись для редактирования: отдельным GET, если метод есть, иначе поиском в списке.
	 *
	 * @param string $tab Slug вкладки.
	 * @param string $id  ID записи.
	 * @return array|false
	 */
	private function fetch_record( $tab, $id ) {
		$result = null;
		switch ( $tab ) {
			case 'competitions':
				$result = KYKPRO_EJS_API::get_competition( $id );
				break;
			case 'applications':
				$result = KYKPRO_EJS_API::get_application( $id );
				break;
			case 'users':
				$result = KYKPRO_EJS_API::get_user( $id );
				break;
			case 'payments':
				$result = KYKPRO_EJS_API::get_payment( $id );
				break;
		}

		if ( is_array( $result ) && empty( $result['error'] ) ) {
			$rows = KYKPRO_EJS_API::extract_rows( $result['data'] );
			if ( ! empty( $rows ) && is_array( $rows[0] ) ) {
				return $rows[0];
			}
		}

		// Запасной вариант: постраничный поиск в списке.
		$page = 1;
		while ( $page <= 10 ) {
			$res = $this->fetch_tab( $tab, $page, 100 );
			if ( ! empty( $res['error'] ) ) {
				return false;
			}
			$rows = KYKPRO_EJS_API::extract_rows( $res['data'] );
			if ( empty( $rows ) ) {
				return false;
			}
			foreach ( $rows as $row ) {
				if ( is_array( $row ) && $this->get_row_id( $tab, $row ) === (string) $id ) {
					return $row;
				}
			}
			if ( count( $rows ) < 100 ) {
				return false;
			}
			$page++;
		}

		return false;
	}

	/**
	 * Экран формы добавления/редактирования записи.
	 *
	 * @param string $tab    Slug вкладки.
	 * @param string $action add|edit.
	 */
	private function render_form_screen( $tab, $action ) {
		$tabs  = self::get_tabs();
		$label = isset( $tabs[ $tab ] ) ? $tabs[ $tab ] : $tab;
		$id    = isset( $_GET['id'] ) ? sanitize_text_field( wp_unslash( $_GET['id'] ) ) : '';

		if ( 'edit' === $action && ! $this->can_modify( $tab ) ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html__( 'Для этого раздела редактирование не поддерживается API.', 'kykpro-portal-for-enjoinsport' ) . '</p></div>';
			return;
		}

		$fields = $this->get_fields( $tab );
		$values = array();
		$extras = array();

		if ( 'edit' === $action ) {
			if ( '' === $id ) {
				echo '<div class="notice notice-error inline"><p>' . esc_html__( 'Не указан ID записи.', 'kykpro-portal-for-enjoinsport' ) . '</p></div>';
				return;
			}

			$record = $this->fetch_record( $tab, $id );
			if ( false === $record ) {
				echo '<div class="notice notice-error inline"><p>' . esc_html__( 'Запись не найдена. Возможно, она была удалена.', 'kykpro-portal-for-enjoinsport' ) . '</p></div>';
				echo '<p><a class="button" href="' . esc_url( admin_url( 'admin.php?page=kykpro-ejs-data&tab=' . $tab ) ) . '">&larr; ' . esc_html__( 'Назад к списку', 'kykpro-portal-for-enjoinsport' ) . '</a></p>';
				return;
			}

			$values = $record;
			foreach ( $record as $key => $value ) {
				if ( ! isset( $fields[ $key ] ) ) {
					$extras[ $key ] = $value;
				}
			}
		}

		$title = 'edit' === $action
			/* translators: %s — название раздела. */
			? sprintf( __( 'Редактирование записи: %s', 'kykpro-portal-for-enjoinsport' ), $label )
			/* translators: %s — название раздела. */
			: sprintf( __( 'Добавление записи: %s', 'kykpro-portal-for-enjoinsport' ), $label );

		echo '<h2>' . esc_html( $title ) . '</h2>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ejs-form">';
		echo '<input type="hidden" name="action" value="kykpro_ejs_save" />';
		echo '<input type="hidden" name="tab" value="' . esc_attr( $tab ) . '" />';
		echo '<input type="hidden" name="kykpro_ejs_action" value="' . esc_attr( $action ) . '" />';
		echo '<input type="hidden" name="id" value="' . esc_attr( $id ) . '" />';
		wp_nonce_field( 'kykpro_ejs_save_' . $tab . '_' . $action, 'kykpro_ejs_nonce' );

		echo '<table class="form-table" role="presentation"><tbody>';

		foreach ( $fields as $key => $field ) {
			if ( 'edit' === $action && ! empty( $field['create_only'] ) ) {
				continue;
			}

			$value = isset( $values[ $key ] ) ? $values[ $key ] : ( isset( $field['default'] ) ? $field['default'] : '' );
			if ( is_array( $value ) ) {
				$value = json_encode( $value, JSON_UNESCAPED_UNICODE );
			}

			$required = ! empty( $field['required'] );
			$type     = isset( $field['type'] ) ? $field['type'] : 'text';

			echo '<tr><th scope="row"><label for="kykpro_ejs_field_' . esc_attr( $key ) . '">' . esc_html( $field['label'] );
			if ( $required ) {
				echo ' <span class="ejs-required">*</span>';
			}
			echo '</label></th><td>';
			printf(
				'<input type="%1$s" id="kykpro_ejs_field_%2$s" name="kykpro_ejs_fields[%2$s]" value="%3$s" class="regular-text"%4$s />',
				esc_attr( $type ),
				esc_attr( $key ),
				esc_attr( $value ),
				$required ? ' required' : ''
			);
			echo '</td></tr>';
		}

		// Поля записи вне схемы — показываем в конце, чтобы не потерять данные при сохранении.
		if ( ! empty( $extras ) ) {
			echo '<tr><td colspan="2"><h3 class="ejs-extras-title">' . esc_html__( 'Дополнительные поля записи', 'kykpro-portal-for-enjoinsport' ) . '</h3></td></tr>';
			foreach ( $extras as $key => $value ) {
				if ( is_array( $value ) ) {
					$value = json_encode( $value, JSON_UNESCAPED_UNICODE );
				}
				echo '<tr><th scope="row"><label for="kykpro_ejs_field_' . esc_attr( $key ) . '">' . esc_html( KYKPRO_EJS_API::column_label( $key ) );
				echo ' <span class="ejs-extra-key">(' . esc_html( $key ) . ')</span>';
				echo '</label></th><td>';
				printf(
					'<input type="text" id="kykpro_ejs_field_%1$s" name="kykpro_ejs_fields[%1$s]" value="%2$s" class="regular-text" />',
					esc_attr( $key ),
					esc_attr( $value )
				);
				echo '</td></tr>';
			}
		}

		echo '</tbody></table>';

		submit_button( __( 'Сохранить', 'kykpro-portal-for-enjoinsport' ) );
		echo ' <a class="button" href="' . esc_url( admin_url( 'admin.php?page=kykpro-ejs-data&tab=' . $tab ) ) . '">' . esc_html__( 'Отмена', 'kykpro-portal-for-enjoinsport' ) . '</a>';
		echo '</form>';
	}

	/** Preserve JSON structure while filtering its keys and text leaves. */
	private function clean_json_value( $value ) {
		if ( is_string( $value ) ) {
			return sanitize_textarea_field( $value );
		}
		if ( is_object( $value ) ) {
			$clean = new stdClass();
			foreach ( get_object_vars( $value ) as $key => $item ) {
				if ( '' === (string) $key || sanitize_text_field( (string) $key ) !== (string) $key ) {
					return new WP_Error( 'kykpro_ejs_invalid_key' );
				}
				$item = $this->clean_json_value( $item );
				if ( is_wp_error( $item ) ) {
					return $item;
				}
				$clean->{$key} = $item;
			}
			return $clean;
		}
		if ( is_array( $value ) ) {
			foreach ( $value as $index => $item ) {
				$value[ $index ] = $this->clean_json_value( $item );
				if ( is_wp_error( $value[ $index ] ) ) {
					return $value[ $index ];
				}
			}
		}
		return $value;
	}

	private function sanitize_record_value( $value, $key, $type, $original ) {
		$value = trim( $value );
		$invalid = new WP_Error( 'kykpro_ejs_invalid_field' );
		if ( '' === $value ) {
			return ( is_array( $original ) || is_object( $original ) ) ? $invalid : '';
		}
		if ( is_array( $original ) || is_object( $original ) || 'props' === $key ) {
			$json = json_decode( $value, false, 64 );
			if ( ! is_array( $json ) && ! is_object( $json ) ) {
				return $invalid;
			}
			$clean = $this->clean_json_value( $json );
			return 'props' === $key && ! is_array( $original ) && ! is_object( $original ) && ! is_wp_error( $clean ) ? wp_json_encode( $clean, JSON_UNESCAPED_UNICODE ) : $clean;
		}
		if ( 'number' === $type ) {
			return is_numeric( $value ) && is_finite( (float) $value ) ? $value + 0 : $invalid;
		}
		if ( 'email' === $type || 'email' === $key ) {
			return is_email( $value ) ? sanitize_email( $value ) : $invalid;
		}
		if ( 'date' === $type ) {
			return preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $parts ) && checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] ) ? $value : $invalid;
		}
		if ( preg_match( '~^https?://~i', $value ) ) {
			return esc_url_raw( $value, array( 'https', 'http' ) );
		}
		return sanitize_textarea_field( $value );
	}

	/**
	 * Обработчик admin-post.php?action=kykpro_ejs_save.
	 */
	public function handle_save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Недостаточно прав.', 'kykpro-portal-for-enjoinsport' ), 403 );
		}

		$tab        = isset( $_POST['tab'] ) ? sanitize_key( wp_unslash( $_POST['tab'] ) ) : '';
		$kykpro_ejs_action = isset( $_POST['kykpro_ejs_action'] ) && 'edit' === $_POST['kykpro_ejs_action'] ? 'edit' : 'add';

		check_admin_referer( 'kykpro_ejs_save_' . $tab . '_' . $kykpro_ejs_action, 'kykpro_ejs_nonce' );

		$tabs = self::get_tabs();
		if ( ! isset( $tabs[ $tab ] ) ) {
			wp_die( esc_html__( 'Неизвестный раздел.', 'kykpro-portal-for-enjoinsport' ) );
		}

		if ( 'edit' === $kykpro_ejs_action && ! $this->can_modify( $tab ) ) {
			wp_die( esc_html__( 'Для этого раздела редактирование не поддерживается API.', 'kykpro-portal-for-enjoinsport' ) );
		}

		$id     = isset( $_POST['id'] ) && is_string( $_POST['id'] ) ? sanitize_text_field( wp_unslash( $_POST['id'] ) ) : '';
		$fields = $this->get_fields( $tab );
		$record = array();
		if ( 'edit' === $kykpro_ejs_action ) {
			$record = '' === $id ? false : $this->fetch_record( $tab, $id );
			if ( ! is_array( $record ) ) {
				$this->redirect_tab( $tab, 'error', __( 'Запись не найдена. Возможно, она была удалена.', 'kykpro-portal-for-enjoinsport' ) );
			}
		}

		$data = array();
		foreach ( array_keys( $fields + $record ) as $key ) {
			if ( ! empty( $fields[ $key ]['create_only'] ) && 'edit' === $kykpro_ejs_action ) {
				continue;
			}
			if ( ! isset( $_POST['kykpro_ejs_fields'][ $key ] ) || ! is_string( $_POST['kykpro_ejs_fields'][ $key ] ) ) {
				if ( ! empty( $fields[ $key ]['required'] ) ) {
					/* translators: %s: label of the invalid record field. */
					$this->redirect_tab( $tab, 'error', sprintf( __( 'Проверьте поле «%s».', 'kykpro-portal-for-enjoinsport' ), $fields[ $key ]['label'] ) );
				}
				continue;
			}
			// Each supported field type is validated or sanitized in sanitize_record_value().
			$value = $this->sanitize_record_value( wp_unslash( $_POST['kykpro_ejs_fields'][ $key ] ), $key, $fields[ $key ]['type'] ?? 'text', $record[ $key ] ?? null );
			if ( is_wp_error( $value ) || ( '' === $value && ! empty( $fields[ $key ]['required'] ) ) ) {
				/* translators: %s: label of the invalid record field. */
				$this->redirect_tab( $tab, 'error', sprintf( __( 'Проверьте поле «%s».', 'kykpro-portal-for-enjoinsport' ), $fields[ $key ]['label'] ?? $key ) );
			}
			if ( 'add' !== $kykpro_ejs_action || '' !== $value ) {
				$data[ $key ] = $value;
			}
		}

		// Документы создаются через POST /documents/?userID=.
		$user_id = 0;
		if ( 'documents' === $tab && 'add' === $kykpro_ejs_action ) {
			$user_id = isset( $data['userID'] ) ? absint( $data['userID'] ) : 0;
			unset( $data['userID'] );
			if ( ! $user_id ) {
				$this->redirect_tab( $tab, 'error', __( 'Укажите ID пользователя (userID) — без него документ создать нельзя.', 'kykpro-portal-for-enjoinsport' ) );
			}
		}

		if ( 'edit' === $kykpro_ejs_action ) {
			$result  = $this->call_update( $tab, $id, $data );
			$success = __( 'Запись обновлена.', 'kykpro-portal-for-enjoinsport' );
		} else {
			$result  = $this->call_create( $tab, $data, $user_id );
			$success = __( 'Запись добавлена.', 'kykpro-portal-for-enjoinsport' );
		}

		if ( empty( $result ) || ! empty( $result['error'] ) ) {
			$message = isset( $result['message'] ) && '' !== $result['message']
				? $result['message']
				: __( 'Неизвестная ошибка API.', 'kykpro-portal-for-enjoinsport' );
			$this->redirect_tab(
				$tab,
				'error',
				sprintf(
					/* translators: %s — текст ошибки API. */
					__( 'Ошибка API: %s', 'kykpro-portal-for-enjoinsport' ),
					$message
				)
			);
		}

		$this->redirect_tab( $tab, 'success', $success );
	}

	/**
	 * Обработчик admin-post.php?action=kykpro_ejs_delete.
	 */
	public function handle_delete() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Недостаточно прав.', 'kykpro-portal-for-enjoinsport' ), 403 );
		}

		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		$id  = isset( $_GET['id'] ) ? sanitize_text_field( wp_unslash( $_GET['id'] ) ) : '';

		check_admin_referer( 'kykpro_ejs_delete_' . $tab . '_' . $id, 'kykpro_ejs_nonce' );

		$tabs = self::get_tabs();
		if ( ! isset( $tabs[ $tab ] ) ) {
			wp_die( esc_html__( 'Неизвестный раздел.', 'kykpro-portal-for-enjoinsport' ) );
		}

		if ( ! $this->can_modify( $tab ) ) {
			wp_die( esc_html__( 'Для этого раздела удаление не поддерживается API.', 'kykpro-portal-for-enjoinsport' ) );
		}

		$result = $this->call_delete( $tab, $id );

		if ( empty( $result ) || ! empty( $result['error'] ) ) {
			$message = isset( $result['message'] ) && '' !== $result['message']
				? $result['message']
				: __( 'Неизвестная ошибка API.', 'kykpro-portal-for-enjoinsport' );
			$this->redirect_tab(
				$tab,
				'error',
				sprintf(
					/* translators: %s — текст ошибки API. */
					__( 'Ошибка API: %s', 'kykpro-portal-for-enjoinsport' ),
					$message
				)
			);
		}

		$this->redirect_tab( $tab, 'success', __( 'Запись удалена.', 'kykpro-portal-for-enjoinsport' ) );
	}

	/**
	 * Вызов create-метода KYKPRO_EJS_API для раздела.
	 *
	 * @param string $tab     Slug вкладки.
	 * @param array  $data    Данные.
	 * @param int    $user_id userID (для документов).
	 * @return array
	 */
	private function call_create( $tab, $data, $user_id = 0 ) {
		switch ( $tab ) {
			case 'competitions':
				return KYKPRO_EJS_API::create_competition( $data );
			case 'applications':
				return KYKPRO_EJS_API::create_application( $data );
			case 'users':
				return KYKPRO_EJS_API::create_user( $data );
			case 'organizations':
				return KYKPRO_EJS_API::create_organization( $data );
			case 'documents':
				return KYKPRO_EJS_API::create_document( $user_id, $data );
			case 'inventory':
				return KYKPRO_EJS_API::create_inventory( $data );
			case 'payments':
				return KYKPRO_EJS_API::create_subscribe( $data );
		}

		return array(
			'error'   => true,
			'data'    => null,
			'message' => __( 'Создание для этого раздела не поддерживается.', 'kykpro-portal-for-enjoinsport' ),
		);
	}

	/**
	 * Вызов update-метода KYKPRO_EJS_API для раздела.
	 *
	 * @param string $tab  Slug вкладки.
	 * @param string $id   ID записи.
	 * @param array  $data Данные.
	 * @return array
	 */
	private function call_update( $tab, $id, $data ) {
		switch ( $tab ) {
			case 'competitions':
				return KYKPRO_EJS_API::update_competition( $id, $data );
			case 'applications':
				return KYKPRO_EJS_API::update_application( $id, $data );
			case 'users':
				return KYKPRO_EJS_API::update_user( $id, $data );
			case 'organizations':
				return KYKPRO_EJS_API::update_organization( $id, $data );
			case 'documents':
				return KYKPRO_EJS_API::update_document( $id, $data );
			case 'inventory':
				return KYKPRO_EJS_API::update_inventory( $id, $data );
		}

		return array(
			'error'   => true,
			'data'    => null,
			'message' => __( 'Редактирование для этого раздела не поддерживается.', 'kykpro-portal-for-enjoinsport' ),
		);
	}

	/**
	 * Вызов delete-метода KYKPRO_EJS_API для раздела.
	 *
	 * @param string $tab Slug вкладки.
	 * @param string $id  ID записи.
	 * @return array
	 */
	private function call_delete( $tab, $id ) {
		switch ( $tab ) {
			case 'competitions':
				return KYKPRO_EJS_API::delete_competition( $id );
			case 'applications':
				return KYKPRO_EJS_API::delete_application( $id );
			case 'users':
				return KYKPRO_EJS_API::delete_user( $id );
			case 'organizations':
				return KYKPRO_EJS_API::delete_organization( $id );
			case 'documents':
				return KYKPRO_EJS_API::delete_document( $id );
			case 'inventory':
				return KYKPRO_EJS_API::delete_inventory( $id );
		}

		return array(
			'error'   => true,
			'data'    => null,
			'message' => __( 'Удаление для этого раздела не поддерживается.', 'kykpro-portal-for-enjoinsport' ),
		);
	}

	/**
	 * Редирект обратно на вкладку с уведомлением.
	 *
	 * @param string $tab     Slug вкладки.
	 * @param string $type    success|error.
	 * @param string $message Текст уведомления.
	 */
	private function redirect_tab( $tab, $type, $message ) {
		$url = add_query_arg(
			array(
				'page'        => 'kykpro-ejs-data',
				'tab'         => $tab,
				'kykpro_ejs_notice'  => $type,
				'kykpro_ejs_message' => $message,
			),
			admin_url( 'admin.php' )
		);
		wp_safe_redirect( $url );
		exit;
	}

	/** Slow SDK initialization, without identifiers or submitted form contents. */
	public function render_performance_page() {
		if ( ! current_user_can( 'manage_options' ) ) { return; }
		$cleared = false;
		if ( isset( $_POST['kykpro_ejs_clear_sdk_log'] ) && isset( $_POST['kykpro_ejs_clear_sdk_log_nonce'] ) && wp_verify_nonce( sanitize_key( wp_unslash( $_POST['kykpro_ejs_clear_sdk_log_nonce'] ) ), 'kykpro_ejs_clear_sdk_log' ) ) {
			delete_option( 'kykpro_ejs_sdk_load_log' );
			$cleared = true;
		}
		$log = get_option( 'kykpro_ejs_sdk_load_log', array() );
		if ( ! is_array( $log ) ) { $log = array(); }
		$views = array( 'login' => 'Вход', 'register' => 'Регистрация', 'reset' => 'Запрос письма', 'reset-password' => 'Новый пароль по ссылке', 'user' => 'Профиль' );
		$states = array( 'waiting' => 'Ожидание', 'loaded' => 'Загружено', 'error' => 'Ошибка' );
		?>
		<div class="wrap ejs-wrap">
			<header class="ejs-page-header"><p class="ejs-kicker">EnJoinSport</p><h1>Загрузка форм</h1><p class="ejs-page-description">Записываются загрузки дольше 5 секунд и ошибки. Журнал хранит до 200 последних событий без данных форм, паролей и токенов.</p></header>
			<?php if ( $cleared ) : ?><div class="notice notice-success inline"><p>Журнал очищен.</p></div><?php endif; ?>
			<div class="ejs-panel">
				<p class="ejs-panel-description">«Вся страница» — время с начала открытия страницы. «Загрузка формы» — время с начала работы скрипта плагина. Время включает браузер, сеть и внешние сервисы; по нему нельзя однозначно определить причину задержки.</p>
				<?php if ( ! $log ) : ?>
					<p>Пока нет медленных загрузок и ошибок.</p>
				<?php else : ?>
					<div class="ejs-table-scroll" role="region" aria-label="Журнал загрузки форм" tabindex="0"><table class="widefat striped ejs-table"><thead><tr><th>Время</th><th>Форма</th><th>Результат</th><th>Вся страница</th><th>Загрузка формы</th></tr></thead><tbody>
					<?php foreach ( $log as $entry ) : if ( ! is_array( $entry ) ) { continue; } ?>
						<tr><td><?php echo esc_html( $entry['at'] ?? '' ); ?></td><td><?php echo esc_html( $views[ $entry['view'] ?? '' ] ?? '—' ); ?></td><td><?php echo esc_html( $states[ $entry['state'] ?? '' ] ?? '—' ); ?></td><td><?php echo esc_html( number_format_i18n( max( 0, (int) ( $entry['page_ms'] ?? 0 ) ) / 1000, 1 ) ); ?> с</td><td><?php echo esc_html( number_format_i18n( max( 0, (int) ( $entry['sdk_ms'] ?? 0 ) ) / 1000, 1 ) ); ?> с</td></tr>
					<?php endforeach; ?>
					</tbody></table></div>
					<form method="post" class="ejs-log-actions"><?php wp_nonce_field( 'kykpro_ejs_clear_sdk_log', 'kykpro_ejs_clear_sdk_log_nonce' ); ?><button type="submit" name="kykpro_ejs_clear_sdk_log" value="1" class="button" onclick="return confirm('Очистить журнал загрузки форм?');">Очистить журнал</button></form>
				<?php endif; ?>
			</div>
			<?php $this->render_footer(); ?>
		</div>
		<?php
	}

	/**
	 * Страница «Лог».
	 */
	public function render_log_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$cleared = false;
		if ( isset( $_POST['kykpro_ejs_clear_log'] ) && isset( $_POST['kykpro_ejs_clear_log_nonce'] )
			&& wp_verify_nonce( sanitize_key( wp_unslash( $_POST['kykpro_ejs_clear_log_nonce'] ) ), 'kykpro_ejs_clear_log_action' ) ) {
			delete_option( 'kykpro_ejs_log' );
			$cleared = true;
		}

		$log = get_option( 'kykpro_ejs_log', array() );
		if ( ! is_array( $log ) ) {
			$log = array();
		}
		?>
		<div class="wrap ejs-wrap">
			<h1><?php esc_html_e( 'Лог ошибок API', 'kykpro-portal-for-enjoinsport' ); ?></h1>

			<?php if ( $cleared ) : ?>
				<div class="notice notice-success inline"><p><?php esc_html_e( 'Лог очищен.', 'kykpro-portal-for-enjoinsport' ); ?></p></div>
			<?php endif; ?>

			<?php if ( empty( $log ) ) : ?>
				<p><?php esc_html_e( 'Ошибок не зафиксировано.', 'kykpro-portal-for-enjoinsport' ); ?></p>
			<?php else : ?>
				<table class="widefat striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Время', 'kykpro-portal-for-enjoinsport' ); ?></th>
							<th><?php esc_html_e( 'Endpoint', 'kykpro-portal-for-enjoinsport' ); ?></th>
							<th><?php esc_html_e( 'Сообщение', 'kykpro-portal-for-enjoinsport' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $log as $entry ) : ?>
							<tr>
								<td><?php echo esc_html( isset( $entry['time'] ) ? $entry['time'] : '' ); ?></td>
								<td><code><?php echo esc_html( isset( $entry['endpoint'] ) ? $entry['endpoint'] : '' ); ?></code></td>
								<td><?php echo esc_html( isset( $entry['message'] ) ? $entry['message'] : '' ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>

				<form method="post" class="ejs-log-actions">
					<?php wp_nonce_field( 'kykpro_ejs_clear_log_action', 'kykpro_ejs_clear_log_nonce' ); ?>
					<?php submit_button( __( 'Очистить лог', 'kykpro-portal-for-enjoinsport' ), 'delete', 'kykpro_ejs_clear_log' ); ?>
				</form>
			<?php endif; ?>

			<?php $this->render_footer(); ?>
		</div>
		<?php
	}

	/**
	 * Страница «Документация».
	 */
	public function render_docs_page() {
		if ( ! current_user_can( 'manage_options' ) ) { return; }
		$settings = admin_url( 'admin.php?page=kykpro-ejs-settings' );
		$data = admin_url( 'admin.php?page=kykpro-ejs-data' );
		$blocks = array(
			array( 'admin-users', 'Личный кабинет', '[enjoin_account]', 'Спортсмен входит, регистрируется, восстанавливает пароль и открывает свой профиль.', 'kykpro_ejs_portal_page' ),
			array( 'lock', 'Новый пароль', '[enjoin_reset_password]', 'Разместите на странице /reset-password/ верхнего уровня. Спортсмен попадает сюда по ссылке из письма и задаёт новый пароль.', '' ),
			array( 'calendar-alt', 'Календарь соревнований', '[enjoin_events]', 'Посетитель выбирает год и месяц и открывает карточку регаты с датами, классами и местом проведения.', 'kykpro_ejs_events_page' ),
		);
		?>
		<div class="wrap ejs-guide">
			<hr class="wp-header-end">
			<header class="ejs-guide-cover">
				<span class="dashicons dashicons-book-alt ejs-guide-book" aria-hidden="true"></span>
				<div><h1>Инструкция по интеграции</h1>
				<p>Как подключить EnJoinSport к WordPress и разместить на сайте кабинет спортсмена и календарь соревнований.</p></div>
			</header>
			<nav class="ejs-guide-nav" aria-label="Разделы инструкции">
				<a href="#ejs-source">Откуда берутся данные</a><a href="#ejs-connect">Подключение</a><a href="#ejs-publish">Размещение</a><a href="#ejs-check">Проверка</a>
			</nav>
			<section id="ejs-source" class="ejs-guide-section">
				<h2>Откуда берутся данные</h2>
				<div class="ejs-guide-map">
					<article><span class="dashicons dashicons-id ejs-guide-icon" aria-hidden="true"></span><h3>Профиль спортсмена</h3><p>Спортсмен заполняет форму на вашем сайте. EnJoinSport проверяет вход и сохраняет данные профиля. Создавать спортсмену пользователя в админке WordPress не требуется.</p></article>
					<article><span class="dashicons dashicons-calendar-alt ejs-guide-icon" aria-hidden="true"></span><h3>Соревнования</h3><p>Календарь получает расписание из EnJoinSport. Даты и классы берутся из карточки соревнования на платформе. Доступные соревнования зависят от подключения организации.</p></article>
					<article><span class="dashicons dashicons-welcome-write-blog ejs-guide-icon" aria-hidden="true"></span><h3>Страницы сайта</h3><p>Администратор выбирает в WordPress заголовок, текст и место для формы. Короткий код в редакторе выводит нужный блок посетителю.</p></article>
				</div>
			</section>
			<section id="ejs-connect" class="ejs-guide-section">
				<h2><span class="dashicons dashicons-admin-network" aria-hidden="true"></span>Подключение организации</h2>
				<ol class="ejs-guide-steps">
					<li><strong>Запросите доступ.</strong> Напишите на <a href="mailto:info@enjoinsport.ru">info@enjoinsport.ru</a>, укажите организацию и точный адрес сайта. После юридической проверки организации и сайта EnJoinSport выдаёт ключи и согласует домен и доступные формы. Для тестового стенда укажите также его адрес и порт.</li>
					<li><strong>Введите два ключа в <a href="<?php echo esc_url( $settings ); ?>">настройках подключения</a>.</strong> В поле «Публичный ключ SDK» вставьте партнёрский ключ с началом <code>pk_live_</code> или <code>pk_test_</code>. Он подключает формы и календарь в браузере. В поле «Ключ API (токен)» вставьте секретный токен организации. С ним сервер WordPress читает и изменяет записи через API. Храните токен в настройках администратора.</li>
					<li><strong>Сохраните настройки и нажмите «Проверить подключение».</strong> Адрес в поле «API URL» — <code>https://api.enjoinsport.ru/</code>. Если EnJoinSport выдал организации email и пароль для получения токена, используйте кнопку «Получить токен». Формы спортсмена проверьте отдельно на опубликованной странице.</li>
				</ol>
			</section>
			<section id="ejs-publish" class="ejs-guide-section">
				<h2><span class="dashicons dashicons-layout" aria-hidden="true"></span>Как разместить форму или календарь</h2>
				<p>Нажмите «Создать страницы плагина». Плагин опубликует страницы кабинета, календаря и нового пароля или подключит существующие с подходящими шорткодами. Откройте нужную страницу в редакторе. Для размещения в другом месте добавьте блок <strong>«Шорткод»</strong>, вставьте код целиком и нажмите <strong>«Обновить»</strong> или <strong>«Опубликовать»</strong>. В классическом редакторе вставьте код отдельной строкой.</p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                    <input type="hidden" name="action" value="kykpro_create_pages">
                    <?php wp_nonce_field( 'kykpro_create_pages' ); ?>
                    <?php submit_button( 'Создать страницы плагина', 'secondary' ); ?>
                </form>
                <p>Для календаря одного класса добавьте в шорткод его название из EnJoinSport, например <code>[enjoin_events class="Крейсерская яхта ORC"]</code>. По умолчанию выбран пункт «Все регионы». Чтобы при открытии был выбран конкретный регион, добавьте <code>region="Алтайский край"</code>. Посетитель сможет изменить регион.</p>
                <p>Чтобы при открытии показать старты за весь текущий год, добавьте <code>period="year"</code>. Например, <code>[enjoin_events class="Крейсерская яхта ORC" period="year"]</code>. Посетитель сможет выбрать отдельный месяц.</p>
                <div class="ejs-guide-blocks">
				<?php foreach ( $blocks as list( $icon, $name, $code, $description, $option ) ) :
					$page_id = $option ? absint( get_option( $option ) ) : (int) ( get_page_by_path( 'reset-password' )->ID ?? 0 );
					$public = $page_id && 'publish' === get_post_status( $page_id ) ? get_permalink( $page_id ) : '';
					$edit = $page_id ? get_edit_post_link( $page_id, 'raw' ) : '';
					?>
					<article><h3><span class="dashicons dashicons-<?php echo esc_attr( $icon ); ?>" aria-hidden="true"></span><?php echo esc_html( $name ); ?></h3>
						<p><?php echo esc_html( $description ); ?></p>
						<div class="ejs-guide-code"><code><?php echo esc_html( $code ); ?></code><button type="button" class="button" aria-label="<?php echo esc_attr( 'Скопировать ' . $code ); ?>">Скопировать</button></div>
						<div class="ejs-guide-actions"><?php if ( $edit ) : ?><a href="<?php echo esc_url( $edit ); ?>">Редактировать страницу</a><?php endif; ?>
						<?php if ( $public ) : ?><a href="<?php echo esc_url( $public ); ?>">Посмотреть на сайте</a><?php endif; ?></div>
					</article>
				<?php endforeach; ?>
				</div>
				<span class="screen-reader-text" data-ejs-copy-status role="status"></span>
				<details><summary>Отдельные ссылки на вход, регистрацию и восстановление</summary>
				<p>Для кнопки или пункта меню выберите обычную ссылку и скопируйте адрес нужной формы. Для отдельной страницы регистрации можно использовать блок «Шорткод» с кодом <code>[enjoin_register]</code>.</p>
				<ul><?php foreach ( array( 'login' => 'Вход', 'register' => 'Регистрация', 'reset' => 'Восстановление пароля', 'user' => 'Профиль после входа' ) as $view => $label ) : ?><li><a href="<?php echo esc_url( KYKPRO_EJS_Portal::url( $view ) ); ?>"><?php echo esc_html( $label ); ?></a></li><?php endforeach; ?></ul>
				</details>
				<details><summary>Какие записи можно менять из админки</summary>
				<p>Откройте <a href="<?php echo esc_url( $data ); ?>">Данные API</a> и выберите вкладку. Здесь доступны соревнования, заявки, пользователи, организации, документы, инвентарь и платежи в пределах прав токена. Кнопки добавления и изменения отправляют данные на платформу. Список платежей поддерживает добавление взносов.</p>
				<p>Кнопки XLS и PDF выгружают до 1000 записей. PDF включает первые восемь колонок. Для повторных запросов списков действует время хранения в настройке «TTL кэша (сек)».</p>
				<p>Таблицы заявок, организаций, документов, инвентаря и взносов по шорткодам доступны администратору. Для посетителей используйте кабинет и календарь. Регистрация спортсмена создаёт его профиль; заявка на регату оформляется отдельно, если для соревнования доступна подача заявки.</p></details>
			</section>
			<section id="ejs-check" class="ejs-guide-section">
				<h2><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>Как проверить результат</h2>
				<dl class="ejs-guide-checks">
					<dt>Формы и профиль</dt><dd>Откройте кабинет в приватном окне браузера. Пройдите регистрацию тестового спортсмена и подтверждение почты, если форма его запросит. Войдите, сохраните изменение в профиле и откройте профиль повторно.</dd>
					<dt>Восстановление пароля</dt><dd>В личном кабинете нажмите «Забыли пароль?» и укажите почту тестового спортсмена. Откройте ссылку из письма, задайте новый пароль и проверьте вход. Если адрес /reset-password/ уже занят, добавьте шорткод на существующую страницу и опубликуйте её.</dd>
					<dt>Календарь</dt><dd>Выберите месяц, на который у организации точно есть соревнование, и откройте «Подробнее». Сверьте название, даты и классы с карточкой на платформе.</dd>
					<dt>Форма долго грузится</dt><dd>Откройте <a href="<?php echo esc_url( admin_url( 'admin.php?page=kykpro-ejs-performance' ) ); ?>">Загрузку форм</a>. Здесь видны ошибки и ожидание дольше пяти секунд. Для разбора запишите время, адрес страницы и название формы.</dd>
					<dt>Пустые данные или ошибка API</dt><dd>Проверьте подключение и <a href="<?php echo esc_url( admin_url( 'admin.php?page=kykpro-ejs-log' ) ); ?>">журнал запросов</a>. Если проверка проходит, а виджет не открывается, попросите EnJoinSport сверить домен, публичный ключ и доступ к нужному виджету.</dd>
				</dl>
				<p>Доступ к платформе и настройка домена — <a href="mailto:info@enjoinsport.ru">info@enjoinsport.ru</a>. По работе плагина обратитесь к разработчику <a href="https://kyk.pro/">Kyk.pro</a>. Для Битрикс, Tilda и самостоятельного подключения через JavaScript запросите у EnJoinSport способ интеграции для выбранной площадки.</p>
			</section>
		</div>
		<?php
	}

	/**
	 * Футер страниц плагина.
	 */
	private function render_footer() {
		?>
		<p class="ejs-footer">
			<?php esc_html_e( 'Разработчик плагина', 'kykpro-portal-for-enjoinsport' ); ?>
			<a class="ejs-developer" href="https://kyk.pro/"><img src="<?php echo esc_url( KYKPRO_EJS_PLUGIN_URL . 'assets/kykpro.svg' ); ?>" width="20" height="20" alt="" />Kyk.pro</a>
		</p>
		<?php
	}

	/**
	 * AJAX: проверка подключения.
	 */
	public function ajax_test_connection() {
		check_ajax_referer( 'kykpro_ejs_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Недостаточно прав.', 'kykpro-portal-for-enjoinsport' ) ), 403 );
		}

		$api_url  = isset( $_POST['api_url'] ) ? esc_url_raw( wp_unslash( $_POST['api_url'] ) ) : '';
		$token    = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
		$email    = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		$password = isset( $_POST['password'] ) && is_string( $_POST['password'] ) ? wp_unslash( $_POST['password'] ) : '';

		$result = KYKPRO_EJS_API::test_connection( $api_url, $token, $email, $password );

		if ( $result['error'] ) {
			wp_send_json_error( array( 'message' => $result['message'] ) );
		}

		wp_send_json_success( array( 'message' => $result['message'] ) );
	}

	/**
	 * AJAX: получение токена через /login/.
	 */
	public function ajax_get_token() {
		check_ajax_referer( 'kykpro_ejs_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Недостаточно прав.', 'kykpro-portal-for-enjoinsport' ) ), 403 );
		}

		$api_url  = isset( $_POST['api_url'] ) ? esc_url_raw( wp_unslash( $_POST['api_url'] ) ) : '';
		$email    = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		$password = isset( $_POST['password'] ) && is_string( $_POST['password'] ) ? wp_unslash( $_POST['password'] ) : '';

		$result = KYKPRO_EJS_API::login( $email, $password, $api_url );

		if ( $result['error'] ) {
			wp_send_json_error( array( 'message' => $result['message'] ) );
		}

		$settings = KYKPRO_EJS_API::get_settings();
		wp_send_json_success(
			array(
				'message' => $result['message'],
				'token'   => $settings['token'],
			)
		);
	}
}
