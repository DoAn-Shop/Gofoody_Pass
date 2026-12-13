import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/l10n/app_strings.dart';
import '../../../core/widgets/app_snack_bar.dart';
import '../../../core/network/api_exception.dart';
import '../../../core/session/session_coordinator.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/state_views.dart';
import '../../auth/application/auth_controller.dart';
import '../data/minigame_models.dart';
import '../data/minigame_repository.dart';
import '../minigame_strings.dart';
import 'reward_coupon_card.dart';

/// Thử tài đầu bếp. Mở màn = bắt đầu hoặc tiếp tục lượt hôm nay (server trả lại lượt đang làm).
/// Đồng hồ theo giờ server: còn lại = (expires_at − server_time) − thời gian trôi trên máy kể từ lúc nhận.
class IngredientQuizScreen extends ConsumerStatefulWidget {
  const IngredientQuizScreen({super.key});

  @override
  ConsumerState<IngredientQuizScreen> createState() => _IngredientQuizScreenState();
}

class _IngredientQuizScreenState extends ConsumerState<IngredientQuizScreen> {
  QuizAttempt? _attempt;
  Object? _error;
  List<int?> _answers = const [];
  Duration _remainingAtReceipt = Duration.zero;
  final _sinceReceipt = Stopwatch();
  Timer? _ticker;
  bool _submitting = false;
  bool _autoSubmitted = false;
  int? _userId;
  int _draftEpoch = 0; // tài khoản bị đăng xuất/gỡ sau lúc này → lệnh ghi nháp trễ bị bỏ
  bool _restored = false; // đã nạp lại lựa chọn từ nháp trên máy này

  /// Phiên mà lượt quiz đang hiện thuộc về (lấy lúc tải). Đổi phiên (kể cả A→B→A cùng user id) → mọi
  /// request, ghi/xóa nháp, áp dụng kết quả và hẹn giờ tự nộp của lượt này dừng.
  SessionTicket? _ticket;

