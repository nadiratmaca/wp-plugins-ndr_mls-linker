<?php
/**
 * Plugin Name:       MSLS Dynamic Menu Linker (Production Ready)
 * Plugin URI:        https://nadiratmaca/wp/plugins/ndr_mls-linker
 * Description:       Multisite Language Switcher (MSLS) eklentisinin otomatik içerik altı bağlantılarını tamamen devre dışı bırakarak dil değiştirme mekanizmasını ana menüye taşır. Menü elemanlarına atanan dil sınıflarını (msls-lang-en, msls-lang-tr vb.) otomatik olarak yakalar; eğer mevcut sayfanın hedef dilde bir karşılığı varsa doğrudan o sayfanın özel URL'sine, eşleşme yoksa ilgili dilin ana sayfasına (kök site / hiyerarşisi dahil) dinamik olarak yönlendirir. [msls_page_url lang="en"] kısa kodunu destekler.
 * Version:           26.08.17.b
 * Author:            Nadir Atmaca
 * Author URI:        https://nadiratmaca.com
 * License:           GPLv2 or later
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Doğrudan erişimi engelle
}

/**
 * Eklenti deaktif olsa bile WordPress'in bu uyarıyı eklentiler sayfasında basabilmesi için
 * kancayı sınıfın (Class) tamamen dışına, dosyanın en tepesine global olarak bağlıyoruz.
 */
add_filter( 'plugin_row_meta', 'ndr_msls_linker_check_dependency_row', 10, 4 );

function ndr_msls_linker_check_dependency_row( $plugin_meta, $plugin_file, $plugin_data, $status ) {
    if ( 'ndr_mls-linker/ndr_mls-linker.php' !== $plugin_file ) {
        return $plugin_meta;
    }

    $msls_active = class_exists( 'lloc\Msls\MslsOptionsPost' ) && class_exists( 'lloc\Msls\MslsBlogCollection' );

    if ( ! $msls_active ) {
        $install_url = network_admin_url( 'plugin-install.php?tab=plugin-information&plugin=multisite-language-switcher&TB_iframe=true&width=772&height=550' );

        $notice_html = '<br><br><div class="notice inline notice-error notice-alt" style="margin: 5px 0 0 0; padding: 10px; display: block; border-left: 4px solid #dc3232; background: #fff5f5;">';
        $notice_html .= '<p style="margin: 0 !important; padding: 0 !important; line-height: 1.6; color: #000;">';
        $notice_html .= '<strong>' . esc_html__( 'Gerekli:', 'msls-dynamic-menu' ) . '</strong> ';
        $notice_html .= '<a href="' . esc_url( $install_url ) . '" class="thickbox open-plugin-details-modal" style="font-weight:bold; text-decoration:underline;">' . esc_html__( 'Multisite Language Switcher', 'msls-dynamic-menu' ) . '</a><br>';
        $notice_html .= '<span style="color: #dc3232; font-size: 12px; font-weight: bold;">' . esc_html__( 'Gerekli eklentiler eksik ya da etkinleştirilmediğinden için bu eklenti etkinleştirilemedi.', 'msls-dynamic-menu' ) . '</span>';
        $notice_html .= '</p>';
        $notice_html .= '</div>';

        $plugin_meta[] = $notice_html;
    }

    return $plugin_meta;
}


/**
 * ------------------------------------------------------------------------
 * ANA EKLENTİ MOTORU
 * (Bu kısım sadece eklenti aktif edildiğinde ve MSLS varsa çalışır)
 * ------------------------------------------------------------------------
 */
