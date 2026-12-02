<?php
/** Front-end accounts and ownership checks for the partner API. */
defined( 'ABSPATH' ) || exit;

class KYKPRO_EJS_Portal {
    private $notice = '';
    private $success = false;
    private $locks = array();
    private $lists = array();
    private $csrf_token = '';

    public function __construct() {
        add_action( 'init', array( $this, 'init' ) );
        add_action( 'template_redirect', array( $this, 'handle' ) );
        add_action( 'wp_enqueue_scripts', array( $this, 'assets' ) );
        add_filter( 'body_class', array( $this, 'body_class' ) );
        add_filter( 'wp_nav_menu_items', array( $this, 'menu' ), 10, 2 );
        add_filter( 'authenticate', array( $this, 'verified_login' ), 40, 3 );
        add_action( 'admin_menu', array( $this, 'admin_menu' ) );
        add_filter( 'show_admin_bar', array( $this, 'admin_bar' ) );
        add_action( 'admin_init', array( $this, 'athlete_admin_redirect' ) );
        add_action( 'admin_post_kykpro_ejs_portal_settings', array( $this, 'save_settings' ) );
        add_action( 'admin_post_kykpro_create_pages', array( $this, 'create_pages' ) );
        add_action( 'wp_ajax_kykpro_ejs_sdk_load_log', array( $this, 'ajax_sdk_load_log' ) );
        add_action( 'wp_ajax_nopriv_kykpro_ejs_sdk_load_log', array( $this, 'ajax_sdk_load_log' ) );
        add_shortcode( 'enjoin_account', array( $this, 'account' ) );
        add_shortcode( 'enjoin_events', array( $this, 'events' ) );
        add_shortcode( 'enjoin_competitions', array( $this, 'events' ) );
        add_shortcode( 'enjoin_competitions_calendar', array( $this, 'events' ) );
        add_shortcode( 'enjoin_login', array( $this, 'account' ) );
        add_shortcode( 'enjoin_reset_password', array( $this, 'reset_password_shortcode' ) );
        add_shortcode( 'enjoin_register', array( $this, 'registration_shortcode' ) );
    }

    public function init() {
        add_role( KYKPRO_EJS_IDENTITY_PREFIX . 'athlete', 'Спортсмен', array( 'read' => true ) );
    }

    /** Anonymous, bounded measurements only; never accept user input or credentials. */
    public function ajax_sdk_load_log() {
        check_ajax_referer( 'kykpro_ejs_sdk_load_log', 'nonce' );
        $ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
        $rate_key = 'ejsportal_sdk_rate_' . substr( hash_hmac( 'sha256', $ip, wp_salt( 'nonce' ) ), 0, 20 );
        $count = (int) get_transient( $rate_key );
        if ( $count >= 60 ) { wp_send_json_error( array( 'message' => 'rate limit' ), 429 ); }
        set_transient( $rate_key, $count + 1, 5 * MINUTE_IN_SECONDS );
        $input = array();
        foreach ( array( 'id', 'view', 'state', 'page_ms', 'sdk_ms' ) as $key ) {
            $input[ $key ] = isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
        }
        if ( ! self::record_sdk_load_event( $input ) ) { wp_send_json_error( array( 'message' => 'invalid event' ), 400 ); }
        wp_send_json_success();
    }

    public static function record_sdk_load_event( $input ) {
        $id = isset( $input['id'] ) && is_string( $input['id'] ) ? $input['id'] : '';
        $view = isset( $input['view'] ) && is_string( $input['view'] ) ? $input['view'] : '';
        $state = isset( $input['state'] ) && is_string( $input['state'] ) ? $input['state'] : '';
        $page_ms = isset( $input['page_ms'] ) && is_scalar( $input['page_ms'] ) ? (int) $input['page_ms'] : -1;
        $sdk_ms = isset( $input['sdk_ms'] ) && is_scalar( $input['sdk_ms'] ) ? (int) $input['sdk_ms'] : -1;
        if ( ! preg_match( '/^[a-f0-9]{32}$/', $id ) || ! in_array( $view, array( 'login', 'register', 'reset', 'reset-password', 'user' ), true ) || ! in_array( $state, array( 'waiting', 'loaded', 'error' ), true ) || $page_ms < 0 || $page_ms > 600000 || $sdk_ms < 0 || $sdk_ms > $page_ms || ( 'waiting' === $state && $page_ms < 5000 ) ) { return false; }
        $log = get_option( 'kykpro_ejs_sdk_load_log', array() );
        if ( ! is_array( $log ) ) { $log = array(); }
        $found = false;
        foreach ( $log as $key => $row ) {
            if ( isset( $row['id'] ) && $row['id'] === $id ) {
                $found = true;
                if ( 'waiting' === $state && isset( $row['state'] ) && 'waiting' !== $row['state'] ) { return true; }
                if ( isset( $row['page_ms'] ) && (int) $row['page_ms'] > $page_ms ) { return true; }
                unset( $log[ $key ] );
                break;
            }
        }
        if ( 'loaded' === $state && $page_ms < 5000 && ! $found ) { return true; }
        array_unshift( $log, array( 'id' => $id, 'at' => current_time( 'mysql' ), 'view' => $view, 'state' => $state, 'page_ms' => $page_ms, 'sdk_ms' => $sdk_ms ) );
        update_option( 'kykpro_ejs_sdk_load_log', array_slice( array_values( $log ), 0, 200 ), false );
        return true;
    }

    public function admin_bar( $show ) {
        return in_array( KYKPRO_EJS_IDENTITY_PREFIX . 'athlete', wp_get_current_user()->roles, true ) && ! current_user_can( 'manage_options' ) ? false : $show;
    }

    public function athlete_admin_redirect() {
        if ( in_array( KYKPRO_EJS_IDENTITY_PREFIX . 'athlete', wp_get_current_user()->roles, true ) && ! current_user_can( 'manage_options' ) && ! wp_doing_ajax() && ! defined( 'WP_CLI' ) && 'admin-post.php' !== basename( sanitize_text_field( wp_unslash( $_SERVER['SCRIPT_NAME'] ?? '' ) ) ) ) {
            wp_safe_redirect( self::url() ); exit;
        }
    }

    public static function install_pages() {
        // Reset emails point to this exact root page. Preserve existing editorial content.
        if ( ! get_page_by_path( 'reset-password' ) ) {
            wp_insert_post( array(
                'post_type' => 'page', 'post_status' => 'publish', 'post_name' => 'reset-password',
                'post_title' => 'Новый пароль', 'post_content' => '[enjoin_reset_password]', 'comment_status' => 'closed',
            ) );
        }
        foreach ( array( 'kykpro_ejs_portal_page' => array( 'sport-account', 'Личный кабинет', '[enjoin_account]' ), 'kykpro_ejs_events_page' => array( 'regattas', 'Календарь соревнований', '[enjoin_events]' ) ) as $option => $spec ) {
            $page_id = absint( get_option( $option ) );
            if ( $page_id && 'page' === get_post_type( $page_id ) && 'trash' !== get_post_status( $page_id ) ) { continue; }
            $page = get_page_by_path( $spec[0] );
            if ( $page && false !== strpos( $page->post_content, $spec[2] ) ) { update_option( $option, $page->ID ); continue; }
            $id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_name' => $spec[0], 'post_title' => $spec[1], 'post_content' => $spec[2], 'comment_status' => 'closed' ), true );
            if ( ! is_wp_error( $id ) ) { update_option( $option, $id ); }
        }
    }

