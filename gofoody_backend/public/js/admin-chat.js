// Admin chat: Firebase Web SDK + Custom Token từ GET /admin/firebase-token.
// Nội dung từ Firestore do khách nhập nên chỉ gán bằng textContent, không dùng innerHTML.
import { initializeApp } from 'https://www.gstatic.com/firebasejs/13.0.0/firebase-app.js';
import {
  initializeAuth, inMemoryPersistence, onAuthStateChanged, signInWithCustomToken, signOut,
} from 'https://www.gstatic.com/firebasejs/13.0.0/firebase-auth.js';
import {
  getDocFromServer, getDocsFromServer, getFirestore, collection, doc, increment, limit, onSnapshot, orderBy, query, runTransaction,
  serverTimestamp, startAfter, writeBatch,
} from 'https://www.gstatic.com/firebasejs/13.0.0/firebase-firestore.js';
import {
  classifyTokenResponse, classifyUploadResponse, cleanText, errorMessage, firestoreMarkStore, formatTime, imageFileError, isChatImageUrl,
  markRoomRead, messageData, parseMessage, parseRoom, previewLine, senderLabel, sendUpdateData, totalUnread, unreadCustomerIds,
  IMAGE_TEXT, MAX_TEXT,
} from './admin-chat-core.js';

const PAGE_SIZE = 50;
const SESSION_CHECK_MS = 60_000;
const SESSION_RECHECK_GAP_MS = 15_000; // đổi tab liên tục không được tiêu hao giới hạn 10 token/phút
const fv = { serverTimestamp, increment };
const markSdk = {
  collection, doc, getDocFromServer, getDocsFromServer, limit, orderBy, query, runTransaction, serverTimestamp, startAfter, writeBatch,
};

const root = document.getElementById('admin-chat');
const $ = (name) => root.querySelector(`[data-chat="${name}"]`);
const el = {
  notice: $('notice'), noticeText: $('notice-text'), retry: $('retry'), login: $('login'), banner: $('banner'),
  layout: $('layout'), roomsState: $('rooms-state'), rooms: $('rooms'), loadRooms: $('load-rooms'),
  placeholder: $('placeholder'), room: $('room'), roomName: $('room-name'), roomId: $('room-id'),
  messagesState: $('messages-state'), messages: $('messages'), loadOlder: $('load-older'), warn: $('warn'),
  form: $('form'), input: $('input'), send: $('send'), counter: $('counter'),
  attach: $('attach'), file: $('file'), image: $('image'), imageText: $('image-text'), imageRetry: $('image-retry'), imageCancel: $('image-cancel'),
};
const baseTitle = document.title;

const app = initializeApp(JSON.parse(root.dataset.config));
// Không lưu phiên Firebase xuống trình duyệt: đăng xuất Laravel hoặc đóng trang là phiên mất, máy dùng chung không còn sót.
const auth = initializeAuth(app, { persistence: inMemoryPersistence });
const db = getFirestore(app);

const state = {
  uid: null,
  role: null,
  generation: 0, // lần kết nối cũ trả lời muộn thì bỏ qua
  rooms: [],
  roomLimit: PAGE_SIZE,
  selectedId: null,
  messages: [],
  messageLimit: PAGE_SIZE,
  olderAnchor: null, // khoảng cách tới đáy lúc bấm "Tải tin cũ hơn", để tin đang đọc không nhảy chỗ
  sending: false,
  marking: false,
  failedMark: null,
  markWarned: false, // cảnh báo đang hiện là của lần đánh dấu lỗi, kể cả lỗi mất mạng (không đặt failedMark)
  closed: false,
  lastSessionCheck: 0,
};
// shortcut: nháp chỉ nằm trong bộ nhớ, tải lại trang là mất; cần lưu bền thì chuyển sang lưu theo tài khoản.
const drafts = new Map(); // roomId → nội dung ô nhập của phòng không mở, để tin không đi nhầm phòng
// roomId → ảnh chưa gửi xong { file, url, messageId, text }. Thử lại dùng lại url và messageId: không upload lại, không nhân đôi tin.
const failedImages = new Map();
let uploadingRoom = null;
let unsubRooms = null;
let unsubMessages = null;

// ---------- Trạng thái toàn trang ----------

