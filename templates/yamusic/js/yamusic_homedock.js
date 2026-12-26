/* Yandex.Music scene player docking. The sound plays in one player window of the top page, made at the first
   "play" and kept hidden; scene players only show and drive it. Docking just shows that window, so the music
   never moves between players; pages opened while it plays go to a frame over the top page. */
(function () {
	var T = function (k) { return (window.ymLang && window.ymLang[k]) || k; };
	var top = null;
	try {
		if (window.top !== window && window.top.document) top = window.top;
	} catch (e) {
		top = null;
	}

	var params = new URLSearchParams(location.search);
	var isDocked = params.get('dock') === '1';
	var commands = ['startPlayMusic', 'pausePlayMusic', 'nextPlayMusic', 'prevPlayMusic'];

	// Window that holds the active floating player: a docked scene player or the docked admin page
	var remote = function () {
		try {
			if (top.ymHomeDock && top.ymHomeDock.active) return top.ymHomeDock.player;
			if (top.ymDock && top.ymDock.active) return top;
		} catch (e) {}
		return null;
	};
	var docked = function () {
		try {
			return !!((top.ymHomeDock && top.ymHomeDock.active) || (top.ymDock && top.ymDock.active));
		} catch (e) {
			return false;
		}
	};
	// The hidden player window has started: scene players turn into its remote controls
	var hostReady = function () {
		try {
			if (top.ymDock && top.ymDock.active) return true;
			return !!(top.ymHomeDock && top.ymHomeDock.active && top.ymHomeDock.ready);
		} catch (e) {
			return false;
		}
	};
	var hostPlaying = function () {
		var player = remote();
		try {
			var a = player && player.document.getElementById('musicPlayer');
			return !!(a && a.getAttribute('src') && !a.paused);
		} catch (e) {
			return false;
		}
	};

	document.addEventListener('DOMContentLoaded', function () {
		var btn = document.getElementById('ymDockBtn');
		var active = top ? hostReady() : false;

		if (!top || isDocked || active) {
			if (btn) btn.style.display = 'none';
		}
		if (!top) return;

		if (isDocked) {
			//A reload brings the window back shown or hidden, as it was
			var leave = {};
			Object.defineProperty(leave, 'docked', {enumerable: true, get: function () {
				return !!(top.ymHomeDock && !top.ymHomeDock.hidden);
			}});
			Object.defineProperty(leave, 'hosted', {enumerable: true, value: true});
			window.ymResume.watchLeave(function () {
				return !(top.ymHomeDock && top.ymHomeDock.active);
			}, leave);
			//The first sound marks the window ready: scene players switch to it
			document.addEventListener('playing', function () {
				if (top.ymHomeDock && top.ymHomeDock.onPlaying) top.ymHomeDock.onPlaying();
			}, true);
			var start = null;
			try {
				start = JSON.parse(params.get('start') || 'null');
			} catch (e) {}
			if (start) {
				// Started by "play" on a scene player
				$('#playlistMusic').text(start.playlist);
				$('#ownerMusic').text(start.owner);
				$('#playSongCommand').text(start.command || '');
				startPlayMusic();
				return;
			}
			// Continue the track the original player was on
			var resume = null;
			try {
				resume = JSON.parse(params.get('resume') || 'null');
			} catch (e) {}
			window.ymResume.apply(resume);
			return;
		}

		if (!active) {
			// Any page around this player leaving or reloading while it plays: dock it, open that page in the dock frame
			var w = window.parent;
			while (w) {
				(function (win) {
					window.ymHookNavigation(win, function (url) {
						//Already docked: a navigation of the whole tab opens in the dock frame instead
						if (docked()) {
							if (win !== top) return false;
							var d = (top.ymHomeDock && top.ymHomeDock.active) ? top.ymHomeDock : top.ymDock;
							if (!d || !d.go) return false;
							//Nothing plays and no frame is open: an ordinary navigation
							if (d === top.ymHomeDock && !d.frame && !hostPlaying()) return false;
							d.go(url);
							return true;
						}
						var audio = document.getElementById('musicPlayer');
						if (!audio || !audio.getAttribute('src') || audio.paused) return false;
						var path = window.ymFramePath(win);
						if (path === null) return false;
						window.ymHomeDockStart(null, url, path);
						return true;
					});
				})(w);
				if (w === top) break;
				w = w.parent;
			}
			window.ymResume.watchLeave();
			var mySlot = window.ymResume.slot();
			var handed = window.ymResume.take(function (state) {
				if (state.reason !== 'reload') return true;
				return window.ymResume.fitsReload(state) && (state.docked || state.hosted || state.slot === mySlot);
			});
			if (handed && handed.reason === 'reload' && handed.docked) {
				window.ymHomeDockStart(handed);
			} else if (handed) {
				//Handed back or reloaded: it goes on in the hidden window of this page
				window.ymHomeDockStart(handed, null, null, {hidden: true});
			}

			// The first "play" here: the sound goes to the hidden player window of the top page
			var ownStart = window.startPlayMusic;
			if (typeof ownStart === 'function') {
				window.startPlayMusic = function (command) {
					var a = document.getElementById('musicPlayer');
					//Plays here already (the window was refused before): as it was
					if (window.ymMirroring || (a && a.getAttribute('src'))) return ownStart.apply(this, arguments);
					var start = {playlist: $('#playlistMusic').text(), owner: $('#ownerMusic').text(), command: $('#playSongCommand').text()};
					var player = remote();
					if (docked() && player) {
						['playlist', 'owner', 'command'].forEach(function (k, i) {
							player.$(['#playlistMusic', '#ownerMusic', '#playSongCommand'][i]).text(start[k]);
						});
						$('#playSongCommand').text('');
						if (top.ymHomeDock) top.ymHomeDock.ready = true;
						return player.startPlayMusic();
					}
					$('#playSongCommand').text('');
					$('#startPlayMusic').hide();
					$('#startPlayMusicLoad').show();
					var self = this, args = arguments;
					window.ymHomeDockStart(null, null, null, {hidden: true, start: start, fallback: function () {
						//The window could not play (autoplay refused): this player plays as before
						$('#startPlayMusicLoad').hide();
						$('#playSongCommand').text(start.command || '');
						ownStart.apply(self, args);
					}});
				};
			}
		}

		if (active) {
			enterMirror();
		} else if (top && !isDocked) {
			// The window got ready later (this or another scene player started it): switch to it
			var wait = setInterval(function () {
				if (!hostReady()) return;
				clearInterval(wait);
				var own = document.getElementById('musicPlayer');
				if (own && own.getAttribute('src') && !own.paused && typeof pausePlayMusic === 'function') pausePlayMusic();
				enterMirror();
			}, 400);
		}

		function enterMirror() {
			// Any other scene player while docked controls the floating one and shows its state
			window.ymMirroring = true;
			var hostDock = function () {
				try {
					return (top.ymHomeDock && top.ymHomeDock.active) ? top.ymHomeDock : top.ymDock;
				} catch (e) {
					return null;
				}
			};
			var paintBtn = function () {
				if (!btn) return;
				var d = hostDock();
				var shown = !!(d && !d.hidden);
				btn.style.display = '';
				btn.style.color = shown ? 'orange' : '';
				btn.style.cursor = 'pointer';
				btn.title = shown ? T('DOCKED') : T('DOCK_HOME');
			};
			if (btn) {
				//Shows or hides the floating window; the music goes on either way
				btn.onclick = function () {
					var d = hostDock();
					if (!d || !d.show) return;
					if (d.hidden) d.show(); else if (d.hide) d.hide();
					paintBtn();
				};
			}
			var blurStyle = function (src) {
				return 'position: absolute;background-image: url(' + src + ');filter: blur(15px);background-size: cover;background-position: center center;z-index: 9;background-repeat: no-repeat;height: 120%;width:120%;';
			};
			var mirror = function () {
				window.ymMirrorPanel(remote(), blurStyle, false);
				paintBtn();
			};
			mirror();
			setInterval(mirror, 300);
			window.ymMirrorExtras(remote);
			window.seekMusicAt = function (event) {
				window.ymMirrorSeek(remote(), event);
				mirror();
			};
			commands.forEach(function (name) {
				if (typeof window[name] !== 'function') return;
				window[name] = function (command) {
					var player = remote();
					if (!player) return;
					if (name === 'startPlayMusic') {
						['#playlistMusic', '#ownerMusic', '#playSongCommand'].forEach(function (id) {
							var value = $(id).text();
							if (value !== '') player.$(id).text(value);
						});
						$('#playSongCommand').text('');
					}
					return player[name](command);
				};
			});
		}
	});

	// url: page to open; path: frame path of the window it belongs to ([] = the top page);
	// opts.hidden: make the window without showing it; opts.start: what "play" asked for; opts.fallback: if it cannot play
	window.ymHomeDockStart = function (given, url, path, opts) {
		if (!top) return;
		opts = opts || {};
		//The window is there already: show it, or open the page in the frame
		if (top.ymHomeDock && top.ymHomeDock.active) {
			if (url) top.ymHomeDock.go(url); else if (!opts.hidden) top.ymHomeDock.show();
			return;
		}
		if (docked()) return;
		var td = top.document;
		var own = document.getElementById('musicPlayer');
		var state = (given && given.songID) ? given : (opts.start ? null : window.ymResume.state(window));
		if (own && own.getAttribute('src') && !own.paused) pausePlayMusic();

		var query = new URLSearchParams(location.search);
		query.set('dock', '1');
		query.delete('autoplay');
		if (state) query.set('resume', JSON.stringify(state));
		if (opts.start) query.set('start', JSON.stringify(opts.start));

		var dark = document.documentElement.getAttribute('data-theme') === 'dark';
		var originalUrl = top.location.href;
		var storeKey = 'yamusicHomeDockPos';
		var dock = top.ymHomeDock = {active: true, ready: !opts.start, hidden: !!opts.hidden, player: null, pipWindow: null, frame: null};

		//Waiting for the first sound of a window started by "play"
		var refuse = null;
		dock.onPlaying = function () {
			dock.ready = true;
			if (refuse) clearTimeout(refuse);
			refuse = null;
		};
		if (opts.start) {
			refuse = setTimeout(function () {
				if (dock.ready) return;
				dock.destroy();
				if (opts.fallback) opts.fallback();
			}, 8000);
		}

		// The frame for pages over the top one: only when a page is opened while the window exists
		var frame = null;
		var inner = null;
		var oldOverflow = '';
		var makeFrame = function (src) {
			frame = dock.frame = td.createElement('iframe');
			frame.id = 'ymDockFrame';
			frame.src = src;
			frame.style.cssText = 'position:fixed;top:0;left:0;width:100%;height:100%;border:0;z-index:2147483000;background:' + (dark ? '#222222' : '#ffffff') + ';';
			frame.onload = onFrameLoad;
			td.body.insertBefore(frame, panel);
			oldOverflow = td.body.style.overflow;
			td.body.style.overflow = 'hidden';
		};
		dock.go = function (to) {
			if (!frame) {
				makeFrame(to);
				return;
			}
			try {
				frame.contentWindow.location.href = to;
			} catch (e) {
				frame.src = to;
			}
		};
		var onFrameLoad = function () {
			//Closed into the page, and the page now opened has no player of its own: float again
			if (dock.hidden && !window.ymFrameHasMirror(frame.contentWindow)) dock.show();
			try {
				//Navigation of an inner frame: open the top page, then take that frame to its page
				if (inner) {
					var target = window.ymFrameByPath(frame.contentWindow, inner.path);
					var go = inner;
					inner = null;
					if (target) target.location.href = go.url;
				}
				td.title = frame.contentWindow.document.title;
				top.history.replaceState(null, '', frame.contentWindow.location.href);
				applyTheme(frame.contentWindow.document);
			} catch (e) {}
			if (window.ymKeepTopInFrame) window.ymKeepTopInFrame(frame);
		};

		var panel = td.createElement('div');
		panel.id = 'ymDockPanel';
		panel.style.cssText = 'position:fixed;z-index:2147483001;background:' + (dark ? '#2b2b2b' : '#f5f5f5') + ';color:' + (dark ? '#e6e6e6' : '#333333') + ';border-radius:12px;box-shadow:0 4px 16px rgba(0,0,0,.35);padding:0 6px 6px;font:14px sans-serif;';

		var bar = td.createElement('div');
		bar.style.cssText = 'display:flex;align-items:center;gap:14px;padding:4px 4px;border-radius:8px;cursor:move;touch-action:none;user-select:none;font-size:18px;line-height:24px;';
		var refit = function () {
			if (dock.active && typeof onResize === 'function') onResize();
		};
		if (!td.getElementById('ymLineAwesome')) {
			var la = td.createElement('link');
			la.onload = function () {
				setTimeout(refit, 50);
			};
			la.id = 'ymLineAwesome';
			la.rel = 'stylesheet';
			la.href = '/templates/yamusic/css/line-awesome.min.css';
			td.head.appendChild(la);
		}
		var btn = 'cursor:pointer;font-size:20px;';
		var ctl = btn + 'display:none;';
		bar.innerHTML = '<i class="las la-grip-horizontal" data-grip="1" style="flex:1;opacity:.6;font-size:20px;"></i>'
			+ '<span data-title="1" style="display:none;flex:1 1 0;width:0;min-width:0;overflow:hidden;white-space:nowrap;font-size:13px;cursor:ew-resize;"><span class="ym-ticker-in" style="display:inline-block;will-change:transform;"></span></span>'
			+ '<i class="las la-backward" data-act="prev" data-ctl="1" style="' + ctl + '" title="' + T('PREV') + '"></i>'
			+ '<i class="las la-play" data-act="toggle" data-ctl="1" style="' + ctl + '" title="' + T('PLAY_PAUSE') + '"></i>'
			+ '<i class="las la-forward" data-act="next" data-ctl="1" style="' + ctl + '" title="' + T('NEXT') + '"></i>'
			+ ('documentPictureInPicture' in top ? '<i class="las la-window-restore" data-act="pip" style="' + btn + '" title="' + T('PIP') + '"></i>' : '')
			+ '<i class="las la-minus" data-act="collapse" style="' + btn + '" title="' + T('COLLAPSE') + '"></i>'
			+ '<i class="las la-times" data-act="close" style="' + btn + '" title="' + T('UNDOCK') + '"></i>';

		var width = Math.min(Math.max(window.innerWidth, 260), 420);
		var height = Math.min(Math.max(window.innerHeight, 120), 420);
		var player = td.createElement('iframe');
		player.src = location.pathname + '?' + query.toString();
		player.style.cssText = 'display:block;border:0;border-radius:8px;width:' + width + 'px;height:' + height + 'px;';
		player.onload = function () {
			dock.player = player.contentWindow;
			applyScale();
		};

		// The floating player is scaled as a whole: frame size plus zoom of its page
		var scaleKey = 'yamusicHomeDockScale';
		var scale = 1;
		try {
			scale = parseFloat(top.localStorage.getItem(scaleKey)) || 1;
		} catch (e) {}
		var collapsedNow = false;
		var applyScale = function () {
			var max = Math.max(0.6, Math.min((top.innerWidth - 20) / width, (top.innerHeight - 60) / height));
			scale = Math.min(Math.max(scale, 0.6), Math.min(2.5, max));
			player.style.width = Math.round(width * scale) + 'px';
			if (!collapsedNow) player.style.height = Math.round(height * scale) + 'px';
			try {
				player.contentWindow.document.documentElement.style.zoom = String(Math.round(scale * 100) / 100);
			} catch (e) {}
		};

		// Theme switched inside the frame (it reloads only the frame): repaint the panel and the player
		var applyTheme = function (doc) {
			var root = doc.documentElement;
			var mode = root.getAttribute('data-theme') || root.getAttribute('data-bs-theme') || '';
			var m = (doc.defaultView.getComputedStyle(doc.body).backgroundColor || '').match(/rgba?\(([\d.]+),\s*([\d.]+),\s*([\d.]+)(?:,\s*([\d.]+))?/);
			if (m && !(m[4] !== undefined && parseFloat(m[4]) <= 0.5)) mode = (m[1] * 299 + m[2] * 587 + m[3] * 114) / 1000 < 128 ? 'dark' : 'light';
			if (mode !== 'dark' && mode !== 'light') return;
			dark = mode === 'dark';
			panel.style.background = dark ? '#2b2b2b' : '#f5f5f5';
			panel.style.color = dark ? '#e6e6e6' : '#333333';
			if (frame) frame.style.background = dark ? '#222222' : '#ffffff';
			try {
				var pr = player.contentWindow.document.documentElement;
				if (dark) pr.setAttribute('data-theme', 'dark'); else pr.removeAttribute('data-theme');
			} catch (e) {}
		};
		player.addEventListener('load', function () {
			try {
				applyTheme(frame ? frame.contentWindow.document : td);
			} catch (e) {}
		});

		var grip = td.createElement('div');
		grip.style.cssText = 'position:absolute;right:2px;bottom:2px;width:18px;height:18px;cursor:nwse-resize;touch-action:none;opacity:.55;background:linear-gradient(135deg,transparent 0 45%,currentColor 45% 52%,transparent 52% 65%,currentColor 65% 72%,transparent 72%);';

		panel.appendChild(bar);
		panel.appendChild(player);
		panel.appendChild(grip);
		applyScale();
		if (dock.hidden) panel.style.display = 'none';
		td.body.appendChild(panel);
		inner = (url && path && path.length) ? {url: url, path: path} : null;
		if (url) makeFrame(inner ? originalUrl : url);

		var place = function (x, y) {
			var maxX = Math.max(0, top.innerWidth - panel.offsetWidth);
			var maxY = Math.max(0, top.innerHeight - panel.offsetHeight);
			panel.style.left = Math.min(Math.max(0, x), maxX) + 'px';
			panel.style.top = Math.min(Math.max(0, y), maxY) + 'px';
		};
		var posKey = function () {
			return collapsedNow ? storeKey + 'Collapsed' : storeKey;
		};
		var loadPos = function () {
			try {
				var p = JSON.parse(top.localStorage.getItem(posKey()) || 'null');
				if (p && isFinite(p.x) && isFinite(p.y)) return p;
			} catch (e) {}
			return null;
		};
		var restorePos = function () {
			var p = loadPos();
			if (p) {
				place(p.x, p.y);
			} else if (collapsedNow) {
				place(parseInt(panel.style.left, 10) || 0, top.innerHeight);
			} else {
				place(top.innerWidth - panel.offsetWidth - 10, top.innerHeight - panel.offsetHeight - 10);
			}
		};
		if (!dock.hidden) restorePos();
		var onResize = function () {
			applyScale();
			place(parseInt(panel.style.left, 10) || 0, parseInt(panel.style.top, 10) || 0);
		};
		top.addEventListener('resize', onResize);
		setTimeout(refit, 500);

		var drag = null;
		//Collapsed: the finger on the title scrubs, the track jumps there on release
		var scrub = null;
		var scrubPart = function (e) {
			var r = bar.getBoundingClientRect();
			return Math.min(Math.max((e.clientX - r.left) / r.width, 0), 1);
		};
		var paintPart = function (part) {
			var color = dark ? 'rgba(255, 204, 0, 0.35)' : '#fdff97';
			bar.style.background = 'linear-gradient(to right, ' + color + ' ' + (part * 100) + '%, transparent ' + (part * 100) + '%)';
		};
		bar.addEventListener('pointerdown', function (e) {
			if (e.target.getAttribute('data-act')) return;
			var a = dock.player && dock.player.document.getElementById('musicPlayer');
			if (collapsedNow && e.target.closest && e.target.closest('[data-title]') && a && a.duration && isFinite(a.duration)) {
				scrub = {part: scrubPart(e)};
				paintPart(scrub.part);
				if (bar.setPointerCapture) bar.setPointerCapture(e.pointerId);
				e.preventDefault();
				return;
			}
			var rect = panel.getBoundingClientRect();
			drag = {dx: e.clientX - rect.left, dy: e.clientY - rect.top, x: e.clientX, y: e.clientY, moved: false};
			if (bar.setPointerCapture) bar.setPointerCapture(e.pointerId);
			e.preventDefault();
		});
		bar.addEventListener('pointermove', function (e) {
			if (scrub) {
				scrub.part = scrubPart(e);
				paintPart(scrub.part);
				return;
			}
			if (!drag) return;
			if (!drag.moved && Math.abs(e.clientX - drag.x) < 5 && Math.abs(e.clientY - drag.y) < 5) return;
			drag.moved = true;
			place(e.clientX - drag.dx, e.clientY - drag.dy);
		});
		var stop = function (e) {
			if (scrub) {
				var sa = dock.player && dock.player.document.getElementById('musicPlayer');
				if (e && e.type === 'pointerup' && sa && sa.duration && isFinite(sa.duration)) sa.currentTime = sa.duration * scrubPart(e);
				scrub = null;
				return;
			}
			if (!drag) return;
			var moved = drag.moved;
			drag = null;
			//Collapsed: a tap on the title bar seeks
			if (!moved) {
				var a = dock.player && dock.player.document.getElementById('musicPlayer');
				if (e && e.type === 'pointerup' && collapsedNow && a && a.duration && isFinite(a.duration)) {
					var r = bar.getBoundingClientRect();
					a.currentTime = a.duration * Math.min(Math.max((e.clientX - r.left) / r.width, 0), 1);
				}
				return;
			}
			try {
				top.localStorage.setItem(posKey(), JSON.stringify({x: parseInt(panel.style.left, 10), y: parseInt(panel.style.top, 10)}));
			} catch (e) {}
		};
		var toggleTimer = setInterval(function () {
			if (!dock.active) return clearInterval(toggleTimer);
			var a = dock.player && dock.player.document.getElementById('musicPlayer');
			var toggle = bar.querySelector('[data-act=toggle]');
			if (a && toggle) toggle.className = 'las ' + ((a.getAttribute('src') && !a.paused) ? 'la-pause' : 'la-play');
			//Collapsed: track and artist in the title bar
			var title = bar.querySelector('[data-title]');
			if (collapsedNow && title && dock.player && dock.player.$ && window.ymTicker) {
				var name = dock.player.$('#songName').text().trim();
				var artist = dock.player.$('#artistsName').text().trim();
				window.ymTicker(title, title.firstChild, name + (artist ? ' — ' + artist : ''));
			}
			//Collapsed: the title bar shows the progress (the finger's spot while scrubbing)
			if (scrub) return;
			var on = collapsedNow && a && a.duration && isFinite(a.duration);
			var part = on ? Math.round(a.currentTime / a.duration * 1000) / 10 : 0;
			var color = dark ? 'rgba(255, 204, 0, 0.35)' : '#fdff97';
			bar.style.background = on ? 'linear-gradient(to right, ' + color + ' ' + part + '%, transparent ' + part + '%)' : '';
		}, 700);
		bar.addEventListener('pointerup', stop);
		bar.addEventListener('pointercancel', stop);

		var rs = null;
		grip.addEventListener('pointerdown', function (e) {
			var rect = panel.getBoundingClientRect();
			rs = {x: e.clientX, y: e.clientY, w: player.offsetWidth, h: player.offsetHeight, left: rect.left, top: rect.top, scale: scale};
			if (grip.setPointerCapture) grip.setPointerCapture(e.pointerId);
			e.preventDefault();
			e.stopPropagation();
		});
		grip.addEventListener('pointermove', function (e) {
			if (!rs) return;
			var grow = Math.max((e.clientX - rs.x) / rs.w, (e.clientY - rs.y) / rs.h);
			scale = rs.scale * (1 + grow);
			applyScale();
			place(rs.left, rs.top);
		});
		var endResize = function () {
			if (!rs) return;
			rs = null;
			try {
				top.localStorage.setItem(scaleKey, String(scale));
				top.localStorage.setItem(posKey(), JSON.stringify({x: parseInt(panel.style.left, 10), y: parseInt(panel.style.top, 10)}));
			} catch (e) {}
		};
		grip.addEventListener('pointerup', endResize);
		grip.addEventListener('pointercancel', endResize);

		// Closing while a page in the frame shows the player itself: the floating one only hides
		// and keeps playing, so the music does not stop and the page is not loaded again
		dock.hide = function () {
			dock.hidden = true;
			if (dock.pipWindow) dock.pipWindow.close();
			panel.style.display = 'none';
		};
		dock.show = function () {
			dock.hidden = false;
			panel.style.display = '';
			restorePos();
		};
		// The window and the frame go away (it could not play)
		dock.destroy = function () {
			dock.active = false;
			if (dock.pipWindow) dock.pipWindow.close();
			top.removeEventListener('resize', onResize);
			if (panel.parentNode) panel.parentNode.removeChild(panel);
			if (frame && frame.parentNode) {
				frame.parentNode.removeChild(frame);
				td.body.style.overflow = oldOverflow;
			}
		};

		var close = function () {
			//On the first page (no frame yet), or the page in the frame shows the player: the window only hides
			if (!frame || window.ymFrameHasMirror(frame.contentWindow)) {
				dock.hide();
				return;
			}
			var url = '';
			try {
				url = frame.contentWindow.location.href;
			} catch (e) {}
			var handed = dock.player ? window.ymResume.state(dock.player) : null;
			if (dock.pipWindow) dock.pipWindow.close();
			dock.active = false;
			top.removeEventListener('resize', onResize);
			panel.parentNode.removeChild(panel);
			frame.parentNode.removeChild(frame);
			td.body.style.overflow = oldOverflow;
			if (url && url !== originalUrl) {
				if (handed) window.ymResume.save(handed);
				top.location.href = url;
			} else {
				top.history.replaceState(null, '', originalUrl);
				window.ymResume.apply(handed);
			}
		};

		bar.addEventListener('click', function (e) {
			var act = e.target.getAttribute('data-act');
			if (act === 'collapse') {
				var collapsed = player.style.height !== '0px';
				player.style.height = collapsed ? '0px' : Math.round(height * scale) + 'px';
				grip.style.display = collapsed ? 'none' : '';
				e.target.className = 'las ' + (collapsed ? 'la-expand' : 'la-minus');
				e.target.title = collapsed ? T('EXPAND') : T('COLLAPSE');
				Array.prototype.forEach.call(bar.querySelectorAll('[data-ctl]'), function (el) {
					el.style.display = collapsed ? '' : 'none';
				});
				bar.querySelector('[data-title]').style.display = collapsed ? 'block' : 'none';
				bar.querySelector('[data-grip]').style.flex = collapsed ? '0 0 auto' : '1';
				bar.style.gap = collapsed ? '8px' : '14px';
				if (collapsed && window.ymTickerStyle) window.ymTickerStyle(td);
				collapsedNow = collapsed;
				restorePos();
			}
			if (dock.player && (act === 'prev' || act === 'next' || act === 'toggle')) {
				var a = dock.player.document.getElementById('musicPlayer');
				if (act === 'prev') dock.player.prevPlayMusic();
				if (act === 'next') dock.player.nextPlayMusic();
				if (act === 'toggle') (a.getAttribute('src') && !a.paused) ? dock.player.pausePlayMusic() : dock.player.startPlayMusic();
			}
			if (act === 'close') close();
			if (act === 'pip' && dock.player && !dock.pipWindow) {
				var onClose = function () {
					dock.pipWindow = null;
					if (!dock.hidden) panel.style.display = '';
				};
				onClose.opened = function (pip) {
					dock.pipWindow = pip;
					panel.style.display = 'none';
				};
				window.ymOpenPip(top, dock.player, onClose);
			}
		});
	};
})();
