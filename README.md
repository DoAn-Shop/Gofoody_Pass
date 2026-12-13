# GoFoody

GoFoody là hệ thống bán thực phẩm tươi trực tuyến, gồm ứng dụng di động cho **khách hàng** và **shipper**, web quản trị cho **quản trị viên** và **nhân viên**, cùng một REST API dùng chung. Hệ thống bao quát toàn bộ vòng đời một đơn hàng: khách chọn sản phẩm, thanh toán (COD hoặc VNPay), cửa hàng xác nhận và xuất kho theo lô, shipper giao hàng và xác nhận bằng mã OTP hoặc mã QR, sau đó khách nhận hàng, đánh giá và được hỗ trợ khi có sự cố.

Ứng dụng di động và web quản trị không truy cập cơ sở dữ liệu trực tiếp: mọi nghiệp vụ đi qua backend Laravel. Giá, giảm giá, phí giao hàng và tổng tiền luôn do backend tính. Firebase chỉ đảm nhận chat thời gian thực, thông báo đẩy và trang mở mã QR.

```
 App Flutter (khách hàng, shipper) ──HTTPS/JSON──┐
                                                 ├──▶ Laravel (REST API /api/v1 + web quản trị /admin) ──▶ MariaDB
 Web quản trị (Admin, Staff) ──────HTTPS─────────┘                 │
                                                                   ├──▶ Firebase: Auth (custom token), Firestore (chat), FCM, Hosting
 App / web quản trị ◀── chat thời gian thực ── Firestore           └──▶ Cloudinary, VNPay, DeepSeek/OpenAI, SMTP
```

## Chức năng

### Khách hàng (ứng dụng di động)

- **Tài khoản:** đăng ký, đăng nhập bằng email/mật khẩu hoặc Google, quên mật khẩu bằng mã OTP gửi qua email, đổi mật khẩu, cập nhật hồ sơ và ảnh đại diện; màn hình giới thiệu ở lần mở đầu tiên.
- **Mua sắm:** trang chủ có banner, danh mục, danh sách sản phẩm có lọc và sắp xếp (liên quan, mới nhất, giá, bán chạy, đánh giá), tìm kiếm có lịch sử tìm kiếm, chi tiết sản phẩm kèm đánh giá, sản phẩm yêu thích.
- **Giỏ hàng và đặt hàng:** thêm/sửa số lượng, mua lại từ đơn đã hoàn tất, sổ địa chỉ với chọn vị trí trên bản đồ, phí giao tính theo khoảng cách, áp mã giảm giá, xem trước tổng tiền, thanh toán **COD** hoặc **VNPay**.
- **Đơn hàng:** theo dõi trạng thái, hủy đơn khi còn được phép, xem mã OTP giao hàng và mã QR đơn hàng, xác nhận đã nhận hàng, gửi yêu cầu hỗ trợ theo đơn (hủy, hoàn tiền, khiếu nại, khác) và theo dõi kết quả xử lý.
- **Đánh giá:** đánh giá sản phẩm đã mua, sửa đánh giá, báo cáo đánh giá không phù hợp.
- **Cộng đồng:** đăng, sửa, xóa bài viết; thích, bình luận; báo cáo bài viết hoặc bình luận; bài mới hiển thị sau khi được kiểm duyệt.
- **Khách hàng thân thiết:** hạng thành viên Đồng, Bạc, Vàng, Kim cương theo chi tiêu.
- **Minigame:** Vòng quay may mắn và Đố vui nguyên liệu, phần thưởng là mã giảm giá cá nhân.
- **Hỗ trợ:** chatbot AI tư vấn món ăn và sản phẩm, chat trực tiếp với cửa hàng (có gửi ảnh), thông báo trong ứng dụng và thông báo đẩy.

### Shipper (ứng dụng di động)

- Danh sách đơn được phân công, chi tiết đơn với địa chỉ và thông tin người nhận.
- Nhận hàng tại cửa hàng, bắt đầu giao, mở đơn bằng cách quét mã QR.
- Xác nhận giao thành công bằng mã OTP của khách, hoặc báo giao thất bại kèm lý do.
- Hồ sơ cá nhân và cài đặt.

### Quản trị viên – Admin (web quản trị)

Toàn quyền vận hành cửa hàng:

