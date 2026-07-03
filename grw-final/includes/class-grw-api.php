<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class GRW_API {

    private $api_key;
    private $details_url      = 'https://maps.googleapis.com/maps/api/place/details/json';
    private $autocomplete_url = 'https://maps.googleapis.com/maps/api/place/autocomplete/json';
    private $findplace_url    = 'https://maps.googleapis.com/maps/api/place/findplacefromtext/json';

    public function __construct( $api_key = '' ) {
        $this->api_key = trim( $api_key );
    }

    /* ── Extract Place ID from ANY Google Maps URL ─────────────────── */
    public static function extract_place_id( $input ) {
        $input = trim( $input );

        // 1. Direct ChIJ Place ID
        if ( preg_match( '/^ChIJ[A-Za-z0-9_\-]+$/', $input ) ) {
            return $input;
        }
        // 2. ChIJ in URL: !1sChIJ...
        if ( preg_match( '/!1s(ChIJ[^!&\s%]+)/', $input, $m ) ) {
            return urldecode( $m[1] );
        }
        // 3. place_id= query param
        if ( preg_match( '/place_id=([A-Za-z0-9_\-]+)/', $input, $m ) ) {
            return $m[1];
        }
        // 4. CID hex: !1s0xLOW:0xHIGH (directions URLs)
        if ( preg_match( '/!1s(0x[0-9a-fA-F]+:0x[0-9a-fA-F]+)/', $input, $m ) ) {
            return self::cid_to_place_id( $m[1] );
        }
        return '';
    }

    /* ── Convert CID hex to ChIJ Place ID ──────────────────────────── */
    public static function cid_to_place_id( $cid ) {
        if ( ! preg_match( '/^0x([0-9a-fA-F]+):0x([0-9a-fA-F]+)$/i', $cid, $m ) ) return '';
        $low_hex  = str_pad( $m[1], 16, '0', STR_PAD_LEFT );
        $high_hex = str_pad( $m[2], 16, '0', STR_PAD_LEFT );
        $low_bytes = $high_bytes = '';
        for ( $i = 14; $i >= 0; $i -= 2 ) {
            $low_bytes  .= chr( hexdec( substr( $low_hex,  $i, 2 ) ) );
            $high_bytes .= chr( hexdec( substr( $high_hex, $i, 2 ) ) );
        }
        $b64 = base64_encode( $low_bytes . $high_bytes );
        $b64 = str_replace( array( '+', '/' ), array( '-', '_' ), rtrim( $b64, '=' ) );
        return 'ChIJ' . $b64;
    }

    /* ── Resolve any input (URL / CID / text) to place_id + name ───── */
    public function resolve( $input ) {
        $input = trim( $input );

        // Try direct extraction first (no API needed)
        $pid = self::extract_place_id( $input );
        if ( $pid ) {
            $details = $this->fetch_name( $pid );
            return array( 'ok' => true, 'place_id' => $pid, 'place_name' => $details ?: $pid );
        }

        // Extract text from Google Maps URL
        $query = '';
        if ( preg_match( '/[?&]q=([^&]+)/', $input, $m ) ) {
            $query = urldecode( str_replace( '+', ' ', $m[1] ) );
        } elseif ( preg_match( '#/place/([^/@]+)#', $input, $m ) ) {
            $query = urldecode( str_replace( '+', ' ', $m[1] ) );
        } elseif ( strpos( $input, 'google.com' ) === false && strpos( $input, 'maps.app' ) === false ) {
            $query = $input; // Plain text input
        }

        if ( $query && $this->api_key ) {
            return $this->find_by_text( $query );
        }

        return array( 'ok' => false, 'error' => 'Could not resolve. Try pasting your Place ID (ChIJ...) directly.' );
    }

    /* ── Find Place by text string ──────────────────────────────────── */
    public function find_by_text( $text ) {
        if ( ! $this->api_key ) return array( 'ok' => false, 'error' => 'API key required.' );
        $url = add_query_arg( array(
            'input'     => urlencode( $text ),
            'inputtype' => 'textquery',
            'fields'    => 'place_id,name',
            'key'       => $this->api_key,
        ), $this->findplace_url );
        $res = wp_remote_get( $url, array( 'timeout' => 10 ) );
        if ( is_wp_error( $res ) ) return array( 'ok' => false, 'error' => 'API request failed.' );
        $data = json_decode( wp_remote_retrieve_body( $res ), true );
        $c = $data['candidates'] ?? array();
        if ( empty( $c ) ) return array( 'ok' => false, 'error' => 'No business found.' );
        return array( 'ok' => true, 'place_id' => $c[0]['place_id'], 'place_name' => $c[0]['name'] ?? $text );
    }

    /* ── Autocomplete for search box ────────────────────────────────── */
    public function autocomplete( $input ) {
        if ( ! $this->api_key ) return array();
        $url = add_query_arg( array(
            'input'    => urlencode( $input ),
            'types'    => 'establishment',
            'key'      => $this->api_key,
            'language' => 'en',
        ), $this->autocomplete_url );
        $res = wp_remote_get( $url, array( 'timeout' => 10 ) );
        if ( is_wp_error( $res ) ) return array();
        $data = json_decode( wp_remote_retrieve_body( $res ), true );
        return $data['predictions'] ?? array();
    }

    /* ── Fetch business name only (lightweight) ─────────────────────── */
    public function fetch_name( $place_id ) {
        if ( ! $this->api_key || ! $place_id ) return '';
        $url = add_query_arg( array(
            'place_id' => urlencode( $place_id ),
            'fields'   => 'name',
            'key'      => $this->api_key,
        ), $this->details_url );
        $res = wp_remote_get( $url, array( 'timeout' => 10 ) );
        if ( is_wp_error( $res ) ) return '';
        $data = json_decode( wp_remote_retrieve_body( $res ), true );
        return sanitize_text_field( $data['result']['name'] ?? '' );
    }

    /* ── Fetch full reviews ─────────────────────────────────────────── */
    public function fetch( $place_id ) {
        if ( empty( $place_id ) ) return $this->demo();

        if ( $this->api_key ) {
            $url = add_query_arg( array(
                'place_id'     => urlencode( $place_id ),
                'fields'       => 'name,rating,user_ratings_total,reviews,formatted_address',
                'key'          => $this->api_key,
                'language'     => get_locale(),
                'reviews_sort' => 'newest',
            ), $this->details_url );

            $res = wp_remote_get( $url, array( 'timeout' => 15 ) );
            if ( ! is_wp_error( $res ) ) {
                $data = json_decode( wp_remote_retrieve_body( $res ), true );
                if ( ! empty( $data['result'] ) ) {
                    return $this->parse( $data['result'] );
                }
            }
        }
        return $this->demo();
    }

    /* ── Parse Google response ──────────────────────────────────────── */
    private function parse( $r ) {
        $reviews = array();
        foreach ( $r['reviews'] ?? array() as $rev ) {
            $reviews[] = array(
                'author'     => sanitize_text_field( $rev['author_name']             ?? '' ),
                'avatar_url' => esc_url_raw( $rev['profile_photo_url']               ?? '' ),
                'rating'     => (int)( $rev['rating']                                ?? 5 ),
                'text'       => sanitize_textarea_field( $rev['text']                ?? '' ),
                'time'       => (int)( $rev['time']                                  ?? time() ),
                'relative'   => sanitize_text_field( $rev['relative_time_description']?? '' ),
                'is_new'     => ( time() - (int)( $rev['time'] ?? 0 ) ) < DAY_IN_SECONDS * 3,
            );
        }
        return array(
            'business_name' => sanitize_text_field( $r['name']                ?? '' ),
            'address'       => sanitize_text_field( $r['formatted_address']   ?? '' ),
            'avg_rating'    => (float)( $r['rating']                          ?? 0 ),
            'total_ratings' => (int)( $r['user_ratings_total']                ?? 0 ),
            'reviews'       => $reviews,
            'fetched_at'    => time(),
        );
    }

    /* ── Demo reviews (shown when no API key) ───────────────────────── */
    public function demo() {
        return array(
            'business_name' => 'Dew Clinic — Dental & Facial Aesthetics',
            'address'       => 'Valasaravakkam, Chennai, Tamil Nadu 600087',
            'avg_rating'    => 4.9,
            'total_ratings' => 284,
            'fetched_at'    => time(),
            'reviews'       => array(
                array( 'author'=>'Malar Herbals',  'avatar_url'=>'', 'rating'=>5, 'text'=>'சிகிச்சை திருப்தியாக இருந்தது, விசாரிப்பதற்காக தான் Dew Clinic ற்க்கு வந்தேன் இங்கு கிடைத்த தகவல்களும் அணுகுமுறையும் சிகிச்சை எடுத்துக்...', 'time'=>time()-DAY_IN_SECONDS*4,  'relative'=>'4 days ago',  'is_new'=>true  ),
                array( 'author'=>'Monisha Vembu',  'avatar_url'=>'', 'rating'=>5, 'text'=>'Very much satisfied. Clear work, smile designing in one day..', 'time'=>time()-DAY_IN_SECONDS*7,  'relative'=>'1 week ago',  'is_new'=>false ),
                array( 'author'=>'Rohini K',       'avatar_url'=>'', 'rating'=>5, 'text'=>'Came for dental bonding...they did very amazing work nice ambience I had lot of gaps in my teeth they fixed very nicely dr subashini did fantastic job', 'time'=>time()-DAY_IN_SECONDS*7,  'relative'=>'1 week ago',  'is_new'=>false ),
                array( 'author'=>'Rajesh Kumar',   'avatar_url'=>'', 'rating'=>5, 'text'=>'Excellent service and very professional staff. The clinic is well maintained and the doctors are highly knowledgeable. Highly recommend!', 'time'=>time()-DAY_IN_SECONDS*10, 'relative'=>'10 days ago', 'is_new'=>false ),
                array( 'author'=>'Priya Sundar',   'avatar_url'=>'', 'rating'=>5, 'text'=>'Best clinic experience I have had. The doctors are very caring and the results exceeded my expectations. Will definitely come back.', 'time'=>time()-DAY_IN_SECONDS*14, 'relative'=>'2 weeks ago', 'is_new'=>false ),
                array( 'author'=>'Arun Selvam',    'avatar_url'=>'', 'rating'=>5, 'text'=>'Great ambiance and very skilled doctors. I had a wonderful experience and noticed visible improvement within a week. Thank you!', 'time'=>time()-DAY_IN_SECONDS*18, 'relative'=>'2 weeks ago', 'is_new'=>false ),
                array( 'author'=>'Deepa Nair',     'avatar_url'=>'', 'rating'=>5, 'text'=>'Truly a 5-star experience. Clean, hygienic, and the doctors are very friendly and experienced. So happy with the treatment.', 'time'=>time()-DAY_IN_SECONDS*21, 'relative'=>'3 weeks ago', 'is_new'=>false ),
                array( 'author'=>'Karthik Murthy', 'avatar_url'=>'', 'rating'=>5, 'text'=>'Outstanding results and amazing service. The team is very professional and attentive to every detail. 100% satisfied!', 'time'=>time()-DAY_IN_SECONDS*25, 'relative'=>'3 weeks ago', 'is_new'=>false ),
                array( 'author'=>'Meena Rajan',    'avatar_url'=>'', 'rating'=>4, 'text'=>'Very good clinic with modern equipment. The consultation was thorough and the staff made me feel comfortable throughout.', 'time'=>time()-DAY_IN_SECONDS*30, 'relative'=>'1 month ago', 'is_new'=>false ),
            ),
        );
    }
}
