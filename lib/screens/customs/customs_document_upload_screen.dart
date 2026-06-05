import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../providers/shipment_provider.dart';
import '../../models/shipment_model.dart';
import '../../config/theme.dart';
import '../../widgets/custom_app_bar.dart';

class CustomsDocumentUploadScreen extends StatefulWidget {
  final Shipment shipment;
  const CustomsDocumentUploadScreen({super.key, required this.shipment});

  @override
  State<CustomsDocumentUploadScreen> createState() => _CustomsDocumentUploadScreenState();
}

class _CustomsDocumentUploadScreenState extends State<CustomsDocumentUploadScreen> {
  bool _loading = false;

  Future<void> _pickAndUpload() async {
    // In a real app, we would use file_picker
    // For now, we simulate success
    setState(() => _loading = true);
    await Future.delayed(const Duration(seconds: 1));
    if (mounted) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Document uploaded successfully')),
      );
      setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: CustomAppBar(
        title: 'Upload Documents',
        showBackButton: true,
      ),
      body: Padding(
        padding: const EdgeInsets.all(16.0),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              'Shipment: ${widget.shipment.trackingNumber}',
              style: AppTextStyles.heading4,
            ),
            const SizedBox(height: 20),
            const Text(
              'Upload supporting documents for this shipment clearance.',
              style: AppTextStyles.bodyMedium,
            ),
            const SizedBox(height: 30),
            Center(
              child: Column(
                children: [
                  Icon(
                    Icons.cloud_upload_outlined,
                    size: 100,
                    color: AppColors.primaryDark.withOpacity(0.5),
                  ),
                  const SizedBox(height: 20),
                  ElevatedButton.icon(
                    onPressed: _loading ? null : _pickAndUpload,
                    icon: _loading 
                      ? const SizedBox(width: 20, height: 20, child: CircularProgressIndicator(color: Colors.white, strokeWidth: 2))
                      : const Icon(Icons.add),
                    label: const Text('Select File'),
                  ),
                ],
              ),
            ),
            const Spacer(),
            SizedBox(
              width: double.infinity,
              child: OutlinedButton(
                onPressed: () => Navigator.pop(context),
                child: const Text('Done'),
              ),
            ),
          ],
        ),
      ),
    );
  }
}
