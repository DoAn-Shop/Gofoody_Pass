import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/widgets/app_snack_bar.dart';
import '../../../core/network/api_exception.dart';
import '../../../core/session/session_coordinator.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/state_views.dart';
import '../ai_strings.dart';
import '../application/ai_chat_controller.dart';
import 'ai_history_sheet.dart';
import 'ai_message_view.dart';

/// Tab "Hỏi bếp AI": hội thoại gần nhất, một câu hỏi chờ tại một thời điểm.
class AiChatScreen extends ConsumerWidget {
  const AiChatScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final generation = ref.watch(sessionContextProvider.select((s) => s.generation));
    return _ChatBody(key: ValueKey(generation));
  }
}

class _ChatBody extends ConsumerStatefulWidget {
  const _ChatBody({super.key});

  @override
  ConsumerState<_ChatBody> createState() => _ChatBodyState();
}

class _ChatBodyState extends ConsumerState<_ChatBody> {
  final _input = TextEditingController();
  final _drafts = <int?, String>{};

  @override
  void dispose() {
    _input.dispose();
    super.dispose();
  }

  void _send(String text) {
    final value = ref.read(aiChatControllerProvider);
    if (text.trim().isEmpty || value.isLoading || (value.value?.busy ?? true)) return;
    _input.clear();
    ref.read(aiChatControllerProvider.notifier).send(text);
  }

  void _discard() {
    final text = ref.read(aiChatControllerProvider.notifier).discard();
    if (text != null && _input.text.isEmpty) _input.text = text;
  }

  Future<void> _history() async {
    FocusScope.of(context).unfocus();
    final generation = ref.read(sessionContextProvider).generation;
    final current = ref.read(aiChatControllerProvider).value?.conversationId;
    final id = await showModalBottomSheet<int>(
      context: context,
      showDragHandle: true,
      isScrollControlled: true,
      useSafeArea: true,
      builder: (_) => AiHistorySheet(currentId: current, generation: generation),
    );
    if (!mounted || id == null || current == id || ref.read(sessionContextProvider).generation != generation) return;
    await _changeChat(id);
  }

  Future<void> _changeChat([int? id]) async {
    FocusScope.of(context).unfocus();
    final previous = ref.read(aiChatControllerProvider).value?.conversationId;
    final controller = ref.read(aiChatControllerProvider.notifier);
    try {
      await (id == null ? controller.startNew() : controller.openConversation(id));
      if (!mounted) return;
      final next = ref.read(aiChatControllerProvider).value?.conversationId;
      if (previous == next) return;
      if (_input.text.isNotEmpty) _drafts[previous] = _input.text;
      _input.text = _drafts.remove(next) ?? '';
    } on ApiException catch (e) {
      if (mounted) ScaffoldMessenger.of(context).showAppSnackBar(SnackBar(content: Text(e.messageOf(context))));
    }
  }

  Future<void> _loadOlder() async {
    try {
      await ref.read(aiChatControllerProvider.notifier).loadOlder();
    } on ApiException catch (e) {
      if (mounted) ScaffoldMessenger.of(context).showAppSnackBar(SnackBar(content: Text(e.messageOf(context))));
    }
  }

  @override
  Widget build(BuildContext context) {
    final value = ref.watch(aiChatControllerProvider);
    final chat = value.isLoading || value.hasError ? null : value.value;
    return Scaffold(
      appBar: AppBar(
        title: Text(AiStrings.title.of(context), maxLines: 1, overflow: TextOverflow.ellipsis),
        actions: [
          IconButton(
            tooltip: AiStrings.history.of(context),
            icon: const Icon(Icons.history_rounded),
            onPressed: chat != null && !chat.busy ? _history : null,
          ),
          IconButton(
            tooltip: AiStrings.newChat.of(context),
            icon: const Icon(Icons.add_comment_outlined),
            onPressed: chat != null && !chat.busy && chat.messages.isNotEmpty ? () => _changeChat() : null,
          ),
        ],
      ),
      body: AsyncValueView(
        value: value,
        onRetry: () => ref.invalidate(aiChatControllerProvider),
        data: (c) => Column(
          children: [
            if (c.startingNew) const LinearProgressIndicator(),
            Expanded(
              child: c.messages.isEmpty && c.pending == null
                  ? _EmptyChat(onPick: _send)
                  : _MessageList(
                      key: ValueKey(c.conversationId),
                      chat: c,
                      onRetry: ref.read(aiChatControllerProvider.notifier).retry,
                      onDiscard: _discard,
                      onOlder: _loadOlder,
                    ),
            ),
            _InputBar(controller: _input, enabled: !c.busy, onSend: () => _send(_input.text)),
          ],
        ),
      ),
    );
  }
}

