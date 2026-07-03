<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class GRW_Shortcode {

    public static function init() {
        add_shortcode( 'google_reviews', array( __CLASS__, 'render' ) );
    }

    public static function render( $atts ) {
        $opts = get_option( 'grw_options', array() );

        $atts = shortcode_atts( array(
            'layout'        => $opts['layout']        ?? 'carousel',
            'card_style'    => $opts['card_style']    ?? 'clean',
            'accent'        => $opts['accent']        ?? '#1a73e8',
            'radius'        => $opts['radius']        ?? 14,
            'min_rating'    => $opts['min_rating']    ?? 1,
            'max_reviews'   => $opts['max_reviews']   ?? 10,
            'sort'          => $opts['sort']          ?? 'newest',
            'truncate_chars'=> $opts['truncate_chars']?? 180,
            'show_header'   => $opts['show_header']   ?? true,
            'show_verified' => $opts['show_verified'] ?? true,
            'show_date'     => $opts['show_date']     ?? true,
            'show_new_badge'=> $opts['show_new_badge']?? true,
            'auto_sync'     => $opts['auto_sync']     ?? true,
            'sync_interval' => $opts['sync_interval'] ?? 3600,
        ), $atts, 'google_reviews' );

        $api   = new GRW_API( $opts['api_key'] ?? '' );
        $cache = new GRW_Cache();
        $pid   = $opts['place_id'] ?? '';
        $data  = $cache->get( $pid );
        if ( false === $data ) {
            $data = $api->fetch( $pid );
            $cache->set( $pid, $data );
        }

        $merged = array_merge( $opts, (array) $atts );
        return GRW_Renderer::render( $data, $merged );
    }
}
