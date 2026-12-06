<?php
namespace App\Support;

/** A single Turkish dictionary for all QDMS screens; database codes stay unchanged. */
final class QdmsUi {
    private const STATUS = [
        'draft'=>'Taslak','in_review'=>'Kontrolde','in_approval'=>'Onayda',
        'approved'=>'Yayın bekliyor','published'=>'Yayınlandı','superseded'=>'Eski revizyon',
        'active'=>'Aktif','inactive'=>'Pasif','pending'=>'Bekliyor','completed'=>'Tamamlandı',
        'cancelled'=>'İptal edildi','withdrawn'=>'Geri çekildi','obsolete'=>'Yürürlükten kaldırıldı',
        'archived'=>'Arşivlendi','rejected'=>'Reddedildi','verified'=>'Doğrulandı',
        'returned'=>'İade edildi','quality'=>'Kalite','laboratory'=>'Laboratuvar',
        'environment'=>'Çevre','ohs'=>'İSG','manual'=>'Manuel',
        'no_change'=>'Değişiklik gerekmiyor','revision_required'=>'Revizyon gerekli','withdraw_required'=>'Geri çekme gerekli',
        'activate'=>'Etkinleştirildi','reject'=>'Reddedildi','created'=>'Oluşturuldu','ready'=>'Hazır',
    ];
    private const ACTION = [
        'draft_created'=>'Taslak oluşturuldu','draft_metadata_changed'=>'Doküman bilgileri değiştirildi',
        'document_archived'=>'Doküman arşivlendi','document_restored'=>'Doküman geri yüklendi',
        'register_created'=>'Liste/plan oluşturuldu','row_created'=>'Satır eklendi',
        'row_updated'=>'Satır değiştirildi','row_archived'=>'Satır arşivlendi',
        'controlled_snapshot_created'=>'Kontrollü taslak oluşturuldu',
        'register_archived'=>'Liste/plan arşivlendi','register_restored'=>'Liste/plan geri yüklendi',
        'document_register_exported'=>'Doküman listesi dışa aktarıldı',
        'manual_compiled'=>'El kitabı derlendi','manual_created'=>'El kitabı oluşturuldu',
        'manual_sources_updated'=>'El kitabı kaynakları güncellendi',
        'manual_archived'=>'El kitabı arşivlendi','form_record_created'=>'Form kaydı oluşturuldu',
        'workflow_settings_updated'=>'İş akışı ayarları değişti',
        'template_archived'=>'Şablon arşivlendi','template_restored'=>'Şablon geri yüklendi',
        'document_data_bound'=>'Belgeye veri kaynağı bağlandı',
        'review_scheduled'=>'Gözden geçirme planlandı','review_completed'=>'Gözden geçirme tamamlandı',
        'distribution_created'=>'Doküman dağıtıldı','distribution_acknowledged'=>'Teslim teyit edildi',
        'distribution_withdrawn'=>'Dağıtım geri çekildi','document_register_synced'=>'Doküman sicili yenilendi',
        'columns_changed'=>'Sütun yapısı değiştirildi','type_created'=>'Doküman türü eklendi',
        'type_updated'=>'Doküman türü güncellendi','type_archived'=>'Doküman türü arşivlendi',
        'type_restored'=>'Doküman türü geri yüklendi','system_archived'=>'KYS arşivlendi',
        'system_restored'=>'KYS geri yüklendi','preset_installation'=>'Başlangıç şablonları kuruldu',
        'external_document_registered'=>'Dış kaynaklı doküman eklendi',
        'external_revision_registered'=>'Dış kaynaklı doküman sürümü eklendi',
        'external_document_activate'=>'Dış kaynaklı doküman etkinleştirildi',
        'external_document_reject'=>'Dış kaynaklı doküman reddedildi',
        'external_document_obsolete'=>'Dış kaynaklı doküman yürürlükten kaldırıldı',
        'external_document_archived'=>'Dış kaynaklı doküman arşivlendi',
        'retention_policy_saved'=>'Saklama politikası kaydedildi',
    ];
    private const SUBJECT = [
        'document'=>'Doküman','document_register'=>'Doküman listesi',
        'template'=>'Şablon','document_type'=>'Doküman türü','workflow'=>'İş akışı',
        'manual'=>'El kitabı','system'=>'KYS','live_register'=>'Liste/plan',
        'live_register_row'=>'Liste/plan satırı','form_record'=>'Form kaydı',
        'external_document'=>'Dış kaynaklı belge','distribution'=>'Dağıtım',
        'review'=>'Gözden geçirme','retention_policy'=>'Saklama politikası',
    ];
    private const DECISION = ['submit'=>'Kontrole gönderildi','review'=>'Kontrol edildi',
        'approve'=>'Onaylandı','publish'=>'Yayınlandı','return'=>'İade edildi',
        'revise'=>'Yeni revizyon başlatıldı'];
    public static function status(?string $key): string { return self::STATUS[$key ?? ''] ?? ($key ?: '—'); }
    public static function action(?string $key): string { return self::ACTION[$key ?? ''] ?? (self::DECISION[$key ?? ''] ?? ($key ?: '—')); }
    public static function subject(?string $key): string { return self::SUBJECT[$key ?? ''] ?? ($key ?: '—'); }
    public static function decision(?string $key): string { return self::DECISION[$key ?? ''] ?? self::status($key); }
}
