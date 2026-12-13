<?php

namespace App\Services\Shipping;

use App\Services\Settings\SettingService;

// Phí giao hàng và bán kính giao. Dùng chung cho /addresses, /shipping/quote và đặt đơn:
// km = round(Haversine × distance_factor, 1); phí = cơ bản + max(0, km − km miễn phí) × giá/km; 0 nếu subtotal ≥ ngưỡng.
class ShippingFeeService
{
    private const EARTH_RADIUS_KM = 6371;

    // Settings nạp lười, 1 query cho mỗi instance (mỗi request): GET /addresses nhiều địa chỉ chỉ đọc settings 1 lần.
    private ?array $values = null;

    public function __construct(private readonly SettingService $settings) {}

    /** @return array{distance_km: float, shipping_fee: ?int, in_range: bool, max_radius_km: int, free_ship_threshold: int} */
    public function quote(float $lat, float $lng, ?int $subtotal = null): array
    {
        $s = $this->values ??= $this->settings->values([
            'store_lat', 'store_lng', 'distance_factor', 'shipping_base_fee', 'shipping_fee_per_km',
            'shipping_free_km', 'shipping_max_radius_km', 'shipping_free_threshold',
        ]);

        // Tính theo đơn vị 0,1 km (số nguyên) để phí không lệch vì sai số số thực.
        $km10 = (int) round($this->haversineKm($s['store_lat'], $s['store_lng'], $lat, $lng) * $s['distance_factor'] * 10);
        $inRange = $km10 <= $s['shipping_max_radius_km'] * 10; // so trên km đã làm tròn – đúng số app hiển thị

        $fee = match (true) {
            ! $inRange => null,
            $subtotal !== null && $subtotal >= $s['shipping_free_threshold'] => 0,
            default => $s['shipping_base_fee'] + intdiv(max(0, $km10 - $s['shipping_free_km'] * 10) * $s['shipping_fee_per_km'], 10),
        };

        return [
            'distance_km' => $km10 / 10.0,
            'shipping_fee' => $fee,
            'in_range' => $inRange,
            'max_radius_km' => $s['shipping_max_radius_km'],
            'free_ship_threshold' => $s['shipping_free_threshold'],
        ];
    }

    private function haversineKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $a = sin(deg2rad($lat2 - $lat1) / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin(deg2rad($lng2 - $lng1) / 2) ** 2;

        return 2 * self::EARTH_RADIUS_KM * asin(min(1.0, sqrt($a)));
    }
}
