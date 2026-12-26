# Vận hành GoFoody trên VPS

Caddy tiếp nhận HTTPS cho `gofoody.id.vn`. Caddy chuyển yêu cầu web và API đến Nginx ở `127.0.0.1:8081`, sau đó Nginx chuyển yêu cầu PHP đến Laravel qua PHP-FPM. MariaDB chỉ kết nối qua mạng nội bộ Docker. Caddy phục vụ trực tiếp tệp APK.

Môi trường tham khảo dùng Ubuntu 24.04, Docker với Compose v2 hỗ trợ `!reset`, Caddy 2, 1 vCPU, 2 GB RAM và 2 GB swap. Chỉ mở cổng SSH quản trị, 80 và 443. Đồng bộ giờ bằng NTP.

## Tệp cần có trên máy chủ

Các đường dẫn tương đối trong bảng tính từ `/opt/gofoody/production` (quyền `700`). Giữ tên tệp và thứ tự ghép trong `COMPOSE_FILE` của [mẫu môi trường](env.prod.example).

| Đích trên VPS | Nguồn hoặc yêu cầu |
|---|---|
| `compose.yaml`, `compose.prod.yaml` | [Cấu hình nền](../compose.yaml) và [cấu hình VPS](compose.prod.yaml) |
| `f18d/` | Chép `realip.conf`, `fastcgi_params`, `nginx-web-metadata.conf`, `compose.*-logging.yaml` và `nginx-*-logging.conf` từ [deploy](./). Tệp Compose bổ sung gắn cấu hình ghi log cho Nginx. |
| `.env` | Tạo từ [env.prod.example](env.prod.example) khi cài mới, quyền `600`. Giữ bản đang dùng khi nâng cấp. |
| `secrets/firebase-sa.json` | Tài khoản dịch vụ Firebase riêng của production, chủ sở hữu `33:33`, quyền `400` |
| `/opt/gofoody/bin/backup.sh` | [Script sao lưu](backup.sh), quyền `700` |
| `/etc/systemd/system/` | [Dịch vụ sao lưu](gofoody-backup.service) và [bộ hẹn giờ](gofoody-backup.timer) |
| `/etc/caddy/Caddyfile` | Bản cấu hình thực tế dựa trên [mẫu công khai](Caddyfile) hoặc [mẫu bảo trì toàn bộ](Caddyfile.maintenance) |
| `/srv/gofoody-apk/downloads/` | APK đã ký, cho phép tài khoản chạy Caddy đọc tệp |

Nạp trước các image `gofoody-release-app`, `gofoody-release-web` và `mariadb:12.3.4` bằng `docker load`. Đối chiếu ID image với bản đã kiểm thử và giữ bản trước để có thể quay lại. Compose trên VPS không tự build hoặc tải image.

> [!IMPORTANT]
> Giữ đúng `APP_KEY` của cơ sở dữ liệu vì ứng dụng dùng khóa này để giải mã OTP giao hàng. Không chạy `key:generate`, `migrate:fresh`, `db:seed`, `down -v` hoặc `volume prune` trên hệ thống đang vận hành. Không dùng tài khoản dịch vụ Firebase thật với DB thử nghiệm vì UID có dạng `u_<id>`.

## Cấu hình thanh toán và tải ứng dụng

