import 'package:flutter/material.dart';
import 'package:portak_app/config/theme.dart';

class ShipmentInvoiceScreen extends StatelessWidget {
  const ShipmentInvoiceScreen({super.key});

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: AppColors.background,
      appBar: AppBar(
        backgroundColor: AppColors.primaryDark,
        title: const Text("Shipment Invoice"),
      ),
      body: SingleChildScrollView(
        padding: const EdgeInsets.all(16),
        child: Column(
          children: [
            _header(),

            const SizedBox(height: 16),

            _invoiceInfo(),

            const SizedBox(height: 16),

            _details(),

            const SizedBox(height: 16),

            _total(),

            const SizedBox(height: 20),

            _button(),
          ],
        ),
      ),
    );
  }

  Widget _header() {
    return Container(
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(16),
      ),
      child: const Column(
        children: [
          Text(
            "INVOICE",
            style: TextStyle(
              fontSize: 20,
              fontWeight: FontWeight.bold,
            ),
          ),
          SizedBox(height: 8),
          Text("Portak Logistics"),
        ],
      ),
    );
  }

  Widget _invoiceInfo() {
    return Container(
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(16),
      ),
      child: const Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text("Invoice No: INV-001"),
          SizedBox(height: 6),
          Text("Date: 2026-01-01"),
          SizedBox(height: 6),
          Text("Shipment ID: PSH-001"),
        ],
      ),
    );
  }

  Widget _details() {
    return Container(
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(16),
      ),
      child: const Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text("From: Port Sudan"),
          SizedBox(height: 6),
          Text("To: Khartoum"),
          SizedBox(height: 6),
          Text("Weight: 12 KG"),
          SizedBox(height: 6),
          Text("Type: Electronics"),
        ],
      ),
    );
  }

  Widget _total() {
    return Container(
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(16),
      ),
      child: const Row(
        mainAxisAlignment: MainAxisAlignment.spaceBetween,
        children: [
          Text(
            "Total",
            style: TextStyle(fontWeight: FontWeight.bold),
          ),
          Text(
            "5000 SDG",
            style: TextStyle(
              fontWeight: FontWeight.bold,
              color: AppColors.primaryDark,
            ),
          ),
        ],
      ),
    );
  }

  Widget _button() {
    return SizedBox(
      width: double.infinity,
      height: 50,
      child: ElevatedButton(
        onPressed: () {},
        child: const Text("Download Invoice"),
      ),
    );
  }
}