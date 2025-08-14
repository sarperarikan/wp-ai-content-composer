<?php

namespace WPAIC;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Generator {
	public static function init () {
		add_action( 'wp_ajax_wpaic_generate', array( __CLASS__, 'handle_generate' ) );
		add_action( 'wp_ajax_wpaic_finalize', array( __CLASS__, 'api_finalize' ) );
	}

	private static function call_gemini ( $prompt_text, $options, $api_key, $model ) {
		$payload = array(
			'contents' => array(
				array(
					'role' => 'user',
					'parts' => array( array( 'text' => $prompt_text ) ),
				),
			),
			'generationConfig' => array(
				'temperature' => floatval( $options['temperature'] ),
				'maxOutputTokens' => intval( $options['max_output_tokens'] ),
			),
		);
		$endpoint = 'https://generativelanguage.googleapis.com/v1/models/' . rawurlencode( $model ) . ':generateContent?key=' . rawurlencode( $api_key );
		$args = array(
			'headers' => array( 'Content-Type' => 'application/json' ),
			'body' => wp_json_encode( $payload ),
			'timeout' => 60,
			'redirection' => 3,
		);
		$response = wp_remote_post( $endpoint, $args );
		if ( is_wp_error( $response ) ) {
			return array( 'code' => 500, 'data' => array( 'error' => array( 'message' => $response->get_error_message() ) ) );
		}
		$code = wp_remote_retrieve_response_code( $response );
		$body = wp_remote_retrieve_body( $response );
		$data = json_decode( $body, true );
		return array( 'code' => $code, 'data' => $data );
	}

