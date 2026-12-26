<?php
/**
 * Smart Navigation: the list of pages the widget may open, the words that ask
 * for each, and the finding of both from the site's own pages.
 *
 * The list is one option, smva_nav_links, edited as text on My Agent: one line
 * per page, "Label | keyword1, keyword2 | URL". Matching happens in the
 * browser (assets/widget.js), so nothing here talks to the backend.
 *
 * @package StudioMeta_Voice_AI
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

trait SMVA_Navigation {

    private static $nav_max = 50;

    // ── The list as text ────────────────────────────────────────────────────

    /**
     * Read the textarea. A line may be shorter than the full three parts:
     * "Label | URL" or a bare URL still name a page. What cannot be read is
     * handed back, never dropped without a word.
     *
     * @return array{links: array, rejected: string[]}
     */
    public function parse_nav_lines( $text ) {
        $links    = array();
        $rejected = array();
        foreach ( preg_split( '/\r\n|\r|\n/', (string) $text ) as $line ) {
            $line = trim( $line );
            if ( '' === $line ) {
                continue;
            }
            $parts = array_map( 'trim', explode( '|', $line ) );
            if ( count( $parts ) >= 3 ) {
                list( $label, $words, $url ) = $parts;
            } elseif ( 2 === count( $parts ) ) {
                list( $label, $url ) = $parts;
                $words = '';
            } else {
                // One part only counts when it is plainly an address.
                $url   = preg_match( '#^(https?://|/)\S+$#i', $line ) ? $line : '';
                $label = '';
                $words = '';
            }
            $url = $this->nav_url( $url );
            if ( '' === $url || count( $links ) >= self::$nav_max ) {
                $rejected[] = sanitize_text_field( $line );
                continue;
            }
            // Text fields only: sanitising the address as text would strip the
            // %xx codes that a Persian or Arabic permalink is made of.
            $label = sanitize_text_field( $label );
            if ( '' === $label ) {
                $slug  = basename( (string) wp_parse_url( $url, PHP_URL_PATH ) );
                $label = sanitize_text_field( str_replace( '-', ' ', rawurldecode( $slug ) ) );
            }
            if ( '' === $label ) {
                $rejected[] = sanitize_text_field( $line );
                continue;
            }
            $keywords = preg_split( '/[,;،]/u', $words );
            $keywords = array_values( array_filter( array_map( array( $this, 'nav_keyword' ), (array) $keywords ) ) );
            if ( ! $keywords ) {
                $keywords = array( $this->nav_keyword( $label ) );
            }
            $links[] = array(
                'label'    => $label,
                'keywords' => $keywords,
                'url'      => $url,
            );
        }
        return array(
            'links'    => $links,
            'rejected' => $rejected,
        );
    }

    /** "contact" and "contact-us/" are pages of this site; "example.com/x" is another. */
    private function nav_url( $url ) {
        $url = trim( (string) $url );
        if ( '' === $url ) {
            return '';
        }
        if ( ! preg_match( '#^(https?://|/|\#|\?)#i', $url ) ) {
            if ( preg_match( '#^[a-z][a-z0-9+.-]*:#i', $url ) ) {
                return '';
            }
            $url = preg_match( '#^[a-z0-9-]+(\.[a-z0-9-]+)*\.(com|net|org|io|ca|ir|co|uk|de|fr)(/|$)#i', $url ) ? 'https://' . $url : '/' . $url;
        }
        return esc_url_raw( $url, array( 'http', 'https' ) );
    }

    private function nav_keyword( $word ) {
        $word = sanitize_text_field( str_replace( array( '|', ',', '،' ), ' ', (string) $word ) );
        return trim( preg_replace( '/\s+/u', ' ', mb_strtolower( $word ) ) );
    }

    public function get_nav_links() {
        $links = json_decode( (string) get_option( 'smva_nav_links', '[]' ), true );
        return is_array( $links ) ? $links : array();
    }

    public function nav_links_text( $links = null ) {
        return implode(
            "\n",
            array_map(
                static function ( $l ) {
                    return ( $l['label'] ?? '' ) . ' | ' . implode( ', ', $l['keywords'] ?? array() ) . ' | ' . ( $l['url'] ?? '' );
                },
                null === $links ? $this->get_nav_links() : $links
            )
        );
    }

    /** Lines that could not be saved, as a sentence for the owner; '' if none. */
    public function nav_rejected_message( $rejected ) {
        if ( ! $rejected ) {
            return '';
        }
        return sprintf(
            /* translators: 1: the most pages the list holds, 2: the lines that were not saved */
            __( 'Not saved (each line needs a name and a page address, and the list holds %1$d pages): %2$s', 'studiometa-voice-ai' ),
            self::$nav_max,
            implode( ' / ', $rejected )
        );
    }

    private function store_nav_links( $links ) {
        update_option( 'smva_nav_links', wp_json_encode( array_values( $links ), JSON_UNESCAPED_UNICODE ) );
    }

    // ── Finding pages and their words ───────────────────────────────────────

    /** The same page, whether written as a path or as a full address. */
    private function nav_url_key( $url ) {
        $parts = wp_parse_url( (string) $url );
        $path  = rawurldecode( $parts['path'] ?? '' );
        return mb_strtolower( untrailingslashit( $path ) . ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' ) );
    }

    private function nav_skip_page( $post ) {
        if ( 'page' !== $post->post_type || 'publish' !== $post->post_status || '' !== $post->post_password ) {
            return true;
        }
        if ( (int) get_option( 'page_on_front' ) === (int) $post->ID || 'sample-page' === $post->post_name ) {
            return true;
        }
        // Steps of a purchase: nobody should be carried into them by a word.
        if ( function_exists( 'wc_get_page_id' ) ) {
            foreach ( array( 'cart', 'checkout', 'myaccount' ) as $step ) {
                if ( (int) wc_get_page_id( $step ) === (int) $post->ID ) {
                    return true;
                }
            }
        }
        return (bool) apply_filters( 'smva_nav_skip_page', false, $post );
    }

    /**
     * Kinds of page that visitors ask for in words the title does not use.
     * Each: what names the kind in a title or slug, then English and Persian
     * ways of asking for it.
     */
    private function nav_page_kinds() {
        return array(
            array( 'contact|get in touch|تماس|ارتباط', 'contact, get in touch, reach you', 'تماس, ارتباط با شما, ارتباط با ما' ),
            array( 'pricing|prices?|rates?|plans?|tariffs?|قیمت|تعرفه|هزینه', 'price, pricing, cost, how much, rates', 'قیمت, هزینه, تعرفه, چنده' ),
            array( 'about|who we are|درباره', 'about you, about us, who are you', 'درباره شما, درباره ما, کی هستید' ),
            array( 'services?|خدمات|سرویس', 'services, what do you offer', 'خدمات, سرویس' ),
            array( 'book|booking|appointments?|reservations?|reserve|رزرو|نوبت', 'booking, book an appointment, appointment, reservation', 'رزرو, نوبت, وقت بگیرم' ),
            array( 'faqs?|frequently asked|سوالات|سؤالات|پرسش', 'faq, common questions, frequently asked', 'سوالات متداول, سؤالات متداول, پرسش های متداول' ),
            array( 'shop|store|products?|فروشگاه|محصولات', 'shop, store, products', 'فروشگاه, محصولات' ),
            array( 'blog|news|articles?|وبلاگ|مقالات|اخبار', 'blog, articles, news', 'وبلاگ, مقالات, اخبار' ),
            array( 'portfolio|gallery|projects?|our work|نمونه|گالری|پروژه', 'portfolio, gallery, your work, projects', 'نمونه کار, گالری, پروژه' ),
            array( 'careers?|jobs?|hiring|استخدام|همکاری', 'careers, jobs, hiring', 'استخدام, همکاری' ),
            array( 'location|address|directions|find us|آدرس|نشانی', 'location, address, directions, where are you', 'آدرس, نشانی, کجا هستید' ),
            array( 'hours|ساعت', 'opening hours, working hours', 'ساعت کاری' ),
            array( 'team|staff|تیم|همکاران', 'your team, team, staff', 'تیم شما, همکاران' ),
            array( 'reviews?|testimonials?|نظرات|رضایت', 'reviews, testimonials', 'نظرات مشتریان' ),
            array( 'refunds?|returns?|مرجوع|بازگشت', 'refund, return policy', 'مرجوعی, بازگشت وجه' ),
            array( 'shipping|delivery|ارسال|تحویل', 'shipping, delivery', 'ارسال, تحویل' ),
            array( 'privacy|حریم', 'privacy policy', 'حریم خصوصی' ),
            array( 'terms|conditions|قوانین|شرایط', 'terms and conditions', 'قوانین, شرایط' ),
        );
    }

    /** One line of the list for one page. */
    public function nav_link_for_page( $post ) {
        $title = trim( wp_specialchars_decode( wp_strip_all_tags( get_the_title( $post ) ), ENT_QUOTES ) );
        $title = trim( preg_replace( '/\s+/u', ' ', html_entity_decode( $title, ENT_QUOTES, 'UTF-8' ) ) );
        $slug  = trim( str_replace( array( '-', '_' ), ' ', rawurldecode( $post->post_name ) ) );
        $slug  = preg_replace( '/\s+\d+$/', '', $slug ); // "contact-2"
        $url   = wp_make_link_relative( get_permalink( $post ) );
        if ( '' === $title || '' === $url ) {
            return null;
        }

        $persian = 'fa' === get_option( 'smva_lang', 'en' )
            || false !== strpos( (string) get_option( 'smva_extra_langs', '' ), '"fa"' )
            || preg_match( '/\p{Arabic}/u', $title );

        $words = array( $title, $slug );
        // "Our Kitchen Renovation Services" is asked for as "kitchen renovation".
        $core = trim( preg_replace( '/(?<![\p{L}\p{N}])(our|the|a|an|page|services?|صفحه|خدمات)(?![\p{L}\p{N}])/iu', ' ', $title ) );
        if ( mb_strlen( $core ) >= 4 ) {
            $words[] = $core;
        }
        $name = $title . ' ' . $slug;
        $kind = false;
        foreach ( $this->nav_page_kinds() as $k ) {
            // Persian words take endings, so only their start is held to a boundary.
            if ( preg_match( '/(?<![\p{L}\p{N}])(?:' . $k[0] . ')(?![a-z])/iu', $name ) ) {
                $kind  = true;
                $words = array_merge( $words, explode( ',', $k[1] ), $persian ? explode( ',', $k[2] ) : array() );
            }
        }

        $keywords = array();
        foreach ( $words as $word ) {
            $word = $this->nav_keyword( $word );
            // A one-letter word, or a whole sentence, asks for nothing.
            if ( mb_strlen( $word ) >= 2 && mb_strlen( $word ) <= 40 ) {
                $keywords[ $word ] = $word;
            }
        }
        if ( ! $keywords ) {
            return null;
        }

        return array(
            'label'    => trim( str_replace( '|', ' ', sanitize_text_field( $title ) ) ),
            'keywords' => array_values( array_slice( $keywords, 0, 20 ) ),
            'url'      => esc_url_raw( $url ),
            'kind'     => $kind,
        );
    }

    /**
     * $links with a line added for every published page not already in it.
     * The owner's own lines are never changed. Pages of a known kind go first,
     * so they are the ones kept if the list fills up.
     */
    private function merge_site_pages( $links ) {
        $have = array();
        foreach ( $links as $l ) {
            $have[ $this->nav_url_key( $l['url'] ?? '' ) ] = true;
        }
        $pages = get_posts(
            array(
                'post_type'        => 'page',
                'post_status'      => 'publish',
                'numberposts'      => 200,
                'orderby'          => 'menu_order title',
                'order'            => 'ASC',
                'suppress_filters' => false,
            )
        );
        $known = array();
        $other = array();
        foreach ( $pages as $page ) {
            if ( $this->nav_skip_page( $page ) ) {
                continue;
            }
            $link = $this->nav_link_for_page( $page );
            if ( ! $link || isset( $have[ $this->nav_url_key( $link['url'] ) ] ) ) {
                continue;
            }
            $kind = $link['kind'];
            unset( $link['kind'] );
            if ( $kind ) {
                $known[] = $link;
            } else {
                $other[] = $link;
            }
        }
        return array_slice( array_merge( $links, $known, $other ), 0, max( self::$nav_max, count( $links ) ) );
    }

    // ── AJAX: Find my pages ─────────────────────────────────────────────────

    public function ajax_nav_discover() {
        check_ajax_referer( 'smva_nonce', 'nonce' );
        $this->require_admin_capability();

        // Start from what is in the box, saved or not, so nothing typed is lost.
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- parse_nav_lines() sanitises each part.
        $parsed = $this->parse_nav_lines( isset( $_POST['smva_nav_links'] ) ? wp_unslash( $_POST['smva_nav_links'] ) : $this->nav_links_text() );
        $links  = $this->merge_site_pages( $parsed['links'] );
        $added  = count( $links ) - count( $parsed['links'] );
        $this->store_nav_links( $links );

        $message = $added
            /* translators: %d: how many pages were added */
            ? sprintf( _n( 'Added %d page and saved. Edit or delete any line.', 'Added %d pages and saved. Edit or delete any line.', $added, 'studiometa-voice-ai' ), $added )
            : __( 'Every published page is already on the list.', 'studiometa-voice-ai' );

        wp_send_json_success(
            array(
                // A line that could not be read stays in the box to be mended.
                'text'    => implode( "\n", array_filter( array_merge( array( $this->nav_links_text( $links ) ), $parsed['rejected'] ) ) ),
                'message' => $message,
                'warning' => $this->nav_rejected_message( $parsed['rejected'] ),
            )
        );
    }

    // ── Keeping the list up to date ─────────────────────────────────────────

    private function nav_auto() {
        return '1' === get_option( 'smva_nav_auto', '0' );
    }

    public function nav_on_status_change( $new_status, $old_status, $post ) {
        if ( 'publish' !== $new_status || 'publish' === $old_status || ! $this->nav_auto() || $this->nav_skip_page( $post ) ) {
            return;
        }
        $links = $this->get_nav_links();
        $link  = $this->nav_link_for_page( $post );
        if ( ! $link || count( $links ) >= self::$nav_max ) {
            return;
        }
        unset( $link['kind'] );
        $key = $this->nav_url_key( $link['url'] );
        foreach ( $links as $l ) {
            if ( $this->nav_url_key( $l['url'] ?? '' ) === $key ) {
                return;
            }
        }
        $links[] = $link;
        $this->store_nav_links( $links );
    }

    /** A published page is about to be trashed, deleted or unpublished: its line would lead nowhere. */
    public function nav_on_page_leaving( $post_id ) {
        $post = get_post( $post_id );
        if ( ! $post || 'page' !== $post->post_type || 'publish' !== $post->post_status || ! $this->nav_auto() ) {
            return;
        }
        $key   = $this->nav_url_key( wp_make_link_relative( get_permalink( $post ) ) );
        $links = $this->get_nav_links();
        $kept  = array_filter(
            $links,
            function ( $l ) use ( $key ) {
                return $this->nav_url_key( $l['url'] ?? '' ) !== $key;
            }
        );
        if ( count( $kept ) !== count( $links ) ) {
            $this->store_nav_links( $kept );
        }
    }

    public function nav_on_pre_update( $post_id, $data ) {
        // Trashing is handled by wp_trash_post, before the slug is changed.
        if ( isset( $data['post_status'] ) && ! in_array( $data['post_status'], array( 'publish', 'trash' ), true ) ) {
            $this->nav_on_page_leaving( $post_id );
        }
    }

    /** A published page's address changed: its line follows it. */
    public function nav_on_post_updated( $post_id, $after, $before ) {
        if ( 'page' !== $after->post_type || 'publish' !== $after->post_status || 'publish' !== $before->post_status || ! $this->nav_auto() ) {
            return;
        }
        $old = wp_make_link_relative( get_permalink( $before ) );
        $new = wp_make_link_relative( get_permalink( $after ) );
        if ( $old === $new ) {
            return;
        }
        $links   = $this->get_nav_links();
        $changed = false;
        foreach ( $links as &$l ) {
            if ( $this->nav_url_key( $l['url'] ?? '' ) === $this->nav_url_key( $old ) ) {
                $l['url'] = esc_url_raw( $new );
                $changed  = true;
            }
        }
        unset( $l );
        if ( $changed ) {
            $this->store_nav_links( $links );
        }
    }
}
