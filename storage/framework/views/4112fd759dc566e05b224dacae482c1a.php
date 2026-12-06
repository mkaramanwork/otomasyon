<?php $__env->startSection('qdms_content'); ?>
<div class="row g-3"><div class="col-lg-5"><div class="card"><div class="card-header">Standart Tanımla</div><div class="card-body"><form method="post" action="<?php echo e(route('qdms.standards.store')); ?>"><?php echo csrf_field(); ?>
<label class="form-label">Standart kodu</label><input name="code" required class="form-control mb-2" placeholder="ISO 9001">
<label class="form-label">Baskı / Yıl</label><input name="edition" required class="form-control mb-2" placeholder="Doğrulanmış baskı yılı">
<label class="form-label">Adı</label><input name="name" required class="form-control mb-2">
<label class="form-label">Yayıncı</label><input name="publisher" class="form-control mb-3" placeholder="ISO / IEC / TSE"><button class="btn btn-primary">Ekle</button></form></div></div></div>
<div class="col-lg-7"><div class="card"><div class="card-header">Tanımlı Standartlar</div><div class="table-responsive"><table class="table mb-0"><thead><tr><th>Kod</th><th>Baskı</th><th>Ad</th></tr></thead><tbody><?php $__empty_1 = true; $__currentLoopData = $standards; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $s): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?><tr><td><?php echo e($s->code); ?></td><td><?php echo e($s->edition); ?></td><td><?php echo e($s->name); ?></td></tr><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?><tr><td colspan="3">Henüz standart yok</td></tr><?php endif; ?></tbody></table></div></div></div></div>
<div class="alert alert-info mt-3">Baskı yılını ve standardın uygulanabilirliğini doğrulayarak girin. Standart maddeleri ayrı aşamada tanımlanacak.</div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('qdms._top', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\laragon\www\application\resources\views/qdms/standards.blade.php ENDPATH**/ ?>