<?php

namespace App\Services\Media;

use App\Exceptions\BusinessException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\File\File;
use Throwable;

// Upload/xóa ảnh Cloudinary bằng HTTP client của Laravel. Chữ ký: https://cloudinary.com/documentation/authentication_signatures
class CloudinaryService
{
    public const MAX_MB = 5;

    private const MIMES = ['image/jpeg', 'image/png', 'image/webp'];

    private const ALLOWED_FORMATS = 'jpg,jpeg,png,webp';

    // Thu nhỏ ảnh rộng hơn 1200px ngay khi upload để tiết kiệm dung lượng gói Free.
    private const TRANSFORMATION = 'c_limit,w_1200';

    /**
     * Biến .env chưa cấu hình: [tên biến => 'missing' | 'placeholder'] (rỗng = đủ).
     * Giá trị dạng {{...}} chép nguyên từ .env.example coi là chưa cấu hình.
     *
     * @return array<string, 'missing'|'placeholder'>
     */
    public function missingConfig(): array
    {
        $env = ['cloud_name' => 'CLOUDINARY_CLOUD_NAME', 'api_key' => 'CLOUDINARY_API_KEY', 'api_secret' => 'CLOUDINARY_API_SECRET', 'folder' => 'CLOUDINARY_FOLDER'];
        $missing = [];
        foreach ($env as $key => $name) {
            $value = config("gofoody.cloudinary.$key");
            if (blank($value)) {
                $missing[$name] = 'missing';
            } elseif (preg_match('/^\{\{.*\}\}$/', trim((string) $value))) {
                $missing[$name] = 'placeholder';
            }
        }

        return $missing;
    }

    /**
     * Upload ảnh vào {CLOUDINARY_FOLDER}/{$folder}. Không tự thử lại (có thể tạo ảnh trùng).
     * $maxMb: giới hạn dung lượng (null = MAX_MB cho ảnh sản phẩm; avatar truyền 2).
     * $name: tên ảnh tự đặt (ảnh chat) → public_id = {folder}/{$folder}/{$name}, URL có đúng đường dẫn đó
     * ở cả chế độ thư mục cố định lẫn động của Cloudinary; null = Cloudinary tự sinh tên trong folder.
     *
     * @return array{url: string, public_id: string, bytes: int}
     */
    public function upload(File $file, string $folder, ?int $maxMb = null, ?string $name = null): array
    {
        $this->ensureConfigured();
        $contents = $this->readImage($file, $maxMb ?? self::MAX_MB);

        $path = config('gofoody.cloudinary.folder').'/'.$folder;
        $params = [
            'allowed_formats' => self::ALLOWED_FORMATS,
            ...($name === null ? ['folder' => $path] : ['public_id' => $path.'/'.$name]),
            'timestamp' => time(),
            'transformation' => self::TRANSFORMATION,
        ];

        try {
            $response = $this->client()->asMultipart()
                ->attach('file', $contents, $file->getFilename())
                ->post($this->endpoint('upload'), $this->signed($params));
        } catch (ConnectionException $e) {
            $this->fail('upload', null, $e->getMessage());
        }

        if ($response->status() === 400) {
            // 400 = Cloudinary không đọc được ảnh (file hỏng, sai định dạng thật) → lỗi dữ liệu người dùng.
            $this->log('warning', 'upload', $response);
            throw ValidationException::withMessages(['image' => __('api.image.unreadable')]);
        }

        if (! $response->successful() || ! $response->json('secure_url') || ! $response->json('public_id')) {
            $this->fail('upload', $response);
        }

        return ['url' => $response->json('secure_url'), 'public_id' => $response->json('public_id'), 'bytes' => (int) $response->json('bytes')];
    }

    // Xóa theo public_id; "not found" coi là thành công nên gọi lại nhiều lần vẫn an toàn.
    public function destroy(string $publicId): void
    {
        $this->ensureConfigured();

        $params = ['invalidate' => 'true', 'public_id' => $publicId, 'timestamp' => time()];

        try {
            // Xóa là thao tác lặp được nên thử lại khi lỗi kết nối.
            $response = $this->client()->asForm()
                ->retry(3, 300, fn ($e) => $e instanceof ConnectionException, throw: false)
                ->post($this->endpoint('destroy'), $this->signed($params));
        } catch (ConnectionException $e) {
            $this->fail('destroy', null, $e->getMessage());
        }

        if (! $response->successful() || ! in_array($response->json('result'), ['ok', 'not found'], true)) {
            $this->fail('destroy', $response);
        }
    }

