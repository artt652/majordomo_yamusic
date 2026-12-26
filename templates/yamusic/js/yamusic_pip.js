/* Yandex.Music: Document Picture-in-Picture mirror of a player window */
// Localized UI string from window.ymLang
window.ymT = window.ymT || function (k) { return (window.ymLang && window.ymLang[k]) || k; };

window.ymOpenPip = function (host, player, onClose) {
	if (!('documentPictureInPicture' in host)) return;
	// The window opens at the size it last had
	var size = {width: 340, height: 340};
	try {
		var saved = JSON.parse(host.localStorage.getItem('yamusicPipSize') || 'null');
		if (saved && saved.width >= 200 && saved.height >= 90) size = {width: saved.width, height: saved.height};
	} catch (e) {}
	host.documentPictureInPicture.requestWindow(size).then(function (pip) {
		var style = host.getComputedStyle(host.document.body);
		var doc = pip.document;
		var la = doc.createElement('link');
		la.rel = 'stylesheet';
		la.href = host.location.origin + '/templates/yamusic/css/line-awesome.min.css';
		doc.head.appendChild(la);
		var css = doc.createElement('style');
		// Cover blurred behind everything; a row in a low window, cover on top in a taller one
		css.textContent = 'html,body{height:100%;margin:0;}'
			+ 'body{font-family:sans-serif;overflow:hidden;position:relative;background:' + style.backgroundColor + ';color:#fff;user-select:none;-webkit-user-select:none;}'
			+ '#bg{position:absolute;inset:-30px;background-size:cover;background-position:center;filter:blur(24px) brightness(.55);transform:scale(1.1);transition:background-image .4s;}'
			+ '#bg.none{background:' + style.backgroundColor + ';filter:none;}'
			+ '#w{position:relative;height:100%;box-sizing:border-box;padding:10px 12px;display:flex;flex-direction:column;justify-content:center;gap:8px;}'
			+ '#top{display:flex;align-items:center;gap:10px;min-height:0;}'
			+ '#c{width:56px;height:56px;border-radius:6px;object-fit:cover;flex:none;box-shadow:0 2px 10px rgba(0,0,0,.4);}'
			+ '#i{flex:1;min-width:0;}'
			+ '.tk{overflow:hidden;white-space:nowrap;}.tk span{display:inline-block;}'
			+ '#t{font-weight:bold;font-size:15px;}#a{opacity:.8;font-size:13px;margin-top:2px;}'
			+ '#bar{display:flex;align-items:center;gap:8px;font-size:11px;opacity:.9;font-variant-numeric:tabular-nums;}'
			+ '#s{flex:1;height:18px;display:flex;align-items:center;cursor:pointer;touch-action:none;}'
			+ '#s div{height:5px;width:100%;background:rgba(255,255,255,.3);border-radius:3px;position:relative;}'
			+ '#f{position:absolute;left:0;top:0;bottom:0;width:0;background:#ffcc00;border-radius:3px;}'
			+ '#s:hover div,#s.drag div{height:7px;}'
			+ '#b{display:flex;align-items:center;justify-content:center;gap:22px;font-size:26px;}'
			+ '#b i{cursor:pointer;opacity:.9;}#b i:hover{opacity:1;}'
			+ '#p{font-size:34px;width:46px;height:46px;line-height:46px;text-align:center;border-radius:50%;background:rgba(255,255,255,.18);}'
			+ '#v{display:none;align-items:center;gap:8px;font-size:18px;opacity:.85;}#v input{flex:1;accent-color:#ffcc00;}'
			+ '@keyframes ymTicker{0%,15%{transform:translateX(0)}85%,100%{transform:translateX(var(--ym-shift))}}'
			// Taller window: big cover in the middle, centered text, volume
			+ '@media (min-height:230px){#top{flex-direction:column;flex:1;justify-content:center;text-align:center;}'
			+ '#c{width:auto;height:auto;max-width:min(70vw,100%);max-height:100%;aspect-ratio:1/1;flex:1 1 auto;min-height:60px;}'
			+ '#i{flex:none;width:100%;}#t{font-size:17px;}#v{display:flex;}}'
			// Low window: buttons next to the title, the bar under them
			+ '@media (max-height:170px){#w{display:grid;grid-template-columns:minmax(0,1fr) auto;grid-template-areas:"top b" "bar bar";align-content:center;gap:6px 10px;padding:8px 10px;}'
			+ '#top{grid-area:top;min-width:0;}#b{grid-area:b;font-size:22px;gap:12px;}#bar{grid-area:bar;}#p{width:36px;height:36px;line-height:36px;font-size:26px;}#c{width:48px;height:48px;}}'
			// Very low or narrow: no times
			+ '@media (max-height:100px),(max-width:260px){#bar span{display:none;}#c{width:40px;height:40px;}}';
		doc.head.appendChild(css);
		doc.body.innerHTML = '<div id="bg" class="none"></div><div id="w">'
			+ '<div id="top"><img id="c" alt=""><div id="i"><div id="t" class="tk"><span></span></div><div id="a" class="tk"><span></span></div></div></div>'
			+ '<div id="bar"><span id="ct">0:00</span><div id="s"><div><div id="f"></div></div></div><span id="dt">0:00</span></div>'
			+ '<div id="b"><i class="las la-step-backward" data-a="prev" title="' + ymT('PREV') + '"></i><i class="las la-play" data-a="play" id="p" title="' + ymT('PLAY_PAUSE') + '"></i><i class="las la-step-forward" data-a="next" title="' + ymT('NEXT') + '"></i></div>'
			+ '<div id="v"><i class="las la-volume-down"></i><input type="range" id="vr" min="0" max="100"><i class="las la-volume-up"></i></div>'
			+ '</div>';

		// Looked up each time: the crossfade replaces the audio element
		var current = function () {
			return player.document.getElementById('musicPlayer');
		};
		var $ = function (id) {
			return doc.getElementById(id);
		};
		var time = function (sec) {
			if (!isFinite(sec) || sec < 0) sec = 0;
			sec = Math.floor(sec);
			return Math.floor(sec / 60) + ':' + ('0' + (sec % 60)).slice(-2);
		};
		doc.body.addEventListener('click', function (e) {
			var a = e.target.getAttribute('data-a');
			if (a === 'prev') player.prevPlayMusic();
			if (a === 'next') player.nextPlayMusic();
			if (a === 'play') current().paused ? player.startPlayMusic() : player.pausePlayMusic();
		});

		// Seek: drag along the bar, the track jumps where the finger or mouse is released
		var drag = null;
		var seekBar = $('s');
		var partAt = function (e) {
			var r = seekBar.getBoundingClientRect();
			return Math.min(Math.max((e.clientX - r.left) / r.width, 0), 1);
		};
		seekBar.addEventListener('pointerdown', function (e) {
			var audio = current();
			if (!audio || !audio.duration || !isFinite(audio.duration)) return;
			drag = partAt(e);
			seekBar.classList.add('drag');
			if (seekBar.setPointerCapture) seekBar.setPointerCapture(e.pointerId);
			e.preventDefault();
			sync();
		});
		seekBar.addEventListener('pointermove', function (e) {
			if (drag === null) return;
			drag = partAt(e);
			sync();
		});
		var drop = function (e) {
			if (drag === null) return;
			var audio = current();
			if (e.type === 'pointerup' && audio && audio.duration && isFinite(audio.duration)) audio.currentTime = audio.duration * partAt(e);
			drag = null;
			seekBar.classList.remove('drag');
			sync();
		};
		seekBar.addEventListener('pointerup', drop);
		seekBar.addEventListener('pointercancel', drop);

		// Volume: live on the element, saved through the player's own control where it has one
		var vr = $('vr');
		var volumeBusy = false;
		vr.addEventListener('input', function () {
			volumeBusy = true;
			var audio = current();
			if (audio && !(player.ymXfade && player.ymXfade.fading)) audio.volume = vr.value / 100;
		});
		vr.addEventListener('change', function () {
			volumeBusy = false;
			var own = player.document.getElementById('volumeSetControl');
			if (own && typeof player.rangeVolumeSet === 'function') {
				own.value = vr.value;
				player.rangeVolumeSet('PUANDSCENE');
			}
		});

		var coverSrc = null;
		var sync = function () {
			var audio = current();
			if (!audio) return;
			var cover = player.document.getElementById('coverSong');
			var src = cover ? cover.src : '';
			if (src !== coverSrc) {
				coverSrc = src;
				//Yandex covers come in any size: a sharper one for the big layout
				$('c').src = /avatars\.yandex\.net/.test(src) ? src.replace(/\/\d+x\d+$/, '/400x400') : src;
				var real = src && !/yamusic_logo|load\.gif/.test(src);
				$('bg').className = real ? '' : 'none';
				$('bg').style.backgroundImage = real ? 'url("' + src.replace(/"/g, '%22') + '")' : '';
			}
			var title = player.$('#songName').text();
			var artist = player.$('#artistsName').text();
			if (window.ymTicker) {
				window.ymTicker($('t'), $('t').firstChild, title);
				window.ymTicker($('a'), $('a').firstChild, artist);
			} else {
				$('t').firstChild.textContent = title;
				$('a').firstChild.textContent = artist;
			}
			doc.title = title + (artist ? ' — ' + artist : '');
			$('p').className = 'las ' + ((audio.getAttribute('src') && !audio.paused) ? 'la-pause' : 'la-play');
			var dur = (audio.duration && isFinite(audio.duration)) ? audio.duration : 0;
			var part = drag !== null ? drag : (dur ? audio.currentTime / dur : 0);
			$('f').style.width = (part * 100) + '%';
			$('ct').textContent = time(part * dur);
			$('dt').textContent = time(dur);
			if (!volumeBusy && !(player.ymXfade && player.ymXfade.fading)) vr.value = Math.round(audio.volume * 100);
		};
		sync();
		var timer = setInterval(sync, 500);
		var remember = function () {
			try {
				host.localStorage.setItem('yamusicPipSize', JSON.stringify({width: pip.innerWidth, height: pip.innerHeight}));
			} catch (e) {}
		};
		pip.addEventListener('resize', function () {
			clearTimeout(remember.t);
			remember.t = setTimeout(remember, 300);
			sync();
		});
		pip.addEventListener('pagehide', function () {
			clearInterval(timer);
			remember();
			if (onClose) onClose();
		});
		if (onClose && onClose.opened) onClose.opened(pip);
	}).catch(function () {});
};

