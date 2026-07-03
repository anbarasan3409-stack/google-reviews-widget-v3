<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class GRW_Admin {

    public static function init() {
        add_action( 'admin_menu',             array( __CLASS__, 'menu' ) );
        add_action( 'admin_enqueue_scripts',  array( __CLASS__, 'enqueue' ) );
        add_action( 'wp_ajax_grw_autocomplete', array( __CLASS__, 'ajax_autocomplete' ) );
        add_action( 'wp_ajax_grw_resolve',    array( __CLASS__, 'ajax_resolve' ) );
        add_action( 'wp_ajax_grw_connect',    array( __CLASS__, 'ajax_connect' ) );
        add_action( 'wp_ajax_grw_disconnect', array( __CLASS__, 'ajax_disconnect' ) );
        add_action( 'wp_ajax_grw_save',       array( __CLASS__, 'ajax_save' ) );
        add_action( 'wp_ajax_grw_save_key',   array( __CLASS__, 'ajax_save_key' ) );
        add_action( 'wp_ajax_grw_flush',      array( __CLASS__, 'ajax_flush' ) );
    }

    public static function menu() {
        add_menu_page(
            'Google Reviews Widget',
            'Google Reviews',
            'manage_options',
            'grw-settings',
            array( __CLASS__, 'page' ),
            'dashicons-star-filled',
            80
        );
    }

    public static function enqueue( $hook ) {
        if ( strpos( $hook, 'grw-settings' ) === false ) return;
        wp_enqueue_style(  'grw-admin', GRW_URL . 'admin/css/grw-admin.css', array(), GRW_VERSION );
        wp_enqueue_script( 'grw-admin', GRW_URL . 'admin/js/grw-admin.js',   array( 'jquery' ), GRW_VERSION, true );
        wp_localize_script( 'grw-admin', 'GRW_Admin', array(
            'ajax'    => admin_url( 'admin-ajax.php' ),
            'nonce'   => wp_create_nonce( 'grw_admin' ),
            'webhook' => rest_url( 'grw/v1/webhook' ),
        ) );
    }

    /* ── AJAX handlers ─────────────────────────────────────────────── */

    public static function ajax_autocomplete() {
        check_ajax_referer( 'grw_admin', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) wp_die( -1 );
        $q    = sanitize_text_field( $_POST['q'] ?? '' );
        $opts = get_option( 'grw_options', array() );
        $api  = new GRW_API( $opts['api_key'] ?? '' );
        wp_send_json_success( $api->autocomplete( $q ) );
    }

    public static function ajax_resolve() {
        check_ajax_referer( 'grw_admin', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) wp_die( -1 );
        $input = sanitize_text_field( $_POST['input'] ?? '' );
        $opts  = get_option( 'grw_options', array() );
        $api   = new GRW_API( $opts['api_key'] ?? '' );
        $res   = $api->resolve( $input );
        if ( $res['ok'] ) {
            wp_send_json_success( array(
                'place_id'   => sanitize_text_field( $res['place_id'] ),
                'place_name' => sanitize_text_field( $res['place_name'] ),
            ) );
        } else {
            wp_send_json_error( array( 'msg' => $res['error'] ?? 'Not found.' ) );
        }
    }

    public static function ajax_connect() {
        check_ajax_referer( 'grw_admin', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) wp_die( -1 );
        $pid  = sanitize_text_field( $_POST['place_id']   ?? '' );
        $name = sanitize_text_field( $_POST['place_name'] ?? '' );
        if ( ! $pid ) { wp_send_json_error( array( 'msg' => 'No Place ID.' ) ); return; }
        $opts = get_option( 'grw_options', array() );
        $opts['place_id']   = $pid;
        $opts['place_name'] = $name;
        $opts['connected']  = true;
        update_option( 'grw_options', $opts );
        $api  = new GRW_API( $opts['api_key'] ?? '' );
        $data = $api->fetch( $pid );
        ( new GRW_Cache() )->set( $pid, $data );
        wp_send_json_success( array( 'name' => $name, 'count' => count( $data['reviews'] ?? array() ) ) );
    }

    public static function ajax_disconnect() {
        check_ajax_referer( 'grw_admin', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) wp_die( -1 );
        $opts = get_option( 'grw_options', array() );
        $opts['place_id']   = '';
        $opts['place_name'] = '';
        $opts['connected']  = false;
        update_option( 'grw_options', $opts );
        ( new GRW_Cache() )->flush_all();
        wp_send_json_success();
    }

    public static function ajax_save_key() {
        check_ajax_referer( 'grw_admin', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) wp_die( -1 );
        $key  = sanitize_text_field( $_POST['api_key'] ?? '' );
        $opts = get_option( 'grw_options', array() );
        $opts['api_key'] = $key;
        update_option( 'grw_options', $opts );
        wp_send_json_success();
    }

    public static function ajax_save() {
        check_ajax_referer( 'grw_admin', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) wp_die( -1 );
        $opts = get_option( 'grw_options', array() );
        $p    = $_POST;

        $text_fields = array( 'layout', 'card_style', 'accent', 'sort', 'sync_interval', 'cache_ttl', 'api_key' );
        foreach ( $text_fields as $f ) {
            if ( isset( $p[ $f ] ) ) $opts[ $f ] = sanitize_text_field( $p[ $f ] );
        }
        $int_fields = array( 'radius', 'min_rating', 'max_reviews', 'truncate_chars' );
        foreach ( $int_fields as $f ) {
            if ( isset( $p[ $f ] ) ) $opts[ $f ] = (int) $p[ $f ];
        }
        $bool_fields = array( 'show_header', 'show_verified', 'show_date', 'show_new_badge', 'auto_sync' );
        foreach ( $bool_fields as $f ) {
            $opts[ $f ] = ! empty( $p[ $f ] );
        }

        update_option( 'grw_options', $opts );
        ( new GRW_Cache() )->flush_all();
        wp_send_json_success( array( 'msg' => 'Saved!' ) );
    }

    public static function ajax_flush() {
        check_ajax_referer( 'grw_admin', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) wp_die( -1 );
        ( new GRW_Cache() )->flush_all();
        wp_send_json_success();
    }

    /* ── Admin page HTML ────────────────────────────────────────────── */
    public static function page() {
        $opts = get_option( 'grw_options', array() );
        $conn = ! empty( $opts['connected'] ) && ! empty( $opts['place_id'] );
        ?>
        <div class="grwa-wrap">

            <div class="grwa-sidebar">
                <div class="grwa-brand">
                    <span class="grwa-brand-icon">&#11088;</span>
                    <span class="grwa-brand-name">Reviews Widget</span>
                    <span class="grwa-version">v<?php echo GRW_VERSION; ?></span>
                </div>
                <nav class="grwa-nav">
                    <a href="#" class="grwa-nav-link active" data-tab="connect">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
                        Connect Google
                        <?php if ( $conn ) : ?><span class="grwa-check">&#10003;</span><?php endif; ?>
                    </a>
                    <a href="#" class="grwa-nav-link" data-tab="widget">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/></svg>
                        Widget Settings
                    </a>
                    <a href="#" class="grwa-nav-link" data-tab="embed">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="16 18 22 12 16 6"/><polyline points="8 6 2 12 8 18"/></svg>
                        Shortcode &amp; Embed
                    </a>
                    <a href="#" class="grwa-nav-link" data-tab="sync">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="23 4 23 10 17 10"/><polyline points="1 20 1 14 7 14"/><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"/></svg>
                        Auto-Sync
                    </a>
                </nav>
            </div>

            <div class="grwa-main">

                <!-- ── CONNECT TAB ── -->
                <div class="grwa-tab" id="tab-connect">
                    <div class="grwa-tab-head">
                        <h1>Connect Google</h1>
                        <p>Set up the source of your reviews on Google</p>
                    </div>

                    <?php if ( $conn ) : ?>
                    <div class="grwa-card grwa-connected">
                        <div class="grwa-conn-icon">
                            <?php echo GRW_Renderer::google_icon( 32 ); ?>
                        </div>
                        <div class="grwa-conn-info">
                            <span class="grwa-conn-label">Connected business</span>
                            <strong class="grwa-conn-name"><?php echo esc_html( $opts['place_name'] ?? '' ); ?></strong>
                            <span class="grwa-conn-pid">Place ID: <?php echo esc_html( $opts['place_id'] ?? '' ); ?></span>
                        </div>
                        <span class="grwa-badge-ok">&#10003; Connected</span>
                    </div>
                    <div class="grwa-row" style="margin-top:16px">
                        <button class="grwa-btn grwa-btn-outline" id="grw-disconnect">Disconnect &amp; Change</button>
                        <button class="grwa-btn grwa-btn-primary" id="grw-sync-now">&#8635; Sync Now</button>
                        <span id="grw-sync-ok" class="grwa-ok-msg" style="display:none">&#10003; Synced!</span>
                    </div>
                    <?php else : ?>
                    <div class="grwa-card">
                        <p class="grwa-search-desc">Type your business name, or paste a <strong>Google Maps URL</strong> or <strong>Place ID</strong> (starts with ChIJ).</p>
                        <div class="grwa-search-box">
                            <input type="text" id="grw-search-input" class="grwa-input grwa-input-lg"
                                   placeholder="e.g. Dew Clinic Chennai   or   paste Google Maps URL..."
                                   autocomplete="off" spellcheck="false">
                            <div class="grwa-autocomplete" id="grw-ac"></div>
                        </div>
                        <div id="grw-search-status" class="grwa-status" style="display:none"></div>
                        <div class="grwa-row" style="margin-top:14px">
                            <button class="grwa-btn grwa-btn-primary grwa-btn-lg" id="grw-connect-btn" disabled>Connect</button>
                            <div id="grw-connecting" style="display:none" class="grwa-spinner-row">
                                <span class="grwa-spinner"></span> Connecting...
                            </div>
                        </div>
                        <div class="grwa-note">
                            <strong>No API key yet?</strong> Add it in Widget Settings below. Without a key the widget shows demo reviews.
                            <br>Your Place ID: <code>ChIJu4vQVyVhUjroN3-5DXA75g</code>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>

                <!-- ── WIDGET SETTINGS TAB ── -->
                <div class="grwa-tab" id="tab-widget" style="display:none">
                    <div class="grwa-tab-head">
                        <h1>Widget Settings</h1>
                        <p>Customize layout, style, and content</p>
                    </div>
                    <div class="grwa-grid">

                        <div class="grwa-card">
                            <div class="grwa-card-head">&#127912; Layout &amp; Style</div>
                            <div class="grwa-field">
                                <label>Layout</label>
                                <div class="grwa-layout-picker">
                                    <?php foreach ( array( 'carousel' => 'Carousel', 'grid' => 'Grid', 'list' => 'List', 'masonry' => 'Masonry' ) as $v => $l ) : ?>
                                    <label class="grwa-layout-opt <?php echo ( ( $opts['layout'] ?? 'carousel' ) === $v ) ? 'active' : ''; ?>">
                                        <input type="radio" name="layout" value="<?php echo esc_attr( $v ); ?>" <?php checked( $opts['layout'] ?? 'carousel', $v ); ?>>
                                        <span><?php echo esc_html( $l ); ?></span>
                                    </label>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <div class="grwa-field">
                                <label>Card Style</label>
                                <select name="card_style" class="grwa-select">
                                    <?php foreach ( array( 'clean' => 'Clean (shadow)', 'shadow' => 'Elevated', 'flat' => 'Flat', 'outline' => 'Outline' ) as $v => $l ) : ?>
                                    <option value="<?php echo esc_attr( $v ); ?>" <?php selected( $opts['card_style'] ?? 'clean', $v ); ?>><?php echo esc_html( $l ); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="grwa-field">
                                <label>Accent Color</label>
                                <input type="color" name="accent" class="grwa-color" value="<?php echo esc_attr( $opts['accent'] ?? '#1a73e8' ); ?>">
                            </div>
                            <div class="grwa-field">
                                <label>Border Radius — <span id="grwa-rv"><?php echo (int)( $opts['radius'] ?? 14 ); ?></span>px</label>
                                <input type="range" name="radius" min="0" max="28" value="<?php echo (int)( $opts['radius'] ?? 14 ); ?>" id="grwa-rs">
                            </div>
                            <div class="grwa-field">
                                <label>Text Truncate (chars)</label>
                                <input type="number" name="truncate_chars" class="grwa-input grwa-input-sm" min="50" max="500" value="<?php echo (int)( $opts['truncate_chars'] ?? 180 ); ?>">
                                <p class="grwa-help">Characters before "Read more". Set 0 to show full text.</p>
                            </div>
                        </div>

                        <div class="grwa-card">
                            <div class="grwa-card-head">&#9881;&#65039; Filter &amp; Sort</div>
                            <div class="grwa-field">
                                <label>Min. Star Rating</label>
                                <select name="min_rating" class="grwa-select">
                                    <option value="1" <?php selected( $opts['min_rating'] ?? 1, 1 ); ?>>All (1+)</option>
                                    <option value="3" <?php selected( $opts['min_rating'] ?? 1, 3 ); ?>>3+ &#9733;&#9733;&#9733;</option>
                                    <option value="4" <?php selected( $opts['min_rating'] ?? 1, 4 ); ?>>4+ &#9733;&#9733;&#9733;&#9733;</option>
                                    <option value="5" <?php selected( $opts['min_rating'] ?? 1, 5 ); ?>>5 stars only</option>
                                </select>
                            </div>
                            <div class="grwa-field">
                                <label>Max Reviews to Show</label>
                                <input type="number" name="max_reviews" class="grwa-input grwa-input-sm" min="1" max="50" value="<?php echo (int)( $opts['max_reviews'] ?? 10 ); ?>">
                            </div>
                            <div class="grwa-field">
                                <label>Sort By</label>
                                <select name="sort" class="grwa-select">
                                    <option value="newest"  <?php selected( $opts['sort'] ?? 'newest', 'newest' ); ?>>Newest First</option>
                                    <option value="highest" <?php selected( $opts['sort'] ?? 'newest', 'highest' ); ?>>Highest Rated</option>
                                    <option value="lowest"  <?php selected( $opts['sort'] ?? 'newest', 'lowest' ); ?>>Lowest Rated</option>
                                    <option value="longest" <?php selected( $opts['sort'] ?? 'newest', 'longest' ); ?>>Longest Review</option>
                                </select>
                            </div>
                            <div class="grwa-card-head" style="margin-top:18px">&#128065;&#65039; Display Options</div>
                            <?php
                            $toggles = array(
                                'show_header'    => 'Business header bar',
                                'show_verified'  => 'Blue verified tick',
                                'show_date'      => 'Review date',
                                'show_new_badge' => '"New" badge on recent reviews',
                            );
                            foreach ( $toggles as $k => $label ) :
                                $on = isset( $opts[ $k ] ) ? (bool) $opts[ $k ] : true;
                            ?>
                            <div class="grwa-toggle-row">
                                <span><?php echo esc_html( $label ); ?></span>
                                <label class="grwa-switch">
                                    <input type="checkbox" name="<?php echo esc_attr( $k ); ?>" value="1" <?php checked( $on ); ?>>
                                    <span class="grwa-track"></span>
                                </label>
                            </div>
                            <?php endforeach; ?>
                        </div>

                        <div class="grwa-card" id="grwa-api-panel">
                            <div class="grwa-card-head">&#128273; API Key &amp; Cache</div>
                            <div class="grwa-field">
                                <label>Google Places API Key</label>
                                <input type="text" id="grwa-api-key" class="grwa-input" placeholder="AIzaSy..." value="<?php echo esc_attr( $opts['api_key'] ?? '' ); ?>">
                                <p class="grwa-help">Required for real reviews. <a href="https://console.cloud.google.com/" target="_blank">Get key &#8599;</a></p>
                                <button class="grwa-btn grwa-btn-sm" id="grwa-save-key" style="margin-top:8px">Save Key</button>
                                <span id="grwa-key-ok" class="grwa-ok-msg" style="display:none">&#10003; Saved!</span>
                            </div>
                            <div class="grwa-field" style="border-top:1px solid #f0f0f0;padding-top:14px;margin-top:6px">
                                <label>Cache Duration (seconds)</label>
                                <input type="number" name="cache_ttl" class="grwa-input grwa-input-sm" min="300" max="86400" value="<?php echo (int)( $opts['cache_ttl'] ?? 3600 ); ?>">
                                <p class="grwa-help">Default: 3600 (1 hour)</p>
                            </div>
                            <button class="grwa-btn grwa-btn-outline" id="grwa-flush">Clear Cache</button>
                            <span id="grwa-flush-ok" class="grwa-ok-msg" style="display:none">&#10003; Cleared!</span>
                        </div>

                    </div>
                    <div class="grwa-save-bar">
                        <button class="grwa-btn grwa-btn-primary grwa-btn-lg" id="grwa-save-settings">Save Settings</button>
                        <span id="grwa-save-ok" class="grwa-ok-msg" style="display:none">&#10003; Settings saved!</span>
                    </div>
                </div>

                <!-- ── EMBED TAB ── -->
                <div class="grwa-tab" id="tab-embed" style="display:none">
                    <div class="grwa-tab-head"><h1>Shortcode &amp; Embed</h1><p>Add the widget to any page or post</p></div>
                    <div class="grwa-card">
                        <div class="grwa-card-head">Basic shortcode</div>
                        <div class="grwa-code"><code>[google_reviews]</code></div>
                        <div class="grwa-card-head" style="margin-top:20px">With options</div>
                        <div class="grwa-code"><code>[google_reviews layout="carousel" min_rating="4" max_reviews="6"]</code></div>
                        <div class="grwa-card-head" style="margin-top:20px">PHP template</div>
                        <div class="grwa-code"><code>&lt;?php echo do_shortcode('[google_reviews]'); ?&gt;</code></div>
                        <div class="grwa-card-head" style="margin-top:20px">All attributes</div>
                        <table class="grwa-attr-table">
                            <thead><tr><th>Attribute</th><th>Options</th><th>Default</th></tr></thead>
                            <tbody>
                                <tr><td>layout</td><td>carousel · grid · list · masonry</td><td>carousel</td></tr>
                                <tr><td>card_style</td><td>clean · shadow · flat · outline</td><td>clean</td></tr>
                                <tr><td>accent</td><td>any hex color</td><td>#1a73e8</td></tr>
                                <tr><td>radius</td><td>0–28 (px)</td><td>14</td></tr>
                                <tr><td>min_rating</td><td>1–5</td><td>1</td></tr>
                                <tr><td>max_reviews</td><td>1–50</td><td>10</td></tr>
                                <tr><td>sort</td><td>newest · highest · lowest · longest</td><td>newest</td></tr>
                                <tr><td>truncate_chars</td><td>0–500</td><td>180</td></tr>
                                <tr><td>show_header</td><td>0 · 1</td><td>1</td></tr>
                                <tr><td>show_verified</td><td>0 · 1</td><td>1</td></tr>
                                <tr><td>show_date</td><td>0 · 1</td><td>1</td></tr>
                                <tr><td>show_new_badge</td><td>0 · 1</td><td>1</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- ── SYNC TAB ── -->
                <div class="grwa-tab" id="tab-sync" style="display:none">
                    <div class="grwa-tab-head"><h1>Auto-Sync</h1><p>Keep reviews updated from Google My Business</p></div>
                    <div class="grwa-grid">
                        <div class="grwa-card">
                            <div class="grwa-card-head">&#128260; WP Cron Sync</div>
                            <div class="grwa-toggle-row">
                                <span>Enable automatic sync</span>
                                <label class="grwa-switch">
                                    <input type="checkbox" name="auto_sync" value="1" <?php checked( ! empty( $opts['auto_sync'] ) ); ?>>
                                    <span class="grwa-track"></span>
                                </label>
                            </div>
                            <div class="grwa-field" style="margin-top:16px">
                                <label>Sync Interval</label>
                                <select name="sync_interval" class="grwa-select">
                                    <option value="300"   <?php selected( $opts['sync_interval'] ?? 3600, 300 );   ?>>Every 5 minutes</option>
                                    <option value="900"   <?php selected( $opts['sync_interval'] ?? 3600, 900 );   ?>>Every 15 minutes</option>
                                    <option value="1800"  <?php selected( $opts['sync_interval'] ?? 3600, 1800 );  ?>>Every 30 minutes</option>
                                    <option value="3600"  <?php selected( $opts['sync_interval'] ?? 3600, 3600 );  ?>>Every hour</option>
                                    <option value="21600" <?php selected( $opts['sync_interval'] ?? 3600, 21600 ); ?>>Every 6 hours</option>
                                    <option value="86400" <?php selected( $opts['sync_interval'] ?? 3600, 86400 ); ?>>Every 24 hours</option>
                                </select>
                            </div>
                            <button class="grwa-btn grwa-btn-primary" id="grwa-save-sync">Save Sync Settings</button>
                            <span id="grwa-sync-saved" class="grwa-ok-msg" style="display:none">&#10003; Saved!</span>
                        </div>
                        <div class="grwa-card">
                            <div class="grwa-card-head">&#128276; Webhook URL (Instant)</div>
                            <p style="font-size:13px;color:#6b7280;margin-bottom:12px">Use this URL in Google Cloud Pub/Sub for instant review notifications.</p>
                            <div class="grwa-code" style="font-size:12px;word-break:break-all">
                                <code id="grwa-webhook"><?php echo esc_html( rest_url( 'grw/v1/webhook' ) ); ?></code>
                            </div>
                            <button class="grwa-btn grwa-btn-sm" id="grwa-copy-hook" style="margin-top:10px">Copy URL</button>
                            <span id="grwa-copy-ok" class="grwa-ok-msg" style="display:none">&#10003; Copied!</span>
                        </div>
                    </div>
                </div>

            </div>
        </div>
        <?php
    }
}
