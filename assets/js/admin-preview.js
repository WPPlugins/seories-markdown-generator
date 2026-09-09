/**
 * Admin Preview JavaScript.
 *
 * Handles copying Markdown content from preview textarea to clipboard with accessible feedback.
 *
 * @package AI_Markdown_Generator
 */

document.addEventListener('DOMContentLoaded', function () {
	var copyBtn = document.getElementById('copy-btn');
	var textarea = document.getElementById('markdown-content');
	var copyStatus = document.getElementById('copy-status');

	if (!copyBtn || !textarea || !copyStatus) {
		return;
	}

	copyBtn.addEventListener('click', function () {
		var textToCopy = textarea.value;

		function showSuccess() {
			copyStatus.textContent = copyStatus.getAttribute('data-success-text') || 'Copied to clipboard.';
			copyStatus.className = 'copy-status success';
		}

		function showError() {
			copyStatus.textContent = copyStatus.getAttribute('data-error-text') || 'Automatic copy failed. You can select the text and use Ctrl+C.';
			copyStatus.className = 'copy-status error';
		}

		function fallbackCopy() {
			try {
				textarea.focus();
				textarea.select();
				if (typeof textarea.setSelectionRange === 'function') {
					textarea.setSelectionRange(0, textToCopy.length);
				}
				var successful = document.execCommand('copy');
				if (successful) {
					showSuccess();
				} else {
					showError();
				}
			} catch (err) {
				showError();
			}
		}

		if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
			navigator.clipboard.writeText(textToCopy).then(function () {
				showSuccess();
			}).catch(function () {
				fallbackCopy();
			});
		} else {
			fallbackCopy();
		}
	});
});
