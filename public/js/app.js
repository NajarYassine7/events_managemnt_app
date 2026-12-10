/* EventHub — interactions légères. Tout reste utilisable sans JavaScript :
   le serveur valide de nouveau chaque envoi. */
(function () {
    'use strict';

    var ACCEPTED = ['image/jpeg', 'image/png', 'image/webp'];

    /* ---------- Zone de dépôt : aperçu et contrôles immédiats ---------- */
    document.querySelectorAll('[data-dropzone]').forEach(function (zone) {
        var input = zone.querySelector('input[type="file"]');
        if (!input) { return; }
        var form = zone.closest('form');
        var preview = form ? form.querySelector('#coverPreview') : null;
        var previewImg = form ? form.querySelector('#coverPreviewImg') : null;
        var errorBox = form ? form.querySelector('#cover_error') : null;
        var maxBytes = parseInt(input.getAttribute('data-max-bytes') || '5242880', 10);
        var objectUrl = null;

        function showError(message) {
            if (!errorBox) { return; }
            errorBox.textContent = message || '';
            errorBox.hidden = !message;
            input.setAttribute('aria-invalid', message ? 'true' : 'false');
        }

        function check(file) {
            if (ACCEPTED.indexOf(file.type) === -1) {
                return 'Format non accepté : JPG, PNG ou WEBP uniquement.';
            }
            if (file.size > maxBytes) {
                return 'La photo doit faire moins de 5 Mo.';
            }
            return '';
        }

        function update() {
            var file = input.files && input.files[0];
            if (objectUrl) { URL.revokeObjectURL(objectUrl); objectUrl = null; }
            if (!file) {
                if (preview) { preview.hidden = true; }
                showError('');
                return;
            }
            var problem = check(file);
            showError(problem);
            if (problem) {
                input.value = '';
                if (preview) { preview.hidden = true; }
                return;
            }
            if (preview && previewImg) {
                objectUrl = URL.createObjectURL(file);
                previewImg.src = objectUrl;
                preview.hidden = false;
            }
        }

        input.addEventListener('change', update);

        // Glisser-déposer
        ['dragenter', 'dragover'].forEach(function (type) {
            zone.addEventListener(type, function (ev) {
                ev.preventDefault();
                zone.classList.add('is-dragover');
            });
        });
        ['dragleave', 'dragend'].forEach(function (type) {
            zone.addEventListener(type, function () { zone.classList.remove('is-dragover'); });
        });
        zone.addEventListener('drop', function (ev) {
            ev.preventDefault();
            zone.classList.remove('is-dragover');
            if (ev.dataTransfer && ev.dataTransfer.files.length) {
                try {
                    input.files = ev.dataTransfer.files;
                    update();
                } catch (e) { /* navigateur sans affectation directe : le sélecteur reste disponible */ }
            }
        });
    });

    /* ---------- Envoi : bouton en attente, pas de double envoi ---------- */
    document.querySelectorAll('form[data-submit-loading]').forEach(function (form) {
        form.addEventListener('submit', function (ev) {
            var fileInput = form.querySelector('input[type="file"][required]');
            if (fileInput && (!fileInput.files || !fileInput.files.length)) {
                ev.preventDefault();
                var errorBox = form.querySelector('#cover_error');
                if (errorBox) {
                    errorBox.textContent = 'Veuillez choisir une photo de couverture.';
                    errorBox.hidden = false;
                    fileInput.setAttribute('aria-invalid', 'true');
                    fileInput.closest('[data-dropzone]').scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
                return;
            }
            var submit = form.querySelector('button[type="submit"]');
            if (submit) { submit.classList.add('is-loading'); }
        });
    });

    // Retour arrière : on rétablit le bouton
    window.addEventListener('pageshow', function () {
        document.querySelectorAll('.is-loading').forEach(function (el) { el.classList.remove('is-loading'); });
    });
})();
