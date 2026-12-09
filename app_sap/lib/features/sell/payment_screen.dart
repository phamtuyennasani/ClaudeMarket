import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../app/router_helpers.dart';
import '../../core/layout.dart';
import '../../core/theme.dart';
import '../../widgets/app_icon.dart';
import '../../widgets/app_page.dart';
import '../../widgets/buttons.dart';
import '../../widgets/display.dart';
import 'widgets/payment_form.dart';
import 'widgets/sell_states.dart';

/// A05 Thanh toán dạng màn con (`/ban-hang/thanh-toan`).
/// Điện thoại: thân cuộn và thanh "Lưu đơn" dưới cùng. Tablet (khi mở thẳng đường dẫn):
/// khung 760 giữa màn có bàn phím số, giống hộp thoại trong Figma.
/// `?demo=saving` hiện trạng thái đang lưu (H03), `?demo=offline` chặn lưu.
class PaymentScreen extends StatefulWidget {
  const PaymentScreen({super.key, this.demo = DemoState.normal});
  final DemoState demo;

  @override
  State<PaymentScreen> createState() => _PaymentScreenState();
}

class _PaymentScreenState extends State<PaymentScreen> {
  late final PaymentController c = PaymentController(
    initialGiven: widget.demo == DemoState.saving ? kDemoGiven : null,
    demoSaving: widget.demo == DemoState.saving,
  );

  bool get _offline => widget.demo == DemoState.offline;

  @override
  void dispose() {
    c.dispose();
    super.dispose();
  }

  void _back() {
    if (!c.locked) goBack(context, '/ban-hang');
  }

  void _saved() => context.go('/ban-hang/da-luu');

  @override
  Widget build(BuildContext context) {
    return ListenableBuilder(
      listenable: c,
      builder: (context, _) {
        final tablet = isTablet(context);
        return AppPage(
          tab: NavTab.sell,
          title: 'Thanh toán',
          subtitle: paymentSubtitle(c, tablet: tablet),
          onBack: _back,
          tabletShowsBack: true,
          background: tablet ? AppColors.bg : Colors.white,
          body: Column(
            children: [
              if (_offline) const OfflineBanner(message: kOfflineSaveMessage),
              Expanded(
                child: c.lineCount == 0 && !c.saving
                    ? _empty()
                    : (tablet ? _tabletBody() : _phoneBody()),
              ),
            ],
          ),
          phoneBottom: c.lineCount == 0 && !c.saving
              ? null
              : PhoneActionBar(
                  children: [
                    SaveOrderButton(
                      controller: c,
                      height: 54,
                      offline: _offline,
                      onSaved: _saved,
                    ),
                  ],
                ),
        );
      },
    );
  }

  Widget _phoneBody() => SingleChildScrollView(
    padding: const EdgeInsets.fromLTRB(16, 14, 16, 20),
    child: PaymentForm(controller: c),
  );

  Widget _tabletBody() => SingleChildScrollView(
    padding: const EdgeInsets.all(24),
    child: Center(
      child: Container(
        constraints: const BoxConstraints(maxWidth: 760),
        decoration: BoxDecoration(
          color: Colors.white,
          borderRadius: BorderRadius.circular(AppRadius.dialog),
          border: Border.all(color: AppColors.border),
        ),
        padding: const EdgeInsets.fromLTRB(22, 18, 22, 18),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            PaymentForm(controller: c),
            const SizedBox(height: 18),
            const HDivider(),
            const SizedBox(height: 14),
            Row(
              mainAxisAlignment: MainAxisAlignment.end,
              children: [
                AppButton(
                  label: 'Quay lại',
                  variant: ButtonVariant.secondary,
                  onPressed: c.saving ? null : _back,
                ),
                const SizedBox(width: 10),
                SaveOrderButton(
                  controller: c,
                  expand: false,
                  offline: _offline,
                  onSaved: _saved,
                ),
              ],
            ),
          ],
        ),
      ),
    ),
  );

  Widget _empty() => EmptyState(
    icon: AppIcons.receipt,
    iconBg: AppColors.avatarBg,
    iconColor: AppColors.textLabel,
    title: 'Đơn đang trống',
    message: 'Chọn sản phẩm ở màn Bán hàng trước khi thanh toán.',
    action: AppButton(
      label: 'Về bán hàng',
      onPressed: () => context.go('/ban-hang'),
    ),
  );
}