- **Tổng quan:** chỉ số trong ngày, doanh thu 7 ngày, đơn theo trạng thái, sản phẩm bán chạy 30 ngày, lô sắp hết hạn, danh sách việc cần xử lý.
- **Đơn hàng:** lọc và tìm kiếm, chuyển trạng thái, phân công shipper, in phiếu đơn, xử lý hoàn tiền.
- **Hàng hóa và kho:** sản phẩm (nhiều ảnh, ẩn/hiện, khôi phục), danh mục, lô hàng (nhập, khóa/mở khóa, điều chỉnh, xóa), lịch sử biến động kho. Tồn kho được giữ và xuất theo lô, ưu tiên lô hết hạn sớm (FEFO).
- **Hỗ trợ khách hàng:** chat với khách, xử lý yêu cầu hỗ trợ và xác nhận hoàn tiền.
- **Cộng đồng và đánh giá:** duyệt, từ chối, ẩn bài viết; xử lý báo cáo bài viết và báo cáo đánh giá.
- **Khuyến mãi:** mã giảm giá, banner trang chủ, minigame (bật/tắt trò chơi, ngân sách, giải thưởng, câu hỏi, lịch sử lượt chơi).
- **Hệ thống:** tài khoản người dùng (tạo, mời qua email, phân vai trò, khóa/mở khóa, xóa), cấu hình cửa hàng (vị trí, phí giao, ngưỡng miễn phí giao và các tham số vận hành), nhật ký thao tác.

### Nhân viên – Staff (web quản trị)

Vận hành hằng ngày trong phạm vi được phân quyền: tổng quan trong ngày, xử lý và phân công đơn, chat và yêu cầu hỗ trợ, xem sản phẩm, nhập lô hàng và xem lịch sử kho, kiểm duyệt bài cộng đồng và báo cáo bài viết. Các thao tác nhạy cảm (khóa hoặc điều chỉnh lô, xác nhận hoàn tiền, quản lý danh mục, khuyến mãi, tài khoản, cấu hình) chỉ dành cho Admin và được backend kiểm tra quyền.

### Tính năng dùng chung

- **Nhiều tài khoản trên một thiết bị:** lưu và chuyển nhanh giữa các tài khoản đã đăng nhập (mặc định bật).
- **Giao diện Sáng/Tối:** ứng dụng di động có Sáng, Tối và Theo hệ thống; web quản trị có Sáng và Tối.
- **Ngôn ngữ:** ứng dụng khách hàng hỗ trợ tiếng Việt và tiếng Anh; ứng dụng shipper và web quản trị dùng tiếng Việt.
- **Hồ sơ cá nhân** cho Admin và Staff trên web quản trị, có ảnh đại diện.
- **Bảo vệ tài khoản:** tài khoản bị khóa hoặc đổi vai trò bị chặn ngay ở API; quyền chat trên Firebase được đồng bộ theo.

## Công nghệ

| Thành phần | Công nghệ |
|---|---|
| Backend | Laravel 13 (PHP 8.4), Sanctum cho token API, kiến trúc Controller → Service → Model, Form Request, Gate, PHP Enum |
| Web quản trị | Blade, CSS thuần (`public/css` và CSS trong view), JavaScript thuần (`public/js`); không cần bước build |
| Cơ sở dữ liệu | MariaDB (driver `mariadb`); session, cache và hàng đợi dùng driver `database` |
| Ứng dụng di động | Flutter, Riverpod, go_router, Dio; tổ chức theo tính năng, không dùng code generation |
| Firebase | Auth bằng custom token do backend ký, Firestore cho chat, Cloud Messaging cho thông báo đẩy, Hosting cho trang mở mã QR và Android App Links |
| Dịch vụ ngoài | Cloudinary (ảnh), MapTiler + OpenStreetMap (bản đồ), Google Sign-In, VNPay Sandbox, DeepSeek hoặc OpenAI (chatbot), SMTP (email) |

Vite và Tailwind chỉ phục vụ trang chào mặc định tại `/`, không phải thành phần của web quản trị.

## Cấu trúc thư mục

