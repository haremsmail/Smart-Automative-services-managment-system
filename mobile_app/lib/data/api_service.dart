import '../core/api_client.dart';
import '../models/models.dart';

/// 🔌 هەموو ناونیشانەکانی API، هەر یەکێک وەک فەنکشنێک.
/// شاشەکان ڕاستەوخۆ HTTP بەکارناهێنن؛ تەنها ئەم پۆلە.
class ApiService {
  final ApiClient client;
  ApiService(this.client);

  List<T> _list<T>(dynamic res, T Function(Map<String, dynamic>) map) =>
      ((res['data'] ?? []) as List).map((e) => map(e as Map<String, dynamic>)).toList();

  // ------------------------------------------------------------ 🔐 هەژمار

  /// ⬅️ {token, customer}
  Future<Map<String, dynamic>> register({
    required String fullName,
    required String phone,
    required String password,
    String? email,
    String? plateNumber,
  }) async =>
      await client.post('/register', {
        'full_name': fullName,
        'phone': phone,
        'password': password,
        'password_confirmation': password,
        if (email != null && email.isNotEmpty) 'email': email,
        if (plateNumber != null && plateNumber.isNotEmpty) 'plate_number': plateNumber,
        'device_name': 'AutoMaster App',
      });

  Future<Map<String, dynamic>> login(String phone, String password) async =>
      await client.post('/login', {'phone': phone, 'password': password, 'device_name': 'AutoMaster App'});

  Future<void> logout() => client.post('/logout');

  // ------------------------------------------------------------ 👤 پرۆفایل

  Future<Customer> me() async => Customer.fromJson((await client.get('/me'))['data']);

  Future<Customer> updateProfile({required String fullName, String? email, String? whatsapp, String? address}) async =>
      Customer.fromJson((await client.put('/me', {
        'full_name': fullName,
        'email': email,
        'whatsapp': whatsapp,
        'address': address,
      }))['data']);

  Future<Customer> updateLocation(double lat, double lng, {String? address}) async =>
      Customer.fromJson((await client.put('/me/location', {
        'latitude': lat,
        'longitude': lng,
        'address': ?address,
      }))['data']);

  Future<void> changePassword(String current, String next) => client.put('/me/password', {
        'current_password': current,
        'password': next,
        'password_confirmation': next,
      });

  // ------------------------------------------------------------ 🚗 ئۆتۆمبێل

  Future<List<Vehicle>> vehicles() async => _list(await client.get('/vehicles'), Vehicle.fromJson);

  Future<Vehicle> addVehicle(Map<String, dynamic> data) async =>
      Vehicle.fromJson((await client.post('/vehicles', data))['data']);

  Future<Vehicle> updateVehicle(int id, Map<String, dynamic> data) async =>
      Vehicle.fromJson((await client.put('/vehicles/$id', data))['data']);

  Future<List<HistoryItem>> history(int vehicleId) async =>
      _list(await client.get('/vehicles/$vehicleId/history'), HistoryItem.fromJson);

  /// 🛡️📡 M10/M11: گەرەنتی، کۆدی کێشە و چاککردنەوەی داهاتوو
  Future<Map<String, dynamic>> vehicleCare(int vehicleId) async =>
      (await client.get('/vehicles/$vehicleId/care'))['data'] as Map<String, dynamic>;

  // ------------------------------------------------------------ 📋 گشتی

  Future<List<Branch>> branches() async => _list(await client.get('/branches'), Branch.fromJson);

  Future<List<ServiceItem>> services() async => _list(await client.get('/services'), ServiceItem.fromJson);

  Future<List<IssueType>> issueTypes() async => _list(await client.get('/issue-types'), IssueType.fromJson);

  /// ⬅️ (کاتەکان، ماوە بە خولەک، کۆی نرخ)
  Future<(List<Slot>, int, double)> slots(int branchId, String date, List<int> serviceIds) async {
    final res = await client.get('/slots', query: {
      'branch_id': '$branchId',
      'date': date,
      'service_ids[]': serviceIds.map((e) => '$e').toList(),
    });
    return (_list(res, Slot.fromJson), res['duration_minutes'] as int, (res['total_price'] as num).toDouble());
  }

