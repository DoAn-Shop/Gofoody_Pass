import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_map/flutter_map.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:latlong2/latlong.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../../core/l10n/tr.dart';
import '../../../core/config/env.dart';
import '../../../core/l10n/app_strings.dart';
import '../../../core/network/api_exception.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/state_views.dart';
import '../../settings/data/settings_repository.dart';
import '../address_strings.dart';
import '../application/location_service.dart';
import '../data/address.dart';
import '../data/address_repository.dart';

/// Rỗng hoặc còn placeholder `{{MAPTILER_KEY}}` → coi như chưa cấu hình, không gọi tile.
bool get mapTilerConfigured => Env.mapTilerKey.isNotEmpty && !Env.mapTilerKey.contains('{{');

/// Ghim vị trí giao hàng: ghim cố định giữa bản đồ, kéo bản đồ để đổi điểm.
/// Chỉ cho xác nhận khi báo phí của đúng điểm hiện tại đã về và `in_range = true`.
class LocationPickerScreen extends ConsumerStatefulWidget {
  const LocationPickerScreen({super.key, this.initial});

  /// Sửa địa chỉ → tọa độ cũ; null → GPS, chưa có GPS thì tâm cửa hàng.
  final LatLng? initial;

  @override
  ConsumerState<LocationPickerScreen> createState() => _LocationPickerScreenState();
}

class _LocationPickerScreenState extends ConsumerState<LocationPickerScreen> {
  static const _zoom = 16.0;
  static const _debounce = Duration(milliseconds: 500);

  final _map = MapController();
  final _search = TextEditingController();
  bool _mapReady = false;
  Timer? _timer;

  LatLng? _center;
  int _seq = 0; // tăng mỗi lần đổi điểm; phản hồi mang số cũ bị bỏ
  ShippingQuote? _quote;
  Object? _quoteError;
  PlaceInfo? _place;

  bool _locating = false;
  LocationIssue? _issue;
  bool _approximate = false;

  @override
  void initState() {
    super.initState();
    _init();
  }

  @override
  void dispose() {
    _timer?.cancel();
    _map.dispose();
    _search.dispose();
    super.dispose();
  }

  Future<void> _init() async {
    final PublicSettings s;
    try {
      s = await ref.read(publicSettingsProvider.future);
    } catch (_) {
      return; // build hiện ErrorView của publicSettingsProvider
    }
    if (!mounted) return;
    if (widget.initial != null) return _setCenter(widget.initial!);
    _setCenter(LatLng(s.storeLat, s.storeLng));
    await _locate();
  }

  /// Đổi điểm đang chọn: xóa báo phí cũ ngay (khóa nút), báo phí lại sau [_debounce].
  void _setCenter(LatLng p, {bool moveMap = false}) {
    final seq = ++_seq;
    setState(() {
      _center = p;
      _quote = null;
      _quoteError = null;
      _place = null;
    });
    if (moveMap && _mapReady) _map.move(p, _zoom);
    _timer?.cancel();
    _timer = Timer(_debounce, () => _fetch(seq, p));
  }

  Future<void> _fetch(int seq, LatLng p) async {
    final placeFuture = ref.read(locationServiceProvider).reverse(p);
    try {
      final quote = await ref.read(addressRepositoryProvider).quote(p);
      if (!mounted || seq != _seq) return;
      setState(() => _quote = quote);
    } catch (e) {
      if (!mounted || seq != _seq) return;
      setState(() => _quoteError = e);
    }
    final place = await placeFuture;
    if (!mounted || seq != _seq) return;
    setState(() => _place = place ?? const PlaceInfo());
  }

  Future<void> _locate() async {
    setState(() => _locating = true);
    final fix = await ref.read(locationServiceProvider).current();
    if (!mounted) return;
    setState(() {
      _locating = false;
      _issue = fix.issue;
      _approximate = fix.approximate;
    });
    if (fix.point != null) _setCenter(fix.point!, moveMap: true);
  }

  Future<void> _onSearch(String query) async {
    if (query.trim().isEmpty) return;
    final messenger = ScaffoldMessenger.of(context);
    final p = await ref.read(locationServiceProvider).search(query.trim());
    if (!mounted) return;
    if (p == null) {
      messenger
        ..hideCurrentSnackBar()
        ..showSnackBar(SnackBar(content: Text(AddressStrings.searchNotFound.of(context))));
      return;
    }
    _setCenter(p, moveMap: true);
  }

