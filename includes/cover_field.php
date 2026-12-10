<?php
/**
 * Champ « photo de couverture » partagé par la création et la modification.
 * Variables attendues :
 *   $coverRequired (bool)        : photo obligatoire (création)
 *   $coverCurrentUrl (string)    : image actuelle à afficher (modification), sinon ''
 *   $coverError (?string)        : message d'erreur à afficher
 */
$coverRequired   = $coverRequired ?? false;
$coverCurrentUrl = $coverCurrentUrl ?? '';
$coverError      = $coverError ?? null;
?>
<div class="form-group cover-field">
    <label for="cover_image">
        Photo de couverture<?= $coverRequired ? ' <span class="required" aria-hidden="true">*</span>' : '' ?>
    </label>

    <?php if ($coverCurrentUrl !== ''): ?>
        <figure class="cover-current">
            <img src="<?= e($coverCurrentUrl) ?>" alt="Photo de couverture actuelle" loading="lazy">
            <figcaption>Photo actuelle. Choisissez une autre image pour la remplacer.</figcaption>
        </figure>
    <?php endif; ?>

    <div class="dropzone" data-dropzone>
        <input id="cover_image" name="cover_image" type="file"
               accept="image/jpeg,image/png,image/webp"
               data-max-bytes="5242880"
               <?= $coverRequired ? 'required' : '' ?>
               aria-describedby="cover_hint"<?= $coverError !== null ? ' aria-invalid="true"' : '' ?>>
        <div class="dropzone-text" id="cover_hint">
            <strong>Glissez une image ici</strong> ou cliquez pour choisir un fichier.
            <span>JPG, PNG ou WEBP, 5 Mo maximum.</span>
        </div>
    </div>

    <figure class="cover-preview" id="coverPreview" hidden>
        <img alt="Aperçu de la photo choisie" id="coverPreviewImg">
        <figcaption>Aperçu : c'est ainsi que l'évènement sera présenté.</figcaption>
    </figure>

    <div class="field-error" id="cover_error" data-client-error <?= $coverError === null ? 'hidden' : '' ?>>
        <?= $coverError !== null ? e($coverError) : '' ?>
    </div>
</div>