function showNotice(message, { retry = false, login = false } = {}) {
  el.noticeText.textContent = message;
  el.retry.hidden = !retry;
  el.login.hidden = !login;
  el.notice.hidden = false;
  el.layout.hidden = true;
  el.banner.hidden = true;
}

function showLayout() {
  el.notice.hidden = true;
  el.layout.hidden = false;
}

function stopListeners() {
  unsubRooms?.();
  unsubMessages?.();
  unsubRooms = null;
  unsubMessages = null;
}

// Phiên Laravel không còn: đóng listener, bỏ phiên Firebase, xóa tin đang hiện trên màn hình.
function closeChat(message) {
  state.closed = true;
  state.generation += 1;
  stopListeners();
  state.rooms = [];
  state.messages = [];
  state.selectedId = null;
  el.rooms.replaceChildren();
  el.messages.replaceChildren();
  el.roomName.textContent = '';
  el.roomId.textContent = '';
  el.input.value = '';
  drafts.clear();
  failedImages.clear();
  renderImageStatus();
  document.title = baseTitle;
  showNotice(message, { login: true });
  signOut(auth).catch(() => {});
}

function fail(code) {
  stopListeners();
  showNotice(errorMessage(code), { retry: true });
}

// ---------- Kết nối ----------

async function fetchToken(currentUid = null) {
  const res = await fetch(root.dataset.tokenUrl, {
    headers: { Accept: 'application/json' },
    credentials: 'same-origin',
    redirect: 'manual',
  });
  const body = await res.json().catch(() => null);
  return classifyTokenResponse(res, body, currentUid);
}

function handleSessionResult(result) {
  if (result.kind === 'ended') {
    document.querySelector('.account')?.remove(); // phiên đã hết: không còn tài khoản nào để hiện tên hay đăng xuất
    closeChat('Phiên đăng nhập đã kết thúc. Vui lòng đăng nhập lại để tiếp tục chat.');
  } else if (result.kind === 'forbidden') {
    closeChat('Tài khoản không còn quyền truy cập chat hỗ trợ.');
  } else if (result.kind === 'switched') {
    window.location.reload();
  } else {
    return false;
  }
  return true;
}

async function connect() {
  const generation = ++state.generation;
  stopListeners();
  showNotice('Đang kết nối chat…');
  try {
    const result = await fetchToken();
    if (generation !== state.generation || handleSessionResult(result)) return;
    if (result.kind === 'throttled') {
      showNotice('Bạn thử kết nối quá nhiều lần. Vui lòng đợi một phút rồi thử lại.', { retry: true });
      return;
    }
    if (result.kind !== 'ok') {
      showNotice('Máy chủ chưa cấp được phiên chat. Vui lòng thử lại.', { retry: true });
      return;
    }
    await signInWithCustomToken(auth, result.token);
    if (generation !== state.generation) return;
    state.uid = result.uid;
    state.role = result.role;
    state.lastSessionCheck = Date.now();
    watchRooms();
    if (state.selectedId) openRoom(state.selectedId);
  } catch (e) {
    if (generation === state.generation) fail(e?.code ?? 'unavailable');
  }
}

// Mỗi phút hỏi Laravel một lần: khóa tài khoản, đổi vai trò hay đăng xuất ở tab khác thì trang này tự đóng.
async function checkSession() {
  if (state.closed || !state.uid) return;
  state.lastSessionCheck = Date.now();
  try {
    handleSessionResult(await fetchToken(state.uid));
  } catch {
    // Mất mạng không có nghĩa phiên đã hết; banner kết nối đã báo cho nhân viên.
  }
}

function recheckSessionSoon() {
  if (Date.now() - state.lastSessionCheck >= SESSION_RECHECK_GAP_MS) checkSession();
}

// ---------- Danh sách phòng ----------

function watchRooms() {
  // Hủy sau khi đã mở listener mới: cache trong bộ nhớ còn giữ dữ liệu, mất mạng không bị về danh sách trống.
  const previous = unsubRooms;
  const q = query(collection(db, 'support_rooms'), orderBy('lastMessageAt', 'desc'), limit(state.roomLimit));
  // includeMetadataChanges để nhận biết lúc mất và có lại kết nối qua fromCache.
  unsubRooms = onSnapshot(q, { includeMetadataChanges: true }, (snap) => {
    showLayout();
    el.banner.hidden = !snap.metadata.fromCache;
    state.rooms = snap.docs.map((d) => parseRoom(d.id, d.data({ serverTimestamps: 'estimate' })));
    renderRooms(snap.metadata.fromCache);
    markSelectedRead();
  }, (e) => fail(e.code));
  previous?.();
}