// Links in a dock frame that would replace the whole tab (target=_top) open in the frame instead
window.ymKeepTopInFrame = function (frame) {
	try {
		var doc = frame.contentDocument;
		if (!doc || doc.ymTopKept) return;
		doc.ymTopKept = true;
		doc.addEventListener('click', function (e) {
			var a = e.target && e.target.closest ? e.target.closest('a[href]') : null;
			if (!a || !/^_(top|parent)$/i.test(a.getAttribute('target') || '')) return;
			var copy = {target: e.target, defaultPrevented: e.defaultPrevented, button: e.button, ctrlKey: e.ctrlKey, metaKey: e.metaKey, shiftKey: e.shiftKey, altKey: e.altKey};
			a.removeAttribute('target');
			var url = window.ymNavTarget(copy, frame.contentWindow);
			a.setAttribute('target', '_top');
			if (!url) return;
			e.preventDefault();
			frame.contentWindow.location.href = url;
		}, true);
	} catch (err) {}
};

// Where a click would take the page, or '' when it is not a plain same-site navigation
window.ymNavTarget = function (e, win) {
	win = win || window;
	if (e.defaultPrevented || e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return '';
	var a = e.target && e.target.closest ? e.target.closest('a[href]') : null;
	if (!a || a.hasAttribute('download')) return '';
	var target = a.getAttribute('target');
	if (target && !/^_(self|top)$/i.test(target)) return '';
	var raw = (a.getAttribute('href') || '').trim();
	if (raw === '' || raw.charAt(0) === '#' || /^javascript:/i.test(raw)) return '';
	var url;
	try {
		url = new URL(a.href, win.location.href);
	} catch (err) {
		return '';
	}
	if (url.origin !== win.location.origin) return '';
	if (url.href.split('#')[0] === win.location.href.split('#')[0]) return '';
	return url.href;
};

// Catch navigations of a window (links, GET forms, script redirects, location.reload()).
// decide(url, isReload) returns true when it took the navigation over.
// With the Navigation API everything cancelable is covered; without it only link clicks and GET forms.
window.ymHookNavigation = function (win, decide) {
	try {
		if (win.navigation && win.navigation.addEventListener) {
			win.navigation.addEventListener('navigate', function (e) {
				try {
					if (!e.cancelable || e.hashChange || e.downloadRequest || e.formData) return;
					if (e.destination.sameDocument) return;
					var url = new URL(e.destination.url);
					if (url.origin !== win.location.origin) return;
					if (decide(url.href, e.navigationType === 'reload')) e.preventDefault();
				} catch (err) {}
			});
			return;
		}
		win.document.addEventListener('click', function (e) {
			try {
				var url = window.ymNavTarget(e, win);
				if (url && decide(url, false)) e.preventDefault();
			} catch (err) {}
		});
		win.document.addEventListener('submit', function (e) {
			try {
				var form = e.target;
				if (e.defaultPrevented || (form.method || 'get').toLowerCase() !== 'get') return;
				var t = form.getAttribute('target');
				if (t && !/^_(self|top)$/i.test(t)) return;
				var url = new URL(form.action || win.location.href, win.location.href);
				url.search = new URLSearchParams(new FormData(form)).toString();
				if (url.origin === win.location.origin && decide(url.href, false)) e.preventDefault();
			} catch (err) {}
		});
	} catch (err) {}
};

// Index path of a window among frames, from the top window down
window.ymFramePath = function (win) {
	var path = [];
	try {
		while (win && win !== win.top) {
			var fe = win.frameElement;
			if (!fe) return null;
			path.unshift(Array.prototype.indexOf.call(fe.ownerDocument.getElementsByTagName('iframe'), fe));
			win = win.parent;
		}
	} catch (e) {
		return null;
	}
	return path;
};

window.ymFrameByPath = function (win, path) {
	for (var i = 0; win && i < path.length; i++) {
		var frames = win.document.getElementsByTagName('iframe');
		win = frames[path[i]] ? frames[path[i]].contentWindow : null;
	}
	return win;
};

// Scrolling one-line text: set it, and if it does not fit, slide it back and forth
window.ymTicker = function (box, inner, text) {
	if (inner.textContent !== text) {
		inner.textContent = text;
		inner.style.animation = 'none';
		box.removeAttribute('data-w');
	}
	var over = inner.scrollWidth - box.clientWidth;
	var key = text.length + ':' + box.clientWidth;
	if (box.getAttribute('data-w') === key) return;
	box.setAttribute('data-w', key);
	if (over > 2) {
		inner.style.setProperty('--ym-shift', (-over - 4) + 'px');
		inner.style.animation = 'ymTicker ' + Math.max(6, over / 25 + 4).toFixed(1) + 's ease-in-out infinite alternate';
	} else {
		inner.style.animation = 'none';
	}
};

// Title pill (#songName, #artistsName): one line, slides from end to end only when it does not fit
window.ymSetTicker = function (el, text) {
	if (!el) return;
	text = String(text == null ? '' : text);
	var doc = el.ownerDocument;
	var box = el.querySelector('.ym-tk');
	if (!box) {
		if (window.ymTickerStyle) window.ymTickerStyle(doc);
		el.textContent = '';
		el.style.display = 'inline-block';
		el.style.maxWidth = '100%';
		el.style.boxSizing = 'border-box';
		el.style.verticalAlign = 'bottom';
		box = doc.createElement('span');
		box.className = 'ym-tk';
		box.style.cssText = 'display:block;overflow:hidden;white-space:nowrap;';
		var inner = doc.createElement('span');
		inner.className = 'ym-tk-in ym-ticker-in';
		inner.style.cssText = 'display:inline-block;white-space:nowrap;';
		box.appendChild(inner);
		el.appendChild(box);
		//Width changes (resize, the player shown later): measure again
		if (window.ResizeObserver) {
			new ResizeObserver(function () {
				var i = box.firstChild;
				if (i) window.ymTicker(box, i, i.textContent);
			}).observe(el.parentNode || el);
		}
	}
	window.ymTicker(box, box.firstChild, text);
};

// Keyframes for ymTicker in a document
window.ymTickerStyle = function (doc) {
	if (doc.getElementById('ymTickerStyle')) return;
	var st = doc.createElement('style');
	st.id = 'ymTickerStyle';
	st.textContent = '@keyframes ymTicker {0%, 15% {transform: translateX(0);} 85%, 100% {transform: translateX(var(--ym-shift, 0));}}'
		+ '@media (prefers-reduced-motion: reduce) {.ym-ticker-in {animation: none !important;}}';
	doc.head.appendChild(st);
};

// Seek on a panel: tap its free area, or slide a finger along it (also starting over the buttons).
// While the finger moves the progress and a time label follow it; the audio seeks at most 4 times a second
// and once more on release.
window.ymBindSeek = function (panel, seek) {
	if (!panel || !window.PointerEvent) return;
	var doc = panel.ownerDocument;
	panel.style.touchAction = 'pan-y';
	var st = null;
	var swallowClick = false;
	var label = null;
	var fmt = function (sec) {
		sec = Math.max(0, Math.floor(sec));
		return Math.floor(sec / 60) + ':' + ('0' + (sec % 60)).slice(-2);
	};
	var preview = function (e) {
		var r = panel.getBoundingClientRect();
		var part = Math.min(Math.max((e.clientX - r.left) / r.width, 0), 1);
		panel.style.backgroundSize = (part * 100) + '% 100%';
		var a = doc.getElementById('musicPlayer');
		if (!a || !a.duration || !isFinite(a.duration)) return;
		if (!label) {
			label = doc.createElement('div');
			label.style.cssText = 'position:fixed;z-index:2147483647;padding:2px 8px;border-radius:6px;background:rgba(0,0,0,.75);color:#fff;font:13px sans-serif;pointer-events:none;transform:translate(-50%,-100%);';
			doc.body.appendChild(label);
		}
		label.textContent = fmt(a.duration * part) + ' / ' + fmt(a.duration);
		label.style.left = Math.min(Math.max(e.clientX, r.left + 30), r.right - 30) + 'px';
		label.style.top = (r.top - 6) + 'px';
	};
	var apply = function (e, force) {
		var now = Date.now();
		if (!force && st && now - st.last < 250) return;
		if (st) st.last = now;
		seek(e);
	};
	var startSeek = function (e) {
		st.on = true;
		if (panel.setPointerCapture) {
			try {
				panel.setPointerCapture(e.pointerId);
			} catch (err) {}
		}
		preview(e);
		apply(e, true);
	};
	panel.addEventListener('pointerdown', function (e) {
		if (e.button > 0) return;
		st = {x: e.clientX, y: e.clientY, on: false, moved: false, last: 0, ev: e};
		if (e.target === panel) startSeek(e);
	});
	panel.addEventListener('pointermove', function (e) {
		if (!st) return;
		if (!st.on) {
			var dx = Math.abs(e.clientX - st.x);
			if (dx < 10 || dx < Math.abs(e.clientY - st.y)) return;
			st.moved = true;
			startSeek(e);
			return;
		}
		st.moved = true;
		st.ev = e;
		preview(e);
		apply(e, false);
	});
	// Once seeking, the page must not scroll: a scroll would cancel the pointer and stop the seek
	panel.addEventListener('touchmove', function (e) {
		if (st && st.on && e.cancelable) e.preventDefault();
	}, {passive: false});
	var end = function (e) {
		if (st && st.on) apply(e && e.type === 'pointerup' ? e : st.ev, true);
		if (st && st.moved) {
			swallowClick = true;
			setTimeout(function () { swallowClick = false; }, 400);
		}
		st = null;
		if (label && label.parentNode) label.parentNode.removeChild(label);
		label = null;
	};
	panel.addEventListener('pointerup', end);
	panel.addEventListener('pointercancel', end);
	// A swipe that started on a button must not press it
	panel.addEventListener('click', function (e) {
		if (!swallowClick) return;
		swallowClick = false;
		e.stopPropagation();
		e.preventDefault();
	}, true);
};

// play() that falls back to the paused state when the browser blocks autoplay
window.ymSafePlay = function (audio) {
	var p = audio.play();
	if (p && p.catch) p.catch(function (e) {
		if (e && e.name === 'NotAllowedError' && typeof pausePlayMusic === 'function') pausePlayMusic();
	});
	return p;
};

/* A player panel that shows and drives the docked player of another window instead of its own audio */
window.ymMirrorPanel = function (player, blurStyle, showPanel) {
	if (!player || !player.$) return;
	var a = player.document.getElementById('musicPlayer');
	if (!a) return;
	var loaded = !!a.getAttribute('src');
	//Text only: copying the markup would restart the sliding title every poll
	window.ymSetTicker(document.getElementById('songName'), player.$('#songName').text());
	window.ymSetTicker(document.getElementById('artistsName'), player.$('#artistsName').text());
	var cover = player.document.getElementById('coverSong');
	var coverSrc = cover ? cover.getAttribute('src') : '';
	if (cover && $('#coverSong').attr('src') !== coverSrc) $('#coverSong').attr('src', coverSrc);
	var blur = document.getElementById('backgroundCoverBlur');
	if (blur) {
		var style = coverSrc ? blurStyle(coverSrc) : '';
		if (loaded && style) {
			if (blur.getAttribute('style') !== style) blur.setAttribute('style', style);
		} else {
			blur.style.display = 'none';
		}
	}
	if (showPanel) $('#hideWhenNoneMusic').toggle(loaded);
	$('#startPlayMusic').toggle(!loaded || a.paused);
	$('#pausePlayMusic').toggle(loaded && !a.paused);
	$('#startPlayMusicLoad').hide();
	$('#nextTrack, #volumeBotton').toggle(loaded);
	//Scene players go back through the tracks played, also in shuffle
	$('#prevTrack').toggle(loaded && (player.$('#shaffleMusic').text() != 1 || !!player.ymPlayed));
	var part = (loaded && a.duration && isFinite(a.duration)) ? a.currentTime / a.duration : 0;
	$('#buttonControl').css({'background-image': 'linear-gradient(var(--ym-progress), var(--ym-progress))', 'background-size': (part * 100) + '% 100%', 'background-repeat': 'no-repeat'});
};

// Seek on such a panel moves the docked player
window.ymMirrorSeek = function (player, event) {
	if (!player) return;
	var a = player.document.getElementById('musicPlayer');
	if (!a || !a.getAttribute('src') || !a.duration || !isFinite(a.duration)) return;
	var rect = document.getElementById('buttonControl').getBoundingClientRect();
	a.currentTime = a.duration * Math.min(Math.max((event.clientX - rect.left) / rect.width, 0), 1);
};

// Volume and shuffle set on such a panel go to the docked player too
window.ymMirrorExtras = function (remote) {
	if (typeof window.rangeVolumeSet === 'function') {
		var volume = window.rangeVolumeSet;
		window.rangeVolumeSet = function (chanel) {
			var r = volume.apply(this, arguments);
			var player = remote();
			var local = document.getElementById('musicPlayer');
			var a = player && player.document.getElementById('musicPlayer');
			if (a && local && chanel !== 'TERMINALVOL') a.volume = local.volume;
			return r;
		};
	}
	if (typeof window.shaffleMusicTrack === 'function') {
		var shuffle = window.shaffleMusicTrack;
		window.shaffleMusicTrack = function () {
			var r = shuffle.apply(this, arguments);
			var player = remote();
			if (player && player.$) {
				var on = $('#shaffleMusic').text();
				if (player.$('#shaffleMusic').text() !== on && typeof player.shaffleMusicTrack === 'function') player.shaffleMusicTrack();
			}
			return r;
		};
	}
};

// Does a page in the dock frame (or a frame inside it) show the docked player with its own panel
window.ymFrameHasMirror = function (win) {
	try {
		if (win.ymMirroring) return true;
		for (var i = 0; i < win.frames.length; i++) {
			if (window.ymFrameHasMirror(win.frames[i])) return true;
		}
	} catch (e) {}
	return false;
};

/* Hand the playing track over between players: same page directly, another page through sessionStorage */
window.ymResume = {
	key: 'yamusicResume',
	state: function (player) {
		var a = player.document.getElementById('musicPlayer');
		return {
			playlist: player.$('#playlistMusic').text(),
			owner: player.$('#ownerMusic').text(),
			songID: player.currentSongId || '',
			time: (a && a.currentTime) || 0,
			playing: !!(a && a.getAttribute('src') && !a.paused)
		};
	},
	save: function (state) {
		try {
			state.ts = Date.now();
			sessionStorage.setItem(this.key, JSON.stringify(state));
		} catch (e) {}
	},
	// accept(state) may decline a state meant for another player; it is then left for that player
	take: function (accept) {
		try {
			var state = JSON.parse(sessionStorage.getItem(this.key) || 'null');
			if (!state) return null;
			if (Date.now() - state.ts >= 60000) {
				sessionStorage.removeItem(this.key);
				return null;
			}
			if (accept && !accept(state)) return null;
			sessionStorage.removeItem(this.key);
			return state;
		} catch (e) {}
		return null;
	},
	topPage: function () {
		try {
			return window.top.location.pathname;
		} catch (e) {
			return location.pathname;
		}
	},
	slot: function () {
		try {
			var fe = window.frameElement;
			return fe ? Array.prototype.indexOf.call(fe.ownerDocument.getElementsByTagName('iframe'), fe) : -1;
		} catch (e) {
			return -1;
		}
	},
	// A reload (theme switch, F5) keeps playing: same page, within 15 s
	fitsReload: function (state) {
		return state.reason !== 'reload' || (Date.now() - state.ts < 15000 && state.page === this.topPage());
	},
	// Remember the playing track when the page goes away; skip() vetoes, extra is merged in
	watchLeave: function (skip, extra) {
		var self = this;
		window.addEventListener('pagehide', function () {
			try {
				var a = document.getElementById('musicPlayer');
				if (!a || !a.getAttribute('src') || a.paused || !window.currentSongId) return;
				if (skip && skip()) return;
				var old = JSON.parse(sessionStorage.getItem(self.key) || 'null');
				if (old && !old.reason && Date.now() - old.ts < 3000) return; //an explicit handback wins
				var state = self.state(window);
				state.reason = 'reload';
				state.page = self.topPage();
				state.slot = self.slot();
				for (var k in (extra || {})) state[k] = extra[k];
				self.save(state);
			} catch (e) {}
		});
	},
	apply: function (state) {
		if (!state || !state.songID || typeof startPlayMusic !== 'function') return;
		$('#playlistMusic').text(state.playlist);
		$('#ownerMusic').text(state.owner);
		$('#playSongCommand').text(state.songID);
		var a = document.getElementById('musicPlayer');
		if (a.getAttribute('src') && String(window.currentSongId) === String(state.songID)) {
			//Same track already loaded here: just move to the position and state
			$('#playSongCommand').text('');
			if (state.time) a.currentTime = state.time;
			if (state.playing && a.paused) startPlayMusic();
			if (!state.playing && !a.paused) pausePlayMusic();
			return;
		}
		var seek = function () {
			a.removeEventListener('loadedmetadata', seek);
			if (state.time) a.currentTime = state.time;
		};
		a.addEventListener('loadedmetadata', seek);
		if (!state.playing) {
			var hold = function () {
				a.removeEventListener('playing', hold);
				pausePlayMusic();
			};
			a.addEventListener('playing', hold);
		}
		startPlayMusic();
	}
};
