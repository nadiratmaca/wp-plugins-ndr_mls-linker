<?php
/**
 * Plugin Name: MSLS Dynamic Menu Linker (Production Ready)
 * Plugin URI: https://nadiratmaca/wp/plugins/ndr_mls-linker
 * Description: Multisite Language Switcher (MSLS) eklentisinin otomatik içerik altı bağlantılarını tamamen devre dışı bırakarak dil değiştirme mekanizmasını ana menüye taşır. Menü elemanlarına atanan dil sınıflarını (msls-lang-en, msls-lang-tr vb.) otomatik olarak yakalar; eğer mevcut sayfanın hedef dilde bir karşılığı varsa doğrudan o sayfanın özel URL'sine, eşleşme yoksa ilgili dilin ana sayfasına (kök site / hiyerarşisi dahil) dinamik olarak yönlendirir. [msls_page_url lang="en"] kısa kodunu destekler.
 * Version: 26.08.18.b
 * Author: Nadir Atmaca
 * Author URI: https://nadiratmaca.com
 * License: GPLv2 or later
 */

/**
 * DEĞİŞİKLİK NOTU (26.08.18.b — Claude Code, MAYDAY-Kasa):
 * v26.08.18.a canlıda Hubtrac-Tyres'te test edildi: `en=`/`tr=` linkleri
 * DÜZELDİ (ürün sayfalarının doğru dil karşılığına gidiyor, 404 yok). Ama
 * YENİ bir bulgu çıktı — bunu 26.08.18.a'nın docblock'unda zaten "izlenmeli"
 * diye not düşmüştüm, canlıda doğrulandı: bir EN ürün sayfasında `x-default`
 * hâlâ 404 veriyordu (`https://hubtrac-tyres.com/products/kis/winter-s11/`
 * gibi — `products` (EN slug) + `kis` (TR kategorisi) karışımı, aynı
 * rewrite-slug hatası ama bu kez x-default hesaplama yönünde). Sebep:
 * `filter_fix_cross_blog_cpt_links()` sadece MSLS'in ürettiği `en`/`tr`
 * dizisini düzeltiyordu; x-default'u hesaplayan `get_root_aware_default_url()`
 * hâlâ eski `switch_to_blog()+get_permalink()` yolunu kullanıyordu.
 *
 * Düzeltme: `get_root_aware_default_url()`'ün çapraz-blog dalına (mevcut
 * blog ≠ varsayılan/kök blog), `filter_fix_cross_blog_cpt_links()` ile AYNI
 * REST API çözümlemesi (`resolve_post_url_via_rest()`, aynı
 * `ndr_mls_linker_rest_fix_post_types` listesiyle — varsayılan: `product`)
 * eklendi. `page`/`post` gibi diğer tipler için davranış değişmedi.
 *
 * Canlıda doğrulanmalı: EN ürün sayfasında x-default artık TR'nin doğru
 * (`urunler/...`) URL'sine gitmeli, 404 vermemeli.
 */

