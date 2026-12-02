<?php
/**
 * Клиент API EnJoinSport.
 *
 * @package EnJoinSport_API
 */

defined( 'ABSPATH' ) || exit;

/**
 * Класс KYKPRO_EJS_API — обёртка над REST API сервиса EnJoinSport.
 */
class KYKPRO_EJS_API {


	/**
	 * Имя опции с настройками.
	 */
	const OPTION_SETTINGS = 'kykpro_ejs_settings';

	/**
	 * Имя опции с логом ошибок.
	 */
	const OPTION_LOG = 'kykpro_ejs_log';

	/**
	 * Максимум записей в логе.
	 */
	const LOG_LIMIT = 50;

	/**
	 * Таймаут HTTP-запросов, сек.
	 */
	const TIMEOUT = 30;

	public static function secure_api_url( $url ) {
		return 'https' === wp_parse_url( $url, PHP_URL_SCHEME ) && wp_http_validate_url( $url );
	}

	private static function connection_required() {
		return array( 'error' => true, 'data' => null, 'message' => __( 'Укажите HTTPS-адрес API и данные подключения в настройках.', 'kykpro-portal-for-enjoinsport' ) );
	}

	/**
	 * Возвращает настройки плагина с дефолтами.
	 *
	 * @return array
	 */
	public static function get_settings() {
		$defaults = array(
			'api_url'   => 'https://api.enjoinsport.ru/',
			'token'     => '',
			'email'     => '',
			'password'  => '',
			'cache_ttl' => 300,
		);

		$settings = get_option( self::OPTION_SETTINGS, array() );
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		return wp_parse_args( $settings, $defaults );
	}

	/**
	 * Записывает ошибку в лог (опция kykpro_ejs_log, максимум 50 записей).
	 *
	 * @param string $endpoint Конечная точка API.
	 * @param string $message  Текст ошибки.
	 */
	public static function log_error( $endpoint, $message ) {
		$log = get_option( self::OPTION_LOG, array() );
		if ( ! is_array( $log ) ) {
			$log = array();
		}

		array_unshift(
			$log,
			array(
				'time'     => current_time( 'mysql' ),
				'endpoint' => (string) $endpoint,
				'message'  => (string) $message,
			)
		);

		if ( count( $log ) > self::LOG_LIMIT ) {
			$log = array_slice( $log, 0, self::LOG_LIMIT );
		}

		update_option( self::OPTION_LOG, $log, false );
	}