function renderRooms(fromCache) {
  if (state.rooms.length === 0) {
    // Chưa tới server thì chưa thể kết luận là không có phòng.
    el.roomsState.textContent = fromCache ? 'Đang tải danh sách…' : 'Chưa có khách nào nhắn tin.';
    el.roomsState.hidden = false;
  } else {
    el.roomsState.hidden = true;
  }
  el.loadRooms.hidden = state.rooms.length < state.roomLimit;
  el.rooms.replaceChildren(...state.rooms.map(roomItem));

  const unread = totalUnread(state.rooms);
  document.title = unread > 0 ? `(${unread}) ${baseTitle}` : baseTitle;
}

function roomItem(room) {
  const li = document.createElement('li');
  const button = document.createElement('button');
  button.type = 'button';
  button.className = 'chat-room';
  button.dataset.testid = 'chat-room';
  if (room.id === state.selectedId) button.setAttribute('aria-current', 'true');
  if (room.unread > 0) button.classList.add('has-unread');
  button.addEventListener('click', () => openRoom(room.id));

  const top = document.createElement('span');
  top.className = 'chat-room-top';
  top.append(textSpan('chat-room-name', room.name), textSpan('muted chat-room-time', formatTime(room.lastMessageAt)));

  const bottom = document.createElement('span');
  bottom.className = 'chat-room-top';
  bottom.append(textSpan('muted chat-room-preview', previewLine(room)));
  if (room.unread > 0) {
    const badge = textSpan('chat-badge', String(room.unread));
    badge.setAttribute('aria-label', `${room.unread} tin chưa đọc`);
    bottom.append(badge);
  }
  button.append(top, bottom);
  li.append(button);
  return li;
}

function textSpan(className, text) {
  const span = document.createElement('span');
  span.className = className;
  span.textContent = text;
  return span;
}

// ---------- Hội thoại ----------

function openRoom(roomId) {
  unsubMessages?.();
  const switched = state.selectedId !== roomId;
  if (switched) {
    if (state.selectedId) drafts.set(state.selectedId, el.input.value);
    el.input.value = drafts.get(roomId) ?? '';
  }
  state.selectedId = roomId;
  state.messages = [];
  state.messageLimit = PAGE_SIZE;
  state.olderAnchor = null;
  state.failedMark = null;
  state.markWarned = false;
  el.messages.replaceChildren();
  el.loadOlder.hidden = true;
  el.warn.hidden = true;
  el.placeholder.hidden = true;
  el.room.hidden = false;
  el.messagesState.textContent = 'Đang tải tin nhắn…';
  el.messagesState.hidden = false;
  const room = state.rooms.find((r) => r.id === roomId);
  el.roomName.textContent = room?.name ?? roomId;
  el.roomId.textContent = `Mã phòng: ${roomId}`;
  if (switched) {
    renderRooms(false);
    syncComposer();
    renderImageStatus();
  }

  watchMessages(roomId, true);
  el.input.focus();
}

function watchMessages(roomId, stickFirst) {
  const previous = unsubMessages;
  const q = query(collection(db, 'support_rooms', roomId, 'messages'), orderBy('createdAt', 'desc'), limit(state.messageLimit));
  let firstSnapshot = stickFirst;
  unsubMessages = onSnapshot(q, { includeMetadataChanges: true }, (snap) => {
    const stickToBottom = firstSnapshot || (state.olderAnchor === null && isAtBottom());
    firstSnapshot = false;
    state.messages = snap.docs
      .map((d) => parseMessage(d.id, d.data({ serverTimestamps: 'estimate' }), d.metadata.hasPendingWrites))
      .reverse();
    renderMessages(snap.metadata.fromCache, stickToBottom);
    if (!snap.metadata.fromCache) state.olderAnchor = null;
    markSelectedRead();
  }, (e) => fail(e.code));
  previous?.();
}

function loadOlderMessages() {
  if (!state.selectedId) return;
  state.olderAnchor = el.messages.scrollHeight - el.messages.scrollTop;
  state.messageLimit += PAGE_SIZE;
  el.loadOlder.hidden = true;
  watchMessages(state.selectedId, false);
}

