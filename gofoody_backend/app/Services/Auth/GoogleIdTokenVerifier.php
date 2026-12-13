<?php

namespace App\Services\Auth;

use App\Exceptions\BusinessException;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

// Xác minh Google ID token bằng firebase/php-jwt. google/auth AccessToken::verify() cần phpseclib (không có trong vendor).
// JWT::decode chỉ kiểm chữ ký và exp/nbf/iat KHI claim có mặt → iss, aud, exp/iat bắt buộc, email_verified, sub kiểm ở đây.
// Không bao giờ log hay lưu chính token.
class GoogleIdTokenVerifier
{
    public const JWKS_URL = 'https://www.googleapis.com/oauth2/v3/certs';

    public const CACHE_KEY = 'google_id_token_jwks';

    private const ISSUERS = ['accounts.google.com', 'https://accounts.google.com'];

    private const LEEWAY_SECONDS = 60;

    /** @return array{sub: string, email: string, name: ?string} */
    public function verify(string $idToken): array
    {
        $clientId = config('services.google.client_id');
        if (! is_string($clientId) || $clientId === '') {
            throw new BusinessException('GOOGLE_UNAVAILABLE', 503);
        }

        $claims = $this->decode($idToken);

        $sub = $claims['sub'] ?? null;
        $email = $claims['email'] ?? null;
        if (! in_array($claims['iss'] ?? null, self::ISSUERS, true)
            || ($claims['aud'] ?? null) !== $clientId
            || ! is_numeric($claims['exp'] ?? null)
            || ! is_numeric($claims['iat'] ?? null)
            || ! is_string($sub) || $sub === '' || strlen($sub) > 255
            || ! is_string($email) || strlen($email) > 150 || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new BusinessException('GOOGLE_TOKEN_INVALID', 401);
        }
        if (($claims['email_verified'] ?? null) !== true) {
            throw new BusinessException('GOOGLE_EMAIL_UNVERIFIED', 403);
        }

        $name = is_string($claims['name'] ?? null) ? trim($claims['name']) : '';

        return ['sub' => $sub, 'email' => mb_strtolower($email), 'name' => $name === '' ? null : $name];
    }

    /** @return array<string, mixed> */
    private function decode(string $idToken): array
    {
        $header = json_decode(JWT::urlsafeB64Decode(explode('.', $idToken)[0]), true);
        $kid = is_array($header) ? ($header['kid'] ?? null) : null;
        if (! is_string($kid) || $kid === '') {
            throw new BusinessException('GOOGLE_TOKEN_INVALID', 401);
        }

        $keys = $this->keys();
        // Google xoay khóa: kid lạ thì tải lại tối đa 1 lần/phút (kid giả không làm server gọi Google liên tục).
        if (! isset($keys[$kid]) && Cache::add(self::CACHE_KEY.':refresh', true, 60)) {
            $keys = $this->keys(refresh: true);
        }
        if (! isset($keys[$kid])) {
            throw new BusinessException('GOOGLE_TOKEN_INVALID', 401);
        }

        $leeway = JWT::$leeway;
        JWT::$leeway = self::LEEWAY_SECONDS;
        try {
            // Key cố định RS256: header alg khác (none, HS256…) bị JWT::decode từ chối.
            return (array) JWT::decode($idToken, $keys[$kid]);
        } catch (Throwable) {
            throw new BusinessException('GOOGLE_TOKEN_INVALID', 401);
        } finally {
            JWT::$leeway = $leeway;
        }
    }

    /** @return array<string, Key> */
    private function keys(bool $refresh = false): array
    {
        $jwks = $refresh ? null : Cache::get(self::CACHE_KEY);
        $fresh = ! is_array($jwks);

        try {
            if ($fresh) {
                $response = Http::timeout(5)->get(self::JWKS_URL)->throw();
                $jwks = $response->json();
            }
            $rsa = array_values(array_filter(
                is_array($jwks) && is_array($jwks['keys'] ?? null) ? $jwks['keys'] : [],
                fn ($k) => is_array($k) && ($k['kty'] ?? null) === 'RSA' && ($k['alg'] ?? 'RS256') === 'RS256',
            ));
            $keys = JWK::parseKeySet(['keys' => $rsa], 'RS256');
        } catch (Throwable $e) {
            Log::warning('google_jwks_unavailable', ['error' => $e::class]);
            throw new BusinessException('GOOGLE_UNAVAILABLE', 503);
        }

        if ($fresh) {
            Cache::put(self::CACHE_KEY, $jwks, $this->maxAge($response->header('Cache-Control')));
        }

        return $keys;
    }

    private function maxAge(string $cacheControl): int
    {
        return preg_match('/max-age=(\d+)/', $cacheControl, $m) ? min(max((int) $m[1], 60), 86400) : 3600;
    }
}
