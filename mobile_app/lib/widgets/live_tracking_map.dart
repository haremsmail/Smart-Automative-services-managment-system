import 'package:flutter_map/flutter_map.dart';
import 'package:latlong2/latlong.dart';
import 'package:material_ui/material_ui.dart';

/// 📡 نەخشەی بەدواداچوونی ڕاستەوخۆ: 🚗 ئۆتۆمبێلی کڕیار + 👨‍🔧 وەستا.
/// هەر جارێک شوێنی وەستا نوێ دەبێتەوە، نەخشەکە خۆی ڕێک دەخات تا هەردووکیان دیار بن.
class LiveTrackingMap extends StatefulWidget {
  final LatLng customer;
  final LatLng technician;
  final double height;
  const LiveTrackingMap({super.key, required this.customer, required this.technician, this.height = 260});

  @override
  State<LiveTrackingMap> createState() => _LiveTrackingMapState();
}

class _LiveTrackingMapState extends State<LiveTrackingMap> {
  final _controller = MapController();
  bool _ready = false;

  CameraFit get _fit => CameraFit.coordinates(
        coordinates: [widget.customer, widget.technician],
        padding: const EdgeInsets.all(56),
        maxZoom: 16,
      );

  @override
  void didUpdateWidget(covariant LiveTrackingMap old) {
    super.didUpdateWidget(old);
    // وەستا جووڵا ← نەخشەکە ڕێک بخەرەوە
    if (_ready && old.technician != widget.technician) {
      _controller.fitCamera(_fit);
    }
  }

  @override
  Widget build(BuildContext context) {
    return ClipRRect(
      borderRadius: BorderRadius.circular(20),
      child: SizedBox(
        height: widget.height,
        child: FlutterMap(
          mapController: _controller,
          options: MapOptions(
            initialCameraFit: _fit,
            onMapReady: () => _ready = true,
            interactionOptions: const InteractionOptions(flags: InteractiveFlag.pinchZoom | InteractiveFlag.drag),
          ),
          children: [
            TileLayer(urlTemplate: 'https://tile.openstreetmap.org/{z}/{x}/{y}.png', userAgentPackageName: 'com.automaster.automaster_customer'),
            // هێڵی ڕاستەوخۆ لە نێوان وەستا و کڕیار
            PolylineLayer(polylines: [
              Polyline(points: [widget.technician, widget.customer], strokeWidth: 4, color: const Color(0xFF7C3AED).withValues(alpha: .6), pattern: StrokePattern.dashed(segments: const [10, 8])),
            ]),
            MarkerLayer(markers: [
              Marker(point: widget.customer, width: 48, height: 48, alignment: Alignment.topCenter, child: const Icon(Icons.location_on, size: 48, color: Color(0xFFE11D48))),
              Marker(point: widget.technician, width: 52, height: 52, child: const _TechnicianPin()),
            ]),
            const RichAttributionWidget(attributions: [TextSourceAttribution('OpenStreetMap')]),
          ],
        ),
      ),
    );
  }
}

class _TechnicianPin extends StatelessWidget {
  const _TechnicianPin();

  @override
  Widget build(BuildContext context) => Container(
        decoration: BoxDecoration(
          color: const Color(0xFF7C3AED),
          shape: BoxShape.circle,
          border: Border.all(color: Colors.white, width: 3),
          boxShadow: const [BoxShadow(color: Colors.black26, blurRadius: 8)],
        ),
        alignment: Alignment.center,
        child: const Text('👨‍🔧', style: TextStyle(fontSize: 22)),
      );
}
