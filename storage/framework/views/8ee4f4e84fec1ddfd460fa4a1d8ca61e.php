<?php $__env->startSection('qdms_content'); ?>
<?php ($edit=$system->exists); ?>
<h5><?php echo e($edit?'KYS Düzenle':'Yeni KYS Oluştur'); ?></h5>
<form method="post" enctype="multipart/form-data" action="<?php echo e($edit?route('qdms.systems.update',$system):route('qdms.systems.store')); ?>" class="card"><div class="card-body">
 <?php echo csrf_field(); ?> <?php if($edit): ?><?php echo method_field('PUT'); ?><?php endif; ?>
 <div class="row g-3">
  <div class="col-md-4"><label class="form-label">KYS Kodu</label><input required maxlength="40" name="code" class="form-control" value="<?php echo e(old('code',$system->code)); ?>" placeholder="KYS-001"></div>
  <div class="col-md-8"><label class="form-label">KYS Adı</label><input required name="name" class="form-control" value="<?php echo e(old('name',$system->name)); ?>"></div>
  <div class="col-12"><label class="form-label">Kapsam</label><textarea name="scope" class="form-control" rows="4"><?php echo e(old('scope',$system->scope)); ?></textarea></div>
  <div class="col-md-6"><label class="form-label">Logo (PNG / JPG / WEBP; max. 2 MB)</label><input name="logo" type="file" accept=".png,.jpg,.jpeg,.webp" class="form-control"></div>
  <div class="col-12"><label class="form-label">Uygulanacak standartlar</label><div class="d-flex gap-3 flex-wrap"><?php $__empty_1 = true; $__currentLoopData = $standards; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $std): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?><label class="form-check"><input type="checkbox" class="form-check-input" name="standard_ids[]" value="<?php echo e($std->id); ?>" <?php if(in_array($std->id,old('standard_ids',$selected))): echo 'checked'; endif; ?>><span class="form-check-label"><?php echo e($std->code); ?>:<?php echo e($std->edition); ?></span></label><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?><p class="text-muted">Standart eklemek için önce Standartlar ekranını açın.</p><?php endif; ?></div></div>
 </div></div><div class="card-footer"><button class="btn btn-primary">Kaydet</button></div></form>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('qdms._top', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\laragon\www\application\resources\views/qdms/systems/form.blade.php ENDPATH**/ ?>