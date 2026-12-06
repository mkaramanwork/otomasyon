<?php
namespace App\Http\Controllers;

use App\Models\Filling;
use App\Services\MkwepFillingCapacity;
use App\Models\PhysicalFormula;
use App\Models\ProductionLine;
use App\Models\ProductionLog;
use App\Models\ProductionOrder;
use App\Models\SampleAcceptance;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class ProductionFillingPlanController extends Controller
{
    private function mayApprove(): bool
    {
        $user = Auth::user();
        return $user !== null && ($user->hasRole('admin') || $user->can('production-orders.start'));
    }

    // Is akisi kurali: ayni batch icin en guncel numune "reported" ise
    // laboratuvar raporu kaydedilmis sayilir ve yonetici doluma sevk edebilir.
    // "rejected" numuneler kesinlikle sevk edilmez.
    // Diger durumlarda mevcut ayrica onayli rapor kontrolu korunur.
    private function labStatus(ProductionOrder $order): array
    {
        $sample = SampleAcceptance::where('batch_no', $order->batch_number)
            ->orderByDesc('id')->first();
        if (!$sample) {
            return [false, 'Bu batch icin laboratuvar numunesi bulunamadi.'];
        }
        if ($sample->status === 'rejected') {
            return [false, 'Numune reddedildi. Doluma sevk engellendi.'];
        }
        if ($sample->status === 'reported') {
            return [true, 'Numune #' . $sample->id . ' raporlandi (reported). Uretim yoneticisi kontroluyle doluma sevk edilebilir.'];
        }
        if (!Schema::hasTable('lab_report_approvals')) {
            return [false, 'Numune henuz reported degil ve laboratuvar rapor onay tablosu bulunamadi.'];
        }
        $approved = DB::table('lab_report_approvals')
            ->where('sample_acceptance_id', $sample->id)
            ->whereNotNull('approved_at')->exists();
        if (!$approved) {
            return [false, 'Numune henuz raporlanmadi (reported degil) ve laboratuvar onayi yok. Durum: ' . $sample->status];
        }
        return [true, 'Laboratuvar raporu onayli (Numune #' . $sample->id . ').'];
    }

    /**
     * Eski kayitlarin bos tarihlerini yalniz o is emrinin gercek plan logundan bul.
     * Bir tarih uydurma: logdaki son plan, mevcut hat ve adetle eslesmelidir.
     */
    private function initialPlanDates(ProductionOrder $order, Filling $filling): ?array
    {
        $logs = ProductionLog::where('production_order_id', $order->id)
            ->whereIn('event', ['Ilk Dolum Plani', 'Dolum Plani Kaydedildi'])
            ->orderByDesc('id')->get();
        foreach ($logs as $log) {
            $description = (string) $log->description;
            preg_match_all('/Hat\s*#(\d+)\s*,\s*(\d{4}-\d{2}-\d{2})\s*-\s*(\d{4}-\d{2}-\d{2})\s*,\s*(\d+)\s*adet/u', $description, $matches, PREG_SET_ORDER);
            // Bir revizyon logunda once eski, sonra yeni plan olabilir.
            foreach (array_reverse($matches) as $match) {
                if ((int)$match[1] !== (int)$filling->filling_line_id ||
                    (int)$match[4] !== (int)$filling->filled_quantity) {
                    continue;
                }
                try {
                    $start = \Carbon\Carbon::createFromFormat('!Y-m-d', $match[2]);
                    $end = \Carbon\Carbon::createFromFormat('!Y-m-d', $match[3]);
                    if (!$start || !$end || $end->lt($start) ||
                        $start->format('Y-m-d') !== $match[2] || $end->format('Y-m-d') !== $match[3]) {
                        continue;
                    }
                    // Kismi dolu tarih, gecmisteki planla celisiyorsa tamamlamayiz.
                    if (($filling->planned_start_at && \Carbon\Carbon::parse($filling->planned_start_at)->toDateString() !== $match[2]) ||
                        ($filling->planned_end_at && \Carbon\Carbon::parse($filling->planned_end_at)->toDateString() !== $match[3])) {
                        return null;
                    }
                    return ['start' => $match[2], 'end' => $match[3]];
                } catch (\Throwable $e) {
                    continue;
                }
            }
            // Daha yeni bir plan logu varsa eski plan tarihine geri donmeyiz.
            return null;
        }
        return null;
    }

    public function show(ProductionOrder $productionOrder)
    {
        $productionOrder->load(['product', 'stockCard', 'productionCustomer', 'orderItem.order', 'filling.physicalFormula', 'filling.fillingLine', 'logs.user']);
        if (!in_array($productionOrder->status, ['planned','in_production','produced', 'in_filling', 'filled'], true)) {
            return redirect()->route('production_orders.index')->with('error', 'Dolum plani ancak harmanlama tamamlaninca acilir.');
        }
        $lines = ProductionLine::where('type', 'dolum')->orderBy('name')->get();
        $physicalFormula = $productionOrder->stockCard?->physical_formula_id
            ? PhysicalFormula::with('details.parameter')->find($productionOrder->stockCard->physical_formula_id)
            : null;
        $filling = $productionOrder->filling;
        $recoveredDates = ($filling && (!$filling->planned_start_at || !$filling->planned_end_at))
            ? $this->initialPlanDates($productionOrder, $filling) : null;
        [$labApproved, $labMessage] = $this->labStatus($productionOrder);
        return view('production_orders.filling_plan', compact('productionOrder', 'lines', 'physicalFormula', 'filling', 'labApproved', 'labMessage', 'recoveredDates'));
    }

    private function validatedPlan(Request $request, ProductionOrder $order): array
    {
        $data = $request->validate([
            'filling_line_id' => 'required|integer|exists:production_lines,id',
            'filled_quantity' => 'required|integer|min:1',
            'notes' => 'nullable|string|max:2000',
            'filling_start_at'=>'required|date',
            'filling_end_at'=>'required|date|after_or_equal:filling_start_at',
            'change_reason'=>'nullable|string|max:2000',
        ]);
        if (!ProductionLine::whereKey($data['filling_line_id'])->where('type', 'dolum')->exists()) {
            throw ValidationException::withMessages(['filling_line_id'=>'Dolum hatti secilmelidir.']);
        }
        $card = $order->stockCard;
        if (!$card || !$card->physical_formula_id || (float)$card->packaging_liters <= 0 || (float)$card->density_kg_l <= 0) {
            throw ValidationException::withMessages(['filled_quantity'=>'Stok kartinda fiziksel recete, ambalaj litresi ve yogunluk zorunludur.']);
        }
        $qty = (int)$data['filled_quantity'];
        if ($order->planned_quantity && $qty > (int)$order->planned_quantity) {
            throw ValidationException::withMessages(['filled_quantity'=>'Dolum adedi is emrindeki planlanan adedi asamaz.']);
        }
        $kg = $qty * (float)$card->packaging_liters * (float)$card->density_kg_l;
        if ($kg > (float)$order->quantity_kg + 0.01) {
            throw ValidationException::withMessages(['filled_quantity'=>'Dolum toplam kg, harmanlanan miktari asamaz.']);
        }
        $data['volume'] = (float)$card->packaging_liters;
        $data['density'] = (float)$card->density_kg_l;
        $data['physical_formula_id'] = (int)$card->physical_formula_id;
        // Capacity is checked inside the save transaction, after locking line.
        $data['total_kg'] = $kg;
        return $data;
    }

    private function materials(PhysicalFormula $formula, int $qty): array
    {
        $formula->load('details.parameter');
        if ($formula->details->isEmpty()) {
            throw ValidationException::withMessages(['filled_quantity'=>'Fiziksel recetede malzeme satiri bulunamadi.']);
        }
        return $formula->details->map(function ($detail) use ($qty) {
            if (!$detail->parameter || (float)$detail->quantity < 0) {
                throw ValidationException::withMessages(['filled_quantity'=>'Fiziksel recetede eksik parametre veya miktar var.']);
            }
            return [
                'parameter'=>$detail->parameter->name,
                'label'=>$detail->selection_label ?? '-',
                'per_unit'=>(float)$detail->quantity,
                'calculated_quantity'=>round((float)$detail->quantity * $qty, 4),
            ];
        })->all();
    }

    public function save(Request $request, ProductionOrder $productionOrder)
    {
        return DB::transaction(function () use ($request, $productionOrder) {
            $order = ProductionOrder::whereKey($productionOrder->id)->lockForUpdate()->firstOrFail();
            if (!in_array($order->status,['planned','produced'],true)) {
                return back()->with('error','Dolum plani yalniz planlama sirasinda veya uretim tamamlandiktan sonra yonetici tarafindan degistirilebilir.');
            }
            if($order->status==='produced'){
                abort_unless($this->mayApprove(),403,'Dolum hatti revizyonunu yalniz uretim yoneticisi yapabilir.');
            }
            $data = $this->validatedPlan($request, $order);
            $formula = PhysicalFormula::findOrFail($data['physical_formula_id']);
            $materials = $this->materials($formula, (int)$data['filled_quantity']);
            $existing = Filling::where('production_order_id', $order->id)->lockForUpdate()->first();
            if ($existing && $existing->status !== 'pending') {
                return back()->with('error','Baslamis veya tamamlanmis dolum plani degistirilemez.');
            }
            $oldLine=$existing?->filling_line_id;
            $oldPlan=$existing ? ('Hat #'.$existing->filling_line_id.', '.substr((string)$existing->planned_start_at,0,10).' - '.substr((string)$existing->planned_end_at,0,10).', '.$existing->filled_quantity.' adet') : '-';
            $changed=$existing && (
                (int)$existing->filling_line_id !== (int)$data['filling_line_id'] ||
                (int)$existing->filled_quantity !== (int)$data['filled_quantity'] ||
                substr((string)$existing->planned_start_at,0,10) !== $data['filling_start_at'] ||
                substr((string)$existing->planned_end_at,0,10) !== $data['filling_end_at']
            );
            if($changed && trim((string)($data['change_reason']??''))===''){
                throw ValidationException::withMessages(['change_reason'=>'Dolum hatti, tarih veya adet degisikliginde revizyon gerekcesi zorunludur.']);
            }
            // Lock the line row to serialize capacity reservations.
            ProductionLine::whereKey($data['filling_line_id'])->lockForUpdate()->firstOrFail();
            MkwepFillingCapacity::assertFits((int)$data['filling_line_id'],$data['filling_start_at'],$data['filling_end_at'],(int)$data['filled_quantity'],(float)$data['volume'],$order->id);
            $values = [
                'physical_formula_id'=>$formula->id,
                'filling_line_id'=>$data['filling_line_id'],
                'filled_quantity'=>$data['filled_quantity'],
                'planned_start_at'=>$data['filling_start_at'], 'planned_end_at'=>$data['filling_end_at'],
                'volume'=>$data['volume'], 'density'=>$data['density'],
                'calculated_materials'=>$materials,
                'status'=>'pending', 'notes'=>$data['notes'] ?? null,
            ];
            if ($existing) $existing->update($values);
            else $existing = Filling::create(['production_order_id'=>$order->id] + $values);
            ProductionLog::create([
                'production_order_id'=>$order->id, 'event'=>'Dolum Plani Kaydedildi',
                'description'=>($changed?'Revizyon: ':'Plan: ').($existing && $changed ? 'Eski plan: '.$oldPlan.'; ' : '').'Hat #' . $data['filling_line_id'] . ', ' . $data['filling_start_at'].' - '.$data['filling_end_at'].', '. $data['filled_quantity'] . ' adet; fiziksel recete #' . $formula->id . '. Gerekce: '.($data['change_reason']??'-'),
                'user_id'=>Auth::id(), 'logged_at'=>now(),
            ]);
            return redirect()->route('production_orders.filling-plan.show',$order)
                ->with('success','Dolum plani kaydedildi. Yonetici onayi bekleniyor.');
        });
    }

    public function approve(ProductionOrder $productionOrder)
    {
        abort_unless($this->mayApprove(),403,'Dolum sevkini yalniz uretim yoneticisi onaylayabilir.');
        return DB::transaction(function () use ($productionOrder) {
            $order = ProductionOrder::whereKey($productionOrder->id)->lockForUpdate()->firstOrFail();
            if ($order->status !== 'produced') return back()->with('error','Is emri dolum sevkine uygun degil.');
            $filling = Filling::where('production_order_id', $order->id)->lockForUpdate()->first();
            if (!$filling || $filling->status !== 'pending') return back()->with('error','Onaylanabilir dolum plani bulunamadi.');
            [$approved, $message] = $this->labStatus($order);
            if (!$approved) return back()->with('error','Doluma gonderilemedi: ' . $message);
            $card = $order->stockCard;
            if (!$card || !$card->physical_formula_id || (float)$card->packaging_liters <= 0 || (float)$card->density_kg_l <= 0) {
                return back()->with('error','Stok kartinin recete, ambalaj veya yogunluk bilgileri eksik.');
            }
            if (!ProductionLine::whereKey($filling->filling_line_id)->where('type','dolum')->exists()) {
                return back()->with('error','Secili dolum hatti gecersiz.');
            }
            if ($order->planned_quantity && (int)$filling->filled_quantity > (int)$order->planned_quantity) {
                return back()->with('error','Dolum adedi planlanan siparis adedini asamaz.');
            }
            if ((int)$filling->filled_quantity * (float)$filling->volume * (float)$filling->density > (float)$order->quantity_kg + 0.01) {
                return back()->with('error','Dolum miktari uretim tonajini asiyor.');
            }
            if (abs((float)$filling->volume-(float)$card->packaging_liters) > 0.001 || abs((float)$filling->density-(float)$card->density_kg_l) > 0.0001) {
                return back()->with('error','Stok karti ambalaj/yogunluk bilgisi degismis. Dolum planini yeniden kaydedin.');
            }
            if ((int)$filling->physical_formula_id !== (int)$order->stockCard?->physical_formula_id) {
                return back()->with('error','Stok kartindaki fiziksel recete degismis. Plani yeniden kaydedin.');
            }
            if (!$filling->planned_start_at || !$filling->planned_end_at) {
                $recovered = $this->initialPlanDates($order, $filling);
                if (!$recovered) {
                    return back()->with('error', 'Bu eski dolum kaydında tarihler boş ve ilk planlama geçmişinde eşleşen tarih bulunamadı. Yönetici, bu kaydın eksik tarihlerini bir kez tamamlamalıdır.');
                }
                // Ilk planlamada secilen tarihleri kapasite kontrolunden once geri yukle.
                $filling->planned_start_at = $recovered['start'];
                $filling->planned_end_at = $recovered['end'];
            }
            ProductionLine::whereKey($filling->filling_line_id)->lockForUpdate()->firstOrFail();
            MkwepFillingCapacity::assertFits((int)$filling->filling_line_id,substr((string)$filling->planned_start_at,0,10),substr((string)$filling->planned_end_at,0,10),(int)$filling->filled_quantity,(float)$filling->volume,$order->id);
            if ($filling->isDirty('planned_start_at') || $filling->isDirty('planned_end_at')) {
                $filling->save();
                ProductionLog::create([
                    'production_order_id'=>$order->id, 'event'=>'Ilk Dolum Plani Tarihleri Geri Alindi',
                    'description'=>'Mevcut ilk dolum planinin tarihleri kayit gecmisinden geri alindi: '.
                        $filling->planned_start_at->format('Y-m-d').' - '.$filling->planned_end_at->format('Y-m-d').
                        '. Hat ve adet degistirilmedi.',
                    'user_id'=>Auth::id(), 'logged_at'=>now(),
                ]);
            }
            $order->update(['status'=>'in_filling']);
            ProductionLog::create([
                'production_order_id'=>$order->id, 'event'=>'Dolum Sevki Onaylandi',
                'description'=>'Yonetici onayi ile dolum hattina sevk. Hat #' . $filling->filling_line_id . ', ' . $filling->filled_quantity . ' adet. ' . $message,
                'user_id'=>Auth::id(), 'logged_at'=>now(),
            ]);
            return redirect()->route('production_orders.filling')
                ->with('success','Dolum sevki onaylandi, is emri dolum ekranina alindi.');
        });
    }
}