```
GoFoody/
├── README.md
├── .gitignore                      Loại trừ bí mật, cấu hình thật, thư viện và file build
├── .gitattributes
├── .vscode/settings.json           Bỏ qua mẫu template của thư viện khi phân tích Dart
├── compose.yaml, .dockerignore     Chạy backend bằng Docker
├── docker/                         Dockerfile, cấu hình Nginx/PHP, mẫu biến môi trường
│
├── gofoody_backend/                Laravel: REST API /api/v1 và web quản trị /admin
│   ├── app/
│   │   ├── Console/Commands/       Lệnh artisan: tác vụ định kỳ, kiểm tra cấu hình dịch vụ
│   │   ├── Enums/                  Trạng thái đơn, thanh toán, vai trò, hạng thành viên…
│   │   ├── Exceptions/             Lỗi nghiệp vụ và định dạng lỗi API
│   │   ├── Http/
│   │   │   ├── Controllers/Api/V1/ API cho ứng dụng di động (khách hàng, shipper)
│   │   │   ├── Controllers/Admin/  Web quản trị
│   │   │   ├── Middleware/         Kiểm tra vai trò, trạng thái tài khoản, header bảo mật
│   │   │   ├── Requests/           Kiểm tra dữ liệu đầu vào (Form Request)
│   │   │   └── Resources/          Định dạng dữ liệu trả về
│   │   ├── Jobs/                   Việc nền: thông báo đẩy đơn hàng
│   │   ├── Mail/                   Email mã OTP và lời mời tài khoản
│   │   ├── Models/                 Eloquent model
│   │   ├── Providers/              Đăng ký dịch vụ, Gate phân quyền
│   │   ├── Services/               Nghiệp vụ: Order, Inventory, Payment, Delivery, Coupon,
│   │   │                           Minigame, Vip, Ai, Firebase, Media, Shipping, Report…
│   │   └── Support/                Tiện ích: định dạng tiền, phản hồi API, mã QR đơn
│   ├── bootstrap/app.php           Khai báo route, middleware, xử lý lỗi
│   ├── config/
│   │   ├── gofoody.php             Tham số nghiệp vụ của hệ thống
│   │   ├── admin_nav.php           Menu web quản trị
│   │   └── services.php            Cấu hình dịch vụ ngoài (đọc từ .env)
│   ├── database/
│   │   ├── migrations/             Lược đồ CSDL
│   │   ├── seeders/                Dữ liệu khởi tạo: tài khoản mẫu, danh mục, sản phẩm, lô, cấu hình
│   │   └── factories/
│   ├── lang/vi, lang/en            Thông báo API, email, kiểm tra dữ liệu
│   ├── public/
│   │   ├── css/                    Stylesheet của web quản trị
│   │   ├── js/                     JavaScript web quản trị: giao diện, chat, theme
│   │   └── fonts/                  Font Be Vietnam Pro
│   ├── resources/views/
│   │   ├── admin/                  Giao diện quản trị: layout, dashboard, orders, products,
│   │   │                           categories, batches, stock-movements, users, coupons, banners,
│   │   │                           minigame, posts, post-reports, review-reports,
│   │   │                           support-requests, settings, activity-logs, profile, chat
│   │   ├── mail/                   Mẫu email
│   │   ├── payments/               Trang kết quả trả về từ VNPay
│   │   └── errors/                 Trang lỗi 403, 419, 429
│   ├── routes/
│   │   ├── api.php                 Endpoint /api/v1
│   │   ├── web.php                 Web quản trị /admin
│   │   └── console.php             Lịch chạy tác vụ định kỳ
│   ├── storage/                    File sinh ra khi chạy (log, cache, upload tạm)
│   ├── .env.example                Mẫu cấu hình, sao chép thành .env
│   ├── composer.json, composer.lock
│   ├── package.json, vite.config.js  Chỉ dùng cho trang chào /
│   └── artisan
│
├── gofoody_app/                    Flutter: ứng dụng khách hàng và shipper (Android)
│   ├── lib/
│   │   ├── main.dart, app.dart     Khởi động ứng dụng
│   │   ├── core/
│   │   │   ├── config/             Đọc cấu hình build, khởi tạo Firebase
│   │   │   ├── l10n/               Ngôn ngữ (vi, en)
│   │   │   ├── network/            Dio client, chuẩn phản hồi và lỗi API
│   │   │   ├── router/             go_router, khung điều hướng theo vai trò
│   │   │   ├── session/            Phiên đăng nhập, nhiều tài khoản, danh tính Firebase
│   │   │   ├── storage/            Lưu token an toàn
│   │   │   ├── theme/              Theme Sáng/Tối
│   │   │   ├── utils/              Định dạng tiền, UUID
│   │   │   └── widgets/            Thành phần dùng chung, trạng thái tải/rỗng/lỗi
│   │   └── features/               Mỗi tính năng gồm data/, application/, presentation/
│   │       ├── onboarding/, auth/  Giới thiệu, đăng nhập, đăng ký, quên mật khẩu, quản lý tài khoản
│   │       ├── home/, catalog/     Trang chủ, danh mục, sản phẩm, tìm kiếm, yêu thích
│   │       ├── cart/, checkout/    Giỏ hàng, đặt hàng, thanh toán VNPay
│   │       ├── address/            Sổ địa chỉ, chọn vị trí trên bản đồ
│   │       ├── orders/, reviews/   Đơn hàng, mã QR/OTP, mua lại, đánh giá
│   │       ├── community/          Bài viết cộng đồng
│   │       ├── minigame/           Vòng quay, đố vui, phần thưởng
│   │       ├── ai/                 Chatbot AI
│   │       ├── support_chat/       Chat với cửa hàng
│   │       ├── support_requests/   Yêu cầu hỗ trợ theo đơn
│   │       ├── notifications/      Thông báo
│   │       ├── me/, settings/      Hồ sơ, hạng thành viên, cài đặt
│   │       └── shipper/            Màn hình dành cho shipper
│   ├── assets/                     Logo, font, logo MapTiler
│   ├── env/
│   │   ├── dev.example.json        Mẫu cấu hình máy ảo Android
│   │   ├── phone.example.json      Mẫu cấu hình điện thoại qua USB
│   │   └── release.example.json    Mẫu cấu hình bản phát hành
│   ├── android/
│   │   ├── app/build.gradle.kts    Cấu hình build và ký ứng dụng
│   │   ├── app/src/main/AndroidManifest.xml  Quyền, App Links, package vn.edu.tdmu.gofoody
│   │   ├── app/src/main/res/       Icon, màn hình khởi động
│   │   └── settings.gradle.kts, build.gradle.kts, gradle.properties
│   ├── pubspec.yaml, pubspec.lock
│   └── analysis_options.yaml
│
├── firebase/
│   ├── firebase.json               Cấu hình deploy Firestore và Hosting
│   ├── firestore.rules             Quyền truy cập chat
│   ├── firestore.indexes.json
│   ├── hosting/
│   │   ├── o/index.html            Trang mở mã QR đơn hàng (/o/...)
│   │   ├── assets/                 CSS và JavaScript của trang trên
│   │   └── .well-known/assetlinks.json  Xác thực Android App Links
│   └── package.json, package-lock.json  Firebase CLI
│
└── postman/
    └── GoFoody.postman_collection.json  Bộ request mẫu cho API
```

