/* Live background: slow soap bubbles drifting upward inside any element with [data-bubbles].
   Gray line art only. Bubbles lean away from the pointer. Pauses off-screen and in hidden tabs,
   and draws a single still frame when the visitor prefers reduced motion. */
(function () {
  var reduce = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;

  document.querySelectorAll('[data-bubbles]').forEach(function (host) {
    var cv = document.createElement('canvas');
    cv.setAttribute('aria-hidden', 'true');
    cv.style.cssText = 'position:absolute;inset:0;width:100%;height:100%;pointer-events:none;z-index:0';
    host.prepend(cv);
    var ctx = cv.getContext('2d');
    var calm = host.hasAttribute('data-calm') ? 0.55 : 1;
    var w = 0, h = 0, dpr = 1, list = [], mouse = { x: -999, y: -999 }, raf = 0, onScreen = true, last = 0;

    function spawn(anywhere) {
      return { r: 6 + Math.random() * 34, x: Math.random() * w, y: anywhere ? Math.random() * h : h + 50,
        vy: 14 + Math.random() * 30, ph: Math.random() * 6.28, sw: 0.4 + Math.random() * 0.9, a: (0.16 + Math.random() * 0.28) * calm, vx: 0 };
    }
    function resize() {
      var b = host.getBoundingClientRect();
      dpr = Math.min(window.devicePixelRatio || 1, 2);
      w = b.width; h = b.height;
      cv.width = Math.round(w * dpr); cv.height = Math.round(h * dpr);
      ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
      var n = Math.max(8, Math.min(38, Math.round(w * h / (24000 / (calm < 1 ? 0.7 : 1)))));
      while (list.length < n) list.push(spawn(true));
      list.length = n;
      if (reduce) draw();
    }
    function draw() {
      ctx.clearRect(0, 0, w, h);
      list.forEach(function (b) {
        ctx.lineWidth = 1.2;
        ctx.fillStyle = 'rgba(0,0,0,0.025)';
        ctx.strokeStyle = 'rgba(0,0,0,' + b.a + ')';
        ctx.beginPath(); ctx.arc(b.x, b.y, b.r, 0, 6.2832); ctx.fill(); ctx.stroke();
        ctx.strokeStyle = 'rgba(0,0,0,' + (b.a * 0.9) + ')';
        ctx.beginPath(); ctx.arc(b.x, b.y, b.r * 0.68, 3.5, 4.4); ctx.stroke(); // small highlight arc
      });
    }
    function tick(t) {
      raf = 0;
      if (!onScreen || document.hidden) { last = 0; return; }
      var dt = last ? Math.min((t - last) / 1000, 0.05) : 0.016; last = t;
      list.forEach(function (b, i) {
        b.y -= b.vy * dt;
        b.ph += b.sw * dt;
        var dx = b.x - mouse.x, dy = b.y - mouse.y, d = Math.sqrt(dx * dx + dy * dy), reach = 90 + b.r;
        if (d < reach && d > 0.1) b.vx += (dx / d) * (1 - d / reach) * 160 * dt;
        b.vx *= 0.96;
        b.x += (Math.sin(b.ph) * 14 + b.vx * 60) * dt;
        if (b.y < -b.r - 10) list[i] = spawn(false);
        if (b.x < -b.r) b.x = w + b.r; else if (b.x > w + b.r) b.x = -b.r;
      });
      draw();
      raf = requestAnimationFrame(tick);
    }
    function start() { if (!reduce && !raf && onScreen && !document.hidden) raf = requestAnimationFrame(tick); }

    host.addEventListener('pointermove', function (e) { var b = host.getBoundingClientRect(); mouse.x = e.clientX - b.left; mouse.y = e.clientY - b.top; });
    host.addEventListener('pointerleave', function () { mouse.x = mouse.y = -999; });
    document.addEventListener('visibilitychange', start);
    if ('ResizeObserver' in window) new ResizeObserver(resize).observe(host); else window.addEventListener('resize', resize);
    if ('IntersectionObserver' in window) new IntersectionObserver(function (en) { onScreen = en[0].isIntersecting; start(); }).observe(host);
    resize(); start();
  });
})();
