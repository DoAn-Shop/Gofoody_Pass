<?php

use Illuminate\Support\Facades\Schedule;

// Khóa chống chạy chồng tự hết hạn (phút) nếu một lần chạy bị treo; mặc định 24 giờ sẽ làm lỡ lần chạy hôm sau.
Schedule::command('orders:release-expired')->everyMinute()->withoutOverlapping(5);
// Chốt lượt Minigame quá giờ (lớp dự phòng; service tự chốt khi khách/Admin mở).
Schedule::command('minigame:expire-attempts')->everyMinute()->withoutOverlapping(5);
// Chưa có mốc auto_complete_enabled_at thì lệnh không tác động đơn nào.
Schedule::command('orders:auto-complete')->everyFiveMinutes()->withoutOverlapping(5);
Schedule::command('sepay:reconcile')->everyFiveMinutes()->withoutOverlapping(5);
Schedule::command('batches:expire')->dailyAt('00:05')->withoutOverlapping(30);
Schedule::command('model:prune')->dailyAt('03:00');
Schedule::command('sanctum:prune-expired --hours=24')->dailyAt('03:10');
// Dọn Cloudinary/Firebase của tài khoản đã xóa còn dở; tối đa 10 lần tự động/việc, sau đó Admin xử lý (trang Tài khoản).
Schedule::command('accounts:cleanup-retry --auto')->hourly()->withoutOverlapping(60);
// Đồng bộ authz Firestore + thu hồi Firebase còn dở sau khóa/đổi role/đặt lại mật khẩu (backoff theo từng việc).
Schedule::command('accounts:security-sync')->everyMinute()->withoutOverlapping(5);
