import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../services/shared_api_client.dart';
import '../widgets/common.dart';

class PromosPage extends StatefulWidget {
  const PromosPage({super.key});

  @override
  State<PromosPage> createState() => _PromosPageState();
}

class _PromosPageState extends State<PromosPage> {
  late var _promos = sharedApiClient.get('/customer/promos');

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: const Text('Promos')),
    body: FutureBuilder<Map<String, dynamic>>(
      future: _promos,
      builder: (context, snapshot) {
        if (snapshot.hasError) {
          return Center(
            child: OutlinedButton(
              onPressed: () => setState(
                () => _promos = sharedApiClient.get('/customer/promos'),
              ),
              child: const Text('Could not load promos. Retry'),
            ),
          );
        }
        if (!snapshot.hasData) {
          return const Center(child: CircularProgressIndicator());
        }
        final promos = (snapshot.data!['data'] as List<dynamic>)
            .cast<Map<String, dynamic>>();
        if (promos.isEmpty) {
          return const Center(child: Text('No promos available.'));
        }
        return ListView(
          padding: const EdgeInsets.all(16),
          children: [
            for (final promo in promos)
              Card(
                child: ExpansionTile(
                  title: Text(
                    promo['title'] as String? ?? promo['code'] as String,
                  ),
                  subtitle: Text(
                    promo['type'] == 'percent'
                        ? '${promo['value']}% off'
                        : '${formatRupiah(promo['value'] as num)} off',
                  ),
                  children: [
                    if (promo['description'] is String)
                      Text(promo['description'] as String),
                    if ((promo['min_spend'] as num) > 0)
                      Text(
                        'Minimum spend ${formatRupiah(promo['min_spend'] as num)}',
                      ),
                    if (promo['max_discount'] is num)
                      Text(
                        'Maximum discount ${formatRupiah(promo['max_discount'] as num)}',
                      ),
                    if (promo['valid_until'] is String)
                      Text(
                        'Valid through ${formatApiDate(DateTime.parse(promo['valid_until'] as String))}',
                      ),
                    TextButton.icon(
                      icon: const Icon(Icons.copy),
                      label: Text(promo['code'] as String),
                      onPressed: () async {
                        await Clipboard.setData(
                          ClipboardData(text: promo['code'] as String),
                        );
                        if (context.mounted) {
                          ScaffoldMessenger.of(context).showSnackBar(
                            const SnackBar(content: Text('Promo code copied.')),
                          );
                        }
                      },
                    ),
                  ],
                ),
              ),
          ],
        );
      },
    ),
  );
}
