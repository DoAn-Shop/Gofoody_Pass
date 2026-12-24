// và chọn nhiều dòng ở Sản phẩm/Lô hàng.
// Máy chủ luôn kiểm lại; JS tắt thì vẫn lưu được form ảnh, còn thanh chọn nhiều vẫn ẩn và nút xác nhận vẫn khóa.
const mb = (bytes) => `${Math.round((bytes / 1048576) * 10) / 10}`.replace('.', ',') + ' MB';

// files: [{name, size}]; kept = số ảnh cũ còn giữ; maxTotal = post_max_size (0 = không giới hạn). Trả câu lỗi hoặc ''.
export function imageProblem(files, { kept, maxCount, maxFile, maxTotal }) {
  const big = files.find((f) => f.size > maxFile);
  if (big) return `Ảnh ${big.name} lớn hơn ${mb(maxFile)}.`;
  if (kept + files.length > maxCount) return `Tối đa ${maxCount} ảnh: đang giữ ${kept}, chọn thêm ${files.length}. Hãy gỡ bớt hoặc chọn ít ảnh hơn.`;
  // Chừa 64 KB cho phần chữ của form.
  if (maxTotal && files.reduce((sum, f) => sum + f.size, 0) + 65536 > maxTotal) {
    return `Tổng dung lượng ảnh vượt giới hạn ${mb(maxTotal)} của một lần lưu. Hãy chọn ít ảnh hơn rồi lưu thêm lần nữa.`;
  }
  return '';
}

// Đủ ảnh thì ẩn ô chọn thêm. Còn lỗi thì phải để hiện: trình duyệt không báo được lỗi của ô đang ẩn.
export const hidesAddTile = ({ multiple, used, maxCount, message }) => multiple && message === '' && used >= maxCount;

// items: dataset của các ô đã tích.
export function bulkSummary(items) {
  return {
    count: items.length,
    labels: items.map((d) => d.bulkLabel),
    disposal: items.reduce((sum, d) => sum + Number(d.bulkDisposal || 0), 0),
  };
}

// Bỏ một ảnh mới chưa lưu. primary: giá trị primary_image đang chọn ("new:<thứ tự>" hoặc id ảnh cũ); null = ảnh chính vừa bị bỏ.
export function dropImage(files, primary, index) {
  const at = /^new:/.test(primary ?? '') ? Number(primary.slice(4)) : -1;
  const next = at === index ? null : at > index ? `new:${at - 1}` : primary;
  return { files: files.filter((_, i) => i !== index), primary: next };
}

// Gửi lời mời thì bỏ cả hai ô mật khẩu khỏi kiểm tra của trình duyệt và dữ liệu gửi đi.
export function initInvite(toggle) {
  const fields = toggle.form.querySelectorAll('[data-password-field]');
  const sync = () => fields.forEach(box => {
    const input = box.querySelector('input');
    box.hidden = toggle.checked;
    input.disabled = toggle.checked;
    input.required = !toggle.checked;
  });
  toggle.addEventListener('change', sync);
  sync();
}

export function fieldChanged(el) {
  if (el.disabled) return false;
  if (el.type === 'checkbox' || el.type === 'radio') return el.checked !== el.defaultChecked;
  if (el.type === 'select-one') {
    const options = [...el.options];
    return el.value !== (options.find((o) => o.defaultSelected) ?? options[0])?.value;
  }
  return !['hidden', 'file', 'submit', 'button', 'fieldset'].includes(el.type) && el.value !== el.defaultValue;
}

export function unsavedText({ fields, added, removed, primary }) {
  const parts = [fields && 'thông tin', added && `${added} ảnh mới`, removed && `gỡ ${removed} ảnh`, primary && 'đổi ảnh chính'].filter(Boolean);
  return parts.length ? `Có thay đổi chưa lưu: ${parts.join(', ')}` : '';
}

const make = (tag, className, text = '') => Object.assign(document.createElement(tag), { className, textContent: text });

