@php
    $locked ??= false;
    $value = fn (string $field) => old($field, $coupon?->{$field});
    $time = fn (string $field) => old($field, $coupon?->{$field}?->format('Y-m-d\TH:i'));
    $type = old('type', $coupon?->type?->value ?? 'percent');
    $lockHint = $locked ? 'Đã có đơn dùng mã nên không đổi được.' : null;
@endphp
<div class="cols cols-even">
    <div>
        <section class="card">
            <h2>Thông tin mã</h2>
            <div class="form-grid">
                <div>
                    <label for="code">Mã *</label>
                    <input type="text" id="code" name="code" value="{{ $value('code') }}" minlength="3" maxlength="30" required @readonly($locked) placeholder="VD: GIAM10" style="text-transform: uppercase;" aria-describedby="@if ($locked) code-hint @endif @error('code') code-error @enderror" @error('code') aria-invalid="true" @enderror>
                    @if ($locked)<p class="muted" id="code-hint">{{ $lockHint }}</p>@endif
                    @error('code')<p class="error" id="code-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="name">Tên chương trình *</label>
                    <input type="text" id="name" name="name" value="{{ $value('name') }}" maxlength="150" required @error('name') aria-invalid="true" aria-describedby="name-error" @enderror>
                    @error('name')<p class="error" id="name-error">{{ $message }}</p>@enderror
                </div>
            </div>
        </section>
        <section class="card">
            <h2>Mức giảm và điều kiện</h2>
            <div class="form-grid">
                <div>
                    <label for="type">Loại giảm *</label>
                    @if ($locked)
                        <input type="hidden" name="type" value="{{ $type }}">
                    @endif
                    <select id="type" @unless ($locked) name="type" @endunless required @disabled($locked) @error('type') aria-invalid="true" aria-describedby="type-error" @enderror>
                        <option value="percent" @selected($type === 'percent')>Phần trăm (%)</option>
                        <option value="fixed" @selected($type === 'fixed')>Số tiền cố định (đ)</option>
                        <option value="ship_pct" @selected($type === 'ship_pct')>Giảm % phí giao</option>
                        <option value="ship_fixed" @selected($type === 'ship_fixed')>Giảm tiền phí giao (đ)</option>
                    </select>
                    @error('type')<p class="error" id="type-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="value">Mức giảm *</label>
                    <input type="number" id="value" name="value" value="{{ $value('value') }}" min="1" step="1" required @readonly($locked) aria-describedby="value-hint @error('value') value-error @enderror" @error('value') aria-invalid="true" @enderror>
                    <p class="muted" id="value-hint">{{ $lockHint ?? 'Loại %: 1–100. Loại tiền: số đồng.' }}</p>
                    @error('value')<p class="error" id="value-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="min_order_amount">Đơn tối thiểu (đ) *</label>
                    <input type="number" id="min_order_amount" name="min_order_amount" value="{{ $value('min_order_amount') ?? 0 }}" min="0" step="1" required @error('min_order_amount') aria-invalid="true" aria-describedby="min_order_amount-error" @enderror>
                    @error('min_order_amount')<p class="error" id="min_order_amount-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="max_discount_amount">Giảm tối đa (đ)</label>
                    <input type="number" id="max_discount_amount" name="max_discount_amount" value="{{ $value('max_discount_amount') }}" min="1" step="1" placeholder="Không giới hạn" aria-describedby="max_discount_amount-hint @error('max_discount_amount') max_discount_amount-error @enderror" @error('max_discount_amount') aria-invalid="true" @enderror>
                    <p class="muted" id="max_discount_amount-hint">Chỉ cho loại %.</p>
                    @error('max_discount_amount')<p class="error" id="max_discount_amount-error">{{ $message }}</p>@enderror
                </div>
            </div>
        </section>
    </div>
    <div>
        <section class="card">
            <h2>Thời gian và giới hạn</h2>
            <div class="form-grid">
                <div>
                    <label for="starts_at">Bắt đầu *</label>
                    <input type="datetime-local" id="starts_at" name="starts_at" value="{{ $time('starts_at') }}" required @readonly($locked) aria-describedby="@if ($locked) starts_at-hint @endif @error('starts_at') starts_at-error @enderror" @error('starts_at') aria-invalid="true" @enderror>
                    @if ($locked)<p class="muted" id="starts_at-hint">{{ $lockHint }}</p>@endif
                    @error('starts_at')<p class="error" id="starts_at-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="ends_at">Kết thúc *</label>
                    <input type="datetime-local" id="ends_at" name="ends_at" value="{{ $time('ends_at') }}" required @error('ends_at') aria-invalid="true" aria-describedby="ends_at-error" @enderror>
                    @error('ends_at')<p class="error" id="ends_at-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="usage_limit">Tổng lượt dùng</label>
                    <input type="number" id="usage_limit" name="usage_limit" value="{{ $value('usage_limit') }}" min="{{ max(1, (int) ($coupon?->used_count ?? 0)) }}" step="1" placeholder="Không giới hạn" aria-describedby="@if ($coupon) usage_limit-hint @endif @error('usage_limit') usage_limit-error @enderror" @error('usage_limit') aria-invalid="true" @enderror>
                    @if ($coupon)<p class="muted" id="usage_limit-hint">Đã dùng {{ $coupon->used_count }} lượt.</p>@endif
                    @error('usage_limit')<p class="error" id="usage_limit-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="per_user_limit">Lượt dùng mỗi khách *</label>
                    <input type="number" id="per_user_limit" name="per_user_limit" value="{{ $value('per_user_limit') ?? 1 }}" min="1" step="1" required @error('per_user_limit') aria-invalid="true" aria-describedby="per_user_limit-error" @enderror>
                    @error('per_user_limit')<p class="error" id="per_user_limit-error">{{ $message }}</p>@enderror
                </div>
            </div>
        </section>
        <section class="card">
            <h2>Hiển thị và hạng thành viên</h2>
            <div class="fields">
                <div data-testid="coupon-public-field">

                    <input type="hidden" name="is_public" value="0">

                    <label for="is_public" class="check"><input type="checkbox" id="is_public" name="is_public" value="1" @checked((bool) old('is_public', $coupon?->is_public ?? false)) @error('is_public') aria-describedby="is_public-error" @enderror> Hiển thị trong danh sách mã của app khách</label>
                    @error('is_public')<p class="error" id="is_public-error">{{ $message }}</p>@enderror
                </div>
                @php($minTier = old('min_tier', $coupon?->min_tier?->value ?? ''))
                <div data-testid="coupon-min-tier-field">
                    <label for="min_tier">Hạng thành viên tối thiểu</label>
                    <select id="min_tier" name="min_tier" aria-describedby="min_tier-hint @error('min_tier') min_tier-error @enderror" @error('min_tier') aria-invalid="true" @enderror>
                        <option value="" @selected($minTier === '')>Mọi hạng</option>
                        @foreach (\App\Enums\VipTier::couponTiers() as $tier)
                            <option value="{{ $tier->value }}" @selected($minTier === $tier->value)>{{ $tier->label() }} trở lên</option>
                        @endforeach
                    </select>
                    <p class="muted" id="min_tier-hint">Khách dưới hạng này không dùng được mã.</p>
                    @error('min_tier')<p class="error" id="min_tier-error">{{ $message }}</p>@enderror
                </div>
            </div>
        </section>
    </div>
</div>
