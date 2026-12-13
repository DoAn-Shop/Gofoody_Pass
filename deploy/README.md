# Triển khai production GoFoody (VPS)

Caddy (host, HTTPS) → `127.0.0.1:8081` → Nginx → PHP-FPM → MariaDB (không publish cổng).

Yêu cầu: Ubuntu 24.04, Docker + Compose, Caddy 2, 1 vCPU / 2 GB RAM + 2 GB swap. Cổng mở: SSH, 80, 443.

## Bố trí thư mục `/opt/gofoody/production` (700)

| Trên VPS | Nguồn trong repo |
|---|---|
| `compose.yaml` | `compose.yaml` |
| `compose.prod.yaml` | `deploy/compose.prod.yaml` |
| `f18d/realip.conf`, `f18d/fastcgi_params` | `deploy/` |
| `.env` (600) | tạo từ `deploy/env.prod.example` |
| `secrets/firebase-sa.json` (400, `chown 33:33`) | ngoài Git |
| `/opt/gofoody/bin/backup.sh` (700) | `deploy/backup.sh` |
| `/etc/systemd/system/gofoody-backup.{service,timer}` | `deploy/` |
| `/etc/caddy/Caddyfile` | `deploy/Caddyfile.maintenance` hoặc `deploy/Caddyfile` |

Image `gofoody-release-app`, `gofoody-release-web`, `mariadb:12.3.4` được build ngoài VPS và nạp bằng `docker load`.

## Quy tắc bất biến

- **APP_KEY** phải là khóa của CSDL đang dùng (mã hóa `delivery_otps.code_encrypted`). Không `key:generate`.
- Không `down -v`, `migrate:fresh`, `db:seed`, `volume prune`.
- Trusted proxy: chỉ gateway `172.30.19.1` (ghim trong `compose.prod.yaml` và `realip.conf`). Đổi subnet thì đổi cả hai.
- Service account thật chỉ dùng với CSDL production: Firebase UID là `u_<id>`.

## Chạy

```sh
cd /opt/gofoody/production
docker compose up -d                      # db, app, web
docker compose --profile cutover up -d    # thêm queue, scheduler
docker compose ps
```

Sửa `.env` thì chạy lại `up -d` (entrypoint cache config khi khởi động).
Trước khi bật queue lần đầu: xem bảng `jobs`/`failed_jobs`.

## Kiểm tra riêng tư (khi còn bảo trì)

Trong `/etc/caddy/Caddyfile`, khối `gofoody.id.vn` thêm chốt cho loopback rồi truy cập qua SSH tunnel tới cổng 443:

```
@qa remote_ip 127.0.0.1 ::1
handle @qa {
	reverse_proxy 127.0.0.1:8081
}
handle {
	respond 503
}
```

`caddy validate --adapter caddyfile --config /etc/caddy/Caddyfile && systemctl reload caddy`

## Backup

VPS chỉ nhận khóa **công khai** `/opt/gofoody/backup-recipient.asc`. Owner giữ khóa riêng có passphrase và bản xuất phục hồi độc lập ngoài VPS, ngoài Git. Trên máy tin cậy, kiểm tra file xuất chỉ có một khóa công khai, fingerprint chính trùng với Owner và có khả năng mã hóa. Tạo `backup-recipient.asc.sha256` từ chính file đã kiểm tra theo định dạng `sha256sum backup-recipient.asc` (tên file tương đối, LF). Đặt hai file cạnh nhau trên VPS, root:root 600. Không tạo lại checksum từ một khóa bất kỳ trên VPS.

Script chỉ sao lưu DB. Kiểm tra hash khóa và danh tính DB trước khi dump. Dừng nếu còn ≤3 GiB hoặc file mã hóa vượt 512 MiB. Giữ 7 bản ngày và 4 mốc Chủ nhật theo giờ Việt Nam trong `daily/weekly` bằng hard link trên cùng filesystem. Bản tuần dùng chung dữ liệu với bản ngày, không phải bản sao độc lập. Chỉ xoay vòng tên `gofoody-a6-YYYYMMDD-HHMMSS.sql.gz.gpg` và checksum tương ứng. Sao lưu riêng cấu hình, APP_KEY và secrets đã mã hóa mỗi khi thay đổi.

Chạy tay trước. Chỉ bật timer sau khi đã kiểm tra SHA-256, giải mã và restore cô lập thành công, có bản đã xác minh ngoài VPS. `Persistent=true` có thể chạy bù khi bật timer.

```sh
/opt/gofoody/bin/backup.sh                    # chạy tay
# Sau khi đạt các điều kiện trên
systemctl enable --now gofoody-backup.timer   # 02:30 Asia/Ho_Chi_Minh
systemctl list-timers gofoody-backup.timer
```

Bản ngoài VPS thủ công: kéo đúng một cặp file `.gpg` và `.gpg.sha256` qua SSH đã xác minh, đối chiếu SHA-256 ở đích với nguồn. Timer trên VPS không tự đồng bộ ra ngoài.

## Restore (luôn vào đích cô lập trước)

```sh
docker run -d --name restore-test --network none -e MARIADB_ALLOW_EMPTY_ROOT_PASSWORD=1 -e MARIADB_DATABASE=gofoody \
  mariadb:12.3.4 --character-set-server=utf8mb4 --collation-server=utf8mb4_unicode_ci
gpg --decrypt gofoody-*.sql.gz.gpg | gunzip | docker exec -i restore-test mariadb gofoody
# so số bảng, số migration, số dòng; xong thì: docker rm -f -v restore-test
```

## Cutover

1. `backup.sh` (bản mới nhất; không dùng dump Windows cũ).
2. Đặt `MAIL_MAILER='smtp'`; `docker compose --profile cutover up -d`.
3. Thay `/etc/caddy/Caddyfile` bằng `deploy/Caddyfile`, validate, reload.
4. Đổi IPN URL trong portal VNPay sandbox.
5. Kiểm tra từ Internet: trang chủ, đăng nhập, API, chứng chỉ, IP client thật trong `sessions`.

## Rollback

1. Đặt lại `deploy/Caddyfile.maintenance`, reload (chặn request mới).
2. `docker compose stop queue scheduler app web` (giữ `db`).
3. Backup ngay trạng thái hiện tại.
4. Lỗi cấu hình/image: khôi phục file cấu hình hoặc image trước, khởi động lại trên cùng volume.
5. Lỗi dữ liệu: restore vào đích cô lập, đối chiếu các bản ghi phát sinh sau backup rồi mới quyết định. Không ghi đè volume production khi chưa đối chiếu.
6. Không chuyển về Windows/ngrok nếu production đã có dữ liệu mới.
