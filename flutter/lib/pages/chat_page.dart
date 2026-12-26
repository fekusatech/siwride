import 'dart:async';

import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';

import '../config/api_config.dart';
import '../services/api_exception.dart';
import '../services/auth_controller.dart';
import '../services/chat_service.dart';
import 'public_information_page.dart';
import 'booking_page.dart';

const _red = Color(0xffa91722);
const _line = Color(0xffeadede);
const _paper = Color(0xfffcfaf9);
const _muted = Color(0xff695b5d);

class SiwiAvatar extends StatelessWidget {
  const SiwiAvatar({this.size = 44, super.key});
  final double size;

  @override
  Widget build(BuildContext context) => Container(
    width: size,
    height: size,
    decoration: BoxDecoration(
      shape: BoxShape.circle,
      border: Border.all(color: Colors.white24),
      image: const DecorationImage(
        image: AssetImage('assets/images/siwi-chat-avatar.webp'),
        fit: BoxFit.cover,
      ),
    ),
  );
}

class ChatPage extends StatefulWidget {
  static Future<void> open(BuildContext context, AuthController auth) {
    final chat = ChatPage(auth: auth);
    if (MediaQuery.sizeOf(context).width < 640) {
      return Navigator.push<void>(
        context,
        MaterialPageRoute(builder: (_) => chat),
      );
    }
    return showDialog<void>(
      context: context,
      barrierColor: Colors.black.withValues(alpha: .2),
      builder: (_) => Dialog(
        alignment: Alignment.bottomRight,
        insetPadding: const EdgeInsets.all(24),
        clipBehavior: Clip.antiAlias,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(24),
          side: const BorderSide(color: _line),
        ),
        child: SizedBox(width: 414, height: 680, child: chat),
      ),
    );
  }

  const ChatPage({required this.auth, this.service, super.key});

  final AuthController auth;
  final ChatService? service;

  @override
  State<ChatPage> createState() => _ChatPageState();
}

class _ChatPageState extends State<ChatPage> with WidgetsBindingObserver {
  late final _account = widget.auth.customer?.id;
  late final _service =
      widget.service ?? ChatService(account: _account?.toString() ?? 'guest');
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
  bool _expired = false;

  bool get _readOnly =>
      _conversation['read_only'] == true || _status == 'closed';
  bool _historyOpen = false;
  bool _typing = false;
  String? get _id => _conversation['id']?.toString();
  String get _status => _conversation['status']?.toString() ?? 'ai';
  bool? get _adminOnline => switch (_config['admin_online']) {
    bool online => online,
    _ => null,
  };
  final _locale =
      WidgetsBinding.instance.platformDispatcher.locale.languageCode == 'id'
      ? 'id'
      : 'en';
  Iterable<String> get _questions {
    final questions = _config['quick_questions'];
    final localized = questions is Map ? questions[_locale] : questions;
    return localized is List ? localized.whereType<String>() : const [];
  }

  void _accountChanged() {
    if (widget.auth.customer?.id != _account) {
      Navigator.of(context).removeRoute(ModalRoute.of(context)!);
    }
  }

