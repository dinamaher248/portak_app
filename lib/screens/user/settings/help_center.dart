import 'package:flutter/material.dart';
import 'package:portak_app/config/theme.dart';

class HelpCenterScreen extends StatelessWidget {
  const HelpCenterScreen({super.key});

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: AppColors.background,
      appBar: AppBar(
        backgroundColor: AppColors.primaryDark,
        title: const Text("Help Center"),
      ),
      body: ListView(
        padding: const EdgeInsets.all(20),
        children: [
          _sectionTitle("Frequently Asked Questions"),

          _faq(
            "How to track shipment?",
            "Open shipment details, then tap tracking.",
          ),

          _faq(
            "How to deposit money?",
            "Go to wallet, select deposit, enter amount.",
          ),

          _faq(
            "How to contact support?",
            "Use chat support or email from settings page.",
          ),

          const SizedBox(height: 20),

          _sectionTitle("Need more help?"),

          _supportCard(
            icon: Icons.chat,
            title: "Live Chat",
            subtitle: "Talk with support team",
            onTap: () {},
          ),

          _supportCard(
            icon: Icons.email,
            title: "Email Support",
            subtitle: "Send detailed request",
            onTap: () {},
          ),

          _supportCard(
            icon: Icons.phone,
            title: "Call Center",
            subtitle: "Direct support line",
            onTap: () {},
          ),
        ],
      ),
    );
  }

  Widget _sectionTitle(String text) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: Text(
        text,
        style: const TextStyle(
          fontSize: 18,
          fontWeight: FontWeight.bold,
          color: AppColors.primaryDark,
        ),
      ),
    );
  }

  Widget _faq(String q, String a) {
    return Container(
      margin: const EdgeInsets.only(bottom: 12),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(16),
      ),
      child: ExpansionTile(
        title: Text(
          q,
          style: const TextStyle(fontWeight: FontWeight.bold),
        ),
        children: [
          Padding(
            padding: const EdgeInsets.all(16),
            child: Text(
              a,
              style: const TextStyle(color: AppColors.mediumGray),
            ),
          ),
        ],
      ),
    );
  }

  Widget _supportCard({
    required IconData icon,
    required String title,
    required String subtitle,
    required VoidCallback onTap,
  }) {
    return Container(
      margin: const EdgeInsets.only(bottom: 12),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(16),
      ),
      child: ListTile(
        leading: Icon(icon, color: AppColors.primaryDark),
        title: Text(title),
        subtitle: Text(subtitle),
        trailing: const Icon(Icons.arrow_forward_ios, size: 16),
        onTap: onTap,
      ),
    );
  }
}