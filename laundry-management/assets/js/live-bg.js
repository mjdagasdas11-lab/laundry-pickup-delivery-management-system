// assets/js/live-bg.js — soap bubbles + wash waves behind every page.
// Bubbles drift up, dodge the cursor, and pop when you click empty space.
(function () {
    'use strict';
    if (document.getElementById('live-bg')) return;

    const canvas = document.createElement('canvas');
    canvas.id = 'live-bg';
    canvas.setAttribute('aria-hidden', 'true');
    document.body.prepend(canvas);
    if (document.querySelector('.dash')) document.body.classList.add('lb-dash');

    const ctx = canvas.getContext('2d');
    const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    let W = 0, H = 0, dpr = 1, bubbles = [], pops = [];
    const mouse = { x: -999, y: -999 };

    // Pre-rendered bubble sprite (cheap to draw many times)
    const sprite = (() => {
        const s = 160, c = document.createElement('canvas');
        c.width = c.height = s;
        const g = c.getContext('2d'), r = s / 2 - 4;
        const body = g.createRadialGradient(s / 2, s / 2, r * .55, s / 2, s / 2, r);
        body.addColorStop(0, 'rgba(150,185,220,0)');
        body.addColorStop(.85, 'rgba(150,185,220,.14)');
        body.addColorStop(1, 'rgba(110,140,175,.30)');
        g.fillStyle = body; g.beginPath(); g.arc(s / 2, s / 2, r, 0, 7); g.fill();
        g.lineWidth = 2; g.strokeStyle = 'rgba(90,110,135,.38)'; g.stroke();
        g.lineCap = 'round'; g.lineWidth = 4;
        g.strokeStyle = 'rgba(90,110,135,.16)';
        g.beginPath(); g.arc(s / 2, s / 2, r * .8, .15 * Math.PI, .5 * Math.PI); g.stroke();
        g.fillStyle = 'rgba(255,255,255,.95)';
        g.beginPath(); g.ellipse(s * .33, s * .29, r * .2, r * .1, -.7, 0, 7); g.fill();
        return c;
    })();

    const rand = (a, b) => a + Math.random() * (b - a);

    function spawn(initial) {
        const r = rand(7, 44);
        return {
            x: rand(0, W), y: initial ? rand(0, H) : H + r + rand(0, 120), r,
            vy: rand(.25, .7) * (0.6 + r / 60),            // bigger bubbles rise a little faster
            vx: 0, amp: rand(.2, .7), freq: rand(.008, .02), ph: rand(0, 6.28),
            a: rand(.45, .95),
        };
    }

    function resize() {
        dpr = Math.min(window.devicePixelRatio || 1, 2);
        W = window.innerWidth; H = window.innerHeight;
        canvas.width = W * dpr; canvas.height = H * dpr;
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
        const target = Math.max(10, Math.min(34, Math.round(W * H / 52000)));
        while (bubbles.length < target) bubbles.push(spawn(true));
        bubbles.length = Math.min(bubbles.length, target);
        if (reduced) draw(0);
    }

    function wave(t, base, amp, len, speed, color) {
        ctx.beginPath(); ctx.moveTo(0, H);
        for (let x = 0; x <= W; x += 12) ctx.lineTo(x, H - base + Math.sin(x / len + t * speed) * amp);
        ctx.lineTo(W, H); ctx.closePath(); ctx.fillStyle = color; ctx.fill();
    }

    function draw(t) {
        ctx.clearRect(0, 0, W, H);
        wave(t, 70, 14, 90, .0007, 'rgba(130,160,195,.07)');
        wave(t, 46, 10, 60, -.0010, 'rgba(90,110,135,.05)');

        for (const b of bubbles) {
            ctx.globalAlpha = b.a * Math.min(1, Math.max(0, b.y / 120)); // fade near the top
            const d = b.r * 2;
            ctx.drawImage(sprite, b.x - b.r, b.y - b.r, d, d);
        }
        for (const p of pops) {
            const k = p.t / 320;
            ctx.globalAlpha = (1 - k) * .6; ctx.lineWidth = 2;
            ctx.strokeStyle = 'rgba(90,110,135,1)';
            ctx.beginPath(); ctx.arc(p.x, p.y, p.r * (1 + k * .6), 0, 7); ctx.stroke();
            for (let i = 0; i < 6; i++) {            // little droplets
                const ang = i * 1.047 + p.r, dist = p.r * (1 + k * 1.4);
                ctx.beginPath(); ctx.arc(p.x + Math.cos(ang) * dist, p.y + Math.sin(ang) * dist, 2 * (1 - k), 0, 7); ctx.stroke();
            }
        }
        ctx.globalAlpha = 1;
    }

    let last = 0;
    function frame(now) {
        const dt = Math.min(50, now - last || 16) / 16.67; last = now;
        for (let i = 0; i < bubbles.length; i++) {
            const b = bubbles[i];
            b.ph += b.freq * dt;
            const dx = b.x - mouse.x, dy = b.y - mouse.y, dist = Math.hypot(dx, dy);
            if (dist < 120 && dist > 0) { const f = (1 - dist / 120) * .9; b.vx += dx / dist * f; b.y += dy / dist * f * .4; }
            b.vx *= Math.pow(.96, dt);
            b.x += (Math.sin(b.ph) * b.amp + b.vx) * dt;
            b.y -= b.vy * dt;
            if (b.y < -b.r || b.x < -b.r * 2 || b.x > W + b.r * 2) bubbles[i] = spawn(false);
        }
        for (let i = pops.length - 1; i >= 0; i--) { pops[i].t += dt * 16.67; if (pops[i].t > 320) pops.splice(i, 1); }
        draw(now);
        requestAnimationFrame(frame);
    }

    window.addEventListener('resize', resize);
    resize();
    if (reduced) return;                              // static frame only

    window.addEventListener('pointermove', e => { mouse.x = e.clientX; mouse.y = e.clientY; }, { passive: true });
    window.addEventListener('pointerleave', () => { mouse.x = mouse.y = -999; });
    window.addEventListener('pointerdown', e => {
        if (e.target.closest('a,button,input,select,textarea,label,table')) return;
        for (let i = 0; i < bubbles.length; i++) {
            const b = bubbles[i];
            if (Math.hypot(b.x - e.clientX, b.y - e.clientY) <= b.r + 6) {
                pops.push({ x: b.x, y: b.y, r: b.r, t: 0 });
                bubbles[i] = spawn(false);
                break;
            }
        }
    });
    requestAnimationFrame(frame);
})();
