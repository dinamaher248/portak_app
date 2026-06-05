# Portak App - Implementation Roadmap

## 📋 Overview

This document provides a step-by-step roadmap for implementing the remaining screens and features of the Portak app. Each screen is broken down into components and implementation steps.

---

## 🎯 Screens to Implement

### ✅ Completed Screens

1. **Splash Screen** - ✅ Done

1. **Onboarding Screen** - ✅ Done

1. **Dashboard Screen** - ✅ Done

### 🔄 Screens to Implement

#### 1. **Login Screen**

**Purpose**: User authentication

**Components**:

- Email input field

- Password input field

- "Remember me" checkbox

- Login button

- "Forgot password?" link

- Sign up link

**Implementation Steps**:

```
// Create file: lib/screens/login_screen.dart

class LoginScreen extends StatefulWidget {
  @override
  State<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends State<LoginScreen> {
  final _formKey = GlobalKey<FormState>();
  final _emailController = TextEditingController();
  final _passwordController = TextEditingController();
  bool _rememberMe = false;
  bool _isLoading = false;

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: CustomAppBar(
        title: 'Login',
        showBackButton: false,
      ),
      body: SingleChildScrollView(
        padding: const EdgeInsets.all(AppDimensions.paddingLarge),
        child: Form(
          key: _formKey,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              // Welcome text
              Text(
                'Welcome Back',
                style: AppTextStyles.heading2,
              ),
              const SizedBox(height: 8),
              Text(
                'Sign in to your account',
                style: AppTextStyles.bodyMedium,
              ),
              const SizedBox(height: AppDimensions.paddingLarge),
              
              // Email field
              CustomTextField(
                label: 'Email',
                controller: _emailController,
                validator: Validators.validateEmail,
                keyboardType: TextInputType.emailAddress,
                prefixIcon: Icons.email,
              ),
              const SizedBox(height: AppDimensions.paddingMedium),
              
              // Password field
              CustomTextField(
                label: 'Password',
                controller: _passwordController,
                validator: Validators.validatePassword,
                obscureText: true,
                prefixIcon: Icons.lock,
                suffixIcon: Icons.visibility,
              ),
              const SizedBox(height: AppDimensions.paddingMedium),
              
              // Remember me checkbox
              Row(
                children: [
                  Checkbox(
                    value: _rememberMe,
                    onChanged: (value) {
                      setState(() => _rememberMe = value ?? false);
                    },
                  ),
                  Text('Remember me', style: AppTextStyles.bodySmall),
                ],
              ),
              
              // Forgot password link
              Align(
                alignment: Alignment.centerRight,
                child: TextButton(
                  onPressed: () {
                    // Navigate to forgot password
                  },
                  child: const Text('Forgot Password?'),
                ),
              ),
              const SizedBox(height: AppDimensions.paddingLarge),
              
              // Login button
              CustomButton(
                label: 'Login',
                onPressed: _handleLogin,
                isLoading: _isLoading,
                width: double.infinity,
              ),
              const SizedBox(height: AppDimensions.paddingMedium),
              
              // Sign up link
              Row(
                mainAxisAlignment: MainAxisAlignment.center,
                children: [
                  Text("Don't have an account? ", style: AppTextStyles.bodySmall),
                  TextButton(
                    onPressed: () {
                      Navigator.of(context).pushNamed('/signup');
                    },
                    child: const Text('Sign Up'),
                  ),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }

  void _handleLogin() async {
    if (_formKey.currentState!.validate()) {
      setState(() => _isLoading = true);
      
      try {
        // Call API to login
        // ApiService.login(email, password)
        
        // On success:
        Navigator.of(context).pushReplacementNamed('/dashboard');
      } catch (e) {
        // Show error
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text('Login failed: $e')),
        );
      } finally {
        setState(() => _isLoading = false);
      }
    }
  }

  @override
  void dispose() {
    _emailController.dispose();
    _passwordController.dispose();
    super.dispose();
  }
}
```

