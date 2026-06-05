import 'package:flutter/material.dart';
import '../../../config/theme.dart';

class ProfileScreen extends StatefulWidget {
  const ProfileScreen({super.key});

  @override
  State<ProfileScreen> createState() => _ProfileScreenState();
}

class _ProfileScreenState extends State<ProfileScreen> {
  String selectedLang = 'EN';

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: AppColors.background,
      body: Column(
        children: [
          _header(),

          Expanded(
            child: SingleChildScrollView(
              child: Column(
                children: [
                  const SizedBox(height: 20),

                  _sectionTitle('ACCOUNT'),

                  _tile(
                    Icons.person_outline,
                    'Personal Information',
                    onTap: () {},
                  ),

                  _tile(
                    Icons.location_on_outlined,
                    'Address Book',
                    onTap: () {
                      Navigator.pushNamed(context, '/address_book');
                    },
                  ),

                  _tile(
                    Icons.description_outlined,
                    'Documents',
                    onTap: () {
                      Navigator.pushNamed(context, '/documents');
                    },
                  ),

                  const SizedBox(height: 20),

                  _sectionTitle('PREFERENCES'),

                  _languageTile(),

                  _tile(
                    Icons.notifications_none,
                    'Notifications',
                    onTap: () {
                      Navigator.pushNamed(context, '/notifications');
                    },
                  ),

                  const SizedBox(height: 20),

                  _supportCard(),

                  const SizedBox(height: 20),
                ],
              ),
            ),
          ),
        ],
      ),
    );

  }

  Widget _header() {
    return Container(
      padding: const EdgeInsets.only(
        top: 60,
        left: 16,
        right: 16,
        bottom: 20,
      ),
      decoration: const BoxDecoration(
        color: AppColors.primaryDark,
        borderRadius: BorderRadius.only(
          bottomLeft: Radius.circular(25),
          bottomRight: Radius.circular(25),
        ),
      ),
      child: Column(
        children: [
          Row(
            children: [
              GestureDetector(
                onTap: () {
                  Navigator.pushReplacementNamed(context, '/dashboard');
                },
                child: const Icon(
                  Icons.arrow_back,
                  color: Colors.white,
                ),
              ),
              const SizedBox(width: 10),
              Text(
                'Profile',
                style: AppTextStyles.heading4.copyWith(
                  color: Colors.white,
                ),
              ),
            ],
          ),
          const SizedBox(height: 20),
          const CircleAvatar(
            radius: 35,
            backgroundColor: Colors.white24,
            child: Icon(Icons.person, size: 40, color: Colors.white),
          ),
          const SizedBox(height: 10),
          Text(
            'Ahmed Mohammed',
            style: AppTextStyles.heading4.copyWith(color: Colors.white),
          ),
          const SizedBox(height: 5),
          Text(
            'Trader Account',
            style: AppTextStyles.bodySmall.copyWith(color: Colors.white70),
          ),
        ],
      ),
    );
  }

  Widget _sectionTitle(String text) {
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 10),
      child: Align(
        alignment: Alignment.centerLeft,
        child: Text(text, style: AppTextStyles.labelMedium),
      ),
    );
  }

  Widget _tile(
      IconData icon,
      String title, {
        required VoidCallback onTap,
      }) {
    return GestureDetector(
      onTap: onTap,
      child: Container(
        margin: const EdgeInsets.symmetric(horizontal: 16, vertical: 6),
        padding: const EdgeInsets.all(14),
        decoration: BoxDecoration(
          color: AppColors.cardBackground,
          borderRadius: BorderRadius.circular(12),
        ),
        child: Row(
          children: [
            Icon(icon, color: AppColors.primaryDark),
            const SizedBox(width: 12),
            Expanded(
              child: Text(title, style: AppTextStyles.bodyLarge),
            ),
            const Icon(Icons.chevron_right),
          ],
        ),
      ),
    );
  }

  Widget _languageTile() {
    return Container(
      margin: const EdgeInsets.symmetric(horizontal: 16, vertical: 6),
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: AppColors.cardBackground,
        borderRadius: BorderRadius.circular(12),
      ),
      child: Row(
        children: [
          const Icon(Icons.language, color: AppColors.primaryDark),
          const SizedBox(width: 12),
          const Expanded(child: Text('Language')),
          DropdownButton<String>(
            value: selectedLang,
            underline: const SizedBox(),
            items: const [
              DropdownMenuItem(value: 'EN', child: Text('EN')),
              DropdownMenuItem(value: 'AR', child: Text('AR')),
            ],
            onChanged: (v) {
              setState(() {
                selectedLang = v!;
              });
            },
          ),
        ],
      ),
    );
  }

  Widget _supportCard() {
    return Container(
      margin: const EdgeInsets.all(16),
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: AppColors.cardBackground,
        borderRadius: BorderRadius.circular(12),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Text('Need Help', style: AppTextStyles.heading4),
          const SizedBox(height: 8),
          const Text(
            'Support team available 24/7',
            style: AppTextStyles.bodySmall,
          ),
          const SizedBox(height: 12),
          SizedBox(
            width: double.infinity,
            child: ElevatedButton(
              style: ElevatedButton.styleFrom(
                backgroundColor: AppColors.secondary,
                padding: const EdgeInsets.symmetric(vertical: 14),
              ),
              onPressed: () {
                Navigator.pushNamed(context, '/support');
              },
              child: const Text('Contact Support'),
            ),
          ),
        ],
      ),
    );
  }
}
