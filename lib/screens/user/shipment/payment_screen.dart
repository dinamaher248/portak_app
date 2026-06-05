import 'package:flutter/material.dart';
import '../../../config/theme.dart';
import '../../../widgets/custom_app_bar.dart';
import 'package:portak_app/screens/user/shipment/success_screen.dart';
class PaymentScreen extends StatefulWidget {
  const PaymentScreen({super.key});

  @override
  State<PaymentScreen> createState() => _PaymentScreenState();
}

class _PaymentScreenState extends State<PaymentScreen> {
  String method = "wallet";

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: AppColors.background,
      appBar: const CustomAppBar(title: "Payment"),
      body: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          children: [
            _method("Wallet", Icons.account_balance_wallet),
            _method("Cash", Icons.money),
            _method("Card", Icons.credit_card),

            const Spacer(),

            SizedBox(
              width: double.infinity,
              height: 50,
              child: ElevatedButton(
                onPressed: () {
                  Navigator.push(
                    context,
                    MaterialPageRoute(
                      builder: (context) => const SuccessScreen(
                        message: "Payment Successful",
                      ),
                    ),
                  );
                },
                child: const Text("Pay Now"),
              ),
            )
          ],
        ),
      ),
    );
  }

  Widget _method(String title, IconData icon) {
    final selected = method == title.toLowerCase();

    return GestureDetector(
      onTap: () => setState(() => method = title.toLowerCase()),
      child: Container(
        margin: const EdgeInsets.only(bottom: 12),
        padding: const EdgeInsets.all(14),
        decoration: BoxDecoration(
          color: selected ? AppColors.primaryDark : Colors.white,
          borderRadius: BorderRadius.circular(12),
        ),
        child: Row(
          children: [
            Icon(icon,
                color: selected ? Colors.white : AppColors.primaryDark),
            const SizedBox(width: 10),
            Text(
              title,
              style: TextStyle(
                color: selected ? Colors.white : Colors.black,
              ),
            ),
          ],
        ),
      ),
    );
  }
}