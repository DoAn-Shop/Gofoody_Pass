import 'package:intl/intl.dart';

import '../../core/utils/money.dart';
import '../checkout/checkout_strings.dart';
import 'data/minigame_models.dart';
import '../../core/l10n/tr.dart';

abstract final class MinigameRoutes {
  static const hub = '/me/minigame';
  static const spin = '/me/minigame/lucky-spin';
  static const quiz = '/me/minigame/quiz';
  static const rewards = '/me/minigame/rewards';
}

/// Chuỗi tiếng Việt của Trung tâm Minigame.
abstract final class MinigameStrings {
  static const title = Tr('Trung tâm Minigame', 'Minigame Center');
  static const menuSubtitle = Tr('Mỗi ngày 1 lượt mỗi trò, nhận voucher', '1 turn per game each day, win vouchers');
  static const disabledTitle = Tr('Minigame đang tạm đóng', 'Minigames are temporarily closed');
  static const disabledMessage = Tr('Hãy quay lại sau nhé.', 'Please come back later.');
  static const ineligibleTitle = Tr('Chưa mở khóa Minigame', 'Minigames are locked');
  static const ineligibleMessage = Tr('Hoàn tất ít nhất 1 đơn hàng để nhận lượt chơi mỗi ngày.', 'Complete at least 1 order to get daily turns.');
  static const noGames = Tr('Chưa có trò chơi nào.', 'No games yet.');
  static const myRewards = Tr('Voucher đã trúng', 'Vouchers won');
  static const gameOff = Tr('Trò này đang tạm tắt', 'This game is temporarily off');
  static const outOfRewards = Tr('Tạm hết thưởng – lượt hôm nay vẫn được giữ', 'Rewards temporarily out – today\'s turn is kept');
  static const spinGuide = Tr('Bấm Quay để nhận ngẫu nhiên một phần thưởng voucher.', 'Tap Spin to get a random voucher reward.');
  static const oncePerDay = Tr('1 lượt/ngày', '1 turn/day');
  static const play = Tr('Chơi', 'Play');
  static const resume = Tr('Làm tiếp', 'Continue');
  static const viewResult = Tr('Xem kết quả', 'View result');

  static Tr dailyCap(int n) => Tr('Tối đa $n voucher mỗi ngày. Lượt mới lúc 0:00.', 'Up to $n ${n == 1 ? 'voucher' : 'vouchers'} per day. New turns at 0:00.');

  static Tr todayStatus(MinigameAttemptSummary s) => Tr(switch (s.status) {
        'won' => 'Hôm nay: trúng ${s.prizeName ?? ''}',
        'lost' => s.score != null ? 'Hôm nay: đúng ${s.score} câu, chưa trúng' : 'Hôm nay: chưa trúng',
        'expired' => 'Hôm nay: hết giờ',
        _ => 'Hôm nay: đang làm dở',
      }, switch (s.status) {
        'won' => 'Today: won ${s.prizeName ?? ''}',
        'lost' => s.score != null ? 'Today: ${s.score} correct, no prize' : 'Today: no prize',
        'expired' => 'Today: time ran out',
        _ => 'Today: in progress',
      });

  // Vòng quay
  static const spinTitle = Tr('Vòng quay may mắn', 'Lucky Spin');
  static const spinButton = Tr('Quay', 'Spin');
  static const spinning = Tr('Đang quay…', 'Spinning…');
  static const probabilityNote = Tr('Tỉ lệ do hệ thống tính theo phần thưởng còn lại; thưởng hết sẽ chuyển sang ô may mắn.', 'Odds are calculated by the system from the remaining rewards; when a reward runs out it becomes a good-luck slot.');
  static const noWin = Tr('Chúc bạn may mắn lần sau!', 'Better luck next time!');
  static const alreadySpun = Tr('Bạn đã quay hôm nay.', 'You have already spun today.');
  static const currentOdds = Tr('Tỉ lệ hiện tại (áp dụng cho lượt quay tiếp theo, không phải kết quả đã quay):', 'Current odds (apply to the next spin, not to the result already drawn):');
  // Làm tròn về phần mười theo số nguyên trước: 0.28 * 100 = 28.000000000000004 sẽ thành "28.0%".
  static String percent(double p) {
    final tenths = (p * 1000).round();
    return tenths % 10 == 0 ? '${tenths ~/ 10}%' : '${(tenths / 10).toStringAsFixed(1)}%';
  }
  static Tr youWon(String prize) => Tr('Bạn trúng $prize!', 'You won $prize!');
  static const rulesTitle = Tr('Thể lệ', 'Rules');
  static const ruleEligible = Tr('Dành cho khách đã hoàn tất ít nhất 1 đơn hàng.', 'For customers who have completed at least 1 order.');
  static Tr ruleDaily(int cap) => Tr('Mỗi ngày 1 lượt quay, lượt mới lúc 0:00. Tối đa $cap voucher/ngày cho tất cả trò chơi.', '1 spin per day, new turns at 0:00. Up to $cap vouchers per day across all games.');
  static const ruleServer = Tr('Kết quả do hệ thống quyết định ngay khi bạn bấm Quay; vòng quay chỉ minh họa kết quả đó.', 'The result is decided by the system as soon as you tap Spin; the wheel only illustrates that result.');
  static const ruleVoucher = Tr('Voucher chỉ dùng cho tài khoản của bạn, dùng 1 lần, nhập mã ở bước thanh toán.', 'Vouchers are for your account only, single use, entered at checkout.');
  static const ruleRewards = Tr('Phần thưởng và tỉ lệ hiện tại:', 'Rewards and current odds:');
  static Tr slotCondition(SpinSlot s) => Tr([if (s.validDays != null) 'HSD ${s.validDays} ngày', if (s.minOrderAmount != null) minOrder(s.minOrderAmount!).vi].join(' · '), [if (s.validDays != null) 'Valid ${s.validDays} days', if (s.minOrderAmount != null) minOrder(s.minOrderAmount!).en].join(' · '));

