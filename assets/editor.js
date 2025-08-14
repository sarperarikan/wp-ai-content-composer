(function($){
	var AJAX_URL = (window.WPAIC && WPAIC.ajaxUrl) || (typeof window.ajaxurl !== 'undefined' ? window.ajaxurl : '')

    // Disable classic editor tag generation button injection
    $(function(){})

	function getEditorContent () {
		try {
			if (typeof wp !== 'undefined' && wp.data) {
				var content = ''
				try { content = wp.data.select('core/editor').getEditedPostAttribute('content') || '' } catch(e) {}
				if (content) return content
			}
		} catch(e) {}
		try {
			if (window.tinymce && tinymce.get && tinymce.get('content')) {
				return tinymce.get('content').getContent() || ''
			}
		} catch(e) {}
		var $content = $('#content')
		if ($content.length) return $content.val() || ''
		return ''
	}
	function setStatus (msg, isError) {
		$('#wpaic-status').attr('aria-live','polite').text(msg).css({
			color: isError ? '#a00' : '#2271b1',
		})
	}

	function setTokens (tokens) {
		if (!tokens) return
		var total = (tokens.total || (tokens.input||0) + (tokens.output||0))
		var input = (typeof tokens.input === 'number') ? tokens.input : 0
		var output = (typeof tokens.output === 'number') ? tokens.output : 0
		var inputLabel = (WPAIC.i18n && WPAIC.i18n.input) || 'gönderildi'
		var outputLabel = (WPAIC.i18n && WPAIC.i18n.output) || 'harcandı'
		var text = (WPAIC.i18n && WPAIC.i18n.token ? WPAIC.i18n.token : 'Token') + ': ' + total + ' (' + inputLabel + ': ' + input + ', ' + outputLabel + ': ' + output + ')'
		$('#wpaic-token-preview').text(text)
	}

	function insertIntoEditor (title, content) {
		try {
		if (typeof wp !== 'undefined' && wp.data) {
			if (title) wp.data.dispatch('core/editor').editPost({ title: title })
			if (content) {
				try {
					if (wp.blocks && wp.data.dispatch('core/block-editor')) {
						var blocks = null
						if (wp.blocks.rawHandler) { blocks = wp.blocks.rawHandler({ HTML: content }) }
						else if (wp.blocks.parse) { blocks = wp.blocks.parse(content) }
						if (Array.isArray(blocks) && blocks.length) {
							wp.data.dispatch('core/block-editor').resetBlocks(blocks)
						} else {
							wp.data.dispatch('core/editor').editPost({ content: content })
						}
					} else {
						wp.data.dispatch('core/editor').editPost({ content: content })
					}
				} catch (e) {
					// Fallback to classic path below
				}
			}
			return
		}
		} catch (e) {}

		if (title) {
			var $title = $('#title')
			if ($title.length) $title.val(title)
		}
		if (content) {
		try {
			if (window.tinymce && tinymce.get && tinymce.get('content')) {
				var ed = tinymce.get('content')
				ed.setContent(content)
				ed.fire('change')
			}
		} catch(e) {}
		var $content = $('#content')
		if ($content.length) {
			$content.val(content).trigger('input').trigger('change')
		}
		}
	}

	// --- Chat UI helpers ---
	function scrollChatToBottom () {
		var el = document.getElementById('wpaic-chat-messages')
		if (!el) return
		el.scrollTop = el.scrollHeight
	}

	function escapeHtml (s) {
		try {
			return String(s).replace(/[&<>"']/g, function(c){
				return ({
					'&': '&amp;',
					'<': '&lt;',
					'>': '&gt;',
					'"': '&quot;',
					"'": '&#39;',
				})[c]
			})
		} catch(e) { return s }
	}

	function appendUserMessage (text) {
		var $wrap = $('#wpaic-chat-messages')
		if (!$wrap.length) return
		var $b = $('<div/>', { class: 'wpaic-bubble user' }).text(text)
		$wrap.append($b)
		scrollChatToBottom()
	}

	function appendAIMessage (payload) {
		var $wrap = $('#wpaic-chat-messages')
		if (!$wrap.length) return
		var title = payload && payload.title ? String(payload.title) : ''
		var content = payload && payload.content ? String(payload.content) : ''
		var tokens = payload && payload.tokens ? payload.tokens : null
		var $b = $('<div/>', { class: 'wpaic-bubble ai' })
		var $inner = $('<div/>')
		if (title) { $inner.append($('<p/>').html('<strong>' + escapeHtml(title) + '</strong>')) }
		if (content) { $inner.append($('<div/>').html(content)) }
		// Remember latest result and enable persistent CTA
		window.WPAIC_LAST = { title: title, content: content, tokens: tokens, keywords: payload.keywords||[] }
		var canInsert = !!(title || content)
		$('#wpaic-add-to-post').prop('disabled', !canInsert)
        // Tags UI removed
		setTokens(tokens)
		$b.append($inner)
		$wrap.append($b)
		scrollChatToBottom()
	}

	function sendChatPrompt () {
		var $input = $('#wpaic-chat-text')
		var text = ($input.val() || '').trim()
		if (!text) return
		appendUserMessage(text)
		$input.val('')
        // Disable action button until response arrives
        $('#wpaic-add-to-post').prop('disabled', true)
		var lang = $('#wpaic-lang').val() || WPAIC.lang || ''
        // Compose context from professionalism level and word count
		var proLabel = ($('#wpaic-pro-level option:selected').text() || '').trim()
		var wordCount = parseInt($('#wpaic-word-count').val(), 10)
		var preamble = ''
		if (lang === 'en') {
			var lines = []
			if (proLabel) lines.push('- Professionalism: ' + proLabel)
			if (!isNaN(wordCount) && wordCount>0) lines.push('- Target word count: ' + wordCount)
			preamble = lines.length ? ('Context:\n' + lines.join('\n') + '\n\n') : ''
		} else {
			var linesTr = []
			if (proLabel) linesTr.push('- Profesyonellik: ' + proLabel)
			if (!isNaN(wordCount) && wordCount>0) linesTr.push('- Hedef sözcük sayısı: ' + wordCount)
			preamble = linesTr.length ? ('Bağlam:\n' + linesTr.join('\n') + '\n\n') : ''
		}
		// If a ready-made template is chosen, prepend its prompt
		var tplIndex = $('#wpaic-template').val() || ''
		var tplPrompt = ''
		try {
			if (tplIndex !== '' && Array.isArray(WPAIC.templates) && WPAIC.templates[Number(tplIndex)]) {
				tplPrompt = String(WPAIC.templates[Number(tplIndex)].prompt || '')
			}
		} catch(e) {}
        var composed = (tplPrompt ? (tplPrompt + '\n\n') : '') + preamble + text
		setStatus((WPAIC.i18n && WPAIC.i18n.generating) || 'Oluşturuluyor...', false)
		var payload = {
			action: 'wpaic_generate',
			nonce: WPAIC.nonce,
			prompt: composed,
			lang: lang,
			post_id: WPAIC.postId || 0,
			want_title: '1',
			want_content: '1',
            want_keywords: '0',
			want_category: '0',
		}
		// Button loading state + aria-live status
		var $btn = $('#wpaic-chat-send')
		var originalBtnText = $btn.text()
		$btn.prop('disabled', true).text('İçerik oluşturuluyor...')
		setStatus((WPAIC.i18n && WPAIC.i18n.started) || 'İşlem başladı…', false)
		$.post(AJAX_URL, payload)
			.done(function(res){
				if (!res || !res.success) {
					var failMsg = (res && res.data && res.data.message) || (WPAIC.i18n && WPAIC.i18n.failed) || 'Hata'
					if (res && res.data && res.data.hint && res.data.hint.source === 'none') {
						failMsg = (WPAIC.i18n && WPAIC.i18n.apiKeyMissing) || failMsg
					}
					setStatus(failMsg, true)
					$btn.prop('disabled', false).text(originalBtnText)
					return
				}
				setStatus((WPAIC.i18n && WPAIC.i18n.completed) || 'İşlem tamamlandı', false)
				appendAIMessage(res.data)
				setTokens(res.data.tokens)
				// Also show token detail inside output preview footer
				try {
					var $out = $('#wpaic-output')
					if ($out.length && res.data && res.data.tokens) {
						var t = res.data.tokens
						var total = (t.total || (t.input||0) + (t.output||0))
						var input = (typeof t.input === 'number') ? t.input : 0
						var output = (typeof t.output === 'number') ? t.output : 0
						var inputLabel = (WPAIC.i18n && WPAIC.i18n.input) || 'gönderildi'
						var outputLabel = (WPAIC.i18n && WPAIC.i18n.output) || 'harcandı'
						var note = '<div class="description" style="margin-top:6px;">Token: ' + total + ' (' + inputLabel + ': ' + input + ', ' + outputLabel + ': ' + output + ')</div>'
						$out.append(note)
					}
				} catch(e) {}
				$btn.prop('disabled', false).text(originalBtnText)
			})
			.fail(function(xhr){
				var msg = (WPAIC.i18n && WPAIC.i18n.failed) || 'İstek başarısız'
				try { msg = JSON.parse(xhr.responseText).data.message } catch(e) {}
				setStatus(msg, true)
				$btn.prop('disabled', false).text(originalBtnText)
			})
	}

	$(document).on('click', '#wpaic-chat-send', function(){ sendChatPrompt() })
	$(document).on('keydown', '#wpaic-chat-text', function(e){
		if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); sendChatPrompt() }
	})

    // Classic editor tag generation disabled

    // Copy tags button disabled

	// Insert into editor on demand using persistent CTA
	$(document).on('click', '#wpaic-add-to-post', function(){
		var data = window.WPAIC_LAST || {}
		var title = data.title || ''
		var content = data.content || ''
        // Tags removed
		// Client-side insert immediately for UX
		insertIntoEditor(title, content)
		setStatus((WPAIC.i18n && WPAIC.i18n.added) || 'İçerik eklendi', false)
		// If we have a real post ID, also sync terms server-side
		var pid = WPAIC.postId || 0
        var finalizePayload = {
			action: 'wpaic_finalize',
			nonce: WPAIC.finalizeNonce || WPAIC.nonce,
			post_id: pid,
			title: pid ? title : '',
			content: pid ? content : '',
			category: '',
            tags: '',
		}
		$.post(AJAX_URL, finalizePayload).done(function(finalRes){
			try {
				if (finalRes && finalRes.success && finalRes.data && typeof wp !== 'undefined' && wp.data) {
                    // No tag syncing
				}
			} catch(e) {}
		})
	})

    // Preset word-length -> update number input
    $(document).on('change', '#wpaic-word-preset', function(){
        var v = parseInt($(this).val(), 10)
        if (!isNaN(v) && v>0) {
            $('#wpaic-word-count').val(v)
        }
    })
    
	// Streamlined: removed unused template/variables UI and legacy generate button handlers
})(jQuery)


