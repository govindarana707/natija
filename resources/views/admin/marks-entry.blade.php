@extends('layouts.admin')
@section('title', 'Marks Entry')
@section('preview-note', 'Synthetic marks preview / Changes reset on refresh. No database writes, grading, result calculation or official submission.')
@section('content')
<x-marks-entry />
@endsection
