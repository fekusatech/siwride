import 'dart:io';

import 'package:flutter/material.dart';
import 'package:in_app_update/in_app_update.dart';
import 'package:package_info_plus/package_info_plus.dart';

import '../services/auth_controller.dart';
import '../services/customer_api_service.dart';
import '../theme/app_theme.dart';
import '../widgets/update_dialog.dart';
import 'account_page.dart';
import 'booking_page.dart';
import 'chat_page.dart';
import 'home_page.dart';
import 'trips_page.dart';
import 'service_booking_page.dart';

class ShellPage extends StatefulWidget {
  const ShellPage({required this.auth, super.key});

  final AuthController auth;

  @override
  State<ShellPage> createState() => _ShellPageState();
}

class _ShellPageState extends State<ShellPage> {
  int _selectedIndex = 0;
  final _api = CustomerApiService();

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _checkForUpdate());
  }

  Future<void> _checkForUpdate() async {
    try {
      final packageInfo = await PackageInfo.fromPlatform();
      final currentVersionCode = int.tryParse(packageInfo.buildNumber) ?? 0;
      final update = await _api.checkForUpdate(currentVersionCode);
      if (!mounted || !update.updateAvailable) {
        return;
      }
      if (await _tryPlayUpdate(force: update.isForceUpdate) || !mounted) {
        return;
      }
      await UpdateDialog.show(context, update);
    } catch (_) {
      // Offline or the check failed — never block the app over this.
    }
  }

  /// Runs Google Play's in-app update (immediate when [force], else flexible).
  /// Returns false when Play can't handle it (sideloaded APK, Play has no newer
  /// build yet, or the user declined a forced update) so the caller can fall
  /// back to [UpdateDialog].
  Future<bool> _tryPlayUpdate({required bool force}) async {
    if (!Platform.isAndroid) {
      return false;
    }
    try {
      final info = await InAppUpdate.checkForUpdate();
      if (info.updateAvailability != UpdateAvailability.updateAvailable) {
        return false;
      }
      if (force) {
        return await InAppUpdate.performImmediateUpdate() ==
            AppUpdateResult.success;
      }
      if (await InAppUpdate.startFlexibleUpdate() == AppUpdateResult.success) {
        await InAppUpdate.completeFlexibleUpdate();
      }
      return true;
    } catch (_) {
      return false;
    }
  }

  @override
  Widget build(BuildContext context) {
    final pages = [
      HomePage(
        onBook: (service) {
          if (ServiceBookingPage.open(context, service, auth: widget.auth)) {
            return;
          }
          Navigator.of(context).push(
            MaterialPageRoute<void>(
              builder: (_) =>
                  BookingPage(initialService: service, auth: widget.auth),
            ),
          );
        },
        onTrack: () => setState(() => _selectedIndex = 2),
      ),
      const SizedBox.shrink(),
      const TripsPage(),
      AccountPage(auth: widget.auth),
    ];

    return Scaffold(
      floatingActionButton: _selectedIndex == 0
          ? FloatingActionButton(
              backgroundColor: const Color(0xff1c1718),
              shape: const CircleBorder(
                side: BorderSide(color: Colors.white24),
              ),
              tooltip:
                  WidgetsBinding
                          .instance
                          .platformDispatcher
                          .locale
                          .languageCode ==
                      'id'
                  ? 'Buka chat dengan Siwi'
                  : 'Open chat with Siwi',
              onPressed: () => ChatPage.open(context, widget.auth),
              child: const SiwiAvatar(),
            )
          : null,
      body: IndexedStack(index: _selectedIndex, children: pages),
      bottomNavigationBar: Container(
        decoration: const BoxDecoration(
          color: Colors.white,
          border: Border(top: BorderSide(color: AppColors.borderLight)),
        ),
        child: SafeArea(
          child: NavigationBar(
            selectedIndex: _selectedIndex,
            height: 64,
            backgroundColor: Colors.white,
            indicatorColor: AppColors.ink,
            indicatorShape: RoundedRectangleBorder(
              borderRadius: BorderRadius.circular(12),
            ),
            labelBehavior: NavigationDestinationLabelBehavior.alwaysShow,
            onDestinationSelected: (index) {
              if (index == 1) {
                Navigator.of(context).push(
                  MaterialPageRoute<void>(
                    builder: (_) => BookingPage(auth: widget.auth),
                  ),
                );
                return;
              }
              setState(() => _selectedIndex = index);
            },
            destinations: const [
              NavigationDestination(
                icon: Icon(Icons.home_outlined, color: AppColors.muted),
                selectedIcon: Icon(Icons.home_rounded, color: Colors.white),
                label: 'Home',
              ),
              NavigationDestination(
                icon: Icon(Icons.add_circle_outline, color: AppColors.muted),
                selectedIcon: Icon(Icons.add_circle, color: Colors.white),
                label: 'Book',
              ),
              NavigationDestination(
                icon: Icon(Icons.receipt_long_outlined, color: AppColors.muted),
                selectedIcon: Icon(Icons.receipt_long, color: Colors.white),
                label: 'Trips',
              ),
              NavigationDestination(
                icon: Icon(Icons.person_outline, color: AppColors.muted),
                selectedIcon: Icon(Icons.person_rounded, color: Colors.white),
                label: 'Account',
              ),
            ],
          ),
        ),
      ),
    );
  }
}