function initImages(box) {
  const input = box.querySelector('input[type=file]');
  const preview = box.querySelector('[data-image-preview]');
  const error = box.querySelector('[data-image-error]');
  const count = box.querySelector('[data-image-count]');
  const removes = [...box.querySelectorAll('[data-image-remove]')];
  const add = input.closest('label');
  const { maxCount, maxFile, maxTotal } = input.dataset;
  const serverError = input.getAttribute('aria-invalid') === 'true';
  let files = [...input.files];
  let urls = [];

  const validate = () => {
    const kept = removes.filter((r) => !r.checked).length;
    const message = imageProblem(files, {
      kept: input.multiple ? kept : 0,
      maxCount: Number(maxCount), maxFile: Number(maxFile), maxTotal: Number(maxTotal),
    });
    input.setCustomValidity(message);
    // Lỗi máy chủ báo còn hiệu lực cho tới khi chọn ảnh mới.
    input.setAttribute('aria-invalid', message !== '' || (serverError && !files.length));
    error.textContent = message;
    error.hidden = message === '';
    add.hidden = hidesAddTile({ multiple: input.multiple, used: kept + files.length, maxCount: Number(maxCount), message });
    if (count) count.textContent = `${kept + files.length} / ${maxCount} ảnh`;
  };

  const chosen = () => box.querySelector('input[name=primary_image]:checked')?.value ?? null;

  const render = (primary) => {
    urls.forEach((url) => URL.revokeObjectURL(url));
    urls = files.map((file) => URL.createObjectURL(file));
    preview.replaceChildren(...files.map((file, i) => {
      const item = make('li', 'tile is-new');
      const img = make('img');
      img.src = urls[i];
      img.alt = `Ảnh mới ${i + 1}: ${file.name}`;
      const tags = make('p', 'tile-tags');
      tags.append(make('span', 'pill pill-warn', 'Ảnh mới, chưa lưu'), make('span', 'pill when-main', 'Ảnh chính'));
      const actions = make('div', 'tile-actions');
      if (input.multiple) {
        const label = make('label', 'tile-btn set-main');
        const radio = Object.assign(make('input'), { type: 'radio', name: 'primary_image', value: `new:${i}` });
        radio.checked = radio.value === primary;
        radio.setAttribute('aria-label', `Đặt ảnh mới ${i + 1} làm ảnh chính`);
        label.append(radio, 'Đặt chính');
        actions.append(label);
      }
      const drop = Object.assign(make('button', 'tile-btn', 'Bỏ ảnh này'), { type: 'button' });
      drop.setAttribute('aria-label', `Bỏ ảnh mới ${i + 1}: ${file.name}`);
      drop.addEventListener('click', () => {
        const left = dropImage(files, chosen(), i);
        ({ files } = left);
        commit(left.primary);
        input.focus();
      });
      actions.append(drop);
      item.append(img, tags, actions);
      return item;
    }));
    preview.hidden = files.length === 0;
    // Ảnh chính vừa bị bỏ hoặc sản phẩm chưa có ảnh: về ảnh chính ban đầu, không có thì ảnh đầu tiên.
    const radios = [...box.querySelectorAll('input[name=primary_image]')];
    if (radios.length && !radios.some((r) => r.checked)) (radios.find((r) => r.defaultChecked) ?? radios[0]).checked = true;
    validate();
  };

  // Ô chọn tệp chỉ giữ lần chọn cuối: ghi lại đủ danh sách để form gửi đúng các ảnh đang xem trước.
  const commit = (primary) => {
    const data = new DataTransfer();
    files.forEach((file) => data.items.add(file));
    input.files = data.files;
    render(primary);
    input.dispatchEvent(new Event('input', { bubbles: true }));
  };

  input.addEventListener('change', () => {
    if (!input.files.length) return commit(chosen()); // đóng hộp chọn tệp mà không chọn: giữ ảnh đang có
    files = input.multiple ? [...files, ...input.files] : [...input.files];
    commit(chosen());
    if (add.hidden) preview.querySelector('li:last-child button')?.focus();
  });
  removes.forEach((r) => r.addEventListener('change', validate));
  box.classList.add('is-enhanced');
  render(chosen());
}

