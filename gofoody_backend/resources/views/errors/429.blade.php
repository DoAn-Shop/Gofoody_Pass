@extends('errors::minimal')

@section('title', 'Thao tác quá nhanh')
@section('code', '429')
@section('message')
    Bạn thao tác quá nhanh. Vui lòng thử lại sau 1 phút. <a href="{{ url('/admin/login') }}">Quay lại trang đăng nhập</a>
@endsection