    public function create_pages() {
        if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'publish_pages' ) ) {
            wp_die( esc_html__( 'You cannot publish these pages.', 'kykpro-portal-for-enjoinsport' ), '', array( 'response' => 403 ) );
        }
        check_admin_referer( 'kykpro_create_pages' );
        self::install_pages();
        wp_safe_redirect( admin_url( 'admin.php?page=kykpro-ejs-docs#ejs-publish' ) );
        exit;
    }

    public static function url( $view = 'profile', $args = array() ) {
        $base = self::shortcode_page_url( 'kykpro_ejs_portal_page', array( 'enjoin_account', 'enjoin_login', 'enjoin_register' ), '/sport-account/' );
        return add_query_arg( array_merge( array( 'view' => $view ), $args ), $base );
    }

    public static function events_url( $args = array() ) {
        $base = self::shortcode_page_url( 'kykpro_ejs_events_page', array( 'enjoin_events', 'enjoin_competitions_calendar', 'enjoin_competitions' ), '/regattas/' );
        return add_query_arg( $args, $base );
    }

    private static function shortcode_page_url( $option, $tags, $fallback ) {
        $id = absint( get_option( $option ) );
        if ( $id && 'publish' === get_post_status( $id ) ) { return get_permalink( $id ); }
        $current = get_queried_object();
        if ( $current instanceof WP_Post ) {
            foreach ( $tags as $tag ) {
                if ( has_shortcode( $current->post_content, $tag ) ) { return get_permalink( $current ); }
            }
        }
        static $resolved = array();
        if ( ! isset( $resolved[ $option ] ) ) {
            $resolved[ $option ] = home_url( $fallback );
            foreach ( $tags as $tag ) {
                $pages = get_posts( array( 'post_type' => 'page', 'post_status' => 'publish', 's' => '[' . $tag, 'posts_per_page' => -1, 'orderby' => 'ID', 'order' => 'ASC' ) );
                foreach ( $pages as $page ) {
                    if ( has_shortcode( $page->post_content, $tag ) ) {
                        $resolved[ $option ] = get_permalink( $page );
                        break 2;
                    }
                }
            }
        }
        return $resolved[ $option ];
    }

    private function is_portal() {
        global $post;
        return $post && ( has_shortcode( $post->post_content, 'enjoin_reset_password' ) || has_shortcode( $post->post_content, 'enjoin_account' ) || has_shortcode( $post->post_content, 'enjoin_login' ) || has_shortcode( $post->post_content, 'enjoin_register' ) || has_shortcode( $post->post_content, 'enjoin_events' ) || has_shortcode( $post->post_content, 'enjoin_competitions_calendar' ) || has_shortcode( $post->post_content, 'enjoin_competitions' ) );
    }

    public function body_class( $classes ) {
        if ( $this->is_portal() ) { $classes[] = 'ejs-portal-page'; }
        return $classes;
    }

    public function assets() {
        if ( $this->is_portal() ) {
            wp_enqueue_style( 'kykpro-ejs-portal', KYKPRO_EJS_PLUGIN_URL . 'assets/portal.css', array(), filemtime( KYKPRO_EJS_PLUGIN_DIR . 'assets/portal.css' ) );
        }
    }

    public function menu( $items, $args ) {
        if ( isset( $args->theme_location ) && 'primary' === $args->theme_location && get_option( 'kykpro_ejs_portal_page' ) ) {
            $items .= '<li class="menu-item"><a href="' . esc_url( self::events_url() ) . '">Календарь соревнований</a></li>';
            $items .= '<li class="menu-item"><a href="' . esc_url( self::url() ) . '">' . ( is_user_logged_in() ? 'Личный кабинет' : 'Вход / Регистрация' ) . '</a></li>';
        }
        return $items;
    }

    public static function scope() {
        $s = KYKPRO_EJS_API::get_settings();
        return substr( hash( 'sha256', $s['api_url'] . '|' . $s['token'] ), 0, 20 );
    }

    public static function athlete_id( $uid = 0 ) {
        $uid = $uid ?: get_current_user_id();
        if ( ! $uid || get_user_meta( $uid, '_' . KYKPRO_EJS_IDENTITY_PREFIX . 'scope', true ) !== self::scope() ) { return 0; }
        return absint( get_user_meta( $uid, '_' . KYKPRO_EJS_IDENTITY_PREFIX . 'user_id', true ) );
    }

    private function organization_ids() {
        $ids = get_user_meta( get_current_user_id(), '_' . KYKPRO_EJS_IDENTITY_PREFIX . 'orgs_' . self::scope(), true );
        return is_array( $ids ) ? array_filter( array_map( 'absint', $ids ) ) : array();
    }

    private function organizer() {
        return current_user_can( 'manage_options' ) || count( $this->organization_ids() ) > 0;
    }

    public static function api( $method, $endpoint, $body = null, $query = array() ) {
        $r = KYKPRO_EJS_API::request( $method, $endpoint, $body, $query );
        if ( ! empty( $r['error'] ) ) {
            throw new RuntimeException( esc_html( $r['message'] ?: 'Сервис временно недоступен. Попробуйте позже.' ) );
        }
        if ( 'GET' !== $method ) { KYKPRO_EJS_API::flush_cache(); }
        return $r['data'];
    }

    public static function rows( $data ) { return KYKPRO_EJS_API::extract_rows( $data ); }

    private static function item( $data ) {
        $rows = self::rows( $data );
        return isset( $rows[0] ) && is_array( $rows[0] ) ? $rows[0] : array();
    }

    /** Complete bounded scans fail closed; never silently show a partial ownership list. */
    private function all_rows( $ep ) {
        if ( isset( $this->lists[ $ep ] ) ) { return $this->lists[ $ep ]; }
        $out = array();
        for ( $page = 1; $page <= 100; $page++ ) {
            $data = self::api( 'GET', $ep, null, array( 'page' => $page, 'count' => 100 ) );
            $rows = self::rows( $data );
            $out = array_merge( $out, $rows );
            if ( isset( $data['pageCount'] ) ? $page >= (int) $data['pageCount'] : count( $rows ) < 100 ) { $this->lists[ $ep ] = $out; return $out; }
        }
        throw new RuntimeException( 'Слишком большой список. Обратитесь к администратору для настройки постраничной выборки.' );
    }

    private function lock( $key ) {
        $key = 'ejsportal_lock_' . md5( $key );
        $old = get_option( $key );
        if ( $old && (int) $old < time() - 120 ) { delete_option( $key ); }
        if ( ! add_option( $key, time(), '', false ) ) { throw new RuntimeException( 'Операция уже выполняется. Подождите и обновите страницу.' ); }
        $this->locks[] = $key;
    }

    private function unlock() {
        foreach ( $this->locks as $key ) { delete_option( $key ); }
        $this->locks = array();
    }

    private function rate_limit( $kind, $limit = 10 ) {
        $ip = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '' ) );
        $key = 'ejsportal_rate_' . hash_hmac( 'sha256', $kind . '|' . $ip, wp_salt( 'nonce' ) );
        $n = (int) get_transient( $key );
        if ( $n >= $limit ) { throw new RuntimeException( 'Слишком много попыток. Повторите через 15 минут.' ); }
        set_transient( $key, $n + 1, 15 * MINUTE_IN_SECONDS );
    }

    private function field( $key, $default = '' ) {
        return isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : $default;
    }

    private static function email_verification_required() {
        return (bool) get_option( 'kykpro_ejs_portal_require_email_verification', true );
    }

    public function verified_login( $user, $login, $password ) {
        if ( self::email_verification_required() && $user instanceof WP_User && get_user_meta( $user->ID, '_' . KYKPRO_EJS_IDENTITY_PREFIX . 'pending_email', true ) ) {
            return new WP_Error( 'kykpro_ejs_verify', 'Подтвердите email по ссылке из письма. Новое письмо можно запросить в разделе «Подтверждение email».' );
        }
        return $user;
    }

    private function send_verification( $uid ) {
        $user = get_userdata( $uid );
        $token = bin2hex( random_bytes( 32 ) );
        update_user_meta( $uid, '_' . KYKPRO_EJS_IDENTITY_PREFIX . 'verify_hash', hash( 'sha256', $token ) );
        update_user_meta( $uid, '_' . KYKPRO_EJS_IDENTITY_PREFIX . 'verify_until', time() + DAY_IN_SECONDS );
        $url = self::url( 'verify', array( 'account' => $uid, 'key' => $token ) );
        if ( ! wp_mail( $user->user_email, 'Подтверждение email — ' . wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ), "Подтвердите адрес электронной почты для личного кабинета:\n\n" . $url . "\n\nСсылка действует 24 часа. Если вы не регистрировались, проигнорируйте письмо." ) ) {
            throw new RuntimeException( 'Учётная запись создана, но письмо не отправлено. Обратитесь к администратору или повторите отправку в разделе «Подтверждение email».' );
        }
    }

    public function handle() {
        if ( ! $this->is_portal() ) { return; }
        if ( ! defined( 'DONOTCACHEPAGE' ) ) { define( 'DONOTCACHEPAGE', true ); }
        nocache_headers();
        if ( is_singular( 'page' ) && has_shortcode( (string) get_post_field( 'post_content', get_queried_object_id() ), 'enjoin_reset_password' ) ) {
            // The email link can contain a recovery credential. Omit the site's Metrica counter here.
            foreach ( array( 'wp_head', 'wp_footer' ) as $hook ) {
                remove_action( $hook, array( 'YMC', 'tracker_template' ), 9999 );
                remove_action( $hook, array( 'YMC', 'old_tracker_template' ), 9999 );
            }
            header( 'Referrer-Policy: strict-origin' );
            header( 'X-Robots-Tag: noindex' );
            return; // Link validation and password changes belong to the partner widget.
        }
        header( 'Referrer-Policy: same-origin' );
        $cookie = isset( $_COOKIE['ejsportal_csrf'] ) && is_string( $_COOKIE['ejsportal_csrf'] ) ? sanitize_text_field( wp_unslash( $_COOKIE['ejsportal_csrf'] ) ) : '';
        if ( preg_match( '/^[a-f0-9]{64}$/D', $cookie ) ) {
            $this->csrf_token = $cookie;
        } else {
            $this->csrf_token = bin2hex( random_bytes( 32 ) );
            setcookie( 'ejsportal_csrf', $this->csrf_token, array( 'expires' => 0, 'path' => '/', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax' ) );
        }
        try {
            if ( isset( $_GET['view'], $_GET['key'], $_GET['account'] ) && 'verify' === $_GET['view'] ) {
                $uid = absint( $_GET['account'] );
                $key = is_string( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : '';
                $hash = get_user_meta( $uid, '_' . KYKPRO_EJS_IDENTITY_PREFIX . 'verify_hash', true );
                if ( ! $hash || ! hash_equals( $hash, hash( 'sha256', $key ) ) || time() > (int) get_user_meta( $uid, '_' . KYKPRO_EJS_IDENTITY_PREFIX . 'verify_until', true ) ) {
                    throw new RuntimeException( 'Ссылка недействительна или истекла. Запросите новое письмо.' );
                }
                update_user_meta( $uid, '_' . KYKPRO_EJS_IDENTITY_PREFIX . 'verified_email', get_userdata( $uid )->user_email );
                delete_user_meta( $uid, '_' . KYKPRO_EJS_IDENTITY_PREFIX . 'pending_email' );
                delete_user_meta( $uid, '_' . KYKPRO_EJS_IDENTITY_PREFIX . 'link_verification' );
                delete_user_meta( $uid, '_' . KYKPRO_EJS_IDENTITY_PREFIX . 'verify_hash' );
                wp_safe_redirect( self::url( 'login', array( 'done' => 'verified' ) ) ); exit;
            }
            if ( 'POST' !== sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) || empty( $_POST['kykpro_ejs_op'] ) ) { return; }
            $op = $this->field( 'kykpro_ejs_op' );
            if ( ! wp_verify_nonce( $this->field( '_kykpro_ejs_nonce' ), 'ejsportal_' . $op ) || ! hash_equals( hash_hmac( 'sha256', $this->csrf_token, wp_salt( 'nonce' ) ), $this->field( '_kykpro_ejs_csrf' ) ) ) {
                throw new RuntimeException( 'Форма устарела. Обновите страницу и попробуйте снова.' );
            }
            if ( in_array( $op, array( 'login', 'register' ), true ) ) {
                throw new RuntimeException( 'Для входа и регистрации используйте форму личного кабинета.' );
            }
            if ( 'resend' === $op ) {
                if ( ! self::email_verification_required() ) { $this->notice = 'Подтверждение email временно отключено. Вы можете войти в кабинет.'; $this->success = true; return; }
                $this->rate_limit( 'resend', 3 );
                $user = get_user_by( 'email', sanitize_email( $this->field( 'email' ) ) );
                if ( $user && ( get_user_meta( $user->ID, '_' . KYKPRO_EJS_IDENTITY_PREFIX . 'pending_email', true ) || get_user_meta( $user->ID, '_' . KYKPRO_EJS_IDENTITY_PREFIX . 'link_verification', true ) ) ) { $this->send_verification( $user->ID ); }
                $this->notice = 'Если адрес ожидает подтверждения, письмо отправлено.'; $this->success = true; return;
            }
            if ( ! is_user_logged_in() ) { throw new RuntimeException( 'Войдите в личный кабинет.' ); }
            if ( 'logout' === $op ) { wp_logout(); wp_safe_redirect( self::url( 'login' ) ); exit; }
            $this->rate_limit( 'write:' . get_current_user_id(), 60 );
            $this->lock( 'write:' . get_current_user_id() );
            if ( 'profile' === $op ) {
                $this->save_profile();
            } elseif ( 'apply' === $op || 'cancel' === $op ) {
                $this->application_action( $op );
            } elseif ( 'inventory' === $op || 'document' === $op ) {
                $this->resource_action( $op );
            } elseif ( 'event' === $op || 'application_status' === $op ) {
                $this->organizer_action( $op );
            } else { throw new RuntimeException( 'Неизвестное действие.' ); }
            $this->unlock();
            $view = $this->field( 'return_view', 'profile' );
            wp_safe_redirect( self::url( $view, array( 'done' => 'saved' ) ) ); exit;
        } catch ( Throwable $e ) {
            $this->unlock(); $this->notice = $e->getMessage();
        }
    }

    private function profile_fields() {
        return array( 'lnameRU' => 'Фамилия', 'fnameRU' => 'Имя', 'mnameRU' => 'Отчество', 'bday' => 'Дата рождения', 'phone' => 'Телефон', 'fnameENG' => 'Имя латиницей', 'lnameENG' => 'Фамилия латиницей', 'mnameENG' => 'Отчество латиницей', 'passportSeries' => 'Серия паспорта', 'passportID' => 'Номер паспорта', 'passportIssued' => 'Дата выдачи паспорта', 'departCode' => 'Код подразделения', 'whoIssued' => 'Кем выдан', 'oms' => 'Полис ОМС', 'snils' => 'СНИЛС', 'pfdo' => 'ПФДО', 'citizenship' => 'Гражданство', 'federalDist' => 'Федеральный округ', 'subject' => 'Регион', 'city' => 'Город', 'regAddress' => 'Адрес регистрации', 'resAddress' => 'Адрес проживания', 'familyStatus' => 'Семейное положение', 'lnameParent' => 'Имя родителя', 'fnameParent' => 'Фамилия родителя', 'mnameParent' => 'Отчество родителя', 'parentBday' => 'Дата рождения родителя' );
    }

    private function valid_date( $value ) {
        $d = DateTime::createFromFormat( '!Y-m-d', $value );
        return $d && $d->format( 'Y-m-d' ) === $value;
    }

    private function profile_input( $email ) {
        $data = array( 'email' => $email );
        foreach ( $this->profile_fields() as $key => $label ) {
            $data[ $key ] = $this->field( $key );
            if ( in_array( $key, array( 'lnameRU', 'fnameRU', 'mnameRU', 'bday', 'phone' ), true ) && '' === $data[ $key ] ) { throw new RuntimeException( 'Заполните поле «' . esc_html( $label ) . '».' ); }
            if ( strlen( $data[ $key ] ) > 1000 ) { throw new RuntimeException( 'Слишком длинное значение поля «' . esc_html( $label ) . '».' ); }
            if ( in_array( $key, array( 'bday', 'passportIssued', 'parentBday' ), true ) && $data[ $key ] && ( ! $this->valid_date( $data[ $key ] ) || $data[ $key ] > gmdate( 'Y-m-d' ) ) ) { throw new RuntimeException( 'Проверьте дату в поле «' . esc_html( $label ) . '».' ); }
        }
        if ( ! preg_match( '/^[+0-9()\s-]{7,20}$/', $data['phone'] ) ) { throw new RuntimeException( 'Проверьте номер телефона.' ); }
        foreach ( array( 'passportIssued', 'parentBday' ) as $key ) { if ( '' === $data[ $key ] ) { $data[ $key ] = null; } }
        return $data;
    }

    private function profile() {
        $id = self::athlete_id();
        if ( ! $id ) { $p = get_user_meta( get_current_user_id(), '_' . KYKPRO_EJS_IDENTITY_PREFIX . 'draft', true ); return is_array( $p ) ? $p : array(); }
        $p = self::item( self::api( 'GET', 'user/' . $id . '/' ) );
        if ( empty( $p['userID'] ) || (int) $p['userID'] !== $id ) { throw new RuntimeException( 'API не подтвердило профиль спортсмена. Обратитесь к администратору.' ); }
        return $p;
    }

    private function save_profile( $registration_uid = 0, $registration = false ) {
        $u = $registration_uid ? get_userdata( $registration_uid ) : wp_get_current_user();
        $data = $this->profile_input( $u->user_email );
        $id = $registration ? 0 : self::athlete_id();
        if ( ! $id ) {
            // An email match alone is never proof of ownership.
            $verified = get_user_meta( $u->ID, '_' . KYKPRO_EJS_IDENTITY_PREFIX . 'verified_email', true ) === $u->user_email;
            if ( ! $registration && ! $verified && self::email_verification_required() ) {
                update_user_meta( $u->ID, '_' . KYKPRO_EJS_IDENTITY_PREFIX . 'link_verification', 1 );
                update_user_meta( $u->ID, '_' . KYKPRO_EJS_IDENTITY_PREFIX . 'draft', $data );
                $this->send_verification( $u->ID );
                throw new RuntimeException( 'Для привязки профиля подтвердите email по отправленной ссылке, затем сохраните профиль ещё раз.' );
            }
            $this->lock( 'api-profile:' . self::scope() . ':' . strtolower( $u->user_email ) );
            $matches = self::rows( self::api( 'GET', 'user/', null, array( 'email' => $u->user_email, 'type' => 1, 'page' => 1, 'count' => 100 ) ) );
            $matches = array_values( array_filter( $matches, function( $r ) use ( $u ) { return isset( $r['email'] ) && 0 === strcasecmp( $r['email'], $u->user_email ); } ) );
            if ( count( $matches ) > 1 ) { throw new RuntimeException( 'Для этого email найдено несколько профилей. Требуется проверка администратором.' ); }
            if ( $matches ) {
                $created_id = absint( get_user_meta( $u->ID, '_' . KYKPRO_EJS_IDENTITY_PREFIX . 'created_user_' . self::scope(), true ) );
                if ( ! $verified && ( ! $created_id || $created_id !== absint( $matches[0]['userID'] ) ) ) { throw new RuntimeException( 'Профиль с этим email уже существует. Для его привязки обратитесь к администратору.' ); }
                $id = absint( $matches[0]['userID'] );
                // Link first without overwriting existing remote profile with registration defaults.
            } else {
                // Provider's userID=0 currently produces duplicate 1s. Supply our own stable ID.
                $pending_id = absint( get_user_meta( $u->ID, '_' . KYKPRO_EJS_IDENTITY_PREFIX . 'pending_user_' . self::scope(), true ) );
                if ( ! $pending_id ) { $pending_id = random_int( 100000000, 2000000000 ); update_user_meta( $u->ID, '_' . KYKPRO_EJS_IDENTITY_PREFIX . 'pending_user_' . self::scope(), $pending_id ); }
                $r = self::api( 'POST', 'user/', array_merge( $data, array( 'userID' => $pending_id ) ) );
                $id = absint( $r['userID'] ?? 0 );
                if ( ! $id ) { throw new RuntimeException( 'API не вернуло ID созданного спортсмена. Повторите сохранение: сначала будет выполнен поиск по email.' ); }
                if ( $id !== $pending_id ) { throw new RuntimeException( 'API вернуло неожиданный ID спортсмена. Требуется проверка администратором.' ); }
                update_user_meta( $u->ID, '_' . KYKPRO_EJS_IDENTITY_PREFIX . 'created_user_' . self::scope(), $id );
            }
            $confirmed = self::item( self::api( 'GET', 'user/' . $id . '/' ) );
            if ( empty( $confirmed['email'] ) || 0 !== strcasecmp( $confirmed['email'], $u->user_email ) || (int) ( $confirmed['userID'] ?? 0 ) !== $id ) { throw new RuntimeException( 'Сервис не подтвердил созданный профиль. Привязка не выполнена; обратитесь к администратору.' ); }
            $linked = get_users( array( 'meta_key' => '_' . KYKPRO_EJS_IDENTITY_PREFIX . 'user_id', 'meta_value' => $id, 'fields' => 'ID' ) );
            foreach ( $linked as $other ) {
                if ( (int) $other !== $u->ID && get_user_meta( $other, '_' . KYKPRO_EJS_IDENTITY_PREFIX . 'scope', true ) === self::scope() ) { throw new RuntimeException( 'Профиль уже привязан к другой учётной записи. Обратитесь к администратору.' ); }
            }
            update_user_meta( $u->ID, '_' . KYKPRO_EJS_IDENTITY_PREFIX . 'user_id', $id );
            update_user_meta( $u->ID, '_' . KYKPRO_EJS_IDENTITY_PREFIX . 'scope', self::scope() );
            delete_user_meta( $u->ID, '_' . KYKPRO_EJS_IDENTITY_PREFIX . 'draft' );
        } else {
            self::api( 'PUT', 'user/' . $id . '/', $data );
        }
    }

    private function require_athlete() {
        $id = self::athlete_id();
        if ( ! $id ) { throw new RuntimeException( 'Сначала заполните и сохраните профиль спортсмена.' ); }
        return $id;
    }

    private function event( $id ) {
        if ( ! ctype_digit( (string) $id ) || ! $id ) { throw new RuntimeException( 'Некорректный номер соревнования.' ); }
        // The current provider detail route returns HTTP 500. Its list has the same event fields.
        foreach ( $this->all_rows( 'competitions/' ) as $event ) {
            if ( (string) ( $event['competitionID'] ?? '' ) === (string) $id ) { return $event; }
        }
        throw new RuntimeException( 'Соревнование не найдено.' );
    }

    private function own_event( $id ) {
        $event = $this->event( $id );
        if ( ! current_user_can( 'manage_options' ) && ! in_array( (int) ( $event['organization'] ?? 0 ), $this->organization_ids(), true ) ) { throw new RuntimeException( 'Нет доступа к этому соревнованию.' ); }
        return $event;
    }

    private function own_applications() {
        $id = $this->require_athlete();
        return array_values( array_filter( $this->all_rows( 'competitions/application/' ), function( $r ) use ( $id ) {
            // `user` is the provider's private PK, NOT public userID. Never compare those numbers.
            $owner = get_option( 'ejsportal_owner_' . self::scope() . '_' . ( $r['applicationID'] ?? '' ), array() );
            return isset( $r['userID'] ) ? (string) $r['userID'] === (string) $id : ( isset( $owner['wp_user'], $owner['userID'] ) && (int) $owner['wp_user'] === get_current_user_id() && (int) $owner['userID'] === $id );
        } ) );
    }

    private function application_action( $op ) {
        $uid = $this->require_athlete();
        $apps = $this->own_applications();
        if ( 'cancel' === $op ) {
            foreach ( $apps as $app ) {
                if ( (string) $app['applicationID'] === $this->field( 'applicationID' ) ) {
                    if ( 'inProcces' !== $app['status'] ) { throw new RuntimeException( 'Эту заявку может изменить только организатор.' ); }
                    self::api( 'PUT', 'competitions/application/' . rawurlencode( $app['applicationID'] ) . '/', array( 'status' => 'cancelled', 'type' => $app['type'] ) ); return;
                }
            }
            throw new RuntimeException( 'Заявка не найдена в вашем кабинете.' );
        }
        $event = $this->event( $this->field( 'competitionID' ) );
        $extra = $this->event_meta( $event['competitionID'] );
        if ( empty( $extra['open'] ) || ( ! empty( $extra['deadline'] ) && $extra['deadline'] < current_time( 'Y-m-d' ) ) ) { throw new RuntimeException( 'Приём заявок закрыт.' ); }
        foreach ( $apps as $app ) {
            if ( (string) ( $app['competitionID'] ?? $app['competitions'] ?? '' ) === (string) $event['competitionID'] && 'cancelled' !== $app['status'] ) { throw new RuntimeException( 'У вас уже есть действующая заявка на это соревнование.' ); }
        }
        $type = $this->field( 'type', 'single' );
        if ( ! in_array( $type, array( 'single', 'group' ), true ) ) { throw new RuntimeException( 'Неизвестный тип заявки.' ); }
        $extra_data = array( 'boat' => $this->field( 'boat' ), 'crew' => sanitize_textarea_field( wp_unslash( $_POST['crew'] ?? '' ) ), 'class' => $this->field( 'class' ) );
        if ( 'group' === $type && ( ! $extra_data['boat'] || ! $extra_data['crew'] ) ) { throw new RuntimeException( 'Для заявки экипажа укажите яхту и состав экипажа.' ); }
        // Persist the id BEFORE sending; a timeout can be retried with the same id.
        $pending_key = '_' . KYKPRO_EJS_IDENTITY_PREFIX . 'pending_app_' . self::scope() . '_' . $event['competitionID'];
        $app_id = get_user_meta( get_current_user_id(), $pending_key, true );
        if ( ! $app_id ) { $app_id = random_int( 100000000, 2000000000 ); update_user_meta( get_current_user_id(), $pending_key, $app_id ); }
        update_option( 'ejsportal_app_' . self::scope() . '_' . $app_id, $extra_data, false );
        self::api( 'POST', 'competitions/application/', array( 'applicationID' => $app_id, 'competitionID' => $event['competitionID'], 'userID' => $uid, 'status' => 'inProcces', 'type' => $type ) );
        update_option( 'ejsportal_owner_' . self::scope() . '_' . $app_id, array( 'wp_user' => get_current_user_id(), 'userID' => $uid ), false );
        delete_user_meta( get_current_user_id(), $pending_key );
    }

    private function resource_fields( $kind ) {
        return 'document' === $kind ? array( 'title' => 'Название документа', 'issue' => 'Дата выдачи', 'whoIssue' => 'Кем выдан' ) : array( 'title' => 'Название яхты', 'itemClass' => 'Класс', 'itemType' => 'Тип', 'number' => 'Номер на парусе', 'owner' => 'Собственник', 'nationalCode' => 'Национальный код', 'length' => 'Длина', 'width' => 'Ширина', 'height' => 'Высота', 'weight' => 'Вес', 'release' => 'Год выпуска', 'serialNumber' => 'Серийный номер' );
    }

    private function resource_rows( $kind, $uid ) {
        // documents/{userID}/ raises 500 for zero/multiple rows in the current service.
        $rows = $this->all_rows( 'document' === $kind ? 'documents/' : 'inventory/' );
        return array_values( array_filter( $rows, function( $r ) use ( $uid ) { return (string) ( $r['userID'] ?? $r['user'] ?? '' ) === (string) $uid; } ) );
    }

    private function resource_action( $kind ) {
        $uid = $this->require_athlete();
        $ep = 'document' === $kind ? 'documents/' : 'inventory/';
        $id = absint( $this->field( 'id' ) );
        if ( $id ) {
            $owned = $this->resource_rows( $kind, $uid );
            if ( ! in_array( $id, array_map( 'intval', array_column( $owned, 'id' ) ), true ) ) { throw new RuntimeException( 'Нет доступа к записи.' ); }
        }
        $data = array();
        $required = 'document' === $kind ? array( 'title', 'issue', 'whoIssue' ) : array( 'title', 'itemClass', 'itemType', 'number', 'owner' );
        foreach ( $this->resource_fields( $kind ) as $key => $label ) {
            $data[ $key ] = $this->field( $key );
            if ( in_array( $key, $required, true ) && ! $data[ $key ] ) { throw new RuntimeException( 'Заполните поле «' . esc_html( $label ) . '».' ); }
        }
        if ( 'document' === $kind && ! $this->valid_date( $data['issue'] ) ) { throw new RuntimeException( 'Некорректная дата выдачи.' ); }
        self::api( $id ? 'PUT' : 'POST', $id ? $ep . $id . '/' : $ep, $data, $id ? array() : array( 'userID' => $uid ) );
    }

    private function event_meta( $id ) {
        $m = get_option( 'ejsportal_event_' . self::scope() . '_' . $id, array() );
        return array_merge( array( 'open' => 1 ), is_array( $m ) ? $m : array() );
    }

    private function event_fields() {
        return array( 'date_start' => 'Дата начала', 'date_end' => 'Дата окончания', 'deadline' => 'Приём заявок до', 'location' => 'Место проведения', 'water' => 'Акватория', 'classes' => 'Классы яхт', 'category' => 'Категория соревнования', 'region' => 'Регион', 'ekp' => 'Номер ЕКП', 'contact_email' => 'Контактный email', 'contact_phone' => 'Контактный телефон', 'website' => 'Сайт соревнования', 'rules_url' => 'Ссылка на положение', 'results_url' => 'Ссылка на результаты', 'description' => 'Описание' );
    }

    private function organizer_action( $op ) {
        if ( ! $this->organizer() ) { throw new RuntimeException( 'Нет прав организатора.' ); }
        if ( 'application_status' === $op ) {
            $app_id = $this->field( 'applicationID' );
            $app = self::item( self::api( 'GET', 'competitions/application/' . rawurlencode( $app_id ) . '/' ) );
            $event = $this->own_event( $this->field( 'competitionID' ) );
            if ( (string) ( $app['competitionID'] ?? $app['competitions'] ?? '' ) !== (string) $event['competitionID'] ) { throw new RuntimeException( 'Заявка не относится к этому соревнованию.' ); }
            $status = $this->field( 'status' );
            if ( ! isset( $this->statuses()[ $status ] ) ) { throw new RuntimeException( 'Неизвестный статус.' ); }
            self::api( 'PUT', 'competitions/application/' . rawurlencode( $app_id ) . '/', array( 'status' => $status, 'type' => $app['type'] ) ); return;
        }
        $id = absint( $this->field( 'competitionID' ) );
        $title = $this->field( 'title' );
        if ( ! $title ) { throw new RuntimeException( 'Укажите название соревнования.' ); }
        $meta = array( 'open' => $this->field( 'open' ) ? 1 : 0 );
        foreach ( $this->event_fields() as $key => $label ) {
            $value = $this->field( $key );
            if ( in_array( $key, array( 'date_start', 'date_end', 'deadline' ), true ) && $value && ! $this->valid_date( $value ) ) { throw new RuntimeException( 'Проверьте дату «' . esc_html( $label ) . '».' ); }
            if ( in_array( $key, array( 'website', 'rules_url', 'results_url' ), true ) && $value ) {
                if ( ! wp_http_validate_url( $value ) ) { throw new RuntimeException( 'Укажите полный адрес https:// в поле «' . esc_html( $label ) . '».' ); }
                $value = esc_url_raw( $value );
            }
            $meta[ $key ] = $value;
        }
        if ( $meta['date_start'] && $meta['date_end'] && $meta['date_start'] > $meta['date_end'] ) { throw new RuntimeException( 'Дата окончания раньше даты начала.' ); }
        if ( $id ) {
            $this->own_event( $id ); self::api( 'PUT', 'competitions/' . $id . '/', array( 'title' => $title ) );
        } else {
            $org = absint( $this->field( 'organization' ) );
            $orgs = $this->available_orgs();
            if ( ! in_array( $org, array_map( 'intval', array_column( $orgs, 'id' ) ), true ) ) { throw new RuntimeException( 'Нет доступа к организации.' ); }
            $id = random_int( 100000000, 2000000000 );
            self::api( 'POST', 'competitions/', array( 'competitionID' => $id, 'title' => $title, 'organization' => $org ) );
        }
        update_option( 'ejsportal_event_' . self::scope() . '_' . $id, $meta, false );
    }

    private function available_orgs() {
        $rows = $this->all_rows( 'conducting-organization/' );
        if ( current_user_can( 'manage_options' ) ) { return $rows; }
        return array_values( array_filter( $rows, function( $r ) { return in_array( (int) $r['id'], $this->organization_ids(), true ); } ) );
    }

    private function statuses() { return array( 'inProcces' => 'На рассмотрении', 'cancelled' => 'Отменена', 'completed' => 'Завершена', 'free' => 'Без взноса' ); }

    private function form_start( $op, $view = 'profile' ) {
        echo '<form method="post" action="' . esc_url( self::url( $view ) ) . '" class="ejs-form">';
        echo '<input type="hidden" name="kykpro_ejs_op" value="' . esc_attr( $op ) . '"><input type="hidden" name="return_view" value="' . esc_attr( $view ) . '">';
        wp_nonce_field( 'ejsportal_' . $op, '_kykpro_ejs_nonce', false );
        echo '<input type="hidden" name="_kykpro_ejs_csrf" value="' . esc_attr( hash_hmac( 'sha256', $this->csrf_token, wp_salt( 'nonce' ) ) ) . '">';
    }

    private function input( $name, $label, $value = '', $type = 'text', $required = false ) {
        echo '<label class="ejs-field"><span>' . esc_html( $label ) . ( $required ? ' <span aria-hidden="true">*</span>' : '' ) . '</span>';
        echo '<input name="' . esc_attr( $name ) . '" type="' . esc_attr( $type ) . '" value="' . esc_attr( $value ) . '"' . ( $required ? ' required' : '' ) . ( 'password' === $type ? ' minlength="12" maxlength="255" autocomplete="new-password"' : ' maxlength="1000"' ) . '></label>';
    }

    private function button( $text ) { echo '<button class="ejs-button" type="submit">' . esc_html( $text ) . '</button>'; }

    private function notice() {
        $messages = array( 'registered' => 'Учётная запись создана. Подтвердите email по ссылке из письма, затем войдите.', 'verified' => 'Email подтверждён. Войдите в кабинет и сохраните профиль.', 'saved' => 'Изменения сохранены.' );
        if ( ! self::email_verification_required() ) { $messages['registered'] = 'Учётная запись создана. Теперь войдите с указанными email и паролем. Подтверждение email не требуется.'; }
        $done = isset( $_GET['done'] ) && is_string( $_GET['done'] ) ? sanitize_key( wp_unslash( $_GET['done'] ) ) : '';
        if ( ! $this->notice && isset( $messages[ $done ] ) ) { $this->notice = $messages[ $done ]; $this->success = true; }
        if ( $this->notice ) { echo '<div role="status" class="ejs-notice ' . ( $this->success ? 'is-success' : 'is-error' ) . '">' . esc_html( $this->notice ) . '</div>'; }
    }

    public function reset_password_shortcode() {
        $key = get_option( 'kykpro_ejs_sdk_public_key', '' );
        if ( ! $key ) {
            return '<div class="ejs-portal"><p class="ejs-notice">Восстановление пароля временно недоступно. Обратитесь к администратору сайта.</p></div>';
        }
        return $this->sdk_auth_view( $key, 'reset-password' );
    }

    public function registration_shortcode() { return $this->account( array( 'view' => 'register' ) ); }

    private function enqueue_widgets( $key, $tag = '' ) {
        $config = array( 'publicKey' => $key );
        if ( $tag ) {
            $config['monitor'] = array(
                'url' => admin_url( 'admin-ajax.php' ),
                'nonce' => wp_create_nonce( 'kykpro_ejs_sdk_load_log' ),
                'view' => 'enj-password-reset' === $tag ? 'reset' : substr( $tag, 4 ),
            );
        }
        if ( 'enj-login' === $tag ) {
            $config['profileUrl'] = self::url( 'user' );
        }
        wp_enqueue_script( 'kykpro-portal-widgets', KYKPRO_EJS_PLUGIN_URL . 'assets/portal-widgets.js', array(), KYKPRO_EJS_VERSION, true );
        wp_add_inline_script( 'kykpro-portal-widgets', 'window.kykproPortal=Object.assign(window.kykproPortal||{},' . wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ');', 'before' );
        wp_enqueue_script( 'kykpro-ejs-sdk', 'https://cdn.enjoinsport.ru/sdk/v1/loader.js', array( 'kykpro-portal-widgets' ), '1', true );
    }

    private function sdk_auth_view( $key, $view ) {
        $tags = array(
            'login' => 'enj-login', 'register' => 'enj-register', 'user' => 'enj-user',
            'reset' => 'enj-password-reset', 'reset-password' => 'enj-reset-password',
        );
        $active = isset( $tags[ $view ] ) ? $view : 'login';
        $tag = $tags[ $active ];
        $this->enqueue_widgets( $key, $tag );
        $footer = '<nav class="ejs-auth-links" aria-label="Навигация по личному кабинету">';
        if ( 'login' === $active ) {
            $footer .= '<a class="ejs-auth-recover" href="' . esc_url( self::url( 'reset' ) ) . '">Забыли пароль?</a>';
            $footer .= '<p class="ejs-auth-signup">Нет аккаунта? <a href="' . esc_url( self::url( 'register' ) ) . '">Зарегистрироваться</a></p>';
            $footer .= '<a data-ejs-profile-link hidden style="display:none" href="' . esc_url( self::url( 'user' ) ) . '">Мой профиль</a>';
        } elseif ( 'register' === $active ) {
            $footer .= '<p class="ejs-auth-signup">Уже есть аккаунт? <a href="' . esc_url( self::url( 'login' ) ) . '">Войти</a></p>';
        } elseif ( 'reset-password' === $active ) {
            $footer .= '<a class="ejs-auth-recover" href="' . esc_url( self::url( 'reset' ) ) . '">Запросить новую ссылку</a>';
            $footer .= '<a href="' . esc_url( self::url( 'login' ) ) . '">Вернуться ко входу</a>';
        } elseif ( 'reset' === $active ) {
            $footer .= '<a class="ejs-auth-recover" href="' . esc_url( self::url( 'login' ) ) . '">Вернуться ко входу</a>';
        } else {
            $footer .= '<a class="ejs-auth-recover" href="' . esc_url( self::url( 'login' ) ) . '">К форме входа</a>';
        }
        $footer .= '</nav>';
        return '<div class="ejs-portal"><div class="ejs-auth-shell ejs-auth-shell--' . esc_attr( $active ) . '"><div class="ejs-auth-content" data-ejs-loading="true"><div id="ejs-sdk-status" class="ejs-loading-card" role="status" aria-live="polite"><span class="ejs-loading-card__spinner" data-ejs-loading-spinner aria-hidden="true"></span><span class="ejs-loading-card__copy"><span class="ejs-loading-card__title" data-ejs-loading-title>Загружаем данные…</span><span class="ejs-loading-card__detail" data-ejs-loading-detail>Пожалуйста, подождите.</span></span><button class="ejs-loading-card__retry" type="button" data-ejs-loading-retry hidden>Повторить</button></div><' . $tag . '></' . $tag . '><noscript>Для работы формы включите JavaScript в браузере.</noscript>' . $footer . '</div></div></div>';

    }

    public function account( $atts = array() ) {
        $view = isset( $_GET['view'] ) && is_string( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : ( $atts['view'] ?? 'profile' );
        $sdk_key = get_option( 'kykpro_ejs_sdk_public_key', '' );
        if ( ! $sdk_key && ( ! is_user_logged_in() || in_array( $view, array( 'register', 'login', 'reset', 'user' ), true ) ) ) {
            return '<div class="ejs-portal"><div class="ejs-notice">Вход и регистрация временно недоступны. Обратитесь к администратору сайта.</div></div>';
        }
        if ( $sdk_key && ( 'register' === $view || 'login' === $view || 'reset' === $view || 'user' === $view || ! is_user_logged_in() ) ) { return $this->sdk_auth_view( $sdk_key, $view ); }
        ob_start(); echo '<div class="ejs-portal">'; $this->notice();
        try {
            echo '<div class="ejs-shell"><nav class="ejs-side" aria-label="Личный кабинет"><div class="ejs-side-title">МОЙ КАБИНЕТ</div>';
            $nav = array( 'profile' => 'Профиль спортсмена', 'applications' => 'Мои заявки', 'inventory' => 'Мои яхты', 'documents' => 'Мои документы' );
            if ( $this->organizer() ) { $nav['organization'] = 'Проводящая организация'; }
            foreach ( $nav as $key => $label ) { echo '<a ' . ( $view === $key ? 'aria-current="page" ' : '' ) . 'href="' . esc_url( self::url( $key ) ) . '">' . esc_html( $label ) . '</a>'; }
            echo '<a href="' . esc_url( self::events_url() ) . '">Календарь регат ↗</a>';
            $this->form_start( 'logout' ); $this->button( 'Выйти' ); echo '</form></nav><section class="ejs-main">';
            if ( 'applications' === $view ) { $this->applications_view(); }
            elseif ( 'inventory' === $view || 'documents' === $view ) { $this->resources_view( 'documents' === $view ? 'document' : 'inventory' ); }
            elseif ( 'organization' === $view ) { $this->organization_view(); }
            else { $this->profile_view(); }
            echo '</section></div>';
        } catch ( Throwable $e ) { echo '<div role="alert" class="ejs-notice is-error">' . esc_html( $e->getMessage() ) . '</div>'; if ( is_user_logged_in() ) { echo '</section></div>'; } }
        echo '</div>'; return ob_get_clean();
    }

    private function profile_view() {
        $profile = $this->profile(); $id = self::athlete_id();
        echo '<p class="ejs-eyebrow">' . ( $id ? 'ID СПОРТСМЕНА ' . esc_html( $id ) : 'НАЧАЛО РАБОТЫ' ) . '</p><h2>Профиль спортсмена</h2>';
        echo '<p class="ejs-muted">' . esc_html( wp_get_current_user()->user_email ) . '</p>';
        if ( ! $id ) { echo '<p class="ejs-notice">Заполните профиль и сохраните его. Если профиль с вашим подтверждённым email уже существует, он будет привязан к кабинету.</p>'; }
        $this->form_start( 'profile' ); echo '<div class="ejs-grid">';
        $i = 0;
        foreach ( $this->profile_fields() as $key => $label ) {
            if ( 5 === $i++ ) { echo '</div><details class="ejs-details"><summary>Дополнительные данные и документы</summary><div class="ejs-grid">'; }
            $type = in_array( $key, array( 'bday', 'passportIssued', 'parentBday' ), true ) ? 'date' : ( 'phone' === $key ? 'tel' : 'text' );
            $this->input( $key, $label, $this->field( $key, $profile[ $key ] ?? '' ), $type, in_array( $key, array( 'lnameRU', 'fnameRU', 'mnameRU', 'bday', 'phone' ), true ) );
        }
        echo '</div></details>'; $this->button( $id ? 'Сохранить профиль' : 'Подключить профиль' ); echo '</form>';
    }

    private function applications_view() {
        echo '<h2>Мои заявки</h2><p><a href="' . esc_url( self::events_url() ) . '">Выбрать соревнование →</a></p>';
        $apps = $this->own_applications();
        if ( ! $apps ) { echo '<div class="ejs-empty">Заявок пока нет. Выберите регату в календаре и подайте первую заявку.</div>'; return; }
        $events = $this->all_rows( 'competitions/' );
        foreach ( $apps as $app ) {
            $title = 'Соревнование №' . ( $app['competitions'] ?? '' );
            foreach ( $events as $event ) { if ( (string) ( $app['competitionID'] ?? $app['competitions'] ?? '' ) === (string) $event['competitionID'] ) { $title = $event['title']; break; } }
            echo '<article class="ejs-card"><span class="ejs-badge">' . esc_html( $this->statuses()[ $app['status'] ] ?? $app['status'] ) . '</span><h3>' . esc_html( $title ) . '</h3><p>Заявка №' . esc_html( $app['applicationID'] ) . ' · ' . ( 'group' === $app['type'] ? 'Экипаж' : 'Индивидуальная' ) . '</p>';
            if ( 'inProcces' === $app['status'] ) { $this->form_start( 'cancel', 'applications' ); echo '<input type="hidden" name="applicationID" value="' . esc_attr( $app['applicationID'] ) . '">'; $this->button( 'Отменить заявку' ); echo '</form>'; }
            echo '</article>';
        }
    }

    private function resources_view( $kind ) {
        $uid = $this->require_athlete(); $view = 'document' === $kind ? 'documents' : 'inventory';
        echo '<h2>' . ( 'document' === $kind ? 'Мои документы' : 'Мои яхты' ) . '</h2>';
        $rows = $this->resource_rows( $kind, $uid );
        if ( ! $rows ) { echo '<p class="ejs-empty">Записей пока нет.</p>'; }
        foreach ( array_merge( $rows, array( array() ) ) as $row ) {
            echo '<details class="ejs-details"' . ( ! $row ? ' open' : '' ) . '><summary>' . esc_html( $row['title'] ?? ( 'document' === $kind ? 'Добавить документ' : 'Добавить яхту' ) ) . '</summary>';
            $this->form_start( $kind, $view ); echo '<input type="hidden" name="id" value="' . esc_attr( $row['id'] ?? '' ) . '"><div class="ejs-grid">';
            foreach ( $this->resource_fields( $kind ) as $key => $label ) { $this->input( $key, $label, $row[ $key ] ?? '', 'issue' === $key ? 'date' : 'text', in_array( $key, array( 'title', 'issue', 'whoIssue', 'itemClass', 'itemType', 'number', 'owner' ), true ) ); }
            echo '</div>';
            if ( 'document' === $kind ) {
                if ( ! empty( $row['file'] ) ) { echo '<p><a href="' . esc_url( $row['file'] ) . '" target="_blank" rel="noopener noreferrer">Открыть документ</a></p>'; }
            }
            $this->button( $row ? 'Сохранить' : 'Добавить' ); echo '</form></details>';
        }
    }

    private function sdk_events_view( $key, $presets ) {
        $annual = 'year' === $presets['period'];
        if ( $annual ) {
            wp_enqueue_script( 'kykpro-ejs-frontend' );
        }
        $this->enqueue_widgets( $key );
        $attributes = $annual ? ' data-ejs-year' : '';
        $intro = 'Выберите год и месяц соревнований.';
        if ( '' !== $presets['class'] ) {
            $attributes .= ' class="' . esc_attr( $presets['class'] ) . '"';
            $intro = sprintf( 'Соревнования класса «%s». Выберите год и месяц.', $presets['class'] );
        }
        if ( '' !== $presets['region'] ) {
            $attributes .= ' region="' . esc_attr( $presets['region'] ) . '"';
        }
        if ( $annual ) {
            $intro = '' !== $presets['class'] ? sprintf( 'Календарь класса «%s» за выбранный год.', $presets['class'] ) : 'Календарь соревнований за выбранный год.';
        }
        return '<div class="ejs-portal ejs-events ejs-sdk-calendar"><p class="ejs-muted">' . esc_html( $intro ) . '</p><p id="ejs-calendar-status" class="ejs-calendar-status" role="status" aria-live="polite">Загружаем календарь…</p><enj-events heading=""' . $attributes . '></enj-events><noscript>Для работы календаря включите JavaScript в браузере.</noscript></div>';
    }

    public function events( $atts = array() ) {
        $presets = array_map( 'sanitize_text_field', shortcode_atts( array( 'class' => '', 'region' => '', 'period' => 'month' ), $atts ) );
        $key = get_option( 'kykpro_ejs_sdk_public_key', '' );
        if ( $key ) { return $this->sdk_events_view( $key, $presets ); }
        ob_start(); echo '<div class="ejs-portal ejs-events">'; $this->notice();
        try {
            $id = isset( $_GET['event'] ) ? absint( $_GET['event'] ) : 0;
            if ( $id ) { $this->event_view( $this->event( $id ) ); }
            else {
                $query = isset( $_GET['search'] ) && is_string( $_GET['search'] ) ? sanitize_text_field( wp_unslash( $_GET['search'] ) ) : '';
                $events = $this->all_rows( 'competitions/' ); $found = 0;
                $filters = array( 'region' => array(), 'class' => array(), 'year' => array() );
                foreach ( $events as $index => $event ) {
                    $m = $this->event_meta( $event['competitionID'] );
                    if ( '' !== $presets['class'] && ! in_array( $presets['class'], array_map( 'trim', explode( ',', $m['classes'] ?? '' ) ), true ) ) {
                        unset( $events[ $index ] );
                        continue;
                    }
                    if ( ! empty( $m['region'] ) ) { $filters['region'][ $m['region'] ] = $m['region']; }
                    if ( ! empty( $m['date_start'] ) ) { $year = substr( $m['date_start'], 0, 4 ); $filters['year'][ $year ] = $year; }
                    foreach ( explode( ',', $m['classes'] ?? '' ) as $c ) { if ( trim( $c ) ) { $filters['class'][ trim( $c ) ] = trim( $c ); } }
                }
                echo '<form method="get" class="ejs-search"><label>Поиск по названию<input type="search" name="search" value="' . esc_attr( $query ) . '"></label>';
                $chosen = array();
                foreach ( array( 'region' => 'Регион', 'class' => 'Класс', 'year' => 'Год' ) as $key => $label ) {
                    $default = 'region' === $key ? $presets['region'] : '';
                    $chosen[ $key ] = isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : $default;
                    if ( 'class' === $key && '' !== $presets['class'] ) {
                        $chosen[ $key ] = '';
                        continue;
                    }
                    if ( ! $filters[ $key ] ) { continue; }
                    ksort( $filters[ $key ] ); echo '<label>' . esc_html( $label ) . '<select name="' . esc_attr( $key ) . '"><option value="">Все</option>';
                    foreach ( $filters[ $key ] as $value ) { echo '<option value="' . esc_attr( $value ) . '"' . selected( $chosen[ $key ], (string) $value, false ) . '>' . esc_html( $value ) . '</option>'; }
                    echo '</select></label>';
                }
                echo '<button class="ejs-button">Найти</button></form>';
                foreach ( $events as $event ) {
                    if ( $query && ! preg_match( '/' . preg_quote( $query, '/' ) . '/iu', $event['title'] ) ) { continue; }
                    $meta = $this->event_meta( $event['competitionID'] );
                    if ( $chosen['region'] && $chosen['region'] !== ( $meta['region'] ?? '' ) ) { continue; }
                    if ( $chosen['class'] && ! in_array( $chosen['class'], array_map( 'trim', explode( ',', $meta['classes'] ?? '' ) ), true ) ) { continue; }
                    if ( $chosen['year'] && $chosen['year'] !== substr( $meta['date_start'] ?? '', 0, 4 ) ) { continue; }
                    $found++;
                    echo '<article class="ejs-card"><span class="ejs-badge">' . ( ! empty( $meta['open'] ) && ( empty( $meta['deadline'] ) || $meta['deadline'] >= current_time( 'Y-m-d' ) ) ? 'Приём заявок' : 'Регистрация закрыта' ) . '</span><h3><a href="' . esc_url( self::events_url( array( 'event' => $event['competitionID'] ) ) ) . '">' . esc_html( $event['title'] ) . '</a></h3><p>' . esc_html( trim( ( $meta['date_start'] ?? 'Даты уточняются' ) . ' — ' . ( $meta['date_end'] ?? '' ), ' —' ) ) . '</p><p>' . esc_html( $meta['location'] ?? 'Место проведения уточняется' ) . '</p><a class="ejs-button" href="' . esc_url( self::events_url( array( 'event' => $event['competitionID'] ) ) ) . '">Подробнее и заявка</a></article>';
                }
                if ( ! $found ) { echo '<div class="ejs-empty">Соревнования не найдены.</div>'; }
            }
        } catch ( Throwable $e ) { echo '<div role="alert" class="ejs-notice is-error">Календарь временно недоступен. Попробуйте позже.</div>'; }
        echo '</div>'; return ob_get_clean();
    }

    private function event_view( $event ) {
        $meta = $this->event_meta( $event['competitionID'] );
        echo '<a href="' . esc_url( self::events_url() ) . '">← Все соревнования</a><h2>' . esc_html( $event['title'] ) . '</h2><p class="ejs-muted">Соревнование №' . esc_html( $event['competitionID'] ) . '</p><dl class="ejs-facts">';
        foreach ( $this->event_fields() as $key => $label ) {
            if ( empty( $meta[ $key ] ) ) { continue; }
            echo '<dt>' . esc_html( $label ) . '</dt><dd>';
            if ( in_array( $key, array( 'rules_url', 'results_url', 'website' ), true ) ) { echo '<a href="' . esc_url( $meta[ $key ] ) . '" target="_blank" rel="noopener noreferrer">Открыть</a>'; }
            else { echo esc_html( $meta[ $key ] ); } echo '</dd>';
        }
        echo '</dl><div class="ejs-card"><h3>Заявка на участие</h3>';
        if ( empty( $meta['open'] ) || ( ! empty( $meta['deadline'] ) && $meta['deadline'] < current_time( 'Y-m-d' ) ) ) { echo '<p>Приём заявок закрыт.</p>'; }
        elseif ( ! is_user_logged_in() || ! self::athlete_id() ) { echo '<p>Для подачи заявки войдите в кабинет и заполните профиль спортсмена.</p><a class="ejs-button" href="' . esc_url( self::url() ) . '">Перейти в кабинет</a>'; }
        else {
            $this->form_start( 'apply', 'applications' ); echo '<input type="hidden" name="competitionID" value="' . esc_attr( $event['competitionID'] ) . '"><div class="ejs-grid"><label class="ejs-field"><span>Тип заявки</span><select name="type"><option value="single">Индивидуальная</option><option value="group">Экипаж</option></select></label>';
            $this->input( 'class', 'Класс яхты' ); $this->input( 'boat', 'Название яхты (для экипажа)' ); echo '<label class="ejs-field"><span>Состав экипажа (ФИО участников)</span><textarea name="crew" rows="4" maxlength="5000"></textarea></label></div><p class="ejs-muted">Заявка отправляется организатору на рассмотрение. Оплата этим действием не производится.</p>'; $this->button( 'Подать заявку' ); echo '</form>';
        }
        echo '</div>';
    }

    private function organization_view() {
        if ( ! $this->organizer() ) { throw new RuntimeException( 'Раздел доступен только представителю проводящей организации.' ); }
        echo '<h2>Проводящая организация</h2>';
        $orgs = $this->available_orgs();
        foreach ( $orgs as $org ) { echo '<p>' . esc_html( $org['fullname'] ?: ( $org['orgname'] ?: 'Организация №' . $org['id'] ) ) . '</p>'; }
        $edit = isset( $_GET['edit_event'] ) ? absint( $_GET['edit_event'] ) : 0;
        $app_event = isset( $_GET['event_apps'] ) ? absint( $_GET['event_apps'] ) : 0;
        if ( $app_event ) { $this->organizer_applications( $this->own_event( $app_event ) ); return; }
        if ( $edit || isset( $_GET['new_event'] ) ) {
            $event = $edit ? $this->own_event( $edit ) : array(); $meta = $edit ? $this->event_meta( $edit ) : array( 'open' => 1 );
            echo '<h3>' . ( $edit ? 'Редактирование соревнования' : 'Новое соревнование' ) . '</h3>';
            $this->form_start( 'event', 'organization' ); echo '<input type="hidden" name="competitionID" value="' . esc_attr( $edit ) . '"><div class="ejs-grid">'; $this->input( 'title', 'Название', $event['title'] ?? '', 'text', true );
            if ( ! $edit ) { echo '<label class="ejs-field"><span>Организация</span><select name="organization" required>'; foreach ( $orgs as $org ) { echo '<option value="' . esc_attr( $org['id'] ) . '">' . esc_html( $org['fullname'] ?: 'Организация №' . $org['id'] ) . '</option>'; } echo '</select></label>'; }
            foreach ( $this->event_fields() as $key => $label ) { $this->input( $key, $label, $meta[ $key ] ?? '', in_array( $key, array( 'date_start', 'date_end', 'deadline' ), true ) ? 'date' : 'text' ); }
            echo '</div><label class="ejs-check"><input type="checkbox" name="open" value="1"' . checked( ! empty( $meta['open'] ), true, false ) . '> Принимать заявки</label>'; $this->button( 'Сохранить соревнование' ); echo '</form>'; return;
        }
        echo '<p><a class="ejs-button" href="' . esc_url( self::url( 'organization', array( 'new_event' => 1 ) ) ) . '">Создать соревнование</a></p>';
        foreach ( $this->all_rows( 'competitions/' ) as $event ) {
            if ( ! current_user_can( 'manage_options' ) && ! in_array( (int) $event['organization'], $this->organization_ids(), true ) ) { continue; }
            echo '<article class="ejs-card"><h3>' . esc_html( $event['title'] ) . '</h3><a href="' . esc_url( self::url( 'organization', array( 'edit_event' => $event['competitionID'] ) ) ) . '">Редактировать</a> · <a href="' . esc_url( self::url( 'organization', array( 'event_apps' => $event['competitionID'] ) ) ) . '">Заявки участников</a> · <a href="' . esc_url( self::events_url( array( 'event' => $event['competitionID'] ) ) ) . '">Страница регаты</a></article>';
        }
    }

    private function organizer_applications( $event ) {
        echo '<h3>' . esc_html( $event['title'] ) . '</h3>';
        $apps = array_filter( $this->all_rows( 'competitions/application/' ), function( $app ) use ( $event ) { return (string) ( $app['competitionID'] ?? $app['competitions'] ?? '' ) === (string) $event['competitionID']; } );
        if ( ! $apps ) { echo '<p class="ejs-empty">Заявок пока нет.</p>'; }
        foreach ( $apps as $app ) {
            echo '<article class="ejs-card"><h4>Заявка №' . esc_html( $app['applicationID'] ) . '</h4><p>Спортсмен: ' . esc_html( $app['userID'] ?? $app['user'] ?? '—' ) . ' · ' . ( 'group' === $app['type'] ? 'Экипаж' : 'Индивидуальная' ) . '</p>';
            $extra = get_option( 'ejsportal_app_' . self::scope() . '_' . $app['applicationID'], array() );
            foreach ( array( 'boat' => 'Яхта', 'class' => 'Класс', 'crew' => 'Экипаж' ) as $key => $label ) { if ( ! empty( $extra[ $key ] ) ) { echo '<p>' . esc_html( $label . ': ' . $extra[ $key ] ) . '</p>'; } }
            $this->form_start( 'application_status', 'organization' ); echo '<input type="hidden" name="applicationID" value="' . esc_attr( $app['applicationID'] ) . '"><input type="hidden" name="competitionID" value="' . esc_attr( $event['competitionID'] ) . '"><label class="ejs-field"><span>Статус заявки</span><select name="status">';
            foreach ( $this->statuses() as $key => $label ) { echo '<option value="' . esc_attr( $key ) . '"' . selected( $app['status'], $key, false ) . '>' . esc_html( $label ) . '</option>'; }
            echo '</select></label>'; $this->button( 'Сохранить статус' ); echo '</form></article>';
        }
    }

    public function admin_menu() { add_submenu_page( 'kykpro-ejs-settings', 'Личный кабинет', 'Личный кабинет', 'manage_options', 'kykpro-ejs-portal', array( $this, 'settings_page' ) ); }

    public function settings_page() {
        if ( ! current_user_can( 'manage_options' ) ) { return; }
        echo '<div class="wrap ejs-wrap ejs-portal-settings"><header class="ejs-page-header"><p class="ejs-kicker">EnJoinSport</p><h1>Личный кабинет</h1><p class="ejs-page-description">Страницы кабинета, календарь регат и права представителей организации.</p></header>';
        echo '<div class="ejs-quick-links"><a class="button button-primary" href="' . esc_url( self::url() ) . '">Открыть кабинет <span aria-hidden="true">↗</span></a><a class="button" href="' . esc_url( self::events_url() ) . '">Открыть календарь <span aria-hidden="true">↗</span></a></div>';
        echo '<div class="ejs-settings-grid"><section class="ejs-panel"><span class="ejs-section-label">ДОСТУП ОРГАНИЗАТОРА</span><h2>Права проводящей организации</h2><p class="ejs-panel-description">Назначьте представителю права для нужных организаций. Администраторы WordPress уже имеют доступ ко всем организациям текущего подключения.</p>';
        echo '<form class="ejs-access-form" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" method="post"><input type="hidden" name="action" value="kykpro_ejs_portal_settings">'; wp_nonce_field( 'kykpro_ejs_portal_settings' );
        echo '<p><label for="ejs-representative-email">Email пользователя WordPress</label><input id="ejs-representative-email" type="email" name="email" placeholder="name@example.ru" required></p><p><label for="ejs-representative-orgs">ID организаций</label><input id="ejs-representative-orgs" type="text" name="orgs" aria-describedby="ejs-orgs-help"><span id="ejs-orgs-help" class="description">Через запятую. Чтобы отозвать права, оставьте поле пустым.</span></p>'; submit_button( 'Сохранить права' ); echo '</form></section>';
        echo '<aside class="ejs-panel ejs-side-panel"><span class="ejs-section-label">ОБЗОР</span><h2>Страницы и данные</h2>';
        if ( get_option( 'kykpro_ejs_sdk_public_key', '' ) ) { echo '<p>Формы регистрации, входа и восстановления пароля подключены через EnJoinSport. Связь входа с личным кабинетом требует отдельной настройки и проверки.</p>'; }
        else { echo '<p>Для входа в текущий кабинет используется учётная запись WordPress.</p>'; }
        echo '<p>Название и ID соревнования, организация и статусы заявок хранятся в API. Даты, место, классы, ссылки и состав экипажа — на этом сайте.</p></aside></div>';
        echo '<section class="ejs-panel ejs-representatives"><span class="ejs-section-label">ДОСТУП</span><h2>Представители</h2>';
        $representatives = get_users( array( 'meta_key' => '_' . KYKPRO_EJS_IDENTITY_PREFIX . 'orgs_' . self::scope() ) );
        if ( ! $representatives ) { echo '<p class="ejs-panel-description">Представители пока не назначены.</p>'; }
        else { echo '<ul class="ejs-representative-list">'; foreach ( $representatives as $u ) { echo '<li><span>' . esc_html( $u->user_email ) . '</span><span>' . esc_html( implode( ', ', (array) get_user_meta( $u->ID, '_' . KYKPRO_EJS_IDENTITY_PREFIX . 'orgs_' . self::scope(), true ) ) ) . '</span></li>'; } echo '</ul>'; }
        echo '</section></div>';
    }

    public function save_settings() {
        if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Нет доступа', '', array( 'response' => 403 ) ); }
        check_admin_referer( 'kykpro_ejs_portal_settings' );
        $u = get_user_by( 'email', sanitize_email( $this->field( 'email' ) ) );
        if ( ! $u ) { wp_die( 'Пользователь не найден.' ); }
        $ids = array_values( array_filter( array_map( 'absint', explode( ',', $this->field( 'orgs' ) ) ) ) );
        try { $valid = array_map( 'intval', array_column( $this->available_orgs(), 'id' ) ); }
        catch ( Throwable $e ) { wp_die( esc_html( $e->getMessage() ) ); }
        if ( array_diff( $ids, $valid ) ) { wp_die( 'Организация отсутствует в текущем API-подключении.' ); }
        update_user_meta( $u->ID, '_' . KYKPRO_EJS_IDENTITY_PREFIX . 'orgs_' . self::scope(), $ids );
        wp_safe_redirect( admin_url( 'admin.php?page=kykpro-ejs-portal' ) ); exit;
    }
}
