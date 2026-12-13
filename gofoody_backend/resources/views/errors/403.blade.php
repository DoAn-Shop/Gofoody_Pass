@extends('errors::minimal')

@section('title', 'Không có quyền')
@section('code', '403')
@section('message')
    Bạn không có quyền truy cập trang này. <a href="{{ url('/admin') }}">Về trang quản trị</a>
@endsection
