// DarkCert: interacciones de la interfaz (sin jQuery; compatible con la CSP, sin código inline)
(function () {
    'use strict';

    // Textos traducidos por el servidor (atributos data-i18n-* de <html>)
    var root = document.documentElement;
    var tr = function (key, fallback) { return root.getAttribute('data-i18n-' + key) || fallback; };

    // Mostrar/ocultar menú lateral (pantallas chicas)
    var sidebar = document.getElementById('sidebar');
    if (sidebar) {
        document.querySelectorAll('.js-sidebar-toggle').forEach(function (btn) {
            btn.addEventListener('click', function () { sidebar.classList.toggle('open'); });
        });
        document.querySelectorAll('.js-sidebar-close').forEach(function (el) {
            el.addEventListener('click', function () { sidebar.classList.remove('open'); });
        });
    }

    // SAN: agregar / quitar nombres
    var list = document.getElementById('san-list');
    var addBtn = document.getElementById('js-add-san');
    var tpl = document.getElementById('san-row-template');
    if (list && addBtn && tpl) {
        addBtn.addEventListener('click', function () {
            if (list.querySelectorAll('.san-row').length >= 100) {
                return;
            }
            var row = tpl.content.firstElementChild.cloneNode(true);
            list.appendChild(row);
            row.querySelector('input').focus();
        });
        list.addEventListener('click', function (ev) {
            var btn = ev.target.closest('.js-remove-san');
            if (btn) {
                btn.closest('.san-row').remove();
            }
        });
    }

    // Formularios que descargan un archivo: evita doble envío mientras se genera
    document.querySelectorAll('.js-download-form').forEach(function (form) {
        form.addEventListener('submit', function () {
            var btn = form.querySelector('button[type="submit"]');
            if (!btn) {
                return;
            }
            btn.disabled = true;
            var original = btn.innerHTML;
            btn.textContent = tr('generating', 'Generando...');
            // La descarga no cambia de página: se reactiva el botón tras unos segundos
            setTimeout(function () {
                btn.disabled = false;
                btn.innerHTML = original;
            }, 4000);
        });
    });

    // Copiar comandos de OpenSSL
    document.querySelectorAll('.js-copy').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var text = btn.getAttribute('data-copy') || '';
            if (!navigator.clipboard) {
                return;
            }
            navigator.clipboard.writeText(text).then(function () {
                var original = btn.innerHTML;
                btn.textContent = tr('copied', '¡Copiado!');
                setTimeout(function () { btn.innerHTML = original; }, 1500);
            });
        });
    });

    // Confirmación antes de acciones sensibles (desactivar, restablecer contraseña)
    document.querySelectorAll('form[data-confirm]').forEach(function (form) {
        form.addEventListener('submit', function (ev) {
            if (!window.confirm(form.getAttribute('data-confirm'))) {
                ev.preventDefault();
            }
        });
    });

    // Evita doble envío en formularios que no descargan archivo
    document.querySelectorAll('form[data-loading]').forEach(function (form) {
        form.addEventListener('submit', function () {
            var b = form.querySelector('button[type=submit]');
            if (b) { b.disabled = true; b.textContent = form.getAttribute('data-loading'); }
        });
    });
})();
