<?php $__env->startSection('workspace'); ?>
<?php if($manage): ?>
<div class="card mb-3"><div class="card-body"><h2 class="h6">Belirsizliği nasıl değerlendireceksiniz?</h2><div class="d-flex flex-wrap gap-2"><a class="btn btn-outline-primary" href="<?php echo e(route('vms.profiles.create',['kind'=>'uncertainty','algorithm'=>'uncertainty_budget'])); ?>">Ölçüm kaynaklarını ayrı ayrı hesapla (GUM)</a><a class="btn btn-outline-primary" href="<?php echo e(route('vms.profiles.create',['kind'=>'uncertainty','algorithm'=>'nordtest'])); ?>">Laboratuvar performansını kullan (Nordtest)</a></div><small class="text-secondary">Seçim öneridir; ölçüm modeli ve verilerin uygunluğu teknik olarak değerlendirilmelidir.</small></div></div>
<?php endif; ?>
<div class="card"><div class="card-header d-flex flex-wrap gap-2 align-items-center"><h2 class="h5 mb-0">Ölçüm Belirsizliği Merkezi</h2><a class="btn btn-outline-primary btn-sm ms-auto" href="<?php echo e(route('vms.profiles.index',['kind'=>'uncertainty'])); ?>">Belirsizlik profilleri</a>
<?php if($manage): ?>
<a class="btn btn-primary btn-sm" href="<?php echo e(route('vms.profiles.create',['kind'=>'uncertainty','algorithm'=>'uncertainty_budget'])); ?>">+ Yeni profil</a><a class="btn btn-outline-secondary btn-sm" href="<?php echo e(route('vms.studies.create')); ?>">+ Yeni çalışma</a>
<?php endif; ?>
</div><div class="card-body"><div class="table-responsive"><table class="table table-hover align-middle"><thead><tr><th>Çalışma</th><th>Bileşen</th><th>Durum</th><th></th></tr></thead><tbody>
<?php $__empty_1 = true; $__currentLoopData = $rows; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $row): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
<tr><td><?php echo e($row['study']->title); ?> <small class="text-secondary">VMS-<?php echo e(sprintf('%06d',$row['study']->id)); ?></small></td><td><?php echo e($row['component']['name']??'Tek bileşen'); ?></td><td><?php echo e($row['study']->status==='draft'?'Taslak':$row['study']->status); ?></td><td><a class="btn btn-outline-primary btn-sm" href="<?php echo e(route('vms.experiments.plan',['study'=>$row['study'],'performance'=>$row['key']])); ?>">Belirsizlik çalışmasını aç</a></td></tr>
<?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
<tr><td colspan="4">Ölçüm belirsizliği seçili metot çalışması bulunmuyor.</td></tr>
<?php endif; ?>
</tbody></table></div></div></div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('vms.workspace.shell', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\laragon\www\application\resources\views/vms/uncertainty/index.blade.php ENDPATH**/ ?>