File người dùng tự tạo khi cài đặt (không có sẵn và không được commit): `gofoody_backend/.env`, `gofoody_backend/storage/app/firebase/service-account.json`, `gofoody_app/env/dev.json`, `phone.json`, `release.json`, `gofoody_app/android/key.properties` cùng file keystore, và `firebase/.firebaserc`.

## Yêu cầu hệ thống

| Thành phần | Yêu cầu | Phiên bản đã kiểm thử |
|---|---|---|
| PHP | 8.4.1 – 8.5.x | 8.4 |
| Composer | 2.x | 2.11 |
| CSDL | MariaDB | MariaDB 12.3 LTS |
| Node.js + npm | Bản LTS hiện hành (cho Firebase CLI) | Node 24 |
| Flutter / Dart | Dart SDK ^3.13 | Flutter 3.47 |
| JDK | Theo Android Gradle Plugin của Flutter | JDK 25 |
| Android | Máy ảo hoặc điện thoại Android | Android 15 (API 35) |

PHP cần các extension `ctype`, `dom`, `fileinfo`, `filter`, `hash`, `iconv`, `json`, `libxml`, `mbstring`, `openssl`, `pcre`, `session`, `sodium`, `tokenizer`, cùng `pdo_mysql` (MariaDB) và `curl` (gọi dịch vụ ngoài); nên bật `intl`. Kiểm tra máy hiện tại bằng `composer check-platform-reqs` trong `gofoody_backend`. MySQL và các phiên bản ngoài bảng trên chưa được kiểm thử.

## 1. Cài đặt backend

### Cấu hình môi trường

```powershell
cd gofoody_backend
composer install
Copy-Item .env.example .env
php artisan key:generate
```

`key:generate` chỉ chạy một lần khi tạo `.env` mới; chạy lại sẽ làm mất hiệu lực dữ liệu đã mã hóa và phiên đăng nhập.

Mở `.env` và thay mọi giá trị dạng `{{TEN_BIEN}}`:

