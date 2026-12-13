import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:latlong2/latlong.dart';

import '../../../core/l10n/tr.dart';
import '../../../core/network/api_exception.dart';
import '../../../core/session/session_coordinator.dart';
import '../../../core/theme/app_theme.dart';
import '../../auth/application/auth_controller.dart';
import '../../auth/presentation/auth_form.dart';
import '../../auth/presentation/auth_validators.dart';
import '../address_strings.dart';
import '../application/address_controller.dart';
import '../data/address.dart';

/// Thêm: có [place] từ màn chọn vị trí. Sửa: có [editing].
class AddressFormArgs {
  const AddressFormArgs({this.editing, this.place});

  final Address? editing;
  final PickedPlace? place;
}

/// Form địa chỉ: ghi chú chỉ ở đây; tên/SĐT lấy sẵn từ hồ sơ nếu có.
class AddressFormScreen extends ConsumerStatefulWidget {
  const AddressFormScreen({super.key, required this.args});

  final AddressFormArgs args;

  @override
  ConsumerState<AddressFormScreen> createState() => _AddressFormScreenState();
}

class _AddressFormScreenState extends ConsumerState<AddressFormScreen> with AuthFormMixin {
  final _name = TextEditingController();
  final _phone = TextEditingController();
  final _line = TextEditingController();
  final _ward = TextEditingController();
  final _district = TextEditingController();
  final _city = TextEditingController();
  final _note = TextEditingController();

  late LatLng _point;
  late double _km;
  int? _fee;
  bool _isDefault = false;

  Address? get _editing => widget.args.editing;

  /// Form (điền sẵn tên/SĐT của người dùng hoặc địa chỉ đang sửa) thuộc phiên mở màn → lưu bằng vé này.
  late final Future<SessionTicket> _origin;

  @override
  void initState() {
    super.initState();
    _origin = ref.read(sessionCoordinatorProvider).currentTicket();
    final a = _editing;
    if (a != null) {
      _name.text = a.receiverName;
      _phone.text = a.receiverPhone;
      _line.text = a.addressLine;
      _ward.text = a.ward ?? '';
      _district.text = a.district ?? '';
      _city.text = a.city ?? '';
      _note.text = a.note ?? '';
      _point = a.point;
      _km = a.distanceKm;
      _fee = a.shippingFeeEstimate;
      _isDefault = a.isDefault;
    } else {
      final user = ref.read(authControllerProvider).value;
      _name.text = user?.name ?? '';
      _phone.text = user?.phone ?? '';
      _applyPlace(widget.args.place!);
    }
  }

  @override
  void dispose() {
    for (final c in [_name, _phone, _line, _ward, _district, _city, _note]) {
      c.dispose();
    }
    super.dispose();
  }

  void _applyPlace(PickedPlace p) {
    _point = p.point;
    _km = p.quote.distanceKm;
    _fee = p.quote.shippingFee;
    // Geocoder không ra phần nào thì giữ chữ khách đã nhập.
    final place = p.place;
    if (place.addressLine != null) _line.text = place.addressLine!;
    if (place.ward != null) _ward.text = place.ward!;
    if (place.district != null) _district.text = place.district!;
    if (place.city != null) _city.text = place.city!;
  }

  Future<void> _changeLocation() async {
    final picked = await context.push<PickedPlace>(AddressRoutes.picker, extra: _point);
    if (picked != null && mounted) setState(() => _applyPlace(picked));
  }

  static Tr? Function(String?) _max(int max, {bool required = false}) => (v) {
    final s = (v ?? '').trim();
    if (required && s.isEmpty) return AddressStrings.required;
    return s.length > max ? AddressStrings.tooLong(max) : null;
  };

  static String? _opt(TextEditingController c) => c.text.trim().isEmpty ? null : c.text.trim();

  Future<void> _save() {
    final messenger = ScaffoldMessenger.of(context);
    return submit(
      () async {
        final formatted = joinAddress([_line.text, _ward.text, _district.text, _city.text]);
        final origin = await _origin;
        await ref
            .read(addressControllerProvider.notifier)
            .save(
              AddressInput(
                receiverName: _name.text.trim(),
                receiverPhone: _phone.text.trim(),
                addressLine: _line.text.trim(),
                ward: _opt(_ward),
                district: _opt(_district),
                city: _opt(_city),
                formattedAddress: formatted.length > 500 ? formatted.substring(0, 500) : formatted,
                lat: _point.latitude,
                lng: _point.longitude,
                note: _opt(_note),
                isDefault: _isDefault,
              ),
              id: _editing?.id,
              origin: origin,
            );
        if (!mounted) return;
        context.pop();
        messenger
          ..hideCurrentSnackBar()
          ..showSnackBar(SnackBar(content: Text(AddressStrings.saved.of(context))));
      },
      // Quá 10 địa chỉ: 422 errors.address, không thuộc ô nào → SnackBar.
      onApiError: (e) {
        if (e.code == ApiException.sessionChanged) return true; // form của phiên trước: không báo lỗi chung
        final limit = e.fieldError('address');
        if (limit == null) return false;
        messenger
          ..hideCurrentSnackBar()
          ..showSnackBar(SnackBar(content: Text(limit)));
        return true;
      },
    );
  }

