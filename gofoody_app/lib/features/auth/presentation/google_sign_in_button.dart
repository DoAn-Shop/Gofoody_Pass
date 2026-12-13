import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/api_exception.dart';
import '../../../core/session/session_coordinator.dart' show SignInIntent;
import '../../../core/theme/app_theme.dart';
import '../application/auth_controller.dart';
import '../auth_strings.dart';
import 'auth_form.dart';

/// "Tiếp tục với Google" cho màn đăng nhập/đăng ký.
/// Email đã có tài khoản chưa liên kết → server trả 409 GOOGLE_LINK_REQUIRED → hỏi mật khẩu một lần.
class GoogleSignInButton extends ConsumerStatefulWidget {
  const GoogleSignInButton({super.key, this.onSignedIn, this.newIntent});

  /// Gọi sau khi đăng nhập xong (màn login được push cần tự pop).
  final Future<void> Function()? onSignedIn;

  /// Thêm/đăng nhập lại tài khoản – ý định của màn gọi (hủy màn → phản hồi đến sau bị bỏ).
  final SignInIntent Function()? newIntent;

  @override
  ConsumerState<GoogleSignInButton> createState() => _GoogleSignInButtonState();
}

class _GoogleSignInButtonState extends ConsumerState<GoogleSignInButton> {
  bool _loading = false;

  Future<void> _signIn() async {
    if (_loading) return;
    FocusScope.of(context).unfocus();
    setState(() => _loading = true);
    final auth = ref.read(authControllerProvider.notifier);
    try {
      final idToken = await auth.googleIdToken();
      if (idToken == null || !mounted) return; // hủy chọn tài khoản: im lặng
      final intent = widget.newIntent?.call();
      try {
        await auth.loginWithGoogle(idToken, intent: intent);
      } on ApiException catch (e) {
        if (e.code != 'GOOGLE_LINK_REQUIRED' || !mounted) rethrow;
        setState(() => _loading = false); // dialog đang che màn: không quay vòng phía sau
        final password = await _askPassword(e.messageOf(context));
        if (password == null || !mounted) return;
        setState(() => _loading = true);
        await auth.loginWithGoogle(idToken, password: password, intent: intent);
      }
      await widget.onSignedIn?.call();
    } on ApiException catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context)
        ..hideCurrentSnackBar()
        ..showSnackBar(SnackBar(content: Text(e.messageOf(context))));
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<String?> _askPassword(String message) => showDialog<String>(
    context: context,
    builder: (_) => _LinkPasswordDialog(message: message),
  );

  @override
  // Nút tròn chỉ có logo "G"; tooltip "Tiếp tục với Google" cũng là nhãn cho trình đọc màn hình.
  Widget build(BuildContext context) => Center(
    child: IconButton.outlined(
      key: const Key('google-sign-in-button'),
      onPressed: _loading ? null : _signIn,
      tooltip: AuthStrings.googleContinue.of(context),
      style: IconButton.styleFrom(
        fixedSize: const Size.square(48), // 48 = vùng chạm tối thiểu, bằng chiều cao nút cũ (không đẩy bố cục)
        side: BorderSide(color: Theme.of(context).colorScheme.outline),
      ),
      icon: _loading
          ? const SizedBox.square(dimension: 22, child: CircularProgressIndicator(strokeWidth: 2))
          : const SizedBox.square(dimension: 24, child: CustomPaint(painter: _GoogleLogoPainter())),
    ),
  );
}

/// Chữ "G" bốn màu vẽ bằng Canvas (repo không có asset logo Google; không thêm package).
class _GoogleLogoPainter extends CustomPainter {
  const _GoogleLogoPainter();

  @override
  void paint(Canvas canvas, Size size) {
    final s = size.shortestSide;
    final stroke = s * 0.2;
    final c = size.center(Offset.zero);
    final rect = Rect.fromCircle(center: c, radius: (s - stroke) / 2);
    Paint arc(int argb) => Paint()
      ..color = Color(argb)
      ..style = PaintingStyle.stroke
      ..strokeWidth = stroke;
    const deg = 3.14159265 / 180;
    // Góc theo chiều kim đồng hồ từ hướng 3 giờ; chừa khe phía trên bên phải như logo.
    canvas.drawArc(rect, 0, 45 * deg, false, arc(0xFF4285F4)); // xanh dương
    canvas.drawArc(rect, 45 * deg, 90 * deg, false, arc(0xFF34A853)); // xanh lá
    canvas.drawArc(rect, 135 * deg, 90 * deg, false, arc(0xFFFBBC05)); // vàng
    canvas.drawArc(rect, 225 * deg, 95 * deg, false, arc(0xFFEA4335)); // đỏ
    canvas.drawRect(Rect.fromLTRB(c.dx, c.dy - stroke / 2, rect.right + stroke / 2, c.dy + stroke / 2), Paint()..color = const Color(0xFF4285F4));
  }

  @override
  bool shouldRepaint(_GoogleLogoPainter oldDelegate) => false;
}

/// Vạch "hoặc" giữa nút chính và nút Google.
class OrDivider extends StatelessWidget {
  const OrDivider({super.key});

  @override
  Widget build(BuildContext context) => Padding(
    padding: EdgeInsets.symmetric(vertical: AppSpacing.sm),
    child: Row(
      children: [
        Expanded(child: Divider()),
        Padding(padding: EdgeInsets.symmetric(horizontal: AppSpacing.sm), child: Text(AuthStrings.orDivider.of(context))),
        Expanded(child: Divider()),
      ],
    ),
  );
}

class _LinkPasswordDialog extends StatefulWidget {
  const _LinkPasswordDialog({required this.message});

  final String message;

  @override
  State<_LinkPasswordDialog> createState() => _LinkPasswordDialogState();
}

class _LinkPasswordDialogState extends State<_LinkPasswordDialog> {
  final _formKey = GlobalKey<FormState>();
  final _password = TextEditingController();

  @override
  void dispose() {
    _password.dispose();
    super.dispose();
  }

  void _submit() {
    if (_formKey.currentState!.validate()) Navigator.pop(context, _password.text);
  }

  @override
  Widget build(BuildContext context) => AlertDialog(
    title: Text(AuthStrings.googleLinkTitle.of(context)),
    content: Form(
      key: _formKey,
      child: SingleChildScrollView(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Text(widget.message),
            const SizedBox(height: 16),
            PasswordField(
              controller: _password,
              label: AuthStrings.password.of(context),
              validator: (v) => (v == null || v.isEmpty) ? AuthStrings.required.of(context) : null,
              textInputAction: TextInputAction.done,
              onSubmitted: (_) => _submit(),
            ),
          ],
        ),
      ),
    ),
    actions: [
      TextButton(onPressed: () => Navigator.pop(context), child: Text(AuthStrings.cancel.of(context))),
      FilledButton(onPressed: _submit, child: Text(AuthStrings.googleLink.of(context))),
    ],
  );
}
