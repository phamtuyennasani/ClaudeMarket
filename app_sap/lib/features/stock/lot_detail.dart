import 'package:flutter/material.dart';

import '../../api/api_client.dart';
import '../../app/router_helpers.dart';
import '../../core/format.dart';
import '../../core/theme.dart';
import '../../widgets/app_icon.dart';
import '../../widgets/app_page.dart';
import '../../widgets/buttons.dart';
import '../../widgets/display.dart';
import '../../widgets/inputs.dart';
import '../../widgets/load_states.dart';
import '../../widgets/modals.dart';
import '../receive/widgets/receive_widgets.dart';
import 'stock_api.dart';
import 'stock_data.dart';
import 'widgets/stat_strip.dart';

const _changeHint =
    'Đổi được bất cứ lúc nào khi lô còn hàng. Bán thấp hơn giá báo thì sạp lỗ trên phần đó.';

/// Tải chi tiết lô và đổi giá bán mặc định (`GET /lots/{id}`, `PUT /lots/{id}/default-price`).
/// Dùng chung cho màn điện thoại và ngăn phải tablet.
class LotEditor extends ChangeNotifier {
  LotEditor(String lotId) : id = int.tryParse(lotId) {
    ready = load();
  }

  /// `null` khi đường dẫn không phải id số.
  final int? id;

  /// Xong lần tải đầu.
  late final Future<void> ready;
  final controller = TextEditingController();

  LotDetail? lot;
  Object? error;
  bool saving = false;

  /// Lỗi hiện dưới ô giá.
  String? fieldError;

  /// Tạo khi bấm Lưu, giữ tới khi lưu xong để gửi lại khi mất mạng.
  String? _idempotencyKey;
  bool _disposed = false;

  bool get loading => id != null && lot == null && error == null;

  Future<void> load() async {
    final lotId = id;
    if (lotId == null) return;
    try {
      final fresh = await fetchLot(lotId);
      if (_disposed) return;
      final before = lot?.lot.defaultSalePrice;
      // Ô chưa sửa (hoặc mới mở) thì điền giá hiện tại của lô.
      if (lot == null || parseMoney(controller.text) == (before ?? 0)) {
        final p = fresh.lot.defaultSalePrice;
        controller.text = p == null ? '' : number(p);
      }
      lot = fresh;
      error = null;
    } catch (e) {
      if (_disposed) return;
      error = e;
    }
    notifyListeners();
  }

  void retry() {
    error = null;
    notifyListeners();
    load();
  }

  /// Lưu giá mới. Trả về true khi đóng được màn.
  Future<bool> save(BuildContext context) async {
    final d = lot;
    if (d == null || saving) return false;
    final l = d.lot;
    final price = parseMoney(controller.text);
    if (price <= 0) {
      fieldError = 'Nhập giá bán mặc định lớn hơn 0đ';
      notifyListeners();
      return false;
    }
    if (price == l.defaultSalePrice) {
      showToast(context, 'Giá bán mặc định giữ nguyên ${money(price)}');
      return true;
    }
    final key = _idempotencyKey ??= ApiClient.newIdempotencyKey();
    saving = true;
    fieldError = null;
    notifyListeners();
    try {
      final (fresh, belowBao) = await updateLotDefaultPrice(
        l.id,
        price,
        idempotencyKey: key,
      );
      _idempotencyKey = null;
      lot = fresh;
      stockChanged();
      if (context.mounted) {
        final what =
            '${l.productName} lô ${dayMonth(l.receivedAt)} thành ${money(price)}';
        showToast(
          context,
          belowBao && l.baoPrice != null
              ? 'Đã đổi giá bán mặc định $what. Giá này thấp hơn giá báo ${money(l.baoPrice!)}, sạp lỗ trên phần bán theo giá này.'
              : 'Đã đổi giá bán mặc định $what',
          tone: belowBao && l.baoPrice != null
              ? ToastTone.warn
              : ToastTone.success,
        );
      }
      return true;
    } on ApiException catch (e) {
      if (!e.isNetwork) _idempotencyKey = null;
      fieldError = e.fieldError('default_sale_price') ?? e.message;
      // Lô vừa bán hết (LOT_EMPTY): tải lại để thấy lô không đổi giá được nữa.
      if (e.isConflict) await load();
      return false;
    } catch (e) {
      fieldError = errorText(e);
      return false;
    } finally {
      saving = false;
      if (!_disposed) notifyListeners();
    }
  }