function loadMoreRooms() {
  state.roomLimit += PAGE_SIZE;
  el.loadRooms.hidden = true;
  watchRooms();
}

function isAtBottom() {
  const box = el.messages;
  return box.scrollHeight - box.scrollTop - box.clientHeight < 60;
}

function renderMessages(fromCache, stickToBottom) {
  if (state.messages.length === 0) {
    el.messagesState.textContent = fromCache ? 'Đang tải tin nhắn…' : 'Phòng này chưa có tin nhắn.';
    el.messagesState.hidden = false;
  } else {
    el.messagesState.hidden = true;
  }
  el.loadOlder.hidden = state.messages.length < state.messageLimit;
  const previousTop = el.messages.scrollTop;
  el.messages.replaceChildren(...state.messages.map(messageItem));
  if (stickToBottom) el.messages.scrollTop = el.messages.scrollHeight;
  else el.messages.scrollTop = state.olderAnchor === null ? previousTop : el.messages.scrollHeight - state.olderAnchor;
}

function messageItem(message) {
  const li = document.createElement('li');
  li.className = message.senderRole === 'customer' ? 'chat-msg' : 'chat-msg mine';
  li.dataset.testid = 'chat-message';
  const image = message.imageUrl ? imageItem(message.imageUrl) : null;
  if (image) li.append(image);
  // Ảnh không chú thích chỉ có chữ "[Hình ảnh]" cho bản xem trước của phòng: không lặp lại dưới ảnh.
  if (!(image?.tagName === 'A' && message.text === IMAGE_TEXT)) li.append(textSpan('chat-bubble', message.text));
  li.append(textSpan('muted chat-meta', [senderLabel(message, state.uid), formatTime(message.createdAt), statusOf(message)].filter(Boolean).join(' · ')));
  return li;
}

// URL từ Firestore không tin cậy: chỉ gán vào src/href khi khớp đúng mẫu ảnh chat của phòng đang mở (như Rules).
function imageItem(url) {
  if (!isChatImageUrl(url, state.selectedId, root.dataset.imageCloud, root.dataset.imageRoot)) {
    return textSpan('muted chat-img-error', 'Không hiển thị được ảnh này.');
  }
  const link = document.createElement('a');
  link.className = 'chat-img-link';
  link.href = url;
  link.target = '_blank';
  link.rel = 'noopener noreferrer';
  link.setAttribute('aria-label', 'Ảnh trong tin nhắn, mở cỡ lớn ở tab mới');
  const img = document.createElement('img');
  img.className = 'chat-img';
  img.src = url;
  img.alt = 'Ảnh trong tin nhắn';
  img.loading = 'lazy';
  img.addEventListener('error', () => link.replaceWith(textSpan('muted chat-img-error', 'Không tải được ảnh.')));
  link.append(img);
  return link;
}

function statusOf(message) {
  if (message.pending) return 'Đang gửi…';
  if (message.senderRole !== 'customer' && message.readAt) return 'Khách đã xem';
  return '';
}

// Đánh dấu đã đọc chỉ khi nhân viên thật sự nhìn thấy: tab ẩn thì tin vẫn là chưa đọc.
async function markSelectedRead() {
  if (!state.selectedId || state.marking || document.visibilityState !== 'visible') return;
  const { roomId, ids, unread, attempt } = markTarget();
  if (ids.length === 0 && unread === 0) {
    clearMarkFailure();
    return;
  }
  // Batch lỗi làm SDK hoàn tác và phát snapshot mới: không được thử lại cùng dữ liệu, nếu không sẽ ghi lặp vô hạn lên server.
  if (attempt === state.failedMark) return;

  state.marking = true;
  try {
    await markRoomRead(firestoreMarkStore(db, roomId, markSdk), ids.length > 0 ? state.messages.length : 0);
  } catch (e) {
    state.marking = false;
    // Đã sang phòng khác: lỗi này không thuộc phòng đang mở, và phòng mới chưa được đánh dấu vì lượt này đang giữ chỗ.
    if (roomId !== state.selectedId) {
      markSelectedRead();
      return;
    }
    // Mất mạng thì không ghi nhận lỗi: snapshot lúc có mạng lại sẽ tự thử tiếp. Lỗi khác chờ dữ liệu đổi để tránh ghi lặp.
    if (e?.code !== 'unavailable') state.failedMark = attempt;
    el.warn.textContent = 'Chưa đánh dấu đã đọc được. Hệ thống sẽ thử lại khi có tin mới.';
    el.warn.hidden = false;
    state.markWarned = true;
    return;
  }
  state.marking = false;
  clearMarkFailure();
  // Chỉ làm tiếp khi state đã đổi trong lượt này. State không đổi thì chờ snapshot gọi lại; listener đã lỗi thì không có gì để lặp.
  if (markTarget().attempt !== attempt) markSelectedRead();
}

