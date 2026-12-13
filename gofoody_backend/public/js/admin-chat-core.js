// Logic thuần của Admin chat: không đụng DOM hay SDK để test được bằng node --test và Emulator.

export const MAX_TEXT = 1000;
const MAX_PREVIEW = 200;

// Giống clampText phía Flutter: đúng max đơn vị UTF-16 (Rules kiểm độ dài 200), không để lại nửa emoji.
export function previewOf(text) {
  if (text.length <= MAX_PREVIEW) return text;
  const last = text.charCodeAt(MAX_PREVIEW - 1);
  const splitsEmoji = last >= 0xd800 && last <= 0xdbff;
  return splitsEmoji ? `${text.slice(0, MAX_PREVIEW - 1)}…` : text.slice(0, MAX_PREVIEW);
}

// Đúng 5 trường của tin (Rules: exactKeys), tin ảnh thêm imageUrl. fv = { serverTimestamp, increment } của SDK đang dùng.
export function messageData(uid, role, text, fv, imageUrl = null) {
  const data = { senderId: uid, senderRole: role, text, createdAt: fv.serverTimestamp(), readAt: null };
  return imageUrl ? { ...data, imageUrl } : data;
}

// ---------- Ảnh chat ----------

export const IMAGE_TEXT = '[Hình ảnh]'; // giống app khách: bản xem trước của phòng khi ảnh không có chú thích
export const MAX_IMAGE_BYTES = 5 * 1024 * 1024; // khớp max:5120 KB của UploadChatImageRequest
const IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

const escapeRegex = (s) => s.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');

// Cùng mẫu với validImageUrl trong firestore.rules: đúng cloud, đúng thư mục phòng, tên 24 ký tự ngẫu nhiên.
// Dữ liệu Firestore không tin cậy: URL không khớp thì không hiện ảnh, không gán vào src/href.
export function isChatImageUrl(url, roomId, cloud, root) {
  if (typeof url !== 'string' || url.length > 500 || !cloud || !root || !/^u_[0-9]+$/.test(roomId ?? '')) return false;
  const pattern = new RegExp(`^https://res\\.cloudinary\\.com/${escapeRegex(cloud)}/image/upload/(v[0-9]+/)?`
    + `${escapeRegex(root)}/chat/${roomId}/[A-Za-z0-9]{24}\\.(jpg|jpeg|png|webp)$`);
  return pattern.test(url);
}

// Kiểm sơ bộ ở trình duyệt cho nhanh; backend vẫn kiểm MIME thật.
export function imageFileError(file) {
  if (!file) return 'Chưa chọn ảnh.';
  if (!IMAGE_TYPES.includes(file.type)) return 'Chỉ gửi được ảnh JPG, PNG hoặc WebP.';
  if (file.size > MAX_IMAGE_BYTES) return 'Ảnh lớn hơn 5 MB.';
  return null;
}

// Phản hồi của POST /admin/chat/images. Phiên hết/không quyền dùng chung cách xử lý với token.
export function classifyUploadResponse(res, body) {
  if (res.type === 'opaqueredirect' || res.status === 401 || res.status === 419) return { kind: 'ended' };
  if (res.status === 403) return { kind: 'forbidden' };
  if (res.status === 429) return { kind: 'failed', message: 'Bạn gửi ảnh quá nhanh. Vui lòng đợi một phút rồi thử lại.' };
  if (res.status === 422) {
    const first = Object.values(body?.errors ?? {})[0];
    return { kind: 'failed', message: (Array.isArray(first) ? first[0] : null) ?? 'Ảnh không hợp lệ.' };
  }
  const url = body?.data?.image_url;
  if (!res.ok || typeof url !== 'string') return { kind: 'failed', message: 'Chưa tải được ảnh lên. Vui lòng thử lại.' };
  return { kind: 'ok', url };
}

// Cập nhật phòng dạng "gửi tin" (4c-A): nhân viên chỉ tăng bộ đếm của khách, lastMessageId trỏ về tin cùng batch.
export function sendUpdateData(role, text, messageId, fv) {
  return {
    lastMessage: previewOf(text),
    lastMessageAt: fv.serverTimestamp(),
    lastSenderRole: role,
    lastMessageId: messageId,
    unreadForCustomer: fv.increment(1),
    updatedAt: fv.serverTimestamp(),
  };
}

