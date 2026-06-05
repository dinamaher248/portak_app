import 'dart:io';
import 'package:flutter/material.dart';
import '../../../config/theme.dart';
import '../../../widgets/custom_app_bar.dart';
import 'package:image_picker/image_picker.dart';
import 'package:portak_app/screens/user/shipment/shipment_summary_screen.dart';
class AddShipmentScreen extends StatefulWidget {
  const AddShipmentScreen({super.key});

  @override
  State<AddShipmentScreen> createState() => _AddShipmentScreenState();
}

class _AddShipmentScreenState extends State<AddShipmentScreen> {
  final TextEditingController _desc = TextEditingController();
  final ImagePicker _picker = ImagePicker();

  CargoType _selected = CargoType.general;
  File? _image;

  Future<void> _pickImage() async {
    final picked = await _picker.pickImage(source: ImageSource.gallery);
    if (picked != null) {
      setState(() {
        _image = File(picked.path);
      });
    }
  }

  @override
  void dispose() {
    _desc.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: AppColors.background,
      appBar: const CustomAppBar(
        title: "Add Shipment",
        showBackButton: true,
      ),
      body: SingleChildScrollView(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            const Text(
              "Cargo Type",
              style: TextStyle(
                fontSize: 18,
                fontWeight: FontWeight.bold,
                color: AppColors.darkGray,
              ),
            ),
            const SizedBox(height: 12),

            Wrap(
              spacing: 10,
              runSpacing: 10,
              children: CargoType.values.map((e) {
                final selected = _selected == e;

                return GestureDetector(
                  onTap: () => setState(() => _selected = e),
                  child: AnimatedContainer(
                    duration: const Duration(milliseconds: 200),
                    padding: const EdgeInsets.symmetric(
                        horizontal: 14, vertical: 12),
                    decoration: BoxDecoration(
                      color: selected
                          ? AppColors.primaryDark
                          : Colors.white,
                      borderRadius: BorderRadius.circular(14),
                      border: Border.all(
                        color: selected
                            ? AppColors.primaryDark
                            : AppColors.lightGray,
                      ),
                      boxShadow: [
                        if (selected)
                          BoxShadow(
                            color: AppColors.primaryDark.withOpacity(0.2),
                            blurRadius: 10,
                            offset: const Offset(0, 4),
                          ),
                      ],
                    ),
                    child: Row(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        Icon(
                          e.icon,
                          color:
                          selected ? Colors.white : AppColors.mediumGray,
                        ),
                        const SizedBox(width: 8),
                        Text(
                          e.label,
                          style: TextStyle(
                            color: selected
                                ? Colors.white
                                : AppColors.darkGray,
                            fontWeight: FontWeight.w600,
                          ),
                        ),
                      ],
                    ),
                  ),
                );
              }).toList(),
            ),

            const SizedBox(height: 20),

            const Text(
              "Shipment Description",
              style: TextStyle(
                fontSize: 16,
                fontWeight: FontWeight.bold,
              ),
            ),
            const SizedBox(height: 8),

            TextField(
              controller: _desc,
              maxLines: 4,
              decoration: InputDecoration(
                hintText: "Write shipment details",
                filled: true,
                fillColor: Colors.white,
                border: OutlineInputBorder(
                  borderRadius: BorderRadius.circular(12),
                ),
              ),
            ),

            const SizedBox(height: 20),

            const Text(
              "Shipment Image",
              style: TextStyle(
                fontSize: 16,
                fontWeight: FontWeight.bold,
              ),
            ),
            const SizedBox(height: 8),

            GestureDetector(
              onTap: _pickImage,
              child: Container(
                height: 160,
                width: double.infinity,
                decoration: BoxDecoration(
                  color: Colors.white,
                  borderRadius: BorderRadius.circular(14),
                  border: Border.all(color: AppColors.lightGray),
                ),
                child: _image == null
                    ? const Column(
                  mainAxisAlignment: MainAxisAlignment.center,
                  children: [
                    Icon(Icons.cloud_upload,
                        size: 40, color: AppColors.mediumGray),
                    SizedBox(height: 8),
                    Text("Tap to upload image"),
                  ],
                )
                    : ClipRRect(
                  borderRadius: BorderRadius.circular(14),
                  child: Image.file(
                    _image!,
                    fit: BoxFit.cover,
                  ),
                ),
              ),
            ),

            const SizedBox(height: 30),

            SizedBox(
              width: double.infinity,
              height: 52,
              child: ElevatedButton(
                onPressed: () {
                  Navigator.push(
                    context,
                    MaterialPageRoute(
                      builder: (context) => ShipmentSummaryScreen(
                        data: {
                          "cargo": _selected.name,
                          "description": _desc.text,
                          "image": _image?.path,
                        },
                      ),
                    ),
                  );
                },
                style: ElevatedButton.styleFrom(
                  backgroundColor: AppColors.primaryDark,
                  shape: RoundedRectangleBorder(
                    borderRadius: BorderRadius.circular(14),
                  ),
                ),
                child: const Text("Continue"),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

enum CargoType {
  general,
  coldStorage,
  hazardous,
  vehicles,
}

extension CargoTypeX on CargoType {
  String get label {
    switch (this) {
      case CargoType.general:
        return "General";
      case CargoType.coldStorage:
        return "Cold";
      case CargoType.hazardous:
        return "Hazard";
      case CargoType.vehicles:
        return "Vehicles";
    }
  }

  IconData get icon {
    switch (this) {
      case CargoType.general:
        return Icons.inventory_2_outlined;
      case CargoType.coldStorage:
        return Icons.ac_unit;
      case CargoType.hazardous:
        return Icons.warning_amber_rounded;
      case CargoType.vehicles:
        return Icons.directions_car;
    }
  }
}