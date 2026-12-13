<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Post\ReportPostRequest;
use App\Http\Requests\Api\V1\Post\StorePostCommentRequest;
use App\Http\Requests\Api\V1\Post\StorePostRequest;
use App\Http\Requests\Api\V1\Post\UpdatePostRequest;
use App\Http\Resources\ProductCardResource;
use App\Models\Post;
use App\Models\PostComment;
use App\Models\User;
use App\Services\Community\PostInteractionService;
use App\Services\Community\PostService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// Cộng đồng công thức. Chủ thể luôn là $request->user(); không nhận user_id/status từ app.
// Tác giả chỉ lộ name + avatar_url (không email/SĐT/địa chỉ).
class PostController extends Controller
{
    public function __construct(
        private readonly PostService $posts,
        private readonly PostInteractionService $interactions,
    ) {}

    // Công khai; có token thì thêm is_liked/is_mine.
    public function index(Request $request): JsonResponse
    {
        $viewer = $request->user('sanctum');
        $page = $this->posts->paginatePublished($viewer);

        return ApiResponse::paginated($page, collect($page->items())->map(fn (Post $p) => $this->card($p, $viewer))->all());
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $viewer = $request->user('sanctum');

        return ApiResponse::success($this->detail($this->posts->findPublished($id, $viewer), $viewer));
    }

    public function mine(Request $request): JsonResponse
    {
        $user = $request->user();
        $page = $this->posts->paginateMine($user);

        return ApiResponse::paginated($page, collect($page->items())->map(fn (Post $p) => $this->card($p, $user, owner: true))->all());
    }

    public function showMine(Request $request, int $id): JsonResponse
    {
        $user = $request->user();

        return ApiResponse::success($this->detail($this->posts->findMine($user, $id), $user, owner: true));
    }

    public function store(StorePostRequest $request): JsonResponse
    {
        $user = $request->user();
        $post = $this->posts->create($user, $request->validated());

        return ApiResponse::success($this->detail($this->posts->findMine($user, $post->id), $user, owner: true), __('api.posts.created'), 201);
    }

    public function update(UpdatePostRequest $request, int $id): JsonResponse
    {
        $user = $request->user();
        $this->posts->update($user, $id, $request->validated());

        return ApiResponse::success($this->detail($this->posts->findMine($user, $id), $user, owner: true), __('api.posts.updated'));
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $this->posts->delete($request->user(), $id);

        return ApiResponse::success(null, __('api.posts.deleted'));
    }

    public function like(Request $request, int $id): JsonResponse
    {
        $count = $this->interactions->like($request->user(), $id);

        return ApiResponse::success(['is_liked' => true, 'like_count' => $count], __('api.posts.liked'));
    }

    public function unlike(Request $request, int $id): JsonResponse
    {
        $count = $this->interactions->unlike($request->user(), $id);

        return ApiResponse::success(['is_liked' => false, 'like_count' => $count], __('api.posts.unliked'));
    }

    // Công khai: chỉ bình luận chưa ẩn của bài published.
    public function comments(Request $request, int $id): JsonResponse
    {
        $viewerId = $request->user('sanctum')?->id;
        $page = $this->interactions->comments($id);

        return ApiResponse::paginated($page, collect($page->items())->map(fn (PostComment $c) => $this->comment($c, $viewerId))->all());
    }

    public function storeComment(StorePostCommentRequest $request, int $id): JsonResponse
    {
        $user = $request->user();
        $comment = $this->interactions->comment($user, $id, $request->validated('content'));

        return ApiResponse::success($this->comment($comment, $user->id), __('api.posts.commented'), 201);
    }

    public function destroyComment(Request $request, int $id, int $commentId): JsonResponse
    {
        $this->interactions->deleteComment($request->user(), $id, $commentId);

        return ApiResponse::success(null, __('api.posts.comment_deleted'));
    }

    public function report(ReportPostRequest $request, int $id): JsonResponse
    {
        $this->interactions->reportPost($request->user(), $id, $request->validated());

        return ApiResponse::success(null, __('api.posts.reported'), 201);
    }

    public function reportComment(ReportPostRequest $request, int $id, int $commentId): JsonResponse
    {
        $this->interactions->reportComment($request->user(), $id, $commentId, $request->validated());

        return ApiResponse::success(null, __('api.posts.reported'), 201);
    }

    // ---- Định dạng ----

    private function card(Post $p, ?User $viewer, bool $owner = false): array
    {
        return [
            'id' => $p->id,
            'title' => $p->title,
            'description' => $p->description,
            'cover_image_url' => $p->images->first()?->url,
            'cook_minutes' => $p->cook_minutes,
            'servings' => $p->servings,
            'author' => ['name' => $p->user?->name, 'avatar_url' => $p->user?->avatar_url],
            'like_count' => (int) $p->likes_count,
            'comment_count' => (int) $p->comments_count,
            'is_liked' => (bool) ($p->is_liked ?? false),
            'is_mine' => $viewer !== null && $p->user_id === $viewer->id,
            'published_at' => $p->published_at?->toIso8601String(),
            // Trạng thái kiểm duyệt chỉ trả cho chủ bài (GET /posts/mine...).
            ...($owner ? ['status' => $p->status->value, 'reject_reason' => $p->reject_reason] : []),
        ];
    }

    private function detail(Post $p, ?User $viewer, bool $owner = false): array
    {
        $ingredients = $p->ingredients->map(fn ($i) => [
            'id' => $i->id,
            'name' => $i->name,
            'amount' => $i->amount,
            // product = null khi chưa liên kết hoặc SP không còn bán: app hiển thị như nguyên liệu tự mua.
            'product' => $i->product ? (new ProductCardResource($i->product))->resolve() : null,
        ]);
        // Gửi thẳng vào POST /cart/items/bulk: mỗi SP một dòng, quantity 1, không quy đổi amount.
        $cartItems = $p->ingredients->filter(fn ($i) => $i->product?->isAvailable())
            ->unique('product_id')->map(fn ($i) => ['product_id' => $i->product_id, 'quantity' => 1])->values();

        return [
            ...$this->card($p, $viewer, $owner),
            'images' => $p->images->map(fn ($img) => ['id' => $img->id, 'url' => $img->url])->values(),
            'steps' => $p->steps,
            'ingredients' => $ingredients->values(),
            'cart_items' => $cartItems,
            // > 0 thì app không được báo "đã thêm đủ nguyên liệu".
            'unlinked_ingredient_count' => $ingredients->whereNull('product')->count(),
        ];
    }

    private function comment(PostComment $c, ?int $viewerId): array
    {
        return [
            'id' => $c->id,
            'content' => $c->content,
            'author' => ['name' => $c->user?->name, 'avatar_url' => $c->user?->avatar_url],
            'is_mine' => $viewerId !== null && $c->user_id === $viewerId,
            'created_at' => $c->created_at->toIso8601String(),
        ];
    }
}
