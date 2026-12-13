<?php

namespace App\Support;

use Illuminate\Database\QueryException;
use Throwable;

// Ngữ cảnh log an toàn cho exception bất kỳ: không ghi message vì message của QueryException có SQL
// kèm giá trị bind, của lỗi HTTP có thể có URL/token. Giữ kiểu lỗi, mã lỗi (SQLSTATE với lỗi CSDL) và vị trí phát sinh;
// request_id tự gắn qua Context (AssignRequestId), id nghiệp vụ do nơi gọi thêm.
final class SafeLog
{
    /** @return array{error: class-string, code: int|string, at: string} */
    public static function exception(Throwable $e): array
    {
        $code = $e instanceof QueryException ? ($e->errorInfo[0] ?? $e->getCode()) : $e->getCode();

        return ['error' => $e::class, 'code' => $code, 'at' => basename($e->getFile()).':'.$e->getLine()];
    }
}