| Nhóm | Biến | Ghi chú |
|---|---|---|
| Ứng dụng | `APP_URL`, `APP_ENV`, `APP_DEBUG` | Máy chủ thật: `APP_ENV=production`, `APP_DEBUG=false` |
| CSDL | `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | CSDL rỗng, bảng mã `utf8mb4` |
| Dữ liệu mẫu | `SEED_DEFAULT_PASSWORD` | Mật khẩu chung cho tài khoản mẫu, tối thiểu 8 ký tự |
| Mail | `MAIL_*` | Gửi mã OTP quên mật khẩu và lời mời tài khoản |
| AI | `AI_PROVIDER`, `DEEPSEEK_*`, `OPENAI_*`, `AI_TIMEOUT_SECONDS` | Xem mục Chatbot AI |
| Cloudinary | `CLOUDINARY_*` | Xem mục Cloudinary |
| Google | `GOOGLE_CLIENT_ID` | Web client ID dùng xác minh đăng nhập Google |
| Firebase | `FIREBASE_PROJECT_ID`, `FIREBASE_CREDENTIALS`, `FIREBASE_WEB_API_KEY`, `FIREBASE_WEB_APP_ID`, `FIREBASE_MESSAGING_SENDER_ID`, `QR_BASE_URL` | Xem mục Firebase |
| VNPay | `VNPAY_*` | Xem mục VNPay Sandbox |

Sau mỗi lần sửa `.env`, chạy `php artisan config:clear`.

### Cơ sở dữ liệu

Tạo CSDL rỗng trên MariaDB (ví dụ `gofoody`, bảng mã `utf8mb4_unicode_ci`) và một tài khoản có quyền trên CSDL đó, khai báo vào `.env`. Sau đó, trên **CSDL mới**:

```powershell
php artisan migrate
php artisan db:seed                         # tài khoản, danh mục, sản phẩm, lô hàng, cấu hình mẫu
php artisan db:seed --class=MinigameSeeder  # (tùy chọn) câu hỏi minigame
php artisan orders:auto-complete-activate   # bật tự hoàn thành đơn đã giao (chạy một lần)
```

- `db:seed` từ chối chạy khi `APP_ENV=production`, khi `SEED_DEFAULT_PASSWORD` trống hoặc còn placeholder, hoặc khi bảng `users` đã có dữ liệu.
- Tài khoản mẫu có dạng `<login>@gofoody.test` (`admin`, `staff01`, `shipper01`, `customer01`…) với mật khẩu `SEED_DEFAULT_PASSWORD`. Đổi mật khẩu hoặc xóa trước khi dùng thật.
- Các lệnh `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `db:wipe` xóa toàn bộ dữ liệu: không dùng trên CSDL đang có dữ liệu. Sao lưu trước khi migrate trên máy chủ.

### Chạy hệ thống

Ba tiến trình chạy song song, mỗi tiến trình một cửa sổ terminal:

```powershell
php artisan serve --host=127.0.0.1 --port=8000   # API và web quản trị
php artisan queue:work --tries=3                  # thông báo đẩy, đồng bộ Firebase, việc nền
php artisan schedule:work                         # tác vụ định kỳ
```

- API: `http://127.0.0.1:8000/api/v1`
- Web quản trị: `http://127.0.0.1:8000/admin/login`

Chỉ chạy một bộ `serve`/`queue:work`/`schedule:work` cho mỗi CSDL. Trên máy chủ, dùng supervisor hoặc dịch vụ hệ thống cho `queue:work` và cron mỗi phút cho `php artisan schedule:run`.

Tác vụ định kỳ: hủy đơn chờ thanh toán quá hạn, hết hạn lượt chơi minigame, đồng bộ bảo mật tài khoản (mỗi phút); tự hoàn thành đơn đã giao (5 phút); thử lại dọn dữ liệu tài khoản đã xóa (mỗi giờ); hết hạn lô hàng, dọn bản ghi cũ và token hết hạn (hằng ngày).

### Lệnh kiểm tra cấu hình

Các lệnh sau gọi dịch vụ thật nhưng không in khóa bí mật:

```powershell
php artisan firebase:check     # ký custom token, gọi Google Auth API
php artisan cloudinary:check   # upload rồi xóa một ảnh 1x1
php artisan vnpay:check        # kiểm cấu hình, URL return/IPN, tự ký và kiểm chữ ký
```

Chỉ dùng ở môi trường local: `vnpay:simulate-ipn` (giả lập IPN đã ký) và `order:staff` (chuyển trạng thái đơn).

### Chứng chỉ SSL cho PHP

Nếu các lệnh trên hoặc lời gọi Firebase, Cloudinary, AI báo lỗi "SSL certificate problem" (thường gặp với PHP trên Windows), tải gói chứng chỉ CA (`cacert.pem` từ curl.se), lưu ở một thư mục cố định rồi khai báo trong `php.ini`:

```ini
curl.cainfo = "<đường dẫn>/cacert.pem"
openssl.cafile = "<đường dẫn>/cacert.pem"
```

Khởi động lại tiến trình PHP sau khi sửa. Không tắt kiểm tra chứng chỉ.

### Trang chào (tùy chọn)

Web quản trị không cần build. Trang `/` có sẵn kiểu dự phòng; muốn build asset Vite cho trang này thì chạy `npm install` và `npm run build` trong `gofoody_backend`.

## 2. Ứng dụng Flutter

### Cấu hình

Sao chép file mẫu trong `gofoody_app/env/` thành file thật rồi điền giá trị:

| File mẫu | Tạo thành | Dùng cho | `API_BASE_URL` |
|---|---|---|---|
| `dev.example.json` | `dev.json` | Máy ảo Android | `http://10.0.2.2:8000/api/v1` |
| `phone.example.json` | `phone.json` | Điện thoại thật qua cáp USB | `http://127.0.0.1:8000/api/v1` |
| `release.example.json` | `release.json` | Bản phát hành | `https://<máy chủ>/api/v1` |

