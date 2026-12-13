import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:intl/intl.dart';

import '../../../core/widgets/app_snack_bar.dart';
import '../../../core/l10n/tr.dart';
import '../../../core/l10n/app_strings.dart';
import '../../../core/network/api_exception.dart';
import '../../../core/session/session_coordinator.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/state_views.dart';
import '../../ai/presentation/ai_message_view.dart' show UserBubble;
import '../application/support_chat_controller.dart';
import '../data/support_message.dart';
import '../support_chat_strings.dart';

final _time = DateFormat('HH:mm dd/MM');

/// Chat hỗ trợ của khách với cửa hàng, mở từ tab "Tôi".
class SupportChatScreen extends ConsumerStatefulWidget {
  const SupportChatScreen({super.key});

  @override
  ConsumerState<SupportChatScreen> createState() => _SupportChatScreenState();
}

class _SupportChatScreenState extends ConsumerState<SupportChatScreen> {
  final _input = TextEditingController();

  @override
  void dispose() {
    _input.dispose();
    super.dispose();
  }

  Future<void> _send() async {
    final lang = AppLanguage.of(context); // lấy trước await
    final text = _input.text;
    if (text.trim().isEmpty) return;
    final messenger = ScaffoldMessenger.of(context);
    void restore(String message) {
      messenger.showAppSnackBar(SnackBar(content: Text(message)));
      if (mounted && _input.text.isEmpty) _input.text = text;
    }

    _input.clear();
    try {
      await ref.read(supportChatControllerProvider.notifier).send(text);
    } on ApiException catch (e) {
      restore(e.messageIn(lang));
    } catch (e) {
      // Chỉ log loại lỗi: nội dung exception có thể chứa dữ liệu không nên ghi ra.
      debugPrint('SupportChat.send lỗi: ${e.runtimeType}');
      restore(SupportChatStrings.failed.ofLanguage(lang));
    }
  }

  /// Chữ đang nhập thành chú thích ảnh. Lỗi trước khi có ảnh chờ (sai định dạng, quá 5 MB) thì trả chữ về ô nhập.
  Future<void> _sendImage() async {
    final lang = AppLanguage.of(context); // lấy trước await
    final messenger = ScaffoldMessenger.of(context);
    final controller = ref.read(supportChatControllerProvider.notifier);
    // Phiên lúc bấm chọn ảnh; đổi phiên trong lúc ở thư viện ảnh → controller bỏ ảnh này.
    final origin = ref.read(sessionCoordinatorProvider).captureTicket();
    final file = await ref.read(chatImagePickerProvider)();
    if (file == null || !mounted) return;
    final caption = _input.text;
    _input.clear();
    try {
      await controller.sendImage(file, caption: caption, origin: origin);
    } catch (e) {
      if (e is! ApiException) debugPrint('SupportChat.sendImage lỗi: ${e.runtimeType}');
      messenger.showAppSnackBar(SnackBar(content: Text(e is ApiException ? e.messageIn(lang) : SupportChatStrings.failed.ofLanguage(lang))));
      final kept = ref.read(supportChatControllerProvider).value?.pendingImage != null;
      if (mounted && !kept && _input.text.isEmpty) _input.text = caption;
    }
  }

