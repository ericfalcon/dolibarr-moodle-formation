/**
 * Pavé de signature manuscrite (doigt, stylet ou souris), sans dépendance
 * externe. Utilisé sur la page publique d'émargement (smartphone du
 * participant) et dans Dolibarr (appareil du formateur).
 *
 * Usage : <div data-gf-signature data-input="nomDuChampCaché">…</div>
 * contenant un <canvas>, un bouton [data-gf-clear] et un <input
 * type="hidden" name="nomDuChampCaché">. Le formulaire parent ne peut
 * être envoyé qu'après un tracé ; l'image (PNG fond blanc) est placée
 * dans le champ caché à l'envoi.
 */
(function () {
    'use strict';

    function setup(container) {
        var canvas = container.querySelector('canvas');
        var input = container.querySelector('input[type=hidden]');
        var clearButton = container.querySelector('[data-gf-clear]');
        var form = container.closest('form');
        var ctx = canvas.getContext('2d');
        var drawing = false;
        var hasInk = false;
        var last = null;

        function resize() {
            // Résolution réelle de l'écran (net sur smartphone), le tracé
            // existant est effacé : on ne redimensionne qu'à vide.
            var ratio = Math.max(window.devicePixelRatio || 1, 1);
            var rect = canvas.getBoundingClientRect();
            canvas.width = Math.round(rect.width * ratio);
            canvas.height = Math.round(rect.height * ratio);
            ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
            clear();
        }

        function clear() {
            ctx.save();
            ctx.setTransform(1, 0, 0, 1, 0, 0);
            ctx.fillStyle = '#ffffff';
            ctx.fillRect(0, 0, canvas.width, canvas.height);
            ctx.restore();
            ctx.lineWidth = 2.5;
            ctx.lineCap = 'round';
            ctx.lineJoin = 'round';
            ctx.strokeStyle = '#1a1a40';
            hasInk = false;
            input.value = '';
            container.classList.remove('gf-signed');
        }

        function point(e) {
            var rect = canvas.getBoundingClientRect();
            return { x: e.clientX - rect.left, y: e.clientY - rect.top };
        }

        canvas.addEventListener('pointerdown', function (e) {
            e.preventDefault();
            canvas.setPointerCapture(e.pointerId);
            drawing = true;
            last = point(e);
            ctx.beginPath();
            ctx.arc(last.x, last.y, ctx.lineWidth / 2, 0, Math.PI * 2);
            ctx.fillStyle = ctx.strokeStyle;
            ctx.fill();
        });
        canvas.addEventListener('pointermove', function (e) {
            if (!drawing) {
                return;
            }
            e.preventDefault();
            var p = point(e);
            ctx.beginPath();
            ctx.moveTo(last.x, last.y);
            ctx.lineTo(p.x, p.y);
            ctx.stroke();
            last = p;
            hasInk = true;
            container.classList.add('gf-signed');
        });
        ['pointerup', 'pointercancel', 'pointerleave'].forEach(function (type) {
            canvas.addEventListener(type, function () {
                drawing = false;
            });
        });

        if (clearButton) {
            clearButton.addEventListener('click', function (e) {
                e.preventDefault();
                clear();
            });
        }

        if (form) {
            form.addEventListener('submit', function (e) {
                if (!hasInk) {
                    e.preventDefault();
                    container.classList.add('gf-signature-missing');
                    canvas.focus();
                    return;
                }
                input.value = canvas.toDataURL('image/png');
            });
        }

        resize();
    }

    function init() {
        var containers = document.querySelectorAll('[data-gf-signature]');
        for (var i = 0; i < containers.length; i++) {
            setup(containers[i]);
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
