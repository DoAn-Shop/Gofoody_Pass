<?php

namespace App\Services\Firebase;

use App\Enums\UserStatus;
use App\Models\User;
use RuntimeException;

// Tài liệu Firestore authz/u_{id} = {v, role, active, updatedAt} do server sở hữu (Rules cấm client đọc/ghi).
// Rules chỉ cho vào chat khi active, role trùng claim `role` và v trùng claim `av` của token → token cũ (kể cả khi role/status
// quay về giá trị cũ) bị từ chối ngay khi tài liệu được cập nhật.
// Ghi ĐƠN ĐIỆU: nội dung luôn lấy từ CSDL hiện tại (không theo payload của việc đến muộn) và chỉ ghi khi v mới > v đang lưu,
// có điều kiện updateTime/exists (Firestore precondition) → hai lượt ghi chen nhau không lùi phiên bản.
class FirebaseAuthzPublisher extends FirestoreRestClient
{
    private const ATTEMPTS = 3;

    // Ném lỗi nếu không xác nhận được bản đang lưu đã >= phiên bản hiện tại (caller tính là CHƯA đồng bộ).
    public function publish(int $userId): void
    {
        $doc = $this->database().'/documents/authz/u_'.$userId;
        $client = $this->client();

        for ($i = 0; $i < self::ATTEMPTS; $i++) {
            $response = $client->request('GET', self::FIRESTORE.$doc, ['http_errors' => false, 'timeout' => 10]);
            $status = $response->getStatusCode();
            if ($status !== 200 && $status !== 404) {
                throw new RuntimeException("firestore authz get {$status}");
            }
            $stored = $status === 200 ? json_decode((string) $response->getBody(), true) : null;
            $storedV = isset($stored['fields']['v']['integerValue']) ? (int) $stored['fields']['v']['integerValue'] : null;

            $state = $this->state($userId, $storedV, ($stored['fields']['active']['booleanValue'] ?? null) === false);
            if ($state === null) {
                return; // đã có phiên bản bằng hoặc mới hơn
            }

            $precondition = $stored === null ? 'currentDocument.exists=false' : 'currentDocument.updateTime='.rawurlencode($stored['updateTime']);
            $write = $client->request('PATCH', self::FIRESTORE.$doc.'?'.$precondition, [
                'http_errors' => false, 'timeout' => 10,
                'json' => ['fields' => [
                    'v' => ['integerValue' => (string) $state['v']],
                    'role' => ['stringValue' => $state['role']],
                    'active' => ['booleanValue' => $state['active']],
                    'updatedAt' => ['timestampValue' => now()->utc()->format('Y-m-d\TH:i:s.u\Z')],
                ]],
            ]);
            $code = $write->getStatusCode();
            if ($code === 200) {
                return;
            }
            if ($code !== 400 && $code !== 409) { // 400 FAILED_PRECONDITION / 409 ALREADY_EXISTS = có lượt ghi khác chen vào → đọc lại
                throw new RuntimeException("firestore authz write {$code}");
            }
        }

        throw new RuntimeException('firestore authz ghi xung đột liên tục');
    }

    /** @return array{v: int, role: string, active: bool}|null null = bản đang lưu đã mới bằng/hơn */
    private function state(int $userId, ?int $storedV, bool $storedInactive): ?array
    {
        $user = User::query()->whereKey($userId)->first(['id', 'role', 'status', 'authz_version']);
        if ($user === null) {
            // Tài khoản đã xóa cứng (id không tái dùng): chặn hẳn bằng phiên bản vượt bản đang lưu; chưa có tài liệu = Rules đã từ chối.
            return $storedV === null || $storedInactive ? null : ['v' => $storedV + 1, 'role' => '', 'active' => false];
        }
        $v = (int) $user->authz_version;
        if ($storedV !== null && $storedV >= $v) {
            return null;
        }

        return ['v' => $v, 'role' => $user->role->value, 'active' => $user->status === UserStatus::Active];
    }
}
