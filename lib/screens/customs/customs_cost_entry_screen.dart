import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import '../../models/shipment_model.dart';
import '../../services/customs_service.dart';
import '../../config/theme.dart';

class CustomsCostEntryScreen extends StatefulWidget {
  const CustomsCostEntryScreen({super.key});

  @override
  State<CustomsCostEntryScreen> createState() => _CustomsCostEntryScreenState();
}

class _CustomsCostEntryScreenState extends State<CustomsCostEntryScreen> {
  final _formKey = GlobalKey<FormState>();
  final _feeCtrl = TextEditingController();
  final _taxCtrl = TextEditingController();
  final _additionalCtrl = TextEditingController(text: '0');
  final _notesCtrl = TextEditingController();
  bool _loading = false;
  Shipment? _shipment;

  double get _total =>
      (double.tryParse(_feeCtrl.text) ?? 0) +
      (double.tryParse(_taxCtrl.text) ?? 0) +
      (double.tryParse(_additionalCtrl.text) ?? 0) +
      (_shipment?.cost ?? 0);

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    final args = ModalRoute.of(context)?.settings.arguments;
    if (args is Shipment) {
      _shipment = args;
      _feeCtrl.text = args.customsFee > 0 ? args.customsFee.toString() : '';
      _taxCtrl.text = args.customsTax > 0 ? args.customsTax.toString() : '';
      _additionalCtrl.text = args.additionalFees.toString();
    }
  }

  @override
  void dispose() {
    _feeCtrl.dispose(); _taxCtrl.dispose();
    _additionalCtrl.dispose(); _notesCtrl.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (!_formKey.currentState!.validate() || _shipment == null) return;
    setState(() => _loading = true);
    try {
      await CustomsService().enterCosts(
        _shipment!.id,
        customsFee: double.parse(_feeCtrl.text),
        customsTax: double.parse(_taxCtrl.text),
        additionalFees: double.tryParse(_additionalCtrl.text) ?? 0,
        notes: _notesCtrl.text.trim().isEmpty ? null : _notesCtrl.text.trim(),
      );
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('Costs saved successfully'), backgroundColor: Colors.green),
        );
        Navigator.pop(context, true);
      }
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text('Error: $e'), backgroundColor: Colors.red),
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
        title: const Text('Enter Customs Costs'),
        backgroundColor: AppTheme.primaryColor,
        foregroundColor: Colors.white,
      ),
      body: Form(
        key: _formKey,
        child: ListView(
          padding: const EdgeInsets.all(20),
          children: [
            if (_shipment != null) ...[
              Container(
                padding: const EdgeInsets.all(16),
                decoration: BoxDecoration(
                  color: Colors.grey[100],
                  borderRadius: BorderRadius.circular(12),
                ),
                child: Row(
                  children: [
                    const Icon(Icons.inventory_2_outlined, color: AppTheme.primaryColor),
                    const SizedBox(width: 12),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(_shipment!.name, style: const TextStyle(fontWeight: FontWeight.bold)),
                          Text('Base Cost: SDG ${_shipment!.cost.toStringAsFixed(2)}',
                              style: TextStyle(color: Colors.grey[600], fontSize: 12)),
                        ],
                      ),
                    ),
                  ],
                ),
              ),
              const SizedBox(height: 24),
            ],
            _AmountField(
              controller: _feeCtrl,
              label: 'Customs Fee (SDG)',
              icon: Icons.account_balance_outlined,
              onChanged: (_) => setState(() {}),
            ),
            const SizedBox(height: 16),
            _AmountField(
              controller: _taxCtrl,
              label: 'Customs Tax (SDG)',
              icon: Icons.receipt_long_outlined,
              onChanged: (_) => setState(() {}),
            ),
            const SizedBox(height: 16),
            _AmountField(
              controller: _additionalCtrl,
              label: 'Additional Fees (SDG)',
              icon: Icons.add_circle_outline,
              required: false,
              onChanged: (_) => setState(() {}),
            ),
            const SizedBox(height: 16),
            TextFormField(
              controller: _notesCtrl,
              decoration: InputDecoration(
                labelText: 'Notes',
                border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
                prefixIcon: const Icon(Icons.notes_outlined),
              ),
              maxLines: 2,
            ),
            const SizedBox(height: 24),
            Container(
              padding: const EdgeInsets.all(16),
              decoration: BoxDecoration(
                color: AppTheme.primaryColor.withOpacity(0.08),
                borderRadius: BorderRadius.circular(12),
                border: Border.all(color: AppTheme.primaryColor.withOpacity(0.3)),
              ),
              child: Row(
                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                children: [
                  const Text('Total Amount', style: TextStyle(fontWeight: FontWeight.bold, fontSize: 16)),
                  Text(
                    'SDG ${_total.toStringAsFixed(2)}',
                    style: TextStyle(
                      color: AppTheme.primaryColor,
                      fontWeight: FontWeight.bold,
                      fontSize: 18,
                    ),
                  ),
                ],
              ),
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
                    ? const SizedBox(height: 20, width: 20,
                        child: CircularProgressIndicator(color: Colors.white, strokeWidth: 2))
                    : const Text('Save Costs', style: TextStyle(color: Colors.white, fontSize: 16)),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _AmountField extends StatelessWidget {
  final TextEditingController controller;
  final String label;
  final IconData icon;
  final bool required;
  final ValueChanged<String>? onChanged;

  const _AmountField({
    required this.controller, required this.label, required this.icon,
    this.required = true, this.onChanged,
  });

  @override
  Widget build(BuildContext context) {
    return TextFormField(
      controller: controller,
      keyboardType: const TextInputType.numberWithOptions(decimal: true),
      inputFormatters: [FilteringTextInputFormatter.allow(RegExp(r'^\d+\.?\d{0,2}'))],
      onChanged: onChanged,
      decoration: InputDecoration(
        labelText: label,
        border: OutlineInputBorder(borderRadius: BorderRadius.circular(10)),
        prefixIcon: Icon(icon),
        prefixText: 'SDG ',
      ),
      validator: required
          ? (v) => (v == null || v.isEmpty) ? 'Required' : null
          : null,
    );
  }
}
