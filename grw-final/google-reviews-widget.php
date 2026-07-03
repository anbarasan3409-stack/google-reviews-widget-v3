<?php
/**
 * Plugin Name: Google Reviews Widget Pro
 * Plugin URI:  https://dewclinicchennai.com
 * Description: Display Google Reviews with premium carousel UI, auto-sync from Google My Business, and full customization.
 * Version:     3.0.0
 * Author:      Dew Clinic
 * License:     GPL-2.0+
 * Text Domain: grw-pro
 */

if ( ! defined( 'ABSPATH' ) ) exit;

define( 'GRW_VERSION', '3.0.0' );
define( 'GRW_FILE',    __FILE__ );
define( 'GRW_DIR',     plugin_dir_path( __FILE__ ) );
define( 'GRW_URL',     plugin_dir_url( __FILE__ ) );

require_once GRW_DIR . 'includes/class-grw-api.php';
require_once GRW_DIR . 'includes/class-grw-cache.php';
require_once GRW_DIR . 'includes/class-grw-renderer.php';
require_once GRW_DIR . 'includes/class-grw-shortcode.php';
require_once GRW_DIR . 'admin/class-grw-admin.php';

final class GRW_Plugin {

    private static $instance = null;

    public static function instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action( 'init',               array( $this, 'init' ) );
        add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_public' ) );
        add_action( 'rest_api_init',      array( $this, 'rest_routes' ) );
        register_activation_hook( GRW_FILE,   array( $this, 'activate' ) );
        register_deactivation_hook( GRW_FILE, array( $this, 'deactivate' ) );
    }

    public function init() {
        GRW_Shortcode::init();
        if ( is_admin() ) {
            GRW_Admin::init();
        }
    }

    public function enqueue_public() {
        wp_register_style(
            'grw-public',
            GRW_URL . 'public/css/grw-public.css',
            array(),
            GRW_VERSION
        );
        wp_register_script(
            'grw-public',
            GRW_URL . 'public/js/grw-public.js',
            array(),
            GRW_VERSION,
            true
        );
        wp_localize_script( 'grw-public', 'GRW', array(
            'rest'  => esc_url_raw( rest_url( 'grw/v1/' ) ),
            'nonce' => wp_create_nonce( 'wp_rest' ),
        ) );
    }

    public function rest_routes() {
        register_rest_route( 'grw/v1', '/reviews', array(
            'methods'             => 'GET',
            'callback'            => array( $this, 'rest_reviews' ),
            'permission_callback' => '__return_true',
        ) );
        register_rest_route( 'grw/v1', '/webhook', array(
            'methods'             => 'POST',
            'callback'            => array( $this, 'rest_webhook' ),
            'permission_callback' => '__return_true',
        ) );
    }

    public function rest_reviews( $req ) {
        $opts     = get_option( 'grw_options', array() );
        $place_id = sanitize_text_field( $req->get_param( 'place_id' ) ?: ( $opts['place_id'] ?? '' ) );
        $api      = new GRW_API( $opts['api_key'] ?? '' );
        $cache    = new GRW_Cache();
        $data     = $cache->get( $place_id );
        if ( false === $data ) {
            $data = $api->fetch( $place_id );
            $cache->set( $place_id, $data );
        }
        return rest_ensure_response( $data );
    }

    public function rest_webhook( $req ) {
        $body = $req->get_json_params();
        if ( ! empty( $body ) ) {
            ( new GRW_Cache() )->flush_all();
        }
        return rest_ensure_response( array( 'ok' => true ) );
    }

    public function activate() {
        $defaults = array(
            'api_key'          => '',
            'place_id'         => '',
            'place_name'       => '',
            'connected'        => false,
            'layout'           => 'carousel',
            'card_style'       => 'clean',
            'accent'           => '#1a73e8',
            'radius'           => 14,
            'min_rating'       => 1,
            'max_reviews'      => 10,
            'sort'             => 'newest',
            'truncate_chars'   => 180,
            'show_header'      => true,
            'show_verified'    => true,
            'show_date'        => true,
            'show_new_badge'   => true,
            'auto_sync'        => true,
            'sync_interval'    => 3600,
            'cache_ttl'        => 3600,
        );
        if ( ! get_option( 'grw_options' ) ) {
            update_option( 'grw_options', $defaults );
        }
        if ( ! wp_next_scheduled( 'grw_auto_sync' ) ) {
            wp_schedule_event( time(), 'hourly', 'grw_auto_sync' );
        }
    }

    public function deactivate() {
        wp_clear_scheduled_hook( 'grw_auto_sync' );
    }
}

add_action( 'grw_auto_sync', function() {
    $opts = get_option( 'grw_options', array() );
    if ( empty( $opts['api_key'] ) || empty( $opts['place_id'] ) ) return;
    $cache = new GRW_Cache();
    $cache->flush_all();
    $api  = new GRW_API( $opts['api_key'] );
    $data = $api->fetch( $opts['place_id'] );
    $cache->set( $opts['place_id'], $data );
} );

GRW_Plugin::instance();