  Future<void> _retryImage() async {
    final lang = AppLanguage.of(context); // lấy trước await
    final messenger = ScaffoldMessenger.of(context);
    try {
      await ref.read(supportChatControllerProvider.notifier).retryImage();
    } catch (e) {
      messenger.showAppSnackBar(SnackBar(content: Text(e is ApiException ? e.messageIn(lang) : SupportChatStrings.failed.ofLanguage(lang))));
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
        appBar: AppBar(title: Text(SupportChatStrings.title.of(context))),
        body: AsyncValueView(
          value: ref.watch(supportChatControllerProvider),
          onRetry: () => ref.invalidate(supportChatControllerProvider),
          data: (chat) => Column(
            children: [
              if (chat.streamFailed)
                _StreamBanner(onRetry: ref.read(supportChatControllerProvider.notifier).reconnect),
              Expanded(
                child: chat.messages.isEmpty && chat.pendingImage == null
                    // Bàn phím có thể làm vùng này thấp hơn EmptyView → cuộn thay vì tràn.
                    ? Center(
                        child: SingleChildScrollView(
                          child: EmptyView(
                            title: SupportChatStrings.emptyTitle.of(context),
                            message: SupportChatStrings.emptyHint.of(context),
                            icon: Icons.support_agent_outlined,
                          ),
                        ),
                      )
                    // reverse: tin mới nhất luôn ở đáy, không cần tự cuộn.
                    : Builder(builder: (context) {
                        final pending = chat.pendingImage;
                        final offset = pending == null ? 0 : 1; // ảnh đang gửi nằm ở đáy (vị trí 0 khi reverse)
                        return ListView.separated(
                          reverse: true,
                          padding: const EdgeInsets.all(AppSpacing.screen),
                          itemCount: offset + chat.messages.length + (chat.hasOlder || chat.loadingOlder ? 1 : 0),
                          separatorBuilder: (_, _) => const SizedBox(height: AppSpacing.md),
                          itemBuilder: (_, i) {
                            if (pending != null && i == 0) {
                              return _PendingImageView(
                                image: pending,
                                onRetry: _retryImage,
                                onCancel: ref.read(supportChatControllerProvider.notifier).cancelImage,
                              );
                            }
                            final index = i - offset;
                            return index < chat.messages.length
                                ? _MessageView(message: chat.messages[index])
                                : _OlderRow(
                                    loading: chat.loadingOlder,
                                    failed: chat.olderFailed,
                                    onLoad: ref.read(supportChatControllerProvider.notifier).loadOlder,
                                  );
                          },
                        );
                      }),
              ),
              _InputBar(
                controller: _input,
                enabled: !chat.sending,
                canAttach: !chat.sending && chat.pendingImage == null,
                onSend: _send,
                onAttach: _sendImage,
              ),
            ],
          ),
        ),
      );
}

class _StreamBanner extends StatelessWidget {
  const _StreamBanner({required this.onRetry});

  final VoidCallback onRetry;

  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.fromLTRB(AppSpacing.screen, AppSpacing.xs, AppSpacing.sm, 0),
        child: Row(
          children: [
            Icon(Icons.cloud_off_outlined, color: Theme.of(context).colorScheme.error),
            const SizedBox(width: AppSpacing.sm),
            Expanded(child: Semantics(liveRegion: true, child: Text(SupportChatStrings.streamFailed.of(context)))),
            TextButton(onPressed: onRetry, child: Text(AppStrings.retry.of(context))),
          ],
        ),
      );
}

class _OlderRow extends StatelessWidget {
  const _OlderRow({required this.loading, required this.failed, required this.onLoad});

  final bool loading;
  final bool failed;
  final VoidCallback onLoad;

  @override
  Widget build(BuildContext context) {
    if (loading) {
      // Cao bằng nút (48) để đang ở đầu danh sách cũng không bị đẩy vị trí cuộn.
      return SizedBox(
        height: kMinInteractiveDimension,
        child: Center(
          child: SizedBox.square(
            dimension: 24,
            child: CircularProgressIndicator(strokeWidth: 2, semanticsLabel: SupportChatStrings.loadingOlder.of(context)),
          ),
        ),
      );
    }
    return Column(
      children: [
        if (failed) Semantics(liveRegion: true, child: Text(SupportChatStrings.olderFailed.of(context))),
        TextButton(
          onPressed: onLoad,
          child: Text(failed ? AppStrings.retry.of(context) : SupportChatStrings.loadOlder.of(context)),
        ),
      ],
    );
  }
}

class _MessageView extends StatelessWidget {
  const _MessageView({required this.message});

  final SupportMessage message;

  @override
  Widget build(BuildContext context) {
    final createdAt = message.createdAt;
    final caption = message.pending || createdAt == null
        ? SupportChatStrings.sending.of(context)
        : message.isMine && message.readAt != null
            ? '${_time.format(createdAt)} · ${SupportChatStrings.seen.of(context)}'
            : _time.format(createdAt);
    final imageUrl = message.imageUrl;
    // Tin ảnh không chú thích chỉ hiện ảnh; chữ "[Hình ảnh]" chỉ để làm bản xem trước của phòng.
    final showText = imageUrl == null || message.text != SupportChatStrings.imageText;
    return Column(
      crossAxisAlignment: message.isMine ? CrossAxisAlignment.end : CrossAxisAlignment.start,
      children: [
        if (imageUrl != null) ...[
          _ChatImage(url: imageUrl, mine: message.isMine),
          if (showText) const SizedBox(height: AppSpacing.xs),
        ],
        if (showText)
          if (message.isMine) UserBubble(text: message.text) else _StoreBubble(text: message.text),
        const SizedBox(height: AppSpacing.xs),
        Text(caption, style: Theme.of(context).textTheme.labelSmall),
      ],
    );
  }
}

