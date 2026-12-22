import 'dart:async';

import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';

import '../config/api_config.dart';
import '../services/api_exception.dart';
import '../services/auth_controller.dart';
import '../services/chat_service.dart';
import 'public_information_page.dart';
import 'booking_page.dart';

class ChatPage extends StatefulWidget {
  const ChatPage({required this.auth, this.service, super.key});

  final AuthController auth;
  final ChatService? service;

  @override
  State<ChatPage> createState() => _ChatPageState();
}

class _ChatPageState extends State<ChatPage> with WidgetsBindingObserver {
  late final _service =
      widget.service ??
      ChatService(account: widget.auth.customer?.id.toString() ?? 'guest');
  final _input = TextEditingController();
  final _scroll = ScrollController();
  final _name = TextEditingController();
  final _email = TextEditingController();
  final _whatsapp = TextEditingController();
  final _messages = <int, Map<String, dynamic>>{};
  Map<String, dynamic> _config = {};
  Map<String, dynamic> _conversation = {};
  Timer? _timer;
  String? _error;
  bool _loading = true, _busy = false, _polling = false, _contactSaved = false;
  bool _foreground = true;

  String? get _id => _conversation['id']?.toString();
  String get _status => _conversation['status']?.toString() ?? 'ai';
  bool? get _adminOnline => switch (_config['admin_online']) {
    bool online => online,
    _ => null,
  };
  String get _locale => _config['locale']?.toString() == 'id' ? 'id' : 'en';
  String _label(String en, String id) => _locale == 'id' ? id : en;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    _load();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    _foreground = state == AppLifecycleState.resumed;
    _syncPolling();
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    _timer?.cancel();
    for (final controller in [_input, _name, _email, _whatsapp]) {
      controller.dispose();
    }
    _scroll.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final id = await _service.restore();
      final config = await _service.config();
      if (!mounted) return;
      setState(() => _config = config);
      if (config['enabled'] == true && id != null) {
        try {
          await _apply(await _service.poll(id, 0));
        } on ApiException catch (error) {
          if (error.statusCode != 404) rethrow;
          await _service.remember(null);
        }
      }
    } catch (_) {
      if (mounted) {
        setState(
          () => _error = _label('Could not load chat.', 'Chat gagal dimuat.'),
        );
      }
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _apply(Map<String, dynamic> result) async {
    if (!mounted) return;
    setState(() {
      final conversation = result['conversation'];
      if (conversation is Map<String, dynamic>) {
        if (conversation['id'] != null &&
            conversation['id'].toString() != _id) {
          _messages.clear();
          _conversation = {};
          _contactSaved = false;
        }
        _conversation = {..._conversation, ...conversation};
        if (conversation['admin_online'] case final bool online) {
          _config['admin_online'] = online;
        }
      }
      for (final message
          in (result['messages'] as List? ?? [])
              .whereType<Map<String, dynamic>>()) {
        final id = message['id'];
        if (id is int) _messages[id] = message;
      }
    });
    await _service.remember(_id);
    _syncPolling();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (_scroll.hasClients) _scroll.jumpTo(_scroll.position.maxScrollExtent);
    });
  }

  void _syncPolling() {
    final active =
        mounted &&
        _foreground &&
        (_status == 'waiting_human' || _status == 'human');
    if (!active) {
      _timer?.cancel();
      _timer = null;
      return;
    }
    _timer ??= Timer.periodic(const Duration(seconds: 3), (_) => _poll());
  }

  Future<void> _poll() async {
    final id = _id;
    if (!mounted ||
        !_foreground ||
        ModalRoute.of(context)?.isCurrent != true ||
        id == null ||
        _busy ||
        _polling) {
      return;
    }
    _polling = true;
    try {
      await _apply(
        await _service.poll(
          id,
          _messages.keys.fold(0, (int a, b) => a > b ? a : b),
        ),
      );
    } on ApiException catch (error) {
      if (mounted && error.statusCode == 404) await _clear();
    } catch (_) {
      // Retry on the next polling interval.
    } finally {
      _polling = false;
    }
  }

  Future<void> _send([String? text]) async {
    final content = (text ?? _input.text).trim();
    if (_busy ||
        _polling ||
        content.isEmpty ||
        content.characters.length > 1000) {
      return;
    }
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      if (_status == 'closed') await _clear();
      await _apply(await _service.send(_id, content, _locale));
      if (mounted) _input.clear();
    } catch (_) {
      if (mounted) {
        _input.text = content;
        setState(
          () => _error = _label(
            'Message failed. Try again.',
            'Pesan gagal. Coba lagi.',
          ),
        );
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _clear() async {
    await _service.remember(null);
    if (!mounted) return;
    setState(() {
      _conversation = {};
      _messages.clear();
      _contactSaved = false;
    });
    _syncPolling();
  }

  Future<void> _action(
    String path, {
    Map<String, dynamic> body = const {},
    bool close = false,
  }) async {
    if (_busy || _polling) return;
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final result = await _service.post(path, body);
      if (close) {
        await _clear();
      } else {
        await _apply(result);
      }
    } catch (_) {
      if (mounted) {
        setState(
          () =>
              _error = _label('Action failed. Try again.', 'Gagal. Coba lagi.'),
        );
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _newChat() async {
    final id = _id;
    if (id == null || _status == 'closed') {
      await _clear();
    } else {
      await _action('/conversations/$id/close', close: true);
    }
  }

  Future<void> _handover() async {
    if (_id == null) {
      await _send(
        _label(
          'I want to speak to a person.',
          'Saya ingin berbicara dengan manusia.',
        ),
      );
    }
    final id = _id;
    if (id != null && _status == 'ai') {
      await _action('/conversations/$id/handover');
    }
  }

  Uri? _safeLink(Object? value) {
    final uri = Uri.tryParse(value?.toString() ?? '');
    final site = Uri.parse(ApiConfig.webBaseUrl);
    if (uri == null ||
        uri.userInfo.isNotEmpty ||
        !['http', 'https'].contains(uri.scheme)) {
      return null;
    }
    if (uri.origin == site.origin ||
        (uri.scheme == 'https' &&
            (!uri.hasPort || uri.port == 443) &&
            const ['siwride.com', 'www.siwride.com'].contains(uri.host))) {
      return uri;
    }
    final phone = (_config['company_phone']?.toString() ?? '').replaceAll(
      RegExp(r'\D'),
      '',
    );
    if (uri.scheme == 'https' &&
        uri.host == 'wa.me' &&
        !uri.hasPort &&
        phone.isNotEmpty &&
        uri.path == '/$phone') {
      return uri;
    }
    return null;
  }

  Future<void> _open(Map<String, dynamic> message, Uri uri) async {
    try {
      await _service.post('/messages/${message['id']}/link-click');
    } catch (_) {}
    if (!mounted) return;
    if (uri.path == '/booking/airport-transfer' &&
        BookingPage.canPrefill(uri)) {
      await Navigator.of(context).push<void>(
        MaterialPageRoute(
          builder: (_) => BookingPage(
            initialService: 'Airport transfer',
            auth: widget.auth,
            prefill: uri,
          ),
        ),
      );
      return;
    }
    try {
      await launchUrl(uri, mode: LaunchMode.externalApplication);
    } catch (_) {
      if (mounted) setState(() => _error = 'Could not open link.');
    }
  }

  Widget _message(Map<String, dynamic> message) {
    final visitor = message['role'] == 'visitor';
    final ai = message['role'] == 'ai';
    final sender = visitor
        ? _label('You', 'Anda')
        : (message['sender_name']?.toString() ??
              (ai ? 'Siwride AI' : 'Siwride'));
    return Align(
      alignment: visitor ? Alignment.centerRight : Alignment.centerLeft,
      child: Container(
        constraints: BoxConstraints(
          maxWidth: MediaQuery.sizeOf(context).width * .85,
        ),
        margin: const EdgeInsets.only(bottom: 12),
        padding: const EdgeInsets.all(12),
        decoration: BoxDecoration(
          color: visitor
              ? Theme.of(context).colorScheme.primaryContainer
              : Theme.of(context).colorScheme.surfaceContainerHighest,
          borderRadius: BorderRadius.circular(14),
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              sender,
              style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 12),
            ),
            const SizedBox(height: 4),
            SelectableText(message['body']?.toString() ?? ''),
            for (final link
                in (message['links'] as List? ?? [])
                    .whereType<Map<String, dynamic>>())
              if (_safeLink(link['url']) case final Uri uri)
                TextButton(
                  onPressed: () => _open(message, uri),
                  child: Text(link['label']?.toString() ?? 'Open link'),
                )
              else
                Text(link['url']?.toString() ?? ''),
            if (message['can_rate'] == true)
              Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  for (final rating in [1, -1])
                    IconButton(
                      tooltip: rating == 1 ? 'Helpful' : 'Not helpful',
                      icon: Icon(
                        rating == 1
                            ? Icons.thumb_up_outlined
                            : Icons.thumb_down_outlined,
                      ),
                      isSelected: message['rating'] == rating,
                      selectedIcon: Icon(
                        rating == 1 ? Icons.thumb_up : Icons.thumb_down,
                      ),
                      onPressed: _busy
                          ? null
                          : () async {
                              try {
                                await _service.post(
                                  '/messages/${message['id']}/rating',
                                  {'rating': rating},
                                );
                                if (mounted) {
                                  setState(() => message['rating'] = rating);
                                }
                              } catch (_) {
                                if (mounted) {
                                  setState(
                                    () => _error = _label(
                                      'Rating failed. Try again.',
                                      'Gagal memberi nilai.',
                                    ),
                                  );
                                }
                              }
                            },
                    ),
                ],
              ),
          ],
        ),
      ),
    );
  }

  Widget _contact() => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    children: [
      Text(
        _label(
          'Leave your contact for our team.',
          'Tinggalkan kontak untuk tim kami.',
        ),
      ),
      TextField(
        controller: _name,
        decoration: InputDecoration(labelText: _label('Name', 'Nama')),
      ),
      TextField(
        controller: _email,
        keyboardType: TextInputType.emailAddress,
        decoration: const InputDecoration(labelText: 'Email'),
      ),
      TextField(
        controller: _whatsapp,
        keyboardType: TextInputType.phone,
        decoration: const InputDecoration(labelText: 'WhatsApp'),
      ),
      FilledButton(
        onPressed: _busy
            ? null
            : () async {
                if (_name.text.trim().isEmpty ||
                    (_email.text.trim().isEmpty &&
                        _whatsapp.text.trim().isEmpty)) {
                  setState(
                    () => _error = _label(
                      'Enter your name and email or WhatsApp.',
                      'Isi nama dan email atau WhatsApp.',
                    ),
                  );
                  return;
                }
                await _action(
                  '/conversations/$_id/contact',
                  body: {
                    'name': _name.text.trim(),
                    if (_email.text.trim().isNotEmpty)
                      'email': _email.text.trim(),
                    if (_whatsapp.text.trim().isNotEmpty)
                      'whatsapp': _whatsapp.text.trim(),
                  },
                );
                if (mounted && _error == null) {
                  setState(() => _contactSaved = true);
                }
              },
        child: Text(_label('Send contact', 'Kirim kontak')),
      ),
    ],
  );

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(
      title: Text(_label('Chat with us', 'Chat dengan kami')),
      actions: [
        if (_config['enabled'] == true)
          PopupMenuButton<String>(
            enabled: !_busy,
            onSelected: (_) => _newChat(),
            itemBuilder: (_) => [
              PopupMenuItem(
                value: 'new',
                child: Text(_label('Start a new chat', 'Mulai chat baru')),
              ),
            ],
          ),
      ],
    ),
    body: SafeArea(
      child: _loading
          ? const Center(child: CircularProgressIndicator())
          : _config['enabled'] != true
          ? Center(
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Text(
                    _error ??
                        _label(
                          'Chat is currently unavailable.',
                          'Chat tidak tersedia.',
                        ),
                  ),
                  if (_error != null)
                    TextButton(onPressed: _load, child: const Text('Retry')),
                  TextButton(
                    onPressed: _contactPage,
                    child: const Text('Contact'),
                  ),
                ],
              ),
            )
          : Column(
              children: [
                if (_adminOnline != null ||
                    _status == 'waiting_human' ||
                    _status == 'human')
                  ListTile(
                    leading: Icon(
                      Icons.support_agent,
                      color: _adminOnline == true
                          ? Colors.green.shade700
                          : Theme.of(context).colorScheme.onSurfaceVariant,
                    ),
                    title: Text(switch (_status) {
                      'waiting_human' => _label(
                        'Waiting for Siwride team',
                        'Menunggu tim Siwride',
                      ),
                      'human' => _label(
                        'Connected with ${_conversation['assigned_admin_name'] ?? 'Siwride'}',
                        'Terhubung dengan ${_conversation['assigned_admin_name'] ?? 'Siwride'}',
                      ),
                      _ => _label('Siwride support', 'Dukungan Siwride'),
                    }),
                    subtitle: _adminOnline == null
                        ? null
                        : Text(
                            _adminOnline == true
                                ? _label('Team online', 'Tim online')
                                : _label('Team offline', 'Tim offline'),
                          ),
                  ),
                Expanded(
                  child: ListView(
                    controller: _scroll,
                    padding: const EdgeInsets.all(16),
                    children: [
                      if (_messages.isEmpty) ...[
                        Text(
                          _config['welcome']?.toString() ?? 'How can we help?',
                        ),
                        const SizedBox(height: 8),
                        Text(
                          _label(
                            'Chat is answered by AI and stored. Do not share payment card details.',
                            'Chat dijawab AI dan disimpan. Jangan bagikan data kartu pembayaran.',
                          ),
                        ),
                        const SizedBox(height: 8),
                        Wrap(
                          spacing: 8,
                          children: [
                            for (final question
                                in (_config['quick_questions'] as List? ?? [])
                                    .whereType<String>())
                              ActionChip(
                                label: Text(question),
                                onPressed: _busy ? null : () => _send(question),
                              ),
                          ],
                        ),
                      ],
                      for (final id in (_messages.keys.toList()..sort()))
                        _message(_messages[id]!),
                      if ((_conversation['contact_requested'] == true ||
                              _conversation['show_contact_form'] == true ||
                              _conversation['needs_contact'] == true) &&
                          !_contactSaved &&
                          _conversation['contact_submitted'] != true)
                        _contact(),
                      if (_busy) const LinearProgressIndicator(),
                    ],
                  ),
                ),
                if (_error != null)
                  ListTile(
                    title: Text(_error!),
                    trailing: TextButton(
                      onPressed: _contactPage,
                      child: const Text('Contact'),
                    ),
                  ),
                if (_status == 'ai')
                  TextButton(
                    onPressed: _busy ? null : _handover,
                    child: Text(_label('Talk to our team', 'Hubungi tim kami')),
                  ),
                Padding(
                  padding: const EdgeInsets.all(12),
                  child: Row(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Expanded(
                        child: TextField(
                          controller: _input,
                          maxLength: 1000,
                          minLines: 1,
                          maxLines: 4,
                          enabled: !_busy,
                          decoration: InputDecoration(
                            hintText: _label('Type a message', 'Tulis pesan'),
                            border: const OutlineInputBorder(),
                          ),
                        ),
                      ),
                      IconButton(
                        tooltip: _label('Send', 'Kirim'),
                        onPressed: _busy ? null : () => _send(),
                        icon: const Icon(Icons.send),
                      ),
                    ],
                  ),
                ),
              ],
            ),
    ),
  );

  void _contactPage() => Navigator.push<void>(
    context,
    MaterialPageRoute(builder: (_) => const PublicInformationPage()),
  );
}
