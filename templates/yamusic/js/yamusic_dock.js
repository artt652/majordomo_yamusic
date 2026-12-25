/* Yandex.Music mini player docking: keeps the player alive while the panel is browsed in a frame */
(function () {
	var T = function (k) { return (window.ymLang && window.ymLang[k]) || k; };
	var parentDock = null;
	try {
		if (window.top !== window && window.top.ymDock && window.top.ymDock.active) parentDock = window.top;
	} catch (e) {
		parentDock = null;
	}

	if (parentDock) {
		// A page shown inside the dock frame: hide its own player and forward commands to the docked one
		document.documentElement.className += ' ym-in-dock';
		document.addEventListener('DOMContentLoaded', function () {
			var forward = function (name) {
				if (typeof window[name] !== 'function') return;
				window[name] = function (command) {
					if (name === 'startPlayMusic') {
						['#playlistMusic', '#ownerMusic', '#playSongCommand'].forEach(function (id) {
							var value = $(id).text();
							if (value !== '') parentDock.$(id).text(value);
						});
						$('#playSongCommand').text('');
					}
					return parentDock[name](command);
				};
			};
			['startPlayMusic', 'pausePlayMusic', 'nextPlayMusic', 'prevPlayMusic'].forEach(forward);

			//The floating player closed into this page: its own panel shows and drives the docked player
			window.ymMirroring = true;
			var root = document.documentElement;
			var blurStyle = function (src) {
				return 'position: fixed;background-image: url(' + src + ');filter: blur(15px);background-size: cover;background-position: center center;z-index: 99;background-repeat: no-repeat;height: 180px;width: 300px;padding: 15px;border-radius: 20px 20px 0px 0px;bottom: 0;right: 0;margin-right: 15px;';
			};
			var mirror = function () {
				var d = null;
				try {
					d = parentDock.ymDock;
				} catch (e) {}
				var shown = !!(d && d.active && d.hidden);
				if (shown !== root.classList.contains('ym-dock-ui')) root.classList.toggle('ym-dock-ui', shown);
				if (shown) window.ymMirrorPanel(parentDock, blurStyle, true);
			};
			mirror();
			setInterval(mirror, 700);
			window.ymMirrorExtras(function () { return parentDock; });
			window.seekMusicAt = function (event) {
				window.ymMirrorSeek(parentDock, event);
				mirror();
			};
			window.ymDock = {
				toggle: function () {
					try {
						if (parentDock.ymDock.hidden) parentDock.ymDock.show();
					} catch (e) {}
				}
			};
		});
		return;
	}

	var storeKey = 'yamusicDockPos';
	var originalUrl = location.href;

	// Leaving or reloading the page while music plays: dock the player and open the page in the dock frame
	if (window.ymHookNavigation) {
		window.ymHookNavigation(window, function (url) {
			if (dock.leaving) return false;
			//Already docked: the tab must stay, the page opens in the dock frame
			//(fast clicks, pages in the frame changing top.location)
			if (dock.active) {
				dock.go(url);
				return true;
			}
			var audio = document.getElementById('musicPlayer');
			if (!audio || !audio.getAttribute('src') || audio.paused) return false;
			dock.enable(url);
			return true;
		});
	}

	document.addEventListener('DOMContentLoaded', function () {
		if (!window.ymResume) return;
		window.ymResume.watchLeave();
		var handed = window.ymResume.take(function (state) {
			return state.slot === undefined || state.slot === -1 ? window.ymResume.fitsReload(state) : false;
		});
		if (handed) window.ymResume.apply(handed);
	});

	var dock = window.ymDock = {
		active: false,
		frame: null,
		pipWindow: null,

		panel: function () {
			return document.getElementById('hideWhenNoneMusic');
		},

		enable: function (url) {
			if (dock.active) return;
			var panel = dock.panel();
			if (!panel) return;
			dock.active = true;

			var frame = document.createElement('iframe');
			frame.id = 'ymDockFrame';
			frame.src = url || location.href;
			frame.onload = function () {
				if (dock.hidden && !window.ymFrameHasMirror(frame.contentWindow)) dock.show();
				try {
					var w = frame.contentWindow;
					document.title = w.document.title;
					history.replaceState(null, '', w.location.href);
				} catch (e) {}
				if (window.ymKeepTopInFrame) window.ymKeepTopInFrame(frame);
			};
			document.body.appendChild(frame);
			dock.frame = frame;
			document.documentElement.className += ' ym-docked';

			dock.addBar(panel);
			dock.setScale(panel, dock.loadScale());
			dock.restorePos(panel);
			window.addEventListener('resize', dock.onResize);
		},

		// Closing while a page in the frame shows the player itself: the floating one only hides
		// and keeps playing, so the music does not stop and the page is not loaded again
		hide: function () {
			dock.hidden = true;
			if (dock.pipWindow) dock.pipWindow.close();
			document.documentElement.classList.add('ym-dock-hidden');
		},

		show: function () {
			dock.hidden = false;
			document.documentElement.classList.remove('ym-dock-hidden');
			dock.restorePos(dock.panel());
		},

		disable: function () {
			if (!dock.active) return;
			var url = '';
			try {
				url = dock.frame.contentWindow.location.href;
			} catch (e) {}
			if (url && url !== originalUrl && window.ymFrameHasMirror(dock.frame.contentWindow)) {
				dock.hide();
				return;
			}
			dock.hidden = false;
			document.documentElement.classList.remove('ym-dock-hidden');
			if (dock.pipWindow) dock.pipWindow.close();
			window.removeEventListener('resize', dock.onResize);
			dock.frame.parentNode.removeChild(dock.frame);
			dock.frame = null;
			dock.active = false;
			document.documentElement.className = document.documentElement.className.replace(/\s*ym-docked/g, '').replace(/\s*ym-dock-collapsed/g, '');
			var panel = dock.panel();
			var oldBar = panel.querySelector('.ym-dock-bar');
			if (oldBar) oldBar.parentNode.removeChild(oldBar);
			var oldGrip = panel.querySelector('.ym-dock-resize');
			if (oldGrip) oldGrip.parentNode.removeChild(oldGrip);
			panel.style.width = dock.baseWidth + 'px';
			panel.style.removeProperty('--ym-dock-zoom');
			panel.style.left = '';
			panel.style.top = '';
			panel.style.bottom = '0px';
			panel.style.right = '0px';
			if (url && url !== originalUrl) {
				window.ymResume.save(window.ymResume.state(window));
				dock.leaving = true;
				location.href = url;
			} else {
				history.replaceState(null, '', originalUrl);
			}
		},

		toggle: function () {
			dock.active ? dock.disable() : dock.enable();
		},

		go: function (url) {
			if (!dock.frame) return;
			try {
				dock.frame.contentWindow.location.href = url;
			} catch (e) {
				dock.frame.src = url;
			}
		},

		addBar: function (panel) {
			if (panel.querySelector('.ym-dock-bar')) return;
			var bar = document.createElement('div');
			bar.className = 'ym-dock-bar';
			bar.innerHTML = '<span class="ym-dock-grip"><i class="las la-grip-horizontal"></i></span>'
				+ '<span class="ym-dock-title"><span class="ym-ticker-in"></span></span>'
				+ '<i class="las la-backward ym-dock-btn ym-dock-ctl" data-act="prev" title="' + T('PREV') + '"></i>'
				+ '<i class="las la-play ym-dock-btn ym-dock-ctl" data-act="toggle" id="ymDockToggle" title="' + T('PLAY_PAUSE') + '"></i>'
				+ '<i class="las la-forward ym-dock-btn ym-dock-ctl" data-act="next" title="' + T('NEXT') + '"></i>'
				+ ('documentPictureInPicture' in window ? '<i class="las la-window-restore ym-dock-btn" data-act="pip" title="' + T('PIP') + '"></i>' : '')
				+ '<i class="las la-minus ym-dock-btn" data-act="collapse" title="' + T('COLLAPSE') + '"></i>'
				+ '<i class="las la-times ym-dock-btn" data-act="close" title="' + T('UNDOCK') + '"></i>';
			panel.insertBefore(bar, panel.firstChild);
			if (window.ymTickerStyle) window.ymTickerStyle(document);
			dock.addGrip(panel);

			var syncToggle = function () {
				var audio = document.getElementById('musicPlayer');
				var playing = audio && audio.getAttribute('src') && !audio.paused;
				var toggle = document.getElementById('ymDockToggle');
				if (toggle) toggle.className = 'las ' + (playing ? 'la-pause' : 'la-play') + ' ym-dock-btn ym-dock-ctl';
			};
			// Media events do not bubble; capture catches them from any (replaced) audio element
			['play', 'pause', 'emptied'].forEach(function (name) {
				document.addEventListener(name, syncToggle, true);
			});
			syncToggle();

			bar.addEventListener('click', function (e) {
				var act = e.target.getAttribute('data-act');
				if (act === 'pip') dock.openPip();
				if (act === 'collapse') {
					var collapsed = document.documentElement.classList.toggle('ym-dock-collapsed');
					e.target.className = 'las ' + (collapsed ? 'la-expand' : 'la-minus') + ' ym-dock-btn';
					e.target.title = collapsed ? T('EXPAND') : T('COLLAPSE');
					dock.restorePos(panel);
				}
				var audio = document.getElementById('musicPlayer');
				if (act === 'prev') prevPlayMusic();
				if (act === 'next') nextPlayMusic();
				if (act === 'toggle') (audio.getAttribute('src') && !audio.paused) ? pausePlayMusic() : startPlayMusic();
				if (act === 'close') dock.disable();
			});

			var drag = null;
			//Collapsed: the finger on the title scrubs, the track jumps there on release
			var scrub = null;
			var scrubPart = function (e) {
				var r = bar.getBoundingClientRect();
				return Math.min(Math.max((e.clientX - r.left) / r.width, 0), 1);
			};
			bar.addEventListener('pointerdown', function (e) {
				if (e.target.getAttribute('data-act')) return;
				var a = document.getElementById('musicPlayer');
				if (document.documentElement.classList.contains('ym-dock-collapsed') && e.target.closest && e.target.closest('.ym-dock-title') && a && a.duration && isFinite(a.duration)) {
					scrub = {part: scrubPart(e)};
					dock.scrub = scrub.part;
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
					scrub.part = dock.scrub = scrubPart(e);
					bar.style.background = 'linear-gradient(to right, var(--ym-progress, #fdff97) ' + (scrub.part * 100) + '%, transparent ' + (scrub.part * 100) + '%)';
					return;
				}
				if (!drag) return;
				if (!drag.moved && Math.abs(e.clientX - drag.x) < 5 && Math.abs(e.clientY - drag.y) < 5) return;
				drag.moved = true;
				dock.place(panel, e.clientX - drag.dx, e.clientY - drag.dy);
			});
			var stop = function (e) {
				if (scrub) {
					var a = document.getElementById('musicPlayer');
					if (e && e.type === 'pointerup' && a && a.duration && isFinite(a.duration)) a.currentTime = a.duration * scrubPart(e);
					scrub = null;
					dock.scrub = null;
					return;
				}
				if (!drag) return;
				var moved = drag.moved;
				drag = null;
				//Collapsed: a tap on the title bar seeks
				if (!moved) {
					if (e && e.type === 'pointerup' && document.documentElement.classList.contains('ym-dock-collapsed')) dock.seekBar(bar, e);
					return;
				}
				try {
					localStorage.setItem(dock.posKey(), JSON.stringify({x: parseInt(panel.style.left, 10), y: parseInt(panel.style.top, 10)}));
				} catch (e) {}
			};
			bar.addEventListener('pointerup', stop);
			bar.addEventListener('pointercancel', stop);

			//Collapsed: the title bar shows the progress
			var paint = setInterval(function () {
				if (!dock.active || !bar.parentNode) {
					clearInterval(paint);
					return;
				}
				var a = document.getElementById('musicPlayer');
				var collapsed = document.documentElement.classList.contains('ym-dock-collapsed');
				//Collapsed: track and artist in the title bar
				var title = bar.querySelector('.ym-dock-title');
				if (collapsed && title && window.ymTicker) {
					var name = $('#songName').text().trim();
					var artist = $('#artistsName').text().trim();
					window.ymTicker(title, title.firstChild, name + (artist ? ' — ' + artist : ''));
				}
				if (dock.scrub !== null && dock.scrub !== undefined) return;
				var on = collapsed && a && a.duration && isFinite(a.duration);
				var part = on ? Math.round(a.currentTime / a.duration * 1000) / 10 : 0;
				bar.style.background = on ? 'linear-gradient(to right, var(--ym-progress, #fdff97) ' + part + '%, transparent ' + part + '%)' : '';
			}, 500);
		},

		seekBar: function (bar, e) {
			var a = document.getElementById('musicPlayer');
			if (!a || !a.duration || !isFinite(a.duration)) return;
			var r = bar.getBoundingClientRect();
			a.currentTime = a.duration * Math.min(Math.max((e.clientX - r.left) / r.width, 0), 1);
		},

		baseWidth: 300,
		scaleKey: 'yamusicDockScale',

		loadScale: function () {
			var v = 1;
			try {
				v = parseFloat(localStorage.getItem(dock.scaleKey)) || 1;
			} catch (e) {}
			return v;
		},

		// The docked player is scaled as a whole: width plus zoom of its content
		setScale: function (panel, scale) {
			var max = Math.max(0.6, (window.innerWidth - 20) / dock.baseWidth);
			scale = Math.min(Math.max(scale, 0.6), Math.min(2.5, max));
			dock.scale = scale;
			panel.style.width = Math.round(dock.baseWidth * scale) + 'px';
			panel.style.setProperty('--ym-dock-zoom', String(Math.round(scale * 100) / 100));
			return scale;
		},

		addGrip: function (panel) {
			if (panel.querySelector('.ym-dock-resize')) return;
			var grip = document.createElement('div');
			grip.className = 'ym-dock-resize';
			panel.appendChild(grip);
			var rs = null;
			grip.addEventListener('pointerdown', function (e) {
				var rect = panel.getBoundingClientRect();
				rs = {x: e.clientX, y: e.clientY, w: rect.width, h: rect.height, left: rect.left, top: rect.top};
				if (grip.setPointerCapture) grip.setPointerCapture(e.pointerId);
				e.preventDefault();
				e.stopPropagation();
			});
			grip.addEventListener('pointermove', function (e) {
				if (!rs) return;
				var grow = Math.max((e.clientX - rs.x) / rs.w, (e.clientY - rs.y) / rs.h);
				dock.setScale(panel, (rs.w * (1 + grow)) / dock.baseWidth);
				dock.place(panel, rs.left, rs.top);
			});
			var end = function () {
				if (!rs) return;
				rs = null;
				try {
					localStorage.setItem(dock.scaleKey, String(dock.scale));
					localStorage.setItem(dock.posKey(), JSON.stringify({x: parseInt(panel.style.left, 10), y: parseInt(panel.style.top, 10)}));
				} catch (e) {}
			};
			grip.addEventListener('pointerup', end);
			grip.addEventListener('pointercancel', end);
		},

		place: function (panel, x, y) {
			var maxX = Math.max(0, window.innerWidth - panel.offsetWidth);
			var maxY = Math.max(0, window.innerHeight - panel.offsetHeight);
			panel.style.left = Math.min(Math.max(0, x), maxX) + 'px';
			panel.style.top = Math.min(Math.max(0, y), maxY) + 'px';
			panel.style.right = 'auto';
			panel.style.bottom = 'auto';
		},

		posKey: function () {
			return document.documentElement.classList.contains('ym-dock-collapsed') ? storeKey + 'Collapsed' : storeKey;
		},

		restorePos: function (panel) {
			var pos = null;
			try {
				pos = JSON.parse(localStorage.getItem(dock.posKey()) || 'null');
			} catch (e) {}
			if (pos && isFinite(pos.x) && isFinite(pos.y)) {
				dock.place(panel, pos.x, pos.y);
			} else if (document.documentElement.classList.contains('ym-dock-collapsed')) {
				dock.place(panel, parseInt(panel.style.left, 10) || 0, window.innerHeight);
			} else {
				dock.place(panel, window.innerWidth - panel.offsetWidth - 10, window.innerHeight - panel.offsetHeight - 10);
			}
		},

		onResize: function () {
			var panel = dock.panel();
			if (!dock.active || !panel) return;
			dock.setScale(panel, dock.scale || 1);
			dock.place(panel, parseInt(panel.style.left, 10) || 0, parseInt(panel.style.top, 10) || 0);
		},

		openPip: function () {
			if (!('documentPictureInPicture' in window) || dock.pipWindow) return;
			if (!dock.active) dock.enable();
			var onClose = function () {
				dock.pipWindow = null;
				document.documentElement.className = document.documentElement.className.replace(/\s*ym-pip-open/g, '');
			};
			onClose.opened = function (pip) {
				dock.pipWindow = pip;
				document.documentElement.className += ' ym-pip-open';
			};
			window.ymOpenPip(window, window, onClose);
		}
	};
})();
