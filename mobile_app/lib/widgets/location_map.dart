import 'package:flutter_map/flutter_map.dart';
import 'package:latlong2/latlong.dart';
import 'package:material_ui/material_ui.dart';

/// 🗺️ نەخشەی بچووک بە نیشانەیەک. OpenStreetMap ← خۆڕایی، پێویستی بە API Key نییە.
class LocationMap extends StatelessWidget {
  final double latitude;
  final double longitude;
  final double height;
  final Color markerColor;
  const LocationMap({super.key, required this.latitude, required this.longitude, this.height = 200, this.markerColor = const Color(0xFFE11D48)});

  @override
  Widget build(BuildContext context) {
    final point = LatLng(latitude, longitude);

    return ClipRRect(
      borderRadius: BorderRadius.circular(20),
      child: SizedBox(
        height: height,
        child: FlutterMap(
          options: MapOptions(initialCenter: point, initialZoom: 15, interactionOptions: const InteractionOptions(flags: InteractiveFlag.pinchZoom | InteractiveFlag.drag)),
          children: [
            TileLayer(urlTemplate: 'https://tile.openstreetmap.org/{z}/{x}/{y}.png', userAgentPackageName: 'com.automaster.automaster_customer'),
            MarkerLayer(markers: [
              Marker(point: point, width: 48, height: 48, alignment: Alignment.topCenter, child: Icon(Icons.location_on, size: 48, color: markerColor)),
            ]),
            const RichAttributionWidget(attributions: [TextSourceAttribution('OpenStreetMap')]),
          ],
        ),
      ),
    );
  }
}
