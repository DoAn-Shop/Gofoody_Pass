<?php

namespace App\Http\Controllers\Admin\Concerns;

use App\Exceptions\BusinessException;
use App\Support\AdminList;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Throwable;

trait RunsBulkAction
{
    /**
     * @param  list<int>  $ids
     * @param  Collection<int, string>  $labels  id => tên hiển thị trong thông báo
     */
    private function runBulk(string $list, array $ids, Collection $labels, callable $action, string $doneMessage, ?string $noticeCode = null): RedirectResponse
    {
        $done = 0;
        $kept = [];
        $onlyNotices = $noticeCode !== null;
        foreach ($ids as $id) {
            try {
                $action($id);
                $done++;
            } catch (Throwable $e) {
                report($e);
                $onlyNotices = $onlyNotices && $e instanceof BusinessException && $e->errorCode === $noticeCode;
                $kept[] = ($labels[$id] ?? '#'.$id).': '.match (true) {
                    $e instanceof BusinessException => $e->getMessage(),
                    $e instanceof ModelNotFoundException => __('api.bulk.not_found'),
                    default => __('api.errors.SERVER_ERROR'),
                };
            }
        }

        $redirect = AdminList::redirect($list)->with('bulk_kept', $kept);
        if ($kept && $onlyNotices) {
            $redirect->with('bulk_kept_notice', true);
        }

        return $done > 0 ? $redirect->with('status', __($doneMessage, ['count' => $done])) : $redirect;
    }
}
