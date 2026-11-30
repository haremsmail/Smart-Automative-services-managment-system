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

// ============================================================ 🔍 M4: ڕاپۆرتی تەندروستی

class InspectionMediaItem {
  final String type; // photo | video
  final String url;
  final String? aiSummary;

  InspectionMediaItem.fromJson(Map<String, dynamic> j)
      : type = j['type'] ?? 'photo',
        url = j['url'] ?? '',
        aiSummary = j['ai_summary'];

  bool get isVideo => type == 'video';
}

class InspectionReportItem {
  final int id;
  final String? category;
  final String name;
  final String condition; // good | fair | poor
  final String conditionLabel;
  final String? notes;
  final List<InspectionMediaItem> media;

  InspectionReportItem.fromJson(Map<String, dynamic> j)
      : id = j['id'],
        category = j['category'],
        name = j['name'] ?? '',
        condition = j['condition'] ?? 'pending',
        conditionLabel = j['condition_label'] ?? '',
        notes = j['notes'],
        media = ((j['media'] ?? []) as List).map((e) => InspectionMediaItem.fromJson(e as Map<String, dynamic>)).toList();

  String get emoji => switch (condition) { 'good' => '🟢', 'fair' => '🟡', 'poor' => '🔴', _ => '⚪' };
  bool get needsAttention => condition == 'fair' || condition == 'poor';
}

class InspectionReport {
  final int id;
  final String reference;
  final String? vehiclePlate;
  final String? vehicleTitle;
  final int? healthScore;
  final int good, fair, poor;
  final DateTime? sentAt;
  /// 🔔 کڕیار هێشتا نەیبینیوە
  final bool isNew;
  // تەنها لە وردەکاریدا
  final String? summary;
  final String? inspector;
  final String? reportUrl;
  final List<InspectionReportItem> items;

  InspectionReport.fromJson(Map<String, dynamic> j)
      : id = j['id'],
        reference = j['reference'] ?? '',
        vehiclePlate = j['vehicle']?['plate_number'],
        vehicleTitle = j['vehicle']?['title'],
        healthScore = j['health_score'],
        good = j['counts']?['good'] ?? 0,
        fair = j['counts']?['fair'] ?? 0,
        poor = j['counts']?['poor'] ?? 0,
        sentAt = _t(j['sent_at']),
        isNew = j['is_new'] ?? false,
        summary = j['summary'],
        inspector = j['inspector'],
        reportUrl = j['report_url'],
        items = ((j['items'] ?? []) as List).map((e) => InspectionReportItem.fromJson(e as Map<String, dynamic>)).toList();
}

// ============================================================ 💬 M5: خەمڵاندن و پەسەندکردن

class EstimateLineItem {
  final int id;
  final String description;
  final String type;
  final String priority; // urgent | recommended
  final double? hours;
  final double subtotal;
  final String decision; // pending | approved | declined

  EstimateLineItem.fromJson(Map<String, dynamic> j)
      : id = j['id'],
        description = j['description'] ?? '',
        type = j['type'] ?? 'labor',
        priority = j['priority'] ?? 'recommended',
        hours = _d(j['estimated_hours']),
        subtotal = _d(j['subtotal']) ?? 0,
        decision = j['decision'] ?? 'pending';

  bool get isUrgent => priority == 'urgent';
}

class Estimate {
  final int id;
  final String number;
  final String status;
  final String statusLabel;
  final bool awaitingDecision;
  final String? vehiclePlate;
  final String? vehicleTitle;
  final String? advisorNotes;
  final double grandTotal;
  final double approvedTotal;
  final double totalHours;
  final int? inspectionId;
  final DateTime? sentAt;
  final DateTime? expiresAt;
  final List<EstimateLineItem> lines;

  Estimate.fromJson(Map<String, dynamic> j)
      : id = j['id'],
        number = j['number'] ?? '',
        status = j['status'] ?? '',
        statusLabel = j['status_label'] ?? '',
        awaitingDecision = j['awaiting_decision'] ?? false,
        vehiclePlate = j['vehicle']?['plate_number'],
        vehicleTitle = j['vehicle']?['title'],
        advisorNotes = j['advisor_notes'],
        grandTotal = _d(j['grand_total']) ?? 0,
        approvedTotal = _d(j['approved_total']) ?? 0,
        totalHours = _d(j['total_hours']) ?? 0,
        inspectionId = j['inspection_id'],
        sentAt = _t(j['sent_at']),
        expiresAt = _t(j['expires_at']),
        lines = ((j['lines'] ?? []) as List).map((e) => EstimateLineItem.fromJson(e as Map<String, dynamic>)).toList();
}

// ============================================================ 🔧 M6: پێشکەوتنی چاککردنەوە

class WorkOrderJob {
  final String title;
  final String status; // pending | in_progress | paused | done
  final String statusLabel;
  final String? technician;

  WorkOrderJob.fromJson(Map<String, dynamic> j)
      : title = j['title'] ?? '',
        status = j['status'] ?? 'pending',
        statusLabel = j['status_label'] ?? '',
        technician = j['technician'];
}

class WorkOrderProgress {
  final int id;
  final String number;
  final String status; // open | in_progress | qc | ready | delivered
  final String statusLabel;
  final String? vehiclePlate;
  final String? vehicleTitle;
  final int done;
  final int total;
  final DateTime? readyAt;
  final List<WorkOrderJob> jobs;

  WorkOrderProgress.fromJson(Map<String, dynamic> j)
      : id = j['id'],
        number = j['number'] ?? '',
        status = j['status'] ?? 'open',
        statusLabel = j['status_label'] ?? '',
        vehiclePlate = j['vehicle']?['plate_number'],
        vehicleTitle = j['vehicle']?['title'],
        done = j['progress']?['done'] ?? 0,
        total = j['progress']?['total'] ?? 0,
        readyAt = _t(j['ready_at']),
        jobs = ((j['jobs'] ?? []) as List).map((e) => WorkOrderJob.fromJson(e as Map<String, dynamic>)).toList();

  bool get isReady => status == 'ready';
  bool get isActive => status != 'delivered' && status != 'cancelled';
  double get ratio => total == 0 ? 0 : done / total;
}

/// 🧾 پسوولەی کڕیار (M8): کۆی گشتی، دراو، ماوە، و لینکی پسوولەی ئەلیکترۆنی
class CustomerInvoice {
  final int id;
  final String number;
  final String type; // pos | workshop
  final String status; // unpaid | partial | paid
  final String statusLabel;
  final double total;
  final double paid;
  final double balance;
  final DateTime? dueDate;
  final bool overdue;
  final String? vehiclePlate;
  final DateTime? createdAt;
  final String? receiptUrl;

  CustomerInvoice.fromJson(Map<String, dynamic> j)
      : id = j['id'],
        number = j['number'] ?? '',
        type = j['type'] ?? 'pos',
        status = j['status'] ?? 'unpaid',
        statusLabel = j['status_label'] ?? '',
        total = (j['total'] as num?)?.toDouble() ?? 0,
        paid = (j['paid'] as num?)?.toDouble() ?? 0,
        balance = (j['balance'] as num?)?.toDouble() ?? 0,
        dueDate = _t(j['due_date']),
        overdue = j['overdue'] == true,
        vehiclePlate = j['vehicle'],
        createdAt = _t(j['created_at']),
        receiptUrl = j['receipt_url'];

  bool get isPaid => status == 'paid';
}
