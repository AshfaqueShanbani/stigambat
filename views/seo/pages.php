<?= App\Core\View::render('seo/_nav', ['tabs' => $tabs, 'tab' => $tab]) ?>
<?php $metaForm = function (string $k, string $label, array $m, string $url, string $defTitle, string $defDesc) { $id = preg_replace('/\W/', '', $k); ?>
 <form method="post" class="row g-2"><?= csrf() ?><input type="hidden" name="do" value="meta"><input type="hidden" name="k" value="<?= e($k) ?>">
  <div class="col-12"><div class="g-prev" id="p<?= $id ?>"><div class="g-url"><?= e(preg_replace('#^https?://#', '', $url)) ?></div><div class="g-title t"></div><div class="g-desc d"></div></div></div>
  <div class="col-12"><label class="form-label small mb-1">Google title</label><input name="title" maxlength="80" class="form-control form-control-sm" value="<?= e($m['title'] ?? '') ?>" placeholder="<?= e($defTitle) ?>" data-count="60" data-prev="#p<?= $id ?> .t"><span class="cnt small"></span></div>
  <div class="col-12"><label class="form-label small mb-1">Google description</label><textarea name="description" rows="2" maxlength="200" class="form-control form-control-sm" placeholder="<?= e($defDesc) ?>" data-count="160" data-prev="#p<?= $id ?> .d"><?= e($m['description'] ?? '') ?></textarea><span class="cnt small"></span></div>
  <div class="col-md-8"><input name="keywords" class="form-control form-control-sm" value="<?= e($m['keywords'] ?? '') ?>" placeholder="Keywords (optional)"></div>
  <div class="col-md-4 d-flex gap-2 align-items-center"><label class="small text-nowrap"><input type="checkbox" name="noindex" value="1" <?= !empty($m['noindex']) ? 'checked' : '' ?>> Hide from Google</label><button class="btn btn-sm btn-navy ms-auto">Save</button></div>
 </form>
<?php }; ?>
<?php if ($edit !== null): $p = $edit; ?>
<div class="card mb-3 border-teal"><div class="card-header"><i class="bi bi-file-earmark-richtext"></i> <?= $p ? 'Edit page: ' . e($p['title']) : 'New page' ?><?php if ($p): ?><a class="small ms-2" target="_blank" href="<?= e(App\Models\Page::url($p)) ?>"><?= e(App\Models\Page::url($p)) ?> <i class="bi bi-box-arrow-up-right"></i></a><?php endif; ?><a class="ms-auto btn-close" href="?tab=pages"></a></div><div class="card-body">
<form method="post" enctype="multipart/form-data" class="row g-3"><?= csrf() ?><input type="hidden" name="do" value="page_save"><input type="hidden" name="id" value="<?= (int)($p['id'] ?? 0) ?>">
 <div class="col-md-8"><label class="form-label">Page title</label><input name="title" required maxlength="150" class="form-control" value="<?= e($p['title'] ?? '') ?>" placeholder="e.g. Fee Structure"></div>
 <div class="col-md-4"><label class="form-label">Link (leave empty = from title)</label><div class="input-group"><span class="input-group-text small">/page/</span><input name="slug" class="form-control" value="<?= e($p['slug'] ?? '') ?>" pattern="[a-z0-9-]*" placeholder="fee-structure"></div></div>
 <div class="col-lg-8"><label class="form-label d-flex">Page text <a class="ms-auto small" data-bs-toggle="collapse" href="#fmtHelp">Formatting help</a></label>
  <div class="collapse" id="fmtHelp"><div class="alert alert-light border small py-2 mb-2"><code>## Heading</code> · <code>### Small heading</code> · <code>- list item</code> · <code>1. numbered</code> · <code>**bold**</code> · <code>*italic*</code> · <code>[link text](https://...)</code> · <code>![photo](https://...)</code> · empty line = new paragraph</div></div>
  <textarea name="content" rows="16" class="form-control" style="font-family:Consolas,monospace;font-size:13px"><?= e($p['content'] ?? '') ?></textarea></div>
 <div class="col-lg-4"><div class="card bg-light border-0"><div class="card-body row g-2">
  <div class="col-12 fw-semibold"><i class="bi bi-google"></i> Google (optional)</div>
  <div class="col-12"><input name="meta_title" maxlength="80" class="form-control form-control-sm" value="<?= e($p['meta_title'] ?? '') ?>" placeholder="Google title (default: page title)" data-count="60"><span class="cnt small"></span></div>
  <div class="col-12"><textarea name="meta_description" rows="3" maxlength="200" class="form-control form-control-sm" placeholder="Google description (default: start of the text)" data-count="160"><?= e($p['meta_description'] ?? '') ?></textarea><span class="cnt small"></span></div>
  <div class="col-12"><input name="keywords" class="form-control form-control-sm" value="<?= e($p['keywords'] ?? '') ?>" placeholder="Keywords"></div>
  <div class="col-12"><label class="form-label small mb-1">Picture (top of page + when shared)</label><?php if (!empty($p['image'])): ?><img src="<?= e(img($p['image'])) ?>" class="img-fluid rounded mb-1" style="max-height:90px"><?php endif; ?><input type="file" name="image" accept="image/*" class="form-control form-control-sm"></div>
  <div class="col-12 fw-semibold mt-2">Show</div>
  <div class="col-12"><label class="d-block"><input type="checkbox" name="published" value="1" <?= !$p || !empty($p['published']) ? 'checked' : '' ?>> Published (visible)</label><label class="d-block"><input type="checkbox" name="in_menu" value="1" <?= !empty($p['in_menu']) ? 'checked' : '' ?>> In top menu</label><label class="d-block"><input type="checkbox" name="in_footer" value="1" <?= !$p || !empty($p['in_footer']) ? 'checked' : '' ?>> In footer links</label></div>
  <div class="col-6"><label class="form-label small mb-1">Order</label><input type="number" name="sort_order" class="form-control form-control-sm" value="<?= (int)($p['sort_order'] ?? 0) ?>"></div>
 </div></div></div>
 <div class="col-12 d-flex gap-2"><button class="btn btn-navy"><i class="bi bi-check2"></i> Save page</button><a class="btn btn-light" href="?tab=pages">Cancel</a></div>
