import 'dart:convert';

import 'package:flutter/foundation.dart';

/// Mã kênh thông báo Android của app. Máy chủ gửi kèm mã này (`FcmClient::ANDROID_CHANNEL`),
/// `AndroidManifest.xml` khai làm kênh mặc định.
const pushChannelId = 'market_notices';

/// Một thông báo đẩy app nhận được, hoặc người dùng vừa bấm vào.
///
/// Máy chủ gửi tiêu đề, nội dung như trong hộp thư, kèm `data`:
/// `notification_id` (mã thông báo trong hộp thư) và `kind` (`receipt.new`, `announcement`...).
@immutable
class PushMessage {
  const PushMessage({this.title, this.body, this.data = const {}});

  final String? title;
  final String? body;
  final Map<String, String> data;

  /// Mã thông báo trong hộp thư (`GET /notifications/{id}`); `null` với thông báo thử.
  String? get notificationId {
    final id = data['notification_id'];
    return id == null || id.isEmpty ? null : id;
  }

  /// Màn mở ra khi bấm vào: màn Thông báo tự tải thông báo đó, đánh dấu đã đọc rồi mở chứng từ
  /// liên quan. Không có mã thì mở hộp thư.
  String get route {
    final id = notificationId;
    return id == null
        ? '/thong-bao'
        : '/thong-bao?id=${Uri.encodeQueryComponent(id)}';
  }

  /// Gói vào `payload` của thông báo hiện lúc app đang mở, để bấm vào còn biết mở gì.
  String encode() => jsonEncode({'title': title, 'body': body, 'data': data});

  static PushMessage? decode(String? payload) {
    if (payload == null || payload.isEmpty) return null;
    try {
      final j = jsonDecode(payload);
      if (j is! Map) return null;
      final data = j['data'];
      return PushMessage(
        title: j['title'] as String?,
        body: j['body'] as String?,
        data: data is Map
            ? {for (final e in data.entries) '${e.key}': '${e.value}'}
            : const {},
      );
    } on FormatException {
      return null;
    } on TypeError {
      return null;
    }
  }

  @override
  bool operator ==(Object other) =>
      other is PushMessage &&
      other.title == title &&
      other.body == body &&
      mapEquals(other.data, data);

  @override
  int get hashCode => Object.hash(
    title,
    body,
    Object.hashAllUnordered(data.entries.map((e) => '${e.key}=${e.value}')),
  );
}

/// Quyền hiện thông báo của máy, đúng chữ máy chủ nhận ở `permission_status`.
enum PushPermission {
  authorized('authorized'),
  provisional('provisional'),
  denied('denied'),
  notDetermined('not_determined');

  const PushPermission(this.apiValue);

  final String apiValue;
}

/// Phần làm việc với hệ điều hành và Firebase. Bài thử thay bằng bản giả.
abstract class PushPlatform {
  /// Khởi động Firebase và kênh thông báo. `false` khi bản dựng không nhận được thông báo đẩy:
  /// thiếu cấu hình Firebase (`android/app/google-services.json`), hoặc không phải Android.
  Future<bool> start();

  /// Xin quyền hiện thông báo (Android 13 trở lên hỏi một lần; máy cũ hơn luôn có quyền).
  Future<PushPermission> requestPermission();

  /// Quyền hiện thông báo lúc này, không hỏi người dùng.
  Future<PushPermission> permission();

  /// Mã nhận thông báo của máy (Firebase Installation ID, FID), máy chủ gửi thông báo tới mã này.
  /// `null` khi chưa lấy được (máy không có dịch vụ Google, mất mạng).
  Future<String?> fid();

  /// Firebase cấp mã mới cho máy (lần đầu, hoặc sau khi mã cũ hết hiệu lực): gửi cho máy chủ.
  Stream<String> get fidChanged;

  /// Mã của máy hết hiệu lực: báo máy chủ thôi gửi tới mã đó.
  Stream<String> get fidRemoved;

  /// Thông báo tới lúc app đang mở trên màn hình. Hệ thống không tự hiện loại này.
  Stream<PushMessage> get foreground;

  /// Người dùng bấm vào một thông báo lúc app đang chạy (ở nền hoặc đang mở).
  Stream<PushMessage> get opened;

  /// Thông báo người dùng đã bấm để mở app từ lúc app đã tắt hẳn; `null` nếu mở app bình thường.
  Future<PushMessage?> launchMessage();

  /// Hiện một thông báo lên thanh trạng thái (dùng cho [foreground]).
  Future<void> show(PushMessage message);
}
