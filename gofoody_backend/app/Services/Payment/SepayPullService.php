<?php

namespace App\Services\Payment;

use App\Models\SepayReceipt;
use App\Support\SafeLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

// Log, kết quả và lỗi chỉ có event_id, số tiền, thời gian: không bao giờ có token, số tài khoản hay nội dung chuyển khoản.
final class SepayPullService
{
    private const URL = 'https://my.sepay.vn/userapi/transactions/list';

    private const LIMIT = 5000; // tối đa của API v1

    private const MIN_AGE_MINUTES = 2; // chừa thời gian cho webhook đến trước

    // shortcut: lưu ở cache nên mất khi cache:clear, trang chỉ báo "chưa chạy" tới lượt sau; cần lịch sử thì thêm bảng.
    private const STATE = 'sepay:reconcile';

    public function __construct(private readonly SepayService $sepay) {}

    /**
     * Trạng thái cho trang đối soát.
     *
     * @return array{configured: bool, at: ?string, error: ?string, recorded: int, limited: bool, suspects: int, suspect_ids: list<string>}
     */
    public static function lastRun(): array
    {
        return ['configured' => SepayService::pullConfig() !== null]
            + (Cache::get(self::STATE) ?? []) + ['at' => null, 'error' => null, 'recorded' => 0, 'limited' => false, 'suspects' => 0, 'suspect_ids' => []];
    }

    /**
     * Một request mỗi lần chạy nên luôn dưới 2 request/giây; lỗi thì để lượt sau, không tự thử lại.
     *
     * @return array{error: ?string, limited: bool, items: list<array{id: string, amount: ?int, time: string, result: string}>}|null null nếu thiếu cấu hình
     */
    public function run(int $hours, bool $dryRun): ?array
    {
        $config = SepayService::pullConfig();
        if (! $config) {
            return null;
        }

        $since = now()->subHours($hours);
        [$rows, $error] = $this->fetch($config, $since);
        $limited = count($rows) >= self::LIMIT;
        $items = $suspects = $seen = [];
        $recorded = 0;
        // Cũ trước: khách chuyển trùng thì lần chuyển đầu được tính cho đơn.
        usort($rows, fn ($a, $b) => strcmp($this->text($a, 'transaction_date'), $this->text($b, 'transaction_date')));
        foreach ($rows as $row) {
            $data = $this->toPayload($row);
            $pair = $data['referenceCode'].'|'.$data['transferAmount'];
            $skip = $this->skipReason($data, $since);
            if ($skip === null && $data['referenceCode'] !== '' && (isset($seen[$pair])
                || SepayReceipt::where('bank_reference', $data['referenceCode'])->where('amount', $data['transferAmount'])->exists())) {
                $skip = 'bỏ qua: trùng mã ngân hàng và số tiền với giao dịch khác, cần kiểm tay';
                $suspects[] = $data['id'];
            }
            if ($skip === null) {
                $seen[$pair] = true;
                try {
                    if (! $dryRun && ! $this->sepay->receive($data, fromApi: true)) {
                        $skip = 'bỏ qua: dữ liệu không hợp lệ';
                    }
                    $recorded += $skip === null ? 1 : 0;
                } catch (Throwable $e) {
                    Log::channel('integrations')->error('sepay reconcile không ghi được giao dịch', ['event_id' => $data['id']] + SafeLog::exception($e));
                    $error = 'có giao dịch chưa ghi được, sẽ thử lại lượt sau';
                    $skip = 'bỏ qua: chưa ghi được, sẽ thử lại lượt sau';
                }
            }
            $items[] = ['id' => $data['id'], 'amount' => $data['transferAmount'], 'time' => $data['transactionDate'],
                'result' => $skip ?? ($dryRun ? 'sẽ xử lý' : 'đã ghi nhận')];
        }

        if (! $dryRun) {
            $this->report($error, $limited, $suspects);
            Cache::forever(self::STATE, [
                'at' => now()->format('d/m/Y H:i:s'), 'error' => $error, 'recorded' => $recorded, 'limited' => $limited,
                'suspects' => count($suspects), 'suspect_ids' => array_slice($suspects, 0, 10),
            ]);
        }

        return ['error' => $error, 'limited' => $limited, 'items' => $items];
    }

