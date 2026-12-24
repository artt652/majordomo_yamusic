// Burst out of an element: snow in winter (Dec-Feb), confetti the rest of the year.
// The pieces fly up, fall, settle on the bottom edge and fade one by one, then the layer is removed.
window.ymCelebrate = function (origin) {
	var month = new Date().getMonth();
	window.ymSnowBurst(origin, (month === 11 || month <= 1) ? 'snow' : 'confetti');
};

window.ymSnowBurst = function (origin, kind) {
	if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
	var confetti = kind === 'confetti';
	var COLORS = ['#ff4d6d', '#ffbe0b', '#3a86ff', '#8338ec', '#06d6a0', '#fb5607', '#ff006e'];

	var canvas = document.createElement('canvas');
	canvas.style.cssText = 'position:fixed;left:0;top:0;width:100%;height:100%;pointer-events:none;z-index:2147483600;transition:opacity 1.2s;';
	document.body.appendChild(canvas);
	var ctx = canvas.getContext('2d');
	var dpr = Math.min(window.devicePixelRatio || 1, 2);
	var W = 0, H = 0;
	var resize = function () {
		W = window.innerWidth;
		H = window.innerHeight;
		canvas.width = W * dpr;
		canvas.height = H * dpr;
		ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
	};
	resize();
	window.addEventListener('resize', resize);

	// White snow is lost on a light page: tint it there
	var light = (function () {
		var el = document.body;
		while (el) {
			var m = getComputedStyle(el).backgroundColor.match(/[\d.]+/g);
			if (m && (m.length < 4 || +m[3] > 0.5)) return (0.299 * m[0] + 0.587 * m[1] + 0.114 * m[2]) > 150;
			el = el.parentElement;
		}
		return true;
	})();
	var FILL = light ? '#d6e8ff' : '#ffffff';
	var EDGE = light ? 'rgba(60,110,180,0.85)' : 'rgba(120,160,210,0.55)';

	var r = origin && origin.getBoundingClientRect ? origin.getBoundingClientRect() : null;
	var ox = r ? r.left + r.width / 2 : W / 2;
	var oy = r ? r.top + r.height / 2 : H / 2;
	if (oy > H - 20) oy = H - 20;

	var count = Math.round(Math.min(320, Math.max(140, W * H / 3500)));
	var flakes = [];
	for (var i = 0; i < count; i++) {
		var angle = -Math.PI / 2 + (Math.random() - 0.5) * Math.PI * 1.7;
		// Strong enough to reach the top of the screen from the bottom
		var speed = (8 + Math.random() * Math.random() * 26) * Math.max(1, oy / 600);
		var size = 1.5 + Math.random() * Math.random() * 6;
		flakes.push({
			x: ox, y: oy,
			vx: Math.cos(angle) * speed,
			vy: Math.sin(angle) * speed - Math.random() * 3,
			size: size,
			rot: Math.random() * Math.PI,
			spin: (Math.random() - 0.5) * 0.08,
			phase: Math.random() * Math.PI * 2,
			sway: 0.3 + Math.random() * 0.9,
			fall: 0.5 + size * 0.1 + Math.random() * 0.5,
			landed: false,
			melt: 1,
			color: COLORS[i % COLORS.length],
			flip: Math.random() * Math.PI * 2,
			flipSpeed: 0.08 + Math.random() * 0.12
		});
	}

	var star = function (f) {
		ctx.save();
		ctx.translate(f.x, f.y);
		ctx.rotate(f.rot);
		ctx.globalAlpha = f.melt;
		if (confetti) {
			// A paper strip turning over in the air; flat once it has landed
			var w = 3 + f.size * 1.3, h = w * 0.55;
			var turn = f.landed ? 0.35 : Math.cos(f.flip);
			ctx.scale(1, Math.abs(turn) < 0.12 ? 0.12 : turn);
			ctx.fillStyle = f.color;
			ctx.fillRect(-w, -h, w * 2, h * 2);
		} else if (f.size < 3) {
			ctx.beginPath();
			ctx.arc(0, 0, f.size, 0, Math.PI * 2);
			ctx.fill();
			ctx.stroke();
		} else {
			ctx.lineWidth = Math.max(1, f.size / 4);
			ctx.lineCap = 'round';
			ctx.beginPath();
			for (var k = 0; k < 6; k++) {
				var a = k * Math.PI / 3;
				var ex = Math.cos(a) * f.size * 1.4, ey = Math.sin(a) * f.size * 1.4;
				ctx.moveTo(0, 0);
				ctx.lineTo(ex, ey);
				// Little branches near the tip
				var bx = ex * 0.6, by = ey * 0.6, b = f.size * 0.45;
				ctx.moveTo(bx, by);
				ctx.lineTo(bx + Math.cos(a + 0.8) * b, by + Math.sin(a + 0.8) * b);
				ctx.moveTo(bx, by);
				ctx.lineTo(bx + Math.cos(a - 0.8) * b, by + Math.sin(a - 0.8) * b);
			}
			ctx.strokeStyle = EDGE;
			ctx.lineWidth += 1.5;
			ctx.stroke();
			ctx.strokeStyle = FILL;
			ctx.lineWidth -= 1.5;
			ctx.stroke();
		}
		ctx.restore();
	};

	var t0 = performance.now();
	var last = t0;
	var settledAt = 0;
	var frame = function (now) {
		var dt = Math.min(3, (now - last) / 16.7);
		last = now;
		var t = (now - t0) / 1000;
		ctx.clearRect(0, 0, W, H);
		ctx.fillStyle = FILL;
		ctx.strokeStyle = EDGE;
		ctx.lineWidth = 1;
		var flying = 0;
		for (var i = 0; i < flakes.length; i++) {
			var f = flakes[i];
			if (!f.landed) {
				flying++;
				// Burst slows in the air, then the flake drifts down swaying
				f.vx *= Math.pow(0.96, dt);
				f.vy = f.vy * Math.pow(0.96, dt) + 0.08 * dt;
				if (f.vy > f.fall) f.vy = f.fall;
				f.x += (f.vx + Math.sin(t * 2 + f.phase) * f.sway) * dt;
				f.y += f.vy * dt;
				f.rot += f.spin * dt;
				f.flip += f.flipSpeed * dt;
				if (f.x < -10) f.x = W + 10;
				if (f.x > W + 10) f.x = -10;
				var floor = H - f.size - Math.random() * 3;
				if (f.y >= floor && f.vy > 0) {
					f.y = floor;
					f.landed = true;
					f.landedAt = t;
				}
			} else if (settledAt) {
				// Everything is down: melt away one by one
				f.melt = Math.max(0, f.melt - (0.006 + Math.random() * 0.01) * dt);
			}
			if (f.melt > 0) star(f);
		}
		if (!flying && !settledAt) settledAt = t;
		var gone = settledAt && flakes.every(function (f) { return f.melt <= 0; });
		// Safety stop for very slow devices
		if (gone || t > 40) {
			canvas.style.opacity = '0';
			setTimeout(function () {
				window.removeEventListener('resize', resize);
				if (canvas.parentNode) canvas.parentNode.removeChild(canvas);
			}, 1300);
			return;
		}
		requestAnimationFrame(frame);
	};
	requestAnimationFrame(frame);
};
