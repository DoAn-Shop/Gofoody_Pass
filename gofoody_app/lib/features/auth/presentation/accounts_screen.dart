import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/l10n/tr.dart';
import '../../../core/session/session_coordinator.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/confirm_dialog.dart';
import '../../shipper/presentation/shipper_account_menu.dart' show ShipperAvatar;
import '../account_strings.dart';
import '../application/account_switch.dart';
import '../application/auth_controller.dart';
import '../application/auth_redirect.dart';
import '../auth_strings.dart';
import 'logout_button.dart';

/// Thông báo cho từng kết quả đổi tài khoản; `null` = không cần báo (đã đổi/đang dùng).
Tr? switchOutcomeMessage(SwitchOutcome o) => switch (o) {
  SwitchOutcome.switched || SwitchOutcome.alreadyActive => null,
  SwitchOutcome.blocked => AccountStrings.outcomeBlocked,
  SwitchOutcome.unavailable => AccountStrings.outcomeUnavailable,
  SwitchOutcome.needsReauth => AccountStrings.outcomeNeedsReauth,
  SwitchOutcome.busy => AccountStrings.outcomeBusy,
  SwitchOutcome.identityMismatch => AccountStrings.outcomeMismatch,
  SwitchOutcome.notAllowed => AccountStrings.outcomeNotAllowed,
  SwitchOutcome.storageError => AccountStrings.outcomeStorage,
  SwitchOutcome.superseded => AccountStrings.outcomeSuperseded,
  SwitchOutcome.notFound => AccountStrings.outcomeNotFound,
  SwitchOutcome.recovery => AccountStrings.recoveryTitle,
};

/// Chuỗi có tham số, giữ cả hai ngôn ngữ (chọn lúc hiện, sau await).
Tr _withArgs(Tr t, Map<String, Object?> args) => Tr(t.ofLanguage('vi', args), t.ofLanguage('en', args));

String _addRoute([int? userId]) =>
    Uri(path: AuthRoutes.accountsAdd, queryParameters: userId == null ? null : {'user': '$userId'}).toString();

/// Bảng chuyển nhanh (Customer: tab Tôi; Shipper: menu tài khoản). Cùng nội dung với màn quản lý, gọn hơn.
Future<void> showAccountSwitcher(BuildContext context) => showModalBottomSheet<void>(
  context: context,
  showDragHandle: true,
  isScrollControlled: true,
  builder: (sheet) => SafeArea(
    child: SingleChildScrollView(child: _AccountList(compact: true, close: () => Navigator.maybePop(sheet))),
  ),
);

/// Mục "Chuyển tài khoản" của tab Tôi; ẩn khi bản phát hành chưa bật đổi tài khoản (fail-closed).
class AccountSwitchTile extends ConsumerWidget {
  const AccountSwitchTile({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    if (!ref.watch(accountSwitchingEnabledProvider)) return const SizedBox.shrink();
    return ListTile(
      key: const Key('me-switch-account'),
      leading: const Icon(Icons.switch_account_outlined),
      title: Text(AccountStrings.switchTitle.of(context)),
      trailing: const Icon(Icons.chevron_right),
      onTap: () => showAccountSwitcher(context),
    );
  }
}

/// `/accounts`: tài khoản đã lưu trên máy (khách cũng mở được), gỡ, đăng xuất, đăng xuất tất cả, khôi phục registry.
class AccountsScreen extends StatelessWidget {
  const AccountsScreen({super.key});

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: Text(AccountStrings.manageTitle.of(context))),
    body: const SafeArea(child: SingleChildScrollView(child: _AccountList(compact: false))),
  );
}

class _AccountList extends ConsumerStatefulWidget {
  const _AccountList({required this.compact, this.close});

  final bool compact;
  final VoidCallback? close;

  @override
  ConsumerState<_AccountList> createState() => _AccountListState();
}

class _AccountListState extends ConsumerState<_AccountList> {
  bool _busy = false;

  AuthController get _auth => ref.read(authControllerProvider.notifier);

  /// Chạy một thao tác vòng đời, khóa danh sách trong lúc chờ (một thao tác một lúc). Thông báo qua messenger gốc của
  /// app vì màn này có thể bị thay khi tài khoản khác tiếp quản điều hướng.
  Future<void> _run(Future<Tr?> Function() op) async {
    if (_busy) return;
    final messenger = ScaffoldMessenger.maybeOf(context);
    final language = AppLanguage.of(context);
    setState(() => _busy = true);
    Tr? message;
    try {
      message = await op();
    } finally {
      if (mounted) {
        setState(() => _busy = false);
        ref.invalidate(savedAccountsProvider);
      }
    }
    if (message != null) {
      messenger
        ?..hideCurrentSnackBar()
        ..showSnackBar(SnackBar(content: Text(message.ofLanguage(language))));
    }
  }

  void _reauth(SavedAccount a) {
    widget.close?.call();
    context.push(_addRoute(a.userId));
  }

  void _add() {
    widget.close?.call();
    context.push(_addRoute());
  }

