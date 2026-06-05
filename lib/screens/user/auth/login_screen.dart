import 'package:flutter/material.dart';
import '../../../config/theme.dart';

class LoginScreen extends StatefulWidget {
  const LoginScreen({super.key});

  @override
  State<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends State<LoginScreen> {
  final TextEditingController phoneController = TextEditingController();

  bool rememberMe = false;
  bool loading = false;

  void _login() async {
    if (loading) return;

    final phone = phoneController.text.trim();

    if (phone.isEmpty || phone.length < 9) {
      _showError("Enter valid phone number");
      return;
    }

    setState(() => loading = true);

    await Future.delayed(const Duration(seconds: 1));

    if (!mounted) return;

    setState(() => loading = false);

    Navigator.pushNamed(context, '/otp');
  }

  void _showError(String msg) {
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(
        content: Text(msg),
        backgroundColor: Colors.red,
      ),
    );
  }

  @override
  void dispose() {
    phoneController.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: AppColors.background,
      body: SafeArea(
        child: Padding(
          padding: const EdgeInsets.all(20),
          child: Column(
            children: [
              const SizedBox(height: 60),
              _logo(),
              const SizedBox(height: 50),
              _phoneField(),
              const SizedBox(height: 20),
              _loginButton(),
              const SizedBox(height: 10),
              _rememberRow(),
              const Spacer(),
              _footer(),
            ],
          ),
        ),
      ),
    );
  }

  Widget _logo() {
    return Column(
      children: [
        Container(
          width: 80,
          height: 80,
          decoration: BoxDecoration(
            color: AppColors.primaryDark,
            borderRadius: BorderRadius.circular(18),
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
        const SizedBox(height: 12),
        const Text('Portak', style: TextStyle(fontSize: 22, fontWeight: FontWeight.bold)),
        const SizedBox(height: 4),
        const Text('Logistics System', style: TextStyle(color: AppColors.mediumGray)),
      ],
    );
  }

  Widget _phoneField() {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 12),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: AppColors.lightGray),
      ),
      child: Row(
        children: [
          const Text('+249'),
          const SizedBox(width: 10),
          Expanded(
            child: TextField(
              controller: phoneController,
              keyboardType: TextInputType.phone,
              decoration: const InputDecoration(
                hintText: 'Phone number',
                border: InputBorder.none,
              ),
            ),
          ),
        ],
      ),
    );
  }

  Widget _loginButton() {
    return SizedBox(
      width: double.infinity,
      height: 50,
      child: ElevatedButton(
        onPressed: loading ? null : _login,
        child: loading
            ? const CircularProgressIndicator(color: Colors.white)
            : const Text('Send Code'),
      ),
    );
  }

  Widget _rememberRow() {
    return Row(
      mainAxisAlignment: MainAxisAlignment.spaceBetween,
      children: [
        Row(
          children: [
            Checkbox(
              value: rememberMe,
              onChanged: (v) => setState(() => rememberMe = v ?? false),
            ),
            const Text('Remember me'),
          ],
        ),
        const Text(
          'Help',
          style: TextStyle(color: AppColors.primaryDark),
        ),
      ],
    );
  }

    Widget _footer() {
return Column(
children: [
GestureDetector(
onTap: () {
Navigator.pushNamed(context, '/register');
},
child: const Text(
"Don't have account? Sign up",
style: TextStyle(
color: AppColors.primaryDark,
fontWeight: FontWeight.w600,
),
),
),
const SizedBox(height: 10),
],
);
}}