Các khóa cần điền: `MAPTILER_KEY`, `FIREBASE_API_KEY`, `FIREBASE_APP_ID`, `FIREBASE_MESSAGING_SENDER_ID`, `FIREBASE_PROJECT_ID`, `GOOGLE_SERVER_CLIENT_ID`. `GOFOODY_ACCOUNT_SWITCHING` mặc định `true`; đặt `false` để tắt tính năng nhiều tài khoản.

### Chạy trên máy ảo

```powershell
cd gofoody_app
flutter pub get
flutter run --dart-define-from-file=env/dev.json
```

### Chạy trên điện thoại qua USB

Bật USB debugging, cắm cáp, rồi chuyển cổng 8000 của điện thoại về máy tính:

```powershell
adb devices
adb reverse tcp:8000 tcp:8000
flutter run --dart-define-from-file=env/phone.json
```

`adb reverse` mất khi rút cáp hoặc khởi động lại adb; chạy lại lệnh khi cần. Bản debug cho phép HTTP; bản release chỉ dùng HTTPS.

### Release APK

1. Tạo keystore ký ứng dụng (lưu ngoài thư mục mã nguồn) và file `gofoody_app/android/key.properties`:

   ```properties
   storePassword={{STORE_PASSWORD}}
   keyPassword={{KEY_PASSWORD}}
   keyAlias={{KEY_ALIAS}}
   storeFile={{DUONG_DAN_FILE_JKS}}
   ```

   `storeFile` là đường dẫn tuyệt đối, hoặc tương đối tính từ `gofoody_app/android/app`. Thiếu `key.properties` thì build release dừng kèm thông báo; ứng dụng không bao giờ được ký bằng khóa debug.
2. Điền `env/release.json` với địa chỉ API HTTPS.
3. Build:

   ```powershell
   flutter build apk --release --dart-define-from-file=env/release.json
   ```

   Kết quả: `build/app/outputs/flutter-apk/app-release.apk`.

Luôn ký bằng **cùng một khóa** cho mọi bản phát hành: Android chỉ cho cập nhật ứng dụng đã cài khi chữ ký trùng, và Android App Links chỉ hoạt động khi SHA-256 của khóa ký có trong `firebase/hosting/.well-known/assetlinks.json`. Xem SHA của khóa bằng `.\gradlew signingReport` trong `gofoody_app/android`. Mất khóa ký đồng nghĩa không thể cập nhật bản đã phát hành.

## 3. Firebase

1. Tạo dự án Firebase, thêm ứng dụng Android với package `vn.edu.tdmu.gofoody`, khai báo SHA-1 và SHA-256 của khóa debug và khóa release.
2. Bật Firestore, Authentication và Cloud Messaging.
3. **Service account cho backend:** tạo khóa tại Project settings → Service accounts, lưu thành `gofoody_backend/storage/app/firebase/service-account.json` (khớp `FIREBASE_CREDENTIALS`). Thư mục này đã được `.gitignore` loại trừ.
4. Điền cấu hình công khai vào `.env` backend (`FIREBASE_WEB_API_KEY`, `FIREBASE_WEB_APP_ID`, `FIREBASE_MESSAGING_SENDER_ID`) và vào `env/*.json` của ứng dụng.
5. Deploy Rules, indexes và Hosting:

   ```powershell
   cd firebase
   npm install
   npx firebase login
   npx firebase use --add          # chọn dự án, tạo .firebaserc cục bộ
   npx firebase deploy --only firestore:rules,firestore:indexes,hosting
   ```

6. **Android App Links:** khi dùng dự án Firebase hoặc khóa ký khác, cập nhật SHA-256 trong `firebase/hosting/.well-known/assetlinks.json`, host `*.web.app` trong `gofoody_app/android/app/src/main/AndroidManifest.xml` và `QR_BASE_URL` trong `.env`.

## 4. Google Sign-In

Trong Google Cloud Console của cùng dự án Firebase:

- Tạo OAuth client **Web**: client ID này dùng cho `GOOGLE_CLIENT_ID` (backend) và `GOOGLE_SERVER_CLIENT_ID` (ứng dụng).
- Tạo OAuth client **Android** với package `vn.edu.tdmu.gofoody` và SHA-1 của từng khóa ký (debug, release).

## 5. MapTiler

Tạo key tại MapTiler Cloud, giới hạn key cho ứng dụng Android, điền `MAPTILER_KEY` trong `env/*.json`. Gói Free yêu cầu hiển thị logo MapTiler (ứng dụng đã hiển thị sẵn).

## 6. Cloudinary