  Future<void> _switch(SavedAccount a) async {
    if (a.status == SavedAccountStatus.expired) return _reauth(a);
    final router = GoRouter.maybeOf(context);
    SwitchOutcome? out;
    await _run(() async {
      out = await _auth.switchAccount(a.userId);
      return switchOutcomeMessage(out!);
    });
    if (!mounted) return; // tài khoản khác tiếp quản → router mới đã thay màn này
    if (out == SwitchOutcome.needsReauth || out == SwitchOutcome.identityMismatch) return _reauth(a);
    if (out != SwitchOutcome.switched) return;
    widget.close?.call();
    router?.go(AuthRoutes.home);
  }

  Future<void> _remove(SavedAccount a) async {
    if (!await showConfirmDialog(
      context,
      message: AccountStrings.removeConfirm.of(context, {'name': a.name}),
      cancelLabel: AccountStrings.cancel.of(context),
      confirmLabel: AccountStrings.removeAction.of(context),
      destructive: true,
      confirmKey: const Key('account-remove-confirm'),
    )) {
      return;
    }
    await _run(() async {
      final out = await _auth.removeAccount(a.userId);
      return out.localComplete ? _withArgs(AccountStrings.removed, {'name': a.name}) : AuthStrings.logoutIncomplete;
    });
  }

  Future<void> _logoutCurrent() async {
    widget.close?.call();
    await confirmLogout(context, ref);
  }

  Future<void> _logoutAll() async {
    if (!await showConfirmDialog(
      context,
      message: AccountStrings.logoutAllConfirm.of(context),
      cancelLabel: AccountStrings.cancel.of(context),
      confirmLabel: AccountStrings.logoutAllAction.of(context),
      destructive: true,
      confirmKey: const Key('account-logout-all-confirm'),
    )) {
      return;
    }
    if (!mounted) return;
    final messenger = ScaffoldMessenger.maybeOf(context);
    final language = AppLanguage.of(context);
    await _run(() async {
      final outs = await _auth.logoutAll();
      reportServerRevocation(outs.map((o) => o.server), messenger, language);
      final done = outs.where((o) => o.localComplete).length;
      if (done == outs.length) return AccountStrings.logoutAllDone;
      return _withArgs(AccountStrings.logoutAllPartial, {'done': done, 'total': outs.length});
    });
  }

  Future<void> _retryRecovery() => _run(() async => await _auth.retryRecovery() ? null : AccountStrings.recoveryStillFailing);

  Future<void> _resetRecovery() async {
    if (!await showConfirmDialog(
      context,
      title: AccountStrings.recoveryReset.of(context),
      message: AccountStrings.recoveryResetConfirm.of(context),
      cancelLabel: AccountStrings.cancel.of(context),
      confirmLabel: AccountStrings.recoveryReset.of(context),
      destructive: true,
      confirmKey: const Key('account-reset-confirm'),
    )) {
      return;
    }
    await _run(() async => await _auth.resetSavedAccounts() ? null : AccountStrings.recoveryResetIncomplete);
  }

