import 'package:flutter/material.dart';
import 'package:portak_app/config/theme.dart';

class SettingsScreen extends StatelessWidget {
  const SettingsScreen({super.key});

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: AppColors.background,
      appBar: AppBar(
        backgroundColor: AppColors.primaryDark,
        title: const Text("Settings"),
      ),
      body: ListView(
        padding: const EdgeInsets.all(18),
        children: [
          _tile(
            context,
            icon: Icons.person,
            title: "Account Settings",
            onTap: () {
              Navigator.pushNamed(context, '/account_settings');
            },
          ),

          _tile(
            context,
            icon: Icons.notifications,
            title: "Notifications",
            onTap: () {
              Navigator.pushNamed(context, '/notifications_settings');
            },
          ),

          _tile(
            context,
            icon: Icons.language,
            title: "Language",
            onTap: () {
              Navigator.pushNamed(context, '/language');
            },
          ),

          _tile(
            context,
            icon: Icons.security,
            title: "Security",
            onTap: () {
              Navigator.pushNamed(context, '/security');
            },
          ),

          _tile(
            context,
            icon: Icons.help_outline,
            title: "Help Center",
            onTap: () {
              Navigator.pushNamed(context, '/help_center');
            },
          ),

          _tile(
            context,
            icon: Icons.logout,
            title: "Logout",
            isRed: true,
            onTap: () {
              Navigator.pushNamedAndRemoveUntil(
                context,
                '/login',
                    (route) => false,
              );
            },
          ),
        ],
      ),
    );
  }

  Widget _tile(
      BuildContext context, {
        required IconData icon,
        required String title,
        required VoidCallback onTap,
        bool isRed = false,
      }) {
    return Container(
      margin: const EdgeInsets.only(bottom: 14),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(18),
      ),
      child: ListTile(
        leading: Icon(
          icon,
          color: isRed ? Colors.red : AppColors.primaryDark,
        ),
        title: Text(
          title,
          style: TextStyle(
            color: isRed ? Colors.red : AppColors.primaryDark,
            fontWeight: FontWeight.w600,
          ),
        ),
        trailing: const Icon(Icons.arrow_forward_ios, size: 16),
        onTap: onTap,
      ),
    );
  }
}