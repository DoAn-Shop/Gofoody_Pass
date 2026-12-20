import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:intl/intl.dart';

import '../../../core/session/session_coordinator.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/state_views.dart';
import '../ai_strings.dart';
import '../application/ai_chat_controller.dart';

class AiHistorySheet extends ConsumerWidget {
  const AiHistorySheet({super.key, required this.currentId, required this.generation});

  final int? currentId;
  final int generation;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    if (ref.watch(sessionContextProvider.select((s) => s.generation)) != generation) {
      final route = ModalRoute.of(context);
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (context.mounted && route?.isCurrent == true) Navigator.pop(context);
      });
      return const SizedBox.shrink();
    }
    final theme = Theme.of(context);
    final colors = theme.colorScheme;
    final date = DateFormat('dd/MM/yyyy  •  HH:mm');
    return SafeArea(
      top: false,
      child: SizedBox(
        height: MediaQuery.sizeOf(context).height * .68,
        child: Column(
          children: [
            Padding(
              padding: const EdgeInsets.only(left: AppSpacing.screen, right: AppSpacing.xs),
              child: Row(
                children: [
                  Expanded(
                    child: Text(AiStrings.history.of(context), style: theme.textTheme.titleMedium),
                  ),
                  CloseButton(onPressed: () => Navigator.pop(context)),
                ],
              ),
            ),
            const Divider(height: 1),
            Expanded(
              child: AsyncValueView(
                value: ref.watch(aiHistoryProvider),
                onRetry: () => ref.invalidate(aiHistoryProvider),
                data: (chats) => chats.isEmpty
                    ? SingleChildScrollView(
                        child: EmptyView(
                          title: AiStrings.historyEmpty.of(context),
                          message: AiStrings.historyHint.of(context),
                          icon: Icons.history_rounded,
                        ),
                      )
                    : ListView.builder(
                        padding: const EdgeInsets.symmetric(vertical: AppSpacing.sm),
                        itemCount: chats.length,
                        itemBuilder: (_, index) {
                          final chat = chats[index];
                          final active = chat.id == currentId;
                          final time = chat.lastMessageAt;
                          final title = chat.title;
                          final detail = [
                            if (active) AiStrings.current.of(context),
                            if (time != null) date.format(time),
                          ].join('  ·  ');
                          return ListTile(
                            selected: active,
                            selectedTileColor: colors.primary.withValues(alpha: .08),
                            leading: Icon(active ? Icons.chat_bubble : Icons.chat_bubble_outline, size: 21),
                            title: Text(
                              title == null || title.isEmpty ? AiStrings.untitled.of(context) : title,
                              maxLines: 2,
                              overflow: TextOverflow.ellipsis,
                            ),
                            subtitle: detail.isEmpty ? null : Text(detail, style: theme.textTheme.bodySmall),
                            trailing: Icon(active ? Icons.check_rounded : Icons.chevron_right),
                            onTap: () => Navigator.pop(context, chat.id),
                          );
                        },
                      ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}
