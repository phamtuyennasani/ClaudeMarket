import 'dart:async';

import 'package:firebase_core/firebase_core.dart';
import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter/painting.dart' show Color;
import 'package:flutter_local_notifications/flutter_local_notifications.dart';

import 'push_platform.dart';

/// Thông báo đẩy thật: Firebase Cloud Messaging nhận, `flutter_local_notifications` hiện thông báo
/// tới lúc app đang mở (Android không tự hiện loại này).
///
/// Cấu hình Firebase đọc từ `android/app/google-services.json` lúc dựng app. Bản dựng không có tệp
/// đó thì [start] trả `false` và app chạy như chưa có thông báo đẩy.
class FirebasePushPlatform implements PushPlatform {
  final _local = FlutterLocalNotificationsPlugin();
  final _opened = StreamController<PushMessage>.broadcast();
  final _fids = StreamController<String>.broadcast();
  String? _fid;
  int _shown = 0;

  /// Chờ Firebase cấp mã máy tối đa chừng này.
  static const fidWait = Duration(seconds: 20);

  static const _channel = AndroidNotificationChannel(
    pushChannelId,
    'Thông báo của chợ',
    description:
        'Phiếu nhập hàng mới, giá cho lái, chốt ca và thông báo chung của thương lái.',
    importance: Importance.high,
  );

  static const _icon = 'ic_notification';

  FirebaseMessaging get _messaging => FirebaseMessaging.instance;

  @override
  Future<bool> start() async {
    // Làm Android trước; iOS cần thêm chứng chỉ APNs.
    if (kIsWeb || defaultTargetPlatform != TargetPlatform.android) return false;
    try {
      await Firebase.initializeApp();
    } on Object catch (e) {
      // Bản dựng không có google-services.json: không có thông báo đẩy, mọi thứ khác vẫn chạy.
      debugPrint('Thông báo đẩy tắt: chưa cấu hình Firebase ($e)');
      return false;
    }
    await _local.initialize(
      settings: const InitializationSettings(
        android: AndroidInitializationSettings(_icon),
      ),
      onDidReceiveNotificationResponse: (response) {
        final message = PushMessage.decode(response.payload);
        if (message != null) _opened.add(message);
      },
    );
    await _local
        .resolvePlatformSpecificImplementation<
          AndroidFlutterLocalNotificationsPlugin
        >()
        ?.createNotificationChannel(_channel);
    FirebaseMessaging.onMessageOpenedApp.listen(
      (m) => _opened.add(_fromRemote(m)),
    );
    _messaging.onRegistered.listen((fid) {
      _fid = fid;
      _fids.add(fid);
    });
    return true;
  }

  @override
  Future<PushPermission> requestPermission() async {
    try {
      return _permissionOf(await _messaging.requestPermission());
    } on Object {
      return PushPermission.notDetermined;
    }
  }

  @override
  Future<PushPermission> permission() async {
    try {
      return _permissionOf(await _messaging.getNotificationSettings());
    } on Object {
      return PushPermission.notDetermined;
    }
  }

  static PushPermission _permissionOf(NotificationSettings settings) =>
      switch (settings.authorizationStatus) {
        AuthorizationStatus.authorized => PushPermission.authorized,
        AuthorizationStatus.provisional => PushPermission.provisional,
        AuthorizationStatus.denied ||
        AuthorizationStatus.deniedPermanently => PushPermission.denied,
        AuthorizationStatus.notDetermined => PushPermission.notDetermined,
      };

  /// Đăng ký máy với FCM rồi chờ [FirebaseMessaging.onRegistered] trả mã máy (FID).
  @override
  Future<String?> fid() async {
    final known = _fid;
    if (known != null) return known;
    final next = _fids.stream.first.timeout(fidWait);
    try {
      await _messaging.register();
      return await next;
    } on Object catch (e) {
      // Máy không có dịch vụ Google hoặc mất mạng: lần mở app sau thử lại.
      debugPrint('Chưa lấy được mã nhận thông báo đẩy ($e)');
      unawaited(next.then((_) {}, onError: (Object _) {}));
      return null;
    }
  }

  @override
  Stream<String> get fidChanged => _fids.stream;

  @override
  Stream<String> get fidRemoved => _messaging.onUnregistered;

  @override
  Stream<PushMessage> get foreground =>
      FirebaseMessaging.onMessage.map(_fromRemote);

  @override
  Stream<PushMessage> get opened => _opened.stream;

  @override
  Future<PushMessage?> launchMessage() async {
    final remote = await _messaging.getInitialMessage();
    if (remote != null) return _fromRemote(remote);
    // Bấm vào thông báo app tự hiện lúc đang mở, rồi app bị tắt trước khi kịp mở.
    final launch = await _local.getNotificationAppLaunchDetails();
    if (launch?.didNotificationLaunchApp ?? false) {
      return PushMessage.decode(launch?.notificationResponse?.payload);
    }
    return null;
  }

  @override
  Future<void> show(PushMessage message) => _local.show(
    id: _shown++,
    title: message.title,
    body: message.body,
    notificationDetails: NotificationDetails(
      android: AndroidNotificationDetails(
        _channel.id,
        _channel.name,
        channelDescription: _channel.description,
        importance: Importance.high,
        priority: Priority.high,
        icon: _icon,
        color: const Color(0xFF0D8558),
        styleInformation: BigTextStyleInformation(message.body ?? ''),
      ),
    ),
    payload: message.encode(),
  );

  static PushMessage _fromRemote(RemoteMessage m) => PushMessage(
    title: m.notification?.title,
    body: m.notification?.body,
    data: {for (final e in m.data.entries) e.key: '${e.value}'},
  );
}