class _EmptyChat extends StatelessWidget {
  const _EmptyChat({required this.onPick});

  final ValueChanged<String> onPick;

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    return Center(
      child: SingleChildScrollView(
        padding: const EdgeInsets.all(AppSpacing.lg),
        child: Column(
          children: [
            Icon(Icons.auto_awesome_outlined, size: 56, color: Theme.of(context).colorScheme.primary),
            const SizedBox(height: AppSpacing.md),
            Text(AiStrings.emptyTitle.of(context), style: text.titleSmall, textAlign: TextAlign.center),
            const SizedBox(height: AppSpacing.xs),
            Text(AiStrings.emptyHint.of(context), style: text.bodySmall, textAlign: TextAlign.center),
            const SizedBox(height: AppSpacing.screen),
            Wrap(
              alignment: WrapAlignment.center,
              spacing: AppSpacing.sm,
              runSpacing: AppSpacing.sm,
              children: [for (final s in AiStrings.suggestions) ActionChip(label: Text(s.of(context)), onPressed: () => onPick(s.of(context)))],
            ),
          ],
        ),
      ),
    );
  }
}

class _MessageList extends StatefulWidget {
  const _MessageList({super.key, required this.chat, required this.onRetry, required this.onDiscard, required this.onOlder});

  final AiChat chat;
  final VoidCallback onRetry;
  final VoidCallback onDiscard;
  final VoidCallback onOlder;

  @override
  State<_MessageList> createState() => _MessageListState();
}

class _MessageListState extends State<_MessageList> {
  // Danh sách đảo chiều nên vị trí 0 luôn là cuối hội thoại, kể cả khi bàn phím mở.
  final _scroll = ScrollController(keepScrollOffset: false);
  bool _showJump = false;

  @override
  void initState() {
    super.initState();
    _scroll.addListener(_updateJump);
  }

  void _updateJump() {
    final show = _scroll.offset > 64;
    if (show != _showJump) setState(() => _showJump = show);
  }

  void _jump() {
    if (!_scroll.hasClients) return;
    if (MediaQuery.disableAnimationsOf(context)) {
      _scroll.jumpTo(0);
    } else {
      _scroll.animateTo(0, duration: const Duration(milliseconds: 240), curve: Curves.easeOutCubic);
    }
  }

  @override
  void didUpdateWidget(_MessageList oldWidget) {
    super.didUpdateWidget(oldWidget);
    final before = oldWidget.chat;
    final after = widget.chat;
    // Phản hồi rất nhanh có thể về trước khi khung hình chờ được vẽ.
    final sent = after.pending?.sending == true && before.pending?.sending != true;
    final immediate = before.pending?.sending != true &&
        after.messages.length > before.messages.length &&
        before.messages.lastOrNull?.id != after.messages.lastOrNull?.id;
    if (sent || immediate) {
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (mounted) _jump();
      });
    }
  }

  @override
  void dispose() {
    _scroll.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final chat = widget.chat;
    final pending = chat.pending;
    final items = <Widget>[
      if (chat.hasOlder)
        Center(
          child: chat.loadingOlder
              ? const SizedBox.square(dimension: 24, child: CircularProgressIndicator(strokeWidth: 2))
              : TextButton.icon(
                  onPressed: chat.busy ? null : widget.onOlder,
                  icon: const Icon(Icons.history_rounded, size: 18),
                  label: Text(AiStrings.older.of(context)),
                ),
        ),
      for (final m in chat.messages)
        KeyedSubtree(
          key: ValueKey(m.id),
          child: m.isUser ? UserBubble(text: m.content) : AssistantMessageView(message: m),
        ),
      if (pending != null) ...[
        UserBubble(text: pending.content),
        if (pending.sending)
          const ThinkingBubble()
        else
          _PendingError(pending: pending, onRetry: widget.onRetry, onDiscard: widget.onDiscard),
      ],
    ];
    return Stack(
      alignment: Alignment.bottomCenter,
      children: [
        ListView.separated(
          controller: _scroll,
          reverse: true,
          padding: const EdgeInsets.all(AppSpacing.screen),
          itemCount: items.length,
          separatorBuilder: (_, _) => const SizedBox(height: AppSpacing.md),
          itemBuilder: (_, i) => items[items.length - 1 - i],
        ),
        if (_showJump)
          Padding(
            padding: const EdgeInsets.only(bottom: AppSpacing.sm),
            child: Material(
              elevation: 3,
              color: Theme.of(context).colorScheme.surface,
              shape: CircleBorder(side: BorderSide(color: Theme.of(context).colorScheme.outlineVariant)),
              child: IconButton(
                tooltip: AiStrings.jumpToEnd.of(context),
                icon: const Icon(Icons.arrow_downward_rounded),
                color: Theme.of(context).colorScheme.primary,
                onPressed: _jump,
              ),
            ),
          ),
      ],
    );
  }
}

