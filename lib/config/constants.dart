class AppConstants {
  // App Info
  static const String appName = 'Portak';
  static const String appVersion = '1.0.0';
  static const String appTagline = 'From port to your door';
  
  // API Configuration
  static const String apiBaseUrl = 'http://0.0.0.0:3001/api';
  static const String baseUrl = 'http://0.0.0.0:3001/api';
  static const int apiTimeout = 30; // seconds

  // Auth Storage Keys
  static const String accessTokenKey = 'access_token';
  static const String refreshTokenKey = 'refresh_token';
  static const String userRoleKey = 'user_role';
  static const String userIdKey = 'user_id';

  // Legacy Storage Keys
  static const String userTokenKey = 'user_token';
  static const String userDataKey = 'user_data';
  static const String isLoggedInKey = 'is_logged_in';
  static const String userPreferencesKey = 'user_preferences';
  
  // Pagination
  static const int pageSize = 20;
  static const int initialPage = 1;
  
  // Durations
  static const Duration splashDuration = Duration(seconds: 3);
  static const Duration snackBarDuration = Duration(seconds: 3);
  static const Duration debounceDelay = Duration(milliseconds: 500);
  
  // Validation Rules
  static const int minPasswordLength = 8;
  static const int maxPasswordLength = 128;
  static const int minPhoneLength = 9;
  static const int maxPhoneLength = 15;
  
  // Shipment Status
  static const String statusPending = 'pending';
  static const String statusInClearance = 'in_clearance';
  static const String statusInTransit = 'in_transit';
  static const String statusDelivered = 'delivered';
  static const String statusCancelled = 'cancelled';
  
  // Port Locations
  static const List<String> ports = [
    'Port Sudan',
    'Khartoum',
    'Omdurman',
  ];
  
  // Shipment Categories
  static const List<String> shipmentCategories = [
    'Electronics',
    'Construction Materials',
    'Textiles',
    'Food & Beverages',
    'Machinery',
    'Other',
  ];
  
  // Delivery Options
  static const String deliveryFast = 'fast';
  static const String deliveryStandard = 'standard';
  static const String deliveryStorage = 'storage';
}

class AppStrings {
  // General
  static const String appName = 'Portak';
  static const String ok = 'OK';
  static const String cancel = 'Cancel';
  static const String save = 'Save';
  static const String delete = 'Delete';
  static const String edit = 'Edit';
  static const String add = 'Add';
  static const String back = 'Back';
  static const String next = 'Next';
  static const String skip = 'Skip';
  static const String done = 'Done';
  static const String loading = 'Loading...';
  static const String error = 'Error';
  static const String success = 'Success';
  
  // Onboarding
  static const String onboardingTitle1 = 'Easy Shipping';
  static const String onboardingDesc1 = 'Handle port logistics with a few taps on your phone.';
  static const String onboardingTitle2 = 'Real-time Tracking';
  static const String onboardingDesc2 = 'Know exactly where your cargo is from port to destination.';
  static const String onboardingTitle3 = 'Secure Payments';
  static const String onboardingDesc3 = 'Safe and transparent payment options for all transactions.';
  static const String getStarted = 'Get Started';
  
  // Dashboard
  static const String welcome = 'Welcome';
  static const String portalLogisticsTrader = 'Portak Logistics Trader';
  static const String total = 'Total';
  static const String delivered = 'Delivered';
  static const String inTransit = 'In Transit';
  static const String addNewShipment = 'Add New Shipment';
  static const String activeShipments = 'Active Shipments';
  static const String viewAll = 'View All';
  static const String home = 'Home';
  static const String shipments = 'Shipments';
  static const String wallet = 'Wallet';
  static const String profile = 'Profile';
  
  // Shipment Details
  static const String shipmentDetails = 'Shipment Details';
  static const String trackingNumber = 'Tracking Number';
  static const String status = 'Status';
  static const String from = 'From';
  static const String to = 'To';
  static const String eta = 'ETA';
  static const String weight = 'Weight';
  static const String cost = 'Cost';
  static const String driver = 'Driver';
  static const String assignedToDriver = 'Assigned to Driver';
  static const String inClearance = 'In Clearance';
  
  // Forms
  static const String shipmentName = 'Shipment Name';
  static const String category = 'Category';
  static const String description = 'Description';
  static const String weight_kg = 'Weight (kg)';
  static const String dimensions = 'Dimensions';
  static const String sourcePort = 'Source Port';
  static const String destination = 'Destination';
  static const String deliveryOption = 'Delivery Option';
  static const String estimatedCost = 'Estimated Cost';
  static const String notes = 'Additional Notes';
  
  // Notifications
  static const String notifications = 'Notifications';
  static const String noNotifications = 'No notifications yet';
  static const String shipmentUpdated = 'Shipment Updated';
  static const String paymentReceived = 'Payment Received';
  static const String deliveryConfirmed = 'Delivery Confirmed';
  
  // Wallet
  static const String walletBalance = 'Wallet Balance';
  static const String addFunds = 'Add Funds';
  static const String transactionHistory = 'Transaction History';
  static const String deposit = 'Deposit';
  static const String withdrawal = 'Withdrawal';
  
  // Profile
  static const String userProfile = 'Profile';
  static const String settings = 'Settings';
  static const String logout = 'Logout';
  static const String language = 'Language';
  static const String notifications_settings = 'Notifications';
  static const String privacy = 'Privacy';
  static const String aboutApp = 'About App';
  
  // Errors
  static const String errorOccurred = 'An error occurred';
  static const String tryAgain = 'Try Again';
  static const String noInternet = 'No internet connection';
  static const String invalidEmail = 'Invalid email address';
  static const String passwordTooShort = 'Password must be at least 8 characters';
  static const String passwordsDoNotMatch = 'Passwords do not match';
  static const String fieldRequired = 'This field is required';
}

class AppDimensions {
  // Padding & Margin
  static const double paddingXSmall = 4;
  static const double paddingSmall = 8;
  static const double paddingMedium = 16;
  static const double paddingLarge = 24;
  static const double paddingXLarge = 32;
  
  // Border Radius
  static const double radiusSmall = 4;
  static const double radiusMedium = 8;
  static const double radiusLarge = 12;
  static const double radiusXLarge = 16;
  static const double radiusCircle = 50;
  
  // Icon Sizes
  static const double iconSmall = 16;
  static const double iconMedium = 24;
  static const double iconLarge = 32;
  static const double iconXLarge = 48;
  
  // Button Heights
  static const double buttonHeightSmall = 36;
  static const double buttonHeightMedium = 44;
  static const double buttonHeightLarge = 52;
  
  // Card Heights
  static const double cardHeightSmall = 80;
  static const double cardHeightMedium = 120;
  static const double cardHeightLarge = 160;
}
