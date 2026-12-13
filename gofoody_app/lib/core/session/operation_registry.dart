part of 'session_coordinator.dart';

/// Pha của một thao tác quan trọng. Bốn pha đầu = chưa kết thúc (chặn đổi/thêm tài khoản).
enum OperationPhase {
  /// Đã đăng ký, request chưa rời interceptor (bị chặn ở đây = chắc chắn chưa gửi).
  preparing,

  /// Interceptor đã cho request đi (có credential): server có thể đã xử lý dù app nhận lỗi/hủy/quá hạn.
  dispatched,

  /// Đã gửi nhưng không có kết quả chắc chắn (mạng, quá hạn, 5xx, body hỏng…). Không tự hết theo thời gian.
  uncertain,

  /// Đang đối soát bằng hợp đồng có sẵn (GET trạng thái, gửi lại cùng idempotency key).
  reconciling,

  /// Server xác nhận thành công.
  succeeded,

  /// Server xác nhận từ chối theo hợp đồng của endpoint (caller quyết định mã nào là chắc chắn).
  rejected,

  /// Hủy trước khi gửi (không request nào rời app).
  cancelled,

  /// Kết quả chưa rõ nhưng trạng thái thật đã đọc lại được từ server.
  reconciled,

  /// Phiên của thao tác đã kết thúc (đăng xuất, hết hạn, khôi phục) khi kết quả còn chưa rõ. KHÔNG có nghĩa server đã
  /// hủy; context đối soát bị bỏ cùng phiên (không chuyển sang tài khoản khác) – dùng để cảnh báo.
  abandoned;

  bool get open => index <= OperationPhase.reconciling.index;
}

/// Không được bắt đầu thao tác quan trọng (request chưa gửi).
class OperationRefusedException implements Exception {
  const OperationRefusedException(this.reason);

  /// Đang đổi phiên (transition) hoặc đang ghi credential mới: thao tác của phiên cũ không được bắt đầu.
  static const admissionClosed = 'OPERATION_ADMISSION_CLOSED';

  /// Vé không còn là phiên đang dùng.
  static const stale = 'OPERATION_SESSION_CHANGED';

  /// Cùng thao tác (kind + key) đang gửi.
  static const duplicate = 'OPERATION_IN_FLIGHT';

  final String reason;

  @override
  String toString() => 'OperationRefusedException($reason)';
}

/// Một thao tác quan trọng của đúng một phiên (tài khoản + thế hệ + credential). [ticket] là vé gửi request của thao
/// tác: interceptor đánh dấu "đã gửi" khi cho request mang vé này đi. Không chứa token; [context] chỉ là dữ liệu tối
/// thiểu để đối soát trong RAM (không lưu xuống máy), bị bỏ khi phiên kết thúc.
final class CriticalOperation {
  CriticalOperation._(this.id, this.kind, this.key, SessionTicket origin, this.context) {
    ticket = SessionTicket._(origin.generation, TicketPurpose.session, origin._credRef, origin.accountId, this);
  }

  final int id;
  final String kind;
  final String key;
  late final SessionTicket ticket;
  Object? context;

  OperationPhase _phase = OperationPhase.preparing;
  bool _sentNow = false; // lượt gửi hiện tại đã rời interceptor
  bool _everSent = false; // một lượt trước đã rời interceptor (kết quả có thể đã ghi trên server)

  OperationPhase get phase => _phase;
  int? get accountId => ticket.accountId;
  int get generation => ticket.generation;

  /// Request của thao tác đã rời app ít nhất một lần.
  bool get dispatched => _everSent;

  bool _awaiting = false; // lượt gửi gần nhất chưa nhận phản hồi HTTP nào (mạng, quá hạn, hủy giữa chừng)
  bool _lost = false; // một lượt trước đó đã kết thúc mà không có phản hồi: không lượt sau nào xóa được dấu này

  void _markSent() {
    if (!_phase.open) return;
    if (_awaiting) _lost = true;
    _sentNow = _everSent = _awaiting = true;
    _phase = OperationPhase.dispatched;
  }

  /// Interceptor nhận phản hồi HTTP [status] cho lượt vừa gửi. 5xx có thể tới sau khi đã commit, 2xx mà body hỏng cũng
  /// vậy → vẫn còn nghi. 4xx chỉ nói server ĐÃ TRẢ LỜI lượt này (lượt này không còn "mất phản hồi"), KHÔNG có nghĩa
  /// endpoint không ghi gì: vd. 422 OTP_INVALID tăng bộ đếm lần thử rồi mới trả lỗi. Nghiệp vụ có bị từ chối hay không
  /// do người gọi quyết theo hợp đồng từng endpoint (`failed(confirmedRejection:)`), không suy từ mã 4xx.
  void _markAnswered(int? status) {
    if (status != null && status >= 400 && status < 500) _awaiting = false;
  }

  void _end(OperationPhase p) {
    if (!_phase.open) return; // đã kết thúc (vd. bị bỏ cùng phiên): kết quả về muộn không làm nó sống lại
    _phase = p;
    if (!p.open && p != OperationPhase.succeeded) context = null;
  }

  /// Server xác nhận thành công.
  void succeeded() => _end(OperationPhase.succeeded);

  /// Đọc lại được trạng thái thật từ server sau một kết quả chưa rõ.
  void reconciled() => _end(OperationPhase.reconciled);

