@extends('layouts.shell')

@section('title', 'Calendar - Priority Planner')

@section('content')
<div id="app"
     data-page="calendar"
     data-week="{{ json_encode($week) }}"
     data-base-url="{{ $baseUrl }}"></div>
@endsection