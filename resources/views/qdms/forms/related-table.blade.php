@php
 $groups=\App\Support\QdmsRelatedPresentation::groups($db,$value);
 if($groups===null){$rows=[];foreach(preg_split('/\R/u',$value)?:[] as $line){if(trim($line)!=='')$rows[]=array_slice(array_pad(array_map('trim',explode('|',$line)),count($db['columns']??[]),''),0,count($db['columns']??[]));}$groups=[['columns'=>$db['columns']??[],'rows'=>$rows]];}
 $cards=($db['table_design']['dynamic_rows']['presentation']['layout']??'')==='cards';
@endphp
<div class="{{ $cards?'row g-2':'mt-2' }}">
@foreach($groups as $group)
 @if(isset($group['message']))<p>{{ $group['message'] }}</p>
 @else<div class="{{ $cards?'col-md-6':'col-12' }}"><div class="table-responsive"><table class="table table-sm table-bordered"><thead><tr>@foreach($group['columns'] as $col)<th>{{ $col }}</th>@endforeach</tr></thead><tbody>@foreach($group['rows'] as $cells)<tr>@foreach($cells as $cell)<td>{{ $cell }}</td>@endforeach</tr>@endforeach</tbody></table></div></div>@endif
@endforeach
</div>
