@php
 $qd=$design['qdms']??[];
 $qdLogo=\App\Services\Vms\ReportModes::sourceLogo($qd);
 $qdDate=static function($v){if(!$v)return '—';try{return \Carbon\Carbon::parse($v)->format('d.m.Y');}catch(\Throwable $e){return (string)$v;}};
@endphp
<table style="width:100%;border-collapse:collapse;font-family:DejaVu Sans,Arial,sans-serif;font-size:9pt;color:#244e6b;margin-bottom:12px;table-layout:fixed">
 <tr>
 <td style="width:17%;border:1px solid #aebfca;text-align:center;vertical-align:middle;padding:6px">
 @if($qdLogo)<img alt="QDMS logo" style="max-width:90px;max-height:70px" src="data:{{ $qdLogo['mime'] }};base64,{{ $qdLogo['data'] }}">@else<strong>QDMS</strong>@endif
 </td>
 <td style="width:48%;border:1px solid #aebfca;text-align:center;vertical-align:middle;padding:8px"><strong>{{ $qd['title']??'' }}</strong></td>
 <td style="width:35%;border:1px solid #aebfca;padding:5px;vertical-align:middle"><table style="width:100%;font-size:8pt;border-collapse:collapse">
 @foreach(['Doküman No'=>$qd['doc_no']??'','Yayın Tarihi'=>$qdDate($qd['published_at']??null),'Revizyon No'=>\App\Services\Vms\ReportModes::revisionLabel($qd),'Revizyon Tarihi'=>$qdDate($qd['content']['document_meta']['revision_date']??$qd['published_at']??null)] as $key=>$value)
 <tr><td style="padding:3px;border-bottom:1px solid #d5dfe7">{{ $key }}</td><td style="padding:3px;border-bottom:1px solid #d5dfe7">{{ $value }}</td></tr>
 @endforeach
 </table></td></tr>
</table>
