<?php
$data = $this->getVar('marla_gallery_data');
if (!is_array($data)) {
	$data = ['title' => '', 'idno' => '', 'initialIndex' => 0, 'allowDownload' => true, 'slides' => []];
}
$uid = 'marlaGv_' . preg_replace('/[^a-zA-Z0-9]/', '', uniqid('', true));
$json = json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES);
?>
<style>
.marla-gv, .marla-gv * {
	box-sizing: border-box !important;
	font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", "Helvetica Neue", Arial, sans-serif;
}
.marla-gv {
	position: fixed;
	inset: 0;
	z-index: 36000;
	display: flex;
	flex-direction: column;
	background: rgba(12, 16, 23, 0.95);
	color: #f8fafc;
	user-select: none;
	-webkit-user-select: none;
	touch-action: none;
}
.marla-gv__bar {
	flex: 0 0 auto;
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: 12px;
	height: 52px;
	padding: 0 14px;
	background: rgba(15, 23, 42, 0.92);
	border-bottom: 1px solid rgba(255, 255, 255, 0.1);
}
.marla-gv__info {
	display: flex;
	align-items: center;
	gap: 10px;
	min-width: 0;
	flex: 1 1 auto;
	text-align: left;
}
.marla-gv__counter {
	flex: 0 0 auto;
	font-size: 12px;
	font-weight: 700;
	padding: 2px 8px;
	border-radius: 999px;
	background: rgba(153, 0, 0, 0.85);
	color: #fff;
	letter-spacing: 0.02em;
}
.marla-gv__title {
	font-size: 14px;
	font-weight: 600;
	color: #f8fafc;
	white-space: nowrap;
	overflow: hidden;
	text-overflow: ellipsis;
}
.marla-gv__meta {
	flex: 0 1 auto;
	font-size: 12px;
	color: #94a3b8;
	white-space: nowrap;
	overflow: hidden;
	text-overflow: ellipsis;
}
.marla-gv__tools {
	flex: 0 0 auto;
	display: flex;
	align-items: center;
	gap: 4px;
}
.marla-gv__btn {
	display: inline-flex;
	align-items: center;
	justify-content: center;
	gap: 4px;
	min-width: 34px;
	height: 34px;
	padding: 0 8px;
	border: 1px solid rgba(255, 255, 255, 0.12);
	border-radius: 6px;
	background: rgba(255, 255, 255, 0.06);
	color: #f8fafc !important;
	font-size: 12px;
	font-weight: 600;
	line-height: 1;
	text-decoration: none !important;
	cursor: pointer;
	transition: background 0.14s ease, border-color 0.14s ease;
}
.marla-gv__btn:hover, .marla-gv__btn:focus {
	background: rgba(255, 255, 255, 0.16);
	border-color: rgba(255, 255, 255, 0.28);
	color: #ffffff !important;
	outline: none;
}
.marla-gv__btn--close {
	margin-left: 6px;
	background: rgba(153, 0, 0, 0.75);
	border-color: rgba(255, 255, 255, 0.2);
}
.marla-gv__btn--close:hover, .marla-gv__btn--close:focus {
	background: #990000;
}
.marla-gv__btn svg {
	width: 16px;
	height: 16px;
	stroke: currentColor;
	fill: none;
	stroke-width: 2;
	stroke-linecap: round;
	stroke-linejoin: round;
}
.marla-gv__zoom-pct {
	min-width: 48px;
	font-variant-numeric: tabular-nums;
}
.marla-gv__stage {
	position: relative;
	flex: 1 1 auto;
	overflow: hidden;
	display: flex;
	align-items: center;
	justify-content: center;
	cursor: default;
}
.marla-gv__stage.is-zoomed {
	cursor: grab;
}
.marla-gv__stage.is-dragging {
	cursor: grabbing;
}
.marla-gv__img {
	max-width: calc(100vw - 48px);
	max-height: 100%;
	width: auto;
	height: auto;
	object-fit: contain;
	transform-origin: center center;
	will-change: transform;
	transition: opacity 0.14s ease;
	box-shadow: 0 12px 40px rgba(0, 0, 0, 0.55);
	-webkit-user-drag: none;
	pointer-events: auto;
}
.marla-gv__img.is-loading {
	opacity: 0.35;
}
.marla-gv__nav {
	position: absolute;
	top: 50%;
	transform: translateY(-50%);
	z-index: 5;
	width: 46px;
	height: 46px;
	border-radius: 50%;
	border: 1px solid rgba(255, 255, 255, 0.18);
	background: rgba(15, 23, 42, 0.72);
	color: #fff;
	display: flex;
	align-items: center;
	justify-content: center;
	cursor: pointer;
	transition: background 0.15s ease, transform 0.15s ease;
}
.marla-gv__nav:hover, .marla-gv__nav:focus {
	background: #990000;
	border-color: #990000;
	outline: none;
}
.marla-gv__nav--prev { left: 16px; }
.marla-gv__nav--next { right: 16px; }
.marla-gv__nav svg {
	width: 22px;
	height: 22px;
	stroke: currentColor;
	fill: none;
	stroke-width: 2.4;
	stroke-linecap: round;
	stroke-linejoin: round;
}
.marla-gv__caption {
	position: absolute;
	bottom: 12px;
	left: 50%;
	transform: translateX(-50%);
	max-width: min(720px, calc(100vw - 32px));
	padding: 5px 12px;
	border-radius: 999px;
	background: rgba(15, 23, 42, 0.78);
	border: 1px solid rgba(255, 255, 255, 0.12);
	font-size: 12px;
	color: #e2e8f0;
	white-space: nowrap;
	overflow: hidden;
	text-overflow: ellipsis;
	pointer-events: none;
}
.marla-gv__strip {
	flex: 0 0 auto;
	display: flex;
	align-items: center;
	justify-content: center;
	gap: 8px;
	padding: 10px 16px;
	background: rgba(15, 23, 42, 0.92);
	border-top: 1px solid rgba(255, 255, 255, 0.1);
	overflow-x: auto;
	max-width: 100%;
}
.marla-gv__thumb {
	flex: 0 0 auto;
	width: 56px;
	height: 56px;
	padding: 2px;
	border: 2px solid transparent;
	border-radius: 6px;
	background: rgba(255, 255, 255, 0.06);
	cursor: pointer;
	opacity: 0.62;
	transition: opacity 0.14s ease, border-color 0.14s ease, transform 0.14s ease;
	overflow: hidden;
}
.marla-gv__thumb:hover {
	opacity: 0.95;
}
.marla-gv__thumb.is-active {
	opacity: 1;
	border-color: #ef4444;
	box-shadow: 0 0 0 1px #990000;
}
.marla-gv__thumb img {
	width: 100%;
	height: 100%;
	object-fit: cover;
	border-radius: 3px;
	display: block;
}
.marla-gv__empty {
	font-size: 14px;
	color: #94a3b8;
}
@media (max-width: 640px) {
	.marla-gv__meta { display: none; }
	.marla-gv__nav { width: 38px; height: 38px; }
	.marla-gv__nav--prev { left: 8px; }
	.marla-gv__nav--next { right: 8px; }
	.marla-gv__img { max-width: 100vw; }
	.marla-gv__thumb { width: 46px; height: 46px; }
}
</style>

