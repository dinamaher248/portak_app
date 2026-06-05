import 'package:flutter/material.dart';
import '../../../config/theme.dart';
import '../../../widgets/custom_app_bar.dart';
import '../../../widgets/custom_button.dart';
import '../../../widgets/custom_text_field.dart';

class SubmitTicketScreen extends StatefulWidget {
  const SubmitTicketScreen({super.key});

  @override
  State<SubmitTicketScreen> createState() => _SubmitTicketScreenState();
}

class _SubmitTicketScreenState extends State<SubmitTicketScreen> {
  final _formKey = GlobalKey<FormState>();
  String _category = 'General';

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: const CustomAppBar(
        title: 'Submit Ticket',
      ),
      body: SingleChildScrollView(
        padding: const EdgeInsets.all(16),
        child: Form(
          key: _formKey,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              const Text(
                'Tell us what happened',
                style: AppTextStyles.heading4,
              ),
              const SizedBox(height: 8),
              const Text(
                'Provide details about your issue and we will help you as soon as possible.',
                style: AppTextStyles.bodyMedium,
              ),
              const SizedBox(height: 24),
              const Text('Category', style: AppTextStyles.labelLarge),
              const SizedBox(height: 8),
              DropdownButtonFormField<String>(
                value: _category,
                decoration: const InputDecoration(
                  contentPadding: EdgeInsets.symmetric(horizontal: 16),
                ),
                items: ['General', 'Shipment', 'Payment', 'Wallet', 'Other']
                    .map((e) => DropdownMenuItem(value: e, child: Text(e)))
                    .toList(),
                onChanged: (v) => setState(() => _category = v!),
              ),
              const SizedBox(height: 20),
              const CustomTextField(
                label: 'Subject',
                hint: 'Enter ticket subject',
              ),
              const SizedBox(height: 20),
              const CustomTextField(
                label: 'Description',
                hint: 'Describe your issue in detail',
                maxLines: 5,
              ),
              const SizedBox(height: 32),
              CustomButton(
                label: 'Send Ticket',
                onPressed: () {
                  if (_formKey.currentState!.validate()) {
                    ScaffoldMessenger.of(context).showSnackBar(
                      const SnackBar(content: Text('Ticket submitted successfully')),
                    );
                    Navigator.pop(context);
                  }
                },
                width: double.infinity,
              ),
            ],
          ),
        ),
      ),
    );
  }
}
