// DarkCert · pantalla de acceso: radar animado, terminal, mostrar contraseña y Bloq Mayús.
// Archivo externo (sin código inline) para cumplir la Content-Security-Policy.
(function () {
    'use strict';

    // Radar en canvas (solo decoración)
    var cv = document.getElementById('dcRadar');
    if (cv && cv.getContext) {
        var ctx = cv.getContext('2d');
        var w = 0, h = 0, ang = 0, dpr = window.devicePixelRatio || 1;
        var still = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        var pts = [];
        for (var i = 0; i < 46; i++) {
            pts.push({ a: Math.random() * Math.PI * 2, r: 0.15 + Math.random() * 0.8, v: 0 });
        }
        var size = function () {
            var r = cv.getBoundingClientRect();
            w = cv.width = Math.max(1, r.width * dpr);
            h = cv.height = Math.max(1, r.height * dpr);
        };
        size();
        window.addEventListener('resize', size);
        var draw = function () {
            var cx = w * 0.72, cy = h * 0.36, R = Math.min(w, h) * 0.55;
            ctx.clearRect(0, 0, w, h);
            ctx.strokeStyle = 'rgba(255,36,64,.22)';
            ctx.lineWidth = dpr;
            for (var k = 1; k <= 4; k++) {
                ctx.beginPath(); ctx.arc(cx, cy, R * k / 4, 0, Math.PI * 2); ctx.stroke();
            }
            ctx.beginPath();
            ctx.moveTo(cx - R, cy); ctx.lineTo(cx + R, cy);
            ctx.moveTo(cx, cy - R); ctx.lineTo(cx, cy + R);
            ctx.stroke();
            if (ctx.createConicGradient) {
                var g = ctx.createConicGradient(ang - 0.6, cx, cy);
                g.addColorStop(0, 'rgba(255,36,64,0)');
                g.addColorStop(0.09, 'rgba(255,36,64,.4)');
                g.addColorStop(0.1, 'rgba(255,36,64,0)');
                ctx.fillStyle = g;
                ctx.beginPath(); ctx.arc(cx, cy, R, 0, Math.PI * 2); ctx.fill();
            }
            pts.forEach(function (p) {
                var d = ((ang - p.a) % (Math.PI * 2) + Math.PI * 2) % (Math.PI * 2);
                if (d < 0.05) { p.v = 1; }
                p.v *= 0.985;
                var x = cx + Math.cos(p.a) * p.r * R, y = cy + Math.sin(p.a) * p.r * R;
                ctx.shadowColor = '#ff2440';
                ctx.shadowBlur = p.v * 14 * dpr;
                ctx.fillStyle = 'rgba(255,84,104,' + (0.18 + p.v * 0.82) + ')';
                ctx.beginPath(); ctx.arc(x, y, (1.6 + p.v * 2.2) * dpr, 0, Math.PI * 2); ctx.fill();
                ctx.shadowBlur = 0;
            });
            ang += 0.012;
            if (!still) { window.requestAnimationFrame(draw); }
        };
        draw();
    }

    // Terminal que escribe sola
    var t = document.getElementById('dcTyping');
    if (t) {
        var lines = [
            'openssl req -new -newkey rsa:4096 -keyout app.key -out app.csr',
            'openssl genpkey -algorithm ML-DSA-65 -out pq.key',
            'keytool -genkeypair -alias app -keystore app.jks',
            'keytool -importcert -trustcacerts -file root.cer -cacerts',
            'openssl s_client -connect pq.ejemplo.com:443 -groups X25519MLKEM768'
        ];
        var li = 0, ci = 0, del = false;
        var tick = function () {
            var s = lines[li];
            if (!del) {
                t.textContent = s.slice(0, ++ci);
                if (ci >= s.length) { del = true; return setTimeout(tick, 1600); }
            } else {
                t.textContent = s.slice(0, --ci);
                if (ci <= 0) { del = false; li = (li + 1) % lines.length; }
            }
            setTimeout(tick, del ? 18 : 42);
        };
        tick();
    }

    // Mostrar / ocultar contraseña
    document.querySelectorAll('[data-show]').forEach(function (b) {
        b.addEventListener('click', function () {
            var input = document.getElementById(b.getAttribute('data-show'));
            if (!input) { return; }
            input.type = input.type === 'password' ? 'text' : 'password';
            b.classList.toggle('on', input.type === 'text');
            input.focus();
        });
    });

    // Aviso de Bloq Mayús
    var caps = document.querySelector('.dc-caps');
    document.querySelectorAll('input[type=password]').forEach(function (i) {
        i.addEventListener('keyup', function (e) {
            if (caps && e.getModifierState) { caps.hidden = !e.getModifierState('CapsLock'); }
        });
    });

    // Evita doble envío
    document.querySelectorAll('form[data-loading]').forEach(function (f) {
        f.addEventListener('submit', function () {
            var b = f.querySelector('button[type=submit]');
            if (b) { b.disabled = true; b.textContent = f.getAttribute('data-loading'); }
        });
    });
})();