function initUnsaved(note) {
  const form = note.closest('form');
  const sync = () => {
    const fields = [...form.elements];
    const isImage = (el) => el.name === 'primary_image' || 'imageRemove' in el.dataset;
    note.textContent = unsavedText({
      fields: fields.some((el) => !isImage(el) && fieldChanged(el)),
      added: form.querySelector('input[type=file]')?.files.length ?? 0,
      removed: form.querySelectorAll('[data-image-remove]:checked').length,
      primary: fields.some((el) => el.name === 'primary_image' && el.defaultChecked && !el.checked),
    }) || (form.querySelector('[data-unsaved="1"]') ? 'Có thay đổi chưa lưu' : '');
  };
  form.addEventListener('input', sync);
  form.addEventListener('change', sync);
  sync();
}

export function initBulk(form) {
  const items = [...document.querySelectorAll(`[data-bulk-label][form="${form.id}"]`)];
  const all = document.querySelector(`[data-bulk-all="${form.id}"]`);
  const bar = form.querySelector('[data-bulk-bar]');
  const open = form.querySelector('[data-bulk-open]');
  const dialog = form.querySelector('dialog');
  const chosen = () => items.filter((i) => i.checked);

  const sync = () => {
    const { count, labels, disposal } = bulkSummary(chosen().map((i) => i.dataset));
    form.querySelectorAll('[data-bulk-count]').forEach((el) => { el.textContent = count; });
    form.querySelectorAll('[data-bulk-disposal]').forEach((el) => { el.textContent = disposal; });
    form.querySelector('[data-bulk-list]').replaceChildren(...labels.map((text) => {
      const li = document.createElement('li');
      li.textContent = text;
      return li;
    }));
    bar.hidden = count === 0;
    all.checked = count > 0 && count === items.length;
    all.indeterminate = count > 0 && count < items.length;
  };

  items.forEach((i) => i.addEventListener('change', sync));
  const setAll = (checked) => { items.forEach((i) => { i.checked = checked; }); sync(); };
  all.addEventListener('change', () => setAll(all.checked));
  form.querySelector('[data-bulk-clear]').addEventListener('click', () => { setAll(false); all.focus(); });
  open.addEventListener('click', () => dialog.showModal());
  form.querySelector('[data-bulk-cancel]').addEventListener('click', () => dialog.close());
  // Enter trên ô tích cũng gửi form: luôn phải qua hộp xác nhận.
  form.addEventListener('submit', (e) => {
    if (dialog.open) return;
    e.preventDefault();
    if (chosen().length) dialog.showModal();
  });
  form.querySelector('button[type=submit]').disabled = false;
  sync();
}

// Mục được chép lại mỗi lần mở hộp nên luôn đúng với lựa chọn hiện tại.
export function initBulkCopy(form) {
  const items = [...document.querySelectorAll(`[data-bulk-label][form="${form.dataset.bulkCopy}"]`)];
  const dialog = form.querySelector('dialog');
  document.querySelector(`[data-bulk-open-for="${form.id}"]`).addEventListener('click', () => {
    const chosen = items.filter((i) => i.checked);
    form.querySelector('[data-bulk-count]').textContent = chosen.length;
    form.querySelector('[data-bulk-list]').replaceChildren(...chosen.map((i) => Object.assign(document.createElement('li'), { textContent: i.dataset.bulkLabel })));
    form.querySelector('[data-bulk-ids]').replaceChildren(...chosen.map((i) => Object.assign(document.createElement('input'), { type: 'hidden', name: 'ids[]', value: i.value })));
    dialog.showModal();
  });
  form.querySelector('[data-bulk-cancel]').addEventListener('click', () => dialog.close());
  form.addEventListener('submit', (e) => { if (!dialog.open) e.preventDefault(); });
  form.querySelector('button[type=submit]').disabled = false;
}

if (typeof document !== 'undefined') {
  document.querySelectorAll('[data-image-fields]').forEach(initImages);
  document.querySelectorAll('[data-invite]').forEach(initInvite);
  document.querySelectorAll('[data-unsaved-note]').forEach(initUnsaved);
  document.querySelectorAll('form[data-bulk]').forEach(initBulk);
  document.querySelectorAll('form[data-bulk-copy]').forEach(initBulkCopy);
}
