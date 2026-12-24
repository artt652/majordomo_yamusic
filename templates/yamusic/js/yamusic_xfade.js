/* Yandex.Music: preload of the next track and crossfade into it */
(function () {
	if (window.ymXfade) return;

	// Some browsers (iOS) ignore audio.volume: no fading there, only the gapless switch
	var volumeWorks = (function () {
		try {
			var a = document.createElement('audio');
			a.volume = 0.5;
			return Math.abs(a.volume - 0.5) < 0.01;
		} catch (e) {
			return false;
		}
	})();

	var x = window.ymXfade = {
		fade: 5,          // seconds, 0 = switch without fading
		lead: 25,         // start loading the next track this many seconds before the fade
		opts: null,       // {nextUrl: fn() -> json url or '', show: fn(track)}
		next: null,       // {track, audio, ready}
		loading: false,
		fading: null,     // {old, timer}
		watchTimer: null,

		init: function (opts) {
			x.opts = opts;
			//Remember what is shown: an early shown track is taken back if its switch fails
			if (opts.show && !opts.show.ymWrapped) {
				var show = opts.show;
				opts.show = function (t) {
					x.shown = t;
					return show.apply(this, arguments);
				};
				opts.show.ymWrapped = true;
			}
			if (opts.fade !== undefined && isFinite(opts.fade)) x.fade = Math.max(0, Math.min(15, +opts.fade));
			if (!volumeWorks) x.fade = 0;
			if (!x.watchTimer) {
				x.watchTimer = setInterval(x.watch, 400);
				// timeupdate keeps coming from the media pipeline when timers are throttled
				document.addEventListener('timeupdate', function (e) {
					if (e.target === x.current()) x.watch();
				}, true);
				// Going to the background in the middle of a fade: finish it at once
				document.addEventListener('visibilitychange', function () {
					var a = x.current();
					x.log('visibility, audio ' + (a && a.getAttribute('src') ? (a.paused ? 'paused' : 'playing') : 'empty'));
					if (x.hidden()) x.finish();
				});
				// Some browsers / WebViews pause media when the page goes to the background.
				// A pause nobody asked for while hidden: start again (at most every 5 s).
				document.addEventListener('pause', function (e) {
					var a = e.target;
					if (a !== x.current()) return;
					var wanted = Date.now() - x.userPauseAt < 1500;
					var atEnd = a.ended || (a.duration && a.duration - a.currentTime < 0.5);
					x.log('pause' + (wanted ? ' (user)' : '') + (atEnd ? ' (end)' : '') + ' t=' + Math.round(a.currentTime));
					if (wanted || atEnd || !x.hidden() || !a.getAttribute('src')) return;
					if (Date.now() - x.lastRevive < 5000) return;
					x.lastRevive = Date.now();
					setTimeout(function () {
						if (!a.paused || a !== x.current()) return;
						var p = a.play();
						x.log('resume after background pause');
						if (p && p.catch) p.catch(function (err) { x.log('resume refused: ' + (err && err.name)); });
					}, 300);
				}, true);
				document.addEventListener('play', function (e) {
					if (e.target === x.current()) x.log('play t=' + Math.round(e.target.currentTime));
				}, true);
			}
		},

		// Debug log in localStorage (yamusicLog), shown by frame_player.php?showlog=1
		log: function (msg) {
			try {
				var list = JSON.parse(localStorage.getItem('yamusicLog') || '[]');
				var d = new Date();
				list.push(('0' + d.getHours()).slice(-2) + ':' + ('0' + d.getMinutes()).slice(-2) + ':' + ('0' + d.getSeconds()).slice(-2) + ' [' + document.visibilityState + '] ' + msg);
				if (list.length > 200) list = list.slice(-200);
				localStorage.setItem('yamusicLog', JSON.stringify(list));
			} catch (e) {}
		},

		// Pauses asked for by the user, the player buttons or the OS (media session)
		userPauseAt: 0,
		userPause: function () {
			x.userPauseAt = Date.now();
		},
		lastRevive: 0,

		setFade: function (sec) {
			x.fade = volumeWorks ? Math.max(0, Math.min(15, +sec || 0)) : 0;
		},

		current: function () {
			return document.getElementById('musicPlayer');
		},

		// Page in the background (screen off, other tab): no fading, timers are slowed down there.
		// The switch then reuses the element that is already playing: browsers may refuse to start
		// a new audio element in the background.
		hidden: function () {
			return document.visibilityState === 'hidden';
		},

		// Switch this close to the end without fading: the next track already plays when this one
		// ends, so the OS media notification never sees a moment without playback
		edge: 0.6,

		watch: function () {
			var a = x.current();
			if (!x.opts || !a || !a.getAttribute('src') || a.paused || x.fading) return;
			if (!a.duration || !isFinite(a.duration)) return;
			var rem = a.duration - a.currentTime;
			var fade = x.hidden() ? 0 : x.fade;
			if (!x.next && !x.loading && rem < fade + x.lead) x.prefetch();
			//Early, cheap: only the name of the next track, so the next button reacts at once
			if (!x.next && !x.hidden() && !x.peekLoading && a.currentTime > 2 && !x.peekFresh()) x.loadPeek();
			if (!x.next || !x.next.ready) return;
			if (fade > 0 && rem <= fade) x.start(fade);
			else if (fade <= 0 && rem <= x.edge) x.start(0);
		},

		prefetch: function () {
			var url = x.opts.nextUrl();
			if (!url) return;
			x.loading = true;
			$.getJSON(url).done(function (resp) {
				var t = resp && resp[0];
				if (!t || !t.LINK) return;
				//The track changed meanwhile (manual skip): this one is not next any more
				if (x.opts.nextUrl() !== url) return;
				var b = document.createElement('audio');
				b.preload = 'auto';
				b.style.display = 'none';
				var item = {track: t, audio: b, ready: false};
				b.addEventListener('canplay', function () {
					if (item.ready) return;
					item.ready = true;
					//A manual skip was waiting for this one
					if (item.wait && x.next === item) {
						if (x.opts.busy) x.opts.busy(false);
						x.start(x.hidden() ? 0 : x.manualFade());
					}
				});
				b.addEventListener('error', function () {
					if (x.next !== item) return;
					x.drop();
					if (item.wait) x.switchTo(item.url);
				});
				item.url = url;
				b.src = t.LINK;
				var a = x.current();
				(a && a.parentNode ? a.parentNode : document.body).appendChild(b);
				x.next = item;
			}).always(function () {
				x.loading = false;
			});
		},

		// What comes next, without the audio link: a manual skip shows it at once
		peek: null,
		peekLoading: false,
		peekFresh: function () {
			var url = x.opts && x.opts.nextUrl ? x.opts.nextUrl() : '';
			return (x.peek && url && x.peek.forUrl === url) ? x.peek : null;
		},
		loadPeek: function () {
			var url = x.opts.nextUrl();
			if (!url || !x.opts.songUrl) return;
			x.peekLoading = true;
			$.getJSON(url + '&nolink=1').done(function (resp) {
				var t = resp && resp[0];
				if (t && t.SONGID) x.peek = {forUrl: url, track: t};
			}).always(function () {
				x.peekLoading = false;
			});
		},

		// Next button: answer at once, play as soon as the audio is there
		manualNext: function () {
			if (x.fading) return true;
			if (x.next && x.next.ready) {
				x.start(x.hidden() ? 0 : x.manualFade());
				return true;
			}
			if (!x.opts || !x.playing()) return false;
			if (x.next) {
				//Preload is under way: show the track now, switch on canplay
				x.next.wait = true;
				if (x.opts.busy) x.opts.busy(true);
				if (x.opts.show) x.opts.show(x.next.track);
				return true;
			}
			var p = x.peekFresh();
			if (p) {
				x.switchTo(x.opts.songUrl(p.track), p.track);
				return true;
			}
			return false;
		},

		// Manual skips fade quicker than the end of a track
		manualFade: function () {
			return x.fade > 0 ? Math.min(x.fade, 3) : 0;
		},

		playing: function () {
			var a = x.current();
			return !!(a && a.getAttribute('src') && !a.paused);
		},

		// Called from nextPlayMusic(): switch to the preloaded track if it is there
		takeOver: function (manual) {
			if (manual && x.opts) return x.manualNext();
			if (x.fading) return true;
			if (!x.next || !x.next.ready) {
				x.drop();
				return false;
			}
			x.start(manual && !x.hidden() ? x.manualFade() : 0);
			return true;
		},

		// Switch on the same audio element: the preloaded copy only warmed up the link
		reuse: function (item) {
			var a = x.current();
			x.next = null;
			if (!a || !item) return;
			x.remove(item.audio);
			a.setAttribute('src', item.track.LINK);
			var p = a.play();
			if (p && p.catch) p.catch(function (e) {
				if (e && e.name === 'NotAllowedError' && typeof pausePlayMusic === 'function') pausePlayMusic();
			});
			if (x.opts.show) x.opts.show(item.track);
		},

		// A manual switch while playing: keep playing until the new track can play, then fade into it
		// Also in the background and without crossfade: the playing track stays until the new one
		// plays, so the OS media controls (notification, lock screen) never lose the player
		canSwitch: function () {
			return !!x.opts && !x.fading && x.playing();
		},

		switchTo: function (url, early) {
			x.drop();
			var token = x.switchToken = (x.switchToken || 0) + 1;
			if (x.opts.busy) x.opts.busy(true);
			var before = x.shown;
			if (early && x.opts.show) x.opts.show(early);
			var fail = function () {
				if (token !== x.switchToken) return;
				if (x.opts.busy) x.opts.busy(false);
				if (early && before && x.opts.show) x.opts.show(before);
			};
			$.getJSON(url).done(function (resp) {
				var t = resp && resp[0];
				if (token !== x.switchToken) return;
				if (!t || !t.LINK) return fail();
				var b = document.createElement('audio');
				b.preload = 'auto';
				b.style.display = 'none';
				var item = {track: t, audio: b, ready: false};
				b.addEventListener('canplay', function () {
					if (item.ready) return;
					item.ready = true;
					if (token !== x.switchToken) return x.remove(b);
					if (x.opts.busy) x.opts.busy(false);
					if (x.fading) x.finish();
					x.start(x.hidden() ? 0 : x.manualFade(), item);
				});
				b.addEventListener('error', function () {
					x.remove(b);
					fail();
				});
				b.src = t.LINK;
				var a = x.current();
				(a && a.parentNode ? a.parentNode : document.body).appendChild(b);
			}).fail(fail);
		},

		start: function (seconds, given) {
			var a = x.current();
			var item = given || x.next;
			if (!a || !item) return;
			if (!given) x.next = null;
			var b = item.audio;
			var base = a.volume;

			// The new element becomes the player; the old one only fades out
			a.removeEventListener('ended', window.nextPlayMusic);
			a.removeAttribute('id');
			b.id = 'musicPlayer';
			b.addEventListener('ended', window.nextPlayMusic);
			b.volume = seconds > 0 ? 0 : base;
			var p = b.play();
			if (p && p.catch) p.catch(function (e) {
				if (!e || e.name !== 'NotAllowedError') return;
				if (b.id !== 'musicPlayer') return;
				//The browser refuses a new element (background): switch on the one that was playing
				x.log('new element refused, reuse');
				b.removeEventListener('ended', window.nextPlayMusic);
				b.removeAttribute('id');
				a.id = 'musicPlayer';
				a.addEventListener('ended', window.nextPlayMusic);
				if (x.fading && x.fading.audio === b) {
					clearInterval(x.fading.timer);
					x.fading = null;
					a.volume = base;
				}
				if (a.parentNode) {
					x.reuse(item);
				} else if (typeof pausePlayMusic === 'function') {
					pausePlayMusic();
				}
			});
			if (x.opts.show) x.opts.show(item.track);

			if (seconds <= 0) {
				//Keep the old track until the new one really plays: no gap for the OS media controls
				var done = false;
				var drop = function () {
					if (done) return;
					done = true;
					b.removeEventListener('playing', drop);
					if (b.id === 'musicPlayer') x.remove(a);
				};
				b.addEventListener('playing', drop);
				setTimeout(drop, 3000);
				return;
			}
			var t0 = Date.now();
			var timer = setInterval(function () {
				var k = Math.min(1, (Date.now() - t0) / (seconds * 1000));
				try {
					a.volume = base * (1 - k);
					b.volume = base * k;
				} catch (e) {}
				if (k >= 1) x.finish();
			}, 50);
			x.fading = {old: a, timer: timer, base: base, audio: b};
		},

		// End the fade at once (pause, manual track change)
		finish: function () {
			var f = x.fading;
			if (!f) return;
			x.fading = null;
			clearInterval(f.timer);
			try {
				f.audio.volume = f.base;
			} catch (e) {}
			x.remove(f.old);
		},

		remove: function (el) {
			try {
				el.pause();
				el.removeAttribute('src');
				el.load();
			} catch (e) {}
			if (el.parentNode) el.parentNode.removeChild(el);
		},

		// Forget the preloaded track (playlist or order changed)
		drop: function () {
			if (x.next) x.remove(x.next.audio);
			x.next = null;
		},

		reset: function () {
			x.switchToken = (x.switchToken || 0) + 1;
			if (x.opts && x.opts.busy) x.opts.busy(false);
			x.finish();
			x.drop();
		}
	};
})();