/**
 * DEĞİŞİKLİK NOTU (26.08.18.a — Claude Code, MAYDAY-Kasa):
 * Hubtrac-Tyres (`hubtrac-tyres.com`) sitesinde bulundu: `product` CPT'nin
 * rewrite (URL) slug'ı TR blogda `urunler`, EN blogda `products` — birbirinden
 * FARKLI. WordPress çekirdeği, bir post type'ın rewrite kaydını sadece `init`
 * anında, o PHP isteğini İLK karşılayan sitenin bağlamında bir kere yapar;
 * `switch_to_blog()` bu kaydı YENİLEMEZ. Sonuç: MSLS'in kendi çapraz-blog
 * permalink hesaplaması (`Blog::get_permalink()`, dahili olarak
 * `switch_to_blog()+get_permalink()` kullanıyor) `product` sayfalarında hep o
 * anki isteği başlatan blogun slug'ını kullanıyor — örn. TR'de bir ürün
 * görüntülenirken EN karşılığının linki YANLIŞLIKLA `.../en/urunler/...` olarak
 * üretiliyor (doğrusu `.../en/products/...`), 404 veriyor. Sayfalar (page post
 * type) etkilenmiyor çünkü onların URL'i bir rewrite/archive kaydına değil,
 * doğrudan `post_name` hiyerarşisine dayanıyor.
 *
 * Bu, MAYDAY ekibinin DAHA ÖNCE `MAYDAY Hreflang Sync` eklentisinde
 * (`Hubtrac-Tyres-Claude/mayday-hreflang-sync/mayday-hreflang-sync.php`) tam
 * olarak aynı desende karşılaşıp çözdüğü bir WordPress çekirdek kısıtı.
 * Kanıtlanmış çözüm: `switch_to_blog()+get_permalink()`'e güvenmek yerine,
 * hedef sitenin KENDİ REST API'sine (`/wp-json/wp/v2/...`) gerçek bir HTTP
 * isteği atıp URL'i o sitenin KENDİ çalışma zamanı bağlamında (kendi rewrite
 * kayıtlarıyla) hesaplatmak — ayrı bir HTTP isteği ayrı bir PHP process'i
 * tetiklediği için orada doğru slug kullanılır. Aynı teknik burada da
 * uygulandı (`filter_fix_cross_blog_cpt_links()`), tek farkla: MAYDAY Hreflang
 * Sync hedef post'u slug'a göre ARIYORDU (post ID'yi bilmiyordu); burada MSLS
 * zaten hedef post ID'sini biliyor (`MslsOptionsPost::get_arr()`), o yüzden
 * REST API'den doğrudan ID ile (`/wp-json/wp/v2/{rest_base}/{id}`) çekiliyor —
 * slug araması gerekmiyor, belirsizlik riski yok.
 *
 * Kapsam: SADECE `apply_filters('ndr_mls_linker_rest_fix_post_types', ['product'])`
 * listesindeki post type'lar için devreye girer (varsayılan: sadece `product`);
 * `page`/`post` gibi rewrite'a bağlı olmayan tipler bu ek REST isteğinden
 * etkilenmez, performans maliyeti sadece gerçekten gerekli sayfalarda oluşur.
 * Sonuçlar site transient'inde (24 saat post-type/rest_base eşlemesi, 12 saat
 * URL) önbelleklenir.
 *
 * NOT (kapsam dışı bırakıldı, izlenmeli): Bu fonksiyon sadece MSLS'in ürettiği
 * `en`/`tr` alternate linklerini düzeltiyor. `get_root_aware_default_url()`
 * (x-default hesaplaması) da dahili olarak aynı switch_to_blog()+get_permalink()
 * tekniğini kullanıyor — teorik olarak bir EN ürün sayfası görüntülenirken
 * x-default'un TR karşılığı da aynı rewrite-slug hatasına maruz kalabilir.
 * FAZ 5 raporu bunu canlıda doğrulamadı (sadece TR taraftan test edildi, orada
 * x-default zaten aynı-blog get_permalink() kullandığı için sorunsuzdu).
 * Canlıya alındığında bir EN ürün sayfasında x-default ayrıca kontrol
 * edilmeli; sorun çıkarsa aynı REST tekniği oraya da uygulanabilir.
 */

/**
 * DEĞİŞİKLİK NOTU (26.08.17.g — Claude Code, MAYDAY-Kasa, KANITA DAYALI DÜZELTME):
 * v26.08.17.f'nin teşhis logları canlıda (Yarışmalar↔Competitions, iki test)
 * çalıştırıldı ve KESİN kanıt elde edildi — `wp-content/debug.log`:
 *
 *   1) Avada'nın global container'ı (fusion_element, post 360) GERÇEKTEN aynı
 *      istekte kendi `save_post`'unu tetikliyor — orijinal teori doğruydu.
 *      Bazı isteklerde gerçek post'tan ÖNCE, bazılarında SONRA (hatta bir
 *      testte hem önce HEM sonra) tetikleniyor; sıralama rastgele.
 *   2) Asıl hata guard'daydı: v26.08.17.e'nin `function_exists('msls_post_type')
 *      || class_exists('lloc\Msls\Admin\MetaBox')` ön-koşulu, TAM DA bu
 *      save_post tetiklemeleri sırasında YANLIŞLIKLA `false` dönüyordu — log'da
 *      HER TEK tetiklemede (hem 360 hem gerçek post için) "msls_post_type/
 *      MetaBox yok, çıkıyor" yazıyordu. Yani guard HİÇBİR ZAMAN devreye
 *      girmiyordu — MSLS'in kendi callback'i hiç sökülmüyordu, sadece normal
 *      çalışıyordu. (Kesin neden netleşmedi — muhtemelen MSLS'in admin
 *      sınıflarının bu bağlamda autoload zamanlamasıyla ilgili bir tuhaflık,
 *      ama önemli olan: bu ön-koşula GÜVENİLEMEZ.)
 *   3) Sıralama, sonucu tam olarak açıklıyor: gerçek post'un save_post'u SON
 *      sırada tetiklenirse (360→204), `Main::save()`'in blog-döngüsü her şeyi
 *      doğru üzerine yazıp kendi kendini düzeltiyor (rastgele doğru çıkıyor).
 *      Ama 360 tetiklemesi gerçek post'tan SONRA da gelirse (360→204→360),
 *      son tetikleme (360) doğru veriyi tekrar yanlış post ID'siyle eziyor —
 *      bozulma kalıcı oluyor.
 *
 * DÜZELTME: guard'daki `function_exists`/`class_exists` ön-koşulu tamamen
 * kaldırıldı. Artık sadece `get_post_type($post_id)`'nin MSLS'in ilgilendiği
 * tipler listesinde olup olmadığına bakılıyor (varsa `msls_post_type()->get()`,
 * yoksa güvenli varsayılan `['post','page']`); MSLS'in callback'ini bulma
 * döngüsü de `class_exists`+`instanceof` yerine doğrudan `get_class()` ile
 * nesne kimliğine bakıyor — nesne zaten `$wp_filter` içinde kayıtlı GERÇEK bir
 * nesne olduğu için ayrıca var olduğunu doğrulamaya gerek yok. Teşhis logları
 * (`ndr_debug_log_*`, `error_log()`) tamamen kaldırıldı — artık kalıcı
 * eklentinin bir parçası değiller (debug.log'u her istekte şişiriyorlardı).
 * Canlıda Yarışmalar↔Competitions üzerinde doğrulanmalı: art arda hem EN hem
 * TR taraftan kaydedip her seferinde karşı tarafın SAĞLAM kaldığını kontrol
 * et — bu artık şansa değil, koşula bağlı olmalı.
 */