Điền `CLOUDINARY_CLOUD_NAME`, `CLOUDINARY_API_KEY`, `CLOUDINARY_API_SECRET`, `CLOUDINARY_FOLDER` trong `.env` backend. Ảnh được upload qua backend; ứng dụng không giữ secret. Kiểm tra bằng `php artisan cloudinary:check`.

Firestore Rules chỉ chấp nhận ảnh chat có URL thuộc đúng cloud và thư mục đã khai báo (hàm `chatCloud()` và `chatRoot()` trong `firebase/firestore.rules`). Khi dùng tài khoản Cloudinary khác, sửa hai hàm này cho khớp `CLOUDINARY_CLOUD_NAME` và `CLOUDINARY_FOLDER`, rồi deploy lại Rules.

## 7. VNPay Sandbox

1. Đăng ký merchant sandbox VNPay để có `VNPAY_TMN_CODE` và `VNPAY_HASH_SECRET`.
2. `VNPAY_URL` mặc định trỏ tới cổng sandbox; `VNPAY_VERSION=2.1.0`.
3. `VNPAY_RETURN_URL` và `VNPAY_IPN_URL` phải là địa chỉ HTTPS công khai trỏ về backend:
   - Return: `https://<host>/api/v1/payments/vnpay/return`
   - IPN: `https://<host>/api/v1/payments/vnpay/ipn`

   Khi chạy trên máy cá nhân, dùng một đường hầm HTTPS (ví dụ Cloudflare Tunnel `cloudflared`) tới `127.0.0.1:8000` và khai báo URL IPN trong trang quản trị merchant sandbox.
4. Kiểm tra bằng `php artisan vnpay:check`.

Trạng thái thanh toán chỉ được cập nhật qua IPN có chữ ký hợp lệ; số tiền do backend tính, không dựa vào dữ liệu ứng dụng gửi lên.

## 8. Chatbot AI

Đặt `AI_PROVIDER=deepseek` (mặc định) hoặc `openai`, kèm `DEEPSEEK_API_KEY`, `DEEPSEEK_BASE_URL`, `DEEPSEEK_MODEL` hoặc `OPENAI_API_KEY`, `OPENAI_BASE_URL`, `OPENAI_MODEL`, và `AI_TIMEOUT_SECONDS`. Ứng dụng chỉ gọi backend; khóa AI không bao giờ xuống thiết bị.

## 9. Email

Khai báo máy chủ SMTP trong các biến `MAIL_*` của `.env` (`MAIL_MAILER=smtp`, host, cổng, tài khoản, địa chỉ gửi). Email dùng để gửi mã OTP quên mật khẩu và lời mời kích hoạt tài khoản do Admin tạo. Khi chưa có SMTP, có thể đặt `MAIL_MAILER=log` để email chỉ được ghi vào log.

## 10. Postman

Mở Postman Desktop → **Import** → chọn `postman/GoFoody.postman_collection.json`. Trong tab **Variables** của collection, đặt `base_url` (ví dụ `http://127.0.0.1:8000/api/v1`) và nhập `demo_password` ở cột giá trị hiện tại (không lưu vào file). Chạy request đăng nhập để lấy token; các request sau tự dùng biến token. Chức năng của web quản trị dùng phiên đăng nhập web nên không có trong collection.

## 11. Docker

Phương án chạy backend thay cho ba lệnh `serve`, `queue:work`, `schedule:work` ở mục 1. Ứng dụng Flutter vẫn chạy trực tiếp trên máy ảo hoặc điện thoại.

**Yêu cầu:** Docker Engine có Docker Compose v2 (trên Windows: Docker Desktop, backend WSL 2, Linux containers).

| Service | Vai trò |
|---|---|
| `web` | Nginx: phục vụ file tĩnh, chuyển request tới PHP-FPM; mở cổng `127.0.0.1:8080` |
| `app` | Laravel trên PHP-FPM 8.4 |
| `queue` | `queue:work` |
| `scheduler` | `schedule:work`, chỉ chạy một bản |
| `db` | MariaDB 12.3 riêng của Docker, không mở cổng ra ngoài |

`app`, `queue`, `scheduler` dùng chung một image và volume `storage`.

### Cấu hình môi trường

Chạy các lệnh từ thư mục gốc repository:

```powershell
Copy-Item docker/app.env.example docker/app.env
docker compose --env-file docker/app.env build
docker compose --env-file docker/app.env run --rm --no-deps --entrypoint php app artisan key:generate --show
```

Mở `docker/app.env`, dán khóa vừa in vào `APP_KEY`, đặt `DB_PASSWORD` và điền các dịch vụ cần dùng (ý nghĩa biến như mục 1). File này tách biệt với `gofoody_backend/.env`. Muốn dùng Firebase, đặt `FIREBASE_CREDENTIALS_FILE` trỏ tới file service account; file chỉ được gắn vào container khi chạy, không nằm trong image.

