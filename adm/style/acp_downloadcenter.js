/* Download Center — melhorias do ACP (progressivas; os formulários funcionam sem JavaScript). */
(function () {
	'use strict';

	function ready(fn) {
		if (document.readyState !== 'loading') {
			fn();
		} else {
			document.addEventListener('DOMContentLoaded', fn);
		}
	}

	ready(function () {
		var root = document.querySelector('.dca-admin');
		if (!root) {
			return;
		}

		// Destructive buttons stay disabled until their confirmation checkbox is ticked.
		Array.prototype.forEach.call(root.querySelectorAll('[data-dca-arm]'), function (box) {
			var button = document.getElementById(box.getAttribute('data-dca-arm'));
			if (!button) {
				return;
			}
			var sync = function () {
				button.disabled = !box.checked;
			};
			box.addEventListener('change', sync);
			sync();
		});

		// Copy-to-clipboard for read-only URL fields.
		Array.prototype.forEach.call(root.querySelectorAll('[data-dca-copy]'), function (button) {
			button.addEventListener('click', function () {
				var input = document.getElementById(button.getAttribute('data-dca-copy'));
				if (!input) {
					return;
				}
				var done = function () {
					var label = button.getAttribute('data-dca-copied');
					if (!label) {
						return;
					}
					var original = button.innerHTML;
					button.textContent = label;
					window.setTimeout(function () {
						button.innerHTML = original;
					}, 1600);
				};
				input.select();
				if (navigator.clipboard && window.isSecureContext) {
					navigator.clipboard.writeText(input.value).then(done, function () {});
				} else {
					try {
						if (document.execCommand('copy')) {
							done();
						}
					} catch (e) {
						// Selection remains so the URL can be copied manually.
					}
				}
			});
		});
	});
})();

/* Barra de BBCode, tipo de download e filtro da lista de arquivos (antes ficavam dentro do template). */
(function () {
    function insertAtCursor(textarea, before, after) {
        if (!textarea) { return; }
        var start = textarea.selectionStart || 0;
        var end = textarea.selectionEnd || 0;
        var value = textarea.value;
        var selected = value.substring(start, end);
        textarea.value = value.substring(0, start) + before + selected + after + value.substring(end);
        textarea.focus();
        var cursor = start + before.length + selected.length + after.length;
        if (textarea.setSelectionRange) { textarea.setSelectionRange(cursor, cursor); }
    }
    document.addEventListener('click', function (event) {
        var button = event.target.closest ? event.target.closest('[data-downloadcenter-bbcode-toolbar] button[data-bbcode]') : null;
        if (!button) { return; }
        event.preventDefault();
        var toolbar = button.closest('[data-downloadcenter-bbcode-toolbar]');
        var textarea = toolbar ? toolbar.parentNode.querySelector('textarea') : null;
        var tag = button.getAttribute('data-bbcode');
        var map = {
            b: ['[b]', '[/b]'],
            i: ['[i]', '[/i]'],
            u: ['[u]', '[/u]'],
            s: ['[s]', '[/s]'],
            quote: ['[quote]', '[/quote]'],
            code: ['[code]', '[/code]'],
            url: ['[url]', '[/url]'],
            list: ['[list]\n[*]', '\n[/list]']
        };
        if (map[tag]) { insertAtCursor(textarea, map[tag][0], map[tag][1]); }
    });
    document.addEventListener('change', function (event) {
        var select = event.target && event.target.matches && event.target.matches('[data-bbcode-size]') ? event.target : null;
        if (!select || !select.value) { return; }
        var toolbar = select.closest('[data-downloadcenter-bbcode-toolbar]');
        var textarea = toolbar ? toolbar.parentNode.querySelector('textarea') : null;
        insertAtCursor(textarea, '[size=' + select.value + ']', '[/size]');
        select.value = '';
    });
    document.addEventListener('change', function (event) {
        var color = event.target && event.target.matches && event.target.matches('[data-bbcode-color]') ? event.target : null;
        if (!color || !color.value) { return; }
        var toolbar = color.closest('[data-downloadcenter-bbcode-toolbar]');
        var textarea = toolbar ? toolbar.parentNode.querySelector('textarea') : null;
        insertAtCursor(textarea, '[color=' + color.value + ']', '[/color]');
    });
    document.addEventListener('change', function (event) {
        var target = event.target;
        if (!target || (target.id !== 'download_existing_file' && target.id !== 'download_upload')) { return; }
        var hasFile = target.id === 'download_upload' ? target.files && target.files.length : target.value;
        var type = document.getElementById('download_type');
        if (hasFile && type) { type.value = 'local'; }
    });
    document.addEventListener('input', function (event) {
        var input = event.target && event.target.matches && event.target.matches('[data-downloadcenter-file-filter]') ? event.target : null;
        if (!input) { return; }
        var select = document.getElementById(input.getAttribute('data-target'));
        if (!select) { return; }
        var query = input.value.toLowerCase();
        Array.prototype.forEach.call(select.options, function (option, index) {
            if (index === 0) { option.hidden = false; return; }
            var haystack = (option.getAttribute('data-search') || option.textContent || '').toLowerCase();
            option.hidden = query && haystack.indexOf(query) === -1;
        });
    });

}());