**Update main.dart**:

```
routes: {
  '/login': (context) => const LoginScreen(),
}
```

---

#### 2. **Add Shipment Screen** (Multi-step form)

**Purpose**: Create new shipments

**Steps**:

1. Shipment Details (name, category, description)

1. Dimensions (weight, dimensions)

1. Route (source, destination)

1. Delivery Options (fast, standard, storage)

1. Review & Confirm

**Implementation**:

```
// Create file: lib/screens/add_shipment_screen.dart

class AddShipmentScreen extends StatefulWidget {
  @override
  State<AddShipmentScreen> createState() => _AddShipmentScreenState();
}

class _AddShipmentScreenState extends State<AddShipmentScreen> {
  int _currentStep = 0;
  final _formKey = GlobalKey<FormState>();
  
  // Form controllers
  final _nameController = TextEditingController();
  final _categoryController = TextEditingController();
  final _descriptionController = TextEditingController();
  final _weightController = TextEditingController();
  final _sourcePortController = TextEditingController();
  final _destinationController = TextEditingController();
  
  String? _selectedDeliveryOption;

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: CustomAppBar(
        title: 'Add Shipment',
        showBackButton: true,
      ),
      body: Column(
        children: [
          // Progress indicator
          _buildProgressIndicator(),
          
          // Form content
          Expanded(
            child: SingleChildScrollView(
              padding: const EdgeInsets.all(AppDimensions.paddingMedium),
              child: Form(
                key: _formKey,
                child: _buildStepContent(),
              ),
            ),
          ),
          
          // Navigation buttons
          _buildNavigationButtons(),
        ],
      ),
    );
  }

  Widget _buildProgressIndicator() {
    return Padding(
      padding: const EdgeInsets.all(AppDimensions.paddingMedium),
      child: Column(
        children: [
          Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: List.generate(5, (index) {
              return _buildStepIndicator(index);
            }),
          ),
          const SizedBox(height: 8),
          Text(
            'Step ${_currentStep + 1} of 5',
            style: AppTextStyles.labelMedium,
          ),
        ],
      ),
    );
  }

  Widget _buildStepIndicator(int index) {
    bool isActive = index == _currentStep;
    bool isCompleted = index < _currentStep;
    
    return Container(
      width: 40,
      height: 40,
      decoration: BoxDecoration(
        color: isActive || isCompleted
            ? AppColors.primaryDark
            : AppColors.lightGray,
        borderRadius: BorderRadius.circular(20),
      ),
      child: Center(
        child: isCompleted
            ? const Icon(Icons.check, color: AppColors.white, size: 20)
            : Text(
                '${index + 1}',
                style: TextStyle(
                  color: isActive ? AppColors.white : AppColors.mediumGray,
                  fontWeight: FontWeight.bold,
                ),
              ),
      ),
    );
  }

  Widget _buildStepContent() {
    switch (_currentStep) {
      case 0:
        return _buildStep1();
      case 1:
        return _buildStep2();
      case 2:
        return _buildStep3();
      case 3:
        return _buildStep4();
      case 4:
        return _buildStep5();
      default:
        return const SizedBox();
    }
  }

  Widget _buildStep1() {
    return Column(
      children: [
        Text('Shipment Details', style: AppTextStyles.heading3),
        const SizedBox(height: AppDimensions.paddingLarge),
        CustomTextField(
          label: 'Shipment Name',
          controller: _nameController,
          validator: (value) => Validators.validateRequired(value, fieldName: 'Shipment name'),
          hint: 'e.g., Electronics Batch #492',
        ),
        const SizedBox(height: AppDimensions.paddingMedium),
        CustomDropdownField<String>(
          label: 'Category',
          items: AppConstants.shipmentCategories,
          itemLabel: (item) => item,
          onChanged: (value) => setState(() => _categoryController.text = value ?? ''),
        ),
        const SizedBox(height: AppDimensions.paddingMedium),
        CustomTextField(
          label: 'Description',
          controller: _descriptionController,
          validator: (value) => Validators.validateRequired(value, fieldName: 'Description'),
          hint: 'Describe your shipment',
          maxLines: 3,
        ),
      ],
    );
  }

  Widget _buildStep2() {
    return Column(
      children: [
        Text('Dimensions & Weight', style: AppTextStyles.heading3),
        const SizedBox(height: AppDimensions.paddingLarge),
        CustomTextField(
          label: 'Weight (kg)',
          controller: _weightController,
          validator: (value) => Validators.validatePositiveNumber(value, fieldName: 'Weight'),
          keyboardType: TextInputType.number,
          hint: 'e.g., 25.5',
        ),
        const SizedBox(height: AppDimensions.paddingMedium),
        CustomTextField(
          label: 'Dimensions (L×W×H in cm)',
          hint: 'e.g., 100×50×50',
          validator: (value) => Validators.validateRequired(value, fieldName: 'Dimensions'),
        ),
      ],
    );
  }

  Widget _buildStep3() {
    return Column(
      children: [
        Text('Shipment Route', style: AppTextStyles.heading3),
        const SizedBox(height: AppDimensions.paddingLarge),
        CustomDropdownField<String>(
          label: 'Source Port',
          items: AppConstants.ports,
          itemLabel: (item) => item,
          onChanged: (value) => setState(() => _sourcePortController.text = value ?? ''),
        ),
        const SizedBox(height: AppDimensions.paddingMedium),
        CustomTextField(
          label: 'Destination',
          controller: _destinationController,
          validator: (value) => Validators.validateRequired(value, fieldName: 'Destination'),
          hint: 'e.g., Khartoum',
        ),
      ],
    );
  }

  Widget _buildStep4() {
    return Column(
      children: [
        Text('Delivery Options', style: AppTextStyles.heading3),
        const SizedBox(height: AppDimensions.paddingLarge),
        _buildDeliveryOption(
          'Fast Delivery',
          'Express delivery to destination',
          'fast',
          '5000 SDG',
        ),
        const SizedBox(height: 12),
        _buildDeliveryOption(
          'Standard Delivery',
          'Regular delivery (2-3 days)',
          'standard',
          '3000 SDG',
        ),
        const SizedBox(height: 12),
        _buildDeliveryOption(
          'Storage',
          'Store at our warehouse',
          'storage',
          '1000 SDG/day',
        ),
      ],
    );
  }

  Widget _buildDeliveryOption(
    String title,
    String subtitle,
    String value,
    String price,
  ) {
    return GestureDetector(
      onTap: () => setState(() => _selectedDeliveryOption = value),
      child: Container(
        padding: const EdgeInsets.all(AppDimensions.paddingMedium),
        decoration: BoxDecoration(
          border: Border.all(
            color: _selectedDeliveryOption == value
                ? AppColors.primaryDark
                : AppColors.lightGray,
            width: 2,
          ),
          borderRadius: BorderRadius.circular(AppDimensions.radiusLarge),
        ),
        child: Row(
          mainAxisAlignment: MainAxisAlignment.spaceBetween,
          children: [
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(title, style: AppTextStyles.labelLarge),
                  Text(subtitle, style: AppTextStyles.bodySmall),
                ],
              ),
            ),
            Column(
              crossAxisAlignment: CrossAxisAlignment.end,
              children: [
                Text(price, style: AppTextStyles.labelLarge),
                Radio<String>(
                  value: value,
                  groupValue: _selectedDeliveryOption,
                  onChanged: (v) => setState(() => _selectedDeliveryOption = v),
                ),
              ],
            ),
          ],
        ),
      ),
    );
  }

  Widget _buildStep5() {
    return Column(
      children: [
        Text('Review & Confirm', style: AppTextStyles.heading3),
        const SizedBox(height: AppDimensions.paddingLarge),
        _buildReviewItem('Shipment Name', _nameController.text),
        _buildReviewItem('Category', _categoryController.text),
        _buildReviewItem('Weight', '${_weightController.text} kg'),
        _buildReviewItem('Route', '${_sourcePortController.text} → ${_destinationController.text}'),
        _buildReviewItem('Delivery Option', _selectedDeliveryOption ?? 'Not selected'),
        const SizedBox(height: AppDimensions.paddingLarge),
        Container(
          padding: const EdgeInsets.all(AppDimensions.paddingMedium),
          decoration: BoxDecoration(
            color: AppColors.veryLightGray,
            borderRadius: BorderRadius.circular(AppDimensions.radiusLarge),
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text('Estimated Cost', style: AppTextStyles.labelLarge),
              const SizedBox(height: 8),
              Text('5000 SDG', style: AppTextStyles.heading3),
            ],
          ),
        ),
      ],
    );
  }

  Widget _buildReviewItem(String label, String value) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 8),
      child: Row(
        mainAxisAlignment: MainAxisAlignment.spaceBetween,
        children: [
          Text(label, style: AppTextStyles.labelMedium),
          Text(value, style: AppTextStyles.bodyMedium),
        ],
      ),
    );
  }

  Widget _buildNavigationButtons() {
    return Padding(
      padding: const EdgeInsets.all(AppDimensions.paddingMedium),
      child: Row(
        children: [
          if (_currentStep > 0)
            Expanded(
              child: CustomButton(
                label: 'Back',
                onPressed: () => setState(() => _currentStep--),
                type: ButtonType.outline,
              ),
            ),
          if (_currentStep > 0) const SizedBox(width: 12),
          Expanded(
            child: CustomButton(
              label: _currentStep == 4 ? 'Submit' : 'Next',
              onPressed: () {
                if (_formKey.currentState!.validate()) {
                  if (_currentStep == 4) {
                    // Submit shipment
                    Navigator.of(context).pop();
                  } else {
                    setState(() => _currentStep++);
                  }
                }
              },
              type: ButtonType.primary,
            ),
          ),
        ],
      ),
    );
  }

  @override
  void dispose() {
    _nameController.dispose();
    _categoryController.dispose();
    _descriptionController.dispose();
    _weightController.dispose();
    _sourcePortController.dispose();
    _destinationController.dispose();
    super.dispose();
  }
}
```

