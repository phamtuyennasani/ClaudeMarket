import 'dart:async';

import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../data/offline/network.dart';
import '../data/offline/snapshot.dart';
import '../data/session.dart';
import '../features/orders/orders_data.dart';

/// Cứ chừng này lại làm mới các bản giữ trên máy khi app đang mở và có mạng.
const offlineRefreshEvery = Duration(minutes: 5);

/// Làm mới các bản giữ trên máy cho lúc mất mạng: bản chụp hàng và khách
/// ([offlineSnapshotProvider], tự bỏ qua nếu vừa tải trong vòng vài phút) và đơn của ca đang
/// mở. Gọi định kỳ ([offlineRefreshEvery]) và khi app quay lại từ nền, để lỡ mất mạng thì số
/// trên máy không quá cũ. Chưa đăng nhập hoặc đang mất mạng thì thôi. Không ném lỗi.
Future<void> refreshOfflineCopies(ProviderContainer c) async {
  final session = c.read(sessionProvider);
  if (!session.loggedIn ||
      session.stallId == null ||
      !c.read(networkProvider)) {
    return;
  }
  await Future.wait<Object?>([
    c.read(offlineSnapshotProvider.notifier).refresh(),
    c.read(ordersProvider.notifier).prefetchShift(),
  ]);
}
