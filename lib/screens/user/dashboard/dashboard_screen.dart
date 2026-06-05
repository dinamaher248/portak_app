import 'package:flutter/material.dart';

import '../../../config/theme.dart';
import '../../../config/constants.dart';

import '../../../widgets/custom_app_bar.dart';
import '../../../widgets/custom_button.dart';
import '../../../widgets/shipment_card.dart';
import '../../../widgets/bottom_nav_bar.dart';

import '../../../models/shipment_model.dart';

class DashboardScreen extends StatefulWidget {
  const DashboardScreen({Key? key}) : super(key: key);

  @override
  State<DashboardScreen> createState() => _DashboardScreenState();
}

class _DashboardScreenState extends State<DashboardScreen> {
  int _selectedNavIndex = 0;

  final GlobalKey<ScaffoldState> _scaffoldKey =
  GlobalKey<ScaffoldState>();

  final List<Shipment> _shipments = [
    Shipment(
      id: '1',
      trackingNumber: 'PSH-001',
      name: 'Electronics Batch #492',
      category: 'Electronics',
      description: 'Electronic components shipment',
      weight: 2.4,
      sourcePort: 'Port Sudan',
      destination: 'Khartoum',
      status: 'in_clearance',
      cost: 5000,
      driverName: null,
      createdAt: DateTime.now(),
      eta: DateTime.now().add(const Duration(days: 2)),
    ),
    Shipment(
      id: '2',
      trackingNumber: 'PSH-002',
      name: 'Construction Materials',
      category: 'Construction Materials',
      description: 'Building materials shipment',
      weight: 15.0,
      sourcePort: 'Port Sudan',
      destination: 'Omdurman',
      status: 'in_transit',
      cost: 8000,
      driverName: 'Osman M.',
      createdAt: DateTime.now(),
      eta: DateTime.now().add(const Duration(days: 1)),
    ),
  ];

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      key: _scaffoldKey,

      drawer: _buildDrawer(),

      appBar: CustomAppBar(
        title: AppStrings.home,
        showBackButton: false,

        leading: IconButton(
          icon: const Icon(
            Icons.menu,
            color: Colors.white,
          ),
          onPressed: () {
            _scaffoldKey.currentState?.openDrawer();
          },
        ),

        actions: [
          IconButton(
            onPressed: () {
              Navigator.pushNamed(
                context,
                '/notifications',
              );
            },
            icon: const Icon(
              Icons.notifications_none,
              color: Colors.white,
            ),
          ),
        ],
      ),