  bool get _canConfirm => _center != null && _quote?.inRange == true && _quoteError == null && _place != null;

  void _confirm() => context.pop(PickedPlace(point: _center!, place: _place!, quote: _quote!));

  @override
  Widget build(BuildContext context) {
    final settings = ref.watch(publicSettingsProvider);
    return Scaffold(
      appBar: AppBar(
        titleSpacing: 0,
        title: TextField(
          controller: _search,
          textInputAction: TextInputAction.search,
          onSubmitted: _onSearch,
          decoration: InputDecoration(
            hintText: AddressStrings.searchHint.of(context),
            prefixIcon: Icon(Icons.search),
            isDense: true,
          ),
        ),
        actions: const [SizedBox(width: AppSpacing.screen)],
      ),
      body: settings.when(
        loading: () => const LoadingView(),
        error: (e, _) => ErrorView(
          error: e,
          onRetry: () {
            ref.invalidate(publicSettingsProvider);
            _init();
          },
        ),
        data: (s) => _center == null
            ? const LoadingView()
            : Column(
                children: [
                  Expanded(
                    child: Stack(
                      children: [
                        Positioned.fill(child: mapTilerConfigured ? _buildMap(s) : const _MapPlaceholder()),
                        // Ghim cố định ở giữa: đầu nhọn chạm đúng tâm bản đồ. Màu cố định vì nằm trên tile sáng (H3).
                        const Center(
                          child: Padding(
                            padding: EdgeInsets.only(bottom: 40),
                            child: ExcludeSemantics(child: Icon(Icons.location_on, size: 44, color: AppColors.tomato)),
                          ),
                        ),
                        Positioned(
                          right: AppSpacing.screen,
                          bottom: AppSpacing.lg,
                          child: IconButton.filled(
                            tooltip: AddressStrings.myLocation.of(context),
                            onPressed: _locating ? null : _locate,
                            icon: _locating
                                ? const SizedBox.square(dimension: 20, child: CircularProgressIndicator(strokeWidth: 2))
                                : const Icon(Icons.my_location),
                          ),
                        ),
                      ],
                    ),
                  ),
                  _buildSheet(context),
                ],
              ),
      ),
    );
  }

  Widget _buildMap(PublicSettings s) {
    final store = LatLng(s.storeLat, s.storeLng);
    return FlutterMap(
      mapController: _map,
      options: MapOptions(
        initialCenter: _center!,
        initialZoom: _zoom,
        minZoom: 5,
        maxZoom: 19,
        onMapReady: () {
          _mapReady = true;
          // GPS về trước khi bản đồ sẵn sàng thì move() đã bị bỏ qua: đưa bản đồ về đúng điểm đang báo phí.
          if (_center != null) _map.move(_center!, _zoom);
        },
        onPositionChanged: (camera, hasGesture) {
          if (hasGesture) _setCenter(camera.center);
        },
      ),
      children: [
        TileLayer(
          // Key truyền qua additionalOptions; silenceExceptions để flutter_map không debugPrint lỗi có URL chứa key.
          urlTemplate: 'https://api.maptiler.com/maps/streets-v4/256/{z}/{x}/{y}.png?key={key}',
          additionalOptions: const {'key': Env.mapTilerKey},
          userAgentPackageName: 'vn.edu.tdmu.gofoody',
          tileProvider: NetworkTileProvider(silenceExceptions: true),
        ),
        // Vòng phạm vi + nhãn cửa hàng vẽ trên tile MapTiler luôn sáng (H3) → màu thương hiệu cố định, không theo chế độ.
        CircleLayer(
          circles: [
            CircleMarker(
              point: store,
              radius: s.shippingMaxRadiusKm * 1000,
              useRadiusInMeter: true,
              color: AppColors.leaf.withValues(alpha: 0.08),
              borderColor: AppColors.leaf,
              borderStrokeWidth: 1.5,
            ),
          ],
        ),
        MarkerLayer(
          markers: [
            Marker(
              point: store,
              width: 96,
              height: 32,
              child: DecoratedBox(
                decoration: BoxDecoration(color: AppColors.herb, borderRadius: BorderRadius.circular(AppRadius.chip)),
                child: Center(
                  child: Text(
                    AddressStrings.storeLabel.of(context),
                    style: TextStyle(color: AppColors.paper, fontSize: 12, fontWeight: FontWeight.w700),
                  ),
                ),
              ),
            ),
          ],
        ),
        const MapAttribution(),
      ],
    );
  }

