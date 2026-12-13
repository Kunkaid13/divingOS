<?php
use DivingOS\Core\Http\View;

$fmt = static fn ($value) => $value === null || $value === '' ? '—' : e((string) $value);
?>
<div class="stack">
  <div class="row" style="justify-content:space-between;align-items:center;">
    <h1 class="mt-0"><?= e($item['name']) ?></h1>
    <div class="row">
      <span class="badge badge-<?= e($expiryStatus['badge']) ?>"><?= e($expiryStatus['label']) ?></span>
      <a href="<?= e(app_url('certifications/' . $item['id'] . '/edit')) ?>" class="btn btn-secondary">Edit</a>
      <form method="post" action="<?= e(app_url('certifications/' . $item['id'] . '/delete')) ?>" onsubmit="return confirm('Delete this certification?');" style="margin:0;">
        <?= csrf_field() ?>
        <button type="submit" class="btn btn-secondary" style="color:var(--color-danger);">Delete</button>
      </form>
    </div>
  </div>

  <div class="card">
    <h2 class="mt-0">Details</h2>
    <div class="table-scroll">
      <table>
      <tr><th>Agency</th><td><?= $fmt($item['agency']) ?></td><th>Certification number</th><td><?= $fmt($item['certification_number']) ?></td></tr>
      <tr><th>Instructor</th><td><?= $fmt($item['instructor_name']) ?></td><th>Builds on</th><td><?= $previous !== null ? '<a href="' . e(app_url('certifications/' . $previous['id'])) . '">' . e($previous['name']) . '</a>' : '—' ?></td></tr>
      <tr><th>Issue date</th><td><?= $fmt($item['issue_date']) ?></td><th>Expiry date</th><td><?= $fmt($item['expiry_date']) ?></td></tr>
    </table>
      </div>
    <?php if (!empty($item['prerequisites'])): ?>
      <h3>Prerequisites</h3>
      <p style="white-space:pre-wrap;"><?= e($item['prerequisites']) ?></p>
    <?php endif; ?>
    <?php if (!empty($item['skills'])): ?>
      <h3>Skills covered</h3>
      <p style="white-space:pre-wrap;"><?= e($item['skills']) ?></p>
    <?php endif; ?>
    <?php if (!empty($item['notes'])): ?>
      <h3>Notes</h3>
      <p style="white-space:pre-wrap;"><?= e($item['notes']) ?></p>
    <?php endif; ?>
  </div>

  <div class="card">
    <h2 class="mt-0">Certificate document / image</h2>
    <?php $redirectTo = 'certifications/' . $item['id']; ?>
    <?= View::render('media/_upload_form', ['redirectTo' => $redirectTo, 'entityType' => 'certification', 'entityId' => $item['id']], null) ?>
    <?= View::render('media/_grid', ['items' => $media, 'redirectTo' => $redirectTo], null) ?>
  </div>

  <a href="<?= e(app_url('certifications')) ?>" class="btn btn-secondary">&larr; Back to Certifications</a>
</div>