  @override
  void dispose() {
    _disposed = true;
    controller.dispose();
    super.dispose();
  }
}

/// Phần thân D02 dùng chung cho màn điện thoại và ngăn phải tablet.
class LotDetailBody extends StatelessWidget {
  const LotDetailBody({super.key, required this.editor, required this.tablet});

  final LotEditor editor;
  final bool tablet;

  @override
  Widget build(BuildContext context) {
    final d = editor.lot!;
    final l = d.lot;
    final per = 'một ${l.unitName}';
    final profit = d.profit;
    final strip = StatStrip(
      size: tablet ? StatStripSize.sheet : StatStripSize.compact,
      items: [
        StatStripItem(
          'Thực nhận',
          lotUnits(l, d.netReceivedUnits),
          caption: d.adjustedUnits == 0
              ? null
              : 'đầu mối ${d.adjustedUnits > 0 ? 'thêm' : 'bớt'} ${qty(d.adjustedUnits.abs())}',
        ),
        StatStripItem('Đã bán', lotUnits(l, d.soldUnits)),
        StatStripItem('Còn lại', lotUnits(l, l.remainingUnits)),
      ],
    );
    final box = SummaryBox(
      lines: [
        SummaryLine(
          'Giá báo',
          l.baoPrice == null ? 'Chưa có giá báo' : '${money(l.baoPrice!)} $per',
        ),
        SummaryLine(
          'Giá bán bình quân',
          d.avgSalePrice == null
              ? 'Chưa bán'
              : '${money(d.avgSalePrice!)} $per',
        ),
        SummaryLine(
          'Hao hụt',
          d.shrinkQty > 0 ? '${qty(d.shrinkQty)} ${l.baseUnit}' : 'Không có',
          valueColor: d.shrinkQty > 0 ? AppColors.danger : null,
        ),
        SummaryLine(
          'Lợi nhuận của sạp trên lô',
          profit == null ? 'Chưa tính được' : money(profit),
          valueColor: profit != null && profit < 0 ? AppColors.danger : null,
        ),
      ],
    );
    final field = ListenableBuilder(
      listenable: editor.controller,
      builder: (context, _) {
        final price = parseMoney(editor.controller.text);
        final bao = l.baoPrice;
        final below = bao != null && price > 0 && price < bao;
        final current = l.defaultSalePrice == null
            ? 'Lô chưa có giá bán mặc định.'
            : 'Đang là ${money(l.defaultSalePrice!)}.';
        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            FieldLabel('Giá bán mặc định $per'),
            AppTextField(
              controller: editor.controller,
              height: tablet ? 54 : 56,
              fontSize: tablet ? 22 : 24,
              fontWeight: AppText.semibold,
              textAlign: TextAlign.right,
              keyboardType: TextInputType.number,
              inputFormatters: [MoneyInputFormatter()],
              autofocus: d.canChangeDefaultPrice,
              enabled: d.canChangeDefaultPrice && !editor.saving,
            ),
            if (editor.fieldError != null)
              FieldHint(editor.fieldError!, error: true)
            else if (!d.canChangeDefaultPrice)
              const FieldHint(
                'Lô đã hết hàng nên không đổi giá bán mặc định nữa.',
                error: true,
              )
            else if (below)
              FieldHint(
                'Thấp hơn giá báo ${money(bao)}: bán theo giá này thì sạp lỗ.',
                error: true,
              )
            else
              FieldHint('$current Giá mới chỉ áp dụng cho đơn tạo sau.'),
          ],
        );
      },
    );
    final history = d.adjustments.isEmpty
        ? null
        : _AdjustmentHistory(detail: d, tablet: tablet);

    if (tablet) {
      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          strip,
          const SizedBox(height: 14),
          box,
          const SizedBox(height: 13),
          field,
          if (history != null) ...[const SizedBox(height: 18), history],
        ],
      );
    }
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        strip,
        const SizedBox(height: 12),
        box,
        const SizedBox(height: 12),
        AppCard(
          padding: const EdgeInsets.fromLTRB(14, 13.5, 14, 16),
          child: field,
        ),
        const SizedBox(height: 11.5),
        const Callout(_changeHint, tone: CalloutTone.warn),
        if (history != null) ...[const SizedBox(height: 16), history],
      ],
    );
  }
}