      body: SingleChildScrollView(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            _buildWelcomeSection(),

            _buildStatsSection(),

            Padding(
              padding: const EdgeInsets.symmetric(
                horizontal: AppDimensions.paddingMedium,
                vertical: AppDimensions.paddingMedium,
              ),
              child: CustomButton(
                label: AppStrings.addNewShipment,
                onPressed: () {
                  Navigator.of(context)
                      .pushNamed('/add_shipment');
                },
                width: double.infinity,
                type: ButtonType.primary,
              ),
            ),

            _buildQuickActions(),

            _buildActiveShipmentsSection(),
          ],
        ),
      ),

      bottomNavigationBar: CustomBottomNavBar(
        currentIndex: _selectedNavIndex,
        onTap: (index) {
          setState(() {
            _selectedNavIndex = index;
          });

          _handleNavigation(index);
        },
        items: [
          BottomNavItem(
            icon: Icons.home,
            label: AppStrings.home,
          ),
          BottomNavItem(
            icon: Icons.local_shipping,
            label: AppStrings.shipments,
          ),
          BottomNavItem(
            icon: Icons.account_balance_wallet,
            label: AppStrings.wallet,
          ),
          BottomNavItem(
            icon: Icons.person,
            label: AppStrings.profile,
          ),
        ],
      ),
    );
  }

  Widget _buildDrawer() {
    return Drawer(
      child: SafeArea(
        child: Column(
          children: [
            Container(
              width: double.infinity,
              padding: const EdgeInsets.all(24),
              decoration: const BoxDecoration(
                color: AppColors.primaryDark,
              ),
              child: Column(
                crossAxisAlignment:
                CrossAxisAlignment.start,
                children: [
                  Container(
                    width: 70,
                    height: 70,
                    decoration: BoxDecoration(
                      color: Colors.white.withOpacity(0.15),
                      borderRadius:
                      BorderRadius.circular(18),
                    ),
                child: Center(
                  child: Image.asset(
                    'assets/images/portak_logo.png',
                    width: 50,
                    height: 50,
                    fit: BoxFit.contain,
                  ),
                ),

                  ),
                  const SizedBox(height: 16),

                  const Text(
                    "PORTAK",
                    style: TextStyle(
                      color: Colors.white,
                      fontSize: 24,
                      fontWeight: FontWeight.bold,
                    ),
                  ),

                  const SizedBox(height: 6),

                  const Text(
                    "Smart Logistics Platform",
                    style: TextStyle(
                      color: Colors.white70,
                      fontSize: 13,
                    ),
                  ),
                ],
              ),
            ),

            Expanded(
              child: ListView(
                padding: EdgeInsets.zero,
                children: [
                  _drawerItem(
                    icon: Icons.home_outlined,
                    title: "Dashboard",
                    onTap: () {
                      Navigator.pop(context);
                    },
                  ),

                  _drawerItem(
                    icon: Icons.local_shipping_outlined,
                    title: "Shipments",
                    onTap: () {
                      Navigator.pop(context);

                      Navigator.pushNamed(
                        context,
                        '/shipments',
                      );
                    },
                  ),

                  _drawerItem(
                    icon: Icons.add_box_outlined,
                    title: "Add Shipment",
                    onTap: () {
                      Navigator.pop(context);

                      Navigator.pushNamed(
                        context,
                        '/add_shipment',
                      );
                    },
                  ),

                  _drawerItem(
                    icon:
                    Icons.account_balance_wallet_outlined,
                    title: "Wallet",
                    onTap: () {
                      Navigator.pop(context);

                      Navigator.pushNamed(
                        context,
                        '/wallet',
                      );
                    },
                  ),

                  _drawerItem(
                    icon: Icons.notifications_outlined,
                    title: "Notifications",
                    onTap: () {
                      Navigator.pop(context);

                      Navigator.pushNamed(
                        context,
                        '/notifications',
                      );
                    },
                  ),

                  _drawerItem(
                    icon: Icons.person_outline,
                    title: "Profile",
                    onTap: () {
                      Navigator.pop(context);

                      Navigator.pushNamed(
                        context,
                        '/profile',
                      );
                    },
                  ),

                  const Divider(),

                  _drawerItem(
                    icon: Icons.settings_outlined,
                    title: "Settings",
                    onTap: () {
                      Navigator.pop(context);
                      Navigator.pushNamed(context, '/settings');
                    },
                  ),

                  _drawerItem(
                    icon: Icons.support_agent_outlined,
                    title: "Support",
                    onTap: () {
                      Navigator.pop(context);
                      Navigator.pushNamed(context, '/support');
                    },
                  ),

                  _drawerItem(
                    icon: Icons.logout,
                    title: "Logout",
                    color: Colors.red,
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
            ),
          ],
        ),
      ),
    );
  }

  Widget _drawerItem({
    required IconData icon,
    required String title,
    required VoidCallback onTap,
    Color color = AppColors.darkGray,
  }) {
    return ListTile(
      leading: Icon(icon, color: color),
      title: Text(
        title,
        style: TextStyle(
          color: color,
          fontWeight: FontWeight.w600,
        ),
      ),
      onTap: onTap,
    );
  }

  Widget _buildWelcomeSection() {
    return Container(
      margin: const EdgeInsets.all(
        AppDimensions.paddingMedium,
      ),
      padding: const EdgeInsets.all(
        AppDimensions.paddingMedium,
      ),
      decoration: BoxDecoration(
        color: AppColors.primaryDark,
        borderRadius: BorderRadius.circular(
          AppDimensions.radiusLarge,
        ),
      ),
      child: Row(
        children: [
          const Expanded(
            child: Column(
              crossAxisAlignment:
              CrossAxisAlignment.start,
              children: [
                Text(
                  'Welcome Back, Ahmed',
                  style: TextStyle(
                    fontSize: 20,
                    fontWeight: FontWeight.bold,
                    color: AppColors.white,
                  ),
                ),

                SizedBox(height: 6),

                Text(
                  'Track and manage shipments easily',
                  style: TextStyle(
                    fontSize: 13,
                    color: AppColors.white,
                  ),
                ),
              ],
            ),
          ),

          Container(
            width: 55,
            height: 55,
            decoration: BoxDecoration(
              color: Colors.white.withOpacity(0.15),
              borderRadius:
              BorderRadius.circular(16),
            ),
            child: const Icon(
              Icons.person,
              color: Colors.white,
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildStatsSection() {
    return Padding(
      padding: const EdgeInsets.symmetric(
        horizontal: AppDimensions.paddingMedium,
      ),
      child: Row(
        children: [
          _buildStatCard(
            '12',
            AppStrings.total,
          ),

          const SizedBox(width: 12),

          _buildStatCard(
            '08',
            AppStrings.delivered,
          ),

          const SizedBox(width: 12),

          _buildStatCard(
            '04',
            AppStrings.inTransit,
            isHighlight: true,
          ),
        ],
      ),
    );
  }

  Widget _buildStatCard(
      String value,
      String label, {
        bool isHighlight = false,
      }) {
    return Expanded(
      child: Container(
        padding: const EdgeInsets.all(
          AppDimensions.paddingMedium,
        ),
        decoration: BoxDecoration(
          color: isHighlight
              ? AppColors.secondary
              : AppColors.primaryDark,
          borderRadius: BorderRadius.circular(
            AppDimensions.radiusLarge,
          ),
        ),
        child: Column(
          crossAxisAlignment:
          CrossAxisAlignment.start,
          children: [
            Text(
              value,
              style: const TextStyle(
                fontSize: 24,
                fontWeight: FontWeight.bold,
                color: AppColors.white,
              ),
            ),

            const SizedBox(height: 4),

            Text(
              label,
              style: const TextStyle(
                fontSize: 12,
                color: AppColors.white,
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _buildQuickActions() {
    return Padding(
      padding: const EdgeInsets.all(
        AppDimensions.paddingMedium,
      ),
      child: Row(
        children: [
          Expanded(
            child: _quickActionCard(
              icon: Icons.add_box_outlined,
              title: "New Shipment",
              onTap: () {
                Navigator.pushNamed(
                  context,
                  '/add_shipment',
                );
              },
            ),
          ),

          const SizedBox(width: 12),

          Expanded(
            child: _quickActionCard(
              icon: Icons.account_balance_wallet,
              title: "Wallet",
              onTap: () {
                Navigator.pushNamed(
                  context,
                  '/wallet',
                );
              },
            ),
          ),

          const SizedBox(width: 12),

          Expanded(
            child: _quickActionCard(
              icon: Icons.location_on_outlined,
              title: "Tracking",
              onTap: () {
                Navigator.pushNamed(
                  context,
                  '/shipment_tracking',
                );
              },
            ),
          ),

          const SizedBox(width: 12),

          Expanded(
            child: _quickActionCard(
              icon: Icons.inventory_2_outlined,
              title: "Storage",
              onTap: () {
                Navigator.pushNamed(
                  context,
                  '/storage',
                );
              },
            ),
          ),
        ],
      ),
    );
  }

  Widget _quickActionCard({
    required IconData icon,
    required String title,
    required VoidCallback onTap,
  }) {
    return GestureDetector(
      onTap: onTap,
      child: Container(
        height: 100,
        decoration: BoxDecoration(
          color: Colors.white,
          borderRadius:
          BorderRadius.circular(18),
          border: Border.all(
            color: AppColors.lightGray,
          ),
        ),
        child: Column(
          mainAxisAlignment:
          MainAxisAlignment.center,
          children: [
            Container(
              width: 48,
              height: 48,
              decoration: BoxDecoration(
                color: AppColors.primaryDark
                    .withOpacity(0.1),
                borderRadius:
                BorderRadius.circular(14),
              ),
              child: Icon(
                icon,
                color: AppColors.primaryDark,
              ),
            ),

            const SizedBox(height: 10),

            Text(
              title,
              style: const TextStyle(
                fontWeight: FontWeight.w600,
                fontSize: 13,
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _buildActiveShipmentsSection() {
    return Column(
      crossAxisAlignment:
      CrossAxisAlignment.start,
      children: [
        Padding(
          padding: const EdgeInsets.symmetric(
            horizontal:
            AppDimensions.paddingMedium,
            vertical:
            AppDimensions.paddingMedium,
          ),
          child: Row(
            mainAxisAlignment:
            MainAxisAlignment.spaceBetween,
            children: [
              const Text(
                AppStrings.activeShipments,
                style: AppTextStyles.heading4,
              ),

              TextButton(
                onPressed: () {
                  Navigator.of(context)
                      .pushNamed('/shipments');
                },
                child: const Text(
                  AppStrings.viewAll,
                ),
              ),
            ],
          ),
        ),

        ..._shipments.map((shipment) {
          return ShipmentCard(
            shipment: shipment,

            onTap: () {
              Navigator.of(context).pushNamed(
                '/shipment_details',
                arguments: shipment.id,
              );
            },

            onTrackTap: () {
              Navigator.of(context).pushNamed(
                '/shipment_tracking',
                arguments: shipment.id,
              );
            },
          );
        }).toList(),

        const SizedBox(
          height: AppDimensions.paddingLarge,
        ),
      ],
    );
  }

  void _handleNavigation(int index) {
    switch (index) {
      case 0:
        break;

      case 1:
        Navigator.of(context)
            .pushNamed('/shipments');
        break;

      case 2:
        Navigator.of(context)
            .pushNamed('/wallet');
        break;

      case 3:
        Navigator.of(context)
            .pushNamed('/profile');
        break;
    }
  }
}