  String _label(String en, String id) => _locale == 'id' ? id : en;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    widget.auth.addListener(_accountChanged);
    _load();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    _foreground = state == AppLifecycleState.resumed;
    _syncPolling();
    if (_foreground) _poll();
  }

  @override
  void dispose() {
    widget.auth.removeListener(_accountChanged);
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
      _expired = false;
      _error = null;
    });
    try {
      final id = await _service.restore();
      final config = await _service.config(_locale);
      if (!mounted) return;
      setState(() => _config = config);
      if (_service.pendingBody case final String pending) {
        _input.text = pending;
        _error = _label(
          'Delivery unconfirmed. Tap send to retry.',
          'Pengiriman belum terkonfirmasi. Tekan kirim untuk mencoba lagi.',
        );
      }
      if (config['enabled'] == true && id != null) {
        try {
          await _apply(await _service.poll(id, 0));
        } on ApiException catch (error) {
          if (error.statusCode != 404) rethrow;
          await _service.remember(null);
        }
      }
    } catch (error) {
      if (mounted) {
        _config = {};
        _showError(error);
      }
    } finally {
      if (mounted) {
        setState(() => _loading = false);
        _syncPolling();
      }
    }
  }

  Future<void> _apply(Map<String, dynamic> result) async {
    if (!mounted) return;
    final shouldScroll =
        _busy || !_scroll.hasClients || _scroll.position.extentAfter < 80;
    final previousId = _id;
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
    if (_id != previousId && !_busy) {
      await _service.remember(_readOnly ? null : _id);
    }
    _syncPolling();
    if (!shouldScroll || (result['messages'] as List?)?.isEmpty == true) return;
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (_scroll.hasClients) _scroll.jumpTo(_scroll.position.maxScrollExtent);
    });
  }

  void _syncPolling() {
    _timer?.cancel();
    _timer = null;
    if (_historyOpen || _readOnly) return;
    if (!mounted || !_foreground || _loading || _expired || _config.isEmpty) {
      return;
    }
    final seconds = _id == null || _status == 'closed'
        ? 15
        : _status == 'ai'
        ? 12
        : 3;
    _timer = Timer.periodic(Duration(seconds: seconds), (_) => _poll());
  }

  Future<void> _poll() async {
    final id = _id;
    if (!mounted ||
        !_foreground ||
        _historyOpen ||
        _readOnly ||
        _expired ||
        _loading ||
        ModalRoute.of(context)?.isCurrent != true ||
        _busy ||
        _polling) {
      return;
    }
    final timer = _timer;
    _polling = true;
    try {
      if (id == null || _status == 'closed' || _config['enabled'] != true) {
        final config = await _service.config(_locale);
        if (mounted && !_busy && id == _id) setState(() => _config = config);
      } else {
        final result = await _service.poll(
          id,
          _messages.keys.fold(0, (int a, b) => a > b ? a : b),
        );
        if (mounted && !_busy && id == _id && _timer == timer) {
          await _apply(result);
        }
      }
    } on ApiException catch (error) {
      if (mounted && !_busy && _timer == timer) {
        if (error.statusCode == 404) await _clear();
        if (error.statusCode == 401) _showError(error);
      }
    } catch (_) {
      // Retry on the next polling interval.
    } finally {
      _polling = false;
    }
  }

  Future<void> _send([String? text]) async {
    final content = (text ?? _input.text).trim();
    if (_busy || content.isEmpty || content.characters.length > 1000) {
      return;
    }
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      if (_status == 'closed') await _clear();
      if (!mounted) return;
      if (_status == 'ai' && _config['ai_enabled'] == true) {
        setState(() => _typing = true);
        WidgetsBinding.instance.addPostFrameCallback((_) {
          if (_scroll.hasClients) {
            _scroll.jumpTo(_scroll.position.maxScrollExtent);
          }
        });
      }
      await _apply(await _service.send(_id, content, _locale));
      if (mounted) _input.clear();
    } catch (error) {
      if (!mounted) return;
      if (error is ApiException && error.statusCode == 404) await _clear();
      if (mounted) {
        _input.text = content;
        _showError(error);
      }
    } finally {
      if (mounted) {
        setState(() {
          _typing = false;
          _busy = false;
        });
      }
    }
  }

  void _showError(Object error) {
    final code = error is ApiException ? error.statusCode : null;
    setState(() {
      if (code == 503 || code == 401) _config['enabled'] = false;
      _error = switch (code) {
        401 => _label(
          'Session expired. Sign in again.',
          'Sesi berakhir. Silakan masuk kembali.',
        ),
        404 => _label(
          'Chat expired. Send again.',
          'Chat berakhir. Kirim kembali.',
        ),
        409 => _label(
          'Message in progress. Retry shortly.',
          'Pesan sedang diproses. Coba lagi sebentar.',
        ),
        422 => _label('Check your input.', 'Periksa kembali isian Anda.'),
        429 => _label(
          'Too many requests. Please wait.',
          'Terlalu banyak permintaan. Tunggu sebentar.',
        ),
        503 => _label('Chat unavailable.', 'Chat tidak tersedia.'),
        _ => _label(
          'Connection interrupted. Please retry.',
          'Koneksi terputus. Silakan coba lagi.',
        ),
      };
    });
    if (code == 401) {
      _expired = true;
      _timer?.cancel();
    }
  }

  Future<void> _clear() async {
    await _service.discardPending();
    await _service.remember(null);
    if (!mounted) return;
    setState(() {
      _conversation = {};
      _error = null;
      _messages.clear();
      _input.clear();
      _name.clear();
      _email.clear();
      _whatsapp.clear();
      _contactSaved = false;
    });
    _syncPolling();
  }

  Future<void> _action(
    String path, {
    Map<String, dynamic> body = const {},
  }) async {
    if (_busy) return;
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final result = await _service.post(path, body);
      await _apply(result);
    } catch (error) {
      if (mounted) _showError(error);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _history() async {
    _historyOpen = true;
    _syncPolling();
    final selected = await showModalBottomSheet<String>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      backgroundColor: _paper,
      showDragHandle: true,
      builder: (_) =>
          _ChatHistory(service: _service, current: _id, label: _label),
    );
    if (!mounted) return;
    _historyOpen = false;
    if (selected == null || selected == _id) {
      _syncPolling();
      return;
    }
    setState(() => _loading = true);
    try {
      final result = await _service.poll(selected, 0);
      if (!mounted) return;
      await _clear();
      await _apply(result);
    } catch (error) {
      if (mounted) _showError(error);
    } finally {
      if (mounted) {
        setState(() => _loading = false);
        _syncPolling();
      }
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
    if (!mounted || _error != null) return;
    final id = _id;
    if (id != null && _status == 'ai') {
      await _action('/conversations/$id/handover');
    }
  }

  Uri? get _companyWhatsApp {
    final phone = (_config['company_phone']?.toString() ?? '').replaceAll(
      RegExp(r'\D'),
      '',
    );
    return phone.isEmpty ? null : Uri.https('wa.me', '/$phone');
  }

  Uri? _safeLink(Object? value) {
    final uri = Uri.tryParse(value?.toString() ?? '');
    final site = Uri.parse(ApiConfig.webBaseUrl);
    if (uri == null ||
        uri.host.isEmpty ||
        uri.userInfo.isNotEmpty ||
        !['http', 'https'].contains(uri.scheme)) {
      return null;
    }
    if ((uri.origin == site.origin ||
            (uri.scheme == 'https' &&
                (!uri.hasPort || uri.port == 443) &&
                const ['siwride.com', 'www.siwride.com'].contains(uri.host))) &&
        uri.path == '/booking/airport-transfer') {
      return uri;
    }
    if (uri == _companyWhatsApp) return uri;
    return null;
  }

  Future<void> _open(Map<String, dynamic> message, Uri uri) async {
    try {
      await _service.post('/messages/${message['id']}/link-click');
    } catch (_) {}
    if (!mounted) return;
    if (uri.path == '/booking/airport-transfer') {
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
    await _launch(uri);
  }

  Future<void> _launch(Uri uri) async {
    try {
      if (!await launchUrl(uri, mode: LaunchMode.externalApplication)) {
        throw StateError('Could not open link.');
      }
    } catch (_) {
      if (mounted) setState(() => _error = 'Could not open link.');
    }
  }

  Widget _message(Map<String, dynamic> message) {
    final visitor = message['role'] == 'visitor';
    final ai = message['role'] == 'ai';
    final sender = visitor
        ? _label('You', 'Anda')
        : (message['sender_name']?.toString() ?? (ai ? 'Siwi' : 'Siwride'));
    return Padding(
      padding: const EdgeInsets.only(bottom: 16),
      child: Column(
        crossAxisAlignment: visitor
            ? CrossAxisAlignment.end
            : CrossAxisAlignment.start,
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(4, 0, 4, 4),
            child: Text(
              sender,
              style: const TextStyle(
                color: _muted,
                fontWeight: FontWeight.w500,
                fontSize: 12,
              ),
            ),
          ),
          Container(
            margin: EdgeInsets.only(
              left: visitor ? 26 : 0,
              right: visitor ? 0 : 26,
            ),
            padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
            decoration: BoxDecoration(
              color: visitor ? _red : Colors.white,
              border: Border.all(color: _line),
              borderRadius: BorderRadius.circular(16).copyWith(
                topLeft: Radius.circular(visitor ? 16 : 4),
                topRight: Radius.circular(visitor ? 4 : 16),
              ),
            ),
            child: SelectableText(
              message['body']?.toString() ?? '',
              style: TextStyle(
                color: visitor ? Colors.white : const Color(0xff241b1d),
                fontSize: 14,
                height: 1.55,
              ),
            ),
          ),
          for (final link
              in (message['links'] as List? ?? [])
                  .whereType<Map<String, dynamic>>())
            if (_safeLink(link['url']) case final Uri uri)
              FilledButton(
                style: FilledButton.styleFrom(backgroundColor: _red),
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
                  IconButton.outlined(
                    style: IconButton.styleFrom(
                      iconSize: 16,
                      foregroundColor: _red,
                      side: const BorderSide(color: _line),
                      shape: RoundedRectangleBorder(
                        borderRadius: BorderRadius.circular(8),
                      ),
                    ),
                    tooltip: rating == 1
                        ? _label('Helpful', 'Membantu')
                        : _label('Not helpful', 'Tidak membantu'),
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
    );
  }

  Widget _contact() => Column(
    spacing: 12,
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

  Widget _header() => Container(
    decoration: const BoxDecoration(
      gradient: LinearGradient(
        begin: Alignment.topLeft,
        end: Alignment.bottomRight,
        colors: [Color(0xff1c1718), Color(0xff2c1a1e), Color(0xff5b1f26)],
      ),
    ),
    child: SafeArea(
      bottom: false,
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          spacing: 12,
          children: [
            Row(
              children: [
                const SiwiAvatar(),
                const SizedBox(width: 12),
                Expanded(
                  child: DefaultTextStyle(
                    style: const TextStyle(
                      fontSize: 12,
                      color: Color(0xfffae1de),
                      height: 1.4,
                    ),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        const Text(
                          'Siwi',
                          style: TextStyle(
                            fontWeight: FontWeight.w600,
                            fontSize: 18,
                            color: Colors.white,
                          ),
                        ),
                        Text(
                          _label('SIWRIDE AI assistant', 'Asisten AI SIWRIDE'),
                        ),
                      ],
                    ),
                  ),
                ),
                IconButton(
                  style: IconButton.styleFrom(
                    backgroundColor: Colors.white10,
                    foregroundColor: Colors.white,
                    side: const BorderSide(color: Colors.white24),
                    minimumSize: const Size.square(44),
                  ),
                  tooltip: _label('Close chat', 'Tutup chat'),
                  onPressed: () => Navigator.maybePop(context),
                  icon: const Icon(Icons.close, size: 21),
                ),
              ],
            ),
            Row(
              spacing: 8,
              children: [
                Expanded(
                  child: OutlinedButton.icon(
                    style: OutlinedButton.styleFrom(
                      foregroundColor: Colors.white,
                      disabledForegroundColor: Colors.white60,
                      backgroundColor: Colors.white.withValues(alpha: .05),
                      side: const BorderSide(color: Colors.white30),
                      minimumSize: const Size(0, 44),
                      padding: const EdgeInsets.symmetric(horizontal: 8),
                      shape: RoundedRectangleBorder(
                        borderRadius: BorderRadius.circular(12),
                      ),
                    ),
                    onPressed: _busy || _loading || _config['enabled'] != true
                        ? null
                        : _history,
                    icon: const Icon(Icons.history_rounded, size: 18),
                    label: Text(_label('History', 'Riwayat')),
                  ),
                ),
                Expanded(
                  child: FilledButton.icon(
                    style: FilledButton.styleFrom(
                      backgroundColor: const Color(0xfffff0ec),
                      foregroundColor: const Color(0xff86131d),
                      disabledBackgroundColor: Colors.white60,
                      disabledForegroundColor: const Color(0xff592a31),
                      minimumSize: const Size(0, 44),
                      padding: const EdgeInsets.symmetric(horizontal: 8),
                      shape: RoundedRectangleBorder(
                        borderRadius: BorderRadius.circular(12),
                      ),
                    ),
                    onPressed: _busy || _loading || _id == null ? null : _clear,
                    icon: const Icon(Icons.add, size: 18),
                    label: Text(_label('New chat', 'Chat baru')),
                  ),
                ),
              ],
            ),
          ],
        ),
      ),
    ),
  );

  Widget _welcome() => Container(
    padding: const EdgeInsets.all(16),
    margin: const EdgeInsets.only(bottom: 16),
    decoration: BoxDecoration(
      borderRadius: BorderRadius.circular(16),
      border: Border.all(color: const Color(0xfff2dcd8)),
      gradient: const LinearGradient(
        begin: Alignment.topLeft,
        end: Alignment.bottomRight,
        colors: [Colors.white, Color(0xfffff0ec)],
      ),
    ),
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      spacing: 4,
      children: [
        Text(
          _label('Where are you headed in Bali?', 'Mau ke mana di Bali?'),
          style: const TextStyle(
            color: Color(0xff411c22),
            fontSize: 16,
            fontWeight: FontWeight.w600,
          ),
        ),
        Text(
          _config['welcome']?.toString() ??
              _label('How can we help?', 'Ada yang bisa kami bantu?'),
          style: const TextStyle(
            color: Color(0xff645458),
            height: 1.6,
            fontSize: 14,
          ),
        ),
      ],
    ),
  );

  Widget _composer() => Container(
    decoration: const BoxDecoration(
      color: Colors.white,
      border: Border(top: BorderSide(color: _line)),
    ),
    padding: const EdgeInsets.fromLTRB(16, 12, 16, 8),
    child: ValueListenableBuilder(
      valueListenable: _input,
      builder: (context, value, child) => Column(
        mainAxisSize: MainAxisSize.min,
        spacing: 8,
        children: [
          Container(
            decoration: BoxDecoration(
              color: _paper,
              border: Border.all(color: const Color(0xffd9cbcc)),
              borderRadius: BorderRadius.circular(16),
            ),
            padding: const EdgeInsets.all(6),
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.end,
              children: [
                Expanded(
                  child: TextField(
                    controller: _input,
                    enabled: !_busy,
                    maxLength: 1000,
                    minLines: 1,
                    maxLines: 4,
                    textInputAction: TextInputAction.send,
                    onSubmitted: (_) => _send(),
                    decoration:
                        InputDecoration.collapsed(
                          hintText: _label(
                            'Message Siwi...',
                            'Tulis pesan untuk Siwi...',
                          ),
                          hintStyle: const TextStyle(
                            color: Color(0xff796c6e),
                            fontSize: 15,
                          ),
                        ).copyWith(
                          counterText: '',
                          isCollapsed: false,
                          contentPadding: const EdgeInsets.symmetric(
                            horizontal: 8,
                            vertical: 12,
                          ),
                          enabledBorder: InputBorder.none,
                          focusedBorder: InputBorder.none,
                          disabledBorder: InputBorder.none,
                          filled: false,
                        ),
                  ),
                ),
                IconButton.filled(
                  style: IconButton.styleFrom(
                    backgroundColor: _red,
                    foregroundColor: Colors.white,
                    disabledBackgroundColor: const Color(0xffe8d5d5),
                    disabledForegroundColor: const Color(0xff826166),
                    shape: RoundedRectangleBorder(
                      borderRadius: BorderRadius.circular(12),
                    ),
                  ),
                  tooltip: _label('Send message', 'Kirim pesan'),
                  onPressed: _busy || value.text.trim().isEmpty
                      ? null
                      : () => _send(),
                  icon: const Icon(Icons.arrow_upward_rounded, size: 21),
                ),
              ],
            ),
          ),
          Text(
            _label(
              'Chat may be answered by AI and stored.',
              'Percakapan dapat dijawab AI dan disimpan.',
            ),
            style: const TextStyle(color: _muted, fontSize: 12, height: 1.45),
          ),
          Row(
            children: [
              if (_adminOnline != null) ...[
                Icon(
                  Icons.circle,
                  size: 8,
                  color: _adminOnline!
                      ? const Color(0xff059669)
                      : const Color(0xff94a3b8),
                ),
                const SizedBox(width: 6),
              ],
              Expanded(
                child: Text(
                  _adminOnline == null
                      ? ''
                      : _adminOnline!
                      ? _label('SIWRIDE team online', 'Tim SIWRIDE online')
                      : _label('SIWRIDE team offline', 'Tim SIWRIDE offline'),
                  style: const TextStyle(color: _muted, fontSize: 12),
                ),
              ),
              if (value.text.length >= 800)
                Text('${value.text.length}/1000')
              else if (_status == 'ai')
                TextButton.icon(
                  style: TextButton.styleFrom(
                    foregroundColor: _red,
                    padding: const EdgeInsets.symmetric(horizontal: 6),
                    textStyle: const TextStyle(
                      fontWeight: FontWeight.w600,
                      fontSize: 12,
                    ),
                  ),
                  onPressed: _busy ? null : _handover,
                  icon: const Icon(Icons.headphones_outlined, size: 16),
                  label: Text(_label('Talk to our team', 'Hubungi tim')),
                ),
            ],
          ),
        ],
      ),
    ),
  );

  @override
  Widget build(BuildContext context) => Scaffold(
    backgroundColor: _paper,
    body: Column(
      children: [
        _header(),
        Expanded(
          child: SafeArea(
            top: false,
            child: _loading
                ? const Center(child: CircularProgressIndicator(color: _red))
                : _config['enabled'] != true
                ? Center(
                    child: SingleChildScrollView(
                      padding: const EdgeInsets.all(16),
                      child: Column(
                        children: [
                          Text(
                            _error ??
                                _label(
                                  'Chat is currently unavailable.',
                                  'Chat tidak tersedia.',
                                ),
                          ),
                          TextButton(
                            onPressed: _load,
                            child: Text(_label('Retry', 'Coba lagi')),
                          ),
                          TextButton(
                            onPressed: _contactPage,
                            child: Text(_label('Contact', 'Kontak')),
                          ),
                        ],
                      ),
                    ),
                  )
                : Column(
                    children: [
                      if (_status != 'ai')
                        Container(
                          color: const Color(0xfffff1e9),
                          padding: const EdgeInsets.symmetric(
                            vertical: 10,
                            horizontal: 16,
                          ),
                          child: Row(
                            children: [
                              const Icon(
                                Icons.headphones_outlined,
                                size: 16,
                                color: Color(0xff783927),
                              ),
                              const SizedBox(width: 8),
                              Expanded(
                                child: Text(
                                  switch (_status) {
                                    'human' => _label(
                                      'Connected with ${_conversation['assigned_admin_name'] ?? 'Siwride'}',
                                      'Terhubung dengan ${_conversation['assigned_admin_name'] ?? 'Siwride'}',
                                    ),
                                    'closed' => _label(
                                      'Chat ended',
                                      'Chat berakhir',
                                    ),
                                    _ => _label(
                                      'Waiting for the SIWRIDE team',
                                      'Menunggu tim SIWRIDE',
                                    ),
                                  },
                                  style: const TextStyle(
                                    color: Color(0xff783927),
                                  ),
                                ),
                              ),
                            ],
                          ),
                        ),
                      Expanded(
                        child: ListView(
                          controller: _scroll,
                          padding: EdgeInsets.symmetric(
                            horizontal: MediaQuery.sizeOf(context).width >= 640
                                ? 20
                                : 16,
                            vertical: 20,
                          ),
                          children: [
                            if (_messages.isEmpty) ...[
                              _welcome(),
                              for (final question in _questions)
                                Padding(
                                  padding: const EdgeInsets.only(bottom: 8),
                                  child: OutlinedButton(
                                    style: OutlinedButton.styleFrom(
                                      backgroundColor: Colors.white,
                                      foregroundColor: const Color(0xff4a282d),
                                      side: const BorderSide(color: _line),
                                      minimumSize: const Size(0, 44),
                                      padding: const EdgeInsets.symmetric(
                                        horizontal: 14,
                                        vertical: 10,
                                      ),
                                      shape: RoundedRectangleBorder(
                                        borderRadius: BorderRadius.circular(12),
                                      ),
                                      textStyle: const TextStyle(
                                        fontSize: 14,
                                        fontWeight: FontWeight.w500,
                                      ),
                                    ),
                                    onPressed: _busy
                                        ? null
                                        : () => _send(question),
                                    child: Row(
                                      children: [
                                        Expanded(child: Text(question)),
                                        const SizedBox(width: 12),
                                        const Icon(
                                          Icons.north_east,
                                          size: 16,
                                          color: _red,
                                        ),
                                      ],
                                    ),
                                  ),
                                ),
                            ],
                            for (final id in (_messages.keys.toList()..sort()))
                              _message(_messages[id]!),
                            if (!_readOnly &&
                                _conversation['contact_requested'] == true &&
                                !_contactSaved &&
                                _conversation['contact_submitted'] != true)
                              _contact(),
                            if (_typing)
                              Semantics(
                                liveRegion: true,
                                label: _label(
                                  'Siwi is typing',
                                  'Siwi sedang mengetik',
                                ),
                                child: const Align(
                                  alignment: Alignment.centerLeft,
                                  child: _TypingBubble(),
                                ),
                              ),
                            if (_error != null)
                              ListTile(
                                contentPadding: EdgeInsets.zero,
                                title: Text(_error!),
                                trailing: TextButton(
                                  onPressed: _contactPage,
                                  child: Text(_label('Contact', 'Kontak')),
                                ),
                              ),
                            if ((_error != null ||
                                    _conversation['contact_requested'] ==
                                        true) &&
                                _companyWhatsApp != null)
                              TextButton.icon(
                                onPressed: () => _launch(_companyWhatsApp!),
                                icon: const Icon(
                                  Icons.phone_outlined,
                                  size: 18,
                                ),
                                label: const Text('WhatsApp'),
                              ),
                          ],
                        ),
                      ),
                      if (_readOnly)
                        SafeArea(
                          top: false,
                          child: Padding(
                            padding: const EdgeInsets.all(16),
                            child: FilledButton.icon(
                              onPressed: _clear,
                              icon: const Icon(Icons.add),
                              label: Text(
                                _label('Start a new chat', 'Mulai chat baru'),
                              ),
                            ),
                          ),
                        )
                      else
                        _composer(),
                    ],
                  ),
          ),
        ),
      ],
    ),
  );

  void _contactPage() => Navigator.push<void>(
    context,
    MaterialPageRoute(builder: (_) => const PublicInformationPage()),
  );
}

