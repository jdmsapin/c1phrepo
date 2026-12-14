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
