@extends('vms.workspace.shell')
@section('workspace')
<div class="d-flex justify-content-between mb-3"><h2 class="h4">{{ config('vms_workspace.characteristics.'.$t->characteristic,$t->characteristic) }}</h2><a class="btn btn-outline-primary" href="{{ route('vms.experiments.plan',['study'=>$study,'performance'=>$t->characteristic]) }}">Çalışma merkezine dön</a></div>
@include('vms.experiment.work-form')
@endsection
