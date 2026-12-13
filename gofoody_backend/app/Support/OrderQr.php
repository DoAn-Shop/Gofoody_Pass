<?php

namespace App\Support;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

// QR đơn: một nguồn URL duy nhất cho API chi tiết đơn (qr_url) và phiếu in admin.
// https://<host cố định>/o/<token> để camera/app quét thông dụng mở được (Android App Links); app Flutter vẽ đúng qr_url backend trả.
// Chỉ chứa token ngẫu nhiên, không id/mã đơn/PII/OTP; token không phải quyền xem đơn (backend vẫn kiểm đăng nhập + chủ đơn/shipper).
final class OrderQr
{
    public static function uri(string $token): string
    {
        return rtrim((string) config('gofoody.qr.base_url'), '/').'/o/'.$token;
    }

    // SVG nội tuyến (không CDN, không ghi file/DB). Bỏ khai báo <?xml để nhúng thẳng vào HTML.
    public static function svg(string $token, int $size = 132): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle($size, 2), new SvgImageBackEnd)))->writeString(self::uri($token));

        return preg_replace('/^<\?xml[^>]*>\s*/', '', $svg);
    }
}