/// Lịch sử đầu mối điều chỉnh tồn trên lô, mới nhất trước.
class _AdjustmentHistory extends StatelessWidget {
  const _AdjustmentHistory({required this.detail, required this.tablet});

  final LotDetail detail;
  final bool tablet;

  @override
  Widget build(BuildContext context) {
    final l = detail.lot;
    String signed(double v) => '${v > 0 ? '+' : ''}${qty(v)}';
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        SectionTitle('Đầu mối điều chỉnh tồn', size: tablet ? 15.5 : 15),
        const SizedBox(height: 8),
        Container(
          decoration: BoxDecoration(
            color: Colors.white,
            borderRadius: BorderRadius.circular(AppRadius.lg),
            border: Border.all(color: AppColors.divider),
          ),
          child: Column(
            children: [
              for (var i = 0; i < detail.adjustments.length; i++)
                Container(
                  decoration: BoxDecoration(
                    border: i == 0
                        ? null
                        : const Border(
                            top: BorderSide(color: AppColors.divider),
                          ),
                  ),
                  padding: const EdgeInsets.fromLTRB(14, 10, 14, 11),
                  child: Builder(
                    builder: (context) {
                      final a = detail.adjustments[i];
                      final who = a.user == null ? '' : ', ${a.user}';
                      return Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Row(
                            children: [
                              Expanded(
                                child: Text(
                                  '${qty(a.beforeUnits)} thành ${lotUnits(l, a.afterUnits)}',
                                  style: AppText.s(
                                    15,
                                    w: AppText.semibold,
                                    lh: 21,
                                  ),
                                ),
                              ),
                              StatusTag(
                                signed(a.deltaUnits),
                                tone: a.deltaUnits < 0
                                    ? TagTone.orange
                                    : TagTone.success,
                              ),
                            ],
                          ),
                          Text(
                            '${dayMonth(a.createdAt)} ${time(a.createdAt)}$who',
                            style: AppText.s(
                              12.5,
                              c: AppColors.textSecondary,
                              lh: 18,
                            ),
                          ),
                          if (a.note != null && a.note!.trim().isNotEmpty)
                            Text(
                              a.note!,
                              style: AppText.s(
                                13.5,
                                c: AppColors.textLabel,
                                lh: 19.5,
                              ),
                            ),
                        ],
                      );
                    },
                  ),
                ),
            ],
          ),
        ),
      ],
    );
  }
}

/// Khung xương lúc đang tải chi tiết lô (điện thoại).
class _LotSkeleton extends StatelessWidget {
  const _LotSkeleton();

  @override
  Widget build(BuildContext context) => const Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    children: [
      StatStrip(
        loading: true,
        items: [
          StatStripItem('Thực nhận', ''),
          StatStripItem('Đã bán', ''),
          StatStripItem('Còn lại', ''),
        ],
      ),
      SizedBox(height: 12),
      SkeletonListCard(lines: 3),
    ],
  );
}

/// D02 trên điện thoại: màn riêng `/ton-kho/:lotId`.
class LotDetailScreen extends StatefulWidget {
  const LotDetailScreen({super.key, required this.lotId});
  final String lotId;

  @override
  State<LotDetailScreen> createState() => _LotDetailScreenState();
}

class _LotDetailScreenState extends State<LotDetailScreen> {
  late final _editor = LotEditor(widget.lotId);