  /// Lỗi của lượt gửi hiện tại. Chưa rời interceptor: lần đầu → [OperationPhase.cancelled]; đã từng gửi →
  /// vẫn [OperationPhase.uncertain]. Đã gửi: [confirmedRejection] (theo hợp đồng của endpoint) → rejected, còn lại →
  /// uncertain. Không có chuyện "hủy HTTP = server rollback". Lượt trước đã mất phản hồi → lời từ chối của lượt
  /// này chỉ nói về lượt này (vd. shipper gửi lại nhận 409 vì lượt trước ĐÃ chuyển trạng thái) → vẫn uncertain; trừ khi
  /// [coversEarlier]: endpoint tra cùng idempotency key dưới khóa nên từ chối lượt này = chưa có kết quả nào của key.
  void failed({bool confirmedRejection = false, bool coversEarlier = false}) {
    if (!_sentNow) return _end(_everSent ? OperationPhase.uncertain : OperationPhase.cancelled);
    _end(confirmedRejection && (!_lost || coversEarlier) ? OperationPhase.rejected : OperationPhase.uncertain);
  }

  /// Người dùng thôi (đóng sheet, bấm hủy) mà không có kết quả thành công. Chưa gửi lượt nào → cancelled. Đã gửi: còn
  /// lượt chưa có phản hồi → uncertain (không coi là đã hủy); server đã trả lời mọi lượt (vd. OTP sai 422 trong sheet)
  /// → rejected.
  void cancel() => _end(
    !_everSent
        ? OperationPhase.cancelled
        : _awaiting || _lost
        ? OperationPhase.uncertain
        : OperationPhase.rejected,
  );

  /// Bắt đầu đối soát (GET trạng thái) cho kết quả chưa rõ.
  void reconciling() {
    if (_phase == OperationPhase.uncertain) _phase = OperationPhase.reconciling;
  }

  /// Đối soát không đọc được trạng thái (lỗi mạng…) → vẫn chưa rõ.
  void stillUncertain() {
    if (_phase.open) _phase = OperationPhase.uncertain;
  }

  @override
  String toString() => 'CriticalOperation($id, $kind, ${_phase.name})'; // không in key/context
}

/// Thao tác quan trọng theo phiên (chỉ RAM). Cổng đổi phiên hỏi [blocking] ĐỒNG BỘ cùng lúc chặn request
/// thường, nên không có khe "kiểm xong → thao tác mới bắt đầu → đổi phiên". Không tự giải phóng theo thời gian.
class OperationRegistry {
  OperationRegistry._(this._session);

  final SessionCoordinator _session;
  final _ops = <CriticalOperation>[];
  int _seq = 0;
  bool _frozen = false;

  /// Giữ tối đa bấy nhiêu thao tác `abandoned` để cảnh báo (không có context).
  static const keepAbandoned = 20;

  bool _same(CriticalOperation o, SessionTicket t) => o.generation == t.generation && o.ticket._credRef == t._credRef;

  /// Thao tác chưa kết thúc của phiên đang dùng: chặn đổi/thêm tài khoản và đăng nhập lại.
  List<CriticalOperation> get blocking => [
    for (final o in _ops)
      if (o._phase.open && _session.isCurrent(o.ticket)) o,
  ];

  /// Thao tác còn chưa rõ khi phiên của nó kết thúc (dùng để cảnh báo; không phải "đã hủy").
  List<CriticalOperation> get abandoned => [
    for (final o in _ops)
      if (o._phase == OperationPhase.abandoned) o,
  ];

  /// Thao tác chưa kết thúc loại [kind] của đúng phiên [t] (vd. màn đặt hàng mở lại lấy idempotency key cũ).
  CriticalOperation? find(String kind, SessionTicket t, {String? key}) => _ops
      .where((o) => o.kind == kind && (key == null || o.key == key) && o._phase.open && _same(o, t))
      .firstOrNull;

  /// Đăng ký thao tác của phiên [origin] TRƯỚC khi gửi. Gửi request bằng [CriticalOperation.ticket].
  /// Cùng kind + key còn chưa kết thúc: đang gửi → [OperationRefusedException.duplicate]; chưa rõ → dùng lại (lượt gửi
  /// lại cùng ý định, vd. cùng idempotency key).
  CriticalOperation begin(String kind, SessionTicket origin, {String key = '', Object? context}) {
    if (_frozen || _session.current.phase == SessionPhase.transition) {
      throw const OperationRefusedException(OperationRefusedException.admissionClosed);
    }
    if (!_session.isCurrent(origin)) throw const OperationRefusedException(OperationRefusedException.stale);
    final again = find(kind, origin, key: key);
    if (again != null) {
      if (again._phase == OperationPhase.preparing || again._phase == OperationPhase.dispatched) {
        throw const OperationRefusedException(OperationRefusedException.duplicate);
      }
      again
        .._phase = OperationPhase.reconciling
        .._sentNow = false;
      if (context != null) again.context = context;
      return again;
    }
    _ops.removeWhere((o) => !o._phase.open && o._phase != OperationPhase.abandoned);
    final op = CriticalOperation._(++_seq, kind, key, origin, context);
    _ops.add(op);
    return op;
  }

  /// Phiên đang dùng đổi (không tính lúc đang chuyển): thao tác chưa kết thúc của phiên khác → abandoned, bỏ context.
  void _sessionChanged(SessionContext now) {
    if (now.phase == SessionPhase.transition) return;
    for (final o in _ops) {
      if (o._phase.open && (o.generation != now.generation || o.ticket._credRef != now._credRef)) {
        o
          .._phase = OperationPhase.abandoned
          ..context = null;
      }
    }
    final dead = _ops.where((o) => o._phase == OperationPhase.abandoned).toList();
    if (dead.length > keepAbandoned) _ops.removeWhere(dead.take(dead.length - keepAbandoned).contains);
  }
}
