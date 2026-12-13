/// Trung tâm Minigame. Backend quyết định mọi thứ (lượt, kết quả, voucher); app chỉ hiển thị.
class MinigameHub {
  const MinigameHub({
    required this.enabled,
    required this.eligible,
    required this.playDate,
    required this.serverTime,
    required this.resetsAt,
    required this.dailyWinCap,
    required this.games,
  });

  final bool enabled;
  final bool eligible;
  final String playDate;
  final DateTime serverTime;
  final DateTime resetsAt;
  final int dailyWinCap;
  final List<MinigameGameInfo> games;

  MinigameGameInfo? game(String slug) {
    for (final g in games) {
      if (g.slug == slug) return g;
    }
    return null;
  }

  factory MinigameHub.fromJson(Map<String, dynamic> j) => MinigameHub(
        enabled: j['enabled'] as bool,
        eligible: j['eligible'] as bool,
        playDate: j['play_date'] as String,
        serverTime: DateTime.parse(j['server_time'] as String),
        resetsAt: DateTime.parse(j['resets_at'] as String),
        dailyWinCap: j['daily_win_cap'] as int,
        games: [for (final g in j['games'] as List) MinigameGameInfo.fromJson(g as Map<String, dynamic>)],
      );
}

class MinigameGameInfo {
  const MinigameGameInfo({
    required this.slug,
    required this.name,
    required this.isEnabled,
    required this.playedToday,
    required this.today,
    required this.outOfRewards,
    this.slots = const [],
    this.activeAttemptId,
    this.questionCount = 0,
    this.timeLimitMinutes = 0,
    this.winThreshold = 0,
    this.rewardLabel,
  });

  static const luckySpin = 'lucky_spin';
  static const ingredientQuiz = 'ingredient_quiz';

  final String slug;
  final String name;
  final bool isEnabled;
  final bool playedToday;
  final MinigameAttemptSummary? today;
  final bool outOfRewards;
  final List<SpinSlot> slots; // chỉ vòng quay
  final int? activeAttemptId; // chỉ quiz
  final int questionCount;
  final int timeLimitMinutes;
  final int winThreshold;
  final String? rewardLabel;

  /// Có lượt quiz đang làm dở thì luôn cho vào tiếp, kể cả khi Admin vừa tắt trò (ngân sách đã giữ chỗ khi bắt đầu).
  bool get canPlay => !playedToday && (activeAttemptId != null || (isEnabled && !outOfRewards));

  factory MinigameGameInfo.fromJson(Map<String, dynamic> j) => MinigameGameInfo(
        slug: j['slug'] as String,
        name: j['name'] as String,
        isEnabled: j['is_enabled'] as bool,
        playedToday: j['played_today'] as bool,
        today: j['today'] == null ? null : MinigameAttemptSummary.fromJson(j['today'] as Map<String, dynamic>),
        outOfRewards: j['out_of_rewards'] as bool,
        slots: [for (final s in (j['slots'] as List?) ?? const []) SpinSlot.fromJson(s as Map<String, dynamic>)],
        activeAttemptId: j['active_attempt_id'] as int?,
        questionCount: j['question_count'] as int? ?? 0,
        timeLimitMinutes: j['time_limit_minutes'] as int? ?? 0,
        winThreshold: j['win_threshold'] as int? ?? 0,
        rewardLabel: j['reward_label'] as String?,
      );
}

class SpinSlot {
  const SpinSlot({
    required this.key,
    required this.label,
    required this.isReward,
    required this.probability,
    this.validDays,
    this.minOrderAmount,
  });

  final String key;
  final String label;
  final bool isReward;
  final double probability; // xác suất hiệu lực 0–1 do backend tính
  final int? validDays; // chỉ ô có thưởng
  final int? minOrderAmount;

  factory SpinSlot.fromJson(Map<String, dynamic> j) => SpinSlot(
        key: j['key'].toString(),
        label: j['label'] as String,
        isReward: j['is_reward'] as bool,
        probability: (j['probability'] as num).toDouble(),
        validDays: j['valid_days'] as int?,
        minOrderAmount: j['min_order_amount'] as int?,
      );
}

class MinigameAttemptSummary {
  const MinigameAttemptSummary({
    required this.id,
    required this.status,
    required this.won,
    this.prizeName,
    this.score,
    this.couponCode,
  });

  final int id;
  final String status; // in_progress | won | lost | expired
  final bool won;
  final String? prizeName;
  final int? score;
  final String? couponCode;

  factory MinigameAttemptSummary.fromJson(Map<String, dynamic> j) => MinigameAttemptSummary(
        id: j['id'] as int,
        status: j['status'] as String,
        won: j['won'] as bool,
        prizeName: j['prize_name'] as String?,
        score: j['score'] as int?,
        couponCode: j['coupon_code'] as String?,
      );
}