---

#### 3. **Shipment Tracking Screen**

**Purpose**: Real-time tracking with map

**Components**:

- Map view

- Current location

- Tracking timeline

- Driver info

- Estimated arrival

---

#### 4. **Notifications Screen**

**Purpose**: Display all notifications

**Components**:

- Notification list

- Mark as read

- Delete notification

- Filter by type

---

#### 5. **Wallet Screen**

**Purpose**: Payment and balance management

**Components**:

- Balance display

- Add funds button

- Transaction history

- Withdrawal option

---

#### 6. **Profile Screen**

**Purpose**: User profile and settings

**Components**:

- Profile picture

- User info

- Settings options

- Logout button

---

## 🔄 State Management Implementation

### Option 1: Provider (Recommended for beginners)

```
// Create file: lib/providers/shipment_provider.dart

import 'package:flutter/material.dart';

class ShipmentProvider extends ChangeNotifier {
  List<Shipment> _shipments = [];
  bool _isLoading = false;

  List<Shipment> get shipments => _shipments;
  bool get isLoading => _isLoading;

  Future<void> fetchShipments() async {
    _isLoading = true;
    notifyListeners();
    
    try {
      // _shipments = await ApiService.getShipments();
    } catch (e) {
      print('Error: $e');
    } finally {
      _isLoading = false;
      notifyListeners();
    }
  }

  Future<void> createShipment(Shipment shipment) async {
    try {
      // await ApiService.createShipment(shipment);
      _shipments.add(shipment);
      notifyListeners();
    } catch (e) {
      print('Error: $e');
    }
  }
}
```