<div id="<?= $uid; ?>" class="marla-gv" role="dialog" aria-modal="true" aria-label="Image viewer">
	<div class="marla-gv__bar">
		<div class="marla-gv__info">
			<span class="marla-gv__counter" data-role="counter" style="display:none;"></span>
			<span class="marla-gv__title" data-role="title"></span>
			<span class="marla-gv__meta" data-role="meta"></span>
		</div>
		<div class="marla-gv__tools">
			<button type="button" class="marla-gv__btn" data-action="zoom-out" title="Zoom out (-)" aria-label="Zoom out">
				<svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><line x1="21" y1="21" x2="16.65" y2="16.65"/><line x1="8" y1="11" x2="14" y2="11"/></svg>
			</button>
			<button type="button" class="marla-gv__btn marla-gv__zoom-pct" data-action="reset" title="Reset zoom (0)" aria-label="Reset zoom">Fit</button>
			<button type="button" class="marla-gv__btn" data-action="zoom-in" title="Zoom in (+)" aria-label="Zoom in">
				<svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><line x1="21" y1="21" x2="16.65" y2="16.65"/><line x1="11" y1="8" x2="11" y2="14"/><line x1="8" y1="11" x2="14" y2="11"/></svg>
			</button>
			<button type="button" class="marla-gv__btn" data-action="rotate" title="Rotate 90° (R)" aria-label="Rotate 90 degrees">
				<svg viewBox="0 0 24 24"><path d="M21 12a9 9 0 1 1-2.64-6.36"/><polyline points="21 3 21 9 15 9"/></svg>
			</button>
			<a class="marla-gv__btn" data-role="download" href="#" download target="_blank" rel="noopener" title="Download original image" aria-label="Download image" style="display:none;">
				<svg viewBox="0 0 24 24"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
			</a>
			<button type="button" class="marla-gv__btn marla-gv__btn--close" data-action="close" title="Close (Esc)" aria-label="Close">
				<svg viewBox="0 0 24 24"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
			</button>
		</div>
	</div>

	<div class="marla-gv__stage" data-role="stage">
		<button type="button" class="marla-gv__nav marla-gv__nav--prev" data-action="prev" title="Previous image (Left arrow)" aria-label="Previous image" style="display:none;">
			<svg viewBox="0 0 24 24"><polyline points="15 18 9 12 15 6"/></svg>
		</button>
		<img class="marla-gv__img" data-role="img" alt="" draggable="false" />
		<button type="button" class="marla-gv__nav marla-gv__nav--next" data-action="next" title="Next image (Right arrow)" aria-label="Next image" style="display:none;">
			<svg viewBox="0 0 24 24"><polyline points="9 18 15 12 9 6"/></svg>
		</button>
		<div class="marla-gv__caption" data-role="caption" style="display:none;"></div>
	</div>

	<div class="marla-gv__strip" data-role="strip" style="display:none;"></div>