// Cập nhật phòng dạng "đã đọc": chỉ hạ bộ đếm của nhân viên.
export function markReadRoomData(fv) {
  return { unreadForStaff: 0, updatedAt: fv.serverTimestamp() };
}

export function markReadMessageData(fv) {
  return { readAt: fv.serverTimestamp() };
}

// Rules chỉ cho nhân viên đánh dấu tin của khách, mỗi tin một lần.
export function unreadCustomerIds(messages) {
  return messages.filter((m) => m.senderRole === 'customer' && m.readAt == null).map((m) => m.id);
}

export const MARK_PAGE = 50; // một trang = một batch; Rules đánh dấu đọc hiện không gọi get/exists nên chỉ vướng trần 500 ghi
const MARK_ROUNDS = 3;

// Đánh dấu hết tin chưa đọc rồi mới về 0 bộ đếm, nên bộ đếm còn dương nghĩa là còn việc: lỗi giữa chừng thì lần sau làm tiếp.
// loaded: số tin đang hiện trên màn hình, phải quét hết kể cả khi bộ đếm đã đủ (dữ liệu cũ có thể lệch).
export async function markRoomRead(store, loaded = 0) {
  let denied = null;
  for (let round = 0; round < MARK_ROUNDS; round++) {
    const room = await store.readRoom();
    if (!room) return;
    denied = null;
    try {
      // Đếm lại từng vòng: bộ đếm có thể đã bị người khác hạ, tin vừa đánh dấu không còn nằm trong room.unread.
      let marked = 0;
      let cursor = null;
      let scanned = 0;
      let more = true;
      while (more && (scanned < loaded || marked < room.unread)) {
        const page = await store.page(cursor);
        if (page.unreadIds.length > 0) {
          await store.mark(page.unreadIds);
          marked += page.unreadIds.length;
        }
        scanned += page.size;
        cursor = page.cursor;
        more = page.size === MARK_PAGE;
      }
    } catch (e) {
      // Nhân viên khác vừa đánh dấu trùng làm Rules từ chối cả batch: đọc lại rồi làm tiếp phần còn thiếu.
      if (e?.code !== 'permission-denied') throw e;
      denied = e;
      continue;
    }
    if (await store.clearCounter(room.lastMessageId)) return;
  }
  if (denied) throw denied;
}

// sdk: các hàm Firestore của bản đang dùng (trang web tải từ CDN, test tải từ npm). Luôn đọc từ server: cache có thể thiếu tin.
export function firestoreMarkStore(db, roomId, sdk) {
  const room = sdk.doc(db, 'support_rooms', roomId);
  const messages = sdk.collection(room, 'messages');
  return {
    async readRoom() {
      const snap = await sdk.getDocFromServer(room);
      if (!snap.exists()) return null;
      const parsed = parseRoom(roomId, snap.data());
      return { unread: parsed.unread, lastMessageId: snap.data().lastMessageId };
    },
    async page(cursor) {
      const parts = [sdk.orderBy('createdAt', 'desc'), ...(cursor ? [sdk.startAfter(cursor)] : []), sdk.limit(MARK_PAGE)];
      const snap = await sdk.getDocsFromServer(sdk.query(messages, ...parts));
      return {
        size: snap.size,
        cursor: snap.docs[snap.docs.length - 1],
        unreadIds: unreadCustomerIds(snap.docs.map((d) => parseMessage(d.id, d.data()))),
      };
    },
    mark(ids) {
      const batch = sdk.writeBatch(db);
      ids.forEach((id) => batch.update(sdk.doc(messages, id), markReadMessageData(sdk)));
      return batch.commit();
    },
    // Mọi lần gửi tin đều đổi lastMessageId trong cùng batch; transaction đọc phòng nên tin mới chen vào sẽ không bị về 0 đè lên.
    clearCounter(lastMessageId) {
      return sdk.runTransaction(db, async (tx) => {
        const snap = await tx.get(room);
        if (snap.data().lastMessageId !== lastMessageId) return false;
        if (parseRoom(roomId, snap.data()).unread > 0) tx.update(room, markReadRoomData(sdk));
        return true;
      });
    },
  };
}

export function totalUnread(rooms) {
  return rooms.reduce((sum, r) => sum + r.unread, 0);
}