</form></div></div>
<?php endif; ?>
<div class="row g-3">
 <div class="col-lg-7"><div class="card"><div class="card-header"><i class="bi bi-files"></i> Your pages <a class="btn btn-sm btn-teal ms-auto" href="?tab=pages&new=1"><i class="bi bi-plus-lg"></i> New page</a></div>
 <div class="table-responsive"><table class="table align-middle mb-0 rpt"><thead><tr><th>Page</th><th>Shown</th><th>Google text</th><th></th></tr></thead><tbody>
 <?php foreach ($pages as $p): ?><tr><td data-label="Page"><b><?= e($p['title']) ?></b><br><a class="small" target="_blank" href="<?= e(App\Models\Page::url($p)) ?>">/page/<?= e($p['slug']) ?></a></td>
  <td data-label="Shown"><?= $p['published'] ? '<span class="badge bg-success">Published</span>' : '<span class="badge bg-secondary">Draft</span>' ?> <?= $p['in_menu'] ? '<span class="badge bg-light text-dark border">menu</span>' : '' ?> <?= $p['in_footer'] ? '<span class="badge bg-light text-dark border">footer</span>' : '' ?></td>
  <td data-label="Google"><?= $p['meta_description'] ? '<i class="bi bi-check-circle-fill text-success"></i>' : '<span class="small text-muted">auto</span>' ?></td>
  <td class="text-nowrap"><a class="btn btn-sm btn-outline-primary" href="?tab=pages&id=<?= (int)$p['id'] ?>"><i class="bi bi-pencil"></i> Edit</a>
  <form method="post" class="d-inline" data-confirm="Delete page <?= e($p['title']) ?>?"><?= csrf() ?><input type="hidden" name="do" value="page_del"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button></form></td></tr><?php endforeach; ?>
 <?php if (!$pages): ?><tr><td colspan="4" class="p-4 text-center text-muted">No pages yet.<form method="post" class="mt-2"><?= csrf() ?><input type="hidden" name="do" value="page_starter"><button class="btn btn-sm btn-outline-success"><i class="bi bi-magic"></i> Create ready-made drafts (Admission Procedure, Fee Structure, FAQ)</button></form></td></tr><?php endif; ?>
 </tbody></table></div></div></div>
 <div class="col-lg-5"><div class="card"><div class="card-header"><i class="bi bi-window"></i> Built-in pages — Google title &amp; description</div><div class="accordion accordion-flush" id="bp">
 <?php $urls = ['home' => site_url(), 'history' => site_url() . 'history', 'apply' => site_url() . 'apply.php'];
 $defT = ['home' => S('site_name') . (S('tagline') ? ' — ' . S('tagline') : ''), 'history' => 'Our History — ' . S('site_name'), 'apply' => 'Apply Online — ' . S('site_name')];
 foreach (App\Models\Page::BUILTIN as $k => $l): ?><div class="accordion-item"><h2 class="accordion-header"><button class="accordion-button collapsed py-2" type="button" data-bs-toggle="collapse" data-bs-target="#b<?= e($k) ?>"><?= e($l) ?><?= !empty($meta[$k]['description']) ? ' <i class="bi bi-check-circle-fill text-success ms-2"></i>' : '' ?></button></h2>
  <div id="b<?= e($k) ?>" class="accordion-collapse collapse" data-bs-parent="#bp"><div class="accordion-body"><?php $metaForm($k, $l, $meta[$k], $urls[$k], $defT[$k], S('seo_description') ?: S('tagline')); ?></div></div></div><?php endforeach; ?>
 </div></div></div>
</div>
