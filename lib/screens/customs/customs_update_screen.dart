import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../models/shipment_model.dart';
import '../../services/customs_service.dart';
import '../../config/theme.dart';

class CustomsUpdateScreen extends StatefulWidget {
  const CustomsUpdateScreen({super.key});

  @override
  State<CustomsUpdateScreen> createState() => _CustomsUpdateScreenState();
}

class _CustomsUpdateScreenState extends State<CustomsUpdateScreen> {
  final _formKey = GlobalKey<FormState>();
  final _notesCtrl = TextEditingController();
  final _holdReasonCtrl = TextEditingController();
  final _locationCtrl = TextEditingController();
  String _selectedStatus = 'in_clearance';
  bool _loading = false;
  Shipment? _shipment;

  static const _statuses = [
    ('in_clearance', 'In Clearance', Colors.orange),
    ('customs_hold', 'Place on Hold', Colors.red),
    ('customs_released', 'Release / Clear', Colors.green),
  ];

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    final args = ModalRoute.of(context)?.settings.arguments;
    if (args is Shipment) {
      _shipment = args;
      _selectedStatus = args.status == 'customs_hold' ? 'customs_hold' : 'in_clearance';
    }
  }

  @override
  void dispose() {
    _notesCtrl.dispose();
    _holdReasonCtrl.dispose();
    _locationCtrl.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (!_formKey.currentState!.validate()) return;
    if (_shipment == null) return;
    setState(() => _loading = true);
    try {
      final svc = CustomsService();
      await svc.updateStatus(
        _shipment!.id,
        _selectedStatus,
        notes: _notesCtrl.text.trim().isEmpty ? null : _notesCtrl.text.trim(),
        holdReason: _selectedStatus == 'customs_hold' && _holdReasonCtrl.text.trim().isNotEmpty
            ? _holdReasonCtrl.text.trim()
            : null,
        location: _locationCtrl.text.trim().isEmpty ? null : _locationCtrl.text.trim(),
      );
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('Status updated successfully'), backgroundColor: Colors.green),
        );
        Navigator.pop(context, true);
      }
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text('Error: ${e.toString()}'), backgroundColor: Colors.red),
        );
      }
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text('Update Customs Status'),
        backgroundColor: AppTheme.primaryColor,
        foregroundColor: Colors.white,
      ),
      body: Form(
        key: _formKey,
        child: SingleChildScrollView(
          padding: const EdgeInsets.all(20),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              if (_shipment != null)
                Container(
                  width: double.infinity,
                  padding: const EdgeInsets.all(16),
                  decoration: BoxDecoration(
                    color: Colors.blue[50],
                    borderRadius: BorderRadius.circular(12),
                  ),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(_shipment!.name, style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16)),
                      Text(_shipment!.trackingNumber, style: TextStyle(color: Colors.grey[600])),
                    ],
                  ),
                ),
              const SizedBox(height: 24),
              const Text('New Status', style: TextStyle(fontWeight: FontWeight.bold, fontSize: 15)),
              const SizedBox(height: 12),
              ..._statuses.map((item) {
                final (value, label, color) = item;
                return RadioListTile<String>(
                  value: value,
                  groupValue: _selectedStatus,
                  onChanged: (v) => setState(() => _selectedStatus = v!),
                  title: Text(label, style: TextStyle(color: color, fontWeight: FontWeight.w600)),
                  activeColor: color,
                  shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(8)),
                );
              }),
              const SizedBox(height: 16),
              if (_selectedStatus == 'customs_hold') ...[
                TextFormField(
                  controller: _holdReasonCtrl,
                  decoration: InputDecoration(
                    labelText: 'Hold Reason *',
                    border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                    prefixIcon: const Icon(Icons.warning_amber_outlined),
                  ),
                  maxLines: 2,
                  validator: (v) => _selectedStatus == 'customs_hold' && (v == null || v.isEmpty)
                      ? 'Hold reason is required' : null,
                ),
                const SizedBox(height: 16),
              ],
              TextFormField(
                controller: _locationCtrl,
                decoration: InputDecoration(
                  labelText: 'Current Location',
                  hintText: 'e.g. Port Sudan Customs Yard',
                  border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                  prefixIcon: const Icon(Icons.location_on_outlined),
                ),
              ),
              const SizedBox(height: 16),
              TextFormField(
                controller: _notesCtrl,
                decoration: InputDecoration(
                  labelText: 'Notes',
                  hintText: 'Additional remarks...',
                  border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                  prefixIcon: const Icon(Icons.notes_outlined),
                ),
                maxLines: 3,
              ),
              const SizedBox(height: 32),
              SizedBox(
                width: double.infinity,
                child: ElevatedButton(
                  onPressed: _loading ? null : _submit,
                  style: ElevatedButton.styleFrom(
                    backgroundColor: AppTheme.primaryColor,
                    padding: const EdgeInsets.symmetric(vertical: 16),
                    shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
                  ),
                  child: _loading
                      ? const SizedBox(height: 20, width: 20, child: CircularProgressIndicator(color: Colors.white, strokeWidth: 2))
                      : const Text('Submit Update', style: TextStyle(color: Colors.white, fontSize: 16)),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
