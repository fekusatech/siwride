import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';

import '../services/shared_api_client.dart';
import '../widgets/common.dart';

class PublicInformationPage extends StatefulWidget {
  const PublicInformationPage({this.document, super.key});

  final String? document;

  @override
  State<PublicInformationPage> createState() => _PublicInformationPageState();
}

class _PublicInformationPageState extends State<PublicInformationPage> {
  late Future<Map<String, dynamic>> _content = sharedApiClient.get(
    '/customer/content',
  );

  List<Map<String, dynamic>> _list(Object? value) =>
      (value as List<dynamic>? ?? const []).cast<Map<String, dynamic>>();

  Widget _entry(Object? title, Object? text) => ListTile(
    title: Text(title as String? ?? ''),
    subtitle: Text(text as String? ?? ''),
  );

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: Text(widget.document ?? 'About & support')),
    body: FutureBuilder<Map<String, dynamic>>(
      future: _content,
      builder: (context, snapshot) {
        if (snapshot.hasError) {
          return Center(
            child: OutlinedButton(
              onPressed: () => setState(
                () => _content = sharedApiClient.get('/customer/content'),
              ),
              child: const Text('Could not load information. Retry'),
            ),
          );
        }
        if (!snapshot.hasData) {
          return const Center(child: CircularProgressIndicator());
        }
        final info = snapshot.data!['data'] as Map<String, dynamic>;
        final currency = info['currency'] as Map<String, dynamic>;
        final rates = currency['rates'] as Map<String, dynamic>;
        final document = widget.document;
        if (document != null) {
          return SingleChildScrollView(
            padding: const EdgeInsets.all(20),
            child: Text(
              (info[document == 'Privacy' ? 'privacy_content' : 'terms_content']
                      as String?) ??
                  '',
            ),
          );
        }

        return ListView(
          padding: const EdgeInsets.all(16),
          children: [
            Text(
              info['business_name'] as String? ?? 'Siwride',
              style: Theme.of(context).textTheme.headlineSmall,
            ),
            if (info['company_description'] is String)
              Text(info['company_description'] as String),
            ExpansionTile(
              title: const Text('Contact'),
              children: [
                if (info['company_address'] is String)
                  ListTile(title: Text(info['company_address'] as String)),
                if (info['company_phone'] is String)
                  ListTile(
                    title: Text(info['company_phone'] as String),
                    onTap: () => launchUrl(
                      Uri(scheme: 'tel', path: info['company_phone'] as String),
                    ),
                  ),
                if (info['company_email'] is String)
                  ListTile(
                    title: Text(info['company_email'] as String),
                    onTap: () => launchUrl(
                      Uri(
                        scheme: 'mailto',
                        path: info['company_email'] as String,
                      ),
                    ),
                  ),
              ],
            ),
            ExpansionTile(
              title: const Text('FAQ'),
              children: [
                for (final item in _list(info['faq_items']))
                  _entry(item['question'], item['answer']),
              ],
            ),
            ExpansionTile(
              title: const Text('Coverage'),
              children: [
                for (final item in _list(info['popular_destinations']))
                  _entry(item['name'], item['location']),
              ],
            ),
            ExpansionTile(
              title: const Text('Testimonials'),
              children: [
                for (final item in _list(info['customer_testimonials']))
                  _entry(item['name'], item['comment']),
              ],
            ),
            ExpansionTile(
              title: const Text('Partners'),
              children: [
                for (final item in _list(info['partners']))
                  _entry(item['name'], item['description']),
              ],
            ),
            ValueListenableBuilder(
              valueListenable: displayCurrency,
              builder: (_, selected, _) => DropdownButtonFormField<String>(
                key: ValueKey(selected),
                initialValue: rates.containsKey(selected) ? selected : 'IDR',
                decoration: const InputDecoration(
                  labelText: 'Display currency',
                ),
                items: [
                  for (final rate in rates.keys)
                    DropdownMenuItem(value: rate, child: Text(rate)),
                ],
                onChanged: (value) {
                  if (value != null) {
                    setDisplayCurrency(
                      value,
                      num.tryParse('${rates[value]}') ?? 1,
                    );
                  }
                },
              ),
            ),
            for (final label in ['Terms', 'Privacy'])
              ListTile(
                title: Text(label),
                trailing: const Icon(Icons.chevron_right),
                onTap: () => Navigator.push<void>(
                  context,
                  MaterialPageRoute(
                    builder: (_) => PublicInformationPage(document: label),
                  ),
                ),
              ),
          ],
        );
      },
    ),
  );
}
