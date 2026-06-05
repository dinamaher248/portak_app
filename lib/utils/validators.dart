class Validators {
  static const String _requiredMsg = 'Field is required';

  // Email
  static String? validateEmail(String? value) {
    if (value == null || value.trim().isEmpty) return 'Email is required';

    final emailRegex = RegExp(
      r'^[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}$',
    );

    if (!emailRegex.hasMatch(value.trim())) {
      return 'Invalid email format';
    }

    return null;
  }

  // Password
  static String? validatePassword(String? value, {bool strict = true}) {
    if (value == null || value.isEmpty) return 'Password is required';

    if (value.length < 8) {
      return 'Min 8 characters required';
    }

    if (!strict) return null;

    if (!value.contains(RegExp(r'[A-Z]'))) {
      return 'Add uppercase letter';
    }

    if (!value.contains(RegExp(r'[a-z]'))) {
      return 'Add lowercase letter';
    }

    if (!value.contains(RegExp(r'[0-9]'))) {
      return 'Add number';
    }

    return null;
  }

  // Phone
  static String? validatePhone(String? value) {
    if (value == null || value.trim().isEmpty) return 'Phone required';

    final cleaned = value.replaceAll(RegExp(r'[^\d]'), '');

    if (cleaned.length < 9 || cleaned.length > 15) {
      return 'Invalid phone number';
    }

    return null;
  }

  // Name
  static String? validateName(String? value) {
    if (value == null || value.trim().isEmpty) return 'Name required';

    if (value.trim().length < 2) return 'Too short';

    if (value.trim().length > 100) return 'Too long';

    return null;
  }

  // Required
  static String? validateRequired(String? value, {String field = 'Field'}) {
    if (value == null || value.trim().isEmpty) return '$field is required';
    return null;
  }

  // Number
  static String? validateNumber(String? value, {String field = 'Field'}) {
    if (value == null || value.trim().isEmpty) return '$field is required';

    final number = double.tryParse(value);
    if (number == null) return '$field must be number';

    return null;
  }

  // Positive number
  static String? validatePositiveNumber(String? value,
      {String field = 'Field'}) {
    final numberError = validateNumber(value, field: field);
    if (numberError != null) return numberError;

    if (double.parse(value!) <= 0) {
      return '$field must be greater than 0';
    }

    return null;
  }

  // URL
  static String? validateUrl(String? value) {
    if (value == null || value.trim().isEmpty) return 'URL required';

    final uri = Uri.tryParse(value);
    if (uri == null || !uri.hasScheme) {
      return 'Invalid URL';
    }

    return null;
  }

  // Password match
  static String? validatePasswordMatch(String? value, String password) {
    if (value == null || value.isEmpty) return 'Confirm password required';

    if (value != password) return 'Passwords not match';

    return null;
  }

  // Min length
  static String? validateMinLength(String? value, int min) {
    if (value == null || value.isEmpty) return _requiredMsg;

    if (value.length < min) return 'Min $min characters';

    return null;
  }

  // Max length
  static String? validateMaxLength(String? value, int max) {
    if (value == null || value.isEmpty) return _requiredMsg;

    if (value.length > max) return 'Max $max characters';

    return null;
  }
}