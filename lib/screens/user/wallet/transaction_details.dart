import 'package:flutter/material.dart';
import 'package:portak_app/config/theme.dart';

class TransactionDetailsScreen extends StatelessWidget {
  const TransactionDetailsScreen({super.key});

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: AppColors.background,
      appBar: AppBar(
        backgroundColor: AppColors.primaryDark,
        title: const Text("Transaction Details"),
      ),
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          _card(
            title: "Transaction ID",
            value: "TXN-001",
          ),
          _card(
            title: "Type",
            value: "Deposit",
          ),
          _card(
            title: "Amount",
            value: "5000 SDG",
            highlight: true,
          ),
          _card(
            title: "Status",
            value: "Completed",
          ),
          _card(
            title: "Date",
            value: "2026-01-01",
          ),
          _card(
            title: "Method",
            value: "Bank Transfer",
          ),
        ],
      ),
    );
  }

  Widget _card({
    required String title,
    required String value,
    bool highlight = false,
  }) {
    return Container(
      margin: const EdgeInsets.only(bottom: 12),
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(16),
      ),
      child: Row(
        mainAxisAlignment: MainAxisAlignment.spaceBetween,
        children: [
          Text(
            title,
            style: const TextStyle(
              fontWeight: FontWeight.w600,
              color: AppColors.mediumGray,
            ),
          ),
          Text(
            value,
            style: TextStyle(
              fontWeight: FontWeight.bold,
              color: highlight
                  ? AppColors.primaryDark
                  : AppColors.darkGray,
            ),
          ),
        ],
      ),
    );
  }
}