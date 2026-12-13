@extends('errors::minimal')

@section('title', 'Phiên đã hết hạn')
@section('code', '419')
@section('message')
    Phiên làm việc đã hết hạn. Vui lòng tải lại trang và thử lại. <a href="{{ url('/admin/login') }}">Quay lại trang đăng nhập</a>
@endsection
