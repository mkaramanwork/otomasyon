<?php
namespace App\Services\Vms;

/** Read-only SVG renderer: limits and classifications come from saved card data. */
final class SpcChart
{
    public static function render(array $b, array $base, array $points, ?float $lsl, ?float $usl, string $unit): string
    {
        $base = array_values($base);
        $points = array_values($points);
        $values = array_merge(array_map('floatval', $base), array_map(fn($p)=>(float)$p['value'], $points));
        $limits = ['+3s'=>$b['u3'], '+2s'=>$b['u2'], '+1s'=>$b['u1'], 'CL'=>$b['mean'], '-1s'=>$b['l1'], '-2s'=>$b['l2'], '-3s'=>$b['l3']];
        $range = array_merge($values, array_values($limits), array_filter([$lsl,$usl],fn($v)=>$v!==null));
        $lo=min($range); $hi=max($range); $span=$hi-$lo;
        $width=max(960, min(16000, 230+count($values)*22));
        $left=145; $right=$width-110; $top=35; $bottom=355;
        $x=fn($i)=>$left+($right-$left)*($i+.5)/max(1,count($values));
        $y=fn($v)=>$top+($bottom-$top)*(1-(($v-$lo)/$span+.06)/1.12);
        $f=fn($v)=>sprintf('%.3F',$v);
        $num=fn($v)=>sprintf('%.8g',$v);
        $e=fn($s)=>htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE|ENT_XML1,'UTF-8');
        $s='<svg xmlns="http://www.w3.org/2000/svg" width="'.$width.'" height="420" viewBox="0 0 '.$width.' 420" role="img" aria-label="SPC kontrol grafiği"><title>SPC kontrol grafiği</title><rect width="100%" height="100%" fill="white"/><g font-family="Arial,sans-serif" font-size="12" fill="#334155">';
        $s.='<text x="'.$left.'" y="20">Sonuç ('.$e($unit).')</text>';
        foreach ([[$hi,$b['u3'],'#fee2e2'],[$b['u3'],$b['u2'],'#fef3c7'],[$b['u2'],$b['l2'],'#ecfdf5'],[$b['l2'],$b['l3'],'#fef3c7'],[$b['l3'],$lo,'#fee2e2']] as [$a,$z,$color]) {
            $s.='<rect x="'.$left.'" y="'.$f($y($a)).'" width="'.($right-$left).'" height="'.$f(max(0,$y($z)-$y($a))).'" fill="'.$color.'"/>';
        }
        $last=0;
        foreach ($limits as $label=>$v) {
            $yy=$y($v); $labelY=max($yy+4,$last+15); $last=$labelY;
            $color=str_contains($label,'3')?'#b91c1c':(str_contains($label,'2')?'#b45309':($label==='CL'?'#15803d':'#64748b'));
            $s.='<line x1="'.$left.'" x2="'.$right.'" y1="'.$f($yy).'" y2="'.$f($yy).'" stroke="'.$color.'" stroke-width="'.($label==='CL'?2:1).'" stroke-dasharray="'.($label==='CL'?'none':'5 4').'"/><path d="M '.($left-3).' '.$f($yy).' L '.($left-13).' '.$f($labelY-4).'" stroke="'.$color.'" fill="none"/><text x="'.($left-16).'" y="'.$f($labelY).'" text-anchor="end" fill="'.$color.'">'.$label.' '.$e($num($v)).'</text>';
        }
        foreach (['USL'=>$usl,'LSL'=>$lsl] as $label=>$v) if($v!==null){$yy=$y($v);$s.='<line x1="'.$left.'" x2="'.$right.'" y1="'.$f($yy).'" y2="'.$f($yy).'" stroke="#9333ea" stroke-width="2" stroke-dasharray="2 4"/><text x="'.($right+5).'" y="'.$f($yy+($label==='USL'?-5:13)).'" fill="#9333ea">'.$label.' '.$e($num($v)).'</text>';}
        if($base && $points){$sep=($x(count($base)-1)+$x(count($base)))/2;$s.='<line x1="'.$f($sep).'" x2="'.$f($sep).'" y1="'.$top.'" y2="'.$bottom.'" stroke="#64748b" stroke-dasharray="4 4"/>';}
        foreach ([[$base,0,'#64748b'],[array_column($points,'value'),count($base),'#2563eb']] as [$series,$offset,$color]) {
            $coords=[];foreach($series as $i=>$v)$coords[]=$f($x($offset+$i)).','.$f($y((float)$v));
            if(count($coords)>1)$s.='<polyline points="'.implode(' ',$coords).'" fill="none" stroke="'.$color.'" stroke-width="1.5"/>';
        }
        $step=max(1,(int)ceil(count($values)/max(1,($right-$left)/35)));
        foreach($values as $i=>$v){$initial=$i<count($base);$p=$initial?null:$points[$i-count($base)];$ev=$p['evaluation']??[];$color=$initial?'#64748b':((($ev['spec']??'')==='oos'||($ev['spc']??'')==='ooc')?'#b91c1c':(($ev['spc']??'')==='warning'?'#b45309':'#15803d'));$label=($initial?'Başlangıç ':'Takip ').($initial?$i+1:$i-count($base)+1).': '.$num($v).($initial?'':' | '.($ev['spc']??'').' / '.($ev['spec']??''));$s.='<circle cx="'.$f($x($i)).'" cy="'.$f($y($v)).'" r="4" fill="'.$color.'"><title>'.$e($label).'</title></circle>';if($i%$step===0||$i===count($values)-1)$s.='<text x="'.$f($x($i)).'" y="375" text-anchor="middle" font-size="10">'.($initial?'B'.($i+1):'T'.($i-count($base)+1)).'</text>';}
        return $s.'<text x="'.$left.'" y="405">T: takip · Yeşil: normal · Turuncu: uyarı · Kırmızı: OOC/OOS · Mor: spesifikasyon</text></g></svg>';
    }
}
