<?php
/**
 * Shared upload widget. Expects: $redirectTo (path to return to after
 * upload), optional $entityType/$entityId to attach uploads to a dive or
 * dive site (see DivingOS\Controllers\Web\DiveController's site-resolution
 * for the same "controller resolves attachment, service stays unaware"
 * pattern).
 */
$entityType ??= null;
$entityId ??= null;
?>
<?php if (!empty($_GET['media_errors'])): ?>
  <div class="alert alert-error"><?= e($_GET['media_errors']) ?></div>
<?php endif; ?>
<form method="post" action="<?= e(app_url('media')) ?>" enctype="multipart/form-data" style="margin-bottom:var(--space-3);">
  <?= csrf_field() ?>
  <input type="hidden" name="redirect_to" value="<?= e($redirectTo) ?>">
  <?php if ($entityType): ?><input type="hidden" name="entity_type" value="<?= e($entityType) ?>"><?php endif; ?>
  <?php if ($entityId): ?><input type="hidden" name="entity_id" value="<?= (int) $entityId ?>"><?php endif; ?>
  <div class="row" style="align-items:center;">
    <input type="file" name="files[]" multiple accept="image/jpeg,image/png,image/gif,image/webp,video/mp4,video/quicktime,video/webm,application/pdf">
    <button type="submit" class="btn btn-primary btn-sm">Upload</button>
  </div>
  <div class="help-text">Photos, videos, or PDFs. Up to 25MB each.</div>
</form>
