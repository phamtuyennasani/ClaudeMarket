import 'dart:async';

import 'package:app_sap/data/push/push_platform.dart';

/// Firebase và hệ điều hành giả cho bài thử thông báo đẩy. Mặc định: có cấu hình Firebase,
/// máy cho phép hiện thông báo, Firebase trả mã máy `fid-may-1`.
class FakePushPlatform implements PushPlatform {
  bool available = true;

  /// Quyền hiện thông báo của máy: cả lúc hỏi lẫn lúc chỉ đọc.
  PushPermission granted = PushPermission.authorized;
  String? currentFid = 'fid-may-1';
  PushMessage? launch;

  /// Số lần app hỏi quyền (hiện hộp hỏi của Android).
  int asked = 0;
  final shown = <PushMessage>[];
  final fids = StreamController<String>.broadcast();
  final removed = StreamController<String>.broadcast();
  final incoming = StreamController<PushMessage>.broadcast();
  final taps = StreamController<PushMessage>.broadcast();

  @override
  Future<bool> start() async => available;

  @override
  Future<PushPermission> requestPermission() async {
    asked++;
    return granted;
  }

  @override
  Future<PushPermission> permission() async => granted;

  @override
  Future<String?> fid() async => currentFid;

  @override
  Stream<String> get fidChanged => fids.stream;

  @override
  Stream<String> get fidRemoved => removed.stream;

  @override
  Stream<PushMessage> get foreground => incoming.stream;

  @override
  Stream<PushMessage> get opened => taps.stream;

  @override
  Future<PushMessage?> launchMessage() async => launch;

  @override
  Future<void> show(PushMessage message) async => shown.add(message);
}
