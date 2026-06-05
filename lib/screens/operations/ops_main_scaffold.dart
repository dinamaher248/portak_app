import 'package:flutter/material.dart';
import '../../config/theme.dart';
import 'ops_dashboard_screen.dart';
import 'ops_shipments_screen.dart';
import 'ops_warehouse_screen.dart';
import 'ops_drivers_screen.dart';
import 'ops_users_screen.dart';
import 'ops_customs_agents_screen.dart';
import 'ops_employees_screen.dart';
import 'ops_wallet_screen.dart';
import 'ops_reports_screen.dart';

class OpsMainScaffold extends StatefulWidget {
  final int initialTab;
  const OpsMainScaffold({super.key, this.initialTab = 0});

  @override
  State<OpsMainScaffold> createState() => _OpsMainScaffoldState();
}

class _OpsMainScaffoldState extends State<OpsMainScaffold> {
  late int _selectedIndex;

  final List<Widget> _screens = [
    const OpsDashboardScreen(),
    const OpsShipmentsScreen(),
    const OpsWarehouseScreen(),
    const OpsDriversScreen(),
    const OpsUsersScreen(),
    const OpsCustomsAgentsScreen(),
    const OpsEmployeesScreen(),
    const OpsWalletScreen(),
    const OpsReportsScreen(),
  ];

  final List<String> _titles = [
    'Dashboard',
    'Shipments',
    'Warehouses',
    'Drivers',
    'Users',
    'Customs Agents',
    'Employees',
    'Wallets',
    'Reports',
  ];

  @override
  void initState() {
    super.initState();
    _selectedIndex = widget.initialTab;
  }

  @override
  Widget build(BuildContext context) {
    final isDesktop = MediaQuery.of(context).size.width > 900;

    return Scaffold(
      appBar: AppBar(
        title: Text(_titles[_selectedIndex]),
        actions: [
          IconButton(
            icon: const Icon(Icons.notifications_outlined),
            onPressed: () => Navigator.pushNamed(context, '/notifications'),
          ),
          IconButton(
            icon: const Icon(Icons.person_outline),
            onPressed: () => Navigator.pushNamed(context, '/profile'),
          ),
        ],
      ),
      drawer: isDesktop ? null : _buildDrawer(),
      body: Row(
        children: [
          if (isDesktop) _buildSidebar(),
          Expanded(child: _screens[_selectedIndex]),
        ],
      ),
    );
  }

  Widget _buildSidebar() {
    return Container(
      width: 250,
      color: AppColors.primaryDark,
      child: ListView(
        children: [
          const DrawerHeader(
            child: Center(
              child: Text(
                'PORTAK OPS',
                style: TextStyle(
                  color: Colors.white,
                  fontSize: 24,
                  fontWeight: FontWeight.bold,
                ),
              ),
            ),
          ),
          ..._buildNavItems(),
        ],
      ),
    );
  }

  Widget _buildDrawer() {
    return Drawer(
      child: ListView(
        children: [
          DrawerHeader(
            decoration: const BoxDecoration(color: AppColors.primaryDark),
            child: Column(
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                Image.asset('assets/images/portak_logo.png', height: 60, errorBuilder: (_,__,___) => const Icon(Icons.local_shipping, color: Colors.white, size: 50)),
                const SizedBox(height: 10),
                const Text('Operations Portal', style: TextStyle(color: Colors.white, fontSize: 18)),
              ],
            ),
          ),
          ..._buildNavItems(),
        ],
      ),
    );
  }

  List<Widget> _buildNavItems() {
    final List<Map<String, dynamic>> items = [
      {'icon': Icons.dashboard, 'label': 'Dashboard'},
      {'icon': Icons.local_shipping, 'label': 'Shipments'},
      {'icon': Icons.warehouse, 'label': 'Warehouses'},
      {'icon': Icons.drive_eta, 'label': 'Drivers'},
      {'icon': Icons.people, 'label': 'Users'},
      {'icon': Icons.gavel, 'label': 'Customs Agents'},
      {'icon': Icons.badge, 'label': 'Employees'},
      {'icon': Icons.account_balance_wallet, 'label': 'Wallets'},
      {'icon': Icons.bar_chart, 'label': 'Reports'},
    ];

    return items.asMap().entries.map((entry) {
      final index = entry.key;
      final item = entry.value;
      final isSelected = _selectedIndex == index;

      return ListTile(
        leading: Icon(
          item['icon'],
          color: isSelected ? AppColors.secondary : (MediaQuery.of(context).size.width > 900 ? Colors.white : AppColors.mediumGray),
        ),
        title: Text(
          item['label'],
          style: TextStyle(
            color: isSelected ? AppColors.secondary : (MediaQuery.of(context).size.width > 900 ? Colors.white : AppColors.darkGray),
            fontWeight: isSelected ? FontWeight.bold : FontWeight.normal,
          ),
        ),
        selected: isSelected,
        onTap: () {
          setState(() => _selectedIndex = index);
          if (MediaQuery.of(context).size.width <= 900) {
            Navigator.pop(context);
          }
        },
      );
    }).toList();
  }
}