class _PendingError extends StatelessWidget {
  const _PendingError({required this.pending, required this.onRetry, required this.onDiscard});

  final AiPending pending;
  final VoidCallback onRetry;
  final VoidCallback onDiscard;

  static const _unsureCodes = [ApiException.timeout, ApiException.networkError, ApiException.parseError, 'UNKNOWN'];

  @override
  Widget build(BuildContext context) {
    final e = pending.error!;
    final message = switch (e.code) {
      'AI_BUSY' => AiStrings.busy.of(context),
      'TOO_MANY_REQUESTS' => AiStrings.rateLimited.of(context),
      _ when _unsureCodes.contains(e.code) || (e.statusCode ?? 0) >= 500 => AiStrings.unsure.of(context),
      _ => e.fieldError('content') ?? e.messageOf(context),
    };
    return Semantics(
      liveRegion: true,
      child: Container(
        padding: const EdgeInsets.all(AppSpacing.md),
        decoration: BoxDecoration(
          border: Border.all(color: Theme.of(context).colorScheme.error),
          borderRadius: BorderRadius.circular(AppRadius.field),
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(message, style: Theme.of(context).textTheme.bodySmall),
            const SizedBox(height: AppSpacing.sm),
            Wrap(
              spacing: AppSpacing.sm,
              runSpacing: AppSpacing.xs,
              children: [
                if (pending.canRetry)
                  OutlinedButton(
                    onPressed: onRetry,
                    child: Text(e.code == 'AI_BUSY' ? AiStrings.checkAgain.of(context) : AiStrings.resend.of(context)),
                  ),
                TextButton(onPressed: onDiscard, child: Text(AiStrings.discard.of(context))),
              ],
            ),
          ],
        ),
      ),
    );
  }
}

class _InputBar extends StatelessWidget {
  const _InputBar({required this.controller, required this.enabled, required this.onSend});

  final TextEditingController controller;
  final bool enabled;
  final VoidCallback onSend;

  @override
  Widget build(BuildContext context) => SafeArea(
        top: false,
        child: Padding(
          padding: const EdgeInsets.fromLTRB(AppSpacing.screen, AppSpacing.sm, AppSpacing.sm, AppSpacing.sm),
          child: Row(
            children: [
              Expanded(
                // Nhãn cố định cho trình đọc màn hình (hint biến mất khi đã gõ); bộ đếm mặc định hiện n/500.
                child: Semantics(
                  label: AiStrings.inputLabel.of(context),
                  child: TextField(
                    controller: controller,
                    minLines: 1,
                    maxLines: 4,
                    maxLength: 500, // khớp SendAiMessageRequest
                    textInputAction: TextInputAction.send,
                    onSubmitted: (_) => onSend(),
                    decoration: InputDecoration(hintText: AiStrings.inputHint.of(context)),
                  ),
                ),
              ),
              const SizedBox(width: AppSpacing.sm),
              ValueListenableBuilder(
                valueListenable: controller,
                builder: (_, v, _) => IconButton.filled(
                  tooltip: AiStrings.send.of(context),
                  icon: const Icon(Icons.send),
                  onPressed: enabled && v.text.trim().isNotEmpty ? onSend : null,
                ),
              ),
            ],
          ),
        ),
      );
}
