/* Printable A6 review card: QR code and print button. */
(function () {
	var el = document.getElementById('qr');
	if (el && window.qrcode) {
		var qr = qrcode(0, 'M');
		qr.addData(el.getAttribute('data-url'));
		qr.make();
		el.innerHTML = qr.createSvgTag({ cellSize: 4, margin: 0, scalable: true });
	}
	var btn = document.getElementById('rmgr-card-print');
	if (btn) {
		btn.addEventListener('click', function () { window.print(); });
	}
})();
