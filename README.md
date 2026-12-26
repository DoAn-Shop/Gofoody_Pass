# GoFoody

GoFoody là ứng dụng bán thực phẩm cho một cửa hàng. Khách có thể hỏi **Bếp AI** cách nấu một món, chọn nguyên liệu còn bán và đặt giao tận nơi. Cửa hàng quản lý hàng theo lô trên web. Khách hàng và người giao hàng dùng chung ứng dụng Android với giao diện riêng theo vai trò.

**[Tải GoFoody cho Android · 1.0.2+3](https://gofoody.id.vn/downloads/GoFoody-1.0.2-3.apk)** · [Trang chủ](https://gofoody.id.vn/) · [Đăng nhập quản trị](https://gofoody.id.vn/admin/login)

> [!IMPORTANT]
> APK phát hành kết nối với hệ thống đang hoạt động. Đặt đơn sẽ giữ hàng trong kho và chuyển khoản BIDV qua VietQR là giao dịch tiền thật. Để thử luồng đặt hàng với dữ liệu mẫu, hãy dùng [môi trường cục bộ](#phát-triển-và-kiểm-thử-cục-bộ) và chọn COD.

## Mục lục

- [Truy cập sản phẩm](#truy-cập-sản-phẩm)
- [Vai trò và chức năng](#vai-trò-và-chức-năng)
- [Đặt hàng và thanh toán](#đặt-hàng-và-thanh-toán)
- [Phạm vi nghiệm thu](#phạm-vi-nghiệm-thu)
- [Kiến trúc hệ thống](#kiến-trúc-hệ-thống)
- [Triển khai và vận hành](#triển-khai-và-vận-hành)
- [Kho mã nguồn](#kho-mã-nguồn)
- [Phát triển và kiểm thử cục bộ](#phát-triển-và-kiểm-thử-cục-bộ)
- [Cấu hình tích hợp](#cấu-hình-tích-hợp)
- [Đóng gói APK](#đóng-gói-apk)

## Truy cập sản phẩm

| Đối tượng | Cách sử dụng |
|---|---|
| Khách hàng | Cài APK từ trang chủ, đăng ký hoặc đăng nhập. Có thể xem danh mục trước khi đăng nhập. |
| Người giao hàng | Đăng nhập cùng APK bằng tài khoản được cửa hàng phân quyền để xem đơn được giao. |
| Nhân viên và quản trị viên | Đăng nhập trên web để mở [đơn hàng](https://gofoody.id.vn/admin/orders) và [đối soát thanh toán](https://gofoody.id.vn/admin/sepay-receipts). |
| Nhà phát triển | API gốc `https://gofoody.id.vn/api/v1`. Có thể xem [sản phẩm](https://gofoody.id.vn/api/v1/products), [thiết lập công khai](https://gofoody.id.vn/api/v1/settings/public) và [trạng thái ứng dụng](https://gofoody.id.vn/up). |

Ứng dụng có tên gói `vn.edu.tdmu.gofoody`. Khi cập nhật, dùng APK có cùng chữ ký với bản đã cài. Bản phát hành kết nối trực tiếp tới VPS qua Internet.

<details>
<summary>Kiểm tra tệp APK 1.0.2+3 đã tải bằng PowerShell</summary>

Trong thư mục chứa tệp, chạy lệnh sau và đối chiếu với mã SHA-256 của bản đã nghiệm thu.

```powershell
Get-FileHash -LiteralPath .\GoFoody-1.0.2-3.apk -Algorithm SHA256
```

```text
ba477043a18d53b767528911f5db11b6ad7c51cc47c1b4c079e2ea84c92eb5c4
```

</details>

## Vai trò và chức năng

### Khách hàng trên Android

- **Tài khoản** — Đăng ký, đăng nhập bằng mật khẩu hoặc Google, khôi phục mật khẩu bằng OTP qua email, cập nhật hồ sơ và quản lý địa chỉ.
- **Mua hàng** — Tìm kiếm, lọc, xem đánh giá, lưu yêu thích, thêm vào giỏ và mua lại từ đơn đã hoàn thành.
- **Bếp AI** — Hỏi món theo khẩu phần, ngân sách và nguyên liệu đã có. Khách xem công thức, chọn sản phẩm phù hợp và nhận biết nguyên liệu còn thiếu.
- **Đặt hàng** — Chọn địa chỉ trên bản đồ, xem phí theo khoảng cách, áp dụng riêng mã giảm tiền hàng và phí giao, kiểm tra tổng tiền rồi chọn COD hoặc BIDV (VietQR).
- **Sau đặt hàng** — Theo dõi đơn, hủy khi đủ điều kiện, xem QR và OTP giao hàng, xác nhận đã nhận hàng, đánh giá và gửi yêu cầu hỗ trợ.
- **Tương tác** — Trao đổi bằng tin nhắn hoặc ảnh với cửa hàng, nhận thông báo, đăng và bình luận bài viết, theo dõi hạng thành viên và tham gia minigame nhận mã giảm giá.

### Người giao hàng trên Android

Người giao chỉ xử lý đơn được phân công. Mã QR giao hàng giúp mở đúng đơn. Khi bàn giao, người giao nhập OTP của khách và xác nhận số tiền đã thu nếu là đơn COD. Nếu giao thất bại, người giao ghi rõ lý do để cửa hàng xử lý.

### Nhân viên và quản trị viên trên web

| Nghiệp vụ | Staff và Admin | Quyền bổ sung của Admin |
|---|---|---|
| Điều hành | Xem chỉ số trong ngày, tìm đơn, in phiếu, cập nhật trạng thái và phân công người giao | Xem biểu đồ doanh thu 7 ngày và 12 tháng, sản phẩm bán chạy, lô sắp hết hạn và nhật ký thao tác |
| Đối soát SePay | Tra cứu biên nhận, liên kết với đơn và ghi chú khi cần tra soát | Xác nhận khoản thanh toán hoặc kết luận cách xử lý chênh lệch |
| Hàng hóa | Xem sản phẩm, nhập và tra cứu lô, xem biến động kho | Quản lý danh mục, sản phẩm, hình ảnh, khóa, mở khóa, điều chỉnh và loại bỏ lô theo điều kiện nghiệp vụ |
| Hỗ trợ | Chat, xử lý yêu cầu theo đơn, mở yêu cầu hoàn tiền | Xác nhận hoàn tiền |
| Nội dung | Duyệt bài cộng đồng và xử lý báo cáo bài viết | Xử lý báo cáo đánh giá, quản lý banner, mã giảm giá và minigame |
| Tài khoản | Quản lý hồ sơ cá nhân | Mời, phân quyền, khóa hoặc quản lý tài khoản, cấu hình vị trí cửa hàng và phí giao hàng |

Khách hàng có thể chọn tiếng Việt hoặc tiếng Anh. Giao diện giao hàng và quản trị dùng tiếng Việt. Ứng dụng hỗ trợ chuyển tài khoản và chọn giao diện sáng, tối hoặc theo hệ thống.

## Đặt hàng và thanh toán

[OrderService](gofoody_backend/app/Services/Order/OrderService.php) tính lại giá, phí giao và ưu đãi khi khách xác nhận đặt đơn. Hàng được giữ theo lô, ưu tiên lô đủ điều kiện bán có hạn sử dụng gần nhất (FEFO). Nếu một lô không đủ hàng, hệ thống có thể phân bổ từ nhiều lô.

| Mốc xử lý | Tiền mặt khi nhận hàng (COD) | Chuyển khoản BIDV qua VietQR |
|---|---|---|
| Sau khi đặt | Chờ cửa hàng xác nhận | Chờ thanh toán |
| Chuyển hàng đã giữ sang đã bán | Khi cửa hàng xác nhận đơn | Khi khoản chuyển khớp với đơn đang chờ thanh toán |
| Ghi nhận đã thanh toán | Khi người giao xác nhận thu tiền và bàn giao thành công bằng OTP | Khi máy chủ xác nhận giao dịch qua SePay |
| Khi giao hàng | Thu đúng số tiền hiển thị trên đơn | Không thu thêm tiền cho đơn đã thanh toán |

**Đã thanh toán** và **Hoàn thành** là hai trạng thái khác nhau. Ví dụ, khi khách đã chuyển khoản thành công nhưng cửa hàng chưa duyệt, đơn vẫn ở trạng thái **Chờ xác nhận**. Sau khi giao, khách có thể xác nhận đã nhận hàng. Nếu khách chưa xác nhận, hệ thống kiểm tra các đơn đã giao đủ 24 giờ để tự hoàn thành. Quy tắc này chỉ áp dụng cho các đơn đủ điều kiện có thời điểm giao từ [mốc kích hoạt](gofoody_backend/app/Console/Commands/ActivateAutoComplete.php) trở đi.

### Luồng BIDV và đối soát SePay

1. Ứng dụng gọi `POST /api/v1/orders/preview` để xem lại tổng tiền và các phương thức đang khả dụng trong `payment_methods`. Khi đặt đơn, `payment_method` nhận `cod` hoặc `sepay` trên bản triển khai này.
2. Với đơn BIDV, ứng dụng gửi `order_id` tới `POST /api/v1/payments/sepay/create`. [SepayService](gofoody_backend/app/Services/Payment/SepayService.php) tạo VietQR theo tài khoản ảo, số tiền và mã thanh toán. Mở lại màn hình khi đơn còn hiệu lực sẽ dùng lại mã đã cấp.
3. SePay gửi thông báo tiền vào tới [webhook của Laravel](gofoody_backend/app/Http/Controllers/Api/V1/SepayController.php). Máy chủ kiểm tra thời gian và chữ ký HMAC-SHA256, sau đó đối chiếu chiều giao dịch, tài khoản chính, tài khoản ảo, ngân hàng, mã thanh toán, số tiền và trạng thái đơn.
4. Biên nhận được lưu trong `sepay_receipts` theo mã sự kiện. [PaymentSettlement](gofoody_backend/app/Services/Payment/PaymentSettlement.php) cập nhật giao dịch, đơn và tồn kho. Gửi lại cùng một thông báo không làm phát sinh lần bán thứ hai.
5. Ứng dụng đọc `GET /api/v1/orders/{id}/payment-status`. Nếu bỏ lỡ webhook, [tác vụ đối soát](gofoody_backend/app/Services/Payment/SepayPullService.php) truy vấn SePay mỗi 5 phút, mặc định xem lại 24 giờ gần nhất.

Khi khách báo đã chuyển tiền mà đơn vẫn chờ thanh toán, hãy tra cứu biên nhận trước khi yêu cầu khách thao tác thêm. Phản hồi HTTP 200 của webhook chỉ cho biết hệ thống đã tiếp nhận thông báo. Khoản sai mã, sai số tiền, chuyển lại bằng QR cũ hoặc đến khi đơn đã đóng cần được đối chiếu trên trang quản trị. [Dịch vụ tra soát](gofoody_backend/app/Services/Payment/SepayReconciliationService.php) lưu kết quả xử lý.

## Phạm vi nghiệm thu

Ngày **25/12/2026**, hai đơn được đặt trên điện thoại Android thật, mỗi đơn gồm 8.000 đồng tiền hàng và 1.000 đồng phí giao. Bảng dưới đây ghi thời điểm theo giờ Việt Nam.

| Mốc | BIDV (VietQR) | COD |
|---|---|---|
| Đặt hàng | 02:49 | 03:02 |
| Ghi nhận tiền | SePay ghi nhận lúc 02:50:45, máy chủ nhận lúc 02:50:46 và tự khớp đơn | Người giao xác nhận thu đủ 9.000 đồng lúc 03:03 |
| Giao thành công | 02:58 | 03:03 |
| Khách xác nhận đã nhận | 02:59 | 03:04 |
| Doanh thu ghi nhận | 9.000 đồng | 9.000 đồng |

Trang tổng quan ghi nhận **2 đơn hoàn tất, tổng doanh thu 18.000 đồng**. Khi kiểm tra VPS, cả 5 dịch vụ đều chạy và số lần khởi động lại của từng container là 0. Trong 16 phút quan sát, tác vụ đối soát SePay hoàn tất 4 lần. Tại thời điểm kiểm tra, hàng đợi không còn việc chờ hoặc thất bại. Webhook thiếu chữ ký bị từ chối với HTTP 401.

Mỗi phương thức được nghiệm thu với một đơn thực tế. Cả hai đơn đều do khách chủ động xác nhận đã nhận hàng. Các kết quả này chưa đánh giá tải đồng thời, thời gian tự hoàn thành 24 giờ, mọi trường hợp hoàn tiền hoặc khả năng khôi phục toàn hệ thống từ bản sao lưu hiện tại.

## Kiến trúc hệ thống

```mermaid
flowchart TD
    Mobile["Flutter · Khách hàng và người giao"] -->|REST API| Edge["Caddy · HTTPS"]
    Browser["Trình duyệt · Quản trị và nhân viên"] -->|Web quản trị| Edge
    Edge --> Web["Nginx"]
    Edge --> APK["APK Android"]
    Web --> App["Laravel · PHP-FPM"]
    App --> DB[("MariaDB")]
    Worker["Queue worker"] --> DB
    Scheduler["Scheduler"] --> DB
    App --> Services["Cloudinary · DeepSeek · Google"]
    Worker --> Delivery["SMTP · Firebase Cloud Messaging"]
    App --> Firebase["Firebase Auth · Firestore"]
    Mobile <-->|Chat| Firebase
    Browser <-->|Chat| Firebase
    Bank["BIDV"] -->|Tiền vào| Sepay["SePay"]
    Sepay -->|Webhook| Edge
    Scheduler -->|Đối soát qua API| Sepay
```

Caddy tiếp nhận HTTPS và phục vụ tệp APK. Nginx phục vụ tài nguyên tĩnh và chuyển yêu cầu PHP tới Laravel. Ứng dụng và trình duyệt không truy cập trực tiếp MariaDB. Chat thời gian thực dùng Firestore với danh tính do backend cấp và quyền được kiểm tra bằng Firestore Rules.

### Công nghệ và phiên bản

| Thành phần | Cấu hình đã đối chiếu |
|---|---|
| Android | Flutter, Dart, Riverpod, go_router và Dio. [pubspec.lock](gofoody_app/pubspec.lock) yêu cầu Flutter từ 3.47.0 và Dart từ 3.13.5 đến dưới 4.0.0. Xem [cách đặt phiên bản APK](#đóng-gói-apk). |
| Backend | Laravel 13.46.0 và Sanctum 4.3.3 theo [composer.lock](gofoody_backend/composer.lock). Bản triển khai sử dụng PHP-FPM 8.4.28. Controller, Form Request, Service, Eloquent và enum tách phần tiếp nhận, kiểm tra và xử lý nghiệp vụ |
| Quản trị | Blade, CSS và JavaScript trong Laravel. Trang quản trị không cần bước build giao diện riêng. Vite và Tailwind phục vụ trang chào |
| Dữ liệu | MariaDB 12.3.4, một máy ghi. Lược đồ dựng từ [45 tệp migration](gofoody_backend/database/migrations) gồm 56 bảng (kể cả `migrations`), 559 cột và 76 ràng buộc khóa ngoại. Session, cache và hàng đợi dùng cơ sở dữ liệu. |
| Hạ tầng | Ubuntu 24.04 LTS trên VPS, Docker Compose, Caddy 2, Nginx từ image `nginx:1.30-alpine`, systemd cho dịch vụ trên máy chủ và lịch backup |
| Tích hợp | Google Sign-In, Firebase Auth, Firestore, FCM, Hosting cho QR và App Links, Cloudinary cho ảnh, MapTiler cho bản đồ, SMTP cho email, DeepSeek cho trợ lý AI với tùy chọn OpenAI |
| Thanh toán | Tiền mặt khi nhận hàng và BIDV qua VietQR. SePay gửi thông báo tiền vào và cung cấp dữ liệu để đối soát. |

### Bếp AI và dữ liệu cửa hàng

Với câu hỏi như “Nấu canh chua cho 4 người”, [ChatbotService](gofoody_backend/app/Services/Ai/ChatbotService.php) thường gọi mô hình hai lần. Lần đầu nhận diện món và nhu cầu của khách. [ChatbotProductMatcher](gofoody_backend/app/Services/Ai/ChatbotProductMatcher.php) tìm sản phẩm trong danh mục. Lần sau mô hình soạn công thức dựa trên các mặt hàng phù hợp. Laravel kiểm tra mã hàng, giá và lượng có thể bán trước khi gửi gợi ý về điện thoại. Khách quyết định mua những nguyên liệu nào.

Trong 208 lượt hỏi có gọi DeepSeek trên máy phát triển từ 07/11 đến 21/12/2026, thời gian chờ mô hình có trung vị 1,83 giây và 178 lượt (85,6%) dưới 3 giây. AI chưa trả lời được ở 24 lượt (11,5%). Các số liệu này tính cả lần thử lại, chưa tính thời gian hiển thị trên điện thoại và chưa đánh giá độ chính xác của công thức.

## Triển khai và vận hành

### Cấu hình theo môi trường

| Cách chạy | Tệp cấu hình riêng | Mẫu trong kho |
|---|---|---|
| PHP trực tiếp trên máy phát triển | `gofoody_backend/.env` | [Mẫu Laravel](gofoody_backend/.env.example) |
| Docker Compose cục bộ | `docker/app.env` | [Mẫu Docker](docker/app.env.example) |
| Docker Compose trên VPS | `/opt/gofoody/production/.env` | [Mẫu triển khai](deploy/env.prod.example) |
| Android | `gofoody_app/env/dev.json`, `phone.json` hoặc `release.json` | [Mẫu Flutter](gofoody_app/env) |

Tệp môi trường trên VPS được dùng chung cho `app`, `queue` và `scheduler`. Khi thay đổi cấu hình, cần tạo lại các container liên quan để chúng nhận biến môi trường mới. [Entrypoint](docker/entrypoint.sh) tạo cache cấu hình khi khởi động. Giữ nguyên `APP_KEY` cho cơ sở dữ liệu đang sử dụng.

> [!NOTE]
> [Hướng dẫn vận hành VPS](deploy/README.md) trình bày cách bố trí tệp, cập nhật dịch vụ, sao lưu và phục hồi. Khi thiết lập Caddy, cần bổ sung đường dẫn tải APK và kiểm tra khả năng tiếp nhận webhook SePay trong thời gian bảo trì.

### BIDV và SePay trên máy chủ

| Biến | Mục đích |
|---|---|
| `SEPAY_LIVE_ENABLED` | Cho phép tạo thanh toán mới khi đặt thành `true` và cấu hình hợp lệ. Mẫu mặc định là `false`. |
| `SEPAY_LIVE_BANK`, `SEPAY_LIVE_HOLDER` | Ngân hàng nhận `BIDV` và tên chủ tài khoản. |
| `SEPAY_LIVE_ACCOUNT`, `SEPAY_LIVE_VA` | Tài khoản chính để đối chiếu và tài khoản ảo (VA) để nhận tiền qua mã QR. Hai giá trị phải khác nhau. |
| `SEPAY_LIVE_WEBHOOK_SECRET` | Khóa bí mật dùng để xác thực thông báo có chữ ký HMAC-SHA256. |
| `SEPAY_LIVE_DATABASE` | Phải trùng tên cơ sở dữ liệu Laravel thực sự kết nối. |
| `SEPAY_LIVE_API_TOKEN` | Token riêng cho tác vụ đọc lịch sử giao dịch qua API SePay. |

Webhook nhận yêu cầu `POST https://gofoody.id.vn/api/v1/payments/sepay/webhook`. Cấu hình sự kiện tiền vào đúng VA và giữ đồng hồ máy chủ đồng bộ. Tắt tạo thanh toán mới bằng `SEPAY_LIVE_ENABLED=false` vẫn cho phép nhận thông báo cho các mã đã cấp nếu cấu hình xác thực còn hợp lệ. Không đưa khóa webhook, API token hoặc tài khoản chính vào Flutter.

### Dịch vụ và lịch chạy

Compose dùng [cấu hình nền](compose.yaml) và [cấu hình VPS](deploy/compose.prod.yaml). Danh sách các tệp ghép được khai báo trong `COMPOSE_FILE` của môi trường triển khai. Trên VPS, profile `cutover` bao gồm cả hàng đợi và bộ lập lịch.

| Dịch vụ | Trách nhiệm |
|---|---|
| `web` | Nginx chỉ được công bố trên loopback của VPS, nhận lưu lượng từ Caddy, chuyển PHP tới `app` |
| `app` | PHP-FPM chạy Laravel, cung cấp REST API và web quản trị |
| `queue` | Chạy `queue:work` để xử lý việc nền như thông báo đẩy, email và đồng bộ quyền Firebase |
| `scheduler` | Chạy một tiến trình `schedule:work` cho một cơ sở dữ liệu |
| `db` | MariaDB trên mạng nội bộ Docker, dữ liệu nằm trên volume riêng |

[Lịch Laravel](gofoody_backend/routes/console.php) dùng múi giờ mặc định `Asia/Ho_Chi_Minh`.

| Chu kỳ | Tác vụ |
|---|---|
| Mỗi phút | Giải phóng đơn chờ thanh toán hết hạn, kết thúc lượt minigame quá hạn, đồng bộ bảo mật tài khoản |
| Mỗi 5 phút | `sepay:reconcile` đối chiếu giao dịch và `orders:auto-complete` kiểm tra đơn đã giao đủ điều kiện |
| Mỗi giờ | Thử lại việc dọn dữ liệu tài khoản đã xóa |
| Hằng ngày | 00:05 xử lý lô hết hạn, 03:00 dọn bản ghi theo chính sách model, 03:10 dọn token Sanctum hết hạn |

### Kiểm tra sau triển khai

- Kiểm tra HTTPS cho `/`, `/admin/login`, `/up`, `/api/v1/products` và `/api/v1/settings/public`. Đối chiếu mã SHA-256 của APK tải qua HTTPS với bản đã ký.
- Kiểm tra sức khỏe `db`, `app`, `web`. Với `queue` và `scheduler`, kiểm tra tiến trình `queue:work`, `schedule:work`, nhật ký các lần chạy và số tác vụ thất bại.
- Kiểm tra trạng thái biên nhận và lần đối soát gần nhất. Lệnh [`php artisan sepay:reconcile --dry-run`](gofoody_backend/app/Console/Commands/SepayReconcile.php) đọc API thật nhưng không ghi kết quả. Nếu thiếu cấu hình, lệnh có thể báo bỏ qua và vẫn trả mã thoát thành công.

### Bảo mật và sao lưu

- Laravel kiểm tra phiên hoặc token Sanctum, trạng thái tài khoản, vai trò và quyền trên từng tài nguyên. Backend tính tiền và quyết định các chuyển trạng thái hợp lệ.
- Quyền chat Firebase đồng bộ qua queue. Khi có lỗi, `accounts:security-sync` thử lại mỗi phút. Phiên chat đã cấp có thể còn hiệu lực trong thời gian chờ đồng bộ.
- Giữ `APP_DEBUG=false` trên VPS. Không đưa mật khẩu, OTP, khóa ký Android, tệp tài khoản dịch vụ, token, bản sao dữ liệu, nhật ký chưa lọc hoặc tệp môi trường thật vào Git.
- [Bộ hẹn giờ systemd](deploy/gofoody-backup.timer) chạy [tác vụ sao lưu](deploy/backup.sh) lúc 02:30 giờ Việt Nam, độc lập với Laravel. Tác vụ nén dữ liệu, mã hóa bằng GPG, kiểm tra SHA-256 và giữ 7 bản ngày cùng 4 mốc Chủ nhật. Lưu bản sao dữ liệu và cấu hình đã mã hóa ngoài VPS, tách riêng khóa giải mã.

Trước khi phục hồi, kiểm tra checksum, giải mã trong môi trường kiểm soát và thử khôi phục vào cơ sở dữ liệu **cô lập**. Đối chiếu schema, migration, ràng buộc, số dòng và dữ liệu phát sinh sau mốc backup. Giữ đúng khóa ứng dụng tương ứng với dữ liệu mã hóa. Không khởi tạo lại khóa, chạy seed hoặc ghi đè DB đang phục vụ.

## Kho mã nguồn

| Repository | Mục đích |
|---|---|
| [DoAn-Shop/Gofoody_Pass](https://github.com/DoAn-Shop/Gofoody_Pass) | Release, chứa mã ứng dụng, backend và tài liệu triển khai tương ứng bản nghiệm thu |
| [DoAn-Shop/Gofoody](https://github.com/DoAn-Shop/Gofoody) | Development, dùng để phát triển và kiểm thử cục bộ. Các thay đổi và cấu hình phát hành được quản lý riêng |

### Cấu trúc chính

| Thư mục | Nội dung |
|---|---|
| [gofoody_app](gofoody_app) | [Tính năng Flutter](gofoody_app/lib/features), cấu hình Android và mẫu môi trường |
| [gofoody_backend](gofoody_backend) | [API di động](gofoody_backend/routes/api.php), [web quản trị](gofoody_backend/routes/web.php), [dịch vụ nghiệp vụ](gofoody_backend/app/Services), migration và dữ liệu mẫu |
| [docker](docker) và [deploy](deploy) | Dockerfile, Nginx, cấu hình Compose, Caddy, systemd và sao lưu |
| [firebase](firebase) | [Quy tắc Firestore](firebase/firestore.rules), chỉ mục, Hosting và Android App Links |
| [postman](postman) | Các yêu cầu mẫu và kiểm tra phản hồi cho API, đặt đơn COD, BIDV qua SePay và giao hàng bằng OTP. |

Khi phát triển tính năng, dùng bản sao riêng và dữ liệu thử nghiệm. Kiểm tra các thay đổi trong kho phát triển trước khi đưa sang bản phát hành. Kho Release không kèm các bộ kiểm thử tự động của ứng dụng và backend.

## Phát triển và kiểm thử cục bộ

> [!WARNING]
> Chỉ thực hiện các bước này với cơ sở dữ liệu thử nghiệm mới và thông tin tích hợp riêng. Dùng COD khi chạy cục bộ. Laravel không cấp mã VietQR thật trong môi trường `local`.

Ví dụ dùng PowerShell từ thư mục gốc của bản sao Release. Chọn **một** trong hai cách chạy backend. Mở terminal mới tại thư mục gốc khi chuyển sang phần Flutter hoặc Firebase.

| | PHP trực tiếp | Docker Compose cục bộ |
|---|---|---|
| Yêu cầu | PHP từ 8.4.1, Composer 2, MariaDB | Docker Engine và Compose v2 trở lên, Linux containers |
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
2. Dùng [mẫu Laravel](gofoody_backend/.env.example), thay placeholder `{{...}}` của các dịch vụ sử dụng. Đặt `APP_ENV=local`, `APP_URL=http://127.0.0.1:8000`, `DB_CONNECTION=mariadb`. Kiểm tra `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` và `DB_PASSWORD`. Giữ `SEPAY_LIVE_ENABLED=false` và để trống các biến `SEPAY_LIVE_*` còn lại.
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

**Mẫu Docker đặt sẵn `APP_ENV=production`.** Đổi thành `local` trong bản sao trước khi chạy. Giữ `SEPAY_LIVE_ENABLED=false`. Điền tên DB, tài khoản, mật khẩu thử nghiệm và `APP_URL` đúng cổng. Nếu dùng Firebase, `FIREBASE_CREDENTIALS_FILE` trỏ đến service account riêng của dự án thử nghiệm.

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

### Kiểm tra nhanh backend

Mở một cửa sổ PowerShell khác. Dùng cổng `8000` nếu chạy PHP trực tiếp hoặc đổi thành `8080` nếu chạy Docker.

```powershell
$base = 'http://127.0.0.1:8000'
(Invoke-WebRequest -UseBasicParsing "$base/up").StatusCode
Invoke-RestMethod "$base/api/v1/settings/public"
Invoke-RestMethod "$base/api/v1/products"
```

Kỳ vọng `/up` trả HTTP 200 và hai API trả dữ liệu JSON. Danh sách sản phẩm có thể trống nếu chưa nhập dữ liệu mẫu. Khi kiểm tra đặt hàng, dùng sản phẩm còn hàng, chọn COD và đối chiếu đơn trên trang quản trị cục bộ.

### Chạy Flutter cho Android

Cài Flutter và Dart phù hợp lockfile, Android SDK và JDK tương thích với Gradle. Cấu hình Android sử dụng mức tương thích Java 17. Chạy `flutter doctor` để kiểm tra môi trường. Các mẫu trong [env](gofoody_app/env) dành cho các đích sau.

| Mẫu → bản cục bộ | `API_BASE_URL` với PHP trực tiếp |
|---|---|
| `dev.example.json` → `dev.json` | `http://10.0.2.2:8000/api/v1` trên Android Emulator |
| `phone.example.json` → `phone.json` | `http://127.0.0.1:8000/api/v1` trên điện thoại kết nối USB |
| `release.example.json` → `release.json` | Thay `{{API_HOST}}` bằng tên miền API. Bản phát hành dùng `https://gofoody.id.vn/api/v1`. |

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

Nhập [bộ yêu cầu Postman](postman/GoFoody.postman_collection.json) và dùng cơ sở dữ liệu thử riêng. Chạy từng yêu cầu vì bộ mẫu có cả thao tác đặt đơn, hủy đơn và đổi mật khẩu.

1. Đặt `base_url` theo bảng địa chỉ cục bộ ở trên. Đặt `web_url` cùng máy chủ và cổng, bỏ phần `/api/v1`. Điền `login` và `demo_password` ở máy cá nhân. Không xuất tệp kèm mật khẩu, token hay OTP.
2. Chạy `POST auth/login` bằng tài khoản khách, chọn sản phẩm còn hàng, thêm vào giỏ và tạo địa chỉ trong vùng giao. Chạy `POST orders/preview` để xem tổng tiền và danh sách `payment_methods`.
3. **COD** dùng được với `APP_ENV=local`. Chạy `POST orders (COD)` rồi xem chi tiết theo `order_id`. Chọn thử hủy hoặc tiếp tục quy trình xác nhận, phân công và giao hàng. Web quản trị dùng cookie phiên riêng. Sau khi xác minh OTP, kiểm tra `cash_collection` của shipper trước khi khách xác nhận đã nhận hàng.
4. **BIDV (VietQR)** chỉ thử trong môi trường cô lập ở `localhost` hoặc `127.0.0.1`, dùng HTTP, `APP_ENV=testing`, dữ liệu giả và tên DB chứa `test`, `uat`, `isolated` hoặc `_qa_`. Khi đã cấu hình SePay bằng dữ liệu thử hợp lệ, đặt `enable_sepay_fixtures=yes` trong Postman. Nhóm này dùng `sepay_order_id` riêng và mặc định bỏ qua yêu cầu. Cấp mã VietQR chưa xác nhận thanh toán. Không chuyển tiền hoặc dùng thông tin ngân hàng thật trong bộ mẫu.

Xem [các route API](gofoody_backend/routes/api.php) để tra cứu đầy đủ endpoint. Bộ mẫu không gửi webhook có chữ ký và không chứa khóa SePay.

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

### Kiểm tra tích hợp trên môi trường thử

| Lệnh trong `gofoody_backend` | Tác động |
|---|---|
| `php artisan firebase:check` | Ký custom token và gọi Google Auth API |
| `php artisan cloudinary:check` | Tải lên rồi xóa một ảnh thử 1×1 |
| `php artisan schedule:list` | Xem lịch Laravel, bao gồm kiểm tra đơn quá hạn, tự hoàn thành đơn và đối soát SePay |

## Đóng gói APK

[pubspec.yaml](gofoody_app/pubspec.yaml) đặt phiên bản mặc định là `1.0.0+1`. APK Android đã nghiệm thu dùng `1.0.2+3`. Đặt rõ tên phiên bản và số bản dựng khi đóng gói.

1. Chuẩn bị keystore và cấu hình ký riêng theo [Gradle Android](gofoody_app/android/app/build.gradle.kts). File `android/key.properties` trong dự án Flutter cần các thuộc tính `storeFile`, `storePassword`, `keyAlias` và `keyPassword`. Đường dẫn keystore có thể là tuyệt đối hoặc tương đối với thư mục `android/app`. Build Release dừng nếu thiếu cấu hình ký.
2. Tạo `env/release.json` từ [mẫu Release](gofoody_app/env/release.example.json). Kiểm tra API HTTPS, cấu hình Firebase, Google Sign-In và MapTiler. Không đặt khóa bí mật phía máy chủ trong file này.
3. Trong `gofoody_app`, chạy lệnh dưới đây để đặt phiên bản giống bản đã nghiệm thu. Khi phát hành bản cập nhật mới, tăng `--build-number` và điều chỉnh `--build-name` cho phiên bản đó.

```powershell
flutter pub get
flutter build apk --release --build-name=1.0.2 --build-number=3 --dart-define-from-file=env/release.json
Get-FileHash -LiteralPath .\build\app\outputs\flutter-apk\app-release.apk -Algorithm SHA256
```

APK đầu ra nằm tại `build/app/outputs/flutter-apk/app-release.apk` trong dự án Flutter. Duy trì khóa ký tương thích để Android có thể cập nhật bản đã cài. Có thể kiểm tra dấu vân tay bằng `.\gradlew signingReport` trong `gofoody_app/android`. Đối chiếu SHA-1 với OAuth Android và SHA-256 với App Links trước khi phân phối.

### Phân phối qua trang chủ

Máy chủ web cần phục vụ tệp APK qua HTTPS. Đặt `ANDROID_APK_URL` trong môi trường của Laravel trùng với URL tệp được công bố. [Trang chủ](gofoody_backend/routes/web.php) chấp nhận URL HTTPS hoặc đường dẫn nội bộ bắt đầu bằng `/`. Để trống biến này sẽ ẩn nút tải. Sau khi phát hành, tải lại tệp từ liên kết trên trang chủ và đối chiếu SHA-256 với chính bản vừa ký.