function markTarget() {
  const roomId = state.selectedId;
  const ids = unreadCustomerIds(state.messages.filter((m) => !m.pending));
  const unread = state.rooms.find((r) => r.id === roomId)?.unread ?? 0;
  return { roomId, ids, unread, attempt: `${roomId}|${unread}|${ids.join()}` };
}

// Chỉ ẩn cảnh báo của lần đánh dấu lỗi, không xóa lỗi gửi tin đang hiện.
function clearMarkFailure() {
  if (state.markWarned) el.warn.hidden = true;
  state.markWarned = false;
  state.failedMark = null;
}

// ---------- Gửi tin ----------

function syncComposer() {
  const length = el.input.value.length;
  el.counter.textContent = `${length}/${MAX_TEXT}`;
  el.input.disabled = state.sending;
  el.send.disabled = state.sending || cleanText(el.input.value) === null;
  el.send.textContent = state.sending ? 'Đang gửi…' : 'Gửi';
  // Phòng còn ảnh lỗi thì phải Thử lại hoặc Bỏ ảnh trước, để không có hai ảnh chờ trong một phòng.
  el.attach.disabled = state.sending || !state.selectedId || failedImages.has(state.selectedId);
}

// ---------- Gửi ảnh ----------

// Trạng thái ảnh của phòng đang mở: đang gửi, hoặc lỗi kèm Thử lại / Bỏ ảnh.
function renderImageStatus() {
  const roomId = state.selectedId;
  const failed = roomId ? failedImages.get(roomId) : null;
  const uploading = roomId !== null && uploadingRoom === roomId;
  el.image.hidden = !uploading && !failed;
  el.imageText.textContent = uploading ? 'Đang gửi ảnh…' : (failed?.error ?? '');
  el.imageRetry.hidden = !failed;
  el.imageCancel.hidden = !failed;
  syncComposer();
}

async function uploadImage(roomId, file) {
  const form = new FormData();
  form.append('image', file);
  form.append('room_id', roomId);
  const res = await fetch(root.dataset.imageUrl, {
    method: 'POST',
    body: form,
    headers: { Accept: 'application/json', 'X-CSRF-TOKEN': root.dataset.csrf },
    credentials: 'same-origin',
    redirect: 'manual',
  });
  const body = await res.json().catch(() => null);
  return classifyUploadResponse(res, body);
}

function sendImage(file) {
  const roomId = state.selectedId;
  if (!file || state.sending || !roomId || failedImages.has(roomId)) return;
  const invalid = imageFileError(file);
  if (invalid) {
    el.warn.textContent = invalid;
    el.warn.hidden = false;
    state.markWarned = false;
    return;
  }
  // Chữ đang gõ thành chú thích của ảnh; trống thì dùng "[Hình ảnh]" cho bản xem trước của phòng.
  const text = cleanText(el.input.value) ?? IMAGE_TEXT;
  el.input.value = '';
  const messageId = doc(collection(doc(db, 'support_rooms', roomId), 'messages')).id;
  deliverImage(roomId, { file, url: null, messageId, text });
}

