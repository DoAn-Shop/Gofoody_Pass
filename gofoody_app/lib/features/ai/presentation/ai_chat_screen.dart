import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/widgets/app_snack_bar.dart';
import '../../../core/l10n/tr.dart';
import '../../../core/network/api_exception.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/state_views.dart';
import '../ai_strings.dart';
import '../application/ai_chat_controller.dart';
import 'ai_message_view.dart';

/// Tab "Hỏi bếp AI": hội thoại gần nhất, một câu hỏi chờ tại một thời điểm.
class AiChatScreen extends ConsumerStatefulWidget {
  const AiChatScreen({super.key});

  @override
  ConsumerState<AiChatScreen> createState() => _AiChatScreenState();
}

class _AiChatScreenState extends ConsumerState<AiChatScreen> {
  final _input = TextEditingController();

  @override
  void dispose() {
    _input.dispose();
    super.dispose();
  }

  void _send(String text) {
    if (text.trim().isEmpty || (ref.read(aiChatControllerProvider).value?.busy ?? true)) return;
    _input.clear();
    ref.read(aiChatControllerProvider.notifier).send(text);
  }

  void _discard() {
    final text = ref.read(aiChatControllerProvider.notifier).discard();
    if (text != null && _input.text.isEmpty) _input.text = text;
  }

  Future<void> _startNew() async {
    final messenger = ScaffoldMessenger.of(context);
    final lang = AppLanguage.of(context); // lấy trước await
    try {
      await ref.read(aiChatControllerProvider.notifier).startNew();
    } on ApiException catch (e) {
      messenger.showAppSnackBar(SnackBar(content: Text(e.messageIn(lang))));
    }
  }

  @override
  Widget build(BuildContext context) {
    final value = ref.watch(aiChatControllerProvider);
    final chat = value.value;
    return Scaffold(
      appBar: AppBar(
        title: Text(AiStrings.title.of(context)),
        actions: [
          IconButton(
            tooltip: AiStrings.newChat.of(context),
            icon: const Icon(Icons.add_comment_outlined),
            onPressed: chat != null && !chat.busy && chat.messages.isNotEmpty ? _startNew : null,
          ),
        ],
      ),
      body: AsyncValueView(
        value: value,
        onRetry: () => ref.invalidate(aiChatControllerProvider),
        data: (c) => Column(
          children: [
            Expanded(
              child: c.messages.isEmpty && c.pending == null
                  ? _EmptyChat(onPick: _send)
                  : _MessageList(chat: c, onRetry: ref.read(aiChatControllerProvider.notifier).retry, onDiscard: _discard),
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

class _MessageList extends StatelessWidget {
  const _MessageList({required this.chat, required this.onRetry, required this.onDiscard});

  final AiChat chat;
  final VoidCallback onRetry;
  final VoidCallback onDiscard;

  @override
  Widget build(BuildContext context) {
    final pending = chat.pending;
    final items = <Widget>[
      for (final m in chat.messages) m.isUser ? UserBubble(text: m.content) : AssistantMessageView(message: m),
      if (pending != null) ...[
        UserBubble(text: pending.content),
        if (pending.sending)
          const ThinkingBubble()
        else
          _PendingError(pending: pending, onRetry: onRetry, onDiscard: onDiscard),
      ],
    ];
    // reverse: tin mới nhất luôn ở đáy, không cần tự cuộn.
    return ListView.separated(
      reverse: true,
      padding: const EdgeInsets.all(AppSpacing.screen),
      itemCount: items.length,
      separatorBuilder: (_, _) => const SizedBox(height: AppSpacing.md),
      itemBuilder: (_, i) => items[items.length - 1 - i],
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
