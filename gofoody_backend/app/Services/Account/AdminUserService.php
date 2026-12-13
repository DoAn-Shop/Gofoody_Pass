<?php

namespace App\Services\Account;

use App\Enums\ActorRole;
use App\Enums\AdminAction;
use App\Enums\AssignmentStatus;
use App\Enums\MinigameAttemptStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PostReportStatus;
use App\Enums\ReviewReportStatus;
use App\Enums\SupportRequestStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Exceptions\BusinessException;
use App\Models\AdminActivityLog;
use App\Models\DeliveryAssignment;
use App\Models\User;
use App\Services\Vip\VipService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

// Quản lý tài khoản trên web quản trị, chỉ admin. Khóa chỉ đổi status, không xóa dữ liệu; role chỉ đổi Staff↔Shipper qua update(); không thao tác trên tài khoản admin.
class AdminUserService
{
    public function __construct(private readonly VipService $vip, private readonly AccountSecuritySync $security) {}

    // $filters đã qua Form Request. Không gồm tài khoản đã xóa mềm.
    public function paginate(array $filters): LengthAwarePaginator
    {
        $keyword = trim((string) ($filters['q'] ?? ''));
        $like = '%'.addcslashes($keyword, '%_\\').'%';

        return User::query()
            ->select('users.*')
            // Chi tiêu hợp lệ bằng subquery tương quan trong cùng câu SELECT, không N+1. Chỉ ý nghĩa với khách hàng.
            ->addSelect(['vip_spend' => $this->vip->spendQuery()->whereColumn('orders.user_id', 'users.id')])
            ->when($filters['role'] ?? null, fn ($q, $role) => $q->where('role', $role))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($keyword !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('phone', 'like', $like)))
            ->withCount(['deliveryAssignments as active_deliveries_count' => fn ($q) => $q->where('status', AssignmentStatus::Active)])
            ->orderByDesc('id')
            ->paginate(20)->withQueryString();
    }

    // Chỉ tạo staff/shipper (Form Request đã giới hạn role); mật khẩu được cast 'hashed'.
    // Nhật ký chỉ ghi role, không ghi mật khẩu/email/SĐT.
    // Không có password = tạo bằng lời mời. Mật khẩu ngẫu nhiên không ai biết (như tài khoản Google) nên chưa đăng nhập được
    // tới khi người được mời tự đặt qua liên kết email; invitation_pending_at khác null làm dấu "chưa nhận lời mời" (chặn đăng nhập/quên mật khẩu).
    public function create(array $data, User $by): User
    {
        $invite = empty($data['password']);
        try {
            return DB::transaction(function () use ($data, $by, $invite) {
                $user = new User(['name' => $data['name'], 'email' => $data['email'], 'phone' => $data['phone'],
                    'password' => $invite ? bin2hex(random_bytes(32)) : $data['password'], 'locale' => app()->getLocale()]);
                $user->role = UserRole::from($data['role']);
                $user->status = UserStatus::Active;
                $user->invitation_pending_at = $invite ? now() : null;
                $user->save();
                AdminActivityLog::record($by, $invite ? AdminAction::UserInvited : AdminAction::UserCreated, 'user', $user->id, ['role' => $user->role->value]);

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            // Hai lượt tạo trùng cùng lọt qua rule unique: UK của CSDL chặn (giống AuthService::register).
            $field = User::withTrashed()->where('email', $data['email'])->exists() ? 'email' : 'phone';
            throw ValidationException::withMessages([$field => __('validation.unique', ['attribute' => __('validation.attributes.'.$field)])]);
        }
    }

    // Khóa: thu hồi mọi token Sanctum + session web (driver database) ngay; middleware account.active là lớp chặn thứ hai.
    // Khóa dòng user trước khi đếm assignment để không lọt một lượt phân công song song (DeliveryService::assign khóa lại shipper).
    public function lock(int $id, User $by): User
    {
        return DB::transaction(function () use ($id, $by) {
            $user = User::lockForUpdate()->findOrFail($id);
            $this->guard($user, $by);

            if ($user->role === UserRole::Shipper) {
                // Đọc thường, không lockForUpdate: assignment active chỉ sinh ra trong DeliveryService::assign(),
                // hàm đó khóa order rồi khóa dòng user này, nên đã bị chặn ở trên. Khóa thêm orders sẽ đảo thứ tự → deadlock.
                $codes = DeliveryAssignment::query()
                    ->where('shipper_id', $user->id)->where('delivery_assignments.status', AssignmentStatus::Active)
                    ->join('orders', 'orders.id', '=', 'delivery_assignments.order_id')
                    ->pluck('orders.code');
                if ($codes->isNotEmpty()) {
                    throw new BusinessException('SHIPPER_HAS_ACTIVE_DELIVERY', 409,
                        __('api.user.shipper_busy', ['name' => $user->name, 'count' => $codes->count(), 'codes' => $codes->implode(', ')]));
                }
            }

            if ($this->changeStatus($user, UserStatus::Locked, AdminAction::UserLocked, $by)) {
                $this->security->record($user, revoke: true); // authz mới + thu hồi Firebase qua outbox; khóa lại tài khoản đang khóa = không có sự kiện
            }
            $this->revokeSessions($user);

            return $user;
        });
    }

    // Admin sửa họ tên/SĐT/vai trò của nhân viên hoặc shipper khác mình. Không sửa admin, khách hay chính mình
    // (nên không thể tạo admin hay đụng tới admin cuối cùng); vai trò chỉ Staff↔Shipper. Email là danh tính đăng nhập, không sửa ở đây.
    // Nhật ký chỉ ghi tên trường đã đổi và vai trò from/to, không ghi SĐT hay mật khẩu. Trả null khi không có gì đổi.
    public function update(int $id, array $data, User $by): ?User
    {
        try {
            return DB::transaction(function () use ($id, $data, $by) {
                $user = User::lockForUpdate()->findOrFail($id);
                if ($user->id === $by->id || ! in_array($user->role, [UserRole::Staff, UserRole::Shipper], true)) {
                    throw new BusinessException('FORBIDDEN', 403, __('api.user.not_editable'));
                }
                $from = $user->role;
                $to = UserRole::from($data['role']);
                if ($from === UserRole::Shipper && $to !== UserRole::Shipper) {
                    // Cùng thứ tự khóa như lock(); DeliveryService::assign khóa lại dòng user này và kiểm role.
                    $codes = DeliveryAssignment::query()
                        ->where('shipper_id', $user->id)->where('delivery_assignments.status', AssignmentStatus::Active)
                        ->join('orders', 'orders.id', '=', 'delivery_assignments.order_id')
                        ->pluck('orders.code');
                    if ($codes->isNotEmpty()) {
                        throw new BusinessException('SHIPPER_HAS_ACTIVE_DELIVERY', 409,
                            __('api.user.role_busy', ['name' => $user->name, 'count' => $codes->count(), 'codes' => $codes->implode(', ')]));
                    }
                }

                $user->fill(['name' => $data['name'], 'phone' => $data['phone']]);
                $user->role = $to;
                $fields = array_keys($user->getDirty());
                if ($fields === []) {
                    return null;
                }
                $user->save();
                $changes = ['fields' => $fields];
                if ($from !== $to) {
                    $changes['role'] = ['from' => $from->value, 'to' => $to->value];
                    $this->revokeSessions($user); // phiên cũ mang vai trò cũ: buộc đăng nhập lại
                    $this->security->record($user, revoke: true); // token Firebase mang claim vai trò cũ bị Rules từ chối + thu hồi
                }
                AdminActivityLog::record($by, AdminAction::UserUpdated, 'user', $user->id, $changes);

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['phone' => __('validation.unique', ['attribute' => __('validation.attributes.phone')])]);
        }
    }

    // Gửi lại lời mời. Đổi mật khẩu ngẫu nhiên mới để mọi liên kết cũ hết hiệu lực (fp gắn với hash mật khẩu), không tạo tài khoản mới.
    // Khóa dòng user: không chen giữa lúc người được mời đang đặt mật khẩu (AccountLinkService::complete cũng khóa dòng này).
    public function resendInvitation(int $id, User $by): User
    {
        return DB::transaction(function () use ($id, $by) {
            $user = User::lockForUpdate()->findOrFail($id);
            if ($user->id === $by->id || ! $this->isPendingInvitation($user)) {
                throw new BusinessException('INVITATION_NOT_PENDING', 409, __('api.user.invite_not_pending'));
            }
            $user->password = bin2hex(random_bytes(32));
            $user->invitation_pending_at = now();
            $user->save();
            AdminActivityLog::record($by, AdminAction::UserInvited, 'user', $user->id, ['role' => $user->role->value, 'resent' => true]);

            return $user;
        });
    }

    // Còn chờ = staff/shipper đang hoạt động, có invitation_pending_at (chỉ AccountLinkService::complete xóa khi nhận lời mời).
    // Tài khoản bị khóa không gửi lại được (không mở khóa ngầm); khách hàng không bao giờ là lời mời.
    public function isPendingInvitation(User $user): bool
    {
        return $user->status === UserStatus::Active
            && in_array($user->role, [UserRole::Staff, UserRole::Shipper], true)
            && $user->invitation_pending_at !== null;
    }

    public function revokeSessions(User $user): void
    {
        $user->tokens()->delete();
        $user->forceFill(['fcm_token' => null])->save(); // không còn nhận push của phiên cũ
        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))->table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
        }
    }

    public function unlock(int $id, User $by): User
    {
        return DB::transaction(function () use ($id, $by) {
            $user = User::lockForUpdate()->findOrFail($id);
            $this->guard($user, $by);
            if ($this->changeStatus($user, UserStatus::Active, AdminAction::UserUnlocked, $by)) {
                // Phiên bản mới → token cấp trước khi khóa (av cũ) vẫn bị Rules từ chối sau khi mở khóa (không hồi sinh quyền cũ).
                $this->security->record($user, revoke: false);
            }

            return $user;
        });
    }

    // Trạng thái không đổi (khóa tài khoản đang khóa) thì không ghi nhật ký.
    private function changeStatus(User $user, UserStatus $to, AdminAction $action, User $by): bool
    {
        $from = $user->status;
        if ($from === $to) {
            return false;
        }
        $user->status = $to;
        $user->save();
        AdminActivityLog::record($by, $action, 'user', $user->id, ['status' => ['from' => $from->value, 'to' => $to->value]]);

        return true;
    }

    // Tham chiếu users ở bảng lịch sử → gán NULL (giữ dòng lịch sử, không còn liên kết tài khoản). Phải phủ MỌI FK tới users
    // trừ DELETE_DEPENDENTS; thiếu bảng nào thì FK RESTRICT chặn lại (23000 → rollback toàn bộ), không bao giờ xóa dây chuyền.
    private const DETACH_COLUMNS = [
        ['orders', 'user_id'], ['orders', 'cancelled_by'], ['order_status_histories', 'changed_by'], ['coupon_usages', 'user_id'],
        ['delivery_assignments', 'shipper_id'], ['delivery_assignments', 'assigned_by'],
        ['reviews', 'user_id'], ['review_reports', 'reporter_id'], ['review_reports', 'handled_by'],
        ['posts', 'user_id'], ['posts', 'moderated_by'], ['post_comments', 'user_id'], ['post_reports', 'reporter_id'], ['post_reports', 'handled_by'],
        ['support_requests', 'user_id'], ['support_requests', 'handled_by'], ['support_request_histories', 'changed_by'],
        ['batches', 'imported_by'], ['stock_movements', 'user_id'],
        ['minigame_attempts', 'user_id'], ['minigame_audit_logs', 'actor_id'], ['admin_activity_logs', 'actor_id'],
    ];

    // Dữ liệu cá nhân/phụ thuộc không phải lịch sử nghiệp vụ: xóa hẳn (cart_items, ai_messages tự xóa theo nhờ FK CASCADE).
    private const DELETE_DEPENDENTS = [
        'addresses', 'carts', 'favorites', 'product_views', 'search_logs', 'notifications',
        'password_reset_codes', 'ai_conversations', 'post_likes',
    ];

    private const TERMINAL_ORDER = ['completed', 'cancelled', 'payment_failed'];

    public const DELETED_LABEL = 'Tài khoản đã xóa';

    /**
     * Xóa vật lý tài khoản Staff/Shipper/Customer.
     * Chỉ chặn khi còn NGHĨA VỤ chưa xong (đơn chưa kết thúc, chờ hoàn tiền, đang giao, hỗ trợ đang mở, lượt minigame đang chơi);
     * lịch sử đã xong được giữ nhưng tách khỏi tài khoản (NULL) và xóa PII trong snapshot đơn của khách.
     * Một transaction: khóa user (FOR UPDATE) → khóa các dòng nghĩa vụ → kiểm → tách/xóa → xóa user → nhật ký + outbox dọn dữ liệu ngoài.
     * Việc gọi Cloudinary/Firebase do controller chạy SAU commit (AccountCleanupService::run).
     *
     * @return array{name: string, cleanup_task_ids: list<int>}
     */
    public function delete(int $id, User $by): array
    {
        $role = null;
        try {
            return DB::transaction(function () use ($id, $by, &$role) {
                $user = User::withTrashed()->lockForUpdate()->find($id)
                    ?? throw new BusinessException('USER_NOT_FOUND', 404, __('api.user.delete_missing'));
                $this->guard($user, $by, 'delete');
                $role = $user->role->value;

                $reasons = $this->obligations($user->id);
                if ($reasons !== []) {
                    throw new BusinessException('USER_HAS_OBLIGATIONS', 409, __('api.user.delete_blocked', [
                        'name' => $user->name,
                        'reasons' => implode('; ', array_map(fn ($r, $n) => __('api.user.delete_reasons.'.$r, ['count' => $n]), array_keys($reasons), $reasons)),
                    ]), ['reasons' => array_keys($reasons)]);
                }

                $this->scrubPersonalContent($user->id); // trước DETACH: lọc theo cột tài khoản còn đang trỏ tới user
                $postImages = $this->deleteCommunityContent($user->id);
                // Mã giảm giá cá nhân (minigame/VIP) không được chuyển cho ai khác: tắt + bỏ chủ sở hữu, giữ dòng cho thống kê.
                DB::table('coupons')->where('owner_user_id', $user->id)->update(['owner_user_id' => null, 'is_active' => false, 'updated_at' => now()]);
                foreach (self::DETACH_COLUMNS as [$table, $column]) {
                    DB::table($table)->where($column, $user->id)->update([$column => null]);
                }
                foreach (self::DELETE_DEPENDENTS as $table) {
                    DB::table($table)->where('user_id', $user->id)->delete();
                }
                $this->revokeSessions($user);

                $taskIds = app(AccountCleanupService::class)->queue($user, $postImages);
                $this->security->record($user, revoke: false); // authz → active=false (xóa user Firebase do AccountCleanupService)
                $name = $user->name;
                $user->forceDelete();
                // Không ghi tên/email/SĐT (PII): chỉ người xóa, vai trò, kết quả, thời điểm (created_at).
                AdminActivityLog::record($by, AdminAction::UserDeleted, 'user', $id, ['role' => $role, 'result' => 'deleted']);

                return ['name' => $name, 'cleanup_task_ids' => $taskIds];
            });
        } catch (BusinessException $e) {
            if ($e->errorCode === 'USER_HAS_OBLIGATIONS') {
                // Ghi SAU rollback để nhật ký chặn vẫn còn. Ghi nhật ký lỗi thì chỉ report(), Admin vẫn nhận đúng 409 lý do chặn.
                try {
                    AdminActivityLog::record($by, AdminAction::UserDeleteBlocked, 'user', $id, ['role' => $role, 'result' => 'blocked', 'reasons' => $e->errors['reasons'] ?? []]);
                } catch (\Throwable $logError) {
                    report($logError);
                }
            }
            throw $e;
        } catch (QueryException $e) {
            // 23000: FK mới phát sinh/bảng chưa xử lý; 1205/1213/40001: chờ khóa quá hạn hoặc deadlock với thao tác khác → đã rollback toàn bộ.
            $driverCode = $e->errorInfo[1] ?? null;
            if ($e->getCode() !== '23000' && $e->getCode() !== '40001' && ! in_array($driverCode, [1205, 1213], true)) {
                throw $e;
            }
            Log::notice('admin xóa tài khoản xung đột', ['actor_id' => $by->id, 'target_id' => $id, 'sqlstate' => $e->getCode(), 'driver_code' => $driverCode]);
            throw new BusinessException('USER_DELETE_CONFLICT', 409, __('api.user.delete_conflict'));
        }
    }

    /** @return array<string, int> lý do => số lượng (chỉ nghĩa vụ chưa xong; lịch sử đã xong không chặn) */
    private function obligations(int $userId): array
    {
        // Khóa đơn/phân công/yêu cầu của tài khoản: đổi trạng thái đồng thời phải chờ transaction này (không lọt kẽ kiểm-rồi-xóa).
        $orders = DB::table('orders')->where('user_id', $userId)->lockForUpdate()->pluck('status', 'id');
        $assignments = DB::table('delivery_assignments')->where('shipper_id', $userId)->lockForUpdate()->pluck('status');
        $support = DB::table('support_requests')->where('user_id', $userId)->lockForUpdate()->pluck('status');

        $reasons = [
            'active_orders' => $orders->reject(fn ($s) => in_array($s, self::TERMINAL_ORDER, true))->count(),
            'refund_pending' => $orders->isEmpty() ? 0 : DB::table('payments')->whereIn('order_id', $orders->keys())
                ->where('status', PaymentAttemptStatus::Paid->value)->whereNotNull('refund_note')->distinct()->count('order_id'),
            'active_deliveries' => $assignments->filter(fn ($s) => $s === AssignmentStatus::Active->value)->count(),
            'open_support' => $support->filter(fn ($s) => in_array($s, [SupportRequestStatus::Open->value, SupportRequestStatus::Processing->value], true))->count(),
            'minigame_in_progress' => DB::table('minigame_attempts')->where('user_id', $userId)->where('status', MinigameAttemptStatus::InProgress->value)->lockForUpdate()->count(),
            'pending_reports' => $this->pendingReports($userId),
        ];

        return array_filter($reasons);
    }

    // Báo cáo vi phạm CHƯA xử lý nhắm vào nội dung của tài khoản (bài, bình luận dưới bài đó, bình luận của họ ở bài khác, đánh giá)
    // = chứng cứ kiểm duyệt còn cần → chặn xóa đến khi Staff/Admin xử lý/bỏ qua. Khóa FOR UPDATE các dòng nội dung: báo cáo mới chèn
    // (FK giữ khóa chia sẻ dòng cha) phải chờ transaction này, không lọt báo cáo bị xóa dây chuyền giữa lúc kiểm và lúc xóa.
    private function pendingReports(int $userId): int
    {
        $postIds = DB::table('posts')->where('user_id', $userId)->lockForUpdate()->pluck('id');
        $commentIds = DB::table('post_comments')->where('user_id', $userId)->lockForUpdate()->pluck('id');
        $reviewIds = DB::table('reviews')->where('user_id', $userId)->lockForUpdate()->pluck('id');

        $posts = $postIds->isEmpty() && $commentIds->isEmpty() ? 0 : DB::table('post_reports')->where('status', PostReportStatus::Pending->value)
            ->where(fn ($q) => $q->whereIn('post_id', $postIds)->orWhereIn('comment_id', $commentIds))->count();
        $reviews = $reviewIds->isEmpty() ? 0 : DB::table('review_reports')->whereIn('review_id', $reviewIds)
            ->where('status', ReviewReportStatus::Pending->value)->count();

        return $posts + $reviews;
    }

    /**
     * Xóa vĩnh viễn bài viết (mọi trạng thái) và bình luận do tài khoản tạo – cùng ngữ nghĩa khách tự xóa bài (PostService::delete):
     * ảnh, nguyên liệu, lượt thích, bình luận + báo cáo ĐÃ xử lý dưới bài xóa theo FK CASCADE. Báo cáo chưa xử lý đã bị pendingReports() chặn trước.
     * Bình luận của người khác ở bài KHÁC không bị đụng. Nhật ký kiểm duyệt (admin_activity_logs, không FK) giữ nguyên.
     *
     * @return list<string> public_id ảnh bài (UNIQUE – mỗi ảnh thuộc đúng một bài) để dọn Cloudinary sau commit
     */
    private function deleteCommunityContent(int $userId): array
    {
        $postIds = DB::table('posts')->where('user_id', $userId)->pluck('id');
        $publicIds = DB::table('post_images')->whereIn('post_id', $postIds)->pluck('public_id')->all();
        DB::table('post_comments')->where('user_id', $userId)->delete();
        DB::table('posts')->whereIn('id', $postIds)->delete();

        return $publicIds;
    }

    public const HIDDEN_TEXT = '(đã ẩn – tài khoản đã xóa)';

    /**
     * Chính sách văn bản tự nhập: chỉ xử lý nội dung DO CHÍNH tài khoản này nhập, thay cả trường bằng nhãn cố định / NULL (không regex).
     * Giữ nguyên (chứng cứ nghiệp vụ, do nhân viên/shipper/hệ thống viết): lý do hủy của Admin, ghi chú lịch sử của staff/shipper,
     * delivery_assignments.failure_note, support_requests.resolution_note, ghi chú hoàn tiền, reject_reason bài viết; nội dung của người khác.
     */
    private function scrubPersonalContent(int $userId): void
    {
        // Snapshot giao hàng: tiền, sản phẩm, trạng thái, mã đơn, distance_km giữ để đối soát/thống kê; tọa độ chính xác không còn mục đích → NULL.
        DB::table('orders')->where('user_id', $userId)->update([
            'receiver_name' => self::DELETED_LABEL,
            'receiver_phone' => '',
            'shipping_address' => self::HIDDEN_TEXT,
            'address_note' => null,
            'note' => null,
            'shipping_lat' => null,
            'shipping_lng' => null,
        ]);
        // Lý do hủy khách tự gõ (đơn của chính khách + dòng lịch sử vai trò customer). Trạng thái, thời điểm hủy giữ nguyên.
        DB::table('orders')->where('user_id', $userId)->where('cancelled_by', $userId)->whereNotNull('cancel_reason')->update(['cancel_reason' => self::HIDDEN_TEXT]);
        DB::table('order_status_histories')->where('changed_by', $userId)->where('changed_by_role', ActorRole::Customer->value)
            ->whereNotNull('note')->update(['note' => self::HIDDEN_TEXT]);
        // Yêu cầu hỗ trợ đã đóng (đang mở thì bị chặn xóa): nội dung khách viết → ẩn; loại, trạng thái, tiền hoàn, ghi chú xử lý giữ.
        DB::table('support_requests')->where('user_id', $userId)->update(['content' => self::HIDDEN_TEXT]);
        // Đánh giá gắn dòng đơn (order_item_id UNIQUE) + điểm sao sản phẩm: giữ điểm sao ẩn danh (user_id → NULL ở DETACH), bỏ lời đánh giá.
        // Bài viết/bình luận: xóa hẳn ở deleteCommunityContent.
        DB::table('reviews')->where('user_id', $userId)->update(['comment' => null]);
        // Chi tiết báo cáo vi phạm do chính tài khoản gõ; lý do (mã cố định), trạng thái xử lý giữ.
        DB::table('review_reports')->where('reporter_id', $userId)->update(['detail' => null]);
        DB::table('post_reports')->where('reporter_id', $userId)->update(['detail' => null]);
    }

    private function guard(User $user, User $by, string $action = 'status'): void
    {
        if ($user->id === $by->id) {
            throw new BusinessException('FORBIDDEN', 403, __($action === 'delete' ? 'api.user.delete_self' : 'api.user.self'));
        }
        if ($user->role === UserRole::Admin) {
            throw new BusinessException('FORBIDDEN', 403, __($action === 'delete' ? 'api.user.delete_admin' : 'api.user.admin_protected'));
        }
    }
}