async function deliverImage(roomId, job) {
  state.sending = true;
  uploadingRoom = roomId;
  failedImages.delete(roomId);
  el.warn.hidden = true;
  state.markWarned = false;
  renderImageStatus();
  try {
    if (!job.url) {
      const result = await uploadImage(roomId, job.file);
      if (handleSessionResult(result)) return;
      if (result.kind !== 'ok') throw Object.assign(new Error(result.message), { uploadMessage: result.message });
      job.url = result.url;
    }
    const roomRef = doc(db, 'support_rooms', roomId);
    const messageRef = doc(collection(roomRef, 'messages'), job.messageId);
    const batch = writeBatch(db);
    batch.set(messageRef, messageData(state.uid, state.role, job.text, fv, job.url));
    batch.update(roomRef, sendUpdateData(state.role, job.text, job.messageId, fv));
    try {
      await batch.commit();
    } catch (e) {
      // Lần trước có thể đã ghi được nhưng mất phản hồi: Rules cấm ghi đè tin đã có. Tin đã tồn tại thì coi là gửi xong.
      if (e?.code !== 'permission-denied' || !(await getDocFromServer(messageRef).then((s) => s.exists(), () => false))) throw e;
    }
  } catch (e) {
    if (state.closed) return;
    failedImages.set(roomId, { ...job, error: `Chưa gửi được ảnh. ${e?.uploadMessage ?? errorMessage(e?.code)}` });
  } finally {
    if (uploadingRoom === roomId) uploadingRoom = null;
    state.sending = false;
    if (!state.closed) {
      renderImageStatus();
      el.input.focus();
    }
  }
}

async function sendMessage() {
  const text = cleanText(el.input.value);
  const roomId = state.selectedId;
  if (text === null || state.sending || !roomId) return;

  const roomRef = doc(db, 'support_rooms', roomId);
  const messageRef = doc(collection(roomRef, 'messages'));
  const batch = writeBatch(db);
  batch.set(messageRef, messageData(state.uid, state.role, text, fv));
  batch.update(roomRef, sendUpdateData(state.role, text, messageRef.id, fv));

  state.sending = true;
  el.input.value = '';
  el.warn.hidden = true;
  state.markWarned = false;
  syncComposer();
  try {
    // Mất mạng: commit chờ tới khi có mạng (như app khách), ô nhập của mọi phòng khóa trong lúc đó.
    await batch.commit();
  } catch (e) {
    if (state.closed) return;
    if (roomId === state.selectedId) {
      el.input.value = el.input.value || text; // không làm mất nội dung nhân viên vừa soạn
      el.warn.textContent = errorMessage(e.code);
    } else {
      // Đã sang phòng khác: nội dung về nháp của phòng cũ, ô nhập đang mở không đổi.
      drafts.set(roomId, text);
      const name = state.rooms.find((r) => r.id === roomId)?.name ?? roomId;
      el.warn.textContent = `Chưa gửi được tin cho ${name}. ${errorMessage(e.code)} Nội dung vẫn được giữ ở phòng đó.`;
    }
    el.warn.hidden = false;
    state.markWarned = false; // cảnh báo giờ là lỗi gửi tin: đánh dấu thành công không được ẩn nó
  }
  state.sending = false;
  syncComposer();
  el.input.focus();
}

// ---------- Sự kiện ----------

el.form.addEventListener('submit', (event) => {
  event.preventDefault();
  sendMessage();
});
el.input.addEventListener('input', syncComposer);
el.input.addEventListener('keydown', (event) => {
  if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
    event.preventDefault();
    sendMessage();
  }
});
el.attach.addEventListener('click', () => el.file.click());
el.file.addEventListener('change', () => {
  const file = el.file.files?.[0];
  el.file.value = ''; // chọn lại cùng một ảnh vẫn phát sự kiện change
  sendImage(file);
});
el.imageRetry.addEventListener('click', () => {
  const job = failedImages.get(state.selectedId);
  if (job && !state.sending) deliverImage(state.selectedId, job);
});
el.imageCancel.addEventListener('click', () => {
  const job = failedImages.get(state.selectedId);
  failedImages.delete(state.selectedId);
  if (job && job.text !== IMAGE_TEXT && !el.input.value) el.input.value = job.text; // trả lại chú thích đã gõ
  renderImageStatus();
});
el.retry.addEventListener('click', connect);
el.loadOlder.addEventListener('click', loadOlderMessages);
el.loadRooms.addEventListener('click', loadMoreRooms);

document.addEventListener('visibilitychange', () => {
  if (document.visibilityState === 'visible') {
    recheckSessionSoon();
    markSelectedRead();
  }
});
window.addEventListener('offline', () => { if (state.uid && !state.closed) el.banner.hidden = false; });
setInterval(checkSession, SESSION_CHECK_MS);

// SDK không làm mới được phiên (refresh token bị thu hồi): không để trang tiếp tục như đã kết nối.
onAuthStateChanged(auth, (user) => {
  if (!user && state.uid && !state.closed) {
    state.uid = null;
    fail('auth/user-token-expired');
  }
});

syncComposer();
connect();