  Widget _buildSheet(BuildContext context) {
    final text = Theme.of(context).textTheme;
    final place = _place;
    return Material(
      color: Theme.of(context).colorScheme.surface,
      elevation: 8,
      child: SafeArea(
        top: false,
        // Màn nhỏ + chữ lớn + banner: sheet tối đa nửa màn, phần chữ cuộn, nút xác nhận luôn hiện.
        child: ConstrainedBox(
          constraints: BoxConstraints(maxHeight: MediaQuery.sizeOf(context).height * 0.5),
          child: Padding(
            padding: const EdgeInsets.all(AppSpacing.screen),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Flexible(
                  child: SingleChildScrollView(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      spacing: AppSpacing.xs,
                      children: [
                        if (_issue != null || _approximate) _buildIssue(text),
                        Text(place?.addressLine ?? AddressStrings.pinnedLocation.of(context), style: text.titleSmall),
                        if (place != null)
                          Text(
                            place.formatted.isEmpty ? AddressStrings.unknownPlace.of(context) : place.formatted,
                            style: text.bodySmall,
                          ),
                        _buildQuote(text),
                      ],
                    ),
                  ),
                ),
                const SizedBox(height: AppSpacing.md),
                FilledButton(onPressed: _canConfirm ? _confirm : null, child: Text(AddressStrings.useThis.of(context))),
              ],
            ),
          ),
        ),
      ),
    );
  }

  Widget _buildQuote(TextTheme text) {
    final scheme = Theme.of(context).colorScheme;
    final q = _quote;
    if (_quoteError != null) {
      final e = _quoteError;
      return Row(
        children: [
          Expanded(
            child: Text(
              e is ApiException ? e.messageOf(context) : AppStrings.unknownError.of(context),
              style: text.bodySmall?.copyWith(color: scheme.error),
            ),
          ),
          TextButton(onPressed: () => _setCenter(_center!), child: Text(AppStrings.retry.of(context))),
        ],
      );
    }
    if (q == null) return Text(AddressStrings.quoting.of(context), style: text.bodySmall);
    if (!q.inRange) {
      return Text(
        AddressStrings.outOfRangeMax(q.maxRadiusKm).of(context),
        style: text.bodySmall?.copyWith(color: scheme.error),
      );
    }
    return Text(
      AddressStrings.feeEstimate(q.distanceKm, q.shippingFee).of(context),
      style: text.bodyMedium?.copyWith(color: scheme.secondary, fontWeight: FontWeight.w600),
    );
  }

  Widget _buildIssue(TextTheme text) {
    final service = ref.read(locationServiceProvider);
    final (String message, String? action, VoidCallback? onAction) = switch (_issue) {
      LocationIssue.serviceOff => (
        AddressStrings.serviceOff.of(context),
        AddressStrings.turnOnService.of(context),
        service.openLocationSettings,
      ),
      LocationIssue.deniedForever => (
        AddressStrings.permissionDeniedForever.of(context),
        AddressStrings.openSettings.of(context),
        service.openAppSettings,
      ),
      LocationIssue.denied => (AddressStrings.permissionDenied.of(context), AppStrings.retry.of(context), _locate),
      LocationIssue.unavailable => (AddressStrings.locationUnavailable.of(context), AppStrings.retry.of(context), _locate),
      null => (AddressStrings.approximate.of(context), null, null),
    };
    return DecoratedBox(
      decoration: BoxDecoration(
        color: Theme.of(context).colorScheme.surfaceContainerLow,
        borderRadius: BorderRadius.circular(AppRadius.field),
      ),
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: AppSpacing.md, vertical: AppSpacing.xs),
        child: Row(
          children: [
            Expanded(
              child: Text(message, style: text.bodySmall?.copyWith(color: Theme.of(context).colorScheme.onSurface)),
            ),
            if (action != null) TextButton(onPressed: onAction, child: Text(action)),
          ],
        ),
      ),
    );
  }
}

Future<bool> _openExternal(Uri uri) => launchUrl(uri, mode: LaunchMode.externalApplication);