	/**
	 * Базовый запрос к API.
	 *
	 * @param string     $method   HTTP-метод (GET, POST, PUT, DELETE).
	 * @param string     $endpoint Конечная точка, например "competitions/".
	 * @param array|null $body     Тело запроса (будет закодировано в JSON).
	 * @param array      $query    GET-параметры.
	 * @return array array('error' => bool, 'data' => mixed, 'message' => string)
	 */
	public static function request( $method, $endpoint, $body = null, $query = array() ) {
		$settings = self::get_settings();
		if ( empty( $settings['token'] ) || ! self::secure_api_url( $settings['api_url'] ) ) {
			return self::connection_required();
		}

		$url = trailingslashit( $settings['api_url'] ) . ltrim( $endpoint, '/' );
		if ( ! empty( $query ) ) {
			$url = add_query_arg( $query, $url );
		}

		$headers = array(
			'Accept' => 'application/json',
		);

		if ( ! empty( $settings['token'] ) ) {
			$headers['Authorization'] = 'Token ' . $settings['token'];
		}

		$args = array(
			'method'  => strtoupper( $method ),
			'redirection' => 0,
			'timeout' => self::TIMEOUT,
			'headers' => $headers,
		);

		if ( null !== $body ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = wp_json_encode( $body );
		}

		$response = wp_safe_remote_request( $url, $args );
		// DNS failures happen before a request reaches the provider: one retry cannot duplicate a write.
		if ( is_wp_error( $response ) && preg_match( '/Resolving timed out|Could not resolve host/i', $response->get_error_message() ) ) { $response = wp_safe_remote_request( $url, $args ); }

		if ( is_wp_error( $response ) ) {
			$message = $response->get_error_message();
			self::log_error( $endpoint, $message );

			return array(
				'error'   => true,
				'data'    => null,
				'message' => sprintf(
					/* translators: %s — текст ошибки HTTP-запроса. */
					__( 'Ошибка соединения с API: %s', 'kykpro-portal-for-enjoinsport' ),
					$message
				),
			);
		}

		$code    = (int) wp_remote_retrieve_response_code( $response );
		$raw     = wp_remote_retrieve_body( $response );
		$decoded = json_decode( $raw, true );

		if ( $code >= 200 && $code < 300 && ! is_array( $decoded ) ) {
			return array( 'error' => true, 'data' => null, 'message' => 'API вернуло некорректный JSON.' );
		}

		if ( $code < 200 || $code >= 300 ) {
			$message = '';
			if ( is_array( $decoded ) && ! empty( $decoded['msg'] ) ) {
				$message = $decoded['msg'];
			}
			if ( '' === $message ) {
				$message = sprintf(
					/* translators: %d — HTTP-код ответа. */
					__( 'API вернуло ошибку (HTTP %d).', 'kykpro-portal-for-enjoinsport' ),
					$code
				);
			}
			self::log_error( $endpoint, $message );

			return array(
				'error'   => true,
				'data'    => $decoded,
				'message' => $message,
			);
		}

		// Provider documents write endpoints report error=true even on success (documented and verified).
		if ( is_array( $decoded ) && in_array( strtoupper( $method ), array( 'POST', 'PUT' ), true ) && 0 === strpos( $endpoint, 'documents/' ) && isset( $decoded['errorkey'] ) && 0 === (int) $decoded['errorkey'] && in_array( $decoded['msg'] ?? '', array( 'Документ создан', 'Документ обновлен' ), true ) ) { $decoded['error'] = false; }
		if ( is_array( $decoded ) && isset( $decoded['error'] ) && $decoded['error'] ) {
			$message = __( 'Ошибка API.', 'kykpro-portal-for-enjoinsport' );
			if ( ! empty( $decoded['msg'] ) ) {
				$message = $decoded['msg'];
			} elseif ( ! empty( $decoded['message'] ) ) {
				$message = $decoded['message'];
			} elseif ( ! empty( $decoded['description'] ) ) {
				$message = $decoded['description'];
			}
			self::log_error( $endpoint, $message );

			return array(
				'error'   => true,
				'data'    => $decoded,
				'message' => $message,
			);
		}

		return array(
			'error'   => false,
			'data'    => $decoded,
			'message' => '',
		);
	}

	/**
	 * GET-запрос со списком, кэшируемый в транзиентах.
	 *
	 * @param string $endpoint Конечная точка.
	 * @param array  $query    GET-параметры.
	 * @return array
	 */
	private static function cached_get( $endpoint, $query = array() ) {
		$settings = self::get_settings();
		$ttl      = absint( $settings['cache_ttl'] );

		if ( $ttl > 0 ) {
			$key    = 'kykpro_ejs_' . md5( $settings['api_url'] . '|' . $settings['token'] . '|' . $endpoint . '|' . wp_json_encode( $query ) );
			$cached = get_transient( $key );
			if ( false !== $cached && is_array( $cached ) ) {
				return $cached;
			}

			$result = self::request( 'GET', $endpoint, null, $query );
			if ( ! $result['error'] ) {
				set_transient( $key, $result, $ttl );
			}

			return $result;
		}

		return self::request( 'GET', $endpoint, null, $query );
	}

	/**
	 * Изменяющий запрос (POST/PUT/DELETE): при успехе сбрасывает кэш списков.
	 *
	 * @param string     $method   HTTP-метод.
	 * @param string     $endpoint Конечная точка.
	 * @param array|null $body     Тело запроса.
	 * @param array      $query    GET-параметры.
	 * @return array
	 */
	private static function mutate( $method, $endpoint, $body = null, $query = array() ) {
		$result = self::request( $method, $endpoint, $body, $query );
		if ( ! $result['error'] ) {
			self::flush_cache();
		}

		return $result;
	}