**Usage in Widget**:

```
class MyWidget extends StatelessWidget {
  @override
  Widget build(BuildContext context) {
    return Consumer<ShipmentProvider>(
      builder: (context, provider, _) {
        if (provider.isLoading) {
          return const CircularProgressIndicator();
        }
        
        return ListView.builder(
          itemCount: provider.shipments.length,
          itemBuilder: (context, index) {
            return ShipmentCard(shipment: provider.shipments[index]);
          },
        );
      },
    );
  }
}
```

---

## 📡 API Service Implementation

```
// Create file: lib/services/api_service.dart

import 'package:dio/dio.dart';
import '../config/constants.dart';
import '../models/shipment_model.dart';

class ApiService {
  static final Dio _dio = Dio(
    BaseOptions(
      baseUrl: AppConstants.baseUrl,
      connectTimeout: Duration(seconds: AppConstants.apiTimeout),
      receiveTimeout: Duration(seconds: AppConstants.apiTimeout),
    ),
  );

  // Add auth token to requests
  static void setAuthToken(String token) {
    _dio.options.headers['Authorization'] = 'Bearer $token';
  }

  // Get all shipments
  static Future<List<Shipment>> getShipments() async {
    try {
      final response = await _dio.get('/shipments');
      final shipments = (response.data as List)
          .map((s) => Shipment.fromJson(s))
          .toList();
      return shipments;
    } catch (e) {
      throw Exception('Failed to fetch shipments: $e');
    }
  }

  // Get single shipment
  static Future<Shipment> getShipment(String id) async {
    try {
      final response = await _dio.get('/shipments/$id');
      return Shipment.fromJson(response.data);
    } catch (e) {
      throw Exception('Failed to fetch shipment: $e');
    }
  }

  // Create shipment
  static Future<Shipment> createShipment(Shipment shipment) async {
    try {
      final response = await _dio.post(
        '/shipments',
        data: shipment.toJson(),
      );
      return Shipment.fromJson(response.data);
    } catch (e) {
      throw Exception('Failed to create shipment: $e');
    }
  }

  // Update shipment
  static Future<Shipment> updateShipment(String id, Shipment shipment) async {
    try {
      final response = await _dio.put(
        '/shipments/$id',
        data: shipment.toJson(),
      );
      return Shipment.fromJson(response.data);
    } catch (e) {
      throw Exception('Failed to update shipment: $e');
    }
  }

  // Delete shipment
  static Future<void> deleteShipment(String id) async {
    try {
      await _dio.delete('/shipments/$id');
    } catch (e) {
      throw Exception('Failed to delete shipment: $e');
    }
  }
}
```

---

## 📋 Implementation Checklist

### Phase 1: Authentication

- [ ] Create LoginScreen

- [ ] Create SignupScreen

- [ ] Create ForgotPasswordScreen

- [ ] Implement authentication logic

- [ ] Add token storage

### Phase 2: Core Features

- [ ] Create AddShipmentScreen (5 steps)

- [ ] Create ShipmentTrackingScreen

- [ ] Create ShipmentsListScreen

- [ ] Implement shipment API calls

### Phase 3: Additional Features

- [ ] Create NotificationsScreen

- [ ] Create WalletScreen

- [ ] Create ProfileScreen

- [ ] Implement notifications

### Phase 4: Polish

- [x] Add error handling

- [ ] Add loading states

- [ ] Add animations

- [ ] Test all screens

- [ ] Optimize performance

---

## 🚀 Next Steps

1. **Choose State Management**: Provider or Bloc

1. **Implement API Service**: Connect to backend

1. **Create Remaining Screens**: Follow the patterns above

1. **Add Error Handling**: Try-catch blocks

1. **Test Thoroughly**: Unit and widget tests

1. **Deploy**: Build APK/IPA

---

**Happy Coding! 🎉**

