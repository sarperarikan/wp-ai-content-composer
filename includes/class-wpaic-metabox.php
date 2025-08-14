<?php

namespace WPAIC;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Metabox {
	public static function init () {
		// Render inline UI above the editor instead of a separate metabox
		add_action( 'edit_form_after_title', array( __CLASS__, 'render_metabox' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
	}

    public static function add_metabox () {}

	public static function enqueue_assets ( $hook ) {
		if ( 'post.php' !== $hook && 'post-new.php' !== $hook ) return;
		wp_enqueue_style( 'wpaic-admin', WPAIC_URL . 'assets/admin.css', array(), WPAIC_VERSION );
		wp_enqueue_script( 'wpaic-editor', WPAIC_URL . 'assets/editor.js', array( 'jquery' ), WPAIC_VERSION, true );
		$options = get_option( 'wpaic_options', wpaic_default_options() );
		wp_localize_script( 'wpaic-editor', 'WPAIC', array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce' => wp_create_nonce( 'wpaic_generate' ),
			'finalizeNonce' => wp_create_nonce( 'wpaic_finalize' ),
			'templates' => $options['templates'],
			'lang' => wpaic_get_active_lang(),
			'postId' => get_the_ID(),
			'i18n' => array(
				'generating' => __( 'Oluşturuluyor...', 'wp-ai-content-composer' ),
				'started' => __( 'İşlem başladı…', 'wp-ai-content-composer' ),
				'completed' => __( 'İşlem tamamlandı', 'wp-ai-content-composer' ),
				'added' => __( 'İçerik eklendi', 'wp-ai-content-composer' ),
				'failed' => __( 'İstek başarısız', 'wp-ai-content-composer' ),
				'token' => __( 'Token', 'wp-ai-content-composer' ),
				'input' => __( 'gönderildi', 'wp-ai-content-composer' ),
				'output' => __( 'harcandı', 'wp-ai-content-composer' ),
				'apiKeyMissing' => __( 'API anahtarı gerekli. Ayarlar > AI Content üzerinden ekleyin.', 'wp-ai-content-composer' ),
				'addToPost' => __( 'Yazıya ekle', 'wp-ai-content-composer' ),
				'tagsHeading' => __( 'Etiketler', 'wp-ai-content-composer' ),
				'copyTags' => __( 'Etiketleri kopyala', 'wp-ai-content-composer' ),
				'copied' => __( 'Kopyalandı', 'wp-ai-content-composer' ),
			),
		) );
	}

	public static function render_metabox ( $post ) {
		$options = get_option( 'wpaic_options', wpaic_default_options() );
		?>
		<div id="wpaic-chat" class="wpaic-chat" role="region" aria-labelledby="wpaic-chat-title">
			<div class="wpaic-chat-header">
				<strong id="wpaic-chat-title"><?php echo esc_html__( 'AI Makale Oluşturucu', 'wp-ai-content-composer' ); ?></strong>
				<div class="wpaic-chat-controls">
					<label for="wpaic-template" class="wpaic-inline-label"><?php echo esc_html__( 'Hazır Şablon', 'wp-ai-content-composer' ); ?></label>
					<select id="wpaic-template" aria-label="<?php echo esc_attr__( 'Hazır şablon seçimi', 'wp-ai-content-composer' ); ?>">
						<option value=""><?php echo esc_html__( 'Seçiniz (opsiyonel)', 'wp-ai-content-composer' ); ?></option>
						<?php if ( ! empty( $options['templates'] ) && is_array( $options['templates'] ) ) : ?>
							<?php foreach ( $options['templates'] as $idx => $tpl ) : ?>
								<option value="<?php echo esc_attr( (string) $idx ); ?>"><?php echo esc_html( $tpl['name'] ); ?></option>
							<?php endforeach; ?>
						<?php endif; ?>
					</select>
					<label for="wpaic-lang" class="wpaic-inline-label"><?php echo esc_html__( 'Dil', 'wp-ai-content-composer' ); ?></label>
					<select id="wpaic-lang">
						<option value="tr" <?php selected( $options['default_language'], 'tr' ); ?>><?php echo esc_html__( 'Türkçe', 'wp-ai-content-composer' ); ?></option>
						<option value="en" <?php selected( $options['default_language'], 'en' ); ?>><?php echo esc_html__( 'English', 'wp-ai-content-composer' ); ?></option>
					</select>
					<label for="wpaic-pro-level" class="wpaic-inline-label" style="margin-left:8px;">
						<?php echo esc_html__( 'Profesyonellik', 'wp-ai-content-composer' ); ?>
					</label>
					<select id="wpaic-pro-level">
						<option value="beginner"><?php echo esc_html__( 'Başlangıç', 'wp-ai-content-composer' ); ?></option>
						<option value="intermediate"><?php echo esc_html__( 'Orta', 'wp-ai-content-composer' ); ?></option>
						<option value="professional" selected><?php echo esc_html__( 'Profesyonel', 'wp-ai-content-composer' ); ?></option>
						<option value="expert"><?php echo esc_html__( 'Uzman', 'wp-ai-content-composer' ); ?></option>
					</select>
					<label for="wpaic-word-count" class="wpaic-inline-label" style="margin-left:8px;">
						<?php echo esc_html__( 'Sözcük sayısı', 'wp-ai-content-composer' ); ?>
					</label>
					<input type="number" id="wpaic-word-count" min="200" max="3000" step="50" value="1000" aria-label="<?php echo esc_attr__( 'Hedef sözcük sayısı', 'wp-ai-content-composer' ); ?>" />
				<label for="wpaic-word-preset" class="wpaic-inline-label" style="margin-left:8px;">
					<?php echo esc_html__( 'Hazır uzunluk', 'wp-ai-content-composer' ); ?>
				</label>
				<select id="wpaic-word-preset" aria-label="<?php echo esc_attr__( 'Hazır uzunluk seçimi', 'wp-ai-content-composer' ); ?>">
					<option value=""><?php echo esc_html__( 'Seçiniz', 'wp-ai-content-composer' ); ?></option>
					<option value="300"><?php echo esc_html__( 'Kısa (~300)', 'wp-ai-content-composer' ); ?></option>
					<option value="600"><?php echo esc_html__( 'Orta (~600)', 'wp-ai-content-composer' ); ?></option>
					<option value="1000" selected><?php echo esc_html__( 'Uzun (~1000)', 'wp-ai-content-composer' ); ?></option>
					<option value="1500"><?php echo esc_html__( 'Çok uzun (~1500)', 'wp-ai-content-composer' ); ?></option>
					<option value="2000"><?php echo esc_html__( 'Maksimum (~2000)', 'wp-ai-content-composer' ); ?></option>
				</select>
				</div>
			</div>
			<div id="wpaic-chat-messages" class="wpaic-chat-messages" aria-live="polite" aria-relevant="additions"></div>
			<div class="wpaic-output-wrap">
				<h3 class="wpaic-section-title"><?php echo esc_html__( 'AI Yanıtı', 'wp-ai-content-composer' ); ?> <span class="description"><?php echo esc_html__( '(salt okunur)', 'wp-ai-content-composer' ); ?></span></h3>
				<div id="wpaic-output" class="wpaic-output" role="region" aria-live="polite" aria-relevant="all" tabindex="0"></div>
			</div>
			<div class="wpaic-chat-actions" style="display:flex;align-items:center;gap:8px;margin-top:8px;flex-wrap:wrap;">
				<button type="button" class="button button-secondary" id="wpaic-add-to-post" disabled>
					<?php echo esc_html__( 'Yazıya ekle', 'wp-ai-content-composer' ); ?>
				</button>
				<span id="wpaic-token-preview" class="description" role="status" aria-live="polite"></span>
			</div>
			<div class="wpaic-chat-input">
				<h3 class="wpaic-section-title"><?php echo esc_html__( 'Prompt Girişi', 'wp-ai-content-composer' ); ?></h3>
				<label for="wpaic-chat-text" class="screen-reader-text"><?php echo esc_html__( 'Prompt Girişi', 'wp-ai-content-composer' ); ?></label>
				<textarea id="wpaic-chat-text" rows="2" placeholder="<?php echo esc_attr__( 'Örn: “Sürdürülebilir moda trendleri 2025”', 'wp-ai-content-composer' ); ?>"></textarea>
				<button type="button" class="button button-primary" id="wpaic-chat-send" aria-controls="wpaic-chat-messages" accesskey="g"><?php echo esc_html__( 'Gönder', 'wp-ai-content-composer' ); ?></button>
			</div>
			<div id="wpaic-status" class="wpaic-status" role="status" aria-live="polite"></div>
		</div>
		<?php
	}
}


