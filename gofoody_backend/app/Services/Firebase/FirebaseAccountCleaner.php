<?php

namespace App\Services\Firebase;

use GuzzleHttp\ClientInterface;
use Kreait\Firebase\Contract\Auth;
use Kreait\Firebase\Exception\Auth\UserNotFound;
use RuntimeException;

// Dọn dữ liệu Firebase của tài khoản đã xóa. Mọi thao tác lặp lại an toàn (không tồn tại = thành công).
// Firestore REST, project id và client: FirestoreRestClient.
class FirebaseAccountCleaner extends FirestoreRestClient
{
    // User do signInWithCustomToken tạo ra (uid "u_{id}").
    public function deleteAuthUser(string $uid): void
    {
        try {
            app(Auth::class)->deleteUser($uid);
        } catch (UserNotFound) {
            // đã không còn
        }
    }

    // Phòng chat của khách (support_rooms/u_{id}) và toàn bộ tin nhắn bên trong. Phòng chỉ thuộc một khách,
    // tin của nhân viên trong phòng là một phần cuộc hội thoại đó; tin ở phòng của khách khác không bị đụng tới.
    // shortcut: xóa từng tin (trang 300), đủ cho lượng chat hiện tại; nhiều nghìn tin/phòng thì chuyển sang batchWrite.
    // Giới hạn mỗi lần chạy để kết thúc trước khi khóa 900 s của AccountCleanupService hết hạn (không tuyệt đối:
    // một request có thể chờ tới timeout 20 s). Vượt giới hạn → ném lỗi, việc ở `failed`, lần sau chạy tiếp từ phần còn lại.
    protected const MAX_PAGES = 50;

    protected const TIME_BUDGET_SECONDS = 600;

    public function deleteSupportRoom(string $roomId): void
    {
        if (! preg_match('/^u_[1-9][0-9]*$/', $roomId)) {
            throw new RuntimeException('room id không hợp lệ');
        }
        $database = 'projects/'.$this->projectId().'/databases/(default)'; // kiểm project trước mọi request
        $room = $database.'/documents/support_rooms/'.$roomId;
        $client = $this->client();
        $deadline = $this->now() + static::TIME_BUDGET_SECONDS;

        // Database phải trả đúng 200. 404 (sai project/chưa tạo database), 401/403, 5xx, timeout → dừng (fail closed),
        // vì list tin của database không tồn tại cũng có thể "rỗng" và việc sẽ bị đánh dấu xong sai.
        $this->send($client, 'GET', $database, 'database', false);

        for ($pages = 0; ; $pages++) {
            if ($pages >= static::MAX_PAGES) {
                throw new RuntimeException('firestore dọn phòng vượt giới hạn trang');
            }
            $this->ensureWithin($deadline);
            // List tin của phòng không tồn tại vẫn trả 200 rỗng → 404 ở đây là bất thường, không coi là đã dọn.
            $docs = $this->send($client, 'GET', $room.'/messages?pageSize=300&mask.fieldPaths=createdAt', 'list', false)['documents'] ?? [];
            if ($docs === []) {
                break;
            }
            foreach ($docs as $doc) {
                if (! str_starts_with($doc['name'] ?? '', $room.'/messages/')) {
                    throw new RuntimeException('firestore trả tài liệu ngoài phòng cần dọn');
                }
                $this->ensureWithin($deadline);
                $this->send($client, 'DELETE', $doc['name'], 'delete'); // 404 = tin đã bị xóa trước đó
            }
        }

        $this->send($client, 'DELETE', $room, 'delete'); // 404 = phòng đã không còn
    }

    private function ensureWithin(float $deadline): void
    {
        if ($this->now() > $deadline) {
            throw new RuntimeException('firestore dọn phòng vượt giới hạn thời gian');
        }
    }

    protected function now(): float
    {
        return microtime(true);
    }

    private function send(ClientInterface $client, string $method, string $path, string $kind, bool $missingOk = true): array
    {
        $response = $client->request($method, self::FIRESTORE.$path, ['http_errors' => false, 'timeout' => 20]);
        $status = $response->getStatusCode();
        if ($status === 404 && $missingOk) {
            return [];
        }
        if ($status !== 200) {
            throw new RuntimeException("firestore {$kind} {$status}");
        }

        return json_decode((string) $response->getBody(), true) ?: [];
    }
}
