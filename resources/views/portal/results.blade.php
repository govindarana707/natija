@extends('layouts.portal')
@section('title', 'Student Result Lookup')
@section('content')
<x-result-lookup :school="$preview['school']" />
@endsection