	/**
	 * Удаляет все транзиенты кэша плагина.
	 */
	public static function flush_cache() {
		global $wpdb;

		$like = $wpdb->esc_like( '_transient_kykpro_ejs_' ) . '%';
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $like ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		$like = $wpdb->esc_like( '_transient_timeout_kykpro_ejs_' ) . '%';
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $like ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Авторизация по email/password через /login/, сохранение токена в настройки.
	 *
	 * @param string $email    Email (если пусто — берётся из настроек).
	 * @param string $password Пароль (если пусто — берётся из настроек).
	 * @param string $api_url  Базовый URL API (если пусто — из настроек).
	 * @return array array('error' => bool, 'data' => mixed, 'message' => string)
	 */
	public static function login( $email = '', $password = '', $api_url = '' ) {
		$settings = self::get_settings();

		$email    = '' !== $email ? $email : $settings['email'];
		$password = '' !== $password ? $password : $settings['password'];
		$api_url  = '' !== $api_url ? $api_url : $settings['api_url'];

		if ( empty( $email ) || empty( $password ) ) {
			return array(
				'error'   => true,
				'data'    => null,
				'message' => __( 'Не указаны email и пароль для авторизации. Заполните их в настройках.', 'kykpro-portal-for-enjoinsport' ),
			);
		}

		$url      = trailingslashit( $api_url ) . 'login/';
		if ( ! self::secure_api_url( $api_url ) ) { return self::connection_required(); }
		$response = wp_safe_remote_post(
			$url,
			array(
				'timeout' => self::TIMEOUT,
				'redirection' => 0,
				'headers' => array(
					'Accept'       => 'application/json',
					'Content-Type' => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'email'    => $email,
						'password' => $password,
					)
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			$message = $response->get_error_message();
			self::log_error( 'login/', $message );

			return array(
				'error'   => true,
				'data'    => null,
				'message' => sprintf(
					/* translators: %s — текст ошибки HTTP-запроса. */
					__( 'Ошибка соединения с API: %s', 'kykpro-portal-for-enjoinsport' ),
					$message
				),
			);
		}

		$decoded = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( is_array( $decoded ) && isset( $decoded['error'] ) && ! $decoded['error'] && ( ! empty( $decoded['token'] ) || ! empty( $decoded['userToken'] ) ) ) {
			$settings          = self::get_settings();
			$settings['token'] = ! empty( $decoded['userToken'] ) ? $decoded['userToken'] : $decoded['token'];
			$decoded['token'] = $settings['token'];
			update_option( self::OPTION_SETTINGS, $settings );

			return array(
				'error'   => false,
				'data'    => $decoded,
				'message' => __( 'Токен успешно получен и сохранён.', 'kykpro-portal-for-enjoinsport' ),
			);
		}

		$message = __( 'Авторизация не удалась. Проверьте email и пароль.', 'kykpro-portal-for-enjoinsport' );
		if ( is_array( $decoded ) ) {
			if ( ! empty( $decoded['msg'] ) ) {
				$message = $decoded['msg'];
			} elseif ( ! empty( $decoded['message'] ) ) {
				$message = $decoded['message'];
			} elseif ( ! empty( $decoded['description'] ) ) {
				$message = $decoded['description'];
			}
		}
		self::log_error( 'login/', $message );

		return array(
			'error'   => true,
			'data'    => $decoded,
			'message' => $message,
		);
	}

	/**
	 * Проверка подключения к API.
	 *
	 * Если есть токен — выполняет GET /competitions/?page=1&count=1,
	 * иначе, если заданы email/password — пытается получить токен.
	 *
	 * @param string $api_url  URL API (переопределяет настройку, если задан).
	 * @param string $token    Токен (переопределяет настройку, если задан).
	 * @param string $email    Email.
	 * @param string $password Пароль.
	 * @return array array('error' => bool, 'message' => string)
	 */
	public static function test_connection( $api_url = '', $token = '', $email = '', $password = '' ) {
		$settings = self::get_settings();

		$api_url = '' !== $api_url ? $api_url : $settings['api_url'];
		$token   = '' !== $token ? $token : $settings['token'];

		if ( ! empty( $token ) ) {
			if ( ! self::secure_api_url( $api_url ) ) { return self::connection_required(); }
			$url      = trailingslashit( $api_url ) . 'competitions/?page=1&count=1';
			$response = wp_safe_remote_get(
				$url,
				array(
					'timeout' => self::TIMEOUT,
					'redirection' => 0,
					'headers' => array(
						'Accept'        => 'application/json',
						'Authorization' => 'Token ' . $token,
					),
				)
			);

			if ( is_wp_error( $response ) ) {
				return array(
					'error'   => true,
					'message' => sprintf(
						/* translators: %s — текст ошибки HTTP-запроса. */
						__( 'Не удалось подключиться: %s', 'kykpro-portal-for-enjoinsport' ),
						$response->get_error_message()
					),
				);
			}

			$code    = (int) wp_remote_retrieve_response_code( $response );
			$decoded = json_decode( wp_remote_retrieve_body( $response ), true );

			if ( $code >= 200 && $code < 300 && is_array( $decoded ) && ( ! isset( $decoded['error'] ) || ! $decoded['error'] ) ) {
				return array(
					'error'   => false,
					'message' => __( 'Подключение успешно: токен принят, API отвечает.', 'kykpro-portal-for-enjoinsport' ),
				);
			}

			$message = '';
			if ( is_array( $decoded ) && ! empty( $decoded['msg'] ) ) {
				$message = $decoded['msg'];
			}
			if ( '' === $message ) {
				$message = sprintf(
					/* translators: %d — HTTP-код ответа. */
					__( 'API отклонило запрос (HTTP %d). Проверьте токен.', 'kykpro-portal-for-enjoinsport' ),
					$code
				);
			}

			return array(
				'error'   => true,
				'message' => $message,
			);
		}

		$login = self::login( $email, $password, $api_url );
		if ( $login['error'] ) {
			return array(
				'error'   => true,
				'message' => sprintf(
					/* translators: %s — причина неудачной авторизации. */
					__( 'Токен не задан, а авторизация не удалась: %s', 'kykpro-portal-for-enjoinsport' ),
					$login['message']
				),
			);
		}

		return array(
			'error'   => false,
			'message' => __( 'Подключение успешно: токен получен и сохранён.', 'kykpro-portal-for-enjoinsport' ),
		);
	}

	/*
	 * Соревнования.
	 */

	/**
	 * Список соревнований.
	 *
	 * @param int $page  Страница.
	 * @param int $count Записей на страницу.
	 * @return array
	 */
	public static function get_competitions( $page = 1, $count = 20 ) {
		return self::cached_get( 'competitions/', array( 'page' => absint( $page ), 'count' => absint( $count ) ) );
	}

	/**
	 * Одно соревнование.
	 *
	 * @param int|string $id competitionID.
	 * @return array
	 */
	public static function get_competition( $id ) {
		return self::cached_get( 'competitions/' . rawurlencode( $id ) . '/' );
	}

	/**
	 * Создание соревнования.
	 *
	 * @param array $data title, competitionID, organization.
	 * @return array
	 */
	public static function create_competition( $data ) {
		return self::mutate( 'POST', 'competitions/', $data );
	}

	/**
	 * Обновление соревнования.
	 *
	 * @param int|string $id   competitionID.
	 * @param array      $data title.
	 * @return array
	 */
	public static function update_competition( $id, $data ) {
		return self::mutate( 'PUT', 'competitions/' . rawurlencode( $id ) . '/', $data );
	}

	/**
	 * Удаление соревнования.
	 *
	 * @param int|string $id competitionID.
	 * @return array
	 */
	public static function delete_competition( $id ) {
		return self::mutate( 'DELETE', 'competitions/' . rawurlencode( $id ) . '/' );
	}

	/*
	 * Заявки на соревнования.
	 */

	/**
	 * Список заявок.
	 *
	 * @param int $page  Страница.
	 * @param int $count Записей на страницу.
	 * @return array
	 */
	public static function get_applications( $page = 1, $count = 20 ) {
		return self::cached_get( 'competitions/application/', array( 'page' => absint( $page ), 'count' => absint( $count ) ) );
	}

	/**
	 * Одна заявка.
	 *
	 * @param int|string $id applicationID.
	 * @return array
	 */
	public static function get_application( $id ) {
		return self::cached_get( 'competitions/application/' . rawurlencode( $id ) . '/' );
	}

	/**
	 * Создание заявки.
	 *
	 * @param array $data applicationID, competitionID, userID, status, type.
	 * @return array
	 */
	public static function create_application( $data ) {
		return self::mutate( 'POST', 'competitions/application/', $data );
	}

	/**
	 * Обновление заявки.
	 *
	 * @param int|string $id   applicationID.
	 * @param array      $data status, type.
	 * @return array
	 */
	public static function update_application( $id, $data ) {
		return self::mutate( 'PUT', 'competitions/application/' . rawurlencode( $id ) . '/', $data );
	}

	/**
	 * Удаление заявки.
	 *
	 * @param int|string $id applicationID.
	 * @return array
	 */
	public static function delete_application( $id ) {
		return self::mutate( 'DELETE', 'competitions/application/' . rawurlencode( $id ) . '/' );
	}

	/*
	 * Пользователи.
	 */

	/**
	 * Список пользователей.
	 *
	 * @param array $args email, lname, fname, mname, type, page, count.
	 * @return array
	 */
	public static function get_users( $args = array() ) {
		$query = array();
		foreach ( array( 'email', 'lname', 'fname', 'mname', 'type' ) as $key ) {
			if ( isset( $args[ $key ] ) && '' !== $args[ $key ] ) {
				$query[ $key ] = $args[ $key ];
			}
		}
		$query['page']  = isset( $args['page'] ) ? absint( $args['page'] ) : 1;
		$query['count'] = isset( $args['count'] ) ? absint( $args['count'] ) : 20;

		return self::cached_get( 'user/', $query );
	}

	/**
	 * Один пользователь.
	 *
	 * @param int|string $id userID.
	 * @return array
	 */
	public static function get_user( $id ) {
		return self::cached_get( 'user/' . rawurlencode( $id ) . '/' );
	}

	/**
	 * Создание пользователя.
	 *
	 * @param array $data Поля пользователя по документации API.
	 * @return array
	 */
	public static function create_user( $data ) {
		return self::mutate( 'POST', 'user/', $data );
	}

	/**
	 * Обновление пользователя.
	 *
	 * @param int|string $id   userID.
	 * @param array      $data Поля пользователя.
	 * @return array
	 */
	public static function update_user( $id, $data ) {
		return self::mutate( 'PUT', 'user/' . rawurlencode( $id ) . '/', $data );
	}

	/**
	 * Удаление пользователя.
	 *
	 * @param int|string $id userID.
	 * @return array
	 */
	public static function delete_user( $id ) {
		return self::mutate( 'DELETE', 'user/' . rawurlencode( $id ) . '/' );
	}

	/*
	 * Организации.
	 */

	/**
	 * Список организаций.
	 *
	 * @param int $page  Страница.
	 * @param int $count Записей на страницу.
	 * @return array
	 */
	public static function get_organizations( $page = 1, $count = 20 ) {
		return self::cached_get( 'conducting-organization/', array( 'page' => absint( $page ), 'count' => absint( $count ) ) );
	}

	/**
	 * Создание организации.
	 *
	 * @param array $data Поля организации.
	 * @return array
	 */
	public static function create_organization( $data ) {
		return self::mutate( 'POST', 'conducting-organization/', $data );
	}

	/**
	 * Обновление организации.
	 *
	 * @param int|string $id   ID организации.
	 * @param array      $data Поля организации.
	 * @return array
	 */
	public static function update_organization( $id, $data ) {
		return self::mutate( 'PUT', 'conducting-organization/' . rawurlencode( $id ) . '/', $data );
	}

	/**
	 * Удаление организации.
	 *
	 * @param int|string $id ID организации.
	 * @return array
	 */
	public static function delete_organization( $id ) {
		return self::mutate( 'DELETE', 'conducting-organization/' . rawurlencode( $id ) . '/' );
	}

	/*
	 * Документы.
	 */

	/**
	 * Список документов.
	 *
	 * @param int $page  Страница.
	 * @param int $count Записей на страницу.
	 * @return array
	 */
	public static function get_documents( $page = 1, $count = 20 ) {
		return self::cached_get( 'documents/', array( 'page' => absint( $page ), 'count' => absint( $count ) ) );
	}

	/**
	 * Документы конкретного пользователя.
	 *
	 * @param int|string $user_id userID.
	 * @return array
	 */
	public static function get_user_documents( $user_id ) {
		return self::cached_get( 'documents/' . rawurlencode( $user_id ) . '/' );
	}

	/**
	 * Загрузка документа пользователю.
	 *
	 * @param int|string $user_id userID.
	 * @param array      $data    name, issue, whoIssue, file (jpg/png).
	 * @return array
	 */
	public static function create_document( $user_id, $data ) {
		return self::mutate( 'POST', 'documents/', $data, array( 'userID' => $user_id ) );
	}

	/**
	 * Обновление документа.
	 *
	 * @param int|string $id   ID документа.
	 * @param array      $data Поля документа.
	 * @return array
	 */
	public static function update_document( $id, $data ) {
		return self::mutate( 'PUT', 'documents/' . rawurlencode( $id ) . '/', $data );
	}

	/**
	 * Удаление документа.
	 *
	 * @param int|string $id ID документа.
	 * @return array
	 */
	public static function delete_document( $id ) {
		return self::mutate( 'DELETE', 'documents/' . rawurlencode( $id ) . '/' );
	}

	/*
	 * Спортинвентарь.
	 */

	/**
	 * Список инвентаря.
	 *
	 * @param int $page  Страница.
	 * @param int $count Записей на страницу.
	 * @return array
	 */
	public static function get_inventory( $page = 1, $count = 20 ) {
		return self::cached_get( 'inventory/', array( 'page' => absint( $page ), 'count' => absint( $count ) ) );
	}

	/**
	 * Инвентарь конкретного пользователя.
	 *
	 * @param int|string $user_id userID.
	 * @return array
	 */
	public static function get_user_inventory( $user_id ) {
		return self::cached_get( 'inventory/' . rawurlencode( $user_id ) . '/' );
	}

	/**
	 * Создание записи инвентаря.
	 *
	 * @param array $data class, itemType, title, nationalCode, number, length, height, width, weight, release, serialNumber, owner.
	 * @return array
	 */
	public static function create_inventory( $data ) {
		$uid = isset( $data['userID'] ) ? absint( $data['userID'] ) : 0;
		unset( $data['userID'] );
		return self::mutate( 'POST', 'inventory/', $data, array( 'userID' => $uid ) );
	}

	/**
	 * Обновление записи инвентаря.
	 *
	 * @param int|string $id   ID записи.
	 * @param array      $data Поля инвентаря.
	 * @return array
	 */
	public static function update_inventory( $id, $data ) {
		return self::mutate( 'PUT', 'inventory/' . rawurlencode( $id ) . '/', $data );
	}

	/**
	 * Удаление записи инвентаря.
	 *
	 * @param int|string $id ID записи.
	 * @return array
	 */
	public static function delete_inventory( $id ) {
		return self::mutate( 'DELETE', 'inventory/' . rawurlencode( $id ) . '/' );
	}

	/*
	 * Членские взносы (платежи).
	 */

	/**
	 * Список платежей (взносов).
	 *
	 * @param int $page  Страница.
	 * @param int $count Записей на страницу.
	 * @return array
	 */
	public static function get_payments( $page = 1, $count = 20 ) {
		return self::cached_get( 'subscribe/', array( 'page' => absint( $page ), 'count' => absint( $count ) ) );
	}

	/**
	 * Один платёж по номеру заказа.
	 *
	 * @param int|string $order_id orderID.
	 * @return array
	 */
	public static function get_payment( $order_id ) {
		return self::cached_get( 'subscribe/' . rawurlencode( $order_id ) . '/' );
	}

	/**
	 * Создание членского взноса.
	 *
	 * @param array $data orderID, userID, dateEnd, price (копейки), type.
	 * @return array
	 */
	public static function create_subscribe( $data ) {
		return self::mutate( 'POST', 'subscribe/', $data );
	}

	/*
	 * Страховки.
	 */

	/**
	 * Расчёт страховки.
	 *
	 * @param int|string $sport_id  ID вида спорта.
	 * @param int|string $period_id ID периода.
	 * @param int|string $limit_id  ID лимита.
	 * @return array
	 */
	public static function calc_insurance( $sport_id, $period_id, $limit_id ) {
		return self::request(
			'POST',
			'calc-insurance/',
			array(
				'sport_id'  => $sport_id,
				'period_id' => $period_id,
				'limit_id'  => $limit_id,
			)
		);
	}

	/**
	 * Сохранение страховки.
	 *
	 * @param int|string $mid       ID расчёта.
	 * @param int|string $sport_id  ID вида спорта.
	 * @param int|string $period_id ID периода.
	 * @param int|string $limit_id  ID лимита.
	 * @return array
	 */
	public static function save_insurance( $mid, $sport_id, $period_id, $limit_id ) {
		return self::request(
			'POST',
			'save-insurance/',
			array(
				'mid'       => $mid,
				'sport_id'  => $sport_id,
				'period_id' => $period_id,
				'limit_id'  => $limit_id,
			)
		);
	}

	/**
	 * Ссылка на оплату страховки.
	 *
	 * @param int|string $mid         ID страховки.
	 * @param string     $success_url URL при успехе.
	 * @param string     $fail_url    URL при ошибке.
	 * @return array
	 */
	public static function paylink_insurance( $mid, $success_url, $fail_url ) {
		return self::request(
			'POST',
			'paylink-insurance/',
			array(
				'mid'        => $mid,
				'successUrl' => $success_url,
				'failUrl'    => $fail_url,
			)
		);
	}

	/**
	 * Проверка оплаты страховки.
	 *
	 * @param int|string $mid ID страховки.
	 * @return array
	 */
	public static function checkpay_insurance( $mid ) {
		return self::request( 'GET', 'checkpay-insurance/', null, array( 'mid' => $mid ) );
	}

	/**
	 * URL PDF-файла страховки (для скачивания с авторизацией на стороне сервиса).
	 *
	 * @param int|string $mid ID страховки.
	 * @return string
	 */
	public static function getpdf_insurance_url( $mid ) {
		$settings = self::get_settings();

		return add_query_arg(
			array( 'mid' => rawurlencode( $mid ) ),
			trailingslashit( $settings['api_url'] ) . 'getpdf-insurance/'
		);
	}

	/*
	 * Вспомогательные методы для вывода таблиц.
	 */

	/**
	 * Извлекает массив строк из ответа API неизвестной структуры.
	 *
	 * @param mixed $data Декодированный ответ API.
	 * @return array
	 */
	public static function extract_rows( $data ) {
		if ( ! is_array( $data ) || array() === $data ) {
			return array();
		}

		// Уже список.
		if ( array_values( $data ) === $data ) {
			return $data;
		}

		// Список вложен в типичный ключ.
		foreach ( array( 'items', 'results', 'data', 'list', 'rows' ) as $key ) {
			if ( isset( $data[ $key ] ) && is_array( $data[ $key ] ) ) {
				return $data[ $key ];
			}
		}

		if ( isset( $data['item'] ) && is_array( $data['item'] ) ) {
			return self::extract_rows( $data['item'] );
		}
		if ( isset( $data['error'] ) ) { return array(); }

		// Одиночный объект — одна строка.
		return array( $data );
	}

	/**
	 * Строит HTML-таблицу по массиву строк (все поля выводятся как есть).
	 *
	 * @param array  $rows      Массив ассоциативных массивов.
	 * @param string $css_class CSS-класс таблицы.
	 * @return string
	 */
	public static function build_table( $rows, $css_class = 'ejs-table' ) {
		if ( empty( $rows ) || ! is_array( $rows ) ) {
			return '';
		}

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
			return '';
		}

		$column_keys = array_keys( $columns );

		$html  = '<table class="' . esc_attr( $css_class ) . '">';
		$html .= '<thead><tr>';
		foreach ( $column_keys as $col ) {
			$html .= '<th>' . esc_html( self::column_label( $col ) ) . '</th>';
		}
		$html .= '</tr></thead><tbody>';

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				$row = array( 'value' => $row );
			}
			$html .= '<tr>';
			foreach ( $column_keys as $col ) {
				$html .= '<td>' . self::format_cell( isset( $row[ $col ] ) ? $row[ $col ] : null ) . '</td>';
			}
			$html .= '</tr>';
		}