/// Ghi nguồn bản đồ theo MapTiler Terms mục 6: logo (bắt buộc với tài khoản Free) → maptiler.com, nút ⓘ mở popup
/// có link © MapTiler / © OSM (6.7 cho phép popup trên màn nhỏ). Thay `SimpleAttributionWidget` vì nó tràn ngang
/// trên màn 360dp. Góc trái, chừa chỗ nút định vị bên phải.
class MapAttribution extends StatelessWidget {
  const MapAttribution({super.key, this.open = _openExternal});

  /// Mở link ngoài app; test truyền hàm giả.
  final Future<bool> Function(Uri) open;

  static final mapTilerHome = Uri.parse('https://www.maptiler.com');
  static final mapTilerCopyright = Uri.parse('https://www.maptiler.com/copyright/');
  static final osmCopyright = Uri.parse('https://www.openstreetmap.org/copyright');

  Future<void> _go(BuildContext context, Uri uri) async {
    final messenger = ScaffoldMessenger.of(context);
    final lang = AppLanguage.of(context); // lấy trước await
    var ok = false;
    try {
      ok = await open(uri);
    } catch (_) {}
    if (!ok) {
      messenger
        ..hideCurrentSnackBar()
        ..showSnackBar(SnackBar(content: Text(AddressStrings.linkFailed.ofLanguage(lang))));
    }
  }

  void _showSources(BuildContext context) => showDialog<void>(
    context: context,
    builder: (dialogContext) => AlertDialog(
      title: Text(AddressStrings.attributionTitle.of(dialogContext)),
      scrollable: true, // chữ lớn trên màn thấp: nội dung cuộn thay vì tràn
      contentPadding: const EdgeInsets.symmetric(vertical: AppSpacing.md),
      content: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          for (final (label, uri) in [
            (AddressStrings.attributionMapTiler, mapTilerCopyright),
            (AddressStrings.attributionOsm, osmCopyright),
          ])
            ListTile(
              title: Text(label),
              trailing: const Icon(Icons.open_in_new),
              onTap: () => _go(context, uri),
            ),
        ],
      ),
      actions: [
        TextButton(onPressed: () => Navigator.of(dialogContext).pop(), child: Text(AddressStrings.close.of(dialogContext))),
      ],
    ),
  );

  @override
  Widget build(BuildContext context) => Align(
    alignment: Alignment.bottomLeft,
    child: Padding(
      padding: const EdgeInsets.only(left: AppSpacing.xs, right: 72, bottom: AppSpacing.xs), // nút định vị 48 + lề 16 + khe 8
      // Khung ghi nguồn nằm trên tile sáng → nền sáng + icon tối cố định ở mọi chế độ (H3), logo/nút ⓘ luôn rõ.
      child: DecoratedBox(
        decoration: BoxDecoration(
          color: AppColors.paper.withValues(alpha: 0.85),
          borderRadius: BorderRadius.circular(AppRadius.chip),
        ),
        child: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            // Logo cao cố định, không theo cỡ chữ → không tràn khi phóng chữ; vùng chạm cao 48.
            Semantics(
              link: true,
              label: AddressStrings.mapTilerLogo.of(context),
              excludeSemantics: true,
              child: InkWell(
                onTap: () => _go(context, mapTilerHome),
                child: Padding(
                  padding: const EdgeInsets.symmetric(horizontal: AppSpacing.xs, vertical: 12),
                  child: Image.asset('assets/images/maptiler-logo.png', height: 24),
                ),
              ),
            ),
            IconButton(
              tooltip: AddressStrings.attributionTitle.of(context),
              color: AppColors.ink,
              icon: const Icon(Icons.info_outline),
              onPressed: () => _showSources(context),
            ),
          ],
        ),
      ),
    ),
  );
}

class _MapPlaceholder extends StatelessWidget {
  const _MapPlaceholder();

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    final scheme = Theme.of(context).colorScheme;
    return ColoredBox(
      color: scheme.surfaceContainerLow,
      child: Align(
        alignment: Alignment.topCenter,
        child: Padding(
          padding: const EdgeInsets.all(AppSpacing.lg),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Icon(Icons.map_outlined, color: scheme.onSurfaceVariant),
              Text(AddressStrings.mapNotConfigured.of(context), style: text.titleSmall, textAlign: TextAlign.center),
              Text(AddressStrings.mapNotConfiguredHint.of(context), style: text.bodySmall, textAlign: TextAlign.center),
            ],
          ),
        ),
      ),
    );
  }
}
