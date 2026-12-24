<?php

namespace App\Http\Middleware;

use App\Support\AdminList;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Symfony\Component\HttpFoundation\Response;

class RememberAdminList
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $list = $request->route()?->getName();
        $view = $response->original ?? null;
        if (! isset(AdminList::LISTS[$list]) || ! $view instanceof View) {
            return $response;
        }

        $pager = Arr::first($view->getData(), fn ($value) => $value instanceof LengthAwarePaginator);
        $filters = AdminList::LISTS[$list][1];
        // Bộ lọc sai đã bị chuyển về đây kèm lỗi: trang này không phải vị trí người dùng chọn.
        if (! $pager || session('errors')?->hasAny([...$filters, 'page'])) {
            return $response;
        }

        // Lấy từ liên kết phân trang: chỉ gồm giá trị lọc mà danh sách thực sự đang dùng.
        parse_str((string) parse_url($pager->url(1), PHP_URL_QUERY), $query);
        $query = Arr::only($query, $filters);
        $page = min($pager->currentPage(), $pager->lastPage());
        if ($page > 1) {
            $query['page'] = $page;
        }

        if ($pager->currentPage() > $page && $pager->total() > 0) {
            $request->session()->reflash();

            return redirect()->route($list, $query);
        }
        $saved = Arr::wrap(session(AdminList::SESSION));
        $saved[$list] = $query;
        session([AdminList::SESSION => $saved]);

        return $response;
    }
}
