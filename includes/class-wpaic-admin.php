<?php

namespace WPAIC;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Admin {
	public static function init () {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
	}

	public static function enqueue_assets ( $hook ) {
		if ( $hook === 'toplevel_page_' . WPAIC_SLUG ) {
			wp_enqueue_style( 'wpaic-admin', WPAIC_URL . 'assets/admin.css', array(), WPAIC_VERSION );
		}
	}

	public static function register_menu () {
		add_menu_page(
			__( 'WP AI Content Composer', 'wp-ai-content-composer' ),
			__( 'AI Content', 'wp-ai-content-composer' ),
			'manage_options',
			WPAIC_SLUG,
			array( __CLASS__, 'render_settings_page' ),
			'dashicons-edit-large'
		);
	}

	public static function register_settings () {
		register_setting( 'wpaic_options_group', 'wpaic_options', array(
			'type' => 'array',
			'sanitize_callback' => array( __CLASS__, 'sanitize_options' ),
			'default' => wpaic_default_options(),
		) );

		// Section: API & Model
		add_settings_section(
			'wpaic_api_section',
			__( 'Gemini API Ayarları', 'wp-ai-content-composer' ),
			'__return_false',
			WPAIC_SLUG
		);

		add_settings_field(
			'api_key',
			__( 'API Key', 'wp-ai-content-composer' ),
			array( __CLASS__, 'field_api_key' ),
			WPAIC_SLUG,
			'wpaic_api_section'
		);

		add_settings_field(
			'api_key_source',
			__( 'API Key Kaynağı', 'wp-ai-content-composer' ),
			array( __CLASS__, 'field_api_key_source' ),
			WPAIC_SLUG,
			'wpaic_api_section'
		);

		add_settings_field(
			'model',
			__( 'Model', 'wp-ai-content-composer' ),
			array( __CLASS__, 'field_model' ),
			WPAIC_SLUG,
			'wpaic_api_section'
		);

		add_settings_field(
			'temperature',
			__( 'Temperature', 'wp-ai-content-composer' ),
			array( __CLASS__, 'field_temperature' ),
			WPAIC_SLUG,
			'wpaic_api_section'
		);

		add_settings_field(
			'max_output_tokens',
			__( 'Max Output Tokens', 'wp-ai-content-composer' ),
			array( __CLASS__, 'field_max_tokens' ),
			WPAIC_SLUG,
			'wpaic_api_section'
		);

		// Section: Prompts & Language
		add_settings_section(
			'wpaic_prompt_section',
			__( 'Sistem Promptu ve Dil', 'wp-ai-content-composer' ),
			'__return_false',
			WPAIC_SLUG
		);

		add_settings_field(
			'default_language',
			__( 'Varsayılan Dil', 'wp-ai-content-composer' ),
			array( __CLASS__, 'field_default_language' ),
			WPAIC_SLUG,
			'wpaic_prompt_section'
		);

		add_settings_field(
			'wcag_enforce',
			__( 'WCAG Uygula', 'wp-ai-content-composer' ),
			array( __CLASS__, 'field_wcag_enforce' ),
			WPAIC_SLUG,
			'wpaic_prompt_section'
		);

		add_settings_field(
			'system_prompt_tr',
			__( 'System Prompt (TR)', 'wp-ai-content-composer' ),
			array( __CLASS__, 'field_system_prompt_tr' ),
			WPAIC_SLUG,
			'wpaic_prompt_section'
		);

		add_settings_field(
			'system_prompt_en',
			__( 'System Prompt (EN)', 'wp-ai-content-composer' ),
			array( __CLASS__, 'field_system_prompt_en' ),
			WPAIC_SLUG,
			'wpaic_prompt_section'
		);

		// Section: Templates
		add_settings_section(
			'wpaic_templates_section',
			__( 'Hazır Şablonlar', 'wp-ai-content-composer' ),
			'__return_false',
			WPAIC_SLUG
		);

		add_settings_field(
			'templates',
			__( 'Şablonlar', 'wp-ai-content-composer' ),
			array( __CLASS__, 'field_templates' ),
			WPAIC_SLUG,
			'wpaic_templates_section'
		);
	}

