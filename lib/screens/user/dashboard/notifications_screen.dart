import 'package:flutter/material.dart';
import '../../../config/theme.dart';

class NotificationsScreen extends StatefulWidget {
  const NotificationsScreen({super.key});

  @override
  State<NotificationsScreen> createState() => _NotificationsScreenState();
}

class _NotificationsScreenState extends State<NotificationsScreen> {
  final List<Map<String, dynamic>> notifications = [
    {
      'title': 'Shipment delivered',
      'subtitle': 'Your shipment has arrived successfully',
      'time': '2h ago',
      'read': false,
      'type': 'success',
    },
    {
      'title': 'New update available',
      'subtitle': 'App version 2.0 is ready',
      'time': '1d ago',
      'read': true,
      'type': 'info',
    },
    {
      'title': 'Shipment in transit',
      'subtitle': 'Your shipment is moving to destination',
      'time': '3h ago',
      'read': false,
      'type': 'warning',
    },
  ];

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: AppColors.veryLightGray,
      appBar: AppBar(
        title: const Text('Notifications'),
        backgroundColor: AppColors.primaryDark,
        actions: [
          IconButton(
            icon: const Icon(Icons.done_all),
            onPressed: () {
              setState(() {
                for (var n in notifications) {
                  n['read'] = true;
                }
              });
            },
          )
        ],
      ),
      body: ListView.builder(
        padding: const EdgeInsets.all(16),
        itemCount: notifications.length,
        itemBuilder: (context, index) {
          final item = notifications[index];
          return _buildNotificationCard(item);
        },
      ),
    );
  }

  Widget _buildNotificationCard(Map<String, dynamic> item) {
    final bool isRead = item['read'];

    Color iconColor;
    IconData icon;

    switch (item['type']) {
      case 'success':
        icon = Icons.check_circle;
        iconColor = AppColors.delivered;
        break;
      case 'warning':
        icon = Icons.local_shipping;
        iconColor = AppColors.inTransit;
        break;
      default:
        icon = Icons.info;
        iconColor = AppColors.primaryDark;
    }

    return Container(
      margin: const EdgeInsets.only(bottom: 12),
      decoration: BoxDecoration(
        color: isRead ? Colors.white : AppColors.white,
        borderRadius: BorderRadius.circular(12),
        border: Border.all(
          color: isRead ? AppColors.lightGray : AppColors.primaryDark,
          width: isRead ? 1 : 1.5,
        ),
        boxShadow: [
          BoxShadow(
            color: Colors.black.withOpacity(0.05),
            blurRadius: 10,
            offset: const Offset(0, 4),
          ),
        ],
      ),
      child: ListTile(
        leading: CircleAvatar(
          backgroundColor: iconColor.withOpacity(0.1),
          child: Icon(icon, color: iconColor),
        ),
        title: Text(
          item['title'],
          style: TextStyle(
            fontWeight: isRead ? FontWeight.normal : FontWeight.bold,
            color: AppColors.primaryDark,
          ),
        ),
        subtitle: Text(
          item['subtitle'],
          style: const TextStyle(color: AppColors.mediumGray),
        ),
        trailing: Text(
          item['time'],
          style: const TextStyle(fontSize: 12, color: AppColors.mediumGray),
        ),
        onTap: () {
          setState(() {
            item['read'] = true;
          });
        },
      ),
    );
  }
}