  Widget _field(
    TextEditingController c,
    String label,
    String field,
    Tr? Function(String?) validator, {
    TextInputType? keyboard,
    int maxLines = 1,
  }) => TextFormField(
    controller: c,
    keyboardType: keyboard,
    maxLines: maxLines,
    textInputAction: maxLines > 1 ? TextInputAction.newline : TextInputAction.next,
    validator: withServer(field, validator),
    decoration: InputDecoration(labelText: label),
  );

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    final scheme = Theme.of(context).colorScheme;
    // Địa chỉ đang mặc định không bỏ được (backend không có thao tác bỏ mặc định).
    final lockDefault = _editing?.isDefault ?? false;
    return Scaffold(
      appBar: AppBar(title: Text(_editing == null ? AddressStrings.newTitle.of(context) : AddressStrings.editTitle.of(context))),
      body: Form(
        key: formKey,
        // Không dùng ListView: ô khuất màn bị hủy thì Form không validate được ô đó.
        child: SingleChildScrollView(
          // Android 15 edge-to-edge: SingleChildScrollView không tự chừa thanh điều hướng hệ thống (ListView có) →
          // cộng padding đáy để nút Lưu không bị che (E2E 24/11); bàn phím mở thì Scaffold đã bỏ padding này.
          padding: const EdgeInsets.all(AppSpacing.screen) + EdgeInsets.only(bottom: MediaQuery.paddingOf(context).bottom),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Card(
                margin: EdgeInsets.zero,
                // Nút để dưới, không để trailing: màn hẹp + chữ lớn làm cột tiêu đề bị ép, ô cao vọt.
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.end,
                  children: [
                    ListTile(
                      // Ghim vị trí thương hiệu: icon tomato ≥ 3:1 trên thẻ ở cả hai chế độ (4,1 sáng / 4,8 tối).
                      leading: const Icon(Icons.location_on, color: AppColors.tomato),
                      title: Text(AddressStrings.pinnedLocation.of(context)),
                      subtitle: Text(AddressStrings.feeEstimate(_km, _fee).of(context)),
                    ),
                    TextButton(onPressed: _changeLocation, child: Text(AddressStrings.changeLocation.of(context))),
                  ],
                ),
              ),
              const SizedBox(height: AppSpacing.screen),
              _field(_name, AddressStrings.receiverName.of(context), 'receiver_name', _max(100, required: true)),
              const SizedBox(height: AppSpacing.md),
              _field(
                _phone,
                AddressStrings.receiverPhone.of(context),
                'receiver_phone',
                AuthValidators.phone,
                keyboard: TextInputType.phone,
              ),
              const SizedBox(height: AppSpacing.md),
              _field(_line, AddressStrings.addressLine.of(context), 'address_line', _max(255, required: true)),
              const SizedBox(height: AppSpacing.md),
              _field(_ward, AddressStrings.ward.of(context), 'ward', _max(100)),
              const SizedBox(height: AppSpacing.md),
              _field(_district, AddressStrings.district.of(context), 'district', _max(100)),
              const SizedBox(height: AppSpacing.md),
              _field(_city, AddressStrings.city.of(context), 'city', _max(100)),
              const SizedBox(height: AppSpacing.md),
              _field(_note, AddressStrings.note.of(context), 'note', _max(255), maxLines: 2),
              const SizedBox(height: AppSpacing.md),
              // Cùng kiểu Card với thẻ vị trí; cả hàng là vùng chạm. Đang mặc định → khóa, ghi rõ lý do.
              Card(
                margin: EdgeInsets.zero,
                child: SwitchListTile(
                  secondary: Icon(
                    _isDefault ? Icons.star_rounded : Icons.star_outline_rounded,
                    color: _isDefault ? scheme.secondary : scheme.onSurfaceVariant,
                  ),
                  title: Text(AddressStrings.makeDefault.of(context), style: text.bodyMedium?.copyWith(fontWeight: FontWeight.w600)),
                  subtitle: Text(
                    lockDefault ? AddressStrings.defaultLocked.of(context) : AddressStrings.makeDefaultHint.of(context),
                    style: text.bodySmall,
                  ),
                  value: _isDefault,
                  onChanged: lockDefault ? null : (v) => setState(() => _isDefault = v),
                ),
              ),
              const SizedBox(height: AppSpacing.lg),
              SubmitButton(label: AddressStrings.save.of(context), loading: submitting, onPressed: _save),
            ],
          ),
        ),
      ),
    );
  }
}
