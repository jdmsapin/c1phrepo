/* Turn EID letters into capitals as the person types or pastes. */
(function () {
	function upper(input) {
		var start = input.selectionStart, end = input.selectionEnd;
		var next = input.value.toUpperCase();
		if (next !== input.value) {
			input.value = next;
			try { input.setSelectionRange(start, end); } catch (e) {}
		}
	}
	function init() {
		var eid = document.getElementById('c1ph_eid');
		if (!eid) { return; }
		eid.addEventListener('input', function () { upper(eid); });
		upper(eid);
	}
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})();

/* reCAPTCHA v3: get a fresh token right before each submit. */
(function () {
	var cfg = window.c1phRecaptcha;
	if (!cfg || !cfg.siteKey) { return; }

	function init() {
		var form = document.querySelector('.c1ph-reg__form');
		if (!form) { return; }
		var field = form.querySelector('input[name="' + cfg.field + '"]');
		var busy = false;

		form.addEventListener('submit', function (e) {
			if (form.dataset.c1phVerified === '1') { return; }
			e.preventDefault();
			if (busy) { return; }
			busy = true;

			var button = form.querySelector('.c1ph-reg__submit');
			if (button) { button.disabled = true; }

			function send(token) {
				if (field) { field.value = token || ''; }
				form.dataset.c1phVerified = '1';
				form.submit();
			}

			if (!window.grecaptcha || !window.grecaptcha.ready) {
				send(''); // Script blocked or failed to load; the server decides.
				return;
			}
			window.grecaptcha.ready(function () {
				window.grecaptcha.execute(cfg.siteKey, { action: cfg.action }).then(send, function () { send(''); });
			});
		});
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})();
