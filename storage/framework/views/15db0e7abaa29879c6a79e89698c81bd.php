<?php $__env->startSection('title','ANKA | MK VMS Studio'); ?>
<?php $__env->startSection('css'); ?> <?php echo $__env->make('vms.style', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?> <?php $__env->stopSection(); ?>
<?php $__env->startSection('content'); ?>
<div class="vms-ui container-fluid py-2">
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3"><h1 class="vms-page-title mb-0"><i class="bi bi-diagram-3 me-2"></i>ANKA <small class="text-secondary fs-6 fw-normal">· MK VMS Studio</small></h1><span class="badge text-bg-secondary">CORE 2.1.0</span></div>
<div class="vms-hero d-flex align-items-start justify-content-between flex-wrap gap-3"><div><h1>Metot Verifikasyonu / Validasyonu</h1><p>Bağımsız yönetim merkezi · Bilimsel hesaplama ve laboratuvar performansı</p><?php if(!array_key_exists('standard_label',$settings) || filled($settings['standard_label'])): ?><span class="badge text-bg-primary mt-3"><?php echo e(array_key_exists('standard_label',$settings) ? $settings['standard_label'] : 'TS EN ISO/IEC 17025:2017'); ?></span><?php endif; ?></div><?php if($admin): ?><a class="btn btn-outline-secondary" href="<?php echo e(route('vms.settings.index')); ?>">VMS Ayarları</a><?php endif; ?></div>
<?php echo $__env->make('vms.messages', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<div class="row g-3 mb-3">
<?php $__currentLoopData = [['Aktif VMS üyeleri',$memberCount,'people'],['Aktif parametreler',$parameterCount,'sliders'],['Aktif cihazlar',$equipmentCount,'speedometer2'],['Aktif teknik kaynaklar',$referenceCount,'book']]; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as [$label,$value,$icon]): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
<div class="col-6 col-xl-3"><div class="vms-stat"><span class="vms-icon"><i class="bi bi-<?php echo e($icon); ?>"></i></span><div><div class="vms-muted"><?php echo e($label); ?></div><strong><?php echo e($value); ?></strong></div></div></div>
<?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
</div>
    <?php
    $groups = [
        'Sistem yönetimi ve tanımlamalar'=>[['VMS Ayarları','Sistem kontrol merkezi','gear','vms.settings.index'],['Personel Yönetimi','Kullanıcılar ve görevler','people','vms.members.index'],['Parametre Yönetimi','Hesaplama değişkenleri','sliders','vms.definitions.index','parameter'],['Cihaz Yönetimi','Cihaz ve kalibrasyon','speedometer2','vms.definitions.index','equipment'],['Referans Malzemeler','CRM, SRM ve reaktifler','droplet','vms.definitions.index','reference_material'],['Standart ve Rehberler','Teknik kaynaklar','book','vms.definitions.index','reference']],
        'Metot ve bilimsel hesaplama'=>[['Metot Kütüphanesi','Metot ve revizyon','journal-bookmark','vms.methods.index'],['Hesaplama Profilleri','Deney şablonları','file-earmark-code','vms.profiles.index'],['Metot Çalışmaları','Validasyon / Verifikasyon','clipboard-data','vms.studies.index'],['Deney Veri Merkezi','Ham veriler','table','vms.observations.index'],['İstatistik Laboratuvarı','Grubbs, ANOVA, regresyon','calculator','vms.statistics.index'],['Ölçüm Belirsizliği','GUM / Nordtest · Belirsizlik bütçesi','activity','vms.uncertainty.index']],
        'Performans ve kalite yönetimi'=>[['Kalite Kontrol Kartları','SPC ve trend','graph-up','vms.spc.index'],['Teknik Raporlar / Tasarım Merkezi','QDMS · Kontrollü raporlar','file-earmark-text','vms.reporting.index'],['Onay Merkezi','Teknik ve kalite onayları','shield-check','vms.reporting.approvals'],['İzlenebilirlik ve Performans Merkezi','Metot performansı, revizyon ve takip kararları','clock-history','vms.trace.index']],
    ];
    ?>
<?php $__currentLoopData = $groups; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $heading=>$cards): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
<h2 class="vms-section"><span><?php echo e(sprintf('%02d',$loop->iteration)); ?></span><?php echo e($heading); ?></h2><div class="row g-3 mb-4">
<?php $__currentLoopData = $cards; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $card): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
<?php [$title,$desc,$icon,$route]=$card; $allowed=$route && ($admin || (in_array($route,['vms.spc.index','vms.trace.index'],true) && count(array_intersect(['quality','method'],\App\Models\VmsMember::where('user_id',auth()->id())->where('is_active',true)->first()?->roles??[]))>0) || in_array($route,['vms.definitions.index','vms.methods.index','vms.studies.index','vms.profiles.index','vms.statistics.index','vms.observations.index','vms.uncertainty.index','vms.reporting.index','vms.reporting.approvals'],true)); ?>
<div class="col-12 col-md-6 col-xl-4"><div class="vms-tile <?php echo e($allowed?'is-ready':''); ?>"><div class="d-flex align-items-start gap-3"><span class="vms-icon"><i class="bi bi-<?php echo e($icon); ?>"></i></span><div><h2><?php echo e($title); ?></h2><div class="vms-muted"><?php echo e($desc); ?></div></div></div><div class="vms-tile-footer">
<?php if($allowed): ?><a class="btn btn-sm btn-outline-primary" href="<?php echo e(route($route,$card[4] ?? [])); ?>">Aç <i class="bi bi-arrow-right ms-1"></i></a><?php elseif($route): ?><span class="vms-chip">Yönetici yetkisi gerekli</span><i class="bi bi-lock text-secondary"></i><?php else: ?><span class="vms-chip">Planlandı</span><i class="bi bi-clock text-secondary"></i><?php endif; ?>
</div></div></div>
<?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></div><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
<div class="vms-muted border-top pt-3 pb-3"><strong>ANKA</strong> · MK VMS Studio <span class="float-end">ANKA Engine</span></div>
</div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.admin', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\laragon\www\application\resources\views/vms/index.blade.php ENDPATH**/ ?>