/// Hạng thành viên từ `GET /me/membership`. Backend tính hết; app chỉ hiển thị.
class Membership {
  const Membership({
    required this.tier,
    required this.tierLabel,
    required this.spend,
    required this.nextTierLabel,
    required this.nextMinSpend,
    required this.remaining,
    required this.progressPercent,
    required this.tiers,
  });

  final String tier; // dong | bac | vang | kim_cuong
  final String tierLabel;
  final int spend;
  final String? nextTierLabel; // null khi đã ở hạng cao nhất
  final int? nextMinSpend;
  final int remaining;
  final int progressPercent; // 0–100
  final List<MembershipTier> tiers;

  bool get isTop => nextTierLabel == null;

  factory Membership.fromJson(Map<String, dynamic> j) => Membership(
        tier: j['tier'] as String,
        tierLabel: j['tier_label'] as String,
        spend: j['spend'] as int,
        nextTierLabel: j['next_tier_label'] as String?,
        nextMinSpend: j['next_min_spend'] as int?,
        remaining: j['remaining'] as int,
        progressPercent: j['progress_percent'] as int,
        tiers: [for (final t in j['tiers'] as List) MembershipTier.fromJson(t as Map<String, dynamic>)],
      );
}

class MembershipTier {
  const MembershipTier({required this.code, required this.label, required this.minSpend});

  final String code;
  final String label;
  final int minSpend;

  factory MembershipTier.fromJson(Map<String, dynamic> j) =>
      MembershipTier(code: j['code'] as String, label: j['label'] as String, minSpend: j['min_spend'] as int);
}
