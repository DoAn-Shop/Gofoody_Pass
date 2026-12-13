import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/api_client.dart';
import '../../../core/network/read_retry.dart';
import '../../../core/session/session_coordinator.dart';
import '../../catalog/data/catalog_repository.dart' show parseOrThrow;
import 'post_models.dart';

/// API Cộng đồng công thức. Tiền/giỏ do backend tính; app chỉ gửi nội dung bài.
class CommunityRepository {
  CommunityRepository(this._api);

  final ApiClient _api;

  /// Upload nhiều ảnh qua backend → Cloudinary, chờ lâu hơn avatar.
  static const uploadTimeout = Duration(seconds: 120);

  // [ticket] ở mọi hàm = vé của phiên mà màn/danh sách thuộc về (bài công khai nhưng `is_liked`,
  // `is_mine`, bài của tôi, bình luận/báo cáo/đăng bài là theo người dùng). Phiên đã đổi → chặn trước khi gửi.

  Future<Paged<PostCard>> feed({int page = 1, SessionTicket? ticket}) async {
    final res = await _api.get('/posts', query: {'page': page}, ticket: ticket);
    return parseOrThrow(() => Paged.from(res, PostCard.fromJson));
  }

  Future<PostDetail> detail(int id, {SessionTicket? ticket}) async {
    final res = await _api.get('/posts/$id', ticket: ticket);
    return parseOrThrow(() => PostDetail.fromJson(res.dataMap));
  }

  Future<Paged<PostCard>> mine({int page = 1, SessionTicket? ticket}) async {
    final res = await _api.get('/posts/mine', query: {'page': page}, ticket: ticket);
    return parseOrThrow(() => Paged.from(res, PostCard.fromJson));
  }

  Future<PostDetail> mineDetail(int id, {SessionTicket? ticket}) async {
    final res = await _api.get('/posts/mine/$id', ticket: ticket);
    return parseOrThrow(() => PostDetail.fromJson(res.dataMap));
  }

  Future<PostDetail> create(PostDraft d, {SessionTicket? ticket}) => _save('/posts', d, const {}, ticket);

  /// Multipart không đi được qua PUT trên PHP → POST + `_method=PUT` (Laravel method spoofing).
  Future<PostDetail> update(int id, PostDraft d, {SessionTicket? ticket}) =>
      _save('/posts/$id', d, const {'_method': 'PUT'}, ticket);

  /// Vé lấy trước khi đọc ảnh: phiên đổi trong lúc đọc → không gửi bài/ảnh bằng phiên mới.
  Future<PostDetail> _save(String path, PostDraft d, Map<String, String> extra, SessionTicket? ticket) async {
    final form = FormData.fromMap({...extra, ...d.toFields()});
    for (final f in d.newImages) {
      form.files.add(MapEntry('images[]', MultipartFile.fromBytes(await f.readAsBytes(), filename: f.name)));
    }
    final res = await _api.post(path,
        data: form, options: Options(sendTimeout: uploadTimeout, receiveTimeout: uploadTimeout), ticket: ticket);
    return parseOrThrow(() => PostDetail.fromJson(res.dataMap));
  }

  Future<void> delete(int id, {SessionTicket? ticket}) => _api.delete('/posts/$id', ticket: ticket);

  /// Trả `(isLiked, likeCount)` theo backend (idempotent).
  Future<({bool isLiked, int likeCount})> setLiked(int id, bool liked, {SessionTicket? ticket}) async {
    final res = liked
        ? await _api.post('/posts/$id/like', ticket: ticket)
        : await _api.delete('/posts/$id/like', ticket: ticket);
    return parseOrThrow(() => (isLiked: res.dataMap['is_liked'] as bool, likeCount: res.dataMap['like_count'] as int));
  }

  Future<Paged<PostComment>> comments(int postId, {int page = 1, SessionTicket? ticket}) async {
    final res = await _api.get('/posts/$postId/comments', query: {'page': page}, ticket: ticket);
    return parseOrThrow(() => Paged.from(res, PostComment.fromJson));
  }

  Future<PostComment> addComment(int postId, String content, {SessionTicket? ticket}) async {
    final res = await _api.post('/posts/$postId/comments', data: {'content': content}, ticket: ticket);
    return parseOrThrow(() => PostComment.fromJson(res.dataMap));
  }

  Future<void> deleteComment(int postId, int commentId, {SessionTicket? ticket}) =>
      _api.delete('/posts/$postId/comments/$commentId', ticket: ticket);

  /// [commentId] null = báo cáo bài. Lý do dùng chung enum ReviewReportReason.
  Future<void> report(int postId, {int? commentId, required String reason, String? detail, SessionTicket? ticket}) =>
      _api.post(
        commentId == null ? '/posts/$postId/report' : '/posts/$postId/comments/$commentId/report',
        data: {'reason': reason, 'detail': detail},
        ticket: ticket,
      );
}

final communityRepositoryProvider =
    Provider<CommunityRepository>((ref) => CommunityRepository(ref.watch(apiClientProvider)));

/// Chi tiết công khai; autoDispose để mở lại là tải mới (bài có thể vừa bị ẩn).
/// Vé + thế hệ – `is_liked`/`is_mine` là của người xem, đổi phiên thì tải lại.
final postDetailProvider = FutureProvider.autoDispose.family<PostDetail, int>((ref, id) async {
  final repo = ref.watch(communityRepositoryProvider);
  return repo.detail(id, ticket: await ref.sessionTicket());
}, retry: networkReadRetry);

/// Chi tiết bài của tôi (mọi trạng thái).
final myPostDetailProvider = FutureProvider.autoDispose.family<PostDetail, int>((ref, id) async {
  final repo = ref.watch(communityRepositoryProvider);
  return repo.mineDetail(id, ticket: await ref.sessionTicket());
}, retry: networkReadRetry);
