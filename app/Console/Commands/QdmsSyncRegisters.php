<?php
namespace App\Console\Commands;

use App\Models\Qdms\System;
use App\Support\QdmsDynamicAutoSync;
use Illuminate\Console\Command;

/** Optional schedule safety net: php artisan qdms:sync-registers */
class QdmsSyncRegisters extends Command
{
    protected $signature = 'qdms:sync-registers {--system= : Tek KYS kimligi}';
    protected $description = 'QDMS dinamik LS/PL kaynaklarini guncelle; onayli belgeleri degistirme';

    public function handle(): int
    {
        $query = System::query()->where('status', 'active');
        if ($this->option('system')) $query->whereKey((int)$this->option('system'));
        $hasErrors = false;
        foreach ($query->cursor() as $system) {
            $report = QdmsDynamicAutoSync::all($system, 'Zamanlanmis dinamik liste kontrolu');
            $this->line($system->code.': incelenen '.$report['checked'].', degisen '.$report['updated'].', ayni '.$report['unchanged']);
            foreach ($report['errors'] as $error) { $this->error($error); $hasErrors=true; }
        }
        return $hasErrors ? self::FAILURE : self::SUCCESS;
    }
}