class _StoreBubble extends StatelessWidget {
  const _StoreBubble({required this.text});

  final String text;

  @override
  Widget build(BuildContext context) => Semantics(
        label: '${SupportChatStrings.store.of(context)}: $text',
        excludeSemantics: true,
        child: Container(
          constraints: BoxConstraints(maxWidth: MediaQuery.sizeOf(context).width * 0.8),
          padding: const EdgeInsets.symmetric(horizontal: AppSpacing.md, vertical: AppSpacing.sm),
          decoration: BoxDecoration(
            color: Theme.of(context).colorScheme.surfaceContainerLow,
            borderRadius: BorderRadius.circular(AppRadius.card),
          ),
          child: Text(text),
        ),
      );
}

/// Ảnh trong tin: giữ tỉ lệ trong khung tối đa, chạm để xem lớn. Image.network chỉ cache trong bộ nhớ (không lưu đĩa).
class _ChatImage extends StatefulWidget {
  const _ChatImage({required this.url, required this.mine});

  final String url;
  final bool mine;

  @override
  State<_ChatImage> createState() => _ChatImageState();
}

class _ChatImageState extends State<_ChatImage> {
  // Tải lỗi thì chạm = tải lại (key mới; Flutter đã bỏ ảnh lỗi khỏi cache), không mở trình xem lớn cũng lỗi.
  bool _failed = false;
  int _attempt = 0;

  void _markFailed() => WidgetsBinding.instance.addPostFrameCallback((_) {
        if (mounted && !_failed) setState(() => _failed = true);
      });

  @override
  Widget build(BuildContext context) {
    final url = widget.url;
    final width = MediaQuery.sizeOf(context).width * 0.65;
    void open() => Navigator.of(context).push(MaterialPageRoute<void>(
          fullscreenDialog: true,
          builder: (_) => _FullImage(url: url),
        ));
    void reload() => setState(() {
          _failed = false;
          _attempt++;
        });
    final label = _failed ? SupportChatStrings.imageReload.of(context) : SupportChatStrings.imageOpen.of(context);
    return Semantics(
      container: true,
      button: true,
      label: widget.mine ? label : '${SupportChatStrings.store.of(context)}: $label',
      onTap: _failed ? reload : open, // excludeSemantics bỏ thao tác của InkWell nên gắn lại ở đây
      excludeSemantics: true,
      child: InkWell(
        borderRadius: BorderRadius.circular(AppRadius.card),
        onTap: _failed ? reload : open,
        child: ClipRRect(
          borderRadius: BorderRadius.circular(AppRadius.card),
          child: ConstrainedBox(
            constraints: BoxConstraints(maxWidth: width, maxHeight: 320, minWidth: 64, minHeight: 64),
            child: Image.network(
              url,
              key: ValueKey(_attempt),
              fit: BoxFit.contain,
              loadingBuilder: (_, child, progress) => progress == null
                  ? child
                  : SizedBox.square(
                      dimension: 160,
                      child: Center(
                        child: CircularProgressIndicator(
                          strokeWidth: 2,
                          value: progress.expectedTotalBytes == null
                              ? null
                              : progress.cumulativeBytesLoaded / progress.expectedTotalBytes!,
                        ),
                      ),
                    ),
              errorBuilder: (context, _, _) {
                _markFailed();
                return Container(
                  width: 160,
                  height: 120,
                  color: Theme.of(context).colorScheme.surfaceContainerLow,
                  alignment: Alignment.center,
                  padding: const EdgeInsets.all(AppSpacing.sm),
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Icon(Icons.refresh),
                      Text(SupportChatStrings.imageReload.of(context), textAlign: TextAlign.center),
                    ],
                  ),
                );
              },
            ),
          ),
        ),
      ),
    );
  }
}

class _FullImage extends StatelessWidget {
  const _FullImage({required this.url});

  final String url;

