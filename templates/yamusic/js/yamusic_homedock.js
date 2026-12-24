/* Yandex.Music scene player docking: keeps one floating player on top while home pages are browsed in a frame */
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

	document.addEventListener('DOMContentLoaded', function () {
		var btn = document.getElementById('ymDockBtn');
		var active = top ? docked() : false;

		if (!top || isDocked || active) {
			if (btn) btn.style.display = 'none';
		}
		if (!top) return;

		if (isDocked) {
			window.ymResume.watchLeave(function () {
				return !(top.ymHomeDock && top.ymHomeDock.active);
			}, {docked: true});
			// Floating instance: continue the track the original player was on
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
				return window.ymResume.fitsReload(state) && (state.docked || state.slot === mySlot);
			});
			if (handed && handed.reason === 'reload' && handed.docked) {
				window.ymHomeDockStart(handed);
			} else if (handed) {
				window.ymResume.apply(handed);
			}
		}

		if (active) {
			// Any other scene player while docked controls the floating one and shows its state
			if (btn) {
				btn.style.display = '';
				btn.style.color = 'orange';
				btn.style.cursor = 'default';
				btn.title = T('DOCKED');
				btn.onclick = null;
			}
			var mirror = function () {
				var player = remote();
				if (!player || !player.$) return;
				var a = player.document.getElementById('musicPlayer');
				var loaded = !!a.getAttribute('src');
				//Text only: copying the markup would restart the sliding title every poll
				window.ymSetTicker(document.getElementById('songName'), player.$('#songName').text());
				window.ymSetTicker(document.getElementById('artistsName'), player.$('#artistsName').text());
				var cover = player.document.getElementById('coverSong');
				if (cover) $('#coverSong').attr('src', cover.getAttribute('src'));
				var blur = document.getElementById('backgroundCoverBlur');
				if (blur) {
					var coverSrc = cover ? cover.getAttribute('src') : '';
					var blurStyle = (coverSrc ? 'position: absolute;background-image: url(' + coverSrc + ');filter: blur(15px);background-size: cover;background-position: center center;z-index: 9;background-repeat: no-repeat;height: 120%;width:120%;' : '');
					if (loaded && blurStyle) {
						if (blur.getAttribute('style') !== blurStyle) blur.setAttribute('style', blurStyle);
					} else {
						blur.style.display = 'none';
					}
				}
				$('#startPlayMusic').toggle(!loaded || a.paused);
				$('#pausePlayMusic').toggle(loaded && !a.paused);
				$('#nextTrack, #volumeBotton').toggle(loaded);
				$('#prevTrack').toggle(loaded && $('#shaffleMusic').text() != 1);
				var part = (loaded && a.duration && isFinite(a.duration)) ? a.currentTime / a.duration : 0;
				$('#buttonControl').css({'background-image': 'linear-gradient(var(--ym-progress), var(--ym-progress))', 'background-size': (part * 100) + '% 100%', 'background-repeat': 'no-repeat'});
			};
			mirror();
			setInterval(mirror, 700);
			window.seekMusicAt = function (event) {
				var player = remote();
				if (!player) return;
				var a = player.document.getElementById('musicPlayer');
				if (!a.getAttribute('src') || !a.duration || !isFinite(a.duration)) return;
				var rect = document.getElementById('buttonControl').getBoundingClientRect();
				a.currentTime = a.duration * Math.min(Math.max((event.clientX - rect.left) / rect.width, 0), 1);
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

	// url: page to open; path: frame path of the window it belongs to ([] = the top page)
	window.ymHomeDockStart = function (given, url, path) {
		if (!top || docked()) return;
		var td = top.document;
		var audio = document.getElementById('musicPlayer');
		var state = (given && given.songID) ? given : window.ymResume.state(window);
		pausePlayMusic();

		var query = new URLSearchParams(location.search);
		query.set('dock', '1');
		query.set('resume', JSON.stringify(state));

		var dark = document.documentElement.getAttribute('data-theme') === 'dark';
		var originalUrl = top.location.href;
		var storeKey = 'yamusicHomeDockPos';
		var dock = top.ymHomeDock = {active: true, player: null, pipWindow: null};

		var frame = td.createElement('iframe');
		frame.id = 'ymDockFrame';
		dock.go = function (to) {
			try {
				frame.contentWindow.location.href = to;
			} catch (e) {
				frame.src = to;
			}
		};
		var inner = (url && path && path.length) ? {url: url, path: path} : null;
		frame.src = (url && !inner) ? url : originalUrl;
		frame.style.cssText = 'position:fixed;top:0;left:0;width:100%;height:100%;border:0;z-index:2147483000;background:' + (dark ? '#222222' : '#ffffff') + ';';
		frame.onload = function () {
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
			frame.style.background = dark ? '#222222' : '#ffffff';
			try {
				var pr = player.contentWindow.document.documentElement;
				if (dark) pr.setAttribute('data-theme', 'dark'); else pr.removeAttribute('data-theme');
			} catch (e) {}
		};
		player.addEventListener('load', function () {
			try {
				applyTheme(frame.contentWindow.document);
			} catch (e) {}
		});

		var grip = td.createElement('div');
		grip.style.cssText = 'position:absolute;right:2px;bottom:2px;width:18px;height:18px;cursor:nwse-resize;touch-action:none;opacity:.55;background:linear-gradient(135deg,transparent 0 45%,currentColor 45% 52%,transparent 52% 65%,currentColor 65% 72%,transparent 72%);';

		panel.appendChild(bar);
		panel.appendChild(player);
		panel.appendChild(grip);
		applyScale();
		td.body.appendChild(frame);
		td.body.appendChild(panel);
		var oldOverflow = td.body.style.overflow;
		td.body.style.overflow = 'hidden';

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
		restorePos();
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

		var close = function () {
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
					panel.style.display = '';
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
