import '../../core/l10n/tr.dart';

/// Nội dung ba trang giới thiệu (vi/en).
abstract final class OnboardingStrings {
  static const page1Title = Tr('Món ngon mỗi ngày', 'Discover delicious food');
  static const page1Body = Tr(
    'Khám phá thực đơn đa dạng và dễ dàng tìm những món ăn yêu thích của bạn.',
    'Explore a diverse menu and find your favorite dishes with ease.',
  );
  static const page2Title = Tr('Ưu đãi hấp dẫn', 'Enjoy great rewards');
  static const page2Body = Tr(
    'Tận hưởng mã giảm giá, ưu đãi giao hàng và khám phá các phần thưởng thú vị.',
    'Discover discount vouchers, delivery offers and exciting rewards.',
  );
  static const page3Title = Tr('Đặt món dễ dàng', 'Order with ease');
  static const page3Body = Tr(
    'Đặt món yêu thích, theo dõi đơn hàng và nhận món tại địa chỉ của bạn.',
    'Order your favorite meals, track your orders and have them delivered to your address.',
  );

  static const skip = Tr('Bỏ qua', 'Skip');
  static const next = Tr('Tiếp tục', 'Continue');
  static const start = Tr('Bắt đầu', 'Get started');
  static const back = Tr('Quay lại', 'Back');
  static Tr pageOf(int page, int total) => Tr('Trang $page trên $total', 'Page $page of $total');
}