// Dữ liệu Firestore là đầu vào không tin cậy: thiếu hoặc sai kiểu thì dùng giá trị an toàn, không làm hỏng cả danh sách.
export function parseRoom(id, d) {
  return {
    id,
    name: typeof d.customerName === 'string' && d.customerName.trim() ? d.customerName : id,
    lastMessage: typeof d.lastMessage === 'string' ? d.lastMessage : '',
    lastSenderRole: d.lastSenderRole,
    lastMessageAt: toDate(d.lastMessageAt),
    unread: Number.isInteger(d.unreadForStaff) && d.unreadForStaff > 0 ? d.unreadForStaff : 0,
  };
}

export function parseMessage(id, d, pending = false) {
  return {
    id,
    senderId: d.senderId,
    senderRole: d.senderRole,
    text: typeof d.text === 'string' ? d.text : '',
    imageUrl: typeof d.imageUrl === 'string' ? d.imageUrl : null,
    createdAt: toDate(d.createdAt),
    readAt: toDate(d.readAt),
    pending,
  };
}

function toDate(value) {
  return value && typeof value.toDate === 'function' ? value.toDate() : null;
}

// Trả về nội dung đã cắt khoảng trắng, hoặc null nếu không gửi được.
export function cleanText(raw) {
  const text = raw.trim();
  return text.length > 0 && text.length <= MAX_TEXT ? text : null;
}

export function senderLabel(message, uid) {
  if (message.senderRole === 'customer') return 'Khách';
  if (message.senderId === uid) return 'Bạn';
  return message.senderRole === 'admin' ? 'Quản trị viên' : 'Nhân viên';
}

export function previewLine(room) {
  return room.lastSenderRole === 'customer' ? room.lastMessage : `Cửa hàng: ${room.lastMessage}`;
}

const pad = (n) => String(n).padStart(2, '0');

// Hôm nay chỉ hiện giờ; ngày khác hiện cả ngày tháng năm để nhân viên không nhầm tin cũ.
export function formatTime(date, now = new Date()) {
  if (!date) return '';
  const time = `${pad(date.getHours())}:${pad(date.getMinutes())}`;
  const sameDay = date.getFullYear() === now.getFullYear()
    && date.getMonth() === now.getMonth()
    && date.getDate() === now.getDate();
  return sameDay ? time : `${time} ${pad(date.getDate())}/${pad(date.getMonth() + 1)}/${date.getFullYear()}`;
}

// Mã lỗi Firebase → câu tiếng Việt; không hiện chi tiết kỹ thuật cho người dùng.
export function errorMessage(code) {
  switch (code) {
    case 'permission-denied':
      return 'Tài khoản không có quyền truy cập chat hỗ trợ.';
    case 'unavailable':
    case 'auth/network-request-failed':
      return 'Không kết nối được máy chủ chat. Kiểm tra mạng rồi thử lại.';
    case 'unauthenticated':
    case 'auth/user-token-expired':
    case 'auth/invalid-user-token':
    case 'auth/invalid-custom-token':
      return 'Phiên chat đã hết hạn. Bấm Thử lại để kết nối lại.';
    case 'failed-precondition':
      return 'Firestore chưa sẵn sàng cho truy vấn này. Báo quản trị viên kiểm tra index.';
    default:
      return 'Có lỗi xảy ra với chat hỗ trợ. Vui lòng thử lại.';
  }
}

// Phân loại phản hồi của /admin/firebase-token. Chỉ phiên Laravel thật sự hết mới đóng trang; lỗi tạm thời thì giữ nguyên.
export function classifyTokenResponse(res, body, currentUid = null) {
  // fetch dùng redirect: 'manual': middleware web chuyển về /admin/login cho ra opaqueredirect.
  if (res.type === 'opaqueredirect' || res.status === 401 || res.status === 419) return { kind: 'ended' };
  if (res.status === 403) return { kind: 'forbidden' };
  if (res.status === 429) return { kind: 'throttled' };
  const data = body?.data;
  if (!res.ok || typeof data?.firebase_token !== 'string' || typeof data?.uid !== 'string') {
    return { kind: 'unavailable' };
  }
  // Tab khác đã đăng nhập tài khoản khác: phiên Firebase của trang này không còn khớp Laravel.
  if (currentUid && data.uid !== currentUid) return { kind: 'switched' };
  return { kind: 'ok', token: data.firebase_token, uid: data.uid, role: data.role };
}
