(function ($) {
	'use strict';

	if (typeof window.wpfhArrData === 'undefined') {
		return;
	}

	var data = window.wpfhArrData;
	var bulkRunning = false;
	var bulkStopRequested = false;

	/**
	 * Sync preset model dropdown & Custom Endpoint row when AI Provider changes.
	 */
	function bindProviderSwitcher() {
		var $provider = $('#wpfh-arr-provider');
		if (!$provider.length) {
			return;
		}

		$provider.on('change', function () {
			var key = $(this).val();
			var info = data.providers && data.providers[key] ? data.providers[key] : null;
			var $model = $('#wpfh-arr-model');
			var $epRow = $('.wpfh-arr-custom-ep-row');

			if (key === 'custom') {
				$epRow.show();
			} else {
				$epRow.hide();
			}

			if (info && Array.isArray(info.models) && $model.length) {
				$model.empty();
				info.models.forEach(function (m) {
					$model.append($('<option>', { value: m, text: m }));
				});
			}
		});
	}

	/**
	 * Settings Page: Test BYOK API Connection.
	 */
	function bindTestConnection() {
		var $btn = $('#wpfh-arr-test-btn');
		if (!$btn.length) {
			return;
		}

		$btn.on('click', function () {
			var $status = $('#wpfh-arr-test-status');
			$btn.prop('disabled', true);
			$status.removeClass('is-ok is-err').text(data.i18n.testing);

			$.post(data.ajaxUrl, {
				action: 'wpfh_arr_test_connection',
				nonce: data.nonce,
				provider: $('#wpfh-arr-provider').val(),
				api_key: $('#wpfh-arr-api-key').val(),
				model: $('#wpfh-arr-model').val(),
				custom_model: $('#wpfh-arr-custom-model').val(),
				custom_endpoint: $('#wpfh-arr-custom-endpoint').val()
			})
				.done(function (resp) {
					if (resp && resp.success) {
						$status.removeClass('is-err').addClass('is-ok').text(resp.data.message);
					} else {
						var msg = resp && resp.data && resp.data.message ? resp.data.message : data.i18n.errorGeneric;
						$status.removeClass('is-ok').addClass('is-err').text(msg);
					}
				})
				.fail(function () {
					$status.removeClass('is-ok').addClass('is-err').text(data.i18n.errorGeneric);
				})
				.always(function () {
					$btn.prop('disabled', false);
				});
		});
	}

	/**
	 * Ensure our status/regenerate bar exists inside the native WP inline #replyrow.
	 */
	function getOrCreateReplyBar(commentId, postId) {
		var $replyContainer = $('#replycontainer');
		if (!$replyContainer.length) {
			return $();
		}

		var $bar = $('#wpfh-arr-reply-bar');
		if (!$bar.length) {
			$bar = $(
				'<div id="wpfh-arr-reply-bar" class="wpfh-arr-reply-bar" aria-live="polite">' +
					'<span class="wpfh-arr-reply-msg"></span>' +
					'<button type="button" class="button button-small wpfh-arr-regen-btn"></button>' +
				'</div>'
			);
			$bar.find('.wpfh-arr-regen-btn').text(data.i18n.regenerateBtn);
			$replyContainer.before($bar);
		}

		$bar.data('comment-id', commentId);
		$bar.data('post-id', postId);
		return $bar;
	}

	/**
	 * Request an AI reply draft via AJAX and populate #replycontent.
	 */
	function requestAiDraft(commentId, postId) {
		var $bar = getOrCreateReplyBar(commentId, postId);
		var $msg = $bar.find('.wpfh-arr-reply-msg');
		var $regen = $bar.find('.wpfh-arr-regen-btn');
		var $textarea = $('#replycontent');

		$bar.removeClass('is-ok is-warn is-err').show();
		$msg.text(data.i18n.generating);
		$regen.prop('disabled', true);

		$.post(data.ajaxUrl, {
			action: 'wpfh_arr_generate_draft',
			nonce: data.nonce,
			comment_id: commentId
		})
			.done(function (resp) {
				if (resp && resp.success && resp.data && resp.data.draft) {
					if ($textarea.length) {
						$textarea.val(resp.data.draft).trigger('input').trigger('change').focus();
					}
					if (resp.data.is_low_star && data.isPro) {
						$bar.removeClass('is-err is-ok').addClass('is-warn');
						$msg.text(data.i18n.lowStarNotice);
					} else {
						$bar.removeClass('is-err is-warn').addClass('is-ok');
						$msg.text(data.i18n.draftReady);
					}
				} else {
					var err = resp && resp.data && resp.data.message ? resp.data.message : data.i18n.errorGeneric;
					$bar.removeClass('is-ok is-warn').addClass('is-err');
					$msg.text(err);
				}
			})
			.fail(function () {
				$bar.removeClass('is-ok is-warn').addClass('is-err');
				$msg.text(data.i18n.errorGeneric);
			})
			.always(function () {
				$regen.prop('disabled', false);
			});
	}

	/**
	 * Comments Screen: Handle "AI Reply Draft" button click.
	 */
	function bindCommentRowAction() {
		$(document).on('click', '.wpfh-arr-draft-btn', function (e) {
			e.preventDefault();
			var $btn = $(this);
			var commentId = parseInt($btn.data('comment-id'), 10);
			var postId = parseInt($btn.data('post-id'), 10);
			var savedDraft = $btn.attr('data-saved-draft') || '';

			if (!commentId) {
				return;
			}

			if (typeof window.commentReply !== 'undefined' && typeof window.commentReply.open === 'function') {
				window.commentReply.open(String(commentId), String(postId), 'reply');
			}

			if (savedDraft.trim() !== '') {
				var $bar = getOrCreateReplyBar(commentId, postId);
				var $textarea = $('#replycontent');
				if ($textarea.length) {
					$textarea.val(savedDraft).trigger('input').trigger('change').focus();
				}
				$bar.removeClass('is-err is-warn').addClass('is-ok').show();
				$bar.find('.wpfh-arr-reply-msg').text(data.i18n.draftReady);
				return;
			}

			requestAiDraft(commentId, postId);
		});

		$(document).on('click', '.wpfh-arr-regen-btn', function (e) {
			e.preventDefault();
			var $bar = $('#wpfh-arr-reply-bar');
			var commentId = parseInt($bar.data('comment-id'), 10);
			var postId = parseInt($bar.data('post-id'), 10);
			if (commentId) {
				requestAiDraft(commentId, postId);
			}
		});

		$(document).on('click', '.wpfh-arr-publish-saved-btn', function (e) {
			e.preventDefault();
			var $btn = $(this);
			var commentId = parseInt($btn.data('comment-id'), 10);
			if (!commentId) {
				return;
			}

			$btn.prop('disabled', true).text(data.i18n.publishing);
			$.post(data.ajaxUrl, {
				action: 'wpfh_arr_pro_publish_draft',
				nonce: data.nonce,
				comment_id: commentId
			})
				.done(function (resp) {
					if (resp && resp.success) {
						$btn.closest('.wpfh-arr-saved-draft-box').fadeOut(200, function () {
							$(this).remove();
						});
					} else {
						var err = resp && resp.data && resp.data.message ? resp.data.message : data.i18n.errorGeneric;
						$btn.prop('disabled', false).text(err);
					}
				})
				.fail(function () {
					$btn.prop('disabled', false).text(data.i18n.errorGeneric);
				});
		});
	}

	/**
	 * Pro Settings Workspace: Bulk Comment & Review Reply Queue.
	 */
	function bindBulkQueue() {
		var $start = $('#wpfh-arr-bulk-start');
		var $stop = $('#wpfh-arr-bulk-stop');
		if (!$start.length) {
			return;
		}

		$stop.on('click', function () {
			bulkStopRequested = true;
			$stop.prop('disabled', true);
		});

		$start.on('click', function () {
			if (bulkRunning) {
				return;
			}

			var scope = $('#wpfh-arr-bulk-scope').val();
			var mode = $('#wpfh-arr-bulk-mode').val();
			var limit = parseInt($('#wpfh-arr-bulk-limit').val(), 10) || 20;

			var $wrap = $('#wpfh-arr-bulk-progress-wrap');
			var $fill = $('#wpfh-arr-bulk-progress-fill');
			var $status = $('#wpfh-arr-bulk-status');
			var $log = $('#wpfh-arr-bulk-log');

			bulkRunning = true;
			bulkStopRequested = false;
			$start.prop('disabled', true);
			$stop.prop('disabled', false);
			$wrap.show();
			$fill.css('width', '0%');
			$log.empty();
			$status.text(data.i18n.bulkStarting);

			$.post(data.ajaxUrl, {
				action: 'wpfh_arr_pro_get_queue',
				nonce: data.nonce,
				scope: scope,
				limit: limit
			})
				.done(function (resp) {
					if (!resp || !resp.success || !resp.data || !Array.isArray(resp.data.items)) {
						var err = resp && resp.data && resp.data.message ? resp.data.message : data.i18n.errorGeneric;
						$status.text(err);
						finishBulk();
						return;
					}

					var items = resp.data.items;
					var total = items.length;
					if (total === 0) {
						$fill.css('width', '100%');
						$status.text(data.i18n.bulkDone + ' (0)');
						finishBulk();
						return;
					}

					var index = 0;

					function processNext() {
						if (bulkStopRequested) {
							$status.text(data.i18n.bulkStopped);
							finishBulk();
							return;
						}
						if (index >= total) {
							$fill.css('width', '100%');
							$status.text(data.i18n.bulkDone + ' (' + total + '/' + total + ')');
							finishBulk();
							return;
						}

						var item = items[index];
						var pct = Math.round((index / total) * 100);
						$fill.css('width', pct + '%');
						$status.text('Processing #' + item.id + ' (' + (index + 1) + '/' + total + ')...');

						$.post(data.ajaxUrl, {
							action: 'wpfh_arr_pro_process_item',
							nonce: data.nonce,
							comment_id: item.id,
							mode: mode
						})
							.done(function (r) {
								var $li = $('<li>');
								if (r && r.success) {
									var label = r.data.mode === 'publish_reply' ? 'Published' : 'Draft saved';
									$li.text('#' + item.id + ' (' + item.author + '): ' + label);
								} else {
									var eMsg = r && r.data && r.data.message ? r.data.message : data.i18n.errorGeneric;
									$li.text('#' + item.id + ' ERROR: ' + eMsg);
								}
								$log.prepend($li);
							})
							.fail(function () {
								$log.prepend($('<li>').text('#' + item.id + ' ERROR: ' + data.i18n.errorGeneric));
							})
							.always(function () {
								index += 1;
								processNext();
							});
					}

					processNext();
				})
				.fail(function () {
					$status.text(data.i18n.errorGeneric);
					finishBulk();
				});

			function finishBulk() {
				bulkRunning = false;
				$start.prop('disabled', false);
				$stop.prop('disabled', true);
			}
		});
	}

	$(function () {
		bindProviderSwitcher();
		bindTestConnection();
		bindCommentRowAction();
		bindBulkQueue();
	});
})(jQuery);