  @override
  Widget build(BuildContext context) {
    final enabled = ref.watch(accountSwitchingEnabledProvider);
    final current = ref.watch(sessionContextProvider);
    final accounts = ref.watch(savedAccountsProvider);
    final recovery = current.phase == SessionPhase.recovery || ref.read(sessionCoordinatorProvider).recoveryIssue != null;
    final theme = Theme.of(context);
    final activeId = current.phase == SessionPhase.active ? current.accountId : null;
    final mine = accounts.where((a) => a.userId == activeId).firstOrNull;
    final others = accounts.where((a) => a.userId != activeId).toList();
    final busy = _busy || current.phase == SessionPhase.transition || current.phase == SessionPhase.restoring;

    Widget header(Tr label) => Semantics(
      header: true,
      child: Padding(
        padding: const EdgeInsets.fromLTRB(AppSpacing.screen, AppSpacing.md, AppSpacing.screen, AppSpacing.xs),
        child: Text(label.of(context), style: theme.textTheme.titleSmall?.copyWith(color: theme.colorScheme.primary)),
      ),
    );

    return AbsorbPointer(
      absorbing: busy,
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (widget.compact)
            Padding(
              padding: const EdgeInsets.fromLTRB(AppSpacing.screen, 0, AppSpacing.screen, AppSpacing.sm),
              child: Text(AccountStrings.switchTitle.of(context), style: theme.textTheme.titleMedium),
            ),
          // Báo bận: đổi/đối soát đang chạy (không cho chạm hai lần, không giả là xong).
          SizedBox(
            height: 2,
            child: busy
                ? LinearProgressIndicator(key: const Key('accounts-busy'), semanticsLabel: AccountStrings.switching.of(context))
                : null,
          ),
          if (recovery)
            _RecoveryCard(onRetry: _retryRecovery, onReset: _resetRecovery)
          else ...[
            if (mine != null) ...[
              header(AccountStrings.current),
              _AccountTile(account: mine, current: true),
            ],
            if (others.isNotEmpty) ...[
              header(mine == null ? AccountStrings.savedOnDevice : AccountStrings.otherAccounts),
              for (final a in others)
                _AccountTile(
                  account: a,
                  // Cờ phát hành tắt: chỉ đăng nhập lại tài khoản hết hạn (luồng đăng nhập thường), không đổi trực tiếp.
                  onTap: enabled || a.status == SavedAccountStatus.expired ? () => _switch(a) : null,
                  onRemove: widget.compact ? null : () => _remove(a),
                ),
            ],
            if (accounts.isEmpty)
              Padding(
                padding: const EdgeInsets.all(AppSpacing.screen),
                child: Text(AccountStrings.empty.of(context), style: theme.textTheme.bodyMedium),
              ),
            if (enabled) ...[
              const Divider(height: AppSpacing.lg),
              ListTile(
                key: const Key('accounts-add'),
                leading: const Icon(Icons.person_add_alt_1_outlined),
                title: Text(AccountStrings.add.of(context)),
                subtitle: accounts.length >= maxSavedAccounts ? Text(AccountStrings.full.of(context)) : null,
                enabled: accounts.length < maxSavedAccounts, // tối đa 3, không tự gỡ tài khoản cũ
                onTap: _add,
              ),
            ],
            if (widget.compact)
              ListTile(
                key: const Key('accounts-manage'),
                leading: const Icon(Icons.manage_accounts_outlined),
                title: Text(AccountStrings.manage.of(context)),
                onTap: () {
                  widget.close?.call();
                  context.push(AuthRoutes.accounts);
                },
              )
            else if (accounts.isNotEmpty) ...[
              const Divider(height: AppSpacing.lg),
              if (mine != null)
                ListTile(
                  key: const Key('accounts-logout-current'),
                  leading: const Icon(Icons.logout),
                  title: Text(AccountStrings.logoutCurrent.of(context)),
                  onTap: _logoutCurrent,
                ),
              ListTile(
                key: const Key('accounts-logout-all'),
                leading: Icon(Icons.logout, color: theme.colorScheme.error),
                title: Text(AccountStrings.logoutAll.of(context), style: TextStyle(color: theme.colorScheme.error)),
                onTap: _logoutAll,
              ),
            ],
          ],
          const SizedBox(height: AppSpacing.md),
        ],
      ),
    );
  }
}

/// Một dòng tài khoản: avatar, tên, vai trò + định danh đã che (không hiện email/số điện thoại đầy đủ).
class _AccountTile extends StatelessWidget {
  const _AccountTile({required this.account, this.current = false, this.onTap, this.onRemove});

  final SavedAccount account;
  final bool current;
  final VoidCallback? onTap;
  final VoidCallback? onRemove;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    final expired = account.status == SavedAccountStatus.expired;
    final role = account.role == 'shipper' ? AccountStrings.roleShipper : AccountStrings.roleCustomer;
    final detail = [role.of(context), if (account.maskedId.isNotEmpty) account.maskedId].join(' · ');
    return ListTile(
      key: Key('account-${account.userId}'),
      leading: ShipperAvatar(name: account.name, url: account.avatarUrl, radius: 20),
      title: Text(account.name, maxLines: 1, overflow: TextOverflow.ellipsis),
      subtitle: Text(
        expired ? '$detail\n${AccountStrings.expired.of(context)}' : detail,
        style: expired ? TextStyle(color: scheme.error) : null,
      ),
      isThreeLine: expired,
      onTap: onTap,
      trailing: current
          ? Icon(Icons.check_circle, color: scheme.primary, semanticLabel: AccountStrings.current.of(context))
          : onRemove == null
              ? null
              : IconButton(
                  key: Key('account-remove-${account.userId}'),
                  tooltip: AccountStrings.remove.of(context),
                  icon: const Icon(Icons.close),
                  onPressed: onRemove,
                ),
    );
  }
}

/// Registry lỗi: không đoán, không tự xóa. Thử đọc lại; reset có phạm vi chỉ sau khi người dùng xác nhận.
class _RecoveryCard extends StatelessWidget {
  const _RecoveryCard({required this.onRetry, required this.onReset});

  final VoidCallback onRetry;
  final VoidCallback onReset;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Padding(
      key: const Key('accounts-recovery'),
      padding: const EdgeInsets.all(AppSpacing.screen),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text(AccountStrings.recoveryTitle.of(context), style: theme.textTheme.titleMedium),
          const SizedBox(height: AppSpacing.sm),
          Text(AccountStrings.recoveryBody.of(context), style: theme.textTheme.bodyMedium),
          const SizedBox(height: AppSpacing.md),
          FilledButton(
            key: const Key('accounts-recovery-retry'),
            onPressed: onRetry,
            child: Text(AccountStrings.recoveryRetry.of(context)),
          ),
          const SizedBox(height: AppSpacing.sm),
          TextButton(
            key: const Key('accounts-recovery-reset'),
            onPressed: onReset,
            style: TextButton.styleFrom(foregroundColor: theme.colorScheme.error),
            child: Text(AccountStrings.recoveryReset.of(context)),
          ),
        ],
      ),
    );
  }
}