`APP_KEY` tạo ở bước trên chỉ dành cho CSDL Docker mới. Khi chuyển dữ liệu từ một hệ thống đang chạy sang, phải dùng lại đúng `APP_KEY` của hệ thống đó, không tạo khóa mới.

Với `MAIL_MAILER=log`, đặt thêm `LOG_LEVEL=debug` nếu cần đọc nội dung email (mã OTP, liên kết mời) trong `logs queue` hoặc `logs app`.

### Khởi tạo CSDL (lần đầu, trên volume mới)

```powershell
docker compose --env-file docker/app.env run --rm app php artisan migrate --force
```

Tùy chọn nạp dữ liệu mẫu trên máy cục bộ:

```powershell
docker compose --env-file docker/app.env run --rm -e APP_ENV=local -e SEED_DEFAULT_PASSWORD=<mật-khẩu> app php artisan db:seed
docker compose --env-file docker/app.env run --rm app php artisan orders:auto-complete-activate
```

### Chạy, dừng, xem log

```powershell
docker compose --env-file docker/app.env up -d        # khởi động; chạy lại sau khi sửa app.env
docker compose --env-file docker/app.env ps           # trạng thái
docker compose --env-file docker/app.env logs -f app queue scheduler web
docker compose --env-file docker/app.env exec app tail -n 100 storage/logs/integrations.log
docker compose --env-file docker/app.env down         # dừng, giữ dữ liệu
```

- API: `http://127.0.0.1:8080/api/v1`; web quản trị: `http://localhost:8080/admin/login`. Đổi cổng bằng `HTTP_PORT` và `APP_URL`.
- Với ứng dụng Flutter, đặt `API_BASE_URL` theo cổng 8080 (máy ảo: `http://10.0.2.2:8080/api/v1`; điện thoại qua USB: `adb reverse tcp:8080 tcp:8080`).
- Khi mã nguồn thay đổi, chạy `build` rồi `up -d`; nếu có migration mới, sao lưu CSDL rồi chạy lại `migrate --force`.

### Dữ liệu và bí mật

- CSDL nằm trong volume `gofoody-release_db-data`, file ứng dụng và log trong `gofoody-release_storage`. `down -v` hoặc xóa volume sẽ **mất toàn bộ dữ liệu**.
- `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` chỉ có hiệu lực khi volume CSDL được tạo lần đầu.
- Không commit `docker/app.env`.

### Phạm vi

Cấu hình này dành cho chạy cục bộ: chỉ HTTP, chỉ nghe trên `127.0.0.1`. Triển khai máy chủ thật còn cần tên miền, HTTPS, tường lửa, sao lưu CSDL định kỳ và cập nhật URL tại các nhà cung cấp (VNPay, Google, Firebase).

## Bảo mật và lưu ý vận hành

- **Không commit** `.env`, `env/*.json` (trừ `*.example.json`), service account Firebase, keystore, `key.properties`. `.gitignore` đã loại trừ các file này; vẫn nên kiểm tra `git status` trước mỗi commit.
- **Khóa phía client có thể bị trích xuất:** mọi giá trị trong `env/*.json` được nhúng vào APK. Giới hạn quyền các khóa này trên console của nhà cung cấp (MapTiler theo ứng dụng Android, Firebase API key theo package và SHA). Khóa bí mật (AI, Cloudinary secret, service account, VNPay hash secret) chỉ đặt ở backend.
- **Đồng bộ quyền Firebase:** khi tài khoản bị khóa, đổi vai trò hoặc đặt lại mật khẩu, API Laravel chặn ngay lập tức. Quyền chat trên Firestore được đồng bộ sau đó qua hàng đợi; nếu đồng bộ lỗi, tác vụ `accounts:security-sync` thử lại mỗi phút. Cho đến khi đồng bộ thành công, phiên chat Firebase đã cấp trước đó có thể vẫn truy cập được, vì vậy cần luôn chạy `queue:work` và `schedule:work`, đồng thời theo dõi log khi có sự cố kết nối tới Firebase.
- **Máy chủ:** đặt `APP_DEBUG=false`, dùng HTTPS; sau khi cấu hình xong chạy `php artisan config:cache` và `php artisan route:cache`, chạy lại khi đổi `.env`. Không cache cấu hình trên máy phát triển.
- Đổi mật khẩu hoặc xóa các tài khoản mẫu, đặt mật khẩu quản trị mạnh.
- Hệ thống được kiểm thử với VNPay Sandbox và dự án Firebase thử nghiệm. Trước khi vận hành thật cần đánh giá thêm hạ tầng, sao lưu, giám sát và cấu hình nhà cung cấp.