	public static function sanitize_options ( $input ) {
		$defaults = wpaic_default_options();
		$output = is_array( $input ) ? $input : array();

		$output['api_key'] = isset( $input['api_key'] ) ? sanitize_text_field( $input['api_key'] ) : $defaults['api_key'];
		$output['model'] = isset( $input['model'] ) ? sanitize_text_field( $input['model'] ) : $defaults['model'];
		$output['system_prompt'] = isset( $input['system_prompt'] ) ? wp_kses_post( $input['system_prompt'] ) : $defaults['system_prompt'];
		$output['default_language'] = isset( $input['default_language'] ) && in_array( $input['default_language'], array( 'tr', 'en' ), true ) ? $input['default_language'] : $defaults['default_language'];
		$output['wcag_enforce'] = isset( $input['wcag_enforce'] ) ? (bool) $input['wcag_enforce'] : $defaults['wcag_enforce'];
		$output['system_prompt_tr'] = isset( $input['system_prompt_tr'] ) ? wp_kses_post( $input['system_prompt_tr'] ) : $defaults['system_prompt_tr'];
		$output['system_prompt_en'] = isset( $input['system_prompt_en'] ) ? wp_kses_post( $input['system_prompt_en'] ) : $defaults['system_prompt_en'];
		$output['temperature'] = isset( $input['temperature'] ) ? floatval( $input['temperature'] ) : $defaults['temperature'];
		$output['max_output_tokens'] = isset( $input['max_output_tokens'] ) ? intval( $input['max_output_tokens'] ) : $defaults['max_output_tokens'];

		$templates = array();
		if ( isset( $input['templates'] ) && is_array( $input['templates'] ) ) {
			foreach ( $input['templates'] as $tpl ) {
				$name = isset( $tpl['name'] ) ? sanitize_text_field( $tpl['name'] ) : '';
				$prompt = isset( $tpl['prompt'] ) ? wp_kses_post( $tpl['prompt'] ) : '';
				if ( $name !== '' && $prompt !== '' ) {
					$templates[] = array( 'name' => $name, 'prompt' => $prompt );
				}
			}
		}
		$output['templates'] = ! empty( $templates ) ? $templates : $defaults['templates'];

		return $output;
	}