class _ChatHistory extends StatefulWidget {
  const _ChatHistory({
    required this.service,
    required this.current,
    required this.label,
  });
  final ChatService service;
  final String? current;
  final String Function(String, String) label;

  @override
  State<_ChatHistory> createState() => _ChatHistoryState();
}

class _ChatHistoryState extends State<_ChatHistory> {
  final _search = TextEditingController();
  final _items = <Map<String, dynamic>>[];
  int _page = 0;
  bool _loading = false, _failed = false, _more = false;
  String _query = '';

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    _search.dispose();
    super.dispose();
  }

  Future<void> _load({bool next = false}) async {
    if (_loading) return;
    setState(() {
      _loading = true;
      _failed = false;
      if (!next) {
        _page = 0;
        _query = _search.text.trim();
        _items.clear();
      }
    });
    try {
      final data = await widget.service.history(_query, _page + 1);
      if (!mounted) return;
      _items.addAll((data['items'] as List).cast<Map<String, dynamic>>());
      _page++;
      _more = data['more'] == true;
    } catch (_) {
      _failed = true;
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final label = widget.label;
    final headings = {
      'today': label('Today', 'Hari ini'),
      'yesterday': label('Yesterday', 'Kemarin'),
      'week': label('Previous 7 days', '7 hari terakhir'),
      'older': label('Older', 'Lebih lama'),
    };
    return FractionallySizedBox(
      heightFactor: .85,
      child: Padding(
        padding: EdgeInsets.fromLTRB(
          16,
          0,
          16,
          MediaQuery.viewInsetsOf(context).bottom,
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Text(
              label('Chat history', 'Riwayat chat'),
              style: const TextStyle(
                fontSize: 20,
                fontWeight: FontWeight.w600,
                color: Color(0xff411c22),
              ),
            ),
            const SizedBox(height: 12),
            TextField(
              controller: _search,
              maxLength: 100,
              textInputAction: TextInputAction.search,
              onSubmitted: (_) => _load(),
              decoration: InputDecoration(
                counterText: '',
                hintText: label('Search chats', 'Cari chat'),
                suffixIcon: IconButton(
                  tooltip: label('Search', 'Cari'),
                  onPressed: _loading ? null : () => _load(),
                  icon: const Icon(Icons.search),
                ),
              ),
            ),
            Expanded(
              child: ListView(
                children: [
                  for (final (index, item) in _items.indexed) ...[
                    if (index == 0 ||
                        item['group'] != _items[index - 1]['group'])
                      Padding(
                        padding: const EdgeInsets.fromLTRB(4, 18, 4, 6),
                        child: Text(
                          headings[item['group']] ?? '',
                          style: const TextStyle(
                            fontWeight: FontWeight.w600,
                            color: _muted,
                            fontSize: 12,
                          ),
                        ),
                      ),
                    ListTile(
                      selected: widget.current == item['id'],
                      selectedColor: _red,
                      selectedTileColor: const Color(0xfffff0ec),
                      shape: RoundedRectangleBorder(
                        borderRadius: BorderRadius.circular(12),
                      ),
                      title: Text(
                        item['title'] as String,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                      ),
                      subtitle: Text(
                        [
                          item['date'],
                          item['channel'] == 'web' ? 'Web' : 'App',
                          if (item['closed'] == true)
                            label('Closed', 'Selesai'),
                        ].join(' · '),
                      ),
                      trailing: const Icon(Icons.chevron_right, size: 18),
                      onTap: () => Navigator.pop(context, item['id']),
                    ),
                  ],
                  if (_loading)
                    const LinearProgressIndicator(color: _red)
                  else if (_failed)
                    TextButton(
                      onPressed: () => _load(next: _page > 0),
                      child: Text(
                        label(
                          'Could not load. Retry',
                          'Gagal memuat. Coba lagi',
                        ),
                      ),
                    )
                  else if (_items.isEmpty)
                    Padding(
                      padding: const EdgeInsets.all(20),
                      child: Text(
                        label(
                          'No conversations found.',
                          'Tidak ada percakapan.',
                        ),
                      ),
                    )
                  else if (_more)
                    TextButton(
                      onPressed: () => _load(next: true),
                      child: Text(label('Load more', 'Muat lagi')),
                    ),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _TypingBubble extends StatefulWidget {
  const _TypingBubble();

  @override
  State<_TypingBubble> createState() => _TypingBubbleState();
}

class _TypingBubbleState extends State<_TypingBubble>
    with SingleTickerProviderStateMixin {
  late final _animation = AnimationController(
    vsync: this,
    duration: const Duration(milliseconds: 1200),
  );

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (MediaQuery.disableAnimationsOf(context)) {
      _animation.reset();
    } else if (!_animation.isAnimating) {
      _animation.repeat();
    }
  }

  @override
  void dispose() {
    _animation.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => Container(
    decoration: BoxDecoration(
      color: Colors.white,
      border: Border.all(color: _line),
      borderRadius: BorderRadius.circular(
        16,
      ).copyWith(topLeft: const Radius.circular(4)),
    ),
    padding: const EdgeInsets.all(16),
    child: AnimatedBuilder(
      animation: _animation,
      builder: (context, child) => Row(
        mainAxisSize: MainAxisSize.min,
        spacing: 6,
        children: List.generate(3, (index) {
          final time = _animation.value * 1200 - index * 140;
          final lift = Curves.easeInOut.transform(
            (1 - (time - 240).abs() / 240).clamp(0.0, 1.0),
          );
          return Transform.translate(
            offset: Offset(0, -5 * lift),
            child: Icon(
              Icons.circle,
              size: 6,
              color: _red.withValues(alpha: .45 + .55 * lift),
            ),
          );
        }),
      ),
    ),
  );
}
