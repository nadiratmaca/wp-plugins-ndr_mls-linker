<?php
/**
 * Plugin Name:       MSLS Dynamic Menu Linker (Production Ready)
 * Plugin URI:        https://nadiratmaca/wp/plugins/ndr_mls-linker
 * Description:       Multisite Language Switcher (MSLS) eklentisinin otomatik içerik altı bağlantılarını tamamen devre dışı bırakarak dil değiştirme mekanizmasını ana menüye taşır. Menü elemanlarına atanan dil sınıflarını (msls-lang-en, msls-lang-tr vb.) otomatik olarak yakalar; eğer mevcut sayfanın hedef dilde bir karşılığı varsa doğrudan o sayfanın özel URL'sine, eşleşme yoksa ilgili dilin ana sayfasına (kök site / hiyerarşisi dahil) dinamik olarak yönlendirir.
 * Version:           26.06.13.a
 * Author:            Nadir Atmaca
 * Author URI:        https://nadiratmaca.com
 * License:           GPLv2 or later
 */


/**
 * https://github.com/lloc/multisite-language-switcher  eklentisine geliştime ekler. 
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Doğrudan erişimi engelle
}

class Msls_Root_Aware_Menu_Engine {

	private static $instance = null;

	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		// Tüm eklentiler yüklendikten sonra bağımlılık kontrolünü başlat
		add_action( 'plugins_loaded', array( $this, 'check_dependency' ) );
	}

	/**
	 * Bağımlılık Kontrolü: MSLS eklentisinin aktif olup olmadığını denetler.
	 */
	public function check_dependency() {
		// MSLS'in varlığını en temel iki sınıfı üzerinden doğruluyoruz
		$msls_active = class_exists( 'lloc\Msls\MslsOptionsPost' ) && class_exists( 'lloc\Msls\MslsBlogCollection' );

		if ( ! $msls_active ) {
			// Eğer MSLS aktif değilse admin panelinde uyarı göster
			add_action( 'network_admin_notices', array( $this, 'render_dependency_notice' ) );
			add_action( 'admin_notices', array( $this, 'render_dependency_notice' ) );
			return; // Filtreleri bağlamadan işlemi durdur (Sitenin çökmesini engeller)
		}

		// Bağımlılık doğrulanırsa filtreyi güvenle bağla
		add_action( 'init', array( $this, 'register_hooks' ) );
	}

	/**
	 * Admin paneli için hata mesajı arayüzü
	 */
	public function render_dependency_notice() {
		if ( current_user_can( 'manage_options' ) ) {
			?>
			<div class="notice notice-error is-dismissible">
				<p><strong><?php esc_html_e( 'MSLS Dynamic Menu Linker:', 'msls-dynamic-menu' ); ?></strong> <?php esc_html_e( 'Bu eklentinin çalışabilmesi için "Multisite Language Switcher" eklentisinin kurulu ve aktif olması gerekmektedir.', 'msls-dynamic-menu' ); ?></p>
			</div>
			<?php
		}
	}


public function register_hooks() {
    add_filter( 'wp_nav_menu_objects', array( $this, 'modify_menu_links' ), 10, 2 );
    add_filter( 'mlsl_output_get_alternate_links_arr', array( $this, 'add_x_default_hreflang' ) );
}

/**
 * MSLS varsayılan olarak x-default üretmiyor; kök/varsayılan dilin
 * URL'sini x-default olarak ekliyoruz.
 */
public function add_x_default_hreflang( $arr ) {
    if ( ! is_array( $arr ) || isset( $arr['x-default'] ) ) {
        return $arr;
    }

    $default_blog_id = 1; // ağdaki ana/kök site
    $default_url     = get_home_url( $default_blog_id, '/' );

    if ( $default_url ) {
        $arr['x-default'] = $default_url;
    }

    return $arr;
}






	

	/**
	 * Menü linklerini MSLS dahili haritasına ve Blog koleksiyonuna göre manipüle eder
	 */
	public function modify_menu_links( $items, $args ) {
		if ( is_admin() || empty( $items ) ) {
			return $items;
		}

		$current_object_id = get_queried_object_id();
		if ( ! $current_object_id ) {
			return $items;
		}

		// MSLS'in o anki yazı için oluşturduğu ham ilişki dizisini alıyoruz
		$msls_options = lloc\Msls\MslsOptionsPost::create( $current_object_id );
		$msls_map     = method_exists( $msls_options, 'get_arr' ) ? $msls_options->get_arr() : array();

		// MSLS'in hafızasındaki resmi alt site koleksiyonunu çağırıyoruz
		$collection = lloc\Msls\MslsBlogCollection::instance();

		foreach ( $items as $item ) {
			$classes = $item->classes;
			if ( empty( $classes ) || ! is_array( $classes ) ) {
				continue;
			}

			foreach ( $classes as $class ) {
				if ( 0 === strpos( $class, 'msls-lang-' ) ) {
					$target_slug = str_replace( 'msls-lang-', '', $class ); // Örn: "en" veya "tr"

					$target_blog_id = 0;
					$target_locale  = '';

					// 1. ADIM: Eklentinin kendi koleksiyonu üzerinden hedef siteyi buluyoruz
					foreach ( $collection->get() as $blog ) {
						$site_locale = $blog->get_language(); // Örn: "en_US" veya "tr_TR"
						$short_lang  = current( explode( '_', $site_locale ) ); // "en" veya "tr"

						if ( $short_lang === $target_slug || $site_locale === $target_slug ) {
							$target_blog_id = (int) $blog->userblog_id; 
							$target_locale  = $site_locale;
							break;
						}
					}

					// Eğer hedef site ağda doğrulandıysa işleme başla
					if ( $target_blog_id > 0 ) {
						$mapped_post_id = 0;

						// 2. ADIM: İlişki haritasında hedef dildeki sayfa karşılığını ara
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
							// DURUM A: Çapraz dilde eşleşen sayfa var!
							switch_to_blog( $target_blog_id );
							$target_url = get_permalink( $mapped_post_id );
							restore_current_blog();
						} else {
							// DURUM B: Eşleşme yoksa o sitenin ana sayfasına yönlendir (Kök site uyumlu)
							$target_url = get_home_url( $target_blog_id, '/' );
						}

						if ( $target_url ) {
							$item->url = esc_url( $target_url );
						}
					}
					break; 
				}
			}
		}

		return $items;
	}
}

Msls_Root_Aware_Menu_Engine::get_instance();