	public static function render_settings_page () {
		$options = get_option( 'wpaic_options', wpaic_default_options() );
		?>
		<div class="wrap" id="wpaic-settings" role="region" aria-labelledby="wpaic-settings-title">
			<h1 id="wpaic-settings-title"><?php echo esc_html__( 'WP AI Content Composer', 'wp-ai-content-composer' ); ?></h1>
			<div class="wpaic-tabs" role="tablist" aria-label="<?php echo esc_attr__( 'Ayar Sekmeleri', 'wp-ai-content-composer' ); ?>">
				<button type="button" role="tab" aria-selected="true" aria-controls="wpaic-tab-model" id="wpaic-tab-model-btn" class="wpaic-tab"><?php echo esc_html__( 'Model', 'wp-ai-content-composer' ); ?></button>
				<button type="button" role="tab" aria-selected="false" aria-controls="wpaic-tab-ui" id="wpaic-tab-ui-btn" class="wpaic-tab"><?php echo esc_html__( 'Arayüz', 'wp-ai-content-composer' ); ?></button>
				<button type="button" role="tab" aria-selected="false" aria-controls="wpaic-tab-guide" id="wpaic-tab-guide-btn" class="wpaic-tab"><?php echo esc_html__( 'Kullanım Kılavuzu', 'wp-ai-content-composer' ); ?></button>
			</div>
			<form method="post" action="options.php">
				<?php settings_fields( 'wpaic_options_group' ); ?>
				<div id="wpaic-tab-model" role="tabpanel" tabindex="0" aria-labelledby="wpaic-tab-model-btn" class="wpaic-tabpanel is-active">
					<h2><?php echo esc_html__( 'Gemini API Ayarları', 'wp-ai-content-composer' ); ?></h2>
					<table class="form-table"><tbody>
						<?php do_settings_fields( WPAIC_SLUG, 'wpaic_api_section' ); ?>
					</tbody></table>
				</div>
				<div id="wpaic-tab-ui" role="tabpanel" tabindex="0" aria-labelledby="wpaic-tab-ui-btn" class="wpaic-tabpanel" hidden>
					<h2><?php echo esc_html__( 'Sistem Promptu ve Dil', 'wp-ai-content-composer' ); ?></h2>
					<table class="form-table"><tbody>
						<?php do_settings_fields( WPAIC_SLUG, 'wpaic_prompt_section' ); ?>
					</tbody></table>
					<h2><?php echo esc_html__( 'Hazır Şablonlar', 'wp-ai-content-composer' ); ?></h2>
					<table class="form-table"><tbody>
						<?php do_settings_fields( WPAIC_SLUG, 'wpaic_templates_section' ); ?>
					</tbody></table>
				</div>
				<div id="wpaic-tab-guide" role="tabpanel" tabindex="0" aria-labelledby="wpaic-tab-guide-btn" class="wpaic-tabpanel" hidden>
					<h2><?php echo esc_html__( 'Kullanım Kılavuzu (TR)', 'wp-ai-content-composer' ); ?></h2>
					<ol>
						<li><?php echo esc_html__( 'Ayarlar → AI Content menüsünden Google Gemini API anahtarınızı girin veya wp-config.php / ortam değişkeni ile tanımlayın (WPAIC_GEMINI_API_KEY).', 'wp-ai-content-composer' ); ?></li>
						<li><?php echo esc_html__( 'Model, temperature ve token sınırını belirleyin. Gerekirse sistem promptlarını (TR/EN) özelleştirin.', 'wp-ai-content-composer' ); ?></li>
					<li><?php echo esc_html__( 'Yeni Yazı ekranında AI sohbet kutusuna promptunuzu yazın veya bir hazır şablon seçip gönderin. Başlık ve içerik döndüğünde “Yazıya ekle” ile içeriği ekleyin. İsterseniz “Anahtar sözcük oluştur” ile etiketleri otomatik üretin.', 'wp-ai-content-composer' ); ?></li>
					<li><?php echo esc_html__( 'Artık JSON değişken alanı yok. Şablonlar serbest metin promptlarıdır ve ek bir giriş gerektirmez.', 'wp-ai-content-composer' ); ?></li>
						<li><?php echo esc_html__( 'Sorun giderme: Ayarlarda “API Test” ile doğrulayın. “not valid” hatası için anahtarınızı yeniden kopyalayın veya sabit/ENV üzerinden geçmeyi deneyin.', 'wp-ai-content-composer' ); ?></li>
					</ol>
					<p><strong><?php echo esc_html__( 'Geliştirici', 'wp-ai-content-composer' ); ?></strong>: <a href="https://www.sarperarikan.net" target="_blank" rel="noopener">Sarper Arıkan</a> – <a href="mailto:sarperarikan@gmail.com">sarperarikan@gmail.com</a></p>

					<h2><?php echo esc_html__( 'Usage Guide (EN)', 'wp-ai-content-composer' ); ?></h2>
					<ol>
						<li><?php echo esc_html__( 'Go to Settings → AI Content and provide your Google Gemini API key, or define it via wp-config.php / environment variable (WPAIC_GEMINI_API_KEY).', 'wp-ai-content-composer' ); ?></li>
						<li><?php echo esc_html__( 'Choose model, temperature, and token limit. Customize system prompts (TR/EN) if needed.', 'wp-ai-content-composer' ); ?></li>
					<li><?php echo esc_html__( 'In the Add New Post screen, use the AI chat box: type your prompt or select a ready-made template, then send. When results arrive, click “Add to post”. Optionally click “Generate keywords” to auto-create tags.', 'wp-ai-content-composer' ); ?></li>
					<li><?php echo esc_html__( 'The JSON variables field was removed. Templates are free-form prompts and need no extra input.', 'wp-ai-content-composer' ); ?></li>
						<li><?php echo esc_html__( 'Troubleshooting: Use “API Test”. For “not valid” errors, re-copy your key or try constant/ENV overrides.', 'wp-ai-content-composer' ); ?></li>
					</ol>
					<p><strong><?php echo esc_html__( 'Developer', 'wp-ai-content-composer' ); ?></strong>: <a href="https://www.sarperarikan.net" target="_blank" rel="noopener">Sarper Arıkan</a> – <a href="mailto:sarperarikan@gmail.com">sarperarikan@gmail.com</a></p>
				</div>
				<?php submit_button(); ?>
			</form>
		</div>
		<script>
		(function(){
			const modelBtn = document.getElementById('wpaic-tab-model-btn')
			const uiBtn = document.getElementById('wpaic-tab-ui-btn')
			const guideBtn = document.getElementById('wpaic-tab-guide-btn')
			const modelPanel = document.getElementById('wpaic-tab-model')
			const uiPanel = document.getElementById('wpaic-tab-ui')
			const guidePanel = document.getElementById('wpaic-tab-guide')
			function activate(tab){
				const map = {
					model: { btn: modelBtn, panel: modelPanel },
					ui: { btn: uiBtn, panel: uiPanel },
					guide: { btn: guideBtn, panel: guidePanel },
				}
				Object.keys(map).forEach(function(key){
					const isActive = key === tab
					map[key].btn?.setAttribute('aria-selected', isActive ? 'true' : 'false')
					map[key].panel.hidden = !isActive
					map[key].panel.classList.toggle('is-active', isActive)
					if (isActive) { map[key].panel.focus() }
				})
			}
			modelBtn.addEventListener('click', function(){ activate('model') })
			uiBtn.addEventListener('click', function(){ activate('ui') })
			guideBtn.addEventListener('click', function(){ activate('guide') })
		})()
		</script>
		<?php
	}

