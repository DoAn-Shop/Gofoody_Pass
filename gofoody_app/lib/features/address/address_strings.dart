import '../../core/utils/money.dart';
import '../../core/l10n/tr.dart';

/// Đường dẫn sổ địa chỉ: dưới /me → cần đăng nhập (AuthRoutes.protected).
abstract final class AddressRoutes {
  static const list = '/me/addresses';
  static const form = '/me/addresses/form'; // extra: AddressFormArgs
  static const picker = '/me/addresses/pick'; // extra: LatLng? vị trí ban đầu; pop trả PickedPlace
}

/// Chuỗi feature địa chỉ giao hàng.
abstract final class AddressStrings {
  // Danh sách
  static const title = Tr('Địa chỉ giao hàng', 'Delivery addresses');
  static const add = Tr('Thêm địa chỉ', 'Add address');
  static const empty = Tr('Chưa có địa chỉ nào', 'No addresses yet');
  static const emptyHint = Tr('Thêm địa chỉ để giao hàng nhanh hơn.', 'Add an address for faster delivery.');
  static const defaultLabel = Tr('Mặc định', 'Default');
  static const outOfRange = Tr('Địa chỉ này đang ngoài vùng giao hàng.', 'This address is outside the delivery area.');
  static Tr feeEstimate(double km, int? fee) => Tr('${distance(km).vi} · ${feeText(fee).vi}', '${distance(km).en} · ${feeText(fee).en}');
  static Tr feeText(int? fee) => Tr(fee == null ? '' : (fee == 0 ? 'Miễn phí giao' : 'Phí giao ${formatVnd(fee)}'), fee == null ? '' : (fee == 0 ? 'Free delivery' : 'Delivery fee ${formatVnd(fee)}'));
  static const edit = Tr('Sửa', 'Edit');
  static const setDefault = Tr('Đặt mặc định', 'Set as default');
  static const delete = Tr('Xóa', 'Delete');
  static const moreActions = Tr('Thao tác khác', 'More actions');
  static const deleteTitle = Tr('Xóa địa chỉ?', 'Delete address?');
  static Tr deleteBody(String address) => Tr('Địa chỉ "$address" sẽ bị xóa khỏi sổ địa chỉ.', 'The address "$address" will be removed from your address book.');
  static const cancel = Tr('Hủy', 'Cancel');
  static const deleted = Tr('Đã xóa địa chỉ', 'Address deleted');
  static const defaultSet = Tr('Đã đặt làm địa chỉ mặc định', 'Set as default address');

  // Form
  static const newTitle = Tr('Thêm địa chỉ', 'Add address');
  static const editTitle = Tr('Sửa địa chỉ', 'Edit address');
  static const receiverName = Tr('Tên người nhận', 'Recipient name');
  static const receiverPhone = Tr('Số điện thoại', 'Phone number');
  static const addressLine = Tr('Số nhà, tên đường', 'House number, street');
  static const ward = Tr('Phường/Xã', 'Ward/Commune');
  static const district = Tr('Quận/Huyện', 'District');
  static const city = Tr('Tỉnh/Thành phố', 'Province/City');
  static const note = Tr('Ghi chú cho shipper (không bắt buộc)', 'Note for the shipper (optional)');
  static const makeDefault = Tr('Đặt làm địa chỉ mặc định', 'Set as default address');
  static const makeDefaultHint = Tr('Được chọn sẵn khi đặt hàng', 'Pre-selected when you place an order');
  static const defaultLocked = Tr('Đang là địa chỉ mặc định. Muốn đổi, hãy đặt địa chỉ khác làm mặc định.', 'This is your default address. To change it, set another address as default.');
  static const changeLocation = Tr('Đổi vị trí', 'Change location');
  static const pinnedLocation = Tr('Vị trí đã ghim', 'Pinned location');
  static const save = Tr('Lưu địa chỉ', 'Save address');
  static const saved = Tr('Đã lưu địa chỉ', 'Address saved');
  static const required = Tr('Vui lòng nhập thông tin này', 'Please fill in this field');
  static Tr tooLong(int max) => Tr('Tối đa $max ký tự', 'Up to $max characters');

  // Chọn vị trí
  static const searchHint = Tr('Tìm địa chỉ…', 'Search for an address…');
  static const searchNotFound = Tr('Không tìm thấy địa chỉ. Hãy kéo bản đồ để ghim hoặc nhập tay ở bước sau.', 'Address not found. Drag the map to pin it, or enter it manually in the next step.');
  static const myLocation = Tr('Lấy vị trí hiện tại', 'Use current location');
  static const useThis = Tr('Dùng vị trí này', 'Use this location');
  static const quoting = Tr('Đang tính phí giao…', 'Calculating delivery fee…');
  static Tr distance(double km) => Tr('Cách cửa hàng ${km.toStringAsFixed(1)} km', '${km.toStringAsFixed(1)} km from the store');
  static Tr outOfRangeMax(num maxKm) => Tr('Ngoài vùng giao hàng (tối đa $maxKm km). Hãy chọn vị trí gần cửa hàng hơn.', 'Outside the delivery area (max $maxKm km). Please choose a location closer to the store.');
  static const unknownPlace = Tr('Chưa xác định được tên địa điểm, bạn có thể nhập tay ở bước sau.', 'Could not identify the place name. You can enter it manually in the next step.');
  static const storeLabel = Tr('Cửa hàng', 'Store');
  static const mapNotConfigured = Tr('Chưa cấu hình bản đồ', 'Map is not configured');
  static const mapNotConfiguredHint = Tr('Bạn vẫn có thể dùng "Lấy vị trí hiện tại" hoặc ô tìm địa chỉ.', 'You can still use "Use current location" or the address search box.');
  static const attributionTitle = Tr('Nguồn bản đồ', 'Map sources');
  static const attributionMapTiler = '© MapTiler';
  static const attributionOsm = '© OpenStreetMap contributors';
  static const mapTilerLogo = Tr('MapTiler – mở trang maptiler.com', 'MapTiler – open maptiler.com');
  static const linkFailed = Tr('Không mở được liên kết. Hãy thử lại.', 'Could not open the link. Please try again.');
  static const close = Tr('Đóng', 'Close');
  static const locating = Tr('Đang lấy vị trí…', 'Getting your location…');

  // Quyền vị trí
  static const serviceOff = Tr('Dịch vụ định vị đang tắt.', 'Location services are turned off.');
  static const turnOnService = Tr('Bật định vị', 'Turn on location');
  static const permissionDenied = Tr('Bạn chưa cho phép GoFoody dùng vị trí. Có thể kéo bản đồ để chọn tay.', 'You have not allowed GoFoody to use your location. You can drag the map to choose manually.');
  static const permissionDeniedForever = Tr('Quyền vị trí đã bị chặn. Mở cài đặt để cấp lại, hoặc kéo bản đồ để chọn tay.', 'Location permission is blocked. Open settings to allow it again, or drag the map to choose manually.');
  static const openSettings = Tr('Mở cài đặt', 'Open settings');
  static const locationUnavailable = Tr('Không lấy được vị trí hiện tại. Hãy thử lại hoặc kéo bản đồ.', 'Could not get your current location. Try again or drag the map.');
  static const approximate = Tr('Đang dùng vị trí gần đúng, hãy kéo ghim tới đúng chỗ.', 'Using an approximate location – drag the pin to the exact spot.');
}
