/* Chart tips, country names, and the step-by-step security check. */
(function (d) {
	var tip;
	function hide() { if (tip) { tip.remove(); tip = null; } }
	function show(e) {
		var i = e.target.closest && e.target.closest('.yws-chart .b i');
		if (!i) { hide(); return; }
		if (tip && tip.of === i) { return; }
		hide();
		var t = i.dataset.t.split('|'), r = i.getBoundingClientRect();
		tip = d.createElement('div'); tip.className = 'yws-tip'; tip.of = i;
		var b = d.createElement('b'); b.textContent = t[0]; tip.append(b, 'Views: ' + t[1], d.createElement('br'), 'Visitors: ' + t[2]);
		d.body.appendChild(tip);
		tip.style.left = Math.max(8, Math.min(innerWidth - tip.offsetWidth - 8, r.left + r.width / 2 - tip.offsetWidth / 2)) + scrollX + 'px';
		tip.style.top = r.top + scrollY - tip.offsetHeight - 6 + 'px';
	}
	d.addEventListener('mouseover', show); d.addEventListener('focusin', show);
	d.addEventListener('focusout', hide); addEventListener('scroll', hide, { passive: true });

	try {
		var names = new Intl.DisplayNames([d.documentElement.lang || 'en'], { type: 'region' });
		d.querySelectorAll('[data-cc]').forEach(function (e) { if (e.dataset.cc) { e.textContent = names.of(e.dataset.cc); } });
	} catch (e) {}

	d.querySelectorAll('[data-sure]').forEach(function (f) {
		f.addEventListener('submit', function (e) { if (!confirm(f.dataset.sure)) { e.preventDefault(); } });
	});

	/* "Look" and "Delete" beside a flagged file. */
	function ask(what, file, then) {
		var f = new FormData(); f.append('action', 'yw_file'); f.append('_ajax_nonce', go.dataset.nonce); f.append('do', what); f.append('file', file);
		fetch(ajaxurl, { method: 'POST', body: f, credentials: 'same-origin' }).then(function (x) { return x.json(); }).then(then, function () { then({ data: 'No answer from the server.' }); });
	}
	function files(list, ul) {
		list.forEach(function (file) {
			var li = d.createElement('li'), a = d.createElement('button'), b = d.createElement('button'), t = d.createElement('code');
			t.textContent = file; a.type = b.type = 'button'; a.className = b.className = 'button-link'; a.textContent = 'Look'; b.textContent = 'Delete'; b.classList.add('button-link-delete');
			li.append(t, ' ', a, ' · ', b); ul.appendChild(li);
			a.onclick = function () { ask('look', file, function (r) { var p = li.querySelector('pre') || li.appendChild(d.createElement('pre')); p.textContent = r.data || '(empty)'; }); };
			b.onclick = function () { if (confirm('Delete ' + file + '? This cannot be undone here.')) { ask('delete', file, function (r) { if (r.success) { li.textContent = file + ' – deleted'; } else { alert(r.data); } }); } };
		});
	}

	var go = d.getElementById('ysc-go'), list = d.getElementById('ysc-out'), say = d.getElementById('ysc-say');
	if (go) {
		go.onclick = async function () {
			go.disabled = true; list.textContent = '';
			var steps = JSON.parse(go.dataset.steps), bad = 0, warn = 0;
			for (var n = 0; n < steps.length; n++) {
				say.textContent = 'Checking ' + (n + 1) + ' of ' + steps.length + ': ' + steps[n][1] + '…';
				var f = new FormData(); f.append('action', 'yw_check'); f.append('_ajax_nonce', go.dataset.nonce); f.append('step', steps[n][0]);
				var out;
				try { out = await (await fetch(ajaxurl, { method: 'POST', body: f, credentials: 'same-origin' })).json(); } catch (e) { out = null; }
				(out && out.success ? out.data : [['warn', steps[n][1], 'This check did not finish on this server.', []]]).forEach(function (r) {
					var li = d.createElement('li'), b = d.createElement('b'), x = d.createElement('div'), h = d.createElement('h3'), p = d.createElement('p');
					li.className = r[0]; b.textContent = { ok: '✓', warn: '!', bad: '✕' }[r[0]] || 'i'; h.textContent = r[1]; p.textContent = r[2]; x.append(h, p);
					if (r[3] && r[3].length) { var u = d.createElement('ul'); r[3].forEach(function (s) { var l = d.createElement('li'); l.textContent = s; u.appendChild(l); });
if (r[4]) { files(r[4], u); } x.appendChild(u); }
					li.append(b, x);
					if (r[0] === 'bad') { bad++; } if (r[0] === 'warn') { warn++; }
					var next = r[0] === 'bad' ? list.firstChild : r[0] === 'warn' ? list.querySelector('li:not(.bad)') : null;
					list.insertBefore(li, next);
				});
			}
			say.textContent = bad || warn ? bad + ' to act on, ' + warn + ' to look at.' : 'Nothing suspicious found.';
			go.disabled = false;
		};
	}
})(document);
