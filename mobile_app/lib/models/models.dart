/// 📐 داتاکانی ئەپ، هەمان شێوەی JSON ی API (docs/API.md).
library;

double? _d(dynamic v) => v == null ? null : (v as num).toDouble();
DateTime? _t(dynamic v) => v == null ? null : DateTime.tryParse(v.toString())?.toLocal();

class GeoPoint {
  final double latitude;
  final double longitude;
  const GeoPoint(this.latitude, this.longitude);

  static GeoPoint? fromJson(dynamic j) =>
      j == null ? null : GeoPoint((j['latitude'] as num).toDouble(), (j['longitude'] as num).toDouble());
}

class Customer {
  final int id;
  final String fullName;
  final String phone;
  final String? whatsapp;
  final String? email;
  final String? address;
  final GeoPoint? location;
  final int? vehiclesCount;

  Customer.fromJson(Map<String, dynamic> j)
      : id = j['id'],
        fullName = j['full_name'] ?? '',
        phone = j['phone'] ?? '',
        whatsapp = j['whatsapp'],
        email = j['email'],
        address = j['address'],
        location = GeoPoint.fromJson(j['location']),
        vehiclesCount = j['vehicles_count'];

  String get firstName => fullName.split(' ').first;
}

class Vehicle {
  final int id;
  final String title;
  final String plateNumber;
  final String? vin;
  final String make;
  final String model;
  final int? year;
  final String? color;
  final String? engineType;
  final String? engineLabel;
  final String? transmission;
  final String? transmissionLabel;
  final int currentMileage;

  Vehicle.fromJson(Map<String, dynamic> j)
      : id = j['id'],
        title = j['title'] ?? '',
        plateNumber = j['plate_number'] ?? '',
        vin = j['vin'],
        make = j['make'] ?? '',
        model = j['model'] ?? '',
        year = j['year'],
        color = j['color'],
        engineType = j['engine_type'],
        engineLabel = j['engine_type_label'],
        transmission = j['transmission'],
        transmissionLabel = j['transmission_label'],
        currentMileage = j['current_mileage'] ?? 0;
}

class HistoryItem {
  final String type;
  final DateTime? date;
  final String title;
  final String? status;
  final int? mileage;
  final String? details;

  HistoryItem.fromJson(Map<String, dynamic> j)
      : type = j['type'],
        date = _t(j['date']),
        title = j['title'] ?? '',
        status = j['status'],
        mileage = j['mileage'],
        details = j['details'];
}

class Branch {
  final int id;
  final String name;
  final String? phone;
  final GeoPoint? location;

  Branch.fromJson(Map<String, dynamic> j)
      : id = j['id'],
        name = j['name'] ?? '',
        phone = j['phone'],
        location = GeoPoint.fromJson(j['location']);
}

class ServiceItem {
  final int id;
  final String category;
  final String name;
  final double hours;
  final double price;

  ServiceItem.fromJson(Map<String, dynamic> j)
      : id = j['id'],
        category = j['category'] ?? '',
        name = j['name'] ?? '',
        hours = _d(j['hours']) ?? 0,
        price = _d(j['price']) ?? 0;
}

class Slot {
  final String time;
  final DateTime scheduledAt;

  Slot.fromJson(Map<String, dynamic> j)
      : time = j['time'],
        scheduledAt = _t(j['scheduled_at'])!;
}

class IssueType {
  final String key;
  final String label;

  IssueType.fromJson(Map<String, dynamic> j)
      : key = j['key'],
        label = j['label'];
}

class Appointment {
  final int id;
  final String reference;
  final String status;
  final String statusLabel;
  final DateTime? scheduledAt;
  final int durationMinutes;
  final String? branchName;
  final String? branchPhone;
  final String? vehiclePlate;
  final String? vehicleTitle;
  final String? technician;
  final List<Map<String, dynamic>> services;
  final double? totalPrice;
  final bool canCancel;

  Appointment.fromJson(Map<String, dynamic> j)
      : id = j['id'],
        reference = j['reference'] ?? '',
        status = j['status'],
        statusLabel = j['status_label'] ?? '',
        scheduledAt = _t(j['scheduled_at']),
        durationMinutes = j['duration_minutes'] ?? 0,
        branchName = j['branch']?['name'],
        branchPhone = j['branch']?['phone'],
        vehiclePlate = j['vehicle']?['plate_number'],
        vehicleTitle = j['vehicle']?['title'],
        technician = j['technician'],
        services = ((j['services'] ?? []) as List).cast<Map<String, dynamic>>(),
        totalPrice = _d(j['total_price']),
        canCancel = j['can_cancel'] ?? false;

  bool get isActive => ['pending', 'scheduled', 'arrived'].contains(status);
}

class RepairRequest {
  final int id;
  final String reference;
  final String status;
  final String statusLabel;
  final String issueType;
  final String issueLabel;
  final String? description;
  final GeoPoint location;
  final String? locationNote;
  final String? vehiclePlate;
  final String? vehicleTitle;
  final String? branchName;
  final String? branchPhone;
  final double? distanceKm;
  final String? technicianName;
  final String? technicianPhone;
  /// 📡 شوێنی ڕاستەوخۆی وەستا (تەنها کاتێک لە ڕێگادایە یان گەیشتووە)
  final GeoPoint? technicianLocation;
  final double? technicianDistanceKm;
  final DateTime? technicianLocationAt;
  final String? resolutionNotes;
  final String? cancelReason;
  final bool canCancel;
  final DateTime? createdAt;
  final DateTime? dispatchedAt;
  final DateTime? arrivedAt;
  final DateTime? closedAt;

  RepairRequest.fromJson(Map<String, dynamic> j)
      : id = j['id'],
        reference = j['reference'] ?? '',
        status = j['status'],
        statusLabel = j['status_label'] ?? '',
        issueType = j['issue_type'],
        issueLabel = j['issue_label'] ?? '',
        description = j['description'],
        location = GeoPoint.fromJson(j['location'])!,
        locationNote = j['location']?['note'],
        vehiclePlate = j['vehicle']?['plate_number'],
        vehicleTitle = j['vehicle']?['title'],
        branchName = j['branch']?['name'],
        branchPhone = j['branch']?['phone'],
        distanceKm = _d(j['distance_km']),
        technicianName = j['technician']?['name'],
        technicianPhone = j['technician']?['phone'],
        technicianLocation = GeoPoint.fromJson(j['technician_location']),
        technicianDistanceKm = _d(j['technician_location']?['distance_km']),
        technicianLocationAt = _t(j['technician_location']?['updated_at']),
        resolutionNotes = j['resolution_notes'],
        cancelReason = j['cancel_reason'],
        canCancel = j['can_cancel'] ?? false,
        createdAt = _t(j['timeline']?['created_at']),
        dispatchedAt = _t(j['timeline']?['dispatched_at']),
        arrivedAt = _t(j['timeline']?['arrived_at']),
        closedAt = _t(j['timeline']?['closed_at']);

  bool get isOpen => ['pending', 'accepted', 'dispatched', 'arrived'].contains(status);

  /// هەنگاوی ئێستا لە هێڵی پێشکەوتن (0..4)، یان -1 ئەگەر ڕەتکرابێتەوە/هەڵوەشابێتەوە
  int get step => switch (status) {
        'pending' => 0,
        'accepted' => 1,
        'dispatched' => 2,
        'arrived' => 3,
        'resolved' || 'towed' => 4,
        _ => -1,
      };
}
