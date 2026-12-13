<?php

namespace App\Console\Commands;

use App\Services\Media\CloudinaryService;
use Illuminate\Console\Command;
use Illuminate\Http\File;
use Throwable;

class CloudinaryCheck extends Command
{
    protected $signature = 'cloudinary:check';

    protected $description = 'Kiểm tra Cloudinary: [1] cấu hình, [2] upload 1 ảnh PNG 1x1 tự tạo, [3] xóa đúng ảnh đó (không in key, secret, chữ ký)';

    // PNG 1x1 trong suốt, tự tạo tại chỗ để không phụ thuộc file ảnh nào trên máy.
    private const PNG_1X1 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    public function handle(CloudinaryService $cloudinary): int
    {
        if ($missing = $cloudinary->missingConfig()) {
            foreach ($missing as $name => $reason) {
                $this->error($reason === 'placeholder' ? "[1] $name còn placeholder – điền giá trị thật trong .env" : "[1] Thiếu $name trong .env");
            }
            $this->line('    Xem README.md mục "Cloudinary", sau đó chạy php artisan config:clear.');

            return self::FAILURE;
        }
        $this->info('[1] OK – đã cấu hình đủ 4 biến CLOUDINARY_*.');

        $path = tempnam(sys_get_temp_dir(), 'gfcheck');
        file_put_contents($path, base64_decode(self::PNG_1X1));

        try {
            $uploaded = $cloudinary->upload(new File($path), '_check');
            $this->info("[2] OK – đã upload: public_id = {$uploaded['public_id']}, {$uploaded['bytes']} byte.");

            $cloudinary->destroy($uploaded['public_id']);
            $this->info('[3] OK – đã xóa ảnh vừa upload.');
        } catch (Throwable $e) {
            $this->error('Thất bại: '.$e->getMessage());
            $this->line('    Xem chi tiết trong storage/logs/integrations-*.log (đã che key). Sai key/secret → kiểm tra lại .env; mất mạng/SSL → README.md mục "Chứng chỉ SSL cho PHP".');

            return self::FAILURE;
        } finally {
            @unlink($path);
        }

        return self::SUCCESS;
    }
}
