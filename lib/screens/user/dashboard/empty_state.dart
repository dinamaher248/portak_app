import 'package:flutter/material.dart';
import 'package:portak_app/config/theme.dart';

class EmptyStateScreen extends StatelessWidget {
  final String title;
  final String message;
  final IconData icon;
  final String? buttonText;
  final VoidCallback? onPressed;

  const EmptyStateScreen({
    super.key,
    this.title = "No Data Found",
    this.message = "There is nothing to show right now",
    this.icon = Icons.inbox,
    this.buttonText,
    this.onPressed,
  });

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: AppColors.background,
      body: Center(
        child: Padding(
          padding: const EdgeInsets.all(24),
          child: Column(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              Icon(
                icon,
                size: 90,
                color: AppColors.mediumGray,
              ),

              const SizedBox(height: 20),

              Text(
                title,
                textAlign: TextAlign.center,
                style: const TextStyle(
                  fontSize: 20,
                  fontWeight: FontWeight.bold,
                  color: AppColors.primaryDark,
                ),
              ),

              const SizedBox(height: 10),

              Text(
                message,
                textAlign: TextAlign.center,
                style: const TextStyle(
                  color: AppColors.mediumGray,
                  fontSize: 14,
                ),
              ),

              const SizedBox(height: 30),

              if (buttonText != null && onPressed != null)
                SizedBox(
                  width: double.infinity,
                  height: 50,
                  child: ElevatedButton(
                    onPressed: onPressed,
                    child: Text(buttonText!),
                  ),
                ),
            ],
          ),
        ),
      ),
    );
  }
}