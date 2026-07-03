<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class GRW_Renderer {

    private static $COLORS = array(
        '#4285F4','#EA4335','#34A853','#9C27B0',
        '#FF5722','#00BCD4','#FF9800','#795548',
        '#E91E63','#009688',
    );

    public static function render( $data, $opts ) {
        $id       = 'grw-' . uniqid();
        $layout   = sanitize_key( $opts['layout']        ?? 'carousel' );
        $style    = sanitize_key( $opts['card_style']    ?? 'clean' );
        $accent   = sanitize_hex_color( $opts['accent']  ?? '#1a73e8' ) ?? '#1a73e8';
        $radius   = (int)( $opts['radius']       ?? 14 );
        $minStar  = (int)( $opts['min_rating']   ?? 1 );
        $maxRev   = (int)( $opts['max_reviews']  ?? 10 );
        $sort     = sanitize_key( $opts['sort']  ?? 'newest' );
        $truncate = (int)( $opts['truncate_chars'] ?? 180 );
        $showHdr  = filter_var( $opts['show_header']    ?? true, FILTER_VALIDATE_BOOLEAN );
        $showVer  = filter_var( $opts['show_verified']  ?? true, FILTER_VALIDATE_BOOLEAN );
        $showDt   = filter_var( $opts['show_date']      ?? true, FILTER_VALIDATE_BOOLEAN );
        $showNew  = filter_var( $opts['show_new_badge'] ?? true, FILTER_VALIDATE_BOOLEAN );
        $autoSync = filter_var( $opts['auto_sync']      ?? true, FILTER_VALIDATE_BOOLEAN );
        $syncInt  = (int)( $opts['sync_interval'] ?? 3600 );
        $placeId  = sanitize_text_field( $opts['place_id'] ?? '' );

        $reviews = $data['reviews'] ?? array();
        $reviews = array_filter( $reviews, function( $r ) use ( $minStar ) {
            return (int)( $r['rating'] ) >= $minStar;
        } );
        switch ( $sort ) {
            case 'highest': usort( $reviews, function( $a, $b ) { return $b['rating'] <=> $a['rating']; } ); break;
            case 'lowest':  usort( $reviews, function( $a, $b ) { return $a['rating'] <=> $b['rating']; } ); break;
            case 'longest': usort( $reviews, function( $a, $b ) { return mb_strlen( $b['text'] ) <=> mb_strlen( $a['text'] ); } ); break;
            default:        usort( $reviews, function( $a, $b ) { return $b['time'] <=> $a['time']; } ); break;
        }
        $reviews = array_slice( array_values( $reviews ), 0, $maxRev );

        $avg   = number_format( (float)( $data['avg_rating']   ?? 0 ), 1 );
        $total = (int)( $data['total_ratings'] ?? 0 );
        $biz   = esc_html( $data['business_name'] ?? 'My Business' );
        $addr  = esc_html( $data['address']       ?? '' );

        $cfg = esc_attr( json_encode( array(
            'id'       => $id,
            'place_id' => $placeId,
            'layout'   => $layout,
            'sync'     => $autoSync,
            'interval' => $syncInt * 1000,
            'show_ver' => $showVer,
            'show_dt'  => $showDt,
            'show_new' => $showNew,
            'min_star' => $minStar,
            'max_rev'  => $maxRev,
            'sort'     => $sort,
            'truncate' => $truncate,
        ) ) );

        wp_enqueue_style(  'grw-public' );
        wp_enqueue_script( 'grw-public' );

        ob_start();
        ?>
        <div id="<?php echo esc_attr( $id ); ?>"
             class="grw grw-layout-<?php echo esc_attr( $layout ); ?> grw-style-<?php echo esc_attr( $style ); ?>"
             style="--grw-accent:<?php echo esc_attr( $accent ); ?>;--grw-radius:<?php echo $radius; ?>px"
             data-cfg="<?php echo $cfg; ?>">

            <div class="grw-bg">

                <?php if ( $showHdr ) : ?>
                <div class="grw-header">
                    <div class="grw-biz-logo"><?php echo mb_strtoupper( mb_substr( $biz, 0, 1 ) ); ?></div>
                    <div class="grw-biz-info">
                        <span class="grw-biz-name"><?php echo $biz; ?></span>
                        <?php if ( $addr ) : ?><span class="grw-biz-addr"><?php echo $addr; ?></span><?php endif; ?>
                        <div class="grw-rating-row">
                            <span class="grw-avg"><?php echo esc_html( $avg ); ?></span>
                            <?php echo self::stars( (int) round( (float) $avg ) ); ?>
                            <span class="grw-total">(<?php echo esc_html( number_format( $total ) ); ?> reviews)</span>
                        </div>
                    </div>
                    <div class="grw-g-badge"><?php echo self::google_icon( 22 ); ?><span>Google</span></div>
                    <?php if ( $autoSync ) : ?>
                    <div class="grw-live"><span class="grw-live-dot"></span><span>Live</span></div>
                    <?php endif; ?>
                </div>
                <?php endif; ?>

                <?php if ( $layout === 'carousel' ) : ?>
                    <div class="grw-carousel">
                        <div class="grw-slider">
                            <div class="grw-track">
                                <?php foreach ( $reviews as $i => $r ) : ?>
                                    <?php self::card( $r, $showVer, $showDt, $showNew, $truncate, $i ); ?>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <button class="grw-arrow grw-prev" aria-label="Previous">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round"><polyline points="15 18 9 12 15 6"/></svg>
                        </button>
                        <button class="grw-arrow grw-next" aria-label="Next">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg>
                        </button>
                        <div class="grw-dots"></div>
                    </div>
                <?php elseif ( $layout === 'grid' ) : ?>
                    <div class="grw-grid">
                        <?php foreach ( $reviews as $i => $r ) self::card( $r, $showVer, $showDt, $showNew, 0, $i ); ?>
                    </div>
                <?php elseif ( $layout === 'list' ) : ?>
                    <div class="grw-list">
                        <?php foreach ( $reviews as $i => $r ) self::card( $r, $showVer, $showDt, $showNew, 0, $i ); ?>
                    </div>
                <?php elseif ( $layout === 'masonry' ) : ?>
                    <div class="grw-masonry">
                        <?php foreach ( $reviews as $i => $r ) self::card( $r, $showVer, $showDt, $showNew, 0, $i ); ?>
                    </div>
                <?php endif; ?>

            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    public static function card( $r, $showVer, $showDt, $showNew, $truncate, $idx ) {
        $author   = $r['author'] ?? '';
        $initials = self::initials( $author );
        $color    = self::color( $author );
        $isNew    = ! empty( $r['is_new'] );
        $text     = $r['text'] ?? '';
        $short    = ( $truncate > 0 && mb_strlen( $text ) > $truncate )
                    ? mb_substr( $text, 0, $truncate ) . '…'
                    : $text;
        $needMore = $short !== $text;
        ?>
        <div class="grw-card<?php echo $isNew ? ' grw-card-new' : ''; ?>" data-idx="<?php echo (int) $idx; ?>">

            <?php if ( $isNew && $showNew ) : ?>
                <span class="grw-badge-new">New</span>
            <?php endif; ?>

            <div class="grw-card-top">
                <div class="grw-avatar" style="background:<?php echo esc_attr( $color . '22' ); ?>;color:<?php echo esc_attr( $color ); ?>">
                    <?php if ( ! empty( $r['avatar_url'] ) ) : ?>
                        <img src="<?php echo esc_url( $r['avatar_url'] ); ?>"
                             alt="<?php echo esc_attr( $author ); ?>"
                             loading="lazy"
                             onerror="this.style.display='none'">
                    <?php else : ?>
                        <?php echo esc_html( $initials ); ?>
                    <?php endif; ?>
                </div>
                <div class="grw-meta">
                    <span class="grw-author"><?php echo esc_html( $author ); ?></span>
                    <?php if ( $showDt ) : ?>
                        <span class="grw-date"><?php echo esc_html( $r['relative'] ?? '' ); ?></span>
                    <?php endif; ?>
                </div>
                <div class="grw-gico"><?php echo self::google_icon( 22 ); ?></div>
            </div>

            <div class="grw-stars-row">
                <?php echo self::stars( (int)( $r['rating'] ?? 5 ) ); ?>
                <?php if ( $showVer ) : ?>
                    <span class="grw-vtick" title="Verified Google Review">
                        <svg width="9" height="9" viewBox="0 0 24 24" fill="none">
                            <polyline points="20 6 9 17 4 12" stroke="#fff" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                    </span>
                <?php endif; ?>
            </div>

            <p class="grw-text" id="grw-txt-<?php echo esc_attr( $idx ); ?>"><?php echo esc_html( $short ); ?></p>
            <?php if ( $needMore ) : ?>
                <button class="grw-readmore"
                        data-full="<?php echo esc_attr( $text ); ?>"
                        data-short="<?php echo esc_attr( $short ); ?>"
                        data-target="grw-txt-<?php echo esc_attr( $idx ); ?>">
                    Read more
                </button>
            <?php endif; ?>

        </div>
        <?php
    }

    public static function stars( $n ) {
        $n   = max( 0, min( 5, (int) $n ) );
        $out = '';
        for ( $i = 1; $i <= 5; $i++ ) {
            $fill = $i <= $n ? '#FBB914' : '#E0E0E0';
            $out .= '<svg width="18" height="18" viewBox="0 0 24 24" class="grw-star">'
                  . '<polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2" fill="' . $fill . '" stroke="none"/>'
                  . '</svg>';
        }
        return $out;
    }

    public static function google_icon( $size = 22 ) {
        $s = (int) $size;
        return '<svg width="' . $s . '" height="' . $s . '" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">'
             . '<path d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z" fill="#4285F4"/>'
             . '<path d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z" fill="#34A853"/>'
             . '<path d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l3.66-2.84z" fill="#FBBC05"/>'
             . '<path d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z" fill="#EA4335"/>'
             . '</svg>';
    }

    private static function initials( $name ) {
        $parts = array_filter( explode( ' ', trim( $name ) ) );
        $a = mb_strtoupper( mb_substr( reset( $parts ) ?: '', 0, 1 ) );
        $b = mb_strtoupper( mb_substr( end( $parts )   ?: '', 0, 1 ) );
        return $a . ( $a !== $b ? $b : '' );
    }

    private static function color( $name ) {
        return self::$COLORS[ abs( crc32( $name ) ) % count( self::$COLORS ) ];
    }
}