  @override
  Widget build(BuildContext context) => Scaffold(
        backgroundColor: Colors.black,
        appBar: AppBar(
          backgroundColor: Colors.black,
          foregroundColor: Colors.white,
          leading: const CloseButton(),
          title: Text(SupportChatStrings.title.of(context)),
        ),
        body: InteractiveViewer(
          maxScale: 5,
          child: Center(
            child: Image.network(
              url,
              fit: BoxFit.contain,
              loadingBuilder: (_, child, progress) =>
                  progress == null ? child : const CircularProgressIndicator(color: Colors.white),
              errorBuilder: (_, _, _) => Text(
                SupportChatStrings.imageLoadFailed.of(context),
                style: TextStyle(color: Colors.white),
              ),
            ),
          ),
        ),
      );
}

/// Ảnh khách đang gửi: đang tải lên/ghi tin, hoặc lỗi kèm Thử lại / Bỏ ảnh.
class _PendingImageView extends StatelessWidget {
  const _PendingImageView({required this.image, required this.onRetry, required this.onCancel});

  final PendingImage image;
  final VoidCallback onRetry;
  final VoidCallback onCancel;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    return Align(
      alignment: Alignment.centerRight,
      child: Container(
        constraints: BoxConstraints(maxWidth: MediaQuery.sizeOf(context).width * 0.8),
        padding: const EdgeInsets.all(AppSpacing.md),
        decoration: BoxDecoration(
          color: scheme.surfaceContainerLow,
          borderRadius: BorderRadius.circular(AppRadius.card),
        ),
        child: image.failed
            ? Column(
                crossAxisAlignment: CrossAxisAlignment.end,
                children: [
                  Row(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Icon(Icons.error_outline, color: scheme.error),
                      const SizedBox(width: AppSpacing.sm),
                      Flexible(
                        child: Semantics(liveRegion: true, child: Text(SupportChatStrings.imageFailed.of(context))),
                      ),
                    ],
                  ),
                  Wrap(
                    children: [
                      TextButton(onPressed: onCancel, child: Text(SupportChatStrings.imageCancel.of(context))),
                      TextButton(onPressed: onRetry, child: Text(AppStrings.retry.of(context))),
                    ],
                  ),
                ],
              )
            : Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  const SizedBox.square(dimension: 20, child: CircularProgressIndicator(strokeWidth: 2)),
                  const SizedBox(width: AppSpacing.sm),
                  Flexible(child: Semantics(liveRegion: true, child: Text(SupportChatStrings.imageUploading.of(context)))),
                ],
              ),
      ),
    );
  }
}

class _InputBar extends StatelessWidget {
  const _InputBar({
    required this.controller,
    required this.enabled,
    required this.canAttach,
    required this.onSend,
    required this.onAttach,
  });

  final TextEditingController controller;
  final bool enabled;
  final bool canAttach;
  final VoidCallback onSend;
  final VoidCallback onAttach;

  @override
  Widget build(BuildContext context) => SafeArea(
        top: false,
        child: Padding(
          padding: const EdgeInsets.fromLTRB(AppSpacing.sm, AppSpacing.sm, AppSpacing.sm, AppSpacing.sm),
          child: Row(
            children: [
              IconButton(
                tooltip: SupportChatStrings.attach.of(context),
                icon: const Icon(Icons.image_outlined),
                onPressed: canAttach ? onAttach : null,
              ),
              Expanded(
                child: Semantics(
                  label: SupportChatStrings.inputLabel.of(context),
                  child: TextField(
                    controller: controller,
                    minLines: 1,
                    maxLines: 4,
                    maxLength: 1000, // khớp Rules; controller kiểm lại theo UTF-16
                    textInputAction: TextInputAction.send,
                    onSubmitted: (_) {
                      if (enabled) onSend();
                    },
                    decoration: InputDecoration(hintText: SupportChatStrings.inputHint.of(context)),
                  ),
                ),
              ),
              const SizedBox(width: AppSpacing.sm),
              ValueListenableBuilder(
                valueListenable: controller,
                builder: (_, v, _) => IconButton.filled(
                  tooltip: SupportChatStrings.send.of(context),
                  icon: const Icon(Icons.send),
                  onPressed: enabled && v.text.trim().isNotEmpty ? onSend : null,
                ),
              ),
            ],
          ),
        ),
      );
}
