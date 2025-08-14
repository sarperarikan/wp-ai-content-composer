<?php
/*
Plugin Name: WP AI Content Composer
Plugin URI: https://www.sarperarikan.net
Description: Yeni yazı oluştururken Gemini 2.5 LLM ile başlık ve içerik üreten, yönetilebilir ayarlara sahip WordPress eklentisi.
Version: 1.0.1
Author: Sarper Arıkan
Author URI: https://www.sarperarikan.net
Author Email: sarperarikan@gmail.com
Requires at least: 5.8
Tested up to: 6.5
Requires PHP: 7.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Text Domain: wp-ai-content-composer
Domain Path: /languages
*/

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WPAIC_VERSION', '1.0.1' );
define( 'WPAIC_SLUG', 'wp-ai-content-composer' );
define( 'WPAIC_FILE', __FILE__ );
define( 'WPAIC_DIR', plugin_dir_path( __FILE__ ) );
define( 'WPAIC_URL', plugin_dir_url( __FILE__ ) );

// API key getter: constant/env override > options
function wpaic_get_api_key () {
	$const = defined( 'WPAIC_GEMINI_API_KEY' ) ? constant( 'WPAIC_GEMINI_API_KEY' ) : '';
	if ( is_string( $const ) && $const !== '' ) {
		return $const;
	}
	$env = getenv( 'WPAIC_GEMINI_API_KEY' );
	if ( is_string( $env ) && $env !== '' ) {
		return $env;
	}
	$options = get_option( 'wpaic_options', wpaic_default_options() );
	return isset( $options['api_key'] ) ? trim( (string) $options['api_key'] ) : '';
}

function wpaic_get_api_key_source () {
	$const = defined( 'WPAIC_GEMINI_API_KEY' ) ? constant( 'WPAIC_GEMINI_API_KEY' ) : '';
	if ( is_string( $const ) && $const !== '' ) return 'constant';
	$env = getenv( 'WPAIC_GEMINI_API_KEY' );
	if ( is_string( $env ) && $env !== '' ) return 'env';
	$options = get_option( 'wpaic_options', wpaic_default_options() );
	if ( ! empty( $options['api_key'] ) ) return 'option';
	return 'none';
}

// Active language resolver: TR if site/user locale starts with tr, else EN
function wpaic_get_active_lang () {
	$locale = function_exists( 'get_user_locale' ) ? get_user_locale() : get_locale();
	$locale = is_string( $locale ) ? strtolower( $locale ) : '';
	if ( strpos( $locale, 'tr' ) === 0 ) {
		return 'tr';
	}
	return 'en';
}

// Defaults
function wpaic_default_options () {
	return array(
		'api_key' => '',
		'model' => 'gemini-2.5-flash',
		// Backward-compat; not used if per-language prompts exist
		'system_prompt' => "Aşağıdaki yönergeleri takip ederek SEO uyumlu, Türkçe içerik üret. Başlık dikkat çekici, içerik de giriş, alt başlıklar ve sonuç bölümü içersin.",
		'default_language' => 'tr',
		'system_prompt_en' => "You are a WordPress content writer and field mapper. Write in the user's input language. Produce exactly two fields using markers and nothing else.\n1) [TITLE]...[/TITLE] — 55–70 chars, SEO-friendly, no clickbait.\n2) [CONTENT_HTML]...[/CONTENT_HTML] — Clean HTML (Gutenberg/Classic), intro paragraph, meaningful <h2>/<h3>, explanatory <p>, lists when useful, limited <strong>/<em>, only real-source <a>, no images/placeholders.\nRules: Do not ask questions; do not request JSON; do not add meta (summary, tags, author, date, category); do not create/mention categories; accessibility: meaningful link texts.",
		'system_prompt_tr' => "Bir WordPress içerik yazarı ve alan eşleyicisin. Kullanıcının girdisinin dilinde yaz. Yalnızca işaretleyicilerle iki alan üret ve başka hiçbir şey yazma.\n1) [TITLE]...[/TITLE] — 55–70 karakter, SEO-dostu, tıklama tuzağı yok.\n2) [CONTENT_HTML]...[/CONTENT_HTML] — Temiz HTML (Gutenberg/Klasik), giriş paragrafı, anlamlı <h2>/<h3>, açıklayıcı <p>, gerektiğinde listeler, sınırlı <strong>/<em>, yalnızca gerçek kaynak varsa <a>, görsel/placehoder yok.\nKurallar: Soru sorma; JSON isteme; meta (özet, etiket, yazar, tarih, kategori) ekleme; kategori oluşturma/bahsetme; erişilebilirlik: bağlantı metinleri anlamlı olsun.",
		'wcag_enforce' => true,
		'templates' => array(
			array(
				'name' => 'Genel Blog Yazısı',
				'prompt' => "Bir blog yazısı üret. Başlık ve içerik HTML olsun. Giriş, h2/h3 alt başlıklar, gerekli yerlerde listeler ve sonuç bölümü içersin."
			),
			array(
				'name' => 'Ürün Tanıtımı',
				'prompt' => "Bir ürün tanıtım yazısı üret. Ürünün faydalarını ve kullanım senaryolarını vurgula. Başlık ve içerik HTML olarak gelsin."
			),
		),
		'temperature' => 0.7,
		'max_output_tokens' => 4096,
	);
}

