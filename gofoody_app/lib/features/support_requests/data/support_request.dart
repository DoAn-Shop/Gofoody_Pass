import '../../../core/network/api_response.dart';

/// Một dòng lịch sử xử lý; [refundAmount] chỉ có ở dòng nhân viên xác nhận đã hoàn.
class SupportRequestHistoryEntry {
  const SupportRequestHistoryEntry({required this.label, required this.at, this.note, this.refundAmount});

  final String label;
  final DateTime at;
  final String? note;
  final int? refundAmount;

  factory SupportRequestHistoryEntry.fromJson(Map<String, dynamic> j) => SupportRequestHistoryEntry(
        label: j['label'] as String,
        at: DateTime.parse(j['at'] as String),
        note: j['note'] as String?,
        refundAmount: j['refund_amount'] as int?,
      );
}

/// `SupportRequestResource` của backend; danh sách không có `history`.
class SupportRequest {
  const SupportRequest({
    required this.id,
    required this.orderId,
    required this.orderCode,
    required this.type,
    required this.typeLabel,
    required this.content,
    required this.status,
    required this.statusLabel,
    required this.resolutionNote,
    required this.refundAmount,
    required this.refundMethodLabel,
    required this.history,
    required this.createdAt,
  });

  final int id;
  final int? orderId;
  final String? orderCode;
  final String type;
  final String typeLabel;
  final String content;
  final String status;
  final String statusLabel;
  final String? resolutionNote;

  /// Có giá trị chỉ khi nhân viên đã xác nhận chuyển tiền thủ công; `status` resolved không có nghĩa đã hoàn.
  final int? refundAmount;
  final String? refundMethodLabel;
  final List<SupportRequestHistoryEntry> history;
  final DateTime createdAt;

  factory SupportRequest.fromJson(Map<String, dynamic> j) {
    final refund = j['refund'] as Map<String, dynamic>?;
    return SupportRequest(
      id: j['id'] as int,
      orderId: j['order_id'] as int?,
      orderCode: j['order_code'] as String?,
      type: j['type'] as String,
      typeLabel: j['type_label'] as String,
      content: j['content'] as String,
      status: j['status'] as String,
      statusLabel: j['status_label'] as String,
      resolutionNote: j['resolution_note'] as String?,
      refundAmount: refund?['amount'] as int?,
      refundMethodLabel: refund?['method_label'] as String?,
      history: [
        for (final e in (j['history'] as List?) ?? const []) SupportRequestHistoryEntry.fromJson(e as Map<String, dynamic>)
      ],
      createdAt: DateTime.parse(j['created_at'] as String),
    );
  }
}

/// Một trang yêu cầu kèm `meta {current_page, last_page}`.
class SupportRequestPage {
  const SupportRequestPage({required this.items, required this.page, required this.lastPage});

  final List<SupportRequest> items;
  final int page;
  final int lastPage;

  factory SupportRequestPage.fromResponse(ApiResponse res) {
    final meta = res.meta ?? const {};
    return SupportRequestPage(
      items: [for (final e in res.dataList) SupportRequest.fromJson(e)],
      page: meta['current_page'] as int? ?? 1,
      lastPage: meta['last_page'] as int? ?? 1,
    );
  }
}
