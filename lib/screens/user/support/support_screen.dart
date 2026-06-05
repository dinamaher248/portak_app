import 'package:flutter/material.dart';
import '../../../config/theme.dart';
import '../../../widgets/custom_app_bar.dart';
import '../../../widgets/custom_button.dart';

class SupportScreen extends StatelessWidget {
  const SupportScreen({super.key});

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: const CustomAppBar(
        title: 'Help & Support',
      ),
      body: SingleChildScrollView(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            _buildContactSection(context),
            const SizedBox(height: 24),
            const Text(
              'Frequently Asked Questions',
              style: AppTextStyles.heading4,
            ),
            const SizedBox(height: 16),
            _buildFAQItem(
              'How to track my shipment?',
              'You can track your shipment by entering the tracking number in the tracking section of the dashboard.',
            ),
            _buildFAQItem(
              'What are the payment methods?',
              'We accept wallet balance, bank transfers, and credit cards.',
            ),
            _buildFAQItem(
              'How long does customs clearance take?',
              'It usually takes 2-5 business days depending on the cargo type.',
            ),
            const SizedBox(height: 24),
            _buildTicketSection(context),
          ],
        ),
      ),
    );
  }

  Widget _buildContactSection(BuildContext context) {
    return Card(
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
      child: Padding(
        padding: const EdgeInsets.all(20),
        child: Column(
          children: [
            const Icon(Icons.support_agent, size: 48, color: AppColors.primaryDark),
            const SizedBox(height: 16),
            const Text(
              'Contact Support',
              style: AppTextStyles.heading4,
            ),
            const SizedBox(height: 8),
            const Text(
              'Our team is available 24/7 to help you with any issues.',
              textAlign: TextAlign.center,
              style: AppTextStyles.bodyMedium,
            ),
            const SizedBox(height: 20),
            Row(
              children: [
                Expanded(
                  child: OutlinedButton.icon(
                    onPressed: () {},
                    icon: const Icon(Icons.phone),
                    label: const Text('Call Us'),
                  ),
                ),
                const SizedBox(width: 12),
                Expanded(
                  child: OutlinedButton.icon(
                    onPressed: () {},
                    icon: const Icon(Icons.chat),
                    label: const Text('Live Chat'),
                  ),
                ),
              ],
            ),
          ],
        ),
      ),
    );
  }

  Widget _buildFAQItem(String question, String answer) {
    return ExpansionTile(
      title: Text(question, style: AppTextStyles.labelLarge),
      children: [
        Padding(
          padding: const EdgeInsets.all(16.0),
          child: Text(answer, style: AppTextStyles.bodyMedium),
        ),
      ],
    );
  }

  Widget _buildTicketSection(BuildContext context) {
    return Container(
      padding: const EdgeInsets.all(20),
      decoration: BoxDecoration(
        color: AppColors.primaryDark,
        borderRadius: BorderRadius.circular(16),
      ),
      child: Column(
        children: [
          const Text(
            'Still need help?',
            style: TextStyle(color: Colors.white, fontSize: 18, fontWeight: FontWeight.bold),
          ),
          const SizedBox(height: 8),
          const Text(
            'Submit a ticket and we will get back to you soon.',
            textAlign: TextAlign.center,
            style: TextStyle(color: Colors.white70, fontSize: 14),
          ),
          const SizedBox(height: 20),
          CustomButton(
            label: 'Submit Ticket',
            onPressed: () {
              Navigator.pushNamed(context, '/submit_ticket');
            },
            width: double.infinity,
            type: ButtonType.secondary,
          ),
        ],
      ),
    );
  }
}
