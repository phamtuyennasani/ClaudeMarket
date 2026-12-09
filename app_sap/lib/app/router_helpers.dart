import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

/// Trang gốc của một mục điều hướng: đổi mục không có hiệu ứng trượt.
Page<void> tabPage(Widget child) => NoTransitionPage<void>(child: child);

/// Trang con (chi tiết, thanh toán...): trượt kiểu mặc định của nền tảng.
Page<void> detailPage(Widget child) => MaterialPage<void>(child: child);

/// Quay lại trang trước; nếu không còn trang trước thì về [fallback].
void goBack(BuildContext context, String fallback) {
  if (context.canPop()) {
    context.pop();
  } else {
    context.go(fallback);
  }
}

/// Đường dẫn router đang hiện (không kèm tham số).
///
/// Hộp hay ngăn tự mở từ đường dẫn (ví dụ `/don/:code` trên tablet) chỉ nên đưa
/// đường dẫn về trang cha khi người dùng vẫn đang ở đúng chỗ đã mở. Nếu hộp đóng
/// vì người dùng chuyển sang trang khác thì không được kéo họ quay lại.
String currentPath(BuildContext context) =>
    GoRouter.of(context).routerDelegate.currentConfiguration.uri.path;
