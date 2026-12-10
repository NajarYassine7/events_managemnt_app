/* EventHub — arrière-plan animé.
   Des lignes partent du bord gauche, se rejoignent en un point (le lieu de
   l'évènement), puis repartent vers la droite. Des points lumineux circulent
   en continu le long des lignes. La position dépend de l'heure réelle :
   l'animation reprend au même endroit d'une page à l'autre. */
(function () {
    'use strict';

    var canvas = document.createElement('canvas');
    canvas.className = 'bg-flow';
    canvas.setAttribute('aria-hidden', 'true');
    document.body.insertBefore(canvas, document.body.firstChild);

    var ctx = canvas.getContext('2d');
    if (!ctx) { return; }

    var TEAL = '15, 76, 74';
    var SAFFRON = '232, 163, 61';
    var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var SPEED = reduced ? 0.5 : 1;   // ralenti, jamais arrêté

    var w = 0, h = 0, dpr = 1, lines = [];

    function buildLines() {
        var count = w < 720 ? 7 : 12;
        lines = [];
        for (var i = 0; i < count; i++) {
            var f = count === 1 ? 0.5 : i / (count - 1);   // 0 → 1, de haut en bas
            lines.push({
                yLeft: -0.05 + f * 1.1,          // départ réparti sur tout le bord gauche
                yRight: 0.15 + f * 0.7,          // arrivée plus resserrée à droite
                hubOffset: (f - 0.5) * 0.035,    // les lignes ne se superposent pas au centre
                wave: 0.6 + (i % 3) * 0.35,      // ondulation propre à chaque ligne
                phase: i * 1.7,
                speed: 0.028 + ((i * 37) % 11) / 400,
                dots: [((i * 0.37) % 1), ((i * 0.37 + 0.5) % 1)],
                warm: i % 4 === 1                // une ligne sur quatre en safran
            });
        }
    }

    function resize() {
        dpr = Math.min(window.devicePixelRatio || 1, 2);
        w = window.innerWidth;
        h = window.innerHeight;
        canvas.width = Math.round(w * dpr);
        canvas.height = Math.round(h * dpr);
        canvas.style.width = w + 'px';
        canvas.style.height = h + 'px';
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
        buildLines();
    }

    function hub() {
        // Le point de rencontre se place dans la marge de gauche, hors du texte.
        var margin = (w - 1180) / 2;
        return { x: Math.max(22, Math.min(w * 0.09, margin - 24)), y: h * 0.52 };
    }

    // Les deux tronçons de Bézier d'une ligne, à l'instant t (secondes).
    function segments(line, t) {
        var c = hub();
        var sway = Math.sin(t * 0.25 * SPEED + line.phase) * 18 * line.wave;
        var hy = c.y + line.hubOffset * h;
        var yl = line.yLeft * h + sway;
        var yr = line.yRight * h - sway * 0.7;
        return [
            [{ x: -40, y: yl }, { x: c.x * 0.7, y: yl }, { x: c.x * 0.2, y: hy }, { x: c.x, y: hy }],
            [{ x: c.x, y: hy }, { x: c.x + (w - c.x) * 0.35, y: hy }, { x: c.x + (w - c.x) * 0.55, y: yr }, { x: w + 40, y: yr }]
        ];
    }

    function bez(p, s) {
        var u = 1 - s;
        return {
            x: u * u * u * p[0].x + 3 * u * u * s * p[1].x + 3 * u * s * s * p[2].x + s * s * s * p[3].x,
            y: u * u * u * p[0].y + 3 * u * u * s * p[1].y + 3 * u * s * s * p[2].y + s * s * s * p[3].y
        };
    }

    function frame() {
        var t = Date.now() / 1000;
        var c = hub();
        ctx.clearRect(0, 0, w, h);

        // Halo doux autour du point de rencontre, qui respire lentement.
        var pulse = 0.5 + 0.5 * Math.sin(t * 0.8 * SPEED);
        var r = Math.max(w, h) * (0.12 + pulse * 0.02);
        var g = ctx.createRadialGradient(c.x, c.y, 0, c.x, c.y, r);
        g.addColorStop(0, 'rgba(' + TEAL + ', ' + (0.10 + pulse * 0.05) + ')');
        g.addColorStop(1, 'rgba(' + TEAL + ', 0)');
        ctx.fillStyle = g;
        ctx.fillRect(c.x - r, c.y - r, r * 2, r * 2);

        lines.forEach(function (line) {
            var segs = segments(line, t);
            var rgb = line.warm ? SAFFRON : TEAL;

            // La ligne elle-même.
            ctx.beginPath();
            ctx.moveTo(segs[0][0].x, segs[0][0].y);
            segs.forEach(function (p) { ctx.bezierCurveTo(p[1].x, p[1].y, p[2].x, p[2].y, p[3].x, p[3].y); });
            ctx.strokeStyle = 'rgba(' + rgb + ', ' + (line.warm ? 0.32 : 0.2) + ')';
            ctx.lineWidth = 1.3;
            ctx.stroke();

            // Les points lumineux qui avancent le long de la ligne.
            line.dots.forEach(function (start) {
                var pos = (start + t * line.speed * SPEED) % 1;      // 0 → 1 sur toute la ligne
                var seg = pos < 0.5 ? segs[0] : segs[1];
                var p = bez(seg, pos < 0.5 ? pos * 2 : (pos - 0.5) * 2);
                var glow = ctx.createRadialGradient(p.x, p.y, 0, p.x, p.y, 14);
                glow.addColorStop(0, 'rgba(' + rgb + ', 0.45)');
                glow.addColorStop(1, 'rgba(' + rgb + ', 0)');
                ctx.fillStyle = glow;
                ctx.fillRect(p.x - 14, p.y - 14, 28, 28);
                ctx.beginPath();
                ctx.arc(p.x, p.y, 3, 0, Math.PI * 2);
                ctx.fillStyle = 'rgba(' + rgb + ', 0.9)';
                ctx.fill();
            });
        });

        // Le point de rencontre.
        ctx.beginPath();
        ctx.arc(c.x, c.y, 5 + pulse * 1.5, 0, Math.PI * 2);
        ctx.fillStyle = 'rgba(' + SAFFRON + ', 0.85)';
        ctx.fill();

        window.requestAnimationFrame(frame);
    }

    resize();
    window.addEventListener('resize', resize);
    window.requestAnimationFrame(frame);
})();