/**
 * DEĞİŞİKLİK NOTU (26.08.17.e — Claude Code, MAYDAY-Kasa):
 * v26.08.17.d'deki save_post koruması TUTARSIZ çalıştığı canlıda tespit edildi
 * (Hakkımızda↔About Us'ta çalıştı, Yarışmalar↔Competitions'ta çalışmadı — bozulma
 * ortadan kalkmadı, sadece yön değiştirdi). Kök neden bulundu: v26.08.17.d, MSLS'in
 * nonce kontrolünü atlatmak için $_POST['msls_noncename']'i geçici siliyordu, ama
 * MSLS'in kendi Request::get_var() fonksiyonu (includes/RestApi/Request.php)
 * $_POST'u DEĞİL, PHP'nin filter_input(INPUT_POST, ...) fonksiyonunu kullanıyor —
 * bu fonksiyon PHP/SAPI'ye göre çalışma-zamanı $_POST değişikliklerini GÜVENİLİR
 * ŞEKİLDE YANSITMAZ (belgelenmiş bir PHP tuhaflığı). Bu yüzden aynı kod bazı
 * isteklerde işe yarıyor, bazılarında yaramıyordu.
 *
 * Düzeltme: artık $_POST'a dokunmuyoruz. Bunun yerine WordPress'in KENDİ hook
 * kayıt tablosunu ($wp_filter — PHP dizi manipülasyonu, filter_input'un aksine
 * %100 güvenilir) kullanarak MSLS'in save_post callback'ini, sadece MSLS'in
 * ilgilenmediği bir post tipi (Avada'nın "fusion_element" tipi gibi) için
 * tetiklendiğinde geçici olarak kancadan söküp hemen sonra geri takıyoruz.
 * Ayrıntı: guard_msls_against_cross_post_corruption_before() docblock'u.
 * Canlıda (Hakkımızda↔About Us VE Yarışmalar↔Competitions'ta) doğrulanmalı.
 */

