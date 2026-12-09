import 'package:flutter/material.dart';

import '../../app/router_helpers.dart';
import '../../data/order_draft.dart';
import '../../widgets/app_page.dart';
import 'widgets/customer_picker.dart';

/// A04 Chọn khách khi mở thẳng `/ban-hang/chon-khach`. Trong luồng bán hàng
/// thì dùng [showCustomerPicker] (ngăn dưới điện thoại, hộp giữa tablet).
class CustomerPickerScreen extends StatelessWidget {
  const CustomerPickerScreen({super.key});

  @override
  Widget build(BuildContext context) {
    void back() => goBack(context, '/ban-hang');
    return AppPage(
      tab: NavTab.sell,
      title: kCustomerPickerTitle,
      subtitle: kCustomerPickerSubtitle,
      onBack: back,
      tabletShowsBack: true,
      background: Colors.white,
      body: ListenableBuilder(
        listenable: OrderDraft.instance,
        builder: (context, _) => SingleChildScrollView(
          padding: const EdgeInsets.fromLTRB(16, 14, 16, 20),
          child: Center(
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 620),
              child: CustomerPickerBody(onPicked: back),
            ),
          ),
        ),
      ),
    );
  }
}
