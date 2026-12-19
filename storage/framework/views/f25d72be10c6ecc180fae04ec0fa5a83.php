<?php $__env->startSection('title','MKWeP Menü Yönetimi'); ?>
<?php $__env->startSection('content'); ?>
<div class="container-fluid pb-4">
<h4>MKWeP Menü Yönetimi</h4>
<p class="text-muted">Mevcut menü sıralaması korunur. Yeni bağlantı, üst grup veya başlık ekleyebilirsiniz.</p>
<?php if(session('success')): ?><div class="alert alert-success"><?php echo e(session('success')); ?></div><?php endif; ?>
<?php if($errors->any()): ?><div class="alert alert-danger"><ul class="mb-0"><?php $__currentLoopData = $errors->all(); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $error): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><li><?php echo e($error); ?></li><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></ul></div><?php endif; ?>
<div class="card mb-4"><div class="card-header fw-semibold">+ Yeni Menü Ekle</div><div class="card-body">
<form method="POST" action="<?php echo e(route('mkwep.menus.store')); ?>" class="row g-2 align-items-end"><?php echo csrf_field(); ?>
<div class="col-md-3"><label class="form-label">Menü adı</label><input name="label" class="form-control" required placeholder="Yeni menü" value="<?php echo e(old('label')); ?>"></div>
<div class="col-md-2"><label class="form-label">Tür</label><select name="item_type" class="form-select"><option value="link">Bağlantı</option><option value="parent">Açılır grup</option><option value="header">Başlık</option></select></div>
<div class="col-md-3"><label class="form-label">Üst Grup</label><select name="parent_key" class="form-select"><option value="">Ana menü / bağımsız</option><?php $__currentLoopData = $parents; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $p): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><option value="<?php echo e($p->item_key); ?>"><?php echo e($p->label); ?></option><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></select></div>
<div class="col-md-4"><label class="form-label">Açılacak Sayfa</label><select name="route_name" class="form-select"><option value="">Sayfa seçiniz</option><?php $__currentLoopData = $routes; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $r): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><option value="<?php echo e($r); ?>" <?php if(old('route_name') === $r): echo 'selected'; endif; ?>><?php echo e($r); ?></option><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></select><small class="text-muted">Bağlantı ve sabit parametreler otomatik oluşturulur.</small></div>
<div class="col-md-3"><label class="form-label">İkon (Bootstrap Icons)</label><div class="input-group"><span class="input-group-text"><i class="bi bi-circle mkwep-icon-preview"></i></span><input name="icon" class="form-control mkwep-icon-input" value="bi-circle" placeholder="bi-file-text"></div></div>
<div class="col-md-2"><label class="form-label">Sıra</label><input type="number" name="sort_order" class="form-control" min="0" value="<?php echo e(($menus->max('sort_order') ?? 0)+10); ?>" required></div>
<div class="col-md-2"><div class="form-check mb-2"><input type="checkbox" name="is_active" value="1" checked class="form-check-input" id="new-menu-active"><label class="form-check-label" for="new-menu-active">Aktif</label></div></div>
<div class="col-md-1"><button class="btn btn-success">Ekle</button></div>
</form></div></div>