- Đặt `APP_ENV=production`, `APP_DEBUG=false`, `MAIL_MAILER=smtp` và điền cấu hình gửi thư. Giữ `HTTP_PORT=8081` và `APP_ENV_FILE=.env`. Gateway tin cậy `172.30.19.1` phải khớp giữa [Compose](compose.prod.yaml) và [Nginx](realip.conf).
- **COD** ghi nhận tiền mặt khi shipper xác minh đúng OTP giao hàng. **BIDV (VietQR)** dùng SePay để xác nhận tiền vào. Điền [các biến SePay](../README.md#bidv-và-sepay-trên-máy-chủ) trong `.env`. Đối chiếu tên DB, ngân hàng, chủ tài khoản và VA. VA phải khác tài khoản chính.
- Trên SePay, chọn sự kiện tiền vào và cấu hình HMAC-SHA256 cho `POST https://gofoody.id.vn/api/v1/payments/sepay/webhook`. Chỉ bật `SEPAY_LIVE_ENABLED=true` sau khi xác minh đường nhận và cấu hình. Khi ngừng cấp mã mới, đặt lại `false` và cập nhật các container PHP. Giữ khóa, tài khoản, API token và đường nhận để xử lý những mã đã cấp.
- Tệp [Caddyfile](Caddyfile) trong kho chỉ chuyển tiếp tới Nginx. Để phát hành bản Android 1.0.2+3, đặt tệp tại `/srv/gofoody-apk/downloads/GoFoody-1.0.2-3.apk` và đặt `ANDROID_APK_URL=https://gofoody.id.vn/downloads/GoFoody-1.0.2-3.apk`. Khi đổi bản, cập nhật cả tên tệp, URL và mã SHA-256 dùng để kiểm tra.

Trong bản Caddyfile trên VPS, thay riêng khối tên miền chính bằng ví dụ sau. Giữ cấu hình chung, chuyển hướng `www` và quy tắc xử lý tên miền lạ.

```caddyfile
gofoody.id.vn {
    @apk {
        method GET HEAD
        path /downloads/GoFoody-1.0.2-3.apk
    }
    handle @apk {
        root * /srv/gofoody-apk
        header Content-Type application/vnd.android.package-archive
        header Content-Disposition "attachment; filename=GoFoody-1.0.2-3.apk"
        file_server
    }
    handle {
        reverse_proxy 127.0.0.1:8081 {
            header_up -Forwarded
            header_up -X-Forwarded-Port
            header_up -X-Real-IP
        }
    }
}
```

## Bảo trì và cập nhật

[Mẫu bảo trì toàn bộ](Caddyfile.maintenance) trả HTTP 503 cho cả webhook. Dùng khi ứng dụng hoặc DB chưa thể ghi nhận giao dịch. Ghi lại khoảng thời gian gián đoạn để đối soát sau khi khôi phục.

### Kiểm tra riêng tư

Khi ứng dụng và DB đã sẵn sàng nhưng chưa mở cửa hàng, có thể cho phép riêng webhook và kiểm tra nội bộ qua đường hầm SSH tới cổng HTTPS trên loopback. Trong khối `gofoody.id.vn`, dùng các quy tắc sau thay cho phần xử lý công khai. Chỉ áp dụng khi Caddy nhận kết nối trực tiếp từ Internet và không có proxy trung gian chạy trên loopback.

```caddyfile
@sepay {
    method POST
    path /api/v1/payments/sepay/webhook
}
@qa remote_ip 127.0.0.1 ::1
handle @sepay {
    reverse_proxy 127.0.0.1:8081 {
        header_up -Forwarded
        header_up -X-Forwarded-Port
        header_up -X-Real-IP
    }
}
handle @qa {
    reverse_proxy 127.0.0.1:8081 {
        header_up -Forwarded
        header_up -X-Forwarded-Port
        header_up -X-Real-IP
    }
}
handle {
    respond 503
}
```

Sau mỗi lần thay đổi, kiểm tra cấu hình trước khi nạp lại Caddy. Kiểm tra từ bên ngoài để chắc chắn trang chủ trả 503 trong thời gian bảo trì.

```sh
caddy validate --adapter caddyfile --config /etc/caddy/Caddyfile && systemctl reload caddy
```

### Khởi động trên máy chủ mới

Giữ trang bảo trì trong khi chuẩn bị DB. Trong `/opt/gofoody/production`, dùng `docker compose up -d --wait db` để chạy MariaDB trước. Khi chuyển máy chủ, khôi phục dữ liệu đã xác minh vào DB riêng, kiểm tra đúng volume và khóa ứng dụng. Chỉ cho một bộ tiến trình nền xử lý cùng tập dữ liệu. Thực hiện các bước từ kiểm tra migration đến mở cửa hàng ở phần tiếp theo.

### Trình tự cập nhật trên DB hiện có

1. Kiểm tra image, dung lượng đĩa, giờ hệ thống và bản sao gần nhất. Lưu riêng cấu hình hiện tại, kể cả Caddyfile có đường dẫn APK. Kiểm tra danh sách dịch vụ và image mà không in toàn bộ biến môi trường.

   ```sh
   cd /opt/gofoody/production
   docker compose --profile cutover config --services
   docker compose --profile cutover config --images
   docker compose --profile cutover ps
   ```

2. Ngừng nhận đơn mới. Đối chiếu các khoản chờ thanh toán, đợi yêu cầu và tác vụ đang chạy kết thúc. Trước khi thay đổi schema, chuyển sang bảo trì toàn bộ, dừng `queue` và `scheduler`, giữ `db` chạy và [sao lưu](#sao-lưu-và-phục-hồi). Dừng cập nhật nếu chưa xác minh được bản sao hoặc còn giao dịch chưa rõ trạng thái.
3. Áp dụng cấu hình mới. Xem danh sách migration bằng image mới. Chỉ chạy `php artisan migrate --force` trong container dùng image mới khi đã rà soát các migration còn thiếu và có phương án phục hồi.

   ```sh
   docker compose run --rm --no-deps app php artisan migrate:status
   ```

4. Tạo lại các dịch vụ cần cập nhật. Entrypoint tạo cache cấu hình khi khởi động. Sau khi thay đổi `.env`, cần tạo lại cả ba dịch vụ PHP. Kiểm tra `jobs`, `failed_jobs` và các tác vụ đã lên lịch trước khi khởi động lại tiến trình nền.

   ```sh
   docker compose up -d --no-deps --no-build --force-recreate --wait app
   docker compose up -d --no-deps --no-build --force-recreate --wait web
   docker compose exec -T app php artisan schedule:list
   docker compose exec -T app php artisan queue:failed
   ```

   Nếu triển khai tính năng tự hoàn thành lần đầu, kiểm tra `auto_complete_hours` (24 giờ ở bản nghiệm thu) rồi dùng `docker compose exec -T app php artisan orders:auto-complete-activate` để ghi mốc. Đơn đã giao trước mốc được giữ nguyên. [Lệnh kích hoạt](../gofoody_backend/app/Console/Commands/ActivateAutoComplete.php) giữ nguyên mốc đã có.

   ```sh
   docker compose --profile cutover up -d --no-deps --no-build --force-recreate queue scheduler
   docker compose --profile cutover ps
   docker compose --profile cutover top queue scheduler
   ```

5. Mở lại đường nhận SePay, kiểm tra nội bộ và đối soát các giao dịch trong thời gian bảo trì. Sau khi đạt yêu cầu, nạp lại cấu hình công khai có đường dẫn APK và kiểm tra từ mạng ngoài.

### Kiểm tra sau khi mở lại

| Hạng mục | Kết quả cần kiểm tra |
|---|---|
| Docker | `db`, `app`, `web` báo `healthy`. Với `queue` và `scheduler`, kiểm tra tiến trình `queue:work`, `schedule:work`, số lần khởi động lại và nhật ký. Hai dịch vụ này không khai báo healthcheck. |
| Laravel | Không có tác vụ tồn bất thường hoặc lỗi mới. Kiểm tra ít nhất hai lần chạy liên tiếp của `orders:release-expired`, cùng kết quả của `orders:auto-complete` và `sepay:reconcile` mỗi 5 phút. Xem [lịch chi tiết](../README.md#dịch-vụ-và-lịch-chạy). |
| HTTPS | Kiểm tra chứng chỉ, IP khách và HTTP 200 cho `/`, `/up`, `/admin/login`, `/api/v1/products`, `/api/v1/settings/public`. Tải APK từ trang chủ và so SHA-256 với [bản đã ký](../README.md#truy-cập-sản-phẩm). |
| Thanh toán | Kiểm tra phương thức khả dụng trong `orders/preview`. Đối chiếu trạng thái thanh toán với biên nhận tại `/admin/sepay-receipts` hoặc khoản tiền mặt shipper đã thu. Kiểm tra doanh thu theo đơn hoàn thành. |

`docker compose exec -T app php artisan sepay:reconcile --dry-run` đọc API SePay thật và không ghi kết quả. Đọc thông báo của lệnh vì nếu thiếu cấu hình, lệnh có thể bỏ qua và vẫn trả mã thoát thành công. Webhook trả 200 xác nhận đã tiếp nhận thông báo. Kiểm tra thêm kết quả khớp đơn và các khoản cần tra soát trước khi kết luận khách đã thanh toán.

## Sao lưu và phục hồi

VPS chỉ nhận khóa **công khai** `/opt/gofoody/backup-recipient.asc`. Chủ hệ thống giữ khóa riêng có mật khẩu và bản dự phòng ngoài VPS, ngoài Git. Trên máy tin cậy, kiểm tra tệp xuất chỉ chứa một khóa công khai có khả năng mã hóa và đối chiếu dấu vân tay của khóa chính với chủ hệ thống. Dùng `sha256sum backup-recipient.asc` để tạo nội dung tệp `backup-recipient.asc.sha256` (tên tương đối, xuống dòng LF). Đặt hai tệp cạnh nhau trên VPS, chủ sở hữu `root:root`, quyền `600`. Không tạo lại checksum từ khóa chưa xác minh trên VPS.

[Script sao lưu](backup.sh) chỉ sao lưu DB `gofoody` trên volume `gofoody-prod_db-data`. Script kiểm tra khóa và danh tính DB trước khi xuất dữ liệu, dừng nếu dung lượng trống còn tối đa 3 GiB hoặc tệp mã hóa vượt 512 MiB.

- `/opt/gofoody/backups/daily/` giữ 7 bản ngày theo mẫu `gofoody-a6-YYYYMMDD-HHMMSS.sql.gz.gpg` và checksum đi kèm.
- Thư mục con `weekly/` giữ 4 mốc Chủ nhật theo giờ Việt Nam. Bản tuần dùng liên kết cứng nên dùng chung dữ liệu với bản ngày trên cùng ổ đĩa.
- Mỗi khi thay đổi cấu hình, sao lưu riêng và mã hóa tệp môi trường, `APP_KEY` cùng các thông tin xác thực cần để phục hồi.

Sau khi cài hoặc sửa các tệp systemd, chạy `systemctl daemon-reload`. Chạy thử `/opt/gofoody/bin/backup.sh` bằng tay. Chỉ bật bộ hẹn giờ sau khi kiểm tra SHA-256, giải mã, phục hồi thử thành công và có bản đã xác minh ngoài VPS. `Persistent=true` cho phép chạy bù khi bật bộ hẹn giờ.

```sh
systemctl enable --now gofoody-backup.timer   # 02:30 Asia/Ho_Chi_Minh
systemctl list-timers gofoody-backup.timer
```

Để sao lưu ra ngoài VPS, tải đúng một cặp tệp `.gpg` và `.gpg.sha256` qua SSH đã xác minh, đối chiếu SHA-256 ở đích với nguồn. Bộ hẹn giờ trên VPS không tự đồng bộ ra ngoài.

### Thử khôi phục trên máy cô lập

Trên máy tin cậy có khóa giải mã, đặt đúng một bản sao và tệp checksum đi kèm trong thư mục làm việc. Đặt biến `BACKUP` bằng tên tệp `.sql.gz.gpg` đã chọn. Ví dụ Bash dưới đây tạo một container **mới** dùng mật khẩu ngẫu nhiên một lần, không gắn volume production. Nếu tên container đã tồn tại hoặc DB chưa sẵn sàng sau thời gian chờ, quy trình dừng trước khi nhập dữ liệu.

```bash
(
  set -euo pipefail
  : "${BACKUP:?Chua chon tep sao luu}"
  [[ "$BACKUP" =~ ^gofoody-a6-[0-9]{8}-[0-9]{6}\.sql\.gz\.gpg$ ]]
  [[ -s "$BACKUP" && -s "$BACKUP.sha256" ]]
  digest=$(sha256sum "$BACKUP")
  [[ "$digest" == "$(<"$BACKUP.sha256")" ]]
  MARIADB_ROOT_PASSWORD=$(openssl rand -hex 24)
  export MARIADB_ROOT_PASSWORD
  docker run -d --name gofoody-restore-test --network none \
    -e MARIADB_ROOT_PASSWORD -e MARIADB_DATABASE=gofoody \
    mariadb:12.3.4 --character-set-server=utf8mb4 --collation-server=utf8mb4_unicode_ci
  ready() {
    docker exec gofoody-restore-test healthcheck.sh --connect --innodb_initialized
  }
  for attempt in {1..60}; do
    if ready; then break; fi
    sleep 2
  done
  ready
  gpg --decrypt "$BACKUP" | gzip -dc | docker exec -i gofoody-restore-test \
    sh -c 'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" mariadb -u root gofoody'
)
```

Đối chiếu bảng, khóa ngoại, migration, số dòng và giao dịch tại thời điểm sao lưu. Bản nghiệm thu có 45 migration, 56 bảng tính cả `migrations` và 76 khóa ngoại. Dùng số liệu tương ứng với phiên bản của bản sao nếu schema đã thay đổi. Sau khi xác minh, dọn riêng container thử nghiệm cùng volume thử và bảo vệ dữ liệu đã giải mã.

## Xử lý sự cố

1. Hạn chế yêu cầu mới theo phạm vi sự cố. Giữ webhook nếu ứng dụng và DB vẫn có thể ghi nhận giao dịch chính xác. Dừng tiến trình nền khi cần cô lập DB và sao lưu trạng thái hiện tại.
2. Nếu lỗi do cấu hình hoặc image, kiểm tra tương thích với schema hiện tại trước khi khôi phục bản trước. Giữ nguyên volume, khóa ứng dụng và các biên nhận đã phát sinh.
3. Nếu lỗi dữ liệu, thử phục hồi trên máy cô lập. Đối chiếu đơn, tồn kho, số tiền COD, biên nhận SePay và các thay đổi kể từ mốc sao lưu trước khi quyết định chuyển DB.
4. Kiểm tra lại HTTPS, hàng đợi, lịch chạy, bản sao lưu và các khoản cần tra soát. Xác nhận chỉ có một bộ lập lịch hoạt động.
