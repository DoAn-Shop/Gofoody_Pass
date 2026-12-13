<?php

namespace App\Console\Commands;

use App\Enums\OrderStatus;
use App\Exceptions\BusinessException;
use App\Models\Order;
use App\Models\User;
use App\Services\Delivery\DeliveryService;
use App\Services\Order\OrderStatusService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

// Công cụ dòng lệnh cho staff/admin chuyển trạng thái đơn. Gọi đúng OrderStatusService như route
// POST /admin/orders/{id}/transition, không cần cookie/CSRF. Chỉ chạy ở APP_ENV=local.
class OrderStaff extends Command
{
    protected $signature = 'order:staff {order : id hoặc mã đơn, vd. GF2610170012} {to : trạng thái đích, vd. confirmed, preparing, cancelled}
        {--as= : email hoặc SĐT tài khoản staff/admin} {--reason= : lý do (bắt buộc khi hủy)} {--note= : ghi chú}
        {--shipper= : email hoặc SĐT shipper (bắt buộc khi to=assigned_to_shipper, gọi DeliveryService::assign)}';

    protected $description = 'Chỉ môi trường local: staff/admin chuyển trạng thái đơn qua OrderStatusService, in kết quả hoặc mã lỗi';

    public function handle(OrderStatusService $status, DeliveryService $delivery): int
    {
        if (! app()->environment('local')) {
            $this->error('Chỉ chạy được khi APP_ENV=local.');

            return self::FAILURE;
        }

        $key = (string) $this->argument('order');
        $order = Order::where(ctype_digit($key) ? 'id' : 'code', $key)->first();
        $login = (string) $this->option('as');
        $user = $login === '' ? null : User::where('email', mb_strtolower($login))->orWhere('phone', $login)->first();
        $to = OrderStatus::tryFrom((string) $this->argument('to'));
        if (! $order || ! $user || ! $to) {
            $this->error(! $order ? 'Không tìm thấy đơn.' : (! $user ? 'Thiếu --as hoặc không tìm thấy tài khoản.' : 'Trạng thái đích không hợp lệ.'));

            return self::FAILURE;
        }

        try {
            $from = $order->status;
            if ($to === OrderStatus::AssignedToShipper) {
                // Phân công / đổi shipper như POST /admin/orders/{id}/assign.
                $shipperLogin = (string) $this->option('shipper');
                $shipper = $shipperLogin === '' ? null : User::where('email', mb_strtolower($shipperLogin))->orWhere('phone', $shipperLogin)->first();
                if (! $shipper) {
                    $this->error('Thiếu --shipper hoặc không tìm thấy tài khoản shipper.');

                    return self::FAILURE;
                }
                $order = $delivery->assign($order->id, $shipper->id, $user);
            } else {
                $order = $status->transition($order->id, $to, $user, $this->option('note'), $this->option('reason'));
            }
        } catch (BusinessException $e) {
            $this->error("{$e->status} {$e->errorCode}: {$e->getMessage()}");
            if ($e->errors) {
                $this->line(json_encode($e->errors, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
            }

            return self::FAILURE;
        } catch (ValidationException $e) {
            $this->error('422 VALIDATION_ERROR: '.implode(' ', $e->validator->errors()->all()));

            return self::FAILURE;
        } catch (AuthorizationException) {
            $this->error('403 FORBIDDEN: tài khoản không phải staff/admin.');

            return self::FAILURE;
        }

        $this->info("{$order->code}: {$from->value} → {$order->status->value} (payment_status={$order->payment_status->value})");

        return self::SUCCESS;
    }
}
