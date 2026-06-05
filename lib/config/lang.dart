class Lang {
  static String get(String key, String lang) {
    final data = {
      'ar': {
        'home': 'الرئيسية',
        'shipments': 'الشحنات',
        'wallet': 'المحفظة',
        'profile': 'الملف الشخصي',
        'add': 'إضافة شحنة',
        'welcome': 'مرحباً بك',
      },
      'en': {
        'home': 'Home',
        'shipments': 'Shipments',
        'wallet': 'Wallet',
        'profile': 'Profile',
        'add': 'Add Shipment',
        'welcome': 'Welcome Back',
      }
    };

    return data[lang]?[key] ?? key;
  }
}