  // ------------------------------------------------------------ 📅 نۆرە

  Future<List<Appointment>> appointments() async => _list(await client.get('/appointments'), Appointment.fromJson);

  Future<Appointment> bookAppointment({
    required int vehicleId,
    required int branchId,
    required List<int> serviceIds,
    required String scheduledAt,
    String? notes,
  }) async =>
      Appointment.fromJson((await client.post('/appointments', {
        'vehicle_id': vehicleId,
        'branch_id': branchId,
        'service_ids': serviceIds,
        'scheduled_at': scheduledAt,
        if (notes != null && notes.isNotEmpty) 'customer_notes': notes,
      }))['data']);

  Future<Appointment> cancelAppointment(int id) async =>
      Appointment.fromJson((await client.post('/appointments/$id/cancel'))['data']);

  // ------------------------------------------------------------ 🚨 داواکاری چاککردنەوە

  Future<List<RepairRequest>> repairRequests() async =>
      _list(await client.get('/repair-requests'), RepairRequest.fromJson);

  Future<RepairRequest> repairRequest(int id) async =>
      RepairRequest.fromJson((await client.get('/repair-requests/$id'))['data']);

  Future<RepairRequest> sendRepairRequest({
    required int vehicleId,
    required String issueType,
    required double latitude,
    required double longitude,
    String? description,
    String? locationNote,
  }) async =>
      RepairRequest.fromJson((await client.post('/repair-requests', {
        'vehicle_id': vehicleId,
        'issue_type': issueType,
        'latitude': latitude,
        'longitude': longitude,
        if (description != null && description.isNotEmpty) 'description': description,
        if (locationNote != null && locationNote.isNotEmpty) 'location_note': locationNote,
      }))['data']);

  Future<RepairRequest> cancelRepairRequest(int id, {String? reason}) async =>
      RepairRequest.fromJson((await client.post('/repair-requests/$id/cancel', {'reason': ?reason}))['data']);

  // ------------------------------------------------------------ 🔍 M4: ڕاپۆرتی تەندروستی

  Future<List<InspectionReport>> inspections() async => _list(await client.get('/inspections'), InspectionReport.fromJson);

  Future<InspectionReport> inspection(int id) async =>
      InspectionReport.fromJson((await client.get('/inspections/$id'))['data']);

  // ------------------------------------------------------------ ✅ M5: پەسەندکردن

  Future<List<Estimate>> estimates() async => _list(await client.get('/estimates'), Estimate.fromJson);

  // ------------------------------------------------------------ 🔧 M6: پێشکەوتنی چاککردنەوە

  Future<List<WorkOrderProgress>> workOrders() async => _list(await client.get('/work-orders'), WorkOrderProgress.fromJson);

  /// 🧾 M8: پسوولەکانم
  Future<List<CustomerInvoice>> invoices() async => _list(await client.get('/invoices'), CustomerInvoice.fromJson);

  // ------------------------------------------------------------ 🔔 Firebase (Push)

  /// ناونیشانی Firebase ی ئەم مۆبایلە دەنێرێت بۆ سێرڤەر، تا ئاگادارکردنەوەی بۆ بنێرێت
  Future<void> registerDevice(String token, String platform) =>
      client.post('/device-token', {'token': token, 'platform': platform});

  /// پێش دەرچوون: ئیتر ئاگادارکردنەوە بۆ ئەم مۆبایلە نەنێرە
  Future<void> unregisterDevice(String token) => client.delete('/device-token', {'token': token});

  Future<Estimate> estimate(int id) async => Estimate.fromJson((await client.get('/estimates/$id'))['data']);

  /// decisions: {lineId: 'approved' | 'declined'}
  Future<Estimate> decideEstimate(int id, Map<int, String> decisions) async => Estimate.fromJson((await client.post('/estimates/$id/decide', {
        'decisions': decisions.map((k, v) => MapEntry('$k', v)),
      }))['data']);
}