if ( class_exists( 'lloc\Msls\MslsOptionsPost' ) && class_exists( 'lloc\Msls\MslsBlogCollection' ) ) {
    
    class Msls_Root_Aware_Menu_Engine {
        private static $instance = null;

        public static function get_instance() {
            if ( null === self::$instance ) {
                self::$instance = new self();
            }
            return self::$instance;
        }

        private function __construct() {
            add_action( 'init', array( $this, 'register_hooks' ) );
        }

        public function register_hooks() {
            // Menü manipulasyon filtresi
            add_filter( 'wp_nav_menu_objects', array( $this, 'modify_menu_links' ), 10, 2 );

            add_action( 'wp_head', array( $this, 'print_x_default_hreflang' ), 1 );
            
            // YENİ ÖZELLİK: Kısa kod tanımı [msls_page_url lang="en"]
            add_shortcode( 'msls_page_url', array( $this, 'msls_page_url_shortcode' ) );
            
        }



/**
 * MSLS varsayılan olarak x-default hreflang etiketi üretmiyor.
 * Belirsiz bir MSLS iç filtresine bağlı kalmak yerine, kendi
 * MslsOptionsPost/MslsBlogCollection erişimimizi kullanarak
 * (modify_menu_links'te de kullandığımız aynı yöntem) etiketi
 * doğrudan basıyoruz.
 */
public function print_x_default_hreflang() {
    if ( is_admin() ) {
        return;
    }

    $default_blog_id = 1; // ağdaki ana/kök site (varsayılan dil)
    $default_url     = get_home_url( $default_blog_id, '/' );

    $current_object_id = get_queried_object_id();

    if ( $current_object_id ) {
        if ( (int) get_current_blog_id() === $default_blog_id ) {
            // Zaten varsayılan dildeki siteyiz: x-default bu sayfanın kendisi olmalı,
            // ana sayfaya düşürülmemeli.
            $self_url = get_permalink( $current_object_id );
            if ( $self_url ) {
                $default_url = $self_url;
            }
        } else {
            // Başka dildeki bir siteyiz: varsayılan dildeki karşılığını bul.
            $msls_options = lloc\Msls\MslsOptionsPost::create( $current_object_id );
            $msls_map     = method_exists( $msls_options, 'get_arr' ) ? $msls_options->get_arr() : array();

            foreach ( lloc\Msls\MslsBlogCollection::instance()->get() as $blog ) {
                if ( (int) $blog->userblog_id !== $default_blog_id ) {
                    continue;
                }

                $locale = $blog->get_language();
                if ( isset( $msls_map[ $locale ] ) ) {
                    switch_to_blog( $default_blog_id );
                    $mapped_url = get_permalink( (int) $msls_map[ $locale ] );
                    restore_current_blog();

                    if ( $mapped_url ) {
                        $default_url = $mapped_url;
                    }
                }
                break;
            }
        }
    }

    printf( '<link rel="alternate" hreflang="x-default" href="%s" />' . "\n", esc_url( $default_url ) );
}























        /**
         * YENİ ÖZELLİK: İlgili dil koduna göre dinamik link dönen shortcode fonksiyonu
         */
        public function msls_page_url_shortcode( $atts ) {
            $args = shortcode_atts( array(
                'lang' => 'en', // Varsayılan hedef dil en
            ), $atts, 'msls_page_url' );

            $target_slug = sanitize_text_field( $args['lang'] );
            return $this->get_dynamic_language_url( $target_slug );
        }

        /**
         * MSLS veritabanını tarayarak hedef dile ait en doğru URL'yi çözen ortak fonksiyon
         */
        private function get_dynamic_language_url( $target_slug ) {
            $current_object_id = get_queried_object_id();
            if ( ! $current_object_id ) {
                return '';
            }

            $msls_options = lloc\Msls\MslsOptionsPost::create( $current_object_id );
            $msls_map     = method_exists( $msls_options, 'get_arr' ) ? $msls_options->get_arr() : array();
            $collection   = lloc\Msls\MslsBlogCollection::instance();

            $target_blog_id = 0;
            $target_locale  = '';

            // 1. ADIM: Hedef siteyi eklenti koleksiyonundan bul
            foreach ( $collection->get() as $blog ) {
                $site_locale = $blog->get_language();
                $short_lang  = current( explode( '_', $site_locale ) );

                if ( $short_lang === $target_slug || $site_locale === $target_slug ) {
                    $target_blog_id = (int) $blog->userblog_id; 
                    $target_locale  = $site_locale;
                    break;
                }
            }

            if ( $target_blog_id > 0 ) {
                $mapped_post_id = 0;

                // 2. ADIM: Eşleşen sayfa ID'sini çek
                if ( isset( $msls_map[ $target_locale ] ) ) {
                    $mapped_post_id = (int) $msls_map[ $target_locale ];
                } else {
                    foreach ( $msls_map as $locale_key => $post_id ) {
                        if ( 0 === strpos( $locale_key, $target_slug ) ) {
                            $mapped_post_id = (int) $post_id;
                            break;
                        }
                    }
                }

                if ( $mapped_post_id > 0 ) {
                    // DURUM A: Eşleşen sayfa URL'si
                    switch_to_blog( $target_blog_id );
                    $target_url = get_permalink( $mapped_post_id );
                    restore_current_blog();
                    return $target_url;
                } else {
                    // DURUM B: Eşleşme yoksa hedef sitenin ana sayfası (kök dizin uyumlu)
                    return get_home_url( $target_blog_id, '/' );
                }
            }

            return '';
        }

        /**
         * Menü linklerini manipüle eden fonksiyon
         */
        public function modify_menu_links( $items, $args ) {
            if ( is_admin() || empty( $items ) ) {
                return $items;
            }

            foreach ( $items as $item ) {
                $classes = $item->classes;
                if ( empty( $classes ) || ! is_array( $classes ) ) {
                    continue;
                }

                foreach ( $classes as $class ) {
                    if ( 0 === strpos( $class, 'msls-lang-' ) ) {
                        $target_slug = str_replace( 'msls-lang-', '', $class );
                        
                        // Ortak URL bulucu fonksiyonu menü elemanı için tetikliyoruz
                        $target_url = $this->get_dynamic_language_url( $target_slug );

                        if ( ! empty( $target_url ) ) {
                            $item->url = esc_url( $target_url );
                        }
                        break; 
                    }
                }
            }
            return $items;
        }
    }
    
    Msls_Root_Aware_Menu_Engine::get_instance();
}
