/* global jQuery, wpfhAilData, wp, tinymce */
(function ($) {
	'use strict';

	function setStatus($el, text, type) {
		$el.removeClass('is-success is-error');
		if (type === 'success') {
			$el.addClass('is-success');
		} else if (type === 'error') {
			$el.addClass('is-error');
		}
		$el.text(text);
	}

	function escapeHtml(str) {
		return String(str || '')
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;');
	}

	function getEditorTitleAndContent() {
		var title = '';
		var content = '';

		if (window.wp && wp.data && wp.data.select && wp.data.select('core/editor')) {
			var editorSelect = wp.data.select('core/editor');
			if (editorSelect.getEditedPostAttribute) {
				title = editorSelect.getEditedPostAttribute('title') || '';
			}
			if (editorSelect.getEditedPostContent) {
				content = editorSelect.getEditedPostContent() || '';
			}
		}

		if (!title) {
			title = $('#title').val() || '';
		}
		if (!content) {
			if (window.tinymce && tinymce.activeEditor && !tinymce.activeEditor.isHidden()) {
				content = tinymce.activeEditor.getContent() || '';
			} else {
				content = $('#content').val() || '';
			}
		}

		return { title: title, content: content };
	}

	function insertLinkIntoEditor(linkHtml) {
		if (window.wp && wp.data && wp.data.dispatch && wp.blocks && wp.data.select('core/block-editor')) {
			try {
				var block = wp.blocks.createBlock('core/paragraph', { content: linkHtml });
				wp.data.dispatch('core/block-editor').insertBlocks(block);
				return true;
			} catch (e) {
				// Fallback below.
			}
		}

		if (window.tinymce && tinymce.activeEditor && !tinymce.activeEditor.isHidden()) {
			tinymce.activeEditor.execCommand('mceInsertContent', false, ' ' + linkHtml + ' ');
			return true;
		}

		var $textarea = $('#content');
		if ($textarea.length) {
			var cur = $textarea.val() || '';
			$textarea.val(cur + '\n\n' + linkHtml);
			return true;
		}

		return false;
	}

	function copyToClipboard(text, $btn) {
		if (navigator.clipboard && navigator.clipboard.writeText) {
			navigator.clipboard.writeText(text).then(function () {
				$btn.text(wpfhAilData.i18n.copied);
				setTimeout(function () {
					$btn.text(wpfhAilData.i18n.copyHtml);
				}, 1800);
			});
			return;
		}
		var $tmp = $('<textarea>').val(text).appendTo('body').select();
		document.execCommand('copy');
		$tmp.remove();
		$btn.text(wpfhAilData.i18n.copied);
		setTimeout(function () {
			$btn.text(wpfhAilData.i18n.copyHtml);
		}, 1800);
	}

	$(document).ready(function () {
		// 1. Dynamic provider -> model selector.
		var $provider = $('#wpfh_ail_provider');
		var $model = $('#wpfh_ail_model');
		var $endpointRow = $('.wpfh-ail-custom-endpoint-row');

		function refreshProviderModels() {
			if (!$provider.length || !$model.length || !wpfhAilData.providers) {
				return;
			}
			var key = $provider.val();
			var info = wpfhAilData.providers[key] || {};
			var models = info.models || {};
			var current = $model.val() || $model.data('selected') || info.default_model || '';

			$model.empty();
			var modelKeys = Object.keys(models);
			if (modelKeys.length === 0) {
				$model.append($('<option>', { value: info.default_model || '', text: info.default_model || 'Custom Model' }));
			} else {
				modelKeys.forEach(function (mId) {
					$model.append($('<option>', { value: mId, text: models[mId], selected: mId === current }));
				});
			}

			if (key === 'custom') {
				$endpointRow.show();
			} else {
				$endpointRow.hide();
			}
		}

		if ($provider.length) {
			$provider.on('change', refreshProviderModels);
		}

		// 2. Test API Connection.
		$('#wpfh-ail-test-btn').on('click', function () {
			var $btn = $(this);
			var $status = $('#wpfh-ail-test-result');
			$btn.prop('disabled', true);
			setStatus($status, wpfhAilData.i18n.testing, '');

			$.post(wpfhAilData.ajaxUrl, {
				action: 'wpfh_ail_test_connection',
				nonce: wpfhAilData.nonce,
				provider: $('#wpfh_ail_provider').val(),
				api_key: $('#wpfh_ail_api_key').val(),
				model: $('#wpfh_ail_model').val(),
				custom_model: $('#wpfh_ail_custom_model').val(),
				custom_endpoint: $('#wpfh_ail_custom_endpoint').val()
			})
				.done(function (res) {
					if (res && res.success) {
						setStatus($status, res.data.message, 'success');
					} else {
						setStatus($status, (res && res.data && res.data.message) ? res.data.message : wpfhAilData.i18n.requestError, 'error');
					}
				})
				.fail(function () {
					setStatus($status, wpfhAilData.i18n.requestError, 'error');
				})
				.always(function () {
					$btn.prop('disabled', false);
				});
		});

		// 3. Post Editor Metabox: Suggest Internal Links.
		$('#wpfh-ail-suggest-btn').on('click', function () {
			var $btn = $(this);
			var $status = $('#wpfh-ail-meta-status');
			var $list = $('#wpfh-ail-suggestions');
			var postId = $('.wpfh-ail-metabox').data('post-id') || wpfhAilData.postId || 0;
			var data = getEditorTitleAndContent();

			$btn.prop('disabled', true);
			$list.empty();
			setStatus($status, wpfhAilData.i18n.generating, '');

			$.post(wpfhAilData.ajaxUrl, {
				action: 'wpfh_ail_suggest_links',
				nonce: wpfhAilData.nonce,
				post_id: postId,
				title: data.title,
				content: data.content
			})
				.done(function (res) {
					if (!res || !res.success || !res.data || !res.data.suggestions) {
						setStatus($status, (res && res.data && res.data.message) ? res.data.message : wpfhAilData.i18n.requestError, 'error');
						return;
					}

					setStatus($status, 'Found ' + res.data.suggestions.length + ' relevant link(s) from ' + res.data.candidates + ' candidates.', 'success');

					res.data.suggestions.forEach(function (item) {
						var $card = $('<div class="wpfh-ail-suggestion-item"></div>');
						$card.append('<div class="wpfh-ail-suggestion-title">' + escapeHtml(item.title) + ' (' + parseInt(item.score, 10) + '%)</div>');
						$card.append('<div class="wpfh-ail-suggestion-anchor">Anchor: <strong>' + escapeHtml(item.anchor_text) + '</strong></div>');
						if (item.reason) {
							$card.append('<div class="wpfh-ail-suggestion-reason">' + escapeHtml(item.reason) + '</div>');
						}

						var $btns = $('<div class="wpfh-ail-suggestion-btns"></div>');
						var $copyBtn = $('<button type="button" class="button button-small"></button>').text(wpfhAilData.i18n.copyHtml);
						$copyBtn.on('click', function () {
							copyToClipboard(item.html, $copyBtn);
						});

						var $insertBtn = $('<button type="button" class="button button-primary button-small"></button>').text(wpfhAilData.i18n.insertBtn);
						$insertBtn.on('click', function () {
							if (insertLinkIntoEditor(item.html)) {
								$insertBtn.text(wpfhAilData.i18n.inserted).prop('disabled', true);
							}
						});

						$btns.append($insertBtn).append($copyBtn);
						$card.append($btns);
						$list.append($card);
					});
				})
				.fail(function () {
					setStatus($status, wpfhAilData.i18n.requestError, 'error');
				})
				.always(function () {
					$btn.prop('disabled', false);
				});
		});

		// 4. Pro: Bulk AJAX Internal Linking Engine.
		var batchRunning = false;
		var batchQueue = [];
		var batchIndex = 0;

		function processNextBatchItem() {
			var $status = $('#wpfh-ail-batch-status');
			var $bar = $('#wpfh-ail-batch-progress-bar');
			var $log = $('#wpfh-ail-batch-log');

			if (!batchRunning) {
				setStatus($status, wpfhAilData.i18n.batchStopped, 'error');
				$('#wpfh-ail-batch-start').prop('disabled', false);
				$('#wpfh-ail-batch-stop').prop('disabled', true);
				return;
			}

			if (batchIndex >= batchQueue.length) {
				batchRunning = false;
				$bar.css('width', '100%');
				setStatus($status, wpfhAilData.i18n.batchDone, 'success');
				$('#wpfh-ail-batch-start').prop('disabled', false);
				$('#wpfh-ail-batch-stop').prop('disabled', true);
				return;
			}

			var postId = batchQueue[batchIndex];
			var pct = Math.round(((batchIndex + 1) / batchQueue.length) * 100);
			$bar.css('width', pct + '%');
			setStatus($status, wpfhAilData.i18n.batchRunning + ' (' + (batchIndex + 1) + '/' + batchQueue.length + ')', '');

			$.post(wpfhAilData.ajaxUrl, {
				action: 'wpfh_ail_pro_process_batch_item',
				nonce: wpfhAilData.nonce,
				post_id: postId,
				max_links: $('#wpfh-ail-batch-max-links').val() || 2
			})
				.done(function (res) {
					if (res && res.success) {
						$log.prepend('<div class="wpfh-ail-log-entry">#' + postId + ' ' + escapeHtml(res.data.title) + ' — inserted ' + parseInt(res.data.inserted, 10) + ' link(s)</div>');
					} else {
						var msg = (res && res.data && res.data.message) ? res.data.message : 'Skipped';
						$log.prepend('<div class="wpfh-ail-log-entry">#' + postId + ' — ' + escapeHtml(msg) + '</div>');
					}
				})
				.fail(function () {
					$log.prepend('<div class="wpfh-ail-log-entry">#' + postId + ' — Network error</div>');
				})
				.always(function () {
					batchIndex += 1;
					processNextBatchItem();
				});
		}

		$('#wpfh-ail-batch-start').on('click', function () {
			var $status = $('#wpfh-ail-batch-status');
			$('#wpfh-ail-batch-log').empty();
			$('#wpfh-ail-batch-progress-wrap').show();
			$('#wpfh-ail-batch-progress-bar').css('width', '0%');
			$('#wpfh-ail-batch-start').prop('disabled', true);
			$('#wpfh-ail-batch-stop').prop('disabled', false);

			$.post(wpfhAilData.ajaxUrl, {
				action: 'wpfh_ail_pro_get_batch_queue',
				nonce: wpfhAilData.nonce,
				post_type: $('#wpfh-ail-batch-post-type').val()
			})
				.done(function (res) {
					if (res && res.success && res.data.post_ids && res.data.post_ids.length) {
						batchQueue = res.data.post_ids;
						batchIndex = 0;
						batchRunning = true;
						processNextBatchItem();
					} else {
						setStatus($status, 'No published posts found for the selected filter.', 'error');
						$('#wpfh-ail-batch-start').prop('disabled', false);
						$('#wpfh-ail-batch-stop').prop('disabled', true);
					}
				})
				.fail(function () {
					setStatus($status, wpfhAilData.i18n.requestError, 'error');
					$('#wpfh-ail-batch-start').prop('disabled', false);
					$('#wpfh-ail-batch-stop').prop('disabled', true);
				});
		});

		$('#wpfh-ail-batch-stop').on('click', function () {
			batchRunning = false;
		});

		// 5. Pro: Orphan Page Detector.
		$('#wpfh-ail-scan-orphans-btn').on('click', function () {
			var $btn = $(this);
			var $status = $('#wpfh-ail-orphan-status');
			var $results = $('#wpfh-ail-orphan-results');
			$btn.prop('disabled', true);
			$results.empty();
			setStatus($status, wpfhAilData.i18n.scanning, '');

			$.post(wpfhAilData.ajaxUrl, {
				action: 'wpfh_ail_pro_scan_orphans',
				nonce: wpfhAilData.nonce
			})
				.done(function (res) {
					if (!res || !res.success) {
						setStatus($status, (res && res.data && res.data.message) ? res.data.message : wpfhAilData.i18n.requestError, 'error');
						return;
					}
					var d = res.data;
					setStatus($status, 'Scanned ' + d.total_scanned + ' published posts/pages. Found ' + d.orphan_count + ' orphan page(s).', 'success');
					if (!d.orphans || d.orphans.length === 0) {
						$results.html('<p>Great job! Every scanned page has at least one inbound internal link.</p>');
						return;
					}
					var html = '<table class="widefat striped"><thead><tr><th>Title</th><th>Type</th><th>Outbound Links</th><th>Actions</th></tr></thead><tbody>';
					d.orphans.forEach(function (item) {
						html += '<tr><td><strong>' + escapeHtml(item.title) + '</strong></td><td>' + escapeHtml(item.post_type) + '</td><td>' + parseInt(item.outbound, 10) + '</td><td><a href="' + escapeHtml(item.edit_url) + '" target="_blank" rel="noopener">Edit</a> | <a href="' + escapeHtml(item.url) + '" target="_blank" rel="noopener">View</a></td></tr>';
					});
					html += '</tbody></table>';
					$results.html(html);
				})
				.fail(function () {
					setStatus($status, wpfhAilData.i18n.requestError, 'error');
				})
				.always(function () {
					$btn.prop('disabled', false);
				});
		});

		// 6. Pro: Keyword -> URL Automation Rules.
		$('#wpfh-ail-add-rule-btn').on('click', function () {
			var row = '<tr class="wpfh-ail-rule-row">' +
				'<td><input type="text" class="regular-text wpfh-ail-rule-keyword" placeholder="e.g. Core Web Vitals" /></td>' +
				'<td><input type="url" class="regular-text wpfh-ail-rule-url" placeholder="https://example.com/core-web-vitals/" /></td>' +
				'<td><input type="number" class="small-text wpfh-ail-rule-max" min="1" max="10" value="1" /></td>' +
				'<td><input type="checkbox" class="wpfh-ail-rule-newtab" /></td>' +
				'<td><button type="button" class="button button-link-delete wpfh-ail-remove-rule">Remove</button></td>' +
				'</tr>';
			$('#wpfh-ail-rules-body').append(row);
		});

		$(document).on('click', '.wpfh-ail-remove-rule', function () {
			$(this).closest('tr').remove();
		});

		$('#wpfh-ail-save-rules-btn').on('click', function () {
			var $btn = $(this);
			var $status = $('#wpfh-ail-rules-status');
			var rules = [];

			$('#wpfh-ail-rules-body .wpfh-ail-rule-row').each(function () {
				var $r = $(this);
				var kw = $.trim($r.find('.wpfh-ail-rule-keyword').val() || '');
				var url = $.trim($r.find('.wpfh-ail-rule-url').val() || '');
				if (kw && url) {
					rules.push({
						keyword: kw,
						url: url,
						max_per_post: parseInt($r.find('.wpfh-ail-rule-max').val(), 10) || 1,
						new_tab: $r.find('.wpfh-ail-rule-newtab').is(':checked') ? 1 : 0
					});
				}
			});

			$btn.prop('disabled', true);
			$.post(wpfhAilData.ajaxUrl, {
				action: 'wpfh_ail_pro_save_rules',
				nonce: wpfhAilData.nonce,
				rules: JSON.stringify(rules)
			})
				.done(function (res) {
					if (res && res.success) {
						setStatus($status, res.data.message, 'success');
					} else {
						setStatus($status, (res && res.data && res.data.message) ? res.data.message : wpfhAilData.i18n.requestError, 'error');
					}
				})
				.fail(function () {
					setStatus($status, wpfhAilData.i18n.requestError, 'error');
				})
				.always(function () {
					$btn.prop('disabled', false);
				});
		});
	});
})(jQuery);
