<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class GRW_Cache {

    private $prefix = 'grw_v3_';

    private function ttl() {
        $opts = get_option( 'grw_options', array() );
        return (int)( $opts['cache_ttl'] ?? 3600 );
    }

    private function key( $place_id ) {
        return $this->prefix . md5( $place_id );
    }

    public function get( $place_id ) {
        if ( empty( $place_id ) ) return false;
        return get_transient( $this->key( $place_id ) );
    }

    public function set( $place_id, $data ) {
        if ( empty( $place_id ) ) return;
        set_transient( $this->key( $place_id ), $data, $this->ttl() );
    }

    public function delete( $place_id ) {
        delete_transient( $this->key( $place_id ) );
    }

    public function flush_all() {
        global $wpdb;
        $wpdb->query(
            "DELETE FROM {$wpdb->options}
             WHERE option_name LIKE '_transient_grw_v3_%'
             OR option_name LIKE '_transient_timeout_grw_v3_%'"
        );
    }
}
