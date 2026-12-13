<?php

namespace App\Services\Firebase;

use GuzzleHttp\ClientInterface;
use Kreait\Firebase\Factory;
use RuntimeException;

// Firestore REST bằng client đã xác thực của kreait (không thêm package google/cloud-firestore). Dùng chung cho dọn dữ liệu
// và đồng bộ ủy quyền chat. Test ghi đè client() bằng Guzzle MockHandler.
abstract class FirestoreRestClient
{
    protected const FIRESTORE = 'https://firestore.googleapis.com/v1/';

    // Project lấy từ chính service account dùng để gọi API (cùng nguồn với Auth::deleteUser), và phải trùng
    // services.firebase_web.projectId (project app/web chat dùng). Thiếu, sai định dạng hay lệch → dừng, không gửi request nào.
    protected function projectId(): string
    {
        $credentials = $this->credentials();
        $data = is_array($credentials) ? $credentials
            : (is_string($credentials) && is_file($credentials) ? json_decode((string) file_get_contents($credentials), true) : null);
        $id = is_array($data) ? ($data['project_id'] ?? null) : null;

        if (! is_string($id) || ! preg_match('/^[a-z][a-z0-9-]{4,28}[a-z0-9]$/', $id)) {
            throw new RuntimeException('firebase project id thiếu hoặc không hợp lệ');
        }
        if ($id !== config('services.firebase_web.projectId')) {
            throw new RuntimeException('firebase project id của service account không khớp cấu hình web');
        }

        return $id;
    }

    protected function database(): string
    {
        return 'projects/'.$this->projectId().'/databases/(default)';
    }

    private function credentials(): mixed
    {
        $credentials = config('firebase.projects.'.config('firebase.default', 'app').'.credentials');
        if (is_string($credentials) && ! str_starts_with($credentials, '/') && ! preg_match('/^[A-Za-z]:[\\\\\/]/', $credentials)) {
            $credentials = base_path($credentials);
        }

        return $credentials;
    }

    protected function client(): ClientInterface
    {
        return (new Factory)->withServiceAccount($this->credentials())->createApiClient();
    }
}