		$html .= '</tbody></table>';

		return $html;
	}

	/**
	 * Человекочитаемый заголовок колонки.
	 *
	 * @param string $key Ключ поля из API.
	 * @return string
	 */
	public static function column_label( $key ) {
		$labels = array(
			'pk'            => 'ID',
			'title'         => __( 'Название', 'kykpro-portal-for-enjoinsport' ),
			'competitionID' => __( 'ID соревнования', 'kykpro-portal-for-enjoinsport' ),
			'applicationID' => __( 'ID заявки', 'kykpro-portal-for-enjoinsport' ),
			'organization'  => __( 'Организация', 'kykpro-portal-for-enjoinsport' ),
			'userID'        => __( 'ID пользователя', 'kykpro-portal-for-enjoinsport' ),
			'orderID'       => __( 'ID заказа', 'kykpro-portal-for-enjoinsport' ),
			'dateEnd'       => __( 'Действует до', 'kykpro-portal-for-enjoinsport' ),
			'price'         => __( 'Цена (коп.)', 'kykpro-portal-for-enjoinsport' ),
			'status'        => __( 'Статус', 'kykpro-portal-for-enjoinsport' ),
			'type'          => __( 'Тип', 'kykpro-portal-for-enjoinsport' ),
			'email'         => 'Email',
			'phone'         => __( 'Телефон', 'kykpro-portal-for-enjoinsport' ),
			'fnameRU'       => __( 'Имя', 'kykpro-portal-for-enjoinsport' ),
			'lnameRU'       => __( 'Фамилия', 'kykpro-portal-for-enjoinsport' ),
			'mnameRU'       => __( 'Отчество', 'kykpro-portal-for-enjoinsport' ),
			'bday'          => __( 'Дата рождения', 'kykpro-portal-for-enjoinsport' ),
			'gender'        => __( 'Пол', 'kykpro-portal-for-enjoinsport' ),
			'name'          => __( 'Название', 'kykpro-portal-for-enjoinsport' ),
			'issue'         => __( 'Дата выдачи', 'kykpro-portal-for-enjoinsport' ),
			'whoIssue'      => __( 'Кем выдан', 'kykpro-portal-for-enjoinsport' ),
			'mid'           => __( 'ID страховки', 'kykpro-portal-for-enjoinsport' ),
			'value'         => __( 'Значение', 'kykpro-portal-for-enjoinsport' ),
		);

		if ( isset( $labels[ $key ] ) ) {
			return $labels[ $key ];
		}

		return $key;
	}

	/**
	 * Форматирует значение ячейки таблицы.
	 *
	 * @param mixed $value Значение.
	 * @return string HTML.
	 */
	public static function format_cell( $value ) {
		if ( is_null( $value ) || '' === $value ) {
			return '<span class="ejs-empty">&mdash;</span>';
		}

		if ( is_bool( $value ) ) {
			return $value ? esc_html__( 'да', 'kykpro-portal-for-enjoinsport' ) : esc_html__( 'нет', 'kykpro-portal-for-enjoinsport' );
		}

		if ( is_scalar( $value ) ) {
			return esc_html( (string) $value );
		}

		return esc_html( wp_json_encode( $value ) );
	}
}
