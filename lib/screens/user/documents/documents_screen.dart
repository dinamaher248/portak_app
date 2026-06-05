import 'package:flutter/material.dart';
import '../../../config/theme.dart';
import '../../../widgets/custom_app_bar.dart';

class DocumentsScreen extends StatefulWidget {
  const DocumentsScreen({super.key});

  @override
  State<DocumentsScreen> createState() => _DocumentsScreenState();
}

class _DocumentsScreenState extends State<DocumentsScreen> {
  final List<Map<String, dynamic>> _documents = [
    {
      'id': '1',
      'name': 'Bill of Lading - PSH-001',
      'type': 'PDF',
      'date': '2023-10-25',
      'size': '1.2 MB',
    },
    {
      'id': '2',
      'name': 'Commercial Invoice',
      'type': 'PDF',
      'date': '2023-10-26',
      'size': '450 KB',
    },
    {
      'id': '3',
      'name': 'Packing List',
      'type': 'XLSX',
      'date': '2023-10-26',
      'size': '120 KB',
    },
  ];

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: const CustomAppBar(
        title: 'My Documents',
      ),
      body: ListView.builder(
        padding: const EdgeInsets.all(16),
        itemCount: _documents.length,
        itemBuilder: (context, index) {
          final doc = _documents[index];
          return _buildDocumentCard(doc);
        },
      ),
      floatingActionButton: FloatingActionButton(
        onPressed: () {
          // Upload logic
        },
        backgroundColor: AppColors.secondary,
        child: const Icon(Icons.upload_file),
      ),
    );
  }

  Widget _buildDocumentCard(Map<String, dynamic> doc) {
    return Card(
      margin: const EdgeInsets.only(bottom: 12),
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
      child: ListTile(
        leading: Container(
          padding: const EdgeInsets.all(8),
          decoration: BoxDecoration(
            color: AppColors.primaryDark.withOpacity(0.1),
            borderRadius: BorderRadius.circular(8),
          ),
          child: Icon(
            doc['type'] == 'PDF' ? Icons.picture_as_pdf : Icons.description,
            color: AppColors.primaryDark,
          ),
        ),
        title: Text(
          doc['name'],
          style: AppTextStyles.labelLarge,
        ),
        subtitle: Text(
          '${doc['date']} • ${doc['size']}',
          style: AppTextStyles.bodySmall,
        ),
        trailing: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            IconButton(
              icon: const Icon(Icons.download, color: AppColors.primaryDark),
              onPressed: () {},
            ),
            IconButton(
              icon: const Icon(Icons.delete_outline, color: AppColors.error),
              onPressed: () {},
            ),
          ],
        ),
      ),
    );
  }
}
