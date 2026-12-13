import 'dart:math' as math;

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../application/onboarding_controller.dart';
import '../onboarding_strings.dart';
import 'onboarding_art.dart';

/// Ba trang giới thiệu cho khách mở app lần đầu. Bỏ qua/Bắt đầu chỉ đổi cờ; router tự thay
/// màn này bằng Login (không push, Back từ Login không quay lại đây).
class OnboardingScreen extends ConsumerStatefulWidget {
  const OnboardingScreen({super.key});

  static const pageCount = 3;

  @override
  ConsumerState<OnboardingScreen> createState() => _OnboardingScreenState();
}

class _OnboardingScreenState extends ConsumerState<OnboardingScreen> {
  static const _pages = [
    (OnboardingStrings.page1Title, OnboardingStrings.page1Body),
    (OnboardingStrings.page2Title, OnboardingStrings.page2Body),
    (OnboardingStrings.page3Title, OnboardingStrings.page3Body),
  ];
  // Nút chữ nhật bo nhẹ 4px chỉ trong màn này (không đổi theme chung).
  static const _shape = RoundedRectangleBorder(borderRadius: BorderRadius.all(Radius.circular(4)));

  final _controller = PageController();
  int _page = 0;
  bool _finishing = false;

  bool get _isLast => _page == OnboardingScreen.pageCount - 1;

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  void _goTo(int page) {
    if (!_controller.hasClients) return;
    if (MediaQuery.disableAnimationsOf(context)) {
      _controller.jumpToPage(page);
    } else {
      _controller.animateToPage(page, duration: const Duration(milliseconds: 280), curve: Curves.easeOutCubic);
    }
  }

  void _finish() {
    if (_finishing) return; // bấm nhanh nhiều lần chỉ hoàn thành một lần
    _finishing = true;
    ref.read(onboardingControllerProvider.notifier).complete();
  }

  void _next() => _isLast ? _finish() : _goTo(_page + 1);

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    return Scaffold(
      body: SafeArea(
        child: Column(
          children: [
            SizedBox(
              height: 56,
              child: Align(
                alignment: Alignment.centerRight,
                child: Padding(
                  padding: const EdgeInsets.symmetric(horizontal: 8),
                  child: Visibility(
                    visible: !_isLast,
                    maintainSize: true,
                    maintainAnimation: true,
                    maintainState: true,
                    child: TextButton(
                      style: TextButton.styleFrom(shape: _shape, minimumSize: const Size(64, 48)),
                      onPressed: _finish,
                      child: Text(OnboardingStrings.skip.of(context)),
                    ),
                  ),
                ),
              ),
            ),
            Expanded(
              child: PageView.builder(
                controller: _controller,
                itemCount: OnboardingScreen.pageCount,
                onPageChanged: (i) => setState(() => _page = i),
                itemBuilder: (context, i) => _OnboardingPage(
                  index: i,
                  title: _pages[i].$1.of(context),
                  body: _pages[i].$2.of(context),
                ),
              ),
            ),
            const SizedBox(height: 16),
            _PageIndicator(page: _page, count: OnboardingScreen.pageCount, color: scheme.primary, idle: scheme.outlineVariant),
            Padding(
              padding: const EdgeInsets.fromLTRB(24, 24, 24, 24),
              child: Row(
                children: [
                  if (_page > 0) ...[
                    OutlinedButton(
                      style: OutlinedButton.styleFrom(shape: _shape, minimumSize: const Size(0, 52)),
                      onPressed: () => _goTo(_page - 1),
                      child: Text(OnboardingStrings.back.of(context)),
                    ),
                    const SizedBox(width: 12),
                  ],
                  Expanded(
                    child: FilledButton(
                      style: FilledButton.styleFrom(shape: _shape, minimumSize: const Size(0, 52)),
                      onPressed: _next,
                      child: Text((_isLast ? OnboardingStrings.start : OnboardingStrings.next).of(context)),
                    ),
                  ),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _OnboardingPage extends StatelessWidget {
  const _OnboardingPage({required this.index, required this.title, required this.body});

  final int index;
  final String title;
  final String body;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return LayoutBuilder(
      builder: (context, box) {
        // Hình co theo chỗ trống (màn 320px, chữ phóng to) thay vì ép chiều cao cố định.
        final art = math.min(280.0, math.min(box.maxWidth - 48, box.maxHeight * 0.52)).clamp(120.0, 280.0);
        return SingleChildScrollView(
          padding: const EdgeInsets.symmetric(horizontal: 24),
          child: ConstrainedBox(
            constraints: BoxConstraints(minHeight: box.maxHeight),
            child: Column(
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                OnboardingArt(page: index, size: art),
                const SizedBox(height: 32),
                Semantics(
                  header: true,
                  child: Text(
                    title,
                    textAlign: TextAlign.center,
                    style: theme.textTheme.headlineSmall?.copyWith(fontWeight: FontWeight.w700),
                  ),
                ),
                const SizedBox(height: 12),
                ConstrainedBox(
                  constraints: const BoxConstraints(maxWidth: 360),
                  child: Text(
                    body,
                    textAlign: TextAlign.center,
                    style: theme.textTheme.bodyLarge?.copyWith(color: theme.colorScheme.onSurfaceVariant, height: 1.45),
                  ),
                ),
              ],
            ),
          ),
        );
      },
    );
  }
}

/// Vạch chỉ trang: trang hiện tại dài hơn; đọc màn hình đọc "Trang x trên 3".
class _PageIndicator extends StatelessWidget {
  const _PageIndicator({required this.page, required this.count, required this.color, required this.idle});

  final int page;
  final int count;
  final Color color;
  final Color idle;

  @override
  Widget build(BuildContext context) {
    final duration = MediaQuery.disableAnimationsOf(context) ? Duration.zero : const Duration(milliseconds: 200);
    return Semantics(
      label: OnboardingStrings.pageOf(page + 1, count).of(context),
      child: ExcludeSemantics(
        child: Row(
          mainAxisAlignment: MainAxisAlignment.center,
          children: [
            for (var i = 0; i < count; i++)
              AnimatedContainer(
                key: ValueKey('onboarding-dot-$i'),
                duration: duration,
                margin: const EdgeInsets.symmetric(horizontal: 3),
                width: i == page ? 20 : 8,
                height: 4,
                decoration: BoxDecoration(
                  color: i == page ? color : idle,
                  borderRadius: BorderRadius.circular(2),
                ),
              ),
          ],
        ),
      ),
    );
  }
}