</div>

<script type="text/javascript">
(function() {
	if (typeof window.__marlaGvCleanup === 'function') {
		window.__marlaGvCleanup();
	}
	var root = document.getElementById(<?= json_encode($uid); ?>);
	if (!root) { return; }

	var cfg = <?= $json; ?>;
	var slides = Array.isArray(cfg.slides) ? cfg.slides : [];
	var idx = Math.max(0, Math.min(cfg.initialIndex || 0, Math.max(0, slides.length - 1)));

	var stage = root.querySelector('[data-role="stage"]');
	var img = root.querySelector('[data-role="img"]');
	var counterEl = root.querySelector('[data-role="counter"]');
	var titleEl = root.querySelector('[data-role="title"]');
	var metaEl = root.querySelector('[data-role="meta"]');
	var captionEl = root.querySelector('[data-role="caption"]');
	var stripEl = root.querySelector('[data-role="strip"]');
	var prevBtn = root.querySelector('[data-action="prev"]');
	var nextBtn = root.querySelector('[data-action="next"]');
	var zoomPctBtn = root.querySelector('[data-action="reset"]');
	var downloadEl = root.querySelector('[data-role="download"]');

	var scale = 1, tx = 0, ty = 0, rot = 0;
	var MIN_SCALE = 1, MAX_SCALE = 8;
	var dragging = false, didDrag = false, dragStartX = 0, dragStartY = 0, startTx = 0, startTy = 0;
	var pointers = new Map(), pinchStartDist = 0, pinchStartScale = 1;
	var swipeStartX = 0, swipeStartY = 0, swipeActive = false;

	titleEl.textContent = cfg.title ? (cfg.idno ? cfg.title + ' (' + cfg.idno + ')' : cfg.title) : (cfg.idno || 'Image Viewer');

	if (slides.length === 0) {
		img.style.display = 'none';
		var empty = document.createElement('div');
		empty.className = 'marla-gv__empty';
		empty.textContent = 'No image available.';
		stage.appendChild(empty);
	}

	function clampPan() {
		if (scale <= 1.001) {
			tx = 0;
			ty = 0;
			return;
		}
		var sw = stage.clientWidth || 1;
		var sh = stage.clientHeight || 1;
		var bw = img.offsetWidth || sw;
		var bh = img.offsetHeight || sh;
		var swapped = (Math.abs(rot) % 180) === 90;
		var effW = (swapped ? bh : bw) * scale;
		var effH = (swapped ? bw : bh) * scale;
		var maxX = Math.max(0, (effW - sw) / 2 + 40);
		var maxY = Math.max(0, (effH - sh) / 2 + 40);
		tx = Math.max(-maxX, Math.min(maxX, tx));
		ty = Math.max(-maxY, Math.min(maxY, ty));
	}

	function applyTransform() {
		clampPan();
		img.style.transform = 'translate3d(' + tx.toFixed(1) + 'px,' + ty.toFixed(1) + 'px,0) scale(' + scale.toFixed(4) + ') rotate(' + rot + 'deg)';
		stage.classList.toggle('is-zoomed', scale > 1.01);
		zoomPctBtn.textContent = scale <= 1.01 ? 'Fit' : Math.round(scale * 100) + '%';
	}

	function zoomAt(targetScale, clientX, clientY) {
		var next = Math.max(MIN_SCALE, Math.min(MAX_SCALE, targetScale));
		if (next <= 1.01) {
			scale = 1; tx = 0; ty = 0;
			applyTransform();
			return;
		}
		var rect = stage.getBoundingClientRect();
		var cx = (clientX != null ? clientX : rect.left + rect.width / 2) - (rect.left + rect.width / 2);
		var cy = (clientY != null ? clientY : rect.top + rect.height / 2) - (rect.top + rect.height / 2);
		var ratio = next / scale;
		tx = cx - (cx - tx) * ratio;
		ty = cy - (cy - ty) * ratio;
		scale = next;
		applyTransform();
	}

	function resetView() {
		scale = 1; tx = 0; ty = 0; rot = 0;
		applyTransform();
	}

	function preload(i) {
		if (!slides.length) { return; }
		var s = slides[(i + slides.length) % slides.length];
		if (s && s.src) {
			var p = new Image();
			p.src = s.src;
		}
	}

	var thumbBtns = [];
	if (slides.length > 1) {
		counterEl.style.display = '';
		prevBtn.style.display = '';
		nextBtn.style.display = '';
		stripEl.style.display = '';
		slides.forEach(function(s, i) {
			var btn = document.createElement('button');
			btn.type = 'button';
			btn.className = 'marla-gv__thumb';
			btn.title = s.label || ('Image ' + (i + 1));
			btn.setAttribute('aria-label', 'Show image ' + (i + 1));
			var ti = document.createElement('img');
			ti.src = s.thumb || s.src;
			ti.alt = '';
			ti.loading = 'lazy';
			btn.appendChild(ti);
			btn.addEventListener('click', function() { showSlide(i); });
			stripEl.appendChild(btn);
			thumbBtns.push(btn);
		});
	}

	function showSlide(newIdx) {
		if (!slides.length) { return; }
		idx = (newIdx + slides.length) % slides.length;
		var s = slides[idx];
		resetView();
		img.classList.add('is-loading');
		img.onload = function() { img.classList.remove('is-loading'); applyTransform(); };
		img.onerror = function() { img.classList.remove('is-loading'); };
		img.src = s.src;
		img.alt = s.label || cfg.title || '';
		if (img.complete && img.naturalWidth > 0) {
			img.classList.remove('is-loading');
		}

		if (slides.length > 1) {
			counterEl.textContent = (idx + 1) + ' / ' + slides.length;
			thumbBtns.forEach(function(b, i) {
				b.classList.toggle('is-active', i === idx);
			});
			if (thumbBtns[idx] && thumbBtns[idx].scrollIntoView) {
				thumbBtns[idx].scrollIntoView({ behavior: 'smooth', block: 'nearest', inline: 'center' });
			}
			preload(idx + 1);
			preload(idx - 1);
		}

		metaEl.textContent = (s.width && s.height) ? (s.width + ' × ' + s.height + ' px') : '';
		if (s.label) {
			captionEl.textContent = s.label;
			captionEl.style.display = '';
		} else {
			captionEl.style.display = 'none';
		}
		if (cfg.allowDownload && s.download) {
			downloadEl.href = s.download;
			downloadEl.setAttribute('download', s.filename || 'image.jpg');
			downloadEl.style.display = '';
		} else {
			downloadEl.style.display = 'none';
		}
	}

	function closeViewer() {
		cleanup();
		if (typeof caMediaPanel !== 'undefined' && caMediaPanel && typeof caMediaPanel.hidePanel === 'function') {
			caMediaPanel.hidePanel();
		} else if (root.parentNode) {
			root.parentNode.removeChild(root);
		}
	}

	root.addEventListener('click', function(e) {
		var actEl = e.target.closest ? e.target.closest('[data-action]') : null;
		if (actEl) {
			var act = actEl.getAttribute('data-action');
			if (act === 'close') { closeViewer(); }
			else if (act === 'prev') { showSlide(idx - 1); }
			else if (act === 'next') { showSlide(idx + 1); }
			else if (act === 'zoom-in') { zoomAt(scale * 1.4); }
			else if (act === 'zoom-out') { zoomAt(scale / 1.4); }
			else if (act === 'reset') { resetView(); }
			else if (act === 'rotate') { rot = (rot + 90) % 360; applyTransform(); }
			return;
		}
		if (e.target === stage && !didDrag && scale <= 1.01) {
			closeViewer();
		}
	});

	stage.addEventListener('dblclick', function(e) {
		if (e.target !== img && e.target !== stage) { return; }
		e.preventDefault();
		if (scale > 1.05) {
			zoomAt(1);
		} else {
			zoomAt(2.5, e.clientX, e.clientY);
		}
	});

	stage.addEventListener('wheel', function(e) {
		e.preventDefault();
		var factor = e.deltaY < 0 ? 1.22 : (1 / 1.22);
		zoomAt(scale * factor, e.clientX, e.clientY);
	}, { passive: false });

	stage.addEventListener('pointerdown', function(e) {
		if (e.target.closest && e.target.closest('button, a')) { return; }
		pointers.set(e.pointerId, { x: e.clientX, y: e.clientY });
		didDrag = false;
		if (pointers.size === 2) {
			dragging = false;
			swipeActive = false;
			var pts = Array.from(pointers.values());
			pinchStartDist = Math.hypot(pts[0].x - pts[1].x, pts[0].y - pts[1].y) || 1;
			pinchStartScale = scale;
		} else if (pointers.size === 1) {
			if (scale > 1.01) {
				dragging = true;
				dragStartX = e.clientX;
				dragStartY = e.clientY;
				startTx = tx;
				startTy = ty;
				stage.classList.add('is-dragging');
			} else if (slides.length > 1) {
				swipeActive = true;
				swipeStartX = e.clientX;
				swipeStartY = e.clientY;
			}
		}
		if (stage.setPointerCapture) {
			try { stage.setPointerCapture(e.pointerId); } catch (err) {}
		}
	});

	stage.addEventListener('pointermove', function(e) {
		if (!pointers.has(e.pointerId)) { return; }
		pointers.set(e.pointerId, { x: e.clientX, y: e.clientY });
		if (pointers.size === 2) {
			var pts = Array.from(pointers.values());
			var dist = Math.hypot(pts[0].x - pts[1].x, pts[0].y - pts[1].y);
			var midX = (pts[0].x + pts[1].x) / 2;
			var midY = (pts[0].y + pts[1].y) / 2;
			zoomAt(pinchStartScale * (dist / pinchStartDist), midX, midY);
			didDrag = true;
		} else if (dragging) {
			var dx = e.clientX - dragStartX;
			var dy = e.clientY - dragStartY;
			if (Math.abs(dx) > 3 || Math.abs(dy) > 3) { didDrag = true; }
			tx = startTx + dx;
			ty = startTy + dy;
			applyTransform();
		}
	});

	function endPointer(e) {
		if (swipeActive && pointers.size === 1 && scale <= 1.01) {
			var dx = e.clientX - swipeStartX;
			var dy = e.clientY - swipeStartY;
			if (Math.abs(dx) > 50 && Math.abs(dx) > Math.abs(dy) * 1.4) {
				didDrag = true;
				showSlide(dx < 0 ? idx + 1 : idx - 1);
			}
		}
		pointers.delete(e.pointerId);
		if (pointers.size === 0) {
			dragging = false;
			swipeActive = false;
			stage.classList.remove('is-dragging');
		}
	}
	stage.addEventListener('pointerup', endPointer);
	stage.addEventListener('pointercancel', endPointer);

	function onKeyDown(e) {
		if (!document.body.contains(root) || root.offsetParent === null) {
			cleanup();
			return;
		}
		if (e.key === 'Escape') { e.preventDefault(); closeViewer(); }
		else if (e.key === 'ArrowLeft' && slides.length > 1) { e.preventDefault(); showSlide(idx - 1); }
		else if (e.key === 'ArrowRight' && slides.length > 1) { e.preventDefault(); showSlide(idx + 1); }
		else if (e.key === '+' || e.key === '=') { e.preventDefault(); zoomAt(scale * 1.35); }
		else if (e.key === '-' || e.key === '_') { e.preventDefault(); zoomAt(scale / 1.35); }
		else if (e.key === '0') { e.preventDefault(); resetView(); }
		else if (e.key === 'r' || e.key === 'R') { e.preventDefault(); rot = (rot + 90) % 360; applyTransform(); }
	}

	function onResize() {
		if (!document.body.contains(root)) { cleanup(); return; }
		applyTransform();
	}

	function cleanup() {
		document.removeEventListener('keydown', onKeyDown, true);
		window.removeEventListener('resize', onResize);
		if (window.__marlaGvCleanup === cleanup) {
			window.__marlaGvCleanup = null;
		}
	}

	document.addEventListener('keydown', onKeyDown, true);
	window.addEventListener('resize', onResize);
	window.__marlaGvCleanup = cleanup;

	if (slides.length > 0) {
		showSlide(idx);
	}
})();
</script>
