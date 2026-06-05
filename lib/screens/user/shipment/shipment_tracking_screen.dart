import 'package:flutter/material.dart';
import '../../../config/theme.dart';

class ShipmentTrackingScreen extends StatefulWidget {
  const ShipmentTrackingScreen({super.key});

  @override
  State<ShipmentTrackingScreen> createState() =>
      _ShipmentTrackingScreenState();
}

class _ShipmentTrackingScreenState
    extends State<ShipmentTrackingScreen> {
  final List<Map<String, dynamic>> trackingSteps = [
    {
      'title': 'Shipment Created',
      'time': '08:30 AM',
      'done': true,
    },
    {
      'title': 'Customs Clearance',
      'time': '11:15 AM',
      'done': true,
    },
    {
      'title': 'Loaded To Truck',
      'time': '01:45 PM',
      'done': true,
    },
    {
      'title': 'On The Way To Khartoum',
      'time': '04:00 PM',
      'done': true,
    },
    {
      'title': 'Arriving Soon',
      'time': 'ETA 2 Hours',
      'done': false,
    },
  ];

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: AppColors.background,

      appBar: AppBar(
        backgroundColor: AppColors.primaryDark,
        elevation: 0,
        title: const Text(
          'Live Tracking',
          style: TextStyle(
            color: Colors.white,
            fontWeight: FontWeight.bold,
          ),
        ),
        leading: IconButton(
          icon: const Icon(Icons.arrow_back, color: Colors.white),
          onPressed: () {
            Navigator.pop(context);
          },
        ),
      ),

      body: SingleChildScrollView(
        child: Column(
          children: [

            // MAP PLACEHOLDER
            Container(
              height: 260,
              width: double.infinity,
              decoration: const BoxDecoration(
                color: Color(0xFFE8EEF5),
              ),
              child: Stack(
                children: [

                  Center(
                    child: Icon(
                      Icons.map,
                      size: 100,
                      color: AppColors.primaryDark.withOpacity(0.15),
                    ),
                  ),

                  Positioned(
                    top: 20,
                    left: 20,
                    child: _locationTag(
                      'Port Sudan',
                      Icons.location_on,
                    ),
                  ),

                  Positioned(
                    bottom: 30,
                    right: 20,
                    child: _locationTag(
                      'Khartoum',
                      Icons.flag,
                    ),
                  ),

                  Center(
                    child: Container(
                      padding: const EdgeInsets.symmetric(
                        horizontal: 18,
                        vertical: 12,
                      ),
                      decoration: BoxDecoration(
                        color: Colors.white,
                        borderRadius: BorderRadius.circular(14),
                        boxShadow: const [
                          BoxShadow(
                            blurRadius: 8,
                            color: Colors.black12,
                          ),
                        ],
                      ),
                      child: const Row(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          Icon(
                            Icons.local_shipping,
                            color: AppColors.primaryDark,
                          ),
                          SizedBox(width: 10),
                          Text(
                            'Truck Moving',
                            style: TextStyle(
                              fontWeight: FontWeight.bold,
                            ),
                          ),
                        ],
                      ),
                    ),
                  ),
                ],
              ),
            ),

            // CONTENT
            Padding(
              padding: const EdgeInsets.all(16),
              child: Column(
                children: [

                  // STATUS CARD
                  Container(
                    padding: const EdgeInsets.all(18),
                    decoration: BoxDecoration(
                      color: Colors.white,
                      borderRadius: BorderRadius.circular(18),
                      boxShadow: const [
                        BoxShadow(
                          blurRadius: 10,
                          color: Colors.black12,
                        ),
                      ],
                    ),
                    child: Column(
                      children: [

                        Row(
                          children: [

                            Container(
                              padding: const EdgeInsets.all(12),
                              decoration: BoxDecoration(
                                color: Colors.green.withOpacity(0.1),
                                borderRadius: BorderRadius.circular(12),
                              ),
                              child: const Icon(
                                Icons.local_shipping,
                                color: Colors.green,
                              ),
                            ),

                            const SizedBox(width: 14),

                            const Expanded(
                              child: Column(
                                crossAxisAlignment:
                                CrossAxisAlignment.start,
                                children: [
                                  Text(
                                    'Shipment In Transit',
                                    style: TextStyle(
                                      fontSize: 17,
                                      fontWeight: FontWeight.bold,
                                    ),
                                  ),
                                  SizedBox(height: 4),
                                  Text(
                                    'Estimated arrival today',
                                    style: TextStyle(
                                      color: Colors.grey,
                                    ),
                                  ),
                                ],
                              ),
                            ),
                          ],
                        ),

                        const SizedBox(height: 18),

                        ClipRRect(
                          borderRadius: BorderRadius.circular(20),
                          child: LinearProgressIndicator(
                            value: 0.78,
                            minHeight: 10,
                            backgroundColor:
                            Colors.grey.withOpacity(0.2),
                            valueColor:
                            const AlwaysStoppedAnimation<Color>(
                              AppColors.primaryDark,
                            ),
                          ),
                        ),

                        const SizedBox(height: 10),

                        const Row(
                          mainAxisAlignment:
                          MainAxisAlignment.spaceBetween,
                          children: [
                            Text(
                              'Port Sudan',
                              style: TextStyle(
                                fontWeight: FontWeight.w500,
                              ),
                            ),
                            Text(
                              'Khartoum',
                              style: TextStyle(
                                fontWeight: FontWeight.w500,
                              ),
                            ),
                          ],
                        ),
                      ],
                    ),
                  ),

                  const SizedBox(height: 20),

                  // DRIVER CARD
                  Container(
                    padding: const EdgeInsets.all(18),
                    decoration: BoxDecoration(
                      color: Colors.white,
                      borderRadius: BorderRadius.circular(18),
                      boxShadow: const [
                        BoxShadow(
                          blurRadius: 10,
                          color: Colors.black12,
                        ),
                      ],
                    ),
                    child: Row(
                      children: [

                        CircleAvatar(
                          radius: 28,
                          backgroundColor:
                          AppColors.primaryDark.withOpacity(0.1),
                          child: const Icon(
                            Icons.person,
                            color: AppColors.primaryDark,
                          ),
                        ),

                        const SizedBox(width: 14),

                        const Expanded(
                          child: Column(
                            crossAxisAlignment:
                            CrossAxisAlignment.start,
                            children: [
                              Text(
                                'Mohammed Ahmed',
                                style: TextStyle(
                                  fontWeight: FontWeight.bold,
                                  fontSize: 16,
                                ),
                              ),
                              SizedBox(height: 4),
                              Text(
                                'Truck Driver',
                                style: TextStyle(
                                  color: Colors.grey,
                                ),
                              ),
                            ],
                          ),
                        ),

                        IconButton(
                          onPressed: () {},
                          icon: const Icon(
                            Icons.call,
                            color: AppColors.primaryDark,
                          ),
                        ),
                      ],
                    ),
                  ),

                  const SizedBox(height: 20),

                  // TIMELINE
                  Container(
                    padding: const EdgeInsets.all(18),
                    decoration: BoxDecoration(
                      color: Colors.white,
                      borderRadius: BorderRadius.circular(18),
                      boxShadow: const [
                        BoxShadow(
                          blurRadius: 10,
                          color: Colors.black12,
                        ),
                      ],
                    ),
                    child: Column(
                      children: [

                        const Row(
                          children: [
                            Icon(Icons.timeline),
                            SizedBox(width: 8),
                            Text(
                              'Tracking Timeline',
                              style: TextStyle(
                                fontSize: 17,
                                fontWeight: FontWeight.bold,
                              ),
                            ),
                          ],
                        ),

                        const SizedBox(height: 20),

                        ...List.generate(
                          trackingSteps.length,
                              (index) {
                            final item = trackingSteps[index];

                            return Row(
                              crossAxisAlignment:
                              CrossAxisAlignment.start,
                              children: [

                                Column(
                                  children: [

                                    Container(
                                      width: 20,
                                      height: 20,
                                      decoration: BoxDecoration(
                                        color: item['done']
                                            ? Colors.green
                                            : Colors.grey.shade300,
                                        shape: BoxShape.circle,
                                      ),
                                      child: item['done']
                                          ? const Icon(
                                        Icons.check,
                                        size: 14,
                                        color: Colors.white,
                                      )
                                          : null,
                                    ),

                                    if (index !=
                                        trackingSteps.length - 1)
                                      Container(
                                        width: 2,
                                        height: 55,
                                        color: Colors.grey.shade300,
                                      ),
                                  ],
                                ),

                                const SizedBox(width: 14),

                                Expanded(
                                  child: Padding(
                                    padding:
                                    const EdgeInsets.only(top: 2),
                                    child: Column(
                                      crossAxisAlignment:
                                      CrossAxisAlignment.start,
                                      children: [

                                        Text(
                                          item['title'],
                                          style: TextStyle(
                                            fontWeight:
                                            FontWeight.w600,
                                            color: item['done']
                                                ? Colors.black
                                                : Colors.grey,
                                          ),
                                        ),

                                        const SizedBox(height: 4),

                                        Text(
                                          item['time'],
                                          style: const TextStyle(
                                            color: Colors.grey,
                                            fontSize: 13,
                                          ),
                                        ),

                                        const SizedBox(height: 24),
                                      ],
                                    ),
                                  ),
                                ),
                              ],
                            );
                          },
                        ),
                      ],
                    ),
                  ),

                  const SizedBox(height: 30),

                  // ACTION BUTTONS
                  Row(
                    children: [

                      Expanded(
                        child: OutlinedButton.icon(
                          style: OutlinedButton.styleFrom(
                            padding: const EdgeInsets.symmetric(
                              vertical: 14,
                            ),
                            side: const BorderSide(
                              color: AppColors.primaryDark,
                            ),
                            shape: RoundedRectangleBorder(
                              borderRadius:
                              BorderRadius.circular(14),
                            ),
                          ),
                          onPressed: () {},
                          icon: const Icon(
                            Icons.phone,
                            color: AppColors.primaryDark,
                          ),
                          label: const Text(
                            'Call Driver',
                            style: TextStyle(
                              color: AppColors.primaryDark,
                              fontWeight: FontWeight.bold,
                            ),
                          ),
                        ),
                      ),

                      const SizedBox(width: 12),

                      Expanded(
                        child: ElevatedButton.icon(
                          style: ElevatedButton.styleFrom(
                            backgroundColor:
                            AppColors.primaryDark,
                            padding: const EdgeInsets.symmetric(
                              vertical: 14,
                            ),
                            shape: RoundedRectangleBorder(
                              borderRadius:
                              BorderRadius.circular(14),
                            ),
                          ),
                          onPressed: () {},
                          icon: const Icon(Icons.refresh),
                          label: const Text(
                            'Refresh',
                            style: TextStyle(
                              fontWeight: FontWeight.bold,
                            ),
                          ),
                        ),
                      ),
                    ],
                  ),

                  const SizedBox(height: 30),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _locationTag(String title, IconData icon) {
    return Container(
      padding: const EdgeInsets.symmetric(
        horizontal: 14,
        vertical: 10,
      ),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(12),
        boxShadow: const [
          BoxShadow(
            blurRadius: 6,
            color: Colors.black12,
          ),
        ],
      ),
      child: Row(
        children: [
          Icon(
            icon,
            size: 18,
            color: AppColors.primaryDark,
          ),
          const SizedBox(width: 6),
          Text(
            title,
            style: const TextStyle(
              fontWeight: FontWeight.w600,
            ),
          ),
        ],
      ),
    );
  }
}