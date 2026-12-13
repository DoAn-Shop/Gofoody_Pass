import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/l10n/tr.dart';
import '../../../core/network/api_exception.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/confirm_dialog.dart';
import '../../../core/widgets/state_views.dart';
import '../address_strings.dart';
import '../application/address_controller.dart';
import '../data/address.dart';
import 'address_form_screen.dart';

/// Sổ địa chỉ (tab Tôi → Địa chỉ giao hàng). Chọn địa chỉ cho đơn thuộc 7.5.
class AddressListScreen extends ConsumerWidget {
  const AddressListScreen({super.key});

  static Future<void> _add(BuildContext context) async {
    final picked = await context.push<PickedPlace>(AddressRoutes.picker);
    if (picked == null || !context.mounted) return;
    await context.push(AddressRoutes.form, extra: AddressFormArgs(place: picked));
  }

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final addresses = ref.watch(addressControllerProvider);
    return Scaffold(
      appBar: AppBar(title: Text(AddressStrings.title.of(context))),
      floatingActionButton: addresses.value?.isNotEmpty ?? false
          ? FloatingActionButton.extended(
              onPressed: () => _add(context),
              icon: const Icon(Icons.add_location_alt_outlined),
              label: Text(AddressStrings.add.of(context)),
            )
          : null,
      body: AsyncValueView(
        value: addresses,
        onRetry: () => ref.invalidate(addressControllerProvider),
        data: (list) => list.isEmpty
            ? EmptyView(
                title: AddressStrings.empty.of(context),
                message: AddressStrings.emptyHint.of(context),
                icon: Icons.location_off_outlined,
                actionLabel: AddressStrings.add.of(context),
                onAction: () => _add(context),
              )
            : RefreshIndicator(
                onRefresh: () => ref.refresh(addressControllerProvider.future),
                child: ListView.separated(
                  padding: const EdgeInsets.fromLTRB(AppSpacing.screen, AppSpacing.screen, AppSpacing.screen, 96),
                  itemCount: list.length,
                  separatorBuilder: (_, _) => const SizedBox(height: AppSpacing.md),
                  itemBuilder: (_, i) => _AddressCard(address: list[i]),
                ),
              ),
      ),
    );
  }
}

enum _Action { edit, setDefault, delete }

class _AddressCard extends ConsumerWidget {
  const _AddressCard({required this.address});

  final Address address;

  Future<void> _onAction(BuildContext context, WidgetRef ref, _Action action) async {
    final controller = ref.read(addressControllerProvider.notifier);
    final messenger = ScaffoldMessenger.of(context);
    final lang = AppLanguage.of(context); // lấy trước await
    void show(String message) => messenger
      ..hideCurrentSnackBar()
      ..showSnackBar(SnackBar(content: Text(message)));

    try {
      switch (action) {
        case _Action.edit:
          await context.push(AddressRoutes.form, extra: AddressFormArgs(editing: address));
        case _Action.setDefault:
          await controller.setDefault(address);
          show(AddressStrings.defaultSet.ofLanguage(lang));
        case _Action.delete:
          final ok = await showConfirmDialog(
            context,
            title: AddressStrings.deleteTitle.of(context),
            message: AddressStrings.deleteBody(address.formattedAddress).of(context),
            cancelLabel: AddressStrings.cancel.of(context),
            confirmLabel: AddressStrings.delete.of(context),
            destructive: true,
          );
          if (!ok) return;
          await controller.remove(address);
          show(AddressStrings.deleted.ofLanguage(lang));
      }
    } on ApiException catch (e) {
      if (e.code == ApiException.sessionChanged) return; // địa chỉ của sổ phiên trước, không báo lỗi chung
      show(e.messageIn(lang));
    }
  }

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final text = Theme.of(context).textTheme;
    final scheme = Theme.of(context).colorScheme;
    final a = address;
    return Card(
      margin: EdgeInsets.zero,
      child: InkWell(
        borderRadius: BorderRadius.circular(AppRadius.card), // ripple khớp thẻ 6dp
        onTap: () => _onAction(context, ref, _Action.edit),
        child: Padding(
          padding: const EdgeInsets.fromLTRB(AppSpacing.screen, AppSpacing.md, AppSpacing.xs, AppSpacing.md),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  spacing: AppSpacing.xs,
                  children: [
                    if (a.isDefault)
                      DecoratedBox(
                        decoration: BoxDecoration(
                          color: scheme.surfaceContainerLow,
                          borderRadius: BorderRadius.circular(AppRadius.badge), // badge 2dp
                        ),
                        child: Padding(
                          padding: const EdgeInsets.symmetric(horizontal: AppSpacing.md, vertical: 2),
                          child: Text(AddressStrings.defaultLabel.of(context),
                              style: text.labelSmall?.copyWith(color: scheme.primary, fontWeight: FontWeight.w700)),
                        ),
                      ),
                    Text('${a.receiverName} · ${a.receiverPhone}', style: text.titleSmall),
                    Text(a.formattedAddress, style: text.bodyMedium),
                    if (a.inRange)
                      Text(AddressStrings.feeEstimate(a.distanceKm, a.shippingFeeEstimate).of(context),
                          style: text.bodySmall?.copyWith(color: scheme.secondary))
                    else
                      Text(AddressStrings.outOfRange.of(context), style: text.bodySmall?.copyWith(color: scheme.error)),
                  ],
                ),
              ),
              PopupMenuButton<_Action>(
                tooltip: AddressStrings.moreActions.of(context),
                onSelected: (action) => _onAction(context, ref, action),
                itemBuilder: (_) => [
                  PopupMenuItem(value: _Action.edit, child: Text(AddressStrings.edit.of(context))),
                  if (!a.isDefault)
                    PopupMenuItem(value: _Action.setDefault, child: Text(AddressStrings.setDefault.of(context))),
                  PopupMenuItem(value: _Action.delete, child: Text(AddressStrings.delete.of(context))),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }
}
