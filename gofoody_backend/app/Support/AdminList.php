<?php

namespace App\Support;

use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Route;

// và chọn danh sách mà nút "Quay lại" dẫn về. Hai tab cùng một danh sách dùng chung vị trí gần nhất.
class AdminList
{
    public const SESSION = 'admin_lists';

    // Danh sách cho phép: route => [chữ sau "Quay lại", các tham số lọc]. Route, tham số ngoài bảng này bị bỏ qua.
    public const LISTS = [
        'admin.activity-logs.index' => ['nhật ký thao tác', ['action']],
        'admin.batches.index' => ['danh sách lô hàng', ['product_id', 'status', 'expiry']],
        'admin.categories.index' => ['danh sách danh mục', ['q', 'status']],
        'admin.coupons.index' => ['mã giảm giá', ['q', 'state', 'program']],
        'admin.minigame.attempts' => ['lịch sử Minigame', ['game', 'status', 'q', 'from', 'to']],
        'admin.minigame.questions' => ['câu hỏi quiz', []],
        'admin.orders.index' => ['đơn hàng', ['q', 'status']],
        'admin.post-reports.index' => ['báo cáo cộng đồng', ['status', 'target']],
        'admin.posts.index' => ['danh sách bài', ['status']],
        'admin.products.index' => ['danh sách sản phẩm', ['q', 'category_id', 'status']],
        'admin.review-reports.index' => ['báo cáo bình luận', ['status']],
        'admin.sepay-receipts.index' => ['đối soát thanh toán', ['state', 'outcome', 'q']],
        'admin.stock-movements.index' => ['lịch sử kho', ['q', 'type', 'batch_id']],
        'admin.support-requests.index' => ['danh sách yêu cầu', ['status', 'type', 'q']],
        'admin.users.index' => ['danh sách tài khoản', ['q', 'role', 'status']],
    ];

    public static function url(string $list): string
    {
        $query = Arr::wrap(session(self::SESSION))[$list] ?? [];

        return route($list, array_filter(Arr::only(Arr::wrap($query), [...self::LISTS[$list][1], 'page']), 'is_scalar'));
    }

    public static function redirect(string $list): RedirectResponse
    {
        return redirect()->to(self::url($list));
    }

    // Danh sách mà trang chi tiết được mở từ đó (?list=<tên route>); lạ hoặc không đủ quyền → danh sách của chính mục đó.
    public static function source(string $home): string
    {
        $list = request()->query('list');
        if (! is_string($list) || ! isset(self::LISTS[$list])) {
            return $home;
        }
        $adminOnly = in_array('role:admin', Route::getRoutes()->getByName($list)->gatherMiddleware(), true);

        return $adminOnly && ! request()->user()->can('admin') ? $home : $list;
    }
}
