// Send the current track to a MajorDoMo terminal from a player button.
// Markup: <span class="ymTermPick"><i ...></i><select onchange="ymTerminalPick(this)">...</select></span>
// The transparent <select> covers the icon, so the native list opens above iframes.
(function () {
	if (window.ymTerminalPick) return;
	var T = function (k) { return (window.ymLang && window.ymLang[k]) || k; };

	// Set by the player when a track starts: {playlist, owner, song}
	window.ymCurrentTrack = window.ymCurrentTrack || null;

	window.ymTerminalTrackUrl = function (base) {
		var t = window.ymCurrentTrack;
		if (!t || !t.song) {
			// Docked mode: the track plays in the floating player of the top page
			try {
				var top = window.top, dock = top.ymHomeDock;
				t = (dock && dock.active && dock.player && dock.player.ymCurrentTrack) || (top !== window ? top.ymCurrentTrack : null);
			} catch (e) {
				t = null;
			}
		}
		if (!t || !t.song) return '';
		return base + '/modules/yamusic/pl.php?playlistID=' + encodeURIComponent(t.playlist) +
			'&owner=' + encodeURIComponent(t.owner) + '&songID=' + encodeURIComponent(t.song);
	};

	var setState = function (wrap, state) {
		wrap.classList.remove('ym-act-busy', 'ym-act-ok', 'ym-act-fail');
		if (!state) return;
		void wrap.offsetWidth;
		wrap.classList.add('ym-act-' + state);
		if (state !== 'busy') setTimeout(function () { wrap.classList.remove('ym-act-' + state); }, 1500);
	};

	// sel.dataset: base (internal URL), fallback (URL when nothing is playing)
	// onResult(ok, text) is optional; without it the result goes to the icon title.
	window.ymTerminalPick = function (sel, onResult) {
		var terminal = sel.value;
		sel.selectedIndex = 0;
		if (!terminal) return;
		var wrap = sel.parentNode;
		var report = function (ok, text) {
			setState(wrap, ok ? 'ok' : 'fail');
			wrap.title = text;
			if (onResult) onResult(ok, text);
		};
		var url = window.ymTerminalTrackUrl(sel.getAttribute('data-base') || '') || sel.getAttribute('data-fallback') || '';
		if (!url) {
			report(false, T('START_TRACK_FIRST'));
			return;
		}
		setState(wrap, 'busy');
		var xhr = new XMLHttpRequest();
		xhr.open('GET', '/modules/yamusic/ajax.php?action=sendOnTerminal&pl=' + encodeURIComponent(url) + '&terminal=' + encodeURIComponent(terminal));
		xhr.timeout = 30000;
		xhr.onload = function () {
			var r = null;
			try { r = JSON.parse(xhr.responseText); } catch (e) {}
			var name = (r && r.terminal) ? r.terminal : terminal;
			if (xhr.status !== 200 || !r) return report(false, T('TERMINAL') + ' ' + name + ': HTTP ' + xhr.status);
			if (r.status !== 'OK') return report(false, T('TERMINAL') + ' ' + name + ': ' + ((r.responce && r.responce.error) || T('ERROR_SHORT')));
			if (r.success === false) return report(false, T('TERMINAL') + ' ' + name + ': ' + (r.responce || T('CMD_REJECTED')));
			report(true, T('SENT_TERMINAL') + ' ' + name);
		};
		xhr.onerror = function () { report(false, T('SEND_TERMINAL_ERROR')); };
		xhr.ontimeout = function () { report(false, T('TERMINAL') + ' ' + terminal + ': ' + T('NO_ANSWER')); };
		xhr.send();
	};
})();
