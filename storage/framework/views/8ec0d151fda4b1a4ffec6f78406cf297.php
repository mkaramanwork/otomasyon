<?php $__env->startSection('qdms_content'); ?>
<div class="d-flex justify-content-end mb-2"><a class="btn btn-outline-primary btn-sm" href="<?php echo e(route('qdms.workflow.settings',$system)); ?>">Onay Akışı / Yetkililer</a></div>
<div class="card"><div class="card-body"><div class="d-flex gap-3 align-items-start flex-wrap">
 <?php if($logo): ?><img src="<?php echo e(route('qdms.systems.logo',$system)); ?>" alt="KYS Logo" style="max-width:160px;max-height:95px;object-fit:contain"><?php endif; ?>
 <div class="flex-grow-1"><h4><?php echo e($system->name); ?> <small class="text-muted">(<?php echo e($system->code); ?>)</small></h4><p><?php echo e($system->scope); ?></p><div><?php $__empty_1 = true; $__currentLoopData = $system->standards; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $standard): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?><span class="badge bg-primary me-1"><?php echo e($standard->code); ?> <?php echo e($standard->edition); ?></span><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?><span class="text-muted">Standart atanmamış</span><?php endif; ?></div></div>
 <a class="btn btn-outline-secondary" href="<?php echo e(route('qdms.systems.edit',$system)); ?>">KYS Ayarları</a>
 </div></div></div>
<div class="row g-3 mt-1">
 <?php $__currentLoopData = [['types.index','Doküman Türleri','Prosedür, talimat, form, plan'],['templates.index','Şablonlar','Kayıtlı taslak şablonlar'],['documents.index','Dokümanlar','Doküman kayıtları'],['registers.index','Canlı Liste ve Planlar','Operasyonel kayıtlar ve kontrollü sürümler'],['dynamic_lists.create','Veritabanı / JOIN Eşleştirici','İlişkili tablolar ve canlı liste kaynağı'],['control.index','Doküman Kontrol Merkezi','Dağıtım, gözden geçirme, dış kaynaklar, saklama'],['manuals.index','El Kitapları','KEK / LEK derleme'],['reports.document_register','Doküman Listesi Çıktısı','Başlık belirle ve PDF / yazdır'],['audit.index','İşlem Geçmişi','Kim, neyi, ne zaman değiştirdi?']]; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
 <div class="col-md-4"><div class="card h-100"><div class="card-body"><h5><?php echo e($item[1]); ?></h5><p class="text-muted"><?php echo e($item[2]); ?></p><a class="btn btn-outline-primary" href="<?php echo e(route('qdms.'.$item[0],$system)); ?>">Aç</a></div></div></div>
 <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
 <div class="col-md-4"><div class="card h-100"><div class="card-body"><h5>Canlı Dolu Formlar</h5><p class="text-muted">Yayınlı dinamik form oluşturma ve kayıt yönetimi</p><a class="btn btn-outline-primary" href="<?php echo e(route('qdms.documents.index',[$system,'section'=>'filled_forms'])); ?>">Aç</a></div></div></div>
<?php
 $qdmsMemberRole = \Illuminate\Support\Facades\DB::table('qdms_members')->where('system_id',$system->id)->where('user_id',auth()->id())->value('role');
 $qdmsManageMembers = (int)$system->owner_user_id === (int)auth()->id() || in_array($qdmsMemberRole,['owner','manager'],true);
?>
<?php if($qdmsManageMembers): ?>
<div class="col-md-4"><div class="card h-100"><div class="card-body"><h5>KYS Üye Yönetimi</h5><p class="text-muted">Üyeler ve rol atamaları</p><a class="btn btn-outline-primary" href="<?php echo e(route('qdms.members.index',$system)); ?>">Aç</a></div></div></div>
<?php endif; ?>
</div>
<?php if((int)$system->owner_user_id===(int)auth()->id()): ?>
<details class="card border-danger mt-4"><summary class="card-header text-danger">KYS'yi kullanım dışı bırak</summary><div class="card-body">
<form method="post" action="<?php echo e(route('qdms.systems.archive',$system)); ?>" onsubmit="return confirm('Bu KYS arşivlensin mi? Geri yüklenebilir; kayıtlar silinmez.')"><?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
<label class="form-label">Arşiv gerekçesi</label><textarea class="form-control mb-2" name="reason" required minlength="5" maxlength="1000"></textarea>
<label class="form-check mb-2"><input type="checkbox" class="form-check-input" name="confirmed" value="1" required> <span class="form-check-label">KYS erişimlerinin kapanacağını anladım.</span></label>
<button class="btn btn-outline-danger">KYS'yi arşivle</button></form></div></details>
<?php endif; ?>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('qdms._top', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\laragon\www\application\resources\views/qdms/systems/show.blade.php ENDPATH**/ ?>