class RewardCoupon {
  const RewardCoupon({
    required this.code,
    required this.name,
    required this.type,
    required this.value,
    required this.maxDiscountAmount,
    required this.minOrderAmount,
    required this.endsAt,
    required this.status,
  });

  final String code;
  final String name;
  final String type;
  final int value;
  final int? maxDiscountAmount;
  final int minOrderAmount;
  final DateTime endsAt;
  final String status; // available | used | expired | disabled

  bool get usable => status == 'available';

  factory RewardCoupon.fromJson(Map<String, dynamic> j) => RewardCoupon(
        code: j['code'] as String,
        name: j['name'] as String,
        type: j['type'] as String,
        value: j['value'] as int,
        maxDiscountAmount: j['max_discount_amount'] as int?,
        minOrderAmount: j['min_order_amount'] as int,
        endsAt: DateTime.parse(j['ends_at'] as String),
        status: j['status'] as String,
      );
}

class SpinResult {
  const SpinResult({required this.alreadyPlayed, required this.slotKey, required this.result, this.coupon});

  final bool alreadyPlayed;
  final String slotKey;
  final MinigameAttemptSummary result;
  final RewardCoupon? coupon;

  factory SpinResult.fromJson(Map<String, dynamic> j) => SpinResult(
        alreadyPlayed: j['already_played'] as bool,
        slotKey: j['slot_key'].toString(),
        result: MinigameAttemptSummary.fromJson(j['result'] as Map<String, dynamic>),
        coupon: j['coupon'] == null ? null : RewardCoupon.fromJson(j['coupon'] as Map<String, dynamic>),
      );
}

class QuizQuestion {
  const QuizQuestion({required this.question, required this.options, this.correctIndex, this.selectedIndex});

  final String question;
  final List<String> options;
  final int? correctIndex; // chỉ có sau khi chốt
  final int? selectedIndex;

  factory QuizQuestion.fromJson(Map<String, dynamic> j) => QuizQuestion(
        question: j['question'] as String,
        options: [for (final o in j['options'] as List) o as String],
        correctIndex: j['correct_index'] as int?,
        selectedIndex: j['selected_index'] as int?,
      );
}

class QuizAttempt {
  const QuizAttempt({
    required this.id,
    required this.status,
    required this.playDate,
    required this.startedAt,
    required this.expiresAt,
    required this.serverTime,
    required this.questions,
    required this.score,
    required this.winThreshold,
    required this.passed,
    this.rewardLabel,
    this.coupon,
  });

  final int id;
  final String status;
  final String playDate;
  final DateTime startedAt;
  final DateTime? expiresAt;
  final DateTime serverTime;
  final List<QuizQuestion> questions;
  final int? score;
  final int winThreshold;
  final bool passed;
  final String? rewardLabel;
  final RewardCoupon? coupon;

  bool get inProgress => status == 'in_progress';

  factory QuizAttempt.fromJson(Map<String, dynamic> j) => QuizAttempt(
        id: j['id'] as int,
        status: j['status'] as String,
        playDate: j['play_date'] as String,
        startedAt: DateTime.parse(j['started_at'] as String),
        expiresAt: j['expires_at'] == null ? null : DateTime.parse(j['expires_at'] as String),
        serverTime: DateTime.parse(j['server_time'] as String),
        questions: [for (final q in j['questions'] as List) QuizQuestion.fromJson(q as Map<String, dynamic>)],
        score: j['score'] as int?,
        winThreshold: j['win_threshold'] as int,
        passed: j['passed'] as bool,
        rewardLabel: j['reward_label'] as String?,
        coupon: j['coupon'] == null ? null : RewardCoupon.fromJson(j['coupon'] as Map<String, dynamic>),
      );
}

class RewardItem {
  const RewardItem({required this.attemptId, required this.game, required this.gameName, required this.wonAt, required this.coupon});

  final int attemptId;
  final String game;
  final String gameName;
  final DateTime? wonAt;
  final RewardCoupon coupon;

  factory RewardItem.fromJson(Map<String, dynamic> j) => RewardItem(
        attemptId: j['attempt_id'] as int,
        game: j['game'] as String,
        gameName: j['game_name'] as String,
        wonAt: j['won_at'] == null ? null : DateTime.parse(j['won_at'] as String),
        coupon: RewardCoupon.fromJson(j['coupon'] as Map<String, dynamic>),
      );
}

class RewardPage {
  const RewardPage({required this.items, required this.page, required this.lastPage});

  final List<RewardItem> items;
  final int page;
  final int lastPage;
}
