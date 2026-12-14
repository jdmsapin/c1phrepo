/* Draws the ticket QR code in the browser and wires the download / print buttons. */
(function () {
	var box = document.getElementById('tkt-qr');
	if (box && window.qrcode) {
		var qr = window.qrcode(0, 'M');
		qr.addData(box.getAttribute('data-code'));
		qr.make();
		// Plain SVG with no margin: the white card around it is the quiet zone.
		box.innerHTML = qr.createSvgTag({ cellSize: 6, margin: 0, scalable: true });
	}

	var print = document.getElementById('tkt-print');
	if (print) {
		print.addEventListener('click', function () { window.print(); });
	}

	var png = document.getElementById('tkt-png');
	if (png) {
		png.addEventListener('click', function () {
			var ticket = document.getElementById('tkt');
			if (!window.html2canvas || !ticket) { window.print(); return; }
			png.disabled = true;
			document.body.classList.add('tkt-exporting');
			window.html2canvas(ticket, { scale: 2, useCORS: true, backgroundColor: null }).then(function (canvas) {
				var a = document.createElement('a');
				a.download = window.c1phTicketFile || 'ticket.png';
				a.href = canvas.toDataURL('image/png');
				document.body.appendChild(a);
				a.click();
				a.remove();
			}).catch(function () {
				window.print();
			}).then(function () {
				document.body.classList.remove('tkt-exporting');
				png.disabled = false;
			});
		});
	}
})();
