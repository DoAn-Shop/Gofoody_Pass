import 'package:cloud_firestore/cloud_firestore.dart';

import '../../catalog/data/catalog_repository.dart' show parseOrThrow;

/// Tin `support_rooms/{roomId}/messages/{id}`. [createdAt] null khi chưa tới server.
class SupportMessage {
  const SupportMessage({
    required this.id,
    required this.senderRole,
    required this.text,
    this.createdAt,
    this.readAt,
    this.pending = false,
    this.imageUrl,
  });

  final String id;
  final String senderRole;
  final String text;
  final DateTime? createdAt;
  final DateTime? readAt;
  final bool pending;

  /// Ảnh Cloudinary của tin ảnh; Rules đã kiểm đúng cloud và đúng phòng.
  final String? imageUrl;

  bool get isMine => senderRole == 'customer';
  bool get isUnreadFromStore => !isMine && readAt == null;

  factory SupportMessage.fromMap(String id, Map<String, dynamic> d, {bool pending = false}) => parseOrThrow(
        () => SupportMessage(
          id: id,
          senderRole: d['senderRole'] as String,
          text: d['text'] as String,
          createdAt: (d['createdAt'] as Timestamp?)?.toDate(),
          readAt: (d['readAt'] as Timestamp?)?.toDate(),
          pending: pending,
          imageUrl: d['imageUrl'] as String?,
        ),
      );
}
