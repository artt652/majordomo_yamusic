/* Yandex.Music: track info and controls for the OS / browser (Media Session API):
   lock screen, notification shade, media keys, headset buttons, the browser's media hub */
(function () {
	if (window.ymMediaSession) return;

	// The player's own window and, when it sits in a frame, the top page too: browsers differ in
	// which frame they take the session from
	var targets = function () {
		var list = [];
		try {
			if ('mediaSession' in navigator) list.push(window);
		} catch (e) {}
		try {
			if (window.top !== window && 'mediaSession' in window.top.navigator) list.push(window.top);
		} catch (e) {}
		return list;
	};
	var each = function (fn) {
		targets().forEach(function (w) {
			try {
				fn(w.navigator.mediaSession, w);
			} catch (e) {}
		});
	};
	var current = function () {
		return document.getElementById('musicPlayer');
	};
	var call = function (name) {
		if (window.ymXfade && window.ymXfade.log) window.ymXfade.log('media session: ' + name);
		if (typeof window[name] === 'function') window[name]();
	};
	var plain = function (html) {
		var el = document.createElement('textarea');
		el.innerHTML = String(html || '');
		return el.value;
	};

	var position = function () {
		var a = current();
		if (!a || !a.duration || !isFinite(a.duration)) return;
		each(function (ms) {
			if (ms.setPositionState) ms.setPositionState({duration: a.duration, playbackRate: a.playbackRate || 1, position: Math.min(a.currentTime, a.duration)});
		});
	};
	var seekTo = function (sec) {
		var a = current();
		if (!a || !a.duration || !isFinite(a.duration)) return;
		a.currentTime = Math.min(Math.max(0, sec), Math.max(0, a.duration - 0.5));
		position();
	};

	var handlers = {
		play: function () { call('startPlayMusic'); },
		pause: function () { call('pausePlayMusic'); },
		stop: function () { call('pausePlayMusic'); },
		previoustrack: function () { call('prevPlayMusic'); },
		nexttrack: function () { call('nextPlayMusic'); },
		seekto: function (d) { if (d && isFinite(d.seekTime)) seekTo(d.seekTime); },
		seekbackward: function (d) { var a = current(); if (a) seekTo(a.currentTime - ((d && d.seekOffset) || 10)); },
		seekforward: function (d) { var a = current(); if (a) seekTo(a.currentTime + ((d && d.seekOffset) || 10)); }
	};
	var bound = false;
	var bind = function () {
		each(function (ms) {
			Object.keys(handlers).forEach(function (action) {
				try {
					ms.setActionHandler(action, handlers[action]);
				} catch (e) {} // not every browser knows every action
			});
		});
		bound = true;
	};

	window.ymMediaSession = {
		// t: track as json.php returns it (NAMESONG, ARTISTS, COVER)
		update: function (t) {
			if (!t) return;
			if (!bound) bind();
			var cover = String(t.COVER || '');
			var art = [];
			if (cover) {
				var abs = new URL(cover, location.href).href;
				art.push({src: abs.replace('200x200', '400x400'), sizes: '400x400', type: 'image/jpeg'});
				art.push({src: abs, sizes: '200x200', type: 'image/jpeg'});
			}
			each(function (ms, w) {
				ms.metadata = new w.MediaMetadata({title: plain(t.NAMESONG), artist: plain(t.ARTISTS), album: '', artwork: art});
			});
			position();
		}
	};

	// Playing / paused state, also for an audio element the crossfade put in place
	var state = function () {
		var a = current();
		var playing = !!(a && a.getAttribute('src') && !a.paused);
		each(function (ms) {
			ms.playbackState = playing ? 'playing' : 'paused';
		});
		position();
	};
	['play', 'pause', 'ended', 'seeked', 'durationchange'].forEach(function (name) {
		document.addEventListener(name, function () {
			if (bound) state();
		}, true);
	});

	// The top page must not keep handlers of a player that is gone
	window.addEventListener('pagehide', function () {
		if (!bound) return;
		try {
			if (window.top === window) return;
			var ms = window.top.navigator.mediaSession;
			Object.keys(handlers).forEach(function (action) {
				try {
					ms.setActionHandler(action, null);
				} catch (e) {}
			});
			ms.metadata = null;
			ms.playbackState = 'none';
		} catch (e) {}
	});
})();