    /** @return array{0: list<array<string, mixed>>, 1: ?string} */
    private function fetch(array $config, Carbon $since): array
    {
        $vietnam = fn (Carbon $time) => $time->copy()->setTimezone('Asia/Ho_Chi_Minh')->format('Y-m-d H:i:s');
        try {
            $response = Http::withToken($config['token'])->acceptJson()->connectTimeout(5)->timeout(20)->withoutRedirecting()->get(self::URL, [
                'account_number' => $config['account'],
                'transaction_date_min' => $vietnam($since),
                'transaction_date_max' => $vietnam(now()),
                'limit' => self::LIMIT,
            ]);
            $status = $response->status();
            $body = trim($response->body());
        } catch (Throwable) { // message của lỗi mạng có URL kèm số tài khoản
            return [[], 'không kết nối được SePay hoặc quá thời gian chờ'];
        }
        if ($status !== 200) {
            return [[], match ($status) {
                401, 403 => "SePay từ chối API token (HTTP $status)",
                429 => 'SePay báo gọi quá nhiều lần (HTTP 429)',
                default => "SePay trả HTTP $status",
            }];
        }
        if ($body === '') {
            return [[], 'SePay trả nội dung rỗng, thường do API token sai'];
        }
        $json = json_decode($body, true, 32, JSON_BIGINT_AS_STRING);
        $rows = is_array($json) && ($json['status'] ?? null) === 200 ? ($json['transactions'] ?? null) : null;

        return is_array($rows) && array_is_list($rows) && array_filter($rows, 'is_array') === $rows
            ? [$rows, null] : [[], 'SePay trả dữ liệu không đúng dạng'];
    }

    // Đổi dòng API v1 sang đúng dạng webhook. Giá trị không hợp lệ thành '' hoặc null để skipReason() loại, không in ra.
    private function toPayload(array $row): array
    {
        $id = is_int($row['id'] ?? null) ? (string) $row['id'] : $this->text($row, 'id');
        $time = $this->text($row, 'transaction_date');

        return [
            'id' => preg_match('/\A[1-9]\d{0,17}\z/', $id) ? $id : '',
            'gateway' => $this->text($row, 'bank_brand_name'),
            'accountNumber' => $this->text($row, 'account_number'),
            'subAccount' => $this->text($row, 'sub_account'),
            'transferType' => 'in',
            // "18000.00" → 18000 không qua số thực; có phần lẻ khác 0 thì không nhận.
            'transferAmount' => preg_match('/\A(\d{1,15})(?:\.0+)?\z/', $this->text($row, 'amount_in'), $m) ? (int) $m[1] : null,
            'content' => $row['transaction_content'] ?? null,
            'code' => is_string($row['code'] ?? null) ? $row['code'] : null,
            'referenceCode' => trim($this->text($row, 'reference_number')),
            'transactionDate' => Carbon::hasFormat($time, 'Y-m-d H:i:s') ? $time : '',
        ];
    }

    private function skipReason(array $data, Carbon $since): ?string
    {
        if ($data['id'] === '' || $data['transferAmount'] === null) {
            return 'bỏ qua: '.($data['id'] === '' ? 'mã giao dịch' : 'số tiền').' không hợp lệ';
        }
        if ($data['transferAmount'] === 0) {
            return 'bỏ qua: không phải tiền vào';
        }
        if (! SepayService::isOwnAccount($data['gateway'], $data['accountNumber'], $data['subAccount'])) {
            return 'bỏ qua: không vào tài khoản ảo của cửa hàng';
        }
        if ($data['transactionDate'] === '' || ! is_string($data['content'])) {
            return 'bỏ qua: dữ liệu không hợp lệ';
        }
        $at = Carbon::createFromFormat('Y-m-d H:i:s', $data['transactionDate'], 'Asia/Ho_Chi_Minh');

        return match (true) {
            $at->gt(now()->subMinutes(self::MIN_AGE_MINUTES)) => 'bỏ qua: mới dưới '.self::MIN_AGE_MINUTES.' phút, chờ webhook',
            $at->lt($since->copy()->startOfSecond()) => 'bỏ qua: ngoài khoảng thời gian',
            SepayReceipt::whereKey($data['id'])->exists() => 'đã có',
            default => null,
        };
    }

    private function text(array $row, string $key): string
    {
        return is_string($row[$key] ?? null) ? $row[$key] : '';
    }

    private function report(?string $error, bool $limited, array $suspects): void
    {
        $log = Log::channel('integrations');
        if ($error !== null) {
            $log->error('sepay reconcile lỗi: '.$error);
        }
        if ($limited) {
            $log->warning('sepay reconcile chạm giới hạn '.self::LIMIT.' giao dịch mỗi lần, có thể còn giao dịch chưa kiểm');
        }
        foreach ($suspects as $id) {
            // Lệnh chạy 5 phút một lần: mỗi giao dịch nghi trùng chỉ ghi log một lần mỗi ngày.
            if (Cache::add(self::STATE.':suspect:'.$id, true, now()->addDay())) {
                $log->warning('sepay reconcile: event_id mới nhưng trùng mã ngân hàng và số tiền, cần kiểm tay', ['event_id' => $id]);
            }
        }
    }
}