<div class="table-responsive"><table class="table table-striped table-bordered align-middle table-sm">
<thead><tr><th>Menü</th><th>Tip</th><th>Üst Grup</th><th>Açılacak Sayfa</th><th>İkon</th><th>Sıra</th><th>Aktif</th><th>İşlem</th></tr></thead>
<tbody><?php $__currentLoopData = $menus; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $m): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
<tr>
<td colspan="8" class="p-0">
<form id="mkwep-edit-<?php echo e($m->id); ?>" method="POST" action="<?php echo e(route('mkwep.menus.update',$m->id)); ?>"><?php echo csrf_field(); ?> <?php echo method_field('PUT'); ?></form>
<div class="d-flex flex-wrap align-items-center gap-2 p-2">
<input form="mkwep-edit-<?php echo e($m->id); ?>" name="label" class="form-control form-control-sm" style="width:185px" value="<?php echo e($m->label); ?>" required aria-label="Menü adı">
<select form="mkwep-edit-<?php echo e($m->id); ?>" name="item_type" class="form-select form-select-sm" style="width:105px"><option value="link" <?php if($m->item_type==='link'): echo 'selected'; endif; ?>>link</option><option value="parent" <?php if($m->item_type==='parent'): echo 'selected'; endif; ?>>parent</option><option value="header" <?php if($m->item_type==='header'): echo 'selected'; endif; ?>>header</option></select>
<select form="mkwep-edit-<?php echo e($m->id); ?>" name="parent_key" class="form-select form-select-sm" style="width:170px"><option value="">Ana menü</option><?php $__currentLoopData = $parents; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $p): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><option value="<?php echo e($p->item_key); ?>" <?php if($m->parent_key===$p->item_key): echo 'selected'; endif; ?> <?php if($m->item_key===$p->item_key): echo 'disabled'; endif; ?>><?php echo e($p->label); ?></option><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></select>
<div style="width:230px"><select form="mkwep-edit-<?php echo e($m->id); ?>" name="route_name" class="form-select form-select-sm"><option value="">Sayfa seçiniz</option><?php if($m->route_name && !in_array($m->route_name, $routes, true)): ?><option value="<?php echo e($m->route_name); ?>" selected disabled><?php echo e($m->route_name); ?> (genel menüye uygun değil)</option><?php endif; ?> <?php $__currentLoopData = $routes; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $r): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><option value="<?php echo e($r); ?>" <?php if($m->route_name === $r): echo 'selected'; endif; ?>><?php echo e($r); ?></option><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></select></div>
<div class="input-group input-group-sm" style="width:170px"><span class="input-group-text"><i class="bi <?php echo e($m->icon); ?> mkwep-icon-preview"></i></span><input form="mkwep-edit-<?php echo e($m->id); ?>" name="icon" value="<?php echo e($m->icon); ?>" class="form-control mkwep-icon-input"></div>
<input form="mkwep-edit-<?php echo e($m->id); ?>" type="number" name="sort_order" min="0" value="<?php echo e($m->sort_order); ?>" class="form-control form-control-sm" style="width:75px" required>
<input form="mkwep-edit-<?php echo e($m->id); ?>" type="checkbox" name="is_active" value="1" <?php if($m->is_active): echo 'checked'; endif; ?> title="Aktif">
<button form="mkwep-edit-<?php echo e($m->id); ?>" class="btn btn-sm btn-primary">Kaydet</button>
<form method="POST" action="<?php echo e(route('mkwep.menus.move',$m->id)); ?>" class="d-inline"><?php echo csrf_field(); ?> <input type="hidden" name="direction" value="up"><button class="btn btn-sm btn-outline-secondary" title="Yukarı">↑</button></form>
<form method="POST" action="<?php echo e(route('mkwep.menus.move',$m->id)); ?>" class="d-inline"><?php echo csrf_field(); ?> <input type="hidden" name="direction" value="down"><button class="btn btn-sm btn-outline-secondary" title="Aşağı">↓</button></form>
<form method="POST" action="<?php echo e(route('mkwep.menus.destroy',$m->id)); ?>" class="d-inline" onsubmit="return confirm('Bu menü silinsin mi?');"><?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?><button class="btn btn-sm btn-outline-danger">Sil</button></form>
</div></td></tr>
<?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></tbody></table></div>
</div>
<script>
document.addEventListener('input',function(e){if(!e.target.classList.contains('mkwep-icon-input'))return;const group=e.target.closest('.input-group');const icon=group&&group.querySelector('.mkwep-icon-preview');if(icon)icon.className='bi '+(e.target.value||'bi-circle')+' mkwep-icon-preview';});
</script>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.admin', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\laragon\www\application\resources\views/users/menus.blade.php ENDPATH**/ ?>