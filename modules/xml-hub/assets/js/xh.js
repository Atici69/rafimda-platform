(function () {
	var s = document.getElementById('xh-src');
	if (!s) { return; }
	function f() {
		document.getElementById('xh-url').style.display = s.value === 'url' ? '' : 'none';
		document.getElementById('xh-file').style.display = s.value === 'file' ? '' : 'none';
	}
	s.addEventListener('change', f);
	f();
})();

(function () {
	var el = document.querySelector('[data-xh-refresh]');
	if (!el) { return; }
	var sec = parseInt(el.getAttribute('data-xh-refresh'), 10) || 4;
	setTimeout(function () { if (!document.hidden) { location.reload(); } else { document.addEventListener('visibilitychange', function () { if (!document.hidden) { location.reload(); } }); } }, sec * 1000);
})();
(function () {
	var f = document.querySelector('.xh-auto__form');
	if (!f) { return; }
	f.addEventListener('submit', function (e) {
		var u = f.querySelector('[name=url]'), fl = f.querySelector('[name=xml_file]');
		if (!u.value.trim() && (!fl.files || !fl.files.length)) { e.preventDefault(); alert('XML adresini yapıştırın veya bir XML dosyası seçin.'); return; }
		var b = f.querySelector('button[type=submit]'); b.disabled = true; b.textContent = 'XML okunuyor, ürünler aktarılıyor…';
	});
})();