  bool _live(SessionTicket? t) => mounted && t != null && identical(t, _ticket) && ref.read(sessionCoordinatorProvider).isCurrent(t);

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    _ticker?.cancel();
    super.dispose();
  }

  Future<void> _load() async {
    setState(() => _error = null);
    final drafts = ref.read(quizDraftStoreProvider);
    _ticket = null; // lượt đang hiện (nếu có) không còn được ghi nháp/nộp cho tới khi tải xong
    // Chờ auth ổn định rồi mới chụp vé (đồng bộ, cùng lúc với tài khoản): vé = phiên đã xác minh, tài khoản = chủ vé.
    final user = await _currentUserId();
    if (!mounted) return;
    final t = ref.read(sessionCoordinatorProvider).captureTicket();
    _ticket = t;
    try {
      final a = await ref.read(minigameRepositoryProvider).startQuiz(ticket: t);
      // Phiên đã đổi trong lúc chờ: không hiện lượt của phiên cũ; màn báo lỗi để người dùng tự tải lại (không tự bắt
      // đầu lượt cho phiên mới).
      if (!_live(t)) throw ApiException.app(code: ApiException.sessionChanged, text: AppStrings.unknownError);
      ref.invalidate(minigameHubProvider); // lượt đã bắt đầu → Trung tâm hiện "Làm tiếp"
      final uid = _userId = user != null && user == t.accountId ? user : null;
      List<int?>? draft;
      if (uid == null) {
        // không xác định được tài khoản → không đọc/ghi/xóa nháp của ai
      } else if (!a.inProgress) {
        await drafts.clear(uid); // lượt đã chốt/hết hạn → bỏ nháp
      } else {
        _draftEpoch = drafts.epoch(uid);
        draft = await drafts.read(uid, a);
      }
      if (!_live(t)) throw ApiException.app(code: ApiException.sessionChanged, text: AppStrings.unknownError);
      _apply(a, draft: draft);
    } on ApiException catch (e) {
      if (mounted && identical(t, _ticket)) setState(() => _error = e);
    }
  }

  Future<int?> _currentUserId() async {
    try {
      return (await ref.read(authControllerProvider.future))?.id;
    } catch (_) {
      return null; // không xác định được tài khoản → không đọc/ghi nháp
    }
  }

  void _select(QuizAttempt a, int i, int? v) {
    if (_submitting || !_live(_ticket)) return;
    setState(() => _answers[i] = v);
    final uid = _userId;
    if (uid != null) ref.read(quizDraftStoreProvider).write(uid, a.id, List.of(_answers), epoch: _draftEpoch);
  }

  void _apply(QuizAttempt a, {List<int?>? draft}) {
    if (!mounted) return;
    _ticker?.cancel();
    setState(() {
      _attempt = a;
      if (draft != null) {
        _answers = List.of(draft);
        _restored = draft.any((x) => x != null);
      } else if (_answers.length != a.questions.length) {
        _answers = List<int?>.filled(a.questions.length, null);
      }
      _remainingAtReceipt = a.expiresAt == null ? Duration.zero : a.expiresAt!.difference(a.serverTime);
      _sinceReceipt
        ..reset()
        ..start();
    });
    if (a.inProgress) {
      _ticker = Timer.periodic(const Duration(seconds: 1), (_) => _tick());
    }
  }

  Duration get _remaining => _remainingAtReceipt - _sinceReceipt.elapsed;

  void _tick() {
    if (!mounted) return;
    setState(() {});
    if (_remaining <= Duration.zero && !_submitting && !_autoSubmitted) {
      _autoSubmitted = true;
      _submit(auto: true);
    }
  }

  Future<void> _submit({bool auto = false}) async {
    final a = _attempt;
    final t = _ticket;
    if (a == null || _submitting) return;
    if (!_live(t)) {
      _ticker?.cancel(); // lượt của phiên trước: không tự nộp bằng phiên mới
      return;
    }
    final blanks = _answers.where((x) => x == null).length;
    if (!auto && blanks > 0) {
      final ok = await showDialog<bool>(
        context: context,
        builder: (d) => AlertDialog(
          title: Text(MinigameStrings.confirmSubmitTitle.of(d)),
          content: Text(MinigameStrings.confirmSubmitUnanswered(blanks).of(d)),
          actions: [
            TextButton(onPressed: () => Navigator.pop(d, false), child: Text(MinigameStrings.cancel.of(d))),
            FilledButton(onPressed: () => Navigator.pop(d, true), child: Text(MinigameStrings.submit.of(d))),
          ],
        ),
      );
      if (ok != true || !_live(t)) return;
    }
    setState(() => _submitting = true);
    final drafts = ref.read(quizDraftStoreProvider);
    try {
      final result = await ref.read(minigameRepositoryProvider).submitQuiz(a.id, List.of(_answers), ticket: t);
      // Kết quả của phiên trước (server có thể đã chấm): không áp dụng, không xóa nháp của phiên mới cùng user id.
      if (!_live(t)) return;
      final uid = _userId;
      if (!result.inProgress && uid != null) await drafts.clear(uid); // đã chấm (thắng/thua/hết giờ) → bỏ nháp
      if (!_live(t)) return;
      _apply(result);
      if (mounted && auto) {
        ScaffoldMessenger.of(context).showAppSnackBar(SnackBar(content: Text(MinigameStrings.timeUp.of(context))));
      }
    } on ApiException catch (e) {
      if (mounted && _live(t)) ScaffoldMessenger.of(context).showAppSnackBar(SnackBar(content: Text(e.messageOf(context))));
    } finally {
      if (mounted) setState(() => _submitting = false);
      if (_live(t)) ref.invalidate(minigameHubProvider);
    }
  }

  @override
  Widget build(BuildContext context) {
    final a = _attempt;
    return Scaffold(
      appBar: AppBar(
        title: Text(MinigameStrings.quizTitle.of(context)),
        actions: [
          if (a != null && a.inProgress)
            Center(
              child: Padding(
                padding: const EdgeInsets.only(right: AppSpacing.md),
                child: Text(
                  MinigameStrings.remaining(_remaining).of(context),
                  key: const Key('quiz-timer'),
                  style: Theme.of(context).textTheme.titleSmall,
                ),
              ),
            ),
        ],
      ),
      body: _error != null
          ? ErrorView(error: _error!, onRetry: _load)
          : a == null
              ? const LoadingView()
              : a.inProgress
                  ? _questions(a)
                  : _result(a),
    );
  }

  Widget _questions(QuizAttempt a) {
    final text = Theme.of(context).textTheme;
    // Số câu ít (cấu hình quiz) → dựng hết một lần, không dựng lười: lựa chọn ở câu cuối luôn tồn tại để cuộn tới.
    return SingleChildScrollView(
      padding: const EdgeInsets.all(AppSpacing.screen),
      child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (_restored) ...[
          Text(MinigameStrings.draftRestored.of(context), key: const Key('quiz-draft-restored'), style: text.bodySmall),
          const SizedBox(height: AppSpacing.sm),
        ],
        // Mỗi câu một thẻ; đáp án đang chọn tô nền nhạt + chữ đậm (không chỉ dựa vào nút radio).
        for (var i = 0; i < a.questions.length; i++)
          Card(
            margin: const EdgeInsets.only(bottom: AppSpacing.md),
            child: Padding(
              padding: const EdgeInsets.fromLTRB(AppSpacing.md, AppSpacing.md, AppSpacing.md, AppSpacing.sm),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(MinigameStrings.questionNo(i + 1, a.questions.length).of(context),
                      style: text.labelMedium?.copyWith(color: Theme.of(context).colorScheme.primary, fontWeight: FontWeight.w700)),
                  const SizedBox(height: AppSpacing.xs),
                  Text(a.questions[i].question, key: Key('quiz-q-$i'), style: text.titleSmall),
                  const SizedBox(height: AppSpacing.xs),
                  RadioGroup<int>(
                    groupValue: _answers[i],
                    onChanged: (v) => _select(a, i, v),
                    child: Column(
                      spacing: 2,
                      children: [
                        for (var o = 0; o < a.questions[i].options.length; o++)
                          RadioListTile<int>(
                            key: Key('quiz-q$i-o$o'),
                            value: o,
                            selected: _answers[i] == o,
                            selectedTileColor: Theme.of(context).colorScheme.secondaryContainer.withValues(alpha: 0.6),
                            shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(AppRadius.field)),
                            contentPadding: const EdgeInsetsDirectional.only(end: AppSpacing.sm),
                            title: Text(a.questions[i].options[o],
                                style: _answers[i] == o ? const TextStyle(fontWeight: FontWeight.w700) : null),
                          ),
                      ],
                    ),
                  ),
                ],
              ),
            ),
          ),
        FilledButton(
          key: const Key('quiz-submit'),
          onPressed: _submitting ? null : () => _submit(),
          child: _submitting
              ? const SizedBox.square(dimension: 20, child: CircularProgressIndicator(strokeWidth: 2))
              : Text(MinigameStrings.submit.of(context)),
        ),
      ],
      ),
    );
  }

  Widget _result(QuizAttempt a) {
    final text = Theme.of(context).textTheme;
    final scheme = Theme.of(context).colorScheme;
    final headline = switch (a.status) {
      'won' => MinigameStrings.passed.of(context),
      'expired' => MinigameStrings.expired.of(context),
      _ => MinigameStrings.failed.of(context),
    };
    return ListView(
      key: const Key('quiz-result'),
      padding: const EdgeInsets.all(AppSpacing.screen),
      children: [
        // Điểm + lời nhắn gom trong một khung màu theo kết quả backend (won / failed / expired).
        MinigameResultBanner(
          won: a.status == 'won',
          title: a.score != null ? MinigameStrings.score(a.score!, a.questions.length).of(context) : headline,
          titleKey: a.score != null ? const Key('quiz-score') : null,
          subtitle: a.score != null ? headline : null,
        ),
        if (a.coupon != null) ...[
          const SizedBox(height: AppSpacing.md),
          RewardCouponCard(coupon: a.coupon!),
        ],
        const SizedBox(height: AppSpacing.lg),
        for (var i = 0; i < a.questions.length; i++)
          Card(
            margin: const EdgeInsets.only(bottom: AppSpacing.sm),
            child: Padding(
              padding: const EdgeInsets.all(AppSpacing.md),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text('${i + 1}. ${a.questions[i].question}', style: text.titleSmall),
                  const SizedBox(height: AppSpacing.xs),
                  if (a.questions[i].correctIndex != null)
                    Row(
                      children: [
                        Icon(Icons.check_circle_outline, size: 18, color: scheme.primary),
                        const SizedBox(width: AppSpacing.xs),
                        Expanded(
                          child: Text(
                            '${MinigameStrings.correctAnswer.of(context)}: ${a.questions[i].options[a.questions[i].correctIndex!]}',
                          ),
                        ),
                      ],
                    ),
                  if (a.questions[i].selectedIndex != null &&
                      a.questions[i].selectedIndex != a.questions[i].correctIndex)
                    Row(
                      children: [
                        Icon(Icons.cancel_outlined, size: 18, color: scheme.error),
                        const SizedBox(width: AppSpacing.xs),
                        Expanded(
                          child: Text(
                            '${MinigameStrings.yourAnswer.of(context)}: ${a.questions[i].options[a.questions[i].selectedIndex!]}',
                          ),
                        ),
                      ],
                    ),
                ],
              ),
            ),
          ),
      ],
    );
  }
}