  @override
  void dispose() {
    _editor.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    void back() => goBack(context, '/ton-kho');
    return ListenableBuilder(
      listenable: _editor,
      builder: (context, _) {
        final d = _editor.lot;
        if (d == null) {
          final Widget body;
          if (_editor.id == null) {
            body = const EmptyState(
              icon: AppIcons.package,
              title: 'Không tìm thấy lô',
              message:
                  'Lô này đã bán hết hoặc không còn trong tồn kho của sạp.',
            );
          } else if (_editor.error != null) {
            body = LoadErrorView(error: _editor.error!, onRetry: _editor.retry);
          } else {
            body = const SingleChildScrollView(
              padding: EdgeInsets.fromLTRB(16, 14, 16, 16),
              child: _LotSkeleton(),
            );
          }
          return AppPage(
            tab: NavTab.stock,
            title: 'Chi tiết lô',
            onBack: back,
            tabletShowsBack: true,
            background: Colors.white,
            body: body,
          );
        }
        return AppPage(
          tab: NavTab.stock,
          title: lotTitle(d.lot),
          subtitle: lotSubtitle(d.lot),
          onBack: back,
          tabletShowsBack: true,
          background: Colors.white,
          phoneBottom: PhoneActionBar(
            children: [
              AppButton(
                label: 'Hủy',
                variant: ButtonVariant.secondary,
                onPressed: back,
              ),
              AppButton(
                label: 'Lưu giá mới',
                loading: _editor.saving,
                onPressed: d.canChangeDefaultPrice
                    ? () async {
                        if (await _editor.save(context) && context.mounted) {
                          back();
                        }
                      }
                    : null,
              ),
            ],
          ),
          body: SingleChildScrollView(
            padding: const EdgeInsets.fromLTRB(16, 14, 16, 16),
            child: LotDetailBody(editor: _editor, tablet: false),
          ),
        );
      },
    );
  }
}

/// Đang mở ngăn chi tiết lô (chặn bấm hai lần lúc đang tải).
bool _sheetOpening = false;

/// D02 trên tablet: ngăn phải rộng 480 nổi trên màn tồn kho.
/// Tải lô xong mới mở ngăn để đầu ngăn có tên lô như Figma.
Future<void> showLotSheet(BuildContext context, String lotId) async {
  if (_sheetOpening) return;
  _sheetOpening = true;
  final editor = LotEditor(lotId);
  try {
    await editor.ready;
  } finally {
    _sheetOpening = false;
  }
  final d = editor.lot;
  if (!context.mounted || d == null) {
    if (context.mounted) {
      final e = editor.error;
      e == null
          ? showToast(context, 'Không tìm thấy lô')
          : showApiError(context, e);
    }
    editor.dispose();
    return;
  }
  await showSideSheet<void>(
    context,
    title: lotTitle(d.lot),
    subtitle: lotSubtitle(d.lot),
    width: 480,
    builder: (ctx) => ListenableBuilder(
      listenable: editor,
      builder: (ctx, _) => LotDetailBody(editor: editor, tablet: true),
    ),
    footer: (ctx) => ListenableBuilder(
      listenable: editor,
      builder: (ctx, _) => Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          const Padding(
            padding: EdgeInsets.fromLTRB(22, 0, 22, 16),
            child: Callout(_changeHint, tone: CalloutTone.warn),
          ),
          ModalFooter(
            stretch: true,
            actions: [
              AppButton(
                label: 'Hủy',
                variant: ButtonVariant.secondary,
                onPressed: () => Navigator.of(ctx).pop(),
              ),
              AppButton(
                label: 'Lưu giá mới',
                icon: AppIcons.check,
                loading: editor.saving,
                onPressed: editor.lot!.canChangeDefaultPrice
                    ? () async {
                        if (await editor.save(ctx) && ctx.mounted) {
                          Navigator.of(ctx).pop();
                        }
                      }
                    : null,
              ),
            ],
          ),
        ],
      ),
    ),
  );
  // Đợi ngăn trượt ra hẳn rồi mới hủy ô nhập.
  Future.delayed(const Duration(milliseconds: 400), editor.dispose);
}