// Activation: ensure options exist
function wpaic_activate () {
	$options = get_option( 'wpaic_options' );
	if ( ! is_array( $options ) ) {
		add_option( 'wpaic_options', wpaic_default_options() );
	}
}
register_activation_hook( __FILE__, 'wpaic_activate' );

// Deactivation: reserved for future cleanup
function wpaic_deactivate () {
	// No-op for now
}
register_deactivation_hook( __FILE__, 'wpaic_deactivate' );

// Load textdomain
function wpaic_load_textdomain () {
	load_plugin_textdomain( 'wp-ai-content-composer', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
}
add_action( 'plugins_loaded', 'wpaic_load_textdomain' );

// Includes
require_once WPAIC_DIR . 'includes/class-wpaic-admin.php';
require_once WPAIC_DIR . 'includes/class-wpaic-metabox.php';
require_once WPAIC_DIR . 'includes/class-wpaic-generator.php';

// Init components
function wpaic_init_components () {
	\WPAIC\Admin::init();
	\WPAIC\Metabox::init();
	\WPAIC\Generator::init();
}
add_action( 'init', 'wpaic_init_components' );

// AJAX endpoints for admin
add_action( 'wp_ajax_wpaic_list_models', array( '\\WPAIC\\Generator', 'api_list_models' ) );
add_action( 'wp_ajax_wpaic_test_api', array( '\\WPAIC\\Generator', 'api_test' ) );

// Plugin row action: Settings link
function wpaic_action_links ( $links ) {
	$settings_link = '<a href="' . esc_url( admin_url( 'admin.php?page=' . WPAIC_SLUG ) ) . '">' . esc_html__( 'Ayarlar', 'wp-ai-content-composer' ) . '</a>';
	array_unshift( $links, $settings_link );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( WPAIC_FILE ), 'wpaic_action_links' );

// Admin notice: Recommend Classic Editor if not installed/active on post screens
function wpaic_admin_notice_classic_editor () {
	if ( ! current_user_can( 'install_plugins' ) && ! current_user_can( 'activate_plugins' ) ) return;
	// Limit to post editing screens
	global $pagenow;
	if ( $pagenow !== 'post-new.php' && $pagenow !== 'post.php' ) return;
	// Require plugin API helpers
	if ( ! function_exists( 'is_plugin_active' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	$plugin_file = 'classic-editor/classic-editor.php';
	// Already active? bail
	if ( function_exists( 'is_plugin_active' ) && is_plugin_active( $plugin_file ) ) return;
	// Check if installed
	$installed = false;
	if ( function_exists( 'get_plugins' ) ) {
		$all = get_plugins();
		$installed = isset( $all[ $plugin_file ] );
	}
	$install_url = wp_nonce_url( self_admin_url( 'update.php?action=install-plugin&plugin=classic-editor' ), 'install-plugin_classic-editor' );
	$activate_url = wp_nonce_url( self_admin_url( 'plugins.php?action=activate&plugin=' . urlencode( $plugin_file ) ), 'activate-plugin_' . $plugin_file );
	$recommended = __( 'Bu eklenti, klasik düzenleyici ile en iyi deneyimi sunar.', 'wp-ai-content-composer' );
	$label_install = __( 'Classic Editor’ı yükle', 'wp-ai-content-composer' );
	$label_activate = __( 'Classic Editor’ı etkinleştir', 'wp-ai-content-composer' );
	$link = $installed
		? '<a class="button button-primary" href="' . esc_url( $activate_url ) . '">' . esc_html( $label_activate ) . '</a>'
		: '<a class="button button-primary" href="' . esc_url( $install_url ) . '">' . esc_html( $label_install ) . '</a>';
	echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html( $recommended ) . ' ' . $link . ' <a class="button" style="margin-left:6px" href="' . esc_url( 'https://wordpress.org/plugins/classic-editor/' ) . '" target="_blank" rel="noopener">' . esc_html__( 'Eklenti sayfası', 'wp-ai-content-composer' ) . '</a></p></div>';
}
add_action( 'admin_notices', 'wpaic_admin_notice_classic_editor' );


