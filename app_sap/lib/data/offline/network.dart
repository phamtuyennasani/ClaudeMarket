import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../api/api_client.dart';
import '../session.dart';

/// App có đang gọi được máy chủ không. Đọc: `ref.watch(networkProvider)` (true là có mạng).
///
/// Không hỏi hệ điều hành: mạng 4G ở chợ có sóng mà vẫn không tới được máy chủ. Mọi lệnh API
/// báo về qua [ApiClient.onReachability]: máy chủ trả lời là có mạng, không gọi được là mất
/// mạng. Lúc mất mạng thì cứ [probeEvery] hỏi thử `GET /me/badges` một lần, gọi được là có
/// mạng lại (bộ gửi bù [syncProvider] nghe để gửi các giao dịch đang chờ).
final networkProvider = NotifierProvider<NetworkNotifier, bool>(
  NetworkNotifier.new,
);

class NetworkNotifier extends Notifier<bool> {
  static const probeEvery = Duration(seconds: 15);

  Timer? _probe;

  @override
  bool build() {
    final api = ApiClient.instance..onReachability = _report;
    ref.onDispose(() {
      _probe?.cancel();
      if (api.onReachability == _report) api.onReachability = null;
    });
    return true;
  }

  void _report(bool reachable) {
    if (!ref.mounted || reachable == state) return;
    state = reachable;
    _probe?.cancel();
    _probe = reachable
        ? null
        : Timer.periodic(probeEvery, (_) => unawaited(check()));
  }

  /// Hỏi thử máy chủ ngay (nút "Thử lại", app quay lại từ nền). Chưa đăng nhập thì thôi.
  Future<bool> check() async {
    if (!ref.mounted || !ref.read(sessionProvider).loggedIn) return state;
    try {
      await ref.read(sessionProvider.notifier).refreshBadges();
    } on ApiException {
      // Đã báo qua onReachability.
    }
    return ref.mounted && state;
  }

  /// Dùng trong bài thử: đặt thẳng trạng thái mạng, không hẹn giờ hỏi thử.
  @visibleForTesting
  void debugSet(bool online) {
    debugStopProbe();
    state = online;
  }

  /// Dùng trong bài thử: thôi hỏi thử mạng, giữ nguyên trạng thái.
  @visibleForTesting
  void debugStopProbe() {
    _probe?.cancel();
    _probe = null;
  }
}