	/**
	 * Parse comma-separated tags from a model response text
	 */
	private static function parse_csv_tags ( $text ) {
		if ( ! is_string( $text ) || $text === '' ) return array();
		// Try to extract from fenced blocks if provided
		if ( preg_match_all( '/```[a-z]*\s*([\s\S]*?)\s*```/i', $text, $m ) ) {
			$text = trim( end( $m[1] ) );
		}
		// Remove newlines and split by comma
		$text = trim( preg_replace( "/[\r\n]+/", ' ', $text ) );
		$parts = array_map( 'trim', explode( ',', $text ) );
		$out = array();
		foreach ( $parts as $p ) {
			$p = sanitize_text_field( $p );
			if ( $p === '' ) continue;
			if ( is_numeric( $p ) ) continue;
			if ( function_exists( 'mb_strlen' ) ) {
				$len = mb_strlen( $p, 'UTF-8' );
				if ( $len < 2 || $len > 40 ) continue;
			} else {
				$len = strlen( $p );
				if ( $len < 2 || $len > 40 ) continue;
			}
			$out[] = $p;
			if ( count( $out ) >= 6 ) break;
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Safe lowercase for multibyte if available
	 */
	private static function str_to_lower ( $text ) {
		if ( function_exists( 'mb_strtolower' ) ) {
			return mb_strtolower( (string) $text, 'UTF-8' );
		}
		return strtolower( (string) $text );
	}

	/**
	 * Safe strlen for multibyte if available
	 */
	private static function str_length ( $text ) {
		if ( function_exists( 'mb_strlen' ) ) {
			return mb_strlen( (string) $text, 'UTF-8' );
		}
		return strlen( (string) $text );
	}

	/**
	 * Safe substr for multibyte if available
	 */
	private static function str_substr ( $text, $start, $length = null ) {
		$text = (string) $text;
		if ( function_exists( 'mb_substr' ) ) {
			if ( $length === null ) return mb_substr( $text, $start, null, 'UTF-8' );
			return mb_substr( $text, $start, $length, 'UTF-8' );
		}
		if ( $length === null ) return substr( $text, $start );
		return substr( $text, $start, $length );
	}

	/**
	 * Tokenize plain text into array of lowercased tokens (letters/digits only)
	 */
	private static function tokenize_text ( $text ) {
		$text = is_string( $text ) ? $text : '';
		$text = self::str_to_lower( $text );
		$tokens = preg_split( '/[^\p{L}0-9]+/u', $text, -1, PREG_SPLIT_NO_EMPTY );
		return is_array( $tokens ) ? $tokens : array();
	}

	/**
	 * Try to parse a JSON object from the end of a text response.
	 * Handles fenced code blocks ```json ... ``` or plain trailing {...}.
	 */
	private static function parse_structured_json_from_text ( $text ) {
		if ( ! is_string( $text ) || $text === '' ) return null;
		$last = null;
		// Look for last fenced block first
		if ( preg_match_all( '/```(?:json)?\s*([\s\S]*?)\s*```/i', $text, $all ) ) {
			$blocks = $all[1];
			if ( is_array( $blocks ) && ! empty( $blocks ) ) {
				$last = trim( end( $blocks ) );
			}
		}
		if ( $last === null ) {
			$trimmed = rtrim( $text );
			if ( preg_match( '/\{[\s\S]*\}\s*$/', $trimmed, $jm ) ) {
				$last = trim( $jm[0] );
			}
		}
		if ( $last ) {
			$decoded = json_decode( $last, true );
			if ( is_array( $decoded ) ) return $decoded;
		}
		return null;
	}

	/**
	 * Parse marker-based output like [TITLE]...[/TITLE] and [CONTENT_HTML]...[/CONTENT_HTML]
	 */
	private static function parse_marked_fields ( $text ) {
		if ( ! is_string( $text ) || $text === '' ) return null;
		$fields = array( 'title' => '', 'content_html' => '' );
		if ( preg_match( '/\[TITLE\]([\s\S]*?)\[\/TITLE\]/i', $text, $m1 ) ) {
			$fields['title'] = trim( $m1[1] );
		}
		if ( preg_match( '/\[CONTENT_HTML\]([\s\S]*?)\[\/CONTENT_HTML\]/i', $text, $m2 ) ) {
			$fields['content_html'] = trim( $m2[1] );
		}
		if ( $fields['title'] !== '' || $fields['content_html'] !== '' ) {
			return $fields;
		}
		return null;
	}

	/**
	 * Advanced keyword extraction using uni/bi/tri-gram scoring, heading boosts, early-position boosts.
	 */
	private static function extract_keywords_advanced ( $html, $lang ) {
		$plain = wp_strip_all_tags( $html );
		$tokens = self::tokenize_text( $plain );
		$stop_tr = array( 've','veya','ile','bir','bu','da','de','mi','icin','için','gibi','ama','fakat','ancak','cok','çok','daha','en','ki','ne','niçin','neden','nasıl','su','şu','o','olarak','var','yok','uzerine','üzerine','uzeri','üzeri','ile','veya' );
		$stop_en = array( 'the','and','or','with','a','an','of','to','in','on','for','by','is','are','was','were','be','been','being','as','at','that','this','it','its','from','but','not','your','you','we','they','he','she','them','his','her','our','us','i','me','my','mine','their','theirs','than','then','so','if','into','out','about','over','under','up','down','can','will','should','would','could','may','might','do','does','did','done','have','has','had' );
		$stop = $lang === 'tr' ? $stop_tr : $stop_en;
		$max_tokens = count( $tokens );
		$early_window = max( 1, (int) floor( $max_tokens * 0.2 ) );

		$freq = array();
		$add_candidate = function( $phrase, $pos_index, $boost = 1.0 ) use ( &$freq, $early_window ) {
			$phrase = trim( $phrase );
			if ( $phrase === '' ) return;
			$score = 1.0 * $boost;
			if ( $pos_index < $early_window ) {
				$score += 0.5; // early position bonus
			}
			$freq[ $phrase ] = isset( $freq[ $phrase ] ) ? ( $freq[ $phrase ] + $score ) : $score;
		};

		for ( $i = 0; $i < $max_tokens; $i++ ) {
			$w1 = $tokens[$i];
			if ( in_array( $w1, $stop, true ) || self::str_length( $w1 ) < 3 ) {
				// skip weak unigrams
			} else {
				$add_candidate( $w1, $i, 1.0 );
			}
			if ( $i + 1 < $max_tokens ) {
				$w2 = $tokens[$i+1];
				if ( ! in_array( $w1, $stop, true ) && ! in_array( $w2, $stop, true ) ) {
					$add_candidate( $w1 . ' ' . $w2, $i, 1.5 );
				}
			}
			if ( $i + 2 < $max_tokens ) {
				$w2 = $tokens[$i+1];
				$w3 = $tokens[$i+2];
				if ( ! in_array( $w1, $stop, true ) && ! in_array( $w2, $stop, true ) && ! in_array( $w3, $stop, true ) ) {
					$add_candidate( $w1 . ' ' . $w2 . ' ' . $w3, $i, 2.0 );
				}
			}
		}

		// Heading boosts
		if ( preg_match_all( '/<(h2|h3)[^>]*>(.*?)<\/\1>/is', $html, $hm ) ) {
			foreach ( $hm[2] as $heading_html ) {
				$ht = wp_strip_all_tags( $heading_html );
				$htokens = self::tokenize_text( $ht );
				for ( $i = 0; $i < count( $htokens ); $i++ ) {
					$w1 = $htokens[$i];
					if ( ! in_array( $w1, $stop, true ) ) {
						$phrase = $w1;
						$freq[ $phrase ] = isset( $freq[ $phrase ] ) ? ( $freq[ $phrase ] + 1.0 ) : 1.0;
					}
					if ( $i + 1 < count( $htokens ) ) {
						$w2 = $htokens[$i+1];
						if ( ! in_array( $w1, $stop, true ) && ! in_array( $w2, $stop, true ) ) {
							$phrase = $w1 . ' ' . $w2;
							$freq[ $phrase ] = isset( $freq[ $phrase ] ) ? ( $freq[ $phrase ] + 1.5 ) : 1.5;
						}
					}
				}
			}
		}

		arsort( $freq );
		$keywords = array();
		foreach ( array_keys( $freq ) as $phrase ) {
			$keywords[] = $phrase;
			if ( count( $keywords ) >= 10 ) break;
		}
		return $keywords;
	}

	/**
	 * Find best existing term by fuzzy match (Levenshtein distance), else return 0
	 */
	private static function find_best_existing_term ( $name, $taxonomy ) {
		$name = is_string( $name ) ? trim( $name ) : '';
		if ( $name === '' ) return 0;
		$terms = get_terms( array( 'taxonomy' => $taxonomy, 'hide_empty' => false ) );
		if ( is_wp_error( $terms ) || empty( $terms ) ) return 0;
		$best_id = 0;
		$best_score = PHP_INT_MAX;
		foreach ( $terms as $t ) {
			$dist = levenshtein( mb_strtolower( $name, 'UTF-8' ), mb_strtolower( $t->name, 'UTF-8' ) );
			if ( $dist < $best_score ) {
				$best_score = $dist;
				$best_id = intval( $t->term_id );
			}
		}
		// Simple threshold: allow reasonably close matches relative to length
		$len = max( 1, mb_strlen( $name, 'UTF-8' ) );
		return ( $best_score <= floor( $len * 0.4 ) ) ? $best_id : 0;
	}

	/**
	 * Remove potentially dangerous blocks and sanitize HTML for post content.
	 */
	private static function sanitize_generated_content ( $html ) {
		if ( ! is_string( $html ) ) return '';
		// Remove <script> and <style> blocks entirely (including contents)
		$html = preg_replace( '#<script\b[^>]*>[\s\S]*?</script>#i', '', $html );
		$html = preg_replace( '#<style\b[^>]*>[\s\S]*?</style>#i', '', $html );
		// Standard post-level sanitization
		return wp_kses_post( $html );
	}

    

	/**
	 * Extract simple keyword candidates from generated text
	 */
	private static function extract_keywords ( $text, $lang ) {
		if ( ! is_string( $text ) || $text === '' ) return array();
		$plain = wp_strip_all_tags( $text );
		$plain = self::str_to_lower( $plain );
		$tokens = preg_split( '/[^\p{L}0-9]+/u', $plain, -1, PREG_SPLIT_NO_EMPTY );
		$stop_tr = array( 've','veya','ile','bir','bu','da','de','mi','icin','için','gibi','ama','fakat','ancak','cok','çok','daha','en','ki','ne','niçin','neden','nasıl','su','şu','o','olarak','var','yok','uzerine','üzerine','uzeri','üzeri','ile','ile' );
		$stop_en = array( 'the','and','or','with','a','an','of','to','in','on','for','by','is','are','was','were','be','been','being','as','at','that','this','it','its','from','but','not','your','you','we','they','he','she','them','his','her','our','us','i','me','my','mine','their','theirs','than','then','so','if','into','out','about','over','under','up','down','can','will','should','would','could','may','might','do','does','did','done','have','has','had' );
		$stop = $lang === 'tr' ? $stop_tr : $stop_en;
		$freq = array();
		foreach ( $tokens as $t ) {
			if ( is_numeric( $t ) ) continue;
			if ( self::str_length( $t ) < 3 ) continue;
			if ( in_array( $t, $stop, true ) ) continue;
			$freq[ $t ] = isset( $freq[ $t ] ) ? ( $freq[ $t ] + 1 ) : 1;
		}
		arsort( $freq );
		$keywords = array_slice( array_keys( $freq ), 0, 8 );
		// Sanitize and cap length
		$out = array();
		foreach ( $keywords as $k ) {
			$k = sanitize_text_field( $k );
			if ( $k === '' ) continue;
			if ( self::str_length( $k ) > 40 ) {
				$k = self::str_substr( $k, 0, 40 );
			}
			$out[] = $k;
		}
		return array_values( array_unique( $out ) );
	}

	public static function handle_generate () {
		check_ajax_referer( 'wpaic_generate', 'nonce' );
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( array( 'message' => __( 'Yetersiz yetki', 'wp-ai-content-composer' ) ), 403 );
		}

		// Optional per-post capability check if post_id provided
		$post_id = isset( $_POST['post_id'] ) ? intval( $_POST['post_id'] ) : 0;
		if ( $post_id > 0 && ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Bu yazıyı düzenleme yetkiniz yok', 'wp-ai-content-composer' ) ), 403 );
		}

		// Simple throttle to mitigate abuse (per-user)
		$user_id = get_current_user_id();
		if ( $user_id ) {
			$last_key = 'wpaic_last_gen_' . $user_id;
			$last_ts = get_transient( $last_key );
			if ( $last_ts && ( time() - intval( $last_ts ) ) < 2 ) {
				wp_send_json_error( array( 'message' => __( 'Lütfen kısa bir süre sonra tekrar deneyin', 'wp-ai-content-composer' ) ), 429 );
			}
			set_transient( $last_key, time(), 5 );
		}

		$prompt = isset( $_POST['prompt'] ) ? wp_unslash( $_POST['prompt'] ) : '';
		$lang = isset( $_POST['lang'] ) ? sanitize_text_field( wp_unslash( $_POST['lang'] ) ) : '';
		$want_title = isset( $_POST['want_title'] ) ? ( $_POST['want_title'] === '1' ) : true;
		$want_content = isset( $_POST['want_content'] ) ? ( $_POST['want_content'] === '1' ) : true;
		$want_category = isset( $_POST['want_category'] ) ? ( $_POST['want_category'] === '1' ) : true;
		$want_keywords = isset( $_POST['want_keywords'] ) ? ( $_POST['want_keywords'] === '1' ) : true;

		// Variables JSON removed; no size checks needed

		$options = get_option( 'wpaic_options', wpaic_default_options() );
		$api_key = wpaic_get_api_key();
		$source = wpaic_get_api_key_source();
		if ( $api_key === '' ) {
			wp_send_json_error( array( 'message' => __( 'API anahtarı gerekli', 'wp-ai-content-composer' ), 'hint' => array( 'source' => $source ) ), 400 );
		}

		// Disable template variables; rely purely on natural-language prompt
		$final_prompt = $prompt;
		// Enforce max prompt length
		$max_prompt_len = 8000;
		if ( function_exists( 'mb_strlen' ) && function_exists( 'mb_substr' ) ) {
			if ( mb_strlen( $final_prompt, 'UTF-8' ) > $max_prompt_len ) {
				$final_prompt = mb_substr( $final_prompt, 0, $max_prompt_len, 'UTF-8' );
			}
		} else {
			if ( strlen( $final_prompt ) > $max_prompt_len ) {
				$final_prompt = substr( $final_prompt, 0, $max_prompt_len );
			}
		}
		$wcag_enforce = ! empty( $options['wcag_enforce'] );
		$active_lang = wpaic_get_active_lang();
		$default_lang = isset( $options['default_language'] ) ? $options['default_language'] : $active_lang;
		$use_lang = in_array( $lang, array( 'tr', 'en' ), true ) ? $lang : $default_lang;
		$system_prompt = $use_lang === 'en' ? ( $options['system_prompt_en'] ?? '' ) : ( $options['system_prompt_tr'] ?? '' );
		// Force professional blog writer persona
		if ( $use_lang === 'en' ) {
			$system_prompt = "You are a professional blog writer.\n" . $system_prompt;
		} else {
			$system_prompt = "Profesyonel bir blog yazarısın.\n" . $system_prompt;
		}
		if ( $wcag_enforce ) {
			$system_prompt .= "\n- Ensure WCAG 2.1 AA compliance: keyboard navigable structures and meaningful link texts.";
		}
		// Replace prior JSON directive with marker-based, strict writing rules
		if ( $use_lang === 'en' ) {
			$system_prompt .= "\n\nRole: You are a WordPress content writer and field mapper.\nInput: A single natural-language request.\nTasks: produce exactly two fields in one pass.\n1) [TITLE]...[/TITLE] — 55–70 chars, SEO-friendly, no clickbait.\n2) [CONTENT_HTML]...[/CONTENT_HTML] — Clean HTML (not Markdown) for Gutenberg/Classic with intro, <h2>/<h3>, <p>, <ul>/<ol> when useful, <strong>/<em> sparingly, <a> only with real sources, no images/placeholders.\nHard rules:\n- Do not request JSON or ask questions.\n- Do not create or mention categories; leave category to default.\n- Do not add meta (summary, tags, author, date, category).\n- Detect and write in the user's language.\n- Accessibility: link texts must be meaningful (avoid 'click here').\nOutput: Only the two markers with content. Nothing else.";
		} else {
			$system_prompt .= "\n\nRol: Bir WordPress içerik yazarı ve alan eşleyicisin.\nGirdi: Tek bir doğal dil isteği.\nGörev: Tek seferde tam iki alan üret.\n1) [TITLE]...[/TITLE] — 55–70 karakter, SEO-dostu, tıklama tuzağı yok.\n2) [CONTENT_HTML]...[/CONTENT_HTML] — Temiz HTML (Markdown değil), giriş, <h2>/<h3>, <p>, gerektiğinde <ul>/<ol>, sınırlı <strong>/<em>, yalnızca gerçek kaynak varsa <a>, görsel/placehoder yok.\nKesin kurallar:\n- JSON isteme, soru sorma yok.\n- Kategori oluşturma/ekleme yok; kategori varsayılanda kalsın.\n- Ek meta (özet, etiket, yazar, tarih, kategori) üretme.\n- Kullanıcının dilinde yaz.\n- Erişilebilirlik: bağlantı metinleri anlamlı olsun (\"buraya tıkla\" yok).\nÇıktı: Sadece bu iki işaretleyici ve içerikleri. Başka hiçbir şey yazma.";
		}

		$merged_prompt = $final_prompt;
		if ( $system_prompt !== '' ) {
			$merged_prompt = "[INSTRUCTIONS]\n" . $system_prompt . "\n\n[REQUEST]\n" . $final_prompt . "\n\n[NOTE]\nIf a target word count is provided in the context, aim for approximately that length (±10%) while preserving quality and structure.";
		}
		$model = isset( $options['model'] ) ? $options['model'] : 'gemini-2.5-flash';
		$resp = self::call_gemini( $merged_prompt, $options, $api_key, $model );
		$code = $resp['code'];
		$data = $resp['data'];

		if ( $code < 200 || $code >= 300 || empty( $data['candidates'][0]['content']['parts'] ) ) {
			// One retry with lower temperature and short nudge to be explicit
			$retry_options = $options;
			$retry_options['temperature'] = max( 0.2, floatval( $options['temperature'] ) - 0.3 );
		$retry_prompt = $merged_prompt . "\n\n[NOTE] Provide only [TITLE]...[/TITLE] and [CONTENT_HTML]...[/CONTENT_HTML] as instructed.";
			$resp2 = self::call_gemini( $retry_prompt, $retry_options, $api_key, $model );
			$code = $resp2['code'];
			$data = $resp2['data'];
			if ( $code < 200 || $code >= 300 || empty( $data['candidates'][0]['content']['parts'] ) ) {
				$error_message = isset( $data['error']['message'] ) ? $data['error']['message'] : __( 'Boş yanıt alındı', 'wp-ai-content-composer' );
				wp_send_json_error( array( 'message' => $error_message ), $code );
			}
		}

		$title = '';
		$content = '';
		$tokens_input = 0;
		$tokens_output = 0;
		$json_title = '';
		$json_content_html = '';
		$json_category = '';
		$json_keywords = array();
		if ( isset( $data['candidates'][0]['content']['parts'] ) && is_array( $data['candidates'][0]['content']['parts'] ) ) {
			$text = '';
			foreach ( $data['candidates'][0]['content']['parts'] as $part ) {
				if ( isset( $part['text'] ) ) {
					$text .= $part['text'];
				}
			}
			// Prefer marker-based parse; fallback to legacy JSON extraction
			$marked = self::parse_marked_fields( $text );
			if ( is_array( $marked ) ) {
				$json_title = isset( $marked['title'] ) ? (string) $marked['title'] : '';
				$json_content_html = isset( $marked['content_html'] ) ? (string) $marked['content_html'] : '';
			} else {
				$maybe = self::parse_structured_json_from_text( $text );
				if ( is_array( $maybe ) && ( isset( $maybe['title'] ) || isset( $maybe['content_html'] ) ) ) {
					$json_title = isset( $maybe['title'] ) ? (string) $maybe['title'] : '';
					$json_content_html = isset( $maybe['content_html'] ) ? (string) $maybe['content_html'] : '';
				}
			}
			if ( preg_match( '/^\s*#\s*(.+)$/m', $text, $m ) ) {
				$title = trim( $m[1] );
				$content = trim( preg_replace( '/^\s*#\s*.+$/m', '', $text, 1 ) );
			} elseif ( preg_match( '/<h1[^>]*>(.*?)<\/h1>/is', $text, $m ) ) {
				$title = wp_strip_all_tags( $m[1] );
				$content = trim( preg_replace( '/<h1[^>]*>.*?<\/h1>/is', '', $text, 1 ) );
			} else {
				$title = mb_substr( wp_strip_all_tags( $text ), 0, 72 );
				$content = $text;
			}
			// If structured data exists, prefer it
			if ( $json_title !== '' ) {
				$title = $json_title;
			}
			if ( $json_content_html !== '' ) {
				$content = $json_content_html;
			}
		}

		// Attempt to continue if content may be truncated due to token cap
		$max_tokens = intval( $options['max_output_tokens'] );
		$near_limit = ( $max_tokens > 0 && $tokens_output >= max( 1, (int) floor( $max_tokens * 0.9 ) ) );
		$looks_unfinished = false;
		if ( is_string( $content ) && $content !== '' ) {
			$trimmed = trim( wp_strip_all_tags( $content ) );
			$last = $trimmed !== '' ? mb_substr( $trimmed, -1, null, 'UTF-8' ) : '';
			$looks_unfinished = ( $last !== '.' && $last !== '!' && $last !== '?' && $last !== '…' && $last !== '>' );
		}
		if ( $near_limit && $looks_unfinished ) {
			$continue_attempts = 0;
			$max_continue = 2;
			while ( $continue_attempts < $max_continue ) {
				$cont_instr = ($use_lang === 'en')
					? "Continue the blog post strictly inside [CONTENT_HTML]...[/CONTENT_HTML] without repeating previous text or the title. Keep the same language, structure, and headings. Do not include [TITLE]."
					: "Blog yazısını [CONTENT_HTML]...[/CONTENT_HTML] içinde kalarak, önceki metni veya başlığı tekrar etmeden devam ettir. Aynı dil, yapı ve başlık düzenini koru. [TITLE] ekleme.";
				$continue_prompt = "[INSTRUCTIONS]\n" . $cont_instr . "\n\n[ALREADY_WRITTEN]\n[CONTENT_HTML]\n" . $content . "\n[/CONTENT_HTML]\n\n[CONTINUE]\n" . ( $use_lang === 'en' ? 'Finish the remaining sections and conclusion.' : 'Kalan bölümleri ve sonucu tamamla.' );
				$resp_c = self::call_gemini( $continue_prompt, $options, $api_key, $model );
				$code_c = $resp_c['code'];
				$data_c = $resp_c['data'];
				if ( $code_c < 200 || $code_c >= 300 || empty( $data_c['candidates'][0]['content']['parts'] ) ) {
					break;
				}
				$more_text = '';
				foreach ( $data_c['candidates'][0]['content']['parts'] as $part_c ) {
					if ( isset( $part_c['text'] ) ) { $more_text .= $part_c['text']; }
				}
				$marked_more = self::parse_marked_fields( $more_text );
				$append_html = '';
				if ( is_array( $marked_more ) && isset( $marked_more['content_html'] ) ) {
					$append_html = (string) $marked_more['content_html'];
				} else {
					$append_html = $more_text; // fallback
				}
				if ( is_string( $append_html ) && trim( $append_html ) !== '' ) {
					$content .= "\n\n" . $append_html;
				}
				if ( isset( $data_c['usageMetadata'] ) ) {
					$tokens_input += intval( $data_c['usageMetadata']['promptTokenCount'] ?? 0 );
					$tokens_output += intval( $data_c['usageMetadata']['candidatesTokenCount'] ?? 0 );
				}
				$continue_attempts++;
				// Stop early if content now ends with a terminal
				$trimmed_now = trim( wp_strip_all_tags( $content ) );
				$last_now = $trimmed_now !== '' ? mb_substr( $trimmed_now, -1, null, 'UTF-8' ) : '';
				if ( $last_now === '.' || $last_now === '!' || $last_now === '?' || $last_now === '…' || $last_now === '>' ) {
					break;
				}
			}
		}

		// Guard: if content is still empty after all attempts, respond with an error
		if ( $want_content && trim( (string) $content ) === '' && trim( (string) $json_content_html ) === '' ) {
			wp_send_json_error( array( 'message' => __( 'Modelden boş yanıt alındı. Lütfen promptu güçlendirip tekrar deneyin.', 'wp-ai-content-composer' ) ), 502 );
		}

		// Token usage (v1 returns usageMetadata if available)
		if ( isset( $data['usageMetadata'] ) ) {
			$tokens_input = isset( $data['usageMetadata']['promptTokenCount'] ) ? intval( $data['usageMetadata']['promptTokenCount'] ) : 0;
			$tokens_output = isset( $data['usageMetadata']['candidatesTokenCount'] ) ? intval( $data['usageMetadata']['candidatesTokenCount'] ) : 0;
		}

		$content_sanitized = $want_content ? self::sanitize_generated_content( $content ) : '';
		$title_sanitized = $want_title ? sanitize_text_field( $title ) : '';
		$keywords = array();
		if ( $want_keywords ) {
			// 1) Prefer tags suggested via a secondary, low-cost Gemini call
			$tags_ai = array();
			$plain_article = wp_strip_all_tags( $content_sanitized );
			if ( $plain_article !== '' ) {
				$tags_options = $options;
				$tags_options['temperature'] = max( 0.0, min( 0.3, floatval( $options['temperature'] ) ) );
				$tags_options['max_output_tokens'] = max( 64, min( 256, intval( $options['max_output_tokens'] ) ) );
				$tags_prompt = ( $use_lang === 'en' )
					? ( "From the article below, produce exactly 6 concise, SEO-friendly tags as a comma-separated list.\n" .
						"Rules: return only the CSV; no hashtags; no duplicates; each tag is 1–3 words; match the article language.\n\n" .
						"[ARTICLE]\n" . $plain_article )
					: ( "Aşağıdaki makaleden tam 6 kısa ve SEO uyumlu etiketi virgülle ayrılmış liste olarak üret.\n" .
						"Kurallar: sadece CSV döndür; hashtag yok; tekrar yok; her etiket 1–3 kelime; makalenin diliyle aynı.\n\n" .
						"[MAKALE]\n" . $plain_article );
				$resp_tags = self::call_gemini( $tags_prompt, $tags_options, $api_key, $model );
				if ( isset( $resp_tags['data']['usageMetadata'] ) ) {
					$tokens_input += intval( $resp_tags['data']['usageMetadata']['promptTokenCount'] ?? 0 );
					$tokens_output += intval( $resp_tags['data']['usageMetadata']['candidatesTokenCount'] ?? 0 );
				}
				if ( isset( $resp_tags['data']['candidates'][0]['content']['parts'] ) && is_array( $resp_tags['data']['candidates'][0]['content']['parts'] ) ) {
					$txt = '';
					foreach ( $resp_tags['data']['candidates'][0]['content']['parts'] as $p ) {
						if ( isset( $p['text'] ) ) $txt .= $p['text'];
					}
					$tags_ai = self::parse_csv_tags( $txt );
				}
			}
			if ( ! empty( $tags_ai ) ) {
				$keywords = $tags_ai;
			} else {
				// 2) Fallback to local extraction (advanced + basic)
				$keywords_basic = self::extract_keywords( $content_sanitized, $use_lang );
				$keywords_adv = self::extract_keywords_advanced( $content_sanitized, $use_lang );
				$keywords = array_values( array_unique( array_merge( $keywords_adv, $keywords_basic ) ) );
				$keywords = array_slice( $keywords, 0, 6 );
			}
		}
		$category_suggestion = '';
		$response_data = array(
			'title' => $title_sanitized,
			'content' => $content_sanitized,
			'keywords' => $keywords,
			'category_suggestion' => $category_suggestion,
			'tokens' => array(
				'input' => $tokens_input,
				'output' => $tokens_output,
				'total' => $tokens_input + $tokens_output,
			),
		);
		wp_send_json_success( $response_data );
	}

	public static function api_list_models () {
		check_ajax_referer( 'wpaic_models', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Yetersiz yetki', 'wp-ai-content-composer' ) ), 403 );
		}
		$options = get_option( 'wpaic_options', wpaic_default_options() );
		$api_key = wpaic_get_api_key();
		$source = wpaic_get_api_key_source();
		if ( $api_key === '' ) {
			wp_send_json_error( array( 'message' => __( 'API anahtarı gerekli', 'wp-ai-content-composer' ), 'hint' => array( 'source' => $source ) ), 400 );
		}
		$force = isset( $_POST['force'] ) && $_POST['force'] === '1';
		$cache_key = 'wpaic_models_25_' . md5( $api_key );
		if ( ! $force ) {
			$cached = get_transient( $cache_key );
			if ( is_array( $cached ) && ! empty( $cached ) ) {
				wp_send_json_success( array( 'models' => $cached, 'cached' => true ) );
			}
		}
		$endpoint = 'https://generativelanguage.googleapis.com/v1/models?key=' . rawurlencode( $api_key );
		$response = wp_remote_get( $endpoint, array( 'timeout' => 30 ) );
		if ( is_wp_error( $response ) ) {
			wp_send_json_error( array( 'message' => $response->get_error_message() ), 500 );
		}
		$code = wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( $code >= 400 ) {
			wp_send_json_error( array( 'message' => $data['error']['message'] ?? __( 'Hata', 'wp-ai-content-composer' ) ), $code );
		}
		$candidates = array();
		if ( isset( $data['models'] ) && is_array( $data['models'] ) ) {
			foreach ( $data['models'] as $m ) {
				if ( empty( $m['name'] ) ) continue;
				$raw = $m['name'];
				$short = ( substr( $raw, 0, 7 ) === 'models/' ) ? substr( $raw, 7 ) : $raw;
				// Keep only content-generation capable models; exclude embeddings/moderation
				if ( stripos( $short, 'embed' ) !== false || stripos( $short, 'embedding' ) !== false || stripos( $short, 'moderation' ) !== false ) continue;
				$methods = array();
				if ( isset( $m['supportedGenerationMethods'] ) && is_array( $m['supportedGenerationMethods'] ) ) {
					$methods = $m['supportedGenerationMethods'];
				} elseif ( isset( $m['generationMethods'] ) && is_array( $m['generationMethods'] ) ) {
					$methods = $m['generationMethods'];
				}
				if ( ! empty( $methods ) && ! in_array( 'generateContent', $methods, true ) ) continue;
				$candidates[] = $short;
			}
		}
		$candidates = array_values( array_unique( $candidates ) );
		// Validate each candidate by a cheap ping call; keep only 2xx responders
		$valid = array();
		$payload = array(
			'contents' => array( array( 'role' => 'user', 'parts' => array( array( 'text' => 'ping' ) ) ) ),
		);
		foreach ( $candidates as $model_name ) {
			$ep = 'https://generativelanguage.googleapis.com/v1/models/' . rawurlencode( $model_name ) . ':generateContent?key=' . rawurlencode( $api_key );
			$resp = wp_remote_post( $ep, array( 'headers' => array( 'Content-Type' => 'application/json' ), 'body' => wp_json_encode( $payload ), 'timeout' => 10 ) );
			if ( is_wp_error( $resp ) ) continue;
			$code = wp_remote_retrieve_response_code( $resp );
			if ( $code >= 200 && $code < 300 ) {
				$valid[] = $model_name;
			}
		}
		// Sort: pro before flash, then lexicographically
		$valid = array_values( array_unique( $valid ) );
		usort( $valid, function ( $a, $b ) {
			$rank = function( $s ) {
				$s = strtolower( (string) $s );
				if ( strpos( $s, 'pro' ) !== false ) return 0;
				if ( strpos( $s, 'flash' ) !== false ) return 1;
				return 2;
			};
			$ra = $rank( $a ); $rb = $rank( $b );
			if ( $ra === $rb ) return strnatcasecmp( $a, $b );
			return ( $ra < $rb ) ? -1 : 1;
		});
		// Cache for 10 minutes to avoid repeated model pings
		set_transient( $cache_key, $valid, 10 * MINUTE_IN_SECONDS );
		wp_send_json_success( array( 'models' => $valid, 'cached' => false ) );
	}

	public static function api_test () {
		check_ajax_referer( 'wpaic_test', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Yetersiz yetki', 'wp-ai-content-composer' ) ), 403 );
		}
		$options = get_option( 'wpaic_options', wpaic_default_options() );
		$api_key = wpaic_get_api_key();
		$model = isset( $options['model'] ) ? $options['model'] : 'gemini-2.5-flash';
		if ( $api_key === '' ) {
			wp_send_json_error( array( 'message' => __( 'API anahtarı gerekli', 'wp-ai-content-composer' ) ), 400 );
		}
		$payload = array(
			'contents' => array(
				array(
					'role' => 'user',
					'parts' => array( array( 'text' => 'ping' ) ),
				),
			),
		);
		$endpoint = 'https://generativelanguage.googleapis.com/v1/models/' . rawurlencode( $model ) . ':generateContent?key=' . rawurlencode( $api_key );
		$response = wp_remote_post( $endpoint, array( 'headers' => array( 'Content-Type' => 'application/json' ), 'body' => wp_json_encode( $payload ), 'timeout' => 30 ) );
		if ( is_wp_error( $response ) ) {
			wp_send_json_error( array( 'message' => $response->get_error_message() ), 500 );
		}
		$code = wp_remote_retrieve_response_code( $response );
		if ( $code >= 400 ) {
			$data = json_decode( wp_remote_retrieve_body( $response ), true );
			wp_send_json_error( array( 'message' => $data['error']['message'] ?? __( 'Hata', 'wp-ai-content-composer' ) ), $code );
		}
		wp_send_json_success( array( 'message' => __( 'ok', 'wp-ai-content-composer' ) ) );
	}

	/**
	 * Finalize: create/assign category and tags, return term IDs for client UI (optional)
	 */
	public static function api_finalize () {
		// Use a dedicated nonce for finalize
		$nonce_action = isset( $_POST['nonce'] ) && wp_verify_nonce( $_POST['nonce'], 'wpaic_finalize' ) ? 'wpaic_finalize' : 'wpaic_generate';
		check_ajax_referer( $nonce_action, 'nonce' );
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( array( 'message' => __( 'Yetersiz yetki', 'wp-ai-content-composer' ) ), 403 );
		}
		$post_id = isset( $_POST['post_id'] ) ? intval( $_POST['post_id'] ) : 0;
		$title = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
		$content = isset( $_POST['content'] ) ? wp_kses_post( wp_unslash( $_POST['content'] ) ) : '';
		$category_name = isset( $_POST['category'] ) ? sanitize_text_field( wp_unslash( $_POST['category'] ) ) : '';
		// Tags disabled: ignore incoming tags

		if ( $post_id > 0 && ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Bu yazıyı düzenleme yetkiniz yok', 'wp-ai-content-composer' ) ), 403 );
		}

		$created_cat_id = 0;
		if ( $category_name !== '' ) {
			$best_existing = self::find_best_existing_term( $category_name, 'category' );
			$term = $best_existing ? get_term( $best_existing, 'category' ) : get_term_by( 'name', $category_name, 'category' );
			if ( ! $term ) {
				$new = wp_insert_term( $category_name, 'category' );
				if ( ! is_wp_error( $new ) && isset( $new['term_id'] ) ) {
					$created_cat_id = intval( $new['term_id'] );
				} else {
					$created_cat_id = 0;
				}
			} else {
				$created_cat_id = intval( $term->term_id );
			}
		}

		// Tags disabled: do not create/assign any tags
		$tag_ids = array();

		$updates = array();
		if ( $post_id > 0 ) {
			if ( $title !== '' || $content !== '' ) {
				$update = array( 'ID' => $post_id );
				if ( $title !== '' ) $update['post_title'] = $title;
				if ( $content !== '' ) $update['post_content'] = $content;
				wp_update_post( $update );
			}
			if ( $created_cat_id ) {
				wp_set_post_categories( $post_id, array( $created_cat_id ), true );
			}
			// Tags disabled: skip tag assignment
			$updates['post_id'] = $post_id;
		}

		wp_send_json_success( array(
			'category_id' => $created_cat_id,
			'tag_ids' => $tag_ids,
			'updates' => $updates,
		) );
	}
}


