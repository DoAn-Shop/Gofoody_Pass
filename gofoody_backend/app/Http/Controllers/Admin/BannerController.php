<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\BusinessException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveBannerRequest;
use App\Models\Category;
use App\Models\Product;
use App\Services\Settings\HomeBannerService;
use App\Services\Settings\SettingService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

// Banner trang chủ: chỉ admin (route role:admin). Banner xác định theo vị trí trong mảng + version chống ghi đè.
class BannerController extends Controller
{
    public function __construct(
        private readonly HomeBannerService $banners,
        private readonly SettingService $settings,
    ) {}

    public function index(): View
    {
        $state = $this->banners->state();
        $visible = Category::where('is_active', true)->pluck('id')->all();
        $productIds = collect($state['items'])->filter(fn ($i) => ($i['target']['type'] ?? null) === 'product')->pluck('target.id')->filter()->all();
        $visibleProducts = $this->settings->visibleBannerProductIds($state['items']);

        return view('admin.banners.index', [
            ...$state,
            'max' => HomeBannerService::MAX,
            'issues' => array_map(fn ($i) => $this->settings->bannerIssue($i, $visible, $visibleProducts), $state['items']),
            'categories' => Category::withTrashed()->pluck('name_vi', 'id'),
            'products' => Product::withTrashed()->whereIn('id', $productIds)->pluck('name_vi', 'id'),
        ]);
    }

    public function create(): View|RedirectResponse
    {
        $state = $this->banners->state();
        if ($state['malformed'] || count($state['items']) >= HomeBannerService::MAX) {
            return redirect()->route('admin.banners.index');
        }

        return view('admin.banners.form', $this->formData(null, [], $state['version']));
    }

    public function store(SaveBannerRequest $request): RedirectResponse
    {
        try {
            $this->banners->save(null, $request->validated(), $request->file('image'), $request->input('version'), $request->user());
        } catch (BusinessException $e) {
            return back()->withInput()->withErrors(['banner' => $e->getMessage()]);
        }

        return redirect()->route('admin.banners.index')->with('status', __('api.banner.saved'));
    }

    public function edit(int $index): View
    {
        $state = $this->banners->state();
        abort_unless(! $state['malformed'] && is_array($state['items'][$index] ?? null), 404);

        return view('admin.banners.form', $this->formData($index, $state['items'][$index], $state['version']));
    }

    public function update(SaveBannerRequest $request, int $index): RedirectResponse
    {
        try {
            $this->banners->save($index, $request->validated(), $request->file('image'), $request->input('version'), $request->user());
        } catch (BusinessException $e) {
            return back()->withInput()->withErrors(['banner' => $e->getMessage()]);
        }

        return redirect()->route('admin.banners.index')->with('status', __('api.banner.saved'));
    }

    public function toggle(Request $request, int $index): RedirectResponse
    {
        return $this->run($request, fn (string $v) => __(
            $this->banners->toggle($index, $v, $request->user()) ? 'api.banner.enabled' : 'api.banner.disabled'
        ));
    }

    public function move(Request $request, int $index): RedirectResponse
    {
        $direction = $request->validate(['direction' => ['required', 'in:up,down']])['direction'];

        return $this->run($request, function (string $v) use ($index, $direction, $request) {
            $this->banners->move($index, $direction, $v, $request->user());

            return __('api.banner.moved');
        });
    }

    public function destroy(Request $request, int $index): RedirectResponse
    {
        return $this->run($request, function (string $v) use ($index, $request) {
            $this->banners->delete($index, $v, $request->user());

            return __('api.banner.deleted');
        });
    }

    // Thao tác nhanh trên danh sách: kiểm version, lỗi nghiệp vụ hiện ở đầu trang.
    private function run(Request $request, callable $action): RedirectResponse
    {
        $version = $request->validate(['version' => ['required', 'string', 'size:40']])['version'];
        try {
            $message = $action($version);
        } catch (BusinessException $e) {
            return redirect()->route('admin.banners.index')->withErrors(['banner' => $e->getMessage()]);
        }

        return redirect()->route('admin.banners.index')->with('status', $message);
    }

    private function formData(?int $index, array $banner, string $version): array
    {
        return [
            'index' => $index,
            'banner' => $banner,
            'version' => $version,
            'categories' => Category::where('is_active', true)->orderBy('name_vi')->pluck('name_vi', 'id'),
            'products' => Product::where('is_active', true)->orderBy('name_vi')->get(['id', 'name_vi', 'sku']),
        ];
    }
}