	public static function field_api_key () {
		$options = get_option( 'wpaic_options', wpaic_default_options() );
		$value = isset( $options['api_key'] ) ? esc_attr( $options['api_key'] ) : '';
		printf( '<input type="password" name="wpaic_options[api_key]" value="%s" class="regular-text" placeholder="AIza..." aria-label="%s" />', $value, esc_attr__( 'API Key', 'wp-ai-content-composer' ) );
	}

	public static function field_api_key_source () {
		$const = defined( 'WPAIC_GEMINI_API_KEY' ) && constant( 'WPAIC_GEMINI_API_KEY' ) ? 'yes' : 'no';
		$env = getenv( 'WPAIC_GEMINI_API_KEY' ) ? 'yes' : 'no';
		$status = sprintf(
			'<ul style="margin:.5em 0;">
				<li>%s: <code>WPAIC_GEMINI_API_KEY</code> %s</li>
				<li>%s: <code>WPAIC_GEMINI_API_KEY</code> %s</li>
				<li>%s</li>
			</ul>',
			esc_html__( 'Sabit (wp-config.php)', 'wp-ai-content-composer' ),
			esc_html( $const === 'yes' ? __( 'tanımlı', 'wp-ai-content-composer' ) : __( 'tanımlı değil', 'wp-ai-content-composer' ) ),
			esc_html__( 'Ortam değişkeni', 'wp-ai-content-composer' ),
			esc_html( $env === 'yes' ? __( 'tanımlı', 'wp-ai-content-composer' ) : __( 'tanımlı değil', 'wp-ai-content-composer' ) ),
			esc_html__( 'Not: Varsa sabit > ortam > ayar öncelik sırasıyla kullanılır.', 'wp-ai-content-composer' )
		);
		echo $status; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	public static function field_model () {
		$options = get_option( 'wpaic_options', wpaic_default_options() );
		$value = isset( $options['model'] ) ? esc_attr( $options['model'] ) : 'gemini-2.5-flash';
		?>
		<select name="wpaic_options[model]" aria-label="<?php echo esc_attr__( 'Model seçimi', 'wp-ai-content-composer' ); ?>">
			<option value="<?php echo esc_attr( $value ); ?>" selected><?php echo esc_html( $value ?: 'gemini-2.5-flash' ); ?></option>
		</select>
		<button type="button" class="button" id="wpaic-refresh-models" aria-label="<?php echo esc_attr__( 'Dil modellerini yenile', 'wp-ai-content-composer' ); ?>"><?php echo esc_html__( 'Dil modellerini yenile', 'wp-ai-content-composer' ); ?></button>
		<button type="button" class="button" id="wpaic-test-api" aria-label="<?php echo esc_attr__( 'API test et', 'wp-ai-content-composer' ); ?>"><?php echo esc_html__( 'API Test', 'wp-ai-content-composer' ); ?></button>
		<p id="wpaic-model-status" class="description" role="status" aria-live="polite"></p>
		<p id="wpaic-model-meta" class="description"></p>
		<p class="description"><?php echo esc_html__( 'GenerateContent destekli mevcut dil modelleri listelenir. "Dil modellerini yenile" ile API’den güncel liste çekilir.', 'wp-ai-content-composer' ); ?></p>
		<script>
		(function(){
			const status = document.getElementById('wpaic-model-status')
			const meta = document.getElementById('wpaic-model-meta')
			const refreshBtn = document.getElementById('wpaic-refresh-models')
			const testBtn = document.getElementById('wpaic-test-api')
			const select = document.querySelector('select[name="wpaic_options[model]"]')
			function setStatus(t){ if(status) status.textContent = t }
			function setMeta(t){ if(meta) meta.textContent = t }
			function fetchModels(force){
				const started = new Date()
				setStatus('<?php echo esc_js( __( 'Dil modelleri yükleniyor...', 'wp-ai-content-composer' ) ); ?>')
				const originalBtnText = refreshBtn?.textContent || ''
				if (refreshBtn){ refreshBtn.disabled = true; refreshBtn.textContent = '<?php echo esc_js( __( 'Yenileniyor…', 'wp-ai-content-composer' ) ); ?>' }
				const body = new URLSearchParams({action:'wpaic_list_models', nonce:'<?php echo esc_js( wp_create_nonce( 'wpaic_models' ) ); ?>'})
				if (force === true) body.set('force','1')
				window.fetch(ajaxurl, {method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'}, body}).then(r=>r.json()).then(data=>{
					if(!data.success) throw new Error((data && data.data && data.data.message) || '<?php echo esc_js( __( 'Hata', 'wp-ai-content-composer' ) ); ?>')
					const current = select?.value || ''
					select.innerHTML=''
					data.data.models.forEach(function(m){
						const opt=document.createElement('option');opt.value=m;opt.textContent=m;select.appendChild(opt)
					})
					// Restore selection if still present; else keep first
					if(current){
						const found = Array.from(select.options).some(o=>o.value===current)
						if(found) select.value=current
					}
					const elapsed = (new Date().getTime() - started.getTime())/1000
					setStatus('<?php echo esc_js( __( 'Dil modelleri listelendi', 'wp-ai-content-composer' ) ); ?>' + (data.data.cached ? ' (cache)' : ''))
					setMeta('' + data.data.models.length + ' model • ' + (data.data.cached ? '<?php echo esc_js( __( 'önbellekten', 'wp-ai-content-composer' ) ); ?>' : '<?php echo esc_js( __( 'API’den', 'wp-ai-content-composer' ) ); ?>') + ' • ~' + elapsed.toFixed(1) + 's')
					if (refreshBtn){ refreshBtn.textContent = '<?php echo esc_js( __( 'Yenilendi', 'wp-ai-content-composer' ) ); ?>'; setTimeout(function(){ refreshBtn.textContent = originalBtnText; refreshBtn.disabled = false }, 1200) }
				}).catch(e=>{ setStatus(e && e.message ? e.message : String(e)) })
			}
			refreshBtn?.addEventListener('click', function(){ fetchModels(true) })
			testBtn?.addEventListener('click', function(){
				setStatus('<?php echo esc_js( __( 'API test ediliyor...', 'wp-ai-content-composer' ) ); ?>')
				window.fetch(ajaxurl, {method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'}, body:new URLSearchParams({action:'wpaic_test_api', nonce:'<?php echo esc_js( wp_create_nonce( 'wpaic_test' ) ); ?>'})}).then(r=>r.json()).then(data=>{
					if(!data.success) throw new Error(data.data?.message||'<?php echo esc_js( __( 'Hata', 'wp-ai-content-composer' ) ); ?>')
					setStatus('<?php echo esc_js( __( 'API testi başarılı', 'wp-ai-content-composer' ) ); ?>')
				}).catch(e=>{ setStatus(e.message) })
			})
			// Auto-fetch on load (after user saved API key)
			if (document.readyState === 'loading') {
				document.addEventListener('DOMContentLoaded', function(){ fetchModels(false) })
			} else {
				fetchModels(false)
			}
		})()
		</script>
		<?php
	}

	public static function field_temperature () {
		$options = get_option( 'wpaic_options', wpaic_default_options() );
		$value = isset( $options['temperature'] ) ? floatval( $options['temperature'] ) : 0.7;
		printf( '<input type="number" step="0.1" min="0" max="2" name="wpaic_options[temperature]" value="%s" aria-label="%s" />', esc_attr( $value ), esc_attr__( 'Temperature', 'wp-ai-content-composer' ) );
	}

	public static function field_max_tokens () {
		$options = get_option( 'wpaic_options', wpaic_default_options() );
		$value = isset( $options['max_output_tokens'] ) ? intval( $options['max_output_tokens'] ) : 2048;
		printf( '<input type="number" min="1" max="8192" name="wpaic_options[max_output_tokens]" value="%s" aria-label="%s" />', esc_attr( $value ), esc_attr__( 'Max Output Tokens', 'wp-ai-content-composer' ) );
	}

	public static function field_system_prompt () {
		$options = get_option( 'wpaic_options', wpaic_default_options() );
		$value = isset( $options['system_prompt'] ) ? esc_textarea( $options['system_prompt'] ) : '';
		printf( '<textarea name="wpaic_options[system_prompt]" rows="6" class="large-text" aria-label="%s">%s</textarea>', esc_attr__( 'System Prompt', 'wp-ai-content-composer' ), $value );
	}

	public static function field_default_language () {
		$options = get_option( 'wpaic_options', wpaic_default_options() );
		$value = isset( $options['default_language'] ) ? $options['default_language'] : 'tr';
		?>
		<select name="wpaic_options[default_language]" aria-label="<?php echo esc_attr__( 'Varsayılan dil', 'wp-ai-content-composer' ); ?>">
			<option value="tr" <?php selected( $value, 'tr' ); ?>><?php echo esc_html__( 'Türkçe', 'wp-ai-content-composer' ); ?></option>
			<option value="en" <?php selected( $value, 'en' ); ?>><?php echo esc_html__( 'English', 'wp-ai-content-composer' ); ?></option>
		</select>
		<?php
	}

	public static function field_wcag_enforce () {
		$options = get_option( 'wpaic_options', wpaic_default_options() );
		$checked = ! empty( $options['wcag_enforce'] );
		?>
		<label>
			<input type="checkbox" name="wpaic_options[wcag_enforce]" value="1" <?php checked( $checked ); ?> />
			<span><?php echo esc_html__( 'WCAG erişilebilirlik yönergelerini sistem promptuna uygula', 'wp-ai-content-composer' ); ?></span>
		</label>
		<?php
	}

	public static function field_system_prompt_tr () {
		$options = get_option( 'wpaic_options', wpaic_default_options() );
		$value = isset( $options['system_prompt_tr'] ) ? esc_textarea( $options['system_prompt_tr'] ) : '';
		printf( '<textarea name="wpaic_options[system_prompt_tr]" rows="6" class="large-text" aria-label="%s">%s</textarea>', esc_attr__( 'System Prompt Türkçe', 'wp-ai-content-composer' ), $value );
	}

	public static function field_system_prompt_en () {
		$options = get_option( 'wpaic_options', wpaic_default_options() );
		$value = isset( $options['system_prompt_en'] ) ? esc_textarea( $options['system_prompt_en'] ) : '';
		printf( '<textarea name="wpaic_options[system_prompt_en]" rows="6" class="large-text" aria-label="%s">%s</textarea>', esc_attr__( 'System Prompt English', 'wp-ai-content-composer' ), $value );
	}

	public static function field_templates () {
		$options = get_option( 'wpaic_options', wpaic_default_options() );
		$templates = isset( $options['templates'] ) && is_array( $options['templates'] ) ? $options['templates'] : array();
		?>
		<div id="wpaic-templates">
			<?php foreach ( $templates as $index => $tpl ) : ?>
				<div class="wpaic-template-item" style="margin-bottom:12px;border:1px solid #ccd0d4;padding:12px;">
					<p>
						<label><?php echo esc_html__( 'Ad', 'wp-ai-content-composer' ); ?></label><br />
						<input type="text" name="wpaic_options[templates][<?php echo esc_attr( $index ); ?>][name]" value="<?php echo esc_attr( $tpl['name'] ); ?>" class="regular-text" />
					</p>
					<p>
						<label><?php echo esc_html__( 'Prompt', 'wp-ai-content-composer' ); ?></label><br />
						<textarea name="wpaic_options[templates][<?php echo esc_attr( $index ); ?>][prompt]" rows="4" class="large-text"><?php echo esc_textarea( $tpl['prompt'] ); ?></textarea>
					</p>
				</div>
			<?php endforeach ?>
		</div>
		<p>
			<button type="button" class="button" id="wpaic-add-template"><?php echo esc_html__( 'Şablon Ekle', 'wp-ai-content-composer' ); ?></button>
		</p>
		<script>
		(function(){
			const addBtn = document.getElementById('wpaic-add-template')
			if (!addBtn) return
			addBtn.addEventListener('click', function(){
				const wrapper = document.getElementById('wpaic-templates')
				const index = wrapper.querySelectorAll('.wpaic-template-item').length
				const div = document.createElement('div')
				div.className = 'wpaic-template-item'
				div.style.cssText = 'margin-bottom:12px;border:1px solid #ccd0d4;padding:12px;'
				div.innerHTML = `
					<p>
						<label><?php echo esc_html__( 'Ad', 'wp-ai-content-composer' ); ?></label><br />
						<input type=\"text\" name=\"wpaic_options[templates][${index}][name]\" class=\"regular-text\" />
					</p>
					<p>
						<label><?php echo esc_html__( 'Prompt', 'wp-ai-content-composer' ); ?></label><br />
						<textarea name=\"wpaic_options[templates][${index}][prompt]\" rows=\"4\" class=\"large-text\"></textarea>
					</p>
				`
				wrapper.appendChild(div)
			})
		})()
		</script>
		<?php
	}
}