  // Quiz
  static const quizTitle = Tr('Thử tài đầu bếp', 'Chef Challenge');
  // `minigame_games.name` là nhãn hệ thống tiếng Việt (Admin không sửa) → hiện theo slug; slug lạ giữ tên server.
  static Tr gameName(String slug, String serverName) => switch (slug) {
        MinigameGameInfo.luckySpin => spinTitle,
        MinigameGameInfo.ingredientQuiz => quizTitle,
        _ => Tr(serverName),
      };
  static Tr quizRule(int count, int threshold, int minutes) => Tr('$count câu hỏi, đúng từ $threshold câu nhận voucher. Thời gian $minutes phút.', '$count questions, $threshold or more correct wins a voucher. Time limit: $minutes minutes.');
  static const submit = Tr('Nộp bài', 'Submit');
  static const confirmSubmitTitle = Tr('Nộp bài?', 'Submit answers?');
  static Tr confirmSubmitUnanswered(int n) => Tr('Còn $n câu chưa chọn. Câu bỏ trống tính là sai.', '$n ${n == 1 ? 'question is' : 'questions are'} unanswered. Blank answers count as wrong.');
  static const cancel = Tr('Hủy', 'Cancel');
  static const timeUp = Tr('Hết giờ – bài đã được nộp tự động.', 'Time is up – your answers were submitted automatically.');
  static Tr remaining(Duration d) {
    final ms = d.inMilliseconds;
    final s = ms <= 0 ? 0 : (ms + 999) ~/ 1000; // làm tròn lên: vừa bắt đầu hiện 15:00, chỉ về 00:00 khi hết hẳn
    final clock = '${(s ~/ 60).toString().padLeft(2, '0')}:${(s % 60).toString().padLeft(2, '0')}';
    return Tr('Còn $clock', '$clock left');
  }

  static Tr questionNo(int i, int total) => Tr('Câu $i/$total', 'Question $i/$total');
  static Tr score(int score, int total) => Tr('Bạn đúng $score/$total câu', 'You got $score/$total correct');
  static const passed = Tr('Chúc mừng! Bạn đã nhận voucher.', 'Congratulations! You have received a voucher.');
  static const failed = Tr('Chưa đủ điểm nhận thưởng. Hẹn bạn ngày mai!', 'Not enough points for a reward. See you tomorrow!');
  static const expired = Tr('Lượt này đã hết giờ.', 'This turn has expired.');
  static const correctAnswer = Tr('Đáp án đúng', 'Correct answer');
  static const yourAnswer = Tr('Bạn chọn', 'Your choice');
  static const draftRestored = Tr('Đã khôi phục các lựa chọn lưu trên máy này.', 'Your choices saved on this device have been restored.');

  // Voucher
  static const rewardsEmpty = Tr('Bạn chưa trúng voucher nào', 'You have not won any vouchers yet');
  static const rewardsEmptyMessage = Tr('Chơi Minigame mỗi ngày để nhận voucher.', 'Play minigames every day to win vouchers.');
  static const copy = Tr('Sao chép mã', 'Copy code');
  static Tr copied(String code) => Tr('Đã sao chép mã $code', 'Copied code $code');
  static const loadMore = Tr('Xem thêm', 'Load more');
  // Voucher Minigame ghi rõ "tiền món" để phân biệt với mã phí giao; loại phí giao dùng chung nhãn checkout.
  static Tr couponValue(RewardCoupon c) {
    final max = c.maxDiscountAmount;
    return switch (c.type) {
      'fixed' => Tr('Giảm ${formatVnd(c.value)} tiền món', '${formatVnd(c.value)} off items'),
      'percent' => Tr(
          'Giảm ${c.value}% tiền món${max == null ? '' : ', tối đa ${formatVnd(max)}'}',
          '${c.value}% off items${max == null ? '' : ', up to ${formatVnd(max)}'}',
        ),
      _ => CheckoutStrings.voucherDiscount(c.type, c.value, max),
    };
  }
  static Tr minOrder(int v) => Tr(v > 0 ? 'Đơn từ ${formatVnd(v)}' : 'Không yêu cầu đơn tối thiểu', v > 0 ? 'Orders from ${formatVnd(v)}' : 'No minimum order');
  static Tr endsAt(DateTime t) => Tr('HSD ${DateFormat('HH:mm dd/MM/yyyy').format(t.toLocal())}', 'Expires ${DateFormat('HH:mm dd/MM/yyyy').format(t.toLocal())}');
  static Tr couponStatus(String s) => Tr(switch (s) {
        'available' => 'Có thể dùng',
        'used' => 'Đã dùng',
        'expired' => 'Hết hạn',
        _ => 'Đã vô hiệu',
      }, switch (s) {
        'available' => 'Available',
        'used' => 'Used',
        'expired' => 'Expired',
        _ => 'Disabled',
      });
  static const useHint = Tr('Nhập mã ở bước thanh toán. Mã chỉ dùng được cho tài khoản của bạn.', 'Enter the code at checkout. It can only be used with your account.');
}
