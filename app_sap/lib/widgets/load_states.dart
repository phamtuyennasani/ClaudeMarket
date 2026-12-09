import 'package:flutter/material.dart';

import '../api/api_client.dart';
import 'app_icon.dart';
import 'buttons.dart';
import 'display.dart';
import 'modals.dart';

/// Câu báo lỗi cho người dùng từ một lỗi bất kỳ khi gọi API.
String errorText(Object error) => error is ApiException
    ? error.message
    : 'Có lỗi xảy ra. Thử lại sau ít phút.';

/// Báo lỗi gọi API bằng thông báo nhanh.
void showApiError(BuildContext context, Object error) =>
    showToast(context, errorText(error), tone: ToastTone.error);

/// Tải dữ liệu không được: biểu tượng, câu lỗi và nút Thử lại.
/// Mất mạng thì dùng biểu tượng wifi gạch.
class LoadErrorView extends StatelessWidget {
  const LoadErrorView({super.key, required this.error, required this.onRetry});

  final Object error;
  final VoidCallback onRetry;

  @override
  Widget build(BuildContext context) {
    final network = error is ApiException && (error as ApiException).isNetwork;
    return EmptyState(
      icon: network ? AppIcons.wifiOff : AppIcons.alert,
      title: network ? 'Mất kết nối' : 'Không tải được dữ liệu',
      message: errorText(error),
      action: AppButton(
        label: 'Thử lại',
        variant: ButtonVariant.secondary,
        icon: AppIcons.undo,
        onPressed: onRetry,
      ),
    );
  }
}
