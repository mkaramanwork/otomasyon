<?php $__env->startSection('title','MK QDMS Studio'); ?>
<?php $__env->startSection('content'); ?>
<div class="container-fluid py-3">
 <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
  <h3 class="m-0"><i class="bi bi-diagram-3"></i> MK QDMS Studio</h3>
  <a href="<?php echo e(route('qdms.systems.index')); ?>" class="btn btn-outline-secondary btn-sm">KYS Listesi</a>
 </div>
 <?php if(session('success')): ?><div class="alert alert-success"><?php echo e(session('success')); ?></div><?php endif; ?>
 <?php if($errors->any()): ?><div class="alert alert-danger"><strong>Kontrol edilecek alanlar:</strong><ul class="mb-0"><?php $__currentLoopData = $errors->all(); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $error): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><li><?php echo e($error); ?></li><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></ul></div><?php endif; ?>
 <?php echo $__env->yieldContent('qdms_content'); ?>
</div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.admin', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\laragon\www\application\resources\views/qdms/_top.blade.php ENDPATH**/ ?>