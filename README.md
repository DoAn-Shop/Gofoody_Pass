# GoFoody

GoFoody kết nối khách mua thực phẩm tươi, cửa hàng và người giao hàng. Khách đặt hàng trên Android, cửa hàng xử lý đơn và quản lý tồn kho theo lô trên web, shipper nhận việc và xác nhận giao hàng trong cùng ứng dụng Android. Laravel kiểm tra quyền, tính giá, phí giao hàng và giảm giá, đồng thời quản lý trạng thái đơn, thanh toán và tồn kho.

GoFoody đã được triển khai trên VPS và **nghiệm thu ngày 15/12/2026** với các giới hạn vận hành nêu trong phần [Phạm vi nghiệm thu](#phạm-vi-nghiệm-thu).

> [!IMPORTANT]
> Ứng dụng kết nối hệ thống Production. **VNPay đang dùng Sandbox**, chỉ phục vụ thanh toán thử nghiệm. Đơn thử vẫn được ghi vào cơ sở dữ liệu của hệ thống và có thể làm thay đổi tồn kho.

## Mục lục

- [Truy cập sản phẩm](#truy-cập-sản-phẩm)
- [Vai trò và chức năng](#vai-trò-và-chức-năng)
- [Kiến trúc Production](#kiến-trúc-production)
- [VNPay Sandbox](#vnpay-sandbox)
- [Triển khai và vận hành](#triển-khai-và-vận-hành)
- [Bảo mật, sao lưu và khôi phục](#bảo-mật-sao-lưu-và-khôi-phục)
- [Phạm vi nghiệm thu](#phạm-vi-nghiệm-thu)
- [Kho mã nguồn](#kho-mã-nguồn)
- [Phát triển và kiểm thử cục bộ](#phát-triển-và-kiểm-thử-cục-bộ)
- [Cấu hình tích hợp](#cấu-hình-tích-hợp)
- [Đóng gói APK](#đóng-gói-apk)

## Truy cập sản phẩm

| Điểm truy cập | Địa chỉ | Mục đích |
|---|---|---|
| Website | [gofoody.id.vn](https://gofoody.id.vn/) | Trang chào của hệ thống |
| Web quản trị | [Đăng nhập](https://gofoody.id.vn/admin/login) · [Tổng quan](https://gofoody.id.vn/admin) · [Đơn hàng](https://gofoody.id.vn/admin/orders) | Admin và Staff dùng chung cổng đăng nhập, nội dung theo quyền |
| REST API | `https://gofoody.id.vn/api/v1` | Địa chỉ gốc để ghép với đường dẫn API, ví dụ [danh mục](https://gofoody.id.vn/api/v1/categories) |
| Kiểm tra ứng dụng | [GET /up](https://gofoody.id.vn/up) | Kiểm tra Laravel có phản hồi |

### Sử dụng APK đã phát hành

1. Nhận APK Release đã ký từ đơn vị phát hành GoFoody. Cài đặt trên Android hoặc cập nhật bản đã cài bằng APK có cùng chữ ký. Tên gói là `vn.edu.tdmu.gofoody`.
2. Mở GoFoody khi có Internet. Customer có thể đăng ký hoặc đăng nhập. Shipper đăng nhập bằng tài khoản được cửa hàng phân quyền. Ứng dụng hiển thị giao diện tương ứng với vai trò.
3. Cho phép thông báo nếu muốn nhận cập nhật đơn hàng. Khi đặt hàng, kiểm tra địa chỉ, phí giao và tổng tiền trên màn hình Checkout.

**Customer và Shipper dùng chung một APK.** Không cần tự build, bật laptop, kết nối USB, chạy `adb reverse`, `php artisan serve`, Docker Local hay ngrok trên Windows. API và dịch vụ nhận thông báo thanh toán chạy trên VPS.

## Vai trò và chức năng

### Customer · Ứng dụng Android

- **Tài khoản** — Đăng ký, đăng nhập bằng mật khẩu hoặc Google, khôi phục mật khẩu bằng OTP qua email, chỉnh hồ sơ, ảnh đại diện và sổ địa chỉ.
- **Mua hàng** — Duyệt banner và danh mục, tìm kiếm, lọc và sắp xếp sản phẩm, xem chi tiết và đánh giá, lưu yêu thích, quản lý giỏ và mua lại từ đơn đã hoàn tất.
- **Checkout** — Chọn vị trí trên bản đồ, xem phí theo khoảng cách, áp dụng mã giảm tiền hàng và phí giao, xem trước tổng tiền, chọn COD hoặc VNPay Sandbox.
- **Sau đặt hàng** — Theo dõi đơn, hủy khi còn đủ điều kiện, mở mã QR và OTP giao hàng, xác nhận đã nhận hàng, đánh giá sản phẩm đã mua và theo dõi yêu cầu hỗ trợ, khiếu nại hoặc hoàn tiền.
- **Tương tác** — Đăng bài qua kiểm duyệt, thích, bình luận, báo cáo nội dung, theo dõi hạng thành viên, tham gia vòng quay và đố vui nhận mã giảm giá. Chat với cửa hàng bằng văn bản hoặc ảnh, nhận thông báo và hỏi trợ lý AI về món ăn, sản phẩm.

### Shipper · Ứng dụng Android

Xem đơn được phân công và thông tin giao hàng, nhận hàng tại cửa hàng, bắt đầu giao và cập nhật kết quả. **QR dùng để mở đúng đơn** trong phạm vi được phép. Shipper xác nhận giao thành công bằng **OTP của khách** hoặc báo giao thất bại kèm lý do. Shipper có thể cập nhật thông tin cá nhân và mật khẩu.

### Staff và Admin · Web quản trị

| Nghiệp vụ | Staff và Admin | Quyền bổ sung của Admin |
|---|---|---|
| Điều hành | Xem chỉ số trong ngày và việc cần xử lý, tìm và lọc đơn, xem chi tiết, in phiếu, chuyển trạng thái và phân công shipper | Xem biểu đồ 7 ngày, sản phẩm bán chạy, đơn theo trạng thái, lô sắp hết hạn và nhật ký thao tác |
| Hàng hóa | Xem sản phẩm, nhập và tra cứu lô, xem biến động kho | Quản lý danh mục, sản phẩm, hình ảnh, khóa, mở khóa, điều chỉnh và loại bỏ lô theo điều kiện nghiệp vụ |
| Hỗ trợ | Chat, xử lý yêu cầu theo đơn, mở yêu cầu hoàn tiền | Xác nhận hoàn tiền |
| Nội dung | Duyệt bài cộng đồng và xử lý báo cáo bài viết | Xử lý báo cáo đánh giá, quản lý banner, mã giảm giá và minigame |
| Tài khoản | Quản lý hồ sơ cá nhân | Mời, phân quyền, khóa hoặc quản lý tài khoản, cấu hình vị trí cửa hàng và phí giao hàng |

Ứng dụng hỗ trợ chuyển giữa các tài khoản đã đăng nhập và chọn giao diện sáng, tối hoặc theo hệ thống. Giao diện Customer có tiếng Việt và tiếng Anh. Shipper và web quản trị dùng tiếng Việt. Web quản trị có chế độ sáng và tối.

## Kiến trúc Production

```mermaid
flowchart TD
    Mobile["Flutter · Customer / Shipper"] -->|HTTPS · REST| Edge["Caddy · gofoody.id.vn"]
    Browser["Trình duyệt · Admin / Staff"] -->|HTTPS · /admin| Edge
    Edge --> Web["Nginx"]
    Web --> App["PHP-FPM · Laravel API và Blade"]
    App --> DB[("MariaDB · đơn hàng, kho, phiên, cache, jobs")]
    Worker["Queue worker"] --> DB
    Scheduler["Scheduler"] --> DB
    App --> Services["Cloudinary · AI · Google"]
    Worker --> Delivery["SMTP · Firebase / FCM"]
    App --> Firebase["Firebase Auth · Firestore"]
    Mobile <-->|Chat| Firebase
    Browser <-->|Chat| Firebase
    Mobile -->|WebView| Gateway["VNPay Sandbox"]
    Gateway -->|Return URL| Mobile
    Gateway -->|IPN HTTPS| Agent["ngrok trên VPS"]
    Agent --> Proxy["Caddy riêng · chỉ IPN trên loopback"]
    Proxy --> Web
```

Caddy công khai kết thúc TLS. Nginx phục vụ tài nguyên tĩnh và chuyển yêu cầu PHP tới Laravel. Ứng dụng và trình duyệt không truy cập trực tiếp MariaDB. Chat thời gian thực dùng Firestore với danh tính do backend cấp và quyền được kiểm tra bằng Firestore Rules.

### Công nghệ và phiên bản

| Thành phần | Cấu hình đã đối chiếu |
|---|---|
| Android | Ứng dụng `1.0.0+1` theo [pubspec.yaml](gofoody_app/pubspec.yaml). [pubspec.lock](gofoody_app/pubspec.lock) yêu cầu Flutter ≥ 3.47.0 và Dart ≥ 3.13.5, < 4.0.0. Riverpod 3.4.3, go_router 18.1.0, Dio 5.11.1, WebView và lưu trữ an toàn trên thiết bị |
| Backend | Laravel 13.46.0 và Sanctum 4.3.3 theo [composer.lock](gofoody_backend/composer.lock). Bản triển khai sử dụng PHP-FPM 8.4.28. Controller, Form Request, Service, Eloquent và enum tách phần tiếp nhận, kiểm tra và xử lý nghiệp vụ |
| Quản trị | Blade, CSS và JavaScript trong Laravel. Trang quản trị không cần bước build giao diện riêng. Vite và Tailwind phục vụ trang chào |
| Dữ liệu | MariaDB 12.3.4, một máy ghi. Session, cache và queue dùng database |
| Hạ tầng | Ubuntu 24.04 LTS trên VPS, Docker Compose, Caddy 2, Nginx từ image `nginx:1.30-alpine`, systemd cho dịch vụ trên máy chủ và lịch backup |
| Tích hợp | Google Sign-In, Firebase Auth, Firestore, FCM, Hosting cho QR và App Links, Cloudinary cho ảnh, MapTiler cho bản đồ, SMTP cho email, DeepSeek cho trợ lý AI với tùy chọn OpenAI |
| Thanh toán | COD và VNPay Sandbox 2.1.0. Agent ngrok 3.39.14 trên VPS chuyển IPN đến proxy riêng |

## VNPay Sandbox

### Hai đường trả kết quả

| Kênh | URL sử dụng trên Production | Vai trò |
|---|---|---|
| Return | `https://gofoody.id.vn/api/v1/payments/vnpay/return` | Đưa người dùng về ứng dụng. WebView có thể chặn điều hướng này, đóng màn hình và để ứng dụng gọi `GET /api/v1/orders/{id}/payment-status` để cập nhật trạng thái |
| IPN | `https://efficient-depict-chase.ngrok-free.dev/api/v1/payments/vnpay/ipn` | VNPay gửi kết quả trực tiếp đến backend qua endpoint ngrok đã đăng ký từ trước |

**Trạng thái thanh toán do backend xác nhận qua IPN.** Việc WebView quay lại ứng dụng hoặc IPN nhận HTTP 200 chưa đủ để kết luận đã thanh toán. Cần đối chiếu mã phản hồi nghiệp vụ, payment và đơn hàng.

VNPay gửi IPN đến endpoint ngrok trong bảng trên. Địa chỉ IPN trên tên miền chính trong [mẫu cấu hình Production](deploy/env.prod.example) là giá trị tham khảo cho lệnh kiểm tra cấu hình. Thay đổi `VNPAY_IPN_URL` hoặc Return URL không cập nhật địa chỉ IPN đã đăng ký với VNPay.

### Cờ tạo thanh toán

| Môi trường | `VNPAY_ENABLED` | `VNPAY_TXN_PREFIX` | Hành vi |
|---|---|---|---|
| Mẫu triển khai | `false` | `PRD` | Tắt tạo mới khi chuẩn bị triển khai |
| Production hiện tại | `true` | `PRD` | App, queue và scheduler cùng dùng cấu hình Sandbox đã kiểm tra |
| Local | `false` | Để trống | Chặn tạo thanh toán VNPay. Không dùng merchant hoặc endpoint Production |

Tiền tố `PRD` phân biệt lượt thanh toán mới của hệ thống đã triển khai với dữ liệu cũ. Cổng thanh toán vẫn là **Sandbox**. Khi tắt tạo mới, backend tiếp tục xử lý callback hợp lệ của các lượt đã phát sinh.

### Từ đặt hàng tới đối soát

1. [OrderService](gofoody_backend/app/Services/Order/OrderService.php) kiểm tra điều kiện đặt hàng, tính lại báo giá và giữ hàng theo lô, ưu tiên lô hết hạn sớm (FEFO). Đơn VNPay bắt đầu ở `pending_payment`.
2. [VnpayService](gofoody_backend/app/Services/Payment/VnpayService.php) kiểm tra cờ, merchant, phiên bản và URL. Mỗi lượt có reference gồm tiền tố, mã đơn và số lần thử. Số tiền gửi VNPay bằng số tiền VND nhân 100.
3. Khi có IPN, Laravel kiểm tra chữ ký HMAC-SHA512, merchant, reference, số tiền, mã giao dịch và cặp mã kết quả. Với đơn đang chờ hợp lệ, kết quả thành công chuyển thanh toán thành `paid`, đơn sang `pending_confirmation` và chốt lượng hàng đã giữ.
4. Khi callback khớp với kết quả đã ghi nhận, backend trả `02` mà không bán hàng lần nữa. Đối với giao dịch thành công, backend dùng `GET_LOCK` theo mã giao dịch, kiểm tra quyền giữ khóa trên cùng kết nối MariaDB và kết hợp với giao dịch cơ sở dữ liệu cùng khóa dòng để ngăn hai đơn cùng ghi nhận một mã. Phạm vi đã kiểm thử là **một máy ghi** với các luồng cùng tuân thủ cơ chế khóa.
5. Callback có chữ ký và merchant hợp lệ nhưng dữ liệu xung đột, không rõ kết quả hoặc thuộc reference cũ chưa xử lý được có thể được cách ly để đối soát. Trường hợp tiền về muộn sau khi đơn không còn chờ thanh toán cần được xử lý riêng.

Xem [mã phản hồi IPN](gofoody_backend/app/Enums/VnpayIpnResult.php). Ví dụ, `00` xác nhận xử lý thành công, `97` báo chữ ký không hợp lệ và `99` cần điều tra. Không sửa trạng thái trực tiếp trong cơ sở dữ liệu để xử lý chênh lệch.

## Triển khai và vận hành

Trên VPS, queue và scheduler chạy cùng ứng dụng Laravel. Kênh IPN hoạt động độc lập với máy phát triển. Xem [hướng dẫn triển khai chi tiết](deploy/README.md) để biết cách bố trí máy chủ, cấu hình, vận hành, bảo trì và phục hồi hệ thống.

### Dịch vụ trên VPS

Docker Compose dùng [cấu hình nền](compose.yaml), [cấu hình Production](deploy/compose.prod.yaml) và [cấu hình log Nginx](deploy/compose.vnpay-logging.yaml) theo thứ tự, với profile `cutover`. Các tệp bổ sung được bố trí như hướng dẫn trong `deploy/`.

| Dịch vụ | Trách nhiệm |
|---|---|
| `web` | Nginx chỉ được công bố trên loopback của VPS, nhận lưu lượng từ Caddy, chuyển PHP tới `app` |
| `app` | PHP-FPM chạy Laravel, cung cấp REST API và web quản trị |
| `queue` | Chạy `queue:work` để xử lý việc nền như thông báo đẩy, email và đồng bộ quyền Firebase |
| `scheduler` | Chạy một tiến trình `schedule:work` cho một cơ sở dữ liệu |
| `db` | MariaDB trên mạng nội bộ Docker, dữ liệu nằm trên volume riêng |

Ba dịch vụ PHP dùng chung image ứng dụng và volume `storage`. [Entrypoint](docker/entrypoint.sh) tạo cache cấu hình và route lúc khởi động. Khi thay đổi cấu hình đã được duyệt, phải kiểm tra giá trị có hiệu lực trên cả ba tiến trình. Chỉ sửa file môi trường chưa làm thay đổi cấu hình đã nạp.

[Lịch Laravel](gofoody_backend/routes/console.php) dùng múi giờ mặc định `Asia/Ho_Chi_Minh`.

| Chu kỳ | Tác vụ |
|---|---|
| Mỗi phút | Giải phóng đơn chờ thanh toán hết hạn, kết thúc lượt minigame quá hạn, đồng bộ bảo mật tài khoản |
| Mỗi 5 phút | Tự hoàn thành đơn đã giao đủ điều kiện kể từ mốc kích hoạt |
| Mỗi giờ | Thử lại việc dọn dữ liệu tài khoản đã xóa |
| Hằng ngày | 00:05 xử lý lô hết hạn, 03:00 dọn bản ghi theo chính sách model, 03:10 dọn token Sanctum hết hạn |

### HTTPS và kênh IPN

[Caddy công khai](deploy/Caddyfile) phục vụ HTTPS trên domain chính. [Agent ngrok](deploy/gofoody-ngrok.service) chuyển yêu cầu từ endpoint đã đăng ký với VNPay đến [proxy IPN](deploy/gofoody-vnpay-proxy.service) chạy trên `127.0.0.1:9181`. [Quy tắc proxy](deploy/Caddyfile.vnpay-ipn) chỉ chấp nhận đúng host, phương thức GET, đường dẫn IPN và query không rỗng. Proxy giữ query, thiết lập lại các header chuyển tiếp và đưa request vào Nginx. Các đường dẫn quản trị, API khác và Return không đi qua kênh này.

Hai dịch vụ systemd được bật khi khởi động máy, có điều kiện kích hoạt và chính sách `Restart=on-failure` với giới hạn thử lại. Agent tắt inspection và pooling. **Chỉ chạy một agent cho endpoint này trên VPS.** Không mở lại tunnel cùng tên trên máy phát triển.

### Kiểm tra sau triển khai

- Kiểm tra HTTPS, trang chủ, `/up`, `/api/v1/categories` và phản hồi yêu cầu đăng nhập ở API được bảo vệ.
- Kiểm tra health của DB, PHP-FPM, web, trạng thái worker, scheduler, số lần khởi động lại, job lỗi, bộ nhớ, dung lượng đĩa và inode.
- Kiểm tra riêng agent, proxy và phản hồi IPN. Một dịch vụ ở trạng thái `active` chưa bảo đảm thông suốt từ VNPay tới Laravel.
- Khi có sai lệch thanh toán, tạm dừng tạo mới theo quy trình vận hành, giữ đường nhận callback và đối chiếu các giao dịch đang chờ trước khi quyết định phục hồi.

## Bảo mật, sao lưu và khôi phục

### Phân quyền và dữ liệu nhạy cảm

- Laravel kiểm tra phiên hoặc token Sanctum, trạng thái tài khoản, vai trò và quyền trên từng tài nguyên. Backend tính tiền và quyết định các chuyển trạng thái hợp lệ.
- Quyền chat Firebase đồng bộ qua queue. Khi có lỗi, `accounts:security-sync` thử lại mỗi phút. Phiên chat đã cấp có thể còn hiệu lực trong thời gian chờ đồng bộ.
- Giữ `APP_DEBUG=false` trên Production. Không đưa mật khẩu, thông tin merchant, khóa ký Android, service account, token, bản sao dữ liệu, log hoặc file môi trường thật vào Git. Mọi giá trị nhúng vào APK đều có thể bị trích xuất.
- [Access log Nginx](deploy/nginx-vnpay-logging.conf) chỉ ghi các trường đã chọn như nhóm route, phương thức, mã HTTP, thời gian và ID yêu cầu. Không sao chép query thanh toán, OTP hay thông tin khách hàng vào tài liệu hoặc báo lỗi công khai.

### Sao lưu và phục hồi

| Lớp bảo vệ | Phạm vi |
|---|---|
| Backup DB trên VPS | [Timer systemd](deploy/gofoody-backup.timer) lúc 02:30 giờ Việt Nam, độc lập với scheduler Laravel. [Script backup](deploy/backup.sh) tạo dump nhất quán cho InnoDB, nén, mã hóa GPG bằng khóa công khai và kiểm tra SHA-256. Giữ 7 bản ngày và 4 mốc Chủ nhật bằng liên kết cứng trên cùng hệ thống tệp |
| Cấu hình phục hồi | Sao lưu mã hóa riêng khi cấu hình thay đổi. Bộ sao lưu sau triển khai bao gồm cấu hình ứng dụng, Compose, Nginx, Caddy, ngrok, proxy IPN và systemd. Giữ khóa giải mã ngoài VPS và bảo vệ riêng bản xuất khóa |
| Ngoài VPS | Tải thủ công các bản mã hóa và checksum lên Google Drive giới hạn quyền. Đã tải lại và đối chiếu hash. Chưa tự động đồng bộ offsite |
| Đối soát | Journal nằm trên volume dùng chung, trong vùng lưu trữ riêng của Laravel. Theo dõi lỗi ghi, callback cách ly, mã `99` và dung lượng. Khi phát sinh journal, sao lưu riêng dưới khóa đọc chung, mã hóa và kiểm tra bản ngoài VPS |

Trước khi phục hồi, kiểm tra checksum, giải mã trong môi trường kiểm soát và thử khôi phục vào cơ sở dữ liệu **cô lập**. Đối chiếu schema, migration, ràng buộc, số dòng và dữ liệu phát sinh sau mốc backup. Giữ đúng khóa ứng dụng tương ứng với dữ liệu mã hóa. Không khởi tạo lại khóa, chạy seed hoặc ghi đè DB đang phục vụ.

## Phạm vi nghiệm thu

| Hạng mục | Kết quả nghiệm thu ngày 15/12/2026 |
|---|---|
| Triển khai và vận hành Production | Môi trường Local được tách riêng. Bản đã kiểm thử chạy trên VPS với VNPay Sandbox và kênh nhận IPN qua ngrok |
| Customer | Đã đối chiếu luồng thanh toán VNPay Sandbox từ APK đến khi backend nhận IPN và cập nhật đơn. Số tiền, trạng thái thanh toán, đơn hàng và tồn kho nhất quán. Đơn thử không dùng mã giảm giá |
| Admin và Staff | Kiểm tra giao diện trên cùng đơn VNPay thành công |
| COD | Đã kiểm tra thành công bước xem trước đơn hàng tại Checkout. Chưa nghiệm thu toàn bộ quy trình COD trên phiên bản Production hiện tại |
| Sao lưu và khôi phục | Đã thử khôi phục bộ sao lưu ban đầu trên MariaDB cô lập. Đã kiểm tra cả hai bộ sao lưu ngoài VPS trước và sau triển khai. Bộ sau triển khai giải mã thành công, đọc được 55 bảng và 25 mục cấu hình. Cả 24 mã SHA-256 trong gói cấu hình đều khớp |

**Giới hạn kỹ thuật và vận hành**

- Phạm vi nghiệm thu thanh toán VNPay chỉ bao gồm Sandbox. Thanh toán tiền thật chưa được nghiệm thu. Chưa kiểm chứng đầy đủ các tình huống hoàn tiền hoặc tiền về muộn.
- Một số giao dịch trước đây vẫn cần đối soát với nhà cung cấp. Truy vấn QueryDR từng trả HTTP 403. Việc cách ly callback để đối soát không xác nhận kết quả giao dịch phía nhà cung cấp.
- Backend kiểm tra chữ ký lúc nhận IPN và không giữ chữ ký gốc trong dữ liệu phản hồi đã lưu. Vì vậy không thể kiểm lại HMAC độc lập từ bản ghi đó.
- Kiểm thử đồng thời chưa bao phủ nhiều máy ghi, chuyển đổi máy chủ khi gặp sự cố hoặc mất kết nối khi chưa rõ kết quả commit.
- Chưa thử khôi phục toàn bộ hệ thống từ bộ sao lưu sau triển khai. Chưa có nhật ký đối soát (journal) thực tế để kiểm tra khôi phục. Việc giám sát và sao lưu nhật ký này vẫn thực hiện thủ công.

## Kho mã nguồn

| Repository | Mục đích |
|---|---|
| [DoAn-Shop/Gofoody_Pass](https://github.com/DoAn-Shop/Gofoody_Pass) | Release, chứa mã ứng dụng, backend và tài liệu triển khai tương ứng bản nghiệm thu |
| [DoAn-Shop/Gofoody](https://github.com/DoAn-Shop/Gofoody) | Development, dùng để phát triển và kiểm thử cục bộ. Các thay đổi và cấu hình phát hành được quản lý riêng |

### Cấu trúc chính của Release

```text
.
├── README.md
├── .dockerignore
├── compose.yaml                 # Nền cho Compose, mặc định dùng cục bộ
├── docker/                      # Dockerfile, entrypoint, Nginx, PHP và mẫu app.env
├── deploy/                      # Tài liệu vận hành và cấu hình Production
│   ├── README.md
│   ├── compose.prod.yaml
│   ├── compose.vnpay-logging.yaml
│   ├── env.prod.example
│   ├── Caddyfile, Caddyfile.maintenance, Caddyfile.vnpay-ipn
│   ├── realip.conf, fastcgi_params, nginx-*.conf
│   ├── ngrok.vnpay.example.yml, gofoody-ngrok.service
│   ├── gofoody-vnpay-proxy.service
│   └── backup.sh, gofoody-backup.service, gofoody-backup.timer
├── gofoody_backend/
│   ├── app/
│   │   ├── Console/Commands/    # Artisan và tác vụ vận hành
│   │   ├── Http/                # Controllers, Middleware, Requests, Resources
│   │   ├── Services/            # Đơn, kho, thanh toán, vận chuyển và tích hợp
│   │   ├── Models/, Enums/, Exceptions/, Support/
│   │   └── Jobs/, Mail/, Providers/
│   ├── bootstrap/, config/, lang/
│   ├── database/                # Migrations, factories và seeders
│   ├── public/                  # CSS, JavaScript và font
│   ├── resources/views/         # Blade cho quản trị và trang chào
│   ├── routes/                  # api.php, web.php, console.php
│   └── artisan, composer.json, composer.lock
├── gofoody_app/
│   ├── android/                 # Gradle, manifest, quyền và App Links
│   ├── assets/, env/            # Tài nguyên và mẫu cấu hình build
│   ├── lib/
│   │   ├── main.dart, app.dart
│   │   ├── core/                # Cấu hình, mạng, phiên, router, ngôn ngữ và theme
│   │   └── features/            # Tài khoản, mua hàng, giao hàng, chat và cộng đồng
│   └── pubspec.yaml, pubspec.lock
├── firebase/
│   ├── firebase.json, firestore.rules, firestore.indexes.json
│   ├── hosting/                 # Trang mở đơn và xác minh Android App Links
│   └── package.json, package-lock.json
└── postman/
    └── GoFoody.postman_collection.json
```

Các điểm bắt đầu khi đọc mã là [API di động](gofoody_backend/routes/api.php), [route web](gofoody_backend/routes/web.php), [dịch vụ nghiệp vụ](gofoody_backend/app/Services), [tính năng Flutter](gofoody_app/lib/features) và [quyền truy cập Firestore](firebase/firestore.rules).

## Phát triển và kiểm thử cục bộ

> [!WARNING]
> Các bước còn lại dành cho người phát triển trên **bản sao riêng và DB thử nghiệm mới**. Không chạy trên VPS hiện hữu hoặc kết nối tới dữ liệu, merchant, Firebase hay SMTP của Production. Nếu cấu hình Local còn dùng chung thông tin tích hợp với Production, hãy tách riêng các cấu hình đó trước khi khởi động.

Ví dụ dùng PowerShell từ thư mục gốc của bản sao Release. Chọn **một** trong hai cách chạy backend. Mở terminal mới tại thư mục gốc khi chuyển sang phần Flutter hoặc Firebase.

| | PHP trực tiếp | Docker Compose cục bộ |
|---|---|---|
| Yêu cầu | PHP 8.4 từ 8.4.1, Composer 2, MariaDB | Docker Engine và Compose v2 trở lên, Linux containers |
| Cấu hình riêng | `gofoody_backend/.env` | `docker/app.env` |
| API | `http://127.0.0.1:8000/api/v1` | `http://127.0.0.1:8080/api/v1` |
| Web quản trị | `http://127.0.0.1:8000/admin/login` | `http://localhost:8080/admin/login` |

### Cách 1 · PHP và MariaDB

Cài PHP với `pdo_mysql`, `curl`, `mbstring`, `openssl`, `sodium`, `intl` và các extension theo Composer. Kiểm tra phiên bản PHP CLI và yêu cầu từ lockfile trước khi tiếp tục.

```powershell
Set-Location gofoody_backend
if (Test-Path .env) { throw "Đã có .env. Kiểm tra cấu hình hiện hữu trước khi tiếp tục." }
Copy-Item .env.example .env
composer install
composer check-platform-reqs
```

1. Tạo DB rỗng trên MariaDB với `utf8mb4` và tài khoản chỉ có quyền trên DB thử nghiệm đó.
2. Dùng [mẫu Laravel](gofoody_backend/.env.example), thay placeholder `{{...}}` của các dịch vụ sử dụng. Đặt `APP_ENV=local`, `APP_URL=http://127.0.0.1:8000`, `DB_CONNECTION=mariadb`. Kiểm tra `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` và `DB_PASSWORD`. Đặt rõ `VNPAY_ENABLED=false`. Để trống thông tin merchant.
3. Giữ session, queue và cache dùng database. Nếu cần dữ liệu mẫu, đặt `SEED_DEFAULT_PASSWORD` riêng cho môi trường thử, ít nhất 8 ký tự.

Chỉ với cấu hình mới, tạo khóa một lần và khởi tạo schema.

```powershell
php artisan config:clear
php artisan key:generate
php artisan migrate
```

Tùy chọn cho DB thử nghiệm mới, chạy từng lệnh theo nhu cầu.

```powershell
php artisan db:seed
php artisan db:seed --class=MinigameSeeder
php artisan orders:auto-complete-activate
```

[DatabaseSeeder](gofoody_backend/database/seeders/DatabaseSeeder.php) tạo tài khoản, địa chỉ, danh mục, đơn vị tính, cấu hình, sản phẩm và lô. Lệnh từ chối môi trường Production, mật khẩu mẫu chưa hợp lệ hoặc bảng người dùng đã có dữ liệu. Tài khoản mẫu có dạng `<login>@gofoody.test`, xem [UserSeeder](gofoody_backend/database/seeders/UserSeeder.php). Lệnh cuối ghi mốc tự hoàn thành đơn đã giao, chạy lại không dời mốc.

Mở ba terminal trong `gofoody_backend`, mỗi terminal chạy một dòng.

```powershell
php artisan serve --host=127.0.0.1 --port=8000
php artisan queue:work --tries=3
php artisan schedule:work
```

Sau khi sửa cấu hình Local, chạy `php artisan config:clear` và khởi động lại các tiến trình Local liên quan. Nếu PHP trên Windows báo lỗi chứng chỉ, kiểm tra `php --ini`, cấu hình `curl.cainfo` và `openssl.cafile` trỏ đến gói CA tin cậy. Giữ kiểm tra TLS. Nếu muốn biên dịch tài nguyên trang chào, chạy `npm install` rồi `npm run build` trong backend.

### Cách 2 · Docker Compose trên máy phát triển

Dùng [mẫu Docker](docker/app.env.example) trên máy có Docker Desktop hoặc Docker Engine. Các lệnh dưới đây sử dụng tên project riêng `gofoody-dev` để tách volume khỏi stack Release. Dùng cùng tên project cho toàn bộ vòng đời môi trường này. Tên image trong Compose vẫn cố định, vì vậy hãy dùng Docker context phát triển riêng nếu máy đang giữ image phát hành.

```powershell
if (Test-Path docker/app.env) { throw "Đã có docker/app.env. Không ghi đè." }
Copy-Item docker/app.env.example docker/app.env
```

**Mẫu Docker đặt sẵn `APP_ENV=production`.** Đổi thành `local` trong bản sao trước khi chạy. Đặt `VNPAY_ENABLED=false`, tên DB, tài khoản, mật khẩu thử nghiệm và `APP_URL` đúng cổng. Nếu dùng Firebase, `FIREBASE_CREDENTIALS_FILE` trỏ đến service account riêng của dự án thử nghiệm.

```powershell
docker compose -p gofoody-dev --env-file docker/app.env build
docker compose -p gofoody-dev --env-file docker/app.env run --rm --no-deps --entrypoint php app artisan key:generate --show
```

Trong terminal riêng tư, lưu khóa mới vào `APP_KEY` của `docker/app.env` cho DB mới. Không chia sẻ đầu ra. Sau đó khởi tạo và chạy dịch vụ.

```powershell
docker compose -p gofoody-dev --env-file docker/app.env run --rm app php artisan migrate
# Tùy chọn sau khi đã đặt SEED_DEFAULT_PASSWORD cho DB thử nghiệm rỗng
docker compose -p gofoody-dev --env-file docker/app.env run --rm app php artisan db:seed
docker compose -p gofoody-dev --env-file docker/app.env up -d
docker compose -p gofoody-dev --env-file docker/app.env ps
```

- Chạy các lệnh Artisan tùy chọn khác bằng `docker compose -p gofoody-dev --env-file docker/app.env exec app php artisan <lệnh>`.
- Theo dõi bằng `docker compose -p gofoody-dev --env-file docker/app.env logs -f app queue scheduler web`. Không chia sẻ log chưa lọc.
- Khi thay đổi source, build lại image Local trước khi chạy lại `up -d`. Khi đổi cổng, cập nhật cả `HTTP_PORT`, `APP_URL` và cấu hình Flutter.
- Dừng bằng `docker compose -p gofoody-dev --env-file docker/app.env down` để giữ volume. Tài khoản MariaDB ban đầu được khởi tạo khi tạo volume DB. Đổi biến khởi tạo không tự đổi mật khẩu trong DB đã có.

### Chạy Flutter cho Android

Cài Flutter và Dart phù hợp lockfile, Android SDK và JDK tương thích với Gradle. Cấu hình Android sử dụng mức tương thích Java 17. Chạy `flutter doctor` để kiểm tra môi trường. Các mẫu trong [env](gofoody_app/env) dành cho các đích sau.

| Mẫu → bản cục bộ | `API_BASE_URL` với PHP trực tiếp |
|---|---|
| `dev.example.json` → `dev.json` | `http://10.0.2.2:8000/api/v1` trên Android Emulator |
| `phone.example.json` → `phone.json` | `http://127.0.0.1:8000/api/v1` trên điện thoại kết nối USB |
| `release.example.json` → `release.json` | `https://gofoody.id.vn/api/v1` cho bản phát hành được phép |

Sao chép mẫu tương ứng nếu chưa có cấu hình riêng, ví dụ `Copy-Item env/dev.example.json env/dev.json` trong `gofoody_app`. Điền các biến tích hợp trước khi chạy. Với Docker Local, thay `8000` bằng `8080` trong URL và lệnh chuyển tiếp cổng.

```powershell
Set-Location gofoody_app
flutter pub get
flutter run --dart-define-from-file=env/dev.json
```

Nếu dùng điện thoại thật để phát triển, bật USB debugging tạm thời và chạy các lệnh sau trong `gofoody_app` thay cho lệnh chạy máy ảo.

```powershell
adb devices
adb reverse tcp:8000 tcp:8000
flutter run --dart-define-from-file=env/phone.json
adb reverse --remove tcp:8000
```

Sau khi kết thúc phiên debug, gỡ chuyển tiếp cổng và tắt USB debugging. Biến `GOFOODY_ACCOUNT_SWITCHING` mặc định là `true`. Có thể đặt thành `false` khi build để tắt chuyển tài khoản.

### Kiểm tra REST API

Import [collection Postman](postman/GoFoody.postman_collection.json), đặt `base_url` theo API Local và điền `login`, `demo_password` ở giá trị cục bộ. Đăng nhập để lấy token dùng cho các request tiếp theo. Không xuất collection kèm token hoặc mật khẩu. Web quản trị dùng phiên đăng nhập web riêng.

## Cấu hình tích hợp

Các biến backend nằm trong cấu hình riêng của môi trường. Flutter đọc biến khi build. Dùng dự án thử nghiệm riêng cho Local, kể cả khi tài khoản thử có cùng ID với dữ liệu trên VPS.

### Firebase, chat và liên kết đơn hàng

1. Tạo dự án Firebase thử nghiệm, khai báo ứng dụng Android `vn.edu.tdmu.gofoody` và dấu vân tay SHA-1, SHA-256 của khóa ký dùng cho bản thử. Cấu hình Authentication, Firestore, Cloud Messaging và Hosting.
2. Backend dùng `FIREBASE_PROJECT_ID`, `FIREBASE_CREDENTIALS` và các biến `FIREBASE_WEB_API_KEY`, `FIREBASE_WEB_APP_ID`, `FIREBASE_MESSAGING_SENDER_ID`. Service account chỉ dành cho backend. Laravel cấp custom token để client kết nối Firebase.
3. Flutter cần `FIREBASE_API_KEY`, `FIREBASE_APP_ID`, `FIREBASE_MESSAGING_SENDER_ID` và `FIREBASE_PROJECT_ID`. Kiểm tra các giá trị cùng thuộc dự án thử nghiệm.
4. Đối chiếu `QR_BASE_URL`, host trong [AndroidManifest.xml](gofoody_app/android/app/src/main/AndroidManifest.xml), [assetlinks.json](firebase/hosting/.well-known/assetlinks.json) và trang [mở đơn](firebase/hosting/o/index.html). Khi dùng host hoặc khóa ký khác, cấu hình lại App Links tương ứng.
5. Dùng Node.js và npm tương thích với [Firebase CLI của dự án](firebase/package.json). Chỉ triển khai Rules, indexes và Hosting lên **dự án thử nghiệm của bạn** sau khi kiểm tra đúng project ID và các quy tắc ảnh chat.

```powershell
Set-Location firebase
npm ci
npx firebase login
npx firebase use --add
npx firebase use
# Chỉ chạy sau khi đã xác nhận đúng dự án thử nghiệm
npx firebase deploy --only "firestore:rules,firestore:indexes,hosting"
```

### Đăng nhập Google và bản đồ

- **Google Sign-In** — Tạo OAuth client Android theo tên gói và SHA-1 của khóa ký. Web client ID trong cùng dự án dùng cho `GOOGLE_CLIENT_ID` ở backend và `GOOGLE_SERVER_CLIENT_ID` trong Flutter. Laravel kiểm tra danh tính trước khi cấp phiên ứng dụng.
- **MapTiler** — Đặt `MAPTILER_KEY` trong cấu hình Flutter, giới hạn quyền sử dụng khóa theo ứng dụng và giữ thông tin ghi công MapTiler, OpenStreetMap trên bản đồ. Dùng màn hình địa chỉ để chọn vị trí giao hàng.

### Ảnh, AI và email

| Dịch vụ | Cấu hình và lưu ý |
|---|---|
| Cloudinary | Backend nhận ảnh và dùng `CLOUDINARY_CLOUD_NAME`, `CLOUDINARY_API_KEY`, `CLOUDINARY_API_SECRET`, `CLOUDINARY_FOLDER`. Khi đổi nơi lưu ảnh chat, cập nhật `chatCloud()` và `chatRoot()` trong Firestore Rules của môi trường tương ứng |
| Chatbot | Chọn `AI_PROVIDER=deepseek` hoặc `openai`. Đặt các biến có tiền tố `DEEPSEEK_` hoặc `OPENAI_` cho API key, URL và model, cùng `AI_TIMEOUT_SECONDS`. Ứng dụng chỉ gọi backend. Không tự đổi nhà cung cấp khi có lỗi |
| Email | Cấu hình `MAIL_MAILER=smtp` và các biến `MAIL_*` cho OTP khôi phục mật khẩu, thư mời và liên kết tài khoản. Local có thể dùng `MAIL_MAILER=log` với dữ liệu giả. Chế độ này không gửi thư và log có thể chứa OTP hoặc liên kết riêng tư |

### Kiểm tra cấu hình trên môi trường thử

| Lệnh trong `gofoody_backend` | Tác động |
|---|---|
| `php artisan firebase:check` | Ký custom token và gọi Google Auth API |
| `php artisan cloudinary:check` | Tải lên rồi xóa một ảnh thử 1×1 |
| `php artisan vnpay:check` | Kiểm tra cấu hình URL và tự kiểm tra chữ ký với cấu hình thử riêng. Không chứng minh endpoint đã đăng ký hay thanh toán thành công |

Không dùng thông tin merchant Production để làm cho kiểm tra Local thành công. Các công cụ thay đổi trạng thái thử như `order:staff` chỉ dành cho dữ liệu Local cô lập. Không gửi lại IPN thật để kiểm tra cấu hình.

## Đóng gói APK

Chỉ thực hiện khi chuẩn bị **bản phát hành mới**. Người đang dùng APK đã phát hành có thể bỏ qua mục này.

1. Chuẩn bị keystore và cấu hình ký riêng theo [Gradle Android](gofoody_app/android/app/build.gradle.kts). File `android/key.properties` trong dự án Flutter cần các thuộc tính `storeFile`, `storePassword`, `keyAlias` và `keyPassword`. Đường dẫn keystore có thể là tuyệt đối hoặc tương đối với thư mục `android/app`. Build Release dừng nếu thiếu cấu hình ký.
2. Tạo `env/release.json` từ [mẫu Release](gofoody_app/env/release.example.json). Kiểm tra API HTTPS, cấu hình Firebase, Google Sign-In và MapTiler. Không đặt khóa bí mật phía máy chủ trong file này.
3. Trong thư mục `gofoody_app`, chạy các lệnh sau khi đã được phép phát hành.

```powershell
flutter pub get
flutter build apk --release --dart-define-from-file=env/release.json
```

APK đầu ra nằm tại `build/app/outputs/flutter-apk/app-release.apk` trong dự án Flutter. Duy trì khóa ký tương thích để Android có thể cập nhật bản đã cài. Có thể kiểm tra dấu vân tay bằng `.\gradlew signingReport` trong `gofoody_app/android`. Đối chiếu SHA-1 với OAuth Android và SHA-256 với App Links trước khi phân phối.