    // Xóa mọi ảnh dưới một thư mục (Admin API, Basic auth). Lặp khi Cloudinary báo "partial" (tối đa 1000 ảnh/lượt).
    // Thư mục rỗng/không tồn tại = thành công nên gọi lại an toàn. $folder tương đối với CLOUDINARY_FOLDER, ví dụ "chat/u_5".
    public function destroyFolder(string $folder): void
    {
        $this->ensureConfigured();
        $prefix = config('gofoody.cloudinary.folder').'/'.trim($folder, '/').'/';
        $url = 'https://api.cloudinary.com/v1_1/'.config('gofoody.cloudinary.cloud_name').'/resources/image/upload';

        for ($round = 0; $round < 20; $round++) {
            try {
                $response = $this->client()->withBasicAuth((string) config('gofoody.cloudinary.api_key'), (string) config('gofoody.cloudinary.api_secret'))
                    ->retry(3, 300, fn ($e) => $e instanceof ConnectionException, throw: false)
                    ->delete($url.'?'.http_build_query(['prefix' => $prefix]));
            } catch (ConnectionException $e) {
                $this->fail('destroy_folder', null, $e->getMessage());
            }
            if (! $response->successful()) {
                $this->fail('destroy_folder', $response);
            }
            if (! $response->json('partial')) {
                return;
            }
        }
        $this->fail('destroy_folder', null, 'quá nhiều ảnh');
    }

    // Xóa ảnh không còn dùng (bù trừ khi ghi DB lỗi, ảnh avatar cũ); lỗi thì ghi log để dọn tay, không ném.
    public function discard(string $publicId): void
    {
        try {
            $this->destroy($publicId);
        } catch (Throwable) {
            Log::channel('integrations')->warning('cloudinary ảnh mồ côi cần xóa tay', ['public_id' => $publicId]);
        }
    }

    // SHA-1(tham số sắp a→z dạng k=v nối bằng & + api_secret); file, cloud_name, resource_type, api_key không ký.
    public function sign(array $params): string
    {
        $params = array_filter($params, fn ($v) => $v !== null && $v !== '');
        ksort($params);
        $toSign = implode('&', array_map(fn ($k, $v) => "$k=$v", array_keys($params), $params));

        return sha1($toSign.config('gofoody.cloudinary.api_secret'));
    }

    private function signed(array $params): array
    {
        return $params + ['api_key' => config('gofoody.cloudinary.api_key'), 'signature' => $this->sign($params)];
    }

    private function client()
    {
        return Http::acceptJson()->connectTimeout(5)->timeout(30);
    }

    private function endpoint(string $action): string
    {
        return 'https://api.cloudinary.com/v1_1/'.config('gofoody.cloudinary.cloud_name').'/image/'.$action;
    }

    private function ensureConfigured(): void
    {
        if ($missing = $this->missingConfig()) {
            Log::channel('integrations')->error('cloudinary chưa cấu hình', ['missing' => $missing]);
            throw new BusinessException('SERVICE_UNAVAILABLE', 503);
        }
    }

    // Kiểm dung lượng trước khi đọc (file quá lớn không vào bộ nhớ), rồi kiểm MIME thật theo nội dung (fileinfo), không tin đuôi file hay MIME client gửi.
    private function readImage(File $file, int $maxMb): string
    {
        // isFile() trước: getSize() ném RuntimeException khi file không tồn tại.
        if ($file->isFile() && $file->getSize() > $maxMb * 1024 * 1024) {
            throw ValidationException::withMessages(['image' => __('api.image.too_large', ['max' => $maxMb])]);
        }
        $contents = $file->isFile() ? @file_get_contents($file->getPathname()) : false;
        if ($contents === false) {
            throw ValidationException::withMessages(['image' => __('api.image.unreadable')]);
        }
        if (! in_array((new \finfo(FILEINFO_MIME_TYPE))->buffer($contents), self::MIMES, true)) {
            throw ValidationException::withMessages(['image' => __('api.image.format')]);
        }

        return $contents;
    }

    // Mất mạng, timeout, sai key/chữ ký (401/403), 420 (giới hạn tần suất – theo docs chỉ Admin API), 5xx... → 503.
    private function fail(string $op, ?Response $response, ?string $error = null): never
    {
        $this->log($response && in_array($response->status(), [401, 403], true) ? 'critical' : 'error', $op, $response, $error);
        throw new BusinessException('SERVICE_UNAVAILABLE', 503);
    }

    private function log(string $level, string $op, ?Response $response, ?string $error = null): void
    {
        $message = $error ?? (string) ($response?->json('error.message') ?? $response?->json('result') ?? '');
        // Che api_key/secret phòng khi Cloudinary lặp lại trong câu lỗi ("Invalid api_key ..."); không bao giờ ghi params/chữ ký.
        $message = str_replace(array_filter([config('gofoody.cloudinary.api_key'), config('gofoody.cloudinary.api_secret')]), '***', $message);

        Log::channel('integrations')->log($level, "cloudinary $op thất bại", ['status' => $response?->status(), 'message' => $message]);
    }
}