/**
 * DEĞİŞİKLİK NOTU (26.08.17.c — Claude Code, MAYDAY-Kasa):
 * x-default hreflang çakışması giderildi. Önceki sürüm x-default'u bağımsız bir
 * wp_head (öncelik 1) çağrısıyla basıyordu; bu, MSLS'in kendi
 * Output::get_alternate_links() akışının tek-alternatif-URL durumunda ürettiği
 * KENDİ x-default'uyla çakışıyordu (MSLS GitHub kaynağı, includes/Frontend/Output.php
 * satır ~145'te doğrulandı). Sonuç: bazı sayfalarda çift x-default VE dil
 * etiketlerinin (`en`/`tr`) tamamen kaybolması — ayrıntı: ADC-T projesi
 * HREFLANG-BUG-RAPORU-NADIR.md. Düzeltme, x-default üretimini MSLS'in kendi
 * filtrelerine (`msls_output_get_alternate_links_arr`,
 * `msls_output_get_alternate_links_default`) taşıdı; artık bağımsız ikinci bir
 * üretici yok, çakışma yapısal olarak imkansız. [msls_page_url lang="en"]
 * kısa kodu ve menü linki mantığına dokunulmadı. Nadir'in onayı bekleniyor —
 * canlıda (adct.org.tr) doğrulanmadı.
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

		$notice_html  = '<br><br><div class="notice inline notice-error notice-alt" style="margin: 5px 0 0 0; padding: 10px; display: block; border-left: 4px solid #dc3232; background: #fff5f5;">';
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

		/**
		 * guard_msls_against_cross_post_corruption_before() içinde MSLS'in save_post
		 * callback'ini $wp_filter'dan geçici olarak sökerken sakladığımız bilgi
		 * (öncelik, hook id, callback dizisi) — hemen sonrasında
		 * guard_msls_against_cross_post_corruption_after() ile geri takılır.
		 *
		 * @var array{priority:int, id:string, callback:array}|null
		 */
		private $msls_metabox_removed = null;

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

			// x-default hreflang: MSLS'in KENDİ çıktı işlem hattına (Output::get_alternate_links())
			// filtre olarak takılıyoruz — bağımsız bir wp_head basımı YAPMIYORUZ, bkz. aşağıdaki
			// filter_x_default_for_multi() / filter_x_default_for_single() docblock'ları.
			add_filter( 'msls_output_get_alternate_links_arr', array( $this, 'filter_x_default_for_multi' ), 10, 1 );
			add_filter( 'msls_output_get_alternate_links_default', array( $this, 'filter_x_default_for_single' ), 10, 1 );

			// Çapraz-blog rewrite-slug çakışması düzeltmesi (örn. Hubtrac-Tyres'te
			// product CPT: TR'de "urunler", EN'de "products") — bkz.
			// filter_fix_cross_blog_cpt_links() docblock'u. Öncelik 20: x-default
			// enjeksiyonundan (öncelik 10) SONRA çalışır, aynı `msls_output_get_alternate_links_arr`
			// filtresine takılı.
			add_filter( 'msls_output_get_alternate_links_arr', array( $this, 'filter_fix_cross_blog_cpt_links' ), 20, 1 );

			// YENİ ÖZELLİK: Kısa kod tanımı [msls_page_url lang="en"]
			add_shortcode( 'msls_page_url', array( $this, 'msls_page_url_shortcode' ) );

			// MSLS'in çeviri eşleştirmesini bozan Avada/Fusion Builder global container
			// çakışmasına karşı koruma — bkz. guard_msls_against_cross_post_corruption_before()
			// docblock'u. Öncelik 1: MSLS'in kendi 'save_post' kancasından (öncelik 10) ÖNCE
			// çalışmalı. Öncelik 11: MSLS'ten HEMEN SONRA, aynı save_post tetiklemesi içinde.
			add_action( 'save_post', array( $this, 'guard_msls_against_cross_post_corruption_before' ), 1 );
			add_action( 'save_post', array( $this, 'guard_msls_against_cross_post_corruption_after' ), 11 );
		}

		/**
		 * ÇAKIŞMA DÜZELTMESİ (26.08.17.d, güçlendirildi 26.08.17.e): Canlıda gözlemlendi —
		 * bir sayfayı (örn. TR "Hakkımızda") kaydettiğinizde, o sayfa içine gömülü bir
		 * Avada/Fusion Builder global container'ı (örn. "kayan_yazi" adlı, post tipi
		 * `fusion_element`, [fusion_global id="360"] kısa koduyla eklenmiş, TR+EN'de ortak
		 * kullanılan bir öğe) da arka planda kendi `save_post` tetiklemesini yapıyor —
		 * muhtemelen Avada'nın kendi senkron/refresh mekanizması nedeniyle. MSLS'in
		 * `MetaBox::set()` fonksiyonu (kaynağı `github.com/lloc/Multisite-Language-Switcher`,
		 * `includes/Admin/MetaBox.php` ve `includes/Admin/Main.php`'den doğrulandı)
		 * `save_post`'a POST TİPİNDEN BAĞIMSIZ olarak bağlanıyor ve HANGİ post için
		 * tetiklendiğine bakmaksızın o an $_POST'ta duran (gerçekte kaydedilen asıl sayfaya
		 * ait) `msls_input_*` alanlarını okuyup çift yönlü senkronizasyon yaparken hem bu
		 * ilgisiz global container'a HEM DE (Main::save()'deki blog döngüsü nedeniyle)
		 * diğer dildeki gerçek sayfanın kendi eşleştirmesine YANLIŞ bir post ID yazabiliyor.
		 * Sonuç: bir tarafı kaydettikçe diğer tarafın çeviri eşleştirmesi bozuluyor.
		 *
		 * v26.08.17.d bunu, $_POST['post_ID'] (formda GERÇEKTEN düzenlenen sayfa) ile o an
		 * tetiklenen $post_id eşleşmiyorsa MSLS'in nonce'unu ('msls_noncename') geçici
		 * olarak $_POST'tan silerek engellemeye çalışıyordu. Bu CANLIDA TUTARSIZ çalıştığı
		 * tespit edildi (Hakkımızda↔About Us'ta işe yaradı, Yarışmalar↔Competitions'ta
		 * yaramadı — bozulma ortadan kalkmadı, sadece yön değiştirdi). Kök neden: MSLS'in
		 * nonce kontrolü (`Request::get_var()`, `includes/RestApi/Request.php`) $_POST'u
		 * DEĞİL, PHP'nin `filter_input( INPUT_POST, ... )` fonksiyonunu kullanıyor — bu,
		 * PHP/SAPI'ye göre çalışma zamanındaki $_POST değişikliklerini GÜVENİLİR ŞEKİLDE
		 * YANSITMAZ (belgelenmiş bir PHP tuhaflığı). $_POST'u silmemiz bazı isteklerde
		 * filter_input'a yansıyordu, bazılarında yansımıyordu — bu yüzden tutarsızdı.
		 *
		 * v26.08.17.e ÇÖZÜMÜ: Artık $_POST'a hiç dokunmuyoruz (filter_input güvenilmez
		 * olduğu için $_POST üzerinden MSLS'i "kandırmaya" çalışmak yapısal olarak yanlış).
		 * Bunun yerine WordPress'in KENDİ hook kayıt tablosunu (`$wp_filter` global'i — saf
		 * PHP dizi manipülasyonu, filter_input'un aksine PHP/SAPI'den bağımsız, %100
		 * güvenilir) kullanıyoruz: MSLS'in `MetaBox::set()` callback'ini, SADECE bu
		 * tetiklemedeki $post_id'nin post tipi MSLS'in zaten ilgilenmediği bir tipse (örn.
		 * `fusion_element` — canlıda doğrulandı: o post tipinin düzenleme ekranında MSLS
		 * kutusu hiç görünmüyor, yani `msls_post_type()->get()` listesinde değil) `save_post`
		 * kancasından GEÇİCİ olarak SÖKÜYORUZ, MSLS o tetiklemede hiç çalışmıyor, hemen
		 * ardından (öncelik 11) callback'i aynı önceliğe geri TAKIYORUZ. Gerçek MSLS'in
		 * ilgilendiği bir post (post/page/vb.) için bu iki fonksiyon hiçbir şey yapmaz —
		 * MSLS tamamen normal çalışır.
		 *
		 * Bulk/Quick Edit gibi $_POST şekli farklı olan senaryolarda da güvenli: kontrol
		 * SADECE post tipine bakıyor, $_POST'un tam şeklini varsaymıyor.
		 */
		public function guard_msls_against_cross_post_corruption_before( $post_id ) {
			$this->msls_metabox_removed = null;

			// v26.08.17.f teşhis loglarıyla canlıda DOĞRULANDI: Avada'nın global
			// container'ı (fusion_element, post 360) gerçekten AYNI istekte kendi
			// save_post'unu tetikliyor — bazen gerçek post'tan ÖNCE, bazen SONRA, bazen
			// her ikisi de. Önceki sürüm (26.08.17.e) burada `function_exists('msls_post_type')
			// || class_exists('lloc\Msls\Admin\MetaBox')` ön-kontrolü yapıyordu ve bu kontrol
			// tam da bu tetiklemelerde YANLIŞLIKLA false dönüyordu (nedeni netleşmedi — MSLS'in
			// admin sınıflarının bu bağlamda autoload zamanlamasıyla ilgili olabilir), guard
			// HİÇBİR ZAMAN devreye girmiyordu. Artık böyle bir ön-koşula bağlı değiliz —
			// sadece post tipine (page/post/msls_post_type() varsa onun listesine) bakıyoruz;
			// aşağıdaki söküm döngüsü de class_exists yerine doğrudan get_class() ile nesne
			// kimliğine bakıyor (zaten $wp_filter içinde kayıtlı GERÇEK bir nesne — var olduğu
			// zaten kanıtlanmış, ayrıca class_exists ile doğrulamaya gerek yok).
			$post_type = get_post_type( $post_id );
			$allowed_types = function_exists( 'msls_post_type' ) ? msls_post_type()->get() : array( 'post', 'page' );
			if ( $post_type && in_array( $post_type, $allowed_types, true ) ) {
				return; // MSLS'in gerçekten ilgilendiği bir post tipi — dokunma, normal çalışsın.
			}

			global $wp_filter;
			if ( empty( $wp_filter['save_post'] ) || ! isset( $wp_filter['save_post']->callbacks ) ) {
				return;
			}

			foreach ( $wp_filter['save_post']->callbacks as $priority => $callbacks ) {
				foreach ( $callbacks as $cb_id => $cb ) {
					$fn = isset( $cb['function'] ) ? $cb['function'] : null;
					if ( is_array( $fn ) && isset( $fn[0], $fn[1] ) && is_object( $fn[0] )
						&& 'set' === $fn[1] && 'lloc\\Msls\\Admin\\MetaBox' === get_class( $fn[0] ) ) {
						$this->msls_metabox_removed = array(
							'priority' => $priority,
							'id'       => $cb_id,
							'callback' => $cb,
						);
						unset( $wp_filter['save_post']->callbacks[ $priority ][ $cb_id ] );
						break 2;
					}
				}
			}
		}

		/**
		 * guard_msls_against_cross_post_corruption_before() ile geçici olarak kancadan
		 * sökülen MSLS callback'ini aynı önceliğe geri takar. Bkz. o fonksiyonun docblock'u.
		 */
		public function guard_msls_against_cross_post_corruption_after( $post_id ) {
			if ( null === $this->msls_metabox_removed ) {
				return;
			}

			$info                        = $this->msls_metabox_removed;
			$this->msls_metabox_removed = null;

			global $wp_filter;
			if ( empty( $wp_filter['save_post'] ) || ! isset( $wp_filter['save_post']->callbacks ) ) {
				return;
			}

			$wp_filter['save_post']->callbacks[ $info['priority'] ][ $info['id'] ] = $info['callback'];
		}

		/**
		 * ÇAKIŞMA DÜZELTMESİ (26.08.17.c): MSLS'in kendi Output::get_alternate_links()
		 * fonksiyonu (MSLS GitHub kaynağı, includes/Frontend/Output.php'den doğrulandı) iki
		 * farklı dala ayrılıyor:
		 *
		 *   1) Birden fazla blogun URL'si çözülebiliyorsa (count($arr) > 1): dil etiketlerini
		 *      (`en`, `tr` vb.) döndürür ama KENDİSİ ASLA x-default eklemez. Bu dal
		 *      `msls_output_get_alternate_links_arr` filtresinden geçer.
		 *   2) Sadece TEK bir blogun URL'si çözülebiliyorsa (count($arr) === 1): dil
		 *      etiketlerinin HİÇBİRİNİ basmadan, döngüde ilk bulduğu tek URL'yi (genelde
		 *      geçerli sayfanın kendisi — kök dile ait doğru varsayılan DEĞİL) x-default
		 *      olarak `msls_output_get_alternate_links_default` filtresinden geçirip
		 *      erken döner.
		 *
		 * Eski kod bu iki dalı hesaba katmadan, `wp_head` önceliği 1 ile HER SAYFADA
		 * kendi x-default'unu bağımsız basıyordu. 2. dala düşen sayfalarda (adct.org.tr'de
		 * EN tarafında gözlemlendi) bu, MSLS'in kendi ürettiği x-default ile çakışıp çift
		 * x-default'a yol açıyordu — ve 2. dal zaten dil etiketlerini basmadığı için
		 * `en`/`tr` etiketleri de görünürde "kayboluyordu" (aslında MSLS onları hiç
		 * üretmemişti; ikinci ayrı bir hata değil, aynı kök nedenin sonucu).
		 *
		 * Çözüm: Kendi x-default'umuzu artık MSLS'in çıktı hattının DIŞINDAN değil
		 * İÇİNDEN (bu iki filtre üzerinden) veriyoruz — bağımsız ikinci bir üretici
		 * olmadığı için çakışma yapısal olarak imkansız hale geliyor.
		 *
		 * NOT: 2. dala neden düşüldüğü (yani neden bazı sayfalarda sadece 1 blogun
		 * URL'si çözülebiliyor) bu dosyanın kapsamı dışında — muhtemelen MSLS'in kendi
		 * çeviri eşleştirme verisiyle (post meta, tek yönlü kayıt) ilgili, canlıda
		 * incelenmesi gereken ayrı bir konu. Bu düzeltme çakışmayı yapısal olarak
		 * gideriyor ve her iki dalda da doğru x-default'u garanti ediyor.
		 */

		/**
		 * MSLS birden fazla dil etiketi ürettiğinde (count > 1) x-default'u KENDİSİ hiç
		 * eklemiyor — bu filtre devreye girip kendi hesapladığımız root-aware x-default'u
		 * dizinin başına ekliyor.
		 *
		 * @param string[] $arr MSLS'in ürettiği <link rel="alternate"> etiketleri.
		 * @return string[]
		 */
		public function filter_x_default_for_multi( $arr ) {
			if ( is_admin() || ! is_array( $arr ) ) {
				return $arr;
			}

			$default_url = $this->get_root_aware_default_url();
			if ( ! $default_url ) {
				return $arr;
			}

			array_unshift(
				$arr,
				sprintf( '<link rel="alternate" href="%s" hreflang="x-default" />', esc_url( $default_url ) )
			);

			return $arr;
		}

		/**
		 * MSLS sadece TEK bir dilin URL'sini çözebildiğinde (count === 1) zaten kendi
		 * x-default'unu üretiyor, ama değeri o tek bulduğu URL — kök dile ait doğru
		 * varsayılan DEĞİL. Bu filtre MSLS'in değerini kendi root-aware hesaplamamızla
		 * DEĞİŞTİRİYOR (ekstra bir etiket EKLEMİYOR), bu yüzden ikinci bir x-default
		 * oluşmuyor.
		 *
		 * @param string $default_html MSLS'in ürettiği tek x-default <link> etiketi.
		 * @return string
		 */
		public function filter_x_default_for_single( $default_html ) {
			if ( is_admin() ) {
				return $default_html;
			}

			$default_url = $this->get_root_aware_default_url();
			if ( ! $default_url ) {
				return $default_html;
			}

			return sprintf( '<link rel="alternate" href="%s" hreflang="x-default" />', esc_url( $default_url ) );
		}

		/**
		 * Kök/varsayılan dildeki (blog 1) karşılık gelen sayfanın URL'sini hesaplar.
		 * Eski print_x_default_hreflang() fonksiyonundaki mantığın aynısı — sadece artık
		 * bağımsız basmak yerine MSLS'in kendi çıktı hattına filtre olarak bağlanıyor.
		 *
		 * DÜZELTME (26.08.18.b): Hubtrac-Tyres'te canlıda doğrulandı — v26.08.18.a
		 * `filter_fix_cross_blog_cpt_links()` ile MSLS'in ürettiği `en`/`tr` linklerini
		 * düzeltti, ama BU fonksiyon (x-default hesaplaması) hâlâ eski
		 * `switch_to_blog()+get_permalink()` yolunu kullanıyordu — EN ürün sayfasından
		 * TR'nin (kök/varsayılan) URL'sini hesaplarken aynı rewrite-slug hatasına
		 * (`urunler`/`products` karışması) düşüp 404 üretiyordu; `en`/`tr` etiketleri
		 * doğruyken sadece x-default bozuktu. Aşağıdaki `else` dalında, mevcut post'un
		 * tipi `filter_fix_cross_blog_cpt_links()` ile AYNI listedeyse (varsayılan:
		 * `product`), `get_permalink()` yerine aynı REST API çözümlemesi
		 * (`resolve_post_url_via_rest()`) kullanılıyor. `page`/`post` gibi rewrite'a
		 * bağlı olmayan tipler için davranış DEĞİŞMEDİ (hâlâ switch_to_blog+get_permalink,
		 * gereksiz REST isteği yapılmıyor).
		 *
		 * @return string|false
		 */
		private function get_root_aware_default_url() {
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
							$mapped_post_id = (int) $msls_map[ $locale ];
							$post_type      = get_post_type( $current_object_id );
							$fixable_types  = apply_filters( 'ndr_mls_linker_rest_fix_post_types', array( 'product' ) );

							if ( $post_type && in_array( $post_type, $fixable_types, true ) ) {
								// Rewrite slug'ı bloglar arası farklı olabilen bir CPT (ör. product)
								// — switch_to_blog()+get_permalink() güvenilmez, REST API kullan.
								$mapped_url = $this->resolve_post_url_via_rest( $default_blog_id, $post_type, $mapped_post_id );
							} else {
								switch_to_blog( $default_blog_id );
								$mapped_url = get_permalink( $mapped_post_id );
								restore_current_blog();
							}

							if ( $mapped_url ) {
								$default_url = $mapped_url;
							}
						}
						break;
					}
				}
			}

			return $default_url;
		}

		/**
		 * DÜZELTME (26.08.18.a): Bkz. dosyanın en üstündeki 26.08.18.a docblock'u —
		 * `product` gibi rewrite (URL) slug'ı bloglar arası FARKLI olan post
		 * type'larda, MSLS'in kendi çapraz-blog permalink hesaplaması (dahili
		 * `switch_to_blog()+get_permalink()`) yanlış slug kullanıp 404 üretiyor.
		 *
		 * Bu filtre, `msls_output_get_alternate_links_arr` çıktısındaki (MSLS'in
		 * ürettiği `<link ... hreflang="tr|en" />` etiketleri) HER satırı, SADECE
		 * mevcut post'un tipi `ndr_mls_linker_rest_fix_post_types` filtresiyle
		 * belirlenen listedeyse (varsayılan: `['product']`), hedef blogun KENDİ
		 * REST API'sinden (`/wp-json/wp/v2/{rest_base}/{post_id}`) çekilen GERÇEK
		 * `link` değeriyle değiştirir. MSLS zaten hedef post ID'sini bildiği için
		 * (`MslsOptionsPost::get_arr()`) slug aramaya gerek yok — doğrudan ID ile
		 * sorgulanıyor, MAYDAY Hreflang Sync'teki slug-arama yönteminden daha kesin.
		 *
		 * Diğer tüm post type'lar (page/post vb.) bu fonksiyonun ilk satırında
		 * elenir — ek REST isteği maliyeti SADECE gerçekten gerekli sayfalarda oluşur.
		 *
		 * @param string[] $arr MSLS'in ürettiği <link rel="alternate"> etiketleri.
		 * @return string[]
		 */
		public function filter_fix_cross_blog_cpt_links( $arr ) {
			if ( is_admin() || ! is_array( $arr ) || empty( $arr ) ) {
				return $arr;
			}

			$fixable_post_types = apply_filters( 'ndr_mls_linker_rest_fix_post_types', array( 'product' ) );

			$current_object_id = get_queried_object_id();
			if ( ! $current_object_id ) {
				return $arr;
			}

			$post_type = get_post_type( $current_object_id );
			if ( ! $post_type || ! in_array( $post_type, $fixable_post_types, true ) ) {
				return $arr;
			}

			$msls_options = lloc\Msls\MslsOptionsPost::create( $current_object_id );
			$msls_map     = method_exists( $msls_options, 'get_arr' ) ? $msls_options->get_arr() : array();
			if ( empty( $msls_map ) ) {
				return $arr;
			}

			$current_blog_id = (int) get_current_blog_id();

			foreach ( lloc\Msls\MslsBlogCollection::instance()->get() as $blog ) {
				$target_blog_id = (int) $blog->userblog_id;
				if ( $target_blog_id === $current_blog_id ) {
					continue; // Kendi blogumuz — rewrite çakışması burada söz konusu değil.
				}

				$locale = $blog->get_language();
				if ( ! isset( $msls_map[ $locale ] ) ) {
					continue;
				}

				$target_post_id = (int) $msls_map[ $locale ];
				if ( $target_post_id <= 0 ) {
					continue;
				}

				$correct_url = $this->resolve_post_url_via_rest( $target_blog_id, $post_type, $target_post_id );
				if ( ! $correct_url ) {
					continue; // REST isteği başarısız/boş döndüyse MSLS'in (yanlış olsa da) mevcut değerine dokunma.
				}

				// MSLS'in hreflang değeri kısa dil kodu (ör. "tr", "en") — bkz.
				// MSLS kaynağı includes/Frontend/Map/HrefLang.php. Aynı kısa kodu
				// kullanarak $arr içindeki ilgili satırı buluyoruz.
				$short_code = current( explode( '_', $locale ) );

				foreach ( $arr as $index => $link_html ) {
					if ( ! is_string( $link_html ) || false === strpos( $link_html, 'hreflang="' . $short_code . '"' ) ) {
						continue;
					}

					$arr[ $index ] = preg_replace(
						'/href="[^"]*"/',
						'href="' . esc_url( $correct_url ) . '"',
						$link_html,
						1
					);
					break;
				}
			}

			return $arr;
		}

		/**
		 * Bir hedef blogtaki (blog_id) belirli bir post'un GERÇEK permalink'ini,
		 * o blogun KENDİ REST API'sine gerçek bir HTTP isteği atarak çözer — bkz.
		 * filter_fix_cross_blog_cpt_links() docblock'u için gerekçe. Sonuç, site
		 * transient'inde 12 saat önbelleklenir (MAYDAY Hreflang Sync'teki aynı
		 * süreyle tutarlı).
		 *
		 * @param int    $blog_id
		 * @param string $post_type
		 * @param int    $post_id
		 * @return string Boş string = çözülemedi.
		 */
		private function resolve_post_url_via_rest( $blog_id, $post_type, $post_id ) {
			$blog_id = (int) $blog_id;
			$post_id = (int) $post_id;

			$cache_key = 'ndr_mls_rest_url_' . $blog_id . '_' . $post_type . '_' . $post_id;
			$cached    = get_site_transient( $cache_key );
			if ( false !== $cached ) {
				return $cached; // Boş string olarak önbelleklenmiş "çözülemedi" sonucu da geçerli bir dönüş.
			}

			$site = get_site( $blog_id );
			if ( ! $site ) {
				return '';
			}

			$base_url  = untrailingslashit( ( is_ssl() ? 'https://' : 'http://' ) . $site->domain . $site->path );
			$rest_base = $this->get_rest_base_for_post_type( $blog_id, $base_url, $post_type );

			$url = '';
			if ( $rest_base ) {
				$endpoint = $base_url . '/wp-json/wp/v2/' . $rest_base . '/' . $post_id;
				$response = wp_remote_get( $endpoint, array( 'timeout' => 4 ) );

				if ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ) {
					$body = json_decode( wp_remote_retrieve_body( $response ), true );
					if ( ! empty( $body['link'] ) ) {
						$url = esc_url_raw( $body['link'] );
					}
				}
			}

			set_site_transient( $cache_key, $url, 12 * HOUR_IN_SECONDS );

			return $url;
		}

		/**
		 * Bir hedef blogun `/wp-json/wp/v2/types` uç noktasından post_type => rest_base
		 * eşlemesini çeker (ör. 'product' => 'product'). 24 saat önbelheklenir.
		 *
		 * @param int    $blog_id
		 * @param string $base_url
		 * @param string $post_type
		 * @return string Boş string = bulunamadı.
		 */
		private function get_rest_base_for_post_type( $blog_id, $base_url, $post_type ) {
			$cache_key = 'ndr_mls_rest_types_' . (int) $blog_id;
			$cached    = get_site_transient( $cache_key );

			if ( ! is_array( $cached ) ) {
				$cached   = array();
				$response = wp_remote_get( $base_url . '/wp-json/wp/v2/types', array( 'timeout' => 4 ) );

				if ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ) {
					$body = json_decode( wp_remote_retrieve_body( $response ), true );
					if ( is_array( $body ) ) {
						foreach ( $body as $type_slug => $type_data ) {
							if ( ! empty( $type_data['rest_base'] ) ) {
								$cached[ $type_slug ] = $type_data['rest_base'];
							}
						}
					}
				}

				set_site_transient( $cache_key, $cached, DAY_IN_SECONDS );
			}

			return isset( $cached[ $post_type ] ) ? $cached[ $post_type ] : '';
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

			$collection = lloc\Msls\MslsBlogCollection::instance();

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
