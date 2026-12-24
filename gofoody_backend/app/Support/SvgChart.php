<?php

namespace App\Support;

final class SvgChart
{
    /** Trục tiền: đơn vị theo giá trị lớn nhất, vạch chia tròn 1/2/5 × 10ⁿ. @return array{unit: int, label: string, top: int, ticks: list<int>} */
    public static function axis(int $max): array
    {
        [$unit, $label] = match (true) {
            $max >= 1_000_000 => [1_000_000, 'triệu đồng'],
            $max >= 1000 => [1000, 'nghìn đồng'],
            default => [1, 'đồng'],
        };
        $power = 10 ** (strlen((string) intdiv(max($max, 1), 5)) - 1);
        foreach ([1, 2, 5, 10] as $base) {
            $step = (int) $base * $power;
            if ($step * 5 >= $max) {
                break;
            }
        }
        $ticks = range(0, max(1, (int) ceil($max / $step)) * $step, $step);

        return ['unit' => $unit, 'label' => $label, 'top' => end($ticks), 'ticks' => $ticks];
    }

    // Số theo đơn vị trục, 1 chữ số lẻ; số nhỏ hơn thì thêm chữ số lẻ để không thành 0.
    public static function scaled(int $value, int $unit): string
    {
        $decimals = 1;
        while ($value > 0 && $value * 10 ** $decimals < $unit) {
            $decimals++;
        }
        $text = number_format($value / $unit, $decimals, ',', '.');

        return rtrim(rtrim($text, '0'), ',') ?: '0';
    }

    // Lát tròn tâm (100,100) bán kính 96 trong khung 200×200; $from, $to là phần của cả vòng (0–1), bắt đầu từ 12 giờ.
    public static function slice(float $from, float $to): string
    {
        if ($to - $from >= 1) {
            return 'M100,4A96,96 0 1 1 100,196A96,96 0 1 1 100,4Z';
        }
        [$x1, $y1] = self::point($from, 96);
        [$x2, $y2] = self::point($to, 96);

        return sprintf('M100,100L%.2F,%.2FA96,96 0 %d 1 %.2F,%.2FZ', $x1, $y1, $to - $from > 0.5 ? 1 : 0, $x2, $y2);
    }

    /** @return array{float, float} */
    public static function point(float $turn, float $radius): array
    {
        return [100 + $radius * sin(2 * M_PI * $turn), 100 - $radius * cos(2 * M_PI * $turn)];
    }
}
